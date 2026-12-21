<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\CourseAnnouncements as Bell;
use App\Events\EventVocabulary as V;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 12.2, étape 3 : ce que la course annonce (spec 12.2 § 7). Le salon #évènements (webhook n8n
 * « evenements ») : top départ, chaque arrivée, puis à la publication le message de fin, le
 * classement et le parcours dévoilé. La cloche : donneur, top départ, message. Le journal :
 * `course.started`, `course.finished`. Et rien ne fuit sur Discord.
 */
class CourseAnnouncementsTest extends EventsTestCase
{
    private const SECRETS = ['clue' => 'INDICE', 'backupClue' => 'SECOURS', 'zone' => 'ZONE', 'place' => 'LIEU', 'answer' => 'REPONSE', 'password' => 'motdepasse'];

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

    private function marker(string $kind, int $position): string
    {
        return self::SECRETS[$kind] . 'x' . $position . 'q';
    }

    /** @return list<array{type: string, payload: array}> */
    private function journal(): array
    {
        return array_map(fn ($r) => ['type' => $r['type'], 'pseudo' => $r['character_pseudo'], 'payload' => json_decode($r['payload'], true)], $this->em->getConnection()->fetchAllAssociative(
            "SELECT type, character_pseudo, payload FROM guild_event WHERE type LIKE 'course.%' ORDER BY id",
        ));
    }

    /** @return list<array{type: string, text: string, link: string}> la cloche d'un membre */
    private function bellOf(User $user): array
    {
        return array_map(fn ($r) => ['type' => $r['type'], 'text' => json_decode($r['payload'], true)['text'], 'link' => $r['link']], $this->em->getConnection()->fetchAllAssociative(
            "SELECT type, payload, link FROM member_notification WHERE user_id = :u AND type LIKE 'EVENT_COURSE_%' ORDER BY id",
            ['u' => $user->getId()],
        ));
    }

    private function steps(User $first, User $others): array
    {
        $rows = [];
        foreach (['Lord-Julietta', 'Paranoia', 'Graveyard'] as $i => $name) {
            $p = $i + 1;
            $row = ['characterName' => $name, 'holderId' => ($p === 1 ? $first : $others)->getId(), 'mapX' => 3 + $p, 'mapY' => -20];
            foreach (array_keys(self::SECRETS) as $kind) {
                $row[$kind] = $this->marker($kind, $p);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @param list<string> $allowed les marqueurs permis dans ce message */
    private function assertNoSecret(array $message, array $allowed = []): void
    {
        $json = json_encode($message, JSON_UNESCAPED_UNICODE);
        foreach (array_keys(self::SECRETS) as $kind) {
            for ($p = 1; $p <= 3; $p++) {
                $marker = $this->marker($kind, $p);
                $this->assertSame(in_array($marker, $allowed, true), str_contains($json, $marker), sprintf('%s : %s %d', $message['event'], $kind, $p));
            }
        }
    }

    public function testTheTeamCourseOnDiscordInTheBellAndInTheJournal(): void
    {
        $e = $this->event(V::ORIENTATION, ['setPotKamas' => 10000000, 'setTitle' => 'Course de Noël']);
        $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
        $this->em->flush();
        $slug = $e->getSlug();
        $id = $e->getId();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $ontas = $this->member('Ontas');
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker-Mautin')];
        $teams = [];
        foreach ([0, 1] as $n) {
            $teams[$n] = new Team($e, $n + 1, null, $people[$n * 2], static::paris('2026-12-19 20:00'));
            $this->em->persist($teams[$n]);
        }
        foreach ($people as $i => $p) {
            $r = new Registration($e, $p, $this->main($p), V::REGISTERED, static::paris('2026-12-10 12:00'));
            $r->setTeam($teams[intdiv($i, 2)]);
            $this->em->persist($r);
        }
        $this->em->flush();

        // Le donneur nommé reçoit la cloche, une seule fois (réenregistrer ne la renvoie pas).
        $this->requestAs($ontas, 'POST', "/events/$slug/helpers", []);
        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->steps($ontas, $pierrick)]);
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => array_map(fn ($s, $row) => $row + ['id' => $s['id']], $admin['steps'], $this->steps($ontas, $pierrick))]);
        $this->assertSame([['type' => Bell::HOLDER, 'text' => 'Tu tiens l\'étape 1 (Lord-Julietta) de « Course de Noël » : ta station t\'attend', 'link' => "/evenements/$slug/station"]], $this->bellOf($ontas));
        $this->assertCount(2, $this->bellOf($pierrick), 'l\'animateur tient les étapes 2 et 3');
        $this->assertSame([], $this->channel(), 'rien sur Discord pendant la préparation');

