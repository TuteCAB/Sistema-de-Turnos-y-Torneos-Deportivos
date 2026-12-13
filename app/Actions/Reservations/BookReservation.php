<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Facility;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\NewClubReservation;
use App\Notifications\ReservationBooked;
use App\Support\Audit;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Reserva de un jugador en dos pasos:
 *  1. hold(): toma el horario como "pendiente" durante N minutos (configurable por club);
 *  2. confirm(): el usuario confirma; queda confirmada o, si el club aprueba a mano, pendiente del club.
 */
class BookReservation
{
    public const MAX_FUTURE_PER_USER_PER_CLUB = 6;

    public function __construct(private ReservationLedger $ledger) {}

    /** @throws ValidationException */
    public function hold(User $user, int $facilityId, int $sportId, CarbonImmutable $start): Reservation
    {
        if (! $user->hasVerifiedEmail() || ! $user->isActive()) {
            throw new AuthorizationException('Necesitás una cuenta activa y verificada para reservar.');
        }

        return $this->ledger->withLockedFacility($facilityId, function (Facility $facility) use ($user, $sportId, $start) {
            if (! $facility->sports()->whereKey($sportId)->exists()) {
                throw ValidationException::withMessages(['slot' => 'Esa disciplina no se juega en esta instalación.']);
            }

            // Un usuario tiene un solo bloqueo temporal a la vez: el anterior se libera.
            Reservation::withoutGlobalScopes()->where('user_id', $user->id)
                ->where('status', ReservationStatus::Pending)->whereNull('submitted_at')
                ->get()->each(fn (Reservation $r) => $this->cancelHold($r));

            $future = Reservation::withoutGlobalScopes()->where('user_id', $user->id)
                ->where('club_id', $facility->club_id)
                ->whereIn('status', ReservationStatus::ACTIVE)
                ->where('starts_at', '>', now())->count();

            if ($future >= self::MAX_FUTURE_PER_USER_PER_CLUB) {
                throw ValidationException::withMessages(['slot' => 'Ya tenés '.self::MAX_FUTURE_PER_USER_PER_CLUB.' reservas activas en este club.']);
            }

            $holdMinutes = (int) $facility->club->bookingSettings()['hold_minutes'];

            return $this->ledger->create($facility, $start, [
                'sport_id' => $sportId,
                'user_id' => $user->id,
                'status' => ReservationStatus::Pending,
                'source' => 'web',
                'hold_expires_at' => now()->addMinutes($holdMinutes),
                'created_by' => $user->id,
            ]);
        });
    }

    /** @throws ValidationException */
    public function confirm(User $user, Reservation $reservation, ?string $notes = null): Reservation
    {
        if ($reservation->user_id !== $user->id) {
            throw new AuthorizationException('Esta reserva no es tuya.');
        }

        return $this->ledger->withLockedFacility($reservation->facility_id, function (Facility $facility) use ($reservation, $notes) {
            $reservation->refresh();

            if (! $reservation->isHold() || ! $reservation->hold_expires_at?->isFuture()) {
                throw ValidationException::withMessages(['slot' => 'Se venció el tiempo para confirmar. Elegí el horario de nuevo.']);
            }

            $autoConfirm = (bool) $facility->club->bookingSettings()['auto_confirm'];

            $reservation->forceFill([
                'notes' => $notes ? mb_substr(trim($notes), 0, 500) : null,
                'hold_expires_at' => null,
                'submitted_at' => now(),
                'status' => $autoConfirm ? ReservationStatus::Confirmed : ReservationStatus::Pending,
                'confirmed_at' => $autoConfirm ? now() : null,
            ])->save();

            Audit::record('reservation.created', $reservation, null, ['status' => $reservation->status->value], $reservation->club_id);

            Notify::send($reservation->user, new ReservationBooked($reservation));
            Notify::send($facility->club->usersWithPermission('reservations.manage'), new NewClubReservation($reservation), except: $reservation->user);

            return $reservation;
        });
    }

    /** El usuario abandona el paso de confirmación: libera el horario enseguida. */
    public function abandon(User $user, Reservation $reservation): void
    {
        if ($reservation->user_id === $user->id && $reservation->isHold()) {
            $this->ledger->withLockedFacility($reservation->facility_id, fn () => $this->cancelHold($reservation->refresh()));
        }
    }

    private function cancelHold(Reservation $reservation): void
    {
        if (! $reservation->isHold()) {
            return;
        }

        $this->ledger->release($reservation);
        $reservation->forceFill([
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => 'No se confirmó.',
            'hold_expires_at' => null,
        ])->save();
    }
}
