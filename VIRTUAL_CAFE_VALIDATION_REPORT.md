# VIRTUAL CAFÉ VALIDATION REPORT

**Date:** 2026-12-19  
**Baseline:** Phase-1 merge `ea1fbde`  
**Branch:** `validate/virtual-cafe` (local commit only; not pushed, merged, or deployed)  
**Payments:** **SIMULATED** cash + `manual_upi`. VPA `virtualcafe.test@upi.invalid`. TEST ONLY QR on **local** disk `virtual-cafe/test-only-qr.png` (not public website media).  
**Scope freeze:** F-007–F-010 owner blockers unchanged. F-011 / F-018 **N/A**.

Two consecutive `php artisan coffee:virtual-cafe simulate` runs from independent fresh setup: **32/32 PASS** each.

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

## 3. Scenario statistics (latest run `2026-12-19T14:28:35+00:00`)

**32 scenarios · 32 PASS · 0 FAIL · 196 assertions · ~9.4s**  
Repeat run identical: **32 PASS / 0 FAIL**.

Full cycles executed: takeaway cash, takeaway UPI, delivery UPI, delivery cash **rejected**, dine-in cash, dine-in UPI, add-ons, WELCOME20, DEMODEL50, loyalty, referral, pending UPI, reject/retry UTR, checkout token idempotency, duplicate UTR, cancel pending, admin reject, **accept blocked on 0.001 stock**, history, reorder, unpaid/paid invoice, rating, notifications, channel deny, RBAC, Razorpay **N/A** 422, scheduler, operator cash, staff panels.

Captured simulation orders: **30** distinct (`CC-191226-9003`–`CC-191226-9032` on the second reset numbering in evidence). Terminal mix includes `payment_confirmed`, intentional `pending_payment` (unpaid UPI), `cancelled`, and dining rounds.

---

## 4. Reconciliation (independent evidence vs DB)

| Check | Expected | Actual |
| --- | --- | --- |
| Payable math (subtotal − discounts + tax unless inclusive + delivery) | match `total_amount` | **[] failures** |
| Independent sum vs `SUM(total_amount)` for captured ids | 0 difference | **0.00** (`25.22` = `25.22`) |
| Confirmed without timestamp | 0 | **0** |
| Duplicate payment_transaction_id | 0 | **0** |
| Negative stock | 0 | **0** |
| Inventory consumptions linked to sim orders | > 0 after accept | **10** rows; **22** `sale_consumption` txs (`reference_type=order_item`) |
| SC-17 shortage | accept errors `inventory`; stock unchanged `0.001`; no consumption | PASS |
| Cancel pending | stock snapshot unchanged (no consume until accept) | PASS |
| Unpaid invoice | 403 | PASS |
| Paid invoice | 200 | PASS |
| Customer `private-role.waiter` | 403 | PASS |
| Café-wide financial report | includes **seed + sim**; not equal to sim-only totals | keys present; sim-only compared independently |

Pending unconfirmed count **11** is expected (SC-11/14b/17 unpaid-after-fail/28/31 and volume not fully settled). Not treated as a difference.

Gateways Razorpay/PayU/Paytm/PhonePe: **N/A** (disabled; initiate 422). Concurrent oversell: existing `ConcurrentOrderingIntegrityTest` in full suite **PASS** (separate isolated DB, two processes). Sequential token idempotency: SC-13.

---

## 5. Regression

| Gate | Result |
| --- | --- |
| Virtual café simulate ×2 | **32/32 PASS** both |
| PHPUnit full | **926 passed, 1 skipped** (simulation skipped without `VIRTUAL_CAFE_RUN`), 927 tests, 6595 assertions |
| Guard + AddOn store | **PASS** |
| Pint `--dirty` | **PASS** |
| PWA `typecheck` | **PASS** |
| PWA `test:ux` | **47 pass / 0 fail** |
| PWA `build` | **PASS** (`sw.js` cache `5ed4df0ebe9f`) |

---

## 6. Remaining blockers

- **F-007–F-010** owner (payment QR, images, GSTIN, menu confirm) — not software.
- **F-011 / F-018** deferred.
- Production still **NOT READY** until owner blockers and `APP_DEBUG`/HTTPS/real staff (see `FINAL_RELEASE_VALIDATION.md`).
- Virtual café **SIMULATED** operational acceptance for Phase-1 cash + manual UPI: **PASS** on isolated DB only. Apache must stay on `coffee`.

**Verdict:** Isolated virtual café gate **PASS**. Production launch **NOT READY** (owner/ops only).
