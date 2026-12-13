<?php

namespace App\Actions\Reservations;

use App\Domain\Booking\AvailabilityService;
use App\Enums\ReservationStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Facility;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Núcleo compartido de escritura de reservas. Implementa las tres capas
 * anti-duplicado:
 *   1. validación en el servidor (AvailabilityService::assertBookable);
 *   2. transacción con la fila de la instalación bloqueada (SELECT ... FOR UPDATE),
 *      que serializa los pedidos simultáneos sobre la misma cancha;
 *   3. clave primaria (facility_id, slot_start) en reservation_slots.
 */
class ReservationLedger
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * Ejecuta $callback dentro de una transacción con la instalación bloqueada,
     * después de liberar los bloqueos temporales vencidos de esa instalación.
     *
     * @template T
     *
     * @param  callable(Facility): T  $callback
     * @return T
     */
    public function withLockedFacility(int $facilityId, callable $callback): mixed
    {
        return DB::transaction(function () use ($facilityId, $callback) {
            $facility = Facility::withoutGlobalScopes()->whereKey($facilityId)->lockForUpdate()->firstOrFail();
            $this->releaseExpiredHolds($facility->id);

            return $callback($facility);
        }, attempts: 3);
    }

    /**
     * Crea la reserva y ocupa sus slots. Debe llamarse dentro de withLockedFacility().
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(Facility $facility, CarbonImmutable $start, array $attributes, bool $byClub = false): Reservation
    {
        $checked = $this->availability->assertBookable($facility, $start, $byClub);

        $reservation = new Reservation;
        $reservation->forceFill($attributes + [
            'code' => $this->newCode(),
            'club_id' => $facility->club_id,
            'facility_id' => $facility->id,
            'starts_at' => $start,
            'ends_at' => $checked['end'],
            'price' => $checked['price'],
            'currency' => $facility->currency,
        ])->save();

        $this->occupy($reservation, $facility->slot_granularity_minutes);

        return $reservation;
    }

    /** Inserta los slots; si otra reserva ya tomó alguno, la BD lo rechaza (capa 3). */
    public function occupy(Reservation $reservation, int $step): void
    {
        $rows = [];
        for ($t = CarbonImmutable::instance($reservation->starts_at); $t < $reservation->ends_at; $t = $t->addMinutes($step)) {
            $rows[] = ['facility_id' => $reservation->facility_id, 'slot_start' => $t, 'reservation_id' => $reservation->id];
        }

        try {
            DB::table('reservation_slots')->insert($rows);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) { // clave duplicada
                throw SlotUnavailableException::make();
            }

            throw $e;
        }
    }

    public function release(Reservation $reservation): void
    {
        DB::table('reservation_slots')->where('reservation_id', $reservation->id)->delete();
    }

    /** Cancela los bloqueos temporales vencidos (de una instalación o de todas). Devuelve cuántos liberó. */
    public function releaseExpiredHolds(?int $facilityId = null): int
    {
        $expired = Reservation::withoutGlobalScopes()
            ->where('status', ReservationStatus::Pending)
            ->whereNull('submitted_at')
            ->where('hold_expires_at', '<=', now())
            ->when($facilityId, fn ($q) => $q->where('facility_id', $facilityId))
            ->pluck('id');

        if ($expired->isEmpty()) {
            return 0;
        }

        DB::table('reservation_slots')->whereIn('reservation_id', $expired)->delete();
        Reservation::withoutGlobalScopes()->whereIn('id', $expired)->update([
            'status' => ReservationStatus::Cancelled->value,
            'cancelled_at' => now(),
            'cancellation_reason' => 'Venció el tiempo para confirmar.',
            'hold_expires_at' => null,
        ]);

        return $expired->count();
    }

    private function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O ni 1/I

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Reservation::withoutGlobalScopes()->where('code', $code)->exists());

        return $code;
    }
}
