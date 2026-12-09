<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\DatabaseTestCase;

/**
 * Un compte « simple membre » (ROLE_USER) ne doit avoir accès à aucune action de gestion.
 *
 * Balaye chaque route d'écriture ou de lecture réservée à la gestion et attend un 403.
 * Le membre est lié à son propre personnage : les seules écritures qui lui restent (pseudo et
 * classe de son personnage et de ses mules) sont visées ici sur le personnage d'un autre.
 *
 * Une route ajoutée plus tard doit être ajoutée à managementRoutes().
 */
class MemberAccessTest extends DatabaseTestCase
{
    /** @return array{0: User, 1: array<string, int>} */
    private function setUpGuild(): array
    {
        $rank = $this->makeRank('Membre', 0);
        $leadRank = $this->makeRank('Lead', null, lead: true, recruiter: true);
        $recruiter = $this->makeCharacter('Recruteur', $leadRank, '-400 days');
        $own = $this->makeCharacter('Moi', $rank, '-30 days', $recruiter);
        $other = $this->makeCharacter('Autre', $rank, '-30 days', $recruiter);
        $other->setNotes('note de gestion confidentielle');
        $otherMule = $this->makeMule('MuleAutre', $other);
        $archived = $this->makeCharacter('Ancien', $rank, '-300 days', $recruiter);
        $archived->setIsArchived(true);
        $this->em->flush();

        $member = $this->makeUser('membre', ['ROLE_USER'], $own);
        $otherUser = $this->makeUser('autre', ['ROLE_USER'], $other);
        $this->em->flush();

        return [$member, [
            'own' => $own->getId(),
            'other' => $other->getId(),
            'otherMule' => $otherMule->getId(),
            'archived' => $archived->getId(),
            'recruiter' => $recruiter->getId(),
            'rank' => $rank->getId(),
            'otherUser' => $otherUser->getId(),
        ]];
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}> */
    public static function managementRoutes(): iterable
    {
        // Membres
        yield 'importer un membre' => ['POST', '/characters', [
            'pseudo' => 'Nouveau', 'ankamaPseudo' => 'Nouveau#1', 'class' => 'iop',
            'recruiterId' => '{recruiter}', 'recruitedAt' => '2026-11-01',
        ]];
        yield 'modifier un membre' => ['PUT', '/characters/{other}', ['notes' => 'x']];
        yield 'modifier sa propre fiche (notes)' => ['PUT', '/characters/{own}', ['notes' => 'x']];
        yield 'supprimer un membre' => ['DELETE', '/characters/{other}'];
        yield 'archiver un membre' => ['PUT', '/characters/{other}/archive', ['isArchived' => true]];
        yield 'archiver son propre personnage' => ['PUT', '/characters/{own}/archive', ['isArchived' => true]];
        yield 'désarchiver un membre' => ['PUT', '/characters/{archived}/unarchive'];
        yield 'modifier le recrutement' => ['PUT', '/characters/{other}/update-recruitment', ['recruiterId' => '{recruiter}']];
        yield 'modifier son propre recrutement' => ['PUT', '/characters/{own}/update-recruitment', ['recruiterId' => '{recruiter}']];
        yield 'échanger perso et mule' => ['POST', '/characters/{other}/switch-with-mule/{otherMule}'];
        yield 'renommer le personnage d\'un autre' => ['PUT', '/characters/{other}/update-pseudo', ['pseudo' => 'Pirate']];
        yield 'changer la classe d\'un autre' => ['PUT', '/characters/{other}/update-class', ['class' => 'cra']];
        yield 'chercher un pseudo (registre)' => ['GET', '/characters/lookup?pseudo=Autre'];

        // Mules
        yield 'lister les mules' => ['GET', '/mules'];
        yield 'voir une mule' => ['GET', '/mules/{otherMule}'];
        yield 'créer une mule' => ['POST', '/mules', [
            'pseudo' => 'M', 'ankamaPseudo' => 'M#1', 'class' => 'cra', 'characterId' => '{own}',
        ]];
        yield 'modifier une mule' => ['PUT', '/mules/{otherMule}', ['pseudo' => 'X']];
        yield 'supprimer une mule' => ['DELETE', '/mules/{otherMule}'];
        yield 'archiver une mule' => ['PUT', '/mule/archive/{otherMule}', ['isArchived' => true]];
        yield 'restaurer une mule' => ['PUT', '/mules/{otherMule}/unarchive'];
        yield 'renommer la mule d\'un autre' => ['PUT', '/mules/{otherMule}/update-pseudo', ['pseudo' => 'Pirate']];
        yield 'changer la classe de la mule d\'un autre' => ['PUT', '/mules/{otherMule}/update-class', ['class' => 'iop']];

        // Blacklist
        yield 'lire la blacklist' => ['GET', '/blacklist'];
        yield 'voir une entrée de blacklist' => ['GET', '/blacklist/999999'];
        yield 'blacklister' => ['POST', '/blacklist', ['pseudo' => 'X', 'ankamaPseudo' => 'X#1', 'reason' => 'x']];
        yield 'modifier la blacklist' => ['PUT', '/blacklist/999999', ['reason' => 'x']];
        yield 'supprimer de la blacklist' => ['DELETE', '/blacklist/999999'];
        yield 'ajouter un perso associé' => ['POST', '/blacklist/999999/characters', ['pseudo' => 'X']];
        yield 'retirer un perso associé' => ['DELETE', '/blacklist/999999/characters/999999'];

        // Fantômes
        yield 'voir la manche fantôme' => ['GET', '/ghost/current'];
        yield 'voter fantôme' => ['POST', '/ghost/characters/{other}/vote'];
        yield 'retirer un vote fantôme' => ['DELETE', '/ghost/characters/{other}/vote'];
        yield 'commenter un fantôme' => ['POST', '/ghost/characters/{other}/comments', ['content' => 'x']];
        yield 'supprimer un commentaire fantôme' => ['DELETE', '/ghost/comments/999999'];
        yield 'supprimer le signalement d\'un autre' => ['DELETE', '/ghost/votes/999999'];
        yield 'changer le seuil fantôme' => ['PUT', '/ghost/threshold', ['threshold' => 1]];
        yield 'clôturer la manche' => ['POST', '/ghost/close'];
        yield 'historique fantôme' => ['GET', '/ghost/characters/{other}/history'];
        yield 'totaux fantômes' => ['GET', '/ghost/totals'];
        yield 'registre fantômes' => ['GET', '/ghost/registry'];
        yield 'manches clôturées' => ['GET', '/ghost/rounds'];
        yield 'compteurs des outils du registre' => ['GET', '/registre/outils/resume'];

        // Recrutement, archivage depuis le log
        yield 'tableau de bord recrutement' => ['GET', '/recruitment/dashboard'];
        yield 'analyser un log d\'archivage' => ['POST', '/archive-log/analyze', ['log' => 'x']];
        yield 'exécuter un archivage depuis le log' => ['POST', '/archive-log/execute', ['ids' => ['{other}']]];

        // Avertissements
        yield 'lire les avertissements' => ['GET', '/warnings'];
        yield 'avertissements d\'un membre' => ['GET', '/warnings/character/{other}'];
        yield 'personnages lead (écran avertissements)' => ['GET', '/characters/lead'];
        yield 'créer un avertissement' => ['POST', '/warnings', ['characterId' => '{other}', 'description' => 'x']];
        yield 'modifier un avertissement' => ['PUT', '/warnings/999999', ['description' => 'x']];
        yield 'supprimer un avertissement' => ['DELETE', '/warnings/999999'];

        // Comptes, rangs de fonction, réglages
        yield 'lister les comptes' => ['GET', '/admin/users'];
        yield 'modifier un compte' => ['PUT', '/admin/users/{otherUser}', ['roles' => ['ROLE_OWNERS']]];
        yield 's\'auto-promouvoir' => ['PUT', '/admin/users/{self}', ['roles' => ['ROLE_OWNERS']]];
        yield 'supprimer un compte' => ['DELETE', '/admin/users/{otherUser}'];
        yield 'déconnecter un compte' => ['POST', '/admin/users/{otherUser}/disconnect'];
        yield 'voir les rangs de fonction' => ['GET', '/admin/special-ranks'];
        yield 'attribuer un rang de fonction' => ['PUT', '/admin/special-ranks/{own}', ['rankId' => '{rank}']];
        yield 'retirer un rang de fonction' => ['POST', '/admin/special-ranks/{other}/remove'];
        yield 'lire les réglages' => ['GET', '/admin/settings'];
        yield 'modifier les réglages' => ['PUT', '/admin/settings', ['x' => true]];

        // Section privée GW2
        yield 'GW2' => ['GET', '/gw2/characters'];
        yield 'GW2 légendaires suivis' => ['POST', '/gw2/legendaries/tracked', ['itemId' => 1]];
    }

