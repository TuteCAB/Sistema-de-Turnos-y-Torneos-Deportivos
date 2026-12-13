<?php

namespace App\Notifications;

use App\Models\TournamentRegistration;
use App\Models\User;

/** Al compañero/a invitado a una pareja o equipo. */
class TournamentInvitation extends SportNotification
{
    public function __construct(public TournamentRegistration $registration, public User $captain)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'tournaments';
    }

    public function title(): string
    {
        return "{$this->captain->name} te invitó a jugar un torneo";
    }

    public function body(): string
    {
        $r = $this->registration->loadMissing(['tournament.club', 'category']);

        return "Torneo {$r->tournament->name} ({$r->category->name}) en {$r->tournament->club->name}. "
            .'Aceptá o rechazá la invitación antes del '.$r->tournament->registration_deadline->format('d/m H:i').' h.';
    }

    public function url(): string
    {
        return route('tournaments.mine');
    }

    public function actionText(): string
    {
        return 'Responder la invitación';
    }
}
