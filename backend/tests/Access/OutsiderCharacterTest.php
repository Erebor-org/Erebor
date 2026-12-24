<?php

namespace App\Tests\Access;

use App\Entity\Characters;
use App\Entity\User;
use App\Member\AllCharacters;
use App\Registre\PseudoRegistry;
use App\Repository\CharactersRepository;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception as DbalException;

/** Lot 16, § 2 : un personnage extérieur reste invisible, et devient membre sur la même ligne. */
class OutsiderCharacterTest extends DatabaseTestCase
{
    private function outsider(string $pseudo, string $server = Characters::SERVER_TYLEZIA): Characters
    {
        $character = Characters::outsider($pseudo, 'iop', $server);
        $this->em->persist($character);
        $this->em->flush();

        return $character;
    }

    public function testInvisibleToDoctrineAndSqlExceptThroughAllCharacters(): void
    {
        $id = $this->outsider('Témoin')->getId();
        $this->em->clear();

        $repository = static::getContainer()->get(CharactersRepository::class);
        $this->assertNull($repository->find($id));
        $this->assertSame([], $repository->findAll());
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM characters'));

        $this->assertSame('Témoin', static::getContainer()->get(AllCharacters::class)->find($id)?->getPseudo());
        $this->em->clear();
        $this->assertNull($repository->find($id), 'le filtre est remis après la lecture');
        $this->assertSame([], $this->events(), 'rien au journal');
    }

    public function testRecruitingKeepsTheSameRowAndTheAccount(): void
    {
        $outsider = $this->outsider('Corbalt')->setSeeksGuild(true);
        $user = $this->makeUser('corbalt', ['ROLE_USER'], $outsider);
        $rank = $this->makeRank('Néophyte', 0);
        $this->em->flush();
        $id = $outsider->getId();

        $outsider->joinGuild($rank, new \DateTime('today'), 'corbalt#1234', null);
        $this->em->flush();

        $this->assertSame([$id], array_map('intval', $this->em->getConnection()->fetchFirstColumn('SELECT id FROM characters')));
        $this->assertNotNull($outsider->getJoinedGuildAt());
        $this->assertFalse($outsider->isSeekingGuild());
        $this->assertSame([], $this->events(), 'une arrivée se déduit de la date de recrutement');
        $this->requestAs($this->em->find(User::class, $user->getId()), 'GET', '/characters/');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode(), 'membre tout de suite');

        $this->expectException(\LogicException::class);
        $outsider->joinGuild($rank, new \DateTime('today'), 'corbalt#1234', null);
    }

    /** @dataProvider brokenRows */
    public function testTheDatabaseRefusesHalfMembers(string $set): void
    {
        $member = $this->makeCharacter('Membre', $this->makeRank('Néophyte', 0));
        $this->em->flush();
        $this->expectException(DbalException::class);
        $this->em->getConnection()->executeStatement("UPDATE all_characters SET $set WHERE id = ?", [$member->getId()]);
    }

    public static function brokenRows(): iterable
    {
        yield 'membre sans rang' => ['rank_id = NULL'];
        yield 'membre sans date' => ['recruited_at = NULL'];
        yield 'membre sans pseudo Ankama' => ['ankama_pseudo = NULL'];
        yield 'extérieur avec un rang' => ["circle = 'EXTERIEUR'"];
        yield 'cercle inconnu' => ["circle = 'AUTRE'"];
        yield 'membre qui cherche une guilde' => ['seeks_guild = true'];
    }

    public function testPseudosAreUniqueOnTylezia(): void
    {
        $registry = static::getContainer()->get(PseudoRegistry::class);
        $this->outsider('Ailleurs', Characters::SERVER_OTHER);
        $this->assertNull($registry->find('ailleurs'), 'un autre serveur ne bloque pas');
        $this->outsider('Corbalt');
        $found = $registry->find(' corbalt ');
        $this->assertSame(['EXTERIEUR', 'active'], [$found['circle'], $found['status']]);
        $this->assertStringContainsString('n\'est pas dans la guilde', PseudoRegistry::conflict($found)['error']);

        $this->makeCharacter('Corbalt', $this->makeRank('Néophyte', 0));
        $this->em->flush();
        $this->assertSame('GUILDE', $registry->find('corbalt')['circle'], 'le membre passe devant');

        $this->expectException(DbalException\UniqueConstraintViolationException::class);
        $this->outsider('CORBALT');
    }
}
