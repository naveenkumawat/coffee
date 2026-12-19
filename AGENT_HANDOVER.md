# Agent handover — Sip The Soul (Phase-1 + V2 Wave 4)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `30a2b95` · Wave 2 `24b86d9` · Wave 3 `35bb8e8`.
- Wave 4 branch `feature/v2-wave4-floor-devices` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave4_iso` only.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. Waiter auto-accept vs customer pending unchanged. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–3 complete

Tenancy, POS money, inventory/procurement. Reports `WAVE_1`–`WAVE_3_VALIDATION_REPORT.md`.

## V2 Wave 4 — **complete**

KDS bump/recall, captain transfer/merge/split, kiosk pay-first, anonymous token board, floor occupancy, first-party reservations/waitlist, device heartbeat/revoke, simulated print retry. Report: `WAVE_4_VALIDATION_REPORT.md`.

PHPUnit: **971 passed, 1 skipped**. Wave 4: **6 passed**. Isolated MySQL PASS.

Next: menu channels (MENU-02–05) per updated roadmap, or DDS-06. TEN-07 waits F-009. No live PSP. No hardware print claims.

## Rules

No live payments, invented QR/GSTIN/prices, PR merge, duplicate engines. Rollback: Wave 1 `--step=4`, Wave 2 `--step=3`, Wave 3 `--step=2`, Wave 4 `--step=1`.
