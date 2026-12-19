# Platform architecture V2 — additive multi-tenant restaurant SaaS

**Constraint:** Preserve validated Phase-1. Additive migrations. No rewrite of `OrderService`, `PaymentService`, `DiningSessionService`, loyalty ledger, or virtual-café guards. No merge/deploy from this document.

**Current:** Laravel 13 / PHP 8.4, MySQL `coffee`, Sanctum `api/v1`, Blade staff panels, React customer PWA, database queue, Reverb optional, REST authoritative. Module grouping: repository/service/parser/transfer (`docs/architecture.md`).

---

## 1. Evolution principle

```
Phase-1 café  →  tenant_id=1, outlet_id=1, plan=phase1_full
                 same services, global scopes, new modules beside old ones
```

- New columns nullable → backfill → NOT NULL.
- New modules follow existing folder convention (`app/Services/Support`, `app/Services/Tenant`, …).
- Do not introduce parallel `Api\*Service` clones.
- Customer Blade remains frozen (F-018). New guest UX stays PWA; new staff UX stays Blade unless a device surface (KDS/kiosk) justifies a locked React profile.

---

## 2. Decisions that must be finalized before development

| ID | Decision | Options | Recommendation | Blocks |
| --- | --- | --- | --- | --- |
| ARCH-D1 | Isolation | Shared schema + `tenant_id`; schema-per-tenant; DB-per-tenant | **Shared schema + tenant_id + outlet_id** for V2; enterprise dedicated DB later | All TEN/SUP |
| ARCH-D2 | Platform billing | Razorpay subscriptions; Stripe; manual invoice | **Manual + Razorpay** when KYC exists; entitlements table even if invoiced offline | TEN-04 |
| ARCH-D3 | Permission model | Expand `UserRole` enum; Spatie; custom `permissions` | **Keep roles**; add `permissions` + `role_permission` + outlet membership; do not replace policies overnight | POS-11, SUP |
| ARCH-D4 | Platform vs café users | Same `users` table vs `platform_users` | **Separate `platform_users`** (different guard) to avoid café owner/platform admin collision | SUP-04, TEN-06 |
| ARCH-D5 | Default timezone/currency | Per outlet vs per tenant | **Outlet TZ**; tenant default currency INR with outlet override | Reports, SLA |
| ARCH-D6 | Aggregator strategy | Direct certified APIs vs middleware vendor | **Do not start PAY-03 until contract**; stub channel orders only | PAY-03 |
| ARCH-D7 | Commercial SLO | 99.5% analog vs unspecified | Owner sets SLO; engineering exposes status + incident tickets | SUP-05 |
| ARCH-D8 | Offline POS | Cloud-only; local POS node; full on-prem | **Cloud-first V2**; design sync **interfaces** now; implement OFF-01 after POS money path | OFF-* |
| ARCH-D9 | Print path | Browser print; local print agent | **Print agent** on terminal OS for ESC/POS; browser PDF remains invoices | POS-09, KOT |
| ARCH-D10 | Support system of record | Email vs in-app ticket | **In-app ticket** (see support requirements) | SUP-* |
| ARCH-D11 | Identity of Sip The Soul | First tenant only vs also platform brand | Tenant 1 = existing café; platform brand separate in UI chrome | Onboarding |
| ARCH-D12 | Tax/e-invoice | Continue café GSTIN; IRP later | Keep Phase-1 tax calculator; FIN-06 after legal | F-009, FIN-06 |

Until ARCH-D1, D3, D4, D10 are accepted, do not write production migrations beyond a spike branch.

---

## 3. Bounded contexts (additive)

