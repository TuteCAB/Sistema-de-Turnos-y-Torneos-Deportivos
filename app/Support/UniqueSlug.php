<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class UniqueSlug
{
    /**
     * Genera un slug que no exista en la consulta dada (incluye registros eliminados
     * lógicamente si el modelo usa SoftDeletes, para no chocar con el índice único).
     */
    /** Slugs que chocarían con rutas fijas (p. ej. /clubes/registrar). */
    public const RESERVED = ['registrar', 'nuevo', 'nueva', 'editar', 'admin'];

    public static function for(Builder $query, string $text, ?int $ignoreId = null, int $max = 100): string
    {
        $base = Str::limit(Str::slug($text) ?: 'item', $max, '');
        $slug = $base;
        $i = 2;

        if (in_array($slug, self::RESERVED, true)) {
            $slug = $base.'-'.$i++;
        }

        $exists = function (string $candidate) use ($query, $ignoreId) {
            $q = (clone $query)->where('slug', $candidate);

            if (method_exists($q->getModel(), 'bootSoftDeletes')) {
                $q->withTrashed();
            }

            return $q->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
        };

        while ($exists($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
