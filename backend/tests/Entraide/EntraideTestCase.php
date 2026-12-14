<?php

namespace App\Tests\Entraide;

use App\Entity\Characters;
use App\Entity\Entraide\HelpRequest;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\Mule;
use App\Entity\Ranks;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Entraide\EntraideError;
use App\Entraide\HelpRequestService;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Base des tests de l'entraide : un référentiel minimal (deux donjons et leurs succès, un
 * métier), une horloge figée au lundi 14 décembre 2026, 10 h UTC (11 h à Paris), et des
 * membres avec un principal de niveau connu.
 */
abstract class EntraideTestCase extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    protected const NOW = '2026-12-14 10:00:00 UTC';
    protected const VORTEX = 900;
    protected const BOUFTOU = 901;
    protected const SUCCES_VORTEX = 9001;
    protected const SUCCES_BOUFTOU = 9002;
    protected const COSTUMAGE = 27;

    protected Ranks $rank;
    protected HelpRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();
        static::mockTime(self::NOW);

        $vortex = (new DofusDungeon(self::VORTEX))->setName('Œil de Vortex')->setOptimalLevel(200)->setKind(DofusDungeon::CLASSIQUE)->setBossName('Vortex')->setBossGfxId(3000);
        $bouftou = (new DofusDungeon(self::BOUFTOU))->setName('Cour du Bouftou Royal')->setOptimalLevel(30)->setKind(DofusDungeon::CLASSIQUE)->setBossName('Bouftou Royal')->setBossGfxId(74);
        $this->em->persist($vortex);
        $this->em->persist($bouftou);
        $this->em->persist((new DofusAchievement(self::SUCCES_VORTEX, $vortex))->setName('Trio')->setShortName('Trio')->setPoints(10)->setPosition(0));
        $this->em->persist((new DofusAchievement(self::SUCCES_BOUFTOU, $bouftou))->setName('Duo')->setShortName('Duo')->setPoints(10)->setPosition(0));
        $this->em->persist((new DofusJob(self::COSTUMAGE))->setName('Costumage')->setCategory(DofusJob::RECOLTE));
        $this->rank = $this->makeRank('Néophyte', 0);
        $this->em->flush();

        $this->service = static::getContainer()->get(HelpRequestService::class);
    }

    /** Un membre avec son principal (niveau renseigné, ou null pour un niveau inconnu). */
    protected function member(string $pseudo, ?int $level = 200, array $roles = ['ROLE_USER']): User
    {
        $character = $this->makeCharacter($pseudo, $this->rank);
        $this->em->flush();
        if ($level !== null) {
            $this->em->persist(PlayedCharacterProfile::forCharacter($character)->setLevel($level));
        }
        $user = $this->makeUser(strtolower($pseudo), $roles, $character);
        $this->em->flush();

        return $user;
    }

    protected function main(User $user): Characters
    {
        return $this->em->find(Characters::class, $user->getCharacterId());
    }

    protected function mule(User $owner, string $pseudo, ?int $level): Mule
    {
        $mule = $this->makeMule($pseudo, $this->main($owner));
        $this->em->flush();
        if ($level !== null) {
            $this->em->persist(PlayedCharacterProfile::forMule($mule)->setLevel($level));
            $this->em->flush();
        }

        return $mule;
    }

    /** Une demande DONJON valide, que $overrides complète. */
    protected function dungeonRequest(User $author, array $overrides = []): HelpRequest
    {
        return $this->service->create($author, $overrides + [
            'type' => 'DONJON',
            'dungeonId' => self::VORTEX,
            'tags' => ['MEME_NIVEAU'],
            'slots' => 3,
            'minLevel' => 0,
            'acceptance' => 'AUTO',
            'when' => 'ASAP',
        ]);
    }

    /** Une demande datée à l'heure de Paris donnée (« 2026-12-18 21:00 »). */
    protected function datedRequest(User $author, string $parisTime, array $overrides = []): HelpRequest
    {
        return $this->dungeonRequest($author, $overrides + ['when' => 'DATE', 'startsAt' => $parisTime]);
    }

    protected function expectEntraideError(string $code, callable $action): EntraideError
    {
        try {
            $action();
        } catch (EntraideError $e) {
            $this->assertSame($code, $e->code(), $e->getMessage());

            return $e;
        }
        $this->fail(sprintf('Refus « %s » attendu.', $code));
    }

    /** @return list<array{type: string, user_id: int, text: string}> */
    protected function notifications(?User $to = null): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT type, user_id, payload FROM member_notification' . ($to ? ' WHERE user_id = :u' : '') . ' ORDER BY id',
            $to ? ['u' => $to->getId()] : [],
        );

        return array_map(fn (array $r) => ['type' => $r['type'], 'user_id' => (int) $r['user_id'], 'text' => json_decode($r['payload'], true)['text']], $rows);
    }

    /** @return string[] */
    protected function notificationTypes(User $to): array
    {
        return array_column($this->notifications($to), 'type');
    }

    protected function reload(HelpRequest $request): HelpRequest
    {
        $this->em->refresh($request);

        return $request;
    }
}
