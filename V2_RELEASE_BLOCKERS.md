# V2 release blockers — 8 partial + 8 external

Functional freeze: `release/v2.0.0-rc1`. No new feature waves. These IDs are **not** internally completable without owner, legal, hardware, or contracted providers.

## Partial (8)

| ID | Release impact | Outstanding dependency | Resolution |
| --- | --- | --- | --- |
| TEN-07 GSTIN / legal entity | Cannot issue statutory tax identity per outlet | Owner F-009 GSTIN; do not invent | Owner supplies GSTIN; then per-outlet tax config |
| POS-10 Multi-terminal | Cloud POS works; not 5-day multi-device field cert | Physical terminals + soak test | Field certification on real devices |
| DDS-06 Menu board | Software `/display/menu` only | Certified DDS hardware | Vendor panel + ops install |
| WCD-08 Waiter call | `DiningServiceRequest` software path | WCD hardware/webhooks | Vendor integration |
| PAY-02 Online gateways | Stubs; cash/manual UPI only | PSP KYC + live keys | Enable gateway after KYC; no invented endpoints |
| FIN-03 Named catalogue | 10 first-party reports, not 80+/94+ | Product decision (do not copy competitor titles) | Optional extra titles, first-party only |
| OFF-03 Printers / drawer | Print-job analog; no live ESC/POS | Print agent + printers | Agent on LAN; not claimed |
| OFF-05 PWA offline | Shell-only service worker | Product: payments must never be cached | Keep shell cache; no offline pay |

## External (8)

| ID | Release impact | Outstanding dependency | Resolution |
| --- | --- | --- | --- |
| INV-10 Smart purchase | No marketplace prices | Supplier network contract | Do not invent prices |
| PAY-03 Aggregator centre | No Zomato/Swiggy | Aggregator contracts | Out of freeze |
| PAY-04 Delivery / riders | No rider dispatch | Logistics partner | Out of freeze |
| PAY-06 Dynamic bill QR | No Pay+ analog | Owner F-007 QR + PSP | Owner print + PSP QR |
| CRM-06 WhatsApp | No live WABA send | Meta WABA | Simulated CRM only |
| FIN-05 Accounting push | No live Tally/Zoho | Tenant books + connector | Simulated ledger only |
| FIN-06 GST e-invoice | No IRP | GSTIN + IRP credentials | After TEN-07 |
| OFF-04 Terminals / weighers | No card terminal/weigher | Hardware vendors | Do not fabricate |

## Pilot classification

**Mandatory live-customer / tax-collecting pilot blockers:** TEN-07; owner F-007–F-010 when those processes are used.

**Optional (disable or keep software analog):** POS-10, DDS-06, WCD-08, PAY-02, FIN-03, OFF-03, OFF-05.

**Post-pilot external:** INV-10, PAY-03, PAY-04, PAY-06, CRM-06, FIN-05, FIN-06, OFF-04.

## Production go-live also requires

Approved `main` merge (not done), staging clone backup/restore of populated legacy data, contracted PSP, and owner legal identity. **Do not merge or deploy from this UAT.**
