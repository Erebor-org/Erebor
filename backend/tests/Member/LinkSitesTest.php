<?php

namespace App\Tests\Member;

use App\Entity\Member\MemberLink;
use App\Member\HelpProfileError;
use App\Member\LinkSites;
use PHPUnit\Framework\TestCase;

/**
 * Lot 08.1, étape 1b : la reconnaissance des sites et les règles des liens (spec 08.1 § 2).
 * Le même tableau de cas est rejoué côté client dans
 * frontend/src/utils/__tests__/linkSites.test.js : les deux copies doivent rester d'accord.
 */
class LinkSitesTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> lien, site, domaine affiché */
    public static function recognized(): iterable
    {
        yield 'Dofusbook' => ['https://www.dofusbook.net/fr/equipement/1-aragorn', MemberLink::SITE_DOFUSBOOK, 'dofusbook.net'];
        yield 'Dofusbook sans www' => ['https://dofusbook.net/fr/membre/1', MemberLink::SITE_DOFUSBOOK, 'dofusbook.net'];
        yield 'd-bk.net' => ['https://d-bk.net/fr/d/1AsiT', MemberLink::SITE_DOFUSBOOK, 'd-bk.net'];
        yield 'd-bk.net avec www' => ['https://www.d-bk.net/fr/d/1AsiT', MemberLink::SITE_DOFUSBOOK, 'd-bk.net'];
        yield 'DofusCollection' => ['https://www.dofuscollection.com/profil/siisko', MemberLink::SITE_DOFUSCOLLECTION, 'dofuscollection.com'];
        yield 'Barbofus' => ['https://barbofus.com/skins/42', MemberLink::SITE_BARBOFUS, 'barbofus.com'];
        yield 'DofusDB' => ['https://dofusdb.fr/fr/database/object/44', MemberLink::SITE_DOFUSDB, 'dofusdb.fr'];
        yield 'sous-domaine reconnu' => ['https://beta.dofusdb.fr/fr', MemberLink::SITE_DOFUSDB, 'beta.dofusdb.fr'];
        yield 'majuscules' => ['HTTPS://WWW.Barbofus.com/skins', MemberLink::SITE_BARBOFUS, 'barbofus.com'];
        yield 'autre site' => ['https://www.monsite.fr/stuffs', MemberLink::SITE_AUTRE, 'monsite.fr'];
        yield 'faux Dofusbook' => ['https://dofusbook.net.example.com/x', MemberLink::SITE_AUTRE, 'dofusbook.net.example.com'];
        yield 'nom qui contient Dofusbook' => ['https://notdofusbook.net/x', MemberLink::SITE_AUTRE, 'notdofusbook.net'];
        yield 'sans chemin' => ['https://dofusdb.fr', MemberLink::SITE_DOFUSDB, 'dofusdb.fr'];
        yield 'requête et ancre' => ['https://barbofus.com?skin=1#haut', MemberLink::SITE_BARBOFUS, 'barbofus.com'];
    }

    /** @dataProvider recognized */
    public function testTheSiteIsRecognizedFromTheLink(string $url, string $site, string $domain): void
    {
        $link = LinkSites::library($url);
        $this->assertSame($site, $link['site']);
        $this->assertSame($domain, $link['domain']);
        $this->assertSame($url, $link['url']);
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'http' => ['http://www.dofusbook.net/fr/equipement/1'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4='];
        yield 'sans schéma' => ['www.dofusbook.net/fr/equipement/1'];
        yield 'IPv4' => ['https://192.168.1.10/stuff'];
        yield 'IPv6' => ['https://[::1]/stuff'];
        yield 'hôte sans point' => ['https://localhost/stuff'];
        yield 'identifiants' => ['https://dofusbook.net@evil.example.com/x'];
        yield 'port' => ['https://dofusbook.net:8443/x'];
        yield 'espace dans le lien' => ['https://dofusbook.net/mon stuff'];
        yield 'point final' => ['https://dofusbook.net./x'];
        yield 'tiret en tête' => ['https://-dofusbook.net/x'];
        yield 'vide' => ['   '];
        yield 'trop long' => ['https://dofusbook.net/' . str_repeat('a', 234)];
    }

    /** @dataProvider refused */
    public function testInvalidLinksAreRefused(string $url): void
    {
        $this->expectException(HelpProfileError::class);
        LinkSites::library($url);
    }

    public function testTheLengthLimitIs255Characters(): void
    {
        $url = 'https://dofusbook.net/' . str_repeat('a', 233);
        $this->assertSame(255, strlen($url));
        $this->assertSame($url, LinkSites::library($url)['url']);
    }

    public function testTheLinkIsTrimmed(): void
    {
        $this->assertSame('https://dofusdb.fr/x', LinkSites::library("  https://dofusdb.fr/x \n")['url']);
    }

    public function testAStuffIsADofusbookLink(): void
    {
        $this->assertSame('https://d-bk.net/fr/d/1AsiT', LinkSites::stuff(' https://d-bk.net/fr/d/1AsiT '));
        $this->assertSame('https://www.dofusbook.net/fr/equipement/1', LinkSites::stuff('https://www.dofusbook.net/fr/equipement/1'));
        $this->assertTrue(LinkSites::isStuffUrl('https://dofusbook.net/x'));
        foreach (['https://barbofus.com/skins/1', 'https://beta.dofusbook.net/x', 'https://dofusbook.net.example.com/x', 'http://d-bk.net/fr/d/1', 'javascript:alert(1)'] as $bad) {
            $this->assertFalse(LinkSites::isStuffUrl($bad), $bad);
            try {
                LinkSites::stuff($bad);
                $this->fail("Refus attendu : $bad");
            } catch (HelpProfileError $e) {
                $this->assertSame(400, $e->status());
            }
        }
    }

    public function testTheSiteNames(): void
    {
        $this->assertSame('Dofusbook', LinkSites::NAMES[MemberLink::SITE_DOFUSBOOK]);
        $this->assertSame('DofusCollection', LinkSites::NAMES[MemberLink::SITE_DOFUSCOLLECTION]);
        $this->assertSame('Barbofus', LinkSites::NAMES[MemberLink::SITE_BARBOFUS]);
        $this->assertSame('DofusDB', LinkSites::NAMES[MemberLink::SITE_DOFUSDB]);
        $this->assertSame(MemberLink::SITES, array_keys(LinkSites::NAMES));
    }
}
