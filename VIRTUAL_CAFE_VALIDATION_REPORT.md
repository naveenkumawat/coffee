# VIRTUAL CAFÉ VALIDATION REPORT

**Date:** 2026-12-19  
**Parent:** `3acfeda`  
**Tested SHA:** recorded in git as the follow-up commit on `validate/virtual-cafe` (simulate evidence `2026-12-19T14:58:33+00:00`)  
**Baseline:** Phase-1 merge `ea1fbde`  
**Payments:** **SIMULATED** cash + `manual_upi`. VPA `virtualcafe.test@upi.invalid`. TEST ONLY QR on **local** disk `virtual-cafe/test-only-qr.png` only.  
**Scope freeze:** F-007–F-010 unchanged. F-011 / F-018 **N/A**. No merge/deploy.

Two consecutive `php artisan coffee:virtual-cafe simulate` runs from independent fresh setup: **33/33 PASS** each (**284** assertions / run).

---

## Root cause (100% discounts / zero net)

Confirmed simulation retail and dining rows previously showed **gross = discount** and **net 0.00**. That was **not** a payment, tax, or settlement-engine defect.

`DemoPromotionSeeder` (local/testing only) installs automatic offers sized in rupees (`[Demo] ₹50 Off Takeaway`, first-order ₹40, dining 8% + ₹25, weekend 12%, stackable 5%, etc.) against a catalogue of ~₹2.50 espresso / ~₹4.75 latte / ₹9.50 omelette. Those automatics stacked until merchandise was fully waived. `WELCOME20` is seeded **inactive**, so SC-07 could not prove a coupon. Random first add-on was often unassigned to Cafe Latte, so SC-06 accepted a qty-2 fallback.

Production pricing code and promotion evaluation were left unchanged. Isolated setup now deactivates automatic demo promotions on `coffee_virtual_*` only, activates `WELCOME20`, scales isolated `DEMODEL50` to a ₹2 delivery partial (catalogue-scale), and adds explicit `VIRTUALZERO` for a **separate** zero-payable coupon path.

---

## Fixes (this change)

| Area | Change |
| --- | --- |
| Isolated fixtures | Deactivate automatic demo promotions after seed. Activate `WELCOME20`. Isolated `DEMODEL50` = ₹2 delivery. `VIRTUALZERO` 100% coupon for SC-33 only. |
| Required payments | Takeaway cash/UPI, delivery UPI, dine-in cash/UPI, add-on, coupons, paid invoice, operator cash: assert subtotal, discount (0 or partial), tax math, **payable > 0**, confirmed settlement. |
| Coupons / add-ons | SC-06 requires assigned Extra Shot on latte (`assertCreated`, add-on snapshot > 0). SC-07/08 require HTTP 200 apply + `code_snapshot` on the **same** cart/order. |
| Zero value | SC-33 `VIRTUALZERO` unpaid espresso: subtotal > 0, total **0.00**, not counted as a required payment. |
| DB URL | Clear `DB_URL` / `DATABASE_URL` env + mysql/sqlite `url` config before connect; PHPUnit child env unsets them. |
| Schema | `SELECT DATABASE()` must match the isolated name before migrate/seed/write. |
| Drop | Refuse drop of an existing prefixed schema that has tables and no `virtual_cafe_ownership` marker. Empty or marked schemas remain disposable. |
| Storage | QR install/remove uses **local** disk only. Cleanup no longer deletes `public/website/virtual-cafe-test-only-qr.png`. |
| Artisan | `migrate` and `db:seed` must return 0. |

---

## Scenario statistics (second simulate, `2026-12-19T14:58:33+00:00`)

**33 scenarios · 33 PASS · 0 FAIL · 284 assertions · ~8.6s** (first run identical: 33/33, 284, ~8.5s).

Captured simulation orders: **30**. SC-33 zero payable is pending UPI (`CC-191226-9029`, total **0.00**). Required confirmed zeros: **[]**.

---

## Positive sales and settlement

| Bucket | Gross | Discounts | Tax | Net |
| --- | --- | --- | --- | --- |
| Simulation confirmed retail | 121.75 | 5.80 | (in net) | (with dining) |
| Simulation confirmed net (retail `[VIRTUAL]` + paid dining) | — | — | — | **147.01** |
| Independent café-wide (seed + sim, report filters) | **184.45** | **5.80** | **9.00** | **187.65** |
| Admin report `summary` | 184.45 | 5.80 | 9.00 | 187.65 |
| Difference | **0.00** | **0.00** | **0.00** | **0.00** |
| Captured sim orders independent vs `SUM(total_amount)` | 182.76 | — | — | diff **0.00** |

Normal-price takeaway espresso settles at **2.63** (not 0). Partial discounts: WELCOME20 + DEMODEL50 contribute **5.80** café-wide (sim only; seed discounts 0). Dining cash + UPI sessions have **positive** `total_amount` and confirmed `paid_at`.

---

## Inventory

Consume-on-accept. Recipe-line expected qty vs unreversed `order_inventory_consumptions`: **mismatches []**. Consumptions on captured sim orders: **10**. Sale-consumption `order_item` txs: **22**. Negative stock: **0**. SC-17 still blocks accept at `0.001`.

---

## Command safety

- `setup --database=coffee` / `cleanup --database=mysql` refuse.  
- Unowned existing `coffee_virtual_*` with tables: refuse drop.  
- URL overrides cleared (PHPUnit).  
- Public website QR file is **not** deleted on cleanup (PHPUnit).  
- Leftover unmarked `coffee_virtual_cafe` from prior work was dropped **outside** the command, then recreate wrote the ownership marker.

---

## Tests

| Gate | Result |
| --- | --- |
| `coffee:virtual-cafe simulate` ×2 | **33/33 PASS**, 284 assertions each |
| `VirtualCafeCommandGuardTest` | **10 passed**, 17 assertions |
| Add-on store + cart merge; coupon apply/reject | **4 passed** |
| Pint `--dirty` | **PASS** |

Git: PHP + this report + tests. Not committed: `storage/app/virtual-cafe/last-run.json`, TEST ONLY PNG, `.env`.

---

## Remaining blockers

- **F-007–F-010** owner. **F-011 / F-018** deferred.  
- Production **NOT READY** (`FINAL_RELEASE_VALIDATION.md`). Apache must stay on `coffee`.

**Verdict:** Isolated virtual café gate **PASS** with **positive** confirmed payable amounts. Production launch **NOT READY** (owner/ops only). Not merged. Not deployed.
