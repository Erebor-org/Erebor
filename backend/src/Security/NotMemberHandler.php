<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

/**
 * Un refus d'access_control pour un compte à qui le site n'est pas ouvert : 403 `not_member`, que le
 * front traduit par la page « aucun membre actif ». Tout autre refus garde la réponse de Symfony.
 */
final class NotMemberHandler implements AccessDeniedHandlerInterface
{
    public function __construct(private readonly Security $security, private readonly MemberAccess $access)
    {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        $user = $this->security->getUser();

        return $user instanceof User && !$this->access->isOpenTo($user) ? self::refusal() : null;
    }

    public static function refusal(): JsonResponse
    {
        return new JsonResponse(['error' => 'not_member', 'message' => MemberAccess::MESSAGE], 403);
    }
}
