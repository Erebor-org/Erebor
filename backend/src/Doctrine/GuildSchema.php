<?php

namespace App\Doctrine;

/**
 * Lot 16 : ce que les entités ne savent pas décrire autour de `all_characters`. Rejouable, et
 * partagé par la migration Version20261224120000 et par `make test-db` (app:guilde:schema), pour que
 * les tests tournent sur le même schéma que la production.
 *
 * `characters` est une vue limitée à la guilde : toute requête SQL qui la lit (dashboards, Veille,
 * Taverne, n8n…) ne peut pas montrer un ami ou un voyageur. La vue fige ses colonnes : une
 * migration qui ajoute une colonne à `all_characters` rejoue VIEW_SQL.
 */
final class GuildSchema
{
    public const VIEW_SQL = "CREATE OR REPLACE VIEW characters AS SELECT * FROM all_characters WHERE circle = 'GUILDE'";

    private const CHECKS = [
        'chk_character_circle' => "circle IN ('GUILDE', 'EXTERIEUR')",
        'chk_character_server' => "server IN ('TYLEZIA', 'AUTRE')",
        // Un membre a un rang, une date et un pseudo Ankama ; un extérieur n'a ni rang, ni date, ni enrôleur.
        'chk_character_guild_fields' => "(circle = 'GUILDE' AND rank_id IS NOT NULL AND recruited_at IS NOT NULL AND ankama_pseudo IS NOT NULL) OR (circle = 'EXTERIEUR' AND rank_id IS NULL AND recruited_at IS NULL AND recruiter_id IS NULL AND server IS NOT NULL)",
        'chk_character_seeks_guild' => "NOT seeks_guild OR (circle = 'EXTERIEUR' AND server = 'TYLEZIA')",
    ];

    /** @return list<string> */
    public static function statements(): array
    {
        $sql = [];
        foreach (self::CHECKS as $name => $condition) {
            $sql[] = sprintf(
                "DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = '%s') THEN ALTER TABLE all_characters ADD CONSTRAINT %s CHECK (%s); END IF; END $$",
                $name,
                $name,
                $condition,
            );
        }
        // Le registre contient déjà des pseudos en double : l'unicité en base ne porte que sur les
        // extérieurs de Tylezia. Pour les autres, c'est PseudoRegistry qui refuse.
        $sql[] = "CREATE UNIQUE INDEX IF NOT EXISTS uniq_outsider_pseudo ON all_characters (LOWER(TRIM(pseudo))) WHERE circle = 'EXTERIEUR' AND server = 'TYLEZIA' AND NOT is_archived";
        $sql[] = "CREATE UNIQUE INDEX IF NOT EXISTS uniq_membership_request_pending ON membership_request (user_id) WHERE state = 'EN_ATTENTE'";
        $sql[] = self::VIEW_SQL;

        return $sql;
    }
}
