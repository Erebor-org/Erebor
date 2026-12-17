<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseRunner;
use App\Entity\Events\CourseStep;
use App\Entity\Events\PotUpdate;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Notification\CommunityEventNotifier;
use App\Notification\DisplayNames;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce que la course d'orientation annonce (lot 12.2, spec 12.2 § 7).
 *
 * - **La cloche** (écrite sous le verrou, avec l'action) : « tu tiens l'étape n » au donneur, le
 *   top départ aux coureurs et aux donneurs, le message de l'animateur aux coureurs. Les résultats
 *   gardent la cloche du lot 12 (EventAnnouncements::closed).
 * - **Le journal** : `course.started`, `course.finished`.
 * - **Discord** (#évènements, appelé après la transaction) : le top départ, chaque arrivée, puis à la
 *   publication le message de fin, le classement et le parcours dévoilé.
 *
 * Rien ne part avec un mot de passe, une réponse, ni un indice avant la publication.
 */
final class CourseAnnouncements
{
    public const HOLDER = 'EVENT_COURSE_HOLDER';
    public const START = 'EVENT_COURSE_START';
    public const MESSAGE = 'EVENT_COURSE_MESSAGE';

    private const MEDALS = [1 => '🥇', 2 => '🥈', 3 => '🥉'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CourseQueries $queries,
        private readonly EventSiteNotifications $bell,
        private readonly EventJournal $journal,
        private readonly CommunityEventNotifier $discord,
        private readonly DisplayNames $names,
    ) {
    }

    // ── La cloche et le journal (sous le verrou) ────────────────────────────────────────────

    /** Un nouveau donneur : « Tu tiens l'étape 2 (Paranoia) », vers « Ma station ». */
    public function holderNamed(CourseStep $step): void
    {
        $e = $step->getEvent();
        $this->bell->send($step->getHolder(), self::HOLDER, $e, sprintf(
            'Tu tiens l\'étape %d (%s) de « %s » : ta station t\'attend',
            $step->getPosition(),
            $step->getCharacterName(),
            $e->getTitle(),
        ), ['stepId' => $step->getId()], EventFormat::link($e) . '/station');
    }

    /** @param list<CourseRunner> $runners */
    public function started(CommunityEvent $e, array $runners, User $by): void
    {
        foreach ($runners as $runner) {
            foreach ($this->queries->members($runner) as $registration) {
                $this->bell->send($registration->getUser(), self::START, $e, sprintf('Top départ de « %s » : ta course commence !', $e->getTitle()), [], EventFormat::link($e) . '#ma-course');
            }
        }
        $holders = [];
        foreach ($this->queries->steps($e) as $step) {
            $holders[$step->getHolder()->getId()] = $step->getHolder();
        }
        foreach ($holders as $holder) {
            $this->bell->send($holder, self::START, $e, sprintf('Top départ de « %s » : les coureurs arrivent à ta station', $e->getTitle()), [], EventFormat::link($e) . '/station');
        }
        $this->journal->write($e, GuildEvent::COURSE_STARTED, $by, ['runners' => count($runners), 'runnersText' => self::runnersText($e, count($runners))], $this->journal->hostOr($e, $by));
    }

    public function message(CommunityEvent $e, string $text): void
    {
        foreach ($this->queries->runners($e) as $runner) {
            if (!$runner->isRunning()) {
                continue;
            }
            foreach ($this->queries->members($runner) as $registration) {
                $this->bell->send($registration->getUser(), self::MESSAGE, $e, sprintf('« %s » : %s', $e->getTitle(), $text), [], EventFormat::link($e) . '#ma-course');
            }
        }
    }

    public function finished(CommunityEvent $e, User $by): void
    {
        $this->journal->write($e, GuildEvent::COURSE_FINISHED, $by, [], $this->journal->hostOr($e, $by));
    }

    // ── Discord (après la transaction) ──────────────────────────────────────────────────────

    public function startedOnDiscord(CommunityEvent $e, int $runners): void
    {
        $this->discord->courseStarted($e, $runners);
    }

    public function arrival(CommunityEvent $e, CourseRunner $runner): void
    {
        if ($runner->getFinishedAt() === null || $e->getCourseStartedAt() === null) {
            return;
        }
        $names = array_map(fn (Registration $r) => $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser()), $this->queries->members($runner));
        if ($names === []) {
            $names = [$runner->getTeam() !== null ? TeamRoster::label($runner->getTeam(), null) : EventPeople::FORMER];
        }
        $chrono = $runner->getFinishedAt()->getTimestamp() - $e->getCourseStartedAt()->getTimestamp();
        $this->discord->courseArrival($e, self::join($names), count($names) > 1, CourseRanking::chronoText(max(0, $chrono)));
    }

    /**
     * Les résultats publiés : le message de fin (celui de l'animateur, sinon celui préparé ici),
     * le classement des résultats saisis avec les chronos de la course, le parcours s'il est dévoilé.
     *
     * @param list<Result> $results
     */
    public function results(CommunityEvent $e, array $results, bool $corrected): void
    {
        $steps = $this->queries->steps($e);
        $chronos = [];
        foreach ($this->queries->ranking($e) as $row) {
            $key = $row['runner']->getTeam() !== null ? 't' . $row['runner']->getTeam()->getId() : 'u' . $row['runner']->getUser()?->getId();
            $chronos[$key] = $row['chrono'] !== null
                ? CourseRanking::chronoText($row['chrono'])
                : ($row['runner']->isAbandoned() ? 'abandon' : sprintf('%d étape%s sur %d', $row['validated'], $row['validated'] > 1 ? 's' : '', count($steps)));
        }

        $rows = [];
        foreach ($results as $r) {
            if ($r->getUser() === null || $r->getPlace() === null) {
                continue;
            }
            $team = $r->getTeam();
            $key = $team !== null ? 't' . $team->getId() : 'u' . $r->getUser()->getId();
            $pseudo = $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser());
            $rows[$key] ??= [
                'place' => $r->getPlace(),
                'name' => $team !== null ? null : $pseudo,
                'team' => $team,
                'members' => [],
                'kamas' => $team !== null ? $team->getKamasWon() : $r->getKamasWon(),
            ];
            $rows[$key]['members'][] = $pseudo;
        }
        uasort($rows, fn ($a, $b) => $a['place'] <=> $b['place']);
        $lines = [];
        foreach ($rows as $key => $row) {
            $name = $row['team'] !== null
                ? sprintf('**%s** (%s)', TeamRoster::label($row['team'], null), implode(', ', $row['members']))
                : '**' . $row['name'] . '**';
            $lines[] = trim(sprintf('%s %s · %s%s',
                self::MEDALS[$row['place']] ?? EventFormat::place($row['place'], $row['team'] !== null),
                $name,
                $chronos[$key] ?? '—',
                $row['kamas'] ? ' · ' . EventFormat::kamas($row['kamas']) : '',
            ));
        }

        $route = [];
        if ($e->isCourseRevealed()) {
            foreach ($steps as $step) {
                $where = array_filter([
                    $step->getPlace(),
                    $step->getMapX() !== null ? sprintf('[%d, %d]', $step->getMapX(), $step->getMapY()) : null,
                ]);
                $route[] = sprintf('**%d. %s**%s', $step->getPosition(), $step->getCharacterName(), $where !== [] ? ' · 📍 ' . implode(' ', $where) : '')
                    . ($step->getClue() !== null ? "\n> " . str_replace("\n", "\n> ", $step->getClue()) : '');
            }
        }

        $this->discord->courseResults($e, $e->getCourseEndMessage() ?? $this->defaultEndMessage($e), $lines, $route, $corrected);
    }

    /**
     * Le message de fin préparé par le serveur, que l'animateur modifie dans Résultats : merci aux
     * coureurs, aux donneurs des étapes (les co-organisateurs) et aux donateurs de la cagnotte.
     */
    public function defaultEndMessage(CommunityEvent $e): string
    {
        $holders = [];
        foreach ($this->queries->steps($e) as $step) {
            if ($step->getHolder() !== null) {
                $holders[$step->getHolder()->getId()] = $this->names->of($step->getHolder());
            }
        }
        $donors = array_values(array_unique(array_filter(array_map(
            fn (PotUpdate $u) => $u->getNote() !== null ? trim($u->getNote()) : null,
            $this->em->getRepository(PotUpdate::class)->findBy(['event' => $e], ['id' => 'ASC']),
        ))));

        $text = sprintf('Merci à %s d\'avoir couru « %s » !', $e->isTeam() ? 'toutes les équipes' : 'tous les coureurs', $e->getTitle());
        if ($holders !== []) {
            $text .= sprintf(' Merci aussi à %s, qui %s les étapes', self::join(array_values($holders)), count($holders) > 1 ? 'tenaient' : 'tenait');
            $text .= $donors !== [] ? sprintf(', et aux donateurs de la cagnotte : %s.', implode(', ', $donors)) : '.';
        } elseif ($donors !== []) {
            $text .= sprintf(' Merci aux donateurs de la cagnotte : %s.', implode(', ', $donors));
        }

        return mb_substr($text, 0, EventVocabulary::COURSE_END_MESSAGE_MAX);
    }

    public static function runnersText(CommunityEvent $e, int $n): string
    {
        return $e->isTeam()
            ? sprintf('%d équipe%s', $n, $n > 1 ? 's' : '')
            : sprintf('%d coureur%s', $n, $n > 1 ? 's' : '');
    }

    /** @param list<string> $names « A », « A et B », « A, B et C » */
    private static function join(array $names): string
    {
        if (count($names) < 2) {
            return implode('', $names);
        }
        $last = array_pop($names);

        return implode(', ', $names) . ' et ' . $last;
    }
}
