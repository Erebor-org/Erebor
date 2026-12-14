<?php

namespace App\Controller\Taverne;

use App\Entity\User;
use App\Taverne\Appearance\AppearanceService;
use App\Taverne\Reward\RewardView;
use App\Taverne\TaverneMembers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les récompenses, la progression et l'Apparence (spec 10, § 6 et § 8). Chacun n'écrit que la
 * sienne ; un titre ou un ornement non obtenu, ou un skin d'une autre classe, est refusé par le
 * serveur. L'onglet Taverne d'une fiche est lisible par tout membre connecté.
 */
#[IsGranted('ROLE_USER')]
class RewardController extends AbstractController
{
    use TaverneJson;

    public function __construct(
        private readonly TaverneMembers $members,
        private readonly RewardView $rewards,
        private readonly AppearanceService $appearance,
    ) {
    }

    #[Route('/rewards', name: 'taverne_rewards', methods: ['GET'])]
    public function catalog(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->rewards->catalog($this->activeId($user, $this->members)));
    }

    #[Route('/me/taverne/progress', name: 'taverne_my_progress', methods: ['GET'])]
    public function progress(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->rewards->progressOf($this->activeId($user, $this->members)));
    }

    /** L'onglet Taverne de la fiche publique (id du personnage principal, comme /help-profile). */
    #[Route('/members/{characterId}/taverne', name: 'taverne_member_tab', methods: ['GET'], requirements: ['characterId' => '\d+'])]
    public function memberTab(int $characterId): JsonResponse
    {
        return $this->run(fn () => $this->rewards->memberTab($characterId));
    }

    #[Route('/me/appearance', name: 'taverne_my_appearance', methods: ['GET'])]
    public function appearance(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->appearance->get($this->activeId($user, $this->members)));
    }

    /** { skin?, titleCode?, ornamentCode?, titleGender?, ladderHidden? } */
    #[Route('/me/appearance', name: 'taverne_my_appearance_update', methods: ['PUT'])]
    public function update(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->appearance->update($this->activeId($user, $this->members), $this->body($request)));
    }

    /** { codes: [] } */
    #[Route('/me/appearance/favorites', name: 'taverne_my_favorites', methods: ['PUT'])]
    public function favorites(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->appearance->favorites($this->activeId($user, $this->members), $this->body($request)['codes'] ?? null));
    }
}
