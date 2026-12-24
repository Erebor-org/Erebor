<?php

namespace App\Tests\Access;

use App\Entity\Characters;
use App\Entity\Ranks;
use App\Entity\User;
use App\Tests\Support\HttpRecorder;
use App\Tests\Taverne\TaverneTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Routing\RouterInterface;

/**
 * Lot 16, § 8 : le témoin. Un voyageur nommé « Témoin », avec un compte rempli comme celui d'un membre
 * (métiers, stuff, disponibilités, Renommée), arrive en base. Aucune lecture de l'API, aucune commande
 * planifiée, aucun message Discord ni aucune requête n8n ne doit le montrer, ni compter un de plus.
 *
 * La méthode : toute l'API est lue avant et après son arrivée, et les réponses doivent être
 * identiques. Le même compte, recruté, sert de contre-épreuve : là, elles doivent changer.
 */
class GuildWitnessTest extends TaverneTestCase
{
    private const NAMES = '/t(é|\\\\u00e9|e)moin/iu';

    /** Lectures qui montrent un compte exprès (page Utilisateurs, OWNERS ; « Les portes », enrôleurs), ou qui appellent Discord ou GW2. */
    private const SKIPPED = '/^(get_all_users|doors$|discord_|gw2_|_logout|api_login|password_reset)/';

