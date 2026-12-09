<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Compteurs de la colonne « Outils du registre » (spec 05 § 1, décision du 9 décembre 2026).
 * Chaque nombre n'est renvoyé qu'à qui a le droit d'ouvrir l'outil correspondant ; les autres
 * clés sont absentes. Lecture seule : aucune manche fantôme n'est ouverte ni close ici.
 */
class RegistreToolsController extends AbstractController
{
    public function __construct(private readonly Connection $connection)
    {
    }

    #[Route('/registre/outils/resume', name: 'registre_tools_summary', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function summary(): JsonResponse
    {
        $counts = [];

        // Enrôleurs et plus : liste noire, membres signalés dans la manche du mois.
        $counts['blacklist'] = $this->count('SELECT COUNT(*) FROM blacklist');
        $counts['ghosts'] = $this->count(<<<'SQL'
            SELECT COUNT(DISTINCT v.character_id)
            FROM ghost_vote v
            JOIN ghost_round r ON r.id = v.round_id
            JOIN characters c ON c.id = v.character_id
            WHERE r.closed_at IS NULL
              AND r.opened_at >= date_trunc('month', CURRENT_DATE)
              AND NOT c.is_archived
        SQL);

        // Table ronde : avertissements.
        if ($this->isGranted('ROLE_SUPER_ADMIN')) {
            $counts['warnings'] = $this->count('SELECT COUNT(*) FROM warnings');
        }

        // Meneurs : rangs de fonction (même règle que SpecialRankController::isSpecial), comptes.
        if ($this->isGranted('ROLE_OWNERS')) {
            $counts['ranks'] = $this->count(<<<'SQL'
                SELECT COUNT(*)
                FROM characters c
                JOIN ranks r ON r.id = c.rank_id
                WHERE NOT c.is_archived AND (r.lead OR r.required_days IS NULL)
            SQL);
            $counts['users'] = $this->count('SELECT COUNT(*) FROM "user"');
        }

        return $this->json($counts);
    }

    private function count(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }
}
