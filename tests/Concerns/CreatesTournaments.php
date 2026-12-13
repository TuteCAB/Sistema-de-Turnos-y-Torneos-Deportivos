<?php

namespace Tests\Concerns;

use App\Actions\Tournaments\FixtureBuilder;
use App\Actions\Tournaments\ManageRegistrations;
use App\Actions\Tournaments\ManageTournament;
use App\Actions\Tournaments\RecordResult;
use App\Enums\TournamentStatus;
use App\Models\Club;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Models\TournamentMatch;
use App\Models\TournamentRegistration;
use App\Models\User;

trait CreatesTournaments
{
    protected function tournamentFor(Club $club, User $organizer, array $overrides = []): Tournament
    {
        $settings = ($overrides['settings'] ?? []) + Tournament::DEFAULT_SETTINGS;
        unset($overrides['settings']);

        return app(ManageTournament::class)->save($organizer, $club, $overrides + [
            'name' => 'Torneo de Prueba',
            'sport_id' => $this->sport('padel')->id,
            'starts_on' => now()->addDays(10)->toDateString(),
            'ends_on' => now()->addDays(12)->toDateString(),
            'registration_deadline' => now()->addDays(5)->format('Y-m-d H:i'),
            'participant_type' => 'individual',
            'team_size' => 1,
            'format' => 'round_robin',
            'settings' => $settings,
        ]);
    }

    protected function categoryFor(Tournament $tournament, User $organizer, int $max = 16, string $name = 'Libre'): TournamentCategory
    {
        return app(ManageTournament::class)->saveCategory($organizer, $tournament, ['name' => $name, 'max_participants' => $max]);
    }

    protected function openRegistration(Tournament $tournament, User $organizer): void
    {
        app(ManageTournament::class)->changeStatus($organizer, $tournament->fresh(), TournamentStatus::RegistrationOpen);
    }

    /** Inscribe N jugadores individuales confirmados. @return array<int, TournamentRegistration> */
    protected function registerPlayers(TournamentCategory $category, int $count): array
    {
        return collect(range(1, $count))->map(fn ($i) => app(ManageRegistrations::class)
            ->register(User::factory()->create(['last_name' => "Jugador{$i}"]), $category->fresh()))->all();
    }

    /** Cierra inscripción, genera y publica el fixture. */
    protected function publishFixture(Tournament $tournament, TournamentCategory $category, User $organizer): void
    {
        app(ManageTournament::class)->changeStatus($organizer, $tournament->fresh(), TournamentStatus::RegistrationClosed);
        app(FixtureBuilder::class)->generate($organizer, $category->fresh());
        app(FixtureBuilder::class)->publish($organizer, $category->fresh());
    }

    /** Carga un resultado de pádel en el que gana el local (o el visitante). */
    protected function play(User $organizer, TournamentMatch $match, string $winner = 'home', ?string $reason = null): void
    {
        $sets = $winner === 'home' ? [[6, 3], [6, 4]] : [[3, 6], [4, 6]];
        app(RecordResult::class)->record($organizer, $match->fresh(), ['sets' => $sets], $reason);
    }
}
