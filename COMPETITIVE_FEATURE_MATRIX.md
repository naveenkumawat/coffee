# Competitive feature matrix — Sip The Soul V2 vs Petpooja (public capabilities)

**Planning cycle:** 2026-12-19  
**Baseline:** Phase-1 + Wave 1 kernel + Wave 2 POS + Wave 3 inventory (`WAVE_3_VALIDATION_REPORT.md`). Do not copy competitor UI.  
**Competitor method:** public product, pricing, marketplace, inventory, offline POS, SLA pages only. No proprietary UI, code, or branding copied.

## Status legend

| Status | Meaning |
| --- | --- |
| Existing | Phase-1 implements the capability for one café |
| Partial | Related domain exists; missing multi-tenant, POS-grade, or competitor-parity behaviour |
| Missing | No first-class domain |
| External | Requires third-party contract, hardware, or legal identity |

## Competitor sources (public)

| Source | URL | Used for |
| --- | --- | --- |
| POSS overview | https://www.petpooja.com/poss | Billing, inventory auto-deduction, reports, online orders, marketplace |
| Billing software | https://www.petpooja.com/poss/restaurant-billing-software | Multi-terminal, station KOT print, areas/tables, tax/discount, QR order |
| India pricing | https://www.petpooja.com/poss/pricing | Cloud billing, CRM, central kitchen, KDS, captain, token, loyalty, support |
| UAE plan table | https://www.petpooja.com/ae/poss/pricing | Captain, KDS, QR menu, website, feedback, wallet, Tally/Zoho, TRM, kiosk, token, call centre, API, SAP |
| Marketplace | https://www.petpooja.com/poss/restaurant-app-marketplace | Captain, KDS, kiosk, token, TRM, DDS, WCD, scan-and-order, Purchase Manager |
| Inventory | https://www.petpooja.com/poss/restaurant-inventory-management-software | Central kitchen, recipes, POs, suppliers, offline inventory |
| Offline POS | https://www.petpooja.com/offline-pos | On-prem data, 5-day offline billing, 50-outlet local server, aggregator downlink |
| Feature blog | https://blog.petpooja.com/operations-workflows/must-try-features-petpooja-pos/ | 9 modules, 94+ reports, HO menu push, user rights, auto-accept, Purchase Manager |
| SLA | https://www.petpooja.com/escalation_matrix | 99.5% uptime, 24×7 phone, email SLA L1–L3, product list in ecosystem |

## Phase-1 evidence (this repo)

Single tenant, no `tenants`/`outlets`/`subscriptions`/`support_tickets` tables. Models under `app/Models/` (68). Shared services under `app/Services/*`. Policies: 33. Roles: `app/Enums/UserRole.php` (owner, manager, operator, barista, chef, waiter, cashier, customer). Cashier has **no panel** (`canAccessAdmin=false`, F-017). Payments: cash + `manual_upi`; gateway stubs disabled (`docs/payment-architecture.md`). Refunds deferred (F-011). Prep: `OrderPreparation` BAR/KITCHEN. Dining: sessions, rounds, tables, `DiningServiceRequest`. Customer: PWA `customer-pwa/`. Waiter mobile: `customer-pwa/src/pages/waiter/`. CMS FAQ + contact pages, not tickets. Inventory: ledger + refill + ingredient supplier *fields* (not supplier master/POs). Loyalty/campaigns/segments/personalisation exist. Reporting: three services (financial, inventory-product, operational). Not a marketplace (`SYSTEM_AUDIT_REPORT.md`).

## Statistics

Primary classification only (mixed Partial/External counted as External when the capability cannot ship without a third party).

| Status | Count |
| --- | --- |
| Existing | 17 |
| Partial | 28 |
| Missing | 35 |
| External | 8 |
| **Total catalogued** | **88** |

Classification index: TEN 9 (1P/8M) · SUP 10 (2P/8M) · POS 11 (7P/4M) · Floor 9 (1E/5P/3M) · MENU 6 (2E/1P/3M) · INV 10 (8E/1P/1X) · PAY 7 (1E/2P/1M/3X) · CRM 7 (3E/3P/1M) · FIN 9 (2E/2P/3M/2X) · OFF 5 (1P/2M/2X) · AI 5 (3P/2M).

Priority: P0 support + tenancy foundations; P1 POS money path; P2 floor/kitchen devices; P3 supply chain; P4 integrations/CRM depth; P5 reporting/workforce/offline; P6 AI.

Complexity: S ≤ 1 sprint, M 1–2, L 2–4, XL programme (multi-sprint + hardware/legal).

---

## How to read a row

Each capability has: **ID**, **priority**, **status**, **competitor evidence**, **existing evidence**, **gap**, **dependencies**, **proposed behaviour**, **acceptance**, **complexity**.

---

## A. Multi-tenant SaaS, restaurants, outlets, subscriptions, head office

