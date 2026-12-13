# SportPlanning — Estrategia de pruebas

Herramienta: **PHPUnit 12** (incluido en Laravel; se descartó Pest para no sumar una dependencia) sobre la base MariaDB `sportplanning_test` (no SQLite: los bloqueos `FOR UPDATE` y las FKs compuestas deben probarse en el motor real). Ejecutar con `php artisan test`.

## Sprint 1 — resultado (2026-12-09)

**37 pruebas, 140 aserciones, todas en verde.** Estilo de código verificado con Laravel Pint.

| Archivo | Qué cubre |
|---|---|
| `tests/Feature/Auth/RegistrationTest.php` | registro, email normalizado, hash de contraseña, envío de verificación, validaciones, política de contraseñas, que no se pueda escalar a admin desde el formulario |
| `tests/Feature/Auth/AuthenticationTest.php` | login, `last_login_at`, contraseña incorrecta, cuenta suspendida, **bloqueo tras 5 intentos (429)**, logout, cierre de la sesión de alguien suspendido mientras estaba conectado |
| `tests/Feature/Auth/PasswordResetAndVerificationTest.php` | recuperación de contraseña de punta a punta, token inválido, no revelar emails inexistentes, verificación con enlace firmado, hash incorrecto (403) |
| `tests/Feature/ProfileTest.php` | rutas privadas protegidas, edición de perfil, cambio de email que pide nueva verificación, errores por campo, cambio de contraseña (requiere la actual), disciplinas validadas contra su esquema, cierre de otras sesiones con contraseña |
| `tests/Feature/PlatformAdminTest.php` | 403 para usuarios comunes (también llamando al componente directamente), panel y búsqueda de usuarios, suspender/reactivar con cierre de sesiones, revocación de tokens y auditoría, no auto-suspenderse, auditoría inmodificable, comando de alta del admin, seeders idempotentes, página pública y estado de la API |

Prueba manual en navegador (local): registro → verificación con el enlace del log → panel → perfil (elegir pádel con categoría y posición) → confirmación visual; vista móvil (375 px) del panel.

Cuenta de prueba local creada durante la prueba manual: `jugador.demo@sportplanning.test` / `PruebaLocal2026` (solo existe en la base local).

## Tipos de prueba
- **Unitarias**: generadores de fixture (pares, impares, BYE, potencias de 2), reglas de puntuación (sets, super tie-break, goles), desempates, cálculo de slots y precios.
- **Feature (HTTP/Livewire)**: cada caso de uso por web y por API, incluyendo permisos (403) y aislamiento entre clubes (403/404).
- **Concurrencia**: script que lanza N procesos PHP simultáneos reservando el mismo horario → se espera exactamente 1 éxito y N−1 conflictos 409. Igual para el último cupo de un torneo.
- **Manual**: checklist por sprint, incluyendo móvil.

## Sprint 2 — resultado

**76 pruebas, 345 aserciones, todas en verde** (37 del Sprint 1 + 39 nuevas). Pint sin observaciones.

| Archivo | Qué cubre |
|---|---|
| `tests/Feature/Clubs/ClubLifecycleTest.php` | solicitud de alta (queda pendiente, creador = admin del club), validaciones, slugs únicos y reservados, límite de solicitudes pendientes, aprobación y suspensión por la plataforma con auditoría, un admin de club no puede aprobarse, buscador público (solo activos, filtros por disciplina y ciudad), panel "Mis clubes" |
| `tests/Feature/Clubs/TenantIsolationTest.php` | **aislamiento**: admin del club A recibe 403 en todas las secciones del club B; 404 al pedir una cancha de B por la URL de A; acciones Livewire y de negocio rechazan objetos de otro club; scope global filtra consultas y bloquea guardar registros ajenos; ids bloqueados contra manipulación desde el navegador; miembro quitado pierde acceso; la plataforma puede supervisar |
| `tests/Feature/Clubs/ClubPermissionsTest.php` | admin ve todo; empleado y organizador no pueden crear canchas, gestionar miembros ni configurar, ni siquiera llamando al backend directamente; los roles son por club |
| `tests/Feature/Clubs/FacilityManagementTest.php` | alta de cancha, validaciones (nombre repetido en el club, precio, duración múltiplo del intervalo, disciplina no habilitada), mismo nombre en clubes distintos, grilla semanal con franjas de precio y cierre 24:00, 6 casos de horarios inválidos, imágenes (tamaño mínimo, tipo real, ruta aleatoria, servidas por `/media`, sin path traversal, borrado, máximo 6), borrado lógico, ficha pública |
| `tests/Feature/Clubs/ClubMembersAndSettingsTest.php` | sumar, cambiar rol y quitar miembros; validaciones; el club nunca queda sin administrador; reglas de reserva y política de cancelación; no se puede quitar una disciplina que usa una cancha |

