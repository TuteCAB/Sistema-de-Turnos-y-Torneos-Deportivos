# SportPlanning — Modelo de datos (Sprint 0)

> Motor: MySQL 8 / MariaDB 10.6+ (InnoDB, `utf8mb4_unicode_ci`). Zona horaria de la app: `America/Argentina/Buenos_Aires`.
> Convenciones: PK `id BIGINT UNSIGNED`, `created_at`/`updated_at` en todas las tablas de negocio, `deleted_at` (soft delete) donde se indica, montos `DECIMAL(10,2)` + `currency CHAR(3)` (default `ARS`). Enums como `VARCHAR` validados por `enum` de PHP (más fáciles de migrar que `ENUM` de MySQL).

## 1. Diagrama entidad-relación (simplificado)

```mermaid
erDiagram
    users ||--o{ club_members : "pertenece"
    clubs ||--o{ club_members : "tiene"
    clubs ||--o{ facilities : "tiene"
    clubs }o--o{ sports : "club_sports"
    facilities }o--o{ sports : "facility_sports"
    facilities ||--o{ facility_schedules : "horarios"
    facilities ||--o{ facility_blocks : "bloqueos"
    facilities ||--o{ reservations : ""
    reservations ||--|{ reservation_slots : "ocupa"
    users ||--o{ reservations : "reserva"
    users ||--o{ user_sport_profiles : ""
    clubs ||--o{ tournaments : "organiza"
    tournaments ||--|{ tournament_categories : ""
    tournament_categories ||--o{ tournament_registrations : ""
    teams ||--o{ tournament_registrations : "se inscribe"
    teams ||--|{ team_members : ""
    tournament_registrations ||--|{ registration_players : "unicidad jugador/categoría"
    tournament_categories ||--|{ stages : "fases"
    stages ||--o{ groups : ""
    groups ||--o{ group_participants : ""
    stages ||--o{ matches : ""
    matches ||--o{ match_results : "versiones"
    groups ||--o{ standings : ""
    matches |o--o| reservations : "usa cancha"
```

## 2. Identidad, roles y perfiles

### users
| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| first_name, last_name | varchar(80) | |
| email | varchar(190) | **UNIQUE** |
| email_verified_at | timestamp null | |
| password | varchar(255) | hash (bcrypt/argon2) |
| phone | varchar(30) null | |
| city, province | varchar null | para sugerir clubes cercanos |
| avatar_path | varchar null | |
| is_platform_admin | bool default false | admin general |
| status | varchar(20) | `active`, `suspended` |
| last_login_at | timestamp null | |
| remember_token, timestamps, deleted_at | | |

### Tablas estándar de Laravel
`password_reset_tokens`, `sessions`, `personal_access_tokens` (Sanctum), `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`.

### roles / permissions (spatie/laravel-permission, modo *teams*)
`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`. La columna de equipo se llama **`club_id`**: un mismo usuario puede ser `club_admin` en un club y `organizer` en otro.

### sports (disciplinas)
| Columna | Tipo | Notas |
|---|---|---|
| name, slug | varchar | slug **UNIQUE** |
| icon | varchar null | |
| scoring_type | varchar(20) | `sets`, `goals`, `points` |
| scoring_config | json | p. ej. sets por partido, games por set, super tie-break |
| profile_schema | json null | campos opcionales del perfil (nivel, posición, mano) |
| default_team_size | tinyint | 1 tenis singles, 2 pádel, 5 fútbol 5... |
| is_active | bool | |

### user_sport_profiles
`user_id` FK, `sport_id` FK, `is_favorite` bool, `attributes` json (validado contra `sports.profile_schema`). **UNIQUE(user_id, sport_id)**.

## 3. Clubes e instalaciones

### clubs
| Columna | Tipo | Notas |
|---|---|---|
| name, slug | varchar | slug **UNIQUE** (va en la URL) |
| description, email, phone | | |
| address, city, province | varchar | INDEX(city) |
| latitude, longitude | decimal(10,7) null | búsqueda por cercanía |
| logo_path, cover_path | varchar null | |
| status | varchar(20) | `pending`, `active`, `suspended`. INDEX(status) |
| timezone | varchar(40) | default `America/Argentina/Buenos_Aires` |
| booking_settings | json | `hold_minutes`, `max_advance_days`, `auto_confirm`, `min_notice_minutes` |
| cancellation_policy | json | `free_until_hours_before`, `allow_user_cancel`, texto visible |
| approved_at, approved_by (FK users) | | |
| created_by (FK users), timestamps, deleted_at | | |

