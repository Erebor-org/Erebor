<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

/**
 * Lot 12.2, étape 2 : l'API de la course d'orientation (spec 12.2 § 4).
 * - Les droits de chaque route : membre, coureur, donneur, gestionnaire (un ROLE_ADMIN seul est refusé).
 * - Rien ne fuit : chaque secret des étapes porte un marqueur unique, cherché dans le corps brut de
 *   chaque réponse, pour chaque public, avant, pendant et après la course.
 * - Le direct : ETag et 304, jamais de cache partagé.
 *
 * Rappel : une requête HTTP redémarre le noyau et vide l'EntityManager.
 */
class CourseApiTest extends EventsTestCase
{
    /** Les secrets de chaque étape : indice, secours, zone, lieu, réponse, mot de passe. */
    private const SECRETS = ['clue' => 'INDICE', 'backupClue' => 'SECOURS', 'zone' => 'ZONE', 'place' => 'LIEU', 'answer' => 'REPONSE', 'password' => 'motdepasse'];

    private function error(): ?string
    {
        return json_decode($this->client->getResponse()->getContent() ?: '{}', true)['error'] ?? null;
    }

    private function body(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function marker(string $kind, int $position): string
    {
        return self::SECRETS[$kind] . 'x' . $position . 'q';
    }

    /** @param list<array{0: string, 1: int}> $expected les secrets attendus ; tous les autres sont interdits */
    private function assertSecrets(array $expected, string $who): void
    {
        $body = $this->body();
        foreach (array_keys(self::SECRETS) as $kind) {
            for ($p = 1; $p <= 3; $p++) {
                $marker = $this->marker($kind, $p);
                $wanted = in_array([$kind, $p], $expected, true);
                $this->assertSame($wanted, str_contains($body, $marker), sprintf('%s : %s de l\'étape %d %s', $who, $kind, $p, $wanted ? 'attendu' : 'ne doit pas fuir'));
            }
        }
        if (!array_filter($expected, fn ($e) => in_array($e[0], ['place', 'answer'], true))) {
            $this->assertStringNotContainsString('"mapX":7', $body, $who . ' : coordonnées');
        }
    }

    private function raw(User $user, string $method, string $uri, array $headers = []): void
    {
        $token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $this->client->request($method, $uri, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token] + $headers);
    }

