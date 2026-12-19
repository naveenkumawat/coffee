# Development roadmap V2

**Mode:** Wave 2 implemented on `feature/v2-wave2-pos-money`. Preserve Phase-1. No merge or deploy.

**Inputs:** `AGENT_HANDOVER.md`, `COMPETITIVE_FEATURE_MATRIX.md` (88 capabilities), `SUPPORT_SYSTEM_REQUIREMENTS.md`, `PLATFORM_ARCHITECTURE_V2.md`.

**Owner blockers unchanged:** F-007 QR, F-008 catalog, F-009 GSTIN, F-010 launch menu, production hygiene. Public launch of café Phase-1 is independent of V2 tenancy work.

---

## Feature statistics

| Status | Count | Share |
| --- | --- | --- |
| Existing (preserve) | 10 | 11% |
| Partial (extend) | 29 | 33% |
| Missing (build) | 41 | 47% |
| External dependency | 8 | 9% |
| **Total** | **88** | 100% |

| Wave | Theme | IDs (primary) | Complexity |
| --- | --- | --- | --- |
| 0 | Decisions + isolation spike | ARCH-D1–D12, TEN-05 spike | M |
| 1 | Support + platform identity | SUP-01–10, TEN-06, TEN-01 | L |
| 2 | Outlets, plans, cashier money | TEN-02/04/07/08, POS-01–03/05–08/10–11, PAY-01/02/07, FIN-09, AI-03 | XL |
| 3 | Floor devices | KDS-02, CAP-03, TOK-04, KSK-05, FLR-09, POS-04/09, OFF-03 | L |
| 4 | Supply chain | INV-03–09, MENU-02–05, INV-06/07 | XL |
| 5 | Growth integrations | PAY-03–06, CRM-01/04–06, RSV-07, FIN-05/06 | XL + External |
| 6 | Scale ops | FIN-03/04/07/08, OFF-01/02/04, TEN-03/09, DDS-06, WCD-08 | XL |
| 7 | Intelligence | AI-01/02/05, INV-10, CRM-07 surface | L |

Existing preserve-in-place: KOT-01, MENU-01, MENU-06, INV-01, PAY-01, CRM-02, CRM-03, CRM-07, FIN-01, FIN-02 (+ OFF-05 shell).

---

## Wave 0 — Finalize architecture (no product UI)

**Exit:** Written decisions ARCH-D1, D3, D4, D8, D10 signed by owner.

- Isolation spike on a **branch**: `tenant_id` on `orders` + global scope + 3 IDOR tests.
- Do not merge until Wave 1.
- Inventory: list gateway/aggregator/accounting vendors (no code).

**Blocker if unsigned:** all later waves.

---

## Wave 1 — P0 Support and tenancy kernel — **complete**

See `WAVE_1_VALIDATION_REPORT.md`. PHPUnit **944 passed, 1 skipped**.

| ID | Priority | Status | Complexity |
| --- | --- | --- | --- |
| TEN-01 Tenant | P0 | Done | L |
| TEN-05 Isolation | P0 | Done (kernel; keep IDOR as tables grow) | XL |
| TEN-06 Platform operator | P0 | Done | M |
| SUP-01–10 Support | P0 | Done | L |

**Delivered:** `platform_users`, tenant 1 Sip The Soul backfill, support module, agent portal, SLA, KB, IDOR suite, rollback.

**Out of wave:** refunds (Wave 2), live email ingress, `permissions` catalog (POS-11).

---

## Wave 2 — P1 POS, payments, refunds, billing controls — **complete**

See `WAVE_2_VALIDATION_REPORT.md`. PHPUnit **955 passed, 1 skipped**.

| ID | Status | Complexity |
| --- | --- | --- |
| POS-01 Counter billing | Done | L |
| POS-02 Cashier + till | Done | M |
| POS-03 Split bill/tender | Done | L |
| POS-05 Refunds (closes F-011) | Done | L |
| POS-06 Voids/NC | Done | M |
| POS-07 Day-end | Done | M |
| POS-08 Till discounts | Done (promo_code) | S |
| POS-10 Multi-terminal settle | Partial (row locks) | L |
| POS-11 Permission matrix | Done | M |
| TEN-02 Outlets | Done | L |
| TEN-04 Entitlements | Done | M |
| TEN-07 Tax profiles | Blocked F-009 | M |
| TEN-08 Devices | Done | M |
| PAY-02 Gateway enable per tenant | Env-off | M |
| FIN-09 Audit log | Done | M |
| AI-03 Fraud extensions | Preserved | M |

**Depends:** Wave 1 tenant context; payment authority doc unchanged.

**Acceptance:** Cashier cannot refund; manager refund idempotent; split tender cannot over-mark paid; two terminals cannot double-close; F-011 tests exist; gateways still off until owner credentials.

**Risk:** OrderService change set — characterisation tests before behaviour change.

---

## Wave 3 — P2 KDS, captain, kiosk, tokens, reservations (software)

| ID | Status | Complexity |
| --- | --- | --- |
| KDS-02 Display | Partial | M |
| CAP-03 Captain = waiter PWA | Partial | M |
| TOK-04 Token board | Missing | M |
| KSK-05 Kiosk profile | Missing | L |
| FLR-09 Areas | Partial | M |
| POS-04 Table merge | Partial | M |
| POS-09 Print templates | Partial | M |
| OFF-03 Print agent | External | M |
| RSV-07 First-party diary | Missing | L (partners = Wave 5) |

**Depends:** TEN-08 devices; unpaid-never-kitchen for kiosk.

**Acceptance:** Phase-1 waiter auto-accept vs customer pending preserved; token display has no PII; kiosk pay-first.

