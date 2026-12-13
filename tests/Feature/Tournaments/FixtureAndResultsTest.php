<?php

namespace Tests\Feature\Tournaments;

use App\Actions\Reservations\BookReservation;
use App\Actions\Tournaments\FixtureBuilder;
use App\Actions\Tournaments\ManageRegistrations;
use App\Actions\Tournaments\ManageTournament;
use App\Actions\Tournaments\RecordResult;
use App\Enums\ClubRole;
use App\Enums\ReservationStatus;
use App\Enums\TournamentStatus;
use App\Livewire\ClubPanel\TournamentManager;
use App\Models\Reservation;
use App\Models\Standing;
use App\Models\TournamentMatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\Concerns\CreatesTournaments;
use Tests\TestCase;

class FixtureAndResultsTest extends TestCase
{
    use CreatesClubs, CreatesTournaments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function scenario(string $format, int $players, array $settings = []): array
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['format' => $format, 'settings' => $settings]);
        $category = $this->categoryFor($tournament, $organizer, max: 32);
        $this->openRegistration($tournament, $organizer);
        $registrations = $this->registerPlayers($category, $players);

        return [$club, $organizer, $tournament, $category, $registrations];
    }

    public function test_fixture_requires_closed_registration_and_two_players(): void
    {
        [, $organizer, $tournament, $category] = $this->scenario('round_robin', 1);

        try {
            app(FixtureBuilder::class)->generate($organizer, $category);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Cerrá la inscripción', $e->validator->errors()->first());
        }

        app(ManageTournament::class)->changeStatus($organizer, $tournament, TournamentStatus::RegistrationClosed);
        $this->expectException(ValidationException::class);
        app(FixtureBuilder::class)->generate($organizer, $category->fresh());
    }

    public function test_round_robin_with_odd_players_standings_and_head_to_head(): void
    {
        [, $organizer, $tournament, $category, $regs] = $this->scenario('round_robin', 5);
        $this->publishFixture($tournament, $category, $organizer);

        $matches = TournamentMatch::where('tournament_category_id', $category->id)->get();
        $this->assertCount(15, $matches); // 5 fechas × 3 (2 partidos + 1 libre)
        $this->assertCount(5, $matches->where('is_bye', true));
        $this->assertSame(TournamentStatus::InProgress, $tournament->fresh()->status);

        // Todos los partidos: gana el de menor id de inscripción. → orden 1,2,3,4,5 con 4,3,2,1,0 victorias.
        foreach ($matches->where('is_bye', false) as $match) {
            $winner = $match->home_registration_id < $match->away_registration_id ? 'home' : 'away';
            $this->play($organizer, $match, $winner);
        }

        $table = Standing::whereIn('registration_id', collect($regs)->pluck('id'))->orderBy('position')->get();
        $this->assertSame(collect($regs)->pluck('id')->all(), $table->pluck('registration_id')->all());
        $this->assertSame([4, 3, 2, 1, 0], $table->pluck('won')->all());
        $this->assertSame([12, 9, 6, 3, 0], $table->pluck('points')->all());
        $this->assertSame([8, 0], [$table[0]->sets_for, $table[0]->sets_against]);

        $this->get(route('tournaments.show', $tournament))->assertOk()->assertSee('Campeón')->assertSee($regs[0]->displayName());
    }

    public function test_head_to_head_breaks_a_two_way_tie(): void
    {
        [, $organizer, $tournament, $category, $regs] = $this->scenario('round_robin', 4, ['tiebreakers' => ['points', 'head_to_head', 'set_diff']]);
        $this->publishFixture($tournament, $category, $organizer);
        [$a, $b, $c, $d] = collect($regs)->pluck('id')->all();

        $result = function (int $x, int $y, int $winner) use ($organizer, $category) {
            $match = TournamentMatch::where('tournament_category_id', $category->id)->where('is_bye', false)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('home_registration_id', $x)->where('away_registration_id', $y))
                    ->orWhere(fn ($q) => $q->where('home_registration_id', $y)->where('away_registration_id', $x)))->first();
            $side = $match->home_registration_id === $winner ? 'home' : 'away';
            // El perdedor gana un set para que la diferencia de sets no alcance a desempatar.
            $sets = $side === 'home' ? [[6, 3], [3, 6], [10, 5]] : [[3, 6], [6, 3], [5, 10]];
            app(RecordResult::class)->record($organizer, $match, ['sets' => $sets]);
        };

        // B y C terminan con 2 victorias y la misma diferencia de sets; C le ganó a B.
        $result($a, $b, $b);
        $result($a, $c, $c);
        $result($a, $d, $a);
        $result($b, $c, $c);
        $result($b, $d, $b);
        $result($c, $d, $d);

        $rows = Standing::whereIn('registration_id', [$a, $b, $c, $d])->orderBy('position')->get();
        $this->assertSame([$c, $b], $rows->take(2)->pluck('registration_id')->all(), 'El resultado entre sí ubica a C antes que B');
        $this->assertSame($rows[0]->points, $rows[1]->points);
    }

    public function test_knockout_with_byes_advances_winners_and_crowns_champion(): void
    {
        [, $organizer, $tournament, $category, $regs] = $this->scenario('knockout', 6);
        app(ManageRegistrations::class)->setSeed($organizer, $regs[5], 1); // el último inscripto es cabeza de serie 1
        $this->publishFixture($tournament, $category, $organizer);

        $round1 = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 1)->orderBy('position')->get();
        $this->assertCount(4, $round1);
        $this->assertCount(2, $round1->where('is_bye', true));
        $this->assertSame($regs[5]->id, $round1->first()->home_registration_id);
        $this->assertSame($regs[5]->id, $round1->first()->winner_registration_id, 'El cabeza de serie 1 pasa por BYE');

        $semis = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 2)->orderBy('position')->get();
        $this->assertSame($regs[5]->id, $semis[0]->home_registration_id, 'Ya está ubicado en semifinal');

        foreach ($round1->where('is_bye', false) as $m) {
            $this->play($organizer, $m, 'home');
        }
        foreach (TournamentMatch::where('tournament_category_id', $category->id)->where('round', 2)->get() as $m) {
            $this->play($organizer, $m, 'home');
        }
        $final = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 3)->first();
        $this->assertSame('Final', $final->round_name);
        $this->play($organizer, $final, 'away');

        $this->assertSame($final->fresh()->away_registration_id, $final->fresh()->winner_registration_id);
        app(ManageTournament::class)->changeStatus($organizer, $tournament->fresh(), TournamentStatus::Finished);
        $this->get(route('tournaments.show', $tournament))->assertSee('Campeón');
    }

    public function test_results_are_versioned_and_corrections_need_reason_and_order(): void
    {
        [, $organizer, $tournament, $category] = $this->scenario('knockout', 4);
        $this->publishFixture($tournament, $category, $organizer);
        $semi = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 1)->first();

        $this->play($organizer, $semi, 'home');

        try {
            $this->play($organizer, $semi, 'away');
            $this->fail('La corrección exige motivo');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('motivo', $e->validator->errors()->first());
        }

        $this->play($organizer, $semi, 'away', 'Error de carga: ganó el visitante');
        $semi->refresh();
        $this->assertSame($semi->away_registration_id, $semi->winner_registration_id);
        $this->assertSame(2, $semi->results()->count());
        $this->assertSame(1, $semi->results()->where('is_current', true)->count());
        $final = TournamentMatch::find($semi->next_match_id);
        $this->assertSame($semi->away_registration_id, $final->{$semi->next_match_slot.'_registration_id'}, 'El corregido avanza');

        // Con la final jugada no se puede cambiar el ganador de la semifinal.
        $other = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 1)->where('id', '!=', $semi->id)->first();
        $this->play($organizer, $other, 'home');
        $this->play($organizer, $final->fresh(), 'home');

        try {
            $this->play($organizer, $semi->fresh(), 'home', 'Otra corrección');
            $this->fail('Debía corregirse primero la final');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('corregilo primero', $e->validator->errors()->first());
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'match.result_corrected']);
    }

    public function test_invalid_scores_and_permissions(): void
    {
        [$club, $organizer, $tournament, $category] = $this->scenario('knockout', 2);
        app(ManageTournament::class)->changeStatus($organizer, $tournament, TournamentStatus::RegistrationClosed);
        app(FixtureBuilder::class)->generate($organizer, $category->fresh());
        $match = TournamentMatch::where('tournament_category_id', $category->id)->first();

        try {
            app(RecordResult::class)->record($organizer, $match, ['sets' => [[6, 3], [6, 4]]]);
            $this->fail('Sin publicar no se cargan resultados');
        } catch (ValidationException) {
        }

        app(FixtureBuilder::class)->publish($organizer, $category->fresh());
        try {
            app(RecordResult::class)->record($organizer, $match->fresh(), ['sets' => [[6, 5], [6, 4]]]);
            $this->fail('6-5 no es un set válido');
        } catch (ValidationException) {
        }

        $staff = User::factory()->create();
        $this->addMember($club, $staff, ClubRole::Staff);
        $this->expectException(AuthorizationException::class);
        app(RecordResult::class)->record($staff, $match->fresh(), ['sets' => [[6, 3], [6, 4]]]);
    }

    public function test_groups_then_knockout(): void
    {
        [, $organizer, $tournament, $category, $regs] = $this->scenario('groups_knockout', 8, ['groups_count' => 2, 'qualifiers_per_group' => 2]);
        $this->publishFixture($tournament, $category, $organizer);

        $groupStage = $category->stages()->first();
        $this->assertSame(2, $groupStage->groups()->count());
        $this->assertSame(12, $groupStage->matches()->count()); // 2 grupos × 6 partidos

        try {
            app(FixtureBuilder::class)->generateKnockoutFromGroups($organizer, $category->fresh());
            $this->fail('Faltan resultados');
        } catch (ValidationException) {
        }

        foreach ($groupStage->matches()->get() as $m) {
            $this->play($organizer, $m, $m->home_registration_id < $m->away_registration_id ? 'home' : 'away');
        }

        app(FixtureBuilder::class)->generateKnockoutFromGroups($organizer, $category->fresh());
        $knockout = $category->stages()->where('type', 'knockout')->first();
        $semis = $knockout->matches()->where('round', 1)->get();

        $this->assertCount(2, $semis);
        $this->assertSame('Semifinal', $semis->first()->round_name);
        $qualified = $semis->flatMap(fn ($m) => [$m->home_registration_id, $m->away_registration_id])->sort()->values();
        $expected = Standing::where('stage_id', $groupStage->id)->where('position', '<=', 2)->pluck('registration_id')->sort()->values();
        $this->assertEquals($expected, $qualified);
        // Los ganadores de grupo no se cruzan entre sí en semifinales.
        $winners = Standing::where('stage_id', $groupStage->id)->where('position', 1)->pluck('registration_id')->all();
        foreach ($semis as $semi) {
            $this->assertFalse(in_array($semi->home_registration_id, $winners) && in_array($semi->away_registration_id, $winners));
        }
    }

    public function test_scheduling_books_the_court_and_cancelling_frees_it(): void
    {
        [$club, $organizer, $tournament, $category] = $this->scenario('knockout', 2);
        $facility = $this->bookableFacility($club);
        $this->publishFixture($tournament, $category, $organizer);
        $final = TournamentMatch::where('tournament_category_id', $category->id)->first();
        $when = CarbonImmutable::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i');

        app(FixtureBuilder::class)->schedule($organizer, $final, $when, $facility->id);

        $final->refresh();
        $reservation = Reservation::find($final->reservation_id);
        $this->assertSame('tournament', $reservation->source);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'match.rescheduled']);

        // La cancha queda ocupada para las reservas comunes.
        try {
            app(BookReservation::class)->hold(User::factory()->create(), $facility->id, $this->sport()->id, CarbonImmutable::parse($when));
            $this->fail('La cancha debería estar ocupada por el partido');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('no está disponible', $e->validator->errors()->first());
        }

        app(ManageTournament::class)->changeStatus($organizer, $tournament->fresh(), TournamentStatus::Cancelled);
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
    }

    public function test_draft_swap_and_manager_component(): void
    {
        [$club, $organizer, $tournament, $category, $regs] = $this->scenario('knockout', 4);
        app(ManageTournament::class)->changeStatus($organizer, $tournament, TournamentStatus::RegistrationClosed);

        $component = Livewire::actingAs($organizer)->test(TournamentManager::class, ['club' => $club, 'tournament' => $tournament])
            ->call('generateFixture')->assertHasNoErrors();

        $first = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 1)->orderBy('position')->first();
        $second = TournamentMatch::where('tournament_category_id', $category->id)->where('round', 1)->orderBy('position')->skip(1)->first();
        $moving = $second->home_registration_id;
        $displaced = $first->away_registration_id;

        $component->call('swap', $first->id, 'away', (string) $moving)->assertHasNoErrors();
        $this->assertSame($moving, $first->fresh()->away_registration_id);
        $this->assertSame($displaced, $second->fresh()->home_registration_id);

        $component->call('publishFixture')->assertHasNoErrors();
        $component->call('swap', $first->id, 'away', (string) $displaced)->assertHasErrors('fixture');

        // Carga de resultado desde el panel.
        $component->call('editScore', $first->id)
            ->set('scoreForm.sets.0', ['6', '1'])->set('scoreForm.sets.1', ['6', '2'])
            ->call('saveScore')->assertHasNoErrors();
        $this->assertSame('played', $first->fresh()->status);
    }
}
