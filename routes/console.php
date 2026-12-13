<?php

use App\Actions\Reservations\ManageClubReservations;
use App\Actions\Reservations\ReservationLedger;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\ReservationReminder;
use App\Support\Notify;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En el hosting se ejecutan con un único cron por minuto:
|   * * * * * php /home1/sportplanning/sportplanning/artisan schedule:run
*/

Artisan::command('reservations:release-expired', function (ReservationLedger $ledger) {
    $count = $ledger->releaseExpiredHolds();
    $this->info("Bloqueos temporales liberados: {$count}");
})->purpose('Libera los horarios tomados temporalmente que no se confirmaron a tiempo');

Artisan::command('reservations:complete-past', function () {
    $count = ManageClubReservations::completePast();
    $this->info("Reservas finalizadas: {$count}");
})->purpose('Marca como finalizadas las reservas confirmadas cuyo turno ya terminó');

Artisan::command('reservations:send-reminders', function () {
    // Turnos confirmados que empiezan entre 20 y 28 horas desde ahora y todavía no tuvieron recordatorio.
    $count = 0;
    Reservation::withoutGlobalScopes()
        ->where('status', ReservationStatus::Confirmed)->whereNotNull('user_id')->whereNull('reminder_sent_at')
        ->whereBetween('starts_at', [now()->addHours(20), now()->addHours(28)])
        ->with(['user', 'club', 'facility', 'sport'])
        ->each(function (Reservation $reservation) use (&$count) {
            // Se marca primero: si el cron se superpone, nunca se manda dos veces.
            $claimed = Reservation::withoutGlobalScopes()->whereKey($reservation->id)->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => now()]);
            if ($claimed) {
                Notify::send($reservation->user, new ReservationReminder($reservation));
                $count++;
            }
        });
    $this->info("Recordatorios enviados: {$count}");
})->purpose('Avisa a los jugadores el día antes de su turno');

Schedule::command('reservations:send-reminders')->hourly()->withoutOverlapping();
Schedule::command('reservations:release-expired')->everyMinute()->withoutOverlapping();
// Correos en cola: el hosting no tiene procesos permanentes, así que se vacía la cola cada minuto.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();
Schedule::command('reservations:complete-past')->everyFifteenMinutes()->withoutOverlapping();
