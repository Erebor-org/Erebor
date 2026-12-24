<?php

namespace App\Registre;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Repository\BlacklistRepository;
use App\Repository\CharactersRepository;
use App\Repository\RanksRepository;
use App\Service\NotificationService;
use App\Validation\MemberFields;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inscrire un membre au registre : un nouveau personnage (« Ajouter un membre ») ou, depuis le
 * lot 16, un voyageur déjà sur le site. Pour lui, la même ligne entre dans la guilde : son compte, ses
 * titres et ses stuffs restent. Les règles et le message « Nouveau membre » sont les mêmes.
 */
final class Enrolment
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CharactersRepository $characters,
        private readonly RanksRepository $ranks,
        private readonly BlacklistRepository $blacklist,
        private readonly PseudoRegistry $pseudos,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * @param array<string, mixed> $data pseudo, ankamaPseudo, class, recruitedAt, recruiterId, notes, mules
     * @param Characters|null $traveler l'extérieur recruté
     * @param bool $notTheTraveler « Ce n'est pas lui » : un voyageur qui porte ce pseudo ne bloque pas
     *
     * @throws EnrolmentError
     */
    public function enrol(array $data, ?Characters $traveler = null, bool $notTheTraveler = false): Characters
    {
        // Champs obligatoires du personnage principal : le front les exige, le serveur aussi
        // (un appel direct ou un front défaillant ne doit pas créer un membre incomplet).
        $pseudo = MemberFields::text($data['pseudo'] ?? null) ?? throw EnrolmentError::because('Le pseudo est obligatoire.');
        $ankamaPseudo = MemberFields::text($data['ankamaPseudo'] ?? null) ?? throw EnrolmentError::because('Le pseudo Ankama est obligatoire.');
        $class = MemberFields::className($data['class'] ?? null) ?? throw EnrolmentError::because('La classe est obligatoire et doit être une classe valide.');
        if (empty($data['recruiterId']) || !is_numeric($data['recruiterId'])) {
            throw EnrolmentError::because('Le recruteur est obligatoire.');
        }
        if (empty($data['recruitedAt']) || !is_string($data['recruitedAt'])) {
            throw EnrolmentError::because('La date de recrutement est obligatoire.');
        }
        if ($this->blacklist->matchesPseudo($pseudo) || $this->blacklist->matchesAnkamaPseudo($ankamaPseudo)) {
            throw EnrolmentError::because('Ce personnage est blacklisté.');
        }
        $mules = $this->mules($data['mules'] ?? []);

        // Pseudo unique (personnages et mules, actifs ou archivés) : 409 avec le porteur actuel,
        // pour que le registre propose sa fiche ou sa réintégration.
        $seen = [];
        foreach ([$pseudo, ...array_column($mules, 'pseudo')] as $i => $candidate) {
            $key = mb_strtolower($candidate);
            if (isset($seen[$key])) {
                throw EnrolmentError::because(sprintf('Le pseudo « %s » est saisi deux fois.', $candidate));
            }
            $seen[$key] = true;
            $found = $this->pseudos->find($candidate, ['character' => $traveler?->getId()]);
            $homonym = $i === 0 && $notTheTraveler && $found !== null && $found['kind'] === 'character' && $found['circle'] === Characters::CIRCLE_OUTSIDE;
            if ($found !== null && !$homonym) {
                throw new EnrolmentError(PseudoRegistry::conflict($found), 409);
            }
        }

        $recruiter = $this->characters->find((int) $data['recruiterId']);
        if (!$recruiter || $recruiter->isArchived()) {
            throw EnrolmentError::because('Recruteur introuvable ou archivé.');
        }
        try {
            $recruitedAt = new \DateTime($data['recruitedAt']);
        } catch (\Exception) {
            throw EnrolmentError::because('La date de recrutement est illisible.');
        }
        $now = new \DateTime();
        if ($recruitedAt > $now) {
            throw EnrolmentError::because('La date de recrutement ne peut pas être dans le futur.');
        }
        // Rang d'ancienneté classique (jamais un rang de fonction lead, attribué à part par les Meneurs)
        $rank = $this->ranks->findClassicRankForDays(max(1, (int) $recruitedAt->diff($now)->days))
            ?? throw EnrolmentError::because('Aucun rang ne correspond à cette ancienneté.', 404);

        // userId / isArchived ne viennent jamais du client.
        if ($traveler !== null) {
            $character = $traveler->setPseudo($pseudo)->setClass($class)->joinGuild($rank, $recruitedAt, $ankamaPseudo, $recruiter);
        } else {
            $character = (new Characters())->setPseudo($pseudo)->setAnkamaPseudo($ankamaPseudo)->setClass($class)
                ->setRecruitedAt($recruitedAt)->setRank($rank)->setIsArchived(false)->setRecruiter($recruiter);
            $this->em->persist($character);
        }
        $character->setNotes(is_string($data['notes'] ?? null) ? $data['notes'] : null);
        foreach ($mules as $mule) {
            // Pas de message par mule : elles arrivent avec leur personnage principal.
            $this->em->persist((new Mule())->setPseudo($mule['pseudo'])->setAnkamaPseudo($mule['ankamaPseudo'])
                ->setClass($mule['class'])->setIsArchived(false)->setMainCharacter($character));
        }
        $this->em->flush();
        $this->em->refresh($character); // les mules et le rang, tels qu'en base

        return $character;
    }

    /** « Nouveau membre », une fois l'inscription enregistrée. */
    public function announce(Characters $character): void
    {
        $this->notifications->notify('character_import', $character);
    }

    /** @return list<array{pseudo: string, ankamaPseudo: string, class: string}> */
    private function mules(mixed $rows): array
    {
        if (!is_array($rows)) {
            throw EnrolmentError::because('Le champ "mules" doit être une liste.');
        }
        $mules = [];
        foreach (array_values($rows) as $index => $row) {
            $row = is_array($row) ? $row : [];
            $pseudo = MemberFields::text($row['pseudo'] ?? null);
            $ankama = MemberFields::text($row['ankamaPseudo'] ?? null);
            $class = MemberFields::className($row['class'] ?? null);
            if ($pseudo === null || $ankama === null || $class === null) {
                throw EnrolmentError::because(sprintf('Mule n°%d incomplète : pseudo, pseudo Ankama et classe sont obligatoires.', $index + 1));
            }
            if ($this->blacklist->matchesPseudo($pseudo) || $this->blacklist->matchesAnkamaPseudo($ankama)) {
                throw EnrolmentError::because(sprintf('La mule "%s" est blacklistée.', $pseudo));
            }
            $mules[] = ['pseudo' => $pseudo, 'ankamaPseudo' => $ankama, 'class' => $class];
        }

        return $mules;
    }
}
