<?php

namespace App\Notification;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Draw;
use App\Entity\Events\PotUpdate;
use App\Entity\User;
use App\Events\EventFormat;
use App\Events\PotItems;
use App\Events\EventVocabulary as V;
use App\Service\NotificationService;

/**
 * Les événements sur Discord (spec 12, § 10) : le salon #évènements (webhook n8n `evenements`) et
 * le rappel en message privé (webhook `entraide_dm`, le bot du lot 09). Aucun jeton Discord dans
 * le site : n8n poste.
 *
 * Le salon n'est utilisé que si l'événement le demande (`announce_discord`) ; les rappels que s'il
 * garde ses rappels (`reminders`). Ces deux règles sont vérifiées ici, une fois pour toutes.
 */
final class CommunityEventNotifier
{
    public const CHANNEL = 'evenements';
    private const FOOTER = 'Erebor · Événements';
    /** Le blason de la guilde (frontend/public), à côté du titre d'un événement sans illustration. */
    private const LOGO = '/og-image.png';
    /** Les équipes montrées une à une dans « Annoncer les équipes » (le reste est sur le site). */
    private const TEAM_FIELDS = 12;

    public function __construct(
        private readonly DiscordPublisher $discord,
        private readonly NotificationService $notifications,
        private readonly EventFormat $format,
    ) {
    }

    public function published(CommunityEvent $e): void
    {
        $fields = [['name' => $e->isSkin() ? 'Le concours' : 'Quand', 'value' => EventFormat::when($e), 'inline' => false]];
        if (!$e->isSkin() && $e->getRegistrationClosesAt()) {
            $fields[] = ['name' => 'Inscriptions', 'value' => 'jusqu\'au ' . EventFormat::date($e->getRegistrationClosesAt()), 'inline' => true];
        }
        if ($e->getLocation()) {
            $fields[] = ['name' => 'Rendez-vous', 'value' => $e->getLocation(), 'inline' => true];
        }
        if ($e->isTeam()) {
            $fields[] = ['name' => 'Par équipes', 'value' => self::teamHow($e), 'inline' => false];
        }
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];
        $fields[] = ['name' => 'Points', 'value' => $e->countsForSeason() ? 'Compte pour la saison ' . $e->getSeason() : 'Pour le plaisir', 'inline' => true];