| Context | Owns | Reuses |
| --- | --- | --- |
| Tenant | organizations, outlets, memberships, plans, entitlements | — |
| Identity | café `users`, Sanctum, `UserRole` | existing auth |
| Platform identity | `platform_users`, agent roles | new guard |
| Catalog | products, recipes, channel price books | `Product*`, `Recipe*` |
| Commerce | cart, checkout, orders, dining | existing services |
| Tender | payment attempts, refunds, till sessions | `PaymentService` extended |
| Fulfilment | preparations, KDS read models, tokens | `OrderPreparation` |
| Inventory | one `InventoryService` ledger; PO/GRN/lots/transfers/production | Wave 3 extends existing ledger |
| CRM | loyalty, campaigns, feedback | existing ledgers |
| Support | tickets, SLA, KB | new |
| Audit | append-only events | status history remains |
| Integration | outbound/inbound adapters | payment webhooks pattern |
| Device | terminals, print, displays | new |

Shared kernel: money (integer paise), idempotency keys, after-commit events, `TenantContext`.

---

## 4. Tenant isolation

```
Request → Authenticate → ResolveTenant (subdomain | header | membership)
       → Set TenantContext → Global scopes → Policy (role + permission + outlet)
```

- Every operational table that is not platform-global gets `tenant_id`.
- Broadcast channels: `tenant.{id}.role.{role}`, `tenant.{id}.outlet.{id}.table.{id}`. Existing `user.{id}` must include tenant checks in `routes/channels.php`.
- Jobs: serialize `tenant_id`; `Queue::` middleware restores context.
- Cache keys: prefix tenant. Public catalog cache already versioned — namespace by tenant/outlet.
- Storage: `tenants/{id}/...` on public/private disks; never mix.
- Search/reports: mandatory tenant predicate; query tests.

**Sip The Soul backfill:** single row organization + outlet; existing FKs filled in one migration with lock.

**Cross-tenant:** only platform support with audited ticket access; never raw table browse.

---

## 5. Shared domain services

Keep interfaces; wrap with context:

```
Checkout API / Cashier / Captain / Kiosk
        → OrderService / DiningSessionService / PaymentService
        → Inventory consume-on-accept (unchanged rule)
```

New code **calls** these services with an explicit `channel` and `outlet_id`. Do not fork “PosOrderService”.

Loyalty and promotions stay snapshot-on-order.

---

## 6. Transactional integrity

- Money: one DB transaction for order + payment attempt + inventory consume paths already used; refunds are **compensating rows**, not updates-in-place (same as loyalty).
- Till close: snapshot table immutable.
- Idempotency: checkout token, UTR unique, webhook ids — extend to refund ids, PO numbers, support message ids, offline bill UUIDs.
- Multi-terminal: `orders.version` / session lock; `SELECT … FOR UPDATE` on settle.
- After-commit: notifications, broadcast, WhatsApp — failures must not roll back commerce (already documented).

---

## 7. Permission scopes

Layers (all must pass):

1. Authentication (café vs platform guard)
2. Tenant membership
3. Outlet assignment (or HO)
4. Role (`UserRole`)
5. Entitlement (plan module)
6. Permission (`orders.refund`, `pos.void`, `support.note.private`)
7. Policy classes updated, not discarded

Cashier: enable `canAccessAdmin` **false** still; new `canAccessCashierPos` true. Do not dump cashier into operator panel.

---

## 8. Payment authority (unchanged + extensions)

From `docs/payment-architecture.md`:

- Browser success ≠ paid; server verify = paid.
- ENABLED ≠ AVAILABLE.
- No silent method fallback.
- Unpaid invoice forbidden.

V2 extensions:

- Split tender: many attempts, paid iff sum ≥ due.
- Refunds: gateway API or cash drawer; ledger first.
- Agents cannot confirm Manual UPI or refund.
- Offline bills: local `pending_sync`; cloud confirm may not assume gateway success without capture ids.

---

## 9. Security and audit

- Keep `SecurityHeaders` CSP; add platform origins.
- Sanctum SPA per tenant origin list (CORS cannot stay a single PWA origin forever).
- Secrets in env / vault per tenant for gateways — never in website settings JSON returned to browsers.
- `audit_events`: actor_guard, actor_id, tenant_id, action, subject, before/after hash, ip, device_id.
- Break-glass support access: TTL, reason, FIN-09 event `support.impersonate`.
- Order abuse: extend `OrderSecurityService` for refund velocity and multi-terminal races (AI-03).

