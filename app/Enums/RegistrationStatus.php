<?php

namespace App\Enums;

enum RegistrationStatus: string
{
    case Incomplete = 'incomplete'; // faltan compañeros por aceptar
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Estados que ocupan cupo. */
    public const ACTIVE = ['incomplete', 'confirmed'];

    public function label(): string
    {
        return match ($this) {
            self::Incomplete => 'Esperando compañeros',
            self::Confirmed => 'Confirmada',
            self::Rejected => 'Rechazada',
            self::Cancelled => 'Cancelada',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Incomplete => 'bg-amber-50 text-amber-800',
            self::Confirmed => 'bg-emerald-50 text-emerald-700',
            self::Rejected, self::Cancelled => 'bg-red-50 text-red-700',
        };
    }
}
