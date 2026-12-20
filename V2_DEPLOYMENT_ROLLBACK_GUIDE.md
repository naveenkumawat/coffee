# V2 deployment and rollback guide — RC1

**Status:** Guide only. **This cycle did not deploy.** No merge to `main`.

## Configuration (staging)

Use an isolated host and database. Never point staging at live `coffee` or the LAN `APP_URL` used for Phase-1 café ops.

| Key | RC-safe value | Notes |
| --- | --- | --- |
| `APP_ENV` | `staging` | `production` only after go-live approval |
| `APP_DEBUG` | `false` | |
| `APP_URL` | staging origin | Must match trusted hosts / Sanctum |
| `DB_DATABASE` | dedicated schema | Not `coffee` |
| `QUEUE_CONNECTION` | `database` or Redis | Run `queue:work` + `queue:failed` monitor |
| `CACHE_STORE` | Redis or database | Tenant-safe prefixes |
| `SESSION_DRIVER` | database/redis | Do not mix hosts |
| `BROADCAST_CONNECTION` | Reverb/Pusher with staging keys | `log` is not realtime delivery |
| `MAIL_MAILER` | `log` until SMTP approved | No live customer messages |
| Payment gateways | **off** | Cash + `manual_upi` only until KYC |
| LLM provider | deterministic / off | No paid calls |

Administrator bootstrap: `ADMIN_EMAIL` + `ADMIN_PASSWORD` on first migrate, or create owner in admin UI. Do not load `DemoSeeder` / `RcIsolatedSeeder` in production (`local`/`testing` gated).

## Deploy sequence (when approved)

1. Tag `v2.0.0-rc1` from this branch after review.
2. `composer install --no-dev --optimize-autoloader`
3. `npm --prefix customer-pwa ci && npm --prefix customer-pwa run build`
4. `php artisan migrate --force` on the **staging** database only
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
6. Restart PHP-FPM / queue workers / scheduler
7. Smoke: `/up`, administrator login, cashier till, kiosk, `/display/menu`

## Rollback

RC added **no new migration**. Schema rollback is still the Wave chain:

| Last applied wave | Command |
| --- | --- |
| Wave 10 intelligence | `php artisan migrate:rollback --step=1` |
| Wave 9 workforce | `--step=1` after Wave 10 rolled back |
| Wave 8 offline | `--step=1` |
| Wave 7 enterprise | `--step=1` |
| Wave 6 finance | `--step=1` |
| Wave 5 CRM | `--step=1` |
| Wave 4 floor | `--step=1` |
| Wave 3 inventory | `--step=1` |
| Wave 2 POS | `--step=1` |
| Wave 1 tenancy | `--step=10` |

Code rollback: revert the release tag / checkout previous SHA; restart workers. Do not `migrate:fresh` on a populated tenant database.

Isolated verification this cycle: `coffee_v2_rc1_iso` migrate:fresh → rollback `--step=1` → migrate **PASS**.

## Monitoring and recovery

- Horizon/queue: watch `failed_jobs`; retry with `queue:retry` after root cause
- Logs: `storage/logs/laravel.log` + structured channel
- `/up` for process liveness (not business health)
- Tenant export: `TenantPortabilityService` JSON analog — not a full mysqldump. Schedule OS-level backups of the staging/production schema **before** any migrate
- Edge node: `php artisan edge:runtime --path=/var/lib/coffee/edge.sqlite` for independent cash-event persistence; sync remains Wave 8 protocol

## Administrator / user notes

- Platform agents: support only; never settle bills
- Cashiers: open till before tickets; refunds need manager + velocity cap (8/hour)
- Named reports: ten first-party codes under Administrator → Named reports
- Workforce: clock/leave under `/workforce/me` when an `HrEmployee` profile exists
- Menu board: `/display/menu` is a software board, not certified DDS hardware
- Offline: cash events on local sqlite; **do not** cache payments in the customer PWA

## Recovery contacts

Owner legal (GSTIN, QR print), PSP KYC, and hardware vendors remain **external**. Engineering cannot fabricate those cutovers.
