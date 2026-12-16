<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\SkinEntry;
use App\Entity\Events\TypePoll;
use App\Entity\Member\MemberProfile;
use App\Entity\User;
use App\Events\EventDeadlines;
use App\Events\EventSeasonRewards;
use App\Events\EventSiteNotifications as Bell;
use App\Events\EventVocabulary as V;
use App\Events\PotService;
use App\Media\MediaStore;
use App\Media\MediaUrls;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 12, étape 3 : les échéances (`app:events:echeances`, spec 12, § 12) et le rappel privé.
 * Chaque échéance part une fois : un second passage ne renvoie rien.
 */
class EventDeadlinesTest extends EventsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    private function deadlines(): array
    {
        return $this->service(EventDeadlines::class)->run();
    }

    /** @return list<string> les `event` envoyés au salon #évènements */
    private function channel(): array
    {
        return array_column(HttpRecorder::sentTo('/webhook/evenements'), 'event');
    }

    private function register(CommunityEvent $e, User $user, string $status = V::REGISTERED): Registration
    {
        $r = new Registration($e, $user, $this->main($user), $status, static::paris('2026-12-10 12:00'));
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    private function discord(User $user, string $id, bool $inGuild = true): User
    {
        $user->setDiscordId($id)->setDiscordInGuild($inGuild);
        $this->em->flush();

        return $user;
    }

    public function testTheEveOfTheCloseThenTheFinalPotMessage(): void
    {
        $e = $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-01 10:00'), 'setPotKamas' => 2_000_000]);
        $this->register($e, $this->member('Azkar'));
        $this->register($e, $this->member('Brumaire'));

        $this->travel('2026-12-18 18:25');
        $this->deadlines();
        $this->assertSame([], $this->channel(), 'plus de 24 h avant');
        $this->travel('2026-12-18 18:35');
        $this->deadlines();
        $this->assertSame(['event_closing_soon'], $this->channel());
        $this->assertStringContainsString('ferment demain à 18 h 30', HttpRecorder::sentTo('/webhook/evenements')[0]['embeds'][0]['title']);
        $this->deadlines();
        $this->assertCount(1, $this->channel(), 'une seule fois');

        $this->travel('2026-12-19 18:35');
        $report = $this->deadlines();
        $this->assertSame(1, $report['registrationClosed']);
        $final = HttpRecorder::sentTo('/webhook/evenements')[1];
        $this->assertSame('event_registration_closed', $final['event']);
        $this->assertStringContainsString('2 inscrits. Cagnotte finale : 2 000 000 kamas', str_replace("\u{202F}", ' ', $final['embeds'][0]['description']));
        $this->deadlines();
        $this->assertCount(2, $this->channel());
    }

    public function testNoEveReminderWhenThePublicationAlreadySaidIt(): void
    {
        $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-19 09:00')]);
        $this->travel('2026-12-19 09:05');
        $report = $this->deadlines();
        $this->assertSame(0, $report['closingSoon']);
        $this->assertSame([], $this->channel());
    }

    public function testPotIncreasesAreGroupedForFifteenMinutes(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-01 10:00')]);
        $pot = $this->service(PotService::class);
        $pot->update($e, 1_000_000, null, 'Faldor', $animator);
        $this->travel('2026-12-16 12:05');
        $pot->update($e, 1_500_000, 'un Dofawa', null, $animator);
        $this->travel('2026-12-16 12:06');
        $pot->update($e, 1_400_000, 'un Dofawa', 'correction', $animator); // une baisse : jamais annoncée

        $this->travel('2026-12-16 12:10');
        $this->deadlines();
        $this->assertSame([], $this->channel(), 'on attend 15 minutes après la première hausse');

        $this->travel('2026-12-16 12:16');
        $this->assertSame(1, $this->deadlines()['potAnnounced']);
        $sent = HttpRecorder::sentTo('/webhook/evenements');
        $this->assertSame(['event_pot_increased'], array_column($sent, 'event'), 'un seul message pour le groupe');
        $this->assertStringContainsString('+1 500 000 kamas', str_replace("\u{202F}", ' ', $sent[0]['embeds'][0]['description']));
        $this->deadlines();
        $this->assertCount(1, $this->channel());
    }

    public function testAddingASingleItemWithoutKamasIsAnnouncedToo(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-01 10:00')]);
        $pot = $this->service(PotService::class);
        $first = $pot->update($e, 0, 'Fëanor', null, $animator);
        $this->assertTrue($first->isIncrease(), 'un objet ajouté est une hausse, même à 0 kamas');
        $this->assertNull($first->getAnnouncedAt());
        $this->travel('2026-12-16 12:03');
        $removed = $pot->update($e, 0, null, null, $animator);
        $this->assertNotNull($removed->getAnnouncedAt(), 'un objet retiré ne s\'annonce pas');
        $this->travel('2026-12-16 12:04');
        $pot->update($e, 0, 'Fëanor, 2 × Coiffe du Bouftou', 'Don de Mirelune', $animator);

        $this->travel('2026-12-16 12:16');
        $this->assertSame(1, $this->deadlines()['potAnnounced']);
        $embed = HttpRecorder::sentTo('/webhook/evenements')[0]['embeds'][0];
        $this->assertSame('La cagnotte de « Quiz » s\'enrichit', str_replace($e->getTitle(), 'Quiz', $embed['title']));
        $this->assertSame('Nouveaux objets : Fëanor, 2 × Coiffe du Bouftou. Merci (Don de Mirelune) !', $embed['description']);
        $this->assertSame("• Fëanor\n• 2 × Coiffe du Bouftou", $embed['fields'][0]['value']);
    }

    public function testOneHourBeforeTheChannelTheBellAndTheDirectMessages(): void
    {
        $e = $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-01 10:00'), 'setLocation' => 'Taverne d\'Astrub']);
        $azkar = $this->discord($this->member('Azkar'), '300000000000000001');
        $brumaire = $this->discord($this->member('Brumaire'), '300000000000000002');
        $profile = (new MemberProfile($brumaire))->setDmReminders(false, 30);
        $this->em->persist($profile);
        $corbalt = $this->discord($this->member('Corbalt'), '300000000000000003', false);
        $dagon = $this->member('Dagon');
        $waiting = $this->discord($this->member('Eliane'), '300000000000000005');
        foreach ([$azkar, $brumaire, $corbalt, $dagon] as $m) {
            $this->register($e, $m);
        }
        $this->register($e, $waiting, V::WAITLIST);
        $this->em->flush();

        $this->travel('2026-12-20 20:05');
        $report = $this->deadlines();
        $this->assertSame([1, 4, 1], [$report['startingSoon'], $report['reminders'], $report['messages']]);
        $this->assertContains('event_starting_soon', $this->channel());
        $this->assertCount(4, array_filter($this->bell(), fn ($b) => $b['type'] === Bell::REMINDER), 'la cloche pour chaque inscrit');
        $this->assertSame([], $this->bell($waiting), 'pas la liste d\'attente');

        $dms = HttpRecorder::sentTo('/webhook/entraide_dm');
        $this->assertCount(1, $dms, 'Discord relié, sur le serveur et rappel gardé');
        $this->assertSame(['community_event_reminder', 'event', '300000000000000001'], [$dms[0]['event'], $dms[0]['type'], $dms[0]['discordId']]);
        $this->assertStringContainsString('dans 1 heure', $dms[0]['embeds'][0]['title']);
        $this->assertSame(1 << 15, $dms[0]['discord']['flags'], 'le bot reçoit aussi le message en Components V2');
        $this->assertStringContainsString('Voir l\'événement', json_encode($dms[0]['discord'], \JSON_UNESCAPED_UNICODE));

        $this->deadlines();
        $this->assertCount(1, HttpRecorder::sentTo('/webhook/entraide_dm'), 'une seule fois');
        $this->assertCount(4, array_filter($this->bell(), fn ($b) => $b['type'] === Bell::REMINDER));
    }

    public function testAnEventWithoutRemindersOrDiscordStaysQuiet(): void
    {
        $e = $this->event(V::QUIZ, ['setPublishedAt' => static::paris('2026-12-01 10:00'), 'setReminders' => false, 'setAnnounceDiscord' => false]);
        $this->register($e, $this->discord($this->member('Azkar'), '300000000000000001'));

        $this->travel('2026-12-18 18:35');
        $this->deadlines();
        $this->travel('2026-12-20 20:05');
        $this->deadlines();
        $this->assertSame([], $this->channel());
        $this->assertSame([], HttpRecorder::sentTo('/webhook/entraide_dm'));
        $this->assertSame([], $this->bell());
        $this->em->refresh($e);
        $this->assertNotNull($e->getRemindedStartAt(), 'marqué quand même : rien ne repart plus tard');
    }

    public function testTheSkinVoteOpensThenTheAnimatorIsToldToClose(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event(V::SKIN, ['setPublishedAt' => static::paris('2026-12-01 10:00'), 'setHost' => $animator]);
        $store = $this->service(MediaStore::class);
        $azkar = $this->member('Azkar');
        $brumaire = $this->member('Brumaire');
        foreach ([$azkar, $brumaire] as $m) {
            $this->em->persist(new SkinEntry($e, $m, $store->ingest(self::png(), $m), null, static::paris('2026-12-05 10:00')));
        }
        $this->em->flush();

        $this->travel('2026-12-20 10:05');
        $this->assertSame(1, $this->deadlines()['voteOpened']);
        $this->assertSame([Bell::VOTE_OPEN], array_column($this->bell($azkar), 'type'));
        $this->assertSame([Bell::VOTE_OPEN], array_column($this->bell($brumaire), 'type'));
        $opened = HttpRecorder::sentTo('/webhook/evenements');
        $this->assertSame('event_vote_opened', end($opened)['event']);
        $this->assertStringContainsString('2 skins en lice', end($opened)['embeds'][0]['description']);
        $this->deadlines();
        $this->assertCount(1, $this->bell($azkar));

        $this->travel('2026-12-23 20:05');
        $this->assertSame(1, $this->deadlines()['toClose']);
        $this->assertSame([Bell::TO_CLOSE], array_column($this->bell($animator), 'type'));
        $this->assertStringContainsString('publie les résultats', $this->bell($animator)[0]['text']);
        $this->deadlines();
        $this->assertCount(1, $this->bell($animator));
    }

    public function testTypePollsCloseAndUnusedImagesArePurged(): void
    {
        $poll = new TypePoll('Le prochain ?', static::paris('2026-12-16 11:00'), null, static::paris('2026-12-10 10:00'));
        $this->em->persist($poll);
        $store = $this->service(MediaStore::class);
        $orphan = $store->ingest(self::png(300, 300), null);
        $illustration = $store->ingest(self::png(310, 300), null);
        $this->event(V::QUIZ, ['setIllustration' => MediaUrls::PREFIX . $illustration->getHash()]);
        $this->em->flush();
        $orphanId = $orphan->getId();

        $this->travel('2026-12-16 12:05');
        $report = $this->deadlines();
        $this->assertSame(1, $report['typePollsClosed']);
        $this->assertSame(0, $report['mediaPurged'], 'une image récente peut encore servir');

        $this->travel('2026-12-17 13:00');
        $this->assertSame(1, $this->deadlines()['mediaPurged']);
        $this->em->clear();
        $this->assertNull($this->em->find(\App\Entity\Media::class, $orphanId));
        $this->assertNotNull($this->em->getRepository(\App\Entity\Media::class)->findOneBy(['hash' => $illustration->getHash()]));
    }

    public function testSeasonRewardsOnceTheSeasonIsOverAndRecomputedOnCorrection(): void
    {
        $members = [];
        foreach (['Azkar', 'Brumaire', 'Corbalt', 'Dagon'] as $pseudo) {
            $members[$pseudo] = $this->member($pseudo);
        }
        // Huit événements clos : Azkar gagne tout, Brumaire 2ᵉ, Corbalt 3ᵉ, Dagon une seule fois.
        for ($i = 0; $i < 8; $i++) {
            $e = $this->event(V::QUIZ, ['setStatus' => V::CLOSED, 'setCountsForSeason' => true]);
            foreach (['Azkar' => [1, 25], 'Brumaire' => [2, 18], 'Corbalt' => [3, 15]] as $pseudo => [$place, $points]) {
                $this->em->persist((new Result($e, $members[$pseudo], $this->main($members[$pseudo]), $place))->setPoints($points));
            }
            if ($i === 0) {
                $this->em->persist((new Result($e, $members['Dagon'], $this->main($members['Dagon']), null))->setPoints(5));
            }
        }
        $open = $this->event(V::QUIZ, ['setCountsForSeason' => true]);
        $this->em->flush();
        $rewards = $this->service(EventSeasonRewards::class);

        $this->assertNull($rewards->settle(2026), 'la saison n\'est pas finie');
        $this->travel('2027-01-01 00:05');
        $this->assertSame(0, $this->deadlines()['seasonRewards'], 'un événement de 2026 est encore ouvert');

        $open->setStatus(V::CANCELLED);
        $this->em->flush();
        $this->assertSame(6, $this->deadlines()['seasonRewards'], 'le podium et trois fidèles');
        $owned = $this->owned();
        $this->assertSame(['EVT_CHAMPION_2026', 'EVT_FIDELE'], $owned['Azkar']);
        $this->assertSame(['EVT_FIDELE', 'EVT_PODIUM2_2026'], $owned['Brumaire']);
        $this->assertSame(['EVT_FIDELE', 'EVT_PODIUM3_2026'], $owned['Corbalt']);
        $this->assertArrayNotHasKey('Dagon', $owned, 'une participation, hors podium');
        $this->assertSame(0, $this->deadlines()['seasonRewards'], 'une seule fois');

        // Correction des résultats : Dagon passe devant tout le monde, Corbalt sort du podium.
        $this->em->getConnection()->executeStatement('UPDATE community_event_result SET points = 1000 WHERE user_id = ?', [$members['Dagon']->getId()]);
        $this->assertSame(['granted' => 3, 'revoked' => 3], $rewards->settle(2026));
        $owned = $this->owned();
        $this->assertSame(['EVT_CHAMPION_2026'], $owned['Dagon']);
        $this->assertSame(['EVT_FIDELE', 'EVT_PODIUM2_2026'], $owned['Azkar']);
        $this->assertSame(['EVT_FIDELE', 'EVT_PODIUM3_2026'], $owned['Brumaire']);
        $this->assertSame(['EVT_FIDELE'], $owned['Corbalt']);
    }

    /** @return array<string, list<string>> les récompenses d'événements par pseudo */
    private function owned(): array
    {
        $out = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            "SELECT c.pseudo, mr.reward_code FROM member_reward mr JOIN \"user\" u ON u.id = mr.user_id JOIN characters c ON c.id = u.character_id
             WHERE mr.reward_code LIKE 'EVT%' AND mr.season = '2026' ORDER BY c.pseudo, mr.reward_code",
        ) as $r) {
            $out[$r['pseudo']][] = $r['reward_code'];
        }

        return $out;
    }
}
