<?php

namespace App\EventListener;

use App\Entity\User;
use App\Taverne\Seal\SealGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Le verrou d'Erebordle (spec 10, § 4 ; plan de l'étape 0, § 3.9) : pendant sa partie, un membre
 * reçoit 423 `sealed` sur les routes qui montrent des membres (`app.taverne.sealed_paths`). Après
 * le pare-feu (priorité 8), pour ce seul membre, droits de la table ronde compris. Une requête
 * indexée, et seulement sur les routes listées.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
final class ErebordleSealListener
{
    /** @param string[] $paths */
    public function __construct(
        private readonly Security $security,
        private readonly SealGuard $seal,
        #[Autowire('%app.taverne.sealed_paths%')] private readonly array $paths,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethod('OPTIONS') || !$this->matches($request->getPathInfo())) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getId() === null || !$this->seal->isSealed($user->getId())) {
            return;
        }
        $event->setResponse(new JsonResponse(['error' => 'sealed', 'message' => SealGuard::MESSAGE], 423));
    }

    private function matches(string $path): bool
    {
        foreach ($this->paths as $pattern) {
            if (preg_match('#' . str_replace('#', '\#', $pattern) . '#', $path)) {
                return true;
            }
        }

        return false;
    }
}
