<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentCategory extends Model
{
    protected $fillable = ['name', 'max_participants', 'requirements', 'sort_order'];

    protected function casts(): array
    {
        return ['fixture_published_at' => 'datetime'];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    public function confirmedRegistrations(): HasMany
    {
        return $this->registrations()->where('status', RegistrationStatus::Confirmed);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(TournamentStage::class)->orderBy('sequence');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class);
    }

    public function usedSpots(): int
    {
        return $this->registrations()->whereIn('status', RegistrationStatus::ACTIVE)->count();
    }

    public function fixtureIsPublished(): bool
    {
        return $this->fixture_status === 'published';
    }
}
