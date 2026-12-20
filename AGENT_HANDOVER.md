# Agent handover — Sip The Soul (Phase-1 + V2 RC1 + UAT demo)

## Git

- Phase-1 PR **#2** OPEN MERGEABLE `validate/virtual-cafe` → `main`. Do not merge/deploy.
- Wave 10 `feature/v2-wave10-ai-intelligence` @ `c170b7b` (unmerged).
- RC branch `release/v2.0.0-rc1` from Wave 10. Isolated PHPUnit sqlite + MySQL `coffee_v2_rc1_iso` + E2E sqlite `/tmp/coffee_v2_rc_e2e.sqlite` only. Never live `coffee`.

## Phase-1 (preserve)

Consume-on-accept. Financial refund does not restore inventory. F-007–F-010. F-018 Blade customer frozen.

## Waves 1–10 complete

Reports `WAVE_1`–`WAVE_10_VALIDATION_REPORT.md`.

## V2 RC1 — **conditional candidate** (not go-live)

Internally implementable gaps closed without fabricating integrations. Independent edge sqlite runtime (`EdgeRuntimeService`, `php artisan edge:runtime`). Named reports (10). Fraud refund velocity. Dining auto-accept config. Menu board `/display/menu`.

Executed: PHPUnit **1003 passed, 1 skipped**; Playwright **3 passed** on `:9876`; PWA typecheck/build; MySQL `coffee_v2_rc1_iso` migrate/rollback `--step=1`/reapply.

Reports: `V2_FINAL_FEATURE_MATRIX.md`, `V2_BROWSER_E2E_REPORT.md`, `V2_SECURITY_PERFORMANCE_REPORT.md`, `V2_PRODUCTION_READINESS_REPORT.md`, `V2_DEPLOYMENT_ROLLBACK_GUIDE.md`.

Registry (executed): Existing **72** · Partial **8** · Missing **0** · External **8**.

Verdict: **CONDITIONAL RC**. No main merge, no deploy, no live charges.

## Isolated UAT/demo

Reset: `php artisan v2:demo-uat --reset` on MySQL `coffee_v2_uat_iso` only. URL `http://127.0.0.1:9877`. Password `Demo-UAT-2026!`. Playwright UAT **11 passed**. Reports: `V2_UAT_REPORT.md`, `V2_DEMO_ACCESS_GUIDE.md`, `V2_RELEASE_BLOCKERS.md`, `V2_RELEASE_MANIFEST.md`.

Final PHPUnit **1008 passed, 1 skipped**. Verdict: **conditional software-pilot GO; production / main merge NO-GO**.

## Rules

No live payments, invented QR/GSTIN/prices/provider endpoints, PR merge, duplicate engines. Rollback: W1 `--step=10` … W10 `--step=1` (RC added no migration).
