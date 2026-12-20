# Implementation backlog V2 (88 features, dependency order)

Reuse existing modules. No duplicate engines. Wave 1–3 **frozen** below. Next: original floor-device Wave (KDS/captain) unless owner reassigns again.

Legend: E Existing · P Partial · M Missing · X External. Effort S/M/L/XL.

## Frozen Wave 1 (P0) — **done** on `feature/v2-wave1-tenancy`

Evidence: `WAVE_1_VALIDATION_REPORT.md`. PHPUnit **944 passed, 1 skipped**.

| Order | ID | Status | Reuse | Depends | Effort |
| --- | --- | --- | --- | --- | --- |
| 1 | TEN-01 | **Done** | — | D1 | L |
| 2 | TEN-05 | **Done (kernel)** | Eloquent scopes, policies | TEN-01 | XL start |
| 3 | TEN-06 | **Done** | — | D4 | M |
| 4 | SUP-07 | **Done** | `CmsFaqItem`, `DocumentationCatalog` | TEN-01 | M |
| 5 | SUP-01 | **Done** | notify/events pattern | TEN-05, SUP-07 | L |
| 6 | SUP-02 | **Done** | same SupportTicketService | SUP-01 | M |
| 7 | SUP-03 | **Done** | same engine, platform guard | TEN-06, SUP-01 | L |
| 8 | SUP-04 | **Done** | Blade internal layout | SUP-03 | L |
| 9 | SUP-09 | **Done** | private disk (payment proofs) | SUP-01 | M |
| 10 | SUP-10 | **Done** | Order/PaymentAttempt FKs | SUP-01 | S |
| 11 | SUP-05 | **Done** | outlet TZ on SLA clocks | SUP-01, D5 | M |
| 12 | SUP-06 | **Done** | `EscalateSupportTicketJob` | SUP-05 | M |
| 13 | SUP-08 | **Done** | scoped reporting via TenantScope | SUP-01 | S |

**Out of Wave 1:** POS, refunds, entitlements PSP, aggregators, offline.

## Frozen Wave 2 (P1 money + outlets) — **done** on `feature/v2-wave2-pos-money`

Evidence: `WAVE_2_VALIDATION_REPORT.md`. PHPUnit **955 passed, 1 skipped**.

| Order | ID | Status | Reuse | Depends | Effort |
| --- | --- | --- | --- | --- | --- |
| 14 | TEN-02 | **Done** | `CafeTable` stays outlet-scoped | TEN-01 | L |
| 15 | TEN-07 | P blocked F-009 | `TaxCalculator`, website GSTIN | TEN-02, F-009 owner | M |
| 16 | TEN-04 | **Done** | flags; **no** live billing (D2) | TEN-01 | M |
| 17 | TEN-08 | **Done** | till sessions | TEN-02 | M |
| 18 | POS-11 | **Done** | `UserRole` + policies | D3, TEN-05 | M |
| 19 | FIN-09 | **Done** | `OrderStatusHistory` + audit_events | POS-11 | M |
| 20 | POS-02 | **Done** | cashier `/cashier` | POS-11, TEN-08 | M |
| 21 | POS-01 | **Done** | `OrderService` | POS-02 | L |
| 22 | POS-08 | **Done** | `PromotionService` promo_code | POS-01 | S |
| 23 | PAY-01 | E | keep catalog/eligibility | — | S preserve |
| 24 | POS-03 / PAY-07 | **Done** | `PaymentService` + attempts | PAY-01, POS-01 | L |
| 25 | POS-05 | **Done** (F-011) | compensating attempts | POS-03, FIN-09 | L |
| 26 | POS-06 | **Done** | cancel/round cancel + POS void | POS-11, KOT-01 | M |
| 27 | POS-07 | **Done** | till close + `FinancialReportingService` | POS-02 | M |
| 28 | POS-10 | Partial | order/till locks; full Reverb multi-terminal later | TEN-08 | L |
| 29 | PAY-02 | P/X | existing gateway manager, **env-off** | D2/KYC later | M code / X live |
| 30 | AI-03 | P preserve | `OrderSecurityService` | POS-05, POS-10 | M |

PAY-02 **code paths only**; live credentials out of freeze.

## Preserve (no rewrite; scope when tables gain tenant_id)