### TEN-01 Tenant (restaurant group)
- **Priority:** P0  
- **Status:** Missing  
- **Competitor:** Multi-outlet / HO menu push; Offline POS “up to 50 outlets” (petpooja.com/offline-pos, blog HO push).  
- **Existing:** Implicit one café; `WebsiteSetting`, no `organizations`/`tenants`.  
- **Gap:** No legal/account boundary.  
- **Dependencies:** Isolation model (ARCH-D1).  
- **Proposed:** Organization record; Phase-1 Sip The Soul becomes tenant `id=1` via additive migration.  
- **Acceptance:** Two tenants cannot read each other’s orders, catalog, staff, or settings via API or Blade.  
- **Complexity:** L

### TEN-02 Outlets
- **Priority:** P0  
- **Status:** Missing  
- **Competitor:** Per-outlet plans; central kitchen across outlets.  
- **Existing:** `CafeTable`, hours, closures — café-global.  
- **Gap:** No branch entity.  
- **Dependencies:** TEN-01.  
- **Proposed:** Outlet belongs to tenant; orders/inventory/devices scoped to outlet; HO may aggregate.  
- **Acceptance:** Staff assigned to outlet A cannot operate outlet B unless HO role.  
- **Complexity:** L

### TEN-03 Head office console
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** HO menu push; chain data bridge (pricing testimonials / blog).  
- **Existing:** Administrator Blade is café-global.  
- **Gap:** No cross-outlet rollup or push.  
- **Dependencies:** TEN-01/02, MENU-05.  
- **Proposed:** HO role: catalog templates, reports, user rights templates, support visibility across owned outlets.  
- **Acceptance:** Menu change pushed to selected outlets; outlet can override availability not core SKU identity unless permitted.  
- **Complexity:** L

### TEN-04 Subscriptions and entitlements
- **Priority:** P0  
- **Status:** Missing  
- **Competitor:** Core/Growth/Scale; marketplace add-ons gated by tier (UAE table, India pricing).  
- **Existing:** All modules on for the café.  
- **Gap:** No plan, billing period, module flags per tenant.  
- **Dependencies:** TEN-01; commercial billing provider (ARCH-D2).  
- **Proposed:** Plans map to feature flags (KDS, kiosk, TRM, loyalty extras). Sip The Soul Phase-1 modules remain entitled for tenant 1.  
- **Acceptance:** Disabled module returns 403 and is hidden in UI; enabling add-on does not require code deploy.  
- **Complexity:** M

### TEN-05 Row-level isolation and current-context
- **Priority:** P0  
- **Status:** Missing  
- **Competitor:** Implied outlet login / user rights.  
- **Existing:** Auth by role only.  
- **Gap:** Global tables.  
- **Dependencies:** TEN-01/02.  
- **Proposed:** `tenant_id` (+ `outlet_id` where operational) on domain tables; `TenantContext` middleware; global scopes; BelongsToTenant. Backfill tenant 1.  
- **Acceptance:** Feature tests prove leak-free queries including reports and broadcasts.  
- **Complexity:** XL

### TEN-06 Platform operator (SaaS owner)
- **Priority:** P0  
- **Status:** Missing  
- **Competitor:** Petpooja as service provider vs outlet customer (SLA).  
- **Existing:** Owner/manager = café admin.  
- **Gap:** No platform vs merchant split.  
- **Dependencies:** TEN-01, SUP-03.  
- **Proposed:** Platform roles (`platform_admin`, `support_agent`) in separate guard or `users.platform_scope`. Cannot impersonate payments.  
- **Acceptance:** Platform agent sees support tickets + masked PII; cannot settle bills or change prices without break-glass audit.  
- **Complexity:** M

### TEN-07 Legal entity, GSTIN, tax per outlet
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** Tax configuration by service type/region (billing page).  
- **Existing:** Café-level tax + GSTIN launch check (`LaunchReadinessService`, F-009).  
- **Gap:** One tax identity.  
- **Dependencies:** TEN-02; owner legal data.  
- **Proposed:** Tax profile per legal entity; outlets inherit; invoices print correct GSTIN.  
- **Acceptance:** Two outlets different GSTIN produce different invoice headers.  
- **Complexity:** M

### TEN-08 Device / terminal registry
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** Unlimited terminals; multi-terminal sync to master (billing page, pricing FAQ).  
- **Existing:** Browser sessions only.  
- **Gap:** No terminal identity, pairing, or till assignment.  
- **Dependencies:** TEN-02, POS-02.  
- **Proposed:** Registered devices (POS, KDS, token, kiosk) with outlet, station, certificate/token.  
- **Acceptance:** Lost device can be revoked; bills tagged with `terminal_id`.  
- **Complexity:** M

### TEN-09 Onboarding / migration
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** CRM + aggregator migration assistance (pricing FAQ).  
- **Existing:** Seeders, virtual café harness.  
- **Gap:** No merchant self-serve onboarding.  
- **Dependencies:** TEN-01/04.  
- **Proposed:** Guided outlet setup; optional CSV import; virtual-café pattern reused for sandbox tenants.  
- **Acceptance:** New tenant can sell in sandbox without touching live `coffee` DB.  
- **Complexity:** M

---

## B. POS, billing, cashier, split payments, refunds, voids, financial controls

