<?php

namespace Tests\Feature;

use App\Livewire\Platform\Users;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_user_cannot_access_platform_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->actingAs($user)->get('/admin/usuarios')->assertForbidden();
    }

    public function test_regular_user_cannot_run_admin_actions_directly(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        // Aunque llame al método del componente sin pasar por la ruta, el backend lo rechaza.
        Livewire::actingAs($user)->test(Users::class)
            ->call('setStatus', $victim->id, 'suspended');

        $this->assertTrue($victim->fresh()->isActive());
    }

    public function test_platform_admin_can_see_dashboard_and_users(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        User::factory()->create(['first_name' => 'Rocío', 'email' => 'rocio@example.com']);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Plataforma');
        $this->actingAs($admin)->get('/admin/usuarios?q=rocio')->assertOk()->assertSee('rocio@example.com');
    }

    public function test_admin_can_suspend_and_reactivate_user_with_audit_trail(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'sesion-usuario', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
        $user->createToken('test');

        Livewire::actingAs($admin)->test(Users::class)->call('setStatus', $user->id, 'suspended');

        $this->assertFalse($user->fresh()->isActive());
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-usuario']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status_changed', 'auditable_id' => $user->id, 'user_id' => $admin->id]);

        Livewire::actingAs($admin)->test(Users::class)->call('setStatus', $user->id, 'active');
        $this->assertTrue($user->fresh()->isActive());
    }

    public function test_admin_cannot_suspend_self_or_other_admins(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $other = User::factory()->platformAdmin()->create();

        Livewire::actingAs($admin)->test(Users::class)->call('setStatus', $admin->id, 'suspended');
        Livewire::actingAs($admin)->test(Users::class)->call('setStatus', $other->id, 'suspended');

        $this->assertTrue($admin->fresh()->isActive());
        $this->assertTrue($other->fresh()->isActive());
    }

    public function test_audit_logs_cannot_be_modified(): void
    {
        $log = AuditLog::create(['action' => 'test.action']);

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'otra']);
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('sportplanning:create-admin', ['--email' => 'Admin@Example.com'])
            ->expectsQuestion('Nombre', 'Ada')
            ->expectsQuestion('Apellido', 'Lovelace')
            ->expectsQuestion('Contraseña (mín. 8, letras y números)', 'claveSegura1')
            ->expectsQuestion('Repetir contraseña', 'claveSegura1')
            ->assertSuccessful();

        $admin = User::firstWhere('email', 'admin@example.com');
        $this->assertTrue($admin->isPlatformAdmin());
        $this->assertTrue($admin->hasVerifiedEmail());
    }

    public function test_seeders_create_sports_and_club_roles(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotente

        $this->assertDatabaseCount('sports', 6);
        $this->assertSame(['club_admin', 'club_staff', 'organizer'], Role::orderBy('name')->pluck('name')->all());
        $this->assertTrue(Role::findByName('organizer')->hasPermissionTo('results.manage'));
        $this->assertFalse(Role::findByName('club_staff')->hasPermissionTo('tournaments.manage'));
    }

    public function test_public_pages_and_api_status(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get('/')->assertOk()->assertSee('Pádel')->assertSee('Hockey');
        $this->getJson('/api/v1/status')->assertOk()->assertJsonPath('data.status', 'ok');
    }
}
