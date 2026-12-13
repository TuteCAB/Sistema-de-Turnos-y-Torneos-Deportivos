<?php

namespace Tests\Unit;

use App\Domain\Scoring\SetsScoring;
use App\Domain\Scoring\SingleScoreScoring;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScoringTest extends TestCase
{
    private function padel(): SetsScoring
    {
        return new SetsScoring(['best_of' => 3, 'games_per_set' => 6, 'tiebreak_at' => 6, 'final_set' => 'super_tiebreak', 'super_tiebreak_to' => 10]);
    }

    private function voley(): SetsScoring
    {
        return new SetsScoring(['best_of' => 5, 'points_per_set' => 25, 'final_set_points' => 15, 'win_by' => 2]);
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Se esperaba un marcador inválido');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function sets(array $sets): array
    {
        return ['sets' => $sets];
    }

    public function test_padel_valid_scores_and_stats(): void
    {
        $r = $this->padel()->evaluate($this->sets([[6, 4], [3, 6], [10, 8]]), false);

        $this->assertSame('home', $r->winner);
        $this->assertSame([2, 1], [$r->homeSets, $r->awaySets]);
        $this->assertSame([10, 10], [$r->homeGames, $r->awayGames]); // 6+3+1 (súper tie-break = 1 game) y 4+6
        $this->assertSame('6-4 3-6 10-8', $r->summary);

        $this->assertSame('away', $this->padel()->evaluate($this->sets([[6, 7], [5, 7]]), false)->winner);
        $this->assertSame('home', $this->padel()->evaluate($this->sets([[7, 6], [6, 3]]), false)->winner);
        $this->assertSame('home', $this->padel()->evaluate($this->sets([[6, 0], [4, 6], [12, 10]]), false)->winner);
    }

    public function test_padel_invalid_scores(): void
    {
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 5], [6, 2]]), false));       // 6-5 no existe
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[8, 6], [6, 2]]), false));       // 8-6 no existe
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 4], [6, 4], [6, 4]]), false)); // set de más
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 4]]), false));                // sin terminar
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 4], [3, 6], [10, 9]]), false)); // súper TB sin diferencia
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 4], [3, 6], [13, 10]]), false)); // pasado de 10 con dif. 3
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([[6, 4], [3, 6], [6, 4]]), false));  // el 3.º es súper TB
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([['a', 4], [6, 2]]), false));
        $this->invalid(fn () => $this->padel()->evaluate($this->sets([]), false));
    }

    public function test_voley_sets_by_points(): void
    {
        $r = $this->voley()->evaluate($this->sets([[25, 20], [23, 25], [26, 24], [25, 10]]), false);
        $this->assertSame('home', $r->winner);
        $this->assertSame([3, 1], [$r->homeSets, $r->awaySets]);
        $this->assertSame(99, $r->homePoints);

        $this->assertSame('away', $this->voley()->evaluate($this->sets([[25, 20], [20, 25], [25, 20], [20, 25], [13, 15]]), false)->winner);
        $this->invalid(fn () => $this->voley()->evaluate($this->sets([[25, 24], [25, 20], [25, 20]]), false)); // sin diferencia de 2
        $this->invalid(fn () => $this->voley()->evaluate($this->sets([[27, 24], [25, 20], [25, 20]]), false)); // pasado con dif. 3
        $this->invalid(fn () => $this->voley()->evaluate($this->sets([[25, 20], [20, 25], [25, 20], [20, 25], [25, 20]]), false)); // decisivo a 15
    }

    public function test_goals_draws_and_penalties(): void
    {
        $futbol = new SingleScoreScoring(['allow_draw' => true], 'goals');

        $draw = $futbol->evaluate(['home' => 1, 'away' => 1], drawAllowed: true);
        $this->assertNull($draw->winner);

        $this->invalid(fn () => $futbol->evaluate(['home' => 1, 'away' => 1], drawAllowed: false));
        $pen = $futbol->evaluate(['home' => 2, 'away' => 2, 'penalties_winner' => 'away'], drawAllowed: false);
        $this->assertSame('away', $pen->winner);
        $this->assertSame('2-2 (definido por penales)', $pen->summary);

        $this->invalid(fn () => $futbol->evaluate(['home' => -1, 'away' => 0], true));
        $this->invalid(fn () => $futbol->evaluate(['home' => 'x', 'away' => 0], true));
    }

    public function test_basketball_never_draws(): void
    {
        $basquet = new SingleScoreScoring(['allow_draw' => false], 'points');

        $this->assertSame('home', $basquet->evaluate(['home' => 80, 'away' => 75], true)->winner);
        $this->invalid(fn () => $basquet->evaluate(['home' => 70, 'away' => 70], true));
    }

    public function test_walkovers(): void
    {
        $wo = $this->padel()->walkover('away');
        $this->assertSame('away', $wo->winner);
        $this->assertSame([0, 2, 0, 12], [$wo->homeSets, $wo->awaySets, $wo->homeGames, $wo->awayGames]);

        $this->assertSame(20, (new SingleScoreScoring([], 'points'))->walkover('home')->homePoints);
        $this->assertSame(3, (new SingleScoreScoring([], 'goals'))->walkover('away')->awayPoints);
    }
}
