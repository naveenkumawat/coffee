# Wave 1 validation report — tenancy kernel

**Date:** 2026-12-19  
**Branch:** `feature/v2-wave1-tenancy`  
**HEAD at start:** `2e5b2d14021e0121b5453267f7cce169443b71a2`  
**DB:** PHPUnit sqlite `:memory:` only. No live `coffee`. No charges, merge, or deploy.

## Scope completed

| Item | Result |
| --- | --- |
| Tenant/outlet kernel + `TenantContext` | Done. Default tenant 1 = Sip The Soul / outlet Main. |
| Phase-1 backfill | `tenant_id` default 1 on operational tables; unique keys scoped `(tenant_id, …)` where needed. |
| RBAC | Existing `UserRole` + 33 policies; `outlet_memberships`; owner `Gate::before` tenant-bound. Permission catalog deferred to Wave 2 POS-11. |
| Platform guard | `platform_users` + `platform` session guard; café `admin` rejects non-`User`. |
| Onboarding | Platform create tenant + owner; café owner/manager tenant/outlet settings. |
| Isolation | Eloquent `TenantScope`; cache prefix for tenant ≠ 1; queue payload restore; storage `tenants/{id}/`; dual broadcast keys on tenant 1; reports/notifications inherit scoped models. |
| Support | Tickets, SLA escalate, KB, customer/staff/platform surfaces. |
| Rollback | `migrate:rollback --step=1` then `migrate` in Wave 1 test. |

## Architecture freeze (engineering, Wave 1–2)

| ID | Freeze |
| --- | --- |
| D2 | Manual entitlements later (TEN-04 Wave 2). No PSP billing. |
| D5 | Outlet `timezone`; tenant currency INR. |
| D6 | No aggregators. |
| D7 | No coded 99.5% SLO. |
| D9 | No print agent. |
| D11 | Tenant 1 Sip The Soul; `/platform` chrome separate. |
| D12 | No IRP; GSTIN remains F-009. |

## Tests

| Suite | Result |
| --- | --- |
| `tests/Feature/Wave1TenancyIsolationTest.php` | **13 passed** |
| Full PHPUnit | **944 passed, 1 skipped** (`VirtualCafeSimulationTest` without `VIRTUAL_CAFE_RUN`) |
| Baseline | 931 passed + 1 skip; **+13** Wave 1 |

Coverage: two tenants, multiple outlets, catalog/cache isolation, support IDOR, private notes, platform vs café guards, owner cannot view foreign order, waiter forbidden on tenant admin, SLA escalate, migration rollback.

Virtual café not re-run (migrations additive; no simulate).

## Defects (closed in-branch)

- Catalog route name in test: `api.v1.catalog.products.index`.
- SQLite `down()` must drop tenant unique indexes before columns.
- PHPUnit `actingAs` on `platform` does not clear `admin` and vice versa — test forgets the other guard.
- `EnsureUserHasRole` requires `App\Models\User` so a leaked `PlatformUser` cannot use café panels.

## Open defects

None blocking Wave 1.

## Blockers / non-goals

- Fine-grained `permissions` / `role_permission` tables: Wave 2 POS-11.
- Entitlements / cashier / refunds / live PSP: Wave 2.
- Global unique `users.email` (login ambiguity).
- Owner F-007–F-010 unchanged.
- Do not merge PR #2 or this branch; do not deploy.

## Changed modules (app)

`app/Support/Tenant/*`, `app/Models/{Tenant,Outlet,OutletMembership,PlatformUser,Support*}`, `BelongsToTenant` + `TenantScope`, `User`/`AbstractModel`, `TenantService`, `SupportTicketService`, `ResolveTenantContext`, `EnsurePlatformAgent`, `EnsureUserHasRole`, platform/admin/operator/API support + tenant controllers, `AuthServiceProvider` Gate, `AppServiceProvider` queue, catalog cache services, dining/inventory broadcast events, `routes/{platform,administrator,operator,api,channels,web}`, `config/{auth,coffee}`, Blade platform/support/tenant, migration `2026_12_19_160000_create_v2_tenancy_and_support_tables.php`.
