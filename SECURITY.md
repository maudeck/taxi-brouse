# Security Policy — FlightPHP Skeleton

Security-related expectations for this application. **AI tools and humans** should treat this as authoritative for secrets, headers, input handling, and reporting. Root [AGENTS.md](AGENTS.md) points here so security stays deliberate and separate from general coding style.

---

## Reporting a vulnerability

If you believe you found a security issue in **this skeleton template** (not a site built from it by someone else):

1. Prefer a **private** report to the maintainers (e.g. GitHub Security Advisory on the skeleton repository, or the contact listed in the package metadata / org security policy).
2. Do **not** open a public issue with exploit details until a fix is available or maintainers confirm disclosure is OK.
3. Include: affected version/commit, reproduction steps, impact, and any suggested fix.

For apps **you** deploy from this skeleton, you own runtime security (hosting, TLS, backups, dependency updates).

---

## Secrets and configuration

| Do | Do not |
|----|--------|
| Put secrets in **`.env`** (gitignored) or the real environment | Commit passwords, API keys, session encryption keys, or private tokens |
| Keep `config.php` defaults empty for passwords | Use `runway config:set` to write real production secrets into a file you commit |
| Use `App\Utils\Config` after bootstrap merge | Read `$_ENV` / `getenv` inside controllers, middleware, models, or Twig |
| Put `$_ENV[...]` expressions only in the env loader / merge map | Put `$_ENV` expressions inside `config.php` (Runway rewrites them to literals and can bake secrets into the file) |

`.env` and `app/config/config.php` are gitignored for local copies; **`config_sample.php` and `.env.example` must never contain real credentials**.

---

## Web root and public files

- Only **`public/`** should be the web server document root.
- Do not place secrets, `.env`, SQLite DB files, or `app/` under a publicly served path.
- Default SQLite file lives at project root (`database.sqlite`) — ensure the server cannot serve the project root as static files.

---

## HTTP security headers

This skeleton ships `App\Middleware\SecurityHeadersMiddleware` with:

- `Content-Security-Policy` (nonce for scripts; see CSP below)
- `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`
- `Strict-Transport-Security` (meaningful only over HTTPS)
- `Permissions-Policy`

When adding pages with third-party scripts, styles, or iframes, **update CSP deliberately** — do not set `script-src *` or disable the middleware “to make it work” without a tighter alternative.

### CSP nonce

- Bootstrap generates `csp_nonce` per request and stores it on the Engine.
- Twig gets `csp_nonce` as a global; use it on inline `<script>` / `<style>` if you add any.
- Prefer external assets under `public/` with `'self'` over large inline blocks.

---

## Input, output, and XSS

- Read input via **`$app->request()`** (query, data, cookies) — not `$_GET` / `$_POST` / `$_COOKIE` in app code.
- **Twig auto-escapes** by default — do not use `|raw` / unescaped output unless the content is trusted and you understand the risk.
- Bootstrap sets **`flight.views.restrict_to_path` to `true`** so Flight's native `View` cannot include templates outside `flight.views.path`. Twig's `FilesystemLoader` already roots at `app/views/`. Do not turn this off without a documented reason.
- Bootstrap also sets **`flight.allow_method_override` to `false`**. Only re-enable it if you need HTML forms to spoof `PUT`/`DELETE` via `_method`.
- For JSON APIs, do not reflect unsanitized input into HTML elsewhere without escaping.
- Validate and authorize **server-side**; never trust client-only checks.

---

## Database and SQL

- Use **prepared statements** / SimplePdo helpers with bound parameters.
- ActiveRecord condition helpers (`eq`, `like`, etc.) — do not interpolate untrusted strings into raw `where()` SQL.
- Migrations are developer-controlled SQL; do not run user-supplied SQL as migrations.

---

## Sessions and authentication

- Prefer **`flightphp/session`** (already wired) over raw `$_SESSION`.
- When you add login: regenerate session id after privilege change; use HTTPS in production; set cookie flags appropriately for your deploy.
- Do not store passwords in plain text; use `password_hash` / `password_verify` (or a maintained auth library).
- CSRF protection is **not** shipped by default in this minimal skeleton — if you add cookie-session form POSTs that change state, add CSRF (or equivalent) and document it; see Flight security docs.

---

## Dependencies and debug mode

- Keep Composer dependencies updated; review advisories for `flightphp/*`, Twig, Tracy, etc.
- **`app.debug` / Tracy** must be **off in production** (`APP_DEBUG=false` / non-development env). Debug bars and stack traces leak internals.
- Do not enable Tracy “show bar” on public production hosts.

## Application audit journal

