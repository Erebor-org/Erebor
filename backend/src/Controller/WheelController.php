<?php

namespace App\Controller;

use App\Wheel\WheelMembers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les Roues (lot 11, spec 11). Seule la roue des membres appelle le serveur ; elle est scellée
 * pendant une partie d'Erebordle (`app.taverne.sealed_paths`, 423 « sealed »).
 */
#[IsGranted('ROLE_USER')]
class WheelController extends AbstractController
{
    #[Route('/roues/membres', name: 'wheel_members', methods: ['GET'])]
    public function members(WheelMembers $members): JsonResponse
    {
        return $this->json($members->list());
    }
}
