<?php

namespace App\Controller\Entraide;

use App\Entity\User;
use App\Entraide\EntraideError;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La cloche (spec 09, § 6) : chacun ne lit et ne marque que ses propres notifications ; toutes
 * les requêtes sont filtrées sur le compte connecté.
 */
#[IsGranted('ROLE_USER')]
class MemberNotificationController extends AbstractController
{
    use EntraideJson;

    private const LIMIT_MAX = 50;

    public function __construct(private readonly Connection $db, private readonly ClockInterface $clock)
    {
    }

    #[Route('/notifications', name: 'notifications_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $limit = max(1, min(self::LIMIT_MAX, $request->query->getInt('limit', 20)));
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, type, payload, link, read_at, created_at FROM member_notification WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT ' . $limit,
            ['u' => $user->getId()],
        );
        $unread = (int) $this->db->fetchOne('SELECT COUNT(*) FROM member_notification WHERE user_id = :u AND read_at IS NULL', ['u' => $user->getId()]);

        return $this->json([
            'unread' => $unread,
            'items' => array_map(function (array $row) {
                $payload = json_decode($row['payload'], true) ?: [];

                return [
                    'id' => (int) $row['id'],
                    'type' => $row['type'],
                    'text' => $payload['text'] ?? '',
                    'image' => $payload['image'] ?? null,
                    'link' => $row['link'],
                    'createdAt' => (new \DateTimeImmutable($row['created_at']))->format(DATE_ATOM),
                    'read' => $row['read_at'] !== null,
                ];
            }, $rows),
        ]);
    }

    /** { ids: [...] } marque ces notifications ; sans ids, toutes. */
    #[Route('/notifications/read', name: 'notifications_read', methods: ['POST'])]
    public function read(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $ids = $this->body($request)['ids'] ?? null;
            $now = $this->clock->now()->format('Y-m-d H:i:sP');
            if ($ids === null) {
                $this->db->executeStatement('UPDATE member_notification SET read_at = :now WHERE user_id = :u AND read_at IS NULL', ['now' => $now, 'u' => $user->getId()]);
            } else {
                if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, fn ($id) => !is_int($id)) !== []) {
                    throw EntraideError::invalid('Liste de notifications invalide.');
                }
                $this->db->executeStatement(
                    'UPDATE member_notification SET read_at = :now WHERE user_id = :u AND read_at IS NULL AND id IN (:ids)',
                    ['now' => $now, 'u' => $user->getId(), 'ids' => $ids ?: [0]],
                    ['ids' => ArrayParameterType::INTEGER],
                );
            }

            return ['unread' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM member_notification WHERE user_id = :u AND read_at IS NULL', ['u' => $user->getId()])];
        });
    }
}
