# Wave 4 validation report — Floor & device applications

**Date:** 2026-12-19  
**Branch:** `feature/v2-wave4-floor-devices` (from `feature/v2-wave3-inventory-procurement` @ `35bb8e8`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave4_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live payments, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| KDS-02 BAR/KITCHEN routing, timers, bump/recall, delay alerts | Done (extends `OrderPreparationService`) |
| CAP-03 Captain PWA tables/rounds/modifiers/service + transfer/merge/split | Done (waiter API + PWA client) |
| TOK-04 Public token board | Done (order number suffix + status only) |
| KSK-05 Kiosk catalog + pay-first checkout | Done (device-scoped; unpaid = 0 tickets) |
| FLR-09 Floor occupancy + dining areas | Done |
| RSV-07 Reservations + waitlist | Done (overlap blocked; aggregator ingest later) |
| POS-04 Transfer/merge/split | Done |
| POS-09 / OFF-03 print jobs | Simulated adapter, retry, audited reprint — **no hardware PASS** |
| TEN-08 Device kind/station/heartbeat/revocation | Done |
| Reverb private `tenant.{id}.kds.{station}` + REST `/kds/{station}/queue.json` | Done |
| INV-02 `InventoryLotExpired` notifications | Done |
| DDS-06 / WCD hardware / offline engine | Deferred |

## Tests

| Suite | Result |
| --- | --- |
| `Wave4FloorDevicesTest` | **6 passed** |
| Full PHPUnit | **971 passed, 1 skipped** (965 Wave 3 + 6 Wave 4) |
| Isolated MySQL | `coffee_wave4_iso` fresh → rollback `--step=1` → migrate **PASS** |

Coverage: two tenants; barista vs customer KDS channels; revoked kiosk token; GRN-like print idempotency; reservation conflict; captain merge/split; kiosk pay-then-KOT. Dusk is not installed; HTTP + Blade surfaces used. Virtual café not re-run.

## Defects closed this wave

- MySQL/SQLite `registered_devices` index drop vs FK — Wave 4 omits extra composite index.
- Broadcast auth leftover `web` guard user must be forgotten before barista `admin` channel tests.
- Wave rollback steps: W1 `--step=4`, W2 `3`, W3 `2`, W4 `1`.

## Blockers / non-goals

- F-007–F-010, live PSP, aggregators, ESC/POS hardware certification, offline node, DDS TV player, kiosk accessibility fleet.
- Do not merge this branch, PR #2, or deploy.
- Do not use live `coffee`.

## Changed modules

`OrderPreparationService` bump/recall/delay; `DiningSessionService` transfer/merge/split; `DeviceService`; `KioskService`; `TokenBoardService`; `ReservationService`; `PrintJobService` + `SimulatedPrintAdapter`; floor Blade (KDS/kiosk/token/plan); waiter API + PWA client; `LotService` expiry notifications; migration `2026_12_19_210000_create_v2_wave4_floor_device_tables.php`.
