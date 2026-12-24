<?php

namespace App\Tests\Notification;

use App\Discord\DiscordIdentity;
use App\Discord\DiscordTickets;
use App\Entity\Characters;
use App\Entity\DiscordAuthTicket;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/**
 * Salon « recrutement » (lot 08, étape 7) : « Nouveau compte » à chaque inscription, avec ou
 * sans Discord, et « Profil complété » une seule fois, pour les comptes créés après la mise en
 * ligne seulement. Sans appel réseau réel (HttpRecorder).
 */
class RecruitmentNotificationsTest extends DatabaseTestCase
{
    private const PAYSAN = 28;
    private const MINEUR = 24;

    private Characters $main;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        foreach ([self::PAYSAN => 'Paysan', self::MINEUR => 'Mineur'] as $id => $name) {
            $this->em->persist((new DofusJob($id))->setName($name)->setCategory(DofusJob::RECOLTE));
        }
        $this->main = $this->makeCharacter('Galadriel', $this->makeRank('Néophyte', 0));
        $this->em->flush();
        $this->makeMule('Celeborn', $this->main);
        $this->em->flush();
    }

    private function sent(): array
    {
        return HttpRecorder::sentTo('/webhook/recrutement');
    }

    public function testAnAccountCreatedWithDiscordSaysSo(): void
    {
        $identity = new DiscordIdentity('123456789012345678', 'galadriel_lothlorien', 'Galadriel', null, true, true, false);
        $ticket = static::getContainer()->get(DiscordTickets::class)->issue(DiscordAuthTicket::TICKET, null, $identity->toArray());
        $this->client->request('POST', '/entree/relier', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'kind' => 'MEMBRE', 'pseudo' => $this->main->getPseudo(), 'ticket' => $ticket,
        ]));
        $this->assertResponseIsSuccessful();

        $message = $this->sent()[0];
        $embed = $message['embeds'][0];
        $this->assertSame('account_created', $message['event']);
        $this->assertSame('**Galadriel** vient de créer un compte avec Discord.', $embed['description']);
        $this->assertSame(['Personnage lié', 'Rôle', 'Discord'], array_column($embed['fields'], 'name'));
        $this->assertSame('Galadriel (@galadriel_lothlorien)', $embed['fields'][2]['value']);
        $this->assertTrue($message['data']['viaDiscord']);
        $this->assertStringNotContainsString('123456789012345678', json_encode($message), 'jamais l\'ID Discord');

        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['username' => 'Galadriel']);
        $this->assertNotNull($user->getCreatedAt(), 'la date de création est notée à l\'inscription');
    }

    public function testANewAccountAnnouncesItsCompletedProfileOnce(): void
    {
        $member = $this->makeUser('galadriel', ['ROLE_USER'], $this->main)->setCreatedAt(new \DateTimeImmutable('-1 day'));
        $this->em->flush();
        $this->fillProfile($member);

        $this->requestAs($member, 'POST', '/me/onboarding/steps/characters');
        $this->requestAs($member, 'POST', '/me/onboarding/steps/jobs');
        $this->assertSame([], $this->sent(), 'rien tant que les trois étapes obligatoires ne sont pas faites');
        $state = $this->requestAs($member, 'POST', '/me/onboarding/steps/contact');
        $this->assertTrue($state['completed']);

        $messages = $this->sent();
        $this->assertCount(1, $messages);
        $embed = $messages[0]['embeds'][0];
        $this->assertSame('profile_completed', $messages[0]['event']);
        $this->assertSame('✅ Profil complété', $embed['title']);
        $this->assertStringContainsString('**Galadriel** a terminé son parcours d\'accueil', $embed['description']);
        $this->assertSame('https://erebor-dofus.fr/membres?fiche=' . $this->main->getId(), $embed['url']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertSame('**Galadriel** · Iop · niv. 199 · Terre/Feu', $fields['Personnage principal']);
        $this->assertSame('**Celeborn** · Cra · niveau non précisé', $fields['Autres personnages']);
        $this->assertSame('Galadriel : Paysan 200, Mineur 60', $fields['Métiers']);
        $this->assertSame("Lundi : soir, nuit\nSamedi : matin", $fields['Disponibilités']);
        $this->assertSame('Parfois', $fields['Vocal']);
        $this->assertSame('Français, Anglais', $fields['Langues']);
        $this->assertSame('PvM et donjons, Succès', $fields['Envies']);
        $this->assertSame('Craft d\'objets', $fields['Peut aider pour']);
        $this->assertArrayNotHasKey('Rôle en groupe', $fields, 'une rubrique vide est omise');

        // Une étape revalidée plus tard ne renvoie rien.
        HttpRecorder::reset();
        $this->requestAs($member, 'POST', '/me/onboarding/steps/contact');
        $this->requestAs($member, 'POST', '/me/onboarding/steps/interests');
        $this->assertSame([], $this->sent());
    }

    public function testOlderAccountsAreNotAnnounced(): void
    {
        $member = $this->makeUser('ancienne', ['ROLE_USER'], $this->main); // created_at vide : compte d'avant
        $this->em->flush();
        $this->fillProfile($member);
        foreach (['characters', 'jobs', 'contact'] as $step) {
            $this->requestAs($member, 'POST', "/me/onboarding/steps/$step");
        }
        $this->assertTrue($this->requestAs($member, 'GET', '/user/profile')['onboarding']['completed']);
        $this->assertSame([], $this->sent());
    }

    public function testCompletedByTheRoundTableSaysWho(): void
    {
        $member = $this->makeUser('galadriel', ['ROLE_USER'], $this->main)->setCreatedAt(new \DateTimeImmutable());
        $leadCharacter = $this->makeCharacter('Elrond', $this->makeRank('Conseiller', null, true));
        $this->em->flush();
        $lead = $this->makeUser('elrond', ['ROLE_SUPER_ADMIN'], $leadCharacter);
        $this->em->flush();
        $this->fillProfile($member);
        $this->requestAs($member, 'POST', '/me/onboarding/steps/characters');
        $this->requestAs($member, 'POST', '/me/onboarding/steps/jobs');

        $this->requestAs($lead, 'POST', '/members/' . $this->main->getId() . '/profile/onboarding/steps/contact');
        $this->assertResponseIsSuccessful();
        $embed = $this->sent()[0]['embeds'][0];
        $this->assertStringContainsString('Dernière étape validée par la table ronde (Elrond).', $embed['description']);
    }

    public function testAnAccountWithoutCharacterIsAnnouncedToo(): void
    {
        // Un rôle de gestion : sans personnage, un simple compte est arrêté avant (MemberAccessListener).
        $alone = $this->makeUser('sansperso', ['ROLE_ADMIN'])->setCreatedAt(new \DateTimeImmutable());
        $this->em->flush();
        $this->requestAs($alone, 'PUT', '/me/help-profile', ['voice' => 'OUI', 'availability' => [['day' => 2, 'slot' => 'SOIR']]]);
        $this->requestAs($alone, 'POST', '/me/onboarding/steps/contact');

        $embed = $this->sent()[0]['embeds'][0];
        $this->assertStringContainsString('**sansperso** a terminé', $embed['description']);
        $this->assertSame('https://erebor-dofus.fr/utilisateurs', $embed['url']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertSame('Aucun métier pour l\'instant', $fields['Métiers']);
        $this->assertSame('Mercredi : soir', $fields['Disponibilités']);
        $this->assertSame('Oui', $fields['Vocal']);
    }

    private function fillProfile(User $member): void
    {
        $this->requestAs($member, 'PUT', '/me/played/character/' . $this->main->getId(), ['level' => 199, 'elements' => ['TERRE', 'FEU']]);
        $this->requestAs($member, 'PUT', '/me/played/character/' . $this->main->getId() . '/jobs', [['jobId' => self::MINEUR, 'level' => 60], ['jobId' => self::PAYSAN, 'level' => 200]]);
        $this->requestAs($member, 'PUT', '/me/help-profile', [
            'voice' => 'PARFOIS',
            'availability' => [['day' => 5, 'slot' => 'MATIN'], ['day' => 0, 'slot' => 'NUIT'], ['day' => 0, 'slot' => 'SOIR']],
            'tags' => ['INTEREST' => ['SUCCES', 'PVM'], 'LANGUAGE' => ['EN', 'FR'], 'HELP_OFFER' => ['CRAFT']],
        ]);
        $this->assertResponseIsSuccessful();
    }
}