### club_members
`club_id` FK, `user_id` FK, `status` (`invited`, `active`, `removed`), `joined_at`. **UNIQUE(club_id, user_id)**. Los roles del miembro van en `model_has_roles` con `club_id`.

### club_sports
Pivote `club_id`, `sport_id`, **PK compuesta**.

### facilities (instalaciones / canchas)
| Columna | Tipo | Notas |
|---|---|---|
| club_id | FK clubs | **UNIQUE(id, club_id)** para FKs compuestas |
| name, slug | varchar | **UNIQUE(club_id, slug)** |
| type | varchar(40) | `indoor`, `outdoor`, `covered`... |
| surface | varchar(40) null | césped sintético, cemento, parquet... |
| capacity | smallint null | |
| description | text null | |
| features | json null | iluminación, vestuarios, etc. |
| base_price | decimal(10,2) | precio por turno base |
| slot_duration_minutes | smallint | duración del turno (60, 90...) |
| slot_granularity_minutes | smallint | 30 por defecto: grilla de inicio y de slots |
| status | varchar(20) | `active`, `maintenance`, `inactive` |
| sort_order, timestamps, deleted_at | | INDEX(club_id, status) |

### facility_sports
Pivote `facility_id`, `sport_id` (una cancha polideportiva puede ofrecer fútbol 5 y hockey). **PK compuesta**.

### facility_images
`facility_id` FK, `path`, `sort_order`.

### facility_schedules (horarios y franjas de precio)
| Columna | Notas |
|---|---|
| facility_id FK | |
| day_of_week tinyint | 0 = domingo … 6 = sábado |
| opens_minute, closes_minute smallint | **minutos desde las 00:00 (0..1440)**. CHECK(closes_minute > opens_minute AND closes_minute <= 1440). Permite cerrar a las 24:00; pasar la medianoche = dos franjas |
| price decimal null | sobrescribe `base_price` en esa franja (horario pico) |

INDEX(facility_id, day_of_week). Varias filas por día = varias franjas. La validación (alineación al intervalo, al menos un turno completo, sin superposición) está en `SaveFacilitySchedules`.

> **Cambio respecto del diseño del Sprint 0 (implementado en el Sprint 2):** horarios en minutos enteros en lugar de `TIME` (el tipo `TIME` no representa 24:00 de forma portable y el cálculo de turnos es más simple); la duración del turno quedó por instalación (`facilities.slot_duration_minutes`), no por franja. Además, `facilities` suma `currency` y CHECKs de precio ≥ 0 y de duración ≥ intervalo.

### facility_blocks (bloqueos) — implementada en el Sprint 3
`club_id` FK, `facility_id` FK **null** (null = todo el club, p. ej. feriado), `starts_at`, `ends_at` datetime (CHECK ends_at > starts_at), `reason`, `created_by`. INDEX(facility_id, starts_at).

## 4. Reservas

### reservations
| Columna | Tipo | Notas |
|---|---|---|
| code | char(10) | **UNIQUE**, código legible para el usuario |
| club_id | FK | redundante con la cancha **a propósito** (filtrado por tenant e índices). Consistencia garantizada por **FK compuesta (facility_id, club_id) → facilities(id, club_id)** |
| facility_id | FK | |
| sport_id | FK | disciplina reservada (la cancha puede tener varias) |
| user_id | FK null | null en reservas manuales de clientes sin cuenta |
| customer_name, customer_phone | null | solo reservas manuales |
| starts_at, ends_at | datetime | fecha + hora inicio + hora fin. CHECK(ends_at > starts_at) |
| price, currency | decimal, char(3) | precio **congelado** al reservar |
| status | varchar(20) | `pending`, `confirmed`, `cancelled`, `completed`, `no_show` |
| source | varchar(20) | `web`, `api`, `admin`, `tournament` |
| hold_expires_at | datetime null | vencimiento del bloqueo temporal |
| submitted_at | datetime null | **(Sprint 3)** el usuario confirmó. `pending` + `submitted_at` null = bloqueo temporal; `pending` + `submitted_at` = esperando aprobación del club |
| notes | varchar(500) null | **(Sprint 3)** comentario del usuario o del club |
| confirmed_at, cancelled_at | datetime null | |
| cancelled_by | FK users null | |
| cancellation_reason | varchar null | |
| created_by | FK users | |
| timestamps | | |

