<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationCancelled;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CancelReservation
{
    public function __construct(private ReservationLedger $ledger) {}

    /** Motivo por el que el usuario NO puede cancelar, o null si puede. */
    public function userCancellationBlocker(Reservation $reservation): ?string
    {
        $policy = $reservation->club->cancellationPolicy();

        if (! $reservation->status->isActive()) {
            return 'La reserva ya no está activa.';
        }
        if ($reservation->starts_at->isPast()) {
            return 'El turno ya empezó.';
        }
        if (! $policy['allow_user_cancel']) {
            return 'Este club gestiona las cancelaciones directamente. Comunicate con el club.';
        }
        $limit = $reservation->starts_at->copy()->subHours((int) $policy['free_until_hours_before']);
        if (now()->greaterThan($limit)) {
            return "Solo se puede cancelar hasta {$policy['free_until_hours_before']} h antes del turno. Comunicate con el club.";
        }

        return null;
    }

    /** Cancelación por el titular, según la política del club. */
    public function byUser(User $user, Reservation $reservation, ?string $reason = null): void
    {
        if ($reservation->user_id !== $user->id) {
            throw new AuthorizationException('Esta reserva no es tuya.');
        }

        $this->cancel($user, $reservation, $reason ?: 'Cancelada por el usuario.', asClub: false);
    }

    /** Cancelación por el club (empleado o admin): sin restricción de horario. */
    public function byClub(User $actor, Reservation $reservation, string $reason): void
    {
        Gate::forUser($actor)->authorize('manageReservations', $reservation->club);

        if (mb_strlen(trim($reason)) < 3) {
            throw ValidationException::withMessages(['reason' => 'Indicá el motivo de la cancelación.']);
        }

        $this->cancel($actor, $reservation, trim($reason), asClub: true);
    }

    private function cancel(User $actor, Reservation $reservation, string $reason, bool $asClub): void
    {
        $this->ledger->withLockedFacility($reservation->facility_id, function () use ($actor, $reservation, $reason, $asClub) {
            $reservation->refresh();

            if (! $asClub && ($blocker = $this->userCancellationBlocker($reservation))) {
                throw ValidationException::withMessages(['reservation' => $blocker]);
            }
            if (! $reservation->status->isActive()) {
                throw ValidationException::withMessages(['reservation' => 'La reserva ya no está activa.']);
            }

            $old = $reservation->status->value;
            $this->ledger->release($reservation);
            $reservation->forceFill([
                'status' => ReservationStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => mb_substr($reason, 0, 190),
                'hold_expires_at' => null,
            ])->save();

            Audit::record('reservation.cancelled', $reservation, ['status' => $old], ['status' => 'cancelled', 'by_club' => $asClub, 'reason' => $reason], $reservation->club_id);

            if ($asClub) {
                Notify::send($reservation->user, new ReservationCancelled($reservation), except: $actor);
            } else {
                Notify::send($reservation->club->usersWithPermission('reservations.manage'), new ReservationCancelled($reservation, toClub: true), except: $actor);
            }
        });
    }
}
