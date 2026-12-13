<?php

namespace App\Domain\Scoring;

/** Resultado normalizado de un partido, independiente de la disciplina. */
final class ScoreResult
{
    /**
     * @param  'home'|'away'|null  $winner  null = empate
     * @param  array<string, mixed>  $score  detalle para guardar (sets, goles, penales…)
     */
    public function __construct(
        public readonly ?string $winner,
        public readonly array $score,
        public readonly string $summary,
        public readonly int $homeSets = 0,
        public readonly int $awaySets = 0,
        public readonly int $homeGames = 0,
        public readonly int $awayGames = 0,
        public readonly int $homePoints = 0,
        public readonly int $awayPoints = 0,
    ) {}
}
