<?php

namespace App\Enums;

enum FacilityType: string
{
    case Indoor = 'indoor';
    case Covered = 'covered';
    case Outdoor = 'outdoor';

    public function label(): string
    {
        return match ($this) {
            self::Indoor => 'Cerrada (indoor)',
            self::Covered => 'Techada',
            self::Outdoor => 'Al aire libre',
        };
    }
}
