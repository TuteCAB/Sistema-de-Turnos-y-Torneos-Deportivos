<?php

namespace App\Notifications\Concerns;

use App\Models\Reservation;

trait DescribesReservation
{
    /** @return array<int, string> */
    protected function reservationLines(Reservation $r): array
    {
        $r->loadMissing(['club', 'facility', 'sport']);

        return [
            "Club: {$r->club->name} ({$r->club->address}, {$r->club->city})",
            'Día: '.$r->starts_at->translatedFormat('l j \d\e F'),
            'Horario: '.$r->starts_at->format('H:i').' a '.$r->ends_at->format('H:i')." · {$r->facility->name} · {$r->sport->name}",
            "Código de reserva: {$r->code}",
            'Precio informativo: $ '.number_format((float) $r->price, 0, ',', '.').' (se abona en el club)',
        ];
    }

    protected function slotLabel(Reservation $r): string
    {
        return $r->starts_at->translatedFormat('D j/m').' '.$r->starts_at->format('H:i');
    }
}
