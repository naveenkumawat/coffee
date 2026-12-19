# FINAL RELEASE VALIDATION — Sip The Soul Phase-1 RC1

**Date:** 2026-12-19  
**Scope freeze:** single-café OMS Phase-1 (not a marketplace). No merge, push, or deploy. No real gateway charges. No fabricated QR, GSTIN, catalog, or credentials. Synthetic data only on isolated DBs. F-011 and F-018 remain deferred.

Legend: **PASS** / **FAIL** / **BLOCKED** / **N/A** — assigned only from executed evidence. Sequential retry is not concurrency. WebSocket handshake is not event delivery. Migration count is not business-data restoration.

---

## 1. Test environment and candidate

| Item | Value |
| --- | --- |
| Host | macOS, PHP 8.5.6, Apache `/coffee`, MySQL `coffee` |
| App | Laravel 13, `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://192.168.2.102/coffee` |
| Queue | `QUEUE_CONNECTION=database`; workers recycled this cycle (PID **40122**); `queue:failed` empty |
| Broadcast in `.env` | `BROADCAST_CONNECTION=log` (not rewritten). Reverb PID **95272** on `127.0.0.1:8080` started with process-env `BROADCAST_CONNECTION=reverb` + `REVERB_*` (keys not committed) |
| Mail | `MAIL_MAILER=log` |
| Payments | Cash + manual UPI enabled; gateways env-off; no live settlement on `coffee` |
| Customer PWA | `vite preview` `:4174` rebuilt this cycle; SW cache **`coffee-shell-ed98b4117bcd`** |
| Git | Branch **`release/v1.0.0-rc1`** from `c0c631eff57e2f90a7587cde25d0dd071cfd9dc6` |
| Isolated DBs | `coffee_rc1_iso` (backup/restore, then dropped); `coffee_rc1_parallel_*` (concurrency, dropped by test) |

---

## 2. Module / role / workflow coverage

| Area | How exercised | Result |
| --- | --- | --- |
| Catalog / homepage | Live `GET /coffee/` 200; `:4174` catalog 45 products after CORS fix | PASS |
| Customer auth (SPA) | `POST /api/v1/auth/login` 200 | PASS |
| Takeaway / delivery | Prior freeze live orders `CC-191226-9004` / `9005` | PASS |
| Dine-in waiter round | Live `CC-191226-9003`; PHPUnit two-round RC workflow | PASS |
| Table QR vs payment QR | `ReleaseCandidateDiningWorkflowTest`: table `QR1` with **empty** `payment.qr`; session by `cafe_table_id` | PASS (software). Printed physical QR **BLOCKED** (owner F-007) |
| Multiple dining rounds | Isolated PHPUnit: customer round + waiter round, two stations | PASS |
| Cash / manual UPI | PHPUnit cash receive + invoice PDF; `AdminDiningPaymentWorkflowTest` simulated `manual_upi` (no live sale on `coffee`) | PASS (synthetic) |
| Stations / serve / bill | Bar + kitchen tickets → served → request-bill → cash close | PASS |
| Cancellation / stock restore | `OrderInventoryConsumptionTest` cancel reversal; parallel workers do not oversell | PASS |
| Invoices | Paid dining PDF in RC test; unpaid invoice 403 prior | PASS |
| Administrator / operator / barista / chef / waiter | HTTP jars + waiter browser on `127.0.0.1` independent of PWA `localhost:4174` | PASS |
| Cashier | No panel (redirect) | PASS |
| Customer PWA `:4174` | Rebuild + CORS allow-list + SW + menu | PASS |

---

## 3. Software finding closures (F-001–F-018)

| ID | Status | Evidence |
| --- | --- | --- |
| F-001 | **PASS** (closed) | Waiter consume-once; parallel stock workers |
| F-002 | **PASS** (closed) | BAR tickets live + RC stations |
| F-003 | **PASS** (software channels) | PHPUnit private-channel deny/allow; **live event** `realtime.probe` on `private-user.10` (not handshake-only). Apache `/broadcasting/auth` is a no-op while `.env` is `log` — owner config, see §6 |
| F-004–F-006 | **PASS** (closed) | Unreopened |
| F-007 | **FAIL** (owner) | `coffee:launch-readiness` `[payment.qr]` |
| F-008 | **FAIL** (owner) | Butter Croissant image; Draft Rose Latte recipe+image |
| F-009 | **FAIL** (owner required) | `[tax.gstin]` |
| F-010 | **FAIL** (owner) | `launch_menu.unconfirmed` |
| F-011 | **N/A** (deferred) | |
| F-012 | **PASS** (software) / ops | Queue PID 40122 after recycle; scheduler PID 95364; Reverb 95272 |
| F-013–F-017 | **PASS** (closed) | Unreopened; Pint/PHPUnit |
| F-018 | **N/A** (deferred) | |

