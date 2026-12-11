# Security Audit — Phase 12 §4

Scope: authentication, authorization/RBAC, CSRF, XSS, SQL injection, mass assignment, uploads, rate limiting, payment callbacks, data exposure, sessions, headers, dependencies, environment. Method: code review plus grep sweeps (`{!!`, `innerHTML`, `.html(`, `DB::raw`/`*Raw`, `$request->all()`, upload handling, route middleware) and `composer`/`npm` advisory checks. Financial and inventory service logic was not modified. Regression tests: `tests/Feature/Security/SecurityRegressionTest.php`.

## Findings

| # | Severity | Finding | Location | Status |
|---|----------|---------|----------|--------|
| 1 | **High** | Order tracking returned an order (recipient name, phone, address, payments) from the order code alone; phone was optional and codes are sequential (`ON-YYMMDD-NNNN`), so orders were enumerable. No rate limit. | `OrderTrackingController::track`, `storefront/orders/track.blade.php` | **Fixed** — code **and** phone required (digits normalised, `+84`/`84` folded to `0`, matched against customer or delivery phone), generic "not found" for every miss, route `throttle:20,1` plus an IP lock-out after 8 wrong guesses per 5 min. |
| 2 | **Medium** | Laravel framework 12.75.0 had 6 published advisories (open-redirect bypass in `enforceSameOrigin`, `X-Forwarded-Prefix` URL injection into password-reset mail, operator injection in `whereRelation`, etc.). | `composer.lock` | **Fixed** — `laravel/framework` 12.75.0 → 12.77.0 (patch-level, same constraint). |
| 3 | **Medium** | Stored XSS: POS inserted catalogue text (product/variant/unit name, SKU) into the DOM via `innerHTML` templates unescaped; any admin who can edit products could run script in a cashier's session. | `resources/views/pos/index.blade.php` (renderCart, renderProducts) | **Fixed** — `esc()` helper on every interpolated catalogue field. |
| 4 | **Medium** | No security headers (clickjacking, MIME sniffing, referrer leakage, HSTS). | — | **Fixed** — `App\Shared\Http\Middleware\SecurityHeaders` (web group): `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, HSTS only on HTTPS in production, `Cache-Control: no-store, private` on admin/POS/account/tracking pages. |
| 5 | **Medium** | Missing route-level rate limits: login POST (only a per-identifier+IP limiter, so one IP could try unlimited different identifiers), register, reset-password POST, checkout, POS product/customer search, report exports. | `Auth/Routes/*`, `Sales/Routes/storefront.php`, `POS/Routes/pos.php`, `Report/Routes/admin.php` | **Fixed** — login `20/min`, register `10/min`, reset-password `10/min`, checkout `15/min`, POS products `120/min`, POS customers `60/min`, export `10/min` (forgot-password and webhooks were already throttled). |
| 6 | **Low** | Account enumeration: forgot-password answered differently for unknown vs known emails; login disclosed "account locked/disabled" to anyone who typed the identifier, before checking the password. | `Forgot/ResetPasswordController` (admin + storefront), `CustomerAuthService`, `AdminAuthService` | **Fixed** — identical forgot-password response; lock message only shown when the password is correct. Registration still reports duplicate phone/email (unavoidable for sign-up UX) — accepted, protected by `throttle:10,1`. |
| 7 | **Low** | Session cookie `Secure` flag not on by default in production. | `config/session.php` | **Fixed** — defaults to `true` when `APP_ENV=production`; `.env.example` documents `APP_ENV=production`/`APP_DEBUG=false`. `HttpOnly` and `SameSite=Lax` already set. |
| 8 | Info | Dependency check. `composer audit` is unavailable (Composer 2.3.10), so the Packagist advisory API was queried for all 77 locked packages: after finding 2, one advisory remains — `guzzlehttp/guzzle` 7.17.2 (response header parsing, fixed in 7.17.4); `composer update guzzlehttp/guzzle` did not move it (resolver/lock constraint). `npm audit --omit=dev`: 0 vulnerabilities. | `composer.lock` | **Needs operator action** — run `composer update guzzlehttp/guzzle` on a machine with a newer Composer / confirm 7.17.4 is installable. Low practical impact (outbound gateway calls only). |
| 9 | Info | CSP not sent. Blade views use inline scripts/styles; a policy would need per-request nonces. | — | **Accepted risk**, documented. All dynamic output is escaped (`{!!` appears once, `nl2br(e())`), which is the primary XSS defence. |
| 10 | Info | MoMo signature field order / result codes and Zalo ZNS specs are unverified against official docs (Phase 11). Signature verification exists, uses constant-time compare, replay dedupe by payload hash, amount re-check against our record. | `Payment/Gateways/*` | **Needs operator action** — one sandbox transaction per gateway before go-live. |
| 11 | Info | Customer password change/reset does not invalidate the user's other sessions (database sessions, `remember_token` is rotated on reset only). | `AccountController::updatePassword` | **Accepted risk** (Low). Mitigation if desired: add `AuthenticateSession` middleware. |
| 12 | Info | `PUT storage/{path}` is the framework's signed-URL route for the private local disk; requires a valid signature, nothing in the app issues such URLs. | `config/filesystems.php` | **Accepted** — optionally set `'serve' => false` on the `local` disk in production. |

### Reviewed — no issue found

- **CSRF:** no exclusions; only `/webhooks/*` lacks the `web` group (no session, no CSRF, signature-verified, throttled `120/min`). Asserted by test.
- **RBAC:** every `admin.*`/`pos.*` route has `auth:admin` + `permission:*` (structural `AdminRouteGuardTest`; exceptions are the two report hub routes that authorise per report in the controller). Customer sessions cannot open admin/POS (separate guards); cashier denied managers/settings/export (tested).
- **IDOR:** customer order show/cancel and address default/delete are scoped by `customer_id` (404 for other customers' ids) — tested. Cart is session/customer-token scoped.
- **SQL injection:** every `*Raw` call uses constant SQL or bound `?` parameters; the few interpolations (`ReportSql::NET_REVENUE`, report column lists in `ReportRunner::totals`) come from code constants, never request input. Sort options are `match`-whitelisted; `LIKE` values are bound (user `%`/`_` act as wildcards only — no injection, accepted).
- **Mass assignment:** models use `$fillable`/`$guarded=['id']` but controllers pass validated, field-picked arrays; registration ignores `customer_group_id`/`status`/`credit_*` (tested). Super-admin and role fields are set only in admin-management services behind permissions.
- **Uploads:** Brand/Category/Admin avatar use `image` (SVG excluded by Laravel) `max:2048`; sliders/banners JPG/PNG/WEBP ≤ 3 MB; files stored under random hashed names on the public disk (no original names, no executable extensions); slider `link_url` rejects `javascript:`, `data:`, `//host`.
- **Open redirects:** `redirect()->intended()` only uses URLs stored by the framework's guest redirect; no user-controlled redirect targets.
- **Exports:** permission-checked first, audited, formula-injection neutralised, customer contacts masked without `customer.view`.
- **Logging:** payments channel logs gateway code and exception class only; no secrets/payloads; stored payloads are stripped of secrets; `auth_login_logs` stores identifier/IP/UA, never passwords.
- **Passwords:** bcrypt, min 8 with letters+numbers, current password required to change; reset tokens use the framework broker (hashed, expiring, single use).

## Residual risks

1. CSP absent (finding 9). 2. Guzzle advisory pending (finding 8). 3. MoMo/Zalo specifics unverified (finding 10). 4. Other sessions survive a password change (finding 11). 5. Throttling uses the cache store — with the default database cache it is shared across workers; behind a proxy, `TrustProxies` must be configured so `$request->ip()` is the real client, otherwise all users share one limiter key. 6. Login logs and notification logs contain PII (phone/email): restrict DB/log access and apply retention.

## Production hardening checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, unique `APP_KEY`; never commit `.env`.
- [ ] Serve over HTTPS only; redirect HTTP→HTTPS; keep `SESSION_SECURE_COOKIE` unset (defaults to true) and set `SESSION_DOMAIN` appropriately.
- [ ] Configure trusted proxies so client IPs (rate limits, login logs) are correct.
- [ ] Web root = `public/`; deny access to dotfiles, `storage/`, `vendor/`; `php artisan storage:link` only for the public disk.
- [ ] Change the seeded super-admin password (`admin@taphoa.local`) before go-live; create named admin accounts per person.
- [ ] Payment/Zalo/mail secrets only in server environment variables; use production gateway hosts; test one sandbox transaction per gateway; whitelist provider IPs at the firewall if available.
- [ ] Run `php artisan config:cache route:cache view:cache`; scheduler (`schedule:run` every minute) and a supervised queue worker.
- [ ] DB user with least privilege (no `FILE`/`SUPER`), MySQL not exposed publicly, encrypted backups, tested restore.
- [ ] Log retention/rotation; restrict log and `auth_login_logs`/`notification_logs` access (PII).
- [ ] Re-run `composer update` for patch releases and check advisories (`composer audit` on Composer ≥ 2.4) and `npm audit --omit=dev` before each release.
- [ ] Consider CSP with nonces, WAF/rate limiting at the edge (login, tracking, webhooks), and 2FA for admin accounts after launch.
