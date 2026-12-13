<?php

namespace App\Controller;

use App\Entity\Characters;
use App\Entity\User;
use App\Member\HelpProfileError;
use App\Member\HelpProfileView;
use App\Member\MemberProfileService;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Le profil d'entraide (lot 08, spec § 4) :
 * - /me/* : le membre connecté lit et écrit le sien, et seulement le sien ;
 * - /members/{characterId}/help-profile : l'onglet Entraide de la fiche, lisible par tout membre.
 *
 * Les règles de saisie et d'appartenance sont dans MemberProfileService ; ses refus deviennent
 * une réponse {error} avec le bon code (400, 403, 404).
 */
#[IsGranted('ROLE_USER')]
class MeController extends AbstractController
{
    public function __construct(
        private MemberProfileService $profiles,
        private HelpProfileView $view,
    ) {
    }

    #[Route('/me/help-profile', name: 'me_help_profile', methods: ['GET'])]
    public function helpProfile(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->view->mine($user));
    }

    #[Route('/me/help-profile', name: 'me_help_profile_update', methods: ['PUT'])]
    public function updateHelpProfile(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($request, $user) {
            $this->profiles->updateHelpProfile($user, $this->body($request));

            return $this->view->mine($user);
        });
    }

    #[Route('/me/played/{type}/{id}', name: 'me_played_update', requirements: ['type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    public function updatePlayed(string $type, int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($type, $id, $request, $user) {
            $profile = $this->profiles->updatePlayed($this->profiles->ownedPlayed($user, $type, $id), $this->body($request));
            $this->profiles->touch($user);

            return [
                'type' => $type,
                'id' => $id,
                'level' => $profile->getLevel(),
                'elements' => $profile->getElements(),
                'dofusbookUrl' => $profile->getDofusbookUrl(),
            ];
        });
    }

    #[Route('/me/played/{type}/{id}/jobs', name: 'me_played_jobs', requirements: ['type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    public function replaceJobs(string $type, int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($type, $id, $request, $user) {
            $jobs = $this->profiles->replaceJobs($this->profiles->ownedPlayed($user, $type, $id), $this->body($request, true));
            $this->profiles->touch($user);
            // Même forme que les métiers de GET /me/help-profile : le front remplace la liste telle quelle.
            $list = array_map(fn ($j) => [
                'jobId' => $j->getJob()->getId(),
                'name' => $j->getJob()->getName(),
                'category' => $j->getJob()->getCategory(),
                'level' => $j->getLevel(),
                'icon' => sprintf('/img/metiers/%d.png', $j->getJob()->getId()),
            ], $jobs);
            usort($list, fn ($a, $b) => [$b['level'], $a['name']] <=> [$a['level'], $b['name']]);

            return ['type' => $type, 'id' => $id, 'jobs' => $list];
        });
    }

    #[Route('/me/dungeons', name: 'me_dungeons', methods: ['PUT'])]
    public function updateDungeons(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($request, $user) {
            $this->profiles->updateDungeons($user, $this->body($request, true));
            $this->profiles->touch($user);

            return ['dungeons' => $this->view->mine($user)['dungeons']];
        });
    }

    #[Route('/me/achievement-targets', name: 'me_achievement_targets', methods: ['PUT'])]
    public function replaceAchievementTargets(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($request, $user) {
            $data = $this->body($request);
            $ids = $this->profiles->replaceAchievementTargets($user, $data);
            $this->profiles->touch($user);

            return ['dungeonId' => $data['dungeonId'] ?? null, 'achievementIds' => $ids];
        });
    }

    #[Route('/me/onboarding/steps/{step}', name: 'me_onboarding_step', methods: ['POST'])]
    public function validateStep(string $step, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->guard(function () use ($step, $request, $user) {
            $this->profiles->validateStep($user, $step, $request->getContent() !== '' ? $this->body($request) : []);

            return $this->profiles->onboarding($user);
        });
    }

    /** La modale de bienvenue a été montrée : elle ne revient plus d'elle-même. */
    #[Route('/me/onboarding/prompted', name: 'me_onboarding_prompted', methods: ['POST'])]
    public function prompted(#[CurrentUser] User $user): JsonResponse
    {
        $this->profiles->markPrompted($user);

        return $this->json($this->profiles->onboarding($user));
    }

    /** « Plus tard » sur la carte « Complète ton profil » de l'accueil. */
    #[Route('/me/onboarding/dismiss-card', name: 'me_onboarding_dismiss_card', methods: ['POST'])]
    public function dismissCard(#[CurrentUser] User $user): JsonResponse
    {
        $this->profiles->dismissHomeCard($user);

        return $this->json($this->profiles->onboarding($user));
    }

    /**
     * L'onglet Entraide de la fiche d'un membre. Visible de tout membre connecté, archivé compris
     * (sans ses personnages). Avatar Discord pour tous ; l'ID et l'appartenance au serveur : table ronde seulement.
     */
    #[Route('/members/{characterId}/help-profile', name: 'member_help_profile', requirements: ['characterId' => '\d+'], methods: ['GET'])]
    public function memberHelpProfile(int $characterId, UserRepository $users): JsonResponse
    {
        $character = $this->profiles->mainCharacterById($characterId);
        if (!$character instanceof Characters) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }
        $owner = $users->findOneBy(['characterId' => $characterId]);

        return $this->json($this->view->public($character, $owner, $this->isGranted('ROLE_SUPER_ADMIN')));
    }

    private function guard(callable $action): JsonResponse
    {
        try {
            return $this->json($action());
        } catch (HelpProfileError $e) {
            return $this->json(['error' => $e->getMessage()], $e->status());
        }
    }

    private function body(Request $request, bool $list = false): array
    {
        try {
            $data = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw HelpProfileError::invalid('Corps JSON invalide.');
        }
        if (!is_array($data) || (!$list && array_is_list($data) && $data !== [])) {
            throw HelpProfileError::invalid($list ? 'Une liste est attendue.' : 'Un objet JSON est attendu.');
        }

        return $data;
    }
}
