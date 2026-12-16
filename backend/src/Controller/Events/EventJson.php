<?php

namespace App\Controller\Events;

use App\Events\EventError;
use App\Media\MediaError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ce que partagent les contrôleurs des événements : lire un corps JSON ou une image envoyée, et
 * changer les refus en réponse { "error": code, "message": texte } avec le bon statut.
 */
trait EventJson
{
    /** @param callable(): mixed $action */
    private function run(callable $action, int $status = 200): JsonResponse
    {
        try {
            return $this->json($action(), $status);
        } catch (EventError $e) {
            return $this->json($e->toArray(), $e->status());
        } catch (MediaError $e) {
            return $this->json(['error' => $e->reason(), 'message' => $e->getMessage()], 422);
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
            throw EventError::invalid('Corps JSON invalide.');
        }
        if (!is_array($data) || (array_is_list($data) && $data !== [])) {
            throw EventError::invalid('Un objet JSON est attendu.');
        }

        return $data;
    }

    /** Les octets de l'image envoyée (champ `image`), jamais son nom ni le type annoncé. */
    private function uploadedImage(Request $request): string
    {
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile) {
            throw new MediaError('missing', 'Choisis une image.');
        }
        if (!$file->isValid()) {
            throw in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? new MediaError('too_large', 'L\'image fait 8 Mo au plus.')
                : new MediaError('upload', 'L\'envoi a échoué : réessaie.');
        }

        return (string) file_get_contents($file->getPathname());
    }
}
