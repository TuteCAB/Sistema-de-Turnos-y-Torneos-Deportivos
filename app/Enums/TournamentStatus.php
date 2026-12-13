<?php

namespace App\Enums;

enum TournamentStatus: string
{
    case Draft = 'draft';
    case Upcoming = 'upcoming';
    case RegistrationOpen = 'registration_open';
    case RegistrationClosed = 'registration_closed';
    case InProgress = 'in_progress';
    case Finished = 'finished';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Upcoming => 'Próximamente',
            self::RegistrationOpen => 'Inscripciones abiertas',
            self::RegistrationClosed => 'Inscripciones cerradas',
            self::InProgress => 'En curso',
            self::Finished => 'Finalizado',
            self::Cancelled => 'Cancelado',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-100 text-slate-600',
            self::Upcoming => 'bg-navy-50 text-navy-700',
            self::RegistrationOpen => 'bg-emerald-50 text-emerald-700',
            self::RegistrationClosed => 'bg-amber-50 text-amber-800',
            self::InProgress => 'bg-volt-50 text-volt-700',
            self::Finished => 'bg-slate-800 text-white',
            self::Cancelled => 'bg-red-50 text-red-700',
        };
    }

    public function isPublic(): bool
    {
        return $this !== self::Draft;
    }

    /** Transiciones permitidas (máquina de estados). @return array<int, self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Upcoming, self::RegistrationOpen, self::Cancelled],
            self::Upcoming => [self::RegistrationOpen, self::Cancelled],
            self::RegistrationOpen => [self::RegistrationClosed, self::Cancelled],
            self::RegistrationClosed => [self::RegistrationOpen, self::InProgress, self::Cancelled],
            self::InProgress => [self::Finished, self::Cancelled],
            self::Finished, self::Cancelled => [],
        };
    }
}
