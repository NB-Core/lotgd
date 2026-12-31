# Security Policy

## Reporting a Vulnerability

The preferred channel for confidential reports is GitHub’s **Private vulnerability reporting** feature. Open a private advisory from the repository’s Security tab and include:

- Affected version or commit SHA
- Environment details (PHP version, database, browser, etc.)
- Reproduction steps and expected vs. actual behavior
- Impact assessment and any proof-of-concept
- Whether details are already public and any disclosure timing requests

If the advisory system is unavailable, please fall back to the alternate contact listed in the Security settings.

## Response Expectations

- We aim to acknowledge new reports within **7 calendar days**.
- Status updates are provided at least every **30 days** while an issue is under investigation.
- Once confirmed, we work to deliver a fix or mitigation as quickly as possible, prioritizing critical issues. Coordinated disclosure timing will be agreed with the reporter before public release.

These timelines reflect a volunteer-run project; we’ll communicate sooner whenever we can.

## Supported Versions

| Version | Supported |
|---------|-----------|
| Latest release (see [CHANGELOG](CHANGELOG.md)) | ✅ |
| Older releases | ❌ — may receive critical security patches at our discretion |

## Disclosure Policy and Safe Harbor

Good-faith security research is welcome. Please avoid impacting production players, respect rate limits, and do not access other users’ data. We will not pursue legal action for vulnerability testing performed within these bounds. Coordinate public disclosure with us so we can prepare a fix and notify the community.

## Recognition

With your permission, verified reporters are thanked in the release notes. The project does not operate a bug bounty or provide monetary rewards.

## Runtime Hardening Defaults

The application now applies a single runtime hardening bootstrap in `common.php` before `session_start()` to set secure session-cookie parameters and central HTTP response headers for HTML pages.

### Session cookie defaults

- `path=/`
- `HttpOnly=true`
- `Secure` automatically enabled when HTTPS is detected (can be forced)
- `SameSite=Lax` by default (`Strict` and `None` are also accepted; `None` always sets `Secure`)
- Cookie lifetime `0`: the browser drops it when it closes

### Session fixation controls

- Session IDs are regenerated after successful authentication (`login.php`).
- Session IDs are also regenerated when superuser privileges increase during an active session (privilege elevation path).

### Default HTML headers

