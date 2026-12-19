# PRODUCTION READINESS REPORT — Sip The Soul Phase-1

**Date:** 2026-12-19  
**Scope:** single-café OMS (not a marketplace). No production deploy. No real payments. No fabricated QR, GSTIN, menu prices, or credentials.

---

## Verdict

**CONDITIONAL GO** for café Phase-1 software.

Software defects F-001–F-006, F-013–F-017 are **closed** with PHPUnit **913/913** passing. Fresh MySQL install migrates cleanly. Staff HTTP dashboards return 200. Production PWA `dist/` builds with `sw.js`.

**Not GO** until café/ops complete:

1. Manual UPI QR image in Website Settings (`payment.qr`).
2. Launch-menu owner confirmation (`docs/launch-menu.md`) and incomplete SKUs (Butter Croissant image; Draft Rose Latte recipe + image).
3. GSTIN if tax stays enabled.
4. Production hygiene: `APP_DEBUG=false`, HTTPS, `queue:work` + scheduler, Reverb if live signals are required, replace `*@coffee.local` accounts.

`php artisan coffee:launch-readiness` on this host: **NOT READY** (3 blockers, 2 required). That is **owner/data**, not remaining P1 code defects.

---

## F-001–F-018 closure matrix

Format: `ID | Root Cause | Resolution | Test Evidence | Status`

| ID | Root Cause | Resolution | Test Evidence | Status |
| --- | --- | --- | --- | --- |
| F-001 | Waiter `placeRound` left orders `Pending`; F2 consume ran only on Accept. | Staff dining actors auto-accept after place (`DiningSessionService::placeRound`). Customer self-order stays Pending. | `WaiterMobilePwaPhaseC11Test` stock `972.000`; `OrderInventoryConsumptionTest`; PHPUnit 913/913 | **Closed** |
| F-002 | Prep tickets created on Accept, so waiter ready-to-serve saw no `OrderPreparation`. | Same auto-accept creates BAR/KITCHEN tickets immediately. | `WaiterMobilePwaPhaseC11Test` ready-to-serve; `DiningRoundServedTest`; 913/913 | **Closed** |
| F-003 | Realtime test failed because tickets were missing (`assertNotNull`). | Tickets exist after waiter place; `DiningRealtimePublisher` emits `preparation.progress` / `round.all_stations_ready`. REST remains authority. | `DiningRealtimeScopedChannelsTest` | **Closed** |
| F-004 | Ops analytics counted 0 tickets because none were created on place. | Tickets + one round after idempotent waiter place. | `OperationalPerformanceReportingPhaseF33Test` | **Closed** |
| F-005 | `confirmManualUpiPayment` overwrote admin notes with UTR copy. | Preserve submitted notes; default remains `Manual UPI Transaction ID verified.` | `OrderManagementTest` | **Closed** |
| F-006 | Spend-band fixture used 2026-06-15 while lookback is 180 days from “now” (Dec 19). | Freeze clock in test; builder `now` uses `coffee.timezone`. | `PersonalisationProfileTest` | **Closed** |
| F-007 | No Payment QR file in Website Settings. | **Owner input** — do not invent QR. | `coffee:launch-readiness` `payment.qr` | **Open — owner** |
| F-008 | Incomplete sellable SKUs in demo catalog. | **Owner/catalog** — do not invent images/recipes. Unpublish or complete in Admin. | launch-readiness catalog blockers | **Open — owner** |
| F-009 | Tax on, GSTIN empty. | **Owner/legal** — set GSTIN or disable tax. | launch-readiness `tax.gstin` required | **Open — owner** |
| F-010 | `docs/launch-menu.md` unconfirmed. | **Owner sign-off**; `LaunchCatalogSeeder` still refuses. | launch-readiness `launch_menu.unconfirmed` | **Open — owner** |
| F-011 | Paid cancel has no in-app refund ledger (Phase-1 deferred). | Kept deferred. Ops: settle outside app; financial report lists paid exceptions. | Scope docs / `FinancialReportingService` | **Deferred (agreed)** |
| F-012 | Queue/Reverb not running as daemons on this host. | Documented + launch-readiness `queue_worker` / `reverb` areas. `queue:work --once` processed `AwardLoyaltyPointsForOrderJob`. Scheduler listed. `BROADCAST_CONNECTION=log` locally. | launch-readiness areas; `queue:work --once` DONE | **Closed as software; ops runbook remains** |
| F-013 | Log tap TypeError on Laravel 13 `Illuminate\Log\Logger`. | `CustomizeFormatter` already unwraps Illuminate logger. | `CustomizeFormatterTest` | **Closed** |
| F-014 | Database cache deserialized Eloquent as `__PHP_Incomplete_Class`. | Blade catalog/featured no longer cache Eloquent graphs; API payload cache stays arrays. | `PublicMenuTest`; live `GET /coffee/` 200 with menu | **Closed** |
| F-015 | MySQL 64-char identifier names. | Short FK/index names retained/added (`ops_notif_*`, `variant_add_on_recipe_*`, loyalty/staff unique names). | Isolated `DB_DATABASE=coffee_audit_fresh php artisan migrate` — all migrations DONE; dropped DB after. Existing `coffee` DB: `migrate --pretend` nothing pending. | **Closed** |
| F-016 | No CSP. | `SecurityHeaders` CSP (self + inline/eval for Blade/Vite, ws/wss for Reverb). HSTS still `APP_SEND_HSTS`. | `ProductionSecurityConfigTest`; live login CSP header | **Closed** |
| F-017 | Cashier enum, no panel. | `canAccessAdmin=false`; cannot sign in to staff panels; docs: use operator. | `OperatorChefAuthorizationTest::test_cashier_has_no_staff_panel_and_cannot_sign_in` | **Closed** |
| F-018 | Dual customer Blade + PWA. | **Deferred cutover** per `docs/scope.md` / `docs/pwa-launch-checklist.md`. Blade frozen (not expanded, not deleted). Canonical UX remains PWA. | Dual `/login` 200 + PWA `dist/` | **Deferred (agreed freeze)** |

