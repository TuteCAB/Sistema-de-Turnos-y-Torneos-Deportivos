<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

/**
 * Instalador web de SportPlanning, para hostings donde no se pueden crear tareas de cron.
 *
 *  1. "Preparar el sitio": deja el .env listo para funcionar sin cron (correos en el momento
 *     y tareas periódicas disparadas por las visitas) y corre `sportplanning:deploy`
 *     (permisos, clave, tablas, datos base y cachés). Se puede repetir sin romper nada.
 *  2. "Hacerme administrador": promueve una cuenta ya registrada y con email verificado.
 *     Al terminar bien, este archivo se borra solo.
 *
 * Protección: cada acción pide la contraseña de la base de datos (la que solo conoce
 * quien creó la base en cPanel). Se compara con la del .env; nunca se muestra ni se guarda.
 */
$base = is_dir(__DIR__.'/../sportplanning/vendor') ? __DIR__.'/../sportplanning' : __DIR__.'/..';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
@set_time_limit(300);

$messages = [];
$output = '';
$ok = null;
$selfDeleted = false;

try {
    require $base.'/vendor/autoload.php';
    $app = require $base.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $lockFile = $base.'/storage/app/instalar-intentos';
        $attempts = is_file($lockFile) ? (int) file_get_contents($lockFile) : 0;
        $expected = (string) config('database.connections.'.config('database.default').'.password');
        $given = (string) ($_POST['clave'] ?? '');

        if ($attempts >= 10) {
            $ok = false;
            $messages[] = 'Demasiados intentos fallidos. Borrá el archivo sportplanning/storage/app/instalar-intentos para volver a probar.';
        } elseif ($expected === '' || ! hash_equals($expected, $given)) {
            @file_put_contents($lockFile, (string) ($attempts + 1));
            sleep(2);
            $ok = false;
            $messages[] = 'La contraseña de la base de datos no coincide con la del archivo .env.';
        } else {
            @unlink($lockFile);
            $action = $_POST['accion'] ?? '';

            if ($action === 'preparar') {
                $envPath = $base.'/.env';
                $env = (string) file_get_contents($envPath);
                foreach (['QUEUE_CONNECTION' => 'sync', 'WEB_SCHEDULER' => 'true'] as $key => $value) {
                    $env = preg_match("/^{$key}=.*$/m", $env)
                        ? preg_replace("/^{$key}=.*$/m", "{$key}={$value}", $env)
                        : rtrim($env).PHP_EOL."{$key}={$value}".PHP_EOL;
                }
                file_put_contents($envPath, $env);
                $messages[] = 'OK  .env ajustado para funcionar sin cron (QUEUE_CONNECTION=sync, WEB_SCHEDULER=true).';

                $code = Artisan::call('sportplanning:deploy');
                // El comando corre otros comandos adentro; su resumen completo queda en deploy.log.
                $blocks = preg_split('/\R{2,}/', trim((string) @file_get_contents($base.'/storage/logs/deploy.log')));
                $output = (string) end($blocks);
                $ok = $code === 0;
            } elseif ($action === 'admin') {
                $code = Artisan::call('sportplanning:create-admin', [
                    '--email' => (string) ($_POST['email'] ?? ''),
                    '--promote' => true,
                ]);
                $output = Artisan::output();
                $ok = $code === 0;
                if ($ok) {
                    $selfDeleted = @unlink(__FILE__);
                }
            }
        }
    }
} catch (Throwable $e) {
    $ok = false;
    $messages[] = 'ERROR '.get_class($e).': '.mb_substr($e->getMessage(), 0, 400);
}

$e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Instalador · SportPlanning</title>
<style>
  body { font-family: system-ui, sans-serif; background: #f5f7fb; color: #1b2433; margin: 0; padding: 24px; }
  main { max-width: 640px; margin: 0 auto; }
  h1 { font-size: 1.5rem; } h2 { font-size: 1.1rem; margin-top: 0; }
  section { background: #fff; border: 1px solid #dde3ee; border-radius: 12px; padding: 20px; margin: 16px 0; }
  label { display: block; font-weight: 600; margin: 12px 0 4px; }
  input { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #c4cddc; border-radius: 8px; font-size: 1rem; }
  button { margin-top: 14px; background: #1f63ff; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font-size: 1rem; cursor: pointer; }
  pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; white-space: pre-wrap; font-size: .85rem; }
  .ok { border-color: #1a7f37; } .fail { border-color: #c62828; }
  .hint { color: #5b6678; font-size: .9rem; }
</style>
</head>
<body>
<main>
  <h1>Instalador de SportPlanning</h1>

  <?php if ($ok !== null || $messages) { ?>
    <section class="<?= $ok ? 'ok' : 'fail' ?>">
      <h2><?= $ok ? '✅ Listo' : '❌ No se pudo completar' ?></h2>
      <?php foreach ($messages as $m) { ?><p><?= $e($m) ?></p><?php } ?>
      <?php if ($output !== '') { ?><pre><?= $e(trim($output)) ?></pre><?php } ?>
      <?php if ($selfDeleted) { ?><p><strong>El instalador se borró solo.</strong> Entrá a <a href="/">sportplanning.com.ar</a>: en el menú tiene que aparecer «Administración».</p><?php } ?>
    </section>
  <?php } ?>

  <?php if (! $selfDeleted) { ?>
  <section>
    <h2>Paso A · Preparar el sitio</h2>
    <p class="hint">Crea las tablas, la clave interna y los datos base. Se puede repetir sin romper nada.</p>
    <form method="post">
      <input type="hidden" name="accion" value="preparar">
      <label for="clave1">Contraseña de la base de datos (la del paso 3)</label>
      <input id="clave1" name="clave" type="password" autocomplete="off" required>
      <button type="submit">Preparar el sitio</button>
    </form>
  </section>

  <section>
    <h2>Paso B · Hacerme administrador</h2>
    <p class="hint">Antes: registrate en el sitio y verificá tu email con el correo que llega. Al terminar bien, este instalador se borra solo.</p>
    <form method="post">
      <input type="hidden" name="accion" value="admin">
      <label for="email">Email con el que te registraste</label>
      <input id="email" name="email" type="email" required>
      <label for="clave2">Contraseña de la base de datos</label>
      <input id="clave2" name="clave" type="password" autocomplete="off" required>
      <button type="submit">Hacerme administrador</button>
    </form>
  </section>
  <?php } ?>
</main>
</body>
</html>
