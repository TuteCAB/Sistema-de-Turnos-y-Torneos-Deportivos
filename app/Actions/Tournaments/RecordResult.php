<?php

namespace App\Actions\Tournaments;

use App\Domain\Scoring\ScoringRegistry;
use App\Domain\Tournaments\StandingsCalculator;
use App\Models\MatchResult;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Notifications\MatchUpdated;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Carga o corrección de un resultado.
 *  - El marcador se valida con la regla de la disciplina (sets, goles o puntos).
 *  - Cada carga es una versión nueva en match_results; corregir exige un motivo.
 *  - En eliminación directa el ganador avanza solo; no se corrige un partido si el
 *    siguiente ya tiene resultado (hay que corregir de atrás hacia adelante).
 *  - Las tablas de posiciones se recalculan desde cero.
 */
class RecordResult
{
    public function __construct(private StandingsCalculator $standings) {}

    /**
     * @param  array<string, mixed>  $input  sets => [[h, a], …] | home, away, penalties_winner | walkover => 'home'|'away'
     */
    public function record(User $actor, TournamentMatch $match, array $input, ?string $reason = null): MatchResult
    {
        $tournament = $match->tournament;
        Gate::forUser($actor)->authorize('manageResults', $tournament->club);

        if (! $match->category->fixtureIsPublished()) {
            throw ValidationException::withMessages(['score' => 'Publicá el fixture antes de cargar resultados.']);
        }
        if (! $match->isPlayable()) {
            throw ValidationException::withMessages(['score' => 'Este partido todavía no tiene a sus dos participantes.']);
        }

        $isCorrection = $match->hasResult();
        if ($isCorrection && mb_strlen(trim((string) $reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Para corregir un resultado indicá el motivo.']);
        }

        $rule = ScoringRegistry::for($tournament->sport);
        $isKnockout = $match->stage->isKnockout();
        $walkover = $input['walkover'] ?? null;

        $result = in_array($walkover, ['home', 'away'], true)
            ? $rule->walkover($walkover)
            : $rule->evaluate($input, drawAllowed: ! $isKnockout);

        $winnerId = match ($result->winner) {
            'home' => $match->home_registration_id,
            'away' => $match->away_registration_id,
            default => null,
        };

        return DB::transaction(function () use ($actor, $match, $result, $winnerId, $walkover, $reason, $isCorrection, $isKnockout, $tournament) {
            $match = TournamentMatch::whereKey($match->id)->lockForUpdate()->first();

            if ($isKnockout && $match->next_match_id) {
                $next = TournamentMatch::whereKey($match->next_match_id)->lockForUpdate()->first();
                if ($next->hasResult() && $next->{$match->next_match_slot.'_registration_id'} !== $winnerId) {
                    throw ValidationException::withMessages(['score' => 'El partido siguiente ya tiene resultado: corregilo primero.']);
                }
            }

            $previous = $match->currentResult;
            MatchResult::where('match_id', $match->id)->update(['is_current' => false]);

            $saved = MatchResult::create([
                'match_id' => $match->id,
                'version' => (int) MatchResult::where('match_id', $match->id)->max('version') + 1,
                'is_current' => true,
                'score' => $result->score,
                'walkover' => $walkover !== null,
                'home_sets' => $result->homeSets, 'away_sets' => $result->awaySets,
                'home_games' => $result->homeGames, 'away_games' => $result->awayGames,
                'home_points' => $result->homePoints, 'away_points' => $result->awayPoints,
                'winner_registration_id' => $winnerId,
                'recorded_by' => $actor->id,
                'reason' => $isCorrection ? trim((string) $reason) : null,
            ]);

            $match->forceFill([
                'status' => $walkover ? 'walkover' : 'played',
                'winner_registration_id' => $winnerId,
            ])->save();

            if ($isKnockout && $match->next_match_id) {
                TournamentMatch::whereKey($match->next_match_id)->update([$match->next_match_slot.'_registration_id' => $winnerId]);
            }

            $this->standings->recalculate($match->stage);

            Audit::record($isCorrection ? 'match.result_corrected' : 'match.result_recorded', $match,
                $previous ? ['score' => $previous->score, 'winner' => $previous->winner_registration_id] : null,
                ['score' => $result->score, 'winner' => $winnerId, 'summary' => $result->summary, 'reason' => $reason],
                $tournament->club_id);

            $match->unsetRelation('currentResult');
            Notify::send(FixtureBuilder::playersOf($match), new MatchUpdated($match, 'result'), except: $actor);

            return $saved;
        });
    }
}
