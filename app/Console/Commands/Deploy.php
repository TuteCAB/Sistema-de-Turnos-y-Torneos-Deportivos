<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Despliegue en un hosting sin consola: se programa como tarea de cron de UNA sola
 * ejecución desde cPanel y se borra después. Es seguro correrlo más de una vez.
 *
 *  1. Verifica requisitos (PHP, extensiones, carpetas con permiso de escritura, .env, base de datos).
 *  2. Si falta APP_KEY, la genera EN EL SERVIDOR (nunca viaja por ningún lado).
 *  3. Migra la base y carga los datos base (disciplinas, roles y permisos; sin datos de demo).
 *  4. Limpia y vuelve a armar las cachés de producción.
 *
 * Todo lo que hace queda en storage/logs/deploy.log (sin valores secretos).
 */
#[Signature('sportplanning:deploy {--check : Solo verificar requisitos, sin cambiar nada}')]
#[Description('Prepara la aplicación en el servidor: clave, migraciones, datos base y cachés')]
class Deploy extends Command
{
    /** Opcionales: ningún paquete las exige, solo mejoran rendimiento. */
    private const OPTIONAL_EXTENSIONS = ['bcmath'];

    private const EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml'];

    /** @var array<int, string> */
    private array $log = [];

    public function handle(): int
    {
        $this->line('SportPlanning · despliegue · '.now()->format('Y-m-d H:i:s'));

        try {
            if (! $this->option('check')) {
                $this->fixPermissions();
            }
            if (! $this->checkRequirements()) {
                return $this->finish(self::FAILURE);
            }
            if ($this->option('check')) {
                $this->say('OK  Verificación terminada (modo --check: no se cambió nada).');

                return $this->finish(self::SUCCESS);
            }

            $this->ensureAppKey();
            $this->step('Migraciones', fn () => Artisan::call('migrate', ['--force' => true]));
            $this->step('Datos base (disciplinas, roles y permisos)', fn () => Artisan::call('db:seed', ['--force' => true]));
            $this->step('Limpieza de cachés', fn () => Artisan::call('optimize:clear'));
            $this->step('Cachés de producción', fn () => Artisan::call('optimize'));
        } catch (Throwable $e) {
            $this->say('ERROR '.class_basename($e).': '.Str::limit($e->getMessage(), 500));

            return $this->finish(self::FAILURE);
        }

        $this->say('OK  Despliegue terminado. Si lo corriste con un cron de una sola vez, borralo.');

        return $this->finish(self::SUCCESS);
    }

    private function checkRequirements(): bool
    {
        $ok = true;

        if (version_compare(PHP_VERSION, '8.3.0', '<')) {
            $this->say('ERROR PHP '.PHP_VERSION.': se necesita 8.3 o superior (cPanel > MultiPHP Manager).');
            $ok = false;
        } else {
            $this->say('OK  PHP '.PHP_VERSION);
        }

        $missing = array_values(array_filter(self::EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        if ($missing) {
            $this->say('ERROR Faltan extensiones de PHP: '.implode(', ', $missing));
            $ok = false;
        } else {
            $this->say('OK  Extensiones de PHP');
        }
        $optionalMissing = array_values(array_filter(self::OPTIONAL_EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        if ($optionalMissing) {
            $this->say('ATENCIÓN Extensiones opcionales no activas (no impiden funcionar): '.implode(', ', $optionalMissing));
        }

        foreach ([storage_path('framework/cache'), storage_path('framework/sessions'), storage_path('framework/views'), storage_path('logs'), storage_path('app/public'), base_path('bootstrap/cache')] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (! is_writable($dir)) {
                $this->say('ERROR Sin permiso de escritura: '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $dir));
                $ok = false;
            }
        }
        if ($ok) {
            $this->say('OK  Carpetas con permiso de escritura');
        }

        if (! is_file(base_path('.env'))) {
            $this->say('ERROR No existe el archivo .env (copiá .env.production.example como .env y completalo).');

            return false;
        }
        if (str_contains((string) file_get_contents(base_path('.env')), '=COMPLETAR')) {
            $this->say('ERROR El .env todavía tiene valores COMPLETAR.');
            $ok = false;
        }
        if (! app()->environment('production') || config('app.debug')) {
            $this->say('ATENCIÓN APP_ENV no es production o APP_DEBUG está activo.');
        }

        try {
            DB::connection()->getPdo();
            $this->say('OK  Conexión a la base de datos ('.DB::connection()->getDatabaseName().')');
        } catch (Throwable $e) {
            $this->say('ERROR No se pudo conectar a la base de datos: revisá DB_DATABASE, DB_USERNAME y DB_PASSWORD en el .env.');
            $ok = false;
        }

        return $ok;
    }

    /**
     * Los zip armados en Windows llegan con permisos 0666/0777. Se normalizan a
     * 0755 (carpetas) / 0644 (archivos) / 0600 (.env), en la app y en public_html.
     * Se hace desde PHP porque el firewall de cPanel rechaza crons con find/chmod.
     */
    private function fixPermissions(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return; // en Windows (desarrollo) no aplica
        }

        $roots = [base_path()];
        $publicHtml = dirname(base_path()).'/public_html';
        if (is_dir($publicHtml) && is_file($publicHtml.'/index.php')) {
            $roots[] = $publicHtml;
        }

        $changed = 0;
        foreach ($roots as $root) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($items as $item) {
                if ($item->isLink()) {
                    continue;
                }
                $want = $item->isDir() ? 0755 : 0644;
                if (($item->getPerms() & 0777) !== $want && @chmod($item->getPathname(), $want)) {
                    $changed++;
                }
            }
        }
        @chmod(base_path(), 0755);
        if (is_file(base_path('.env'))) {
            @chmod(base_path('.env'), 0600);
        }

        $this->say("OK  Permisos normalizados ({$changed} cambios)");
    }

    private function ensureAppKey(): void
    {
        if (filled(config('app.key'))) {
            $this->say('OK  APP_KEY ya existía (no se cambia)');

            return;
        }

        Artisan::call('key:generate', ['--force' => true]);
        $this->say('OK  APP_KEY generada en el servidor');
    }

    private function step(string $label, callable $fn): void
    {
        $code = $fn();
        if ($code !== 0) {
            throw new \RuntimeException("{$label}: ".trim(Artisan::output()));
        }
        $this->say("OK  {$label}");
    }

    private function say(string $line): bool
    {
        $this->log[] = $line;
        str_starts_with($line, 'ERROR') ? $this->error($line) : $this->line($line);

        return true;
    }

    private function finish(int $code): int
    {
        @file_put_contents(storage_path('logs/deploy.log'),
            '['.now()->format('Y-m-d H:i:s').'] '.($code === self::SUCCESS ? 'OK' : 'FALLÓ').PHP_EOL.implode(PHP_EOL, $this->log).PHP_EOL.PHP_EOL,
            FILE_APPEND);

        return $code;
    }
}
