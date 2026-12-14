<?php

namespace App\Tests\Controller;

use App\Command\DemoMovementsCommand;
use App\Entity\Characters;
use App\Entity\GhostRound;
use App\Entity\GhostVote;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Vote fantômes de bout en bout, par l'API : motif obligatoire, fil de discussion, « vu actif »,
 * seuil relatif, exclusion sur les dernières manches, accueil, changement de main, démo.
 */
class GhostWorkflowTest extends DatabaseTestCase
{
    private const REASON = 'Absent des sorties depuis trois semaines';

    private User $owner;
    /** @var list<User> 4 leads + le Meneur = 5 votants → seuil (la moitié) = 3 */
    private array $leads = [];
    private Characters $ghost;
    private Characters $fresh;

    protected function setUp(): void
    {
        parent::setUp();
        $rank = $this->makeRank('Néophyte', 1);
        $this->makeRank('Gardien', 122);
        $this->ghost = $this->makeCharacter('Fantome', $rank, '-200 days');
        $this->makeMule('MuleDuFantome', $this->ghost);
        $this->fresh = $this->makeCharacter('Recrue', $rank, '-3 days');
        $this->em->flush();

        $this->owner = $this->makeUser('meneur', ['ROLE_OWNERS']);
        for ($i = 1; $i <= 4; $i++) {
            $this->leads[] = $this->makeUser("lead$i", ['ROLE_ADMIN']);
        }
        $this->em->flush();
    }

    private function vote(User $who, Characters $target, string $reason = self::REASON): array
    {
        return $this->requestAs($who, 'POST', "/ghost/characters/{$target->getId()}/vote", ['reason' => $reason]);
    }

    public function testRoundShowsRelativeThreshold(): void
    {
        $current = $this->requestAs($this->owner, 'GET', '/ghost/current');

        $this->assertSame(5, $current['round']['eligibleVoters']);
        $this->assertSame(50, $current['round']['thresholdPercent']);
        $this->assertSame(3, $current['round']['threshold']);
        $this->assertTrue($current['canConfigure']);
        $this->assertSame((new \DateTimeImmutable('first day of next month'))->format('Y-m-d'), $current['round']['closesOn']);

        $updated = $this->requestAs($this->owner, 'PUT', '/ghost/threshold', ['percent' => 67]);
        $this->assertSame(4, $updated['threshold'], 'deux tiers de 5 → 4');
        $this->requestAs($this->leads[0], 'PUT', '/ghost/threshold', ['percent' => 33]);
        $this->assertResponseStatusCodeSame(403);
        $this->requestAs($this->owner, 'PUT', '/ghost/threshold', ['percent' => 40]);
        $this->assertResponseStatusCodeSame(400);
    }

    /** Décision du 9 décembre 2026 : seul le Meneur supprime le signalement d'un autre lead. */
    public function testOnlyTheOwnerDeletesAnotherLeadsVoteAndOnlyInTheCurrentRound(): void
    {
        $this->vote($this->leads[0], $this->ghost);
        $nominee = $this->vote($this->leads[1], $this->ghost);
        $voteId = array_values(array_filter($nominee['thread'], fn ($e) => $e['kind'] === 'vote' && $e['author']['id'] === $this->leads[0]->getId()))[0]['id'];

        // Un lead, même table ronde, ne peut pas supprimer le vote d'un autre.
        $this->requestAs($this->leads[1], 'DELETE', "/ghost/votes/$voteId");
        $this->assertResponseStatusCodeSame(403);
        $tableRonde = $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $this->em->flush();
        $this->requestAs($tableRonde, 'DELETE', "/ghost/votes/$voteId");
        $this->assertResponseStatusCodeSame(403);

        $after = $this->requestAs($this->owner, 'DELETE', "/ghost/votes/$voteId");
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $after['voteCount']);
        $this->assertSame([$this->leads[1]->getId()], array_column($after['voters'], 'id'));

