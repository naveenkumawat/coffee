# V2 UAT report — isolated full-product demo

**Date:** 2026-12-20  
**Freeze:** `release/v2.0.0-rc1` @ `d2da337` plus in-scope UAT defect fixes on this branch.  
**Environment:** MySQL `coffee_v2_uat_iso`; `APP_URL=http://127.0.0.1:9877`; `CACHE_PREFIX=v2uat`; `QUEUE_CONNECTION=database`; `SESSION_DRIVER=database`; `MAIL_MAILER=log`. Live `coffee` unused.

Reset: `php artisan v2:demo-uat --reset` with `DB_DATABASE=coffee_v2_uat_iso`.

## Seed evidence

Two tenants (Harbour Roastery = tenant 1, Garden Bistro), three outlets each, staff/platform/customer roles, recipes, PO/GRN/invoice, production batch, cash sales, simulated settlement, CRM campaign, support tickets, workforce payslip.

## Playwright (`tests/e2e/uat.spec.ts`)

**11 passed** (8.6s) against `http://127.0.0.1:9877`.

| Workflow | Result |
| --- | --- |
| Public home, customer login page, kiosk (Americano), menu board | PASS |
| Cashier till → ticket → cash tender | PASS |
| Waiter/captain dashboard + floor | PASS |
| Chef KDS kitchen; chef 403 on bar; barista bar KDS | PASS |
| Operator reconciliation | PASS |
| Owner support, campaigns, workforce, head office, procurement, named reports, intelligence Ask | PASS |
| Waiter 403 on procurement | PASS |
| Garden owner login + named reports (no harbour emails) | PASS |
| Platform agent support | PASS |
| Mobile 390×844 kiosk + cashier login | PASS |

Prior RC Playwright (3 passed, health/POS/reports) reused, not re-audited as a new simulation.

PHPUnit `DemoUatSeederTest` + `AdministratorAuthenticationTest`: **11 passed** with `APP_ENV=testing`.

## In-scope defects fixed this cycle

| Defect | Fix |
| --- | --- |
| Second-tenant staff could not log in (User `TenantScope` + default tenant 1) | `LoginRequest` / `CustomerLoginRequest` query `withoutGlobalScopes()` |
| POS create failed when sibling qty=0 (`items.*.quantity` min:1) | Allow min 0, filter empty lines |
| Menu board 500 (`__PHP_Incomplete_Class` from database cache) | Re-load catalog when cache is not a `Collection`; `cache:clear` on UAT reset |

## Not claimed

Live PSP/WhatsApp/Tally/IRP, hardware boards/printers, customer PWA `:4174` this cycle, production deploy.
