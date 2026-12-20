# Agent handover — Sip The Soul (Phase-1 + V2 Wave 6)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `30a2b95` · Wave 2 `24b86d9` · Wave 3 `35bb8e8` · Wave 4 `efac656` · Wave 5 `99aca14`.
- Wave 6 branch `feature/v2-wave6-integrations-finance` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave6_iso` only.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. Waiter auto-accept vs customer pending unchanged. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–5 complete

Tenancy, POS money, inventory, floor devices, CRM. Reports `WAVE_1`–`WAVE_5_VALIDATION_REPORT.md`.

## V2 Wave 6 — **complete**

Integration registry (encrypted secrets, signed webhooks, jobs/retry), MENU-02–05, simulated aggregator inbox, settlement recon, GL/journals, simulated Tally + GST e-invoice readiness, simulated messaging. Gift A-B-A redemption ledger. Report: `WAVE_6_VALIDATION_REPORT.md`.

PHPUnit: **986 passed, 1 skipped**. Wave 6: **7 passed**. Isolated MySQL PASS.

Next: TEN-03 HO console, live PSP/aggregators when contracts exist. TEN-07 waits F-009. No live IRP/Tally/WhatsApp marketing.

## Rules

No live payments, invented QR/GSTIN/prices/provider endpoints, PR merge, duplicate engines. Rollback: W1 `--step=6`, W2 `5`, W3 `4`, W4 `3`, W5 `2`, W6 `1`.
