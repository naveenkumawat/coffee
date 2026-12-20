# Wave 0 validation report

**Date:** 2026-12-19  
**Mode:** feasibility only. No app implementation merged. Live MySQL `coffee` not used by spikes.

## 1. Git / PR (executed)

| Item | Evidence |
| --- | --- |
| HEAD | `2e5b2d14021e0121b5453267f7cce169443b71a2` |
| Branch | `validate/virtual-cafe` tracking `origin/validate/virtual-cafe` |
| Dirty | Untracked V2 planning docs + `spikes/wave0/` + this report (no production PHP dirty) |
| PR #2 | OPEN, MERGEABLE, head `validate/virtual-cafe`, base `main`, title “Virtual café isolated operational acceptance”, https://github.com/naveenkumawat/coffee/pull/2 (`gh pr view 2`) |
| Do not | merge or deploy |

## 2. Phase-1 regression (executed this session)

| Command | Result |
| --- | --- |
| `php artisan test --compact` | **931 passed, 1 skipped**, 6606 assertions, 36004 ms. Suite size 932. |
| Skip | `VirtualCafeSimulationTest` unless `VIRTUAL_CAFE_RUN=1` (by design) |
| `php artisan test --compact tests/Feature/OperatorChefAuthorizationTest.php tests/Feature/VirtualCafeCommandGuardTest.php tests/Feature/OrderInventoryConsumptionTest.php tests/Feature/OrderAbuseProtectionTest.php` | **43 passed**, 205 assertions, 2072 ms |

**Not re-executed this Wave 0 session:** full `coffee:virtual-cafe simulate`, PWA `test:ux`, launch-readiness, live HTTP. Prior docs (`PRODUCTION_READINESS_REPORT.md`, `VIRTUAL_CAFE_VALIDATION_REPORT.md`) remain historical; this session does **not** claim those as PASS.

**Repo facts (read, not tests):** no `tenant_id`/`outlet_id` in `database/migrations`. Guards: `web`, `admin` only (`config/auth.php`). Broadcast `role.*` not tenant-namespaced (`routes/channels.php`). Cache key `public.cache.version` global (`PublicCacheVersionService`). `payment_attempts` has no refund kind. Cashier `canAccessAdmin=false`.

## 3. Spikes (isolated sqlite memory)

Command: `php spikes/wave0/feasibility.php` — exit 0. `touched_mysql_coffee: false`.

| ID | Result | Meaning |
| --- | --- | --- |
| SPK-TEN-ISOLATION | PASS | Predicate `tenant_id` blocks order leak |
| SPK-MIGRATE-ROLLBACK | PASS | Additive column add/drop |
| SPK-PLATFORM-GUARD | PASS | `platform_users` ≠ `users` |
| SPK-RBAC | PASS | Cashier refund denied by policy model |
| SPK-CACHE-PREFIX | PASS | `t:{id}:` key split |
| SPK-QUEUE-CONTEXT | PASS | Job tenant does not see other payload |
| SPK-BROADCAST | PASS | Channel auth tenant match |
| SPK-SUPPORT-ENGINE | PASS | Cross-tenant ticket 0; private notes filtered; merchant channel |
| SPK-SPLIT-REFUND | PASS | Split capture = due; refund < captured; idempotency unique |
| SPK-INVENTORY | PASS | Consume 1000→972 tenant 1; tenant 2 stock 1000; cross-tenant UPDATE 0 rows |
| SPK-P1-BACKFILL | PASS | No null tenant_id after backfill |

**Limits:** Spike is **not** Eloquent global scopes, not Laravel guards, not Reverb, not `OrderService`. Feasible, not implemented.

## 4. Decision freeze

Approved in principle: D1, D3, D4, D8, D10.  
Owner review remaining: D2, D5, D6, D7, D9, D11, D12.  
See `ARCHITECTURE_DECISIONS_V2.md`.

## 5. Wave 1–2 completion gates (measurable)

Wave 1 done iff:

1. PHPUnit includes TenantIsolation + Support policy tests; **no** skipped IDOR cases marked pass.  
2. Full `php artisan test --compact` green except documented VirtualCafé skip without env.  
3. Customer API cannot GET other tenant ticket (executed 403/404).  
4. Platform guard cannot hit payment confirm routes (executed 403).  
5. Phase-1 cashier still cannot staff-panel login.  
6. No writes to live `coffee` from platform/support tests (sqlite/isolated).

Wave 2 done iff:

7. Split tender: sum(captures) < due ⇒ not paid; = due ⇒ paid (executed).  
8. Refund ≤ captured; duplicate idempotency rejected; inventory restore policy tested.  
9. Two concurrent settles: one wins (lock test).  
10. Cashier cannot refund; manager can (executed).  
11. Entitlements hide a flagged module (403) without PSP charge.  
12. Gateways remain env-off; no live capture.

## 6. Blockers

- Owner review D2/D5–D7/D9/D11/D12 (does not block Wave 1 tickets if D2 = manual entitlements).  
- F-007–F-010 café launch (independent).  
- F-011 refunds = Wave 2 work, not Wave 0.  
- PR #2 unmerged by policy.  
- Spike ≠ production isolation.

## 7. Verdict

Wave 0 **READY FOR ARCHITECTURE APPROVAL**. Implementation of Wave 1 must not start in `app/` until owner accepts remaining decisions or explicitly waives them for Wave 1-only (D2 manual, D6/D8/D9/D12 out of scope already).
