# Architecture decisions V2 (Wave 0 freeze)

**Date:** 2026-12-19  
**HEAD (Wave 0 base):** `2e5b2d14021e0121b5453267f7cce169443b71a2`  
**PR:** GitHub `naveenkumawat/coffee` #2 OPEN, MERGEABLE, `validate/virtual-cafe` → `main`. Do not merge without owner. Wave 1 lives on `feature/v2-wave1-tenancy` (not merged).

Status: **Approved in principle** vs **Engineering freeze (Wave 1–2)** vs **Deferred**.

Wave 1 applied additive schema in app migrations (isolated PHPUnit only). Spike: `spikes/wave0/feasibility.php`.

---

## Decision matrix

### ARCH-D1 Isolation
- **Status:** Approved in principle  
- **Choice:** Shared MySQL schema + `tenant_id` + operational `outlet_id`; enterprise DB-per-tenant later  
- **Alternatives:** Schema-per-tenant (ops cost); DB-per-tenant now (blocks shared reporting)  
- **Risk:** Missed global scope → leak. Mitigate: IDOR suite + migration lint (`tenant_id` on operational tables)  
- **Acceptance:** Two tenants cannot read each other’s orders/tickets/cache/broadcast; tenant 1 = Sip The Soul backfill  

### ARCH-D2 Platform billing
- **Status:** Engineering freeze (Wave 1–2) — manual entitlements in Wave 2 TEN-04; no PSP  
- **Choice:** Entitlements table in Wave 1–2; **manual invoice** until KYC; Razorpay subscriptions optional later. No Stripe.  
- **Alternatives:** Razorpay-first; Stripe  
- **Risk:** Hardcoding modules to deploy. Mitigate: flags even if billed offline  
- **Acceptance:** Disabled module 403 without code change; Wave 2 does not charge real money  
- **Blocks if unsigned:** Paid self-serve only — not Wave 1 tickets  

### ARCH-D3 RBAC
- **Status:** Approved in principle  
- **Choice:** Keep `UserRole` + 33 policies; add `permissions`, `role_permission`, `outlet_memberships`; cashier POS via new ability, not operator panel  
- **Alternatives:** Spatie package (new dependency — rejected this freeze); role-only  
- **Risk:** Policy drift. Mitigate: permission names in tests  
- **Acceptance:** Cashier cannot refund/void beyond cap; manager can; platform agent has no payment abilities  

### ARCH-D4 Platform vs café identity
- **Status:** Approved in principle  
- **Choice:** Separate `platform_users` + `platform` session guard. Not rows on `users`.  
- **Alternatives:** `users.platform_scope` flag (collision with café owner)  
- **Risk:** Shared session cookie. Mitigate: distinct guard/session name  
- **Acceptance:** `agent@` cannot login café `/administrator`; café owner cannot open `/platform/support`  

### ARCH-D5 Timezone / currency
- **Status:** Engineering freeze — outlet timezone column; tenant currency INR  
- **Choice:** Outlet timezone; tenant default currency INR; outlet override later  
- **Alternatives:** Tenant-only TZ (wrong for multi-city)  
- **Risk:** Report windows vs `coffee.timezone`  
- **Acceptance:** SLA clocks and day-end use outlet TZ; Phase-1 café uses existing config until outlets exist  

### ARCH-D6 Aggregators
- **Status:** Engineering freeze — out of Wave 1–2  
- **Choice:** **Out of Wave 1–2.** No stub partner ingest. Channel enum reserved only.  
- **Alternatives:** Middleware vendor now  
- **Risk:** Fake Zomato/Swiggy  
- **Acceptance:** PAY-03 not in frozen Wave 1–2 scope  

### ARCH-D7 SLO
- **Status:** Engineering freeze — no coded 99.5%  
- **Choice:** Engineering exposes incident tickets + health command; commercial 99.5% is **owner legal**, not coded  
- **Acceptance:** `coffee:realtime-health` remains; no fake uptime SLA in UI until owner sets number  

### ARCH-D8 Offline POS
- **Status:** Implemented Wave 8 (cloud-first edge node)  
- **Choice:** Cloud remains system of record. Optional outlet edge node persists catalog, cash bills, tokens and KDS locally (`edge_*` store analog). Sync uses outbox/inbox, UUIDs, consume-once allocations. Cash-only while offline. Customer PWA stays shell-offline. Not on-prem data gravity; not a 5-day real-world certification.  
- **Alternatives:** On-prem data gravity (competitor offline POS)  
- **Risk:** Treating PWA as POS; last-write-wins money  
- **Acceptance:** Offline cash UUID bills; idempotent sync; no duplicate inventory consume; no unverified UPI/card or offline PSP refunds  

