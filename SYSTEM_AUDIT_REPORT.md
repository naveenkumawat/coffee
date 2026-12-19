# SYSTEM AUDIT REPORT — Sip The Soul / Coffee Café OMS

**Audit date:** 2026-12-19  
**Remediation cycle:** 2026-12-19 (see `PRODUCTION_READINESS_REPORT.md`)  
**Environment:** `APP_ENV=local`, Apache `http://localhost/coffee`, customer PWA, MySQL `coffee`, PHP 8.5.6, Laravel 13  
**Product identity:** single-café OMS. **Not** a multi-restaurant marketplace.

---

## 1. Executive summary

This codebase is a **single-tenant café OMS** (catalog, recipes, inventory, cart/checkout, takeaway/delivery/dine-in, staff stations, manual payments, promotions/loyalty, reporting). It does **not** implement a restaurant marketplace (no restaurant discovery, multi-tenant restaurants, commissions, rider assignment, or payouts).

Against the **marketplace RFP** in this request: **NO GO**.

Against the **product’s own Phase-1 café scope** (`docs/scope.md`): **CONDITIONAL GO**. Software P1 test failures are **closed** (PHPUnit **913/913**). Public launch still blocked by owner data (`payment.qr`, catalog completeness, launch-menu confirmation, GSTIN) and production hygiene (`APP_DEBUG`, TLS, workers).

| Signal | Result (post-remediation) |
| --- | --- |
| PHPUnit | **913 passed / 913**, 6534 assertions |
| Customer PWA `npm run test:ux` | **47 / 47 passed** |
| Pint | **passed** |
| PWA `tsc --noEmit` + `npm run build` | **passed** (`dist/sw.js`) |
| `php artisan coffee:launch-readiness` | **NOT READY** (3 blockers, 2 required) — owner/data |
| Live HTTP | Homepage 200, staff dashboards 200, catalog API 200, CSP present |
| Fresh MySQL migrate | **passed** (`coffee_audit_fresh`, dropped after) |

**Remaining café go-live blockers:** QR image, incomplete SKUs, unconfirmed launch menu, GSTIN (or disable tax), `APP_DEBUG=false` + HTTPS + `queue:work`/scheduler. Details: `PRODUCTION_READINESS_REPORT.md`.

---

## 2. Discovered architecture and module inventory

### 2.1 Shape

```
Customer PWA (React + Vite + TS, :4173)
  → Laravel /api/v1 (Sanctum stateful) + /sanctum/csrf-cookie
  → Services → Repositories → MySQL

Staff Blade: /administrator /operator /barista /chef /waiter
  → same Services/Repositories
```

Customer Blade (`/login`, `/cart`, `/checkout`) still exists as a **transition** storefront (`docs/architecture.md`); canonical customer UX is the PWA.

### 2.2 Backend modules (implemented services)

Auth/roles, catalog/products/variants/flavours/tags/add-ons, recipes/costing, inventory + refill, cart, checkout, orders + preparation stations, dining sessions/tables/rounds, payments (cash, manual UPI, gateway stubs Razorpay/PayU/Paytm/PhonePe), promotions, loyalty, referrals, campaigns, ratings, CMS, website settings, café hours/closures, reporting (financial / inventory-product / operational), notifications (email, WhatsApp job, in-app operational), realtime (Reverb), personalisation/behaviour/attribution, invoices (PDF), order security/abuse, launch-readiness.

### 2.3 Data

MySQL, session/cache/queue drivers **database** in `.env.example`. Payment proofs on **private** disk (`storage/app/private`). Public media via `storage:link`.

### 2.4 Integrations

| Integration | Status on this host |
| --- | --- |
| Apache + PHP | Running (local audit) |
| MySQL | Running |
| Laravel Reverb | Config present; **not verified running this session** |
| Queue worker | `QUEUE_CONNECTION=database`; **no worker observed** |
| Mail | `MAIL_MAILER=log` |
| WhatsApp Cloud API | **Disabled** (`WHATSAPP_NOTIFICATIONS_ENABLED=false`) |
| Razorpay/PayU/Paytm/PhonePe | **Disabled** in env |
| Third-party delivery APIs | **Not implemented** (disclaimer-only) |

---

## 3. Role and permission matrix

