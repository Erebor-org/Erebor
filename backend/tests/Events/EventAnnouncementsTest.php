<?php

namespace App\Tests\Events;

use App\Entity\Events\Registration;
use App\Events\EventSiteNotifications as Bell;
use App\Events\EventVocabulary as V;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 12, étape 3 : ce que les actions de l'animateur annoncent (spec 12, § 10) : le salon
 * #évènements (webhook n8n « evenements »), la cloche et le journal de la guilde.
 */
class EventAnnouncementsTest extends EventsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    /** @return list<array> les messages du salon #évènements */
    private function channel(): array
    {
        return HttpRecorder::sentTo('/webhook/evenements');
    }

    /** @return list<array{type: string, pseudo: string, payload: array}> */
    private function journal(): array
    {
        return array_map(fn ($r) => ['type' => $r['type'], 'pseudo' => $r['character_pseudo'], 'payload' => json_decode($r['payload'], true)], $this->em->getConnection()->fetchAllAssociative(
            "SELECT type, character_pseudo, payload FROM guild_event WHERE type LIKE 'event.%' ORDER BY id",
        ));
    }

    /** @return list<string> les textes d'un bloc Components V2, sections comprises */
    private static function texts(array $component): array
    {
        $own = $component['type'] === 10 ? [$component['content']] : [];

        return array_merge($own, ...array_map(self::texts(...), $component['components'] ?? []));
    }

    /** @return list<array> les boutons d'un bloc Components V2 */
    private static function buttons(array $component): array
    {
        $own = $component['type'] === 2 ? [$component] : [];

        return array_merge($own, ...array_map(self::buttons(...), $component['components'] ?? []));
    }

    private static function last(array $list): ?array
    {
        return $list === [] ? null : $list[array_key_last($list)];
    }

    private function draft(array $extra = []): array
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $created = $this->requestAs($animator, 'POST', '/admin/events', $extra + [
            'type' => V::QUIZ,
            'title' => 'Quiz de Noël',
            'location' => 'Taverne d\'Astrub',
            'startsAt' => '2026-12-20T21:00',
            'endsAt' => '2026-12-20T22:00',
            'registrationClosesAt' => '2026-12-19T18:30',
        ]);

        return [$animator, $created['id'], $created['slug']];
    }

    public function testPublishingAnnouncesAndWritesTheJournal(): void
    {
        [$animator, $id] = $this->draft(['potGoalKamas' => 5_000_000]);
        $this->requestAs($animator, 'POST', "/admin/events/$id/publish");
        $this->assertSame(200, $this->status());

        $sent = $this->channel();
        $this->assertSame(['event_published'], array_column($sent, 'event'));
        $embed = $sent[0]['embeds'][0];
        $this->assertSame('Quiz de Noël', $embed['title']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertSame('Dimanche 20 décembre à 21 h', $fields['Quand']);
        $this->assertSame('jusqu\'au samedi 19 décembre à 18 h 30', $fields['Inscriptions']);
        $this->assertSame('Taverne d\'Astrub', $fields['Rendez-vous']);
        $this->assertSame([$id, 'quiz-de-noel'], [$sent[0]['data']['eventId'], $sent[0]['data']['slug']]);

        // La même annonce en Components V2 pour n8n : liseré or, titre lien, boutons vers la page.
        $card = $sent[0]['discord'];
        $this->assertSame(1 << 15, $card['flags']);
        $this->assertSame(['parse' => []], $card['allowed_mentions']);
        $block = $card['components'][0];
        $this->assertSame([17, 0xD4A648], [$block['type'], $block['accent_color']]);
        $texts = implode("\n", self::texts($block));
        $this->assertStringContainsString("-# Nouvel événement · Quiz\n## [Quiz de Noël](https://erebor-dofus.fr/evenements/quiz-de-noel)", $texts);
        $this->assertStringContainsString('**Rendez-vous** · Taverne d\'Astrub', $texts);
        $this->assertSame([
            ['type' => 2, 'style' => 5, 'label' => 'S\'inscrire', 'url' => 'https://erebor-dofus.fr/evenements/quiz-de-noel#participer'],
            ['type' => 2, 'style' => 5, 'label' => 'Voir l\'événement', 'url' => 'https://erebor-dofus.fr/evenements/quiz-de-noel'],
        ], self::buttons($block));

        $journal = $this->journal();
        $this->assertSame([['event.published', 'Faldor']], array_map(fn ($j) => [$j['type'], $j['pseudo']], $journal));
        $this->assertSame('Quiz de Noël', $journal[0]['payload']['title']);
    }

    public function testNoChannelMessageWhenTheEventIsNotAnnounced(): void
    {
        [$animator, $id] = $this->draft(['announceDiscord' => false]);
        $this->requestAs($animator, 'POST', "/admin/events/$id/publish");
        $this->assertSame(200, $this->status());
        $this->assertSame([], $this->channel());
        $this->assertCount(1, $this->journal(), 'le journal, toujours');
    }

    public function testThePollItsReminderAndTheChosenSlot(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->requestAs($animator, 'POST', '/admin/events', ['type' => V::ORIENTATION, 'title' => 'Course d\'orientation à Bonta']);
        $id = $e['id'];
        $this->requestAs($animator, 'POST', "/admin/events/$id/poll/remind");
        $this->assertSame(422, $this->status(), 'pas de sondage ouvert');
        $this->requestAs($animator, 'POST', "/admin/events/$id/poll-slots", ['startsAt' => '2026-12-27T21:00']);
        $slots = array_column($this->requestAs($animator, 'POST', "/admin/events/$id/poll-slots", ['startsAt' => '2026-12-28T20:30'])['poll']['slots'], 'id');
        $this->requestAs($animator, 'POST', "/admin/events/$id/open-poll", ['pollClosesAt' => '2026-12-24T12:00']);
        $this->requestAs($animator, 'POST', "/admin/events/$id/poll/remind");
        $this->assertSame(200, $this->status());

        $sent = $this->channel();
        $this->assertSame(['event_poll_opened', 'event_poll_reminder'], array_column($sent, 'event'));
        $this->assertSame("• Dimanche 27 décembre à 21 h\n• Lundi 28 décembre à 20 h 30", $sent[0]['embeds'][0]['fields'][0]['value']);

        $ondine = $this->member('Ondine');
        $quiet = $this->member('Pervenche');
        $this->requestAs($ondine, 'PUT', '/events/' . $e['slug'] . "/poll/{$slots[0]}", ['answer' => 'NO']);
        $this->requestAs($animator, 'POST', "/admin/events/$id/poll/choose/{$slots[1]}");
        $this->assertSame(200, $this->status());

        $this->assertSame([Bell::DATE_CHOSEN], array_column($this->bell($ondine), 'type'), 'qui a répondu, quelle que soit sa réponse');
        $this->assertSame('« Course d\'orientation à Bonta » aura lieu lundi 28 décembre à 20 h 30', $this->bell($ondine)[0]['text']);
        $this->assertSame([], $this->bell($quiet));
        $this->assertSame('event_published', self::last($this->channel())['event'] ?? null);
    }

    public function testCancellingRingsEveryoneConcerned(): void
    {
        [$animator, $id] = $this->draft(['capacity' => 1]);
        $this->requestAs($animator, 'POST', "/admin/events/$id/publish");
        $azkar = $this->member('Azkar');
        $brumaire = $this->member('Brumaire');
        $outsider = $this->member('Corbalt');
        $slug = $this->requestAs($animator, 'GET', "/admin/events/$id")['slug'];
        $this->requestAs($azkar, 'POST', "/events/$slug/registration", []);
        $this->requestAs($brumaire, 'POST', "/events/$slug/registration", []);
        $this->assertSame(V::WAITLIST, $this->em->getRepository(Registration::class)->findOneBy(['user' => $brumaire->getId()])?->getStatus());
        HttpRecorder::reset();

        $this->requestAs($animator, 'POST', "/admin/events/$id/cancel", ['reason' => 'Maintenance du jeu']);
        $this->assertSame(200, $this->status());
        foreach ([$azkar, $brumaire] as $m) {
            $this->assertSame([Bell::CANCELLED], array_column($this->bell($m), 'type'));
        }
        $this->assertSame('« Quiz de Noël » est annulé : Maintenance du jeu', $this->bell($azkar)[0]['text']);
        $this->assertSame([], $this->bell($outsider));
        $this->assertSame(['event_cancelled'], array_column($this->channel(), 'event'));
        $this->assertSame('Raison : Maintenance du jeu', $this->channel()[0]['embeds'][0]['description']);
        $this->assertSame(['event.published', 'event.cancelled'], array_column($this->journal(), 'type'));
    }

    public function testResultsRingEachParticipantThenACorrectionIsAnnounced(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::QUIZ, ['setHost' => $animator]);
        $members = [];
        foreach (['Azkar', 'Brumaire', 'Corbalt'] as $pseudo) {
            $members[$pseudo] = $this->member($pseudo);
            $this->requestAs($members[$pseudo], 'POST', '/events/' . $e->getSlug() . '/registration', []);
        }
        $this->travel('2026-12-20 22:30');
        $place = fn (array $order) => ['results' => array_map(fn ($pseudo, $i) => ['userId' => $members[$pseudo]->getId(), 'place' => $i === null ? null : $i + 1], array_keys($order), array_values($order))];
        $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/results', $place(['Azkar' => 0, 'Brumaire' => 1, 'Corbalt' => null]));
        $this->assertSame(200, $this->status());
        HttpRecorder::reset();

        $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/close');
        $this->assertSame(200, $this->status());
        $this->assertSame('Résultats de « Événement QUIZ » : tu es 1ᵉʳ (30 pts)', $this->bell($members['Azkar'])[0]['text']);
        $this->assertSame('Résultats de « Événement QUIZ » : tu es 2ᵉ (23 pts)', $this->bell($members['Brumaire'])[0]['text']);
        $this->assertSame('Résultats de « Événement QUIZ » : merci de ta participation (5 pts)', $this->bell($members['Corbalt'])[0]['text']);

        $sent = $this->channel();
        $this->assertSame(['event_results'], array_column($sent, 'event'));
        $this->assertSame('Bravo Azkar !', $sent[0]['embeds'][0]['description']);
        $this->assertSame("🥇 Azkar · 30 pts\n🥈 Brumaire · 23 pts", $sent[0]['embeds'][0]['fields'][0]['value']);
        $closed = $this->journal()[0];
        $this->assertSame(['event.closed', 'Azkar', true, ['Azkar']], [$closed['type'], $closed['pseudo'], $closed['payload']['won'], $closed['payload']['winners']]);

        // Correction : rouvrir, inverser, republier.
        $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/reopen');
        $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/results', $place(['Brumaire' => 0, 'Azkar' => 1, 'Corbalt' => null]));
        $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/close');
        $this->assertSame(200, $this->status());
        $this->assertSame('event_results_corrected', self::last($this->channel())['event'] ?? null);
        $this->assertStringStartsWith('Résultats corrigés · ', self::last($this->channel())['embeds'][0]['title']);
        $this->assertSame('Résultats corrigés de « Événement QUIZ » : tu es 1ᵉʳ (30 pts)', self::last($this->bell($members['Brumaire']))['text'] ?? null);
        $this->assertSame(['Azkar', 'Brumaire'], array_column(array_values(array_filter($this->journal(), fn ($j) => $j['type'] === 'event.closed')), 'pseudo'));
    }
}
