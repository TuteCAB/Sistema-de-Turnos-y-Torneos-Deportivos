<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentStage extends Model
{
    protected $fillable = ['tournament_category_id', 'type', 'sequence', 'name'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(TournamentCategory::class, 'tournament_category_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TournamentGroup::class, 'stage_id')->orderBy('sequence');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class, 'stage_id')->orderBy('round')->orderBy('position');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(Standing::class, 'stage_id')->orderBy('group_id')->orderBy('position');
    }

    public function isKnockout(): bool
    {
        return $this->type === 'knockout';
    }
}