| ID | Status | Module |
| --- | --- | --- |
| KOT-01 | E | `OrderPreparation` |
| MENU-01 | E | Product catalog |
| MENU-06 | E | Recipe costing |
| INV-01 | E | consume-on-accept (Wave 3 outlet+lots) |
| INV-02 | P | refill + expiry write-off; dedicated expiry alerts remaining |
| CRM-02 | E | loyalty ledger |
| CRM-03 | E | referrals/campaigns |
| CRM-07 | E | recommendations |
| FIN-01 | E | financial reports |
| FIN-02 | E | inventory/ops reports |
| OFF-05 | P | PWA shell |

## Wave 3 Inventory & Procurement — **done** on `feature/v2-wave3-inventory-procurement`

Owner reassigned Wave 3 from floor devices to INV. Evidence: `WAVE_3_VALIDATION_REPORT.md`. PHPUnit **965 passed, 1 skipped**.

INV-03–09, INV-01 outlet balances, INV-02 expiry write-off, MENU-06 production actual/theoretical.

## Wave 4 Floor & devices — **done** on `feature/v2-wave4-floor-devices`

Evidence: `WAVE_4_VALIDATION_REPORT.md`. PHPUnit **971 passed, 1 skipped**.

KDS-02, CAP-03, TOK-04, KSK-05, FLR-09, POS-04, RSV-07 (first-party), TEN-08 heartbeat/kind, POS-09 print jobs (simulated), INV-02 expiry notifications.

Remaining floor: DDS-06, WCD-08 hardware, OFF-03 live printers.

## Wave 5 CRM, loyalty & marketing — **done** on `feature/v2-wave5-crm-marketing`

Evidence: `WAVE_5_VALIDATION_REPORT.md`. PHPUnit **979 passed, 1 skipped**.

CRM-01 (360/RFM), CRM-02 (tiers/expiry/refund reverse), CRM-03 (simulated campaigns), CRM-04 (NPS tickets), CRM-05 (closed-loop wallet), CRM-07 (360 upsell). CRM-06 live WhatsApp remains External.

## Wave 6 Integrations, menu & finance — **done** on `feature/v2-wave6-integrations-finance`

Evidence: `WAVE_6_VALIDATION_REPORT.md`. PHPUnit **986 passed, 1 skipped**.

MENU-02–05, PAY-05, simulated PAY-03/FIN-05/FIN-06/CRM-06, integration registry, gift A-B-A fix.

## Later (X gated)

PAY-03 live, PAY-04, PAY-06, CRM-06 live, FIN-05 live Tally, FIN-06 IRP, RSV-07 partners.

## Wave 7 Enterprise & SaaS — **done** on `feature/v2-wave7-enterprise-saas`

Evidence: `WAVE_7_VALIDATION_REPORT.md`. PHPUnit **989 passed, 1 skipped**.

TEN-03 HO console, TEN-09 portability, FIN-04 saved reports, trials/renewal (no PSP), brands, config inheritance, audited platform access.

## Wave 8 Offline POS & edge node — **done** on `feature/v2-wave8-offline-pos`

Evidence: `WAVE_8_VALIDATION_REPORT.md`.

OFF-01 cash-only edge billing (120h cap, simulated). OFF-02 durable sync. OFF-05 PWA shell preserved. OFF-03/04 still External/partial hardware.

## Wave 9 Workforce & HR — **done** on `feature/v2-wave9-workforce-hr`

Evidence: `WAVE_9_VALIDATION_REPORT.md`. FIN-07/FIN-08.

## Wave 10 AI & BI — **done** on `feature/v2-wave10-ai-intelligence`

Evidence: `WAVE_10_VALIDATION_REPORT.md`. AI-01/02/05, FIN-03 engine.

## Remaining after Wave 10

See outstanding table in `WAVE_10_VALIDATION_REPORT.md` (TEN-07/F-009, live PAY/CRM/FIN adapters, OFF-03/04, INV-10, AI-03/04, aggregators).

## Count check

Wave1 13 + Wave2 17 + Wave3 INV-03–09 + preserve 11 + later:  
TEN 9, SUP 10, POS 11, floor 9, MENU 6, INV 10, PAY 7, CRM 7, FIN 9, OFF 5, AI 5 = 88.  
PAY-07 listed with POS-03 (same work).

## Wave 1–10 non-goals

Marketplace, aggregators, live print agent, IRP, Tally, kiosk hardware, paid LLM APIs, inventing QR/GSTIN/prices, merging PR #2, five-day field certification, statutory payroll certification.
