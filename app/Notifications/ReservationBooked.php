<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\DescribesReservation;

/** Al jugador: su reserva quedó confirmada o enviada al club para aprobar. */
class ReservationBooked extends SportNotification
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
        return $this->reservation->isAwaitingClub()
            ? 'Reserva enviada: el club tiene que aprobarla'
            : 'Reserva confirmada · '.$this->reservation->club->name;
    }

    public function body(): string
    {
        $r = $this->reservation;

        return $r->isAwaitingClub()
            ? "Recibimos tu pedido para {$r->facility->name} el {$this->slotLabel($r)}. Te avisamos cuando el club lo apruebe."
            : "Tu turno en {$r->facility->name} el {$this->slotLabel($r)} está confirmado.";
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
