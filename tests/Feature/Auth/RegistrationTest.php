<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_renders(): void
    {
        $this->get('/register')->assertOk()->assertSee('Crear cuenta');
    }

    public function test_user_can_register_and_receives_verification_email(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'first_name' => 'Lucía',
            'last_name' => 'Gómez',
            'email' => 'Lucia@Example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ]);

        $response->assertRedirect('/panel');
        $this->assertAuthenticated();

        $user = User::firstWhere('email', 'lucia@example.com');
        $this->assertNotNull($user, 'El email se guarda normalizado en minúsculas');
        $this->assertSame('Lucía Gómez', $user->name);
        $this->assertFalse($user->is_platform_admin);
        $this->assertTrue(Hash::check('secreta123', $user->password));
        $this->assertNotSame('secreta123', $user->password, 'La contraseña nunca se guarda en texto plano');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_validates_input(): void
    {
        User::factory()->create(['email' => 'existe@example.com']);

        $this->post('/register', [
            'first_name' => '',
            'last_name' => 'Pérez',
            'email' => 'existe@example.com',
            'password' => 'corta',
            'password_confirmation' => 'otra',
        ])->assertSessionHasErrors(['first_name', 'email', 'password']);

        $this->assertGuest();
    }

    public function test_password_must_have_letters_and_numbers(): void
    {
        $this->post('/register', [
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.com',
            'password' => 'solamenteletras', 'password_confirmation' => 'solamenteletras',
        ])->assertSessionHasErrors('password');
    }

    public function test_registration_cannot_escalate_to_platform_admin(): void
    {
        $this->post('/register', [
            'first_name' => 'Mal', 'last_name' => 'Intencionado', 'email' => 'mal@example.com',
            'password' => 'secreta123', 'password_confirmation' => 'secreta123',
            'is_platform_admin' => 1, 'status' => 'active',
        ]);

        $this->assertFalse(User::firstWhere('email', 'mal@example.com')->is_platform_admin);
    }
}
