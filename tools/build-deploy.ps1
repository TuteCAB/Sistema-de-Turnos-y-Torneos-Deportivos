# ============================================================================
# SportPlanning — arma los paquetes para subir al hosting (sin SSH).
#
# Uso (desde la carpeta del proyecto):
#   powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1
#
# Genera en .\deploy\:
#   sportplanning-app.zip     → se descomprime en /home1/sportplanning/sportplanning
#   sportplanning-public.zip  → se descomprime en /home1/sportplanning/public_html
#
# NUNCA incluye: .env, node_modules, tests, herramientas de desarrollo, logs,
# sesiones, cachés ni imágenes subidas en local. vendor/ va sin paquetes de desarrollo.
# ============================================================================
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$out = Join-Path $root 'deploy'
$stage = Join-Path ([IO.Path]::GetTempPath()) ('sp-deploy-' + [Guid]::NewGuid().ToString('N').Substring(0, 8))
$app = Join-Path $stage 'sportplanning'
$pub = Join-Path $stage 'public_html'

Write-Host '1/6 Compilando estilos y scripts (npm run build)...'
Push-Location $root
npm run build | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Falló npm run build' }
Pop-Location

Write-Host '2/6 Copiando el código (sin secretos ni archivos de desarrollo)...'
New-Item -ItemType Directory -Force $app | Out-Null
foreach ($dir in @('app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes')) {
    robocopy (Join-Path $root $dir) (Join-Path $app $dir) /E /NFL /NDL /NJH /NJS /NP /XF 'hot' '*.sqlite' /XD 'node_modules' | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Falló la copia de $dir" }
}
# Cachés generadas en local (paquetes de desarrollo, rutas, config): se regeneran en el servidor.
Get-ChildItem (Join-Path $app 'bootstrap/cache') -Filter '*.php' | Remove-Item -Force
foreach ($file in @('artisan', 'composer.json', 'composer.lock', '.env.production.example')) {
    Copy-Item (Join-Path $root $file) (Join-Path $app $file)
}

# storage/ vacío (solo la estructura de carpetas).
foreach ($dir in @('app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs')) {
    New-Item -ItemType Directory -Force (Join-Path $app "storage/$dir") | Out-Null
}

# Defensa extra: ningún .env real dentro del paquete.
Get-ChildItem $app -Recurse -Force -Filter '.env' | Remove-Item -Force

Write-Host '3/6 Instalando dependencias de producción (composer install --no-dev)...'
Push-Location $app
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
if ($LASTEXITCODE -ne 0) { throw 'Falló composer install' }
Pop-Location

Write-Host '4/6 Preparando public_html (index.php apuntando a ../sportplanning)...'
robocopy (Join-Path $app 'public') $pub /E /NFL /NDL /NJH /NJS /NP | Out-Null
$index = Join-Path $pub 'index.php'
$code = [IO.File]::ReadAllText($index)
$code = $code.Replace("__DIR__.'/../storage/", "__DIR__.'/../sportplanning/storage/")
$code = $code.Replace("__DIR__.'/../vendor/", "__DIR__.'/../sportplanning/vendor/")
$code = $code.Replace("__DIR__.'/../bootstrap/", "__DIR__.'/../sportplanning/bootstrap/")
if ($code -notmatch "sportplanning/vendor/autoload.php") { throw 'No se pudo ajustar index.php' }
[IO.File]::WriteAllText($index, $code)

Write-Host '5/6 Comprimiendo...'
New-Item -ItemType Directory -Force $out | Out-Null
Remove-Item (Join-Path $out '*.zip') -ErrorAction SilentlyContinue
# tar (incluido en Windows) respeta los archivos que empiezan con punto (.htaccess, .gitignore).
tar -a -c -f (Join-Path $out 'sportplanning-app.zip') -C $stage sportplanning
tar -a -c -f (Join-Path $out 'sportplanning-public.zip') -C $pub .
if ($LASTEXITCODE -ne 0) { throw 'Falló la compresión' }

Write-Host '6/6 Verificando el contenido...'
$listing = tar -t -f (Join-Path $out 'sportplanning-app.zip')
$forbidden = $listing | Where-Object { $_ -match '(^|/)\.env$' -or $_ -match '/node_modules/' -or $_ -match '^sportplanning/tests/' -or $_ -match 'vendor/phpunit/' }
if ($forbidden) { throw "El paquete contiene archivos que no deberían estar: $($forbidden -join ', ')" }
foreach ($required in @('sportplanning/config/services.php', 'sportplanning/config/resend.php', 'sportplanning/artisan', 'sportplanning/vendor/autoload.php', 'sportplanning/public/build/manifest.json')) {
    if ($listing -notcontains $required) { throw "Falta en el paquete: $required" }
}

Remove-Item $stage -Recurse -Force
Get-ChildItem $out -Filter '*.zip' | ForEach-Object { '{0}  {1:N1} MB' -f $_.Name, ($_.Length / 1MB) }
Write-Host 'Listo. Los paquetes están en la carpeta deploy\.'
