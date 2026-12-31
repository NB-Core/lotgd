# Reactive Core – Phase 0 Inventory

This is the inventory that has to exist before the reactive-core work
(see [ReactiveCore.md](ReactiveCore.md)) introduces request transactions,
partial rendering or a realtime outbox. It records where a request ends,
which code writes to `accounts` behind `Accounts::saveUser()`, what ends or
forbids a transaction, and what cannot be rolled back.

The numbers come from the scanner, so they can be regenerated at any time:

```bash
composer qa:reactive-inventory                       # core only
php scripts/inventory-reactive-core.php ../modules   # core + modules checkout
php scripts/inventory-reactive-core.php --category=accounts_write
```

The scanner (`Lotgd\QA\ReactiveCoreInventory`) is a report, not a gate: it
always exits 0. It is token based, so comments and docblocks do not count, and
its matches are deliberately broad. Each category below says how to read it.

## Summary (after Phase 3)

| Category | Core | `NB-Core/modules`¹ | Why it matters |
|---|---:|---:|---|
| `finish_path` | 190 | 353 | Every place a request can end or persist the account; a unit of work needs one defined end. |
| `accounts_write` | 47 | 32 | SQL writes to `accounts` outside `saveUser()`; an optimistic lock (`version`) must cover each one. |
| `transaction_breaker` | 10 | 32 | `LOCK TABLES`, DDL and `OPTIMIZE`/`ANALYZE`/`REPAIR TABLE` implicitly commit an open MySQL transaction; own transactions cannot nest. |
| `side_effect` | 156 | 155 | Mail, HTTP and data-cache writes survive a rollback and must move behind the commit. |
| `inline_script` | 30 | 52 | `<script>` emitted into page output does not run after a partial swap. |

The numbers and the tables below are those of the current tree. The two
paragraphs after this note record what Phases 2 and 3 added at the time.

¹ Without `_old_dragonprime_snapshot/`, which is not shipped. The second command prints core and modules together; the column is the difference.

