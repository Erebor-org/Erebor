<?php

namespace App\Tests\Events;

use App\Events\EventVocabulary as V;

/**
 * Lot 12, étape 2 : l'API des événements de bout en bout (spec 12, § 8) : créer et publier,
 * s'inscrire, le sondage de date, le skin (envoi multipart, votes secrets), le loto, les
 * résultats, le classement, l'agenda, le prochain événement, le vote du prochain type et les idées.
 */
class EventApiTest extends EventsTestCase
{
    private function base(): array
    {
        return [
            'type' => V::QUIZ,
            'title' => 'Quiz de Noël',
            'theme' => 'L\'esprit de Kwismas',
            'description' => "**Vingt questions** sur le Monde des Douze.\n- Trois manches\n- Un vocal",
            'location' => 'Taverne d\'Astrub',
            'startsAt' => '2026-12-20T21:00',
            'endsAt' => '2026-12-20T22:00',
            'registrationClosesAt' => '2026-12-19T18:30',
            'capacity' => 20,
        ];
    }

    public function testCreatePublishRegisterAndWithdraw(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $created = $this->requestAs($animator, 'POST', '/admin/events', $this->base());
        $this->assertSame(201, $this->status(), json_encode($created));
        $this->assertSame('quiz-de-noel', $created['slug']);
        $this->assertSame(V::DRAFT, $created['status']);
        $this->assertSame('2026-12-20T20:00:00+00:00', $created['startsAt'], 'saisi à l\'heure de Paris, gardé en UTC');
        $this->assertSame(2026, $created['season']);
        $this->assertSame('Faldor', $created['host']['pseudo'], 'l\'animateur affiché est le créateur');

        $id = $created['id'];
        $published = $this->requestAs($animator, 'POST', "/admin/events/$id/publish");
        $this->assertSame(V::PUBLISHED, $published['status']);
        $this->assertSame(V::M_OPEN, $published['moment']);

        $member = $this->member('Azkar');
        $list = $this->requestAs($member, 'GET', '/events');
        $this->assertSame(['upcoming' => 1, 'live' => 0, 'done' => 0], $list['counts']);
        $this->assertSame('quiz-de-noel', $list['upcoming'][0]['slug']);

        $detail = $this->requestAs($member, 'POST', '/events/quiz-de-noel/registration', []);
        $this->assertSame(201, $this->status());
        $this->assertSame(V::REGISTERED, $detail['me']['registration']['status']);
        $this->assertSame('Azkar', $detail['participants'][0]['pseudo']);
        $this->assertArrayNotHasKey('present', $detail['participants'][0], 'la présence pointée ne sort que pour les gestionnaires');
        $this->assertFalse($detail['me']['canRegister']);

        $again = $this->requestAs($member, 'POST', '/events/quiz-de-noel/registration', []);
        $this->assertSame(409, $this->status());
        $this->assertSame('already_registered', $again['error']);

        $detail = $this->requestAs($member, 'DELETE', '/events/quiz-de-noel/registration');
        $this->assertNull($detail['me']['registration']);
        $this->assertSame([], $detail['participants']);
    }

