# Wave 10 validation report — AI & business intelligence

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave10-ai-intelligence` (from `feature/v2-wave9-workforce-hr` @ `63be7e4`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave10_iso` migrate/rollback/reapply. Live `coffee` not migrated. No paid LLM, live charges, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| AI-01 Read-only assistant | Done (`AssistantService` + deterministic adapter; citations; injection block) |
| AI-02 Forecasting | Done (day-of-week mean; holdout MAE/MAPE; limitations stated) |
| AI-05 Upsell surface | Done (reuses `RecommendationService` menu context + line popularity) |
| FIN-03 Report engine | Done (allow-listed metrics, filters, CSV, schedule). Not 80 competitor report titles. |
| Insights / alerts | Done (anomalies, inventory recs pending approval, daily summary) |
| Support KB classify | Done (`SupportAssistantService`) |
| Auto purchase/refund/price/payroll | **Forbidden** (`executeRecommendation` always throws) |

## Forecast metrics (PHPUnit synthetic)

| Field | Value |
| --- | --- |
| Sample size | 10 daily totals (₹10.00 each, 1–10 Mar 2026 synthetic) |
| Holdout days | 3 |
| MAE / MAPE | Computed from day-of-week mean of train split |
| Limitation | Not production demand certification; naive seasonal mean only |

## Ledger check

`sales_total` equals `SUM(orders.total_amount)` for completed rows in the same tenant.

## Tests

| Suite | Result |
| --- | --- |
| `Wave10AiIntelligenceTest` | **3 passed** |
| Full PHPUnit | **998 passed, 1 skipped** (995 Wave 9 + 3 Wave 10) |
| Isolated MySQL | `coffee_wave10_iso` fresh → rollback `--step=1` → migrate **PASS** |

## Defects

None after targeted suite.

## Outstanding feature gaps

| ID | Status | Depends | Acceptance still open |
| --- | --- | --- | --- |
| TEN-07 | Blocked | F-009 owner GSTIN | Per-outlet GSTIN; do not invent |
| F-007–F-010 | Blocked | Owner | Phase-1 freeze items |
| PAY-02/03/04/06 | External | KYC, live PSP | Live charges/refunds; no invented endpoints |
| CRM-06 live WhatsApp | External | WABA | Real Meta send |
| FIN-05 live Tally | External | Tenant books | Live accounting push |
| FIN-06 IRP | External | GSTIN + IRP | Live e-invoice |
| FIN-09 | Partial | Audit coverage | Unified void/price-override/impersonation pack |
| OFF-03 | Partial/X | Print agent | Live ESC/POS |
| OFF-04 | External | Hardware vendors | Terminals/weighers |
| OFF-05 | Partial | PWA | Keep shell-only; never cache payments |
| INV-10 | External | Supplier network | Marketplace prices; do not invent |
| AI-03 | Partial | POS money | Extra fraud velocity beyond Wave 10 flags |
| AI-04 | Partial | Aggregators | Channel auto-accept |
| DDS-06 / WCD-08 | Partial/X | Hardware | Display boards / webhooks |
| Aggregators | Out of freeze | Contracts | No fake Zomato/Swiggy |
| Competitor 80+ named reports | Gap vs FIN-03 engine | Product | Optional titles; do not copy competitor catalogue |
| Electron SQLite node | Gap vs OFF-01 analog | Wave 8 store | Separate process / field 5-day cert |
| Statutory payroll | Explicit non-claim | Legal | Wave 9 rules stay configurable only |

## Blockers

F-007–F-010, F-009 GSTIN, live PSP/WhatsApp/IRP/Tally, hardware, aggregators, paid LLM. No merge/deploy.

## Registry

Existing **44** · Partial **17** · Missing **19** · External **8** (88).
