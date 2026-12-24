<?php

namespace App\Tests\Member;

use App\Discord\DiscordAccounts;
use App\Discord\DiscordIdentity;
use App\Discord\DiscordTickets;
use App\Entity\Blacklist;
use App\Entity\Characters;
use App\Entity\DiscordAuthTicket;
use App\Entity\Member\MembershipRequest;
use App\Entity\Ranks;
use App\Entity\User;
use App\Member\EntryError;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/** Lot 16, § 4 et 5 : chaque chemin pour entrer sur le site. */
class EntryTest extends DatabaseTestCase
{
    private Ranks $rank;
    private int $discordIds = 0;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->newAddress();
        $this->rank = $this->makeRank('Néophyte', 0);
        $this->em->flush();
    }

    /** Un compteur de débit neuf (il est gardé sur fichiers). */
    private function newAddress(): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
    }

    private function sheet(string $pseudo, bool $archived = false): Characters
    {
        $rank = $this->em->find(Ranks::class, $this->rank->getId());
        $character = $this->makeCharacter($pseudo, $rank, '2024-03-10')->setIsArchived($archived);
        $this->em->flush();

        return $character;
    }

    private function ticket(?bool $isMember = false, ?bool $isFriend = false): string
    {
        $identity = new DiscordIdentity((string) (123456789012345000 + ++$this->discordIds), 'brindille_', null, null, true, $isMember, $isFriend);

        return static::getContainer()->get(DiscordTickets::class)->issue(DiscordAuthTicket::TICKET, null, $identity->toArray());
    }

    private function post(string $path, array $body): array
    {
        $this->client->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    /** @return list<string> */
    private function sent(string $channel = 'recrutement'): array
    {
        return array_column(HttpRecorder::sentTo('/webhook/' . $channel), 'event');
    }

    private function row(string $sql, array $params = []): array
    {
        return $this->em->getConnection()->fetchAssociative($sql, $params) ?: [];
    }

    public function testAMemberWithTheRoleIsLinkedAtOnce(): void
    {
        $sheet = $this->sheet('Tisonne');
        $ticket = $this->ticket(isMember: true);

        $found = $this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => ' tisonne ', 'ticket' => $ticket]);
        $this->assertSame(['pseudo' => 'Tisonne', 'class' => 'Iop', 'sex' => $sheet->getDisplaySex(), 'since' => '2024-03', 'until' => null, 'direct' => true], $found);

        $session = $this->post('/entree/relier', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne', 'ticket' => $ticket]);
        $this->assertSame(201, $this->status());
        $this->assertNotEmpty($session['token']);
        $this->assertTrue($session['user']['member']);
        $this->assertSame('MEMBRE', $session['user']['status']['key']);
        $this->assertSame($sheet->getId(), $session['user']['characterId']);
        $this->assertSame('Tisonne', $session['user']['username'], 'l\'identifiant vient du pseudo');
        $this->assertSame(['account_created'], $this->sent());

        // Le ticket a servi, et la fiche n'est plus libre.
        $this->assertSame('discord_ticket', $this->post('/entree/relier', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne', 'ticket' => $ticket])['code']);
        $this->assertSame(EntryError::NOT_FOUND, $this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne', 'ticket' => $this->ticket(true)])['error']);
    }

    /** @dataProvider unproven */
    public function testWithoutProofARequestIsSent(string $kind, ?bool $isMember, ?bool $isFriend): void
    {
        $sheet = $this->sheet('Nyxelle', $kind === 'ANCIEN');
        $ticket = $this->ticket($isMember, $isFriend);
        $this->assertFalse($this->post('/entree/recherche', ['kind' => $kind, 'pseudo' => 'Nyxelle', 'ticket' => $ticket])['direct']);

        $session = $this->post('/entree/relier', ['kind' => $kind, 'pseudo' => 'Nyxelle', 'ticket' => $ticket]);
        $this->assertSame(201, $this->status());
        $this->assertFalse($session['user']['member']);
        $this->assertNull($session['user']['characterId'], 'pas de personnage tant que personne n\'a vérifié');
        $this->assertSame(['EN_ATTENTE', $kind, 'Nyxelle'], [$session['user']['request']['state'], $session['user']['request']['kind'], $session['user']['request']['pseudo']]);
        $this->assertSame(['membership_requested'], $this->sent());
        $this->assertSame($sheet->getId(), $this->row('SELECT character_id FROM membership_request')['character_id']);

        // Une seule demande à la fois, et pas de personnage en attendant.
        $user = $this->em->find(User::class, $session['user']['id']);
        $this->assertSame('pending', $this->requestAs($user, 'POST', '/entree/relier', ['kind' => $kind, 'pseudo' => 'Nyxelle'])['code']);
        $this->assertSame('pending', $this->requestAs($user, 'POST', '/entree/personnage', ['pseudo' => 'Autre', 'class' => 'iop'])['code']);
        $this->assertSame(['membership_requested'], $this->sent());
        $this->assertSame('EN_ATTENTE', $this->requestAs($user, 'GET', '/user/profile')['request']['state']);
    }

    public static function unproven(): iterable
    {
        yield 'membre sans rôle' => ['MEMBRE', false, false];
        yield 'membre, Discord muet' => ['MEMBRE', null, null];
        yield 'membre avec le rôle des anciens' => ['MEMBRE', false, true];
        yield 'ancien sans rôle' => ['ANCIEN', false, false];
        yield 'ancien avec le rôle membre' => ['ANCIEN', true, false];
    }

    public function testAFormerMemberComesBackAsAFriend(): void
    {
        $sheet = $this->sheet('Corbalt', true);
        $ticket = $this->ticket(isFriend: true);
        $found = $this->post('/entree/recherche', ['kind' => 'ANCIEN', 'pseudo' => 'Corbalt', 'ticket' => $ticket]);
        $this->assertSame(['2024-03', (new \DateTime())->format('Y-m'), true], [$found['since'], $found['until'], $found['direct']]);

        $session = $this->post('/entree/relier', ['kind' => 'ANCIEN', 'pseudo' => 'Corbalt', 'ticket' => $ticket]);
        $this->assertSame($sheet->getId(), $session['user']['characterId']);
        $this->assertSame(['AMI', false, false], [$session['user']['status']['key'], $session['user']['status']['open'], $session['user']['member']]);
    }

    public function testEveryDeadEndGivesTheSameAnswer(): void
    {
        $taken = $this->sheet('DejaRelie');
        $this->makeUser('proprio', ['ROLE_USER'], $taken);
        $this->sheet('Archive', true);
        $this->sheet('Banni');
        $this->sheet('BanniAnkama');
        $this->em->persist((new Blacklist())->setPseudo('Banni')->setAnkamaPseudo('x#1')->setReason('triche'));
        $this->em->persist((new Blacklist())->setPseudo('Autre')->setAnkamaPseudo('BanniAnkama#0000')->setReason('triche'));
        $this->em->persist(Characters::outsider('Voyageuse', 'iop'));
        $main = $this->sheet('Principal');
        $this->makeMule('Mulette', $main);
        $this->em->flush();

        $ticket = $this->ticket(true, true);
        $answers = [];
        foreach (['Inconnu', 'DejaRelie', 'Archive', 'Banni', 'BanniAnkama', 'Voyageuse', 'Mulette', 'Princip', 'Princip%'] as $pseudo) {
            $this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => $pseudo, 'ticket' => $ticket]);
            $answers[$this->status() . ' ' . $this->client->getResponse()->getContent()][] = $pseudo;
        }
        $this->assertCount(1, $answers, json_encode($answers));
        $this->assertStringStartsWith('404 ', array_key_first($answers));

        $this->newAddress();
        $this->assertSame('not_found', $this->post('/entree/relier', ['kind' => 'MEMBRE', 'pseudo' => 'DejaRelie', 'ticket' => $ticket])['code']);
        $this->assertSame('not_found', $this->post('/register', ['username' => 'intrus', 'password' => 'secret123', 'pseudo' => 'Banni'])['code']);
        $this->assertSame('not_found', $this->post('/entree/recherche', ['kind' => 'ANCIEN', 'pseudo' => 'Principal', 'ticket' => $ticket])['code'], 'un membre actif n\'est pas un ancien');
        $this->assertSame([], $this->sent());
    }

    public function testADuplicatedPseudoIsAlwaysChecked(): void
    {
        $this->sheet('Double');
        $this->sheet('Double');
        $this->assertFalse($this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => 'Double', 'ticket' => $this->ticket(true)])['direct']);
    }

    public function testATravelerCreatesACharacter(): void
    {
        $session = $this->post('/entree/personnage', [
            'pseudo' => ' Brindille ', 'server' => 'TYLEZIA', 'class' => 'huppermage', 'sex' => 1, 'level' => 164,
            'seeksGuild' => true, 'ankamaPseudo' => 'Brindille#4821', 'ticket' => $this->ticket(),
        ]);
        $this->assertSame(201, $this->status());
        $this->assertSame(['VOYAGEUR', false], [$session['user']['status']['key'], $session['user']['member']]);
        $this->assertSame(['Brindille', 'EXTERIEUR', null], [$session['user']['character']['pseudo'], $session['user']['character']['circle'], $session['user']['character']['rank']]);

        $row = $this->row('SELECT c.*, p.level FROM all_characters c JOIN played_character_profile p ON p.character_id = c.id');
        $this->assertSame(['Brindille#4821', true, 1, 164, 'TYLEZIA'], [$row['ankama_pseudo'], $row['seeks_guild'], $row['sex'], $row['level'], $row['server']]);
        $this->assertSame([], HttpRecorder::$requests, 'aucun message Discord');
        $this->assertSame([], $this->events(), 'rien au journal de la guilde');
    }

    public function testWithoutSeekingTheAnkamaPseudoIsNotKept(): void
    {
        $this->post('/entree/personnage', ['pseudo' => 'Discret', 'class' => 'iop', 'ankamaPseudo' => 'discret#1', 'ticket' => $this->ticket(isFriend: true)]);
        $this->assertSame(201, $this->status());
        $this->assertNull($this->row('SELECT ankama_pseudo FROM all_characters')['ankama_pseudo']);
        $this->assertSame('AMI', json_decode($this->client->getResponse()->getContent(), true)['user']['status']['key'], 'son rôle Discord en fait un ami');
    }

    /** @dataProvider invalid */
    public function testInvalidCharacters(array $change): void
    {
        $body = $change + ['pseudo' => 'Brindille', 'class' => 'iop', 'ticket' => $this->ticket()];
        $this->assertSame('invalid', $this->post('/entree/personnage', $body)['code']);
        $this->assertSame([], $this->row('SELECT 1 FROM "user"'));
    }

    public static function invalid(): iterable
    {
        yield 'sans pseudo' => [['pseudo' => '  ']];
        yield 'classe inconnue' => [['class' => 'barde']];
        yield 'serveur inconnu' => [['server' => 'DRACONIROS']];
        yield 'niveau trop haut' => [['level' => 201]];
        yield 'niveau en texte' => [['level' => '164']];
        yield 'apparence inconnue' => [['sex' => 2]];
        yield 'cherche sans pseudo Ankama' => [['seeksGuild' => true]];
        yield 'cherche depuis un autre serveur' => [['seeksGuild' => true, 'server' => 'AUTRE', 'ankamaPseudo' => 'x#1']];
    }

    public function testATakenPseudoSaysOnlyThat(): void
    {
        $this->makeMule('Mulette', $this->sheet('Siisko'));
        $this->em->persist(Characters::outsider('Voyageuse', 'iop'));
        $this->em->flush();
        $ticket = $this->ticket();
        foreach (['siisko' => ['Siisko', true], 'Mulette' => ['Mulette', true], 'voyageuse' => ['Voyageuse', false]] as $pseudo => [$shown, $inRegistry]) {
            $this->assertSame(
                ['error' => "Le pseudo « $shown » est déjà pris.", 'code' => 'pseudo_taken', 'pseudo' => $shown, 'inRegistry' => $inRegistry],
                $this->post('/entree/personnage', ['pseudo' => $pseudo, 'class' => 'iop', 'ticket' => $ticket])
            );
        }
        // Un homonyme d'un autre serveur ne gêne personne, et le ticket marche encore.
        $this->post('/entree/personnage', ['pseudo' => 'Siisko', 'class' => 'iop', 'server' => 'AUTRE', 'ticket' => $ticket]);
        $this->assertSame(201, $this->status());
    }

    public function testTheBlacklistIsRefusedWithoutAReason(): void
    {
        $this->em->persist((new Blacklist())->setPseudo('Banni')->setAnkamaPseudo('banni#1')->setReason('triche'));
        $this->em->flush();
        $ticket = $this->ticket();
        $byPseudo = $this->post('/entree/personnage', ['pseudo' => 'banni', 'class' => 'iop', 'ticket' => $ticket]);
        $this->assertSame([403, 'refused'], [$this->status(), $byPseudo['code']]);
        $byAnkama = $this->post('/entree/personnage', ['pseudo' => 'Innocent', 'class' => 'iop', 'seeksGuild' => true, 'ankamaPseudo' => 'BANNI#1', 'ticket' => $ticket]);
        $this->assertSame($byPseudo, $byAnkama);
        $this->assertDoesNotMatchRegularExpression('/blacklist|triche/i', json_encode($byPseudo));
        $this->assertSame(['entry_refused', 'entry_refused'], $this->sent('blacklist'), 'la table ronde est prévenue');
        $this->assertSame([], $this->row('SELECT 1 FROM "user"'));
    }

    public function testAConnectedTravelerRecognizedLaterKeepsTheOldCharacterAside(): void
    {
        $created = $this->post('/entree/personnage', ['pseudo' => 'Brindille', 'class' => 'iop', 'seeksGuild' => true, 'ankamaPseudo' => 'b#1', 'ticket' => $this->ticket()]);
        $this->assertSame('already', $this->requestAs($this->em->find(User::class, $created['user']['id']), 'POST', '/entree/personnage', ['pseudo' => 'Deux', 'class' => 'iop'])['code']);
        $sheet = $this->sheet('Tisonne');
        $user = $this->em->find(User::class, $created['user']['id']);
        $user->setDiscordRoles(true, false);
        $this->em->flush();

        $answer = $this->requestAs($user, 'POST', '/entree/relier', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne']);
        $this->assertSame(200, $this->status());
        $this->assertArrayNotHasKey('token', $answer);
        $this->assertTrue($answer['user']['member']);
        $this->assertSame($sheet->getId(), $answer['user']['characterId']);
        $this->assertSame(['account_linked'], $this->sent());
        $old = $this->row("SELECT is_archived, seeks_guild FROM all_characters WHERE pseudo = 'Brindille'");
        $this->assertSame(['is_archived' => true, 'seeks_guild' => false], $old, 'gardé, sans compte');

        $this->assertSame('already', $this->requestAs($user, 'POST', '/entree/relier', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne'])['code'], 'une seule fiche par compte');
    }

    public function testARefusedPersonCanCreateACharacter(): void
    {
        $sheet = $this->sheet('Nyxelle');
        $user = $this->makeUser('nyx', ['ROLE_USER']);
        $lead = $this->makeUser('lead', ['ROLE_ADMIN']);
        $request = new MembershipRequest($user, $sheet, MembershipRequest::KIND_MEMBER);
        $request->decide(false, $lead);
        $this->em->persist($request);
        $this->em->flush();

        $this->assertSame('REFUSEE', $this->requestAs($user, 'GET', '/user/profile')['request']['state']);
        $this->requestAs($user, 'POST', '/entree/personnage', ['pseudo' => 'Nouvelle', 'class' => 'iop']);
        $this->assertSame(200, $this->status());
    }

    public function testNoTicketAnExpiredTicketOrTooManyTries(): void
    {
        $this->sheet('Tisonne');
        $this->assertSame('discord_ticket', $this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne'])['code']);
        $ticket = $this->ticket(true);
        $this->assertSame(1800, DiscordAuthTicket::TTL[DiscordAuthTicket::TICKET], '30 minutes pour remplir sa fiche');
        $this->em->getConnection()->executeStatement("UPDATE discord_auth_ticket SET expires_at = now() - interval '1 second'");
        $this->em->clear();
        foreach (['recherche', 'relier', 'personnage'] as $route) {
            $this->assertSame('discord_ticket', $this->post('/entree/' . $route, ['kind' => 'MEMBRE', 'pseudo' => 'Tisonne', 'class' => 'iop', 'ticket' => $ticket])['code'], $route);
        }

        $this->newAddress();
        for ($i = 0; $i < 10; ++$i) {
            $this->post('/entree/recherche', ['kind' => 'MEMBRE', 'pseudo' => 'x', 'ticket' => 'faux']);
        }
        $this->post('/entree/personnage', []);
        $this->assertSame(429, $this->status(), 'un seul compteur pour les trois routes');
        $this->post('/register', ['username' => 'encore', 'password' => 'secret123', 'pseudo' => 'x']);
        $this->assertSame(429, $this->status(), 'et pour l\'inscription');
    }

    public function testTwoAccountsWithTheSamePseudoGetTwoUsernames(): void
    {
        $this->makeUser('Brindille', ['ROLE_USER']);
        $this->em->flush();
        $this->assertSame('Brindille2', $this->post('/entree/personnage', ['pseudo' => 'Brindille', 'class' => 'iop', 'ticket' => $this->ticket()])['user']['username']);
        $this->assertSame('Al-erebor', $this->post('/entree/personnage', ['pseudo' => 'Al', 'class' => 'iop', 'ticket' => $this->ticket()])['user']['username']);
    }

    public function testRolesAreRefreshedKeptWhenDiscordIsDownAndForgottenWhenUnlinked(): void
    {
        $accounts = static::getContainer()->get(DiscordAccounts::class);
        $user = $this->makeUser('ami', ['ROLE_USER']);
        $this->em->flush();
        $identity = static fn (?bool $member, ?bool $friend) => new DiscordIdentity('123456789012345678', 'ami', null, null, null, $member, $friend);
        $accounts->link($user, $identity(false, true));
        $this->assertTrue($user->isDiscordFriend());
        $accounts->refresh($user, $identity(null, null));
        $this->assertTrue($user->isDiscordFriend(), 'Discord en panne : rien ne change');
        $accounts->refresh($user, $identity(true, false));
        $this->assertSame([true, false], [$user->isDiscordMember(), $user->isDiscordFriend()]);
        $accounts->unlink($user, $user);
        $this->assertNull($user->isDiscordMember());
    }
}
