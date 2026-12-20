# Wave 8 validation report — Offline POS & outlet edge node

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave8-offline-pos` (from `feature/v2-wave7-enterprise-saas` @ `106e944`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave8_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live charges, merge, or deploy.

**ARCH-D8:** Cloud-first. Edge `edge_*` store is the local node analog. Customer PWA remains shell-offline.

## Feature completion

| ID | Result |
| --- | --- |
| OFF-01 Offline billing | Done (cash-only, UUID, invoice seq, 120h cap, local KDS/tokens/print events) |
| OFF-02 Sync protocol | Done (outbox/inbox, seq, depends_on, retries, dedup, conflict receipts) |
| Cached catalog/tax/permissions | Done (`EdgeCatalogService`, device grants) |
| Consume-once stock | Done (`consume_key` unique; conflict vs cloud sale) |
| Device auth / revoke | Done (hash token; cloud revoke after reconnect) |
| OFF-03/04 live hardware | Deferred (simulated print adapter) |
| OFF-05 PWA | Preserved shell-only |

## Evidence classes

| Class | What ran | What did **not** run |
| --- | --- | --- |
| **Executed in PHPUnit** | Cash sales, two devices, UUID replay, 120h Carbon cap, crash `sync(limit:1)`, inbox cloud conflict, payment/order uniqueness, revoke, dashboard HTTP, migration rollback | — |
| **Simulation only** | Five-day disconnected window via `Carbon::setTestNow` (96h bill, 121h refuse) | No outlet left disconnected for five calendar days; **not** real-world certification |
| **Not executed** | Physical LAN of POS terminals, process crash of a separate SQLite node, live UPI/card, live printers | Do not treat as field trial |

## Sync / reconciliation (PHPUnit)

From `test_sync_reconcilies_crash_conflicts_and_revocation`:

- Interrupted sync left **1** pending outbox; second drain finished the remainder.
- **2** cloud orders with `client_event_id`; **2** `edge-pay-*` attempts; **2** unique `consume_key` allocations.
- Replay after resetting outbox: **duplicates > 0**, order count stayed **2** (no double money).
- Concurrent cloud_sale inbox marked stock **conflict** without deleting the cash receipt.

## Tests

| Suite | Result |
| --- | --- |
| `Wave8OfflinePosTest` | **3 passed** |
| Full PHPUnit | **992 passed, 1 skipped** (989 Wave 7 + 3 Wave 8) |
| Isolated MySQL | `coffee_wave8_iso` fresh → rollback `--step=1` → migrate **PASS** |

## Defects

- Receipt stats must map `conflict` → `conflicts` (PHP keyed array).
- SQLite cannot `drop column client_event_id` while `orders_client_event_id_unique` remains.

## Blockers

F-007–F-010, live PSP, Electron/SQLite node, ESC/POS, FIN-07/08, 80+ report catalogue. No merge/deploy.

## Registry

Existing **38** · Partial **19** · Missing **23** · External **8** (88).