| Role | Panel | Typical powers | Evidence |
| --- | --- | --- | --- |
| Owner | Administrator | Full config, users, catalog, finance, payment confirm | `UserRole`, `role:owner,manager` routes |
| Manager | Administrator | Same admin panel as owner | Demo `manager@coffee.local`; live dashboard 200 |
| Operator | Operator | Accept orders, payment ops, dining oversight, refill create, reports subset | Live crawl 200; barista/waiter 403 to this panel |
| Barista | Barista | BAR preparation queue, products/recipes read, inventory/refills | Live dashboard 200; **403** on `/administrator/dashboard` |
| Chef | Chef | KITCHEN preparation queue | Live dashboard + `/chef/preparations` 200 |
| Waiter | Waiter + `/api/v1/waiter/*` | Tables, dining sessions, rounds, cash close | Live 200; **403** on `/operator/dashboard` |
| Cashier | **No panel** | Enum + `canAccessAdmin` true, but no `/cashier` routes | Missing UI |
| Customer | PWA + Blade + `/api/v1` | Order, account, dining guest, loyalty | SPA login 200; `/auth/me` 401 unauthenticated |
| Inactive staff | Blocked | `LoginRequest` requires `is_active=true` | Code + seeder `inactive.staff@coffee.local` |

Staff login uses `admin` guard. Customer login uses `web` / Sanctum; operators cannot SPA-login (`WaiterMobilePwaPhaseC11Test::test_operator_cannot_login_via_spa` — not in failure list).

**OTP:** not implemented (grep `OTP` in `app/` empty). Password reset exists (`forgot-password` / `reset-password` API + Blade).

---

## 4. Functional coverage matrix

Legend: **I** Implemented · **P** Partial · **M** Missing · **NA** Not applicable to this product · **U** Unverified in this audit

| Area (RFP) | Status | Notes |
| --- | --- | --- |
| Authentication | **P** | Email/phone login, register, logout, password reset, sessions (`SESSION_LIFETIME=480`). No OTP. |
| Authorization | **I** | Role middleware + 33 policies. Cross-panel 403 confirmed live. |
| Marketplace discovery | **NA** | Single café; public catalog/home merchandising only. |
| Restaurant onboarding / branches | **NA/P** | One café; website settings + CMS, not multi-restaurant onboarding. |
| Menu management | **I** | Categories, items, variants, add-ons, flavours, tags, availability. |
| Inventory | **P** | Ledger, consumption, refill, thresholds. **Failing test** on waiter round consume-once. |
| Cart | **I** | API + PWA; guest merge tests exist. |
| Checkout | **I** | Address, takeaway/delivery/dine-in, tax, promos, method catalog. |
| Orders | **I** | Create → pay → accept → prep → ready → complete; history audited (one test expects stale note text). |
| Order types | **I** | Takeaway, delivery (third-party disclaimer), dine-in QR/table. |
| Payments | **P** | Cash + Manual UPI **I**; gateways **code present, disabled**; no in-app refunds. |
| Cancellation | **P** | Order/round cancel matrix; paid cancel **no in-system refund**. |
| Delivery | **P/NA** | Address + disclaimer; **no** rider assignment/tracking. `delivery_fee_amount` unused. |
| Promotions | **I** | Coupons, eligibility, campaigns. PHPUnit coverage. |
| Marketplace finance | **NA/M** | No commissions/payouts. Café financial reports **I**. |
| Notifications | **P** | Email (log mailer here), WhatsApp jobs off, in-app ops notifications **I**. No SMS. |
| Customer experience | **I** | History, tracking via API, ratings, reorder (tests). Offline: shell only, backend authoritative. |
| Administration | **I** | Users, catalog, orders, CMS, reports, cache mgmt. |
| Reporting | **I** | Financial, inventory-product, operational (one analytics idempotency test failed). |
| PWA/UI | **P** | Dev PWA 200; installability/SW **not** verified in production `dist`. Blade customer still live. |

---

## 5. End-to-end use-case results