### ARCH-D9 Print
- **Status:** Engineering freeze — Wave 3  
- **Choice:** Keep PDF invoices; ESC/POS print agent Wave 3. Wave 1–2 no hardware.  
- **Acceptance:** Unpaid invoice still 403  

### ARCH-D10 Support system of record
- **Status:** Approved in principle  
- **Choice:** In-app `support_tickets` (customer/outlet/merchant). Phone/WhatsApp not SLA-covered unless logged to ticket. Not `DiningServiceRequest` / `operational_notifications`.  
- **Alternatives:** Email-only clock (competitor public SLA)  
- **Acceptance:** Support requirements §16; agents cannot settle payments  

### ARCH-D11 Brand identity
- **Status:** Engineering freeze — tenant 1 Sip The Soul; `/platform` chrome separate  
- **Choice:** Tenant 1 = Sip The Soul café; platform chrome separate (name TBD by owner)  
- **Acceptance:** Café PWA branding unchanged in Wave 1  

### ARCH-D12 Tax / e-invoice
- **Status:** Engineering freeze — no IRP; GSTIN remains F-009  
- **Choice:** Keep Phase-1 `TaxCalculator`; GSTIN remains owner F-009; IRP out of Wave 1–2  
- **Acceptance:** No invented GSTIN; TEN-07 overlay only after F-009  

---

## Wave 1–2 schema (Wave 1 applied: tenants/outlets/memberships/platform_users/support_*; plans/entitlements/permissions Wave 2)

New: `tenants`, `outlets`, `outlet_memberships`, `plans`, `entitlements`, `platform_users`, `permissions`, `role_permission`, `support_tickets`, `support_messages`, `support_attachments`, `support_assignments`, `support_sla_policies`, `support_escalation_rules`, `support_kb_articles`, `support_csat`, `audit_events`, `till_sessions`, `devices` (registry only if Wave 2 terminals).

Alter (nullable → backfill tenant_id=1, outlet_id=1 → NOT NULL): `users`, `orders`, `order_*`, `payment_attempts`, `carts`, `products` and catalog trees, `ingredients`, `inventory_*`, `dining_*`, `promotions`, `loyalty_*`, `campaigns`, `operational_notifications`, `website_settings` (or settings per tenant row).

Payment: `payment_attempts.kind` (`capture`|`refund`) nullable default capture; `idempotency_key`; `till_session_id`. Do not UPDATE capture rows to refund.

Rollback: each migration `down()` drops new tables / drops added columns after check no V2 rows (or allow only on isolated DB).

---

## API boundaries (Wave 1–2)

| Surface | Prefix | Auth |
| --- | --- | --- |
| Existing customer | `/api/v1/*` | Sanctum web — add tenant from membership |
| Existing staff Blade | `/administrator` `/operator` … | `admin` guard |
| Customer support | `/api/v1/support/tickets` | customer |
| Staff support | `/operator/support`, `/administrator/support` | admin + outlet |
| Platform | `/platform/*` + `/api/v1/platform/*` | **platform** guard only |
| Cashier POS | `/cashier` or `/api/v1/pos/*` | cashier ability; not administrator |

No parallel domain services. Thin controllers → existing `OrderService` / `PaymentService` / new `SupportTicketService`.

---

## Isolation contracts

- Cache: prefix `t:{tenantId}:` including `PublicCacheVersionService` keys  
- Queue: job `tenantId`; middleware restores `TenantContext`  
- Storage: `tenants/{id}/` public+private  
- Broadcast: `tenant.{id}.role.*` wrapping current `role.*`; authorize tenant membership  
- Scheduler: commands iterate tenants or require `--tenant=`  

---

## Security

- IDOR tests every new index/show  
- Platform cannot `PaymentService::confirm*`  
- Private notes never in customer JSON  
- Attachments private disk, signed TTL  
- Break-glass impersonation audited  

---

## Acceptance tests (to add in Wave 1, not now)

`TenantIsolationTest`, `PlatformGuardTest`, `SupportTicketPolicyTest`, `SplitTenderTest`, `RefundLedgerTest`, plus existing cashier/inventory/virtual-café guards must stay green.
