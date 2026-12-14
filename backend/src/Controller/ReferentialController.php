<?php

namespace App\Controller;

use App\Dofus\DofusAssets;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Repository\Referential\DofusAchievementRepository;
use App\Repository\Referential\DofusAreaRepository;
use App\Repository\Referential\DofusDungeonRepository;
use App\Repository\Referential\DofusJobRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les référentiels Dofus 3 (métiers, zones, donjons, succès), copiés depuis dofusdb par
 * `app:dofusdb:sync`. Lecture pour tout membre connecté (access_control `^/referentials`).
 * Ils ne changent qu'à la synchronisation : réponses avec ETag (304 si rien n'a bougé).
 * Les images sont des chemins du front : le pack des visuels du jeu (`/dofus/…`, voir
 * App\Dofus\DofusAssets), sinon les images du dépôt (`/img/metiers/…`, `/img/donjons/…`).
 */
#[IsGranted('ROLE_USER')]
#[Route('/referentials')]
class ReferentialController extends AbstractController
{
    private const MAX_AGE = 3600;

    public function __construct(private readonly DofusAssets $assets)
    {
    }

    #[Route('/jobs', name: 'referentials_jobs', methods: ['GET'])]
    public function jobs(Request $request, DofusJobRepository $jobs): Response
    {
        return $this->cached($request, 'jobs', $jobs->lastSyncedAt(), fn () => array_map(fn (DofusJob $j) => [
            'id' => $j->getId(),
            'name' => $j->getName(),
            'category' => $j->getCategory(),
            'craftJobId' => $j->getCraftJob()?->getId(),
            'position' => $j->getPosition(),
            'icon' => $this->assets->job($j),
        ], $jobs->findActive()));
    }

    #[Route('/areas', name: 'referentials_areas', methods: ['GET'])]
    public function areas(Request $request, DofusAreaRepository $areas, DofusDungeonRepository $dungeons): Response
    {
        return $this->cached($request, 'areas', $dungeons->lastSyncedAt(), fn () => $areas->findWithClassicDungeons());
    }

    #[Route('/dungeons', name: 'referentials_dungeons', methods: ['GET'])]
    public function dungeons(Request $request, DofusDungeonRepository $dungeons): Response
    {
        $kind = strtoupper((string) $request->query->get('kind', DofusDungeon::CLASSIQUE));
        if (!in_array($kind, DofusDungeon::KINDS, true)) {
            return $this->json(['error' => 'Type de donjon inconnu.'], 400);
        }
        $minLevel = $this->level($request, 'minLevel');
        $maxLevel = $this->level($request, 'maxLevel');
        $area = $request->query->get('area');
        if ($minLevel === false || $maxLevel === false || ($area !== null && $area !== '' && !ctype_digit((string) $area))) {
            return $this->json(['error' => 'Filtre invalide : niveaux de 1 à 200, zone par son id.'], 400);
        }
        $areaId = ($area === null || $area === '') ? null : (int) $area;
        $q = $request->query->get('q');

        $key = implode('|', ['dungeons', $kind, $minLevel, $maxLevel, $areaId, $q]);

        return $this->cached($request, $key, $dungeons->lastSyncedAt(), fn () => array_map(function (array $row) {
            /** @var DofusDungeon $d */
            $d = $row['dungeon'];

            return [
                'id' => $d->getId(),
                'name' => $d->getName(),
                'level' => $d->getOptimalLevel(),
                'minLevel' => $d->getMinLevel(),
                'area' => $d->getArea() ? ['id' => $d->getArea()->getId(), 'name' => $d->getArea()->getName()] : null,
                'boss' => $d->getBossName() !== null ? ['id' => $d->getBossMonsterId(), 'name' => $d->getBossName()] : null,
                'image' => $this->assets->monster($d->getBossGfxId()),
                'hasExpedition' => $d->hasExpedition(),
                'achievementCount' => $row['achievementCount'],
            ];
        }, $dungeons->search($kind, $minLevel, $maxLevel, $areaId, is_string($q) ? $q : null)));
    }

    #[Route('/dungeons/{id<\d+>}/achievements', name: 'referentials_dungeon_achievements', methods: ['GET'])]
    public function achievements(int $id, Request $request, DofusDungeonRepository $dungeons, DofusAchievementRepository $achievements): Response
    {
        $dungeon = $dungeons->find($id);
        if (!$dungeon || !$dungeon->isActive()) {
            return $this->json(['error' => 'Donjon introuvable.'], 404);
        }

        return $this->cached($request, 'achievements|' . $id, $dungeons->lastSyncedAt(), fn () => array_map(fn ($a) => [
            'id' => $a->getId(),
            'name' => $a->getShortName(),
            'fullName' => $a->getName(),
            'description' => $a->getDescription(),
            'points' => $a->getPoints(),
            'icon' => $this->assets->achievement($a->getIconId()),
        ], $achievements->findActiveForDungeon($dungeon)));
    }

    /** Un niveau facultatif de 1 à 200 : null s'il est absent, false s'il est invalide. */
    private function level(Request $request, string $name): int|false|null
    {
        $value = $request->query->get($name);
        if ($value === null || $value === '') {
            return null;
        }
        if (!ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 200) {
            return false;
        }

        return (int) $value;
    }

    /**
     * Réponse JSON privée avec un ETag tiré de la dernière synchronisation et de la requête :
     * 304 sans recalculer si le navigateur a déjà la même version.
     */
    private function cached(Request $request, string $key, ?\DateTimeImmutable $syncedAt, callable $build): Response
    {
        $response = new JsonResponse();
        // La version du pack fait partie de l'ETag : un nouveau pack change les chemins des images.
        $response->setEtag(md5($key . '|' . ($syncedAt?->format(DATE_ATOM) ?? 'vide') . '|' . ($this->assets->version() ?? 'sans-pack')));
        $response->setPrivate();
        $response->setMaxAge(self::MAX_AGE);
        if ($response->isNotModified($request)) {
            return $response;
        }
        $response->setData($build());

        return $response;
    }
}
