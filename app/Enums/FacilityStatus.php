<?php

namespace App\Enums;

enum FacilityStatus: string
{
    case Active = 'active';
    case Maintenance = 'maintenance';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Disponible',
            self::Maintenance => 'En mantenimiento',
            self::Inactive => 'Inactiva',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-emerald-50 text-emerald-700',
            self::Maintenance => 'bg-amber-50 text-amber-800',
            self::Inactive => 'bg-slate-100 text-slate-600',
        };
    }
}
