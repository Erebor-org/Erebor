<?php

namespace App\Tests\Events;

use App\Entity\Characters;
use App\Entity\Events\CommunityEvent;
use App\Entity\Ranks;
use App\Entity\User;
use App\Events\EventError;
use App\Events\EventSeason;
use App\Events\EventVocabulary as V;
use App\Tests\DatabaseTestCase;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Base des tests des événements : une horloge figée au mercredi 16 décembre 2026, 12 h à Paris,
 * des membres avec leur principal, et des événements publiés aux dates données (heure de Paris).
 */
abstract class EventsTestCase extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    protected const NOW = '2026-12-16 12:00:00 Europe/Paris';

    protected Ranks $rank;

    protected function setUp(): void
    {
        parent::setUp();
        static::mockTime(self::NOW);
        $this->rank = $this->makeRank('Néophyte', 0);
        $this->em->flush();
    }

    /** @template T @param class-string<T> $class @return T */
    protected function service(string $class): object
    {
        return static::getContainer()->get($class);
    }

    protected static function paris(string $at): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($at, new \DateTimeZone('Europe/Paris')))->setTimezone(new \DateTimeZone('UTC'));
    }

    protected function travel(string $parisTime): void
    {
        static::mockTime($parisTime . ' Europe/Paris');
    }

    /** Un membre et son principal actif. */
    protected function member(string $pseudo, array $roles = ['ROLE_USER']): User
    {
        // Une requête HTTP redémarre le noyau et vide l'EntityManager : le rang est relu.
        $rank = $this->em->contains($this->rank) ? $this->rank : $this->em->find(Ranks::class, $this->rank->getId());
        $character = $this->makeCharacter($pseudo, $rank);
        $this->em->flush();
        $user = $this->makeUser(strtolower($pseudo), $roles, $character);
        $this->em->flush();

        return $user;
    }

    protected function main(User $user): Characters
    {
        return $this->em->find(Characters::class, $user->getCharacterId());
    }

    /**
     * Un événement publié : clôture le samedi 19 décembre à 18 h 30, début le dimanche 20 à 21 h,
     * fin à 22 h (heure de Paris). Un skin : dépôt jusqu'au 19, vote du 20 au 23.
     */
    protected function event(string $type = V::QUIZ, array $set = []): CommunityEvent
    {
        $slug = strtolower($type) . '-' . bin2hex(random_bytes(3));
        $e = (new CommunityEvent($type, 'Événement ' . $type, $slug, null, static::paris('2026-12-01 10:00')))
            ->setStatus(V::PUBLISHED)
            ->setRegistrationClosesAt(static::paris('2026-12-19 18:30'))
            ->setStartsAt(static::paris('2026-12-20 21:00'))
            ->setEndsAt(static::paris('2026-12-20 22:00'));
        if ($type === V::SKIN) {
            $e->setStartsAt(static::paris('2026-12-01 10:00'))
                ->setSkinVoteStartsAt(static::paris('2026-12-20 10:00'))
                ->setSkinVoteEndsAt(static::paris('2026-12-23 20:00'))
                ->setEndsAt(static::paris('2026-12-23 20:00'));
        }
        foreach ($set as $method => $value) {
            $e->{$method}($value);
        }
        $e->setSeason(EventSeason::of($e->getStartsAt()));
        $this->em->persist($e);
        $this->em->flush();

        return $e;
    }

    /** Un envoi multipart authentifié (champ `image`), comme le fait le navigateur. */
    protected function uploadAs(User $user, string $uri, string $bytes, array $fields = []): array
    {
        $path = tempnam(sys_get_temp_dir(), 'erebor-upload-');
        file_put_contents($path, $bytes);
        $token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $this->client->request('POST', $uri, $fields, ['image' => new UploadedFile($path, 'capture.png', 'image/png', null, true)], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        return json_decode($this->client->getResponse()->getContent() ?: 'null', true) ?? [];
    }

    protected function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected static function png(int $w = 400, int $h = 500): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, (int) ($w / 2), $h, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    protected function expectEventError(string $code, callable $action): EventError
    {
        try {
            $action();
        } catch (EventError $e) {
            $this->assertSame($code, $e->code(), $e->getMessage());

            return $e;
        }
        $this->fail(sprintf('Refus « %s » attendu.', $code));
    }

    /** @return list<array{type: string, user_id: int, text: string}> */
    protected function bell(?User $to = null): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT type, user_id, payload FROM member_notification' . ($to ? ' WHERE user_id = :u' : '') . ' ORDER BY id',
            $to ? ['u' => $to->getId()] : [],
        );

        return array_map(fn (array $r) => ['type' => $r['type'], 'user_id' => (int) $r['user_id'], 'text' => json_decode($r['payload'], true)['text']], $rows);
    }
}
