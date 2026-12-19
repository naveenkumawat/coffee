# VIRTUAL CAFÉ VALIDATION REPORT

**Date:** 2026-12-19  
**Tested commit:** `cd60efe456cb46c0a5169dace53e85380bc5a9e6` (simulate ×2)  
**Publication evidence:** this report on `validate/virtual-cafe`  
**Baseline:** Phase-1 merge `ea1fbde`  
**Payments:** **SIMULATED** cash + `manual_upi`. VPA `virtualcafe.test@upi.invalid` (non-routable). TEST ONLY QR on **local** disk `virtual-cafe/test-only-qr.png` only.  
**Scope freeze:** F-007–F-010 owner blockers unchanged. F-011 / F-018 **N/A**.

Two consecutive `php artisan coffee:virtual-cafe simulate` runs from independent fresh setup: **32/32 PASS** each (196 assertions / run).

---

## 1. Isolated setup

| Control | Behaviour |
| --- | --- |
| Database | Must start with `coffee_virtual_`. Refuses `coffee` and system schemas. |
| Freshness | `setup` and `simulate` **drop + recreate** `coffee_virtual_cafe` every run |
| Environment | Local/testing only; PHPUnit process uses array cache, sync queue, array session, array mail, Reverb driver |
| QR/media | Isolated local disk path; does not overwrite café public payment QR |
| Live `coffee` | Untouched |

```bash
php artisan coffee:virtual-cafe setup      # always resets isolated DB
php artisan coffee:virtual-cafe simulate   # setupFresh then PHPUnit gate
php artisan coffee:virtual-cafe status
php artisan coffee:virtual-cafe cleanup    # drops isolated DB + TEST ONLY QR
```

Demo staff remain `*@coffee.local` (passwords not recorded). Scenario buyers are **factory customers** on the isolated DB so unpaid caps and UTR uniqueness stay genuine.

---

## 2. Original failures — root cause, class, fix, proof

| ID | Original symptom | Class | Root cause | Fix | Proof |
| --- | --- | --- | --- | --- | --- |
| SC-01 | Status not `pending_payment` / enum `assertSame` | Harness | Dirty isolated DB reused prior `ReadyForPickup` orders; PHPUnit `assertSame` on enums reports object identity | Fresh DB every simulate; compare `->value`; `assertSessionHasNoErrors` on accept | Two clean runs PASS; inventory consumption > 0 |
| SC-11 | UPI `Confirmed` without proof | Harness | Auto-settle + leftover confirmed rows | Never settle unless scenario submits UTR + admin verify | Fresh UPI stays `pending` until proof |
| SC-12 | Retry upload 422 | Harness | First UTR already confirmed / awaiting lock | Unique factory customer; reject then new UTR | Rejected → retry → confirmed |
| SC-13 | Token not idempotent | Harness | First POST 422 from unpaid cap | Unique customer; assert 201 then 200 same id | 1 row per token |
| SC-14 | UTR 422 | Harness | Duplicate/short UTR / unpaid cap | Unique `SIMVC*` UTRs; second order same customer after first confirmed | 422 on shared UTR |
| SC-19 | Reorder 403 / same order id | Product rule + harness | `OrderSecurity::findRecentDuplicate` returns prior order for identical cart fingerprint (controller still 201) | Reorder with **qty 2** (different fingerprint); independent auth | Two orders, qty 2 on second |
| SC-20/31 | Invoice 200 while expecting unpaid 403 | Harness | Settled/dirty orders | Genuinely unpaid `manual_upi` vs cash-received | Unpaid 403; paid 200 |
| SC-21 | Rating not created | Harness | Order not `completed`; Sanctum leftover | Transition Accepted→…→Completed then rating | `assertCreated` |
| SC-23 | `/broadcasting/auth` 200 | Harness | Dual-guard leftover (not LogBroadcaster) | `forgetGuards` + `actingAs(web)` factory customer | **403** with `BROADCAST_CONNECTION=reverb` |
| SC-05 403 | Waiter 403 | Harness | Guard leftover after customer Sanctum | `forgetGuards` then waiter Sanctum | Cash + UPI dine-in PASS |
| VC-001 | AddOn `fresh()` null | **Product** | Catalog flush inside MySQL transaction | Flush **after** commit | `ProductAddOnPhaseC1Test` store PASS |
| VC-002–007 | See SC-11/20/23/12/13/19 | Harness (except duplicate fingerprint) | Dirty DB / shared actors / auto-settle | Fresh DB + unique actors | 32/32 ×2 |

No payment gateway, refund module, or marketplace code was added.

---

## 3. Scenario statistics (evidence `2026-12-19T14:28:35+00:00`, commit `cd60efe`)

**32 scenarios · 32 PASS · 0 FAIL · 196 assertions · ~9.4s** (repeat run identical).

Captured simulation orders: **30** (`CC-191226-9003`–`CC-191226-9032`). No customer emails, phones, or UTRs recorded here.

### 3.1 Counts by type / payment / terminal status

