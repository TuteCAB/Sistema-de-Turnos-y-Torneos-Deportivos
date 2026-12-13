<?php

namespace App\Enums;

enum ClubStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente de aprobación',
            self::Active => 'Activo',
            self::Suspended => 'Suspendido',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-800',
            self::Active => 'bg-emerald-50 text-emerald-700',
            self::Suspended => 'bg-red-50 text-red-700',
        };
    }
}
