<?php

namespace App\Models;

use App\Enums\ParticipantType;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Concerns\BelongsToClub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tournament extends Model
{
    use BelongsToClub, SoftDeletes;

    public const TIEBREAKERS = [
        'points' => 'Puntos',
        'head_to_head' => 'Resultado entre sí (empate de dos)',
        'set_diff' => 'Diferencia de sets',
        'game_diff' => 'Diferencia de games',
        'score_diff' => 'Diferencia de goles / puntos',
        'sets_for' => 'Sets a favor',
        'score_for' => 'Goles / puntos a favor',
        'wins' => 'Partidos ganados',
    ];

    public const DEFAULT_SETTINGS = [
        'points_win' => 3,
        'points_draw' => 1,
        'points_loss' => 0,
        'tiebreakers' => ['points', 'head_to_head', 'set_diff', 'game_diff', 'score_diff', 'wins'],
        'groups_count' => 2,
        'qualifiers_per_group' => 2,
    ];

    protected $fillable = [
        'name', 'description', 'rules', 'location', 'starts_on', 'ends_on', 'registration_deadline',
        'registration_fee', 'participant_type', 'team_size', 'format', 'settings',
    ];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => TournamentStatus::class,
            'format' => TournamentFormat::class,
            'participant_type' => ParticipantType::class,
            'settings' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'registration_deadline' => 'datetime',
            'registration_fee' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('status', '!=', TournamentStatus::Draft)
            ->whereHas('club', fn ($c) => $c->where('status', 'active'));
    }

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::DEFAULT_SETTINGS[$key] ?? null;
    }

    public function registrationIsOpen(): bool
    {
        return $this->status === TournamentStatus::RegistrationOpen && $this->registration_deadline->isFuture();
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(TournamentCategory::class)->orderBy('sort_order')->orderBy('id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class);
    }
}
