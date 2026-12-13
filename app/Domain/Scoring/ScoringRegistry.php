<?php

namespace App\Domain\Scoring;

use App\Models\Sport;
use InvalidArgumentException;

/** Devuelve la regla de puntuación según sports.scoring_type + scoring_config. */
final class ScoringRegistry
{
    public static function for(Sport $sport): ScoringRule
    {
        return match ($sport->scoring_type) {
            'sets' => new SetsScoring($sport->scoring_config ?? []),
            'goals' => new SingleScoreScoring($sport->scoring_config ?? [], 'goals'),
            'points' => new SingleScoreScoring($sport->scoring_config ?? [], 'points'),
            default => throw new InvalidArgumentException("Tipo de puntuación desconocido: {$sport->scoring_type}"),
        };
    }
}