| ID | Scenario | Expected | Actual | Result | Evidence |
| --- | --- | --- | --- | --- | --- |
| UC-API-01 | Guest catalog | 200 + products | 200, 45 products, ETag | **PASS** | `GET /api/v1/catalog/products` |
| UC-API-02 | App bootstrap | cache_version | 200, `dining=true` | **PASS** | `GET /api/v1/app-bootstrap` |
| UC-API-03 | Café open for orders | availability JSON | `available: true`, `code: open` | **PASS** | `GET /api/v1/cafe-availability` |
| UC-AUTH-01 | SPA customer login | 200 + user | 200 envelope | **PASS** | `POST /api/v1/auth/login` + CSRF Origin `:4173` |
| UC-AUTH-02 | Unauthenticated me | 401 | 401 | **PASS** | `GET /api/v1/auth/me` |
| UC-AUTH-03 | Password reset | Request accepted | Code path present; **email not sent** (`MAIL_MAILER=log`) | **U** | `CustomerAuthController::forgotPassword` |
| UC-AUTH-04 | OTP login | N/A | No OTP module | **NA** | repo grep |
| UC-SEC-01 | CORS preflight | ACAO PWA | 204 `http://localhost:4173` | **PASS** | OPTIONS `/sanctum/csrf-cookie` |
| UC-SEC-02 | Security headers | nosniff, frame, referrer | Present | **PASS** | `/administrator/login` |
| UC-SEC-03 | Barista → admin | 403 | 403 | **PASS** | live session |
| UC-SEC-04 | Waiter → operator | 403 | 403 | **PASS** | live session |
| UC-SEC-05 | Inactive staff login | Rejected | `LoginRequest` requires `is_active`; POST returns login form (not dashboard) | **PASS** | `app/Http/Requests/Auth/LoginRequest.php` |
| UC-STAFF-01 | Admin dashboard | 200 | 200 after Vite build | **PASS** | prior session + crawl |
| UC-STAFF-02 | Operator core pages | 200 | dashboard, orders, prep, inventory, refill **create**, dining, reports | **PASS** | HTTP crawl 2026-12-19 |
| UC-STAFF-03 | Barista / chef / waiter | 200 | dashboards + station/tables/sessions | **PASS** | crawl + browser chef kitchen queue |
| UC-PAY-01 | Manual UPI QR at launch | QR configured | Launch readiness: **QR path missing** | **FAIL** | `coffee:launch-readiness` `[payment.qr]` |
| UC-PAY-02 | Gateway charge | Sandbox success | Gateways disabled; no live charge attempted (policy) | **U / NA this env** | `.env` `COFFEE_PAYMENT_*_ENABLED=false` |
| UC-PAY-03 | Duplicate webhook | Idempotent | `PaymentService` returns `duplicate`; PHPUnit `OnlinePaymentGatewayTest` not in fail list | **PASS** (automated) | suite 906/912 |
| UC-INV-01 | Waiter round consumes stock once | Stock decreases once | PHPUnit expected `972.000` got `1000.000` | **FAIL** | `WaiterMobilePwaPhaseC11Test` L136 |
| UC-INV-02 | Oversell / stock restore | Covered in F2 tests | Those tests not in fail list | **PASS** (automated) | `OrderInventoryConsumptionTest` et al. |
| UC-DIN-01 | Dining round realtime signals | Event non-null | `null is not null` | **FAIL** | `DiningRealtimeScopedChannelsTest` L199 |
| UC-DIN-02 | Ready-to-serve all stations | Preparation exists | `No query results for model OrderPreparation` | **FAIL** | `WaiterMobilePwaPhaseC11Test` L206 |
| UC-FIN-01 | Paid cancel / refund in-app | Refund ledger | Explicitly **deferred**; report lists paid exceptions | **P / missing refund** | `FinancialReportingService` note |
| UC-MKT-01 | Multi-restaurant cart isolation | Marketplace | Product is single café | **NA** | architecture |
| UC-MKT-02 | Commission / payout | Marketplace | Not implemented | **NA/M** | grep commissions |
| UC-E2E-01 | Customer register → paid complete | Browser E2E | **Not driven** this audit (no Dusk; café QR missing) | **U** | limitation |
| UC-E2E-02 | Concurrent duplicate checkout | Tests | `OrderAbuseProtectionTest` not in fail list | **PASS** (automated) | suite |
| UC-PWA-01 | PWA home/menu | 200 catalog | Vite `:4173` 200, products visible | **PASS** | browser prior session |
| UC-PWA-02 | Production SW/offline | Installable SW | Dev server unregisters SW; `dist` not smoke-tested this session | **U** | `docs/pre-launch-smoke-audit.md` |

---