        $this->requestAs($this->owner, 'DELETE', "/ghost/votes/$voteId");
        $this->assertResponseStatusCodeSame(404);

        // Une manche close garde ses votes.
        $current = $this->requestAs($this->owner, 'GET', '/ghost/current');
        $remaining = array_values(array_filter($current['nominees'][0]['thread'], fn ($e) => $e['kind'] === 'vote'))[0]['id'];
        $this->requestAs($this->owner, 'POST', '/ghost/close', ['roundId' => $current['round']['id']]);
        $this->assertResponseIsSuccessful();
        $this->requestAs($this->owner, 'DELETE', "/ghost/votes/$remaining");
        $this->assertResponseStatusCodeSame(409);
    }

    /** Un lead qui n'est pas Meneur ne peut pas clôturer la manche. */
    public function testALeadCannotCloseTheRound(): void
    {
        $this->requestAs($this->leads[0], 'POST', '/ghost/close');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testVotingRequiresAReasonAndRespectsNominationRules(): void
    {
        $this->vote($this->leads[0], $this->ghost, 'bof');
        $this->assertResponseStatusCodeSame(400);
        $this->requestAs($this->leads[0], 'POST', "/ghost/characters/{$this->ghost->getId()}/vote");
        $this->assertResponseStatusCodeSame(400);

        $this->vote($this->leads[0], $this->fresh);
        $this->assertResponseStatusCodeSame(400, 'recrue du dernier mois');

        $self = $this->makeUser('egocentrique', ['ROLE_ADMIN'], $this->ghost);
        $this->em->flush();
        $this->vote($self, $this->ghost);
        $this->assertResponseStatusCodeSame(400, 'son propre personnage');

        $state = $this->vote($this->leads[0], $this->ghost);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $state['voteCount']);
        $this->assertSame(self::REASON, $state['thread'][0]['text']);
        $this->assertSame('vote', $state['thread'][0]['kind']);

        // Revoter met à jour le motif sans doubler le vote.
        $state = $this->vote($this->leads[0], $this->ghost, 'Ne répond plus sur Discord non plus');
        $this->assertSame(1, $state['voteCount']);
        $this->assertSame('Ne répond plus sur Discord non plus', $state['thread'][0]['text']);
    }

    public function testThreadRepliesAndSeenActiveCompensation(): void
    {
        $this->vote($this->leads[0], $this->ghost);
        $this->vote($this->leads[1], $this->ghost);
        $this->vote($this->leads[2], $this->ghost);

        $reply = $this->requestAs($this->leads[3], 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Je lui écris ce soir.']);
        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $reply['retained']);

        $seen = $this->requestAs($this->owner, 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", [
            'body' => 'Croisé hier en donjon', 'kind' => 'seen_active',
        ]);
        $this->assertSame(3, $seen['voteCount']);
        $this->assertSame(1, $seen['seenActiveCount']);
        $this->assertSame(2, $seen['retained'], 'chaque « vu actif » annule un signalement');
        $this->assertTrue($seen['hasSeenActive']);
        $this->assertSame(['vote', 'vote', 'vote', 'comment', 'seen_active'], array_column($seen['thread'], 'kind'));

        // Pas deux « vu actif » par lead, ni « vu actif » après avoir signalé, ni l'inverse.
        $this->requestAs($this->owner, 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Encore vu', 'kind' => 'seen_active']);
        $this->assertResponseStatusCodeSame(400);
        $this->requestAs($this->leads[0], 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Vu en fait', 'kind' => 'seen_active']);
        $this->assertResponseStatusCodeSame(400);
        $this->vote($this->owner, $this->ghost);
        $this->assertResponseStatusCodeSame(400);

        // Supprimer : l'auteur ou le Meneur, pas un autre lead.
        $seenId = array_values(array_filter($seen['thread'], fn ($e) => $e['kind'] === 'seen_active'))[0]['id'];
        $this->requestAs($this->leads[1], 'DELETE', "/ghost/comments/$seenId");
        $this->assertResponseStatusCodeSame(403);
        $after = $this->requestAs($this->owner, 'DELETE', "/ghost/comments/$seenId");
        $this->assertSame(3, $after['retained']);

        // On ne discute que d'un membre signalé ce mois-ci.
        $other = $this->makeCharacter('Tranquille', $this->makeRank('Autre', 1), '-300 days');
        $this->em->flush();
        $this->requestAs($this->leads[0], 'POST', "/ghost/characters/{$other->getId()}/comments", ['body' => 'Hello']);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testHomeSummaryTellsWhereMyOpinionIsAwaited(): void
    {
        $quiet = $this->makeCharacter('Discret', $this->makeRank('Autre', 1), '-300 days');
        $this->em->flush();
        $this->vote($this->leads[0], $this->ghost);
        $this->vote($this->leads[1], $this->ghost);
        $this->vote($this->leads[0], $quiet, 'Plus vu en donjon depuis un mois');
        $this->requestAs($this->leads[2], 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Je confirme, aucune nouvelle']);

        $ghost = $this->requestAs($this->leads[2], 'GET', '/dashboard/home')['admin']['ghost'];

        $this->assertSame(5, $ghost['eligibleVoters']);
        $this->assertSame(3, $ghost['participants'], 'lead1 et lead2 ont signalé, lead3 a répondu');
        $this->assertSame(0, $ghost['myVotes']);
        $this->assertSame(1, $ghost['awaitingMyOpinion'], 'lead3 a donné son avis sur Fantome, pas sur Discret');
        $this->assertGreaterThanOrEqual(0, $ghost['daysLeft']);

        $byPseudo = array_column($ghost['nominees'], null, 'pseudo');
        $this->assertSame(2, $byPseudo['Fantome']['retained']);
        $this->assertFalse($byPseudo['Fantome']['reached'], '2 sur 3 nécessaires');
        $this->assertTrue($byPseudo['Fantome']['iParticipated']);
        $this->assertSame(3, $byPseudo['Fantome']['messages']);
        $this->assertSame(['kind' => 'comment', 'author' => 'lead3', 'text' => 'Je confirme, aucune nouvelle'], array_intersect_key($byPseudo['Fantome']['lastEntry'], array_flip(['kind', 'author', 'text'])));
        $this->assertFalse($byPseudo['Discret']['iParticipated']);
        $this->assertSame('Plus vu en donjon depuis un mois', $byPseudo['Discret']['lastEntry']['text']);
        $this->assertSame([], $ghost['toExclude']);
    }

    public function testExclusionIsBasedOnRecentRoundsOnly(): void
    {
        // Deux manches anciennes où il a été retenu, puis trois manches récentes sans signalement.
        $voters = array_merge($this->leads, [$this->owner]);
        foreach (['2026-03-01', '2026-04-01', '2026-07-01', '2026-08-01', '2026-09-01'] as $i => $date) {
            $round = (new GhostRound())->setOpenedAt(new \DateTime($date))->setThreshold(3)
                ->setClosedAt((new \DateTime($date))->modify('+27 days'));
            $this->em->persist($round);
            if ($i < 2) {
                foreach (array_slice($voters, 0, 3) as $voter) {
                    $this->em->persist((new GhostVote())->setRound($round)->setCharacter($this->ghost)->setVoter($voter)->setReason(self::REASON));
                }
            }
        }
        $this->em->flush();

        $registry = $this->requestAs($this->owner, 'GET', '/ghost/registry');
        $entry = $registry[0];
        $this->assertSame(2, $entry['flagsTotal']);
        $this->assertSame(0, $entry['flagsRecent']);
        $this->assertFalse($entry['eligibleExclusion'], 'de vieux signalements ne suffisent plus');

        $history = $this->requestAs($this->owner, 'GET', "/ghost/characters/{$this->ghost->getId()}/history");
        $this->assertCount(2, $history['rounds']);
        $this->assertSame(self::REASON, $history['rounds'][0]['votes'][0]['reason']);
    }

    public function testFullCycleFromVotesToExclusion(): void
    {
        // Manche 1 : 3 signalements sur 5 votants → retenu (la moitié = 3).
        foreach (array_slice($this->leads, 0, 3) as $lead) {
            $this->vote($lead, $this->ghost);
        }
        $home = $this->requestAs($this->leads[0], 'GET', '/dashboard/home');
        $this->assertSame(1, $home['admin']['ghost']['retainedCount']);
        $this->assertSame(3, $home['admin']['ghost']['threshold']);

        $closed = $this->requestAs($this->owner, 'POST', '/ghost/close');
        $this->assertSame(['Fantome'], array_column($closed['reachedThreshold'], 'pseudo'));
        $this->assertFalse($closed['closedRound']['autoClosed']);

        // Manche 2 : de nouveau retenu → 2 sur les 3 dernières → à exclure.
        foreach (array_slice($this->leads, 0, 3) as $lead) {
            $this->vote($lead, $this->ghost);
        }
        $this->requestAs($this->owner, 'POST', '/ghost/close');
        $current = $this->requestAs($this->owner, 'GET', '/ghost/registry');
        $this->assertTrue($current[0]['eligibleExclusion']);
        $this->assertSame(2, $current[0]['flagsRecent']);
        $home = $this->requestAs($this->leads[0], 'GET', '/dashboard/home');
        $this->assertSame([['id' => $this->ghost->getId(), 'pseudo' => 'Fantome', 'class' => 'Iop', 'sex' => $this->ghost->getDisplaySex(), 'flagsRecent' => 2]], $home['admin']['ghost']['toExclude']);

        // Page Membres : signalements récents.
        $totals = $this->requestAs($this->owner, 'GET', '/ghost/totals');
        $this->assertSame(6, $totals[(string) $this->ghost->getId()]);

        // Exclusion (bouton « Archiver ») : date de départ, journal, et il quitte la manche en cours.
        $this->vote($this->leads[3], $this->ghost);
        $this->requestAs($this->owner, 'PUT', "/characters/{$this->ghost->getId()}/archive", ['isArchived' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->events(GuildEvent::LEFT));
        $current = $this->requestAs($this->owner, 'GET', '/ghost/current');
        $this->assertSame([], $current['nominees']);
        $this->vote($this->leads[2], $this->ghost);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testSwitchingTheMainOfANomineeKeepsItsThread(): void
    {
        foreach (array_slice($this->leads, 0, 2) as $lead) {
            $this->vote($lead, $this->ghost);
        }
        $this->requestAs($this->leads[2], 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Il joue sa mule en ce moment']);

        $mule = $this->ghost->getMules()->first();
        $switch = $this->requestAs($this->owner, 'POST', "/characters/{$this->ghost->getId()}/switch-with-mule/{$mule->getId()}");
        $this->assertResponseIsSuccessful();
        $newId = $switch['newMain']['id'];

        $current = $this->requestAs($this->owner, 'GET', '/ghost/current');
        $nominee = array_values(array_filter($current['nominees'], fn ($n) => $n['id'] === $newId))[0];
        $this->assertSame(2, $nominee['voteCount'], 'les votes suivent le membre');
        $this->assertSame(['vote', 'vote', 'comment'], array_column($nominee['thread'], 'kind'), 'le fil aussi');
    }

    public function testDemoPurgeLeavesRealGhostVotesUntouched(): void
    {
        $this->makeCharacter('Recruteur', $this->makeRank('Enroleur', null, false, true), '-900 days');
        $this->em->flush();
        $this->vote($this->leads[0], $this->ghost);

        $tester = new CommandTester((new Application(static::$kernel))->find('app:demo:movements'));
        $tester->execute(['--months' => '3']);
        $tester->execute(['--purge' => true]);

        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ghost_vote WHERE character_id = ?',
            [$this->ghost->getId()]
        ));
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM characters WHERE notes = ?',
            [DemoMovementsCommand::MARKER]
        ));
    }
}
