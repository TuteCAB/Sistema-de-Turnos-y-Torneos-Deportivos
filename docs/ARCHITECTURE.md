# SportPlanning — Arquitectura (Sprint 0)

> Estado: **aprobado por el equipo el 2026-12-09**. Proyecto académico: **sin cobros** (precios informativos, ingresos estimados). Pendientes que no bloquean el Sprint 1: datos del hosting (§1.2), organizadores sin club, autorización DNS para Resend.
> Fecha: 2026-12-09.

## 1. Relevamiento del hosting

### 1.1 Lo que se verificó desde afuera (sin credenciales)

| Ítem | Resultado | Cómo se verificó |
|---|---|---|
| DNS `sportplanning.com.ar` | Registro A → `104.161.23.61` | `Resolve-DnsName` |
| DNS `cpanel.sportplanning.com.ar` | A → `104.161.23.61` (misma IP), responde 200 | DNS + `curl` |
| Nameservers | `ns1/ns2.develmax.net`, `corporate.vip21/vip22.noc40.com` (los del proveedor → la zona DNS se edita probablemente desde cPanel › Zone Editor) | `Resolve-DnsName -Type NS` |
| `www.sportplanning.com.ar` | Resuelve y responde (404) | `curl` |
| Certificado SSL | Let's Encrypt **comodín** `*.sportplanning.com.ar` + raíz, válido 17/10/2026 → **15/01/2027** (AutoSSL debería renovarlo) | `openssl s_client` |
| HTTPS | Funciona, soporta HTTP/3 | `curl -I` |
| HTTP → HTTPS | **No redirige**: `http://` devuelve 404 directamente. Hay que agregar la redirección (lo hará el `.htaccess` de la app) | `curl -I` |
| Contenido actual | 404 en `/` → el document root está vacío o sin `index`. **No se asume**: hay que mirar `public_html` antes de subir nada | `curl` |
| Servidor web | Página 404 y cabecera `alt-svc: h3` típicas de **LiteSpeed** (compatible con `.htaccess` de Apache). Inferido, no confirmado | cabeceras |
| Correo | MX → el propio dominio. SPF: `v=spf1 +a +mx +ip4:107.167.93.194 ~all`. Hay una verificación de Google Search Console en TXT | `nslookup` |

### 1.2 Lo que NO se pudo verificar (requiere acceso a cPanel)

