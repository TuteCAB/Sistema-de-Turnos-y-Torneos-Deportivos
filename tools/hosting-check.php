<?php

/**
 * SportPlanning — diagnóstico TEMPORAL del hosting.
 *
 * Uso:
 *  1. Cambiar el valor de ACCESS_TOKEN por una cadena aleatoria larga.
 *  2. Subir este archivo a public_html con un nombre no obvio (ej. hc-<aleatorio>.php).
 *  3. Abrir https://sportplanning.com.ar/hc-<aleatorio>.php?t=<ACCESS_TOKEN>
 *  4. Copiar el resultado y BORRAR el archivo del servidor inmediatamente.
 *
 * No muestra contraseñas, variables de entorno ni rutas sensibles más allá del home.
 */
const ACCESS_TOKEN = 'CAMBIAR-POR-UNA-CADENA-ALEATORIA-LARGA';

if (ACCESS_TOKEN === 'CAMBIAR-POR-UNA-CADENA-ALEATORIA-LARGA'
    || ! isset($_GET['t']) || ! hash_equals(ACCESS_TOKEN, (string) $_GET['t'])) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex');

$disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
$fnOk = fn (string $f) => function_exists($f) && ! in_array($f, $disabled, true);

$required = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pcre',
    'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'bcmath', 'intl'];
$optional = ['gd', 'imagick', 'zip', 'exif', 'opcache', 'redis', 'sodium'];

$out = [];
$out[] = '== PHP ==';
$out[] = 'Versión PHP: '.PHP_VERSION.' (SAPI: '.PHP_SAPI.')';
$out[] = 'Servidor: '.($_SERVER['SERVER_SOFTWARE'] ?? 'desconocido');
$out[] = 'SO: '.PHP_OS_FAMILY;
foreach (['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size',
    'max_input_vars', 'date.timezone', 'opcache.enable'] as $ini) {
    $out[] = str_pad($ini, 22).': '.var_export(ini_get($ini), true);
}

$out[] = '';
$out[] = '== Extensiones requeridas ==';
foreach ($required as $e) {
    $out[] = str_pad($e, 12).(extension_loaded($e) ? 'OK' : 'FALTA');
}
$out[] = '== Extensiones opcionales ==';
foreach ($optional as $e) {
    $out[] = str_pad($e, 12).(extension_loaded($e) ? 'sí' : 'no');
}

$out[] = '';
$out[] = '== Funciones ==';
foreach (['proc_open', 'exec', 'shell_exec', 'symlink', 'putenv', 'pcntl_signal'] as $f) {
    $out[] = str_pad($f, 14).($fnOk($f) ? 'habilitada' : 'deshabilitada');
}

$out[] = '';
$out[] = '== Herramientas CLI (solo si exec está habilitada) ==';
if ($fnOk('exec')) {
    foreach (['php -v', 'composer --version', 'node -v', 'git --version', 'mysql --version'] as $cmd) {
        $o = [];
        @exec($cmd.' 2>&1', $o, $code);
        $out[] = str_pad($cmd, 20).': '.($code === 0 ? ($o[0] ?? '') : 'no disponible');
    }
} else {
    $out[] = 'exec deshabilitada: revisar Composer/Node/MySQL desde la Terminal de cPanel.';
}

$out[] = '';
$out[] = '== Disco ==';
$home = dirname(__DIR__);
$free = @disk_free_space($home);
$out[] = 'Espacio libre informado: '.($free !== false ? round($free / 1073741824, 2).' GB' : 'no disponible')
    .' (puede no reflejar la cuota del plan)';
$out[] = 'Contenido de este directorio (solo nombres):';
foreach (array_slice(scandir(__DIR__) ?: [], 0, 50) as $f) {
    if ($f !== '.' && $f !== '..') {
        $out[] = '  - '.$f;
    }
}

echo implode("\n", $out), "\n\nRECORDATORIO: borrar este archivo del servidor ahora.\n";
