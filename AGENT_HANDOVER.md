# Agent handover — Sip The Soul (Phase-1 + V2 Wave 1)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 branch `feature/v2-wave1-tenancy` (unmerged). Isolated PHPUnit sqlite only.

## Phase-1 (preserve)

Single-café Laravel 13 OMS. Staff Blade; customer PWA. Cash + `manual_upi`; gateways off. Consume-on-accept. Cashier enum, no panel. F-011 refunds deferred. F-018 Blade customer frozen. Virtual café: `php artisan coffee:virtual-cafe`.

Owner blockers F-007–F-010 unchanged.

## V2 Wave 1 — **complete**

Kernel: shared schema `tenant_id`/`outlet_id`; tenant 1 = Sip The Soul / Main. `TenantContext` + `TenantScope`. Platform `platform_users` guard. Onboarding + café tenant/outlet settings. Cache/queue/storage/broadcast isolation (tenant 1 dual keys). Support tickets/SLA/KB. Rollback tested.

PHPUnit: **944 passed, 1 skipped**. Wave 1 isolation: **13 passed**. Report: `WAVE_1_VALIDATION_REPORT.md`.

Engineering freeze D2/D5–D7/D9/D11/D12. Next: Wave 2 cashier/split/refunds/tills/entitlements (no live PSP). Permission catalog POS-11.

## Docs

`WAVE_1_VALIDATION_REPORT.md` · `ARCHITECTURE_DECISIONS_V2.md` · `IMPLEMENTATION_BACKLOG_V2.md` · `DEVELOPMENT_ROADMAP_V2.md` · `PLATFORM_ARCHITECTURE_V2.md` · `SUPPORT_SYSTEM_REQUIREMENTS.md` · `COMPETITIVE_FEATURE_MATRIX.md` · `WAVE_0_VALIDATION_REPORT.md`.

## Rules

No live payments, invented QR/GSTIN/prices, PR merge, duplicate ticket/KOT/inventory engines. Reuse Order/Payment/Dining/Loyalty. Pint + PHPUnit on PHP.
