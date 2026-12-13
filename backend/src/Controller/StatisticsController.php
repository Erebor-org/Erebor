<?php

namespace App\Controller;

use App\Dashboard\StatisticsQueries;
use App\Entity\User;
use App\Security\RecruitmentAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * GET /statistics : la page Statistiques (« Le recensement d'Erebor »), pour tout membre connecté.
 *
 * Paramètres :
 *   roleId, recruiterId    : rang et recruteur. Sans `filter`, les deux se combinent.
 *   filter                 : ancien sélecteur, gardé tel quel pour les anciens appels :
 *                            byRole → seul roleId s'applique ; byRecruiter → seul recruiterId ;
 *                            global → aucun des deux.
 *   startDate, endDate     : période d'arrivée (Y-m-d), bornes incluses.
 *
 * Toutes les agrégations sont dans StatisticsQueries (SQL groupé).
 */
class StatisticsController extends AbstractController
{
    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    public function getStatistics(Request $request, StatisticsQueries $queries, RecruitmentAccess $access): JsonResponse
    {
        try {
            $roleId = $this->optionalId($request->query->get('roleId'));
            $recruiterId = $this->optionalId($request->query->get('recruiterId'));
            $start = $this->optionalDate($request->query->get('startDate'));
            $end = $this->optionalDate($request->query->get('endDate'));
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }

        // Ancien sélecteur exclusif : les anciens appels répondent exactement comme avant.
        $filter = $request->query->get('filter');
        if ($filter !== null) {
            $roleId = $filter === 'byRole' ? $roleId : null;
            $recruiterId = $filter === 'byRecruiter' ? $recruiterId : null;
        }

        $now = new \DateTimeImmutable();
        $statistics = $queries->overview(
            ['roleId' => $roleId, 'recruiterId' => $recruiterId, 'start' => $start, 'end' => $end],
            $now,
        );
        $statistics['flows'] = $queries->flows($now, $recruiterId);

        // Ce que le compte peut voir du tableau du recrutement (onglet et bouton de la page).
        // RecruitmentAccess reste seul juge ; /recruitment/dashboard revérifie de toute façon.
        $user = $this->getUser();
        $statistics['recruitmentAccess'] = $access->resolve($user instanceof User ? $user : null)['scope'] ?? null;

        return $this->json($statistics);
    }

    private function optionalId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !ctype_digit($value)) {
            throw new \InvalidArgumentException('Identifiant invalide (entier attendu).');
        }

        return (int) $value;
    }

    private function optionalDate(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Date invalide (format attendu : AAAA-MM-JJ).');
        }

        return $date;
    }
}
