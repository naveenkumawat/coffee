# V2 demo access guide

**Isolated only.** Never point this seed at `DB_DATABASE=coffee`.

## Start

```bash
# .env.v2uat from .env.v2uat.example — APP_KEY via php artisan key:generate --env=v2uat
# Required: DB_DATABASE=coffee_v2_uat_iso  APP_URL=http://127.0.0.1:9877

mysql -e "CREATE DATABASE IF NOT EXISTS coffee_v2_uat_iso CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

APP_URL=http://127.0.0.1:9877 DB_DATABASE=coffee_v2_uat_iso CACHE_STORE=database CACHE_PREFIX=v2uat \
  QUEUE_CONNECTION=database SESSION_DRIVER=database MAIL_MAILER=log \
  php artisan v2:demo-uat --reset --database=coffee_v2_uat_iso

APP_URL=http://127.0.0.1:9877 DB_DATABASE=coffee_v2_uat_iso CACHE_STORE=database CACHE_PREFIX=v2uat \
  QUEUE_CONNECTION=database SESSION_DRIVER=database MAIL_MAILER=log \
  php artisan serve --host=127.0.0.1 --port=9877
```

**Demo URL:** [http://127.0.0.1:9877](http://127.0.0.1:9877)

Password for every demo account: `Demo-UAT-2026!`

## Accounts

| Role | Email | Path |
| --- | --- | --- |
| Harbour owner | harbour.owner@demo.test | `/administrator/login` |
| Harbour manager | harbour.manager@demo.test | `/administrator/login` |
| Harbour operator | harbour.operator@demo.test | `/operator/login` |
| Harbour cashier | harbour.cashier@demo.test | `/cashier/login` |
| Harbour barista | harbour.barista@demo.test | `/barista/login` |
| Harbour chef | harbour.chef@demo.test | `/chef/login` |
| Harbour waiter | harbour.waiter@demo.test | `/waiter/login` |
| Harbour customer | harbour.guest@demo.test | `/login` |
| Garden owner | garden.owner@demo.test | `/administrator/login` |
| Platform admin | platform.admin@demo.test | `/platform/login` |
| Platform agent | platform.agent@demo.test | `/platform/login` |

Outlet-specific staff: `{harbour\|garden}.{indiranagar\|airport\|mall\|campus}.{cashier\|waiter\|chef}@demo.test`.

## Surfaces

Kiosk `/kiosk` · Menu board `/display/menu` · Tokens `/display/tokens` · KDS `/kds/kitchen` `/kds/bar` · Floor `/floor` · Named reports `/administrator/reports/named` · Intelligence `/administrator/intelligence` · Procurement `/administrator/procurement` · Workforce `/administrator/workforce` · Support `/administrator/support` · Platform `/platform/support`.

Payments are cash / simulated settlement only.
