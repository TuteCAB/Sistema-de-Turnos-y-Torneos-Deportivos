<?php

namespace App\Notifications;

use App\Enums\RegistrationStatus;
use App\Models\TournamentRegistration;

/** A los integrantes: la inscripción se confirmó, se rechazó o se cayó. */
class RegistrationUpdated extends SportNotification
{
    public function __construct(public TournamentRegistration $registration)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'tournaments';
    }

    public function title(): string
    {
        $name = $this->registration->tournament->name;

        return match ($this->registration->status) {
            RegistrationStatus::Confirmed => "Inscripción confirmada · {$name}",
            RegistrationStatus::Rejected => "Inscripción rechazada · {$name}",
            default => "Inscripción cancelada · {$name}",
        };
    }

    public function body(): string
    {
        $r = $this->registration->loadMissing('category');
        $note = $r->notes ? " ({$r->notes})" : '';

        return match ($r->status) {
            RegistrationStatus::Confirmed => "{$r->displayName()} quedó inscripto en {$r->category->name}. El fixture se publica cuando cierre la inscripción.",
            RegistrationStatus::Rejected => "El organizador rechazó la inscripción de {$r->displayName()} en {$r->category->name}{$note}.",
            default => "La inscripción de {$r->displayName()} en {$r->category->name} se canceló{$note}.",
        };
    }

    public function url(): string
    {
        return route('tournaments.mine');
    }
}
