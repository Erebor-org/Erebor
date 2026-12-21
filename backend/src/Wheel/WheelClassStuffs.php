<?php

namespace App\Wheel;

use App\Entity\Characters;
use App\Member\HelpVocabulary;
use Doctrine\DBAL\Connection;

/**
 * « Dans la guilde », dans la fiche de classe de « Construis ton équipe » (spec 11, § 5.8) :
 * combien de membres jouent la classe (personnages principaux et mules actifs), et jusqu'à
 * 6 Dofusbook de la classe tirés des profils du lot 08 (principaux et mules, décision du
 * 16 décembre : des mules, on ne montre que leur stuff).
 *
 * Rien de privé : ni pseudo Ankama, ni notes, ni identifiant Discord. Seuls les liens Dofusbook
 * en https://www.dofusbook.net/ sont rendus. Deux requêtes, quel que soit le nombre de membres.
 */
final class WheelClassStuffs
{
    public const MAX_STUFFS = 6;

    public function __construct(private readonly Connection $db)
    {
    }

    /** La clé de classe d'un identifiant Ankama de classe, ou null s'il est inconnu. */
    public static function classOf(int $breedId): ?string
    {
        $key = array_search($breedId, Characters::BREEDS, true);

        return $key === false ? null : $key;
    }

    /**
     * @return array{count: int, stuffs: list<array{characterId: int, pseudo: string, mule: bool, level: ?int, element: ?string, label: string, url: string}>}
     */
    public function forClass(string $class): array
    {
        $count = (int) $this->db->fetchOne(<<<'SQL'
            SELECT (SELECT COUNT(*) FROM characters c WHERE c.is_archived = false AND LOWER(c.class) = :class)
                 + (SELECT COUNT(*) FROM mules m JOIN characters mc ON mc.id = m.main_character_id
                    WHERE m.is_archived = false AND mc.is_archived = false AND LOWER(m.class) = :class)
            SQL, ['class' => $class]);

        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT c.id AS character_id, c.pseudo, false AS mule, p.level, p.elements, p.dofusbook_url, p.updated_at
            FROM played_character_profile p
            JOIN characters c ON c.id = p.character_id
            WHERE c.is_archived = false AND LOWER(c.class) = :class AND p.dofusbook_url ~* :hosts
            UNION ALL
            SELECT mc.id AS character_id, m.pseudo, true AS mule, p.level, p.elements, p.dofusbook_url, p.updated_at
            FROM played_character_profile p
            JOIN mules m ON m.id = p.mule_id
            JOIN characters mc ON mc.id = m.main_character_id
            WHERE m.is_archived = false AND mc.is_archived = false AND LOWER(m.class) = :class AND p.dofusbook_url ~* :hosts
            ORDER BY mule ASC, level DESC NULLS LAST, updated_at DESC
            LIMIT 6
            SQL, ['class' => $class, 'hosts' => '^https://(www\\.)?(dofusbook\\.net|d-bk\\.net)([/?#]|$)']);

        $stuffs = [];
        foreach ($rows as $r) {
            $level = $r['level'] !== null ? (int) $r['level'] : null;
            $elements = is_string($r['elements']) ? (json_decode($r['elements'], true) ?: []) : [];
            $element = isset($elements[0], HelpVocabulary::ELEMENTS[$elements[0]]) ? $elements[0] : null;
            $stuffs[] = [
                'characterId' => (int) $r['character_id'],
                'pseudo' => (string) $r['pseudo'],
                'mule' => (bool) $r['mule'],
                'level' => $level,
                'element' => $element !== null ? strtolower($element) : null,
                'label' => self::label($elements, $level),
                'url' => (string) $r['dofusbook_url'],
            ];
        }

        return ['count' => $count, 'stuffs' => $stuffs];
    }

    /** « Terre et Feu · niveau 200 », « Niveau 120 », « Stuff ». */
    private static function label(array $elements, ?int $level): string
    {
        $names = array_values(array_filter(array_map(fn ($e) => is_string($e) ? (HelpVocabulary::ELEMENTS[$e] ?? null) : null, $elements)));
        $parts = [];
        if ($names !== []) {
            $last = array_pop($names);
            $parts[] = $names === [] ? $last : implode(', ', $names) . ' et ' . $last;
        }
        if ($level !== null) {
            $parts[] = $parts === [] ? "Niveau {$level}" : "niveau {$level}";
        }

        return $parts === [] ? 'Stuff' : implode(' · ', $parts);
    }
}
