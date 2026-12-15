<?php

namespace App\Taverne;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Ce qui change avec la synchro du référentiel dofusdb (nombre de lignes et dernière synchro de
 * chaque table) : la clé des viviers et des tables que la Taverne garde en cache (Eligibility,
 * ArtisanRules, ItemMatcher).
 *
 * Neuf comptages à chaque recherche (chaque frappe) et chaque essai, c'était cher pour une valeur
 * qui change une fois par mois : elle est gardée `app.taverne.stamp_ttl` secondes (audit des
 * lenteurs, docs/audits/performance-etape0.md). Une synchro se voit donc en moins d'une minute. En
 * test (0), elle est relue à chaque fois : les tests écrivent dans le référentiel à la main.
 */
final class ReferentialStamp
{
    private const KEY = 'taverne.referential_stamp';

    public function __construct(
        private readonly Connection $db,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
        #[Autowire('%app.taverne.stamp_ttl%')] private readonly int $ttl,
    ) {
    }

    public function get(): string
    {
        if ($this->ttl <= 0) {
            return $this->read();
        }

        return $this->cache->get(self::KEY, function (ItemInterface $item): string {
            $item->expiresAfter($this->ttl);

            return $this->read();
        });
    }

    private function read(): string
    {
        return (string) $this->db->fetchOne(<<<'SQL'
            SELECT concat_ws('|',
                (SELECT concat(count(*), max(synced_at)) FROM dofus_monster),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_monster_race),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item_set),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item_type),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_recipe),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_spell),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_breed),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_job))
            SQL);
    }
}
