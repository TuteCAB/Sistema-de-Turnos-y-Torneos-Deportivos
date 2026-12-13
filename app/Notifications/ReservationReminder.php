<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Notifications\Concerns\DescribesReservation;

/** Al jugador: recordatorio el día antes del turno. */
class ReservationReminder extends SportNotification
{
    use DescribesReservation;

    public function __construct(public Reservation $reservation)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'reminders';
    }

    public function title(): string
    {
        return 'Recordatorio: mañana jugás a las '.$this->reservation->starts_at->format('H:i');
    }

    public function body(): string
    {
        return "Tenés turno en {$this->reservation->club->name}, {$this->reservation->facility->name}, el {$this->slotLabel($this->reservation)}.";
    }

    public function details(): array
    {
        $policy = $this->reservation->club->cancellationPolicy();

        return [
            ...$this->reservationLines($this->reservation),
            $policy['allow_user_cancel']
                ? "Si no podés ir, cancelá desde \"Mis reservas\" (hasta {$policy['free_until_hours_before']} h antes) o avisale al club."
                : 'Si no podés ir, avisale al club.',
        ];
    }

    public function url(): string
    {
        return route('reservations.mine');
    }
}
