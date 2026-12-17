<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\Events\TeamInvite;
use App\Entity\User;
use App\Notification\DisplayNames;

/**
 * La cloche des équipes (lot 12.1, spec 12.1 § 10), écrite dans la transaction de l'action qu'elle
 * annonce, comme le reste de la cloche des événements :
 *
 * - invitation reçue (l'invité) ; acceptée ou refusée (le capitaine) ;
 * - membre parti (le capitaine) ou retiré (le membre retiré) ;
 * - capitaine nommé (le nouveau capitaine) ;
 * - équipe sous le minimum, la veille de la clôture (le capitaine, EventDeadlines) ;
 * - équipes tirées : à l'annonce, chaque membre ; ensuite, seulement les membres d'une équipe
 *   qui change ;
 * - équipe dissoute (ses membres) ;
 * - les résultats restent `EVENT_RESULTS` (EventAnnouncements).
 *
 * Personne n'est prévenu de sa propre action.
 */
final class TeamNotifications
{
    public const INVITE = 'EVENT_TEAM_INVITE';
    public const ANSWER = 'EVENT_TEAM_ANSWER';
    public const LEFT = 'EVENT_TEAM_LEFT';
    public const CAPTAIN = 'EVENT_TEAM_CAPTAIN';
    public const SHORT = 'EVENT_TEAM_SHORT';
    public const DRAWN = 'EVENT_TEAMS_DRAWN';
    public const DISSOLVED = 'EVENT_TEAM_DISSOLVED';

    public const HOW_LEFT = 'left';
    public const HOW_CAPTAIN = 'captain';
    public const HOW_ADMIN = 'admin';

    public function __construct(
        private readonly EventSiteNotifications $bell,
        private readonly TeamRoster $roster,
        private readonly DisplayNames $names,
    ) {
    }

    public function invited(TeamInvite $invite): void
    {
        $team = $invite->getTeam();
        $by = $invite->getInvitedBy();
        $this->send($invite->getUser(), self::INVITE, $team, sprintf(
            '%s t\'invite dans « %s » pour « %s » : accepte ou refuse sur la page',
            $by !== null ? $this->names->of($by) : 'Un capitaine',
            $this->name($team),
            $team->getEvent()->getTitle(),
        ), ['inviteId' => $invite->getId()]);
    }

    public function answered(TeamInvite $invite): void
    {
        $team = $invite->getTeam();
        $captain = $team->getCaptain();
        if ($captain === null || $captain->getId() === $invite->getUser()->getId()) {
            return;
        }
        $this->send($captain, self::ANSWER, $team, sprintf(
            '%s %s ton invitation dans « %s »',
            $this->names->of($invite->getUser()),
            $invite->getAccepted() === true ? 'a accepté' : 'a refusé',
            $this->name($team),
        ), ['accepted' => $invite->getAccepted() === true]);
    }

    /** Un membre rejoint une équipe ouverte : le capitaine est prévenu. */
    public function joined(Team $team, User $member): void
    {
        $captain = $team->getCaptain();
        if ($captain === null || $captain->getId() === $member->getId()) {
            return;
        }
        $this->send($captain, self::ANSWER, $team, sprintf('%s a rejoint « %s »', $this->names->of($member), $this->name($team)));
    }

    /**
     * Après TeamRoster::detach (le membre est désinscrit) : qui doit le savoir.
     *
     * - `left` : il est parti ; le capitaine est prévenu (ou le nouveau capitaine) ;
     * - `captain` : son capitaine l'a retiré ; lui seul est prévenu ;
     * - `admin` : l'animateur l'a retiré ; lui et son capitaine sont prévenus.
     *
     * @param array{team: ?Team, captain: ?User, dissolved: bool} $detached
     * @param string $name le nom de l'équipe avant le départ (dissoute, elle perd son capitaine)
     */
    public function departed(array $detached, User $member, string $name, string $how): void
    {
        $team = $detached['team'];
        if ($team === null) {
            return;
        }
        if ($how !== self::HOW_LEFT) {
            $this->send($member, self::LEFT, $team, sprintf('Tu n\'es plus dans « %s » pour « %s »', $name, $team->getEvent()->getTitle()));
        }
        $captain = $team->getCaptain();
        if ($detached['dissolved'] || $captain === null || $how === self::HOW_CAPTAIN) {
            return;
        }
        $pseudo = $this->names->of($member);
        $what = $how === self::HOW_LEFT ? 'a quitté' : 'n\'est plus dans';
        if ($detached['captain'] !== null) {
            $this->send($captain, self::CAPTAIN, $team, sprintf('%s %s « %s » : tu en es le capitaine', $pseudo, $what, $name));

            return;
        }
        $this->send($captain, self::LEFT, $team, sprintf('%s %s « %s »', $pseudo, $what, $name));
    }

