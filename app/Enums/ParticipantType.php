<?php

namespace App\Enums;

enum ParticipantType: string
{
    case Individual = 'individual';
    case Pair = 'pair';
    case Team = 'team';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Individual',
            self::Pair => 'Parejas',
            self::Team => 'Equipos',
        };
    }
}
