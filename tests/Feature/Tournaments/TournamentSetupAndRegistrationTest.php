<?php

namespace Tests\Feature\Tournaments;

use App\Actions\Tournaments\ManageRegistrations;
use App\Actions\Tournaments\ManageTournament;
use App\Enums\ClubRole;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentStatus;
use App\Livewire\ClubPanel\TournamentEditor;
use App\Livewire\Tournaments\MyTournaments;
use App\Livewire\Tournaments\RegisterForm;
use App\Models\TeamMember;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\Concerns\CreatesTournaments;
use Tests\TestCase;

class TournamentSetupAndRegistrationTest extends TestCase
{
    use CreatesClubs, CreatesTournaments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function rejected(callable $fn, string $fragment): void
    {
        try {
            $fn();
            $this->fail("Se esperaba rechazo: {$fragment}");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragment, implode(' ', $e->validator->errors()->all()));
        }
    }

    public function test_organizer_creates_a_tournament_from_the_panel(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);

        Livewire::actingAs($organizer)->test(TournamentEditor::class, ['club' => $club])
            ->set('form.name', 'Copa Primavera')
            ->set('form.participant_type', 'pair')
            ->set('form.format', 'groups_knockout')
            ->call('save')
            ->assertHasNoErrors();

        $tournament = Tournament::firstWhere('name', 'Copa Primavera');
        $this->assertSame(TournamentStatus::Draft, $tournament->status);
        $this->assertSame(2, $tournament->team_size);
        $this->assertSame('copa-primavera', $tournament->slug);
        $this->assertSame($organizer->id, $tournament->created_by);
    }

    public function test_tournament_validation(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);

        $this->rejected(fn () => $this->tournamentFor($club, $organizer, [
            'ends_on' => now()->toDateString(), 'starts_on' => now()->addDays(3)->toDateString(),
        ]), 'posterior a fecha de inicio');
        $this->rejected(fn () => $this->tournamentFor($club, $organizer, ['participant_type' => 'pair', 'team_size' => 3]), '2 integrantes');
        $this->rejected(fn () => $this->tournamentFor($club, $organizer, ['sport_id' => $this->sport('hockey')->id]), 'disciplina');
        $this->rejected(fn () => $this->tournamentFor($club, $organizer, ['registration_deadline' => now()->addDays(20)->format('Y-m-d H:i')]), 'antes del inicio');
    }

    public function test_only_organizers_and_admins_manage_tournaments(): void
    {
        [$club, $staff] = $this->clubWith(ClubRole::Staff);
        [$otherClub, $otherOrganizer] = $this->clubWith(ClubRole::Organizer);

        $this->actingAs($staff)->get(route('club.tournaments', $club))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        $this->tournamentFor($club, $otherOrganizer);
    }

    public function test_status_machine(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer);

        $this->rejected(fn () => $this->openRegistration($tournament, $organizer), 'al menos una categoría');
        $this->rejected(fn () => app(ManageTournament::class)->changeStatus($organizer, $tournament, TournamentStatus::Finished), 'No se puede pasar');

        $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);
        $this->assertSame(TournamentStatus::RegistrationOpen, $tournament->fresh()->status);
        $this->assertNotNull($tournament->fresh()->published_at);
    }

    public function test_individual_registration_quota_deadline_and_duplicates(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer);
        $category = $this->categoryFor($tournament, $organizer, max: 2);
        $player = User::factory()->create();

        $this->rejected(fn () => app(ManageRegistrations::class)->register($player, $category), 'no está abierta');

        $this->openRegistration($tournament, $organizer);
        $registration = app(ManageRegistrations::class)->register($player, $category->fresh());
        $this->assertSame(RegistrationStatus::Confirmed, $registration->status);

        $this->rejected(fn () => app(ManageRegistrations::class)->register($player, $category->fresh()), 'ya está inscripto');

        app(ManageRegistrations::class)->register(User::factory()->create(), $category->fresh());
        $this->rejected(fn () => app(ManageRegistrations::class)->register(User::factory()->create(), $category->fresh()), 'No quedan cupos');

        $this->travel(6)->days(); // pasó el cierre
        $other = $this->categoryFor($tournament, $organizer, name: 'Otra');
        $this->rejected(fn () => app(ManageRegistrations::class)->register(User::factory()->create(), $other->fresh()), 'no está abierta');
    }

    public function test_pair_registration_with_invitation_flow(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['participant_type' => 'pair', 'team_size' => 2]);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);

        $captain = User::factory()->create(['last_name' => 'Galán']);
        $partner = User::factory()->create(['last_name' => 'Lebrón', 'email' => 'lebron@example.com']);

        Livewire::actingAs($captain)->test(RegisterForm::class, ['tournament' => $tournament->fresh()])
            ->set('partners.0', 'LEBRON@example.com')
            ->call('register')
            ->assertRedirect(route('tournaments.mine'));

        $registration = $category->registrations()->first();
        $this->assertSame(RegistrationStatus::Incomplete, $registration->status);
        $this->assertSame('Galán / Lebrón', $registration->displayName());

        // El compañero no puede inscribirse en otra pareja de la misma categoría.
        $this->rejected(fn () => app(ManageRegistrations::class)->register($partner, $category->fresh(), [User::factory()->create()->email]), 'ya está inscripto');

        $invitation = TeamMember::where('user_id', $partner->id)->first();
        Livewire::actingAs($partner)->test(MyTournaments::class)->assertSee('te invitó a jugar')->call('respond', $invitation->id, true);
        $this->assertSame(RegistrationStatus::Confirmed, $registration->fresh()->status);
    }

    public function test_declining_cancels_the_registration_and_frees_players(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['participant_type' => 'pair', 'team_size' => 2]);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);
        $captain = User::factory()->create();
        $partner = User::factory()->create();

        $registration = app(ManageRegistrations::class)->register($captain, $category->fresh(), [$partner->email]);
        app(ManageRegistrations::class)->respond($partner, TeamMember::where('user_id', $partner->id)->first(), false);

        $this->assertSame(RegistrationStatus::Cancelled, $registration->fresh()->status);
        $this->assertSame(0, $registration->players()->count());
        app(ManageRegistrations::class)->register($captain, $category->fresh(), [User::factory()->create()->email]); // puede volver a anotarse
    }

    public function test_pair_registration_validation(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['participant_type' => 'pair', 'team_size' => 2]);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);
        $captain = User::factory()->create();

        $this->rejected(fn () => app(ManageRegistrations::class)->register($captain, $category, []), 'compañero');
        $this->rejected(fn () => app(ManageRegistrations::class)->register($captain, $category, [$captain->email]), 'no se pueden repetir');
        $this->rejected(fn () => app(ManageRegistrations::class)->register($captain, $category, ['nadie@example.com']), 'tiene que registrarse');
        $this->rejected(fn () => app(ManageRegistrations::class)->register($captain, $category, [User::factory()->unverified()->create()->email]), 'no verificó');
    }

    public function test_user_cancels_and_organizer_rejects_registrations(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer);
        $category = $this->categoryFor($tournament, $organizer);
        $this->openRegistration($tournament, $organizer);
        [$a, $b] = $this->registerPlayers($category, 2);

        Livewire::actingAs(User::find($a->registered_by))->test(MyTournaments::class)->call('cancel', $a->id)->assertHasNoErrors();
        $this->assertSame(RegistrationStatus::Cancelled, $a->fresh()->status);

        // Otro usuario no puede cancelar una inscripción ajena.
        Livewire::actingAs(User::factory()->create())->test(MyTournaments::class)->call('cancel', $b->id)->assertNotFound();

        app(ManageRegistrations::class)->reject($organizer, $b, 'No cumple la categoría');
        $this->assertSame(RegistrationStatus::Rejected, $b->fresh()->status);
    }

    public function test_public_pages(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);
        $tournament = $this->tournamentFor($club, $organizer, ['name' => 'Copa Invierno']);
        $this->categoryFor($tournament, $organizer);

        $this->get(route('tournaments.show', $tournament))->assertNotFound(); // borrador
        $this->get(route('tournaments.index'))->assertDontSee('Copa Invierno');
        $this->actingAs($organizer)->get(route('tournaments.show', $tournament))->assertOk()->assertSee('Vista previa');

        $this->openRegistration($tournament, $organizer);
        auth()->logout();
        $this->get(route('tournaments.index'))->assertSee('Copa Invierno');
        $this->get(route('tournaments.show', $tournament))->assertOk()->assertSee('Inscribirme');
        $this->get('/')->assertSee('Copa Invierno');
    }
}