## 6. Test execution summary

| Suite | Command | Result |
| --- | --- | --- |
| PHPUnit | `php artisan test --compact` | **906 passed, 5 failed, 1 error** / 912 tests, 6506 assertions, 29903 ms |
| PWA UX | `cd customer-pwa && npm run test:ux` | **47 passed**, 0 failed |
| Pint | `vendor/bin/pint --test --format agent` | **passed** |
| PWA typecheck | `npm run typecheck` | **passed** (tsc no errors) |
| Launch readiness | `php artisan coffee:launch-readiness` | **NOT READY** |
| Dusk / real-device E2E | — | **Not installed / not run** |
| Load / k6 | — | **Not run** |
| Production HTTPS | — | **Not run** |

### PHPUnit failures (confirmed this run)

1. `DiningRealtimeScopedChannelsTest::test_station_progress_emits_preparation_and_all_ready_signals_for_dining_round` — expected event non-null.  
2. `OperationalPerformanceReportingPhaseF33Test::test_idempotent_round_and_bill_do_not_double_count_analytics` — expected 1 got 0.  
3. `OrderManagementTest::test_administrator_can_progress_order_and_status_history_is_audited` — history notes are `Manual UPI Transaction ID verified.` not `Payment confirmed from WhatsApp screenshot.`  
4. `PersonalisationProfileTest::test_spend_band_and_time_of_day_from_completed_orders` — assertion false.  
5. `WaiterMobilePwaPhaseC11Test::test_waiter_round_submission_is_idempotent_and_consumes_inventory_once` — stock stayed `1000.000` (expected `972.000`).  
6. **Error:** `WaiterMobilePwaPhaseC11Test::test_ready_to_serve_requires_all_stations_and_waiter_cannot_confirm_upi` — `ModelNotFoundException` `OrderPreparation`.

---

## 7. Confirmed defects and reproduction steps

Format: `ID | Module | Severity | Issue | Evidence | Business Impact | Recommended Fix | Effort`

| ID | Module | Severity | Issue | Evidence | Business Impact | Recommended Fix | Effort |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F-001 | Inventory / Dining | **P1** | Waiter round may not decrement recipe stock (test). | PHPUnit: stock 1000 vs 972 after place-round. | Oversell / food-cost leakage if production matches test. | Trace `OrderInventoryConsumptionService` on waiter `placeRound`; fix consume-on-accept vs place; add regression. | M |
| F-002 | Dining / Prep | **P1** | Ready-to-serve test cannot find `OrderPreparation`. | PHPUnit error L206. | Station handoff / waiter served flow may be broken. | Reproduce waiter round → bar+kitchen tickets; fix ticket creation. | M |
| F-003 | Realtime | **P2** | Dining station progress signal null. | `DiningRealtimeScopedChannelsTest` L199. | Staff UIs miss live round updates (REST still source of truth). | Fix `DiningRealtimePublisher` payload; keep REST fallback. | S |
| F-004 | Reporting | **P2** | Operational analytics idempotency assertion failed (0 vs 1). | F33 test L496. | Ops dashboards may under/over count rounds. | Reconcile event vs report query. | S |
| F-005 | Orders / tests | **P3** | Status-history copy still expects WhatsApp-screenshot wording. | OrderManagementTest vs actual `Manual UPI Transaction ID verified.` | Test debt; audit trail itself looks correct. | Update assertion to UTR copy **or** restore dual notes. | S |
| F-006 | Personalisation | **P3** | Spend band / time-of-day profile test failed. | PersonalisationProfileTest L163. | Recommendations less accurate. | Rebuild profile job + fixtures. | S |
| F-007 | Launch data | **P1** | Manual UPI enabled without QR image. | `coffee:launch-readiness` `[payment.qr]` | Customers cannot pay as designed. | Upload QR in Website Settings; re-run readiness. | S (ops) |
| F-008 | Catalog | **P1** | Incomplete sellable products (Butter Croissant image; Draft Rose Latte recipe+image). | launch-readiness | Bad storefront SKUs. | Complete or unpublish. | S (ops) |
| F-009 | Tax | **P2** | Tax enabled, GSTIN empty. | launch-readiness `[tax.gstin]` | Non-compliant invoices. | Set GSTIN or disable tax until legal identity ready. | S (ops) |
| F-010 | Launch menu | **P2** | `docs/launch-menu.md` unconfirmed. | launch-readiness | Risk of demo prices in production. | Café sign-off before prod seed. | M (ops) |
| F-011 | Payments | **P2** | No in-system refunds for paid cancels. | Financial report note; L1.2 deferred | Finance must settle outside the app; reconciliation risk. | Phase-2 refund workflow. | L |
| F-012 | Ops | **P2** | Queue worker / Reverb not verified this session. | No `reverb:start` / `queue:work` evidence | Delayed mail/WhatsApp; stale realtime. | systemd/supervisor for worker + Reverb. | S |
| F-013 | Logging | **P3** | Structured log tap historically crashed on Laravel 13 `Illuminate\Log\Logger` (fixed in this working tree if present). | Prior local logs `CustomizeFormatter` TypeError | Emergency logger noise; missed errors. | Confirm tap types Illuminate logger (already patched locally). | S |
| F-014 | Cache | **P2** | Featured catalog cache can deserialize as `__PHP_Incomplete_Class` (database cache + Eloquent collections). | Live homepage 500 then recovery helper | Storefront 500s. | Cache arrays/IDs not Eloquent; keep recovery. | M |
| F-015 | Schema/MySQL | **P2** | Default FK/index names exceed MySQL 64-char identifier limit on this host. | Migrate 1059 errors until shortened names | Fresh deploys fail mid-migrate. | Named indexes/FKs in remaining migrations; test on MySQL 8. | M |
| F-016 | Security headers | **P3** | No Content-Security-Policy; HSTS off until `APP_SEND_HSTS`. | `SecurityHeaders` middleware | XSS blast radius / HTTPS-only later. | Add CSP + HSTS in prod. | S |
| F-017 | Cashier | **P3** | Role exists, no routes/UI. | `UserRole::Cashier`, no `routes/cashier.php` | Demo inactive cashier unused. | Hide role or add panel. | S |
| F-018 | Dual storefront | **P3** | Customer Blade still orderable alongside PWA. | `/login` 200 + PWA | Split UX, double maintenance. | Freeze Blade; cutover checklist. | M |

