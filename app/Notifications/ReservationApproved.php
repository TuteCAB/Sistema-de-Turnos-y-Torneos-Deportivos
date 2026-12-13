<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\DescribesReservation;

/** Al jugador: el club aprobó su reserva pendiente. */
class ReservationApproved extends SportNotification
{
    use DescribesReservation;

    public function __construct(public Reservation $reservation)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'reservations';
    }

    public function title(): string
    {
        return 'El club confirmó tu reserva';
    }

    public function body(): string
    {
        return "{$this->reservation->club->name} confirmó tu turno del {$this->slotLabel($this->reservation)}.";
    }

    public function details(): array
    {
        return $this->reservationLines($this->reservation);
    }

    public function url(): string
    {
        return route('reservations.mine');
    }
}
