<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\DescribesReservation;

/**
 * Cancelación de una reserva.
 *  - $toClub = false: al jugador, cuando la cancela el club.
 *  - $toClub = true: al equipo del club, cuando la cancela el jugador.
 */
class ReservationCancelled extends SportNotification
{
    use DescribesReservation;

    public function __construct(public Reservation $reservation, public bool $toClub = false)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return $this->toClub ? 'club' : 'reservations';
    }

    public function title(): string
    {
        return $this->toClub ? 'Un jugador canceló su reserva' : 'Tu reserva fue cancelada por el club';
    }

    public function body(): string
    {
        $r = $this->reservation;
        $reason = $r->cancellation_reason ? " Motivo: {$r->cancellation_reason}" : '';

        return $this->toClub
            ? "{$r->customerName()} canceló {$r->facility->name} del {$this->slotLabel($r)}. El horario quedó libre.{$reason}"
            : "{$r->club->name} canceló tu turno en {$r->facility->name} del {$this->slotLabel($r)}.{$reason}";
    }

    public function details(): array
    {
        return $this->reservationLines($this->reservation);
    }

    public function url(): string
    {
        return $this->toClub
            ? route('club.reservations', ['club' => $this->reservation->club, 'fecha' => $this->reservation->starts_at->toDateString()])
            : route('reservations.mine');
    }
}
