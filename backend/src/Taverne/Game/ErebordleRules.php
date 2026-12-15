<?php

namespace App\Taverne\Game;

use App\Entity\Characters;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Erebordle (spec 10, § 5 ; plan, § 3.6) : deviner un membre, par son personnage principal.
 * Colonnes Classe, Rang, Arrivée (↑↓ en mois), Recruteur, Métiers (vert : les mêmes, orange : au
 * moins un en commun), Mules (↑↓). Indices : classe, recruteur, première lettre. 15 essais ;
 * en partie du jour, un indice gratuit s'ouvre tous les 4 essais ratés (décision du 14 déc. 2026).
 *
 * Rang : vert si c'est le même ; entre deux rangs d'ancienneté, une flèche vers celui de la
 * réponse ; un rang de fonction (Conseiller, Main du roi…) n'a pas de place dans cet ordre, donc
 * pas de flèche.
 *
 * Un essai est un principal non archivé et complet (spec 10.1, § 1), donné par son id ou son pseudo.
 */
final class ErebordleRules implements GameRules
{
    public const MAX_GUESSES = Norm::MAX_MISSES;
    public const HINT_EVERY = Norm::HINT_EVERY;
    private const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    private const MONTHS_LONG = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @var array<int, array> */
    private array $cache = [];

    public function __construct(private readonly Connection $db, private readonly Eligibility $eligibility)
    {
    }

    public function game(): string
    {
        return V::EREBORDLE;
    }

    public function maxGuesses(string $level): int
    {
        return self::MAX_GUESSES;
    }

    /** Essais ratés après lesquels le n-ième indice s'ouvre (partie du jour) : 4, 8, 12. */
    public function hintUnlockAfter(int $n): int
    {
        return self::HINT_EVERY * $n;
    }

    public function hintCount(): int
    {
        return 3;
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $guess = $this->member($this->resolve($value, $puzzle['answer_ref']));
        $answer = $this->member($puzzle['answer_ref']);

        if ($guess['rankId'] === $answer['rankId']) {
            $rank = [Feedback::GOOD, null];
        } elseif ($guess['rankDays'] !== null && $answer['rankDays'] !== null) {
            $rank = Feedback::compare($guess['rankDays'], $answer['rankDays']);
        } else {
            $rank = [Feedback::BAD, null];
        }
        $arrival = Feedback::compare($guess['month'], $answer['month']);
        $mules = Feedback::compare($guess['mules'], $answer['mules']);

        return new GuessResult($guess['id'] === $answer['id'], [
            'id' => $guess['id'],
            'pseudo' => $guess['pseudo'],
            'class' => $guess['class'],
            'breedId' => $guess['breedId'],
            'sex' => $guess['sex'],
        ], [
            'class' => Feedback::cell($guess['class'], $guess['class'] === $answer['class'] ? Feedback::GOOD : Feedback::BAD),
            'rank' => Feedback::cell($guess['rank'], $rank[0], $rank[1]),
            'arrival' => Feedback::cell(self::monthLabel($guess['month']), $arrival[0], $arrival[1]),
            'recruiter' => Feedback::cell($guess['recruiter'], $guess['recruiterId'] === $answer['recruiterId'] ? Feedback::GOOD : Feedback::BAD),
            'jobs' => Feedback::cell($guess['jobs'], Feedback::sets($guess['jobIds'], $answer['jobIds'])),
            'mules' => Feedback::cell($guess['mules'], $mules[0], $mules[1]),
        ]);
    }

    public function hint(array $puzzle, int $n): array
    {
        $answer = $this->member($puzzle['answer_ref']);

        return match ($n) {
            1 => ['kind' => 'class', 'label' => 'Classe', 'value' => $answer['class'], 'breedId' => $answer['breedId']],
            2 => ['kind' => 'recruiter', 'label' => 'Recruteur', 'value' => $answer['recruiter']],
            default => ['kind' => 'letter', 'label' => 'Première lettre', 'value' => Feedback::firstLetter($answer['pseudo'])],
        };
    }

    public function answer(array $puzzle): array
    {
        $m = $this->member($puzzle['answer_ref']);

        return ['id' => $m['id'], 'name' => $m['pseudo'], 'class' => $m['class'], 'breedId' => $m['breedId'], 'sex' => $m['sex']];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        return null;
    }

    /**
     * L'id du principal essayé : non archivé et dont la fiche est complète (spec 10.1, § 1 ; un
     * membre incomplet répond comme un pseudo inconnu), ou la réponse de l'énigme en cours.
     */
    public function resolve(mixed $value, ?int $answer = null): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $id = $this->db->fetchOne('SELECT id FROM characters WHERE id = ? AND is_archived = false', [(int) $value]);
        } elseif (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 120) {
            $id = $this->db->fetchOne(sprintf('SELECT id FROM characters WHERE is_archived = false AND %s = %s ORDER BY id LIMIT 1', Feedback::foldSql('pseudo'), Feedback::foldSql('CAST(? AS varchar)')), [trim($value)]);
        } else {
            throw TaverneError::invalid('Propose un membre.');
        }
        if ($id === false || ((int) $id !== $answer && !$this->eligibility->accepts(V::EREBORDLE, (int) $id))) {
            throw TaverneError::invalid('Ce membre n\'est pas dans le registre.');
        }

        return (int) $id;
    }

    private function member(int $id): array
    {
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        $c = $this->db->fetchAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, c.sex, c.recruited_at, c.recruiter_id, rc.pseudo AS recruiter,
                   r.id AS rank_id, r.name AS rank, r.required_days,
                   (SELECT count(*) FROM mules m WHERE m.main_character_id = c.id AND m.is_archived = false) AS mules
            FROM characters c
            JOIN ranks r ON r.id = c.rank_id
            LEFT JOIN characters rc ON rc.id = c.recruiter_id
            WHERE c.id = ?
            SQL, [$id]) ?: throw TaverneError::notFound('Membre introuvable.');
        $jobs = $this->db->fetchAllKeyValue(
            'SELECT j.id, j.name FROM character_job cj JOIN dofus_job j ON j.id = cj.job_id WHERE cj.character_id = ? ORDER BY j.name',
            [$id],
        );

        return $this->cache[$id] = [
            'id' => (int) $c['id'],
            'pseudo' => (string) $c['pseudo'],
            'class' => strtolower((string) $c['class']),
            'breedId' => Characters::BREEDS[strtolower((string) $c['class'])] ?? null,
            'sex' => Characters::displaySexOf($c['sex'] !== null ? (int) $c['sex'] : null, (int) $c['id']),
            'rankId' => (int) $c['rank_id'],
            'rank' => (string) $c['rank'],
            'rankDays' => $c['required_days'] !== null ? (int) $c['required_days'] : null,
            'month' => substr((string) $c['recruited_at'], 0, 7),
            'recruiterId' => $c['recruiter_id'] !== null ? (int) $c['recruiter_id'] : null,
            'recruiter' => $c['recruiter'],
            'jobIds' => array_map('intval', array_keys($jobs)),
            'jobs' => array_values($jobs),
            'mules' => (int) $c['mules'],
        ];
    }

    /** « 2025-12 » → « déc. 2025 » (ou « décembre 2025 » avec $long). */
    public static function monthLabel(string $month, bool $long = false): string
    {
        [$y, $m] = explode('-', $month) + [1 => '01'];

        return ($long ? self::MONTHS_LONG : self::MONTHS)[max(0, min(11, (int) $m - 1))] . ' ' . $y;
    }
}
