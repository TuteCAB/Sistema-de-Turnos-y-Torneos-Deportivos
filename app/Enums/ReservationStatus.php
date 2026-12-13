<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    /** Estados que ocupan la cancha. */
    public const ACTIVE = ['pending', 'confirmed'];

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Confirmed => 'Confirmada',
            self::Cancelled => 'Cancelada',
            self::Completed => 'Finalizada',
            self::NoShow => 'No se presentó',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-800',
            self::Confirmed => 'bg-emerald-50 text-emerald-700',
            self::Cancelled => 'bg-red-50 text-red-700',
            self::Completed => 'bg-slate-100 text-slate-700',
            self::NoShow => 'bg-slate-100 text-slate-500',
        };
    }

    public function isActive(): bool
    {
        return in_array($this->value, self::ACTIVE, true);
    }
}
