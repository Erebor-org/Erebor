<?php

namespace App\Tests\Member;

use App\Entity\Blacklist;
use App\Entity\Characters;
use App\Entity\Member\MembershipRequest;
use App\Entity\Ranks;
use App\Entity\User;
use App\Member\MemberStatus;
use App\Service\AppSettings;
use App\Taverne\Renown\GamesLadder;
use App\Taverne\Renown\LadderQueries;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/** Lot 16, § 6 et 7 : « Les portes », recruter un voyageur, les fiches, le statut forcé, son personnage. */
class DoorsTest extends DatabaseTestCase
{
    private User $enroleur;
    private User $lead;
    private User $meneur;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->makeRank('Néophyte', 0);
        $this->makeRank('Vétéran', 365);
        $this->em->flush();
        $this->enroleur = $this->account('siisko', $this->sheet('Siisko'), 'ROLE_ADMIN');
        $this->lead = $this->account('brumefer', $this->sheet('Brumefer'), 'ROLE_SUPER_ADMIN');
        $this->meneur = $this->account('roi', $this->sheet('Roi'), 'ROLE_OWNERS');
        $this->member = $this->account('alice', $this->sheet('Alice'));
    }

    private function sheet(string $pseudo, bool $archived = false): Characters
    {
        $rank = $this->em->getRepository(Ranks::class)->findOneBy(['name' => 'Néophyte']);
        $character = $this->makeCharacter($pseudo, $rank, '2024-03-10')->setIsArchived($archived);
        $this->em->flush();

        return $character;
    }

    private function account(string $name, ?Characters $character = null, string $role = 'ROLE_USER'): User
    {
        $user = $this->makeUser($name, [$role], $character);
        $this->em->flush();

        return $user;
    }

    private function traveler(string $pseudo, bool $seeks = true): User
    {
        $character = Characters::outsider($pseudo, 'huppermage')->setSeeksGuild($seeks);
        $character->setAnkamaPseudo($seeks ? $pseudo . '#4821' : null);
        $this->em->persist($character);
        $this->em->flush();

        return $this->account(strtolower($pseudo), $character);
    }

    private function request(User $user, Characters $sheet, string $kind = 'MEMBRE'): int
    {
        $request = new MembershipRequest($user, $sheet, $kind);
        $this->em->persist($request);
        $this->em->flush();

        return $request->getId();
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array<string, mixed> */
    private function row(string $sql, array $params = []): array
    {
        return $this->em->getConnection()->fetchAssociative($sql, $params) ?: [];
    }

    private function recruitBody(array $change = []): array
    {
        return $change + ['pseudo' => 'Brindille', 'ankamaPseudo' => 'Brindille#4821', 'class' => 'huppermage', 'recruitedAt' => date('Y-m-d'), 'recruiterId' => $this->enroleur->getCharacterId(), 'confirmed' => true];
    }

    public function testARequestIsAcceptedOnce(): void
    {
        $sheet = $this->sheet('Nyxelle');
        $user = $this->account('nyx');
        $id = $this->request($user, $sheet);
        $this->assertSame(1, $this->requestAs($this->enroleur, 'GET', '/registre/outils/resume')['portes']);
        $shown = $this->requestAs($this->enroleur, 'GET', '/portes')['requests'][0];
        $this->assertSame([$id, 'MEMBRE', 'Nyxelle', null, [$sheet->getId()], false], [$shown['id'], $shown['kind'], $shown['character']['pseudo'], $shown['discord'], array_column($shown['sheets'], 'id'), $shown['blacklisted']]);

        $this->requestAs($this->enroleur, 'POST', "/portes/demandes/$id/valider", []);
        $this->assertSame(200, $this->status());
        $profile = $this->requestAs($user, 'GET', '/user/profile');
        $this->assertSame([true, $sheet->getId(), null], [$profile['member'], $profile['characterId'], $profile['request']], 'membre tout de suite, sans se reconnecter');
        $this->requestAs($this->lead, 'POST', "/portes/demandes/$id/refuser", []);
        $this->assertSame(409, $this->status());

        $doors = $this->requestAs($this->enroleur, 'GET', '/portes');
        $this->assertSame([[], 'Nyxelle', 'Siisko'], [$doors['requests'], $doors['linked'][0]['character']['pseudo'], $doors['linked'][0]['by']]);
        $this->assertSame(['account.linked'], array_column($this->events(), 'type'));
        $this->assertSame([], HttpRecorder::$requests, 'un seul message par demande, déjà parti');
    }

    public function testARefusalLeavesTheSheetAlone(): void
    {
        $user = $this->account('nyx');
        $sheet = $this->sheet('Nyxelle');
        $this->requestAs($this->enroleur, 'POST', '/portes/demandes/' . $this->request($user, $sheet) . '/refuser', []);
        $this->assertSame(200, $this->status());
        $this->assertSame(['REFUSEE', null], [$this->requestAs($user, 'GET', '/user/profile')['request']['state'], $this->row('SELECT character_id FROM "user" WHERE id = ?', [$user->getId()])['character_id']]);
        $this->assertSame(['account.link_refused'], array_column($this->events(), 'type'));
    }

    public function testADuplicatedPseudoLetsTheRecruiterChoose(): void
    {
        [$first, $second] = [$this->sheet('Double'), $this->sheet('Double')];
        $other = $this->sheet('Autre');
        $user = $this->account('double');
        $id = $this->request($user, $first);
        $this->assertSame([$first->getId(), $second->getId()], array_column($this->requestAs($this->enroleur, 'GET', '/portes')['requests'][0]['sheets'], 'id'));
        $this->requestAs($this->enroleur, 'POST', "/portes/demandes/$id/valider", ['characterId' => $other->getId()]);
        $this->assertSame(409, $this->status(), 'jamais une fiche sans rapport');
        $this->requestAs($this->enroleur, 'POST', "/portes/demandes/$id/valider", ['characterId' => $second->getId()]);
        $this->assertSame($second->getId(), $this->requestAs($user, 'GET', '/user/profile')['characterId']);
    }

    public function testATakenOrBlacklistedSheetIsNotLinked(): void
    {
        $sheet = $this->sheet('Nyxelle');
        $id = $this->request($this->account('nyx'), $sheet);
        $this->account('plus-rapide', $sheet);
        $this->assertSame([], $this->requestAs($this->enroleur, 'GET', '/portes')['requests'][0]['sheets']);
        $this->requestAs($this->enroleur, 'POST', "/portes/demandes/$id/valider", []);
        $this->assertSame(409, $this->status());

        $this->em->persist((new Blacklist())->setPseudo('Banni')->setAnkamaPseudo('b#1')->setReason('triche'));
        $id = $this->request($this->account('banni'), $this->sheet('Banni'));
        $this->requestAs($this->enroleur, 'POST', "/portes/demandes/$id/valider", []);
        $this->assertSame(409, $this->status());
        $this->assertSame([], $this->events());
    }

    public function testUnlinkingIsForTheRoundTable(): void
    {
        $sheet = $this->sheet('Nyxelle');
        $user = $this->account('nyx', $sheet);
        $path = '/portes/comptes/' . $user->getId() . '/fiche';
        $this->requestAs($this->enroleur, 'DELETE', $path);
        $this->assertSame(403, $this->status());
        $this->requestAs($this->lead, 'DELETE', $path);
        $this->assertSame(200, $this->status());
        $this->assertFalse($this->requestAs($user, 'GET', '/user/profile')['member']);
        $this->assertSame('Nyxelle', $this->row('SELECT pseudo FROM characters WHERE id = ?', [$sheet->getId()])['pseudo'], 'la fiche reste');
        $this->requestAs($this->lead, 'DELETE', '/portes/comptes/' . $this->meneur->getId() . '/fiche');
        $this->assertSame(403, $this->status(), 'un compte de gestion : seulement un Meneur');

        // La chronique le dit à la table ronde, pas aux membres.
        $types = fn (User $who) => array_column($this->requestAs($who, 'GET', '/characters/' . $sheet->getId() . '/chronicle'), 'type');
        $this->assertContains('account.unlinked', $types($this->lead));
        $this->assertNotContains('account.unlinked', $types($this->member));
    }

    public function testOnlyTravelersOfTyleziaWhoSeekAreListed(): void
    {
        $this->traveler('Brindille');
        $this->traveler('Tranquille', false);
        $this->traveler('Banni');
        $this->em->persist((new Blacklist())->setPseudo('X')->setAnkamaPseudo('Banni#4821')->setReason('triche'));
        $this->em->flush();
        $this->em->getConnection()->executeStatement("INSERT INTO all_characters (pseudo, class, circle, server, is_archived, seeks_guild) SELECT 'Ailleurs', 'iop', 'EXTERIEUR', 'AUTRE', false, false");
        $this->assertSame(['Brindille'], array_column($this->requestAs($this->enroleur, 'GET', '/portes')['travelers'], 'pseudo'));
        $this->requestAs($this->member, 'GET', '/portes');
        $this->assertSame(403, $this->status());
    }

    public function testRecruitingKeepsTheRowTheAccountAndSendsOneMessage(): void
    {
        $user = $this->traveler('Brindille');
        $id = $user->getCharacterId();
        $this->em->getConnection()->executeStatement("INSERT INTO renown_entry (user_id, ladder, points, source, ref_id, day, season, created_at) VALUES (?, 'JEUX', 900, 'DAILY', 1, '2026-12-01', '2026-12', now() - interval '1 day')", [$user->getId()]);

        $this->requestAs($this->enroleur, 'POST', "/portes/voyageurs/$id/recruter", $this->recruitBody(['confirmed' => false]));
        $this->assertSame(400, $this->status(), 'sans la case, rien');
        $answer = $this->requestAs($this->enroleur, 'POST', "/portes/voyageurs/$id/recruter", $this->recruitBody(['mules' => [['pseudo' => 'Brinmule', 'ankamaPseudo' => 'b#2', 'class' => 'iop']]]));
        $this->assertSame([200, $id, 'Néophyte'], [$this->status(), $answer['id'] ?? null, $answer['rank'] ?? null]);

        $row = $this->row('SELECT circle, seeks_guild, recruiter_id, server, joined_guild_at FROM all_characters WHERE id = ?', [$id]);
        $this->assertSame(['GUILDE', false, $this->enroleur->getCharacterId(), 'TYLEZIA'], [$row['circle'], $row['seeks_guild'], $row['recruiter_id'], $row['server']]);
        $profile = $this->requestAs($user, 'GET', '/user/profile');
        $this->assertSame([true, $id, 'MEMBRE'], [$profile['member'], $profile['characterId'], $profile['status']['key']]);
        $this->assertCount(1, HttpRecorder::$requests, '« Nouveau membre », une fois');
        $this->assertSame([], $this->events(), 'une arrivée se déduit de la date ; ses mules arrivent avec lui');

        $this->requestAs($this->enroleur, 'POST', "/portes/voyageurs/$id/recruter", $this->recruitBody());
        $this->assertSame(409, $this->status(), 'déjà fait');
        $this->assertCount(1, HttpRecorder::$requests);

        // La Renommée d'avant reste à lui, sans compter dans les classements de la guilde.
        $ladders = static::getContainer()->get(LadderQueries::class);
        $this->assertSame(900, $ladders->total($user->getId(), 'JEUX'));
        $this->assertSame([[], [], []], [$ladders->ranking('JEUX'), $ladders->top('JEUX', null, 10), static::getContainer()->get(GamesLadder::class)->standings('2026-12')]);
        $this->em->getConnection()->executeStatement("INSERT INTO renown_entry (user_id, ladder, points, source, ref_id, day, season, created_at) VALUES (?, 'JEUX', 50, 'DAILY', 2, '2026-12-01', '2026-12', now() + interval '1 minute')", [$user->getId()]);
        $this->assertSame([50, 50], [$ladders->ranking('JEUX')[0]['points'], static::getContainer()->get(GamesLadder::class)->standings('2026-12')[$user->getId()]['renown']]);
    }

    public function testAddingAMemberProposesTheTraveler(): void
    {
        $user = $this->traveler('Brindille');
        $found = $this->requestAs($this->enroleur, 'GET', '/characters/lookup?pseudo=brindille');
        $this->assertSame(['EXTERIEUR', 'Brindille', 'huppermage', 'Brindille#4821', 'brindille'], [$found['circle'], $found['traveler']['pseudo'], $found['traveler']['class'], $found['traveler']['ankamaPseudo'], $found['traveler']['username']]);

        $body = $this->recruitBody(['class' => 'iop', 'ankamaPseudo' => 'autre#1']);
        $this->requestAs($this->enroleur, 'POST', '/characters', $body);
        $this->assertSame(409, $this->status());
        $created = $this->requestAs($this->enroleur, 'POST', '/characters', $body + ['notTheTraveler' => true]);
        $this->assertSame(200, $this->status());
        $this->assertNotSame($user->getCharacterId(), $created['id']);

        $profile = $this->requestAs($user, 'GET', '/user/profile');
        $this->assertSame([false, true], [$profile['member'], $profile['character']['pseudoTaken']], 'le voyageur est invité à changer de pseudo');
    }

    public function testNotHimNeverHidesAMember(): void
    {
        $this->requestAs($this->enroleur, 'POST', '/characters', $this->recruitBody(['pseudo' => 'Alice', 'notTheTraveler' => true]));
        $this->assertSame(409, $this->status());
    }

    public function testFriendsAndTheirSheets(): void
    {
        $sheet = $this->sheet('Corbalt', true);
        $friend = $this->account('corbalt', $sheet)->setDiscordRoles(false, true);
        $traveler = $this->traveler('Brindille');
        $friends = $this->requestAs($this->enroleur, 'GET', '/portes')['friends'];
        $this->assertSame([['Corbalt', '2024-03', 'Néophyte']], array_map(fn (array $f) => [$f['character']['pseudo'], $f['since'], $f['rank']], $friends));

        $seen = $this->requestAs($this->member, 'GET', '/fiches/' . $sheet->getId());
        $this->assertSame(['AMI', '2024-03'], [$seen['status'], $seen['since']]);
        $this->assertArrayNotHasKey('ankamaPseudo', $seen);
        $this->requestAs($this->member, 'GET', '/fiches/' . $traveler->getCharacterId());
        $this->assertSame(404, $this->status(), 'un voyageur : les enrôleurs seulement');
        $this->assertSame('Brindille#4821', $this->requestAs($this->enroleur, 'GET', '/fiches/' . $traveler->getCharacterId())['ankamaPseudo']);
        $this->requestAs($this->enroleur, 'GET', '/fiches/' . $this->member->getCharacterId());
        $this->assertSame(404, $this->status(), 'un membre a sa fiche au registre');
        static::getContainer()->get(AppSettings::class)->set(AppSettings::OPEN_TO_FRIENDS, true);
        $this->requestAs($friend, 'GET', '/fiches/' . $sheet->getId());
        $this->assertSame(403, $this->status());
    }

    public function testAMeneurForcesAStatus(): void
    {
        $user = $this->traveler('Brindille');
        $path = '/admin/users/' . $user->getId();
        $this->requestAs($this->lead, 'PUT', $path, ['forcedStatus' => 'AMI']);
        $this->assertSame(403, $this->status());
        foreach (['MEMBRE', 'ROI', 3] as $wrong) {
            $this->requestAs($this->meneur, 'PUT', $path, ['forcedStatus' => $wrong]);
            $this->assertSame(400, $this->status());
        }
        $answer = $this->requestAs($this->meneur, 'PUT', $path, ['forcedStatus' => 'AMI'])['user'];
        $this->assertSame(['AMI', 'AMI'], [$answer['forcedStatus'], $answer['status']['key']]);
        $listed = array_column($this->requestAs($this->meneur, 'GET', '/admin/users'), null, 'id')[$user->getId()];
        $this->assertSame(['AMI', 'AMI', 'EXTERIEUR'], [$listed['forcedStatus'], $listed['status']['key'], $listed['character']['circle']]);
        $this->requestAs($this->meneur, 'PUT', $path, ['forcedStatus' => null]);
        $this->assertNull($this->em->find(User::class, $user->getId())->getForcedStatus());

        $events = $this->em->getConnection()->fetchAllAssociative("SELECT character_id, character_pseudo FROM guild_event WHERE type = 'account.status_forced'");
        $this->assertSame(array_fill(0, 2, ['character_id' => null, 'character_pseudo' => 'Brindille']), $events, 'noté, sans fiche de la guilde');

        // Un membre actif reste membre.
        $this->requestAs($this->meneur, 'PUT', '/admin/users/' . $this->member->getId(), ['forcedStatus' => 'VOYAGEUR']);
        $this->assertTrue($this->requestAs($this->member, 'GET', '/user/profile')['member']);
    }

    public function testRemovingAnOutsiderFreesItsPseudo(): void
    {
        $user = $this->traveler('Brindille');
        $id = $user->getCharacterId();
        $this->requestAs($this->meneur, 'DELETE', '/admin/users/' . $user->getId());
        $this->assertSame(200, $this->status());
        $this->assertSame(['is_archived' => true], $this->row('SELECT is_archived FROM all_characters WHERE id = ?', [$id]), 'gardé');
        $this->assertSame('unknown', $this->requestAs($this->enroleur, 'GET', '/characters/lookup?pseudo=Brindille')['status']);
    }

    public function testATravelerEditsOnlyTheirOwnCharacter(): void
    {
        $user = $this->traveler('Brindille');
        $change = ['pseudo' => 'Brindillette', 'class' => 'iop', 'sex' => 0, 'level' => 180, 'server' => 'AUTRE', 'seeksGuild' => false];
        $this->requestAs($user, 'PUT', '/me/character', $change);
        $this->assertSame(403, $this->status(), 'fermé tant que le réglage est coupé');
        static::getContainer()->get(AppSettings::class)->set(AppSettings::OPEN_TO_TRAVELERS, true);
        $answer = $this->requestAs($user, 'PUT', '/me/character', $change)['user']['character'];
        $this->assertSame(['Brindillette', 'iop', 0, 180, 'AUTRE', false, null], [$answer['pseudo'], $answer['class'], $answer['sex'], $answer['level'], $answer['server'], $answer['seeksGuild'], $answer['ankamaPseudo']]);
        $this->assertSame('pseudo_taken', $this->requestAs($user, 'PUT', '/me/character', ['pseudo' => 'Alice', 'server' => 'TYLEZIA'] + $change)['code']);
        $back = $this->requestAs($user, 'PUT', '/me/character', ['server' => 'TYLEZIA', 'seeksGuild' => true, 'ankamaPseudo' => 'b#1'] + $change);
        $this->assertTrue($back['user']['character']['seeksGuild']);
        $this->assertSame([], $this->events());

        $this->requestAs($this->member, 'PUT', '/me/character', $change);
        $this->assertSame(409, $this->status(), 'une fiche du registre ne se change pas ici');
    }
}