        // Le top départ : Discord, la cloche des coureurs et des donneurs, le journal.
        $this->travel('2026-12-20 21:00');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $sent = $this->channel();
        $this->assertSame(['event_course_started'], array_column($sent, 'event'));
        $this->assertSame('Top départ ! 2 équipes sont lancées', $sent[0]['embeds'][0]['title']);
        $this->assertStringContainsString("/evenements/$slug#course", json_encode($sent[0]['discord'], JSON_UNESCAPED_SLASHES));
        $this->assertNoSecret($sent[0]);
        $this->assertSame(['type' => Bell::START, 'text' => 'Top départ de « Course de Noël » : ta course commence !', 'link' => "/evenements/$slug#ma-course"], $this->bellOf($people[1])[0]);
        $this->assertSame("/evenements/$slug/station", $this->bellOf($ontas)[1]['link']);
        $journal = $this->journal();
        $this->assertSame(['course.started'], array_column($journal, 'type'));
        $this->assertSame('Pierrick', $journal[0]['pseudo'], 'sans animateur affiché : celui qui donne le départ');
        $this->assertSame(['runners' => 2, 'runnersText' => '2 équipes'], array_intersect_key($journal[0]['payload'], ['runners' => 1, 'runnersText' => 1]));

        // Le message de l'animateur : la cloche des coureurs, rien sur Discord.
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/message", ['text' => 'Le donneur de l\'étape 2 revient dans 5 minutes.']);
        $this->assertSame('« Course de Noël » : Le donneur de l\'étape 2 revient dans 5 minutes.', $this->bellOf($people[3])[1]['text']);
        $this->assertCount(2, $this->bellOf($ontas), 'un donneur ne court pas : pas de message');

