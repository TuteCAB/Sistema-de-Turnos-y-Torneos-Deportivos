<?php

namespace Tests\Unit;

use App\Domain\Tournaments\FixtureMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FixtureMathTest extends TestCase
{
    public static function sizes(): array
    {
        return [[2], [3], [4], [5], [6], [7], [8], [11]];
    }

    #[DataProvider('sizes')]
    public function test_round_robin_every_pair_plays_exactly_once_and_once_per_round(int $n): void
    {
        $ids = range(1, $n);
        $rounds = FixtureMath::roundRobin($ids);

        $this->assertCount($n % 2 === 0 ? $n - 1 : $n, $rounds);

        $pairs = [];
        foreach ($rounds as $round) {
            $seen = [];
            foreach ($round as [$a, $b]) {
                foreach ([$a, $b] as $id) {
                    if ($id !== null) {
                        $this->assertNotContains($id, $seen, 'Nadie juega dos veces en la misma fecha');
                        $seen[] = $id;
                    }
                }
                if ($a !== null && $b !== null) {
                    $key = min($a, $b).'-'.max($a, $b);
                    $this->assertArrayNotHasKey($key, $pairs, "Cruce repetido {$key}");
                    $pairs[$key] = true;
                }
            }
            $this->assertCount($n, $seen, 'Todos aparecen en cada fecha (jugando o libres)');
        }

        $this->assertCount($n * ($n - 1) / 2, $pairs);
    }

    public function test_odd_number_gives_each_participant_exactly_one_rest(): void
    {
        $rests = [];
        foreach (FixtureMath::roundRobin([1, 2, 3, 4, 5]) as $round) {
            foreach ($round as [$a, $b]) {
                if ($a === null || $b === null) {
                    $rests[] = $a ?? $b;
                }
            }
        }
        sort($rests);
        $this->assertSame([1, 2, 3, 4, 5], $rests);
    }

    public function test_standard_seed_order(): void
    {
        $this->assertSame([1, 2], FixtureMath::seedOrder(2));
        $this->assertSame([1, 4, 2, 3], FixtureMath::seedOrder(4));
        $this->assertSame([1, 8, 4, 5, 2, 7, 3, 6], FixtureMath::seedOrder(8));
    }

    public function test_knockout_byes_go_to_top_seeds(): void
    {
        // 6 participantes → cuadro de 8, dos BYE para los cabezas de serie 1 y 2.
        $pairs = FixtureMath::knockoutFirstRound([10, 20, 30, 40, 50, 60]);

        $this->assertCount(4, $pairs);
        $this->assertSame([[10, null], [40, 50], [20, null], [30, 60]], $pairs);
        $this->assertSame(8, FixtureMath::bracketSize(5));
        $this->assertSame(16, FixtureMath::bracketSize(9));
    }

    public function test_snake_distribution_balances_seeds(): void
    {
        $this->assertSame([[1, 4, 5, 8], [2, 3, 6, 7]], FixtureMath::snakeGroups(range(1, 8), 2));
        $this->assertSame([[1, 6, 7], [2, 5, 8], [3, 4]], FixtureMath::snakeGroups(range(1, 8), 3));
    }

    public function test_round_names(): void
    {
        $this->assertSame('Final', FixtureMath::knockoutRoundName(1));
        $this->assertSame('Semifinal', FixtureMath::knockoutRoundName(2));
        $this->assertSame('Cuartos de final', FixtureMath::knockoutRoundName(4));
        $this->assertSame('Octavos de final', FixtureMath::knockoutRoundName(8));
    }
}
