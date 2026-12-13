# Publicar SportPlanning en sportplanning.com.ar — guía paso a paso

Tiempo estimado: 20–30 minutos. Seguí los pasos **en orden**. Si algo no coincide con lo que dice acá, **pará y avisá** (con una captura) antes de seguir.

**Reglas:**
- Ninguna contraseña ni clave se pega en el chat; van solo en cPanel o en el archivo `.env` del servidor.
- No se borra nada que ya exista en el hosting sin revisarlo antes.

Archivos que vas a subir (ya generados): carpeta `C:\FACULTAD\Laboratorio III\SportPlanning\deploy\`
- `sportplanning-app.zip` (≈16 MB): la aplicación.
- `sportplanning-public.zip` (≈0,4 MB): la parte pública que va en `public_html`.

> Si hubo cambios en el código desde que se generaron, regeneralos con:
> `powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1`

---

## Paso 1 · Revisar qué hay en `public_html` (no borrar nada)

1. cPanel → **Administrador de archivos** (File Manager).
2. Arriba a la derecha, **Configuración** → tildá **Mostrar archivos ocultos (dotfiles)** → Guardar.
3. Abrí la carpeta `public_html`.

**Qué esperar:** vacía, o solo `cgi-bin` y/o `.well-known`. En ese caso seguí.
**Si hay otros archivos** (`index.html`, `wp-config.php`, carpetas de otro sitio…): **pará**, sacá una captura y avisá. No se sobrescribe una instalación existente sin revisarla.

## Paso 2 · Pasar el dominio a PHP 8.4

1. cPanel → **MultiPHP Manager**.
2. Tildá `sportplanning.com.ar` → en el desplegable de la derecha elegí **PHP 8.4** → **Aplicar**.
3. Si existe el ícono **Select PHP Version** (CloudLinux), verificá que estén activas: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`. Si no existe el ícono, no hagas nada: el paso 8 lo verifica solo.

## Paso 3 · Crear la base de datos

1. cPanel → **Bases de datos MySQL** (MySQL Databases).
2. **Crear una nueva base de datos:** escribí `app` → Crear. Queda `sportplanning_app`.
3. **Agregar nuevo usuario:** nombre `app` (queda `sportplanning_app`). En contraseña usá **Generador de contraseñas**, copiala y **guardala en un lugar seguro** (la necesitás en el paso 6) → Crear usuario.
4. **Agregar usuario a la base:** usuario `sportplanning_app`, base `sportplanning_app` → Agregar → tildá **TODOS LOS PRIVILEGIOS** → Hacer cambios.

> Si cPanel les pone otro prefijo o nombre, anotá los nombres exactos: van en el paso 6.

## Paso 4 · Crear la clave de Resend de producción

1. resend.com → **API Keys** → **Create API Key**.
2. Nombre `sportplanning-produccion` · Permiso **Sending access** · Dominio **sportplanning.com.ar** (ahora sí aparece, porque está verificado).
3. Copiala y guardala junto a la contraseña del paso 3. Se muestra una sola vez.

## Paso 5 · Subir la aplicación

1. En el Administrador de archivos, entrá a la carpeta principal de la cuenta: **`/home1/sportplanning`** (la que contiene a `public_html`; botón **Inicio**/Home).
2. **Cargar** (Upload) → elegí `sportplanning-app.zip` → esperá que llegue al 100 % → volvé.
3. Clic derecho sobre `sportplanning-app.zip` → **Extraer** → destino `/home1/sportplanning` → Extraer.
4. Tiene que aparecer la carpeta **`sportplanning`** al lado de `public_html`.
5. Borrá `sportplanning-app.zip` (ya no hace falta).

## Paso 6 · Crear el archivo `.env` del servidor

1. Entrá a `/home1/sportplanning/sportplanning`.
2. Clic derecho en **`.env.production.example`** → **Copiar** → nombre del destino: `/home1/sportplanning/sportplanning/.env` → Copiar.
3. Clic derecho en **`.env`** → **Editar** (Edit) → Editar.
4. Cambiá solo estas dos líneas:
   - `DB_PASSWORD=COMPLETAR` → la contraseña del paso 3 (sin espacios ni comillas).
   - `RESEND_API_KEY=COMPLETAR` → la clave del paso 4.
   - Si en el paso 3 los nombres quedaron distintos, corregí también `DB_DATABASE` y `DB_USERNAME`.
5. **No completes `APP_KEY`**: se genera sola en el paso 8.
6. **Guardar cambios**. Después, clic derecho en `.env` → **Cambiar permisos** → `600` (solo lectura/escritura del dueño).

