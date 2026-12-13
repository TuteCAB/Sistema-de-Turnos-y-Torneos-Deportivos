<?php

/*
 * Proceso hijo de la prueba de concurrencia (ConcurrentBookingTest).
 * Uso: php tests/Concurrency/book.php <userId> <facilityId> <sportId> "<Y-m-d H:i>" <inicioUnix>
 * Espera hasta <inicioUnix> (barrera) para que todos los procesos disparen a la vez,
 * intenta tomar el turno e imprime OK <id> | CONFLICT | ERROR <detalle>.
 */

use App\Actions\Reservations\BookReservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $userId, $facilityId, $sportId, $start, $barrier] = $argv;

while (microtime(true) < (float) $barrier) {
    usleep(500);
}

try {
    $reservation = app(BookReservation::class)->hold(
        User::findOrFail((int) $userId),
        (int) $facilityId,
        (int) $sportId,
        CarbonImmutable::createFromFormat('Y-m-d H:i', $start),
    );
    echo 'OK '.$reservation->id;
} catch (ValidationException $e) {
    echo 'CONFLICT';
} catch (Throwable $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage();
}
