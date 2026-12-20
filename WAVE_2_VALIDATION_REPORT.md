# Wave 2 validation report — POS money path

**Date:** 2026-12-19  
**Branch:** `feature/v2-wave2-pos-money` (from `feature/v2-wave1-tenancy` @ `30a2b95`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave2_iso` migrate/rollback/reapply. Live `coffee` not migrated. No charges, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| POS-11 permissions + custom roles + outlet membership | Done |
| POS-02 cashier panel `/cashier` | Done (walk-in, takeaway, dine-in, quick) |
| POS-01 / POS-08 | Done via `OrderService` + promo_code |
| POS-03 / PAY-07 split / mixed / partial tender | Done (`PaymentService::captureTender`) |
| POS-05 F-011 refunds | Done (compensating `kind=refund` rows, idempotent) |
| POS-06 voids | Done (`voidUnpaidRetailOrder` / dining cancel) |
| TEN-08 / POS-07 till + day-end | Done (open/close, expected cash, variance) |
| TEN-04 plans / manual subscriptions / entitlements | Done (no PSP) |
| TEN-02 extra outlets | Done (`createOutlet`) |
| Devices register / revoke | Done |
| Support escalate / assign / KB publish | Done |
| Audit + existing financial/ops reports | Done (tenant-scoped) |
| TEN-07 GST overlay | **Blocked** F-009 (no invented GSTIN) |
| POS-10 multi-terminal dining lock | Partial: order/till `lockForUpdate` only |
| PAY-02 live gateways | Deferred (env-off) |

## Tests

| Suite | Result |
| --- | --- |
| `Wave2PosMoneyTest` | **11 passed** |
| Full PHPUnit | **955 passed, 1 skipped** (944 Wave 1 + 11 Wave 2) |
| Isolated MySQL | `migrate:fresh` → rollback step 2 → migrate on `coffee_wave2_iso` **PASS** |

Coverage: two tenants, second outlet, cashier vs manager vs platform, split tender, idempotent capture/refund, till close idempotent, entitlement 403, tenant-1 cache keys unchanged, Wave 1+2 rollback.

Virtual café not re-run. Dusk is not installed; cashier/support flows covered by HTTP feature tests. Live `APP_URL` not opened.

## Reconciliation

Till test: opening 20.00 + cash capture 5.00 = expected 25.00; close 25.00; second close ignored (idempotent). Refunds never mutate capture rows. Remaining due cannot go negative.

## Defects closed

- Wave 1 rollback `--step=1` no longer drops `tenants` after Wave 2; tests use `--step=2`.
- SQLite `down()` must drop `payment_attempts_order_id_kind_status_index` before dropping `kind`.

## Blockers / non-goals

- F-007–F-010, live PSP, aggregators, offline node, print agent, IRP.
- Do not merge this branch, PR #2, or deploy.
- Platform agents cannot tender or refund.

## Changed modules

`PaymentService` tenders/refunds; `OrderService` guest cash + POS void; `PosBillingService`; `TillSessionService`; `EntitlementService`; `DeviceService`; permission catalog; cashier Blade POS; platform plans/KB; admin devices/audit; migration `2026_12_19_180000_create_v2_wave2_pos_tables.php`.