### POS-01 Counter billing
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** 3-click take order / punch bill / KOT (poss).  
- **Existing:** Operator Blade orders + waiter/customer dining; no dedicated till UX. Cashier enum unused (F-017).  
- **Gap:** High-volume counter flow.  
- **Dependencies:** POS-02, KOT-01.  
- **Proposed:** Cashier POS: search SKU, qty, bill, tender, print/KOT; reuse `OrderService`/`DiningSessionService`.  
- **Acceptance:** Cashier can complete unpaid takeaway cash bill without administrator panel.  
- **Complexity:** L

### POS-02 Cashier panel and till session
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** User rights per biller; day-end summary (blog).  
- **Existing:** `UserRole::Cashier` cannot access staff panels.  
- **Gap:** No till open/close, float, cash drawer accountability.  
- **Dependencies:** TEN-08, FIN-09.  
- **Proposed:** Enable cashier surface; till session with opening float, expected vs counted cash.  
- **Acceptance:** Two cashiers independent drawers; reports split by cashier/terminal.  
- **Complexity:** M

### POS-03 Split bill / split tender
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** Split bill or merge tables (poss).  
- **Existing:** One payment method per order/session (`PaymentService`, dining close).  
- **Gap:** Item/seat split; cash+UPI mix.  
- **Dependencies:** PAY-01, POS-05.  
- **Proposed:** Split by item, seat, or amount; multiple `PaymentAttempt`s until `amount_due=0`. Server authority unchanged.  
- **Acceptance:** Partial payments cannot mark fully paid; overpay blocked.  
- **Complexity:** L

### POS-04 Table merge / move
- **Priority:** P2  
- **Status:** Partial  
- **Competitor:** Merge tables (poss).  
- **Existing:** `CafeTable` + `DiningSession` 1:1 typical.  
- **Gap:** Merge/split sessions.  
- **Dependencies:** Dining domain freeze rules.  
- **Proposed:** Move session to table; merge unpaid sessions with audit.  
- **Acceptance:** KOTs remain attached; bill totals conserved.  
- **Complexity:** M

### POS-05 Refunds
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** Implied payment ops; reports include cancelled orders (poss analytics copy).  
- **Existing:** F-011 deferred; paid cancel listed as exception in `FinancialReportingService`.  
- **Gap:** No refund ledger or gateway refund.  
- **Dependencies:** Payment authority invariant; gateway contracts (PAY-02).  
- **Proposed:** Compensating `refund` payment records; cash refund vs gateway refund vs adjustment; inventory restore policy explicit.  
- **Acceptance:** Refund cannot exceed captured; duplicate refund idempotent; reports net correctly.  
- **Complexity:** L

### POS-06 Voids, NC, complimentary
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** User rights limit biller actions (blog).  
- **Existing:** Cancel order/round; promotions/loyalty; no NC/void reason codes with manager PIN.  
- **Gap:** Controlled wastage/comps.  
- **Dependencies:** POS-11.  
- **Proposed:** Void unpaid items; NC with reason; manager override; KOT cancel ticket.  
- **Acceptance:** Void after KOT fires kitchen cancel; financials exclude NC from revenue.  
- **Complexity:** M

### POS-07 Day-end closing
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** Day-end summary (blog); day-end inventory reports (poss).  
- **Existing:** Financial reporting “today window”.  
- **Gap:** Formal Z-report, freeze day, cash variance.  
- **Dependencies:** POS-02.  
- **Proposed:** Outlet business-day close; lock further backdated bills unless HO.  
- **Acceptance:** Close produces immutable snapshot; reopen audited.  
- **Complexity:** M

### POS-08 Till discounts and coupons
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** Discounts/coupons at POS (poss, UAE discount management).  
- **Existing:** `PromotionService` on cart/checkout/dining.  
- **Gap:** Cashier line discount with cap/reason.  
- **Dependencies:** POS-11.  
- **Proposed:** Reuse promotion engine; add manager-authorised line/bill discount types.  
- **Acceptance:** Discount beyond cashier cap requires override; snapshot on order.  
- **Complexity:** S

### POS-09 Bill format and print
- **Priority:** P2  
- **Status:** Partial  
- **Competitor:** Custom bill, logo, dynamic payment QR (billing page); WhatsApp e-bill (UAE).  
- **Existing:** Paid invoice PDF only.  
- **Gap:** Thermal 80mm, KOT print, e-bill.  
- **Dependencies:** OFF-03, TEN-07.  
- **Proposed:** Print templates per outlet; unpaid KOT vs paid invoice.  
- **Acceptance:** Unpaid invoice still forbidden; KOT print is not a tax invoice.  
- **Complexity:** M

### POS-10 Multi-terminal sync
- **Priority:** P1  
- **Status:** Missing  
- **Competitor:** Multiple counters synced to master (billing page).  
- **Existing:** Single app DB; no terminal occupancy.  
- **Gap:** Concurrent tills, table locks.  
- **Dependencies:** TEN-08, realtime.  
- **Proposed:** Optimistic locks on dining session + order version; Reverb table occupancy.  
- **Acceptance:** Two terminals cannot double-settle the same bill.  
- **Complexity:** L