    private function register(CommunityEvent $e, User $user, ?bool $present = null): void
    {
        $r = new Registration($e, $user, $this->main($user), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $r->setPresent($present);
        $this->em->persist($r);
        $this->em->flush();
    }

    /** Trois étapes saisies par l'API ; la première tenue par le volontaire, les autres par l'animateur. */
    private function stepsPayload(User $helper, User $animateur): array
    {
        $rows = [];
        foreach (['Lord-Julietta', 'Paranoia', 'Graveyard'] as $i => $name) {
            $p = $i + 1;
            $row = ['characterName' => $name, 'holderId' => ($p === 1 ? $helper : $animateur)->getId(), 'mapX' => 70 + $p, 'mapY' => -20];
            foreach (array_keys(self::SECRETS) as $kind) {
                $row[$kind] = $this->marker($kind, $p);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    // ── Les droits ────────────────────────────────────────────────────────────────────────

    public function testEachRouteChecksItsRights(): void
    {
        $quiz = $this->event(V::QUIZ);
        $e = $this->event(V::ORIENTATION);
        $draft = $this->event(V::ORIENTATION, ['setStatus' => V::DRAFT]);
        $member = $this->member('Vorgan');
        $admin = $this->member('Admin', ['ROLE_ADMIN']);
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $slug = $e->getSlug();
        $id = $e->getId();

        $this->requestAs($member, 'GET', '/events/' . $quiz->getSlug() . '/course');
        $this->assertSame(404, $this->status(), 'un quiz n\'a pas de course');
        $this->requestAs($member, 'GET', '/events/' . $draft->getSlug() . '/course');
        $this->assertSame(404, $this->status(), 'un brouillon n\'existe que pour les gestionnaires');
        $this->requestAs($pierrick, 'GET', '/events/' . $draft->getSlug() . '/course');
        $this->assertSame(200, $this->status());

        $public = $this->requestAs($member, 'GET', "/events/$slug/course");
        $this->assertSame(200, $this->status());
        $this->assertSame('PREP', $public['state']);
        $this->assertSame(['runnerId' => null, 'holder' => false, 'helper' => false, 'canHelp' => true, 'canManage' => false], $public['me']);
        $this->assertNull($this->client->getResponse()->getEtag(), 'pas d\'ETag avant le top départ');

        $this->requestAs($member, 'GET', "/events/$slug/course/mine");
        $this->assertSame(404, $this->status());
        $this->requestAs($member, 'POST', "/events/$slug/course/mine/code", ['code' => 'x']);
        $this->assertSame(404, $this->status());
        $this->requestAs($member, 'GET', "/events/$slug/course/station");
        $this->assertSame(404, $this->status(), 'je ne tiens aucune étape');

        foreach ([$member, $admin] as $who) {
            foreach ([['GET', ''], ['PUT', '/settings'], ['PUT', '/steps'], ['POST', '/start'], ['POST', '/runners/1/validate'], ['DELETE', '/runners/1/validate/last'], ['POST', '/runners/1/abandon'], ['POST', '/message'], ['POST', '/finish'], ['PUT', '/end-message']] as [$method, $path]) {
                $this->requestAs($who, $method, "/admin/events/$id/course$path", $method === 'GET' ? null : []);
                $this->assertSame(403, $this->status(), "$method $path");
            }
        }
        $this->requestAs($pierrick, 'GET', '/admin/events/' . $quiz->getId() . '/course');
        $this->assertSame(404, $this->status());
        $admin = $this->requestAs($pierrick, 'GET', "/admin/events/$id/course");
        $this->assertSame(200, $this->status());
        $this->assertSame('Les inscriptions sont encore ouvertes : le top départ se donne après leur clôture.', $admin['startProblem']);
    }

    public function testHelpersAndSettingsThroughTheApi(): void
    {
        $e = $this->event(V::ORIENTATION);
        $slug = $e->getSlug();
        $id = $e->getId();
        $ontas = $this->member('Ontas');
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);

        $public = $this->requestAs($ontas, 'POST', "/events/$slug/helpers", []);
        $this->assertSame(201, $this->status());
        $this->assertTrue($public['me']['helper']);
        $this->assertFalse($public['me']['canHelp']);
        $this->requestAs($ontas, 'POST', "/events/$slug/registration", []);
        $this->assertSame([409, 'helper'], [$this->status(), $this->error()]);

        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/settings", ['backupAfterMin' => 15, 'zoneAfterMin' => 3, 'shiftedStarts' => true, 'showNames' => false]);
        $this->assertSame(200, $this->status());
        $this->assertSame(['shiftedStarts' => true, 'backupAfterMin' => 15, 'zoneAfterMin' => 3, 'showNames' => false, 'livePublic' => true], $admin['settings']);
        $this->assertSame(['Ontas'], array_column($admin['helpers'], 'pseudo'));
        $this->assertContains('Pierrick', array_column($admin['holderChoices'], 'pseudo'));
        $this->assertContains('Ontas', array_column($admin['holderChoices'], 'pseudo'));
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/settings", ['backupAfterMin' => 500]);
        $this->assertSame(400, $this->status());

        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => 'non']);
        $this->assertSame(400, $this->status());
        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->stepsPayload($ontas, $pierrick)]);
        $this->assertSame(200, $this->status());
        $this->assertSame(['Lord-Julietta', 'Paranoia', 'Graveyard'], array_column($admin['steps'], 'characterName'));
        $this->assertSame('Ontas', $admin['steps'][0]['holder']['pseudo']);

