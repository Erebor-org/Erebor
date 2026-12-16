<?php

namespace App\Controller;

use App\Wheel\WheelClassStuffs;
use App\Wheel\WheelMembers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les Roues (lot 11, spec 11). La roue des membres et la fiche de classe de « Construis ton
 * équipe » appellent le serveur ; elles sont scellées pendant une partie d'Erebordle
 * (`app.taverne.sealed_paths`, 423 « sealed »).
 */
#[IsGranted('ROLE_USER')]
class WheelController extends AbstractController
{
    #[Route('/roues/membres', name: 'wheel_members', methods: ['GET'])]
    public function members(WheelMembers $members): JsonResponse
    {
        return $this->json($members->list());
    }

    /** « Dans la guilde », dans la fiche d'une classe (spec 11, § 5.8). */
    #[Route('/roues/classes/{breedId}/stuffs', name: 'wheel_class_stuffs', requirements: ['breedId' => '\\d+'], methods: ['GET'])]
    public function classStuffs(int $breedId, WheelClassStuffs $stuffs): JsonResponse
    {
        $class = WheelClassStuffs::classOf($breedId);
        if ($class === null) {
            return $this->json(['error' => 'not_found', 'message' => 'Classe inconnue.'], 404);
        }

        return $this->json($stuffs->forClass($class));
    }
}
