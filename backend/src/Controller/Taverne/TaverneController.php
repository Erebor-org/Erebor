<?php

namespace App\Controller\Taverne;

use App\Entity\User;
use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\Image\ImagePreparer;
use App\Taverne\Image\ImageToken;
use App\Taverne\Play\BoardImage;
use App\Taverne\Play\FreeRunService;
use App\Taverne\Play\PlayService;
use App\Taverne\ParisDay;
use App\Taverne\Play\PlayView;
use App\Taverne\Reward\RewardView;
use App\Taverne\Renown\GamesLadder;
use App\Taverne\Renown\LadderView;
use App\Taverne\Renown\MonthPodium;
use App\Taverne\Season\ChampionService;
use App\Taverne\Search\TaverneSearch;
use App\Taverne\TaverneError;
use App\Taverne\TaverneMembers;
use App\Taverne\TaverneVocabulary as V;
use App\Taverne\TodayView;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La Taverne : le jour, les parties du jour, les images par jeton, l'autocomplétion et les
 * classements (spec 10, § 8). Tout membre connecté lié à un principal actif. Le navigateur
 * n'envoie que l'essai : retours, indices, score et Renommée sont décidés par le serveur, et la
 * réponse du jour ne part qu'une fois la partie finie.
 */
#[IsGranted('ROLE_USER')]
#[Route('/taverne')]
class TaverneController extends AbstractController
{
    use TaverneJson;

    public function __construct(
        private readonly TaverneMembers $members,
        private readonly PlayService $plays,
        private readonly PlayView $view,
        #[Autowire(service: 'limiter.taverne_play')] private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(service: 'limiter.taverne_probe')] private readonly RateLimiterFactoryInterface $probeLimiter,
    ) {
    }

