# V2 production readiness — RC1

**Date:** 2026-12-20  
**Verdict:** **CONDITIONAL RELEASE CANDIDATE** — internally complete for first-party IDs; **not** a production go-live. **Do not merge `main`. Do not deploy.**

## Candidate

| Item | Value |
| --- | --- |
| Branch | `release/v2.0.0-rc1` from Wave 10 `c170b7b` |
| Isolated DBs | PHPUnit `:memory:`; E2E sqlite `/tmp/coffee_v2_rc_e2e.sqlite`; MySQL `coffee_v2_rc1_iso` |
| Live `APP_URL` / `coffee` | Unused this programme |
| Payments | Cash + manual UPI only; gateways off |
| LLM | Deterministic adapter; no paid provider |

## Executed gates

| Gate | Result |
| --- | --- |
| PHPUnit | **1003 passed, 1 skipped** (1004 tests; skip is the existing expected skip) |
| Isolated MySQL migrate / rollback `--step=1` / reapply | PASS (`coffee_v2_rc1_iso`) |
| Playwright | **3 passed** isolated `:9876` |
| Customer PWA `npm run typecheck` | PASS |
| Customer PWA `npm run build` | PASS (`dist/sw.js` cache `ee7c53e72a61`) |
| Pint `--dirty` | PASS |
| Live charges / messages / deploy | Not performed (correct) |

## Feature reconciliation

Planning registry at Wave 10: 44 Existing / 17 Partial / 19 Missing / 8 External.

Executed registry: **72 Existing / 8 Partial / 0 Missing / 8 External**. Missing rows were implemented across Waves 1–10 + RC-01 and were not re-labelled until this matrix. See `V2_FINAL_FEATURE_MATRIX.md`.

Every ID has either implementation + executed evidence, or a precise unresolved dependency (external / hardware / legal / owner).

## Confirmed defects

None open from this RC cycle.

## Unresolved dependencies (block production go-live, not RC classification)

- Owner F-007–F-010 (QR, GSTIN, frozen catalogue)
- Live PSP KYC and charges
- WhatsApp WABA, Tally, GST IRP
- Aggregators, INV-10 marketplace
- ESC/POS, terminals, DDS/WCD hardware
- Statutory payroll / legal
- 5-day field offline certification
- Populated production backup/restore drill on a staging clone (not live `coffee`)

## What is not claimed

- Competitor 80+ report titles
- Marketplace
- Paid LLM
- Auto purchase / refund / price / payroll
- SLA 99.5%
- Physical multi-terminal 5-day offline

## Release verdict

**Ship internally as V2.0.0-RC1 for staging review.** Production cutover requires owner legal identity, contracted integrations, hardware, and an approved merge. Rollback remains Wave 1 `--step=10` … Wave 10 `--step=1` (RC added no new migration).
