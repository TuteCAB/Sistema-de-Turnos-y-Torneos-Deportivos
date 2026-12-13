<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\DescribesReservation;

/** Al equipo del club: entró una reserva online (y, si corresponde, hay que aprobarla). */
class NewClubReservation extends SportNotification
{
    use DescribesReservation;

    public function __construct(public Reservation $reservation)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'club';
    }

    public function title(): string
    {
        return $this->reservation->isAwaitingClub() ? 'Reserva para aprobar' : 'Nueva reserva online';
    }

    public function body(): string
    {
        $r = $this->reservation;

        return "{$r->customerName()} reservó {$r->facility->name} para el {$this->slotLabel($r)}."
            .($r->isAwaitingClub() ? ' Está esperando tu aprobación.' : '');
    }

    public function details(): array
    {
        return $this->reservationLines($this->reservation);
    }

    public function url(): string
    {
        return route('club.reservations', ['club' => $this->reservation->club, 'fecha' => $this->reservation->starts_at->toDateString()]);
    }

    public function actionText(): string
    {
        return 'Ver la agenda del club';
    }
}
