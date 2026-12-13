<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Versión de un resultado. Corregir = nueva versión; las anteriores se conservan. */
class MatchResult extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['score' => 'array', 'walkover' => 'boolean', 'is_current' => 'boolean'];
    }

    /** Marcador legible: "6-4 3-6 10-8", "2-1", "1-1 (penales)" o "W.O.". */
    public function summary(): string
    {
        if ($this->walkover) {
            return 'W.O.';
        }
        if (isset($this->score['sets'])) {
            return collect($this->score['sets'])->map(fn ($s) => "{$s[0]}-{$s[1]}")->join(' ');
        }

        return ($this->score['home'] ?? 0).'-'.($this->score['away'] ?? 0).(isset($this->score['penalties_winner']) ? ' (penales)' : '');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
