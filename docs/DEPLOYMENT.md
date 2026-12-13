# SportPlanning — Despliegue en sportplanning.com.ar (cPanel)

> Estado: **publicado el 2026-12-10.** El hosting no permite crons ni subir `.php` sueltos (firewall de cPanel): se despliega con zips + `instalar.php`, y las tareas periódicas corren con `WEB_SCHEDULER` (ver `App\Support\WebScheduler`). La guía operativa para publicar está en **[PUBLICACION.md](PUBLICACION.md)**. Este documento conserva el diseño original como referencia.
>
> Decisiones finales, con el hosting real (sin SSH, document root fijo en `public_html`):
> - **Estructura (opción C):** código en `/home1/sportplanning/sportplanning` y contenido de `public/` en `public_html`, con `index.php` apuntando a `../sportplanning`.
> - **Paquetes:** se arman en la PC con `tools/build-deploy.ps1`, que incluye `vendor` sin dependencias de desarrollo y `build` compilado, y verifica que no haya `.env`, pruebas ni herramientas de desarrollo.
> - **Comandos:** se corren con cron de una sola vez:
>   - `sportplanning:deploy` (requisitos, APP_KEY generada en el servidor, migraciones, datos base, cachés; repetible);
>   - `sportplanning:create-admin --promote` (promueve una cuenta ya verificada, sin contraseñas por consola).
> - **No hay staging:** sería una segunda base y un subdominio. En su lugar, el paquete se probó localmente con la misma estructura de carpetas y en modo producción (prueba de humo).
> - **Backups:** con JetBackup 5 del hosting. El `mysqldump` desde el scheduler queda descartado porque el hosting no permite ejecutar procesos externos de forma confiable.
> Regla: no se sobrescribe una instalación existente ni se modifica DNS sin autorización expresa del equipo.

## 1. Inspección del hosting

Estado actual verificado desde afuera (2026-12-09): DNS apunta a `104.161.23.61`, SSL Let's Encrypt comodín válido hasta 15/01/2027, el sitio responde 404 y **HTTP no redirige a HTTPS**. Detalle en [ARCHITECTURE.md §1](ARCHITECTURE.md#1-relevamiento-del-hosting).

Para completar el relevamiento (lo hace el equipo, con sus credenciales):

1. En cPanel › *Información general* anotar: versión de MySQL/MariaDB, espacio en disco, límite de inodos, RAM/procesos (CloudLinux “Uso de recursos” si aparece).
2. cPanel › *MultiPHP Manager*: versión de PHP del dominio y versiones disponibles (necesitamos **8.3 o 8.4**).
3. cPanel › *Select PHP Version* / *MultiPHP INI Editor*: extensiones activas.
4. ¿Existen los íconos *Terminal*, *SSH Access*, *Cron Jobs*, *Git Version Control*, *Setup Node.js App*?
5. cPanel › *Domains*: ¿el document root de `sportplanning.com.ar` se puede editar?
6. cPanel › *File Manager*: ¿qué hay dentro de `public_html`? (no borrar nada)
7. Opcional: subir `tools/hosting-check.php` siguiendo las instrucciones del propio archivo y **borrarlo** al terminar.

## 2. Estrategia de despliegue

La aplicación vive **fuera** de `public_html`; solo `public/` queda expuesto.

```
/home/USUARIO/
├── sportplanning/          # código Laravel (app, vendor, storage, .env ...)
│   └── public/             # ← document root del dominio
└── public_html/            # se mantiene intacto o se respalda antes
```

Opciones para el document root, en orden de preferencia:
- **A.** Cambiar el document root del dominio a `sportplanning/public` (cPanel › Domains, si lo permite, o pedido al soporte del proveedor).
- **B.** Con SSH: respaldar `public_html` y reemplazarlo por un enlace simbólico a `sportplanning/public`.
- **C.** Sin SSH ni cambio de document root: copiar el contenido de `public/` dentro de `public_html` y ajustar las dos rutas de `index.php` para que apunten a `../sportplanning`. Funciona, pero cada despliegue requiere copiar `public/` aparte.

Forma de subir el código:
- **Con SSH + Composer**: `git pull` (o *Git Version Control* de cPanel) → `composer install --no-dev --optimize-autoloader`.
- **Sin SSH**: se arma localmente un `.zip` con `vendor/` y `public/build/` ya generados (`composer install --no-dev`, `npm run build`) y se sube por *File Manager*.

## 3. Primera publicación (checklist)

1. **Base de datos** — cPanel › *MySQL Databases*: crear `USUARIO_sportplanning`, crear usuario `USUARIO_sp` con contraseña generada, asignarle *todos los privilegios* sobre esa base (y solo esa).
2. **PHP** — fijar PHP 8.3/8.4 para el dominio y activar las extensiones requeridas.
3. **Archivos** — subir el código a `/home/USUARIO/sportplanning` y resolver el document root (sección 2).
4. **Permisos** — `storage/` y `bootstrap/cache/` escribibles por el usuario (755 directorios / 644 archivos; nunca 777).
5. **`.env`** — crear desde `.env.example` **en el servidor** (nunca se sube por git): `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://sportplanning.com.ar`, datos de BD, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS`. Generar `APP_KEY` con `php artisan key:generate`. Permisos del archivo: 600.
6. **Migraciones** — `php artisan migrate --force` (por Terminal/SSH; sin SSH, mediante un cron de una sola ejecución que se borra después).
7. **Datos base** — `php artisan db:seed --class=ProductionSeeder --force` (disciplinas, roles y permisos; **sin datos de demo**).
8. **Admin inicial** — `php artisan sportplanning:create-admin` (pide email y contraseña de forma interactiva; no queda en ningún archivo).
9. **Enlace de storage** — `php artisan storage:link` (si `symlink` está deshabilitada, se sirve a través de una ruta controlada).
10. **Caché de producción** — `php artisan optimize` (config, rutas, vistas, eventos).
11. **HTTPS** — verificar AutoSSL activo en cPanel › *SSL/TLS Status*. El `.htaccess` de `public/` agrega la redirección HTTP→HTTPS y `www`→raíz (hoy no existe).
12. **Cron** — cPanel › *Cron Jobs*, cada minuto:
    ```
    * * * * * /usr/local/bin/php /home/USUARIO/sportplanning/artisan schedule:run >> /dev/null 2>&1
    ```
    (la ruta exacta del binario de PHP 8.3 se confirma en el hosting, p. ej. `/opt/cpanel/ea-php83/root/usr/bin/php`). El scheduler procesa la cola de correos, libera reservas pendientes vencidas, envía recordatorios y corre el backup diario.
13. **Correo** — con autorización del equipo, agregar en *Zone Editor* los registros DNS que indica Resend al verificar el dominio; luego enviar un correo de prueba.
14. **Pruebas en producción** — ver [TESTING.md](TESTING.md#producción).

## 4. Despliegues siguientes

`php artisan down --secret=...` → actualizar código → `composer install --no-dev -o` → `php artisan migrate --force` → `php artisan optimize` → `php artisan up`. Siempre con backup de la BD previo (cPanel › *Backup* o `mysqldump` del scheduler).

## 5. Backups

- Diario: `mysqldump` comprimido desde el scheduler a `storage/app/backups` (rotación 14 días) + descarga periódica fuera del servidor.
- Antes de cada migración en producción: backup manual.