Índices: (club_id, starts_at), (facility_id, starts_at), (user_id, starts_at), (status, hold_expires_at).

### reservation_slots — garantía anti-duplicado
| Columna | Notas |
|---|---|
| facility_id | parte de la **PK** |
| slot_start datetime | parte de la **PK** |
| reservation_id FK | ON DELETE CASCADE |

**PRIMARY KEY (facility_id, slot_start)**. Una reserva de 18:00 a 19:30 con granularidad 30 min inserta 18:00, 18:30 y 19:00. Cualquier reserva superpuesta choca con la PK. Al cancelar se borran sus slots. Ver ARCHITECTURE.md §6.

## 5. Torneos

### tournaments
| Columna | Tipo | Notas |
|---|---|---|
| club_id, sport_id | FK | |
| created_by | FK users | organizador |
| name, slug | varchar | **UNIQUE(club_id, slug)** |
| description, rules | text | |
| cover_path | varchar null | |
| location | varchar null | default: dirección del club |
| starts_on, ends_on | date | CHECK(ends_on >= starts_on) |
| registration_deadline | datetime | |
| registration_fee, currency | decimal null | |
| participant_type | varchar(20) | `individual`, `pair`, `team` |
| team_size_min, team_size_max | tinyint | |
| format | varchar(30) | `knockout`, `round_robin`, `groups_knockout` |
| settings | json | puntos por victoria/empate/derrota, `tiebreakers` (lista ordenada), cantidad de grupos, clasificados por grupo, tercer puesto |
| status | varchar(30) | `draft`, `upcoming`, `registration_open`, `registration_closed`, `in_progress`, `finished`, `cancelled` |
| published_at | datetime null | |
| timestamps, deleted_at | | INDEX(status, starts_on), INDEX(club_id, status) |

> **Implementado en el Sprint 4, con estos ajustes al diseño original:**
> - `tournaments.slug` es **único global** (la URL pública es `/torneos/{slug}`).
> - Hay una sola columna `team_size` (1 = individual, 2 = pareja, N = equipo).
> - Sin `cover_path` ni `currency` (sin cobros).
> - `settings` no incluye tercer puesto.
> - Las tablas se llaman `tournament_stages`, `tournament_groups`, `tournament_group_participants` y `tournament_matches` (`groups` es palabra reservada en MySQL 8 / MariaDB).
> - `tournament_categories` usa `requirements` como texto visible, más `fixture_status` (`none` | `draft` | `published`) y `fixture_published_at`.
> - Estados de `tournament_registrations`: `incomplete` (esperando compañeros), `confirmed`, `rejected`, `cancelled`.
> - `tournament_matches.status`: `scheduled` | `played` | `walkover` | `bye`.
> - `standings` usa `score_for`/`score_against` para goles o puntos, y una fila por (fase, inscripción).

### tournament_categories
`tournament_id` FK, `name` (“4ª Caballeros”), `gender` null, `level` null, `max_participants`, `fee` null (sobrescribe), `requirements` json (nivel mínimo/máximo, edad). El fixture se genera **por categoría**.

### teams / team_members (equipos y parejas)
- `teams`: `sport_id`, `name`, `captain_user_id`, `created_by`. Un participante individual es un equipo de 1 → el fixture trata a todos igual.
- `team_members`: `team_id`, `user_id`, `role` (`captain`, `player`), `status` (`pending`, `accepted`, `declined`). **UNIQUE(team_id, user_id)**. La pareja de pádel queda inscripta cuando el compañero acepta.

### tournament_registrations
`tournament_id`, `tournament_category_id`, `team_id`, `registered_by`, `status` (`pending`, `confirmed`, `waitlisted`, `cancelled`, `rejected`), `seed` null, `notes`. (Sin datos de pago: el proyecto no maneja cobros.) **UNIQUE(tournament_category_id, team_id)**.