No se accedió al cPanel y **no se inventan estos datos**. Para obtenerlos, el equipo puede:
1. Leer el panel lateral “Información general” de cPanel, y
2. Subir temporalmente `tools/hosting-check.php` (ver [DEPLOYMENT.md](DEPLOYMENT.md#1-inspección-del-hosting)) y borrarlo después.

| Dato | Por qué importa | Requisito mínimo |
|---|---|---|
| Versión de PHP (MultiPHP Manager) | Laravel 13 | PHP **≥ 8.3** (ideal 8.4) |
| Extensiones PHP | Laravel / imágenes | `pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, fileinfo, bcmath, curl, intl` (+ `gd` o `imagick` para imágenes) |
| `proc_open`, `symlink`, `exec` habilitadas | Composer, `storage:link`, cola | Deseable. Hay alternativas si están deshabilitadas |
| Acceso SSH / Terminal de cPanel | Composer y `artisan` en el servidor | Deseable. Si no hay, se despliega un paquete armado localmente |
| Composer en el servidor | Instalar dependencias | Opcional (se puede subir `vendor/`) |
| MySQL / MariaDB versión | JSON, CHECK, `FOR UPDATE` | MySQL ≥ 8.0 o MariaDB ≥ 10.6 |
| Cron jobs y frecuencia mínima | Cola de correos, recordatorios, vencimiento de reservas | Idealmente **cada 1 minuto** |
| Límite de disco / inodos / RAM / procesos | Imágenes, logs, colas | — |
| ¿Se puede cambiar el document root del dominio principal? | Laravel debe servir solo `public/` | Si no se puede, hay alternativa (ver DEPLOYMENT) |
| Node.js (Setup Node.js App) | **No es necesario** con esta arquitectura | — |
| Git Version Control de cPanel | Despliegue por git (opcional) | — |

### 1.2.1 Datos verificados en cPanel (2026-12-09, solo lectura)

| Ítem | Valor real | Impacto |
|---|---|---|
| Usuario / home | `sportplanning` / `/home1/sportplanning` | Rutas de despliegue |
| Servidor web | **LiteSpeed** (confirmado: LiteSpeed Web Cache Manager) | `.htaccess` estándar de Laravel funciona |
| PHP disponible | 5.3 … 8.1, **8.2, 8.3, 8.4, 8.5** | ✅ Laravel 13 con PHP 8.4 |
| PHP actual del dominio | **8.1** (hereda el default del sistema) | ⚠️ Cambiar a 8.4 en MultiPHP Manager antes de publicar (con autorización) |
| PHP-FPM | No | Indiferente |
| `open_basedir` | Activado | La app debe vivir dentro de `/home1/sportplanning` (está previsto) |
| Base de datos | **MariaDB 11.4.14** | ✅ JSON, CHECK, FKs compuestas, `FOR UPDATE` |
| Límites | 10 bases, 2 GB de BD, 2 GB de disco, 4 GB de RAM, 100 procesos, 40 procesos de entrada, 249.000 inodos, 2 cuentas FTP | Suficiente para el proyecto. Cuidar el tamaño de `vendor/` e imágenes |
| SSH | **Sin shell** (`noshell`). Puerto configurado 8547, pero la cuenta no tiene shell | ❌ No hay Composer ni `artisan` interactivo en el servidor |
| Terminal de cPanel | No aparece | Igual que arriba |
| Cron Jobs | ✅ Disponible | Scheduler y cola. Hay que comprobar con un cron de prueba que `php artisan` corre bien sin shell |
| Git Version Control | ✅ Disponible | Opción de despliegue (con `.cpanel.yml`) |
| Setup Node.js / Python App | Disponibles | No se usan |
| Document root | `/home1/sportplanning/public_html` (dominio principal) | Probablemente no se puede cambiar desde la UI: se usará la opción C de DEPLOYMENT o se pedirá al soporte |
| Backups | JetBackup 5 | Complementa el backup propio |
| Seguridad | Imunify360, cPGuard, ModSecurity | Ojo con falsos positivos en formularios o en la API; se prueban en staging |

**Consecuencia:** al no haber SSH, el despliegue va a ser un **paquete armado en local** (con `vendor/` y `public/build/`), subido por Administrador de archivos, FTP o Git. Las migraciones se van a correr con un cron de una sola ejecución. Alternativa: pedirle a Develmax que habilite SSH (jailshell).

### 1.3 Entorno local detectado

- **PHP 8.4.28 NTS** instalado con winget (2026-12-09), con `php.ini` propio y las extensiones de Laravel activas. Está antes que `C:\xampp\php` en el PATH del usuario; el PHP 8.2 del XAMPP queda intacto.
- **Composer 2.11.4** en `%LOCALAPPDATA%\ComposerBin`, instalado con el instalador oficial y firma SHA-384 verificada.
- Base de datos local: MariaDB 10.4.32 del XAMPP (`C:\xampp\mysql`). Producción usa 11.4, así que hay que evitar funciones exclusivas de 11.x.
- Node 24 y Git 2.54: OK (Node solo se usa localmente para compilar CSS/JS).

## 2. Decisión de arquitectura

### 2.1 Stack elegido

| Capa | Tecnología | Motivo |
|---|---|---|
| Backend | **Laravel 13** (PHP ≥ 8.3) | PHP corre de forma nativa en cPanel; Laravel trae colas, scheduler, mail, validación, policies, rate limiting, migraciones |
| Base de datos | **MySQL 8 / MariaDB 10.6+** (lo que ofrezca el hosting) | Disponible en todo cPanel; transacciones InnoDB y bloqueos de fila |
| UI | **Blade + Livewire + Alpine.js** | Interfaz dinámica sin una SPA separada; un solo despliegue |
| Estilos | **Tailwind CSS 4** compilado con Vite **en local** | El servidor solo recibe archivos estáticos ya compilados → no necesita Node |
| Autenticación web | **Laravel Fortify** (backend headless) + vistas propias | Registro, login, verificación, reset, rate limiting ya probados; diseño propio |
| Autenticación API | **Laravel Sanctum** (tokens personales) | Liviano, sin servidor OAuth |
| Roles y permisos | **spatie/laravel-permission** con *teams* (`team = club`) | Roles por club reales en BD (tablas Roles/Permissions pedidas) |
| Correo | **Resend** vía `resend/resend-laravel` como *mail transport* | Ver §5 |
| Documentación API | **dedoc/scramble** (OpenAPI 3 generado desde el código) | La documentación no se desincroniza del código |
| Gráficos | **Chart.js** | Liviano, sin backend extra |
| Tests | **PHPUnit 12** (incluido en Laravel) contra MariaDB de pruebas | La concurrencia solo se puede probar en el motor real |

**Versiones instaladas en el Sprint 1:** Laravel 13.46, Livewire 4.4, Fortify 1.45, Sanctum 4.5, spatie/laravel-permission 8.6 (modo *teams* con `club_id`), Tailwind 4, Vite 8. Las fuentes (Inter y Barlow Condensed) se descargan al compilar y se sirven desde el propio dominio. El doble factor y las passkeys de Fortify quedan desactivados en la v1.

Dependencias **descartadas a propósito**: Laravel Reverb/Pusher (websockets: no corren en hosting compartido y Pusher tiene costo), Redis (no suele estar en cPanel), Inertia/React/Next.js (requerirían Node en el servidor o duplicar la capa de presentación sin beneficio real para este alcance).

### 2.2 Por qué esta arquitectura (justificación)

1. **Un solo monolito modular** (web + API en la misma app Laravel). Un hosting compartido con cPanel ejecuta bien *una* app PHP; dos servicios (backend + frontend Node) agregan costo, complejidad de CORS/autenticación y un proceso Node persistente que el plan puede no permitir.
2. **La lógica de negocio vive una sola vez**, en clases `Actions`/`Services`. Los componentes Livewire y los controladores de la API son adaptadores delgados que llaman a las mismas clases (requisito “no duplicar lógica”).
3. **Livewire** da la experiencia dinámica pedida (calendario, filtros, polling de notificaciones) sin construir y mantener una SPA.
4. **Todo lo asincrónico se resuelve con cron + cola en base de datos**, que es lo único garantizado en cPanel.

### 2.3 Por qué es compatible con cPanel

- Solo requiere **PHP + MySQL + cron**, que son el núcleo de cualquier plan cPanel.
- No requiere procesos residentes: la cola (`QUEUE_CONNECTION=database`) se vacía desde el scheduler (`schedule:run` por cron) con `queue:work --stop-when-empty --max-time=50`, sin `supervisor`.
- No requiere Node en el servidor: los assets se compilan en local/CI (`npm run build`) y se suben en `public/build`.
- Sesiones, caché y cola en base de datos (`SESSION_DRIVER=database`, `CACHE_STORE=database`): no se necesita Redis.
- LiteSpeed interpreta el `.htaccess` estándar de Laravel (rewrite + redirección HTTPS).
- Tiempo real: como no hay websockets, se usa **polling** de Livewire (`wire:poll`, p. ej. cada 15–30 s) para notificaciones y disponibilidad, que es lo que el enunciado pide como alternativa.
- Si no hubiera SSH ni Composer, se sube un paquete ya armado (con `vendor/` y `public/build/`) y las migraciones se corren con un comando protegido o vía cron de un solo uso (detallado en DEPLOYMENT.md).

## 3. Estructura de carpetas

```
sportplanning/
├── app/
│   ├── Actions/            # Casos de uso: CreateReservation, CancelReservation, RegisterTeam, GenerateFixture...
│   ├── Domain/
│   │   ├── Booking/        # AvailabilityService, SlotCalculator, CancellationPolicy
│   │   ├── Tournaments/    # Fixture generators, StandingsCalculator, Tiebreakers
│   │   └── Scoring/        # ScoringRule (interfaz) + SetsScoring, GoalsScoring, PointsScoring
│   ├── Enums/              # ReservationStatus, TournamentStatus, MatchStatus...
│   ├── Http/
│   │   ├── Controllers/Api/V1/
│   │   ├── Middleware/     # ResolveCurrentClub, EnsureClubMember
│   │   ├── Requests/       # Form Requests (validación compartida web/API)
│   │   └── Resources/      # API Resources (forma de las respuestas JSON)
│   ├── Livewire/           # Public/, Player/, Club/, Platform/
│   ├── Mail/               # Mailables (plantillas Markdown/Blade)
│   ├── Models/  (+ Concerns/BelongsToClub.php)
│   ├── Notifications/      # canal mail + database
│   ├── Policies/
│   └── Support/Tenancy/    # CurrentClub (contexto del tenant)
├── database/{migrations,seeders,factories}
├── resources/{views,css,js}
├── routes/{web.php,api.php,console.php}
├── tests/{Feature,Unit,Concurrency}
├── tools/hosting-check.php # diagnóstico temporal del hosting (no se despliega)
└── docs/
```

## 4. Cómo funcionará la API REST

- Prefijo **`/api/v1/`**, definido en `routes/api.php`. Una versión nueva (`v2`) convive sin romper clientes.
- **Autenticación**: `POST /api/v1/auth/tokens` (email + contraseña, con rate limit) devuelve un token Sanctum con *abilities* (p. ej. `reservations:write`). Endpoints públicos (listado de clubes, torneos publicados, fixtures publicados) no requieren token.
- **Autorización**: cada endpoint pasa por la misma **Policy** que la web y por el *scope* de club (§7). Un token de un admin del club A no puede leer nada del club B: la consulta ni siquiera lo devuelve (404).
- **Validación**: los mismos `FormRequest` que usa la web; un 422 devuelve los errores por campo.
- **Respuestas consistentes**:
  ```json
  { "data": { ... }, "meta": { "current_page": 1, "per_page": 20, "total": 134 }, "links": { ... } }
  { "message": "El horario ya no está disponible.", "code": "slot_unavailable", "errors": { ... } }
  ```
- **Códigos HTTP**: 200/201/204, 401 (sin token), 403 (sin permiso), 404 (inexistente o de otro club), 409 (conflicto de reserva), 422 (validación), 429 (rate limit).
- **Paginación** en todo listado (`?page=&per_page=`, máximo 100), filtros explícitos (`?sport=padel&date=2026-12-10`).
- **Rate limiting** por token/IP (`throttle:api`).
- **Documentación**: Scramble genera OpenAPI 3 en `/docs/api` (UI) y `/docs/api.json`. Ver [API.md](API.md).
- Los datos privados (email, teléfono de otros usuarios) nunca se incluyen en Resources públicos.

## 4.1 Estadísticas y reportes (Sprint 6)

- **Cálculo:** `App\Domain\Reports\ClubStats` y `PlatformStats` calculan todo con consultas agregadas sobre las tablas reales, sin tablas de resumen. `Period` valida el rango: presets o personalizado, máximo un año.
- **Definiciones**, iguales en pantalla, CSV y API:
  - **reservas efectivas:** todas menos canceladas y bloqueos temporales;
  - **ingresos estimados:** reservas confirmadas y finalizadas;
  - **ocupación:** minutos reservados sobre minutos de apertura según la grilla.
- **Pantallas:**
  - pestaña **Estadísticas** del club, con permiso `reports.view` (administrador y empleado; el organizador no);
  - `/admin/estadisticas`, solo para la plataforma.
- **Filtros** en la URL: período (presets o personalizado) y disciplina.
- **Gráficos:** Chart.js, con la importación mínima de módulos (`resources/js/charts.js`).
  - Sigue la guía de visualización: una sola serie por gráfico y nunca dos ejes; el azul de la marca validado contra el fondo; líneas de 2 px y barras con punta redondeada.
  - Siempre hay tooltip y una vista "Ver como tabla".
- **Reportes:** interfaz `Report` (título, columnas, filas) más un exportador.
  - Hoy existe `CsvExporter`: UTF-8 con BOM, separador `;`, decimales con coma y protección contra inyección de fórmulas.
  - **Para PDF** se agrega un `PdfExporter` que recibe el mismo `Report`, sin cambiar los reportes.
  - Cada descarga queda en `audit_logs` (`report.exported`).
- **API:** `GET /api/v1/clubs/{club}/stats` devuelve el mismo resumen.

## 5. Cómo se implementará Resend

- Paquete oficial `resend/resend-laravel`, que registra Resend como **transporte de Laravel Mail** (`MAIL_MAILER=resend`).
- Todo el código envía correo con `Mailable`/`Notification` de Laravel, **nunca** llamando a Resend directamente. Cambiar de proveedor = cambiar `MAIL_MAILER` (p. ej. a `smtp` del propio hosting) sin tocar código. Esto cumple “servicio independiente y reemplazable”.
- `RESEND_API_KEY` solo en `.env` del servidor (nunca en el repo ni en el frontend).
- Todos los correos se envían **en cola** (`ShouldQueue`), así un fallo o una demora de Resend no rompe la reserva del usuario; los reintentos son automáticos (3 intentos con backoff).
- **EmailLogs**: un listener de los eventos `MessageSending`/`MessageSent` y de fallos de jobs guarda destinatario, plantilla, estado, `provider_message_id` y error. (Opcional en Sprint 5: webhook de Resend para estados *delivered/bounced*, firmado y verificado.)
- **Plantillas**: Mailables con Blade/Markdown y un tema propio (logo, colores de marca), con versión en texto plano.
- **Implementación real (Sprint 5):**
  - `App\Notifications\SportNotification` es la base de los 12 avisos:
    - siempre crea un aviso en la app (canal `database`, inmediato);
    - envía el correo en cola (`ShouldQueue`, 3 intentos, `afterCommit`), salvo que el usuario haya apagado esa categoría (`users.notification_preferences`).
  - `App\Listeners\LogOutgoingEmail` registra cada correo en `email_logs` (`sending` → `sent`, con el id de Resend). El fallo final se marca en `failed()`.
  - El webhook del paquete de Resend quedó **desactivado** (`RESEND_ROUTES=false` por defecto): sin un secreto configurado sería un punto de entrada abierto.
  - Campanita con `wire:poll.30s`; página `/avisos` con historial y preferencias.
  - Tareas programadas:
    - `reservations:send-reminders`, cada hora: recordatorio 20 a 28 h antes, una sola vez por reserva;
    - `queue:work --stop-when-empty`, cada minuto: el hosting no permite procesos permanentes.
- **Dominio verificado (2026-12-10):** se agregaron en el Zone Editor de cPanel tres registros nuevos, sin tocar los existentes:
  - TXT `resend._domainkey` (DKIM);
  - CNAME `send` → `send.forge.rmta.net`;
  - CNAME `rsend` → `rsend-sae1.forge.rmta.net`.

  Envío probado desde `no-reply@sportplanning.com.ar` a dos casillas externas.
- **Dominio de envío**: hay que verificar el dominio en Resend agregando registros DNS (DKIM `resend._domainkey`, y MX/SPF en el subdominio de retorno, p. ej. `send.sportplanning.com.ar`). Esto **no** pisa el SPF actual del dominio raíz, pero **requiere autorización expresa del equipo** porque modifica la zona DNS.
- Remitente propuesto: `SportPlanning <no-reply@sportplanning.com.ar>`.
- En desarrollo: `MAIL_MAILER=log` (o Mailpit), así nunca se envían correos reales desde local.

## 6. Cómo se garantiza que no existan reservas duplicadas

Tres capas, de la más blanda a la definitiva:

1. **Validación en el servidor** (`AvailabilityService`): el horario está dentro de la grilla de apertura, no hay bloqueo (`facility_blocks`), respeta duración y anticipación máxima. Nunca se confía en lo que muestra el calendario.
2. **Transacción con bloqueo pesimista**: `CreateReservation` abre una transacción y hace `SELECT ... FOR UPDATE` sobre la fila de la instalación. Dos pedidos simultáneos para la misma cancha quedan **serializados**: el segundo espera, vuelve a validar y encuentra el horario ocupado.
3. **Restricción única en la base de datos** (la garantía final, aun ante un bug en el código):
   - Cada reserva ocupa “slots” de la granularidad de la cancha (p. ej. 30 min) en la tabla `reservation_slots` con **clave primaria `(facility_id, slot_start)`**.
   - Un turno de 90 min = 3 filas. Si otra reserva se solapa aunque sea en un slot, el `INSERT` falla por clave duplicada → se responde **409 “El horario ya no está disponible”**.
   - Esto resuelve el problema clásico de que un `UNIQUE(facility_id, start_time)` no detecta solapamientos con duraciones distintas (ej. 18:00–19:30 vs 19:00–20:00).
   - Al cancelar, se borran los slots de esa reserva (la reserva queda en el historial con estado `cancelled`).

**Bloqueo temporal (hold)**: al elegir un horario se crea la reserva en estado `pending` con `hold_expires_at = now + N min` (configurable por club, p. ej. 10). Los slots quedan tomados mientras el usuario confirma. Los holds vencidos se liberan (a) por el scheduler cada minuto y (b) de forma “perezosa” dentro de la transacción de reserva, así funcionan aunque el cron corra cada 5–15 min.

**Disponibilidad dinámica**: el calendario se recalcula en cada interacción y con `wire:poll`; si el horario se ocupó entre que se mostró y se confirmó, la capa 2/3 lo rechaza con un mensaje claro.

**Estados**: `pending → confirmed → completed`, `pending|confirmed → cancelled`. “Disponible” no es un estado guardado: es la *ausencia* de slots ocupados (evita millones de filas vacías). Se agrega `no_show` opcional para estadísticas.

**Prueba obligatoria**: un test de concurrencia que lanza N procesos PHP en paralelo contra MySQL/MariaDB reservando el mismo horario y verifica que exactamente 1 tiene éxito.

**Implementación real (Sprint 3):**
- `App\Domain\Booking\AvailabilityService` calcula los turnos a partir de la grilla, los bloqueos y las reservas vigentes, y valida un turno puntual (`assertBookable`). Es la única fuente de verdad: la usan el calendario, el panel del club y las acciones.
- `App\Actions\Reservations\ReservationLedger` aplica las capas 2 y 3:
  - `withLockedFacility()` abre la transacción, hace `SELECT … FOR UPDATE` de la cancha y libera los bloqueos temporales vencidos;
  - `occupy()` inserta los slots y traduce el error de clave duplicada (1062) en "El horario ya no está disponible".
- La ocupación se calcula por **superposición de intervalos** (no por coincidencia exacta de slots). Además, no se permite cambiar la duración ni el intervalo de una cancha con reservas futuras, para que la clave de slots siga siendo coherente.
- `tests/Feature/Reservations/ConcurrentBookingTest.php` lanza 8 procesos PHP reales con una barrera de tiempo. Resultado: siempre 1 éxito y 7 conflictos, sin reservas superpuestas.
- Tareas programadas (`routes/console.php`):
  - `reservations:release-expired`, cada minuto;
  - `reservations:complete-past`, cada 15 minutos.

  Si el cron del hosting corre con menos frecuencia, la liberación igual ocurre dentro de cada transacción de reserva.

## 7. Cómo se aíslan los datos de cada club (multi-tenancy)

Modelo: **base de datos única, esquema compartido, columna `club_id`** en toda tabla que pertenece a un club. Es lo que corresponde a un hosting compartido (no se pueden crear bases por club dinámicamente) y permite que un usuario participe en varios clubes.

Capas de aislamiento, todas en el backend:

1. **Contexto de tenant**: en el panel de club las rutas son `/panel/{club:slug}/...`. El middleware `ResolveCurrentClub` carga el club y `EnsureClubMember` verifica que el usuario sea miembro activo con un rol en ese club (spatie *teams*: `setPermissionsTeamId($club->id)`). Si no, 403.
2. **Global scope** (`BelongsToClub` trait): los modelos con `club_id` filtran automáticamente por el club actual cuando hay contexto de tenant, y completan `club_id` al crear. Se vuelve imposible “olvidarse” del `where club_id`.
3. **Policies** por modelo: cada acción (`view`, `update`, `cancel`, `recordResult`...) verifica pertenencia + permiso. Se aplican igual en Livewire y en la API.
4. **Route model binding con scope** (`->scopeBindings()`): `/panel/club-a/reservas/123` devuelve 404 si la reserva 123 es del club B.
5. **Integridad en la BD**: FKs compuestas, p. ej. `reservations(facility_id, club_id) → facilities(id, club_id)`, para que nunca exista una reserva del club A sobre una cancha del club B.
6. **Datos personales**: un club ve de un usuario solo lo necesario para sus reservas/inscripciones (nombre, contacto), nunca sus reservas en otros clubes.
7. **Tests de aislamiento** en cada sprint: admin del club A intentando leer/editar recursos del club B, por web y por API → 403/404.

**Implementación real (Sprint 2):**
- `App\Http\Middleware\EnsureClubAccess` hace los pasos 1 y 2: autoriza con `ClubPolicy::view` y fija `App\Support\Tenancy\CurrentClub`, que además setea el "team" de spatie.
- Las peticiones de actualización de Livewire no pasan por el middleware de la ruta. Por eso el trait `App\Livewire\Concerns\InteractsWithClub` vuelve a verificar la pertenencia y fija el contexto en cada `mount`/`hydrate`, y lo limpia en `dehydrate`. Los ids sensibles de los componentes son `#[Locked]`.
- `App\Models\Concerns\BelongsToClub` aplica el global scope, completa `club_id` y bloquea el guardado de registros de otro club.
- Además, los componentes y las acciones nunca confían solo en el scope: consultan siempre a través de `$club->facilities()` y las acciones (`app/Actions/...`) reciben el club y el usuario explícitamente y autorizan con la policy.

El **administrador de plataforma** (`users.is_platform_admin`) es el único que cruza clubes, vía `Gate::before`, y sus acciones quedan en `audit_logs`.

### Roles

| Rol | Alcance | Ejemplos de permisos |
|---|---|---|
| Admin de plataforma | Global | aprobar/suspender clubes, disciplinas, parámetros globales, reportes generales |
| `club_admin` | Por club | todo el club, empleados y permisos |
| `club_staff` (empleado) | Por club | reservas manuales, confirmar/cancelar, bloquear horarios |
| `organizer` | Por club | torneos, inscripciones, fixture, resultados |
| Jugador | Cualquier usuario verificado | reservar, inscribirse, ver resultados (no requiere rol) |

Un usuario puede tener roles distintos en clubes distintos.

## 8. Disciplinas extensibles y puntuación

- Tabla `sports` con `scoring_type` (`sets`, `goals`, `points`) y `scoring_config` JSON (p. ej. pádel: `best_of: 3`, `games_per_set: 6`, `tiebreak_at: 6`, `final_set: "super_tiebreak"`, `super_tiebreak_to: 10`).
- Cada `scoring_type` es una clase que implementa `ScoringRule` (validar marcador, determinar ganador, aportar estadísticas a la tabla). Agregar un deporte nuevo = una fila en `sports` (si usa un tipo existente) o una clase nueva (si su puntuación es distinta). No se toca el resto.
- `profile_schema` JSON en `sports` define los campos opcionales del perfil deportivo (pádel: nivel, posición drive/revés, mano). Se guardan en `user_sport_profiles.attributes` y se validan contra el esquema.

## 9. Torneos: generación de fixtures

- **Todos contra todos**: método del círculo; con cantidad impar se agrega un BYE (descanso) por fecha. *n* participantes → *n−1* fechas (*n* par) o *n* fechas (*n* impar).
- **Grupos**: distribución en “serpiente” según cabezas de serie (o aleatoria con semilla registrada), round robin dentro de cada grupo, tabla, y clasificación de los *k* primeros a la fase siguiente.
- **Eliminación directa**: cuadro a la potencia de 2 siguiente; los BYE se asignan a los mejores sembrados y avanzan automáticamente. Cada partido conoce `next_match_id` y a qué lado avanza el ganador.
- El fixture se genera en **borrador**; el organizador puede editar horarios, canchas y cruces; al **publicar** queda registrado y cualquier cambio posterior genera `audit_log` + notificación a los afectados.
- Si se asigna cancha y horario a un partido, se crea una reserva interna del club → el partido **ocupa la cancha** en el sistema de turnos (sin doble reserva).
- **Implementación real (Sprint 4):**
  - `App\Domain\Tournaments\FixtureMath`: algoritmos puros, con pruebas unitarias.
  - `App\Actions\Tournaments\FixtureBuilder`: borrador → edición → publicación, fase final desde los grupos y programación con cancha.
  - `App\Domain\Scoring\*`: reglas `SetsScoring` (pádel y tenis por games, vóley por puntos) y `SingleScoreScoring` (goles con penales en eliminación, puntos sin empate). `ScoringRegistry` elige la regla según `sports.scoring_type`.
  - `App\Domain\Tournaments\StandingsCalculator`: recalcula las tablas desde cero con desempates configurables. El "resultado entre sí" se aplica solo en empates de dos.
  - `App\Actions\Tournaments\RecordResult`: versiona los resultados, avanza a los ganadores y no permite corregir si el partido siguiente ya tiene resultado.
- Decisiones del sprint:
  - No hay partido por el tercer puesto.
  - En la fase final se cruzan los 1.º de grupo contra los 2.º.
  - Solo se editan los cruces de la 1.ª ronda del cuadro, y solo en borrador; los grupos se regeneran.
  - Los cambios sobre un fixture publicado quedan en `audit_logs` (`match.rescheduled`); el aviso por correo llega en el Sprint 5.
- **Resultados versionados**: `match_results` guarda cada carga/corrección (versión, quién, motivo). Las tablas `standings` son derivadas y se recalculan desde los resultados vigentes. Los criterios de desempate son una lista ordenada configurable por torneo (puntos, diferencia de sets, diferencia de games, enfrentamiento directo, sorteo).

## 10. Seguridad (resumen)

Contraseñas con bcrypt/argon2 (Laravel), CSRF en toda la web, Eloquent/consultas parametrizadas (SQL injection), escape automático de Blade (XSS), rate limit en login/registro/reset/API, validación de archivos (mime real, tamaño, dimensiones, almacenados fuera de rutas ejecutables con nombre aleatorio), cookies `Secure`/`HttpOnly`/`SameSite=Lax`, HSTS (el hosting ya lo envía), `APP_DEBUG=false` en producción, `.env` fuera del repo y fuera del document root, auditoría de acciones sensibles, backups diarios de la BD (cron + `mysqldump` o backups de cPanel).

## 11. Entornos

| Entorno | Dónde | BD | Correo |
|---|---|---|---|
| `local` | PC de cada desarrollador | MariaDB/MySQL local | `log` |
| `testing` | Local/CI | BD `sportplanning_test` separada | `array` |
| `staging` | Subdominio, p. ej. `staging.sportplanning.com.ar` (el certificado comodín ya lo cubre) | BD separada | Resend con dominio verificado, solo direcciones de prueba |
| `production` | `https://sportplanning.com.ar` | BD de producción | Resend |

Ver [ENVIRONMENT.md](ENVIRONMENT.md) y [DEPLOYMENT.md](DEPLOYMENT.md).