Prueba manual en navegador: alta de club como usuario común → panel con aviso de pendiente → nueva cancha → horarios (copiar lunes a días hábiles) → ingreso como admin de plataforma → aprobación → ficha pública con la cancha y su precio.

Cuenta de administración de prueba (solo base local): `admin.demo@sportplanning.test` / `AdminLocal2026`. El club de prueba se llama "[DEMO] Complejo Norte".

## Sprint 3 — resultado

**108 pruebas, 490 aserciones, todas en verde** (32 nuevas). Las 3 pruebas de concurrencia se corrieron además 3 veces seguidas: siempre en verde.

| Archivo | Qué cubre |
|---|---|
| `tests/Feature/Reservations/AvailabilityTest.php` | turnos según grilla, intervalo, duración y franjas de precio; días cerrados; pasados y anticipación mínima; bloqueos de una cancha y de todo el club; ocupación por superposición; bloqueo temporal vencido que libera el horario |
| `tests/Feature/Reservations/BookingTest.php` | tomar y confirmar; aprobación manual del club; horarios ocupados y superpuestos con distintas duraciones; **la BD rechaza slots duplicados aunque se saltee la validación**; reglas de horario (pasado, anticipación, ventana máxima, fuera de grilla, disciplina); cancha en mantenimiento y club pendiente; usuario sin verificar; vencimiento del bloqueo y comando de liberación; un nuevo bloqueo libera el anterior; no confirmar reservas ajenas; comando de finalizadas; flujo completo del calendario (invitado → login, usuario → confirmar → Mis reservas) |
| `tests/Feature/Reservations/CancellationAndClubManagementTest.php` | cancelación del usuario dentro y fuera de la política; club que no permite cancelar; reservas ajenas; panel del club: cancelar con motivo, reserva manual, horario repetido, validaciones; bloqueos que chocan con reservas y que impiden reservar; cancha con reservas futuras no se borra ni cambia de grilla; **aislamiento** (empleado del club A contra reservas del club B por URL, componente y acción); el organizador no gestiona reservas; ausencias |
| `tests/Feature/Reservations/ConcurrentBookingTest.php` | **8 procesos PHP reales en paralelo** contra MariaDB: el mismo turno (gana 1, 7 conflictos); turnos superpuestos con distinto inicio (gana 1); carrera mixta sin superposiciones resultantes |

Prueba manual en navegador: calendario (elegir día y horario) → confirmación con cuenta regresiva → recarga de la página (el turno guardado se recupera) → confirmar → "Mis reservas" (la cancelación se bloquea por estar a menos de 24 h) → agenda del club con la reserva.

## Sprint 4 — resultado

**146 pruebas, 1137 aserciones, todas en verde** (38 nuevas: 21 unitarias + 17 de funcionalidad).

| Archivo | Qué cubre |
|---|---|
| `tests/Unit/FixtureMathTest.php` | todos contra todos con 2 a 11 participantes (cada cruce una sola vez, nadie juega dos veces por fecha, una fecha libre por participante si son impares), orden de cabezas de serie, BYE para los mejores sembrados, reparto en serpiente, nombres de ronda |
| `tests/Unit/ScoringTest.php` | pádel (sets válidos e inválidos, tie-break, súper tie-break, sets de más, partido sin terminar), vóley (a 25 y decisivo a 15, diferencia de 2), fútbol (empate en grupos, penales en eliminación), básquet sin empates, W.O. |
| `tests/Feature/Tournaments/TournamentSetupAndRegistrationTest.php` | alta desde el panel, validaciones, permisos (empleado y organizador de otro club), máquina de estados, inscripción individual con cupo, cierre y duplicados, parejas con invitación y aceptación, rechazo de invitación que libera a los jugadores, validaciones de compañeros, cancelación del usuario y rechazo del organizador, páginas públicas (borrador 404) |
| `tests/Feature/Tournaments/FixtureAndResultsTest.php` | requisitos para generar, todos contra todos impar con tabla y campeón, desempate por resultado entre sí, eliminación con BYE y cabeza de serie, versiones y correcciones (motivo obligatorio, orden de corrección), marcadores inválidos y permisos, grupos → fase final (1.º contra 2.º), programación que reserva la cancha y cancelación que la libera, edición de cruces en borrador y carga de resultado desde el panel |

