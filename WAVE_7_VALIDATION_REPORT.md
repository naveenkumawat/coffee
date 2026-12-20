# Wave 7 validation report — Enterprise & SaaS management

**Date:** 2026-12-20  
**Branch:** `feature/v2-wave7-enterprise-saas` (from `feature/v2-wave6-integrations-finance` @ `e7a7c55`)  
**Isolated DBs:** PHPUnit sqlite `:memory:`; MySQL `coffee_wave7_iso` migrate/rollback/reapply. Live `coffee` not migrated. No live charges, merge, or deploy.

## Feature completion

| ID | Result |
| --- | --- |
| TEN-03 Head office console | Done (KPIs, catalog push reuse, owner Blade) |
| TEN-09 Onboarding / export-restore | Done (JSON snapshot; isolated DBs) |
| Multi-brand / franchise | Done (`brands` + outlet assign) |
| Config inheritance | Done (tenant default, outlet override) |
| TEN-04 trials / renewal | Done (simulated billing events, no PSP) |
| FIN-04 saved reports | Done (allow-listed metrics only) |
| Consolidated outlet comparison | Done (`HeadOfficeService`) |
| Platform tenant access | Done (audit grant/revoke; no payment perms) |
| Platform health | Done (`PlatformHealthService`) |
| FIN-07/08, OFF-01/02 | Deferred |
| TEN-07 GSTIN per outlet | Blocked F-009 |

## Tests

| Suite | Result |
| --- | --- |
| `Wave7EnterpriseSaasTest` | **3 passed** |
| Full PHPUnit | **989 passed, 1 skipped** (986 Wave 6 + 3 Wave 7) |
| Isolated MySQL | `coffee_wave7_iso` fresh → rollback `--step=1` → migrate **PASS** |

Coverage: HO KPIs two outlets; inheritance; franchise; trial→renew idempotent billing; saved-report metric deny; HO 403 waiter; export/restore; platform access audit; health; suspend; platform tenant show; rollback.

## Defects

- Tenant default config must `forceFill(['outlet_id' => null])` because `TenantContext::useDefault()` would otherwise stamp outlet 1.

## Blockers

F-007–F-010, live PSP, offline node, 80+ report catalogue, workforce/tasks. No merge/deploy.

## Registry

Existing **36** · Partial **19** · Missing **25** · External **8** (88).
