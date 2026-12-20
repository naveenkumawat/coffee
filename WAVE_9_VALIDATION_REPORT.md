# Wave 9 validation report — Workforce & HR

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave9-workforce-hr` (from `feature/v2-wave8-offline-pos` @ `d087918`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave9_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live salary payments, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| FIN-07 Workforce | Done (profiles, departments, outlet assign, shifts, attendance, leave, holidays, payroll) |
| FIN-08 Tasks | Done (`hr_tasks` checklists, not support tickets) |
| Self-service | Done (`/workforce/me`) |
| Labour KPIs | Done (`WorkforceReportingService`) |
| GL integration | Done (reuse `LedgerService` 5200/2200; expenses via 5100/2000) |
| Statutory payroll | Configurable `hr_payroll_rules` only. **Not** legal compliance. Payments **recorded**, not executed. |

## Reconciliation (PHPUnit)

- Overnight 22:00–06:00 = 8h scheduled; punch to 07:00 − 30m break = 8.50h, OT 0.50h.
- Overlapping roster rejected. Missed clock-out rejected until manager correction.
- Leave 3d vs 2d balance rejected; 1d approved → balance 1.00.
- Payslip: 8h × 10 + 5 allowance = 85.00; PF 10% configurable = 8.50; extra deduction 1.00; net 75.50.
- Duplicate `payroll.approve` → **1** journal (`idempotency_key`). Expense key reused → same row.
- Waiter 403 on `/administrator/workforce`; barista sees own employee number only.

## Tests

| Suite | Result |
| --- | --- |
| `Wave9WorkforceHrTest` | **3 passed** |
| Full PHPUnit | **995 passed, 1 skipped** (992 Wave 8 + 3 Wave 9) |
| Isolated MySQL | `coffee_wave9_iso` fresh → rollback `--step=1` → migrate **PASS** |

## Defects

None after targeted suite.

## Blockers

F-007–F-010, live PSP, Electron node, 80+ report catalogue, AI. No merge/deploy. Do not treat payroll as PF/ESI/PT certified.

## Registry

Existing **40** · Partial **19** · Missing **21** · External **8** (88).