### POS-11 Financial controls
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** User rights (blog).  
- **Existing:** Policies + roles; operator payment verify.  
- **Gap:** Permission matrix per action (void, refund, price override) not per panel.  
- **Dependencies:** TEN-05.  
- **Proposed:** Entitlement + permission tables scoped tenant/outlet; PIN/2FA for sensitive ops.  
- **Acceptance:** Cashier cannot refund; manager can; all writes in audit log.  
- **Complexity:** M

---

## C. Support (summary — full spec in SUPPORT_SYSTEM_REQUIREMENTS.md)

### SUP-01 Customer tickets
- **Priority:** P0 · **Status:** Missing  
- **Competitor:** On-call/on-chat; SLA email as system of record (escalation_matrix).  
- **Existing:** CMS contact + FAQ (`CmsFaqItem`, `FaqPage`, `ContactPage`); dining service requests are **floor waiter calls**, not support tickets.  
- **Gap:** No ticket entity.  
- **Dependencies:** TEN-05, identity of customer.  
- **Proposed:** See support doc channels `customer`.  
- **Acceptance:** Customer creates ticket from order; tenant isolation.  
- **Complexity:** L

### SUP-02 Outlet internal support
- **Priority:** P0 · **Status:** Missing  
- **Competitor:** Staff ops vs Petpooja support (SLA product list).  
- **Existing:** Staff operational notifications, refill requests.  
- **Gap:** IT/ops tickets inside restaurant.  
- **Dependencies:** TEN-02.  
- **Proposed:** Channel `outlet` — device down, POS issue, training.  
- **Acceptance:** Chef cannot see another outlet’s internal tickets.  
- **Complexity:** M

### SUP-03 Merchant / platform support
- **Priority:** P0 · **Status:** Missing  
- **Competitor:** L1 support, GM, VP escalation; 12/24 business-hour email (SLA).  
- **Existing:** None.  
- **Gap:** SaaS support desk.  
- **Dependencies:** TEN-06.  
- **Proposed:** Channel `merchant` — billing, modules, outages.  
- **Acceptance:** Agent portal; SLA clocks; no cross-tenant leak.  
- **Complexity:** L

### SUP-04 Agent portal
- **Priority:** P0 · **Status:** Missing · **Complexity:** L  
- **Existing:** N/A. **Proposed:** Dedicated Blade (or later React) for platform agents; not café administrator.

### SUP-05 SLA engine
- **Priority:** P0 · **Status:** Missing · **Competitor:** 99.5% uptime; email-only SLA clock. · **Complexity:** M

### SUP-06 Escalation
- **Priority:** P0 · **Status:** Partial  
- **Existing:** `EscalateDiningServiceRequestJob` for waiter calls only.  
- **Gap:** Support escalation matrix. · **Complexity:** M

### SUP-07 Help centre / KB
- **Priority:** P0 · **Status:** Partial  
- **Existing:** `CmsPage`, `CmsFaqItem`, `DocumentationCatalog` staff docs.  
- **Gap:** Tenant-aware KB, ticket deflection, article versions. · **Complexity:** M

### SUP-08 Support reporting
- **Priority:** P1 · **Status:** Missing · **Complexity:** S

### SUP-09 Attachments, notes, privacy
- **Priority:** P0 · **Status:** Missing · **Existing:** Private disk for payment proofs. · **Complexity:** M

### SUP-10 Order/payment references
- **Priority:** P0 · **Status:** Missing · **Complexity:** S

---

## D. KOT/KDS, captain, tokens, kiosks, displays, reservations

### KOT-01 Station tickets (KOT)
- **Priority:** P2 (preserve)  
- **Status:** Existing  
- **Competitor:** Station-wise KOT printing (billing page).  
- **Existing:** `OrderPreparation`, barista/chef queues, consume-on-accept.  
- **Gap:** Physical print; bump-bar KDS UX.  
- **Dependencies:** OFF-03 for print.  
- **Proposed:** Keep tickets; add print adapter + KDS view.  
- **Acceptance:** Existing PHPUnit prep tests remain green.  
- **Complexity:** S (print adapter M)

### KDS-02 Kitchen display
- **Priority:** P2  
- **Status:** Partial  
- **Competitor:** KDS Android add-on (marketplace, UAE Growth+).  
- **Existing:** Chef/barista Blade queues + realtime.  
- **Gap:** Dedicated display, bump, recall, expo.  
- **Dependencies:** TEN-08, KOT-01.  
- **Proposed:** Read-model for displays; no second order engine.  
- **Acceptance:** Item bump does not skip inventory/payment rules.  
- **Complexity:** M

### CAP-03 Captain / waiter ordering
- **Priority:** P2  
- **Status:** Partial  
- **Competitor:** Captain Android table-side order + pay (marketplace).  
- **Existing:** Waiter PWA pages + Blade waiter; table QR dining.  
- **Gap:** Offline captain, smart recs at table, pay-at-table all tenders.  
- **Dependencies:** POS-03, OFF-01.  
- **Proposed:** Evolve waiter PWA as captain app; do not fork domain.  
- **Acceptance:** Waiter place still auto-accepts per Phase-1; customer self-order stays pending.  
- **Complexity:** M

