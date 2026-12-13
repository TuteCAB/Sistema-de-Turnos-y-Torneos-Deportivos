<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WebScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_on_web_and_api(): void
    {
        foreach (['/', '/api/v1/status'] as $url) {
            $this->get($url)->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeaderMissing('X-Powered-By');
        }

        // HSTS solo en producción y sobre HTTPS.
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_web_scheduler_runs_tasks_at_most_once_per_interval(): void
    {
        Artisan::spy();

        WebScheduler::tick();
        WebScheduler::tick(); // segunda visita en el mismo minuto: no hace nada

        foreach (array_keys(WebScheduler::TASKS) as $command) {
            Artisan::shouldHaveReceived('call')->with($command)->once();
        }

        // Pasado un minuto, solo vuelve a correr la tarea de cada minuto.
        $this->travel(61)->seconds();
        WebScheduler::tick();
        Artisan::shouldHaveReceived('call')->with('reservations:release-expired')->twice();
        Artisan::shouldHaveReceived('call')->with('reservations:send-reminders')->once();
    }

    public function test_health_check(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_deploy_check_mode_changes_nothing(): void
    {
        $this->artisan('sportplanning:deploy --check')
            ->expectsOutputToContain('OK  PHP')
            ->expectsOutputToContain('Conexión a la base de datos')
            ->expectsOutputToContain('no se cambió nada')
            ->assertSuccessful();
    }

    public function test_promote_requires_existing_verified_active_account(): void
    {
        $this->artisan('sportplanning:create-admin --email=nadie@example.com --promote')->assertFailed();

        $unverified = User::factory()->unverified()->create();
        $this->artisan("sportplanning:create-admin --email={$unverified->email} --promote")->assertFailed();
        $this->assertFalse($unverified->fresh()->isPlatformAdmin());

        $suspended = User::factory()->suspended()->create();
        $this->artisan("sportplanning:create-admin --email={$suspended->email} --promote")->assertFailed();

        $user = User::factory()->create(['email' => 'duena@example.com']);
        $this->artisan('sportplanning:create-admin --email=DUENA@example.com --promote')->assertSuccessful();
        $this->assertTrue($user->fresh()->isPlatformAdmin());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.platform_admin_granted', 'auditable_id' => $user->id]);
    }

    public function test_production_template_has_safe_defaults_and_no_secrets(): void
    {
        $template = file_get_contents(base_path('.env.production.example'));

        $this->assertStringContainsString('APP_ENV=production', $template);
        $this->assertStringContainsString('APP_DEBUG=false', $template);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $template);
        $this->assertStringContainsString('RESEND_ROUTES=false', $template);
        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $template);
        $this->assertDoesNotMatchRegularExpression('/^(DB_PASSWORD|RESEND_API_KEY)=(?!COMPLETAR$).+/m', $template);
        $this->assertStringNotContainsString('re_', str_replace('RESEND_', '', $template));
    }
}
