<?php

namespace App\Providers;

use App\Listeners\LogOutgoingEmail;
use App\Models\User;
use App\Support\Tenancy\CurrentClub;
use App\Support\WebScheduler;
use Carbon\Carbon;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentClub::class);
    }

    public function boot(): void
    {
        // Fechas en español ("lunes 15 de diciembre").
        Carbon::setLocale(config('app.locale'));

        // HTTPS obligatorio en producción.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Política de contraseñas: mínimo 8, letras y números.
        // En producción además se rechazan contraseñas filtradas públicamente.
        Password::defaults(function () {
            $rule = Password::min(8)->letters()->numbers();

            return $this->app->environment('production') ? $rule->uncompromised() : $rule;
        });

        // Sin cron en el hosting: las tareas periódicas corren al terminar las visitas.
        if (config('app.web_scheduler') && ! $this->app->runningInConsole()) {
            $this->app->terminating(fn () => WebScheduler::tick());
        }

        // El administrador de plataforma tiene todos los permisos.
        Gate::before(fn (User $user) => $user->isPlatformAdmin() ? true : null);

        Gate::define('access-platform-admin', fn (User $user) => $user->isPlatformAdmin());

        // Registro de correos salientes (email_logs).
        Event::listen(MessageSending::class, [LogOutgoingEmail::class, 'sending']);
        Event::listen(MessageSent::class, [LogOutgoingEmail::class, 'sent']);

        // API: 60 pedidos por minuto por usuario (o IP); emisión de tokens, 5 por minuto.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('api-tokens', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        // Documentación de la API: pública (no expone datos, solo la especificación).
        Gate::define('viewApiDocs', fn (?User $user = null) => true);
        Scramble::configure()->withDocumentTransformers(
            fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer'))
        );

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
