<?php

namespace App\Domain\Tournaments;

use App\Models\Standing;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use App\Models\TournamentStage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula las tablas de posiciones de una fase de grupos / todos contra todos
 * a partir de los resultados VIGENTES. La tabla `standings` es derivada: se borra
 * y se vuelve a escribir completa, así una corrección de resultado nunca la deja inconsistente.
 */
class StandingsCalculator
{
    public function recalculate(TournamentStage $stage): void
    {
        if ($stage->isKnockout()) {
            return;
        }

        $tournament = $stage->category->tournament;
        $points = [
            'win' => (int) $tournament->setting('points_win'),
            'draw' => (int) $tournament->setting('points_draw'),
            'loss' => (int) $tournament->setting('points_loss'),
        ];
        $criteria = $tournament->setting('tiebreakers');

        DB::transaction(function () use ($stage, $points, $criteria) {
            Standing::where('stage_id', $stage->id)->delete();

            foreach ($stage->groups()->with('registrations.team')->get() as $group) {
                $rows = $this->rowsFor($group, $points);
                $ordered = $this->order($rows, $criteria, $group);

                foreach (array_values($ordered) as $i => $row) {
                    Standing::create(['stage_id' => $stage->id, 'group_id' => $group->id, 'position' => $i + 1] + $row);
                }
            }
        });
    }

    /** @return array<int, array<string, int>> indexado por registration_id */
    private function rowsFor(TournamentGroup $group, array $points): array
    {
        $rows = [];
        foreach ($group->registrations as $registration) {
            $rows[$registration->id] = [
                'registration_id' => $registration->id, 'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'points' => 0,
                'sets_for' => 0, 'sets_against' => 0, 'games_for' => 0, 'games_against' => 0, 'score_for' => 0, 'score_against' => 0,
            ];
        }

        $matches = TournamentMatch::where('group_id', $group->id)->whereIn('status', ['played', 'walkover'])->with('currentResult')->get();

        foreach ($matches as $match) {
            $result = $match->currentResult;
            if (! $result || ! isset($rows[$match->home_registration_id], $rows[$match->away_registration_id])) {
                continue;
            }

            foreach (['home' => 'away', 'away' => 'home'] as $side => $other) {
                $id = $match->{"{$side}_registration_id"};
                $row = &$rows[$id];
                $row['played']++;
                $row['sets_for'] += $result->{"{$side}_sets"};
                $row['sets_against'] += $result->{"{$other}_sets"};
                $row['games_for'] += $result->{"{$side}_games"};
                $row['games_against'] += $result->{"{$other}_games"};
                $row['score_for'] += $result->{"{$side}_points"};
                $row['score_against'] += $result->{"{$other}_points"};

                if ($result->winner_registration_id === null) {
                    $row['drawn']++;
                    $row['points'] += $points['draw'];
                } elseif ($result->winner_registration_id === $id) {
                    $row['won']++;
                    $row['points'] += $points['win'];
                } else {
                    $row['lost']++;
                    $row['points'] += $points['loss'];
                }
                unset($row);
            }
        }

        return $rows;
    }

    /**
     * Ordena aplicando los criterios en orden: agrupa por el primer criterio y, dentro
     * de cada empate, aplica el siguiente. "head_to_head" solo resuelve empates de dos.
     * Si todo sigue empatado, se ordena por nombre (criterio estable y transparente).
     *
     * @param  array<int, array<string, int>>  $rows
     * @param  array<int, string>  $criteria
     * @return array<int, array<string, int>>
     */
    private function order(array $rows, array $criteria, TournamentGroup $group): array
    {
        if (count($rows) <= 1) {
            return array_values($rows);
        }

        if ($criteria === []) {
            $names = $group->registrations->mapWithKeys(fn ($r) => [$r->id => mb_strtolower($r->displayName())]);
            usort($rows, fn ($a, $b) => strcmp($names[$a['registration_id']] ?? '', $names[$b['registration_id']] ?? ''));

            return $rows;
        }

        $criterion = array_shift($criteria);

        if ($criterion === 'head_to_head') {
            if (count($rows) === 2) {
                [$a, $b] = array_values($rows);
                $winner = $this->directWinner($group, $a['registration_id'], $b['registration_id']);
                if ($winner === $a['registration_id']) {
                    return [$a, $b];
                }
                if ($winner === $b['registration_id']) {
                    return [$b, $a];
                }
            }

            return $this->order($rows, $criteria, $group);
        }

        $value = fn (array $r) => match ($criterion) {
            'points' => $r['points'],
            'wins' => $r['won'],
            'set_diff' => $r['sets_for'] - $r['sets_against'],
            'game_diff' => $r['games_for'] - $r['games_against'],
            'score_diff' => $r['score_for'] - $r['score_against'],
            'sets_for' => $r['sets_for'],
            'score_for' => $r['score_for'],
            default => 0,
        };

        $buckets = collect($rows)->groupBy($value)->sortKeysDesc();

        return $buckets->flatMap(fn (Collection $bucket) => $this->order($bucket->all(), $criteria, $group))->values()->all();
    }

    private function directWinner(TournamentGroup $group, int $a, int $b): ?int
    {
        $wins = TournamentMatch::where('group_id', $group->id)
            ->whereIn('status', ['played', 'walkover'])
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('home_registration_id', $a)->where('away_registration_id', $b))
                ->orWhere(fn ($q) => $q->where('home_registration_id', $b)->where('away_registration_id', $a)))
            ->pluck('winner_registration_id')
            ->countBy();

        $winsA = $wins[$a] ?? 0;
        $winsB = $wins[$b] ?? 0;

        return $winsA === $winsB ? null : ($winsA > $winsB ? $a : $b);
    }
}
