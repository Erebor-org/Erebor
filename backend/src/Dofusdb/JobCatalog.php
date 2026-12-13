<?php

namespace App\Dofusdb;

use App\Entity\Referential\DofusJob;

/**
 * Ce que dofusdb ne donne pas sur les métiers : leur catégorie, et pour chaque métier de
 * forgemagie le métier d'artisanat dont il améliore les objets (spec 08, § 1).
 * L'ordre du tableau est l'ordre d'affichage (`position`).
 */
final class JobCatalog
{
    /** « Base » (entrée technique), Parchomage et Bestiologue (Temporis uniquement). */
    public const EXCLUDED = [1, 75, 78];

    /** id dofusdb => [catégorie, id du métier d'artisanat lié] */
    public const CATALOG = [
        // Récolte
        26 => [DofusJob::RECOLTE, null],    // Alchimiste
        2 => [DofusJob::RECOLTE, null],     // Bûcheron
        41 => [DofusJob::RECOLTE, null],    // Chasseur
        24 => [DofusJob::RECOLTE, null],    // Mineur
        28 => [DofusJob::RECOLTE, null],    // Paysan
        36 => [DofusJob::RECOLTE, null],    // Pêcheur
        // Artisanat
        16 => [DofusJob::ARTISANAT, null],  // Bijoutier
        65 => [DofusJob::ARTISANAT, null],  // Bricoleur
        15 => [DofusJob::ARTISANAT, null],  // Cordonnier
        60 => [DofusJob::ARTISANAT, null],  // Façonneur
        11 => [DofusJob::ARTISANAT, null],  // Forgeron
        13 => [DofusJob::ARTISANAT, null],  // Sculpteur
        27 => [DofusJob::ARTISANAT, null],  // Tailleur
        // Forgemagie, avec le métier d'artisanat lié
        63 => [DofusJob::FORGEMAGIE, 16],   // Joaillomage → Bijoutier
        62 => [DofusJob::FORGEMAGIE, 15],   // Cordomage → Cordonnier
        74 => [DofusJob::FORGEMAGIE, 60],   // Façomage → Façonneur
        44 => [DofusJob::FORGEMAGIE, 11],   // Forgemage → Forgeron
        48 => [DofusJob::FORGEMAGIE, 13],   // Sculptemage → Sculpteur
        64 => [DofusJob::FORGEMAGIE, 27],   // Costumage → Tailleur
        // Élevage (ajouté en 3.5)
        79 => [DofusJob::ELEVAGE, null],    // Éleveur
    ];

    public static function isExcluded(int $id): bool
    {
        return in_array($id, self::EXCLUDED, true);
    }

    /** @return array{category: string, craftJobId: ?int, position: int}|null null pour un métier inconnu */
    public static function entry(int $id): ?array
    {
        if (!isset(self::CATALOG[$id])) {
            return null;
        }
        [$category, $craftJobId] = self::CATALOG[$id];

        return [
            'category' => $category,
            'craftJobId' => $craftJobId,
            'position' => array_search($id, array_keys(self::CATALOG), true) + 1,
        ];
    }
}
