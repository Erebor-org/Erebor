<?php

namespace App\Controller\Entraide;

use App\Entity\Entraide\HelpRequestMember;
use App\Entity\User;
use App\Entraide\EntraideError;
use App\Entraide\EntraideMembers;
use App\Entraide\EntraideVocabulary as V;
use App\Entraide\HelpRequestQueries;
use App\Entraide\HelpRequestView;
use App\Member\MemberProfileService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes demandes », les chiffres de la carte d'accueil et le réglage du rappel en message privé
 * (spec 09, § 5). Uniquement le compte connecté : aucune de ces routes ne prend d'autre membre
 * (le réglage du rappel n'est pas modifiable par la table ronde, décision du 13 décembre 2026).
 */
#[IsGranted('ROLE_USER')]
class MyEntraideController extends AbstractController
{
    use EntraideJson;

    public function __construct(
        private readonly HelpRequestQueries $queries,
        private readonly HelpRequestView $view,
        private readonly EntraideMembers $members,
        private readonly MemberProfileService $profiles,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/me/help-requests', name: 'me_help_requests', methods: ['GET'])]
    public function lists(#[CurrentUser] User $user): JsonResponse
    {
        $mine = $this->queries->mine($user);
        $pending = $this->queries->pendingCounts(array_map(fn ($r) => $r->getId(), $mine));
        $joined = $this->queries->participations($user, [V::MEMBER_PENDING, V::MEMBER_ACCEPTED]);
        $invitations = $this->queries->participations($user, [V::MEMBER_INVITED]);

        $characters = $this->members->characters(
            array_filter(array_map(fn (HelpRequestMember $p) => $p->getCharacter()?->getId(), $joined)),
            array_filter(array_map(fn (HelpRequestMember $p) => $p->getMule()?->getId(), $joined)),
        );
        $inviters = $this->members->cards(array_filter(array_map(fn (HelpRequestMember $p) => $p->getInvitedBy()?->getId(), $invitations)));

        // Une seule passe sur les quatre listes : le contexte (membres, profil du lecteur) n'est
        // chargé qu'une fois au lieu de quatre.
        $done = $this->queries->done($user);
        $joinedRequests = array_map(fn (HelpRequestMember $p) => $p->getRequest(), $joined);
        $invitedRequests = array_map(fn (HelpRequestMember $p) => $p->getRequest(), $invitations);
        $all = $this->view->cards([...$mine, ...$joinedRequests, ...$invitedRequests, ...$done], $user);
        $offset = 0;
        $take = function (int $n) use ($all, &$offset): array {
            $slice = array_slice($all, $offset, $n);
            $offset += $n;

            return $slice;
        };
        $mineCards = $take(count($mine));
        $joinedCards = $take(count($joined));
        $invitationCards = $take(count($invitations));
        $doneCards = $take(count($done));

        foreach ($mineCards as $i => $card) {
            $mineCards[$i]['pendingCount'] = $pending[$card['id']] ?? 0;
        }
        foreach ($joined as $i => $p) {
            $key = $p->getCharacter() !== null ? 'character:' . $p->getCharacter()->getId() : ($p->getMule() !== null ? 'mule:' . $p->getMule()->getId() : '-');
            $joinedCards[$i]['myStatus'] = $p->getStatus();
            $joinedCards[$i]['myCharacter'] = $characters[$key] ?? null;
        }
        foreach ($invitations as $i => $p) {
            $inviter = $p->getInvitedBy() !== null ? ($inviters[$p->getInvitedBy()->getId()] ?? null) : null;
            $invitationCards[$i]['invitedBy'] = $inviter !== null ? ['userId' => $inviter['userId'], 'characterId' => $inviter['characterId'], 'pseudo' => $inviter['pseudo'], 'class' => $inviter['class'], 'sex' => $inviter['sex']] : null;
            $invitationCards[$i]['invitationMessage'] = $p->getMessage();
        }

        return $this->json([
            'mine' => $mineCards,
            'joined' => $joinedCards,
            'invitations' => $invitationCards,
            'done' => $doneCards,
        ]);
    }

    /** Les chiffres de la carte Entraide de l'accueil. */
    #[Route('/me/help-summary', name: 'me_help_summary', methods: ['GET'])]
    public function summary(#[CurrentUser] User $user): JsonResponse
    {
        $matching = array_filter($this->view->cards($this->queries->board($user, null, 'ALL', null), $user), fn (array $c) => $c['match'] !== null);
        $mine = $this->queries->mine($user);

        return $this->json([
            'matching' => count($matching),
            'toValidate' => array_sum($this->queries->pendingCounts(array_map(fn ($r) => $r->getId(), $mine))),
            'invitations' => count($this->queries->participations($user, [V::MEMBER_INVITED])),
            'openRequests' => count($mine),
        ]);
    }

    #[Route('/me/dm-reminders', name: 'me_dm_reminders', methods: ['GET'])]
    public function reminders(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->reminderView($user));
    }

    #[Route('/me/dm-reminders', name: 'me_dm_reminders_update', methods: ['PUT'])]
    public function updateReminders(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $data = $this->body($request);
            $enabled = $data['enabled'] ?? null;
            $minutes = $data['minutes'] ?? null;
            if (!is_bool($enabled) || !in_array($minutes, V::REMINDER_MINUTES, true)) {
                throw EntraideError::invalid('Choisis oui ou non, et 15, 30 ou 60 minutes.');
            }
            $this->profiles->profile($user)->setDmReminders($enabled, $minutes);
            $this->em->flush();

            return $this->reminderView($user);
        });
    }

    private function reminderView(User $user): array
    {
        $profile = $this->profiles->profile($user);

        return [
            'enabled' => $profile->hasDmReminders(),
            'minutes' => $profile->getDmReminderMinutes(),
            'options' => V::REMINDER_MINUTES,
            'discordLinked' => $user->getDiscordId() !== null,
        ];
    }
}
