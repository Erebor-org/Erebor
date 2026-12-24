<?php

namespace App\Controller;

use App\Entity\User;
use App\Member\DoorsError;
use App\Member\DoorsService;
use App\Registre\EnrolmentError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Lot 16, § 6 et 7 : « Les portes » et la fiche d'un ami ou d'un voyageur (App\Member\DoorsService). */
final class DoorsController extends AbstractController
{
    public function __construct(private readonly DoorsService $doors)
    {
    }

    #[Route('/portes', name: 'doors', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function show(): JsonResponse
    {
        return $this->json($this->doors->show());
    }

    /** { characterId? } : la fiche choisie quand le registre a ce pseudo en double. */
    #[Route('/portes/demandes/{id<\d+>}/valider', name: 'doors_accept', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function accept(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $characterId = self::body($request)['characterId'] ?? null;

        return $this->attempt(fn () => $this->doors->accept($id, $user, is_int($characterId) ? $characterId : null));
    }

    #[Route('/portes/demandes/{id<\d+>}/refuser', name: 'doors_refuse', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function refuse(int $id, #[CurrentUser] User $user): Response
    {
        return $this->attempt(fn () => $this->doors->refuse($id, $user));
    }

    #[Route('/portes/comptes/{id<\d+>}/fiche', name: 'doors_unlink', methods: ['DELETE'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function unlink(int $id, #[CurrentUser] User $user): Response
    {
        return $this->attempt(fn () => $this->doors->unlink($id, $user));
    }

    /** { pseudo, ankamaPseudo, class, recruitedAt, recruiterId, confirmed: true, notes?, mules? } */
    #[Route('/portes/voyageurs/{id<\d+>}/recruter', name: 'doors_recruit', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function recruit(int $id, Request $request): Response
    {
        return $this->attempt(function () use ($id, $request): array {
            $character = $this->doors->recruit($id, self::body($request));

            return ['id' => $character->getId(), 'pseudo' => $character->getPseudo(), 'rank' => $character->getRank()->getName()];
        });
    }

    /** Celle d'un voyageur est réservée aux enrôleurs et à la table ronde (vérifié dans le service). */
    #[Route('/fiches/{id<\d+>}', name: 'outsider_sheet', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function sheet(int $id): Response
    {
        return $this->attempt(fn () => $this->doors->sheet($id, $this->isGranted('ROLE_ADMIN')));
    }

    private function attempt(callable $action): Response
    {
        try {
            return $this->json($action() ?? ['ok' => true]);
        } catch (DoorsError $e) {
            return $this->json(['error' => $e->getMessage()], $e->status);
        } catch (EnrolmentError $e) {
            return $this->json($e->body, $e->status);
        }
    }

    private static function body(Request $request): array
    {
        $data = json_decode($request->getContent() ?: '[]', true);

        return is_array($data) ? $data : [];
    }
}