Phase 2 added six finish paths (the partial exits in `PartialMode::preCheck()`,
the lost revision claim in `ForcedNavigation`, the two partial endings in
`Footer::pageFooter()` and the `HX-Redirect` in `Redirect::redirect()`), one
`accounts` write (the revision claim) and two `<script` matches (the check
for it in `PartialRenderer::canRender()` and the pattern `PageParts` uses to
drop the mail slot's script for partial players).

Phase 3 added two `accounts` matches – the version-checked write in
`Accounts::persistChecked()` and the account lock in `Action::run()`
(`SELECT version … FOR UPDATE`, which the token scanner reads as an update) –
and one transaction breaker, `Action::run()`'s own `beginTransaction()`.
Since Phase 3 every gameplay write in the core table below moves the version
on (`version = version + 1`; `tests/QA/AccountsVersionBumpTest.php` keeps it
that way), and the four runtime breakers below –
`newday.php`'s settings lock, `Newday::dbCleanup()`, `Modules::inject()` and
`Modules::semAcquire()` – refuse to run inside a guarded action
(`Action::guardImplicitCommit()`) instead of committing it.

Later phases added the grant acceptance, the duel settlement and the stored
link handling to the `accounts` writes, `Accounts::logOut()`, and the relay's
own transaction (`Realtime/Relay.php`) to the breakers.

## Finish paths

How a request ends today:

| Path | Count (core) | Notes |
|---|---:|---|
| `Footer::pageFooter()` / `page_footer()` | 94 | Normal end: builds navs, stats, renders, `saveUser()`, `session_write_close()`, `exit`. |
| `popupFooter()` / `popup_footer()` | 11 | Popup end; also calls `saveUser()`. |
| `Redirect::redirect()` / `redirect()` | 31 | Sets `allowednavs` to the target, stores a fallback `$session['output']`, calls `saveUser()`, sends `Location`. |
| Direct `saveUser()` | 10 | `badnav.php`, `login.php` (×2), `motd.php`, `pages/inn/inn_room.php`, `Page/Footer.php` (×3), `Redirect`, and the legacy wrapper `lib/saveuser.php`. |
| `exit` / `die` | 44 | Mostly after `header()`/download output, plus `cron.php`; each one ends a request without the footer. |

What `saveUser()` does, in order, and why it cannot simply be called twice:

1. `Buffs::restoreBuffFields()`, serialises `allowednavs` and `bufflist` into `$session['user']`.
2. `Accounts::persist()` diffs `$session['user']` against `$baseaccount` and
   writes the changed fields through the cached `Accounts::$accountEntity`
   (Doctrine) or, without Doctrine, one `UPDATE accounts`; `persist(true)` uses
   the version-checked DBAL update of `persistChecked()`. **`laston` is written
   on every call.**
3. Stores `$session['output']` in `accounts_output` (used by `badnav.php`).
4. **Reduces `$session['user']` to the identification fields** and unsets
   `$session['bufflist']`.

Step 4 is why Phase 3 split `saveUser()` into `persist()` and
`finishRequest()`. Step 2's unconditional `laston` write is why `laston` does
not bump `accounts.version`.

## Writes to `accounts` outside `saveUser()`

Core call sites (47):

| Group | Sites | Planned treatment |
|---|---|---|
| Changes to **another** player (13) | `bank.php:257` (transfer), `src/Lotgd/Pvp.php:101,205,310`, `src/Lotgd/Repository/ClanRepository.php:80`, `pages/clan/clan_membership.php:99,148`, `pages/clan/clan_withdraw.php:29,42`, `src/Lotgd/Clan/Application.php:122` (accepting an applicant through a grant), `src/Lotgd/Encounter.php:496,536,564` (duel settlement; line 496 is a `FOR UPDATE` read the scanner counts) | Conditional atomic deltas with `version = version + 1` (Phase 3). These are the writes the session diff of the target player would otherwise overwrite. The membership writes are also bound to the officer's clan (`AND clanid = …`). |
| Login and session bookkeeping (16) | `login.php` (7 sites), `src/Lotgd/Accounts.php:120` (`logOut()`), `src/Lotgd/Async/Handler/Timeout.php:145`, `src/Lotgd/ServerFunctions.php:130`, `src/Lotgd/PlayerFunctions.php:84,108`, `src/Lotgd/ForcedNavigation.php:148,233,316` (revision claim, its release, a link allowed on a stored page), `src/Lotgd/ExpireChars.php:326` | Bookkeeping fields (`loggedin`, `laston`, …) stay outside the version check. |
| Admin editors and awards (12) | `pages/user/user_save.php:240`, `pages/user/user_special.php` (3), `pages/user/user_saveban.php:64`, `pages/bans/case_saveban.php:64`, `superuser.php:41`, `donators.php:180`, `mounts.php:124`, `bios.php:37,44`, `train.php:234` | Bump `version` so a playing character notices the change instead of overwriting it. |
| Deletes (3) | `pages/user/user_del.php:62`, `prefs.php:169`, `src/Lotgd/ExpireChars.php:127` | Guarded (POST + CSRF for the pages); a deleted account must not be re-created by a stale `saveUser()`. |
| The account's own write and lock (3) | `src/Lotgd/Accounts.php:308,354`, `src/Lotgd/Action.php:94` (`SELECT … FOR UPDATE`, read as an update by the scanner) | These are the version handling itself. |

Modules (32 outside the old snapshot) follow the same split; most are
"another player" writes (PvP, gifts, clan features) and need the same delta
treatment before their pages are run as guarded actions.

## Transaction breakers

| Site | What | Risk |
|---|---|---|
| `newday.php:371` | `LOCK TABLES settings WRITE` during the game-day rollover | Runs inside a normal gameplay request and would commit an open transaction. Refused inside `Action::run()` (`guardImplicitCommit()`). |
| `src/Lotgd/Newday.php:40` | `OPTIMIZE TABLE` for every game table in `Newday::dbCleanup()` | Runs during the game-day rollover of a gameplay request unless `newdaycron` is set (then from `cron.php`). Same guard. |
| `src/Lotgd/Modules.php:191` | `LOCK TABLES modules WRITE` in `Modules::inject()` when a module file differs from the stored one | Reachable from any request that dispatches a hook right after a module file was deployed, not only from the module manager. Same guard. |
| `src/Lotgd/Modules.php:1754` | `LOCK TABLES module_settings WRITE` in `Modules::semAcquire()` (`module_sem_acquire()`) | Callable by any module at runtime. Same guard. |
| `src/Lotgd/MySQL/TableDescriptor.php:406,431` | `ALTER TABLE` / `CREATE TABLE` | Installer / module install; DDL commits implicitly. |
| `src/Lotgd/ExpireChars.php:119` | own `beginTransaction()` | Cron path; must not run inside an `Action::run()`. |
| `src/Lotgd/Payment/IpnPaymentProcessor.php:407` | own `beginTransaction()` | Payment callback, separate request. |
| `src/Lotgd/Action.php:88` | own `beginTransaction()` | The guarded action itself; a nested one is a `LogicException`. |
| `src/Lotgd/Realtime/Relay.php:43` | own `beginTransaction()` | The relay; runs only outside actions and transactions. |

Modules: 32 sites, nearly all DDL in install/uninstall hooks (expected and
harmless outside gameplay). Two take `LOCK TABLES` at **runtime**:
`lodge/prizemount.php:14` and `mail/outbox.php:199`. Pages that trigger them
stay out of `Action::run()` until they are rewritten to `SELECT … FOR UPDATE`.

## Side effects that survive a rollback

| Kind | Core sites | Notes |
|---|---:|---|
| Data cache invalidation/update | 128 (`invalidatedatacache` 83, `massinvalidate` 29, `updatedatacache` 16) | A rollback does not undo them; guarded actions do not invalidate keys on rollback (the bank touches none). |
| `Mail::systemMail()` | 18 | Writes the in-game mail row (rolls back) **and** may send e-mail (does not). The e-mail goes out through `Action::afterCommit()`, so in a guarded action only after the commit, and the mail's realtime announcement commits with the row. |
| E-mail transport | 4 (`new PHPMailer` in `Mail.php`, `mail()` in `pages/petition/petition_default.php` and twice in `payment.php`) | Outside guarded actions. |
| HTTP | 6 (`PullUrl::pull` 2, `curl_exec` 2, `fsockopen` 2) | Version check, payment verification; outside gameplay actions. |

## Inline scripts

30 core matches of `<script` (some are checks for the tag, not output). The
largest groups are `src/Lotgd/Forms.php` (5), `pages/mail/*` (7, of which
`case_write.php` 4), `src/Lotgd/PageParts.php`,
`src/Lotgd/Page/PartialRenderer.php` and `src/Lotgd/Newday.php` (2 each) and
the quick-key handler in `src/Lotgd/Page/Footer.php`, which the partial client
replaces. Modules add 52 more. A page whose regions carry an inline script is
not swapped in place (`X-Lotgd-Partial-Fallback: script`).

## Async state

Snapshot taken before Phase 6a: Jaxon was the transport then; since 6a every async call goes through `async/process.php` and `Lotgd\Async\Dispatcher` (see [Phase 6a](ReactiveCore.md)). The rest of this section describes the current policies, polling interval and DOM ownership.

- Endpoint: `async/process.php`, runs with `OVERRIDE_FORCED_NAV`, rate limited
  by `ajax_rate_limit_seconds` (1.0 s), CSRF scope `Csrf::SCOPE_ASYNC`.
- **Session lock**: released early only for the read-only callables –
  `Bans.affectedUsers`, `Commentary.commentaryRefresh|pollUpdates|test`,
  `Mail.mailStatus`, `Notices.status`, `Realtime.poll|region` and
  `Timeout.timeoutStatus`. `commentaryText` deliberately keeps the lock
  because it persists the last-seen comment.
- Polling interval: `check_mail_timeout_seconds` (10 s), for one poll that
  carries mail, timeout and commentary. `check_timeout_seconds` is reserved and
  not used.
- DOM owned by the async client: the header mail slot, the notices stack
  (`.lotgd-notices`) and the commentary blocks. HTMX regions must stay
  disjoint from these.

## State-changing operations and the Phase 2 allow-list

Phase 2 starts with display-only operations. Candidates: `village.php`, `forest.php`
and `inn.php` without `op` (GET). All three call `Events::handleEvent()`
(`village.php:137`, `forest.php:37`, `inn.php:46`) before rendering, which can
start a special event that changes state – so the pre-check must decide
"partial or not" before that call runs, and a page where an event fired falls
back to the read-only recovery path (`badnav.php`) instead of re-executing. Every `op` that changes state stays full-page until
Phase 3 action ids exist.

That was the starting set; the current list is `PartialMode::ALLOWLIST`
(see [ReactiveCore.md](ReactiveCore.md), *Phase 2 – as built*).
