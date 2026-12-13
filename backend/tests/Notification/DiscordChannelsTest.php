<?php

namespace App\Tests\Notification;

use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/**
 * Notifications Discord des salons « au-revoir » et « site-web », sans appel réseau réel.
 * (Le récap recrutement et le rappel fantômes sont faits par n8n : voir n8n/ et tests/N8n.)
 */
class DiscordChannelsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    private function sent(string $webhook): array
    {
        return HttpRecorder::sentTo('/webhook/' . $webhook);
    }

    // ── au-revoir ───────────────────────────────────────────────────────────

    public function testMassArchiveSendsOneFarewellMessageAndNothingWhenReplayed(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $recruiter = $this->makeCharacter('Recruteur', $this->makeRank('Enroleur', null, false, true), '-900 days');
        $this->makeMule('MuleDeRed', $this->makeCharacter('Red-Huissier', $rank, '-100 days', $recruiter));
        $this->makeCharacter('Bleu', $rank, '-400 days');
        $this->makeMule('Worldeater', $this->makeCharacter('Fidele', $rank, '-300 days'));
        $this->em->flush();
        $lead = $this->makeUser('lead', ['ROLE_ADMIN'], $recruiter);
        $this->em->flush();

        $log = "[20:39] Red-Huissier ne fait plus partie de la guilde.\n[20:40] Bleu ne fait plus partie de la guilde.\n[20:41] Worldeater ne fait plus partie de la guilde.";
        $this->requestAs($lead, 'POST', '/archive-log/execute', ['log' => $log]);
        $this->assertResponseIsSuccessful();

        $messages = $this->sent('au_revoir');
        $this->assertCount(1, $messages);
        $embed = $messages[0]['embeds'][0];
        $this->assertSame('mass_archive', $messages[0]['event']);
        $this->assertSame('👋 2 départs de la guilde', $embed['title']);
        $this->assertStringContainsString('**Red-Huissier** · Iop · 3 mois dans la guilde · recruté par Recruteur', $embed['description']);
        $this->assertStringContainsString('**Bleu** · Iop · 1 an et 1 mois dans la guilde', $embed['description']);
        $this->assertSame('🐴 Mules archivées · 2', $embed['fields'][0]['name']);
        $this->assertStringContainsString('MuleDeRed (avec Red-Huissier)', $embed['fields'][0]['value']);
        $this->assertStringContainsString('Worldeater (mule de Fidele, partie seule)', $embed['fields'][0]['value']);
        $this->assertStringContainsString('par Recruteur', $embed['footer']['text']);
        $this->assertSame([], $this->sent('archivage'), 'pas de message unitaire en plus');

        HttpRecorder::reset();
        $this->requestAs($lead, 'POST', '/archive-log/execute', ['log' => $log]);
        $this->assertSame([], $this->sent('au_revoir'), 'rejouer le journal n\'archive rien de nouveau');
    }

    // ── site-web ────────────────────────────────────────────────────────────

    // Depuis le 13 décembre 2026, la création d'un compte part dans le salon recrutement.
    public function testNewAccountIsAnnouncedInRecruitmentAndAnElevatedRoleIsFlagged(): void
    {
        $member = $this->makeCharacter('Nouvelle', $this->makeRank('Néophyte', 1));
        $this->em->flush();

        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'username' => 'nouvelle', 'password' => 'secret123', 'characterId' => $member->getId(),
        ]));
        $this->assertResponseIsSuccessful();

        $this->assertSame([], $this->sent('site_web'), 'plus de « Nouveau compte » dans site-web');
        $created = $this->sent('recrutement')[0];
        $this->assertSame('account_created', $created['event']);
        $this->assertSame('**nouvelle** vient de créer un compte.', $created['embeds'][0]['description']);
        $this->assertSame('Nouvelle (Iop)', $created['embeds'][0]['fields'][0]['value']);
        $this->assertSame('Utilisateur', $created['embeds'][0]['fields'][1]['value']);
        $this->assertCount(2, $created['embeds'][0]['fields']);
        $this->assertSame('https://erebor-dofus.fr/membres?fiche=' . $member->getId(), $created['embeds'][0]['url']);
        $this->assertFalse($created['data']['viaDiscord']);

        // Un rôle envoyé par le navigateur est ignoré : le compte reste « Utilisateur », rien à signaler.
        HttpRecorder::reset();
        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'username' => 'intrus', 'password' => 'secret123', 'roles' => ['ROLE_OWNERS'],
        ]));
        $flagged = $this->sent('recrutement')[0];
        $this->assertSame('https://erebor-dofus.fr/utilisateurs', $flagged['embeds'][0]['url'], 'sans personnage : la page Utilisateurs');
        $this->assertSame('Utilisateur', $flagged['embeds'][0]['fields'][1]['value']);
        $this->assertFalse($flagged['data']['elevated']);
    }

    public function testRoleChangesAndDeletionsAreAnnounced(): void
    {
        $meneuse = $this->makeCharacter('Meneuse', $this->makeRank('Vieux roi', null, true));
        $this->em->flush();
        $owner = $this->makeUser('meneur', ['ROLE_OWNERS'], $meneuse);
        $bob = $this->makeUser('bob', ['ROLE_USER']);
        $this->em->flush();

        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['roles' => ['ROLE_ADMIN']]);
        $this->assertResponseIsSuccessful();
        $changed = $this->sent('site_web');
        $this->assertCount(1, $changed);
        $this->assertSame('account_role_changed', $changed[0]['event']);
        $this->assertSame("**Meneuse** a changé le rôle de **bob** :\nUtilisateur → **Enroleur**", $changed[0]['embeds'][0]['description']);

        // Même rôle renvoyé, ou seul le personnage lié change : rien.
        HttpRecorder::reset();
        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['roles' => ['ROLE_ADMIN', 'ROLE_USER']]);
        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['characterId' => $meneuse->getId()]);
        $this->assertSame([], $this->sent('site_web'));

        $this->requestAs($owner, 'DELETE', "/admin/users/{$bob->getId()}");
        $this->assertResponseIsSuccessful();
        $deleted = $this->sent('site_web')[0];
        $this->assertSame('account_deleted', $deleted['event']);
        $this->assertSame('**Meneuse** a supprimé le compte **bob**.', $deleted['embeds'][0]['description']);
        $this->assertSame('Enroleur', $deleted['embeds'][0]['fields'][1]['value']);
    }
}
