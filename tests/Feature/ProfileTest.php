<?php

namespace Tests\Feature;

use App\Livewire\Profile\EditProfile;
use App\Models\Sport;
use App\Models\User;
use Database\Seeders\SportSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SportSeeder::class);
    }

    public function test_guests_cannot_access_private_routes(): void
    {
        $this->get('/panel')->assertRedirect('/login');
        $this->get('/perfil')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_profile_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/perfil')->assertOk()->assertSee('Mis disciplinas')->assertSee('Pádel');
    }

    public function test_user_can_update_profile(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('profile.first_name', 'Martina')
            ->set('profile.phone', '+54 11 5555-1234')
            ->set('profile.city', 'Rosario')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Martina', $user->first_name);
        $this->assertSame('Rosario', $user->city);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_changing_email_requires_new_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('profile.email', 'nuevo@example.com')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('nuevo@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_validation_errors_are_shown_per_field(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('profile.first_name', '')
            ->set('profile.email', $other->email)
            ->set('profile.phone', '<script>')
            ->call('saveProfile')
            ->assertHasErrors(['profile.first_name', 'profile.email', 'profile.phone']);
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('passwords.current_password', 'password1')
            ->set('passwords.password', 'otraClave77')
            ->set('passwords.password_confirmation', 'otraClave77')
            ->call('savePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('otraClave77', $user->fresh()->password));
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('passwords.current_password', 'incorrecta1')
            ->set('passwords.password', 'otraClave77')
            ->set('passwords.password_confirmation', 'otraClave77')
            ->call('savePassword')
            ->assertHasErrors(['passwords.current_password']);

        $this->assertTrue(Hash::check('password1', $user->fresh()->password));
    }

    public function test_user_can_save_sport_profiles(): void
    {
        $user = User::factory()->create();
        $padel = Sport::firstWhere('slug', 'padel');
        $tenis = Sport::firstWhere('slug', 'tenis');

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set("sports.{$padel->id}.selected", true)
            ->set("sports.{$padel->id}.attributes.category", '6ª')
            ->set("sports.{$padel->id}.attributes.position", 'Revés')
            ->set("sports.{$tenis->id}.selected", true)
            ->call('saveSports')
            ->assertHasNoErrors();

        $profiles = $user->sportProfiles()->get()->keyBy('sport_id');
        $this->assertCount(2, $profiles);
        $this->assertSame(['category' => '6ª', 'position' => 'Revés'], $profiles[$padel->id]->attributes);
        $this->assertNull($profiles[$tenis->id]->attributes);

        // Desmarcar elimina la disciplina
        Livewire::actingAs($user)->test(EditProfile::class)
            ->set("sports.{$tenis->id}.selected", false)
            ->call('saveSports');

        $this->assertSame([$padel->id], $user->sportProfiles()->pluck('sport_id')->all());
    }

    public function test_sport_profile_values_are_validated_against_schema(): void
    {
        $user = User::factory()->create();
        $padel = Sport::firstWhere('slug', 'padel');

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set("sports.{$padel->id}.selected", true)
            ->set("sports.{$padel->id}.attributes.hand", 'Pie')
            ->call('saveSports')
            ->assertHasErrors(["sports.{$padel->id}.attributes.hand"]);

        $this->assertSame(0, $user->sportProfiles()->count());
    }

    public function test_logout_other_sessions_requires_password_and_keeps_current(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'otra-sesion', 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
            'user_agent' => 'Firefox/120', 'payload' => '', 'last_activity' => time(),
        ]);

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('logoutPassword', 'incorrecta1')
            ->call('logoutOtherSessions')
            ->assertHasErrors('logoutPassword');
        $this->assertDatabaseHas('sessions', ['id' => 'otra-sesion']);

        Livewire::actingAs($user)->test(EditProfile::class)
            ->set('logoutPassword', 'password1')
            ->call('logoutOtherSessions')
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'otra-sesion']);
    }
}