### TOK-04 Token display
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** Token management Android (marketplace, Scale).  
- **Existing:** Order numbers; no public display app.  
- **Gap:** Queue board.  
- **Dependencies:** TEN-08, realtime.  
- **Proposed:** Public token channel: preparing / ready / completed; no PII.  
- **Acceptance:** Display cannot show customer phone or payment data.  
- **Complexity:** M

### KSK-05 Self-order kiosk
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** Touch kiosk; pay-at-counter holds kitchen until paid (blog).  
- **Existing:** Customer PWA + table QR.  
- **Gap:** Kiosk mode, accessibility, pay-first.  
- **Dependencies:** PAY-*, POS-01.  
- **Proposed:** Locked-down PWA kiosk profile; cart → pay → KOT.  
- **Acceptance:** Unpaid kiosk orders never reach kitchen.  
- **Complexity:** L

### DDS-06 Digital menu boards
- **Priority:** P3  
- **Status:** Partial  
- **Competitor:** DDS TV boards (marketplace).  
- **Existing:** Home sections, merchandising, catalog API.  
- **Gap:** Signage player.  
- **Dependencies:** TEN-08.  
- **Proposed:** Read-only playlist from catalog/campaigns.  
- **Complexity:** S

### RSV-07 Table reservations
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** TRM — Zomato Dining, District, EazyDiner, link, calls, walk-ins (marketplace, Scale).  
- **Existing:** Tables/sessions when guest arrives.  
- **Gap:** Booking diary; aggregator booking APIs = External.  
- **Dependencies:** TEN-02; aggregator contracts for ingest.  
- **Proposed:** First-party bookings + walk-in; later ingest adapters.  
- **Acceptance:** Double-book same table blocked; no-show marked.  
- **Complexity:** L

### WCD-08 Waiter call
- **Priority:** P3  
- **Status:** Partial  
- **Competitor:** Wireless calling device (marketplace).  
- **Existing:** `DiningServiceRequest` + escalate job + waiter notifications.  
- **Gap:** Hardware button; bill request type already analog.  
- **Dependencies:** Hardware vendor (External) optional.  
- **Proposed:** Keep software requests; optional device webhook.  
- **Complexity:** S software / External hardware

### FLR-09 Areas and maps
- **Priority:** P2  
- **Status:** Partial  
- **Competitor:** Areas with menus, tax, seating (billing page).  
- **Existing:** Tables without areas/menus-per-area.  
- **Gap:** Floor areas.  
- **Dependencies:** MENU-03.  
- **Proposed:** `dining_areas` → tables; optional menu/tax overlay.  
- **Complexity:** M

---

## E. Menu, combos, channel pricing, availability

### MENU-01 Catalog core
- **Priority:** P2 (preserve)  
- **Status:** Existing  
- **Existing:** Products, variants, flavours, tags, add-ons, recipes, availability, `ProductCatalogService`.  
- **Competitor:** Menu management all tiers.  
- **Gap:** Multi-outlet/channel.  
- **Proposed:** Keep; add outlet overlays.  
- **Acceptance:** Phase-1 catalog tests stay green on tenant 1.  
- **Complexity:** S overlay / L full channel

### MENU-02 Combos / meals
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** DDS “rotate combos”; billing discounts.  
- **Existing:** Add-ons and promotions, not bundled SKUs with component KOTs.  
- **Proposed:** Combo product type exploding to station tickets + recipe lines.  
- **Acceptance:** Combo stock checks all components; KOT splits by station.  
- **Complexity:** L

### MENU-03 Channel pricing
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** Online menu vs dine-in; aggregator centre (blog nine modules).  
- **Existing:** Single price on product/variant.  
- **Proposed:** Price book per channel: dine_in, takeaway, pwa, aggregator:{partner}.  
- **Acceptance:** PWA and POS can disagree on price by design; order snapshots channel price.  
- **Complexity:** M

### MENU-04 Channel availability
- **Priority:** P2  
- **Status:** Partial  
- **Existing:** Product availability, café hours/closures, launch readiness.  
- **Gap:** Per-channel 86, aggregator-only items.  
- **Proposed:** Availability matrix outlet × channel × schedule.  
- **Complexity:** M

### MENU-05 HO menu push
- **Priority:** P2  
- **Status:** Missing  
- **Competitor:** Head-office menu push (blog).  
- **Dependencies:** TEN-03.  
- **Proposed:** Catalog version publish to outlets; conflict if outlet dirty.  
- **Complexity:** L

### MENU-06 Recipe costing
- **Priority:** P3 (preserve)  
- **Status:** Existing  
- **Existing:** `RecipeService`, `RecipeCostingService`, add-on recipe lines; Wave 3 production batches record actual vs theoretical cost.  
- **Gap:** Channel-specific recipe variants (MENU-03).  
- **Complexity:** S preserve

---