## Paso 7 · Subir la parte pública

Solo si el paso 1 dio OK.

1. Entrá a `public_html`.
2. **Cargar** → `sportplanning-public.zip` → al 100 % → volvé.
3. Clic derecho → **Extraer** → destino `/home1/sportplanning/public_html`.
4. Deben quedar `index.php`, `.htaccess`, `build/`, `favicon.ico`, `favicon.svg`, `robots.txt`.
5. Borrá `sportplanning-public.zip`.


## Paso 8 · Preparar la aplicación (instalador web)

El hosting no tiene consola y su firewall rechaza crear tareas de cron ("AJAX Error"), así que la preparación se hace desde el navegador con `instalar.php`, protegido con la contraseña de la base de datos.

1. Abrí **https://sportplanning.com.ar/instalar.php**.
2. En **Paso A · Preparar el sitio**, escribí la contraseña de la base de datos (la del paso 3) → **Preparar el sitio**. Tarda unos segundos.
3. Tiene que aparecer **✅ Listo** con una lista de líneas `OK` que termina en `OK  Despliegue terminado`.

Esto:
- deja los permisos en 755 (carpetas) / 644 (archivos) / 600 (`.env`);
- genera la clave interna, crea las tablas, carga los datos base y arma las cachés;
- ajusta el `.env` para funcionar **sin cron**: correos en el momento (`QUEUE_CONNECTION=sync`) y tareas periódicas disparadas por las visitas al sitio (`WEB_SCHEDULER=true`).

Se puede repetir sin romper nada. **Si dice ❌:** la línea `ERROR` explica qué falta. Tras 10 contraseñas erróneas se bloquea; para destrabarlo, borrá `sportplanning/storage/app/instalar-intentos`.

## Paso 9 · Tareas periódicas

No hace falta cron: con `WEB_SCHEDULER=true`, las tareas (liberar horarios no confirmados, finalizar turnos pasados, recordatorios del día anterior) corren al terminar las visitas al sitio, como máximo una vez por minuto, sin demorar a quien visita.

> Si algún día el hosting permite crons, se puede volver al cron clásico (`artisan schedule:run` cada minuto) y poner `WEB_SCHEDULER=false` y `QUEUE_CONNECTION=database` en el `.env`.

## Paso 10 · Crear tu cuenta y hacerte administrador

1. Abrí **https://sportplanning.com.ar** → **Crear cuenta** con tu email → verificá el email con el correo que llega (puede caer en Spam).
2. Volvé a **https://sportplanning.com.ar/instalar.php** → **Paso B · Hacerme administrador** → tu email + la contraseña de la base → **Hacerme administrador**.
3. Al terminar bien, **el instalador se borra solo**. Recargá el sitio: tiene que aparecer **Administración** en el menú.

## Paso 11 · Avisar

Avisá "publicado". A partir de ahí se hacen las verificaciones de producción desde afuera (HTTPS, redirecciones, encabezados de seguridad, páginas, API, correos y vista en celular) y se corrige lo que aparezca.

---

## Si algo sale mal

| Síntoma | Qué revisar |
|---|---|
| Página en blanco o "500" | `sportplanning/storage/logs/laravel-AAAA-MM-DD.log` (última línea) y que el paso 8 haya terminado OK |
| "403 Forbidden" | que `index.php` y `.htaccess` estén dentro de `public_html` (paso 7) |
| Se ve sin estilos | que exista `public_html/build/` (paso 7) |
| Error de base de datos | `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` del `.env` (paso 6) y los privilegios (paso 3) |
| No llegan correos | `RESEND_API_KEY` y `QUEUE_CONNECTION=sync` en el `.env` (paso 8) |

## Actualizaciones futuras

1. En la PC: `powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1`.
2. Backup de la base (cPanel → JetBackup o **Copia de seguridad**).
3. Subir y extraer `sportplanning-app.zip` en `/home1/sportplanning` (**reemplaza el código, no toca el `.env` ni `storage/`**), y `sportplanning-public.zip` en `public_html`.
4. Extraer el zip público reemplaza el `.htaccess`: en **MultiPHP Manager** pasar a PHP 8.3 → Aplicar y otra vez a 8.4 → Aplicar, para que cPanel vuelva a agregar su línea de PHP 8.4.
5. Repetir el paso 8 (`instalar.php` vuelve con el zip público) y, al terminar, borrar `public_html/instalar.php`.
