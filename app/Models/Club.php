<?php

namespace App\Models;

use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\PermissionRegistrar;

class Club extends Model
{
    use HasFactory, SoftDeletes;

    /** Valores por defecto de configuración de reservas y cancelación. */
    public const DEFAULT_BOOKING_SETTINGS = [
        'hold_minutes' => 10,
        'max_advance_days' => 14,
        'min_notice_minutes' => 60,
        'auto_confirm' => true,
    ];

    public const DEFAULT_CANCELLATION_POLICY = [
        'allow_user_cancel' => true,
        'free_until_hours_before' => 24,
        'notes' => null,
    ];

    /** status, approved_* y created_by se asignan explícitamente, nunca en masa. */
    protected $fillable = [
        'name', 'description', 'email', 'phone', 'address', 'city', 'province',
        'latitude', 'longitude', 'booking_settings', 'cancellation_policy',
    ];

    protected $attributes = [
        'status' => 'pending',
        'timezone' => 'America/Argentina/Buenos_Aires',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClubStatus::class,
            'booking_settings' => 'array',
            'cancellation_policy' => 'array',
            'approved_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ClubStatus::Active);
    }

    public function isActive(): bool
    {
        return $this->status === ClubStatus::Active;
    }

    public function bookingSettings(): array
    {
        return array_merge(self::DEFAULT_BOOKING_SETTINGS, $this->booking_settings ?? []);
    }

    public function cancellationPolicy(): array
    {
        return array_merge(self::DEFAULT_CANCELLATION_POLICY, $this->cancellation_policy ?? []);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ClubMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'club_members')->withPivot(['status', 'joined_at'])->withTimestamps();
    }

    public function sports(): BelongsToMany
    {
        return $this->belongsToMany(Sport::class, 'club_sports');
    }

    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class);
    }

    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class);
    }

    /** Miembros activos con un permiso dado (destinatarios de avisos de gestión). @return \Illuminate\Support\Collection<int, User> */
    public function usersWithPermission(string $permission)
    {
        return $this->members()->where('status', 'active')->with('user')->get()
            ->pluck('user')->filter()
            ->filter(fn (User $u) => $this->userCan($u, $permission))
            ->values();
    }

    public function hasActiveMember(User $user): bool
    {
        return $this->members()->where('user_id', $user->id)->where('status', 'active')->exists();
    }

    /** Rol del usuario en ESTE club (un rol por miembro). */
    public function roleOf(User $user): ?ClubRole
    {
        $name = $this->withTeam(fn () => $user->unsetRelation('roles')->getRoleNames()->first());

        return $name ? ClubRole::tryFrom($name) : null;
    }

    /** Verifica un permiso del usuario dentro de este club, sin depender del contexto global. */
    public function userCan(User $user, string $permission): bool
    {
        if (! $this->hasActiveMember($user)) {
            return false;
        }

        return $this->withTeam(function () use ($user, $permission) {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $user->hasPermissionTo($permission);
        });
    }

    /**
     * Ejecuta el callback con el "team" de spatie fijado en este club y luego restaura el anterior.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withTeam(callable $callback): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($this->id);

        try {
            return $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
