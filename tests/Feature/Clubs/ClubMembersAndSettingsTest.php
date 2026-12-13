<?php

namespace Tests\Feature\Clubs;

use App\Enums\ClubRole;
use App\Livewire\ClubPanel\Members;
use App\Livewire\ClubPanel\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesClubs;
use Tests\TestCase;

class ClubMembersAndSettingsTest extends TestCase
{
    use CreatesClubs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_admin_adds_changes_and_removes_members(): void
    {
        [$club, $admin] = $this->clubWith();
        $employee = User::factory()->create(['email' => 'empleado@example.com']);

        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->set('email', 'EMPLEADO@example.com')->set('role', 'club_staff')
            ->call('add')->assertHasNoErrors();

        $this->assertSame(ClubRole::Staff, $club->roleOf($employee));

        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->call('changeRole', $employee->id, 'organizer');
        $this->assertSame(ClubRole::Organizer, $club->roleOf($employee));

        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])->call('remove', $employee->id);
        $this->assertFalse($club->hasActiveMember($employee));
        $this->assertNull($club->roleOf($employee));

        // Puede volver a sumarse.
        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->set('email', 'empleado@example.com')->set('role', 'club_staff')->call('add')->assertHasNoErrors();
        $this->assertTrue($club->hasActiveMember($employee));
    }

    public function test_member_validation(): void
    {
        [$club, $admin] = $this->clubWith();
        $suspended = User::factory()->suspended()->create();

        $component = Livewire::actingAs($admin)->test(Members::class, ['club' => $club]);
        $component->set('email', 'nadie@example.com')->call('add')->assertHasErrors('email');
        $component->set('email', $suspended->email)->call('add')->assertHasErrors('email');
        $component->set('email', $admin->email)->call('add')->assertHasErrors('email');
        $component->set('email', User::factory()->create()->email)->set('role', 'superadmin')->call('add')->assertHasErrors('role');
    }

    public function test_club_always_keeps_an_admin(): void
    {
        [$club, $admin] = $this->clubWith();

        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->call('remove', $admin->id)->assertHasErrors('member');
        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->call('changeRole', $admin->id, 'club_staff')->assertHasErrors('member');

        $this->assertSame(ClubRole::Admin, $club->roleOf($admin));

        // Con un segundo admin, el primero sí puede pasar a otro rol.
        $second = User::factory()->create();
        $this->addMember($club, $second, ClubRole::Admin);
        Livewire::actingAs($admin)->test(Members::class, ['club' => $club])
            ->call('changeRole', $admin->id, 'organizer')->assertHasNoErrors();
        $this->assertSame(ClubRole::Organizer, $club->roleOf($admin));
    }

    public function test_settings_update_booking_rules_and_cancellation_policy(): void
    {
        [$club, $admin] = $this->clubWith();

        Livewire::actingAs($admin)->test(Settings::class, ['club' => $club])
            ->set('form.name', 'Nuevo Nombre')
            ->set('form.booking.hold_minutes', 15)
            ->set('form.booking.auto_confirm', false)
            ->set('form.cancellation.free_until_hours_before', 6)
            ->set('form.cancellation.notes', 'Avisar por WhatsApp')
            ->call('save')->assertHasNoErrors();

        $club->refresh();
        $this->assertSame('Nuevo Nombre', $club->name);
        $this->assertSame(15, $club->bookingSettings()['hold_minutes']);
        $this->assertFalse($club->bookingSettings()['auto_confirm']);
        $this->assertSame(6, $club->cancellationPolicy()['free_until_hours_before']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'club.updated', 'club_id' => $club->id]);
    }

    public function test_settings_validation_and_sport_in_use_protection(): void
    {
        [$club, $admin] = $this->clubWith();
        $this->facilityFor($club); // usa pádel

        Livewire::actingAs($admin)->test(Settings::class, ['club' => $club])
            ->set('form.booking.hold_minutes', 200)
            ->set('form.cancellation.free_until_hours_before', -1)
            ->call('save')
            ->assertHasErrors(['form.booking.hold_minutes', 'form.cancellation.free_until_hours_before']);

        Livewire::actingAs($admin)->test(Settings::class, ['club' => $club])
            ->set('form.sports', [(string) $this->sport('futbol')->id]) // quita pádel
            ->call('save')
            ->assertHasErrors('form.sports');

        $this->assertTrue($club->sports()->where('slug', 'padel')->exists());
    }
}