---

## 4. Automated regression (this cycle)

| Suite | Result | Evidence |
| --- | --- | --- |
| PHPUnit | **PASS** | **920** passed / 920, 6586 assertions, ~37s (was 914; +RC dining, parallel integrity, CORS/origins) |
| `ConcurrentOrderingIntegrityTest` | **PASS** | Two Symfony processes on isolated MySQL; checkout token + stock; not sequential retry |
| `ReleaseCandidateDiningWorkflowTest` | **PASS** | Table QR without payment QR; two rounds; cash; PDF |
| PWA `npm run test:ux` | **PASS** | 47 pass / 0 fail |
| Pint `--dirty --format agent` | **PASS** | |
| PWA `tsc --noEmit` | **PASS** | |
| Production PWA `dist` | **PASS** | Rebuild; `sw.js` cache `ed98b4117bcd` |
| `migrate --pretend` on `coffee` | **PASS** | Nothing to migrate |
| Isolated dump/restore | **PASS** | Seeded MySQL: users 32, orders 64, order_items 71, ingredients 27, inventory_transactions 46, cafe_tables 11, dining_sessions 5 — **counts matched after mysqldump 394115 bytes restore**. Not migration-count-only. DB dropped |
| `coffee:launch-readiness` | **FAIL** | NOT READY — owner blockers (not software defects) |

---

## 5. Browser and HTTP E2E

| ID | Test | Result | Evidence |
| --- | --- | --- | --- |
| B-01 | Blade homepage | **PASS** | Prior + LAN storefront |
| B-02 | PWA `:4173` | **PASS** | Prior |
| B-03 | PWA `:4174` shell | **PASS** | `/menu` |
| B-04 | PWA `:4174` API CORS | **PASS** | `Origin: http://localhost:4174` OPTIONS/GET `Access-Control-Allow-Origin: http://localhost:4174`. `evil.example` ACAO **None**. Never `*` |
| B-05 | SW | **PASS** | `http://localhost:4174/sw.js` activated |
| B-06 | Installability | **BLOCKED** | Manifest; not installed (`display-mode` false) |
| B-07 | SW cache | **PASS** | `coffee-shell-ed98b4117bcd` |
| B-08 | Offline / reconnect | **PASS** | Offline: SW shell still served. Online: catalog GET 200, n=45 |
| B-09–B-14 | Staff panels | **PASS** | Prior + waiter dashboard this cycle |
| B-15 | Independent contexts | **PASS** | Customer PWA `localhost:4174` and waiter `127.0.0.1/coffee/waiter/dashboard` (separate cookie hosts). Shared Chromium profile is not six roles |
| B-16–B-19 | Dining + checkout + idempotent retry | **PASS** | Prior live + PHPUnit |
| B-20 | Genuine parallel checkout | **PASS** | `ConcurrentOrderingIntegrityTest` two processes (corrected: not sequential retry) |
| B-21 | Layouts | **PASS** | Mobile 390×844 menu; tablet 768×1024 metrics; desktop 1052×1284 menu with 45 drinks |

---

## 6. Realtime, queue, scheduler

| ID | Test | Result | Evidence |
| --- | --- | --- | --- |
| R-01 | Reverb process | **PASS** | PID 95272 `127.0.0.1:8080` |
| R-03 | WS handshake | **PASS** | `pusher:connection_established` — **not** counted as delivery |
| R-03b | Private subscribe | **PASS** | `pusher_internal:subscription_succeeded` on `private-user.10` |
| R-03c | **Event delivery** | **PASS** | CLI `BROADCAST_CONNECTION=reverb` dispatched `RealtimeConnectionProbe`; WS received `realtime.probe` `{"probe_id":"rc1-probe","user_id":10}` |
| R-03d | Reconnect | **PASS** | Second WS: handshake + `subscription_succeeded` |
| R-03e | Channel authorization | **PASS** (kernel, Reverb driver) | Customer → `private-role.waiter` **AccessDenied**; customer own + waiter role return `auth`. PHPUnit same. Apache SPA POST `/broadcasting/auth` with `.env` **log** returns empty **200 HTML** (`LogBroadcaster::auth` no-op) — **not** treated as authorization. Echo through Apache needs `BROADCAST_CONNECTION=reverb` in the PHP process (owner/ops, not a product wildcard) |
| R-04 | REST fallback | **PASS** | Staff/PWA APIs work with `.env` `log` |
| R-05 | Cross-session | **PASS** | Independent PWA vs waiter browser; WS client vs CLI publisher |
| R-07 | Scheduler | **PASS** | `schedule:work` PID 95364; `schedule:list` includes escalate / expire / prune |
| R-08 | Queue after recycle | **PASS** | Killed stale 95316/95320/50466; **40122** on latest code; `queue:failed` empty; `queue:retry all` none |
| R-09 | Staff `email` → `mail` | **PASS** | Prior fix; worker recycled this cycle |

