<?php

namespace App\Actions\Tournaments;

use App\Actions\Reservations\ReservationLedger;
use App\Enums\ReservationStatus;
use App\Models\Facility;
use App\Models\Reservation;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Integración torneos ↔ reservas: asignar cancha y horario a un partido crea una
 * reserva interna (source = tournament), así la cancha queda ocupada en el sistema
 * de turnos con las mismas garantías anti-duplicado que cualquier reserva.
 */
class MatchCourtBooking
{
    public function __construct(private ReservationLedger $ledger) {}

    public function book(User $actor, TournamentMatch $match, Facility $facility, CarbonImmutable $start): Reservation
    {
        $tournament = $match->tournament;

        if ($facility->club_id !== $tournament->club_id) {
            throw ValidationException::withMessages(['facility_id' => 'La cancha no pertenece al club organizador.']);
        }
        if (! $facility->sports()->whereKey($tournament->sport_id)->exists()) {
            throw ValidationException::withMessages(['facility_id' => 'En esa cancha no se juega la disciplina del torneo.']);
        }

        return $this->ledger->withLockedFacility($facility->id, function (Facility $locked) use ($actor, $match, $tournament, $start) {
            $label = "Torneo {$tournament->name}: ".($match->home?->displayName() ?? 'A definir').' vs '.($match->away?->displayName() ?? 'A definir');

            try {
                $reservation = $this->ledger->create($locked, $start, [
                    'sport_id' => $tournament->sport_id,
                    'customer_name' => mb_substr($label, 0, 120),
                    'status' => ReservationStatus::Confirmed,
                    'source' => 'tournament',
                    'submitted_at' => now(),
                    'confirmed_at' => now(),
                    'created_by' => $actor->id,
                    'notes' => "Partido #{$match->id}",
                ], byClub: true);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['scheduled_at' => $e->validator->errors()->first()]);
            }

            Audit::record('reservation.created_tournament', $reservation, null, ['match_id' => $match->id], $tournament->club_id);

            return $reservation;
        });
    }

    public function release(User $actor, TournamentMatch $match, string $reason): void
    {
        $reservation = $match->reservation_id ? Reservation::withoutGlobalScopes()->find($match->reservation_id) : null;

        if ($reservation && $reservation->status->isActive()) {
            $this->ledger->withLockedFacility($reservation->facility_id, function () use ($actor, $reservation, $reason) {
                $this->ledger->release($reservation);
                $reservation->forceFill([
                    'status' => ReservationStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancellation_reason' => mb_substr($reason, 0, 190),
                ])->save();
            });
        }

        $match->forceFill(['reservation_id' => null])->save();
    }
}