## F. Inventory, procurement, batches, manufacturing, central kitchen

### INV-01 Consume-on-sale ledger
- **Priority:** P3 (preserve)  
- **Status:** Existing  
- **Competitor:** Item-wise auto deduction (poss, inventory page).  
- **Existing:** `OrderInventoryConsumption`, `InventoryTransaction` sole writer; outlet balances; FEFO lots when present; refunds do **not** restore stock.  
- **Proposed:** Keep consume-on-accept.  
- **Acceptance:** Existing consumption tests pass per outlet.  
- **Complexity:** M (scoping)

### INV-02 Low stock and refill
- **Priority:** P3 (preserve)  
- **Status:** Partial  
- **Competitor:** Low-stock and expiry alerts (blog).  
- **Existing:** Thresholds, refill requests, operational stock alerts, expiry write-off (`LotService::writeOffExpired`).  
- **Gap:** Dedicated expiry alert type (still uses stock-low/refill).  
- **Complexity:** S preserve / M batches

### INV-03 Supplier master
- **Priority:** P3  
- **Status:** Existing  
- **Existing:** `suppliers` + `supplier_items`; denormalised `supplier_*` on ingredients retained.  
- **Competitor:** Supplier master (inventory page, blog).  
- **Complexity:** S

### INV-04 Purchase orders
- **Priority:** P3  
- **Status:** Existing  
- **Competitor:** Raise PO to supplier or central kitchen (inventory page).  
- **Existing:** PR → approve → PO → GRN (partial, idempotent); over-receipt rejected.  
- **Complexity:** L

### INV-05 Batches and expiry
- **Priority:** P3  
- **Status:** Existing  
- **Competitor:** Expiry monitoring bakeries/ice cream (blog).  
- **Existing:** `inventory_lots`; FEFO consume on sale; expiry write-off; FIFO/FEFO by `expires_on`.  
- **Complexity:** L

### INV-06 Central kitchen and transfers
- **Priority:** P3  
- **Status:** Existing  
- **Competitor:** Central kitchen module (pricing, inventory page).  
- **Existing:** `outlets.is_commissary`; `stock_transfers` dispatch/receipt; tenant `current_stock` unchanged.  
- **Complexity:** L

### INV-07 Manufacturing / production
- **Priority:** P3  
- **Status:** Existing  
- **Competitor:** Multi-stage recipe (inventory page).  
- **Existing:** `recipe_stages`, `production_batches`; `ProductionInput`/`ProductionOutput`; theoretical vs actual cost.  
- **Complexity:** L

### INV-08 Purchase invoices / AP
- **Priority:** P4  
- **Status:** Existing  
- **Competitor:** Purchase bill payments (blog).  
- **Existing:** `purchase_invoices`, `vendor_credit_notes`; payables in valuation; not full GL (FIN-05).  
- **Complexity:** M

### INV-09 Daily stock closing
- **Priority:** P3  
- **Status:** Existing  
- **Competitor:** Daily stock closing tracker (blog).  
- **Existing:** `stocktakes` + `StocktakeService` Correction/ManualAddition via ledger.  
- **Complexity:** M

### INV-10 Smart purchase (competitive extra)
- **Priority:** P6  
- **Status:** Missing / External  
- **Competitor:** Purchase Manager live grocery prices (blog, marketplace).  
- **Gap:** Requires supplier network — do not fake.  
- **Proposed:** Later price-compare adapter; optional.  
- **Complexity:** XL

---

## G. Payments, delivery, aggregators, reconciliation

### PAY-01 Cash and manual UPI
- **Priority:** P1 (preserve)  
- **Status:** Existing  
- **Existing:** `PaymentMethodCatalog`, eligibility (delivery cash blocked), UTR verify.  
- **Competitor:** UPI/card/counter (kiosk blog).  
- **Proposed:** Keep invariants.  
- **Complexity:** S

### PAY-02 Online gateways
- **Priority:** P1  
- **Status:** Partial / External  
- **Existing:** Razorpay/PayU/Paytm/PhonePe code, disabled; server verify + webhooks.  
- **Gap:** Credentials, settlement, refunds.  
- **Proposed:** Enable per tenant; never silent fallback.  
- **Complexity:** M + External KYC

### PAY-03 Aggregator centre
- **Priority:** P4  
- **Status:** Missing / External  
- **Competitor:** Zomato/Swiggy online orders; aggregator centre module; 70–150 integrations.  
- **Existing:** Delivery address + disclaimer; no partner ingest.  
- **Proposed:** Channel orders via certified adapters; menu mapping MENU-03.  
- **Acceptance:** Aggregator order cannot bypass payment/stock rules; partner IDs stored.  
- **Complexity:** XL

### PAY-04 Delivery / riders
- **Priority:** P4  
- **Status:** Partial / External  
- **Existing:** Delivery fulfilment; `delivery_fee_amount` unused (audit).  
- **Gap:** Rider assignment, tracking.  
- **Proposed:** First-party dispatch optional; else partner status webhooks.  
- **Complexity:** L

