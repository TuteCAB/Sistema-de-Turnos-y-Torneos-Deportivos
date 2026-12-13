# SportPlanning — API REST v1

## Estado (Sprint 5): implementado

Documentación interactiva (OpenAPI 3.1 generado por Scramble): **`/docs/api`** · especificación: **`/docs/api.json`**.

Implementado y probado (`tests/Feature/Api/ApiTest.php`):

| Grupo | Endpoints |
|---|---|
| Autenticación | `POST /auth/register` · `POST /auth/tokens` · `DELETE /auth/tokens/current` |
| Mi cuenta | `GET/PATCH /me` · `PUT /me/notification-preferences` · `GET /me/reservations?scope=upcoming\|history` · `GET /me/registrations` · `GET /me/notifications?unread=1` · `POST /me/notifications/{id}/read` · `POST /me/notifications/read-all` |
| Catálogo | `GET /sports` · `GET /clubs?q=&city=&sport=` · `GET /clubs/{slug}` · `GET /clubs/{slug}/facilities` · `GET /facilities/{id}/availability?date=` |
| Reservas | `POST /reservations` (toma el horario; **409** `slot_unavailable`) · `POST /reservations/{code}/confirm` · `POST /reservations/{code}/cancel` · `GET/POST /clubs/{slug}/reservations` (equipo del club) |
| Torneos | `GET /tournaments?sport=&status=&club=` · `GET /tournaments/{slug}` · `GET /categories/{id}/matches` · `GET /categories/{id}/standings` · `POST /categories/{id}/registrations` · `POST /registrations/{id}/invitation` · `DELETE /registrations/{id}` · `POST /matches/{id}/results` |

Reglas transversales:
- Token Sanctum (`Authorization: Bearer`).
- Límites: 60 pedidos por minuto por usuario; 5 por minuto para obtener tokens o registrarse.
- Las cuentas suspendidas no pueden usar tokens existentes.
- Los controladores solo llaman a las mismas acciones de la web, así que validaciones, permisos por club, aislamiento y protección anti-duplicados son idénticos.

**Quedan solo en la web (panel)**, a propósito para la v1: alta y edición de clubes, canchas, horarios, miembros y bloqueos; creación de torneos y categorías; generación y publicación del fixture; reportes (Sprint 6). Se pueden sumar a la API sin cambiar reglas, porque ya están en acciones reutilizables.

---

> Diseño original del Sprint 0 (referencia). Convenciones generales en [ARCHITECTURE.md §4](ARCHITECTURE.md#4-cómo-funcionará-la-api-rest).

Base: `https://sportplanning.com.ar/api/v1` · JSON · Auth: `Authorization: Bearer <token Sanctum>`.
Leyenda: 🌐 público · 🔑 usuario autenticado · 🏟 miembro del club con permiso · 🛡 admin de plataforma.

## Autenticación
| Método | Ruta | Acceso |
|---|---|---|
| POST | `/auth/register` | 🌐 |
| POST | `/auth/tokens` (login → token) | 🌐 (rate limit) |
| DELETE | `/auth/tokens/current` (logout) | 🔑 |
| POST | `/auth/forgot-password`, `/auth/reset-password` | 🌐 |
| POST | `/auth/email/verification-notification` | 🔑 |

## Usuario actual
`GET/PATCH /me` · `PUT /me/password` · `GET/PUT /me/sport-profiles/{sport}` · `GET /me/reservations` · `GET /me/registrations` · `GET /me/notifications` · `PATCH /me/notifications/{id}` (leída/no leída) · `POST /me/notifications/read-all` — 🔑

## Disciplinas
`GET /sports` 🌐 · `POST/PATCH/DELETE /sports/{sport}` 🛡

## Clubes e instalaciones
| Método | Ruta | Acceso |
|---|---|---|
| GET | `/clubs?sport=&city=&q=&lat=&lng=` | 🌐 (solo activos) |
| GET | `/clubs/{club}` · `/clubs/{club}/facilities` · `/facilities/{facility}` | 🌐 |
| POST | `/clubs` (solicitud de alta) | 🔑 |
| PATCH | `/clubs/{club}` | 🏟 `club.update` |
| PATCH | `/clubs/{club}/status` (aprobar/suspender) | 🛡 |
| POST/PATCH/DELETE | `/clubs/{club}/facilities[/{facility}]` | 🏟 `facilities.manage` |
| GET/PUT | `/facilities/{facility}/schedules` | 🌐 lectura / 🏟 escritura |
| GET/POST/DELETE | `/clubs/{club}/blocks[/{block}]` | 🏟 `reservations.manage` |
| GET/POST/PATCH/DELETE | `/clubs/{club}/members[/{member}]` | 🏟 `members.manage` |

## Disponibilidad y reservas
| Método | Ruta | Acceso | Notas |
|---|---|---|---|
| GET | `/facilities/{facility}/availability?date=2026-12-10&sport=padel` | 🌐 | slots libres/ocupados con precio |
| POST | `/reservations` | 🔑 | crea `pending` con hold; **409** si el horario se ocupó |
| POST | `/reservations/{code}/confirm` | 🔑 dueño | |
| POST | `/reservations/{code}/cancel` | 🔑 dueño (según política) / 🏟 | |
| GET | `/clubs/{club}/reservations?date=&facility=&status=` | 🏟 | paginado |
| POST | `/clubs/{club}/reservations` (manual) | 🏟 | |

## Torneos
| Método | Ruta | Acceso |
|---|---|---|
| GET | `/tournaments?sport=&status=&club=` · `/tournaments/{t}` | 🌐 (publicados) |
| POST/PATCH | `/clubs/{club}/tournaments[/{t}]` | 🏟 `tournaments.manage` |
| POST | `/tournaments/{t}/status` (transición de estado) | 🏟 |
| CRUD | `/tournaments/{t}/categories[/{category}]` | 🏟 |
| POST | `/categories/{category}/registrations` (con compañeros) | 🔑 |
| DELETE | `/registrations/{registration}` | 🔑 dueño / 🏟 |
| PATCH | `/registrations/{registration}` (confirmar, rechazar, seed) | 🏟 |
| POST | `/teams/{team}/invitations/{member}/accept` · `/decline` | 🔑 invitado |

## Fixture, resultados y posiciones
| Método | Ruta | Acceso |
|---|---|---|
| POST | `/categories/{category}/fixture` (generar borrador) | 🏟 |
| POST | `/categories/{category}/fixture/publish` | 🏟 |
| GET | `/categories/{category}/matches?round=&status=` | 🌐 publicado |
| PATCH | `/matches/{match}` (horario, cancha, cruces) | 🏟 — auditado y notificado si ya está publicado |
| POST | `/matches/{match}/results` (carga o corrección con `reason`) | 🏟 |
| GET | `/matches/{match}/results` (historial) | 🏟 |
| GET | `/categories/{category}/standings` | 🌐 |

## Estadísticas y reportes
`GET /clubs/{club}/stats?from=&to=&sport=` 🏟 · `GET /clubs/{club}/reports/{type}?format=csv` 🏟 · `GET /platform/stats` 🛡 · `GET /players/{user}/stats` 🌐 (datos públicos del jugador)

## Ejemplo de error de conflicto
```http
HTTP/1.1 409 Conflict
{ "message": "El horario 18:00–19:30 ya no está disponible.", "code": "slot_unavailable" }
```