    public function captainNamed(Team $team, ?User $by): void
    {
        $captain = $team->getCaptain();
        if ($captain === null || ($by !== null && $captain->getId() === $by->getId())) {
            return;
        }
        $this->send($captain, self::CAPTAIN, $team, sprintf('Tu es le capitaine de « %s » pour « %s »', $this->name($team), $team->getEvent()->getTitle()));
    }

    /** La veille de la clôture : il manque des coéquipiers. */
    public function short(Team $team, int $missing): void
    {
        $captain = $team->getCaptain();
        $closes = $team->getEvent()->getRegistrationClosesAt();
        if ($captain === null || $closes === null) {
            return;
        }
        $this->send($captain, self::SHORT, $team, sprintf(
            'Il manque %d coéquipier%s à « %s » avant la clôture, %s : invite ou ouvre ton équipe',
            $missing,
            $missing > 1 ? 's' : '',
            $this->name($team),
            EventFormat::date($closes),
        ), ['missing' => $missing]);
    }

    /** « Annoncer les équipes » : chaque membre de chaque équipe. */
    public function drawn(CommunityEvent $e): void
    {
        foreach ($this->roster->teams($e) as $team) {
            $this->teamChanged($team, false);
        }
    }

    /** Après l'annonce, une équipe tirée qui change : ses membres. */
    public function teamChanged(Team $team, bool $changed = true): void
    {
        $members = $this->roster->members($team);
        $names = array_map(fn (Registration $r) => $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser()), $members);
        foreach ($members as $i => $registration) {
            $others = array_values(array_diff_key($names, [$i => true]));
            $this->send($registration->getUser(), self::DRAWN, $team, sprintf(
                '%s « %s » : tu es dans « %s »%s%s',
                $changed ? 'Ton équipe change pour' : 'Les équipes sont tirées pour',
                $team->getEvent()->getTitle(),
                $this->name($team),
                $others !== [] ? ' avec ' . self::join($others) : '',
                $team->isCaptain($registration->getUser()) ? ', dont tu es le capitaine' : '',
            ));
        }
    }

    /** Une équipe tirée qui perd un membre après l'annonce : il n'en fait plus partie. */
    public function unplaced(Registration $registration, Team $from): void
    {
        $this->send($registration->getUser(), self::DRAWN, $from, sprintf(
            'Ton équipe change pour « %s » : tu n\'es plus dans « %s », l\'animateur te place',
            $from->getEvent()->getTitle(),
            $this->name($from),
        ));
    }

    /**
     * @param list<User> $members
     * @param string $name le nom avant la dissolution
     */
    public function dissolved(Team $team, string $name, array $members): void
    {
        foreach ($members as $member) {
            $this->send($member, self::DISSOLVED, $team, sprintf(
                '« %s » est dissoute : tu restes inscrit à « %s », l\'animateur te place dans une équipe',
                $name,
                $team->getEvent()->getTitle(),
            ));
        }
    }

    /** Le nom affiché d'une équipe (« L'équipe de X » sans nom). */
    public function name(Team $team): string
    {
        return TeamRoster::label($team, $team->getCaptain() !== null ? $this->names->of($team->getCaptain()) : null);
    }

    /** @param list<string> $names « A », « A et B », « A, B et C » */
    public static function join(array $names): string
    {
        if (count($names) <= 1) {
            return implode('', $names);
        }
        $last = array_pop($names);

        return implode(', ', $names) . ' et ' . $last;
    }

    private function send(User $to, string $type, Team $team, string $text, array $extra = []): void
    {
        $this->bell->send($to, $type, $team->getEvent(), $text, ['teamId' => $team->getId()] + $extra);
    }
}
