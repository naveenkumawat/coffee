# V2 browser E2E report — isolated RC1

**Date:** 2026-12-20  
**Runner:** Playwright Chromium `@playwright/test` 1.57 against `http://127.0.0.1:9876`  
**App DB:** sqlite `/tmp/coffee_v2_rc_e2e.sqlite` (never `coffee`, never live `APP_URL`)  
**Queue / cache / session:** `sync` / `array` / `file`  
**Seed:** `RcIsolatedSeeder` (`rc.owner@example.test`, `rc.cashier@example.test`)  
**Spec:** `tests/e2e/rc.spec.ts`

Live production URL and database were not used. No live charges or messages.

## Result

| Suite | Result |
| --- | --- |
| Playwright | **3 passed** (2.8s, 1 worker) |

## Cases executed

| Case | What ran | Result |
| --- | --- | --- |
| Health + public surfaces | `GET /up`; `/display/menu`; `/display/tokens`; `/kiosk`; guest login pages for cashier, administrator, chef, waiter, platform | PASS |
| Cashier purchase path | Sign in → open till (or reuse open till) → New ticket → Create ticket → Record cash tender | PASS |
| Owner reports | Sign in administrator → `/administrator/reports/named` heading visible | PASS |

## Complementary non-browser acceptance (same RC, isolated PHPUnit sqlite `:memory:`)

These are **not** claimed as Playwright. They cover workflows the browser suite does not drive end-to-end:

| Workflow | Test | Result |
| --- | --- | --- |
| Purchase → tender → payroll GL → second tenant isolation | `RcAcceptanceTest` | PASS |
| Named reports, edge sqlite persist/ack/dedupe, dining auto-accept, audit pack, RBAC on reports | `RcFeatureCompletionTest` | PASS |
| Cross-tenant SavedReport IDOR, assistant injection block, tenant export, metric latency, refund velocity | `RcHardeningTest` | PASS |
| Parallel checkout / stock | `ConcurrentOrderingIntegrityTest` (isolated MySQL `coffee_rc1_parallel_*`) | PASS |
| Edge sync / reconnect analog | Wave 8 + `EdgeRuntimeService` | PASS analog |

## Not executed in browser (do not treat as PASS)

- Live PSP, WhatsApp, Tally, IRP
- Hardware ESC/POS, DDS panels, WCD, weighers
- True multi-day disconnected Electron node
- Simultaneous cloud + edge sales on two physical terminals
- Interrupted sync mid-flight on a real LAN
- Customer PWA `:4174` this cycle (typecheck/build only; see production readiness)

## Defects found in E2E

None remaining after locator strict-mode fix (`New ticket` exact) and guest-only chef/waiter/platform checks (authenticated owner must not visit other panel logins).
