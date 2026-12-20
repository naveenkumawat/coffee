# Wave 6 validation report — Integrations, menu & finance

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave6-integrations-finance` (from `feature/v2-wave5-crm-marketing` @ `99aca14`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave6_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live charges, messages, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| Integration registry / credentials / health / jobs | Done (encrypted secrets, HMAC, retry) |
| MENU-02 Combos | Done (`ComboService`) |
| MENU-03 Channel pricing | Done (`channel_listings`) |
| MENU-04 Channel availability / schedules | Done |
| MENU-05 HO menu push | Done (dirty-outlet conflict) |
| PAY-03 Aggregator ingest | Simulated signed inbox only — **no live partners** |
| PAY-05 Settlement recon | Done vs `PaymentAttempt` / aggregator orders |
| PAY-02 Webhooks | Existing signed + duplicate protection reused |
| FIN-05 GL + Tally interface | Double-entry journals; simulated Tally JSON — **no live Tally** |
| FIN-06 GST e-invoice | Simulated IRN — **no IRP** |
| CRM-06 Messaging interfaces | Simulated WhatsApp/SMS/email — **no live send** |
| Gift A-B-A redemption | Fixed via `gift_card_redemptions` unique keys |

## Tests

| Suite | Result |
| --- | --- |
| `Wave6IntegrationsFinanceTest` | **7 passed** |
| Full PHPUnit | **986 passed, 1 skipped** (979 Wave 5 + 7 Wave 6) |
| Isolated MySQL | `coffee_wave6_iso` fresh → rollback `--step=1` → migrate **PASS** |

Coverage: gift A-B-A; combo + channel price/availability; HO push conflict; signed aggregator ingest/dedupe/cancel-after-accept; invalid signature; settlement discrepancy; balanced trial balance; unbalanced journal reject; job retry; GST/Tally/messaging simulated; webhook HTTP; admin 403; cross-tenant connection hide. Browser E2E **unverified** (no Dusk; live APP_URL not opened).

## Reconciliation

- Gift: A then B then replay A leaves 5.00 on a 10.00 card (two redemption rows).
- Journals: trial-balance net `0.00`; unbalanced post rejected.
- Settlements: unmatched reference → `discrepancy`.
- Aggregator: partner_order_id unique per tenant; HMAC required.

## External dependencies (unchanged live)

Zomato/Swiggy, Razorpay KYC enablement, Tally/Zoho, GST IRP, Meta marketing templates, rider networks, dynamic UPI QR.

## Blockers / non-goals

- F-007–F-010, live PSP, invented provider endpoints, TEN-03 console, merge/deploy, live `coffee`.
- Rollback: W1 `--step=6` … W6 `--step=1`.

## Registry

Existing **33** · Partial **19** · Missing **28** · External **8** (88).