| Dimension | Counts |
| --- | --- |
| Fulfilment | takeaway **24**, delivery **2**, dine_in **4** |
| Payment method | cash **16**, manual UPI **14** |
| Payment status | confirmed **19**, pending **11** (intentional unpaid / rejected-path leftovers) |
| Terminal order status | payment_confirmed **15**, pending_payment **6**, ready_for_pickup **6**, completed **1**, cancelled **1**, rejected **1** |

Dining rounds among captured ids: **4** (two sessions: cash + SIMULATED UPI). Delivery cash checkout remains ineligible (SC-03 422, no order).

---

## 4. Inventory reconciliation (accepted / consumed simulation orders)

Consume-on-accept only. Expected qty = recipe line × item qty (+ add-on recipe lines). Matched to unreversed `order_inventory_consumptions`.

| Order | Result |
| --- | --- |
| CC-191226-9003, 9006–9009, 9018, 9025 (**7** orders) | expected rows **10** = actual **10**; mismatches **[]** |
| Negative `ingredients.current_stock` | **0** |
| SC-17 | accept blocked; stock left at `0.001`; no consumption row |

Pending/cancelled/unaccepted simulation orders correctly have **no** ledger rows.

---

## 5. Administrator financial report (today, isolated DB)

Report query: confirmed retail takeaway/delivery with `payment_confirmed_at` in window + confirmed dining with `paid_at` in window. Independent SQL uses the same filters, split by `[VIRTUAL]` notes vs seed.

| Bucket | Count | Gross (subtotal) | Discounts | Tax | Net |
| --- | --- | --- | --- | --- | --- |
| Seed retail | 5 | 38.70 | 0.00 | 1.94 | 40.64 |
| Simulation retail | 18 | 124.25 | 124.25 | 0.00 | 0.00 |
| Dining paid (2 sessions) | 2 | 24.00 | 24.00 | 0.00 | 0.00 |
| Independent total | 25 | 186.95 | 148.25 | 1.94 | 40.64 |
| Admin report `summary` | 25 | 186.95 | 148.25 | 1.94 | 40.64 |
| Difference | **0** | **0.00** | **0.00** | **0.00** | **0.00** |

Simulation retail net **0.00** matches stored `total_amount` after discounts on those confirmed rows (not a report bug). Café-wide report **must** include seed; sim-only net is not the café total.

---

## 6. Command safety and git hygiene

Executed refusals:

- `coffee:virtual-cafe setup --database=coffee` → refuses protected `coffee`
- `coffee:virtual-cafe cleanup --database=orders_copy` → must start with `coffee_virtual_`
- `coffee:virtual-cafe cleanup --database=mysql` → forbidden (PHPUnit)
- `APP_ENV=production php artisan coffee:virtual-cafe status` → local/testing only
- Drop/create only after `assertDatabaseName`; QR write/delete is `virtual-cafe/test-only-qr.png` on the **local** disk (plus delete of obsolete `website/virtual-cafe-test-only-qr.png` filename only)

Git (commit `cd60efe` tree): PHP + this report + tests. **Not** committed: `storage/app/virtual-cafe/last-run.json`, TEST ONLY PNG, `.env`, factory emails, UTRs, DB dumps. Committed VPA is invalid (`@upi.invalid`). PHPUnit Reverb placeholders are test-only.

---

## 7. Reconciliation checklist

| Check | Result |
| --- | --- |
| Payable math on captured orders | PASS (`[]`) |
| Confirmed without timestamp | 0 |
| Duplicate payment_transaction_id | 0 |
| Ingredient expected vs actual on consumed sim orders | **10 = 10**, mismatches **[]** |
| Financial report vs independent seed+sim+dining | **all diffs 0.00 / 0** |
| Unpaid invoice 403 / paid 200 | PASS |
| Customer `private-role.waiter` 403 (Reverb driver) | PASS |

Gateways Razorpay/PayU/Paytm/PhonePe: **N/A**. Concurrent oversell: `ConcurrentOrderingIntegrityTest` in full suite. Sequential token idempotency: SC-13.

---

## 8. Regression (on `cd60efe`)

| Gate | Result |
| --- | --- |
| Virtual café simulate ×2 | **32/32 PASS** both |
| PHPUnit full (publication) | **928 passed, 1 skipped**, 929 tests, 6598 assertions |
| Guard + AddOn store | **PASS** |
| Pint `--dirty` | **PASS** |
| PWA `typecheck` | **PASS** |
| PWA `test:ux` | **47 pass / 0 fail** |
| PWA `build` | **PASS** (`sw.js` cache `5ed4df0ebe9f`) |

---

## 9. Remaining blockers

- **F-007–F-010** owner (payment QR, images, GSTIN, menu confirm) — not software.
- **F-011 / F-018** deferred.
- Production still **NOT READY** until owner blockers and `APP_DEBUG`/HTTPS/real staff (see `FINAL_RELEASE_VALIDATION.md`).
- Virtual café **SIMULATED** operational acceptance for Phase-1 cash + manual UPI: **PASS** on isolated DB only. Apache must stay on `coffee`.

**Verdict:** Isolated virtual café gate **PASS**. Production launch **NOT READY** (owner/ops only).
