<?php

namespace App\Ghost;

use App\Dashboard\RecruitmentQueries;
use App\Entity\Characters;
use App\Entity\GhostRound;
use App\Entity\User;
use App\Repository\GhostRoundRepository;
use App\Repository\UserRepository;
use App\Service\AppSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Règles du vote fantômes.
 *
 *  - Votants possibles : les utilisateurs ROLE_ADMIN et plus (Enroleurs, Conseillers, Meneur).
 *  - Seuil relatif : une part des votants possibles (réglage ghost.threshold_percent :
 *    un tiers, la moitié ou deux tiers), au moins 2 votes — sauf s'il n'y a qu'un votant.
 *  - Une manche par mois calendaire : à la première consultation d'un nouveau mois, la
 *    manche précédente est clôturée (seuil figé) et une nouvelle s'ouvre. Pas de tâche
 *    planifiée nécessaire ; le Meneur peut toujours clôturer à la main.
 *  - « Vu actif » : chaque lead qui l'a vu actif annule un signalement.
 *  - « À exclure » : seuil atteint sur au moins EXCLUSION_FLAGS des RECENT_ROUNDS dernières
 *    manches closes (et non plus sur toute la vie du membre).
 *  - On ne signale ni son propre personnage, ni une recrue du dernier mois (déjà suivie dans
 *    « Recrues à surveiller »), ni un membre archivé.
 */
class GhostRules implements ResetInterface
{
    public const RECENT_ROUNDS = 3;
    public const EXCLUSION_FLAGS = 2;
    public const REASON_MIN_LENGTH = 10;
    public const TEXT_MAX_LENGTH = 1000;
    private const ROUND_LOCK = 724601; // verrou applicatif PostgreSQL de l'ouverture de manche

