# SportPlanning

Plataforma multi-club de reservas de instalaciones deportivas y gestión de torneos.
Destino de producción: https://sportplanning.com.ar (hosting cPanel, LiteSpeed, MariaDB 11.4).

**Estado: publicado en https://sportplanning.com.ar (2026-12-10). Sprints 0–7 terminados. Guía de publicación y actualizaciones: [docs/PUBLICACION.md](docs/PUBLICACION.md).**

API REST v1 en `/api/v1`, con documentación interactiva en `/docs/api`. En local los correos quedan en `storage/logs/laravel.log`. Para procesar la cola a mano: `php artisan queue:work --stop-when-empty`.

Tareas programadas: en local se pueden correr con `php artisan schedule:work`; en el hosting, con un cron por minuto (ver `docs/DEPLOYMENT.md`).
Proyecto académico (Laboratorio III): la plataforma no procesa cobros; los precios son informativos.

## Stack
Laravel 13 · PHP 8.4 · MariaDB · Livewire 4 (+ Alpine) · Tailwind CSS 4 (Vite) · Laravel Fortify · Laravel Sanctum · spatie/laravel-permission (roles por club) · PHPUnit.

## Instalación local (Windows)

Requisitos: PHP 8.3+ con `pdo_mysql, mbstring, openssl, intl, bcmath, curl, fileinfo, gd, zip`; Composer 2; Node 20+; MariaDB/MySQL.

1. Dependencias:
   ```powershell
   composer install
   ```
   ```powershell
   npm install
   ```
2. Base de datos: crear `sportplanning` y `sportplanning_test` (utf8mb4) y un usuario con permisos sobre ambas.
3. Configuración:
   ```powershell
   Copy-Item .env.example .env
   ```
   ```powershell
   php artisan key:generate
   ```
   Completar `DB_USERNAME` y `DB_PASSWORD` en `.env`.
4. Tablas y datos base (disciplinas, roles y permisos; no crea usuarios):
   ```powershell
   php artisan migrate --seed
   ```
5. Administrador de la plataforma (pide los datos de forma interactiva):
   ```powershell
   php artisan sportplanning:create-admin
   ```
6. Compilar estilos y levantar el servidor:
   ```powershell
   npm run build
   ```
   ```powershell
   php artisan serve
   ```
   Abrir http://127.0.0.1:8000. En local los correos (verificación, recuperación) no se envían: quedan en `storage/logs/laravel.log`.

## Pruebas
```powershell
php artisan test
```
Usan la base `sportplanning_test` (ver `phpunit.xml`). Detalle en [docs/TESTING.md](docs/TESTING.md).

## Documentación
| Documento | Contenido |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Relevamiento del hosting, stack, decisiones, multi-tenancy, anti-duplicados, Resend |
| [docs/DATABASE.md](docs/DATABASE.md) | Modelo de datos |
| [docs/API.md](docs/API.md) | API REST v1 |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Publicación en cPanel |
| [docs/ENVIRONMENT.md](docs/ENVIRONMENT.md) | Entornos y variables |
| [docs/TESTING.md](docs/TESTING.md) | Pruebas y registro de errores |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Sprints |
