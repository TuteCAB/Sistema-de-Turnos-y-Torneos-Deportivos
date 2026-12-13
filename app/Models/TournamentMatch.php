<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TournamentMatch extends Model
{
    protected $fillable = [
        'tournament_id', 'tournament_category_id', 'stage_id', 'group_id', 'round', 'round_name', 'position',
        'home_registration_id', 'away_registration_id', 'is_bye', 'next_match_id', 'next_match_slot', 'status',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'is_bye' => 'boolean'];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TournamentCategory::class, 'tournament_category_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(TournamentStage::class, 'stage_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TournamentGroup::class, 'group_id');
    }

    public function home(): BelongsTo
    {
        return $this->belongsTo(TournamentRegistration::class, 'home_registration_id');
    }

    public function away(): BelongsTo
    {
        return $this->belongsTo(TournamentRegistration::class, 'away_registration_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(TournamentRegistration::class, 'winner_registration_id');
    }

    public function nextMatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'next_match_id');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class)->withTrashed();
    }

    public function results(): HasMany
    {
        return $this->hasMany(MatchResult::class, 'match_id')->orderBy('version');
    }

    public function currentResult(): HasOne
    {
        return $this->hasOne(MatchResult::class, 'match_id')->where('is_current', true);
    }

    public function isPlayable(): bool
    {
        return ! $this->is_bye && $this->home_registration_id && $this->away_registration_id;
    }

    public function hasResult(): bool
    {
        return in_array($this->status, ['played', 'walkover'], true);
    }
}
