# Support system requirements — customer, outlet, merchant

**Planning only.** Implements SUP-01–SUP-10. Do not confuse with `DiningServiceRequest` (floor waiter call) or `operational_notifications` (ops bell).

Competitor public bar: [Petpooja SLA / escalation matrix](https://www.petpooja.com/escalation_matrix) — 99.5% monthly availability target, 24×7 phone for assistance, **email as the only SLA-tracked medium**, L1 12 business hours / L2 24 / L3 24, business hours Mon–Sun 09:00–21:00 IST, SLA applies only to subscribed/activated products in region. Ecosystem apps listed (POS, merchant dashboard, Captain, KDS, TDS, merchant app, kiosk, TRM, website, OOA, QR order, inventory app, Pay+). We copy **functional intent** (tracked tickets, SLA, escalation, product-scoped support), not their org chart or branding.

Phase-1 evidence: `CmsFaqItem`, `CmsPage`, `FaqPage`, `ContactPage`, `DocumentationCatalog`, staff/customer notification stacks. No `support_tickets` table, no agent portal, no SLA clocks.

---

## 1. Goals

1. Guests can get help on orders, payments, dining, and account issues without WhatsApp as system of record.
2. Outlet staff can file internal IT/ops issues (printer, KDS, till) with tenant isolation.
3. Merchants can file platform issues (billing, modules, outages) to Sip The Soul platform support.
4. Platform agents work a queue with SLA, escalation, private notes, and audited access.
5. Help centre deflects repeat questions; tickets still exist when deflection fails.

## 2. Channels (three products, one engine)

| Channel | Actor | Tenant visibility | Typical subjects |
| --- | --- | --- | --- |
| `customer` | Authenticated or order-linked guest | Home tenant/outlet of the order or account | Order missing, payment pending, allergen, refund request, PWA bug |
| `outlet` | Staff of that outlet | That outlet (+ HO if same tenant) | Hardware, KOT stuck, permissions, training |
| `merchant` | Tenant owner/manager / HO | Tenant; platform agents see assigned tenants | Subscription, entitlements, data export, platform incident |

Do **not** create three ticket engines. One `support_tickets` domain with `channel`.

## 3. Roles

| Role | Guard / scope | Can |
| --- | --- | --- |
| Customer | `web`/Sanctum | Create/view own `customer` tickets; comment; close if resolved; rate |
| Outlet staff | `admin` + outlet | Create `outlet` tickets; comment; cannot see other outlets |
| Tenant admin (owner/manager) | `admin` + tenant | All tenant channels; assign outlet tickets internally; view SLA status |
| HO support lead | tenant HO | All outlets in tenant; cannot see other tenants |
| Platform agent | platform guard | Assigned `merchant` (+ linked `customer` if merchant consents / break-glass) |
| Platform lead | platform | SLA policies, routing, escalation, reporting, impersonation break-glass |
| Platform admin | platform | Agent roster, business hours, macros |

Cashier/chef/barista: create `outlet` tickets only. Cannot access agent portal.

**Support access vs payment authority:** agents never capture, void, or refund. They may *request* a refund via workflow that the **merchant** or **gateway** executes (`docs/payment-architecture.md` remains law).

## 4. Ticket lifecycle

```
draft? → open → pending_customer | pending_merchant | pending_internal
      → waiting_third_party
      → escalated
      → resolved → closed
      → reopened (from closed within window)
```

| Status | Meaning | SLA |
| --- | --- | --- |
| `open` | Awaiting agent | Response clock running |
| `pending_customer` | Waiting on guest | Response clock paused; resolution clock policy-configurable |
| `pending_merchant` | Waiting on tenant admin | Same |
| `pending_internal` | Waiting on engineering/ops | Clock may continue for P1 incidents |
| `waiting_third_party` | Gateway/aggregator/hardware | Clock paused except contractual P1 |
| `escalated` | Breach or severity raise | Higher queue; clocks continue |
| `resolved` | Fix offered; waiting confirm | Resolution met; auto-close timer |
| `closed` | Terminal | Read-only except reopen |

**Forbidden transitions:** closed → open without `reopened_from_id`; resolved → closed without policy timer or user confirm.

## 5. Data model (additive)

New tables (no reuse of `operational_notifications` as tickets):

- `support_tickets`: uuid, tenant_id, outlet_id nullable, channel, status, severity, category, subject, requester_type/id, assignee_id, sla_policy_id, first_response_due_at, resolution_due_at, first_responded_at, resolved_at, closed_at, order_id nullable, payment_attempt_id nullable, dining_session_id nullable, device_id nullable, subscription_id nullable, source (pwa, pos, email, agent), language, deleted_at null
- `support_messages`: ticket_id, author_type (customer, staff, agent, system), visibility (`public` \| `private_note`), body, created_at
- `support_attachments`: message_id, disk (`private`), path, mime, size, checksum, pii_flag
- `support_assignments`: history of assignee/team
- `support_sla_policies`: tenant_id null = platform default; channel; severity; first_response_minutes; resolution_minutes; business_hours_id
- `support_escalation_rules`: from_level, to_team, after_minutes, notify
- `support_kb_articles`: tenant_id null = platform; audience; published version
- `support_ticket_articles`: suggested/linked KB
- `support_csat`: ticket_id, score, comment

Indexes: `(tenant_id, status, first_response_due_at)`, unique uuid, FK order_id restricted to same tenant.

Phase-1 `CmsFaqItem` remains public café FAQ for tenant 1 until KB cutover; then FAQ can map to articles (optional, not a rewrite requirement).

## 6. Assignment and routing

1. New `customer` ticket → outlet queue if order-linked, else tenant queue.
2. New `outlet` ticket → outlet managers; unattended → HO.
3. New `merchant` ticket → platform team by category (billing vs incident vs how-to).
4. Round-robin or least-open within team; manual assign with reason.
5. Skills optional later (payments, inventory). V1: teams only.

## 7. Messages, notes, attachments

- Public messages visible to requester (customer or merchant).
- `private_note` visible to agents + tenant admins **never** to guests.
- Attachments on private disk; signed URLs TTL ≤ 10 minutes.
- Max size/count per tenant plan.
- Strip EXIF; virus scan hook (External).
- Payment proof reuse: link existing private payment files by id; do not duplicate into public CMS.

## 8. Order / payment / device references

Ticket may attach:

- `orders.id` (must belong to tenant; customer can only attach own)
- `payment_attempts.id`
- `dining_sessions.id`
- `devices.id` (POS/KDS)
- subscription/entitlement id

UI shows **masked** pan/UTR (last 4), amount, status. Agent copy-paste of full UTR allowed only with audit event `support.pii.reveal`.

Refund **requests** create a `support` subcategory `refund_request` that notifies merchant operator; execution is POS-05.

## 9. SLA

Configurable per tenant plan; platform defaults inspired by public norms, **not** a copy of competitor emails:

| Severity | First response (business) | Resolution target |
| --- | --- | --- |
| S1 — outlet cannot bill / PII breach / data loss | 15 min 24×7 | 4 h workaround |
| S2 — major module down (KDS, payments) | 1 h | 8 h |
| S3 — degraded | 4 business h | 2 business days |
| S4 — how-to | 1 business day | 5 business days |

**Clock rules**

- Business hours stored per policy (default 09:00–21:00 tenant TZ).
- S1 ignores business hours.
- Pause on pending_customer / waiting_third_party (except S1).
- Email/PWA/agent portal all write the **same** ticket so SLA is medium-agnostic (difference vs competitor email-only clock: we track in-app as system of record).
- Phone/WhatsApp if used must be logged or they are **not** SLA-covered — same functional idea as competitor, implemented by requiring ticket id.

**Uptime:** platform SLO is a commercial decision (ARCH-D7). Support tickets of type `incident` feed status page.

## 10. Escalation

| Level | Who | When |
| --- | --- | --- |
| L1 | Platform / outlet agent | Default |
| L2 | Team lead | First response breach or requester escalate |
| L3 | Engineering / duty manager | S1 or L2 breach |

Notifications: in-app (`StaffNotificationDispatcher` pattern, **new** support types; do not overload dining escalate job), email, optional WhatsApp template.

Dining `EscalateDiningServiceRequestJob` stays for waiter calls only.

## 11. Notifications

| Event | Customer | Staff | Agent |
| --- | --- | --- | --- |
| created | confirm | if outlet | queue |
| assigned | no | assignee | yes |
| public reply | yes | watchers | yes |
| SLA 75% / breach | no | lead | yes |
| resolved | CSAT ask | no | yes |
| reopen | yes | yes | yes |

Reuse after-commit events + queued mail. Failures must not roll back ticket writes.

## 12. Help centre

- Platform KB (how to bill, refund policy, PWA).
- Tenant KB overlay (allergens, hours) — not for other tenants.
- Suggest articles on ticket create; allow “still need help”.
- Staff `DocumentationCatalog` remains internal training; link from `outlet` tickets.

## 13. Reporting

- Volume by channel/category/severity
- First response / resolution percentiles
- Breach rate vs SLA
- CSAT
- Top KB deflection
- Repeat tickets per order

Tenant admins see **their** tenant only. Platform sees all with tenant keys, not café PII in exports by default.

## 14. Privacy and tenant isolation

- Global scopes on `tenant_id`.
- Customer list endpoint: `requester_id = auth` OR order access.
- Agent queries must include tenant filter; automated test: AgentTenantA cannot GET ticket of tenant B.
- Support impersonation (view PWA as customer) is **break-glass**: reason required, time-boxed, audited, no payment actions.
- Retention: closed tickets N days per policy; attachments may expire sooner.
- DPDP/GDPR: export/delete customer includes tickets or anonymise.

## 15. Surfaces

| Surface | Path intent |
| --- | --- |
| Customer PWA | `/account/support`, order detail “Get help” |
| Staff Blade | `/operator/support`, `/administrator/support` |
| Agent portal | `/platform/support` new role tree; **not** under `/administrator` café namespace |
| Email ingress | Later; V1 in-app + notify email |

## 16. Acceptance criteria (testable)

1. Customer creates ticket from paid order; other customer 404.
2. Private note never appears in customer API.
3. Cross-tenant IDOR tests for all ticket routes.
4. SLA due timestamps computed; pause on pending_customer; S1 not paused.
5. Escalation fires once per rule (idempotent).
6. Attachment not served by public disk.
7. Agent cannot call `PaymentService::confirm` or refund APIs.
8. Channel `outlet` hidden from guests.
9. CSAT only after resolved.
10. PHPUnit feature tests + policy tests; no live email required (`MAIL_MAILER=log`).

## 17. Dependencies and complexity

| ID | Depends on | Complexity |
| --- | --- | --- |
| SUP-01–10 | TEN-01, TEN-05, TEN-06 | L programme (~2–3 sprints) |
| Help centre | CMS/FAQ | M |
| Email ingress | External mail provider | External later |
| Phone ACD | External | Out of V2 core |

## 18. Non-goals

- Replacing Meta WhatsApp café chat as marketing.
- Using tickets as KOT or inventory refill (keep `InventoryRefillRequest`).
- Copying competitor support phone numbers, names, or email addresses into product copy.
