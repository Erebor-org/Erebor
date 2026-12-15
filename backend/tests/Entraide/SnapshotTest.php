<?php

namespace App\Tests\Entraide;

use App\Entity\Member\CharacterJob;
use App\Entity\Referential\DofusJob;
use App\Entraide\EntraideMembers;

/**
 * Le profil d'entraide d'un membre compte son principal et ses mules non archivées (niveau le plus
 * haut, meilleur niveau de chaque métier), lu sans jointure « ON … OR … » (audit des lenteurs).
 */
final class SnapshotTest extends EntraideTestCase
{
    public function testLevelAndJobsCoverTheMainAndItsActiveMulesOnly(): void
    {
        $alice = $this->member('Alice', 150);
        $mule = $this->mule($alice, 'AliceMule', 190);
        $archived = $this->mule($alice, 'AliceVieille', 200);
        $archived->setIsArchived(true);
        $job = $this->em->find(DofusJob::class, self::COSTUMAGE);
        $this->em->persist(new CharacterJob($this->main($alice), null, $job, 40));
        $this->em->persist(new CharacterJob(null, $mule, $job, 120));
        $this->em->persist(new CharacterJob(null, $archived, $job, 200));
        $bob = $this->member('Bob', null);
        $this->em->flush();

        $snapshots = static::getContainer()->get(EntraideMembers::class)->snapshots([$alice->getId(), $bob->getId()]);

        $this->assertSame(190, $snapshots[$alice->getId()]->maxLevel, 'la mule de niveau 190 ; pas la mule archivée');
        $this->assertSame([self::COSTUMAGE => 120], $snapshots[$alice->getId()]->jobs);
        $this->assertNull($snapshots[$bob->getId()]->maxLevel);
        $this->assertSame([], $snapshots[$bob->getId()]->jobs);
    }
}