Reproduction for F-001/F-002: `php artisan test --compact tests/Feature/WaiterMobilePwaPhaseC11Test.php`.  
Reproduction for F-007: `php artisan coffee:launch-readiness`.

---

## 8. Missing and incomplete functionality

**By café Phase-1 scope (deferred, not marketplace):** in-system refunds/void/comp; SMS; Web Push; café-collected delivery fee; rider tracking; permission-CRUD UI; production gateway credentials.

**By marketplace RFP (out of product):** restaurant discovery/search across vendors; restaurant onboarding tenancy; branches as tenants; marketplace commissions/settlements/payouts; courier assignment/reassignment; OTP-centric auth; multi-restaurant cart isolation.

**Partial:** online gateways (code, env off); WhatsApp (code, env off); PWA install/offline (dev SW unregistered); delivery (address + disclaimer only).

---

## 9. Security and financial integrity findings

| Topic | Result |
| --- | --- |
| RBAC live | Barista/waiter cannot open other panels (403). |
| Inactive staff | `is_active` required on staff attempt. |
| Sanctum/CORS | Stateful PWA origin allow-list; credentials CORS true; no `*` with cookies in `config/cors.php`. |
| Secrets | Payment secrets env-only; not in VITE. This host is **local debug**. |
| APP_DEBUG | **true** — must be false in production (stack traces). |
| Payment authority | Documented `BROWSER SUCCESS != PAID`; webhooks + amount match + idempotency in `PaymentService`. **Not live-charged.** |
| Refunds | Paid cancellations **outside** system — financial control gap (F-011). |
| Inventory | Automated consume-once **failed** (F-001) — treat as financial/stock integrity until disproved. |
| File proofs | Private disk; missing file should 404 (admin/operator dining proof). |
| OWASP | Headers present except CSP; CSRF on web; API 401/422 JSON. No dedicated pentest. Rate limit on behaviour events. |
| Tenancy | Single café — no cross-restaurant IDOR class; **cross-customer** isolation covered by Sanctum + policies (tests exist, not re-exploited). |

---

## 10. Performance and architectural concerns