    /**
     * Nombre de votants possibles, mémorisé pour que describeRound() réutilise le calcul de
     * currentRound() dans la même requête. currentRound() et closeRound() le recalculent
     * toujours ; reset() le vide entre deux requêtes.
     */
    private ?int $eligibleVoterCount = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GhostRoundRepository $rounds,
        private readonly UserRepository $users,
        private readonly RoleHierarchyInterface $roleHierarchy,
        private readonly AppSettings $settings,
        private readonly GhostBoard $board,
        private readonly GhostNotifier $notifier,
    ) {
    }

    /** @return list<User> comptes pouvant voter (ROLE_ADMIN et plus) */
    public function eligibleVoters(): array
    {
        return array_values(array_filter(
            $this->users->findAll(),
            fn (User $user) => in_array('ROLE_ADMIN', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true)
        ));
    }

    public function eligibleVoterCount(): int
    {
        return $this->eligibleVoterCount ??= count($this->eligibleVoters());
    }

    /** Appelé par Symfony entre deux requêtes (kernel.reset) : le nombre de votants est recalculé. */
    public function reset(): void
    {
        $this->eligibleVoterCount = null;
    }

    public function thresholdPercent(): int
    {
        return $this->settings->get(AppSettings::GHOST_THRESHOLD_PERCENT);
    }

    /** Nombre de signalements (après « vu actif ») nécessaires pour être retenu comme fantôme. */
    public function currentThreshold(): int
    {
        $voters = $this->eligibleVoterCount();
        $needed = (int) ceil($this->thresholdPercent() * $voters / 100);

        return max(min(2, max(1, $voters)), $needed);
    }

    /**
     * Manche du mois en cours : clôture la manche d'un mois précédent si besoin et en ouvre
     * une nouvelle. Sérialisé par un verrou PostgreSQL pour qu'aucune consultation simultanée
     * n'ouvre deux manches.
     */
    public function currentRound(\DateTimeImmutable $now): GhostRound
    {
        $this->reset();
        // Cas courant, sans transaction ni verrou : la manche du mois est déjà ouverte et son
        // seuil est à jour, il n'y a rien à écrire.
        $monthStart = $now->modify('first day of this month')->setTime(0, 0);
        $open = $this->rounds->findOpenRound();
        if ($open && $open->getOpenedAt() >= $monthStart && $open->getThreshold() === $this->currentThreshold()) {
            return $open;
        }

        $autoClosedId = null;
        $round = $this->em->wrapInTransaction(function () use ($now, &$autoClosedId): GhostRound {
            $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(?)', [self::ROUND_LOCK]);
            $monthStart = $now->modify('first day of this month')->setTime(0, 0);
            $threshold = $this->currentThreshold();

            $open = $this->rounds->findOpenRound();
            if ($open && $open->getOpenedAt() < $monthStart) {
                $open->setThreshold($threshold)->setClosedAt(\DateTime::createFromImmutable($now))->setClosedBy(null);
                $this->em->flush();
                $autoClosedId = $open->getId();
                $open = null;
            }

            if (!$open) {
                $open = (new GhostRound())
                    ->setOpenedAt(\DateTime::createFromImmutable($monthStart))
                    ->setThreshold($threshold);
                $this->em->persist($open);
            } else {
                // Tant que la manche est ouverte, son seuil suit le nombre de votants et le réglage.
                $open->setThreshold($threshold);
            }
            $this->em->flush();

            return $open;
        });

        // Notification hors transaction : la clôture est déjà enregistrée, et une panne de
        // n8n ne doit pas l'annuler.
        if ($autoClosedId !== null) {
            $closed = array_values(array_filter($this->board->closedRounds(), fn ($r) => $r['id'] === $autoClosedId));
            if ($closed !== []) {
                $this->notifier->roundClosed($closed[0], $this->board->toExclude($round->getId()), null);
            }
        }

        return $round;
    }

    /** Clôture manuelle (Meneur) : fige le seuil et ouvre immédiatement une nouvelle manche. */
    public function closeRound(GhostRound $round, User $closedBy, \DateTimeImmutable $now): GhostRound
    {
        $this->reset();
        return $this->em->wrapInTransaction(function () use ($round, $closedBy, $now): GhostRound {
            $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(?)', [self::ROUND_LOCK]);
            // Relu sous le verrou : deux clôtures simultanées ne doivent pas fermer la même manche
            // deux fois (et ouvrir deux manches).
            $this->em->refresh($round);
            if ($round->getClosedAt() !== null) {
                throw new \DomainException('Cette manche est déjà clôturée.');
            }
            $threshold = $this->currentThreshold();
            $round->setThreshold($threshold)->setClosedAt(\DateTime::createFromImmutable($now))->setClosedBy($closedBy);
            $next = (new GhostRound())->setOpenedAt(\DateTime::createFromImmutable($now))->setThreshold($threshold);
            $this->em->persist($next);
            $this->em->flush();

            return $next;
        });
    }

    /** Description d'une manche pour l'affichage : dates, seuil et règle qui l'explique. */
    public function describeRound(GhostRound $round, \DateTimeImmutable $now): array
    {
        $closesOn = $now->modify('first day of next month')->setTime(0, 0);

        return [
            'id' => $round->getId(),
            'openedAt' => $round->getOpenedAt()->format('Y-m-d'),
            'closesOn' => $closesOn->format('Y-m-d'),
            'daysLeft' => (int) $now->setTime(0, 0)->diff($closesOn)->days,
            'threshold' => $round->getThreshold(),
            'thresholdPercent' => $this->thresholdPercent(),
            'eligibleVoters' => $this->eligibleVoterCount(),
            'exclusionRule' => ['flags' => self::EXCLUSION_FLAGS, 'rounds' => self::RECENT_ROUNDS],
        ];
    }

    /** Raison pour laquelle ce membre ne peut pas être signalé par cet utilisateur, ou null. */
    public function nominationRefusal(User $user, Characters $character, \DateTimeImmutable $now): ?string
    {
        if ($character->isArchived()) {
            return 'Ce membre a déjà quitté la guilde.';
        }
        if ($user->getCharacterId() === $character->getId()) {
            return 'Vous ne pouvez pas vous signaler vous-même.';
        }
        $days = (int) $character->getRecruitedAt()->diff($now)->days;
        if ($days < RecruitmentQueries::WATCH_DAYS) {
            return "Recrue arrivée il y a moins d'un mois : elle est déjà suivie dans « Recrues à surveiller » du dashboard recrutement.";
        }

        return null;
    }

    /** Texte saisi (motif ou message) nettoyé, ou message d'erreur si invalide. */
    public function validateText(mixed $text, int $minLength): array
    {
        $clean = is_string($text) ? trim($text) : '';
        if (mb_strlen($clean) < $minLength) {
            return [null, sprintf('Expliquez en quelques mots (au moins %d caractères).', $minLength)];
        }
        if (mb_strlen($clean) > self::TEXT_MAX_LENGTH) {
            return [null, sprintf('Message trop long (%d caractères maximum).', self::TEXT_MAX_LENGTH)];
        }

        return [$clean, null];
    }
}