        $this->post($e, 'event_published', [
            'author' => ['name' => 'Nouvel événement · ' . (V::TYPES[$e->getType()] ?? $e->getType())],
            'title' => $e->getTitle(),
            'description' => self::excerpt($e->getDescription()) ?: ($e->getTheme() ? 'Thème : ' . $e->getTheme() : 'Inscris-toi sur le site.'),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], [$this->participate($e), $this->view($e)]);
    }

    /** @param list<\DateTimeImmutable> $slots */
    public function pollOpened(CommunityEvent $e, array $slots, bool $reminder): void
    {
        $this->post($e, $reminder ? 'event_poll_reminder' : 'event_poll_opened', [
            'title' => sprintf('%s : donne tes disponibilités', $e->getTitle()),
            'description' => ($reminder ? 'Pense à répondre au sondage de date !' : 'L\'animateur propose plusieurs créneaux : dis lesquels te vont.')
                . ($e->getPollClosesAt() ? "\nRéponses jusqu'au " . EventFormat::date($e->getPollClosesAt()) . '.' : ''),
            'color' => DiscordPublisher::BLUE,
            'fields' => [['name' => 'Créneaux', 'value' => DiscordPublisher::lines(array_map(fn ($at) => '• ' . ucfirst(EventFormat::date($at)), $slots), 10), 'inline' => false]],
        ], [$this->button($e, 'Répondre au sondage', '#participer'), $this->view($e)]);
    }

    /**
     * Les hausses de la cagnotte des 15 dernières minutes, en un message : des kamas en plus et/ou
     * des objets ajoutés (un objet seul suffit). @param list<PotUpdate> $increases
     */
    public function potIncreased(CommunityEvent $e, array $increases): void
    {
        $gain = array_sum(array_map(fn (PotUpdate $u) => max(0, $u->getKamas() - $u->getPreviousKamas()), $increases));
        $notes = array_values(array_unique(array_filter(array_map(fn (PotUpdate $u) => $u->getNote(), $increases))));
        // Les objets ajoutés sur toute la période : du texte d'avant la première mise à jour à celui d'aujourd'hui.
        $added = PotItems::added($increases[0]->getPreviousItems(), $e->getPotItems());
        $thanks = $notes !== [] ? ' (' . implode(', ', $notes) . ')' : '';

        $lines = [];
        if ($gain > 0) {
            $lines[] = sprintf('+%s%s. Merci !', EventFormat::kamas($gain), $thanks);
        }
        if ($added !== []) {
            $lines[] = sprintf('%s %s%s', count($added) > 1 ? 'Nouveaux objets :' : 'Nouvel objet :', implode(', ', $added), $gain > 0 ? '.' : '. Merci' . $thanks . ' !');
        }
        $fields = [];
        if ($e->getPotItems()) {
            $fields[] = ['name' => 'Dans la cagnotte', 'value' => DiscordPublisher::lines(array_map(fn (string $i) => '• ' . $i, array_map('trim', explode(',', $e->getPotItems()))), 12), 'inline' => false];
        }

        $this->post($e, 'event_pot_increased', [
            'title' => $gain > 0
                ? sprintf('La cagnotte de « %s » passe à %s', $e->getTitle(), EventFormat::kamas($e->getPotKamas()))
                : sprintf('La cagnotte de « %s » s\'enrichit', $e->getTitle()),
            'description' => implode("\n", $lines) ?: 'La cagnotte s\'enrichit. Merci !',
            'color' => DiscordPublisher::GREEN,
            'fields' => array_merge($fields, self::progress($e)['fields'] ?? []),
        ], [$this->participate($e), $this->view($e)]);
    }

    /**
     * À la clôture des inscriptions (et des dons) : le message final de la cagnotte.
     * $count : les inscrits, ou pour un skin les skins déposés.
     */
    public function potFinal(CommunityEvent $e, int $count): void
    {
        $who = $e->isSkin()
            ? sprintf('%d skin%s déposé%s', $count, $count > 1 ? 's' : '', $count > 1 ? 's' : '')
            : sprintf('%d inscrit%s', $count, $count > 1 ? 's' : '');
        $next = $e->isSkin()
            ? ($e->getSkinVoteStartsAt() ? 'Le vote ouvre le ' . EventFormat::date($e->getSkinVoteStartsAt()) . '.' : '')
            : ($e->getStartsAt() ? 'Rendez-vous ' . EventFormat::date($e->getStartsAt()) . '.' : '');
        $this->post($e, 'event_registration_closed', [
            'title' => sprintf('%s : %s', $e->getTitle(), $e->isSkin() ? 'dépôt des skins clos' : 'inscriptions closes'),
            'description' => trim(sprintf("%s. Cagnotte finale : %s.\n%s", $who, $this->pot($e), $next)),
            'color' => DiscordPublisher::GOLD,
        ], [$this->view($e)]);
    }

    public function closingSoon(CommunityEvent $e, \DateTimeImmutable $now): void
    {
        if (!$e->sendsReminders() || $e->getRegistrationClosesAt() === null) {
            return;
        }
        $closes = $e->getRegistrationClosesAt();
        $when = EventFormat::isTomorrow($closes, $now) ? 'demain à ' . EventFormat::hour($closes) : EventFormat::date($closes);
        $this->post($e, 'event_closing_soon', [
            'title' => $e->isSkin()
                ? sprintf('Le dépôt des skins pour « %s » ferme %s', $e->getTitle(), $when)
                : sprintf('Les inscriptions pour « %s » ferment %s', $e->getTitle(), $when),
            'description' => 'Cagnotte : ' . $this->pot($e) . '.',
            'color' => DiscordPublisher::BLUE,
        ], [$this->participate($e), $this->view($e)]);
    }

    public function startingSoon(CommunityEvent $e): void
    {
        if (!$e->sendsReminders()) {
            return;
        }
        $this->post($e, 'event_starting_soon', [
            'title' => sprintf('« %s » commence dans 1 heure', $e->getTitle()),
            'description' => $e->getLocation() ? 'Rendez-vous : ' . $e->getLocation() . '.' : 'À tout à l\'heure !',
            'color' => DiscordPublisher::BLUE,
        ], [$this->view($e)]);
    }

    public function voteOpened(CommunityEvent $e, int $entries): void
    {
        $this->post($e, 'event_vote_opened', [
            'title' => sprintf('Le vote de « %s » est ouvert', $e->getTitle()),
            'description' => sprintf('Jusqu\'au %s : %d skin%s en lice. %d vote%s par membre, pas pour soi.', EventFormat::date($e->getSkinVoteEndsAt() ?? $e->getEndsAt()), $entries, $entries > 1 ? 's' : '', $e->getSkinVotesPerMember(), $e->getSkinVotesPerMember() > 1 ? 's' : ''),
            'color' => DiscordPublisher::GOLD,
        ], [$this->button($e, 'Voter', '#vote'), $this->view($e)]);
    }

    /**
     * Les résultats : le podium (ou les gagnants du tirage), le nombre de participants, la cagnotte.
     *
     * @param list<array{pseudo: string, place: ?int, points: int}> $results
     */
    public function results(CommunityEvent $e, array $results, ?Draw $draw, bool $corrected): void
    {
        $ranked = array_values(array_filter($results, fn ($r) => $r['place'] !== null && $r['place'] <= 3));
        $medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
        $lines = array_map(fn ($r) => sprintf('%s %s · %s', $medals[$r['place']], $r['pseudo'], $e->countsForSeason() ? $r['points'] . ' pts' : EventFormat::place($r['place'])), $ranked);
        if ($draw !== null) {
            array_unshift($lines, sprintf('Numéro tiré : **%d**', $draw->getNumber()));
        }
        $fields = [];
        if ($lines !== []) {
            $fields[] = ['name' => $draw !== null ? 'Tirage' : 'Podium', 'value' => DiscordPublisher::lines($lines, 8), 'inline' => false];
        }
        $fields[] = ['name' => 'Participants', 'value' => (string) count($results), 'inline' => true];
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];

        $this->post($e, $corrected ? 'event_results_corrected' : 'event_results', [
            'title' => sprintf('%s · %s', $corrected ? 'Résultats corrigés' : 'Résultats', $e->getTitle()),
            'description' => $ranked === [] ? 'Merci à tous les participants !' : sprintf('Bravo %s !', implode(', ', array_unique(array_map(fn ($r) => $r['pseudo'], array_filter($ranked, fn ($r) => $r['place'] === 1))))),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], array_filter([
            $this->button($e, 'Voir les résultats', '#resultats'),
            $e->countsForSeason() ? ['label' => 'Le classement de la saison', 'url' => $this->discord->link('/evenements/classement')] : null,
        ]));
    }

    /**
     * « Annoncer les équipes » (tirage au sort, spec 12.1 § 10) : chaque équipe, son capitaine et
     * ses membres.
     *
     * @param list<array{name: string, captain: ?string, members: list<string>}> $teams
     */
    public function teams(CommunityEvent $e, array $teams): void
    {
        $fields = [];
        foreach (array_slice($teams, 0, self::TEAM_FIELDS) as $team) {
            $fields[] = ['name' => $team['name'], 'value' => self::members($team['members'], $team['captain']), 'inline' => true];
        }
        $more = count($teams) - count($fields);
        $this->post($e, 'event_teams', [
            'title' => sprintf('Les équipes de « %s »', $e->getTitle()),
            'description' => sprintf('%d équipe%s tirée%s au sort parmi les présents. 👑 : le capitaine.%s', count($teams), count($teams) > 1 ? 's' : '', count($teams) > 1 ? 's' : '', $more > 0 ? sprintf(' Les %d autres sont sur le site.', $more) : ''),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], [$this->button($e, 'Voir les équipes', '#equipes'), $this->view($e)]);
    }

    /**
     * Les résultats par équipe (spec 12.1 § 10) : le podium des équipes, avec leurs membres.
     *
     * @param list<array{name: string, place: ?int, points: int, members: list<string>, kamasWon: ?int}> $teams
     */
    public function teamResults(CommunityEvent $e, array $teams, ?Draw $draw, int $participants, bool $corrected): void
    {
        $ranked = array_values(array_filter($teams, fn ($t) => $t['place'] !== null && $t['place'] <= 3));
        $medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
        $lines = array_map(fn ($t) => sprintf('%s **%s** · %s%s', $medals[$t['place']], $t['name'], $e->countsForSeason() ? $t['points'] . ' pts chacun' : EventFormat::place($t['place']), $t['kamasWon'] ? ' · ' . EventFormat::kamas($t['kamasWon']) : '') . "\n" . self::members($t['members'], null), $ranked);
        if ($draw !== null) {
            array_unshift($lines, sprintf('Numéro tiré : **%d**', $draw->getNumber()));
        }
        $fields = [];
        if ($lines !== []) {
            $fields[] = ['name' => $draw !== null ? 'Tirage' : 'Podium', 'value' => DiscordPublisher::lines($lines, 8), 'inline' => false];
        }
        $fields[] = ['name' => 'Équipes', 'value' => (string) count($teams), 'inline' => true];
        $fields[] = ['name' => 'Participants', 'value' => (string) $participants, 'inline' => true];
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];
        $winners = array_values(array_unique(array_map(fn ($t) => $t['name'], array_filter($ranked, fn ($t) => $t['place'] === 1))));

        $this->post($e, $corrected ? 'event_results_corrected' : 'event_results', [
            'title' => sprintf('%s · %s', $corrected ? 'Résultats corrigés' : 'Résultats', $e->getTitle()),
            'description' => $winners === [] ? 'Merci à toutes les équipes !' : sprintf('Bravo à %s !', implode(', ', $winners)),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], array_filter([
            $this->button($e, 'Voir les résultats', '#resultats'),
            $e->countsForSeason() ? ['label' => 'Le classement de la saison', 'url' => $this->discord->link('/evenements/classement')] : null,
        ]));
    }

    // ── La course d'orientation (lot 12.2, spec 12.2 § 7) ──────────────────────────────────
    // Pas de message à chaque étape (du flood, et un indice pour les autres) ; rien du parcours
    // avant la publication des résultats, et jamais un mot de passe ni une réponse.

    /** « Top départ ! 7 équipes sont lancées » (ou « 14 coureurs »), avec le lien vers le direct. */
    public function courseStarted(CommunityEvent $e, int $runners): void
    {
        $what = $e->isTeam()
            ? sprintf('%d équipe%s %s lancée%s', $runners, $runners > 1 ? 's' : '', $runners > 1 ? 'sont' : 'est', $runners > 1 ? 's' : '')
            : sprintf('%d coureur%s %s lancé%s', $runners, $runners > 1 ? 's' : '', $runners > 1 ? 'sont' : 'est', $runners > 1 ? 's' : '');
        $this->post($e, 'event_course_started', [
            'author' => ['name' => $e->getTitle()],
            'title' => 'Top départ ! ' . $what,
            'description' => 'Suis la course en direct sur le site.',
            'color' => DiscordPublisher::GREEN,
        ], [$this->button($e, 'Suivre la course', '#course')]);
    }

    /** « RaifQa et Cheaker-Mautin franchissent la ligne d'arrivée en 36:04. » Rien sur le parcours. */
    public function courseArrival(CommunityEvent $e, string $who, bool $plural, string $chrono): void
    {
        $this->post($e, 'event_course_arrival', [
            'author' => ['name' => $e->getTitle()],
            'title' => sprintf('%s %s la ligne d\'arrivée en %s.', $who, $plural ? 'franchissent' : 'franchit', $chrono),
            'color' => DiscordPublisher::GOLD,
        ], [$this->button($e, 'Suivre la course', '#course')]);
    }

    /**
     * Les résultats de la course (ils remplacent `event_results` pour une course) : le message de
     * fin, le classement avec les chronos et les gains, puis le parcours dévoilé s'il l'est.
     *
     * @param list<string> $ranking les lignes du classement, dans l'ordre
     * @param list<string> $route les étapes dévoilées (personnage, lieu, indice), vide sinon
     */
    public function courseResults(CommunityEvent $e, string $message, array $ranking, array $route, bool $corrected): void
    {
        $fields = [];
        if ($ranking !== []) {
            $fields[] = ['name' => 'Classement', 'value' => DiscordPublisher::lines($ranking, 10), 'inline' => false];
        }
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];
        // Le parcours, en 3 blocs au plus (sous les 6 000 caractères d'un embed) ; la suite est sur le site.
        $chunk = [];
        $chunks = [];
        foreach ($route as $line) {
            if ($chunk !== [] && mb_strlen(implode("\n\n", [...$chunk, $line])) > 1000) {
                $chunks[] = $chunk;
                $chunk = [];
            }
            $chunk[] = mb_strlen($line) > 1000 ? mb_substr($line, 0, 999) . '…' : $line;
        }
        if ($chunk !== []) {
            $chunks[] = $chunk;
        }
        foreach (array_slice($chunks, 0, 3) as $i => $lines) {
            $more = $i === 2 && count($chunks) > 3 ? "\n\n… la suite du parcours est sur le site." : '';
            $fields[] = ['name' => $i === 0 ? 'Le parcours dévoilé' : 'Le parcours (suite)', 'value' => implode("\n\n", $lines) . $more, 'inline' => false];
        }

        $this->post($e, $corrected ? 'event_course_results_corrected' : 'event_course_results', [
            'title' => sprintf('%s · %s', $corrected ? 'Résultats corrigés' : 'Résultats', $e->getTitle()),
            'description' => $message,
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], array_filter([
            $this->button($e, 'Voir les résultats', '#resultats'),
            $e->countsForSeason() ? ['label' => 'Le classement de la saison', 'url' => $this->discord->link('/evenements/classement')] : null,
        ]));
    }

    /** « De 2 à 4, crée ton équipe… » : la taille et comment s'inscrire. */
    public static function teamHow(CommunityEvent $e): string
    {
        $size = $e->getTeamMin() === $e->getTeamMax()
            ? sprintf('Par équipes de %d', $e->getTeamMax())
            : sprintf('Par équipes de %d à %d', $e->getTeamMin(), $e->getTeamMax());

        return $e->isDrawTeams()
            ? $size . ', tirées au sort parmi les présents : inscris-toi seul, les équipes seront annoncées le jour J.'
            : $size . ' : crée ton équipe et invite tes coéquipiers, ou rejoins une équipe ouverte, sur le site.';
    }

    /** @param list<string> $members */
    private static function members(array $members, ?string $captain): string
    {
        return DiscordPublisher::lines(array_map(fn (string $m) => ($m === $captain ? '👑 ' : '• ') . $m, $members), 8, 300) ?: '—';
    }

    public function cancelled(CommunityEvent $e): void
    {
        $this->post($e, 'event_cancelled', [
            'title' => sprintf('« %s » est annulé', $e->getTitle()),
            'description' => 'Raison : ' . ($e->getCancelReason() ?? '—'),
            'color' => DiscordPublisher::RED,
        ], [['label' => 'Les autres événements', 'url' => $this->discord->link('/evenements')]], DiscordCard::BORDEAUX);
    }

    /**
     * Le rappel en message privé, une heure avant (spec 12, § 10), par le bot du lot 09. L'appelant
     * vérifie Discord relié, présence sur le serveur et `dm_reminders`.
     */
    public function remind(CommunityEvent $e, User $to): void
    {
        if ($to->getDiscordId() === null || $e->getStartsAt() === null || !$e->sendsReminders()) {
            return;
        }
        $link = $this->discord->link(EventFormat::link($e));
        $lines = [ucfirst(EventFormat::date($e->getStartsAt()))];
        if ($e->getLocation()) {
            $lines[] = 'Rendez-vous : ' . $e->getLocation();
        }
        if ($link !== null) {
            $lines[] = sprintf('[Voir l\'événement sur %s](%s)', parse_url($link, PHP_URL_HOST) ?: 'le site', $link);
        }
        $embed = [
            'title' => sprintf('⏰ %s, dans 1 heure', $e->getTitle()),
            'description' => implode("\n", $lines),
            'color' => DiscordPublisher::BLUE,
        ] + $this->image($e);
        $message = $this->discord->message('community_event_reminder', $embed, [
            'type' => 'event',
            'eventId' => $e->getId(),
            'userId' => $to->getId(),
            'startsAt' => $e->getStartsAt()->format(\DATE_ATOM),
        ], EventFormat::link($e), self::FOOTER);
        $message['discord'] = $this->card($e, $message['embeds'][0], [$this->view($e)]);

        $this->notifications->notify(EntraideNotifier::DM_CHANNEL, ['event' => $message['event'], 'type' => 'event', 'discordId' => $to->getDiscordId()] + $message);
    }

    /**
     * Un message du salon : l'embed classique (illustration en grand à chaque fois) et, dans
     * `discord`, le même message en Components V2 avec ses boutons, que n8n poste tel quel.
     *
     * @param list<array{label: string, url: ?string}> $buttons
     */
    private function post(CommunityEvent $e, string $event, array $embed, array $buttons, int $accent = DiscordCard::GOLD): void
    {
        if (!$e->announcesOnDiscord()) {
            return;
        }
        $message = $this->discord->message($event, $embed + $this->image($e), [
            'eventId' => $e->getId(),
            'slug' => $e->getSlug(),
            'type' => $e->getType(),
            'title' => $e->getTitle(),
            'startsAt' => $e->getStartsAt()?->format(\DATE_ATOM),
            'potKamas' => $e->getPotKamas(),
        ], EventFormat::link($e), self::FOOTER);
        $message['discord'] = $this->card($e, $message['embeds'][0], $buttons, $accent);

        $this->notifications->notify(self::CHANNEL, $message);
    }

    /** @param list<array{label: string, url: ?string}> $buttons */
    private function card(CommunityEvent $e, array $embed, array $buttons, int $accent = DiscordCard::GOLD): array
    {
        return DiscordCard::fromEmbed($embed, $this->imageUrl($e), array_values($buttons), $accent, $this->discord->link(self::LOGO));
    }

    /** Le bouton principal : s'inscrire, ou déposer son skin pour un concours. */
    private function participate(CommunityEvent $e): array
    {
        return $this->button($e, $e->isSkin() ? 'Déposer mon skin' : 'S\'inscrire', '#participer');
    }

    private function view(CommunityEvent $e): array
    {
        return $this->button($e, 'Voir l\'événement');
    }

    /** Un bouton vers la page de l'événement ; l'ancre y amène au bon endroit (EventView). */
    private function button(CommunityEvent $e, string $label, string $anchor = ''): array
    {
        return ['label' => $label, 'url' => $this->discord->link(EventFormat::link($e) . $anchor)];
    }

    private function pot(CommunityEvent $e): string
    {
        $text = $e->getPotKamas() > 0 ? EventFormat::kamas($e->getPotKamas()) : 'à venir';
        if ($e->getPotItems()) {
            $text .= ' + ' . $e->getPotItems();
        }

        return $text . ($e->getPotGoalKamas() ? ' (objectif ' . EventFormat::kamas($e->getPotGoalKamas()) . ')' : '');
    }

    private static function progress(CommunityEvent $e): array
    {
        $goal = $e->getPotGoalKamas();
        if (!$goal) {
            return [];
        }
        $pct = min(100, (int) floor($e->getPotKamas() * 100 / $goal));

        return ['fields' => [['name' => 'Objectif', 'value' => sprintf('%s · %d %%', EventFormat::kamas($goal), $pct), 'inline' => false]]];
    }

    /** L'illustration en grand dans l'embed (sinon rien : une adresse invalide fait refuser le message). */
    private function image(CommunityEvent $e): array
    {
        $url = $this->imageUrl($e);

        return $url !== null ? ['image' => ['url' => $url]] : [];
    }

    private function imageUrl(CommunityEvent $e): ?string
    {
        $image = $this->format->image($e);

        return $image === null ? null : (preg_match('#^https?://#', $image) ? $image : $this->discord->link($image));
    }

    private static function excerpt(?string $markdown): ?string
    {
        if ($markdown === null) {
            return null;
        }
        $text = trim($markdown);

        return mb_strlen($text) > 600 ? mb_substr($text, 0, 599) . '…' : $text;
    }
}