    private User $reader;
    private Characters $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = $this->member('Alice', '-400 days')->setRoles(['ROLE_DAMS']);
        $this->member('Bob', '-10 days');
        $this->fill($this->reader);
        $this->em->flush();
        $this->main = $this->em->find(Characters::class, $this->reader->getCharacterId());
    }

    /** Remplit un compte : tout ce qui pourrait remonter dans une liste, un classement ou un total. */
    private function fill(User $user): void
    {
        $this->em->flush();
        $u = $user->getId();
        $c = $user->getCharacterId();
        $db = $this->db;
        $db->executeStatement("INSERT INTO dofus_job (id, name, category, position, is_active, synced_at) VALUES (99, 'Bricoleur', 'CRAFT', 1, true, now()) ON CONFLICT DO NOTHING");
        $db->executeStatement("INSERT INTO member_profile (user_id, voice, can_help_note, onboarding_steps, updated_at) VALUES (?, 'OUI', 'Je peux aider', '[]', now())", [$u]);
        $db->executeStatement("INSERT INTO member_availability (user_id, day, slot) VALUES (?, 1, 'SOIR')", [$u]);
        $db->executeStatement('INSERT INTO character_job (character_id, job_id, level, updated_at) VALUES (?, 99, 200, now())', [$c]);
        $profile = $db->fetchOne("INSERT INTO played_character_profile (character_id, level, elements, updated_at) VALUES (?, 200, '[]', now()) RETURNING id", [$c]);
        $db->executeStatement("INSERT INTO played_character_stuff (profile_id, label, url, is_featured, position, created_at, updated_at) VALUES (?, 'Mon stuff', 'https://d-bk.net/fr/d/1', true, 0, now(), now())", [$profile]);
        foreach (['JEUX', 'ENTRAIDE'] as $ladder) {
            foreach (['2026-12-13' => '2026-12', '2026-11-20' => '2026-11'] as $day => $season) {
                $db->executeStatement('INSERT INTO renown_entry (user_id, ladder, points, source, ref_id, day, season, created_at) VALUES (?, ?, 900, ?, ?, ?, ?, ?)', [$u, $ladder, 'DAILY', (int) str_replace('-', '', $day), $day, $season, $day . ' 12:00:00+01']);
            }
        }
        $db->executeStatement("INSERT INTO member_progress_day (user_id, day, renown_games, renown_help, days_played, rewards_count) VALUES (?, '2026-12-13', 900, 900, 5, 1)", [$u]);
        $reward = $db->fetchOne('SELECT code FROM reward ORDER BY code LIMIT 1');
        $db->executeStatement("INSERT INTO member_reward (user_id, reward_code, obtained_at) VALUES (?, ?, '2026-12-13 12:00:00+01')", [$u, $reward]);
    }

    private function welcomeWitness(): User
    {
        $witness = Characters::outsider('Témoin', 'cra')->setSeeksGuild(true);
        $witness->setAnkamaPseudo('temoin#1234');
        $this->em->persist($witness);
        $this->em->flush();
        $user = $this->makeUser('temoin-compte', ['ROLE_USER'], $witness);
        $this->fill($user);

        return $user;
    }

    /** @return array<string, string> nom de route => code et corps */
    private function readEverything(): array
    {
        $values = ['id' => (string) $this->main->getId(), 'characterId' => (string) $this->main->getId(), 'breedId' => '9'];
        $answers = [];
        foreach (RouteSamples::all(static::getContainer()->get(RouterInterface::class), $values) as $name => [$methods, $path]) {
            if (!in_array('GET', $methods, true) || preg_match(self::SKIPPED, $name)) {
                continue;
            }
            // Un cache garderait la réponse d'avant et cacherait une fuite.
            static::getContainer()->get('cache.app')->clear();
            $query = match ($name) {
                'characters_lookup' => '?pseudo=Alice',
                'directory_can_help' => '?type=METIER&jobId=99',
                'directory_job' => '',
                'admin_events_members' => '?q=e',
                default => '',
            };
            $path = $name === 'directory_job' ? '/directory/jobs/99' : $path . $query;
            $answers[$name] = $this->read($path);
        }
        foreach (['jeux?period=SAISON', 'jeux?period=TOUJOURS', 'jeux?period=TOUJOURS&mode=precision', 'entraide?period=SAISON', 'entraide?period=TOUJOURS'] as $ladder) {
            $answers['taverne_ladder ' . $ladder] = $this->read('/taverne/ladders/' . $ladder);
        }

        return $answers;
    }

    private function read(string $path): string
    {
        $this->requestAs($this->reader, 'GET', $path);
        $response = $this->client->getResponse();
        $body = preg_replace('/"generatedAt":"[^"]+"/', '"generatedAt":""', (string) $response->getContent());

        return $response->getStatusCode() . ' ' . $body;
    }

    public function testTheWitnessChangesNoAnswerOfTheGuild(): void
    {
        $this->readEverything(); // la première lecture tire les parties du jour et ouvre la manche
        $before = $this->readEverything();
        $again = $this->readEverything();
        $this->welcomeWitness();
        $after = $this->readEverything();

        $unstable = array_keys(array_filter($before, fn (string $body, string $route) => $body !== $again[$route], ARRAY_FILTER_USE_BOTH));
        $this->assertLessThan(5, count($unstable), 'des réponses changent toutes seules : ' . implode(', ', $unstable));
        $ok = array_filter($before, fn (string $body) => str_starts_with($body, '200'));
        $this->assertGreaterThan(55, count($ok), 'assez de lectures aboutissent');

        // Le compteur des comptes du site, à côté de la page Utilisateurs : lui seul compte un de plus.
        $this->assertStringContainsString('"users":2', $before['registre_tools_summary']);
        $after['registre_tools_summary'] = str_replace('"users":3', '"users":2', $after['registre_tools_summary']);

        $changed = $shown = [];
        foreach ($after as $route => $body) {
            if (preg_match(self::NAMES, $body)) {
                $shown[] = $route;
            }
            if ($body !== $before[$route] && !in_array($route, $unstable, true)) {
                $changed[$route] = [substr($before[$route], 0, 300), substr($body, 0, 300)];
            }
        }
        $this->assertSame([], $shown, 'routes qui montrent le témoin');
        $this->assertSame([], $changed, 'routes dont la réponse a changé');
    }

    /** Contre-épreuve : recruté, il apparaît. Sans elle, un test muet passerait pour une preuve. */
    public function testOnceRecruitedHeAppears(): void
    {
        $this->readEverything();
        $before = $this->readEverything();
        $user = $this->welcomeWitness();
        $this->db->executeStatement(
            "UPDATE all_characters SET circle = 'GUILDE', seeks_guild = false, rank_id = ?, recruited_at = '2026-12-12', recruiter_id = ? WHERE id = ?",
            [$this->rank->getId(), $this->founder->getId(), $user->getCharacterId()]
        );
        $after = $this->readEverything();

        foreach (['characters_list', 'dashboard_home', 'dashboard_activity', 'statistics', 'wheel_members', 'taverne_ladder jeux?period=TOUJOURS', 'taverne_ladder entraide?period=TOUJOURS', 'directory_counts', 'directory_job', 'recruitment_dashboard', 'admin_events_members', 'wheel_class_stuffs'] as $route) {
            $this->assertNotSame($before[$route], $after[$route], $route);
        }
    }

    public function testCommandsMessagesAndN8nIgnoreHim(): void
    {
        $sql = dirname(__DIR__, 2) . '/n8n/';
        $n8n = fn () => array_map(fn (string $file) => $this->db->fetchAllAssociative(file_get_contents($sql . $file)), ['recap-recrutement.sql', 'rappel-fantomes.sql']);
        $before = $n8n();
        $this->welcomeWitness();
        $this->assertSame($before, $n8n());

        HttpRecorder::reset();
        $this->moveClockTo('2026-12-31 23:05:00'); // minuit cinq à Paris, le 1er janvier : clôture du mois
        $output = '';
        foreach (['app:taverne:minuit', 'app:taverne:nuit', 'app:entraide:echeances', 'app:events:echeances'] as $name) {
            $tester = new CommandTester((new Application(static::$kernel))->find($name));
            $this->assertSame(0, $tester->execute([]), $name . ' : ' . $tester->getDisplay());
            $output .= $tester->getDisplay();
        }
        $this->assertDoesNotMatchRegularExpression(self::NAMES, $output);
        $this->assertDoesNotMatchRegularExpression(self::NAMES, json_encode(HttpRecorder::$requests, JSON_UNESCAPED_UNICODE));
        $this->assertNotSame([], HttpRecorder::$requests, 'des messages sont bien partis');
        $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM season_champion s JOIN all_characters c ON c.id = s.character_id WHERE c.circle <> ?', ['GUILDE']));
        $this->assertSame([], $this->db->fetchFirstColumn("SELECT u.username FROM season_champion s JOIN \"user\" u ON u.id = s.user_id WHERE u.username = 'temoin-compte'"));
    }
}
