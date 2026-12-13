<?php

namespace Tests\Feature\Clubs;

use App\Actions\Clubs\ManageClubMembers;
use App\Actions\Facilities\SaveFacility;
use App\Actions\Facilities\SaveFacilitySchedules;
use App\Enums\ClubRole;
use App\Livewire\ClubPanel\Facilities;
use App\Livewire\ClubPanel\FacilityEditor;
use App\Models\Facility;
use App\Models\User;
use App\Support\Tenancy\CurrentClub;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

/**
 * Aislamiento multi-club: un administrador del club A no puede ver ni modificar
 * nada del club B, ni por URL, ni llamando a los componentes, ni usando las acciones.
 */
class TenantIsolationTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_admin_cannot_open_another_clubs_panel(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();

        $this->actingAs($adminA)->get(route('club.overview', $clubA))->assertOk();
        foreach (['club.overview', 'club.facilities', 'club.settings', 'club.members', 'club.facilities.create'] as $route) {
            $this->actingAs($adminA)->get(route($route, $clubB))->assertForbidden();
        }
    }

    public function test_non_members_and_guests_cannot_open_club_panels(): void
    {
        [$club] = $this->clubWith();

        $this->get(route('club.overview', $club))->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get(route('club.overview', $club))->assertForbidden();
    }

    public function test_facility_of_other_club_cannot_be_reached_through_own_club_url(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityB = $this->facilityFor($clubB, ['slug' => 'cancha-b']);

        // Scoped binding: /club/A/instalaciones/cancha-b no existe.
        $this->actingAs($adminA)->get("/club/{$clubA->slug}/instalaciones/{$facilityB->slug}/editar")->assertNotFound();
    }

    public function test_livewire_actions_cannot_touch_other_clubs_facilities(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityB = $this->facilityFor($clubB);

        Livewire::actingAs($adminA)->test(Facilities::class, ['club' => $clubA])
            ->call('delete', $facilityB->id)
            ->assertNotFound();

        $this->assertNotSoftDeleted($facilityB);
    }

    public function test_actions_reject_cross_club_operations(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityB = $this->facilityFor($clubB);

        try {
            app(SaveFacility::class)->delete($adminA, $clubA, $facilityB);
            $this->fail('Se esperaba LogicException');
        } catch (LogicException) {
        }

        $this->expectException(AuthorizationException::class);
        app(SaveFacilitySchedules::class)->save($adminA, $facilityB, []);
    }

    public function test_global_scope_filters_queries_by_current_club(): void
    {
        [$clubA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityA = $this->facilityFor($clubA);
        $facilityB = $this->facilityFor($clubB);

        $current = app(CurrentClub::class);
        $current->set($clubA);

        try {
            $this->assertSame([$facilityA->id], Facility::pluck('id')->all());
            $this->assertNull(Facility::find($facilityB->id));

            // Tampoco se puede guardar un registro de otro club con el contexto fijado.
            $this->expectException(LogicException::class);
            Facility::withoutGlobalScopes()->find($facilityB->id)->update(['name' => 'Hackeada']);
        } finally {
            $current->clear();
        }
    }

    public function test_new_records_get_current_club_automatically(): void
    {
        [$clubA] = $this->clubWith();
        $current = app(CurrentClub::class);
        $current->set($clubA);

        try {
            $facility = new Facility(['name' => 'Auto', 'type' => 'indoor', 'base_price' => 1]);
            $facility->slug = 'auto';
            $facility->save();
            $this->assertSame($clubA->id, $facility->club_id);
        } finally {
            $current->clear();
        }
    }

    public function test_platform_admin_can_supervise_any_club(): void
    {
        [$club] = $this->clubWith();

        $this->actingAs(User::factory()->platformAdmin()->create())->get(route('club.overview', $club))->assertOk();
    }

    public function test_removed_member_loses_access(): void
    {
        [$club, $admin] = $this->clubWith();
        $staff = User::factory()->create();
        $this->addMember($club, $staff, ClubRole::Staff);

        $this->actingAs($staff)->get(route('club.overview', $club))->assertOk();

        app(ManageClubMembers::class)->remove($admin, $club, $staff);

        $this->actingAs($staff)->get(route('club.overview', $club))->assertForbidden();
    }

    public function test_editor_component_ids_cannot_be_tampered_from_the_browser(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityB = $this->facilityFor($clubB);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($adminA)->test(FacilityEditor::class, ['club' => $clubA])
            ->set('facilityId', $facilityB->id);
    }

    public function test_editor_component_cannot_be_mounted_with_other_clubs_facility(): void
    {
        [$clubA, $adminA] = $this->clubWith();
        [$clubB] = $this->clubWith();
        $facilityB = $this->facilityFor($clubB);

        Livewire::actingAs($adminA)->test(FacilityEditor::class, ['club' => $clubA, 'facility' => $facilityB])
            ->assertNotFound();
    }
}
