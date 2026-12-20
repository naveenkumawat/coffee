# Wave 3 validation report — Inventory & procurement

**Date:** 2026-12-19  
**Branch:** `feature/v2-wave3-inventory-procurement` (from `feature/v2-wave2-pos-money` @ `24b86d9`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave3_iso` migrate/rollback/reapply. Live `coffee` not migrated. No charges, merge, or deploy. Virtual café / audits not re-run.

## Feature completion

| ID | Result |
| --- | --- |
| INV-03 suppliers + catalog items | Done |
| INV-04 PR → approve → PO → GRN (partial, idempotent) | Done |
| INV-05 lots, FEFO consume, expiry write-off | Done |
| INV-06 commissary flag + inter-outlet transfer | Done |
| INV-07 production batches, yield, actual vs theoretical | Done |
| INV-08 purchase invoices, vendor payables, returns/credit notes | Done |
| INV-09 stocktake + wastage/correction via ledger | Done |
| INV-01 outlet balances on same ledger | Done |
| INV-02 refill preserved; dedicated expiry *alert* type | Partial |
| INV-10 smart purchase marketplace | Out of wave (External) |
| UOM conversions table | Done (`ingredient_uom_conversions`; Phase-1 kg/g L/ml still via `IngredientUnit`) |
| Reorder + valuation reporting | Done (`InventoryReportingService`) |
| RBAC `procurement.*` / `inventory.*` | Done (owner/manager; cashier 403) |
| Audit + requisition notification | Done (`AuditEvent` + operational notification, no broadcast) |
| Refund vs stock | Done: F-011 compensating payment; **no** `SaleReversal` on refund |

## Tests

| Suite | Result |
| --- | --- |
| `Wave3InventoryProcurementTest` | **10 passed** |
| Full PHPUnit | **965 passed, 1 skipped** (955 Wave 2 + 10 Wave 3) |
| Isolated MySQL | `migrate:fresh` → rollback `--step=1` (Wave 3 only) → migrate on `coffee_wave3_iso` **PASS** |

Coverage: two tenants; second outlet transfer; cashier cannot requisition; waiter 403; GRN idempotency; over-receipt rejected; vendor return; expiry + stocktake; POS refund does not restore milk; tenant-1 `TenantCache` key unchanged; Wave 3 rollback; Wave 1 `--step=3`; Wave 2 `--step=2`.

## Stock / financial reconciliation

- Partial GRN 4 + 6 = PO 10; duplicate `grn-1` ignored; tenant `current_stock` 10.000 g.
- Invoice on first GRN: 4 × 2.0000 = **8.00** open payable.
- Vendor return posts `purchase_return` and credit note; sale ledger untouched.
- Transfer 2 g outlet 1 → mall: tenant stock constant; outlet balances 4.000 / 2.000.
- Production: `ProductionInput` decreases ingredients; `ProductionOutput` increases prep; theoretical cost from `RecipeCostingService`.
- Refund test: payment `kind=refund` only; milk stock unchanged.

## Defects closed this wave

- Child PO/GRN/transfer lines must set `$tenantScoped = false` (no `tenant_id` column).
- `inventory_outlet_balances.tenant_id` must be set from ingredient (demo seed has no tenant context).
- Wave 2 rollback test `--step` increased to 2 after stacking Wave 3.

## Blockers / non-goals

- F-007–F-010, live PSP, aggregators, INV-10 marketplace prices, IRP, Tally.
- Dedicated expiry *alert* type (write-off exists).
- Full GL / vendor payment settlement (FIN-05).
- Do not merge this branch, PR #2, or deploy.
- Do not use live `coffee`.

## Changed modules

`InventoryService` (idempotency, unit cost, outlet balances, relocate types); `InventoryTransactionType`; `LotService`; `ProcurementService`; `StockTransferService`; `ProductionService`; `StocktakeService`; `InventoryReportingService`; `OrderInventoryConsumptionService` (optional FEFO); `PermissionCatalog`; `ProcurementController` + Blade; migration `2026_12_19_200000_create_v2_wave3_inventory_procurement_tables.php`.
