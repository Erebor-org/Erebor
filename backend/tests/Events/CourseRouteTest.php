<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseStep;
use App\Events\CourseRanking;
use App\Events\CourseRoute;
use App\Events\EventVocabulary as V;
use PHPUnit\Framework\TestCase;

/**
 * Lot 12.2, étape 1b (spec 12.2 § 2 et § 3) : le parcours d'un coureur, avec et sans départs
 * décalés (l'arrivée reste la dernière), et le classement (arrivés au chrono, puis étapes passées,
 * puis heure de la dernière validation), sans base.
 */
class CourseRouteTest extends TestCase
{
    /** @return list<CourseStep> */
    private function steps(int $n): array
    {
        $event = new CommunityEvent(V::ORIENTATION, 'Course', 'course', null, new \DateTimeImmutable());
        $steps = [];
        for ($i = 1; $i <= $n; $i++) {
            $steps[] = new CourseStep($event, $i, 'Perso-' . $i);
        }

        return $steps;
    }

    /** @param list<CourseStep> $steps */
    private function names(array $steps): array
    {
        return array_map(fn (CourseStep $s) => $s->getCharacterName(), $steps);
    }

    public function testWithoutShiftEveryoneRunsTheSameOrder(): void
    {
        $steps = $this->steps(4);
        $route = CourseRoute::of($steps, 0);
        $this->assertSame(['Perso-1', 'Perso-2', 'Perso-3', 'Perso-4'], $this->names($route->steps()));
        $this->assertSame($steps[0], $route->first());
        $this->assertSame($steps[2], $route->after($steps[1]));
        $this->assertNull($route->after($steps[3]));
        $this->assertTrue($route->isLast($steps[3]));
        $this->assertFalse($route->isLast($steps[2]));
        $this->assertSame(2, $route->indexOf($steps[2]));
        $this->assertSame([0, 0, 0], CourseRoute::offsets(3, 4, false));
    }

    public function testShiftedStartsRotateTheMiddleAndKeepTheFinishLast(): void
    {
        $steps = $this->steps(4); // 3 étapes intermédiaires, puis l'arrivée
        $this->assertSame(['Perso-2', 'Perso-3', 'Perso-1', 'Perso-4'], $this->names(CourseRoute::of($steps, 1)->steps()));
        $this->assertSame(['Perso-3', 'Perso-1', 'Perso-2', 'Perso-4'], $this->names(CourseRoute::of($steps, 2)->steps()));
        $this->assertSame(['Perso-1', 'Perso-2', 'Perso-3', 'Perso-4'], $this->names(CourseRoute::of($steps, 3)->steps()), 'modulo le nombre d\'étapes intermédiaires');
        foreach ([0, 1, 2, 5] as $offset) {
            $this->assertTrue(CourseRoute::of($steps, $offset)->isLast($steps[3]));
        }
        // Distribués à tour de rôle : coureur 1 → 0, coureur 2 → 1…, modulo 3.
        $this->assertSame([0, 1, 2, 0, 1], CourseRoute::offsets(5, 4, true));
    }

    public function testShortCoursesNeverRotate(): void
    {
        $this->assertSame(['Perso-1'], $this->names(CourseRoute::of($this->steps(1), 3)->steps()));
        $this->assertSame(['Perso-1', 'Perso-2'], $this->names(CourseRoute::of($this->steps(2), 1)->steps()));
        $this->assertSame([0, 0, 0], CourseRoute::offsets(3, 2, true), 'une seule étape intermédiaire : rien à décaler');
        $this->assertNull(CourseRoute::of([], 0)->first());
    }

    public function testRankingFinishersByChronoThenProgressThenLastValidation(): void
    {
        $start = new \DateTimeImmutable('2026-12-20 17:00:00 UTC');
        $at = fn (string $hms) => new \DateTimeImmutable('2026-12-20 ' . $hms . ' UTC');
        $rows = [
            ['key' => 'lent', 'finishedAt' => $at('18:05:00'), 'validated' => 6, 'lastValidatedAt' => $at('18:05:00')],
            ['key' => 'bloque-tot', 'finishedAt' => null, 'validated' => 3, 'lastValidatedAt' => $at('17:20:00')],
            ['key' => 'rapide', 'finishedAt' => $at('17:36:04'), 'validated' => 6, 'lastValidatedAt' => $at('17:36:04')],
            ['key' => 'bloque-tard', 'finishedAt' => null, 'validated' => 3, 'lastValidatedAt' => $at('17:40:00')],
            ['key' => 'avance', 'finishedAt' => null, 'validated' => 5, 'lastValidatedAt' => $at('17:59:00')],
            ['key' => 'rien', 'finishedAt' => null, 'validated' => 0, 'lastValidatedAt' => null],
        ];
        $ranked = CourseRanking::rank($start, $rows);
        $this->assertSame(['rapide', 'lent', 'avance', 'bloque-tot', 'bloque-tard', 'rien'], array_column($ranked, 'key'));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($ranked, 'place'));
        $this->assertSame(36 * 60 + 4, $ranked[0]['chrono']);
        $this->assertSame(65 * 60, $ranked[1]['chrono']);
        $this->assertNull($ranked[2]['chrono']);
    }

    public function testEqualChronosShareThePlace(): void
    {
        $start = new \DateTimeImmutable('2026-12-20 17:00:00 UTC');
        $end = new \DateTimeImmutable('2026-12-20 17:30:00 UTC');
        $ranked = CourseRanking::rank($start, [
            ['key' => 1, 'finishedAt' => $end, 'validated' => 3, 'lastValidatedAt' => $end],
            ['key' => 2, 'finishedAt' => $end, 'validated' => 3, 'lastValidatedAt' => $end],
            ['key' => 3, 'finishedAt' => null, 'validated' => 2, 'lastValidatedAt' => $end],
        ]);
        $this->assertSame([1, 1, 3], array_column($ranked, 'place'));
        $this->assertSame('30:00', CourseRanking::chronoText(30 * 60));
        $this->assertSame('1:13:08', CourseRanking::chronoText(3600 + 13 * 60 + 8));
    }
}
