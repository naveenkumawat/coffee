# Agent handover — Sip The Soul (Phase-1 + V2 Wave 9)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `30a2b95` · Wave 2 `24b86d9` · Wave 3 `35bb8e8` · Wave 4 `efac656` · Wave 5 `99aca14` · Wave 6 `e7a7c55` · Wave 7 `106e944` · Wave 8 `d087918`.
- Wave 9 branch `feature/v2-wave9-workforce-hr` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave9_iso` only.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–8 complete

Reports `WAVE_1`–`WAVE_8_VALIDATION_REPORT.md`.

## V2 Wave 9 — **complete**

Workforce/HR: profiles, roster, attendance corrections, leave, configurable payroll snapshots, expenses/advances, checklists, self-service, labour KPIs, GL post via existing `LedgerService`. Report: `WAVE_9_VALIDATION_REPORT.md`.

Do not claim statutory payroll compliance. Salary payments are recorded, not executed.

Next: AI extras, live PSP/aggregators, Electron node. TEN-07 waits F-009.

## Rules

No live payments, invented QR/GSTIN/prices/provider endpoints, PR merge, duplicate engines. Rollback: W1 `--step=9` … W9 `--step=1`.