---

## Automated and browser test results

| Suite | Result |
| --- | --- |
| PHPUnit | **913 passed / 913**, 6534 assertions, ~32s |
| PWA UX | **47 / 47** |
| Pint `--dirty` | **passed** |
| PWA `tsc --noEmit` | **passed** |
| PWA `npm run build` | **passed** (`dist/sw.js` generated, cache `117a4c1c609f`) |
| `coffee:launch-readiness` | **NOT READY** (3 blockers, 2 required) |
| Fresh MySQL migrate | **passed** on isolated `coffee_audit_fresh`, then dropped |
| Existing DB upgrade | **nothing pending** on `coffee` |
| Queue once | **DONE** (`AwardLoyaltyPointsForOrderJob` 9.11ms) |
| Live homepage | **200**, featured + category catalog (no Incomplete_Class) |
| Staff login → dashboard | administrator/operator/barista/chef/waiter **302 then 200** |
| `GET /api/v1/catalog/products` | **200** |
| CSP on staff login | **present** |
| Reverb process | **Not started** this session (`broadcasting.default=log`) |
| Real UPI/gateway charge | **Not executed** (policy) |

---

## Remaining business inputs (do not invent)

- Upload Manual UPI QR to public media; set Website Settings path.
- Confirm GSTIN or turn tax off.
- Complete or unpublish Butter Croissant / Draft Rose Latte.
- Confirm `docs/launch-menu.md` prices/categories before treating demo catalog as production.
- Production staff emails (not `*@coffee.local`).
- SMTP/WhatsApp credentials when those channels go live.
- Gateway keys only if enabling Razorpay/PayU/Paytm/PhonePe (still env-off).

---

## Deferred scope (preserve)

- In-system refunds/void/comp (F-011).
- Cashier till UI (role hidden).
- Customer Blade retirement (keep until production PWA smoke).
- Marketplace, commissions, riders, OTP, SMS, web push, café-collected delivery fee.

**Safe ops alternative for refunds:** cancel/reject in-app; restore unpaid stock; settle paid money outside the ledger; record the exception in financial reports.

---

## Deployment, rollback, operations (not executed)

**Before DNS/public:** `APP_DEBUG=false`, `APP_URL` HTTPS, Sanctum/CORS origins, `php artisan migrate`, `config:cache`, `route:cache`, `view:cache`, `event:cache`, `storage:link`, `queue:work` + cron `schedule:run`, optional `reverb:start`, `coffee:launch-readiness` green.

**Rollback:** previous release artifact + `migrate:rollback` only for migrations shipped in that release (none of F-015 edits require rollback on already-migrated `coffee` — names match applied schema). Restore DB dump taken before migrate.

**Backup:** dump MySQL `coffee` and `storage/app/private` payment proofs before go-live. Restore drill **not** run this cycle.

---

## New findings this cycle

None that remain open in software. Dependent tests that assumed waiter rounds stayed Pending without recipes were **aligned** to auto-accept (not assertion-weakened on C11 consume-once).

---

## Production-readiness verdict

**CONDITIONAL GO.**

Ship software to staging/production **only after** F-007/F-008/F-010 blockers and F-009 GSTIN (or tax off) plus debug/TLS/workers. Until then: **NO GO for public launch**.
