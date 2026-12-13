<?php

namespace App\Domain\Scoring;

use Illuminate\Validation\ValidationException;

/**
 * Regla de puntuación de una disciplina. Cada tipo (sets, goles, puntos) tiene su
 * implementación; una disciplina nueva con el mismo tipo solo necesita configuración.
 */
interface ScoringRule
{
    /** 'sets' (se cargan sets) o 'single' (un marcador local–visitante). */
    public function inputType(): string;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function evaluate(array $input, bool $drawAllowed): ScoreResult;

    /** Resultado por W.O. (no presentación) a favor de $winner. */
    public function walkover(string $winner): ScoreResult;

    /** Cantidad máxima de sets a cargar en el formulario (1 para "single"). */
    public function maxSets(): int;
}
