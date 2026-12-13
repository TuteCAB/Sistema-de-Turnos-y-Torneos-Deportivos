<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Participante de un torneo: un jugador (equipo de 1), una pareja o un equipo. */
class Team extends Model
{
    protected $fillable = ['sport_id', 'name', 'captain_user_id'];

    public function members(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captain_user_id');
    }
}