- `AuditLogger::loginFailed()` appends a server-defined `auth.login_failed` event after a failed authentication with a valid CSRF token. It accepts no request payload and stores neither the submitted e-mail nor passwords, cookies or tokens. Actor and target stay null for both known and unknown accounts.
- A database failure while recording this event must preserve the usual 401 login refusal and generic message. Only a fixed diagnostic is sent to the server error log; never include the exception, SQL or submitted values. This failure policy applies to failed logins; policies for future state-changing audit events must be defined with those actions.
- The current service only inserts events. There is no public audit editing/deletion route and no SQL immutability trigger. Access through an administrative database tool is outside this application-level protection.
- Permanent deletions from the trash and their `entity.permanently_deleted` event share the same database transaction. The actor comes from the authenticated administrator; the target comes from the validated route, never submitted audit fields. An audit storage failure rolls back the deletion and returns a generic 503. A foreign-key conflict blocking the deletion returns 409; neither case appends a deletion event. `AuditException` distinguishes audit write failures from deletion conflicts without exposing SQL or submitted values.
- Soft deletion and account deactivation append `entity.archived` in the same transaction as the update. Actor and target are server-controlled. Active reservation and planned departure dependencies are checked within the write transaction; a business conflict rolls back the update and returns 409. Audit/storage failures roll back the update and return a generic 503, preserving the form token for retry. Rejected requests, repeated requests on an archived target and updates affecting no row append no event. Account deactivation remains administrator-only and cannot target the current administrator.
- Effective role changes append `account.role_changed` in the same transaction as the update. The authenticated actor, target identifier and action name are server-controlled. The update checks the target's previously read role and that the actor is still an active administrator in the database; stale requests return 409 without a role event. Audit/storage failures roll back the role update and return a generic 503. Requests for the existing role append no event, and administrators cannot change their own role. The five current audit events store only action, actor, target reference and timestamp; future events must preserve the exclusion of passwords, cookies, tokens and submitted free text.
- Trash restorations and account reactivations append `entity.restored` in the same transaction as the update. The validated route and authenticated session determine the target and actor; the update also checks the actor's current active role in the database. Account restoration remains administrator-only. Departure dependencies are checked under the write lock; business conflicts roll back with 409 and no event. Audit/storage failures roll back with a generic 503 and preserve the CSRF token for retry. Rejected, replayed or ineffective updates append no restoration event. Successful actions rotate the token. Restoration never cascades to linked records.
- `GET /admin/journal` is administrator-only, protected by `AdminMiddleware` and a controller check before journal queries. Visitors are redirected to login; authenticated non-administrators receive 403. The page only selects audit metadata and actor names, not e-mails or password hashes. Filters are validated server-side and bound as query parameters; malformed filters return 422 without an unfiltered event list. Database read failures return a generic 503. Twig escapes displayed names, actions and filter values. The page has no mutation endpoint; POST is refused with 405.

## Reservation status history

- A status change and its `historique_statuts_reservation` entry share a write transaction. The previous status and reservation come from server reads; the actor comes from the session; the new status must pass the transition rules. Actor activity, role, ownership and departure conditions are checked within the transaction. A stale or forbidden transition returns 409 without an entry; another customer's reservation is refused with 403.
- A history write failure rolls back the status change and returns a generic 503, preserving the token for retry. After success the CSRF token is rotated; replayed requests cannot append a duplicate transition. History read failures are presented as unavailable, never as an empty history, and do not expose SQL details.
- History is read only after the reservation ownership/manager authorization check. Queries select status metadata and actor names, not e-mails or password hashes; Twig escapes actor names. Foreign keys preserve the reservation and actor, including deactivated actors. The application only appends history and does not provide editing/deletion routes. Initial creation and pre-existing statuses are not backfilled as invented events.

## Dashboard alerts

- Alerts are read-only calculations behind the existing manager/administrator dashboard middleware. They never change reservation statuses or purge archived data. Trash retention has no automatic expiry; permanent deletion remains an explicit administrator action subject to existing foreign-key and audit rules.
- Alert criteria are server-defined SQL shared with the filtered lists. Only allowlisted filter values activate them; no submitted SQL or percentage is accepted. Existing search/date filters remain bound parameters, and reservation ownership restrictions apply even when a customer requests the late-pending filter directly. Cancelled reservations do not occupy seats; cancelled departures do not produce late-pending alerts.

---

## What AI tools must not do

- Invent “temporary” hardcoded admin passwords or API keys in source.
- Disable security middleware or CSP without replacing with an equal or stronger control.
- Log full session cookies, passwords, or card data.
- Add file-upload endpoints without type/size checks and storage outside the web root (or with safe serving).
- Assume Flight facades or Laravel-style auth exist — verify in vendor/docs.

---

## Related docs

- Flight security: https://docs.flightphp.com/en/v3/learn/security  
- Project conventions: [AGENTS.md](AGENTS.md)  
- Human setup: [README.md](README.md)