---

## 10. Support access

See `SUPPORT_SYSTEM_REQUIREMENTS.md`. Architecturally:

- New module, new policies, platform guard.
- Read-models for order/payment **projections** into support UI (DTO), not Eloquent of another tenant without scope.
- Private disk reuse for attachments.

---

## 11. Integration contracts

| Integration | Pattern | Notes |
| --- | --- | --- |
| Payment PSPs | existing `PaymentGatewayManager` + webhooks | Tenant credentials |
| WhatsApp | existing Meta templates | Tenant WABA later |
| Aggregators | inbound webhook + menu push adapter | ARCH-D6 |
| Accounting | async export jobs | FIN-05 |
| Print agent | local HTTPS to 127.0.0.1 agent | Signed device token |
| Hardware WCD | inbound webhook | Optional |
| Booking partners | inbound reservation | RSV-07 |

Every adapter: idempotency key, signature verify, dead-letter, tenant map table (`external_ids`).

---

## 12. Offline synchronization feasibility

**Feasible** for counter billing if:

- Outlet has a **POS node** (browser+agent or desktop shell) with local SQLite/queue.
- Catalog/prices downlink is authoritative from cloud.
- Bills/KOTs uplink with client UUID; server rejects duplicates.
- Inventory consume is **server-side on sync** or reserved locally with conflict report (cannot both be naive).
- Cap offline duration (competitor public: 5 days) — we should set an explicit max and refuse new offline bills after.

**Not feasible / not allowed:** treating customer PWA as offline POS; storing live payment success only on device.

Phase-1 PWA SW stays shell-only.

Competitor Offline POS is **on-prem data gravity**; our default is **cloud gravity**. Do not claim feature parity with on-prem until ARCH-D8 is “local node”.

---

## 13. Realtime and notifications

- Continue Reverb + REST authority (`docs/architecture.md` R1).
- Namespace channels by tenant.
- New support/KDS/token events via existing publisher style (`OperationalBusinessNotificationPublisher` analog per context — do not overload dining types).
- Presence: keep advisory; not a lock manager (locks are DB).

---

## 14. Data migration compatibility

1. Expand `users` with nullable `tenant_id`.
2. Create `tenants`, `outlets`; seed id=1 from website settings name.
3. Backfill all domain tables in batches.
4. Add global scopes behind feature flag `multi_tenant` default off in local until tests pass.
5. Virtual café: each sim DB is still isolated schema **and** tenant 1 inside it; prefix `coffee_virtual_` unchanged.
6. Do not drop Phase-1 columns.

---

## 15. Testing architecture

- Feature tests remain HTTP-first (PHPUnit).
- New `TenantIsolationTest` matrix (IDOR).
- Support, refund, split tender: failure modes required.
- Do not use live `coffee` or real charges.
- Pint on dirty PHP.

---

## 16. Risks

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Global scope missed on a table | Cross-tenant leak | CI test + grep new migrations for tenant_id |
| Rewriting OrderService | Breaks Phase-1 913 tests | Extension only; characterisation tests first |
| CORS/PWA multi-origin | Auth break | Tenant domain map before second café |
| Offline inventory double consume | Stock lie | Server authority on sync |
| Support agents over-privileged | Fraud | Separate guard + no payment abilities |
| Aggregator without contract | Dead code / ToS | ARCH-D6 gate |
| Entitlements hardcoded | Deploy per sale | Flags table |
| Shared MySQL noisy neighbour | SLO miss | Later dedicated DB; indexes now |

---

## 17. Dependency graph (build order)

```
ARCH-D1/D3/D4/D10
  → TEN-01/05/06/04
  → SUP-* (P0)
  → POS-02/11 + PAY refund/split (P1)
  → TEN-02/08 terminals
  → Inventory PO/lots/CK (Wave 3, owner-reassigned)
  → Floor: KDS/token/kiosk/captain (P2, next)
  → Integrations (P4, External)
  → Reports/workforce/offline node (P5)
  → AI (P6)
```
