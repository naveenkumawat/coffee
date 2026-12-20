# V2 release manifest — frozen RC

**SHA:** `102aeca` plus this commit (targeted regression tests + this manifest).  
**Branch:** `release/v2.0.0-rc1`  
**Freeze:** no new feature waves. No `main` merge. No production deploy. Live `coffee` unused.

## Verdict

**CONDITIONAL PILOT GO** for an isolated, cash + manual-UPI software pilot.  
**NO-GO** for production cutover, statutory GST invoicing, live PSP, or merge to `main`.

## Test evidence (this SHA, clean PHPUnit env)

| Suite | Result |
| --- | --- |
| Full PHPUnit | **1008 passed, 1 expected skip** (46.1s, 7006 assertions) |
| `RcReleaseRegressionTest` | **3 passed** (second-tenant login, POS sibling qty 0, menu-board cache rebuild) |
| `DemoUatSeederTest` | **2 passed** (included in 1008) |
| Playwright UAT (prior, accepted) | **11 passed** vs `http://127.0.0.1:9877` / `coffee_v2_uat_iso` |

Polluted-shell PHPUnit (exported `.env`) is **not** evidence; phpunit.xml must win over process env.

## Defects since prior 1003-pass regression

| Defect | Status | Test |
| --- | --- | --- |
| Second-tenant login blocked by tenant scope | Fixed | `test_second_tenant_owner_can_sign_in_while_context_is_default_tenant` |
| POS ticket fail when sibling qty=0 | Fixed | `test_pos_ticket_store_ignores_sibling_zero_quantity_and_rejects_all_zero` |
| Menu board 500 on non-Collection cache | Fixed | `test_menu_board_catalog_rebuilds_when_cache_is_not_a_collection` |

## Demo isolation / production-safe defaults

| Control | Evidence |
| --- | --- |
| Live DB refused | `v2:demo-uat` fails when `DB_DATABASE=coffee` |
| Reset allow-list | `--reset` only `coffee_v2_uat_iso` / `v2_uat` / `:memory:` |
| Demo seed gated | `DemoUatSeeder` / `DemoSeeder` `local`+`testing` only |
| Gateways off | `COFFEE_PAYMENT_*_ENABLED` default **false** except cash + manual UPI |
| Mail | UAT `MAIL_MAILER=log` |
| Isolated UAT | MySQL `coffee_v2_uat_iso`, `CACHE_PREFIX=v2uat`, queue/session on that schema, `APP_URL=http://127.0.0.1:9877` |

## 8 partial + 8 external (pilot classification)

See `V2_RELEASE_BLOCKERS.md` for dependencies. Summary:

**Mandatory before a live-customer / tax-collecting café pilot**

- TEN-07 GSTIN (statutory identity)  
- Owner F-007–F-010 (QR / frozen catalogue) if those floor processes are in use  

**Optional — disable or run as software analog**

- POS-10 (single-terminal POS is enough)  
- DDS-06 / WCD-08 (use `/display/menu` and dining service requests)  
- FIN-03 extra 80+ titles (10 named reports remain)  
- OFF-03 printers (KDS screens)  
- OFF-05 offline pay (already shell-only; keep payments uncached)  
- PAY-02 live gateway (cash + manual UPI for this pilot)

**Post-pilot external**

- INV-10, PAY-03, PAY-04, PAY-06, CRM-06, FIN-05, FIN-06, OFF-04  

## Pilot go/no-go checklist

| Item | Gate |
| --- | --- |
| PHPUnit 1008 + 1 skip on this SHA | GO |
| Targeted three-defect tests | GO |
| Playwright UAT 11 | GO (accepted) |
| Isolated demo, not live `coffee` | GO |
| Cash + manual UPI only; gateways off | GO |
| GSTIN / printed QR / live PSP | NO-GO until owner/external |
| Merge `main` / production deploy | NO-GO until explicit approval |

**Pilot GO** = Harbour/Garden UAT or a cloned isolated schema, cash/manual UPI, software KDS/kiosk.  
**Production GO** = not this SHA.