    /**
     * @dataProvider managementRoutes
     * @param array<string, mixed>|null $json
     */
    public function testPlainMemberIsRefused(string $method, string $uri, ?array $json = null): void
    {
        [$member, $ids] = $this->setUpGuild();
        $ids['self'] = $member->getId();

        $fill = function ($value) use ($ids, &$fill) {
            if (is_array($value)) {
                return array_map($fill, $value);
            }
            if (is_string($value) && preg_match('/^\{(\w+)\}$/', $value, $m)) {
                return $ids[$m[1]];
            }
            return $value;
        };
        $uri = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) $ids[$m[1]], $uri);

        $this->requestAs($member, $method, $uri, $json === null ? null : $fill($json));

        $this->assertSame(403, $this->client->getResponse()->getStatusCode(), sprintf(
            '%s %s devrait être refusé à un simple membre (réponse : %s)',
            $method,
            $uri,
            substr((string) $this->client->getResponse()->getContent(), 0, 200)
        ));
    }

    public function testPlainMemberCannotReadManagementNotes(): void
    {
        [$member, $ids] = $this->setUpGuild();

        $show = $this->requestAs($member, 'GET', '/characters/' . $ids['other']);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame('Autre', $show['pseudo']);
        $this->assertArrayNotHasKey('notes', $show);

        $list = $this->requestAs($member, 'GET', '/characters/');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('note de gestion confidentielle', json_encode($list));
    }

    /** Le registre complet n'est plus public : l'inscription passe par GET /register/characters. */
    public function testAnonymousCannotReadTheMemberList(): void
    {
        $this->setUpGuild();

        $this->client->request('GET', '/characters/');
        $this->assertSame(401, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('note de gestion confidentielle', (string) $this->client->getResponse()->getContent());
        $this->assertStringNotContainsString('#0000', (string) $this->client->getResponse()->getContent());
    }

    public function testRecruiterStillReadsNotes(): void
    {
        [, $ids] = $this->setUpGuild();
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();

        $show = $this->requestAs($admin, 'GET', '/characters/' . $ids['other']);
        $this->assertSame('note de gestion confidentielle', $show['notes']);

        $list = $this->requestAs($admin, 'GET', '/characters/');
        $other = array_values(array_filter($list, fn ($c) => $c['id'] === $ids['other']))[0];
        $this->assertSame('note de gestion confidentielle', $other['notes']);
    }
}