- Layered controllers → services → repositories; API and Blade share domain services (good).
- Public catalog ETag/Last-Modified (live 200 + ETag).
- Caching Eloquent collections in **database** cache is fragile (F-014).
- N+1: not profiled with Telescope (disabled in phpunit). Admin dashboard historically ran many `website_settings` / CMS queries (Ignition query list on Vite 500).
- Queue/schedule exist (`expire-pending-orders`, dining escalation, behaviour prune) — **scheduler + worker not proven on this host**.
- MySQL identifier length (F-015) on fresh migrate.
- PWA Node engines `20.20.2` vs host Node 26 — risk of toolchain drift.
- Dual customer UIs increase regression surface.

---

## 11. Required fixes vs recommended enhancements

**Required before production (café):** F-001, F-002, F-007, F-008, F-009, F-010, F-012; `APP_DEBUG=false`; HTTPS + Sanctum domains; queue+Reverb; real staff (not `*@coffee.local`); confirm failing tests green.

**Recommended:** F-003–F-006, F-011 refunds, F-014 cache shape, F-015 migration names, F-016 CSP, Blade cutover, cashier role decision, enable WhatsApp/mail SMTP after templates.

**Do not build** marketplace commissions/multi-vendor unless product strategy changes.

---

## 12. Prioritized implementation roadmap

1. **P1 tests** F-001/F-002 (inventory + preparation tickets) — blocks trust in dining.  
2. **Café data** QR, GSTIN, catalog completeness, launch-menu sign-off.  
3. **Green suite** remaining PHPUnit failures.  
4. **Prod ops** TLS, workers, Reverb, mail, backups, `launch-readiness` on prod env.  
5. **P2 realtime/reporting/cache/migrations.**  
6. **P3** CSP, cashier, Blade retirement.  
7. **Phase 2** refunds, live gateways, SMS/push — after Phase-1 freeze.

Dependencies: (1) before trusting dining go-live; (2) before customer payments; (4) before public DNS.

---

## 13. Unverified functionality and testing limitations

- Full browser journey: register → cart → UTR → operator confirm → barista/chef → complete (not clicked end-to-end this audit).  
- Gateway sandboxes (disabled; **no real payments**).  
- WhatsApp/Meta templates.  
- Service worker / install prompt / iOS PWA.  
- Scheduler crontab.  
- Backup/restore drill.  
- Load, chaos, true concurrent checkout at HTTP (covered in PHPUnit only).  
- Accessibility audit (WCAG).  
- Production HTTPS hosts.  
- Cross-browser matrix.  
- Inactive-staff login UX message (inferred from code, not screenshot).  
- Marketplace scenarios **N/A**.

Isolated audit tests were **not** added to the repo (no production code changes).

---

## 14. Production-readiness verdict

### Against “Restaurant Marketplace” RFP: **NO GO**

The application is a **single-café OMS**, not a multi-restaurant marketplace. Core RFP capabilities (vendor onboarding, discovery, commissions, payouts, courier assignment) are missing by design.

### Against Sip The Soul Phase-1 café launch: **CONDITIONAL GO**

Software P1 defects F-001/F-002 are **closed** (waiter place auto-accept → inventory + tickets). PHPUnit **913/913**. **Do not public-launch** until launch-readiness blockers (QR, catalog, launch-menu) and GSTIN/tax decision plus `APP_DEBUG=false`, HTTPS, queue worker, real staff accounts.

**Release blockers now:** F-007, F-008, F-010 (owner data); F-009 if tax stays on; production hygiene. **Not** F-001/F-002.

See `PRODUCTION_READINESS_REPORT.md` for the F-001–F-018 closure matrix.

---

### Finding severity counts (this audit)

| Severity | Count | IDs |
| --- | --- | --- |
| P0 | **0** | — |
| P1 software | **0 open** | F-001, F-002 **closed** |
| P1 owner data | **2 open** | F-007, F-008 |
| P2 owner/deferred | **F-009, F-010, F-011** open as owner/deferred | F-003, F-004, F-012, F-014, F-015 **closed** |
| P3 | F-018 deferred Blade freeze | F-005, F-006, F-013, F-016, F-017 **closed** |

**Automated tests:** PHPUnit 913/913, PWA 47/47, Pint pass, tsc pass, PWA production build pass.

**Final verdict:** **NO GO** for marketplace positioning; **CONDITIONAL GO** for café Phase-1 pending owner data + production hygiene.
