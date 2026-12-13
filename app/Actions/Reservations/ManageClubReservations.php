<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Club;
use App\Models\Facility;
use App\Models\FacilityBlock;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationApproved;
use App\Notifications\ReservationBooked;
use App\Support\Audit;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Operaciones del club sobre reservas: manuales, aprobación, ausencias y bloqueos de horario. */
class ManageClubReservations
{
    public function __construct(private ReservationLedger $ledger) {}

    /**
     * Reserva cargada por el club (por teléfono o en el mostrador). Queda confirmada.
     *
     * @param  array<string, mixed>  $input  facility_id, sport_id, starts_at (Y-m-d H:i), customer_email | customer_name + customer_phone, notes
     */
    public function createManual(User $actor, Club $club, array $input): Reservation
    {
        Gate::forUser($actor)->authorize('manageReservations', $club);

        $data = Validator::make($input, [
            'facility_id' => ['required', 'integer', Rule::exists('facilities', 'id')->where('club_id', $club->id)->whereNull('deleted_at')],
            'sport_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'customer_email' => ['nullable', 'email'],
            'customer_name' => ['required_without:customer_email', 'nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_name.required_without' => 'Indicá el nombre del cliente o el email de su cuenta.',
        ], [
            'facility_id' => 'instalación', 'sport_id' => 'disciplina', 'starts_at' => 'horario',
            'customer_email' => 'email del cliente', 'customer_name' => 'nombre del cliente', 'customer_phone' => 'teléfono',
        ])->validate();

        $customer = null;
        if (! empty($data['customer_email'])) {
            $customer = User::where('email', mb_strtolower(trim($data['customer_email'])))->first();
            if (! $customer) {
                throw ValidationException::withMessages(['customer_email' => 'No hay una cuenta con ese email. Cargá nombre y teléfono.']);
            }
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['starts_at']);

        return $this->ledger->withLockedFacility((int) $data['facility_id'], function (Facility $facility) use ($actor, $data, $customer, $start) {
            if (! $facility->sports()->whereKey($data['sport_id'])->exists()) {
                throw ValidationException::withMessages(['sport_id' => 'Esa disciplina no se juega en esta instalación.']);
            }

            $reservation = $this->ledger->create($facility, $start, [
                'sport_id' => (int) $data['sport_id'],
                'user_id' => $customer?->id,
                'customer_name' => $customer ? null : trim($data['customer_name']),
                'customer_phone' => $data['customer_phone'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => ReservationStatus::Confirmed,
                'source' => 'admin',
                'submitted_at' => now(),
                'confirmed_at' => now(),
                'created_by' => $actor->id,
            ], byClub: true);

            Audit::record('reservation.created_manual', $reservation, null, ['code' => $reservation->code], $reservation->club_id);
            Notify::send($customer, new ReservationBooked($reservation), except: $actor);

            return $reservation;
        });
    }

    /** Aprobación de una reserva que espera al club (clubes sin confirmación automática). */
    public function approve(User $actor, Reservation $reservation): void
    {
        Gate::forUser($actor)->authorize('manageReservations', $reservation->club);

        $this->ledger->withLockedFacility($reservation->facility_id, function () use ($reservation) {
            $reservation->refresh();
            if (! $reservation->isAwaitingClub()) {
                throw ValidationException::withMessages(['reservation' => 'La reserva no está esperando aprobación.']);
            }

            $reservation->forceFill(['status' => ReservationStatus::Confirmed, 'confirmed_at' => now()])->save();
            Audit::record('reservation.approved', $reservation, ['status' => 'pending'], ['status' => 'confirmed'], $reservation->club_id);
            Notify::send($reservation->user, new ReservationApproved($reservation));
        });
    }

    public function markNoShow(User $actor, Reservation $reservation): void
    {
        Gate::forUser($actor)->authorize('manageReservations', $reservation->club);

        if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::Completed], true) || $reservation->starts_at->isFuture()) {
            throw ValidationException::withMessages(['reservation' => 'Solo se puede marcar ausencia en un turno confirmado que ya empezó.']);
        }

        $reservation->forceFill(['status' => ReservationStatus::NoShow])->save();
        Audit::record('reservation.no_show', $reservation, null, null, $reservation->club_id);
    }

    /** @param  array<string, mixed>  $input  facility_id (null = todo el club), starts_at, ends_at (Y-m-d H:i), reason */
    public function block(User $actor, Club $club, array $input): FacilityBlock
    {
        Gate::forUser($actor)->authorize('manageReservations', $club);

        $data = Validator::make($input, [
            'facility_id' => ['nullable', 'integer', Rule::exists('facilities', 'id')->where('club_id', $club->id)->whereNull('deleted_at')],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'ends_at' => ['required', 'date_format:Y-m-d H:i', 'after:starts_at'],
            'reason' => ['required', 'string', 'min:3', 'max:190'],
        ], [], ['facility_id' => 'instalación', 'starts_at' => 'inicio', 'ends_at' => 'fin', 'reason' => 'motivo'])->validate();

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['starts_at']);
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['ends_at']);

        if ($end->isPast()) {
            throw ValidationException::withMessages(['ends_at' => 'El bloqueo tiene que terminar en el futuro.']);
        }

        // Se bloquean (FOR UPDATE) las canchas afectadas para no competir con reservas en curso.
        return DB::transaction(function () use ($actor, $club, $data, $start, $end) {
            $facilityIds = Facility::withoutGlobalScopes()->where('club_id', $club->id)
                ->when($data['facility_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->orderBy('id')->lockForUpdate()->pluck('id');

            $this->ledger->releaseExpiredHolds();

            $conflicts = Reservation::withoutGlobalScopes()->whereIn('facility_id', $facilityIds)
                ->occupying()->where('starts_at', '<', $end)->where('ends_at', '>', $start)->count();

            if ($conflicts > 0) {
                throw ValidationException::withMessages(['starts_at' => "Hay {$conflicts} ".($conflicts === 1 ? 'reserva activa' : 'reservas activas').' en ese horario. Cancelalas antes de bloquear.']);
            }

            $block = new FacilityBlock(['facility_id' => $data['facility_id'] ?? null, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $data['reason']]);
            $block->club_id = $club->id;
            $block->created_by = $actor->id;
            $block->save();

            Audit::record('facility.blocked', $block, null, $block->only(['facility_id', 'starts_at', 'ends_at', 'reason']), $club->id);

            return $block;
        });
    }

    public function unblock(User $actor, Club $club, FacilityBlock $block): void
    {
        Gate::forUser($actor)->authorize('manageReservations', $club);

        if ($block->club_id !== $club->id) {
            throw new LogicException('El bloqueo no pertenece a este club.');
        }

        $block->delete();
        Audit::record('facility.unblocked', $block, $block->only(['facility_id', 'starts_at', 'ends_at']), null, $club->id);
    }

    /** Marca como finalizadas las reservas confirmadas cuyo turno ya terminó. */
    public static function completePast(): int
    {
        return Reservation::withoutGlobalScopes()
            ->where('status', ReservationStatus::Confirmed)
            ->where('ends_at', '<=', now())
            ->update(['status' => ReservationStatus::Completed->value]);
    }
}
