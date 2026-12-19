# Agent handover — Sip The Soul (Phase-1 + V2 Wave 2)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `feature/v2-wave1-tenancy` @ `30a2b95`.
- Wave 2 branch `feature/v2-wave2-pos-money` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave2_iso` only.

## Phase-1 (preserve)

Single-café Laravel 13 OMS. Cash + `manual_upi`; gateways off. Consume-on-accept. F-018 Blade customer frozen. Owner blockers F-007–F-010.

## V2 Wave 1 — complete

Tenant 1 Sip The Soul, platform guard, support kernel. Report: `WAVE_1_VALIDATION_REPORT.md`.

## V2 Wave 2 — **complete**

Cashier POS, split tender, F-011 refunds (compensating rows), voids, tills, plans/manual entitlements, devices, audit, support escalate/KB. Permissions + custom roles. Platform cannot tender/refund.

PHPUnit: **955 passed, 1 skipped**. Wave 2: **11 passed**. Report: `WAVE_2_VALIDATION_REPORT.md`.

Next: Wave 3 floor devices / print. TEN-07 waits F-009. No live PSP.

## Rules

No live payments, invented QR/GSTIN/prices, PR merge, duplicate engines. Pint + PHPUnit on PHP.
