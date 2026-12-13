# SportPlanning — Roadmap técnico

Cada sprint termina con: pruebas automatizadas en verde, prueba manual documentada en TESTING.md y un informe (qué se hizo, archivos, cómo probar, errores, pendientes). No se pasa al siguiente sin aprobación del equipo.

| Sprint | Objetivo | Entregable verificable | Depende de |
|---|---|---|---|
| **0** ✅ | Análisis y planificación (aprobado 2026-12-09) | Estos documentos | — |
| **1** ✅ | Base + autenticación (aprobado) | Registro, login, verificación de email (a `log` en local), reset, perfil + perfil deportivo, roles (spatie), layout y design system, dashboard inicial, seeders de disciplinas | Aprobación del Sprint 0; PHP 8.3+ y Composer locales |
| **2** ✅ | Clubes e instalaciones (aprobado) | Alta de club (pendiente → aprobado por admin), miembros y roles por club, canchas, disciplinas por cancha, horarios/franjas de precio, bloqueos, aislamiento multi-club con tests | Sprint 1 |
| **3** ✅ | Reservas (aprobado) | Buscador público, calendario de disponibilidad, hold + confirmación, cancelación con política, panel de reservas del club, reservas manuales, **test de concurrencia** | Sprint 2 |
| **4** ✅ | Torneos (aprobado) | Torneos y categorías, parejas/equipos con aceptación, inscripciones con cupos, generadores (round robin, grupos, eliminación con BYE), edición y publicación del fixture, resultados versionados, tablas y avance automático | Sprint 2 (y 3 para asignar canchas) |
| **5** ✅ | Notificaciones y API (aprobado; dominio verificado en Resend el 2026-12-10) | Resend + plantillas, EmailLogs, notificaciones internas con polling, recordatorios programados, API v1 completa con Sanctum, OpenAPI/Scramble, tests de endpoints | Sprints 3–4; dominio verificado en Resend |
| **6** ✅ | Estadísticas y reportes (aprobado) | Dashboard de club y de plataforma con Chart.js sobre datos reales, filtros fecha/disciplina, reportes y exportación CSV (arquitectura lista para PDF) | Sprints 3–4 |
| **7** ✅ | QA y producción: **publicado en https://sportplanning.com.ar el 2026-12-10** (instalador web y tareas periódicas sin cron, por límites del hosting; ver PUBLICACION.md) | Pruebas integrales, revisión de seguridad, optimización, despliegue a staging y luego a `sportplanning.com.ar`, verificación en móviles | Datos del hosting + autorizaciones |

Hito intermedio recomendado: **desplegar a staging al final del Sprint 1** para descubrir temprano cualquier limitación del hosting (cron, PHP, document root) en lugar de en el Sprint 7.

## Fuera de alcance
- **Cobros de cualquier tipo** (decisión del equipo, 2026-12-09: es un proyecto académico). No hay pasarela de pago ni registro de pagos. Los precios de turnos e inscripciones son **informativos**, y los “ingresos” de los reportes son **ingresos estimados** = suma de precios de reservas confirmadas/finalizadas.
- Notificaciones push / WhatsApp.
- Exportación PDF (la capa de reportes queda preparada).
- App móvil nativa (la API v1 la habilita a futuro).
