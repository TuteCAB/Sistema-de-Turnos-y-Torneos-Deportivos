<?php

namespace Tests\Feature\Clubs;

use App\Actions\Clubs\ManageClubMembers;
use App\Actions\Facilities\SaveFacility;
use App\Enums\ClubRole;
use App\Livewire\ClubPanel\Facilities;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

/** Cada rol del club solo puede hacer lo que le corresponde, verificado en el backend. */
class ClubPermissionsTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_admin_can_open_every_section(): void
    {
        [$club, $admin] = $this->clubWith(ClubRole::Admin);

        foreach (['club.overview', 'club.facilities', 'club.facilities.create', 'club.members', 'club.settings'] as $route) {
            $this->actingAs($admin)->get(route($route, $club))->assertOk();
        }
    }

    public function test_staff_and_organizer_only_see_allowed_sections(): void
    {
        foreach ([ClubRole::Staff, ClubRole::Organizer] as $role) {
            [$club, $user] = $this->clubWith($role);

            $this->actingAs($user)->get(route('club.overview', $club))->assertOk();
            $this->actingAs($user)->get(route('club.facilities', $club))->assertOk()->assertDontSee('Nueva instalación');

            foreach (['club.facilities.create', 'club.members', 'club.settings'] as $route) {
                $this->actingAs($user)->get(route($route, $club))->assertForbidden();
            }
        }
    }

    public function test_staff_cannot_manage_facilities_even_calling_the_backend_directly(): void
    {
        [$club, $staff] = $this->clubWith(ClubRole::Staff);
        $facility = $this->facilityFor($club);

        Livewire::actingAs($staff)->test(Facilities::class, ['club' => $club])
            ->call('delete', $facility->id)
            ->assertForbidden();
        $this->assertNotSoftDeleted($facility);

        $this->expectException(AuthorizationException::class);
        app(SaveFacility::class)->save($staff, $club, ['name' => 'X']);
    }

    public function test_organizer_cannot_manage_members(): void
    {
        [$club, $organizer] = $this->clubWith(ClubRole::Organizer);

        $this->expectException(AuthorizationException::class);
        app(ManageClubMembers::class)->add($organizer, $club, User::factory()->create()->email, ClubRole::Admin);
    }

    public function test_roles_are_per_club(): void
    {
        $user = User::factory()->create();
        [$clubA] = $this->clubWith(ClubRole::Admin, [], $user);
        [$clubB] = $this->clubWith(ClubRole::Staff, [], User::factory()->create());
        $this->addMember($clubB, $user, ClubRole::Staff);

        $this->assertTrue($user->can('manageFacilities', $clubA));
        $this->assertFalse($user->can('manageFacilities', $clubB));
        $this->assertSame(ClubRole::Admin, $clubA->roleOf($user));
        $this->assertSame(ClubRole::Staff, $clubB->roleOf($user));
    }
}