### PAY-05 Reconciliation
- **Priority:** P4  
- **Status:** Partial  
- **Competitor:** Zomato/Swiggy reconciliation (brochure mentions).  
- **Existing:** Gateway duplicate webhooks; cancelled-after-pay flag for admin.  
- **Proposed:** Settlement files vs `PaymentAttempt`; aggregator payout vs orders.  
- **Complexity:** L

### PAY-06 Dynamic bill QR / Pay+ analog
- **Priority:** P2  
- **Status:** Partial / External  
- **Competitor:** Dynamic QR on bill; Petpooja Pay+ in SLA list.  
- **Existing:** Static Manual UPI QR (F-007 owner file).  
- **Proposed:** Amount-specific UPI intent when PSP available.  
- **Complexity:** M

### PAY-07 Split tender
- Covered under POS-03. Status Missing.

---

## H. CRM, loyalty, marketing, feedback, memberships

### CRM-01 Customer profile
- **Priority:** P4  
- **Status:** Partial  
- **Competitor:** CRM across billing, online, website, Captain (blog); customer profiling (UAE).  
- **Existing:** Users, addresses, ratings, behaviour, personalisation profiles.  
- **Gap:** POS guest → CRM merge; HO single customer across outlets.  
- **Proposed:** Tenant customer graph; optional phone merge with consent.  
- **Complexity:** M

### CRM-02 Loyalty
- **Priority:** P4 (preserve)  
- **Status:** Existing  
- **Existing:** Ledger, rewards, P3 frozen (`docs/loyalty-architecture.md`). Out of scope: wallet, tiers, auto-expiry.  
- **Competitor:** Petpooja loyalty / WhatsApp loyalty (Growth+).  
- **Proposed:** Keep engine; tenant-scope; later wallet as new module.  
- **Complexity:** M scoping

### CRM-03 Referrals and campaigns
- **Priority:** P4 (preserve)  
- **Status:** Existing  
- **Existing:** `CustomerReferral`, `Campaign`, `AudienceSegment`, targeting.  
- **Gap:** Multi-outlet attribution.  
- **Complexity:** M

### CRM-04 Feedback
- **Priority:** P4  
- **Status:** Partial  
- **Competitor:** Feedback app/QR (pricing, UAE Growth+).  
- **Existing:** `ProductRating`.  
- **Gap:** Visit-level NPS, QR on bill.  
- **Proposed:** Feedback campaign linked to order/session.  
- **Complexity:** S

### CRM-05 Memberships / wallet
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** Virtual wallet WhatsApp (UAE Growth+).  
- **Existing:** Explicitly out of loyalty freeze.  
- **Proposed:** Separate wallet ledger; never mix with points without conversion rule.  
- **Complexity:** L

### CRM-06 WhatsApp e-bill / CRM messaging
- **Priority:** P4  
- **Status:** Partial / External  
- **Existing:** Meta WhatsApp templates for transactional customer notify.  
- **Competitor:** WhatsApp integration + e-bill.  
- **Proposed:** Template for tax invoice link; marketing opt-in separate.  
- **Complexity:** S + External template approval

### CRM-07 Personalisation / recs (competitive extra)
- **Priority:** P6  
- **Status:** Existing (ahead of typical POS)  
- **Existing:** Recommendation strategies, behaviour events, attribution.  
- **Proposed:** Reuse for captain/kiosk upsell; do not rebuild.  
- **Complexity:** S

---

## I. Finance, reporting, accounting, workforce

### FIN-01 Financial reporting
- **Priority:** P5 (preserve)  
- **Status:** Existing  
- **Existing:** `FinancialReportingService`.  
- **Gap:** Multi-outlet, day-end freeze, refunds.  
- **Complexity:** M

### FIN-02 Inventory and operational reports
- **Priority:** P5 (preserve)  
- **Status:** Existing  
- **Existing:** `InventoryProductReportingService`, `OperationalPerformanceReportingService`.  
- **Complexity:** M scoping

### FIN-03 Report catalogue 80+/94+
- **Priority:** P5  
- **Status:** Partial  
- **Competitor:** 80+ / 94+ named reports; email reporting.  
- **Existing:** Three report domains, not a catalogue of 80.  
- **Proposed:** Add reports incrementally behind same services; avoid parallel BI until Scale.  
- **Complexity:** L

### FIN-04 Dynamic reports
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** Scale-only dynamic reports (UAE).  
- **Proposed:** Saved queries with tenant guards; no raw SQL from UI.  
- **Complexity:** L

### FIN-05 Accounting integrations
- **Priority:** P5  
- **Status:** Missing / External  
- **Competitor:** Tally/Zoho (UAE Growth+); SAP/ERP Scale.  
- **Proposed:** Journal export + connectors; chart of accounts mapping.  
- **Complexity:** L + External

### FIN-06 GST e-invoice
- **Priority:** P5  
- **Status:** Missing / External  
- **Competitor:** E-invoice credits on Scale (blog).  
- **Existing:** Tax calc + invoice PDF; no IRP.  
- **Complexity:** L + External

