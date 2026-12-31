# Passkey Service (Core Engine)

This document explains how the core passkey service works, where it should be
used, and which security boundaries it relies on.

> Primary implementation classes:
>
> - `src/Lotgd/Security/PasskeyService.php`
> - `src/Lotgd/Security/PasskeyCredentialRepository.php`
>
> Primary core module integration:
>
> - `modules/twofactorauth.php`
> - `src/Lotgd/Async/Handler/TwoFactorAuthPasskey.php`

## What the service does

`Lotgd\Security\PasskeyService` encapsulates WebAuthn registration and
assertion verification for account-bound credentials.

It provides four main operations:

1. `beginRegistration(...)`
2. `finishRegistration(...)`
3. `beginAuthentication(...)`
4. `finishAuthentication(...)`

The service is intentionally stateful through server-side challenge storage:
challenges are stored in session and consumed once, with a short TTL.

## API

| Method | Returns |
|---|---|
| `beginRegistration(int $acctId, string $login, string $displayName, array $excludeCredentialIds)` | creation options as an array (for `navigator.credentials.create`) |
| `finishRegistration(int $acctId, array $payload, string $label)` | `['ok' => bool, 'error' => string]`; on success the credential is stored |
| `beginAuthentication(int $acctId, array $credentialIds)` | request options as an array (for `navigator.credentials.get`) |
| `finishAuthentication(int $acctId, array $payload)` | `['ok' => bool, 'error' => string, 'clone' => bool]`; on success counter and last use are updated |
| `PasskeyService::getDiagnostics()`, `clearDiagnostics()` | messages from resolving the RP ID |

Credential IDs passed in are base64url strings. The registration `$payload` is `id` plus `response` with
`clientDataJSON`, `attestationObject` and optionally `transports`; the authentication `$payload` is `id` plus
`response` with `clientDataJSON`, `authenticatorData` and `signature`. All binary values are base64url. An empty
label is stored as `Passkey`.

The begin methods return the library's options object, so the browser code reads them under `publicKey`
(`options.publicKey`), and has to turn `challenge`, `user.id` and credential ids into byte buffers.

Error codes:

| `error` | Meaning |
|---|---|
| `challenge_missing` | no stored challenge for this account and ceremony, or it expired |
| `payload_invalid` | required fields missing or not decodable, or the credential ID does not match |
| `verify_failed` | the WebAuthn verification failed |
| `credential_exists` | storing the new credential failed (usually a duplicate) |
| `credential_not_owned` | unknown credential, or it belongs to another account |
| `clone_detected` | the signature counter did not increase (`clone` is `true`) |

The begin methods throw on failure (for example `RuntimeException` if the options cannot be converted).

`PasskeyCredentialRepository` offers `listForAccount()`, `findByCredentialId()`, `insert()`, `updateUsage()`,
`deleteForAccount()` (returns whether a row was removed) and `hasCredentialTable()`. `ensureTable()` and
`dropTable()` do nothing: the table `twofactorauth_passkeys` belongs to the core schema
(`install/data/tables.php`).

## Configuration and requirements

- Composer package `lbuchs/webauthn`.
- **RP ID**: the host of the setting `serverurl`. If that yields no host, the host of the request is used (and
  logged), else `localhost`. A credential is bound to the RP ID: changing the domain invalidates all passkeys.
- **RP name**: the setting `serverdesc`, else `Legend of the Green Dragon`.
- Browsers offer WebAuthn only over HTTPS or on `localhost`.
- User verification (PIN or biometrics) and user presence are required. Accepted attestation formats: `none`,
  `packed`, `fido-u2f`, `apple`. The browser dialog times out after 60 seconds.

## Intended usage pattern

Use the passkey service from authenticated, server-controlled flows only.
Core usage should follow the two-factor auth module pattern.

### Setup / enrollment flow (authenticated user)

1. Validate user session and CSRF token.
2. Load existing credentials for that account.
3. Call `beginRegistration(...)` and return options JSON to browser.
4. Browser calls `navigator.credentials.create(...)`.
5. POST credential payload back.
6. Call `finishRegistration(...)` to verify and persist.

In core, this is wired in:

- `modules/twofactorauth.php` setup operations.
- `src/Lotgd/Async/Handler/TwoFactorAuthPasskey.php` async handler (`Lotgd\Async\Handler`, registered as `TwoFactorAuthPasskey`).

### Challenge / login verification flow (pending 2FA only)

1. Ensure a pending challenge exists for the account.
2. Validate CSRF token.
3. Call `beginAuthentication(...)`.
4. Browser calls `navigator.credentials.get(...)`.
5. POST assertion payload back.
6. Call `finishAuthentication(...)`.
7. On success, clear pending challenge state.

In core, this is wired in both synchronous and async challenge endpoints in the
`twofactorauth` module and the dedicated async handler.

## Security model and boundaries

### Server-side ownership checks

`finishAuthentication(...)` resolves the credential by ID and verifies it belongs
to the authenticated account before verification succeeds.

### Challenge lifecycle

Challenges are stored server-side in session with:

- ceremony type (`register` or `auth`),
- account ID binding,
- expiry timestamp (5 minutes),
- single-use consumption.

There is one slot per ceremony type: starting a new ceremony replaces the previous challenge.

This prevents replay and cross-account reuse when session boundaries are intact.

### CSRF boundary

The service itself validates WebAuthn payloads and challenge state. Request-level
CSRF validation must happen in the caller (for example the twofactorauth module
or async handler) before invoking service operations.

### Async boundary

When used over the async endpoint (`async/process.php`; Jaxon until Phase 6a), callers must enforce:

- authenticated session context,
- pending challenge gating for login verification,
- CSRF token validation,
- failure counters / lockouts.

Core `twofactorauth` integration already implements this pattern.

## Do and do not

### Do

- Do call the service from authenticated server handlers only.
- Do validate CSRF in the handler before calling the service.
- Do keep registration and authentication flows account-bound.
- Do clear pending state after successful verification.
- Do log failures with sanitized error codes (not raw secrets).

### Do not

- Do not expose service calls directly to unauthenticated routes.
- Do not treat client-provided credential IDs as trusted without ownership checks.
- Do not persist unbounded client payload blobs.
- Do not bypass pending challenge checks during login verification.

## Minimal integration example (server-side)

```php
<?php

declare(strict_types=1);

use Lotgd\Security\PasskeyCredentialRepository;
use Lotgd\Security\PasskeyService;

$repository = new PasskeyCredentialRepository();
$service = new PasskeyService($repository);

// Example: registration begin for authenticated account.
$acctId = (int) $session['user']['acctid'];
$login = (string) $session['user']['login'];
$display = (string) ($session['user']['name'] ?? $login);
$existing = $repository->listForAccount($acctId);
$excludeIds = array_map(static fn(array $row): string => (string) ($row['credential_id'] ?? ''), $existing);

$options = $service->beginRegistration($acctId, $login, $display, $excludeIds);
```

Keep endpoint-specific security checks (auth/session, CSRF, rate limiting,
pending challenge checks) outside this snippet, in your controller/handler.

## Related files for reference

- `modules/TwoFactorAuth/TwoFactorAuth.md` (module settings, flows, admin rescue)
- `modules/twofactorauth.php`
- `src/Lotgd/Async/Handler/TwoFactorAuthPasskey.php`
- `src/Lotgd/Security/PasskeyService.php`
- `tests/Security/PasskeyServiceTest.php`
- `tests/Async/TwoFactorAuthPasskeyHandlerTest.php`
