<?php

namespace App\Domain\Scoring;

use Illuminate\Validation\ValidationException;

/**
 * Disciplinas por sets.
 *  - Por games (pádel, tenis): sets a 6 games con diferencia de 2, 7-5, o 7-6 con tie-break.
 *    Set decisivo configurable: 'super_tiebreak' (a 10 puntos, diferencia de 2) o 'tiebreak' (set normal).
 *  - Por puntos (vóley): sets a 25 (decisivo a 15), diferencia de 2.
 */
final class SetsScoring implements ScoringRule
{
    /** @param  array<string, mixed>  $config */
    public function __construct(private array $config) {}

    public function inputType(): string
    {
        return 'sets';
    }

    public function maxSets(): int
    {
        return (int) ($this->config['best_of'] ?? 3);
    }

    private function setsToWin(): int
    {
        return intdiv($this->maxSets(), 2) + 1;
    }

    private function byPoints(): bool
    {
        return isset($this->config['points_per_set']);
    }

    public function evaluate(array $input, bool $drawAllowed): ScoreResult
    {
        $sets = array_values(array_filter($input['sets'] ?? [], fn ($s) => is_array($s) && (($s[0] ?? '') !== '' || ($s[1] ?? '') !== '')));
        $fail = fn (string $m) => throw ValidationException::withMessages(['score' => $m]);

        if (count($sets) === 0) {
            $fail('Cargá al menos un set.');
        }
        if (count($sets) > $this->maxSets()) {
            $fail("Se juega al mejor de {$this->maxSets()} sets.");
        }

        $won = ['home' => 0, 'away' => 0];
        $games = ['home' => 0, 'away' => 0];
        $clean = [];

        foreach ($sets as $i => $set) {
            if ($won['home'] === $this->setsToWin() || $won['away'] === $this->setsToWin()) {
                $fail('Hay sets cargados después de que el partido ya estaba definido.');
            }

            [$h, $a] = [$set[0] ?? null, $set[1] ?? null];
            if (! is_numeric($h) || ! is_numeric($a) || (int) $h != $h || (int) $a != $a || $h < 0 || $a < 0) {
                $fail('Set '.($i + 1).': ingresá números enteros.');
            }
            [$h, $a] = [(int) $h, (int) $a];

            $decisive = $won['home'] === $this->setsToWin() - 1 && $won['away'] === $this->setsToWin() - 1;
            $error = $this->setError($h, $a, $decisive);
            if ($error) {
                $fail('Set '.($i + 1)." ({$h}-{$a}): {$error}");
            }

            $winner = $h > $a ? 'home' : 'away';
            $won[$winner]++;
            $superTiebreak = $decisive && ! $this->byPoints() && ($this->config['final_set'] ?? null) === 'super_tiebreak';
            if ($superTiebreak) {
                $games[$winner]++; // el súper tie-break cuenta como un game
            } else {
                $games['home'] += $h;
                $games['away'] += $a;
            }
            $clean[] = [$h, $a];
        }

        if ($won['home'] < $this->setsToWin() && $won['away'] < $this->setsToWin()) {
            $fail('El partido no está terminado: falta definir un ganador.');
        }

        $winner = $won['home'] > $won['away'] ? 'home' : 'away';

        return new ScoreResult(
            winner: $winner,
            score: ['sets' => $clean],
            summary: implode(' ', array_map(fn ($s) => "{$s[0]}-{$s[1]}", $clean)),
            homeSets: $won['home'], awaySets: $won['away'],
            homeGames: $this->byPoints() ? 0 : $games['home'], awayGames: $this->byPoints() ? 0 : $games['away'],
            homePoints: $this->byPoints() ? $games['home'] : 0, awayPoints: $this->byPoints() ? $games['away'] : 0,
        );
    }

    private function setError(int $h, int $a, bool $decisive): ?string
    {
        [$w, $l] = [max($h, $a), min($h, $a)];
        if ($w === $l) {
            return 'un set no puede terminar empatado.';
        }

        if ($this->byPoints()) {
            $target = $decisive ? (int) ($this->config['final_set_points'] ?? 15) : (int) $this->config['points_per_set'];

            return match (true) {
                $w < $target => "el set se gana llegando a {$target} puntos.",
                $w - $l < 2 => 'se necesita una diferencia de 2 puntos.',
                $w > $target && $w - $l !== 2 => 'si se pasó del tanteo, la diferencia tiene que ser exactamente 2.',
                default => null,
            };
        }

        if ($decisive && ($this->config['final_set'] ?? null) === 'super_tiebreak') {
            $target = (int) ($this->config['super_tiebreak_to'] ?? 10);

            return match (true) {
                $w < $target => "el súper tie-break se gana llegando a {$target}.",
                $w - $l < 2 => 'se necesita una diferencia de 2 puntos.',
                $w > $target && $w - $l !== 2 => 'si se pasó de '.$target.', la diferencia tiene que ser exactamente 2.',
                default => null,
            };
        }

        $g = (int) ($this->config['games_per_set'] ?? 6);
        $valid = ($w === $g && $l <= $g - 2) || ($w === $g + 1 && in_array($l, [$g - 1, $g], true));

        return $valid ? null : "resultado de set inválido (válidos: {$g}-0 a {$g}-".($g - 2).', '.($g + 1).'-'.($g - 1).' o '.($g + 1)."-{$g}).";
    }

    public function walkover(string $winner): ScoreResult
    {
        $n = $this->setsToWin();
        $per = $this->byPoints() ? (int) $this->config['points_per_set'] : (int) ($this->config['games_per_set'] ?? 6);
        $sets = array_fill(0, $n, $winner === 'home' ? [$per, 0] : [0, $per]);
        $home = $winner === 'home';

        return new ScoreResult(
            winner: $winner, score: ['sets' => $sets, 'walkover' => true], summary: 'W.O.',
            homeSets: $home ? $n : 0, awaySets: $home ? 0 : $n,
            homeGames: $this->byPoints() ? 0 : ($home ? $n * $per : 0), awayGames: $this->byPoints() ? 0 : ($home ? 0 : $n * $per),
            homePoints: $this->byPoints() ? ($home ? $n * $per : 0) : 0, awayPoints: $this->byPoints() ? ($home ? 0 : $n * $per) : 0,
        );
    }
}
