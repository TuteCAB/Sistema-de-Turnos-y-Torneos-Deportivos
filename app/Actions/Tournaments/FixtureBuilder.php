<?php

namespace App\Actions\Tournaments;

use App\Domain\Tournaments\FixtureMath;
use App\Domain\Tournaments\StandingsCalculator;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Facility;
use App\Models\Standing;
use App\Models\TournamentCategory;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use App\Models\TournamentStage;
use App\Models\User;
use App\Notifications\FixturePublished;
use App\Notifications\MatchUpdated;
use App\Support\Audit;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Genera, edita y publica el fixture de una categoría a partir de las inscripciones
 * confirmadas. El fixture nace como borrador; publicado, cada cambio queda auditado
 * y se marca para avisar a los participantes (los correos llegan en el Sprint 5).
 */
class FixtureBuilder
{
    public function __construct(private StandingsCalculator $standings, private MatchCourtBooking $courts) {}

    public function generate(User $actor, TournamentCategory $category): void
    {
        $tournament = $category->tournament;
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);

        if ($tournament->status !== TournamentStatus::RegistrationClosed) {
            throw ValidationException::withMessages(['fixture' => 'Cerrá la inscripción antes de generar el fixture.']);
        }
        if ($category->fixtureIsPublished()) {
            throw ValidationException::withMessages(['fixture' => 'El fixture ya está publicado.']);
        }

        // Orden por cabeza de serie; los no sembrados, al azar.
        $registrations = $category->confirmedRegistrations()->get();
        $seeded = $registrations->whereNotNull('seed')->sortBy('seed');
        $ids = $seeded->pluck('id')->merge($registrations->whereNull('seed')->shuffle()->pluck('id'))->values()->all();

        if (count($ids) < 2) {
            throw ValidationException::withMessages(['fixture' => 'Se necesitan al menos 2 inscripciones confirmadas.']);
        }

