<?php

namespace App\Controller\Entraide;

use App\Entraide\EntraideError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ce que partagent les contrôleurs de l'entraide : lire un corps JSON, et changer les refus du
 * service en réponse { "error": code, "message": texte } avec le bon statut.
 */
trait EntraideJson
{
    /** @param callable(): mixed $action */
    private function run(callable $action, int $status = 200): JsonResponse
    {
        try {
            return $this->json($action(), $status);
        } catch (EntraideError $e) {
            return $this->json($e->toArray(), $e->status());
        }
    }

    private function body(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }
        try {
            $data = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw EntraideError::invalid('Corps JSON invalide.');
        }
        if (!is_array($data) || (array_is_list($data) && $data !== [])) {
            throw EntraideError::invalid('Un objet JSON est attendu.');
        }

        return $data;
    }
}
