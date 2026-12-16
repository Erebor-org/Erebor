<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\ParisDay;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Reward\RarityService;
use App\Taverne\Reward\RewardService;
use App\Taverne\Reward\RewardView;
use App\Taverne\TaverneVocabulary as V;

/**
 * L'Apparence, les récompenses, la progression et les classements par l'API (spec 10, § 12
 * « Apparence » et « Récompenses ») : refus d'un titre ou d'un ornement non obtenu et d'un skin
 * d'une autre classe ; « ??? » pour les cachées ; pseudo masqué dans les classements.
 */
class AppearanceApiTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->member('Siisko'); // un Iop (breed 8) : poses 80_0, 80_1, 81_0 dans le pack de test
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function error(): ?string
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true)['error'] ?? null;
    }

    public function testEquipOnlyWhatIsOwnedAndSkinsOfTheMainClass(): void
    {
        $me = $this->requestAs($this->player, 'GET', '/me/appearance');
        $this->assertSame(['80_0', '80_1', '81_0'], array_column($me['skins'], 'code'));
        $sex = $this->player->getCharacterId() % 2 === 1 ? 0 : 1;
        $this->assertSame('8' . $sex . '_0', $me['skin'], 'par défaut : la première pose de son sexe affiché');

        $refused = [
            ['skin' => '90_0'],             // un Crâ
            ['skin' => '80_7'],             // absent du pack
            ['skin' => '../x'],
            ['titleCode' => 'SCORE_1'],     // pas obtenu
            ['ornamentCode' => 'HF_DRACONIROS'],
            ['ornamentCode' => 'INCONNU'],  // pas une récompense
            ['titleGender' => 'X'],
            ['ladderHidden' => 'oui'],
        ];
        foreach ($refused as $body) {
            $this->requestAs($this->player, 'PUT', '/me/appearance', $body);
            $this->assertSame([400, 'invalid'], [$this->status(), $this->error()], json_encode($body));
        }

        $rewards = static::getContainer()->get(RewardService::class);
        $rewards->grant($this->player->getId(), 'ENTRAIDE_4');
        $rewards->grant($this->player->getId(), 'RANG_NEOPHYTE');
        $ok = $this->requestAs($this->player, 'PUT', '/me/appearance', ['skin' => '81_0', 'titleCode' => 'ENTRAIDE_4', 'ornamentCode' => 'ENTRAIDE_4', 'titleGender' => 'F']);
        $this->assertSame(200, $this->status());
        $this->assertSame(['81_0', 'ENTRAIDE_4', 'ENTRAIDE_4', 'F'], [$ok['skin'], $ok['titleCode'], $ok['ornamentCode'], $ok['titleGender']]);
        $this->assertSame(['Héroïne de guilde', 180], [$ok['card']['title'], $ok['card']['ornament']]);

        // Équiper son rang actuel, c'est le suivre (rien d'enregistré) ; sans ornement, celui du rang.
        $ok = $this->requestAs($this->player, 'PUT', '/me/appearance', ['titleCode' => 'RANG_NEOPHYTE', 'ornamentCode' => null]);
        $this->assertSame([null, null, 'RANG_NEOPHYTE'], [$ok['titleCode'], $ok['ornamentCode'], $ok['rankCode']]);
        $this->assertSame(['Néophyte', 1, true, true], [$ok['card']['title'], $ok['card']['ornament'], $ok['card']['titleFromRank'], $ok['card']['ornamentFromRank']]);
        $this->assertSame('81_0', $ok['skin'], 'les champs absents ne changent pas');

        $fav = $this->requestAs($this->player, 'PUT', '/me/appearance/favorites', ['codes' => ['SCORE_10', 'HF_SIX_DOFUS']]);
        $this->assertSame(['SCORE_10', 'HF_SIX_DOFUS'], $fav['favorites']);
        $this->requestAs($this->player, 'PUT', '/me/appearance/favorites', ['codes' => ['INCONNU']]);
        $this->assertSame(400, $this->status());

        // La fiche publique montre l'apparence équipée.
        $tab = $this->requestAs($this->member('Bardrum'), 'GET', '/members/' . $this->player->getCharacterId() . '/taverne');
        $this->assertSame(['Néophyte', '81_0', 'iop'], [$tab['card']['title'], $tab['card']['skin'], $tab['card']['class']]);
        $this->assertSame(['ENTRAIDE_4', 'RANG_NEOPHYTE'], array_column($tab['rewards'], 'code'), 'la plus rare d\'abord');
        $this->assertArrayNotHasKey('ladderHidden', $tab['card']);
    }

    /**
     * Décision du 15 décembre 2026 : les fiches montrent par défaut le titre et l'ornement du rang
     * d'ancienneté, débloqués même sans avoir joué ; chacun n'est remplacé que par un choix du membre.
     */
    public function testCardsShowTheSeniorityRankUntilTheMemberChoosesOtherwise(): void
    {
        $this->makeRank('Gardien', 130);
        $this->em->flush();
        $kaelith = $this->member('Kaelith', '-200 days');
        $this->db->executeStatement('UPDATE characters SET sex = 1 WHERE id = ?', [$kaelith->getCharacterId()]);
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM member_reward WHERE user_id = ?', [$kaelith->getId()]), 'jamais joué');

        $me = $this->requestAs($kaelith, 'GET', '/me/appearance');
        $this->assertSame([null, null, 'RANG_GARDIEN'], [$me['titleCode'], $me['ornamentCode'], $me['rankCode']]);
        $this->assertSame(['Gardienne', 23, true, true], [$me['card']['title'], $me['card']['ornament'], $me['card']['titleFromRank'], $me['card']['ornamentFromRank']]);

        // Les rangs atteints sont débloqués (sans date) ; les autres récompenses restent à obtenir.
        $items = array_column($this->requestAs($kaelith, 'GET', '/rewards')['items'], null, 'code');
        $this->assertSame([true, null], [$items['RANG_GARDIEN']['owned'], $items['RANG_GARDIEN']['obtainedAt']]);
        $this->assertTrue($items['RANG_NEOPHYTE']['owned']);
        $this->assertFalse($items['RANG_LEGENDE']['owned']);
        $this->assertFalse($items['ENTRAIDE_1']['owned']);

        // Un ornement choisi remplace celui du rang, le titre du rang reste.
        $ok = $this->requestAs($kaelith, 'PUT', '/me/appearance', ['ornamentCode' => 'RANG_NEOPHYTE']);
        $this->assertSame(200, $this->status(), 'un rang passé se porte sans avoir joué');
        $this->assertSame(['Gardienne', 1, true, false], [$ok['card']['title'], $ok['card']['ornament'], $ok['card']['titleFromRank'], $ok['card']['ornamentFromRank']]);
        static::getContainer()->get(RewardService::class)->grant($kaelith->getId(), 'ENTRAIDE_1');
        $ok = $this->requestAs($kaelith, 'PUT', '/me/appearance', ['titleCode' => 'ENTRAIDE_1']);
        $this->assertSame(['Recrue de guilde', 1, false], [$ok['card']['title'], $ok['card']['ornament'], $ok['card']['titleFromRank']]);

        // Les autres le voient sur sa fiche.
        $tab = $this->requestAs($this->player, 'GET', '/members/' . $kaelith->getCharacterId() . '/taverne');
        $this->assertSame(['Recrue de guilde', 1], [$tab['card']['title'], $tab['card']['ornament']]);

        // Revenir à son rang actuel : rien d'enregistré, il suivra sa prochaine promotion.
        $ok = $this->requestAs($kaelith, 'PUT', '/me/appearance', ['ornamentCode' => 'RANG_GARDIEN', 'titleCode' => null]);
        $this->assertSame([null, null], [$ok['ornamentCode'], $ok['titleCode']]);
        $this->assertSame(['Gardienne', 23], [$ok['card']['title'], $ok['card']['ornament']]);

        // Un ornement équipé mais plus obtenu (récompense retirée) laisse revenir celui du rang.
        $this->requestAs($kaelith, 'PUT', '/me/appearance', ['ornamentCode' => 'ENTRAIDE_1']);
        $this->db->executeStatement('DELETE FROM member_reward WHERE user_id = ?', [$kaelith->getId()]);
        $card = $this->requestAs($kaelith, 'GET', '/me/appearance')['card'];
        $this->assertSame([23, true, 'Gardienne'], [$card['ornament'], $card['ornamentFromRank'], $card['title']]);
    }

    public function testCatalogHidesSecretRewardsAndShowsProgressAndRarity(): void
    {
        $other = $this->member('Bardrum');
        static::getContainer()->get(RenownLedger::class)->record($this->player->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 6240, ParisDay::parse('2026-12-10'));
        static::getContainer()->get(RewardService::class)->evaluate([$this->player->getId()]);
        static::getContainer()->get(RarityService::class)->recompute();

        $items = array_column($this->requestAs($this->player, 'GET', '/rewards')['items'], null, 'code');
        $this->assertCount(count(\App\Taverne\Reward\RewardCatalog::all()), $items);
        $this->assertSame(['???', '???', null, null, null, true], [$items['HF_SIX_DOFUS']['titleM'], $items['HF_SIX_DOFUS']['titleF'], $items['HF_SIX_DOFUS']['ornament'], $items['HF_SIX_DOFUS']['condition'], $items['HF_SIX_DOFUS']['progress'], $items['HF_SIX_DOFUS']['secret']]);
        $this->assertSame('Draconiros', $items['HF_DRACONIROS']['titleM'], 'un haut fait non caché');
        $this->assertTrue($items['SCORE_3']['owned']);
        $this->assertSame(['value' => 6240, 'target' => 8000, 'have' => 6240, 'need' => 8000], $items['SCORE_5']['progress']);
        $this->assertSame("8\u{202F}000 de Renommée des jeux", $items['SCORE_5']['condition']);
        $this->assertEquals([50, '50 %'], [$items['SCORE_1']['pct'], $items['SCORE_1']['pctLabel']], '1 détenteur sur 2 membres actifs');

        $progress = $this->requestAs($this->player, 'GET', '/me/taverne/progress');
        $score = array_column($progress['series'], null, 'series')['SCORE'];
        $this->assertSame([4, 10, 'SCORE_5'], [$score['owned'], $score['total'], $score['next']['code']]);
        $this->assertSame(6240, $progress['renown']['games']);
    }

    /** Spec 10.1, § 7 : comment débloquer chaque récompense, et rien pour les cachées. */
    public function testEveryLockedRewardSaysHowToUnlockIt(): void
    {
        static::getContainer()->get(RenownLedger::class)->record($this->player->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 6240, ParisDay::parse('2026-12-10'));
        static::getContainer()->get(RewardService::class)->evaluate([$this->player->getId()]);
        $this->finishedPlay($this->player, '2026-12-12', V::DOFUSDLE, V::LEVEL_EXPERT, V::STATUS_WON, 3);
        $this->finishedPlay($this->player, '2026-12-13', V::DOFUSDLE, V::LEVEL_EXPERT, V::STATUS_WON, 5);

        $items = array_column($this->requestAs($this->player, 'GET', '/rewards')['items'], null, 'code');
        $bySeries = [];
        foreach ($items as $item) {
            if (!$item['owned'] && !$item['secret']) {
                $this->assertNotEmpty($item['howTo'], $item['code'] . ' dit comment la débloquer');
                $bySeries[$item['series']] = true;
            }
            if ($item['owned']) {
                $this->assertSame([null, null], [$item['howTo'], $item['cta']], $item['code'] . ' : déjà obtenue');
            }
        }
        $this->assertCount(count(array_unique(array_column($items, 'series'))), $bySeries, 'chaque série');

        $this->assertSame("Atteindre 8\u{202F}000 de Renommée des jeux (cumulée, jamais remise à zéro).", $items['SCORE_5']['howTo']);
        $this->assertSame(['have' => 6240, 'need' => 8000], array_intersect_key($items['SCORE_5']['progress'], ['have' => 0, 'need' => 0]));
        $this->assertSame(['label' => 'Aller à la Taverne', 'to' => '/taverne'], $items['SCORE_5']['cta']);
        $this->assertSame(['label' => 'Jouer le Dofusdle Expert', 'to' => '/taverne/dofusdle?niveau=expert'], $items['HF_DRACONIROS']['cta']);
        $this->assertSame('Ta meilleure partie : 3 essais, le 12 déc.', $items['HF_DRACONIROS']['best']);
        $this->assertSame(['label' => 'Voir l\'entraide', 'to' => '/entraide'], $items['ENTRAIDE_1']['cta']);
        $this->assertNull($items['KOLI_ARGENT']['cta'], 'les duels ne sont pas encore là');
        $this->assertSame('Finir 1ᵉʳ de l\'Ascension d\'un mois (la Renommée des jeux du mois).', $items['GARG_1']['howTo']);

        // Une récompense cachée garde sa condition secrète.
        $this->assertSame([RewardView::SECRET_HOW_TO, null, null, null, null], [$items['HF_SIX_DOFUS']['howTo'], $items['HF_SIX_DOFUS']['condition'], $items['HF_SIX_DOFUS']['progress'], $items['HF_SIX_DOFUS']['cta'], $items['HF_SIX_DOFUS']['best']]);
    }

    public function testLaddersHideMaskedPseudosButNotFromThemselves(): void
    {
        $other = $this->member('Bardrum');
        $ledger = static::getContainer()->get(RenownLedger::class);
        $ledger->record($this->player->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 100, ParisDay::parse('2026-12-14'));
        $ledger->record($other->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 2, 200, ParisDay::parse('2026-12-02'));
        $ledger->record($other->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 3, 999, ParisDay::parse('2026-11-30'));
        $ledger->record($other->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 4, 30, ParisDay::parse('2026-12-02'));
        $this->requestAs($other, 'PUT', '/me/appearance', ['ladderHidden' => true]);

        $season = $this->requestAs($this->player, 'GET', '/taverne/ladders/JEUX');
        $this->assertSame(['SAISON', '2026-12'], [$season['period'], $season['season']]);
        $this->assertSame(["Un membre d'Erebor", 'Siisko'], array_column($season['items'], 'pseudo'));
        $this->assertSame([null, null, true], [$season['items'][0]['characterId'], $season['items'][0]['class'], $season['items'][0]['hidden']]);
        $this->assertSame([2, 100, true], [$season['me']['rank'], $season['me']['renown'], $season['me']['me']]);

        $own = $this->requestAs($other, 'GET', '/taverne/ladders/JEUX?period=TOUJOURS');
        $this->assertSame(['Bardrum', 1199], [$own['items'][0]['pseudo'], $own['items'][0]['renown']], 'masqué pour les autres, pas pour soi');

        $day = $this->requestAs($this->player, 'GET', '/taverne/ladders/JEUX?period=JOUR');
        $this->assertSame(['Siisko'], array_column($day['items'], 'pseudo'));
        $help = $this->requestAs($this->player, 'GET', '/taverne/ladders/ENTRAIDE');
        $this->assertSame([30], array_column($help['items'], 'points'));
        $this->assertNull($help['me']);
        $this->assertTrue($this->requestAs($this->player, 'GET', '/taverne/ladders/DUELS')['comingSoon']);

        $this->requestAs($this->player, 'GET', '/taverne/ladders/JEUX?period=SEMAINE');
        $this->assertSame(400, $this->status());
        $this->requestAs($this->player, 'GET', '/taverne/ladders/RICHESSE');
        $this->assertSame(404, $this->status());
    }
}
