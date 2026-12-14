<?php

namespace App\Controller\Taverne;

use App\Taverne\Image\OrnamentComposer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * L'ornement d'une récompense en PNG, vignette des messages #taverne (Discord va la chercher sans
 * compte : route publique dans security.yaml). De l'art du jeu, sans aucune donnée de membre ;
 * seuls les ornements du catalogue des récompenses répondent, les autres font 404.
 */
final class OrnamentImageController extends AbstractController
{
    #[Route('/taverne/ornaments/{assetId}.png', name: 'taverne_ornament_png', methods: ['GET'], requirements: ['assetId' => '\d{1,5}'])]
    public function png(int $assetId, OrnamentComposer $composer): Response
    {
        $file = $composer->png($assetId);
        if ($file === null) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }
        $response = new BinaryFileResponse($file, 200, ['Content-Type' => 'image/png'], true, null, false, true);
        $response->setPublic();
        $response->setMaxAge(30 * 86400);

        return $response;
    }
}