### FIN-07 Workforce (roster, attendance, payroll)
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** Task management (UAE Growth+); user rights.  
- **Existing:** Users, roles, presence heartbeat (ops), not HR.  
- **Proposed:** Shifts, clock-in optional; payroll export later.  
- **Complexity:** L

### FIN-08 Task management
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** Task management (UAE).  
- **Proposed:** Outlet checklists (opening/closing) distinct from support tickets.  
- **Complexity:** M

### FIN-09 Staff action audit
- **Priority:** P1  
- **Status:** Partial  
- **Competitor:** Staff action reports (poss).  
- **Existing:** `OrderStatusHistory`, notification logs, payment attempts.  
- **Gap:** Unified audit for price override, void, refund, impersonation.  
- **Proposed:** `audit_events` append-only.  
- **Complexity:** M

---

## J. Offline, sync, hardware

### OFF-01 Offline billing
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** 5-day offline; Local/Electron builds; data on owner server (offline-pos).  
- **Existing:** PWA offline **shell only**; backend authoritative (`docs/architecture.md`).  
- **Gap:** Local bill queue, conflict, kitchen print without WAN.  
- **Dependencies:** ARCH-D8.  
- **Proposed:** Optional on-prem POS node syncing to cloud; not the customer PWA as source of truth.  
- **Acceptance:** Offline bill gets UUID; sync idempotent; no double inventory.  
- **Complexity:** XL

### OFF-02 Sync protocol
- **Priority:** P5  
- **Status:** Missing  
- **Competitor:** Menu downlink; bills stay local until reconnect (offline-pos).  
- **Proposed:** Event log per outlet; vector clocks or monotonic `sync_seq`.  
- **Complexity:** XL

### OFF-03 Printers and cash drawer
- **Priority:** P2  
- **Status:** Missing / External  
- **Competitor:** A4, USB, LAN, Bluetooth, dot-matrix, label (pricing FAQ).  
- **Proposed:** Print agent on terminal; ESC/POS templates.  
- **Complexity:** M + External

### OFF-04 Payment terminals / weighers / displays
- **Priority:** P5  
- **Status:** Missing / External  
- **Competitor:** Marketplace hardware + Pay+.  
- **Proposed:** Device adapter interface; no vendor lock in core.  
- **Complexity:** L

### OFF-05 Customer PWA offline
- **Priority:** P5 (preserve)  
- **Status:** Partial  
- **Existing:** SW in `dist/`; must not cache live payment/order as truth.  
- **Proposed:** Keep.  
- **Complexity:** S

---

## K. AI, forecasting, fraud, automation (competitive extras)

### AI-01 Dashboard assistant
- **Priority:** P6  
- **Status:** Missing  
- **Competitor:** AI dashboard assistant (blog).  
- **Proposed:** Read-only Q&A over tenant reports with citations; no price writes.  
- **Complexity:** L

### AI-02 Forecasting
- **Priority:** P6  
- **Status:** Missing  
- **Proposed:** Demand forecast from order history per outlet/SKU; assist PO suggestions.  
- **Complexity:** L

### AI-03 Fraud / abuse
- **Priority:** P1  
- **Status:** Partial  
- **Existing:** `OrderSecurityService`, unpaid cap, duplicate UTR, idempotent checkout.  
- **Proposed:** Extend: split-tender abuse, refund velocity, multi-terminal race, support social engineering flags.  
- **Complexity:** M

### AI-04 Automation
- **Priority:** P4  
- **Status:** Partial  
- **Competitor:** Online-order auto-accept; food-ready reminder (blog).  
- **Existing:** Waiter auto-accept dining; operational reminders 30s; no-staff escalation.  
- **Proposed:** Configurable auto-accept for delivery channels; SLA-like kitchen timers.  
- **Complexity:** M

### AI-05 Upsell agent
- **Priority:** P6  
- **Status:** Partial  
- **Competitor:** AI upsell (blog).  
- **Existing:** Recommendation strategies including cart context / FBT.  
- **Proposed:** Surface in POS/captain/kiosk.  
- **Complexity:** S

---

## Preserve list (do not rewrite)

| Domain | Paths |
| --- | --- |
| Order/payment authority | `app/Services/Order`, `app/Services/Payment`, `docs/payment-architecture.md` |
| Dining | `app/Services/Dining`, waiter PWA |
| Inventory consume | `OrderInventoryConsumption`, F-001/F-002 behaviour |
| Loyalty ledger | `docs/loyalty-architecture.md` |
| Realtime | Reverb + REST authority |
| Virtual café | `coffee:virtual-cafe`, `coffee_virtual_` prefix |
| Customer PWA canonical | `customer-pwa/`; Blade customer frozen (F-018) |

## Explicit non-goals this cycle

- Copying Petpooja UI, trademarks, or proprietary APIs.
- Becoming a restaurant marketplace (discovery, commissions) unless later decided — aggregators are **integrations**, not a marketplace RFP (`SYSTEM_AUDIT_REPORT.md`).
- Enabling live gateways or inventing GSTIN/QR/prices.
- Merging or deploying Phase-1 (`AGENT_HANDOVER.md`).