    #[Route('/today', name: 'taverne_today', methods: ['GET'])]
    public function today(#[CurrentUser] User $user, TodayView $today): JsonResponse
    {
        return $this->run(fn () => $today->show($this->activeId($user, $this->members)));
    }

    /** Ma partie du jour : ?level=NORMAL|EXPERT pour Dofusdle. */
    #[Route('/{game}/daily', name: 'taverne_daily', methods: ['GET'], requirements: ['game' => '[a-z]+'])]
    public function daily(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $puzzle = $this->plays->todayPuzzle(self::game($game), self::level($request));

            return $this->view->daily($userId, $puzzle);
        });
    }

    /** Un essai : { value, level? } → la partie, et le retour de cet essai. */
    #[Route('/{game}/daily/guess', name: 'taverne_daily_guess', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function guess(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->limit($this->limiter, $userId);
            $body = $this->body($request);
            $level = self::level($request, $body);
            $play = $this->probing($this->probeLimiter, $userId, fn () => $this->plays->guess($userId, self::game($game), $level, $body['value'] ?? null));
            $view = $this->view->daily($userId, $this->plays->todayPuzzle(self::game($game), $level));

            return $view + ['last' => end($view['guesses']) ?: null, 'rewards' => RewardView::brief($this->plays->lastRewards())] + ['playId' => $play['id']];
        });
    }

    /** Démarrer la partie du jour d'un jeu à image (le plateau se voit avant le premier essai). */
    #[Route('/{game}/daily/start', name: 'taverne_daily_start', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function start(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $level = self::level($request, $this->body($request));
            $this->plays->start($userId, self::game($game), $level);

            return $this->view->daily($userId, $this->plays->todayPuzzle(self::game($game), $level));
        });
    }

    #[Route('/{game}/daily/hint', name: 'taverne_daily_hint', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function hint(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->limit($this->limiter, $userId);
            $level = self::level($request, $this->body($request));
            $this->plays->hint($userId, self::game($game), $level);

            return $this->view->daily($userId, $this->plays->todayPuzzle(self::game($game), $level));
        });
    }

    #[Route('/{game}/daily/give-up', name: 'taverne_daily_give_up', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function giveUp(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $level = self::level($request, $this->body($request));
            $this->plays->giveUp($userId, self::game($game), $level);

            return $this->view->daily($userId, $this->plays->todayPuzzle(self::game($game), $level)) + ['rewards' => RewardView::brief($this->plays->lastRewards())];
        });
    }

    /**
     * Réinitialiser l'énigme du jour d'un jeu : { level? } (Meneur seulement, décision du
     * 15 décembre 2026). Une nouvelle cible est tirée, les parties de l'ancienne sont effacées
     * (chacun rejoue) et la Renommée déjà gagnée reste acquise. Rend la partie du jour du Meneur.
     */
    #[IsGranted('ROLE_OWNERS')]
    #[Route('/{game}/daily/reset', name: 'taverne_daily_reset', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function reset(string $game, Request $request, #[CurrentUser] User $user, PuzzleDrawer $drawer, ParisDay $paris): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user, $drawer, $paris) {
            $game = self::game($game);
            $level = self::level($request, $this->body($request));
            $this->plays->todayPuzzle($game, $level); // jeu et niveau connus, énigme tirée si besoin
            $erased = $drawer->redraw($game, $level, $paris->today(), (int) $user->getId());

            return $this->view->daily($this->activeId($user, $this->members), $this->plays->todayPuzzle($game, $level)) + ['erased' => $erased];
        });
    }

    /**
     * Une image préparée par le serveur (silhouette), par jeton : 10 minutes, ce membre, cette
     * partie, et seulement si l'indice silhouette lui-même a été pris (quel que soit son rang dans
     * l'ordre des indices du jeu). Ni le nom du fichier ni l'image d'origine.
     */
    #[Route('/{game}/image/{token}', name: 'taverne_image', methods: ['GET'], requirements: ['game' => '[a-z]+', 'token' => '[A-Za-z0-9_\-.]+'])]
    public function image(string $game, string $token, #[CurrentUser] User $user, ImageToken $tokens, ImagePreparer $images, FreeRunService $freeRuns, Connection $db): Response
    {
        try {
            $userId = $this->activeId($user, $this->members);
            $data = $tokens->verify($token, $userId) ?? throw TaverneError::notFound('Image introuvable.');
            $row = $db->fetchAssociative('SELECT * FROM taverne_play WHERE id = ? AND user_id = ? AND game = ?', [$data['playId'], $userId, self::game($game)]);
            if ($row === false || !in_array($data['kind'], ['silhouette', 'board'], true)) {
                throw TaverneError::notFound('Image introuvable.');
            }
            $rules = $this->plays->rulesOf($row['game']);
            if ($row['mode'] === V::MODE_FREE) {
                $play = $freeRuns->own($userId, (int) $row['id']);
                if ((int) ($play['state']['round'] ?? 0) !== $data['round']) {
                    throw TaverneError::notFound('Image introuvable.');
                }
                $puzzle = $freeRuns->puzzle($play);
                $opened = (int) ($play['state']['roundHints'] ?? 0);
            } else {
                $play = PlayService::decode($row);
                $puzzle = $this->plays->puzzleById((int) $row['puzzle_id']);
                $opened = (int) $row['hints_used'];
            }
            if ($data['kind'] === 'board') {
                // L'état du plateau se lit sur la partie gardée, jamais sur le jeton.
                $spec = $rules instanceof BoardImage ? $rules->boardImage($puzzle, $play['guesses'], in_array($play['status'], V::FINISHED, true)) : null;
                $png = $spec !== null ? $images->render($spec['path'], $spec['effect'], $spec['params']) : null;
                if ($png === null) {
                    throw new TaverneError('no_image', 'Pas d\'image pour ce plateau.', 404);
                }

                return new Response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
            }
            $taken = false;
            for ($n = 1; $n <= $opened && !$taken; $n++) {
                $taken = ($rules->hint($puzzle, $n)['kind'] ?? null) === 'silhouette';
            }
            if (!$taken) {
                throw TaverneError::notFound('Image introuvable.');
            }
            $source = $rules->silhouetteSource($puzzle);
            $png = $source !== null ? $images->silhouette($source) : null;
            if ($png === null) {
                throw new TaverneError('no_image', 'Pas d\'image pour cet indice.', 404);
            }
        } catch (TaverneError $e) {
            return $this->json($e->toArray(), $e->status);
        }

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** L'autocomplétion : monsters?q=&level= (le vivier du niveau), members?q= (pseudo seul). */
    #[Route('/search/{kind}', name: 'taverne_search', methods: ['GET'], requirements: ['kind' => '[a-z]+'])]
    public function search(string $kind, Request $request, #[CurrentUser] User $user, TaverneSearch $search): JsonResponse
    {
        return $this->run(function () use ($kind, $request, $user, $search) {
            $this->activeId($user, $this->members);

            return ['items' => $search->search($kind, (string) $request->query->get('q', ''), $kind === 'monsters' ? self::level($request) : null)];
        });
    }

    /**
     * Le Panthéon des champions du mois (spec 10.1, § 11) : l'onglet Records de /classements.
     */
    #[Route('/ladders/pantheon', name: 'taverne_pantheon', methods: ['GET'], priority: 10)]
    public function pantheon(#[CurrentUser] User $user, ChampionService $champions): JsonResponse
    {
        return $this->run(fn () => $champions->pantheon($this->activeId($user, $this->members)));
    }

    /**
     * Le podium du mois de l'accueil (spec 10.1, § 9) : l'Ascension et la Précision, la saison du
     * serveur, le repli sur le mois précédent. Sous /taverne/ladders : scellé pendant Erebordle.
     */
    #[Route('/ladders/podium', name: 'taverne_month_podium', methods: ['GET'], priority: 10)]
    public function monthPodium(#[CurrentUser] User $user, MonthPodium $podium): JsonResponse
    {
        return $this->run(fn () => $podium->show($this->activeId($user, $this->members)));
    }

    /**
     * Classements : ?period=JOUR|SAISON|TOUJOURS&season=AAAA-MM&game=&difficulty= ; pour les jeux,
     * &mode=ascension|precision (spec 10.1, § 8).
     */
    #[Route('/ladders/{ladder}', name: 'taverne_ladder', methods: ['GET'], requirements: ['ladder' => '[A-Za-z]+'])]
    public function ladder(string $ladder, Request $request, #[CurrentUser] User $user, LadderView $ladders, GamesLadder $games): JsonResponse
    {
        return $this->run(function () use ($ladder, $request, $user, $ladders, $games) {
            $userId = $this->activeId($user, $this->members);
            $q = fn (string $k) => is_string($v = $request->query->get($k)) && $v !== '' ? $v : null;
            $game = $q('game');
            if (strtoupper($ladder) === V::LADDER_GAMES) {
                return $games->show($userId, $q('period'), $q('mode') !== null ? strtolower($q('mode')) : null, $q('season'));
            }

            return $ladders->show($userId, strtoupper($ladder), [
                'period' => $q('period'), 'season' => $q('season'),
                'game' => $game !== null ? strtoupper($game) : null, 'difficulty' => $q('difficulty'),
            ]);
        });
    }
}
