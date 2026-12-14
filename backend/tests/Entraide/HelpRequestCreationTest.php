<?php

namespace App\Tests\Entraide;

use App\Dofus\DofusAssets;
use App\Entraide\EntraideFormat;

/** Spec 09, § 3 « Création » et § 9 « Création et validation ». */
class HelpRequestCreationTest extends EntraideTestCase
{
    public function testDungeonRequestWithAchievementGetsTheSuccesTag(): void
    {
        $author = $this->member('Siisko');
        $request = $this->dungeonRequest($author, ['achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['MEME_NIVEAU'], 'voice' => true, 'description' => '  Le Trio !  ']);

        $this->assertSame('OUVERTE', $request->getStatus());
        $this->assertEqualsCanonicalizing(['MEME_NIVEAU', 'SUCCES'], $request->getTagCodes());
        $this->assertSame([self::SUCCES_VORTEX], array_map(fn ($a) => $a->getId(), $request->getAchievements()->toArray()));
        $this->assertSame('Le Trio !', $request->getDescription());
        $this->assertTrue($request->hasVoice());
        $this->assertSame($this->main($author)->getId(), $request->getAuthorCharacter()?->getId(), 'le principal par défaut');
        $this->assertSame('Œil de Vortex', EntraideFormat::title($request));
        $this->assertSame('/img/donjons/3000.png', EntraideFormat::image($request, new DofusAssets(null)));
    }

    public function testRequiredFieldsDependOnTheType(): void
    {
        $author = $this->member('Siisko');
        $base = ['slots' => 1, 'minLevel' => 0, 'acceptance' => 'MANUELLE', 'when' => 'ASAP'];

        $this->expectEntraideError('invalid', fn () => $this->service->create($author, $base + ['type' => 'DONJON', 'tags' => ['FARM']]));
        $this->expectEntraideError('invalid', fn () => $this->service->create($author, $base + ['type' => 'METIER', 'tags' => ['CRAFT']]));
        $this->expectEntraideError('invalid', fn () => $this->service->create($author, $base + ['type' => 'QUETE', 'objective' => 'ab', 'tags' => ['RAPIDE']]));
        $this->expectEntraideError('invalid', fn () => $this->service->create($author, $base + ['type' => 'AUTRE', 'objective' => 'Koli du soir', 'tags' => ['RAPIDE']]));
        $this->expectEntraideError('invalid', fn () => $this->service->create($author, $base + ['type' => 'PVP', 'tags' => ['RAPIDE']]));

        $job = $this->service->create($author, $base + ['type' => 'METIER', 'jobId' => self::COSTUMAGE, 'jobMinLevel' => 160, 'tags' => ['FORGEMAGIE', 'RESSOURCES']]);
        $this->assertSame('Costumage 160 et plus', EntraideFormat::title($job));
        $this->assertSame('/img/metiers/27.png', EntraideFormat::image($job, new DofusAssets(null)));

        $quest = $this->service->create($author, $base + ['type' => 'QUETE', 'objective' => 'Dofus Vulbis', 'tags' => ['DECOUVERTE']]);
        $this->assertSame('Dofus Vulbis', EntraideFormat::title($quest));
        $this->assertNull(EntraideFormat::image($quest, new DofusAssets(null)));

        $koli = $this->service->create($author, $base + ['type' => 'AUTRE', 'activity' => 'KOLIZEUM', 'objective' => 'Koli 3 contre 3', 'tags' => ['TRANQUILLE']]);
        $this->assertSame('KOLIZEUM', $koli->getActivity());
    }

    public function testAchievementOfAnotherDungeonIsRefused(): void
    {
        $author = $this->member('Siisko');

        $this->expectEntraideError('invalid', fn () => $this->dungeonRequest($author, ['achievementIds' => [self::SUCCES_BOUFTOU]]));
    }

    public function testTagsComeFromTheVocabularyOfTheType(): void
    {
        $author = $this->member('Siisko');

        $this->expectEntraideError('invalid', fn () => $this->dungeonRequest($author, ['tags' => ['CRAFT']]));
        $this->expectEntraideError('invalid', fn () => $this->dungeonRequest($author, ['tags' => []]));
        $this->expectEntraideError('invalid', fn () => $this->dungeonRequest($author, ['tags' => ['NIMPORTE']]));
    }

    public function testDateMustBeInTheNext30DaysAndSetsTheExpiry(): void
    {
        $author = $this->member('Siisko');

        $this->expectEntraideError('invalid', fn () => $this->datedRequest($author, '2026-12-14 10:00'));   // 9 h UTC : passé
        $this->expectEntraideError('invalid', fn () => $this->datedRequest($author, '2027-01-14 12:00'));   // au-delà de 30 jours
        $this->expectEntraideError('invalid', fn () => $this->dungeonRequest($author, ['when' => 'DATE']));

        // 21 h 00 à Paris = 20 h UTC en hiver ; les secondes sont retirées.
        $dated = $this->datedRequest($author, '2026-12-18T21:00:42+01:00');
        $this->assertSame('2026-12-18 20:00:00', $dated->getStartsAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-19 00:00:00', $dated->getExpiresAt()->format('Y-m-d H:i:s'), '4 heures après l\'heure prévue');
        $this->assertSame('Vendredi 18 déc. · 21 h', EntraideFormat::when($dated));

        $asap = $this->dungeonRequest($author);
        $this->assertNull($asap->getStartsAt());
        $this->assertSame('2026-12-21 10:00:00', $asap->getExpiresAt()->format('Y-m-d H:i:s'), '7 jours après la création');
    }

    public function testSixthActiveRequestIsRefusedUntilOneIsClosed(): void
    {
        $author = $this->member('Siisko');
        $requests = [];
        for ($i = 0; $i < 5; $i++) {
            $requests[] = $this->dungeonRequest($author);
        }

        $this->expectEntraideError('limit_reached', fn () => $this->dungeonRequest($author));

        $this->service->close($requests[0]->getId(), $author);
        $this->assertSame('CLOSE', $this->reload($requests[0])->getStatus());
        $this->assertSame('OUVERTE', $this->dungeonRequest($author)->getStatus(), 'après une clôture, on peut en recréer une');
    }

    public function testAMemberWithoutActiveCharacterCannotPost(): void
    {
        $nobody = $this->makeUser('sansperso', ['ROLE_USER']);
        $archived = $this->member('Parti');
        $this->main($archived)->setIsArchived(true);
        $this->em->flush();

        $this->expectEntraideError('no_character', fn () => $this->dungeonRequest($nobody));
        $this->expectEntraideError('no_character', fn () => $this->dungeonRequest($archived));
    }

    public function testTypeAndObjectiveCannotChangeButTheRestCan(): void
    {
        $author = $this->member('Siisko');
        $request = $this->dungeonRequest($author, ['achievementIds' => [self::SUCCES_VORTEX]]);

        $this->expectEntraideError('invalid', fn () => $this->service->update($request->getId(), $author, ['dungeonId' => self::BOUFTOU]));
        $this->expectEntraideError('invalid', fn () => $this->service->update($request->getId(), $author, ['type' => 'METIER']));

        $this->service->update($request->getId(), $author, ['dungeonId' => self::VORTEX, 'tags' => ['FARM'], 'slots' => 5, 'minLevel' => 190, 'voice' => true, 'description' => 'On y va']);
        $this->reload($request);
        $this->assertEqualsCanonicalizing(['FARM', 'SUCCES'], $request->getTagCodes(), 'SUCCES reste tant qu\'un succès est visé');
        $this->assertSame(5, $request->getSlots());
        $this->assertSame(190, $request->getMinLevel());
        $this->assertSame('On y va', $request->getDescription());
    }
}
