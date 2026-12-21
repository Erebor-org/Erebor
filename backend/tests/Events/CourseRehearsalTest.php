<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 12.2, étape 5 : la répétition de bout en bout, horloge pilotée, uniquement par l'API.
 * Trois étapes (la 2 tenue par un volontaire, les 1 et 3 par l'animateur), deux coureurs, puis
 * le même scénario en individuel (avec un troisième coureur qui abandonne) :
 * top départ ; indice de secours puis zone ; une validation par mot de passe, une par le donneur,
 * une à la main ; une annulation ; deux arrivées ; fin de la course ; résultats publiés.
 */
class CourseRehearsalTest extends EventsTestCase
{
    private const SECRETS = ['clue' => 'INDICE', 'backupClue' => 'SECOURS', 'zone' => 'ZONE', 'place' => 'LIEU', 'answer' => 'REPONSE', 'password' => 'motdepasse'];

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    private function marker(string $kind, int $position): string
    {
        return self::SECRETS[$kind] . 'x' . $position . 'q';
    }

    private function error(): ?string
    {
        return json_decode($this->client->getResponse()->getContent() ?: '{}', true)['error'] ?? null;
    }

    private function steps(User $helper, User $animateur): array
    {
        $rows = [];
        foreach (['Lord-Julietta', 'Paranoia', 'Graveyard'] as $i => $name) {
            $p = $i + 1;
            $row = ['characterName' => $name, 'holderId' => ($p === 2 ? $helper : $animateur)->getId(), 'mapX' => 3 + $p, 'mapY' => -20];
            foreach (array_keys(self::SECRETS) as $kind) {
                $row[$kind] = $this->marker($kind, $p);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    public function testATeamRaceFromTopStartToResults(): void
    {
        $e = $this->event(V::ORIENTATION, ['setTitle' => 'Répétition par équipes']);
        $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
        $this->em->flush();
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker')];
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

        // A : Lezec (capitaine) et Siisko ; B : RaifQa (capitaine) et Cheaker.
        $this->rehearse($e, [
            'A' => ['name' => 'Équipe 1', 'acts' => $people[1], 'captain' => $people[0]],
            'B' => ['name' => 'Équipe 2', 'acts' => $people[3], 'captain' => $people[2]],
        ], null);
    }

    public function testAnIndividualRaceFromTopStartToResults(): void
    {
        $e = $this->event(V::ORIENTATION, ['setTitle' => 'Répétition en individuel']);
        $people = [$this->member('Lezec'), $this->member('RaifQa'), $this->member('Siisko')];
        foreach ($people as $p) {
            $this->em->persist(new Registration($e, $p, $this->main($p), V::REGISTERED, static::paris('2026-12-10 12:00')));
        }
        $this->em->flush();

        $this->rehearse($e, [
            'A' => ['name' => 'Lezec', 'acts' => $people[0], 'captain' => $people[0]],
            'B' => ['name' => 'RaifQa', 'acts' => $people[1], 'captain' => $people[1]],
        ], $people[2]);
    }

    /**
     * Le scénario commun. `acts` est le membre qui tape les mots de passe et demande les aides (un
     * équipier, pas le capitaine, par équipes) ; `$quitter` est un coureur de plus qui abandonne.
     *
     * @param array{A: array{name: string, acts: User, captain: User}, B: array{name: string, acts: User, captain: User}} $runners
     */
    private function rehearse(CommunityEvent $e, array $runners, ?User $quitter): void
    {
        $id = $e->getId();
        $slug = $e->getSlug();
        $team = $e->isTeam();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $ontas = $this->member('Ontas');
        [$a, $b] = [$runners['A']['acts'], $runners['B']['acts']];
        $runnerCount = $quitter === null ? 2 : 3;

        // ── La préparation : un volontaire, le parcours, les délais des aides, « Prêt ». ──────────
        // Le volontaire se propose pendant les inscriptions ; le reste se règle le jour même.
        $this->requestAs($ontas, 'POST', "/events/$slug/helpers", []);
        $this->assertSame(201, $this->status());
        $this->travel('2026-12-20 18:00');
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->steps($ontas, $pierrick)]);
        $this->assertSame(200, $this->status());
        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/settings", ['backupAfterMin' => 10, 'zoneAfterMin' => 5]);
        $this->assertSame([10, 5], [$admin['settings']['backupAfterMin'], $admin['settings']['zoneAfterMin']]);
        $this->assertNull($admin['startProblem'], 'prêt : parcours complet, inscriptions closes');
        $this->assertSame([2], $admin['helpers'][0]['holds'], 'Ontas tient l\'étape 2');
        $this->assertSame('PREP', $this->requestAs($a, 'GET', "/events/$slug/course")['state']);
        $this->requestAs($a, 'GET', "/events/$slug/course/mine");
        $this->assertSame(404, $this->status(), 'avant le départ, pas encore de course à soi');

        // ── 21:00, top départ. ──────────────────────────────────────────────────────────────
        $this->travel('2026-12-20 21:00');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame('RUNNING', $admin['state']);
        $this->assertCount($runnerCount, $admin['runners']);
        $ids = array_column($admin['runners'], 'id', 'name');
        [$idA, $idB] = [$ids[$runners['A']['name']], $ids[$runners['B']['name']]];
        $mine = $this->requestAs($a, 'GET', "/events/$slug/course/mine");
        $this->assertSame([1, $this->marker('clue', 1)], [$mine['current']['index'], $mine['current']['clue']]);
        $this->assertEquals(static::paris('2026-12-20 21:10'), new \DateTimeImmutable($mine['current']['backupAt']), 'le secours 10 minutes après le début de l\'étape');

        // ── 21:04, trop tôt pour l'indice de secours. ──────────────────────────────────────────
        $this->travel('2026-12-20 21:04');
        $this->requestAs($a, 'POST', "/events/$slug/course/mine/backup", []);
        $this->assertSame([409, 'too_early'], [$this->status(), $this->error()]);
        $this->requestAs($a, 'POST', "/events/$slug/course/mine/zone", []);
        $this->assertSame([409, 'backup_first'], [$this->status(), $this->error()]);

        // ── 21:06, l'animateur valide B à la main ; 21:07, une deuxième fois par erreur, puis annule. ─
        $this->travel('2026-12-20 21:06');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$idB/validate", []);
        $this->assertSame(['VALIDATED', V::MANAGER], [$admin['feed'][0]['kind'], $admin['feed'][0]['method']]);
        $this->travel('2026-12-20 21:07');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$idB/validate", []);
        $admin = $this->requestAs($pierrick, 'DELETE', "/admin/events/$id/course/runners/$idB/validate/last");
        $rowB = array_values(array_filter($admin['runners'], fn ($r) => $r['id'] === $idB))[0];
        $this->assertSame(1, $rowB['validated'], 'l\'annulation rend l\'étape 2 à B');
        $this->assertSame('CANCEL', $admin['feed'][0]['kind']);
        $mine = $this->requestAs($b, 'GET', "/events/$slug/course/mine");
        $this->assertSame([2, $this->marker('clue', 2)], [$mine['current']['index'], $mine['current']['clue']]);

        // ── 21:10, l'indice de secours ; 21:12 la zone est trop tôt, 21:15 elle arrive. ─────────
        $this->travel('2026-12-20 21:10');
        $mine = $this->requestAs($a, 'POST', "/events/$slug/course/mine/backup", []);
        $this->assertSame($this->marker('backupClue', 1), $mine['current']['backup']);
        $this->assertNull($mine['current']['zone']);
        $this->travel('2026-12-20 21:12');
        $this->requestAs($a, 'POST', "/events/$slug/course/mine/zone", []);
        $this->assertSame([409, 'too_early'], [$this->status(), $this->error()]);
        $this->travel('2026-12-20 21:15');
        $mine = $this->requestAs($a, 'POST', "/events/$slug/course/mine/zone", []);
        $this->assertSame($this->marker('zone', 1), $mine['current']['zone']);

        // ── 21:16, A trouve Lord-Julietta : mot de passe tapé en capitales avec des espaces. ─────
        $this->travel('2026-12-20 21:16');
        $this->requestAs($a, 'POST', "/events/$slug/course/mine/code", ['code' => 'nimporte']);
        $this->assertSame([422, 'wrong_code'], [$this->status(), $this->error()]);
        $mine = $this->requestAs($a, 'POST', "/events/$slug/course/mine/code", ['code' => '  ' . strtoupper($this->marker('password', 1)) . ' ']);
        $this->assertSame([2, $this->marker('clue', 2)], [$mine['current']['index'], $mine['current']['clue']]);
        $this->assertNull($mine['current']['backup'], 'une nouvelle étape repart sans aide');

        // ── Ma station : Ontas voit B puis A (le plus ancien d'abord) et le mot de passe. ────────
        $station = $this->requestAs($ontas, 'GET', "/events/$slug/course/station");
        $this->assertCount(1, $station['steps']);
        $step = $station['steps'][0];
        $this->assertSame([2, $this->marker('password', 2)], [$step['position'], $step['password']]);
        $this->assertSame([$runners['B']['name'], 'HERE'], [$step['runners'][0]['name'], $step['runners'][0]['state']]);
        $this->assertSame([$runners['A']['name'], 'HERE'], [$step['runners'][1]['name'], $step['runners'][1]['state']]);
        $stepTwo = $step['id'];

        // ── 21:20, Ontas valide A depuis sa station ; une deuxième fois, c'est refusé. ───────────
        $this->travel('2026-12-20 21:20');
        $this->requestAs($ontas, 'POST', "/events/$slug/course/station/$stepTwo/runners/$idA/validate", []);
        $this->assertSame(200, $this->status());
        $this->requestAs($ontas, 'POST', "/events/$slug/course/station/$stepTwo/runners/$idA/validate", []);
        $this->assertSame(409, $this->status(), 'A n\'est plus à l\'étape 2');
        $this->requestAs($a, 'GET', "/events/$slug/course/station");
        $this->assertSame(404, $this->status(), 'un coureur ne tient aucune étape');

        // ── 21:22, B passe l'étape 2 par mot de passe ; en individuel, le troisième abandonne. ────
        $this->travel('2026-12-20 21:22');
        $this->requestAs($b, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 2)]);
        $this->assertSame(200, $this->status());
        if ($quitter !== null) {
            $mine = $this->requestAs($quitter, 'POST', "/events/$slug/course/mine/abandon", []);
            $this->assertSame('ABANDONED', $mine['runner']['state']);
        }
        $station = $this->requestAs($ontas, 'GET', "/events/$slug/course/station");
        $this->assertSame(2, $station['steps'][0]['passedCount']);
        $this->assertSame([V::HOLDER, V::CODE], array_column(array_filter($station['steps'][0]['runners'], fn ($r) => $r['state'] === 'PASSED'), 'method'), 'dans l\'ordre des validations (la page met le plus récent en haut)');

        // ── 21:35, B arrive ; 21:40:30, A arrive. ───────────────────────────────────────────
        $this->travel('2026-12-20 21:35');
        $mine = $this->requestAs($b, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 3)]);
        $this->assertSame('FINISHED', $mine['runner']['state']);
        $this->travel('2026-12-20 21:40:30');
        $mine = $this->requestAs($a, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 3)]);
        $this->assertSame('FINISHED', $mine['runner']['state']);
        $this->assertSame(2430, $mine['runner']['chrono']);

        // Le classement en direct, vu d'un coureur : B, A (et l'abandon en dernier).
        $public = $this->requestAs($a, 'GET', "/events/$slug/course");
        $this->assertSame(array_values(array_filter([$runners['B']['name'], $runners['A']['name'], $quitter !== null ? 'Siisko' : null])), array_column($public['runners'], 'name'));
        $this->assertSame([2100, 2430], array_slice(array_column($public['runners'], 'chrono'), 0, 2));
        $this->assertSame(['sans aide', 'indice de secours et zone'], array_slice(array_column($public['runners'], 'aids'), 0, 2));
        $this->assertNull($public['route'], 'le parcours reste secret avant la publication');

        // ── 21:45, fin de la course : le classement proposé aux résultats. ─────────────────────
        $this->travel('2026-12-20 21:45');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/finish", []);
        $this->assertSame('FINISHED', $admin['state']);
        $this->requestAs($b, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 1)]);
        $this->assertSame(409, $this->status(), 'la course est finie');
        $view = $this->requestAs($pierrick, 'GET', "/admin/events/$id");
        $draft = array_values(array_filter($view['resultsDraft'], fn ($r) => $r['place'] !== null));
        // Les arrivés au chrono, puis les autres au nombre d'étapes passées (l'abandon compris).
        $this->assertSame($quitter === null ? [1, 2] : [1, 2, 3], array_column($draft, 'place'));
        $draft = array_slice($draft, 0, 2);
        $this->assertSame(['35:00 · sans aide', '40:30 · indice de secours et zone'], array_column($draft, 'note'));
        if ($team) {
            $this->assertSame([$runners['B']['name'], $runners['A']['name']], array_column($draft, 'name'));
        } else {
            $this->assertSame(['RaifQa', 'Lezec'], array_map(fn ($r) => $r['person']['pseudo'], $draft));
            $quitterRow = array_values(array_filter($view['resultsDraft'], fn ($r) => $r['userId'] === $quitter->getId()))[0];
            $this->assertSame('0 étape sur 3 · abandon · sans aide', $quitterRow['note']);
        }

        // ── 22:00, le message de fin, puis la publication. ───────────────────────────────────
        $this->travel('2026-12-20 22:00');
        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/end-message", ['endMessage' => 'Merci à tous, et bravo !']);
        $this->assertTrue($admin['ending']['revealed']);
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/close", []);
        $this->assertSame(200, $this->status());

        // Le parcours dévoilé, sans mot de passe ; les résultats ; Discord et le journal.
        $public = $this->requestAs($ontas, 'GET', "/events/$slug/course");
        $this->assertSame(['Lord-Julietta', 'Paranoia', 'Graveyard'], array_column($public['route'], 'characterName'));
        $this->assertSame($this->marker('answer', 2), $public['route'][1]['answer']);
        $this->assertStringNotContainsString('motdepasse', (string) $this->client->getResponse()->getContent());
        $event = $this->requestAs($ontas, 'GET', "/events/$slug");
        $this->assertSame($team ? [1, 1, 2, 2] : [1, 2, 3], array_column($event['results'], 'place'), 'par équipes, une ligne par membre');

        $sent = HttpRecorder::sentTo('/webhook/evenements');
        $this->assertSame(['event_course_started', 'event_course_arrival', 'event_course_arrival', 'event_course_results'], array_column($sent, 'event'));
        $this->assertSame('Merci à tous, et bravo !', $sent[3]['embeds'][0]['description']);
        $this->assertStringNotContainsString('motdepasse', json_encode($sent, JSON_UNESCAPED_UNICODE));
        $this->assertSame(['course.started', 'course.finished'], $this->em->getConnection()->fetchFirstColumn("SELECT type FROM guild_event WHERE type LIKE 'course.%' ORDER BY id"));
        $this->assertSame(
            ['EVENT_COURSE_HOLDER', 'EVENT_COURSE_START'],
            $this->em->getConnection()->fetchFirstColumn("SELECT type FROM member_notification WHERE user_id = :u AND type LIKE 'EVENT_COURSE_%' ORDER BY id", ['u' => $ontas->getId()]),
            'le donneur : sa station, puis le top départ',
        );
    }
}
