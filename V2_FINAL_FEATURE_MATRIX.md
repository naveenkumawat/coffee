# V2 final feature matrix — Sip The Soul RC1

**Date:** 2026-12-20  
**Baseline:** `feature/v2-wave10-ai-intelligence` @ `c170b7b`  
**Branch:** `release/v2.0.0-rc1`  
**Catalog:** 88 IDs from `COMPETITIVE_FEATURE_MATRIX.md` (planning statuses there are Wave-0; this file is executed status).

Legend: **Existing** first-party capability with implementation + executed tests. **Partial** ships analogously but acceptance remains open. **Missing** no first-party domain (none remain that are internally implementable). **External** third-party, hardware, legal, or owner identity.

Wave-10 registry (44 / 17 / 19 / 8) counted planning rows that Waves 1–10 already implemented. This recategorization does not invent integrations.

## Totals

| Status | Count |
| --- | --- |
| Existing | **72** |
| Partial | **8** |
| Missing | **0** |
| External | **8** |
| **Total** | **88** |

Index: TEN 8E/1P · SUP 10E · POS 10E/1P · Floor 7E/2P · MENU 6E · INV 9E/1X · PAY 3E/1P/3X · CRM 6E/1X · FIN 6E/1P/2X · OFF 2E/2P/1X · AI 5E.

## TEN

| ID | Status | Evidence / remaining |
| --- | --- | --- |
| TEN-01 Tenant | Existing | Wave 1 tenants; IDOR in `RcAcceptanceTest` / `RcHardeningTest` |
| TEN-02 Outlets | Existing | Outlet scope + staff assignment |
| TEN-03 Head office | Existing | `HeadOfficeService` + owner Blade |
| TEN-04 Subscriptions | Existing | Entitlements; disabled module 403 |
| TEN-05 Isolation | Existing | `TenantContext` + global scopes |
| TEN-06 Platform operator | Existing | Platform guard; cannot `pos.tender` |
| TEN-07 GSTIN / legal | Partial | Blocked on owner F-009; do not invent GSTIN |
| TEN-08 Devices | Existing | Device registry Wave 4 |
| TEN-09 Onboarding / migration | Existing | `TenantService` onboard + `TenantPortabilityService` export |

## SUP

SUP-01–SUP-10 **Existing** (tickets, SLA, KB, agent portal, attachments). Wave 1.

## POS

| ID | Status | Remaining |
| --- | --- | --- |
| POS-01–09, POS-11 | Existing | Till, split, merge, refund, void, day-end, coupons, bill, controls |
| POS-10 Multi-terminal | Partial | Locks + edge events exist; not 5-day multi-device field cert |

## Floor

| ID | Status | Remaining |
| --- | --- | --- |
| KOT-01, KDS-02, CAP-03, TOK-04, KSK-05, RSV-07, FLR-09 | Existing | Wave 4 + Phase-1 |
| DDS-06 Menu board | Partial | `/display/menu` simulated board; not certified DDS hardware |
| WCD-08 Waiter call | Partial | `DiningServiceRequest`; not WCD hardware/webhooks |

## MENU / INV

MENU-01–06 **Existing**. INV-01–09 **Existing**. INV-10 **External** (supplier marketplace; do not invent prices).

## PAY

| ID | Status | Remaining |
| --- | --- | --- |
| PAY-01 Cash / manual UPI | Existing | Browser E2E cash tender + PHPUnit |
| PAY-02 Online gateways | Partial | Stubs only; no live PSP |
| PAY-03 Aggregator centre | External | No Zomato/Swiggy contract |
| PAY-04 Delivery / riders | External | No rider network |
| PAY-05 Reconciliation | Existing | Simulated recon Wave 6 |
| PAY-06 Dynamic bill QR | External | Owner F-007 QR; no Pay+ analog |
| PAY-07 Split tender | Existing | Wave 2 |

## CRM / FIN

CRM-01–05, CRM-07 **Existing**. CRM-06 **External** (live WhatsApp / WABA).

| ID | Status | Remaining |
| --- | --- | --- |
| FIN-01, FIN-02, FIN-04 | Existing | Report engine + filters/export |
| FIN-03 Named catalogue | Partial | 10 first-party named reports; not competitor 80+/94+ titles |
| FIN-05 Tally/Zoho | External | No tenant books push |
| FIN-06 GST e-invoice | External | Needs GSTIN + IRP |
| FIN-07 Workforce | Existing | Roster, attendance, configurable payroll (not statutory) |
| FIN-08 Tasks | Existing | Wave 9 |
| FIN-09 Staff audit pack | Existing | `StaffAuditService` voids/overrides/impersonation |

## OFF / AI

| ID | Status | Remaining |
| --- | --- | --- |
| OFF-01 Offline billing | Existing | Independent sqlite `EdgeRuntimeService` + `edge:runtime`; analog, not Electron 5-day cert |
| OFF-02 Sync protocol | Existing | Wave 8 idempotent events |
| OFF-03 Printers / drawer | Partial | No live ESC/POS agent |
| OFF-04 Terminals / weighers | External | Hardware vendors |
| OFF-05 Customer PWA offline | Partial | Shell-only SW; payments never cached |
| AI-01–05 | Existing | Assistant, forecast, refund velocity, dining auto-accept config, upsell. No paid LLM. No auto purchase/refund/price/payroll |

## Unresolved dependencies (not defects)

Owner: F-007–F-010, F-009 GSTIN.  
External: live PSP, WABA, Tally, IRP, aggregators, INV-10, ESC/POS, terminals.  
Legal: statutory payroll.  
Product: competitor 80+ report titles, marketplace freeze.

Marketplace boundary **preserved**.