Prueba manual en navegador: torneo de demostración "[DEMO] Copa Verano" (fase de grupos + eliminación), página pública con tablas, panel del organizador, carga de un resultado inválido (6-5, rechazado con mensaje) y válido (7-5 6-2, la tabla se actualiza).

## Sprint 5 — resultado

**165 pruebas, 1277 aserciones, todas en verde** (19 nuevas). Además, todas las pruebas anteriores ahora disparan avisos y arman los correos (transporte `array`), así que cada plantilla quedó probada al renderizarse.

| Archivo | Qué cubre |
|---|---|
| `tests/Feature/Notifications/NotificationsTest.php` | reserva → aviso al jugador y al equipo del club con permiso de reservas (no al organizador); cancelación avisa al otro lado; preferencias (sin correo, pero con aviso en la app); entrega real: aviso en la app, `email_logs` en `sent` y correo con código y horario; recordatorio una sola vez y solo para el día siguiente; aprobación del club avisa a sus administradores; torneo: invitación, fixture publicado, horario y resultado a los jugadores (no al autor); campanita y página de avisos (no se puede abrir un aviso ajeno) |
| `tests/Feature/Api/ApiTest.php` | estado y documentación públicos (OpenAPI con esquema Bearer); token: login, credenciales inválidas, cierre de sesión, sin datos sensibles; límite de 5 intentos por minuto (429); cuenta suspendida rechazada, incluso con un token anterior; registro; catálogo (solo clubes activos, filtros, disponibilidad); flujo tomar → confirmar → cancelar, **409 `slot_unavailable`**, no confirmar reservas ajenas; usuario sin verificar (403); **aislamiento** de endpoints de club por club y por rol; torneos (borrador 404, inscripción, duplicado 422, partidos y posiciones solo con fixture publicado, resultado: jugador 403, marcador inválido 422, corrección sin motivo 422) |

Prueba manual en navegador: campanita con contador y desplegable; página `/docs/api` con los grupos en español y autenticación Bearer.

## Sprint 6 — resultado

**175 pruebas, 1348 aserciones, todas en verde** (10 nuevas).

| Archivo | Qué cubre |
|---|---|
| `tests/Feature/Reports/ReportsTest.php` | indicadores con valores **exactos** sobre datos conocidos (reservas, canceladas, ingresos, minutos, ocupación, tasas), **sin mezclar datos de otro club**; series con días en cero, por hora, disciplina, origen e instalación; filtro por disciplina y ausencias; período inválido (más de un año); CSV: BOM, `;`, decimales con coma, cantidad de filas, **protección contra fórmulas** (`=HYPERLINK` → `'=HYPERLINK`), auditoría, tipos desconocidos (404); permisos (empleado sí, organizador no, otro club no); pantalla con filtros y error de fechas; estadísticas y CSV de la plataforma solo para la administración; endpoint de la API con permisos y validación |

Prueba manual en navegador: estadísticas del club (indicadores, 5 gráficos, cambio de disciplina que redibuja los gráficos, sin errores en la consola) y estadísticas de la plataforma.

## Sprint 7 — preparación para producción

**180 pruebas, 1384 aserciones, todas en verde** (5 nuevas, en `tests/Feature/ProductionReadinessTest.php`).

Las nuevas pruebas cubren:
- encabezados de seguridad en la web y en la API;
- chequeo de salud `/up`;
- `sportplanning:deploy --check` no cambia nada;
- promoción de administrador solo para cuentas existentes, activas y verificadas;
- la plantilla `.env.production.example` trae valores seguros y ningún secreto.

