<?php

namespace App\Controller;

use App\Entity\GhostComment;
use App\Entity\GhostVote;
use App\Entity\User;
use App\Ghost\GhostBoard;
use App\Ghost\GhostNotifier;
use App\Ghost\GhostRules;
use App\Repository\CharactersRepository;
use App\Repository\GhostCommentRepository;
use App\Repository\GhostRoundRepository;
use App\Repository\GhostVoteRepository;
use App\Service\AppSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Vote fantômes (ROLE_ADMIN et plus, imposé par access_control sur ^/ghost).
 * Les règles (seuil relatif, manche mensuelle, « vu actif », exclusion) sont dans GhostRules,
 * les lectures groupées dans GhostBoard.
 */
class GhostController extends AbstractController
{
    public function __construct(
        private readonly GhostRules $rules,
        private readonly GhostBoard $board,
        private readonly GhostNotifier $notifier,
        private readonly CharactersRepository $characters,
    ) {
    }

    #[Route('/ghost/current', name: 'ghost_current', methods: ['GET'])]
    public function getCurrent(#[CurrentUser] ?User $user): JsonResponse
    {
        $now = new \DateTimeImmutable();
        $round = $this->rules->currentRound($now);

        return $this->json([
            'round' => $this->roundPayload($round, $now),
            'nominees' => $this->board->nominees($round->getId(), $user?->getId() ?? 0),
            'canConfigure' => $this->isGranted('ROLE_OWNERS'),
        ]);
    }

    /** Signaler un membre (ou modifier son motif). Corps : {"reason": "..."} — obligatoire. */
    #[Route('/ghost/characters/{id}/vote', name: 'ghost_vote', methods: ['POST'])]
    public function vote(
        int $id,
        Request $request,
        CharactersRepository $charactersRepository,
        GhostVoteRepository $voteRepository,
        GhostCommentRepository $commentRepository,
        EntityManagerInterface $em,
        #[CurrentUser] ?User $user
    ): JsonResponse {
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 403);
        }
        $character = $charactersRepository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }

        $now = new \DateTimeImmutable();
        if ($refusal = $this->rules->nominationRefusal($user, $character, $now)) {
            return $this->json(['error' => $refusal], 400);
        }
        [$reason, $error] = $this->rules->validateText(
            json_decode($request->getContent(), true)['reason'] ?? null,
            GhostRules::REASON_MIN_LENGTH
        );
        if ($error) {
            return $this->json(['error' => $error], 400);
        }

        $round = $this->rules->currentRound($now);
        if ($commentRepository->findOneBy(['round' => $round, 'character' => $character, 'author' => $user, 'kind' => GhostComment::SEEN_ACTIVE])) {
            return $this->json(['error' => "Vous avez indiqué l'avoir vu actif ce mois-ci : retirez d'abord ce message."], 400);
        }

        $vote = $voteRepository->findOneVote($round, $character, $user);
        $isNew = $vote === null;
        if ($isNew) {
            $vote = (new GhostVote())->setRound($round)->setCharacter($character)->setVoter($user);
            $em->persist($vote);
        }
        $vote->setReason($reason);
        $em->flush();

        $state = $this->board->nominee($round->getId(), $character->getId(), $user->getId());
        // Modifier son motif ne renotifie pas Discord.
        if ($isNew) {
            $this->notifier->voted($state, $this->rules->describeRound($round, $now), $this->authorName($user), $reason);
        }

        return $this->json($state);
    }

    #[Route('/ghost/characters/{id}/vote', name: 'ghost_unvote', methods: ['DELETE'])]
    public function unvote(
        int $id,
        CharactersRepository $charactersRepository,
        GhostVoteRepository $voteRepository,
        #[CurrentUser] ?User $user
    ): JsonResponse {
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 403);
        }
        $character = $charactersRepository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }

        $round = $this->rules->currentRound(new \DateTimeImmutable());
        if ($existing = $voteRepository->findOneVote($round, $character, $user)) {
            $voteRepository->remove($existing, true);
        }

        return $this->json(
            $this->board->nominee($round->getId(), $character->getId(), $user->getId())
            ?? ['id' => $character->getId(), 'voteCount' => 0, 'retained' => 0, 'voters' => [], 'hasVoted' => false, 'thread' => []]
        );
    }

    /**
     * Supprimer le signalement d'un autre lead (Meneur seulement, décision du 9 décembre 2026).
     * Seulement dans la manche en cours : une manche close garde ses votes (historique, exclusion).
     */
    #[Route('/ghost/votes/{id<\d+>}', name: 'ghost_vote_delete', methods: ['DELETE'])]
    public function deleteVote(
        int $id,
        GhostVoteRepository $voteRepository,
        #[CurrentUser] ?User $user
    ): JsonResponse {
        if ($err = $this->requireOwner($user)) {
            return $err;
        }
        $vote = $voteRepository->find($id);
        if (!$vote) {
            return $this->json(['error' => 'Signalement introuvable.'], 404);
        }
        $round = $this->rules->currentRound(new \DateTimeImmutable());
        if ($vote->getRound()->getId() !== $round->getId()) {
            return $this->json(['error' => 'Ce signalement appartient à une manche terminée.'], 409);
        }

        $characterId = $vote->getCharacter()->getId();
        $voteRepository->remove($vote, true);

        return $this->json(
            $this->board->nominee($round->getId(), $characterId, $user->getId())
            ?? ['id' => $characterId, 'voteCount' => 0, 'retained' => 0, 'voters' => [], 'hasVoted' => false, 'thread' => []]
        );
    }

    /**
     * Répondre dans le fil d'un membre signalé, ou indiquer l'avoir vu actif.
     * Corps : {"body": "...", "kind": "comment" | "seen_active"}.
     */
    #[Route('/ghost/characters/{id}/comments', name: 'ghost_comment', methods: ['POST'])]
    public function comment(
        int $id,
        Request $request,
        CharactersRepository $charactersRepository,
        GhostVoteRepository $voteRepository,
        GhostCommentRepository $commentRepository,
        EntityManagerInterface $em,
        #[CurrentUser] ?User $user
    ): JsonResponse {
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 403);
        }
        $character = $charactersRepository->find($id);
        if (!$character) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $kind = $data['kind'] ?? GhostComment::COMMENT;
        if (!in_array($kind, GhostComment::KINDS, true)) {
            return $this->json(['error' => 'Type de message inconnu.'], 400);
        }
        [$body, $error] = $this->rules->validateText($data['body'] ?? null, $kind === GhostComment::SEEN_ACTIVE ? 3 : 2);
        if ($error) {
            return $this->json(['error' => $error], 400);
        }

        $round = $this->rules->currentRound(new \DateTimeImmutable());
        if (!$voteRepository->findOneBy(['round' => $round, 'character' => $character])) {
            return $this->json(['error' => "Ce membre n'est pas signalé ce mois-ci."], 400);
        }
        if ($kind === GhostComment::SEEN_ACTIVE) {
            if ($voteRepository->findOneVote($round, $character, $user)) {
                return $this->json(['error' => "Vous l'avez signalé ce mois-ci : retirez d'abord votre signalement."], 400);
            }
            if ($commentRepository->findOneBy(['round' => $round, 'character' => $character, 'author' => $user, 'kind' => GhostComment::SEEN_ACTIVE])) {
                return $this->json(['error' => "Vous avez déjà indiqué l'avoir vu actif ce mois-ci."], 400);
            }
        }

        $em->persist(new GhostComment($round, $character, $user, $kind, $body));
        $em->flush();

        $state = $this->board->nominee($round->getId(), $character->getId(), $user->getId());
        $this->notifier->commented($state, $this->rules->describeRound($round, new \DateTimeImmutable()), $this->authorName($user), $kind, $body);

        return $this->json($state);
    }

    /** Supprimer un message : son auteur, ou le Meneur. */
    #[Route('/ghost/comments/{id}', name: 'ghost_comment_delete', methods: ['DELETE'])]
    public function deleteComment(
        int $id,
        GhostCommentRepository $commentRepository,
        EntityManagerInterface $em,
        #[CurrentUser] ?User $user
    ): JsonResponse {
        $comment = $commentRepository->find($id);
        if (!$comment) {
            return $this->json(['error' => 'Message introuvable.'], 404);
        }
        if (!$user || ($comment->getAuthor()->getId() !== $user->getId() && !$this->isGranted('ROLE_OWNERS'))) {
            return $this->json(['error' => 'Seul son auteur ou le Meneur peut supprimer ce message.'], 403);
        }

        $roundId = $comment->getRound()->getId();
        $characterId = $comment->getCharacter()->getId();
        $em->remove($comment);
        $em->flush();

        return $this->json($this->board->nominee($roundId, $characterId, $user->getId()));
    }

    /** Règle du seuil (Meneur) : {"percent": 33 | 50 | 67}. */
    #[Route('/ghost/threshold', name: 'ghost_update_threshold', methods: ['PUT'])]
    public function updateThreshold(Request $request, AppSettings $settings, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($err = $this->requireOwner($user)) {
            return $err;
        }
        $percent = json_decode($request->getContent(), true)['percent'] ?? null;
        try {
            $settings->set(AppSettings::GHOST_THRESHOLD_PERCENT, $percent);
        } catch (\InvalidArgumentException) {
            return $this->json(['error' => 'Règle de seuil invalide (33, 50 ou 67).'], 400);
        }

        $now = new \DateTimeImmutable();

        return $this->json($this->roundPayload($this->rules->currentRound($now), $now));
    }

    #[Route('/ghost/close', name: 'ghost_close', methods: ['POST'])]
    public function closeRound(Request $request, GhostRoundRepository $roundRepository, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($err = $this->requireOwner($user)) {
            return $err;
        }
        $now = new \DateTimeImmutable();
        $round = $this->rules->currentRound($now);

        // Le front indique la manche affichée : un second clic (ou un onglet resté ouvert) ne doit
        // pas clôturer aussitôt la nouvelle manche, vide, qui vient d'être ouverte.
        $data = json_decode($request->getContent() ?: '{}', true);
        $expected = is_array($data) ? ($data['roundId'] ?? null) : null;
        if ($expected !== null && (int) $expected !== $round->getId()) {
            return $this->json(['error' => 'Cette manche est déjà clôturée. Rechargez la page.'], 409);
        }

        try {
            $next = $this->rules->closeRound($round, $user, $now);
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], 409);
        }

        $closed = array_values(array_filter($this->board->closedRounds(), fn ($r) => $r['id'] === $round->getId()))[0];
        $this->notifier->roundClosed($closed, $this->board->toExclude($next->getId()), $this->authorName($user));

        return $this->json([
            'closedRound' => $closed,
            'reachedThreshold' => $closed['reachedThreshold'],
            'newRound' => $this->roundPayload($next, $now),
        ]);
    }

    #[Route('/ghost/characters/{id}/history', name: 'ghost_character_history', methods: ['GET'])]
    public function history(int $id, CharactersRepository $charactersRepository): JsonResponse
    {
        if (!$charactersRepository->find($id)) {
            return $this->json(['error' => 'Membre introuvable.'], 404);
        }

        return $this->json($this->board->history($id));
    }

    /** Page Membres : nombre de signalements récents par membre (manche en cours + 3 dernières). */
    #[Route('/ghost/totals', name: 'ghost_totals', methods: ['GET'])]
    public function getTotals(): JsonResponse
    {
        return $this->json($this->board->recentSignals($this->rules->currentRound(new \DateTimeImmutable())->getId()));
    }

    #[Route('/ghost/registry', name: 'ghost_registry', methods: ['GET'])]
    public function getRegistry(): JsonResponse
    {
        return $this->json($this->board->registry($this->rules->currentRound(new \DateTimeImmutable())->getId()));
    }

    #[Route('/ghost/rounds', name: 'ghost_rounds_list', methods: ['GET'])]
    public function listClosedRounds(): JsonResponse
    {
        return $this->json($this->board->closedRounds());
    }

    private function roundPayload(\App\Entity\GhostRound $round, \DateTimeImmutable $now): array
    {
        return $this->rules->describeRound($round, $now);
    }

    /** Nom affiché dans les notifications : pseudo du personnage, à défaut nom d'utilisateur. */
    private function authorName(User $user): string
    {
        $character = $user->getCharacterId() ? $this->characters->find($user->getCharacterId()) : null;

        return $character?->getPseudo() ?? $user->getUsername();
    }

    private function requireOwner(?User $user): ?JsonResponse
    {
        if (!$user || !$this->isGranted('ROLE_OWNERS')) {
            return $this->json(['error' => 'Réservé au Meneur.'], 403);
        }

        return null;
    }
}
