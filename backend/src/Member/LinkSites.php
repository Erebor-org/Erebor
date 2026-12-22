<?php

namespace App\Member;

use App\Entity\Member\MemberLink;

/**
 * Les règles des liens du profil (lot 08.1, spec 08.1 § 2) et la reconnaissance du site.
 *
 * - Un lien : `https://`, puis un nom de site à au moins un point (lettres, chiffres, tirets),
 *   éventuellement suivi d'un chemin, d'une requête ou d'une ancre ; 255 caractères au plus ; ni
 *   espace, ni identifiants (`user@`), ni port, ni adresse IP.
 * - Un stuff : un lien vers dofusbook.net ou d-bk.net, avec ou sans `www.` (rien d'autre).
 * - La bibliothèque : tout lien valable ; le site est reconnu sur l'hôte ou l'un de ses
 *   sous-domaines, sinon AUTRE (affiché avec son domaine sans `www.`).
 *
 * Copie côté client : frontend/src/utils/linkSites.js, testée sur le même tableau de cas. Le site
 * n'ouvre jamais ces liens lui-même : il les affiche (nom, icône locale, lien nofollow).
 */
final class LinkSites
{
    public const URL_MAX = 255;

    /** Les hôtes d'un stuff, exactement. */
    public const DOFUSBOOK_HOSTS = ['dofusbook.net', 'www.dofusbook.net', 'd-bk.net', 'www.d-bk.net'];

    /** Domaine reconnu → site (l'hôte ou un de ses sous-domaines). */
    public const DOMAINS = [
        'dofusbook.net' => MemberLink::SITE_DOFUSBOOK,
        'd-bk.net' => MemberLink::SITE_DOFUSBOOK,
        'dofuscollection.com' => MemberLink::SITE_DOFUSCOLLECTION,
        'barbofus.com' => MemberLink::SITE_BARBOFUS,
        'dofusdb.fr' => MemberLink::SITE_DOFUSDB,
    ];

    public const NAMES = [
        MemberLink::SITE_DOFUSBOOK => 'Dofusbook',
        MemberLink::SITE_DOFUSCOLLECTION => 'DofusCollection',
        MemberLink::SITE_BARBOFUS => 'Barbofus',
        MemberLink::SITE_DOFUSDB => 'DofusDB',
        MemberLink::SITE_AUTRE => 'Autre site',
    ];

    private const URL_PATTERN = '~^https://([^/?#]*)([/?#].*)?$~i';
    private const HOST_PATTERN = '~^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$~';

    /**
     * Un lien de bibliothèque valable, avec son site reconnu.
     *
     * @return array{url: string, host: string, site: string, domain: string}
     *
     * @throws HelpProfileError (400) si le lien n'est pas valable
     */
    public static function library(mixed $value): array
    {
        [$url, $host] = self::parse($value);
        $site = MemberLink::SITE_AUTRE;
        $domain = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        foreach (self::DOMAINS as $known => $knownSite) {
            if ($host === $known || str_ends_with($host, '.' . $known)) {
                $site = $knownSite;
                break;
            }
        }

        return ['url' => $url, 'host' => $host, 'site' => $site, 'domain' => $domain];
    }

    /**
     * Un lien de stuff valable : dofusbook.net ou d-bk.net.
     *
     * @throws HelpProfileError (400) sinon
     */
    public static function stuff(mixed $value): string
    {
        [$url, $host] = self::parse($value);
        if (!in_array($host, self::DOFUSBOOK_HOSTS, true)) {
            throw HelpProfileError::invalid('Un stuff est un lien Dofusbook : dofusbook.net ou d-bk.net.');
        }

        return $url;
    }

    public static function isStuffUrl(mixed $value): bool
    {
        try {
            self::stuff($value);

            return true;
        } catch (HelpProfileError) {
            return false;
        }
    }

    /**
     * @return array{0: string, 1: string} le lien nettoyé et son hôte en minuscules
     */
    private static function parse(mixed $value): array
    {
        $url = is_string($value) ? trim($value) : '';
        if ($url === '') {
            throw HelpProfileError::invalid('Le lien est vide.');
        }
        if (strlen($url) > self::URL_MAX) {
            throw HelpProfileError::invalid('Lien trop long : 255 caractères au plus.');
        }
        if (!preg_match(self::URL_PATTERN, $url, $m)) {
            throw HelpProfileError::invalid('Lien invalide : il doit commencer par https://');
        }
        if (preg_match('~\s~u', $url)) {
            throw HelpProfileError::invalid('Lien invalide : il contient une espace.');
        }
        $host = strtolower($m[1]);
        if (filter_var($host, FILTER_VALIDATE_IP) !== false || str_starts_with($host, '[')) {
            throw HelpProfileError::invalid('Lien invalide : une adresse IP n\'est pas un site.');
        }
        if (!preg_match(self::HOST_PATTERN, $host)) {
            throw HelpProfileError::invalid('Lien invalide : le nom du site est incorrect.');
        }

        return [$url, $host];
    }
}