- `X-Frame-Options: SAMEORIGIN` (or optional CSP `frame-ancestors`)
- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Strict-Transport-Security` only when HTTPS is detected and explicitly enabled.

With `SECURITY_USE_CSP_FRAME_ANCESTORS` on, `Content-Security-Policy: frame-ancestors …` is sent instead of `X-Frame-Options`. No other content security policy is set. `common.php` does not add these headers to async requests.

### Operator compatibility switches (in `dbconnect.php`)

These keys are optional and allow phased rollout:

- `SESSION_COOKIE_PATH` (default `/`)
- `SESSION_COOKIE_DOMAIN` (default empty)
- `SESSION_COOKIE_SAMESITE` (`Lax`, `Strict`, or `None`; default `Lax`)
- `SESSION_COOKIE_SECURE_AUTO` (default `true`)
- `SESSION_COOKIE_SECURE_FORCE` (default `false`)
- `SECURITY_HEADERS_ENABLED` (default `true`)
- `SECURITY_FRAME_OPTIONS` (default `SAMEORIGIN`)
- `SECURITY_USE_CSP_FRAME_ANCESTORS` (default `false`)
- `SECURITY_CSP_FRAME_ANCESTORS` (default `'self'`)
- `SECURITY_REFERRER_POLICY` (default `strict-origin-when-cross-origin`)
- `SECURITY_HSTS_ENABLED` (default `false`)
- `SECURITY_HSTS_MAX_AGE` (default `31536000`)
- `SECURITY_HSTS_INCLUDE_SUBDOMAINS` (default `false`)
- `SECURITY_HSTS_PRELOAD` (default `false`)
- `SECURITY_TRUST_FORWARDED_PROTO` (default `false`)
- `SECURITY_TRUSTED_PROXIES` (comma-separated allowlist of literal IP addresses and/or CIDR blocks, default empty)

### Deployment notes

- If you run behind a reverse proxy/load balancer, enable `SECURITY_TRUST_FORWARDED_PROTO` and set `SECURITY_TRUSTED_PROXIES` so only trusted peers can influence HTTPS detection. With the list left empty, forwarded protocol headers are accepted only from loopback and private network ranges (`127.0.0.0/8`, `10/8`, `172.16/12`, `192.168/16`, `::1`, `fc00::/7`) and ignored from public addresses — enough for a proxy on the same host or container network, but set the list explicitly if your proxy reaches the application from a public address. An explicit list replaces that default instead of extending it, so include every peer that terminates TLS.
- Forwarded-header trust decides whether session cookies are issued with the `Secure` flag and whether HSTS is emitted, so a client that can spoof it can influence its own cookie protection. That is why an unlisted public peer is never believed.
- Do not enable `SameSite=None` unless TLS is enforced and `Secure` is enabled.
- Roll out HSTS carefully (start with low `max-age`) and enable preload only after confirming all subdomains are HTTPS-ready.

## Accounts and login

### Passwords

- Passwords are stored as bcrypt hashes. Legacy MD5 hashes are accepted and replaced with bcrypt at the next successful login.
- New passwords need at least `passwordminlength` characters (default 8; a lower value than 4 is treated as 4). This applies to account creation, preferences and the user editor.
- Changing the password in the preferences requires the current password, and so does changing the email address where `playerchangeemail` allows it. The one exception: a session that logged in through a forgotten-password link may set a new password without it for 30 minutes.
- The one-click login after a validation or password link is a single-use token held in the session for 5 minutes, never the password or its hash.

### Login throttling

- A failed login for an existing account is recorded in `faillog` with the IP address and the name tried, never the password.
- Failures from one IP address in the last 24 hours are added up; a failure against a superuser account counts twice. At a total of 10 the address is banned for 15 minutes. If superuser accounts were involved, accounts with `SU_EDIT_USERS` also get a game mail.
- Attempts on names that do not exist are not counted. The `pre-login` hook runs before the password check, for modules such as CAPTCHAs.
- Put rate limiting in front of the application if you need more than this.

### Two-factor authentication and passkeys

The `twofactorauth` module (`modules/twofactorauth.php`) adds a second step after the password. It has to be installed and activated; each player then enrols in the preferences.

- Factors: TOTP codes from an authenticator app, and WebAuthn passkeys ([docs/PasskeyService.md](docs/PasskeyService.md)). There are no backup codes; a lost factor is handled by a time-limited disable link sent by email (`disable_link_ttl_minutes`, default 15).
- After `max_attempts` failed codes (default 5) the pending challenge is locked for `lock_seconds` (default 120). An accepted TOTP time step is not accepted again.
- TOTP secrets are encrypted with AES-256-GCM (AES-256-CBC, without an integrity tag, on a PHP build that lacks GCM), using a key derived from random material in the game setting `twofactorauth_key_material`. That setting lives in the same database, so encryption does not protect against a leak of the whole database. On a PHP build without OpenSSL the secret is stored unencrypted.
- The default `qr_provider_endpoint` is an external service (`api.qrserver.com`): the enrolment page loads the QR image from it, and the request contains the TOTP secret. Empty the setting to disable the image; players then enter the secret or the enrolment URI by hand.

## Request forgery and output escaping

- State-changing forms carry a per-session token from `Lotgd\Security\Csrf`; request values written into markup or script go through `Lotgd\Security\Escape`. The rules for contributors are in the [security review checklist](AGENTS.md#security-review-checklist).
- Modules post their own forms through `runmodule.php`, which core does not guard. A module has to check a token itself.
- Refused and security-relevant requests are recorded with `Lotgd\SecurityLog::event()`: game log category `security` and PHP's error log.

## Web-accessible files

The shipped `.htaccess` denies dotfiles, backups, source and metadata files, `cron.php`, data cache files and the directories without an entry point. It only takes effect when Apache reads it; on other servers port the rules from the comment block at its end.

## Navigation allowlist (`allownav`)

The game validates that a request corresponds to a link it actually offered.
This is not only a usability or anti-cheat feature — it is a security control,
and several code paths depend on it, so its exact reach matters when reviewing
them.

### How it works

`Nav::add()` records every rendered link in `$session['allowednavs']`, keyed by
the link **including its query string**. On the next request,
`ForcedNavigation::doForcedNav()` — called from `common.php` for every logged-in
request — looks up `$_SERVER['REQUEST_URI']` in that set. A URI that is not
present sends the player to `badnav.php`. With the live features on, two further
requests are let through: a repeat of an already completed guarded action
(`Action::isReplayOf()`) and the view link of an open grant (`Grant::isOfferedTo()`),
which only displays.

The practical effect is that a player cannot invent a URL. Parameter values are
limited to the ones the server itself put into a link, which is why crafted
query strings do not reach most page code — and why the same mechanism makes
value tampering hard.

### What it does not cover

Treat the allowlist as a second line of defence, never as the reason a value may
be trusted. It does not apply to:

- **Request bodies.** The key is the URI. Anything in a POST body is
  unconstrained, so `Http::post()` values reach page code regardless of the
  allowlist. Validate and bind them like any other untrusted input.
- **Pages that opt out.** The check sits inside the logged-in branch, and pages
  defining `OVERRIDE_FORCED_NAV` skip it. `ALLOW_ANONYMOUS` pages are reached
  without it entirely.
- **Async endpoints.** `async/common/bootstrap.php` calls `doForcedNav()`, but
  `async/process.php` defines `OVERRIDE_FORCED_NAV` first, and with that flag
  set both branches of the check are no-ops: the allowlist is neither consulted
  nor consumed, and there is no `badnav.php` redirect. An async request is
  authenticated by the session cookie alone. What constrains it is
  `async/process.php` itself — the registered handler names (`Lotgd\Async\Dispatcher`; a request never names a PHP class), the required `X-Lotgd-Async: 1` header (without it the request is answered `400`, and a cross-site request is preflighted whatever the CSRF mode), the callable allowlist, the default-deny check
  for unauthenticated callers, and the per-callable superuser requirements in
  `lotgd_async_required_superuser_bits()`, and the CSRF token described below.
  An async call also carries its arguments in the request body (the `call` field), so the note
  about request bodies applies here too.

  A handler is not reached through the page that renders its trigger, so a
  page-level `SuAccess::check()` does not protect it. Anything a handler does
  that requires rights needs an entry in that registry. Note that
  `SuAccess::check()` cannot be used from a handler: it renders a page and, on
  failure, zeroes the character's gold and hitpoints and posts to the news —
  reaching it from a JSON endpoint would turn an unauthorized call into
  character destruction. Compare the bits directly instead.
- **Values the application itself puts into a link.** The allowlist grows from
  rendered navs, so a request-derived value that is interpolated into a
  `Nav::add()` URL widens it. Normalize such values (cast, `rawurlencode()`, or
  a sanitizer) before they reach a link, as `healer.php` and `user.php` already
  do.

  `async/stream.php` (server-sent events, only with `realtime_transport` = `sse`)
  also sets `OVERRIDE_FORCED_NAV`. It answers `GET` only, requires a logged-in
  player, always checks the async token (sent as `?csrf=`), refuses requests the
  browser marks as cross-site, and is rate limited.

### The async CSRF token

`async/setup.php` issues a per-session token in `Csrf::SCOPE_ASYNC` when it
renders the polling client, and `assets/js/lotgd.async.js` attaches it as an
`X-LotGD-Csrf` header to any request aimed at `/async/process.php`. The endpoint
compares it in `lotgd_async_csrf_state()`.

Three things about this are worth knowing before changing it.

**The transport is the fragile part, and it has already failed once.** The
Jaxon client used before Phase 6a defaulted `httpRequestOptions.mode` to `no-cors`. Under that mode the browser
applies the "request-no-cors" header guard and silently drops every header that
is not CORS-safelisted — including this one, and including on same-origin
requests. The first release of this check shipped in log-only mode for exactly
that reason and would have recorded a failure on every poll.
`lotgd.jaxon.js` set `same-origin` and the runtime was served from
`async/js/vendor/jaxon` rather than a CDN; since Phase 6a Jaxon is gone and
`assets/js/lotgd.async.js` sends its own `fetch()` with `same-origin`, so the
header arrives. `csrf_mode` nonetheless still defaults to `log`, for a second reason the
transport check does not address: the client is inlined into each page, so a
page rendered before an upgrade keeps the old one — no `same-origin`, and no
recovery handler. Promotion to `enforce` belongs to the operator, once open
tabs have aged out and the log is quiet.

**It is a defence in depth, not a plugged hole.** `common.php` configures the
session cookie before the AJAX branch and defaults it to `SameSite=Lax`, so a
cross-site POST does not carry the cookie at all. The gap becomes live only if
an operator sets `SESSION_COOKIE_SAMESITE` to `None`.

**The unauthenticated passkey pair is checked but never refused.**
`beginAuthentication` and `verifyAuthentication` do carry a token — every page
that can reach them calls `twofactorauth_force_async_bootstrap()`, which loads
`async/setup.php`, which issues one — so the check runs and a failure is
recorded. Refusing on it is held back deliberately: the gain would be defence
in depth on a path that already validates a token of its own inside the
handler, while the loss, if any entry point turns out not to bootstrap, is that
nobody completes two-factor login. A release without `Async csrf` lines naming
those two is what should promote them.

**Only logged-in callers are recorded**, plus that observe-only pair. An
unauthenticated request is refused on authentication whatever its token says,
so its token is not evidence about the transport — and two ordinary things
would otherwise produce an endless stream of lines: a tab whose session timed
out keeps polling with the token inlined into the page it was rendered from,
and a bare POST to the endpoint carries none at all. The log an operator is
told to watch before promoting has to be about players, or it never falls
quiet and means nothing when it does.

Async code must never call `Csrf::token()` or the other issuing methods.
`async/process.php` releases the session lock before dispatch for read-only
callables, so a token minted there is handed out once and lost — an
intermittent mismatch rather than a clear failure. Issuing belongs to
`async/setup.php`, which runs during a page render with the session open.

### What this means for review

A query built from `Http::get()` is not safe because the allowlist would stop a
crafted URL. Bind the parameter. The allowlist reduces the reachability of a
mistake; it does not make the mistake harmless, and the exemptions above are
exactly where reachability comes back.

## Secure coding baseline

When changing security-sensitive code paths, align implementation and review notes with these project references:

- Doctrine prepared statements baseline: [docs/Doctrine.md#prepared-statements](docs/Doctrine.md#prepared-statements)
- SQL values belong in bound parameters. `SqlValueInterpolationCheck` blocks new value interpolation in CI over the lines a change adds; `composer qa:sql-interpolation` audits the whole tree. Identifier interpolation is allowed because identifiers cannot be bound, an `(int)` cast counts as a defence, and a `(string)` cast does not.
- Async authentication and rate-limit guidance: [AGENTS.md#async](AGENTS.md#async) and [docs/PasskeyService.md#async-boundary](docs/PasskeyService.md#async-boundary)
- Session, header, and cookie expectations: [docs/PasskeyService.md#security-model-and-boundaries](docs/PasskeyService.md#security-model-and-boundaries), [UPGRADING.md#6-configuration-changes](UPGRADING.md#6-configuration-changes), and [UPGRADING.md#8-after-upgrade](UPGRADING.md#8-after-upgrade)
