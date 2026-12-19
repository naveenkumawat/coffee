# Agent handover — Sip The Soul (Phase-1 + V2 Wave 3)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `feature/v2-wave1-tenancy` @ `30a2b95`.
- Wave 2 `feature/v2-wave2-pos-money` @ `24b86d9`.
- Wave 3 branch `feature/v2-wave3-inventory-procurement` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave3_iso` only.

## Phase-1 (preserve)

Single-café Laravel 13 OMS. Cash + `manual_upi`; gateways off. Consume-on-accept. F-018 Blade customer frozen. Owner blockers F-007–F-010. **Financial refund must not restore consumed inventory.**

## V2 Wave 1 — complete

Tenant 1 Sip The Soul, platform guard, support kernel. Report: `WAVE_1_VALIDATION_REPORT.md`.

## V2 Wave 2 — complete

Cashier POS, split tender, F-011 refunds, voids, tills, plans/manual entitlements, devices, audit. Report: `WAVE_2_VALIDATION_REPORT.md`. PHPUnit then **955 passed, 1 skipped**.

## V2 Wave 3 — **complete**

One `InventoryService` ledger. Suppliers, PR/PO/GRN, invoices/credit notes, lots/FEFO/expiry, transfers, production, stocktake, reorder/valuation. Report: `WAVE_3_VALIDATION_REPORT.md`.

PHPUnit: **965 passed, 1 skipped**. Wave 3: **10 passed**. Isolated MySQL `coffee_wave3_iso` PASS.

Next: original floor devices (KDS/captain/kiosk/tokens) as Wave 4 in the updated roadmap. TEN-07 waits F-009. INV-10 not started. No live PSP.

## Rules

No live payments, invented QR/GSTIN/prices, PR merge, duplicate stock engines. Pint + PHPUnit on PHP. Rollback steps: Wave 1 `--step=3`, Wave 2 `--step=2`, Wave 3 `--step=1`.