### registration_players — un jugador no puede estar dos veces en la misma categoría
`registration_id` FK (cascade), `tournament_category_id`, `user_id`. **UNIQUE(tournament_category_id, user_id)**. Las inscripciones canceladas borran sus filas. Igual que con los slots: la regla vive en el servicio **y** en una restricción de la BD. Los cupos se validan con `SELECT ... FOR UPDATE` sobre la categoría.

### stages (fases)
`tournament_category_id`, `type` (`group`, `round_robin`, `knockout`), `sequence`, `name`, `settings` json, `status`.

### groups / group_participants
`groups`: `stage_id`, `name` (“A”), `sequence`. `group_participants`: `group_id`, `registration_id`, `seed`; **UNIQUE(group_id, registration_id)**.

### matches
| Columna | Notas |
|---|---|
| tournament_category_id, stage_id FK; group_id FK null | |
| round, round_name | 1…n / “Cuartos de final” |
| bracket_position | posición en el cuadro |
| home_registration_id, away_registration_id FK null | null = a definir / BYE |
| is_bye bool | pase automático |
| next_match_id FK null, next_match_slot (`home`/`away`) | avance automático en eliminación |
| winner_registration_id FK null | |
| facility_id FK null, reservation_id FK null | cancha asignada → ocupa un turno real |
| scheduled_at datetime null | |
| status | `scheduled`, `in_progress`, `played`, `walkover`, `postponed`, `cancelled` |
| published_at | |

INDEX(stage_id, round), INDEX(scheduled_at).

### match_results (historial versionado)
`match_id`, `version`, `is_current` bool, `score` json (pádel: `{"sets":[[6,4],[3,6]],"super_tiebreak":[10,7]}`), resumen numérico `home_sets, away_sets, home_games, away_games, home_points, away_points`, `winner_registration_id`, `recorded_by`, `reason` (obligatorio en correcciones), `created_at`. **UNIQUE(match_id, version)**. Corregir = nueva versión; nunca se pisa la anterior.

### standings (derivada)
`group_id` (o `stage_id`), `registration_id`, `played, won, drawn, lost, points, sets_for, sets_against, games_for, games_against, goals_for, goals_against, position`. **UNIQUE(group_id, registration_id)**. Es una **tabla calculada** a partir de `match_results` vigentes (se recalcula entera al cargar/corregir un resultado). Se guarda para consultas rápidas; la fuente de verdad son los resultados.

## 6. Notificaciones, correo y auditoría

- **notifications**: tabla estándar de Laravel (`id uuid`, `type`, `notifiable_type/id`, `data json`, `read_at`). INDEX(notifiable_type, notifiable_id, read_at).
- **email_logs**: `user_id` null, `to_email`, `template`, `subject`, `provider` (`resend`), `provider_message_id`, `status` (`queued`, `sent`, `failed`, `delivered`, `bounced`), `error` text null, `related_type/id` null, `sent_at`. INDEX(status), INDEX(created_at).
- **audit_logs**: `club_id` null, `user_id` null, `action` (`reservation.cancelled`, `match_result.corrected`, `fixture.updated`...), `auditable_type/id`, `old_values` json, `new_values` json, `ip`, `user_agent`, `created_at`. INDEX(club_id, created_at), INDEX(auditable_type, auditable_id). Solo inserción (sin update/delete desde la app).
- **settings**: `key` UNIQUE, `value` json — parámetros globales de la plataforma.

## 7. Reglas de integridad resumidas

| Riesgo | Protección en BD | Protección en código |
|---|---|---|
| Reserva superpuesta | PK `reservation_slots(facility_id, slot_start)` | `FOR UPDATE` + `AvailabilityService` |
| Reserva de cancha de otro club | FK compuesta `(facility_id, club_id)` | Policies + global scope |
| Jugador inscripto dos veces | UNIQUE `registration_players(category, user)` | `RegisterTeam` action |
| Sobrecupo de torneo | — | `FOR UPDATE` sobre la categoría |
| Fechas inválidas | CHECK `ends_at > starts_at` | Form Requests |
| Pérdida de historial de resultados | versiones en `match_results` | sin UPDATE de resultados |

Datos de demostración: los seeders de demo crean clubes con nombre “[DEMO] …” y `status` visible, y **no se ejecutan en producción** (`DemoSeeder` bloquea si `APP_ENV=production`).
