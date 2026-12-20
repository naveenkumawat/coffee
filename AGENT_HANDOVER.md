# Agent handover — Sip The Soul (Phase-1 + V2 Wave 5)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `30a2b95` · Wave 2 `24b86d9` · Wave 3 `35bb8e8` · Wave 4 `efac656`.
- Wave 5 branch `feature/v2-wave5-crm-marketing` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave5_iso` only.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. Waiter auto-accept vs customer pending unchanged. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–4 complete

Tenancy, POS money, inventory/procurement, floor devices. Reports `WAVE_1`–`WAVE_4_VALIDATION_REPORT.md`.

## V2 Wave 5 — **complete**

Customer 360/RFM, loyalty tiers/expiry/refund reverse, BOGO/bundles, closed-loop store credit/gift/membership, simulated campaigns, NPS→tickets, consent/export. Report: `WAVE_5_VALIDATION_REPORT.md`.

PHPUnit: **979 passed, 1 skipped**. Wave 5: **8 passed**. Isolated MySQL PASS.

Next: menu channels (MENU-02–05). TEN-07 waits F-009. CRM-06 live WhatsApp marketing stays external. No live PSP. No hardware print claims.

## Rules

No live payments, invented QR/GSTIN/prices, PR merge, duplicate engines. Rollback: Wave 1 `--step=5`, Wave 2 `--step=4`, Wave 3 `--step=3`, Wave 4 `--step=2`, Wave 5 `--step=1`.