        // Le volontaire qui tient une étape ne peut pas se retirer ; il voit sa station.
        $this->requestAs($ontas, 'DELETE', "/events/$slug/helpers");
        $this->assertSame([409, 'holds_step'], [$this->status(), $this->error()]);
        $station = $this->requestAs($ontas, 'GET', "/events/$slug/course/station");
        $this->assertSame(200, $this->status());
        $this->assertSame([1], array_column($station['steps'], 'position'));
        $this->assertSecrets([['password', 1], ['place', 1]], 'la station avant la course (son lieu et son mot de passe)');
    }

    // ── Rien ne fuit ──────────────────────────────────────────────────────────────────────

    public function testNothingLeaksToAnyAudience(): void
    {
        $e = $this->event(V::ORIENTATION, ['setShiftedStarts' => true, 'setShowCourseNames' => true]);
        $slug = $e->getSlug();
        $id = $e->getId();
        $ontas = $this->member('Ontas');
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $lezec = $this->member('Lezec');
        $siisko = $this->member('Siisko');
        $spectator = $this->member('Curieux');
        $this->register($e, $lezec);
        $this->register($e, $siisko);
        $this->requestAs($ontas, 'POST', "/events/$slug/helpers", []);
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->stepsPayload($ontas, $pierrick)]);

        // Avant : le public voit les noms (dans le désordre, départs décalés), aucun secret.
        $public = $this->requestAs($spectator, 'GET', "/events/$slug/course");
        $this->assertSame(['Graveyard', 'Lord-Julietta', 'Paranoia'], $public['names']);
        $this->assertFalse($public['namesOrdered']);
        $this->assertSecrets([], 'le public avant');
        $this->requestAs($lezec, 'GET', "/events/$slug/course");
        $this->assertSecrets([], 'un inscrit avant');

        $this->travel('2026-12-20 21:00');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame(200, $this->status());
        $this->assertSame('RUNNING', $admin['state']);
        $runners = array_column($admin['runners'], null, 'name');
        $this->assertSame([0, 1], [$runners['Lezec']['startOffset'], $runners['Siisko']['startOffset']]);

        // Pendant : chaque coureur ne voit que l'indice de son étape en cours.
        $mine = $this->requestAs($lezec, 'GET', "/events/$slug/course/mine");
        $this->assertSame(['index' => 1, 'characterName' => 'Lord-Julietta'], array_intersect_key($mine['current'], ['index' => 1, 'characterName' => 1]));
        $this->assertNull($mine['current']['backup']);
        $this->assertSecrets([['clue', 1]], 'Lezec à l\'étape 1');
        $this->requestAs($siisko, 'GET', "/events/$slug/course/mine");
        $this->assertSecrets([['clue', 2]], 'Siisko à l\'étape 2');
        foreach ([$spectator, $lezec, $ontas] as $who) {
            $this->requestAs($who, 'GET', "/events/$slug/course");
            $this->assertSecrets([], 'le direct public de ' . $who->getUsername());
        }
        $this->requestAs($ontas, 'GET', "/events/$slug/course/station");
        $this->assertSecrets([['password', 1], ['place', 1]], 'la station d\'Ontas');
        $this->requestAs($pierrick, 'GET', "/events/$slug/course/station");
        $this->assertSecrets([['password', 2], ['password', 3], ['place', 2], ['place', 3]], 'la station de l\'animateur');
        $this->requestAs($pierrick, 'GET', "/admin/events/$id/course");
        $this->assertStringContainsString($this->marker('answer', 3), $this->body(), 'la régie voit tout');

        // Le secours puis la zone : jamais avant l'heure, et seulement l'étape en cours.
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/backup", []);
        $this->assertSame([409, 'too_early'], [$this->status(), $this->error()]);
        $this->travel('2026-12-20 21:10');
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/zone", []);
        $this->assertSame([409, 'backup_first'], [$this->status(), $this->error()]);
        $mine = $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/backup", []);
        $this->assertSame(200, $this->status());
        $this->assertSecrets([['clue', 1], ['backupClue', 1]], 'Lezec après le secours');
        $this->travel('2026-12-20 21:15');
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/zone", []);
        $this->assertSecrets([['clue', 1], ['backupClue', 1], ['zone', 1]], 'Lezec après la zone');

        // Le mot de passe : 422 sans rien dire, le bon passe à l'étape suivante (et rien au-delà).
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 2)]);
        $this->assertSame([422, 'wrong_code'], [$this->status(), $this->error()]);
        $this->assertSecrets([], 'le refus');
        $mine = $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/code", ['code' => ' MOTDEPASSE x1 q ']);
        $this->assertSame(200, $this->status());
        $this->assertSame(['characterName' => 'Lord-Julietta', 'finished' => false], $mine['validated']);
        $this->assertSame(2, $mine['current']['index']);
        $this->assertSecrets([['clue', 2]], 'Lezec à l\'étape 2');
        $this->assertSame(['Lord-Julietta'], array_column($mine['passed'], 'characterName'));

        // Le donneur : seulement son étape, seulement le coureur qui y est.
        $siiskoId = $runners['Siisko']['id'];
        $lezecId = $runners['Lezec']['id'];
        $step1 = $admin['steps'][0]['id'];
        $step2 = $admin['steps'][1]['id'];
        $this->requestAs($ontas, 'POST', "/events/$slug/course/station/$step2/runners/$siiskoId/validate", []);
        $this->assertSame([403, 'not_holder'], [$this->status(), $this->error()]);
        $this->requestAs($ontas, 'POST', "/events/$slug/course/station/$step1/runners/$siiskoId/validate", []);
        $this->assertSame([409, 'not_at_step'], [$this->status(), $this->error()]);
        $this->requestAs($spectator, 'POST', "/events/$slug/course/station/$step1/runners/$lezecId/validate", []);
        $this->assertSame(404, $this->status());
        $station = $this->requestAs($pierrick, 'POST', "/events/$slug/course/station/$step2/runners/$siiskoId/validate", []);
        $this->assertSame(200, $this->status());
        $this->assertSecrets([['password', 2], ['password', 3], ['place', 2], ['place', 3]], 'la station après validation');
        $this->requestAs($siisko, 'GET', "/events/$slug/course/mine");
        $this->assertSecrets([['clue', 1]], 'Siisko à l\'étape 1 (son parcours : 2, 1, 3)');

        // Les deux arrivent ; la régie termine. Avant la publication, rien n'est dévoilé.
        $this->travel('2026-12-20 21:40');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$lezecId/validate", []);
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$lezecId/validate", []);
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$siiskoId/validate", []);
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$siiskoId/validate", []);
        $this->assertSame([1, 1], array_column($admin['runners'], 'place'));
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/finish", []);
        $this->assertSame('FINISHED', $admin['state']);
        $this->requestAs($spectator, 'GET', "/events/$slug/course");
        $this->assertSecrets([], 'le public après la fin, avant la publication');
        $this->requestAs($lezec, 'GET', "/events/$slug/course/mine");
        $this->assertSecrets([], 'le coureur arrivé');

        // Publié : le parcours est dévoilé, jamais les mots de passe.
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/close", []);
        $this->assertSame(200, $this->status());
        $public = $this->requestAs($spectator, 'GET', "/events/$slug/course");
        $this->assertSame(['Lord-Julietta', 'Paranoia', 'Graveyard'], $public['names']);
        $this->assertSame('Ontas', $public['route'][0]['holder']['pseudo']);
        $everything = [];
        foreach (['clue', 'place', 'answer'] as $kind) {
            foreach ([1, 2, 3] as $p) {
                $everything[] = [$kind, $p];
            }
        }
        $this->assertSecrets($everything, 'le parcours dévoilé');
        $this->assertSame(71, $public['route'][0]['mapX']);

        // Sans le dévoilement : rien.
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/end-message", ['revealed' => false]);
        $this->assertSame(200, $this->status());
        $public = $this->requestAs($spectator, 'GET', "/events/$slug/course");
        $this->assertNull($public['route']);
        $this->assertSecrets([], 'le parcours gardé secret');
    }

    public function testTheCodeIsLimitedToFiveWrongTriesAMinute(): void
    {
        $e = $this->event(V::ORIENTATION);
        $slug = $e->getSlug();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $lezec = $this->member('Lezec');
        $this->register($e, $lezec);
        $this->requestAs($pierrick, 'PUT', '/admin/events/' . $e->getId() . '/course/steps', ['steps' => $this->stepsPayload($pierrick, $pierrick)]);
        $this->travel('2026-12-20 21:00');
        $this->requestAs($pierrick, 'POST', '/admin/events/' . $e->getId() . '/course/start', []);

        for ($i = 0; $i < 5; $i++) {
            $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/code", ['code' => 'faux' . $i]);
            $this->assertSame(422, $this->status());
        }
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 1)]);
        $this->assertSame([429, 'too_many'], [$this->status(), $this->error()]);
        $this->requestAs($lezec, 'POST', "/events/$slug/course/mine/code", ['code' => '']);
        $this->assertSame(400, $this->status());
    }

    public function testTeamsSeeTheirCourseAndOnlyTheCaptainAbandons(): void
    {
        $e = $this->event(V::ORIENTATION);
        $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
        $this->em->flush();
        $slug = $e->getSlug();
        $id = $e->getId();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker')];
        $teams = [];
        foreach ([0, 1] as $n) {
            $teams[$n] = new \App\Entity\Events\Team($e, $n + 1, null, $people[$n * 2], static::paris('2026-12-19 20:00'));
            $this->em->persist($teams[$n]);
        }
        foreach ($people as $i => $p) {
            $r = new Registration($e, $p, $this->main($p), V::REGISTERED, static::paris('2026-12-10 12:00'));
            $r->setTeam($teams[intdiv($i, 2)]);
            $this->em->persist($r);
        }
        $this->em->flush();
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->stepsPayload($pierrick, $pierrick)]);
        $this->travel('2026-12-20 21:00');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame(200, $this->status());

        // Un équipier (pas capitaine) voit la course de son équipe, valide pour elle, mais n'abandonne pas.
        $mine = $this->requestAs($people[1], 'GET', "/events/$slug/course/mine");
        $this->assertSame('Équipe 1', $mine['runner']['name']);
        $this->assertSame(['Lezec', 'Siisko'], array_column($mine['runner']['members'], 'pseudo'));
        $this->assertSame('Lezec', $mine['runner']['captain']['pseudo']);
        $this->assertFalse($mine['runner']['isCaptain']);
        $this->assertSecrets([['clue', 1]], 'l\'équipier');
        $this->requestAs($people[1], 'POST', "/events/$slug/course/mine/abandon", []);
        $this->assertSame(403, $this->status());
        $mine = $this->requestAs($people[1], 'POST', "/events/$slug/course/mine/code", ['code' => $this->marker('password', 1)]);
        $this->assertSame(1, count($mine['passed']));
        $this->assertSame(1, count($this->requestAs($people[0], 'GET', "/events/$slug/course/mine")['passed']), 'le capitaine voit la validation de son équipier');
        $this->assertSecrets([['clue', 2]], 'le capitaine');
        $public = $this->requestAs($people[2], 'GET', "/events/$slug/course");
        $this->assertSame(['Équipe 1', 'Équipe 2'], array_column($public['runners'], 'name'));
        $this->assertSecrets([], 'l\'autre équipe');
        $this->requestAs($people[2], 'GET', "/events/$slug/course/mine");
        $this->assertSecrets([['clue', 1]], 'l\'autre équipe à l\'étape 1');

        // Les pages existantes de l'événement ne disent rien des étapes.
        $this->requestAs($people[2], 'GET', "/events/$slug");
        $this->assertSame(200, $this->status());
        $this->assertSecrets([], 'la page de l\'événement');
        $this->requestAs($pierrick, 'GET', "/admin/events/$id");
        $this->assertSame(200, $this->status());
        $this->assertSecrets([], 'la gestion de l\'événement (hors régie)');

        $mine = $this->requestAs($people[0], 'POST', "/events/$slug/course/mine/abandon", []);
        $this->assertSame('ABANDONED', $mine['runner']['state']);
    }

    // ── Le direct ─────────────────────────────────────────────────────────────────────────

    public function testLiveViewsAnswer304WhenNothingChanged(): void
    {
        $e = $this->event(V::ORIENTATION);
        $slug = $e->getSlug();
        $id = $e->getId();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $lezec = $this->member('Lezec');
        $siisko = $this->member('Siisko');
        $this->register($e, $lezec);
        $this->register($e, $siisko);
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->stepsPayload($pierrick, $pierrick)]);
        $this->travel('2026-12-20 21:00');
        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);

        foreach ([[$lezec, "/events/$slug/course/mine"], [$lezec, "/events/$slug/course"], [$pierrick, "/events/$slug/course/station"], [$pierrick, "/admin/events/$id/course"]] as [$who, $uri]) {
            $this->raw($who, 'GET', $uri);
            $response = $this->client->getResponse();
            $this->assertSame(200, $response->getStatusCode(), $uri);
            $etag = $response->getEtag();
            $this->assertNotNull($etag, $uri);
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
            $this->assertContains('Authorization', $response->getVary());
            $this->assertArrayHasKey('serverNow', json_decode((string) $response->getContent(), true));

            $this->travel('2026-12-20 21:01');
            $this->raw($who, 'GET', $uri, ['HTTP_IF_NONE_MATCH' => $etag]);
            $this->assertSame(304, $this->client->getResponse()->getStatusCode(), $uri . ' : rien n\'a changé');
            $this->assertSame('', (string) $this->client->getResponse()->getContent());

            // Un autre coureur valide : la version change, tout le monde recharge.
            $this->requestAs($siisko, 'POST', "/events/$slug/course/mine/code", ['code' => 'faux']);
            $this->raw($who, 'GET', $uri, ['HTTP_IF_NONE_MATCH' => $etag]);
            $this->assertSame(304, $this->client->getResponse()->getStatusCode(), $uri . ' : un mot de passe faux ne change rien');
            $this->requestAs($pierrick, 'POST', '/admin/events/' . $id . '/course/message', ['text' => 'Pensez à boire de l\'eau ' . $uri]);
            $this->raw($who, 'GET', $uri, ['HTTP_IF_NONE_MATCH' => $etag]);
            $this->assertSame(200, $this->client->getResponse()->getStatusCode(), $uri . ' : un message de l\'animateur');
        }

        // Un autre lecteur n'a pas le même ETag (la réponse dépend de qui demande).
        $this->raw($lezec, 'GET', "/events/$slug/course");
        $a = $this->client->getResponse()->getEtag();
        $this->raw($siisko, 'GET', "/events/$slug/course");
        $this->assertNotSame($a, $this->client->getResponse()->getEtag());
    }

    public function testManagerActionsThroughTheApi(): void
    {
        $e = $this->event(V::ORIENTATION);
        $slug = $e->getSlug();
        $id = $e->getId();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $lezec = $this->member('Lezec');
        $this->register($e, $lezec);
        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => $this->stepsPayload($pierrick, $pierrick)]);

        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $this->assertSame([409, 'registration_open'], [$this->status(), $this->error()]);
        $this->travel('2026-12-20 21:00');
        $admin = $this->requestAs($pierrick, 'GET', "/admin/events/$id/course");
        $this->assertNull($admin['startProblem'], 'prêt');
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/start", []);
        $runnerId = $admin['runners'][0]['id'];

        $this->requestAs($pierrick, 'DELETE', "/admin/events/$id/course/runners/$runnerId/validate/last");
        $this->assertSame([409, 'nothing_to_cancel'], [$this->status(), $this->error()]);
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$runnerId/validate", []);
        $this->assertSame(1, $admin['runners'][0]['validated']);
        $this->assertSame('VALIDATED', $admin['feed'][0]['kind']);
        $this->assertSame('MANAGER', $admin['feed'][0]['method']);
        $admin = $this->requestAs($pierrick, 'DELETE', "/admin/events/$id/course/runners/$runnerId/validate/last");
        $this->assertSame(0, $admin['runners'][0]['validated']);
        $this->assertSame('CANCEL', $admin['feed'][0]['kind']);

        $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/message", ['text' => str_repeat('a', 201)]);
        $this->assertSame(400, $this->status());
        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/message", ['text' => 'Le donneur de l\'étape 2 revient dans 5 minutes.']);
        $this->assertSame('Le donneur de l\'étape 2 revient dans 5 minutes.', $admin['message']['text']);
        $mine = $this->requestAs($lezec, 'GET', "/events/$slug/course/mine");
        $this->assertSame('Le donneur de l\'étape 2 revient dans 5 minutes.', $mine['message']['text']);

        $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/steps", ['steps' => array_reverse(array_map(fn ($s, $row) => $row + ['id' => $s['id']], $admin['steps'], $this->stepsPayload($pierrick, $pierrick)))]);
        $this->assertSame([409, 'course_started'], [$this->status(), $this->error()]);

        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/runners/$runnerId/abandon", []);
        $this->assertNotNull($admin['runners'][0]['abandonedAt']);
        $mine = $this->requestAs($lezec, 'GET', "/events/$slug/course/mine");
        $this->assertSame('ABANDONED', $mine['runner']['state']);
        $this->assertNull($mine['current']);

        $admin = $this->requestAs($pierrick, 'POST', "/admin/events/$id/course/finish", []);
        $this->assertSame('FINISHED', $admin['state']);
        $admin = $this->requestAs($pierrick, 'PUT', "/admin/events/$id/course/end-message", ['endMessage' => 'Merci à tous !']);
        $this->assertSame(['Merci à tous !', true], [$admin['ending']['endMessage'], $admin['ending']['revealed']]);
    }
}
