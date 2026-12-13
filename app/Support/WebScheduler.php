<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reemplazo del cron para hostings que no permiten crear tareas programadas.
 *
 * Se ejecuta al terminar una visita al sitio (después de enviar la respuesta, así
 * la persona no espera) y como máximo una vez por minuto. Cada tarea tiene su
 * propio intervalo; si el sitio no tiene visitas, las tareas esperan a la próxima.
 * Se activa con WEB_SCHEDULER=true en el .env.
 */
class WebScheduler
{
    /** Comando => cada cuántos segundos como máximo. */
    public const TASKS = [
        'reservations:release-expired' => 60,
        'reservations:complete-past' => 900,
        'reservations:send-reminders' => 3600,
    ];

    public static function tick(): void
    {
        try {
            if (! Cache::add('web-scheduler:tick', true, 60)) {
                return;
            }

            foreach (self::TASKS as $command => $every) {
                if (Cache::add('web-scheduler:'.$command, true, $every)) {
                    Artisan::call($command);
                }
            }

            // Con cola "sync" los correos ya salieron en el momento; si hay cola, se vacía.
            if (config('queue.default') !== 'sync') {
                Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 3, '--max-time' => 20]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