---

## Wave 4 — P3 Procurement, inventory, production, menu channels

| ID | Status | Complexity |
| --- | --- | --- |
| INV-02 extend expiry alerts | Partial | M |
| INV-03 Supplier master | Partial | S |
| INV-04 PO/GRN | Missing | L |
| INV-05 Batches/FEFO | Missing | L |
| INV-06 Central kitchen | Missing | L |
| INV-07 Manufacturing | Missing | L |
| INV-08 AP bills | Missing | M |
| INV-09 Stock close | Missing | M |
| MENU-02 Combos | Missing | L |
| MENU-03 Channel price | Missing | M |
| MENU-04 Channel availability | Partial | M |
| MENU-05 HO push | Missing | L |

**Depends:** TEN-02/03; keep consume-on-accept.

**Acceptance:** Consume still on accept; PO inbound lots; combo splits KOT; HO push conflict visible.

---

## Wave 5 — P4 Integrations, delivery, CRM, marketing depth

| ID | Status | Note |
| --- | --- | --- |
| PAY-03 Aggregators | External | Contract gate ARCH-D6 |
| PAY-04 Riders | External | |
| PAY-05 Reconciliation | Partial | |
| PAY-06 Dynamic UPI QR | External | |
| CRM-01 Profile merge | Partial | |
| CRM-04 Feedback QR | Partial | |
| CRM-05 Wallet | Missing | New ledger, not loyalty mutation |
| CRM-06 WhatsApp e-bill | Partial/External | |
| RSV-07 partner ingest | External | |
| FIN-05 Tally/Zoho | External | |
| FIN-06 E-invoice | External | |

**Do not** build fake Zomato/Swiggy. Adapters behind contracts.

Loyalty/referrals/campaigns: scope to tenant only this wave if not done in Wave 1 (CRM-02/03 preserve).

---

## Wave 6 — P5 Reporting, workforce, offline node

| ID | Status |
| --- | --- |
| FIN-03 Report catalogue growth | Partial |
| FIN-04 Dynamic reports | Missing |
| FIN-07 Workforce | Missing |
| FIN-08 Tasks (not tickets) | Missing |
| TEN-03 HO console | Missing |
| TEN-09 Onboarding | Missing |
| DDS-06 Boards | Partial |
| WCD-08 Hardware webhook | Partial/External |
| OFF-01/02 Offline POS node | Missing XL |
| OFF-04 Other hardware | External |
| OFF-05 PWA shell | Partial preserve |

Offline only after Wave 2 money path is stable.

---

## Wave 7 — P6 AI and competitive extras

AI-01 assistant (read-only), AI-02 forecast, AI-05 upsell surfaces, INV-10 purchase network (External — skip until suppliers exist).

Reuse recommendation/personalisation; no second ML platform required for V1 assistant.

---

## Prioritized implementation scope (commit now)

**In scope for first build programme (Waves 0–2):**

1. Architecture decisions D1, D3, D4, D10.
2. Tenant kernel + Sip The Soul as tenant 1.
3. Full support system (three channels, SLA, agent portal).
4. Cashier POS, till, split tender, refunds, voids, day-end, audit.
5. Outlet + device registry + entitlements.
6. Isolation/IDOR tests; Phase-1 suite remains green.

**Explicitly deferred:** aggregators, offline 5-day node, Tally/SAP, e-invoice IRP, Purchase Manager marketplace, kiosk hardware fleet, copying competitor SLA contacts.

**Preserve:** payment authority, consume-on-accept, dining auto-accept rules, loyalty ledger, virtual-café DB prefix, Blade customer freeze, no invented QR/GSTIN/prices.

---

## Suggested delivery slices (inside Waves 1–2)

| Slice | Outcome |
| --- | --- |
| 1.1 | `tenants`/`outlets` + backfill + scopes on orders/users |
| 1.2 | Platform guard + agent users |
| 1.3 | Tickets + messages + attachments + policies |
| 1.4 | SLA clocks + escalation + notifications |
| 1.5 | PWA + staff + agent UIs |
| 2.1 | Cashier route + till session |
| 2.2 | Split tender |
| 2.3 | Refund ledger + F-011 tests |
| 2.4 | Void/NC + discount caps |
| 2.5 | Day-end + audit events |
| 2.6 | Entitlements flags |

Each slice: `php artisan make:test --phpunit`, `php artisan test --compact` on touched tests, `vendor/bin/pint --dirty --format agent`.

---

## Dependency risks (blockers)

| Risk | Wave | Severity |
| --- | --- | --- |
| ARCH-D1 unsigned | 0 | Blocks all |
| Missed `tenant_id` on a table | 1+ | Data leak |
| CORS still single PWA origin | 2+ second café | Auth break |
| Gateway KYC | 2 PAY-02 | External |
| Aggregator legal | 5 | External |
| Print/hardware vendors | 3/6 | External |
| Offline vs inventory authority | 6 | Stock corruption |
| Support agent payment access | 1 | Fraud |
| Rewriting frozen loyalty/order | any | Phase-1 regression |
| Live `coffee` used for spikes | any | Policy violation |
| Launch F-007–F-010 | café go-live | Independent of V2 |

---

## Traceability

| Deliverable | Path |
| --- | --- |
| Feature matrix | `COMPETITIVE_FEATURE_MATRIX.md` |
| Support FRS/TRS | `SUPPORT_SYSTEM_REQUIREMENTS.md` |
| Architecture | `PLATFORM_ARCHITECTURE_V2.md` |
| This roadmap | `DEVELOPMENT_ROADMAP_V2.md` |
| Phase-1 handover | `AGENT_HANDOVER.md` |
