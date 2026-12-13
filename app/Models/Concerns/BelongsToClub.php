<?php

namespace App\Models\Concerns;

use App\Models\Club;
use App\Support\Tenancy\CurrentClub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Aislamiento multi-club a nivel de modelo:
 *  - con un club en contexto, toda consulta se filtra por club_id;
 *  - al crear, se completa club_id con el club del contexto;
 *  - nunca se permite guardar un registro de otro club mientras hay contexto.
 */
trait BelongsToClub
{
    public static function bootBelongsToClub(): void
    {
        static::addGlobalScope('club', function (Builder $builder) {
            $current = app(CurrentClub::class);

            if ($current->has()) {
                $builder->where($builder->qualifyColumn('club_id'), $current->id());
            }
        });

        // "saving" corre antes que "creating": acá se completa y se verifica club_id.
        static::saving(function ($model) {
            $current = app(CurrentClub::class);

            if (! $current->has()) {
                return;
            }

            $model->club_id ??= $current->id();

            if ((int) $model->club_id !== $current->id()) {
                throw new LogicException('No se puede guardar un registro de otro club.');
            }
        });
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