    public function testServerSideValidation(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $bad = fn (array $patch) => $this->requestAs($animator, 'POST', '/admin/events', $patch + $this->base());

        $this->assertSame('invalid', $bad(['type' => 'POKER'])['error']);
        $this->assertSame('invalid', $bad(['title' => '  '])['error']);
        $this->assertSame('invalid', $bad(['description' => 'Clique <a href="x">ici</a>'])['error'], 'aucun HTML');
        $this->assertSame('invalid', $bad(['endsAt' => '2026-12-20T20:00'])['error'], 'fin avant le début');
        $this->assertSame('invalid', $bad(['registrationClosesAt' => '2026-12-21T10:00'])['error'], 'clôture après le début');
        $this->assertSame('invalid', $bad(['slug' => 'classement'])['error'], 'mot réservé');
        $this->assertSame('invalid', $bad(['capacity' => 0])['error']);
        $this->assertSame('invalid', $bad(['illustration' => '../../etc/passwd'])['error']);
        $this->assertSame('invalid', $bad(['illustration' => 'media:' . str_repeat('a', 64)])['error'], 'média inconnu');
        $variant = $bad(['title' => 'Variante', 'illustration' => 'images/illustrations/1~2.webp']);
        $this->assertSame('images/illustrations/1~2.webp', $variant['illustration']['value'], 'les variantes du pack (« 1~2 ») sont permises');

        // Un titre réservé donne une adresse suffixée ; un titre déjà pris aussi.
        $this->assertSame('classement-2', $bad(['title' => 'Classement'])['slug']);
        $this->assertSame('quiz-de-noel', $bad([])['slug']);
        $this->assertSame('quiz-de-noel-2', $bad([])['slug']);

        // On ne publie pas un événement dont la clôture est passée, ni incomplet.
        $past = $bad(['startsAt' => '2026-12-16T13:00', 'endsAt' => '2026-12-16T14:00', 'registrationClosesAt' => '2026-12-16T11:00']);
        $this->requestAs($animator, 'POST', '/admin/events/' . $past['id'] . '/publish');
        $this->assertSame(400, $this->status());
        $draft = $this->requestAs($animator, 'POST', '/admin/events', ['type' => V::TOURNOI, 'title' => 'Tournoi 2v2']);
        $this->assertSame(201, $this->status(), 'un brouillon peut rester incomplet');
        $refused = $this->requestAs($animator, 'POST', '/admin/events/' . $draft['id'] . '/publish');
        $this->assertSame('Il manque le début.', $refused['message']);

        // Seul un brouillon se supprime.
        $this->requestAs($animator, 'DELETE', '/admin/events/' . $draft['id']);
        $this->assertSame(200, $this->status());
        $event = $this->event();
        $this->requestAs($animator, 'DELETE', '/admin/events/' . $event->getId());
        $this->assertSame(422, $this->status());
    }

    public function testDatePollThenChooseASlot(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->requestAs($animator, 'POST', '/admin/events', ['type' => V::ORIENTATION, 'title' => 'Course d\'orientation à Bonta']);
        $id = $e['id'];
        $a = $this->requestAs($animator, 'POST', "/admin/events/$id/poll-slots", ['startsAt' => '2026-12-27T21:00']);
        $this->requestAs($animator, 'POST', "/admin/events/$id/open-poll", ['pollClosesAt' => '2026-12-24T12:00']);
        $this->assertSame(400, $this->status(), 'deux créneaux au moins');
        $b = $this->requestAs($animator, 'POST', "/admin/events/$id/poll-slots", ['startsAt' => '2026-12-28T20:30']);
        $slots = array_column($b['poll']['slots'], 'id');
        $opened = $this->requestAs($animator, 'POST', "/admin/events/$id/open-poll", ['pollClosesAt' => '2026-12-24T12:00']);
        $this->assertSame(V::M_POLL, $opened['moment']);

        $member = $this->member('Ondine');
        $detail = $this->requestAs($member, 'PUT', '/events/' . $e['slug'] . "/poll/{$slots[1]}", ['answer' => 'YES']);
        $this->assertSame('YES', $detail['poll']['slots'][1]['mine']);
        $this->assertSame(1, $detail['poll']['slots'][1]['counts']['YES']);
        $this->assertArrayNotHasKey('who', $detail['poll']['slots'][1], 'qui a répondu : pour les gestionnaires');
        $this->requestAs($member, 'PUT', '/events/' . $e['slug'] . "/poll/{$slots[0]}", ['answer' => 'PEUT-ETRE']);
        $this->assertSame(400, $this->status());

        $admin = $this->requestAs($animator, 'GET', "/admin/events/$id");
        $this->assertSame('Ondine', $admin['poll']['slots'][1]['who']['YES'][0]['pseudo']);

        $chosen = $this->requestAs($animator, 'POST', "/admin/events/$id/poll/choose/{$slots[1]}", ['durationMinutes' => 90]);
        $this->assertSame(V::PUBLISHED, $chosen['status']);
        $this->assertSame('2026-12-28T19:30:00+00:00', $chosen['startsAt']);
        $this->assertSame('2026-12-28T21:00:00+00:00', $chosen['endsAt']);
        $this->assertSame('2026-12-27T19:00:00+00:00', $chosen['registrationClosesAt'], 'la veille à 20 h, heure de Paris');
        $this->requestAs($member, 'PUT', '/events/' . $e['slug'] . "/poll/{$slots[0]}", ['answer' => 'NO']);
        $this->assertSame(422, $this->status(), 'sondage clos');
    }