        // Les étapes ne partent pas sur Discord ; l'arrivée, si.
        HttpRecorder::reset();
        $this->travel('2026-12-20 21:36:04');
        foreach ([1, 2] as $p) {
            $this->requestAs($people[3], 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', $p)]);
        }
        $this->assertSame([], $this->channel(), 'pas de message à chaque étape');
        $this->requestAs($people[3], 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 3)]);
        $sent = $this->channel();
        $this->assertSame(['event_course_arrival'], array_column($sent, 'event'));
        $this->assertSame('RaifQa et Cheaker-Mautin franchissent la ligne d\'arrivée en 36:04.', $sent[0]['embeds'][0]['title']);
        $this->assertNoSecret($sent[0]);
        $runnerA = $admin['runners'][0]['id'];
        $this->travel('2026-12-20 21:50');
        foreach ([1, 2, 3] as $n) {
            $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$runnerA/validate", []);
        }
        $this->assertSame('Lezec et Siisko franchissent la ligne d\'arrivée en 50:00.', $this->channel()[1]['embeds'][0]['title']);

        // La fin : le journal ; rien sur Discord avant la publication.
        HttpRecorder::reset();
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/finish", []);
        $this->assertSame(['course.started', 'course.finished'], array_column($this->journal(), 'type'));
        $this->assertSame([], $this->channel());
        $this->assertSame('Merci à toutes les équipes d\'avoir couru « Course de Noël » ! Merci aussi à Ontas et Pierrick, qui tenaient les étapes.', $admin['ending']['defaultEndMessage']);
        $this->assertNull($admin['ending']['endMessage']);

        // La publication : le message de fin préparé, le classement, le parcours dévoilé (sans mot de passe ni réponse).
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/close", []);
        $this->assertSame(200, $this->status());
        $sent = $this->channel();
        $this->assertSame(['event_course_results'], array_column($sent, 'event'));
        $embed = $sent[0]['embeds'][0];
        $this->assertSame('Résultats · Course de Noël', $embed['title']);
        $this->assertSame($admin['ending']['defaultEndMessage'], $embed['description']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertSame(
            "🥇 **Équipe 2** (RaifQa, Cheaker-Mautin) · 36:04 · 5\u{202F}000\u{202F}000 kamas\n🥈 **Équipe 1** (Lezec, Siisko) · 50:00 · 3\u{202F}000\u{202F}000 kamas",
            $fields['Classement'],
        );
        $this->assertStringStartsWith("**1. Lord-Julietta** · 📍 LIEUx1q [4, -20]\n> INDICEx1q", $fields['Le parcours dévoilé']);
        $this->assertNoSecret($sent[0], [
            $this->marker('clue', 1), $this->marker('clue', 2), $this->marker('clue', 3),
            $this->marker('place', 1), $this->marker('place', 2), $this->marker('place', 3),
        ]);
        $this->assertLessThan(6000, mb_strlen(implode('', [$embed['title'], $embed['description'], ...array_column($embed['fields'], 'name'), ...array_column($embed['fields'], 'value')])));
        // La cloche des résultats reste celle du lot 12.
        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne("SELECT count(*) FROM member_notification WHERE user_id = :u AND type = 'EVENT_RESULTS'", ['u' => $people[2]->getId()]));
    }

    public function testTheEndMessageIsTheAnimatorsAndTheRouteCanStaySecret(): void
    {
        $e = $this->event(V::ORIENTATION, ['setTitle' => 'Course de Noël']);
        $id = $e->getId();
        $slug = $e->getSlug();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $members = [$this->member('Lezec'), $this->member('Siisko')];
        foreach ($members as $m) {
            $this->em->persist(new Registration($e, $m, $this->main($m), V::REGISTERED, static::paris('2026-12-10 12:00')));
        }
        $this->em->flush();
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->steps($pierrick, $pierrick)]);
        $this->travel('2026-12-20 21:00');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame('Top départ ! 2 coureurs sont lancés', $this->channel()[0]['embeds'][0]['title']);
        $this->travel('2026-12-20 21:20');
        foreach ([1, 2, 3] as $p) {
            $this->requestAs($members[0], 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', $p)]);
        }
        $this->assertSame('Lezec franchit la ligne d\'arrivée en 20:00.', $this->channel()[1]['embeds'][0]['title']);
        $this->requestAs($members[1], 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 1)]);
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/finish", []);
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/end-message", ['endMessage' => 'Merci à Ontas et à Kaelith pour la cagnotte !', 'revealed' => false]);

        HttpRecorder::reset();
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/close", []);
        $embed = $this->channel()[0]['embeds'][0];
        $this->assertSame('Merci à Ontas et à Kaelith pour la cagnotte !', $embed['description']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertSame("🥇 **Lezec** · 20:00\n🥈 **Siisko** · 1 étape sur 3", $fields['Classement']);
        $this->assertArrayNotHasKey('Le parcours dévoilé', $fields);
        $this->assertNoSecret($this->channel()[0]);
    }

    public function testNothingGoesToDiscordWhenTheEventIsNotAnnounced(): void
    {
        $e = $this->event(V::ORIENTATION, ['setAnnounceDiscord' => false]);
        $id = $e->getId();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $lezec = $this->member('Lezec');
        $this->em->persist(new Registration($e, $lezec, $this->main($lezec), V::REGISTERED, static::paris('2026-12-10 12:00')));
        $this->em->flush();
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->steps($pierrick, $pierrick)]);
        $this->travel('2026-12-20 21:00');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame(200, $this->status());
        $this->assertSame([], $this->channel());
        $this->assertSame(Bell::START, $this->bellOf($lezec)[0]['type'], 'la cloche part quand même');
    }
}
