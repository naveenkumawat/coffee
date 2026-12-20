# Agent handover — Sip The Soul (Phase-1 + V2 Wave 8)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 1 `30a2b95` · Wave 2 `24b86d9` · Wave 3 `35bb8e8` · Wave 4 `efac656` · Wave 5 `99aca14` · Wave 6 `e7a7c55` · Wave 7 `106e944`.
- Wave 8 branch `feature/v2-wave8-offline-pos` (unmerged). Isolated PHPUnit sqlite + MySQL `coffee_wave8_iso` only.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–7 complete

Reports `WAVE_1`–`WAVE_7_VALIDATION_REPORT.md`.

## V2 Wave 8 — **complete**

Outlet edge node, cash-only offline POS/KDS/tokens, catalog cache, outbox/inbox sync, UUID/invoice seq, consume-once stock, 120-hour cap, device revoke after reconnect. Report: `WAVE_8_VALIDATION_REPORT.md`.

Simulated five-day clock only — not real-world certification.

Next: FIN-07/08, live PSP/aggregators, Electron/SQLite process. TEN-07 waits F-009.

## Rules

No live payments, invented QR/GSTIN/prices/provider endpoints, PR merge, duplicate engines. Rollback: W1 `--step=8` … W8 `--step=1`.