    public function testSkinUploadVotesStaySecretUntilResults(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::SKIN);
        $slug = $e->getSlug();
        $members = [];
        foreach (['Velyria', 'Ondine', 'Brumaire'] as $pseudo) {
            $members[$pseudo] = $this->member($pseudo);
            $gallery = $this->uploadAs($members[$pseudo], "/events/$slug/skins", self::png(), ['title' => 'Le skin de ' . $pseudo]);
            $this->assertSame(201, $this->status(), json_encode($gallery));
        }
        $this->assertCount(3, $gallery['items']);
        $this->assertStringContainsString('/media/', $gallery['items'][0]['url']);
        $this->assertSame(3, $this->requestAs($members['Velyria'], 'GET', '/events')['upcoming'][0]['registered'], 'chaque dépôt compte comme une inscription');

        // Un faux fichier est refusé par son contenu, quel que soit son nom.
        $refused = $this->uploadAs($members['Velyria'], "/events/$slug/skins", '<svg onload="alert(1)"/>');
        $this->assertSame(422, $this->status());
        $this->assertSame('type', $refused['error']);

        $this->travel('2026-12-21 12:00');
        $this->uploadAs($this->member('Tard'), "/events/$slug/skins", self::png());
        $this->assertSame(422, $this->status(), 'dépôt clos');

        $ids = array_column($gallery['items'], 'id', 'title');
        $mine = $this->requestAs($members['Velyria'], 'PUT', "/events/$slug/skins/" . $ids['Le skin de Ondine'] . '/vote');
        $this->requestAs($members['Brumaire'], 'PUT', "/events/$slug/skins/" . $ids['Le skin de Ondine'] . '/vote');
        $this->requestAs($members['Ondine'], 'PUT', "/events/$slug/skins/" . $ids['Le skin de Ondine'] . '/vote');
        $this->assertSame(422, $this->status(), 'pas pour soi');
        $this->assertTrue(array_column($mine['items'], 'myVote', 'title')['Le skin de Ondine']);
        foreach ($mine['items'] as $item) {
            $this->assertArrayNotHasKey('votes', $item, 'aucun compteur avant les résultats');
            $this->assertArrayNotHasKey('net', $item);
        }
        $this->assertArrayNotHasKey('votes', $this->requestAs($animator, 'GET', "/events/$slug/skins")['items'][0], 'même pour l\'animateur, côté membre');
        $admin = $this->requestAs($animator, 'GET', '/admin/events/' . $e->getId());
        $this->assertSame(2, array_column($admin['skinsAdmin'], 'votes', 'title')['Le skin de Ondine'], 'le décompte provisoire, côté gestion');

