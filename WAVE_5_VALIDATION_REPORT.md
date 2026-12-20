# Wave 5 validation report — CRM, loyalty & marketing

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave5-crm-marketing` (from `feature/v2-wave4-floor-devices` @ `efac656`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave5_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live payments, marketing sends, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| CRM-01 Customer 360 + tenant RFM | Done (`CrmService`). POS guest merge deferred |
| CRM-02 Loyalty tiers, expiry, refund reverse | Done on `LoyaltyService` |
| CRM-03 Campaigns, templates, scheduling | Done (existing engine + simulated dispatches) |
| CRM-04 Visit NPS → support tickets | Done (`VisitFeedbackService`) |
| CRM-05 Closed-loop store credit, gift cards, memberships | Done (`StoreCreditService`). Non-withdrawable |
| CRM-07 Personalized upsell | Done (`post_order` recommendations in 360) |
| CRM-06 Live WhatsApp / e-bill marketing | External — simulated adapter only |
| Consent, unsubscribe, export | Done (`CustomerPrivacyService`) |
| BOGO / bundles / stacking | Done (`promotions.mechanic`) |
| Birthday / anniversary / abandoned cart / win-back | Done (`MarketingAutomationService`) |
| Retention / churn / CLV / campaign analytics | Done (`CrmAnalyticsService` + existing campaign reports) |

## Tests

| Suite | Result |
| --- | --- |
| `Wave5CrmMarketingTest` | **8 passed** |
| Full PHPUnit | **979 passed, 1 skipped** (971 Wave 4 + 8 Wave 5) |
| Isolated MySQL | `coffee_wave5_iso` fresh → rollback `--step=1` → migrate **PASS** |

Coverage: acquisition→retention lifecycle; BOGO vs non-stackable conflict; stackable bundle+percent; concurrent/idempotent credit; overdraft denied; gift redeem idempotent; full refund loyalty reverse; campaign dispatch dedupe; marketing opt-out; cross-tenant gift denial; points and store-credit recon. Dusk is not installed; live `APP_URL` was not opened (production DB). Admin CRM HTTP covered in PHPUnit. Browser E2E **unverified**.

## Reconciliation

- Loyalty: `sum(loyalty_point_transactions.points) === loyalty_accounts.available_points` after earn+expiry.
- Store credit: credit−debit ledger equals account balance; negative balances rejected.
- Gift cards: merchant-scoped hash lookup; remaining balance after redeem; idempotent key.
- Refunds: full captured refund calls `reverseOrderAward` (partial refunds do not).

## Defects closed this wave

- Gift redeem idempotency stored on `gift_cards.last_redemption_key` (not a phantom store-credit txn).
- Wave rollback steps: W1 `--step=5`, W2 `4`, W3 `3`, W4 `2`, W5 `1`.

## Blockers / non-goals

- F-007–F-010, live PSP, live marketing credentials, POS guest merge, QR-on-bill print, MENU-02–05.
- Do not merge this branch, PR #2, or deploy.
- Do not use live `coffee`.

## Changed modules

`LoyaltyService` expire/tier; `PromotionService` BOGO/bundle; `PaymentService` full-refund loyalty reverse; `CrmService` / `CrmAnalyticsService`; `StoreCreditService`; `CustomerPrivacyService`; `MarketingAutomationService` + `SimulatedMarketingAdapter`; `VisitFeedbackService`; admin CRM Blade; migration `2026_12_20_090000_create_v2_wave5_crm_marketing_tables.php`.

## Registry

Existing **28** · Partial **21** · Missing **31** · External **8** (88). CRM 6E + 1X (CRM-06).
