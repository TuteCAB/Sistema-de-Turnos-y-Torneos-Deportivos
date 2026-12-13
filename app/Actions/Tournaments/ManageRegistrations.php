<?php

namespace App\Actions\Tournaments;

use App\Enums\ParticipantType;
use App\Enums\RegistrationStatus;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TournamentCategory;
use App\Models\TournamentRegistration;
use App\Models\User;
use App\Notifications\RegistrationUpdated;
use App\Notifications\TournamentInvitation;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Inscripción de jugadores, parejas y equipos.
 *  - El que inscribe es capitán; los compañeros (ya registrados) reciben una invitación.
 *  - La inscripción queda "esperando compañeros" hasta que todos aceptan; si alguien rechaza, se cae.
 *  - Validaciones: inscripción abierta y en fecha, cupo (con la categoría bloqueada), tamaño del
 *    equipo, compañeros válidos y sin repetir, y un jugador una sola vez por categoría
 *    (servicio + índice único registration_players(category, user)).
 */
class ManageRegistrations
{
    /** @param  array<int, string>  $partnerEmails */
    public function register(User $captain, TournamentCategory $category, array $partnerEmails = [], ?string $teamName = null): TournamentRegistration
    {
        $tournament = $category->tournament;
        $fail = fn (string $key, string $m) => throw ValidationException::withMessages([$key => $m]);

        if (! $captain->hasVerifiedEmail() || ! $captain->isActive()) {
            throw new AuthorizationException('Necesitás una cuenta activa y verificada para inscribirte.');
        }
        if (! $tournament->registrationIsOpen()) {
            $fail('registration', 'La inscripción de este torneo no está abierta.');
        }

        $size = $tournament->team_size;
        $emails = collect($partnerEmails)->map(fn ($e) => mb_strtolower(trim((string) $e)))->filter()->values();

        if ($emails->count() !== $size - 1) {
            $fail('partners', $size === 2 ? 'Indicá el email de tu compañero/a.' : 'Indicá el email de los '.($size - 1).' integrantes restantes.');
        }
        if ($emails->duplicates()->isNotEmpty() || $emails->contains(mb_strtolower($captain->email))) {
            $fail('partners', 'Los integrantes no se pueden repetir.');
        }

        $partners = User::whereIn('email', $emails)->get();
        foreach ($emails as $i => $email) {
            $partner = $partners->firstWhere('email', $email);
            if (! $partner) {
                $fail("partners.{$i}", "No hay ninguna cuenta con el email {$email}. Tu compañero/a tiene que registrarse primero.");
            }
            if (! $partner->isActive() || ! $partner->hasVerifiedEmail()) {
                $fail("partners.{$i}", "La cuenta {$email} no está activa o no verificó su email.");
            }
        }

        if ($tournament->participant_type === ParticipantType::Team && mb_strlen(trim((string) $teamName)) < 2) {
            $fail('team_name', 'Poné un nombre para el equipo.');
        }

        $players = $partners->prepend($captain);

        return DB::transaction(function () use ($captain, $category, $tournament, $players, $teamName, $fail) {
            // Bloquea la categoría: las inscripciones simultáneas se atienden de a una (cupo exacto).
            $locked = TournamentCategory::whereKey($category->id)->lockForUpdate()->first();

            if ($locked->usedSpots() >= $locked->max_participants) {
                $fail('registration', 'No quedan cupos en esta categoría.');
            }

            $already = DB::table('registration_players')->where('tournament_category_id', $category->id)
                ->whereIn('user_id', $players->pluck('id'))->pluck('user_id');
            if ($already->isNotEmpty()) {
                $names = $players->whereIn('id', $already)->map->name->join(', ');
                $fail('partners', "{$names} ya está inscripto/a en esta categoría.");
            }

            $team = Team::create([
                'sport_id' => $tournament->sport_id,
                'captain_user_id' => $captain->id,
                'name' => $this->teamName($tournament->participant_type, $players, $teamName),
            ]);

            foreach ($players as $player) {
                $isCaptain = $player->is($captain);
                $team->members()->create([
                    'user_id' => $player->id,
                    'role' => $isCaptain ? 'captain' : 'player',
                    'status' => $isCaptain ? 'accepted' : 'pending',
                    'responded_at' => $isCaptain ? now() : null,
                ]);
            }

            $registration = new TournamentRegistration;
            $registration->forceFill([
                'tournament_id' => $tournament->id,
                'tournament_category_id' => $category->id,
                'team_id' => $team->id,
                'registered_by' => $captain->id,
                'status' => $players->count() === 1 ? RegistrationStatus::Confirmed : RegistrationStatus::Incomplete,
            ])->save();

            try {
                foreach ($players as $player) {
                    $registration->players()->create(['tournament_category_id' => $category->id, 'user_id' => $player->id]);
                }
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    $fail('partners', 'Uno de los integrantes ya está inscripto en esta categoría.');
                }
                throw $e;
            }

            Audit::record('tournament.registered', $registration, null, ['category' => $category->name, 'team' => $team->name], $tournament->club_id);

            Notify::send($players->reject(fn (User $u) => $u->is($captain)), new TournamentInvitation($registration, $captain));
            if ($registration->status === RegistrationStatus::Confirmed) {
                Notify::send($captain, new RegistrationUpdated($registration));
            }

            return $registration;
        });
    }

    /** Respuesta del compañero invitado. */
    public function respond(User $user, TeamMember $invitation, bool $accept): void
    {
        if ($invitation->user_id !== $user->id) {
            throw new AuthorizationException('Esta invitación no es tuya.');
        }
        if ($invitation->status !== 'pending') {
            throw ValidationException::withMessages(['invitation' => 'Ya respondiste esta invitación.']);
        }

        $registration = TournamentRegistration::where('team_id', $invitation->team_id)->firstOrFail();
        if ($registration->status !== RegistrationStatus::Incomplete) {
            throw ValidationException::withMessages(['invitation' => 'La inscripción ya no está activa.']);
        }
        if ($accept && $registration->tournament->registration_deadline->isPast()) {
            throw ValidationException::withMessages(['invitation' => 'Ya cerró la inscripción del torneo.']);
        }

        DB::transaction(function () use ($invitation, $registration, $accept) {
            $invitation->forceFill(['status' => $accept ? 'accepted' : 'declined', 'responded_at' => now()])->save();

            if (! $accept) {
                $this->drop($registration, RegistrationStatus::Cancelled, 'Un integrante rechazó la invitación.');
                Notify::send($registration->members(), new RegistrationUpdated($registration));

                return;
            }

            if (! $invitation->team->members()->where('status', '!=', 'accepted')->exists()) {
                $registration->forceFill(['status' => RegistrationStatus::Confirmed])->save();
                Notify::send($registration->members(), new RegistrationUpdated($registration));
            }
        });
    }

    /** El capitán se baja (solo mientras la inscripción esté abierta). */
    public function cancel(User $user, TournamentRegistration $registration): void
    {
        if ($registration->team->captain_user_id !== $user->id) {
            throw new AuthorizationException('Solo quien inscribió puede cancelar la inscripción.');
        }
        if (! in_array($registration->status->value, RegistrationStatus::ACTIVE, true)) {
            throw ValidationException::withMessages(['registration' => 'La inscripción ya no está activa.']);
        }
        if (! $registration->tournament->registrationIsOpen() || $registration->category->fixture_status !== 'none') {
            throw ValidationException::withMessages(['registration' => 'La inscripción ya cerró: comunicate con el organizador.']);
        }

        DB::transaction(function () use ($user, $registration) {
            $this->drop($registration, RegistrationStatus::Cancelled, 'Cancelada por el participante.');
            Notify::send($registration->members(), new RegistrationUpdated($registration), except: $user);
        });
    }

    /** El organizador rechaza una inscripción (antes de generar el fixture). */
    public function reject(User $actor, TournamentRegistration $registration, string $reason): void
    {
        Gate::forUser($actor)->authorize('manageTournaments', $registration->tournament->club);
        if ($registration->category->fixture_status !== 'none') {
            throw ValidationException::withMessages(['registration' => 'Con el fixture generado no se pueden rechazar inscripciones. Borralo primero.']);
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw ValidationException::withMessages(['reason' => 'Indicá el motivo.']);
        }

        DB::transaction(fn () => $this->drop($registration, RegistrationStatus::Rejected, trim($reason)));
        Audit::record('tournament.registration_rejected', $registration, null, ['reason' => $reason], $registration->tournament->club_id);
        Notify::send($registration->members(), new RegistrationUpdated($registration), except: $actor);
    }

    public function setSeed(User $actor, TournamentRegistration $registration, ?int $seed): void
    {
        Gate::forUser($actor)->authorize('manageTournaments', $registration->tournament->club);
        if ($seed !== null && ($seed < 1 || $seed > 128)) {
            throw ValidationException::withMessages(['seed' => 'La cabeza de serie va de 1 a 128.']);
        }
        if ($registration->category->fixture_status === 'published') {
            throw new LogicException('El fixture ya está publicado.');
        }

        $registration->forceFill(['seed' => $seed])->save();
    }

    private function drop(TournamentRegistration $registration, RegistrationStatus $status, string $note): void
    {
        $registration->players()->delete(); // libera a los jugadores para otra inscripción
        $registration->forceFill(['status' => $status, 'notes' => mb_substr($note, 0, 300)])->save();
    }

    private function teamName(ParticipantType $type, $players, ?string $teamName): string
    {
        return match ($type) {
            ParticipantType::Individual => $players->first()->name,
            ParticipantType::Pair => $players->map(fn (User $u) => $u->last_name)->join(' / '),
            ParticipantType::Team => mb_substr(trim((string) $teamName), 0, 120),
        };
    }
}
