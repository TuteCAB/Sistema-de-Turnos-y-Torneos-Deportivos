<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Models\Concerns\BelongsToClub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reserva de una instalación. club_id está duplicado a propósito (aislamiento e
 * índices); la FK compuesta (facility_id, club_id) garantiza su consistencia.
 */
class Reservation extends Model
{
    use BelongsToClub;

    protected $fillable = ['notes'];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'price' => 'decimal:2',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** Reservas que ocupan la cancha ahora: confirmadas o pendientes con bloqueo vigente / esperando al club. */
    public function scopeOccupying(Builder $query): Builder
    {
        return $query->whereIn('status', ReservationStatus::ACTIVE)
            ->where(fn ($q) => $q->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now()));
    }

    public function isHold(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->submitted_at === null;
    }

    public function isAwaitingClub(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->submitted_at !== null;
    }

    public function holdIsValid(): bool
    {
        return $this->isHold() && $this->hold_expires_at?->isFuture();
    }

    public function customerName(): string
    {
        return $this->user?->name ?? $this->customer_name ?? 'Sin nombre';
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class)->withTrashed();
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
