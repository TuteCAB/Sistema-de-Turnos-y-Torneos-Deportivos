<?php

namespace App\Domain\Scoring;

use Illuminate\Validation\ValidationException;

/**
 * Disciplinas con un marcador único: goles (fútbol, hockey) o puntos (básquet).
 * En eliminación directa no hay empates: con goles se define por penales;
 * con puntos (allow_draw = false) el empate directamente no es válido.
 */
final class SingleScoreScoring implements ScoringRule
{
    /** @param  array<string, mixed>  $config */
    public function __construct(private array $config, private string $unit) {}

    public function inputType(): string
    {
        return 'single';
    }

    public function maxSets(): int
    {
        return 1;
    }

    public function evaluate(array $input, bool $drawAllowed): ScoreResult
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['score' => $m]);
        [$h, $a] = [$input['home'] ?? null, $input['away'] ?? null];
        $max = $this->unit === 'points' ? 300 : 99;

        foreach ([$h, $a] as $v) {
            if (! is_numeric($v) || (int) $v != $v || $v < 0 || $v > $max) {
                $fail("Ingresá un marcador entero entre 0 y {$max}.");
            }
        }
        [$h, $a] = [(int) $h, (int) $a];

        $winner = $h === $a ? null : ($h > $a ? 'home' : 'away');
        $score = ['home' => $h, 'away' => $a];
        $summary = "{$h}-{$a}";

        if ($winner === null) {
            $disciplineAllowsDraw = (bool) ($this->config['allow_draw'] ?? false);

            if ($drawAllowed && $disciplineAllowsDraw) {
                // empate válido
            } elseif ($disciplineAllowsDraw && in_array($input['penalties_winner'] ?? null, ['home', 'away'], true)) {
                $winner = $input['penalties_winner'];
                $score['penalties_winner'] = $winner;
                $summary .= ' (definido por penales)';
            } elseif ($disciplineAllowsDraw) {
                $fail('En esta fase no hay empates: indicá quién ganó por penales.');
            } else {
                $fail('En esta disciplina el partido no puede terminar empatado.');
            }
        }

        return new ScoreResult(winner: $winner, score: $score, summary: $summary, homePoints: $h, awayPoints: $a);
    }

    public function walkover(string $winner): ScoreResult
    {
        $value = $this->unit === 'points' ? 20 : 3; // criterio habitual: 20-0 en básquet, 3-0 en fútbol/hockey
        [$h, $a] = $winner === 'home' ? [$value, 0] : [0, $value];

        return new ScoreResult(winner: $winner, score: ['home' => $h, 'away' => $a, 'walkover' => true], summary: 'W.O.', homePoints: $h, awayPoints: $a);
    }
}
