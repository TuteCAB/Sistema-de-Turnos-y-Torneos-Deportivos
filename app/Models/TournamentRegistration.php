<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentRegistration extends Model
{
    protected $fillable = ['notes', 'seed'];

    protected function casts(): array
    {
        return ['status' => RegistrationStatus::class];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TournamentCategory::class, 'tournament_category_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(RegistrationPlayer::class, 'registration_id');
    }

    /** Integrantes que aceptaron (destinatarios de avisos del torneo). @return \Illuminate\Support\Collection<int, User> */
    public function members()
    {
        return User::whereIn('id', TeamMember::where('team_id', $this->team_id)->where('status', 'accepted')->select('user_id'))->get();
    }

    /** Nombre para mostrar: el del equipo o los apellidos de la pareja. */
    public function displayName(): string
    {
        return $this->team?->name ?? 'A definir';
    }
}
