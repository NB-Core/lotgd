# Two Factor Auth module (`twofactorauth`)

This module adds a second step to the existing password login without changing the login fields: a one-time
code from an authenticator app (TOTP) or a passkey (WebAuthn).

## Requirements

- The core tables, including `twofactorauth_passkeys` (created by the installer and upgrader, not by the module).
- Passkeys: the Composer package `lbuchs/webauthn`, HTTPS (or `http://localhost`), a `serverurl` setting with
  scheme and the host players use, and the async endpoint `async/process.php`.
- Encrypted secret storage: the PHP `openssl` extension. Without it secrets are stored only encoded (see
  [Storage](#storage)).
- Recovery by mail: working game mail (see [Recovery flow](#recovery-flow-disable-via-email)).

## Install and enable

1. Install/activate the module in module management.
2. Configure settings:

| Setting | Meaning | Default |
|---|---|---|
| `issuer_name` | name shown in authenticator apps | `Legend of the Green Dragon` |
| `token_digits` | length of a code | 6 |
| `period_seconds` | lifetime of a code | 30 |
| `window` | accepted drift, in periods before and after | 1 |
| `max_attempts` | failures before the lock | 5 |
| `lock_seconds` | length of the lock | 120 |
| `disable_link_ttl_minutes` | lifetime of the recovery link | 15 |
| `require_verified_email` | only allow setup if the account has an e-mail address (the check is for an `@`, not for a confirmed address) | No |
| `qr_provider_endpoint` | web service that draws the enrollment QR code; empty: no QR code | `https://api.qrserver.com/v1/create-qr-code/` |
| `qr_code_size` | QR code size in pixels, at least 120 | 220 |

   The QR image is loaded by the player's browser from `qr_provider_endpoint`, with the enrollment URI, **including
   the secret**, in the query string. Empty the setting if that third party must not see it; players then type the
   secret or copy the URI.

   Change `token_digits` or `period_seconds` only before anyone enrolls: enrolled apps keep the old values.
3. Ask users to visit **Preferences -> Two-factor authentication** and complete setup.
   - Setup shows a scannable QR code, the manual secret and the enrollment URI.

Uninstalling removes the module's settings and preferences. The passkey rows stay; after a new install the
owners are asked for a passkey again. While the module is inactive nobody is challenged.

## Hooks

| Hook | What the module does |
|---|---|
| `player-login` (priority 1000) | If TOTP is on or a passkey exists, stages the challenge; otherwise clears old challenge state |
| `everyhit` | Turns a staged challenge into the pending state and keeps the player on the challenge |
| `player-logout` | Clears the pending state and the stored return target; keeps the lockout |
| `footer-prefs` | Adds *Security -> Two-factor authentication* to the preferences |

## Operations

All are `runmodule.php?module=twofactorauth&op=...`; no `op` means `challenge`.

| `op` | Purpose |
|---|---|
| `setup` | Setup page. `setupop=start` creates a new TOTP secret; `setupop=delete_passkey` (POST) removes a passkey; `setupop=begin_passkey_registration` and `finish_passkey_registration` (POST, JSON) are the registration steps |
| `challenge` | Asks for the second factor |
| `verify` | Checks the posted code (POST only) |
| `resume` | Returns the player to where the login was heading |
| `begin_passkey_auth`, `verify_passkey` | JSON steps of a passkey login |
| `disable_email` | Sends the recovery link |
| `confirm_disable` | Target of the recovery link (`token=...`) |

The setup and challenge pages do the passkey steps through the async handler
`Lotgd\Async\Handler\TwoFactorAuthPasskey` (`beginRegistration`, `finishRegistration`, `beginAuthentication`,
`verifyAuthentication`).

## Setup flow

1. Open *Preferences -> Two-factor authentication*.
2. TOTP: choose **Begin TOTP setup**, add the secret to the app, then enter one code and choose **Enable**. Only
   then is TOTP on for the account. Until then the new secret is kept as a temporary one.
3. Passkeys: enter a label and choose **Add passkey**. Any number can be added, and each can be deleted on the same
   page. A passkey alone already makes the login ask for a second factor; TOTP is not required.

There is no button to turn TOTP off or to replace the secret. That takes the recovery link or an administrator.

## User flow (challenge interstitial + resume)

1. User logs in with password.
2. `player-login` stages a **resume snapshot in session** only:
   - `twofactorauth_resume_restorepage`
   - `twofactorauth_resume_allowednavs`
   - `twofactorauth_pending = true`
3. On the next `everyhit`, the module persists challenge state (`pending_challenge`, `pending_since`) and writes the staged resume snapshot into module prefs.
4. While `pending_challenge=1`, navigation stays jailed to challenge actions only. Background requests other than the async endpoint get HTTP 403 with `{"status":"error","error":"2fa_pending"}`. The challenge page offers **Submit token**, **Use passkey** (if one exists), **Disable via email** and **Logout**.
5. Successful verification does **not** jump directly to village; it offers a continue link to `runmodule.php?module=twofactorauth&op=resume`. After a passkey the browser goes there by itself.
6. `op=resume` restores `restorepage` and `allowednavs` from the stored snapshot, validates that the target URI is allowlisted for this transition, then redirects to the original destination. If no valid target exists, it falls back to village.

### Other requests while the challenge is open

While the challenge waits, every other page request (the Message of the Day, mail, a second tab) is redirected to it, and that redirect replaces the stored links. The steps `challenge`, `verify`, `resume`, `begin_passkey_auth` and `verify_passkey` therefore skip the allowed-nav check (`override_forced_nav`) from the password until `op=resume` has taken the player back, and only then. `everyhit` decides it per request (`twofactorauth_note_challenge_request()`). Without an open challenge they are checked like any page. A challenge that was already passed leads to `op=resume`; one with nothing pending shows the way back to the village.

### Why session staging exists before `everyhit`

`player-login` runs before the module has established persisted pending state for the challenge interstitial. Staging restore context in session first avoids writing partial/early snapshot prefs during login and lets `everyhit` perform a single cohesive persistence step once the pending challenge is confirmed. This preserves the pre-challenge navigation context safely until the user passes 2FA.

## Lockout

- Each wrong code or failed passkey check raises `failed_attempts`. A wrong code is answered after about 2 seconds.
- At `max_attempts`, `locked_until` is set to now plus `lock_seconds`. While locked, nothing is checked.
- The counter is not reset when the lock ends: the next failure locks again at once.
- Only a successful verification, or turning 2FA off by the recovery link, resets counter and lock. A logout or a
  new password login keeps both.
- Without a stored secret (passkeys only, or a secret that cannot be read) no code is accepted.

## Recovery flow (disable via email)

1. On the challenge page, choose **Disable via email**.
2. The module creates a signed, time-limited link and sends it as a system message from the game. It reaches the
   player's e-mail only if the account has a valid address and both preferences *Send email when you get new Ye
   Olde Mail?* and *Send email for system generated messages?* are on. Otherwise it is only in the in-game mail,
   which cannot be opened while the challenge is pending. The link is relative
   (`runmodule.php?module=twofactorauth&op=confirm_disable&token=...`), without the server address.
3. Opening the link, in the session that is at the challenge, is meant to turn TOTP off and clear the secret,
   after which the player logs in again with the password. It does not remove passkeys.

**Current limitation:** the challenge page does not add the confirmation address to the allowed links, and
`confirm_disable` does not bypass that check, so opening the link does not turn 2FA off: the player lands on the challenge page again. Do not rely on
e-mail recovery; use the admin rescue below.

## Admin rescue of a locked-out player

A temporary lock ends by itself; logging in again does not shorten it. For a lost authenticator or passkey,
remove the second factor in the database (add your table prefix; `123` is the account ID). This needs raw SQL
access:

```sql
DELETE FROM module_userprefs WHERE modulename = 'twofactorauth' AND userid = 123;
DELETE FROM twofactorauth_passkeys WHERE acctid = 123;
```

The player is free on the next request and can enroll again. Both statements are needed: a remaining passkey row
brings the challenge back at the next login.

The user editor's module preferences for `twofactorauth` can set `enabled` to No and `pending_challenge` to No,
which lifts a TOTP challenge, but it cannot remove passkeys or the stored secret, and with a secret still stored
the setup page offers no new TOTP setup.

## Preferences

Per account, in `module_userprefs`:

| Preference | Content |
|---|---|
| `enabled` | TOTP is on |
| `passkeys_enabled` | at least one passkey (recomputed at login) |
| `secret_encrypted`, `temp_secret_encrypted` | the TOTP secret; the one being set up |
| `verified_at` | time TOTP was enabled |
| `last_used_timestep` | last accepted period, against reuse of a code |
| `pending_challenge`, `pending_since` | a login waits for the second factor, since when |
| `failed_attempts`, `locked_until` | see [Lockout](#lockout) |
| `disable_token_hash`, `disable_token_expires`, `disable_token_uri` | the open recovery link (SHA-256 of the token, expiry, address) |
| `resume_restorepage`, `resume_allowednavs_json` | where to return after the challenge |
| `backup_codes_hash` | unused; there are no backup codes |

## Storage

`secret_encrypted` holds one of:

| Prefix | Format |
|---|---|
| `enc2:` | AES-256-GCM; base64url of IV (12 bytes), tag (16), ciphertext. Key: HKDF-SHA256 of the module key, info `lotgd-2fa-secret-v2` |
| `enc:` | AES-256-CBC; base64url of IV (16), ciphertext. Read, and written only where GCM cannot be written |
| `plain:` | base64url of the secret; used when openssl cannot encrypt. Not protected |

The module key is HMAC-SHA256 of `lotgd|twofactorauth|v2`, keyed with the game setting
`twofactorauth_key_material`, which the module generates on first use. Do not change or lose it: secrets and
recovery links depend on it. The older key, derived from `serverurl` and `gameadminemail`, is still accepted for
reading. A secret in an older format or under the old key is rewritten after a successful code.

Passkeys are rows in `twofactorauth_passkeys`: `acctid`, `credential_id` (base64url), `credential_id_hash`
(SHA-256, primary key), `public_key`, `sign_count`, `label`, `transports`, `created_at`, `last_used_at`.

The recovery token is `base64url(JSON {acctid, email, exp}).base64url(HMAC-SHA256)`, signed with the module key.

## Security notes

- TOTP is RFC 6238 compatible (SHA1; 30-second step and 6 digits by default).
- Drift window is configurable.
- Replay protection rejects previously used timesteps.
- Brute-force mitigation uses failed-attempt counters and lockouts (see [Lockout](#lockout) for their limits).
- Invalid token submissions keep the pending challenge active, add a short delay (`~2s`), and present the retry form again instead of forcing immediate logout.
- Verification outcomes (success and failure reasons `format`, `no_secret`, `mismatch`, `replay`, `locked`, `passkey_...`) and the use of a recovery link are recorded with `SecurityLog` (game log and server log), without codes or secrets.
- Step traces go to the debug log only while the game setting `debug` is on.
- Detailed error information in the passkey dialogs is shown to megausers only.

## Passkeys (WebAuthn) as 2FA alternative

Passkeys are an **alternative** to TOTP at the challenge.

### Enrollment in Preferences

- The setup page includes a **Passkeys** section.
- Users can enroll multiple passkeys (for example: phone + laptop + hardware key).
- Each passkey stores:
  - credential id (base64url)
  - credential public key
  - signature counter
  - label
  - transports metadata
  - created timestamp
  - last used timestamp
- Credentials are listed with created/last-used times.
- Each credential can be removed individually from the same page.

### Login challenge behavior

- During the existing pending 2FA challenge, users can:
  - continue with **TOTP token** (unchanged), or
  - choose **Use passkey** to complete assertion with `navigator.credentials.get`.
- On success, pending challenge state is cleared and resume flow remains unchanged (`op=resume`).
- On failure, failed-attempt counters/lockout behavior are shared with TOTP challenge policy.

### Security controls

- Registration and authentication challenges are valid for 5 minutes, single-use and bound to the account id in session.
- RP ID/origin checks are enforced by WebAuthn verification; user verification is required.
- Signature counter updates are persisted; counter regressions are treated as authentication failures (clone-signal policy).
- Passkey registration/authentication success/failure are audit-logged without sensitive credential material.
- Passkey deletion requires both account ownership checks and a CSRF token.

See also `docs/PasskeyService.md` in the core.

### Async architecture: why passkey flows run through the async endpoint

Passkey setup/login begin+finish calls are routed through a dedicated async handler (`Lotgd\Async\Handler\TwoFactorAuthPasskey`, registered as `TwoFactorAuthPasskey`) and `async/process.php`, the single async endpoint. Until Phase 6a (reactive core) this ran on Jaxon; the module's bridge still calls the deprecated `window.Lotgd.Async.Handler.TwoFactorAuthPasskey.<method>(...)` shim, which now forwards to `lotgd.async.call()`, and its callback `twofactorauthHandleJaxonResponse` keeps working.

Rationale:

- `async/process.php` is explicitly built for async transport and uses `OVERRIDE_FORCED_NAV`, so payload responses are not replaced by forced-navigation redirects.
- Async handler responses (`Lotgd\Async\Response`) keep the flow inside the established async pipeline used by core AJAX features (commentary/mail/timeout), improving consistency and observability.
- The passkey domain logic remains centralized in `PasskeyService` + `PasskeyCredentialRepository`; the async handler is a transport/orchestration layer only.

Why direct `runmodule.php` fetch is problematic in this context:

- `runmodule.php` requests are still subject to AllowedNav / ForcedNav checks tied to full-page navigation assumptions.
- In challenge/setup edge-cases, those checks can return HTML redirects/chrome instead of JSON, which breaks WebAuthn ceremony parsing in the browser.
- This mismatch caused brittle behavior (for example JSON parse failures on passkey begin/finish) that is avoided by using the dedicated async endpoint.

### Recovery and fallback

- TOTP remains available next to passkeys.
- A player who loses every second factor needs the [admin rescue](#admin-rescue-of-a-locked-out-player); the recovery link turns off TOTP only, see its limitation above.
- Passwordless login is not offered.

### Challenge polling behaviour and failure modes

- The setup and challenge pages load the async client (`assets/js/lotgd.async.js`, configured by `<meta name="lotgd-async">` written by `async/setup.php`) even if the player's AJAX preference is off. The token form is a classic POST to `runmodule.php?module=twofactorauth&op=verify`.
- Polling setup is guarded in JavaScript to avoid duplicate interval registration and competing async requests.
- If async endpoints return empty or invalid JSON, browser-side response parsing can fail with `SyntaxError` (for example `Unexpected end of JSON input`).

### Quick troubleshooting sequence (challenge)

1. **Verify POST first:** confirm the token form posts to `runmodule.php?module=twofactorauth&op=verify`, turn on the game setting `debug` and check the debug log checkpoints (`run entry`, `verify handler entry`, token length, and branch `valid`/`invalid`/`locked`).
2. **Then inspect polling response:** check `async/process.php` responses in browser devtools. Ensure failures still return valid JSON payloads, not empty bodies or HTML.
3. **If parse errors persist:** inspect PHP/webserver logs for thrown exceptions and correlate timestamps with the 2FA/passkey log entries.

## Troubleshooting passkey enrollment and login

If passkey registration or verification fails, verify the relying party/domain setup first:

- **RP ID must match the site domain** used by players in the browser. WebAuthn validates RP ID against the current origin host. The module takes it from the host of the `serverurl` setting.
- **Use a fully-qualified `serverurl` with scheme**, for example `https://game.example.com`.
  - Avoid malformed values such as `game.example.com/path` (no scheme), which can break RP ID parsing.
- **HTTPS is required** for passkeys in normal environments.
  - Local development can use `http://localhost`, but production/staging passkey flows should use valid TLS.
- If you run behind a reverse proxy, ensure the external host players see is consistent with `serverurl`; host mismatches can cause browser-side `NotAllowedError` / RP mismatch failures.
- When `serverurl` yields no host and the passkey service falls back to `HTTP_HOST` for the RP ID, a diagnostic is written to the PHP/web server error log.
- The key material in the game setting `twofactorauth_key_material` protects TOTP secrets and recovery links (see [Storage](#storage)). Treat it like any other installation secret.
- If the browser shows **"Unexpected end of JSON input"** during passkey begin/finish, the backend likely returned empty content, HTML, or another non-JSON response. Inspect the raw begin/finish endpoint response body first to identify redirects/login pages/PHP errors quickly.