**Auditoría de dependencias:**
- `npm audit`: 0 vulnerabilidades.
- `composer audit`: 2 avisos de `laravel/framework` que **no aplican** a la versión instalada (13.46.0):
  - CVE-2026-114508 afecta a versiones anteriores a la 13.27.0;
  - CVE-2025-27515 se corrigió en la 12.1.1 y aparece por un rango mal cargado en la base de avisos (`>=12|<12.1.1`).

**Prueba de humo del paquete:**
1. Se descomprimieron los dos zip en la misma estructura que el hosting (`sportplanning/` + `public_html/`).
2. Se creó un `.env` desde la plantilla de producción.
3. `sportplanning:deploy` sobre una base vacía: generó APP_KEY, migró, cargó los datos base y armó las cachés. Una segunda corrida no rompió nada.
4. Con el sitio servido desde `public_html` en modo producción respondieron 200 `/`, `/clubes`, `/torneos`, `/login`, `/up`, `/api/v1/status`, `/docs/api.json` y `/build/manifest.json`, con los encabezados de seguridad presentes.

**Pendiente, después de publicar** (desde afuera, sobre `https://sportplanning.com.ar`):
- redirecciones HTTP→HTTPS y www→raíz;
- certificado y HSTS;
- páginas principales;
- registro con correo real;
- reserva de punta a punta;
- vista en celular.

## Matriz mínima (del enunciado)
| Área | Casos |
|---|---|
| Autenticación | registro, login, bloqueo por intentos, verificación de email, recuperación de contraseña, permisos por rol |
| Reservas | crear, cancelar (dentro y fuera de política), consultar disponibilidad, reservar horario ocupado, reservas simultáneas, hold vencido, bloqueo de horario |
| Torneos | crear, inscribir individual/pareja, cupos, fecha límite, jugador duplicado, generar fixture (3 formatos), cargar y corregir resultados, posiciones, clasificados, avance en cuadro |
| Administración | acceso de admins, separación de clubes, restricciones de empleados/organizadores |
| API | todos los endpoints: 2xx, 401, 403, 404, 409, 422, 429, paginación, forma del JSON |
| Producción | dominio, HTTPS + redirección, BD, envío de correo real, cron ejecutándose, móviles |

## Registro de errores
Cada error encontrado se documenta acá con: fecha, sprint, descripción, causa, solución y test que lo cubre.

