# SportPlanning — Entornos y variables

## Requisitos de desarrollo local
- PHP **8.3 o 8.4** con `pdo_mysql, mbstring, openssl, intl, bcmath, curl, fileinfo, gd, zip` (el XAMPP actual tiene 8.2.12: actualizar o usar Laravel Herd / PHP aparte).
- Composer 2.
- MySQL 8 o MariaDB (idealmente la misma familia y versión mayor que el hosting).
- Node 20+ (solo para compilar CSS/JS).

## Variables (`.env`) — se documentan en `.env.example`, nunca se versiona `.env`
| Variable | local | production |
|---|---|---|
| `APP_ENV` | `local` | `production` |
| `APP_DEBUG` | `true` | **`false`** |
| `APP_URL` | `http://sportplanning.test` | `https://sportplanning.com.ar` |
| `APP_TIMEZONE` | `America/Argentina/Buenos_Aires` | ídem |
| `DB_CONNECTION/HOST/PORT/DATABASE/USERNAME/PASSWORD` | locales | los creados en cPanel |
| `SESSION_DRIVER` | `database` | `database` |
| `SESSION_SECURE_COOKIE` | `false` | `true` |
| `CACHE_STORE` / `QUEUE_CONNECTION` | `database` | `database` |
| `MAIL_MAILER` | `log` | `resend` |
| `RESEND_API_KEY` | (vacía) | en el servidor solamente |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | — | `no-reply@sportplanning.com.ar` / `SportPlanning` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stack` / `debug` | `daily` / `warning` |

`testing` usa `phpunit.xml` con una base `sportplanning_test` separada y `MAIL_MAILER=array`.
