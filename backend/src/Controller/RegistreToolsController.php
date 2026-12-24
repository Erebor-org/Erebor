<?php

namespace App\Controller;

use App\Entity\Characters;
use App\Member\DoorsService;
use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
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
    public function __construct(private readonly Connection $connection, private readonly Eligibility $eligibility, private readonly DoorsService $doors)
    {
    }

    #[Route('/registre/outils/resume', name: 'registre_tools_summary', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function summary(): JsonResponse
    {
        $counts = [];

        // Lot 16 : les demandes à vérifier, dans « Les portes ».
        $counts['portes'] = $this->doors->pendingCount();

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

        // Les fiches qui manquent à Erebordle (spec 10.1, § 1).
        $counts['erebordle'] = count($this->incompleteMembers());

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

    /**
     * Les fiches à compléter pour entrer dans Erebordle (spec 10.1, § 1) : les principaux non
     * archivés à qui il manque un trait du jeu (classe, rang, mois d'arrivée, recruteur). Compléter
     * la fiche remet le membre dans le jeu dès le tirage suivant. Scellé pendant une partie.
     */
    #[Route('/registre/outils/erebordle', name: 'registre_tools_erebordle', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function erebordle(): JsonResponse
    {
        $missing = $this->incompleteMembers();
        if ($missing === []) {
            return $this->json(['members' => []]);
        }
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, c.sex, c.recruited_at, r.name AS rank
            FROM characters c LEFT JOIN ranks r ON r.id = c.rank_id
            WHERE c.id IN (:ids)
            ORDER BY lower(c.pseudo)
            SQL, ['ids' => array_keys($missing)], ['ids' => ArrayParameterType::INTEGER]);

        return $this->json(['members' => array_map(fn (array $c) => [
            'id' => (int) $c['id'],
            'pseudo' => (string) $c['pseudo'],
            'class' => (string) $c['class'],
            'sex' => Characters::displaySexOf($c['sex'] !== null ? (int) $c['sex'] : null, (int) $c['id']),
            'rank' => $c['rank'],
            'recruitedAt' => $c['recruited_at'] !== null ? substr((string) $c['recruited_at'], 0, 10) : null,
            'missing' => $missing[(int) $c['id']],
        ], $rows)]);
    }

    /** @return array<int, string[]> */
    private function incompleteMembers(): array
    {
        return array_filter($this->eligibility->missing(V::EREBORDLE), fn (array $r) => $r !== []);
    }

    private function count(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }
}
