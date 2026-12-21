<?php

namespace App\Controller;

use App\Dofus\DofusAssets;
use App\Entity\Characters;
use App\Entity\User;
use App\Member\HelpProfileError;
use App\Member\HelpProfileView;
use App\Member\MemberProfileService;
use App\Member\MemberStuffService;
use App\Member\ProfileEditJournal;
use App\Notification\DisplayNames;
use App\Notification\RecruitmentNotifier;
use App\Repository\UserRepository;
use App\Security\Voter\ProfileEditVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Le profil d'entraide (lot 08, spec § 4) :
 * - /me/* : le membre connecté lit et écrit le sien, et seulement le sien ;
 * - /members/{characterId}/help-profile : l'onglet Entraide de la fiche, lisible par tout membre ;
 * - /members/{characterId}/stuffs : l'onglet Stuffs de la fiche (lot 08.1), lisible par tout membre ;
 * - /members/{characterId}/profile/* : les mêmes lectures et écritures que /me/*, sur le profil
 *   d'un autre membre, pour la table ronde (Voter PROFILE_EDIT). Chaque écriture faite pour un
 *   autre est notée au journal (ProfileEditJournal), visible de la table ronde seulement.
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
        private UserRepository $users,
        private ProfileEditJournal $journal,
        private RecruitmentNotifier $recruitment,
        private DisplayNames $names,
        private DofusAssets $assets,
        private MemberStuffService $stuffs,
    ) {
    }

    #[Route('/me/help-profile', name: 'me_help_profile', methods: ['GET'])]
    #[Route('/members/{characterId}/profile', name: 'member_profile', requirements: ['characterId' => '\d+'], methods: ['GET'])]
    public function helpProfile(#[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($current, $characterId) {
            $user = $this->target($current, $characterId);
            $view = $this->view->mine($user);
            // Le compte (mot de passe, Discord) reste l'affaire du membre lui-même.
            if ($user !== $current) {
                unset($view['account']);
            }

            return $view;
        });
    }

    #[Route('/me/help-profile', name: 'me_help_profile_update', methods: ['PUT'])]
    #[Route('/members/{characterId}/profile', name: 'member_profile_update', requirements: ['characterId' => '\d+'], methods: ['PUT'])]
    public function updateHelpProfile(Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $this->profiles->updateHelpProfile($user, $this->body($request));
            $this->journal->record($user, $current, 'profil');

            return $this->view->mine($user);
        });
    }

    #[Route('/me/played/{type}/{id}', name: 'me_played_update', requirements: ['type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/played/{type}/{id}', name: 'member_profile_played_update', requirements: ['characterId' => '\d+', 'type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    public function updatePlayed(string $type, int $id, Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($type, $id, $request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $profile = $this->profiles->updatePlayed($this->profiles->ownedPlayed($user, $type, $id), $this->body($request));
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'personnages');

            return [
                'type' => $type,
                'id' => $id,
                'level' => $profile->getLevel(),
                'elements' => $profile->getElements(),
                'dofusbookUrl' => $profile->getFeaturedUrl(),
                'sex' => ($profile->getCharacter() ?? $profile->getMule())?->getSex(),
                'displaySex' => ($profile->getCharacter() ?? $profile->getMule())?->getDisplaySex(),
            ];
        });
    }

    #[Route('/me/played/{type}/{id}/jobs', name: 'me_played_jobs', requirements: ['type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/played/{type}/{id}/jobs', name: 'member_profile_played_jobs', requirements: ['characterId' => '\d+', 'type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    public function replaceJobs(string $type, int $id, Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($type, $id, $request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $jobs = $this->profiles->replaceJobs($this->profiles->ownedPlayed($user, $type, $id), $this->body($request, true));
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'métiers');
            // Même forme que les métiers de GET /me/help-profile : le front remplace la liste telle quelle.
            $list = array_map(fn ($j) => [
                'jobId' => $j->getJob()->getId(),
                'name' => $j->getJob()->getName(),
                'category' => $j->getJob()->getCategory(),
                'level' => $j->getLevel(),
                'icon' => $this->assets->job($j->getJob()),
            ], $jobs);
            usort($list, fn ($a, $b) => [$b['level'], $a['name']] <=> [$a['level'], $b['name']]);

            return ['type' => $type, 'id' => $id, 'jobs' => $list];
        });
    }

    /** Lot 08.1 : la liste complète des stuffs d'un personnage joué, [{label, url, featured}], dans l'ordre. */
    #[Route('/me/played/{type}/{id}/stuffs', name: 'me_played_stuffs', requirements: ['type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/played/{type}/{id}/stuffs', name: 'member_profile_played_stuffs', requirements: ['characterId' => '\d+', 'type' => 'character|mule', 'id' => '\d+'], methods: ['PUT'])]
    public function replaceStuffs(string $type, int $id, Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($type, $id, $request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $profile = $this->stuffs->replaceStuffs($this->profiles->ownedPlayed($user, $type, $id), $this->body($request, true));
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'stuffs');

            return [
                'type' => $type,
                'id' => $id,
                'stuffs' => MemberStuffService::stuffsOf($profile),
                'dofusbookUrl' => $profile->getFeaturedUrl(),
            ];
        });
    }

    /** Lot 08.1 : la liste complète de la bibliothèque du compte, [{label, url}] ; le serveur déduit le site. */
    #[Route('/me/links', name: 'me_links', methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/links', name: 'member_profile_links', requirements: ['characterId' => '\d+'], methods: ['PUT'])]
    public function replaceLinks(Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $links = $this->stuffs->replaceLinks($user, $this->body($request, true));
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'bibliothèque');

            return ['links' => array_map(MemberStuffService::linkView(...), $links)];
        });
    }

    #[Route('/me/dungeons', name: 'me_dungeons', methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/dungeons', name: 'member_profile_dungeons', requirements: ['characterId' => '\d+'], methods: ['PUT'])]
    public function updateDungeons(Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $this->profiles->updateDungeons($user, $this->body($request, true));
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'donjons');

            return ['dungeons' => $this->view->mine($user)['dungeons']];
        });
    }

    #[Route('/me/achievement-targets', name: 'me_achievement_targets', methods: ['PUT'])]
    #[Route('/members/{characterId}/profile/achievement-targets', name: 'member_profile_achievement_targets', requirements: ['characterId' => '\d+'], methods: ['PUT'])]
    public function replaceAchievementTargets(Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $data = $this->body($request);
            $ids = $this->profiles->replaceAchievementTargets($user, $data);
            $this->profiles->touch($user);
            $this->journal->record($user, $current, 'succès');

            return ['dungeonId' => $data['dungeonId'] ?? null, 'achievementIds' => $ids];
        });
    }

    #[Route('/me/onboarding/steps/{step}', name: 'me_onboarding_step', methods: ['POST'])]
    #[Route('/members/{characterId}/profile/onboarding/steps/{step}', name: 'member_profile_onboarding_step', requirements: ['characterId' => '\d+'], methods: ['POST'])]
    public function validateStep(string $step, Request $request, #[CurrentUser] User $current, ?int $characterId = null): JsonResponse
    {
        return $this->guard(function () use ($step, $request, $current, $characterId) {
            $user = $this->target($current, $characterId);
            $wasCompleted = $this->profiles->profile($user)->getOnboardingCompletedAt() !== null;
            $profile = $this->profiles->validateStep($user, $step, $request->getContent() !== '' ? $this->body($request) : []);
            $this->journal->record($user, $current, 'parcours');
            if (!$wasCompleted && $profile->getOnboardingCompletedAt() !== null) {
                $this->announceCompleted($user, $current);
            }

            return $this->profiles->onboarding($user);
        });
    }

    /**
     * Salon recrutement (lot 08, étape 7) : « Profil complété », une seule fois, et seulement pour
     * un compte créé après la mise en ligne (user.created_at renseigné) : les anciens membres qui
     * remplissent leur profil n'inondent pas le salon.
     */
    private function announceCompleted(User $user, User $current): void
    {
        if ($user->getCreatedAt() === null) {
            return;
        }
        $main = $this->profiles->mainCharacter($user);
        // Sans personnage lié, la vue du compte lui-même (le notifieur n'en lit que le résumé).
        $view = $main !== null ? $this->view->public($main, $user, false) : $this->view->mine($user);
        $this->recruitment->profileCompleted($user, $view, $current !== $user ? $this->names->of($current) : null);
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
    public function memberHelpProfile(int $characterId): JsonResponse
    {
        $character = $this->profiles->mainCharacterById($characterId);
        if (!$character instanceof Characters) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }
        $owner = $this->users->findOneBy(['characterId' => $characterId]);
        $view = $this->view->public($character, $owner, $this->isGranted('ROLE_SUPER_ADMIN'));
        // « Modifier son profil » sur la fiche : un autre compte, que le Voter permet de modifier.
        $view['canEdit'] = $owner instanceof User && $owner !== $this->getUser() && $this->isGranted(ProfileEditVoter::EDIT, $owner);
        // « Inviter à ma demande ▾ » (entraide) : le compte à inviter. Null sans compte.
        $view['userId'] = $owner?->getId();

        return $this->json($view);
    }

    /**
     * L'onglet Stuffs de la fiche d'un membre (lot 08.1) : lisible par tout membre connecté.
     * Sans personnage archivé ni pseudo Ankama ; la bibliothèque du compte relié, s'il y en a un.
     */
    #[Route('/members/{characterId}/stuffs', name: 'member_stuffs', requirements: ['characterId' => '\d+'], methods: ['GET'])]
    public function memberStuffs(int $characterId): JsonResponse
    {
        $character = $this->profiles->mainCharacterById($characterId);
        if (!$character instanceof Characters) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }
        $owner = $this->users->findOneBy(['characterId' => $characterId]);

        return $this->json($this->view->stuffs($character, $owner, $owner instanceof User && $owner === $this->getUser()));
    }

    /**
     * Le compte dont on lit ou modifie le profil : soi-même sur /me/*, sinon le compte relié au
     * personnage principal {characterId}, si le Voter PROFILE_EDIT le permet (table ronde).
     */
    private function target(User $current, ?int $characterId): User
    {
        if ($characterId === null) {
            return $current;
        }
        $character = $this->profiles->mainCharacterById($characterId);
        $owner = $character instanceof Characters ? $this->users->findOneBy(['characterId' => $character->getId()]) : null;
        if (!$owner instanceof User) {
            throw HelpProfileError::notFound('Ce membre n\'a pas de compte sur le site : il n\'a pas encore de profil.');
        }
        if (!$this->isGranted(ProfileEditVoter::EDIT, $owner)) {
            throw HelpProfileError::forbidden('Seule la table ronde peut modifier le profil d\'un autre membre.');
        }

        return $owner;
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