---

## 7. Security (authorized local)

Prior S-01–S-10 remain **PASS**. This cycle: preview origins explicit; unlisted origin has no ACAO; wildcards dropped in `SpaAllowedOrigins`. CSRF/RBAC not re-audited as a full sweep.

---

## 8. Performance

P-01 catalog p50 ~11ms (prior). P-02 load **N/A**.

---

## 9. Operational readiness

| Item | Result | Notes |
| --- | --- | --- |
| Queue / scheduler / Reverb processes | **PASS** locally | Must be supervised in production |
| `APP_DEBUG` / HTTP / demo users | **FAIL** public launch | Host config |
| Launch-readiness | **FAIL** | Owner F-007/008/009/010 |
| `.env` broadcast `log` | REST fallback by design | Live Apache Echo auth empty until Reverb is the PHP default |

---

## 10. Remaining defects vs owner/launch

**Software defects found this cycle:** none left open. CORS preview origins were a config gap and were fixed with explicit local/testing allow-list (never `*`). Queue email driver was already fixed; workers recycled.

**Not software defects:**

- F-007 / F-008 / F-009 / F-010 owner catalog/QR/GSTIN/menu sign-off
- `APP_DEBUG=true`, HTTP-only, demo `*@coffee.local`
- `.env` `BROADCAST_CONNECTION=log` and missing `REVERB_*` in `.env` (Reverb runs via process env). Apache `/broadcasting/auth` no-op until PHP uses the Reverb connection
- Physical printed table QR
- Add-to-home-screen install gesture
- F-011 / F-018 deferred

---

## 11. Owner-dependent public-launch checklist

- [ ] Upload Manual UPI QR; Website Settings `payment.qr`
- [ ] GSTIN if tax stays on; or disable tax
- [ ] Butter Croissant image; Draft Rose Latte recipe + image (or unpublish)
- [ ] Sign `docs/launch-menu.md`
- [ ] Replace demo accounts
- [ ] Production SMTP if email channel is on
- [ ] CORS/Sanctum for the real PWA origin (`CORS_ALLOWED_ORIGINS` / `SANCTUM_STATEFUL_DOMAINS`; preview vars ignored when `APP_ENV` is production)
- [ ] `APP_DEBUG=false`, HTTPS `APP_URL`, secure cookies
- [ ] Supervisor: `queue:work`, cron `schedule:run`, `reverb:start`
- [ ] Set `BROADCAST_CONNECTION=reverb` and `REVERB_*` in the PHP runtime that serves `/broadcasting/auth` if live Echo is required
- [ ] Recycle queue workers after each release

---

## 12. Deployment / rollback

Not executed. Do not deploy this RC. Rollback remains dump + artifact restore; no pending migrations on `coffee`.

---

## 13. Verdicts

### Software (Phase-1 café OMS)

**GO for release-candidate `release/v1.0.0-rc1`.**

Parallel checkout/stock, populated backup/restore, preview CORS, PWA rebuild/SW/offline reconnect, queue recycle, and Reverb **event delivery** (not handshake-only) executed. F-001–F-006 and F-013–F-017 closed. F-011/F-018 deferred.

### Public launch

**NO GO.**

Blocked only by owner/data/host items (F-007–F-010, debug/HTTP/demo users, process supervision, Reverb PHP env if live signals required). Those are not classified as software defects.

---

## 14. Statistics rollup

| Bucket | PASS | FAIL | BLOCKED | N/A |
| --- | --- | --- | --- | --- |
| Finding closures F-001–F-018 | 12 | 4 (owner) | 0 | 2 (deferred) |
| Automated suites §4 | 9 | 1 (launch-readiness owner) | 0 | 0 |
| Browser/HTTP B-01–B-21 | 19 | 0 | 2 (install, printed QR) | 0 |
| Realtime/queue | 11 | 0 | 0 | 0 |
| **PHPUnit** | **920** | **0** | — | — |
| **PWA UX** | **47** | **0** | — | — |

PHPUnit + PWA UX: **967 passed / 0 failed**.
