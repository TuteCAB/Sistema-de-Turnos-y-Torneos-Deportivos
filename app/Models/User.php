<?php

namespace App\Models;

use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * is_platform_admin y status NO son asignables en masa: solo se cambian
     * explícitamente (comando de alta del admin o panel de plataforma).
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'city',
        'province',
    ];

    /** Valores por defecto también en memoria (no solo en la BD). */
    protected $attributes = [
        'status' => 'active',
        'is_platform_admin' => false,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'status' => UserStatus::class,
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Categorías de aviso por correo que el usuario puede apagar. Los avisos dentro
     * de la app siempre se generan; los correos de cuenta y seguridad no son opcionales.
     */
    public const EMAIL_CATEGORIES = [
        'reservations' => 'Mis reservas (confirmación, aprobación, cancelación)',
        'reminders' => 'Recordatorio el día antes del turno',
        'tournaments' => 'Torneos (invitaciones, fixture, horarios y resultados)',
        'club' => 'Gestión de mi club (nuevas reservas, estado del club)',
    ];

    public function wantsEmail(string $category): bool
    {
        return (bool) (($this->notification_preferences ?? [])[$category] ?? true);
    }

    /** Nombre completo; también lo usan las notificaciones de Laravel. */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)));
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->is_platform_admin === true;
    }

    public function clubMemberships(): HasMany
    {
        return $this->hasMany(ClubMember::class);
    }

    public function clubs(): BelongsToMany
    {
        return $this->belongsToMany(Club::class, 'club_members')
            ->wherePivot('status', 'active')
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps();
    }

    public function sportProfiles(): HasMany
    {
        return $this->hasMany(UserSportProfile::class);
    }

    public function favoriteSports(): BelongsToMany
    {
        return $this->belongsToMany(Sport::class, 'user_sport_profiles')
            ->withPivot(['is_favorite', 'attributes'])
            ->wherePivot('is_favorite', true)
            ->withTimestamps();
    }
}
