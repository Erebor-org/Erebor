<?php

namespace App\Tests\Entraide;

use App\Entity\Mule;
use App\Entity\User;

/**
 * Base des tests HTTP de l'entraide : de quoi poser un profil d'entraide (lot 08) en SQL, et
 * vérifier qu'aucune réponse ne laisse passer un identifiant Discord.
 */
abstract class EntraideApiTestCase extends EntraideTestCase
{
    protected const DISCORD_ID = '412345678901234567';
    protected const OTHER_DISCORD_ID = '498765432109876543';

    protected function dungeonStatus(User $user, int $dungeonId, string $status): void
    {
        $this->em->getConnection()->insert('member_dungeon', ['user_id' => $user->getId(), 'dungeon_id' => $dungeonId, 'status' => $status, 'with_expedition' => 'false', 'updated_at' => '2026-12-01 10:00:00']);
    }

    protected function target(User $user, int $achievementId): void
    {
        $this->em->getConnection()->insert('member_achievement_target', ['user_id' => $user->getId(), 'achievement_id' => $achievementId, 'created_at' => '2026-12-01 10:00:00']);
    }

    protected function available(User $user, int $day, string $slot): void
    {
        $this->em->getConnection()->insert('member_availability', ['user_id' => $user->getId(), 'day' => $day, 'slot' => $slot]);
    }

    protected function tag(User $user, string $kind, string $code): void
    {
        $this->em->getConnection()->insert('member_tag', ['user_id' => $user->getId(), 'kind' => $kind, 'code' => $code]);
    }

    protected function job(User $user, int $jobId, int $level, ?Mule $mule = null): void
    {
        $this->em->getConnection()->insert('character_job', [
            'character_id' => $mule === null ? $user->getCharacterId() : null,
            'mule_id' => $mule?->getId(),
            'job_id' => $jobId,
            'level' => $level,
            'updated_at' => '2026-12-01 10:00:00',
        ]);
    }

    /** La réponse brute ne contient ni la clé discordId ni l'identifiant lui-même. */
    protected function assertNoDiscordId(): void
    {
        $raw = (string) $this->client->getResponse()->getContent();
        $this->assertStringNotContainsStringIgnoringCase('discordId', $raw);
        $this->assertStringNotContainsString(self::DISCORD_ID, $raw);
        $this->assertStringNotContainsString(self::OTHER_DISCORD_ID, $raw);
    }

    protected function assertStatus(int $expected): void
    {
        $this->assertSame($expected, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    }
}
