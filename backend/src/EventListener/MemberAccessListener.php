<?php

namespace App\EventListener;

use App\Entity\User;
use App\Security\MemberAccess;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Le correctif des accès : un compte connecté sans membre actif reçoit 403 `not_member` partout,
 * sauf sur les chemins de `app.member_access.open_paths` (son compte et les pages publiques). La
 * liste dit ce qui est ouvert : une route oubliée est fermée. Après le pare-feu (priorité 8) et
 * avant le verrou d'Erebordle (4) ; les droits par rôle d'access_control s'appliquent toujours.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
final class MemberAccessListener
{
    /** @param string[] $openPaths */
    public function __construct(
        private readonly Security $security,
        private readonly MemberAccess $access,
        #[Autowire('%app.member_access.open_paths%')] private readonly array $openPaths,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethod('OPTIONS') || $this->isOpen($request->getPathInfo())) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $this->access->isMember($user)) {
            return;
        }
        $event->setResponse(new JsonResponse(['error' => 'not_member', 'message' => MemberAccess::MESSAGE], 403));
    }

    private function isOpen(string $path): bool
    {
        foreach ($this->openPaths as $pattern) {
            if (preg_match('#' . str_replace('#', '\#', $pattern) . '#', $path)) {
                return true;
            }
        }

        return false;
    }
}