        $this->travel('2026-12-23 20:30');
        $closed = $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/close');
        $this->assertSame(V::CLOSED, $closed['status']);
        $this->assertSame('Ondine', $closed['results'][0]['person']['pseudo']);
        $revealed = $this->requestAs($members['Velyria'], 'GET', "/events/$slug/skins");
        $this->assertTrue($revealed['revealed']);
        $this->assertSame([2, 1], [$revealed['items'][0]['votes'], $revealed['items'][0]['place']]);
    }

    public function testLotoNightAndResultsThenRanking(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::LOTO);
        $slug = $e->getSlug();
        $members = [];
        foreach (['Azkar' => 341, 'Brumaire' => 358, 'Corbalt' => 341] as $pseudo => $prospection) {
            $members[$pseudo] = $this->member($pseudo);
            $this->requestAs($members[$pseudo], 'POST', "/events/$slug/registration", ['prospection' => $prospection]);
            $this->assertSame(201, $this->status());
        }
        $this->requestAs($members['Azkar'], 'PATCH', "/events/$slug/registration", ['prospection' => 'beaucoup']);
        $this->assertSame(400, $this->status());
        $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/pot', ['kamas' => 3_000_000, 'items' => 'Familier Wabbit']);
        $this->assertSame(200, $this->status());

        $this->travel('2026-12-20 21:45');
        $nobody = $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/draws', ['number' => 350]);
        $this->assertSame(201, $this->status());
        $this->assertFalse($nobody['won']);
        $won = $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/draws', ['number' => 341]);
        $this->assertTrue($won['won']);
        $this->assertEqualsCanonicalizing(['Azkar', 'Corbalt'], array_column($won['draws'][1]['winners'], 'pseudo'));

        $seen = $this->requestAs($members['Brumaire'], 'GET', "/events/$slug/draws");
        $this->assertSame([350, 341], array_column($seen['draws'], 'number'), 'les membres suivent les tirages');
        $detail = $this->requestAs($members['Brumaire'], 'GET', "/events/$slug");
        $this->assertSame(['scale' => [1 => 25, 2 => 18, 3 => 15, 4 => 12, 5 => 10, 6 => 8, 7 => 6, 8 => 4, 9 => 2, 10 => 1], 'participation' => 5], $detail['scoring'], 'le barème pour « En bref »');
        $this->requestAs($members['Brumaire'], 'POST', '/admin/events/' . $e->getId() . '/draws', ['number' => 358]);
        $this->assertSame(403, $this->status());

        $admin = $this->requestAs($animator, 'GET', '/admin/events/' . $e->getId());
        $proposed = array_column($admin['resultsDraft'], 'proposedKamas', 'place');
        $this->assertSame(1_500_000, $proposed[1], 'deux gagnants se partagent la cagnotte');

        $closed = $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/close');
        $byPseudo = array_column(array_map(fn ($r) => ['pseudo' => $r['person']['pseudo']] + $r, $closed['results']), null, 'pseudo');
        $this->assertSame([1, 30, 1_500_000], [$byPseudo['Azkar']['place'], $byPseudo['Azkar']['points'], $byPseudo['Azkar']['kamasWon']]);
        $this->assertSame([null, 5], [$byPseudo['Brumaire']['place'], $byPseudo['Brumaire']['points']]);

        $delivered = $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/results/' . $members['Azkar']->getId() . '/delivered', ['delivered' => true]);
        $this->assertTrue(array_column(array_map(fn ($r) => ['pseudo' => $r['person']['pseudo'], 'd' => $r['delivered']], $delivered['results']), 'd', 'pseudo')['Azkar']);

        $ranking = $this->requestAs($members['Brumaire'], 'GET', '/events/ranking?season=2026');
        $this->assertSame([1, 1, 3], array_column($ranking['rows'], 'rank'), 'Azkar et Corbalt ex æquo');
        $this->assertSame('Brumaire', $ranking['me']['person']['pseudo']);
        $this->assertSame([1 => 25, 2 => 18, 3 => 15, 4 => 12, 5 => 10, 6 => 8, 7 => 6, 8 => 4, 9 => 2, 10 => 1], $ranking['scale']);
        $this->assertSame($e->getId(), $ranking['events'][0]['id']);
        $this->assertSame(['place' => null, 'points' => 5], $ranking['me']['cells'][$e->getId()]);
        $this->assertContains(2026, $ranking['seasons']);
        $this->assertCount(3, $this->requestAs($members['Brumaire'], 'GET', '/events/ranking?season=all')['rows']);

        $list = $this->requestAs($members['Brumaire'], 'GET', '/events?group=done');
        $this->assertSame(['Azkar', 'Corbalt'], array_column($list['items'][0]['winners'], 'pseudo'));
        $this->assertEqualsCanonicalizing([$members['Azkar']->getId(), $members['Corbalt']->getId()], $list['laurels'], 'le laurier des gagnants du mois');
        $this->travel('2027-01-25 12:00');
        $this->assertSame([], $this->requestAs($members['Brumaire'], 'GET', '/events')['laurels'], 'plus de laurier après 30 jours');
    }

    public function testCalendarFileInParisTime(): void
    {
        $member = $this->member('Azkar');
        $e = $this->event(V::QUIZ, ['setTitle' => 'Quiz, saison 1 ; manche 2', 'setLocation' => 'Astrub']);
        $this->requestAs($member, 'GET', '/events/' . $e->getSlug() . '.ics');
        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=' . $e->getSlug() . '.ics', $response->headers->get('Content-Disposition'));
        $ics = $response->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("DTSTART;TZID=Europe/Paris:20261220T210000\r\n", $ics);
        $this->assertStringContainsString("DTEND;TZID=Europe/Paris:20261220T220000\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Quiz\, saison 1 \; manche 2', $ics);
        $this->assertStringContainsString('UID:community-event-' . $e->getId() . '@erebor-dofus.fr', $ics);
        $this->assertStringContainsString('TZID:Europe/Paris', $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'lignes repliées à 75 octets');
        }
    }

    public function testNextEventAndItsActions(): void
    {
        $member = $this->member('Azkar');
        $this->event(V::QUIZ, ['setTitle' => 'Plus tard', 'setRegistrationClosesAt' => static::paris('2027-01-09 18:00'), 'setStartsAt' => static::paris('2027-01-10 21:00'), 'setEndsAt' => static::paris('2027-01-10 22:00')]);
        $soon = $this->event(V::QUIZ, ['setTitle' => 'Bientôt', 'setRegistrationClosesAt' => static::paris('2026-12-17 20:00')]);
        $skin = $this->event(V::SKIN, ['setTitle' => 'Skins']);
        foreach (['Velyria', 'Ondine'] as $pseudo) {
            $this->uploadAs($this->member($pseudo), '/events/' . $skin->getSlug() . '/skins', self::png());
        }

        $next = $this->requestAs($member, 'GET', '/events/next');
        $this->assertSame('Skins', $next['event']['title'], 'le dépôt des skins est ouvert depuis le 1ᵉʳ');
        $this->assertSame(['register'], array_column($next['actions'], 'kind'), 'seules les inscriptions qui ferment sous 3 jours');
        $this->assertSame([$soon->getSlug(), V::QUIZ], [$next['actions'][0]['slug'], $next['actions'][0]['type']]);

        $this->travel('2026-12-20 12:00');
        $next = $this->requestAs($member, 'GET', '/events/next');
        $this->assertSame([['vote', 3]], array_map(fn ($a) => [$a['kind'], $a['remaining']], $next['actions']));
        $this->assertSame('Skins', $next['event']['title'], 'ce qui se joue maintenant passe devant');

        $this->travel('2026-12-24 12:00');
        $next = $this->requestAs($member, 'GET', '/events/next');
        $this->assertSame('Plus tard', $next['event']['title'], 'un événement joué qui attend ses résultats passe après le prochain à venir');
    }

    public function testTypePollAndIdeas(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $member = $this->member('Azkar');
        $this->assertNull($this->requestAs($member, 'GET', '/events/type-polls/current')['poll']);

        $poll = $this->requestAs($animator, 'POST', '/admin/events/type-poll', ['question' => 'En janvier ?', 'closesAt' => '2026-12-31T20:00', 'options' => ['Tournoi 2v2', 'Chasse au trésor', 'Loto Skeunk']])['poll'];
        $this->assertSame(201, $this->status());
        $this->requestAs($animator, 'POST', '/admin/events/type-poll', ['closesAt' => '2026-12-31T20:00', 'options' => ['A', 'B']]);
        $this->assertSame(409, $this->status(), 'un seul vote ouvert');

        $voted = $this->requestAs($member, 'PUT', '/events/type-polls/' . $poll['id'] . '/vote', ['optionId' => $poll['options'][1]['id']])['poll'];
        $this->assertSame($poll['options'][1]['id'], $voted['mine']);
        $voted = $this->requestAs($member, 'PUT', '/events/type-polls/' . $poll['id'] . '/vote', ['optionId' => $poll['options'][2]['id']])['poll'];
        $this->assertSame([0, 0, 1], array_column($voted['options'], 'votes'), 'un vote par membre, modifiable');

        $closed = $this->requestAs($animator, 'PUT', '/admin/events/type-polls/' . $poll['id'], ['close' => true])['poll'];
        $this->assertFalse($closed['open']);
        $this->requestAs($member, 'PUT', '/events/type-polls/' . $poll['id'] . '/vote', ['optionId' => $poll['options'][0]['id']]);
        $this->assertSame(422, $this->status());
        $this->assertFalse($this->requestAs($member, 'GET', '/events/type-polls/current')['poll']['open'], 'le dernier vote reste affiché, clos');

        $this->requestAs($member, 'POST', '/events/ideas', ['text' => 'Un concours de pêche au Lac de Cania']);
        $this->assertSame(201, $this->status());
        $this->requestAs($member, 'POST', '/events/ideas', ['text' => str_repeat('x', 301)]);
        $this->assertSame(400, $this->status());
        $ideas = $this->requestAs($animator, 'GET', '/admin/events')['ideasUnseen'];
        $this->assertSame(1, $ideas);
        $this->assertSame('Azkar', $this->requestAs($animator, 'GET', '/admin/events/ideas')['items'][0]['author']['pseudo']);
        $this->requestAs($animator, 'POST', '/admin/events/ideas/seen');
        $this->assertSame(0, $this->requestAs($animator, 'GET', '/admin/events')['ideasUnseen']);
    }

    public function testIllustrationUploadAndManagementTabs(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $uploaded = $this->uploadAs($animator, '/admin/media', self::png(2000, 1000));
        $this->assertSame(201, $this->status(), json_encode($uploaded));
        $this->assertMatchesRegularExpression('/^media:[0-9a-f]{64}$/', $uploaded['illustration']);
        $this->assertSame([1600, 800], [$uploaded['width'], $uploaded['height']]);

        $e = $this->event();
        $updated = $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId(), ['illustration' => $uploaded['illustration'], 'potGoalKamas' => 10_000_000]);
        $this->assertSame('media', $updated['illustration']['kind']);
        $this->assertStringEndsWith('-480.webp', $updated['illustration']['thumbUrl']);
        $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId(), ['slug' => 'nouvelle-adresse']);
        $this->assertSame(422, $this->status(), 'l\'adresse ne change plus après publication');

        // Inscrire, pointer, la cagnotte et la répartition.
        $azkar = $this->member('Azkar');
        $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/registrations', ['userId' => $azkar->getId()]);
        $detail = $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/registrations/' . $azkar->getId() . '/present', ['present' => false]);
        $this->assertFalse($detail['participants'][0]['present']);
        $detail = $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/pot', ['kamas' => 2_000_000, 'note' => 'Don de Vorgan']);
        $this->assertSame(2_000_000, $detail['pot']['kamas']);
        $this->assertTrue($detail['potHistory'][0]['increase']);
        $detail = $this->requestAs($animator, 'PUT', '/admin/events/' . $e->getId() . '/prizes', ['prizes' => [['place' => 1, 'percent' => 70], ['place' => 2, 'percent' => 30]]]);
        $this->assertSame([[1, 70, 1_400_000], [2, 30, 600_000]], array_map(fn ($p) => [$p['place'], $p['percent'], $p['kamas']], $detail['pot']['prizes']));
        $this->assertContains('Azkar', array_column($this->requestAs($animator, 'GET', '/admin/events/members')['items'], 'pseudo'), 'la liste des membres actifs');

        // Annuler : une raison, puis plus d'inscription.
        $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/cancel', []);
        $this->assertSame(400, $this->status());
        $cancelled = $this->requestAs($animator, 'POST', '/admin/events/' . $e->getId() . '/cancel', ['reason' => 'Maintenance du serveur']);
        $this->assertSame(V::M_CANCELLED, $cancelled['moment']);
        $this->requestAs($this->member('Ondine'), 'POST', '/events/' . $e->getSlug() . '/registration', []);
        $this->assertSame(422, $this->status());
    }
}
