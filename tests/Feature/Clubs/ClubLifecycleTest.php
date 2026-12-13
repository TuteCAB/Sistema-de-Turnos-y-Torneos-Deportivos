<?php

namespace Tests\Feature\Clubs;

use App\Actions\Clubs\ChangeClubStatus;
use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Livewire\Clubs\RequestClubForm;
use App\Livewire\Platform\Clubs as PlatformClubs;
use App\Models\Club;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class ClubLifecycleTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function requestClub(User $user, array $overrides = [])
    {
        return Livewire::actingAs($user)->test(RequestClubForm::class)
            ->set('name', $overrides['name'] ?? 'Club Atlético Pádel')
            ->set('address', 'Av. Pellegrini 1500')
            ->set('city', 'Rosario')
            ->set('province', 'Santa Fe')
            ->set('sports', $overrides['sports'] ?? [(string) $this->sport('padel')->id])
            ->call('save');
    }

    public function test_user_requests_a_club_and_becomes_its_admin(): void
    {
        $user = User::factory()->create();

        $this->requestClub($user)->assertHasNoErrors()->assertRedirect();

        $club = Club::firstWhere('name', 'Club Atlético Pádel');
        $this->assertSame(ClubStatus::Pending, $club->status);
        $this->assertSame('club-atletico-padel', $club->slug);
        $this->assertTrue($club->hasActiveMember($user));
        $this->assertSame(ClubRole::Admin, $club->roleOf($user));
        $this->assertSame([$this->sport('padel')->id], $club->sports()->pluck('sports.id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'club.requested', 'club_id' => $club->id]);

        // Aunque esté pendiente, su admin ya puede configurarlo.
        $this->actingAs($user)->get(route('club.overview', $club))->assertOk()->assertSee('pendiente de aprobación');
    }

    public function test_club_request_is_validated(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(RequestClubForm::class)
            ->set('name', 'A')->set('sports', [])->call('save')
            ->assertHasErrors(['name', 'address', 'city', 'province', 'sports']);

        $this->assertDatabaseCount('clubs', 0);
    }

    public function test_duplicate_names_get_unique_slugs_and_reserved_slugs_are_avoided(): void
    {
        $user = User::factory()->create();
        $this->requestClub($user, ['name' => 'Los Pinos']);
        $this->requestClub($user, ['name' => 'Los Pinos']);
        $this->requestClub($user, ['name' => 'Registrar']);

        $this->assertSame(['los-pinos', 'los-pinos-2', 'registrar-2'], Club::orderBy('id')->pluck('slug')->all());
    }

    public function test_pending_requests_per_user_are_limited(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $this->requestClub($user, ['name' => "Club {$i}"])->assertHasNoErrors();
        }

        $this->requestClub($user, ['name' => 'Club 4'])->assertHasErrors('name');
        $this->assertDatabaseCount('clubs', 3);
    }

    public function test_platform_admin_approves_and_suspends_clubs(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        [$club, $owner] = $this->clubWith(ClubRole::Admin, ['status' => ClubStatus::Pending]);

        Livewire::actingAs($admin)->test(PlatformClubs::class)->call('setStatus', $club->id, 'active');
        $club->refresh();
        $this->assertSame(ClubStatus::Active, $club->status);
        $this->assertSame($admin->id, $club->approved_by);
        $this->assertNotNull($club->approved_at);

        Livewire::actingAs($admin)->test(PlatformClubs::class)->call('setStatus', $club->id, 'suspended');
        $this->assertSame(ClubStatus::Suspended, $club->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'club.status_changed', 'club_id' => $club->id, 'user_id' => $admin->id]);

        // Un club suspendido no es accesible para sus miembros.
        $this->actingAs($owner)->get(route('club.overview', $club))->assertForbidden();
    }

    public function test_club_admin_cannot_approve_own_club(): void
    {
        [$club, $owner] = $this->clubWith(ClubRole::Admin, ['status' => ClubStatus::Pending]);

        $this->expectException(AuthorizationException::class);
        app(ChangeClubStatus::class)->handle($owner, $club, ClubStatus::Active);
    }

    public function test_regular_user_cannot_open_platform_clubs(): void
    {
        $this->actingAs(User::factory()->create())->get(route('platform.clubs'))->assertForbidden();
    }

    public function test_public_directory_only_shows_active_clubs_and_filters(): void
    {
        [$active] = $this->clubWith(ClubRole::Admin, ['name' => 'Club Visible', 'city' => 'Rosario']);
        [$pending] = $this->clubWith(ClubRole::Admin, ['name' => 'Club Oculto', 'status' => ClubStatus::Pending]);
        [$tennis] = $this->clubWith(ClubRole::Admin, ['name' => 'Club Tenis Córdoba', 'city' => 'Córdoba']);
        $tennis->sports()->sync([$this->sport('tenis')->id]);

        $this->get(route('clubs.index'))->assertOk()->assertSee('Club Visible')->assertDontSee('Club Oculto');
        $this->get(route('clubs.index', ['deporte' => 'tenis']))->assertSee('Club Tenis Córdoba')->assertDontSee('Club Visible');
        $this->get(route('clubs.index', ['ciudad' => 'Rosario']))->assertSee('Club Visible')->assertDontSee('Club Tenis Córdoba');

        $this->get(route('clubs.show', $active))->assertOk()->assertSee('Club Visible');
        $this->get(route('clubs.show', $pending))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('clubs.show', $pending))->assertNotFound();
    }

    public function test_dashboard_lists_my_clubs(): void
    {
        [$club, $user] = $this->clubWith(ClubRole::Staff, ['name' => 'Mi Club Querido']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Mi Club Querido')->assertSee('Empleado');
    }
}