        DB::transaction(function () use ($actor, $category, $tournament, $ids) {
            $this->discard($actor, $category);

            match ($tournament->format) {
                TournamentFormat::RoundRobin => $this->buildRoundRobin($category, $ids),
                TournamentFormat::Knockout => $this->buildKnockout($category, $ids, sequence: 1),
                TournamentFormat::GroupsKnockout => $this->buildGroups($category, $ids, (int) $tournament->setting('groups_count'), (int) $tournament->setting('qualifiers_per_group')),
            };

            $category->forceFill(['fixture_status' => 'draft'])->save();
            Audit::record('fixture.generated', $category, null, ['participants' => count($ids)], $tournament->club_id);
        });
    }

    public function publish(User $actor, TournamentCategory $category): void
    {
        $tournament = $category->tournament;
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);

        if ($category->fixture_status !== 'draft') {
            throw ValidationException::withMessages(['fixture' => 'No hay un borrador de fixture para publicar.']);
        }

        DB::transaction(function () use ($actor, $category, $tournament) {
            $category->forceFill(['fixture_status' => 'published', 'fixture_published_at' => now()])->save();

            if ($tournament->status === TournamentStatus::RegistrationClosed) {
                $tournament->forceFill(['status' => TournamentStatus::InProgress])->save();
            }

            Audit::record('fixture.published', $category, null, null, $tournament->club_id);

            $players = $category->confirmedRegistrations()->get()->flatMap(fn ($r) => $r->members());
            Notify::send($players, new FixturePublished($category), except: $actor);
        });
    }

    /** Borra el borrador (y libera las canchas que se hubieran reservado). */
    public function discardDraft(User $actor, TournamentCategory $category): void
    {
        Gate::forUser($actor)->authorize('manageTournaments', $category->tournament->club);

        if ($category->fixture_status !== 'draft') {
            throw ValidationException::withMessages(['fixture' => 'Solo se puede borrar un fixture en borrador.']);
        }

        DB::transaction(function () use ($actor, $category) {
            $this->discard($actor, $category);
            $category->forceFill(['fixture_status' => 'none'])->save();
        });
    }

    /** Fase de grupos terminada → arma el cuadro con los clasificados (1.º de cada grupo, luego 2.º, …). */
    public function generateKnockoutFromGroups(User $actor, TournamentCategory $category): void
    {
        $tournament = $category->tournament;
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);

        $groupStage = $category->stages()->where('type', 'group')->first();
        if (! $groupStage || $category->stages()->where('type', 'knockout')->exists()) {
            throw ValidationException::withMessages(['fixture' => 'No corresponde generar la fase final.']);
        }
        if ($groupStage->matches()->where('is_bye', false)->whereNotIn('status', ['played', 'walkover'])->exists()) {
            throw ValidationException::withMessages(['fixture' => 'Faltan resultados de la fase de grupos.']);
        }

        $this->standings->recalculate($groupStage);
        $qualifiers = (int) $tournament->setting('qualifiers_per_group');

        $ids = Standing::where('standings.stage_id', $groupStage->id)->where('standings.position', '<=', $qualifiers)
            ->join('tournament_groups', 'tournament_groups.id', '=', 'standings.group_id')
            ->orderBy('standings.position')->orderBy('tournament_groups.sequence')
            ->pluck('standings.registration_id')->all();

        if (count($ids) < 2) {
            throw ValidationException::withMessages(['fixture' => 'No hay suficientes clasificados.']);
        }

        DB::transaction(function () use ($category, $ids, $tournament) {
            $this->buildKnockout($category, $ids, sequence: 2);
            Audit::record('fixture.knockout_generated', $category, null, ['qualified' => count($ids)], $tournament->club_id);
        });
    }

    /** Fecha, hora y cancha de un partido. La cancha se ocupa con una reserva interna. */
    public function schedule(User $actor, TournamentMatch $match, ?string $datetime, ?int $facilityId): void
    {
        $tournament = $match->tournament;
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);

        if ($match->hasResult() || $match->is_bye) {
            throw ValidationException::withMessages(['scheduled_at' => 'El partido ya se jugó.']);
        }

        $start = null;
        if ($datetime) {
            try {
                $start = CarbonImmutable::createFromFormat('Y-m-d H:i', str_replace('T', ' ', $datetime));
            } catch (\Throwable) {
                throw ValidationException::withMessages(['scheduled_at' => 'Fecha y hora inválidas.']);
            }
        }
        if ($facilityId && ! $start) {
            throw ValidationException::withMessages(['scheduled_at' => 'Para asignar cancha indicá fecha y hora.']);
        }

        $facility = $facilityId ? Facility::withoutGlobalScopes()->where('club_id', $tournament->club_id)->find($facilityId) : null;
        if ($facilityId && ! $facility) {
            throw ValidationException::withMessages(['facility_id' => 'Cancha inválida.']);
        }

        DB::transaction(function () use ($actor, $match, $start, $facility, $tournament) {
            $old = ['scheduled_at' => $match->scheduled_at?->format('Y-m-d H:i'), 'facility_id' => $match->facility_id];
            $this->courts->release($actor, $match, 'Partido reprogramado');

            $reservation = $facility ? $this->courts->book($actor, $match, $facility, $start) : null;

            $match->forceFill([
                'scheduled_at' => $start,
                'facility_id' => $facility?->id,
                'reservation_id' => $reservation?->id,
            ])->save();

            if ($match->category->fixtureIsPublished()) {
                // Cambio sobre un fixture publicado: queda registrado para notificar a los participantes.
                Audit::record('match.rescheduled', $match, $old, ['scheduled_at' => $start?->format('Y-m-d H:i'), 'facility_id' => $facility?->id], $tournament->club_id);
                Notify::send(self::playersOf($match), new MatchUpdated($match, 'scheduled'), except: $actor);
            }
        });
    }

    /** En borrador: intercambia a un participante de la 1.ª ronda del cuadro por otro (el otro ocupa su lugar). */
    public function swapParticipant(User $actor, TournamentMatch $match, string $slot, int $registrationId): void
    {
        $category = $match->category;
        Gate::forUser($actor)->authorize('manageTournaments', $category->tournament->club);

        if ($category->fixture_status !== 'draft' || ! $match->stage->isKnockout() || $match->round !== 1 || ! in_array($slot, ['home', 'away'], true)) {
            throw ValidationException::withMessages(['swap' => 'Solo se pueden editar los cruces de la primera ronda de un fixture en borrador.']);
        }
        if (! $category->confirmedRegistrations()->whereKey($registrationId)->exists()) {
            throw new LogicException('El participante no pertenece a la categoría.');
        }

        DB::transaction(function () use ($match, $slot, $registrationId) {
            $column = "{$slot}_registration_id";
            $current = $match->{$column};
            if ($current === $registrationId) {
                return;
            }

            $other = TournamentMatch::where('stage_id', $match->stage_id)->where('round', 1)
                ->where(fn ($q) => $q->where('home_registration_id', $registrationId)->orWhere('away_registration_id', $registrationId))->first();

            if ($other) {
                $otherColumn = $other->home_registration_id === $registrationId ? 'home_registration_id' : 'away_registration_id';
                if ($other->is($match)) {
                    $match->forceFill([$column => $registrationId, $otherColumn => $current])->save();
                } else {
                    $other->forceFill([$otherColumn => $current])->save();
                    $match->forceFill([$column => $registrationId])->save();
                    $this->refreshBye($other);
                }
            } else {
                $match->forceFill([$column => $registrationId])->save();
            }
            $this->refreshBye($match->fresh());
        });
    }

    // ---------------------------------------------------------------------

    private function discard(User $actor, TournamentCategory $category): void
    {
        foreach ($category->matches()->whereNotNull('reservation_id')->get() as $match) {
            $this->courts->release($actor, $match, 'Fixture regenerado');
        }
        $category->stages()->get()->each->delete(); // cascada: grupos, partidos, tablas
    }

    /** @param  array<int, int>  $ids */
    private function buildRoundRobin(TournamentCategory $category, array $ids): void
    {
        $stage = $this->stage($category, 'round_robin', 1, 'Todos contra todos');
        $group = TournamentGroup::create(['stage_id' => $stage->id, 'name' => 'Única', 'sequence' => 1]);
        $group->registrations()->attach($ids);

        $this->roundRobinMatches($category, $stage, $group, $ids);
        $this->standings->recalculate($stage);
    }

    /** @param  array<int, int>  $ids */
    private function buildGroups(TournamentCategory $category, array $ids, int $groupsCount, int $qualifiers): void
    {
        $groupsCount = max(1, min($groupsCount, intdiv(count($ids), 2)));
        if ($qualifiers * $groupsCount < 2) {
            throw ValidationException::withMessages(['fixture' => 'Con esa configuración no hay suficientes clasificados para la fase final.']);
        }

        $stage = $this->stage($category, 'group', 1, 'Fase de grupos');

        foreach (FixtureMath::snakeGroups($ids, $groupsCount) as $i => $members) {
            if (count($members) < $qualifiers) {
                throw ValidationException::withMessages(['fixture' => "Cada grupo necesita al menos {$qualifiers} participantes."]);
            }
            $group = TournamentGroup::create(['stage_id' => $stage->id, 'name' => FixtureMath::groupName($i), 'sequence' => $i + 1]);
            $group->registrations()->attach($members);
            $this->roundRobinMatches($category, $stage, $group, $members);
        }

        $this->standings->recalculate($stage);
    }

    /** @param  array<int, int>  $members */
    private function roundRobinMatches(TournamentCategory $category, TournamentStage $stage, TournamentGroup $group, array $members): void
    {
        $position = 0;
        foreach (FixtureMath::roundRobin($members) as $r => $pairs) {
            foreach ($pairs as [$home, $away]) {
                $isRest = $home === null || $away === null;
                $this->match($category, $stage, [
                    'group_id' => $group->id,
                    'round' => $r + 1,
                    'round_name' => 'Fecha '.($r + 1),
                    'position' => ++$position,
                    'home_registration_id' => $home ?? $away,
                    'away_registration_id' => $isRest ? null : $away,
                    'is_bye' => $isRest,
                    'status' => $isRest ? 'bye' : 'scheduled',
                ]);
            }
        }
    }

    /** @param  array<int, int>  $seededIds */
    private function buildKnockout(TournamentCategory $category, array $seededIds, int $sequence): void
    {
        $stage = $this->stage($category, 'knockout', $sequence, $sequence === 1 ? 'Cuadro' : 'Fase final');
        $firstRound = FixtureMath::knockoutFirstRound($seededIds);
        $rounds = (int) log(count($firstRound) * 2, 2);

        // Se crean las rondas de atrás hacia adelante para poder enlazar next_match_id.
        $next = [];
        for ($r = $rounds; $r >= 1; $r--) {
            $count = 2 ** ($rounds - $r);
            $current = [];
            for ($p = 0; $p < $count; $p++) {
                $parent = $next[intdiv($p, 2)] ?? null;
                $current[$p] = $this->match($category, $stage, [
                    'round' => $r,
                    'round_name' => FixtureMath::knockoutRoundName($count),
                    'position' => $p + 1,
                    'next_match_id' => $parent?->id,
                    'next_match_slot' => $parent ? ($p % 2 === 0 ? 'home' : 'away') : null,
                ]);
            }
            $next = $current;
        }

        // Primera ronda: participantes y BYEs (pasan solos).
        foreach ($firstRound as $p => [$home, $away]) {
            $match = $next[$p];
            $match->forceFill(['home_registration_id' => $home, 'away_registration_id' => $away])->save();
            $this->refreshBye($match);
        }
    }

    /** Si a un partido de 1.ª ronda le falta un rival, es BYE y el presente avanza. */
    private function refreshBye(TournamentMatch $match): void
    {
        $present = $match->home_registration_id ?? $match->away_registration_id;
        $isBye = $match->round === 1 && ($match->home_registration_id === null || $match->away_registration_id === null);

        $match->forceFill([
            'is_bye' => $isBye,
            'status' => $isBye ? 'bye' : 'scheduled',
            'winner_registration_id' => $isBye ? $present : null,
        ])->save();

        if ($match->next_match_id) {
            $next = TournamentMatch::find($match->next_match_id);
            $next->forceFill([$match->next_match_slot.'_registration_id' => $isBye ? $present : null])->save();
        }
    }

    private function stage(TournamentCategory $category, string $type, int $sequence, string $name): TournamentStage
    {
        return TournamentStage::create(['tournament_category_id' => $category->id, 'type' => $type, 'sequence' => $sequence, 'name' => $name]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function match(TournamentCategory $category, TournamentStage $stage, array $attributes): TournamentMatch
    {
        return TournamentMatch::create($attributes + [
            'tournament_id' => $category->tournament_id,
            'tournament_category_id' => $category->id,
            'stage_id' => $stage->id,
            'status' => 'scheduled',
        ]);
    }

    /** Jugadores de los dos participantes de un partido. @return Collection<int, \App\Models\User> */
    public static function playersOf(TournamentMatch $match): Collection
    {
        return collect([$match->home, $match->away])->filter()->flatMap(fn ($r) => $r->members());
    }

    /** Partidos de una categoría agrupados para mostrar. @return Collection<int, TournamentStage> */
    public static function stagesWithMatches(TournamentCategory $category): Collection
    {
        return $category->stages()->with([
            'groups.registrations.team',
            'matches' => fn ($q) => $q->with(['home.team', 'away.team', 'winner', 'facility', 'currentResult', 'group']),
            'standings.registration.team',
        ])->get();
    }
}
