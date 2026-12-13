<?php

namespace App\Enums;

enum TournamentFormat: string
{
    case Knockout = 'knockout';
    case RoundRobin = 'round_robin';
    case GroupsKnockout = 'groups_knockout';

    public function label(): string
    {
        return match ($this) {
            self::Knockout => 'Eliminación directa',
            self::RoundRobin => 'Todos contra todos',
            self::GroupsKnockout => 'Fase de grupos + eliminación',
        };
    }
}
