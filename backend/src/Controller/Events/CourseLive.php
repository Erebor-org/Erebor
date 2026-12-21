<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le direct de la course d'orientation (lot 12.2, spec 12.2 § 4) : « Ma course », « Ma station »,
 * la régie et le classement interrogent leur route toutes les 5 secondes. Une fois la course partie,
 * la réponse porte un ETag faible tiré de la version de la course (augmentée à chaque écriture), du
 * public, du lecteur, du statut et du dévoilement : rien n'a changé, 304 sans corps. Avant le top
 * départ, l'écran ne s'interroge pas en boucle et l'on répond toujours 200 (l'état dépend alors aussi
 * des inscriptions et de l'heure).
 *
 * Aucun cache : `private, no-store` et `Vary: Authorization`. Le navigateur ne garde pas de copie
 * (sinon il ressert l'ancien corps, et son `serverNow` périmé fausse les décomptes) ; c'est l'écran
 * qui renvoie l'ETag reçu dans `If-None-Match`.
 */
trait CourseLive
{
    /** @param callable(): array<string, mixed> $build */
    private function live(Request $request, CommunityEvent $e, string $audience, User $viewer, callable $build): Response
    {
        try {
            $response = new JsonResponse();
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->setVary(['Authorization']);
            if ($e->isCourseStarted()) {
                $response->setEtag(md5(implode('|', [
                    $e->getId(), $e->getCourseVersion(), $audience, $viewer->getId(), $e->getStatus(), $e->isCourseRevealed() ? 1 : 0,
                ])), true);
                if ($response->isNotModified($request)) {
                    return $response;
                }
            }
            $response->setData($build());

            return $response;
        } catch (EventError $error) {
            return new JsonResponse($error->toArray(), $error->status(), ['Cache-Control' => 'private, no-store']);
        }
    }
}