| Fecha | Sprint | Error | Causa | Solución | Test |
|---|---|---|---|---|---|
| 2026-12-09 | 1 | Usuarios recién creados se trataban como suspendidos | El estado por defecto existía solo en la BD, no en el modelo en memoria | `$attributes` por defecto en `User` | `AuthenticationTest`, `ProfileTest` |
| 2026-12-09 | 1 | "Olvidé mi contraseña" revelaba si un email estaba registrado | Comportamiento por defecto de Fortify | Respuesta propia `PasswordResetLinkFailedResponse` | `test_forgot_password_does_not_reveal_unknown_emails` |
| 2026-12-09 | 1 | Error de JavaScript en todas las páginas | `config/app.php` y `config/permission.php` guardados con BOM UTF-8 (PowerShell) que se colaba en cada respuesta | Se quitó el BOM; los archivos se escriben sin BOM | Verificado en navegador |
| 2026-12-09 | 1 | Aparecía el texto "19:30" bajo el menú | Variable `$slot` del inicio pisaba la del layout | Renombrada a `$time` | Verificado en navegador |
| 2026-12-10 | 5 | Un token de una cuenta suspendida seguía funcionando en la API | El middleware de cuenta activa corría antes de identificar al usuario por token | `EnsureUserIsActive` después de `auth:sanctum` en las rutas protegidas | `test_suspended_user_cannot_use_an_existing_token` |
| 2026-12-10 | 5 | El paquete de Resend registraba un webhook público sin secreto | Valor por defecto del paquete | Configuración publicada con `RESEND_ROUTES=false` | `php artisan route:list --path=resend` vacío |
| 2026-12-10 | 5 | Error al publicar el fixture después de conectar los avisos | Faltaba pasar el autor a la transacción | Corregido | `FixtureAndResultsTest` |
| 2026-12-09 | 4 | Error SQL "columna ambigua" al generar la fase final | Consulta con JOIN sin calificar columnas | Columnas calificadas (`standings.*`) | `test_groups_then_knockout` |
| 2026-12-09 | 4 | Cambiar el estado de un torneo con una copia vieja en memoria daba "transición inválida" | La acción decidía sobre el estado en memoria | `refresh()` antes de validar la transición | `FixtureAndResultsTest` |
| 2026-12-09 | 4 | Aparecía la palabra "away" en las tarjetas de partido | Variable `$slot` del bucle pisaba el contenido del componente | Renombrada | Verificado en navegador |
| 2026-12-09 | 4 | El menú superior se partía en dos líneas | Demasiados enlaces | "Mis reservas", "Mis torneos" y "Mi perfil" pasaron al menú del usuario | Verificado en navegador |
| 2026-12-09 | 3 | El contexto del club quedaba fijado si una acción del panel fallaba | Livewire no ejecuta `dehydrate` cuando hay una excepción | Limpieza también en el hook `exception` de `InteractsWithClub` | `test_reservation_management_is_isolated_and_role_based` |
| 2026-12-09 | 3 | Error 500 en el calendario | La variable `$slots` choca con una variable reservada de Livewire 4 | Renombrada a `$timeSlots` | `test_booking_calendar_flow_for_guest_and_user` |
| 2026-12-09 | 3 | La cuenta regresiva mostraba decimales | En Carbon 3 `diffInSeconds` devuelve un número con decimales | Conversión a entero | Verificado en navegador |
| 2026-12-09 | 3 | La fila de fechas ensanchaba la página | Grilla CSS sin `min-w-0` | `min-w-0` en la columna | Verificado en navegador |
| 2026-12-09 | 3 | Al recargar, el usuario perdía de vista su turno guardado | El id del bloqueo temporal solo vivía en el componente | Se recupera el bloqueo vigente al abrir el calendario | Verificado en navegador |
| 2026-12-09 | 3 | (Falso positivo) prueba de concurrencia con 2 ganadores | La prueba asumía superpuestos dos turnos contiguos (09:30–11:00 y 11:00–12:30) | Se corrigió la prueba y se agregó una verificación general de "sin superposiciones" | `ConcurrentBookingTest` |
| 2026-12-09 | 2 | Crear un registro con club en contexto fallaba | El evento `saving` corre antes que `creating`, la verificación de club veía `club_id` vacío | Completar y verificar `club_id` en `saving` | `test_new_records_get_current_club_automatically` |
| 2026-12-09 | 2 | Los errores de validación viejos seguían visibles después de corregir el dato | Livewire conserva el error bag entre requests | `resetErrorBag()` al inicio de cada acción | `test_images_are_validated_stored_and_served` |
| 2026-12-09 | 2 | Un valor de rol/estado inventado desde el navegador daba error 500 | `Enum::from()` lanza excepción | `tryFrom() ?? abort(422)` | revisión de código |
| 2026-12-09 | 1 | Asunto del correo de verificación en inglés | Laravel 13 cambió la clave de traducción | Clave agregada en `lang/es.json` | Revisión del log de correo |

### Verificación en producción (2026-12-10)

- Desde afuera: `/`, `/clubes`, `/torneos`, `/login`, `/register`, `/up`, `/api/v1/status` y `/docs/api` responden 200 por HTTPS, con HSTS y encabezados de seguridad. `http://` redirige a HTTPS. `/.env` da 403. `/instalar.php` da 404 después de usarse.
- Instalador web: probado de punta a punta en una copia con la estructura del hosting (clave incorrecta rechazada, preparación, autoborrado tras promover al administrador) y luego en producción.
- De punta a punta en producción, con el equipo: registro y verificación de email (Resend) → promoción a administrador → solicitud y aprobación de club `[DEMO]` → instalación con horarios → reserva → correo de confirmación recibido.
- Vista móvil: sin desborde horizontal a 320, 375 y 414 px. Se corrigió el botón «Crear cuenta», que quedaba cortado en el encabezado.
