# Upgrading Guide

This document explains how to upgrade from **LotGD 1.3.x** to the new **2.0.x** branch.  
The 2.0 line introduces major architectural changes (Composer, PSR-4, Doctrine, Twig, Async), so please follow these steps carefully.

---

## 1. Requirements

- **PHP 8.3** (minimum)
  Earlier PHP versions are not supported. `composer.json` now requires it as
  well, so Composer's platform check in `vendor/` stops every page on PHP 8.2
  with "Your Composer dependencies require a PHP version >= 8.3.0". Before,
  that check accepted 8.2 and the game ran there untested.
- PHP extensions `mysqli`, `pdo_mysql` and `mbstring`. `installer.php` now
  checks all three before anything else and stops with the missing names;
  previously a server without `pdo_mysql` passed the connection test and
  failed later with "could not find driver".
- Database: MySQL 8.x or MariaDB 10.6+ recommended.  
- Composer installed (`composer --version`).
- A writable cache directory (for Twig templates and async operations).
- CLI access is optional: the installer and the automatic upgrade apply the
  Doctrine migrations without it (see [Updates within 2.x no longer need the installer](#updates-within-2x-no-longer-need-the-installer)).

---

## 2. Backup First

Before doing anything:

- Dump your database:  
  ```bash
  mysqldump -u user -p dbname > backup.sql
  ```
- Copy your `public/` (or `htdocs/`) files, including `dbconnect.php` and the
  `config` directory.
- Ensure you can roll back if something goes wrong.

---

## 3. Update Codebase

1. Replace your old code with the new release (download or `git pull`). On shared webspace without a command line, follow [Updating later](docs/InstallWebspace.md#updating-later) instead of the Composer and CLI steps below.  
2. Keep your `dbconnect.php` and `config` folder (but update as noted below).  
3. Run `composer install` to pull required dependencies.

### Module hook cache cleanup

Automatic module updates and uninstalls now invalidate the shared hook,
prepared-hook and event cache families, including request-local preloads.
Previously, removed registrations could remain in cached lists until expiry.
`DataCache::massinvalidate()` now normalizes filename prefixes like cache
writes do, so prefixes such as `module_prepare` also remove their on-disk
entries. No module API changes or manual hook deletion are required.

### Updates after 2.0.9

The changes below came after the version number moved to 2.0.9. They add no
migration and no setting. Replace the code as usual, with all files: the new
file `src/Lotgd/Modules/FailureGuard.php` is needed.

- **A module that throws no longer ends the page** when it does so in a hook, an
  event or an event's chance. The module is left out; the text it added and its
  changes to the player are taken back (what it already wrote to the database
  stays), and players see one line naming the module. Those who may see error
  details (megausers, or everyone with `show_error_details`) also see the error
  and backtrace. It goes to PHP's error log and, with `notify_on_error`, by mail,
  so keep an eye on the log: a broken module can now stay unnoticed by players.
  The page still ends for the hooks in
  `Lotgd\Modules\FailureGuard::CRITICAL_HOOKS` (login, two-factor, mutes and
  others), inside a database transaction and on a module's own page
  (`runmodule.php`). Details: [docs/Hooks.md](docs/Hooks.md#when-a-module-throws).
- **Module authors: logout.** A module that logs a player out itself calls
  `Lotgd\Accounts::logOut($acctid)` while the session user is still logged in.
  It takes the player off the online lists and runs `player-logout`, which now
  also fires when a player takes a room at the inn.
- **Module authors: redirects in async requests.** `Redirect::redirect()` in a
  request to `async/process.php` or `async/stream.php` answers HTTP 409 with
  JSON (`{"status":"error","error":"redirect","location":"..."}`) and saves
  nothing. An `everyhit` hook that redirects meets this on every async call.
- **Two-factor login.** The `twofactorauth` module is now version 1.0.1; the
  steps of an open challenge work whatever else the browser requests.
- **Live duels** also require `encounter_rounds` in InnoDB, and Aria no longer
  counts as transactional (see *InnoDB* under
  [Live features (reactive core)](#live-features-reactive-core)).
- **Creatures make no power attacks against a level-1 player.**
  `forestpowerattackchance` is otherwise drawn once per exchange of blows.

#### Experience Bar rounding

The bundled Experience Bar now rounds the remaining experience share up, so its
filled width reaches 100% only when the required XP has been earned. Previously
it could appear full while up to almost 1% of the level's XP span was still
missing. No data migration or settings changes are required.

### Updating from 2.0.8 to 2.0.9

1. Replace the code and run `composer install`, as for every update (step 3 above).
2. Open any page: the migrations of 2.0.9 run automatically, as described under
   [Updates within 2.x no longer need the installer](#updates-within-2x-no-longer-need-the-installer).
   `php bin/doctrine migrations:migrate` does the same from the command line. In 2.0.9 itself that works only
   without a table prefix (`DB_PREFIX`); see [Doctrine.md](docs/Doctrine.md#command-line).
3. Run `php bin/modules-refresh` once, so modules are refreshed before players arrive
   (Docker: `docker compose exec -T --user www-data web php bin/modules-refresh`).
4. Nothing else changes until you turn something on. *Game Settings* opens with the table **Live
   features**, which shows what each feature needs; *Turn on the recommended live features* switches on
   what this server can run. Everything about them is under
   [Live features (reactive core)](#live-features-reactive-core), hosting for server-sent events in
   [docs/RealtimeHosting.md](docs/RealtimeHosting.md).

Every player gets two changes right away, whatever the settings: the notices in the upper right
(session countdown, new mail, a new Message of the Day) and, on every bundled skin, mail and the Message of
the Day in a dialog inside the page. Skins of your own: see *For skin authors* in the live features section.

### 2.0.8 is the first release since 2.0.5

2.0.6 and 2.0.7 were never published, so an update from 2.0.5 takes every
change below at once; the [changelog](CHANGELOG.md) lists them under 2.0.6,
2.0.7 and 2.0.8. An installation that tracked `master` and already reports
2.0.7 applies the migrations added since without further steps: the version
changes to 2.0.8, which starts the automatic upgrade described below.

### Docker deployments: the runtime image now serves PHP 8.4

The container image moved from `thecodingmachine/php:8.3-v4-apache` to
`8.4-v5-apache`, because the `v4` line stopped receiving upstream rebuilds in
June 2025 and no longer carries PHP or distribution security patches. The
Composer build-stage image was refreshed to the current `composer:2` digest in
the same change; it only produces the `vendor/` tree and never ships in the
runtime, so it needs no action from operators. All three pinned images —
runtime, Composer, and MySQL — are now current; see [Docker deployment: Status
as of 2026-09](docs/Docker.md#status-as-of-2026-09).

For most deployments this is a rebuild and nothing else: `docker compose up -d
--build web`. The application's supported floor is unchanged at PHP 8.3, so
non-Docker installations are unaffected, and CI runs the test suite on 8.3 and
8.4 alike.

Two things are worth checking if you maintain custom modules or a custom image:

- **Custom modules** now run on PHP 8.4. Code removed in 8.4 or relying on
  behaviour deprecated in 8.3 will surface in the container log
  (`docker compose logs web`). The core itself is clean on 8.4.
- **A derived image or extra ini files.** The new runtime is Ubuntu-based, so
  PHP's configuration directory is `/etc/php/8.4/apache2/conf.d`, not
  `/usr/local/etc/php/conf.d`. A file dropped into the old path is not an
  error — PHP just never reads it. The development override's ini mount moved
  to `/etc/lotgd/php-development.ini` accordingly; if you copied that mount
  into your own Compose file, update it.

The full list of runtime assumptions is in [Docker deployment: PHP runtime
image](docs/Docker.md#php-runtime-image).

### Forwarded-protocol headers are no longer trusted from public peers

`X-Forwarded-Proto` (and the other forwarded protocol headers) decide whether
the application considers a request HTTPS, which in turn decides whether
session cookies carry the `Secure` flag and whether HSTS is sent. Previously an
empty `SECURITY_TRUSTED_PROXIES` list meant *every* source was trusted, so any
visitor could assert the header for their own request.

Now, with no explicit allowlist, those headers are honoured only from loopback
and private network ranges and ignored from public addresses. A reverse proxy
on the same host or on a container network is unaffected.

Action is needed only if **your proxy reaches the application from a public IP
address** — a TLS terminator on a different machine, for example. Set the peer
explicitly; the list now accepts CIDR blocks as well as literal addresses:

```php
// dbconnect.php
'SECURITY_TRUST_FORWARDED_PROTO' => true,
'SECURITY_TRUSTED_PROXIES' => '198.51.100.7, 203.0.113.0/24',
```

The symptom of a missed configuration is a site that works but issues
non-`Secure` session cookies and stops sending HSTS. An explicit list replaces
the private-range default rather than extending it, so include every peer that
terminates TLS.

### Docker deployments using legacy example passwords

The hardened Compose configuration rejects the previously documented
`lotgdpass` and `rootpass` values. Existing `db_data` volumes retain MySQL
credentials independently of `.env`, so those credentials must be rotated
before the upgraded web container starts. Follow the complete, backup-aware
procedure in [Docker deployment: Rotating legacy Docker example
passwords](docs/Docker.md#rotating-legacy-docker-example-passwords); changing
only `.env` will leave the application unable to connect.

### Data cache directory inside the web root

The data cache (`DB_DATACACHEPATH` in `dbconnect.php`) stores whole settings
tables as plain files, including the SMTP password and other values entered
in the game settings. Earlier documentation suggested `data/cache` inside the
game directory. It belongs outside the web root:

1. Create a directory next to the web root, for example
   `/home/you/lotgd-cache` beside `/home/you/public_html`, writable by the
   user PHP runs as. Do not make it writable by everyone (`chmod 777`).
2. Set `'DB_DATACACHEPATH'` in `dbconnect.php` to that directory (no trailing
   slash) and delete the old cache directory. The cache refills itself.

The shipped `.htaccess` now denies the `data/` directory and every
`datacache-*` file, and the Docker virtual host does the same, so a cache that
cannot move is still protected where the server reads those rules. Admins with
configuration rights see a security warning in the game while the cache is
inside the web root.

If the cache was inside the web root on a server that did not deny it (Nginx
without the ported rules, or Apache with `AllowOverride None`), change the
credentials stored in the game settings, starting with the SMTP password.

### Development tools moved to tools/

`vendor/` now holds the production packages only. PHPUnit, PHPStan and
PHP_CodeSniffer, with their dependencies, moved to a separate Composer project
in `tools/`, installed into `tools/vendor/`. That directory is never committed
or deployed. A live installation needs nothing: the download is about 30 MB and
2,400 files smaller, and no test tooling sits in the web root any more.

On a development machine or test server:

1. `composer tools:install` once after pulling this change (as root:
   `composer install --working-dir=tools`, see README). `composer test`,
   `composer static` and `composer lint` work as before.
2. Old copies of the development packages under `vendor/` disappear with the
   pull. Directories git does not track are left behind; `composer static`
   names any that remain so they can be deleted. If `git pull` refuses
   because of local changes under `vendor/composer/` (left by an earlier
   `composer install` on that machine), discard them with
   `git checkout -- vendor/` and pull again.
3. Test classes are no longer registered through `autoload-dev`. A script of
   your own that uses `Lotgd\Tests\` classes requires `tests/autoload.php`
   instead of the root `autoload.php`.

### Updates within 2.x no longer need the installer

An installation that already runs on Doctrine migrations brings its database up
to date by itself. When the game's version (`$logd_version` in `common.php`)
differs from the `installer_version` setting, or when the code ships a
migration newer than the one recorded in the `schema_migration` setting (a
development branch or a hotfix that adds a migration without a new version),
the first page request applies the pending migrations, records the new version
and the newest migration, and serves the page. An installation that has no
`schema_migration` yet records it on the first request after this update; that
request finds nothing to migrate. Requests
arriving meanwhile see the "upgrade in progress" page. A failed migration keeps
the game on that page, is logged to the game log (category `maintenance`) and
PHP's error log, and is retried at most once a minute.

- **Shared webspace:** upload the new files, delete `installer.php` (the game
  refuses to run while it exists), open the game. No installer run.
- **Docker:** pull or rebuild and restart. Running `bin/doctrine
  migrations:migrate` yourself is optional. This also fixes a lock-up: a
  completed container removes `installer.php`, so the first release with a new
  version number would have left every container on "Upgrade Needed" with no
  installer to finish it.
- The superuser **Diagnostics** page lists migrations that are still pending
  (for example after an upload that delivered the new version before a file
  in `migrations/`) and applies them on request.

Upgrades from **1.x**, which have no Doctrine migrations table yet, and fresh
installations still go through `installer.php`. A container needs neither:
`php bin/install --admin=NAME` installs from the command line (see
`docs/Docker.md#installing-from-the-command-line`).

The game also checks that the upload is complete. It ships a list of the
files every installation needs (`src/Lotgd/Upgrade/shipped-files.txt`;
modules, themes and images are not on it, since you may remove those). When
one is missing:
- the installer names it instead of starting;
- the automatic upgrade waits instead of migrating, and its page names the
  file;
- the Diagnostics page reports it under *Shipped files*.

The list names the game version it belongs to, so an old list left over
from the previous version does not count until the new one has arrived.
Containers skip the check, because an image is always complete.

The database user needs the rights to change the schema (`CREATE`, `ALTER`,
`INDEX`, `DROP`), which the installer already required. On shared hosting the
database user normally has them.

### Passwords containing a backslash

The login used to remove backslashes from the password before comparing it,
while registration and the preferences page stored the password as typed. A
player whose password contains a backslash could therefore not log in. The
login now compares the password exactly as typed.

The one password stored without its backslashes is an administrator's created
by the installer, which removed them as well. Such an account still logs in
with the password as it was typed at installation, and, as before, also without
the backslashes. The stored hash is left as it is, because nothing tells such a
password from a mistyped one; changing the password in the preferences stores
it as typed. Nothing needs to be done.

### The login after a validation link no longer uses the password hash

After a player validates an email address or opens a forgotten-password link,
`create.php` offers a button that logs them in. That button used to post the
account's stored password hash as `!md52!<hash>` with `force=1`, and
`login.php` accepted it. It now posts a single-use token from
`Lotgd\Security\ValidationLogin`, which is valid for five minutes in the
browser session that opened the link.

- `login.php` rejects `!md52!` passwords. A module that built such a form
  must call `ValidationLogin::grant()` and render `ValidationLogin::button()`
  instead.
- `force=1` no longer bypasses the "server full" check. Only the validated
  login does.
- Links already sent by mail keep working: the stored tokens are compared as
  before, only new ones are random.

### Changing the password or email address takes the current password

The preferences page asks for the current password before it changes the
password or the email address. Other preferences save without it.

A player who logs in through a forgotten-password link does not know the
current password. That session may set a new password once without it,
within 30 minutes of the login. The page says so above the form. The email
address still takes the current password.

New passwords need at least 8 characters. The minimum is the setting
*Minimum length of a new password* (`passwordminlength`) under Account
Creation. It applies whenever a password is set: at registration, in the
preferences, in the user editor and for the installer's administrator. Existing passwords keep
working whatever their length. Set it to 4 to keep the old rule.

### Failed logins no longer keep the password

`faillog.post` used to hold the whole form of every failed login, including
the password that was tried. It now holds only the name that was tried.

Migration `Version20250724000025` clears the column in existing rows. It runs
with the other migrations of the update: automatically on the first page
request after a version change, or from the Diagnostics page. Nothing else
reads the column. The failed-login count behind the automatic ban uses the
date, address and account, which are unchanged.

---

### Version check against GitHub

Core News and a notice in the Superuser Grotto now compare the installed version
with the latest release on GitHub, and Core News also shows the development
version on `master`. The setting `versioncheck` (*Game Setup*, on by default)
turns this off; see the Administrator Guide. The unused setting `corenewspath`,
a leftover of the old custom news URL, is no longer offered; a stored value is
ignored.

### Bold and italic in player texts

*Game Settings* has a new section **Text formatting** with one switch per area:
`formatting_commentary` (chat, default off), `formatting_bio` (default off), `formatting_mail` and
`formatting_clan` (default on). The defaults keep what each area did before: chat and bio removed the codes,
mail and clan texts rendered them. What changes is that a text now closes the bold and italic it opens, so
none of them reaches past it.

The same section has `commentary_emoji` for emoji in chat lines (default *Keep them*). *Remove pictographs*
removes faces, objects, flags and the like but keeps text symbols such as ©, ™ and arrows; *Remove everything
Unicode marks as emoji* removes those too. It applies when a line is shown, like bold and italic: lines are
stored as written, so switching it on also cleans older lines and switching it off brings them back. The
comment preview follows it. Modules can use `Sanitize::stripEmoji($text, $mode)` with the same modes
(`Sanitize::EMOJI_KEEP`, `Sanitize::EMOJI_PICTOGRAPHS`, `Sanitize::EMOJI_ALL`).

For module authors:
- `Sanitize::userFormatting($text, Sanitize::formattingAllowed('<area>'))` gives a player's text as it may be
  shown: balanced where allowed, `b` and `i` made literal where not (other codes are left as they are).
- `Sanitize::commentSanitize($text, Sanitize::USER_FORMATTING)` keeps `b` and `i` while neutralising the other
  codes.
- `Forms::previewField()` takes `$formatting` (last parameter, default `false`) to show bold and italic in the
  preview.
- `Output::getOutput()` now really closes tags left open at the end of a page. A page relying on an open tag
  reaching into the footer no longer gets that.

### Live features (reactive core)

This release can change pages in place, push mail, chat and stats to an open page, run guarded transactions and
let players duel live. All of it is **off until you turn it on**, except a few changes that apply to everyone
(listed under *What changes for everyone* below). How it works inside is in
[docs/ReactiveCore.md](docs/ReactiveCore.md); hosting for server-sent events is in
[docs/RealtimeHosting.md](docs/RealtimeHosting.md).

#### At a glance

1. Update as usual. The migrations below run by themselves on the first page request (or with
   `php bin/doctrine migrations:migrate`); nothing reads the new tables until a feature is on.
2. Open *Game Settings*. The table **Live features** at the top shows each feature, whether it is on, and what
   keeps it off: a setting it needs, a table that is missing or not InnoDB, a pending migration, or a default skin
   without regions.
3. *Turn on the recommended live features* switches on, in one go, those of `guarded_actions`, `partial_render`,
   `realtime_enabled`, `grants_enabled` and `live_encounters` this server can run. Each change is logged and runs
   the hook `changesetting`, like a saved form. Server-sent events stay a choice of their own because they depend
   on the host.
4. Players who never chose in their preferences get partial rendering once it is on (`partial_render_default`). A
   player who turned *Change pages in place* off keeps it off.

#### For operators

**Settings** (*Game Settings*):

| Setting | Default | Needs | What it does |
|---|---|---|---|
| `partial_render` | off | a skin with regions | Pages change in place instead of loading in full. |
| `partial_render_default` | on | `partial_render` | Players who never chose get partial rendering. |
| `guarded_actions` | off | InnoDB `accounts`, `action_log`, `mail` | Bank bookings run once per form, in one transaction, with the account's version checked. |
| `realtime_enabled` | off | partial rendering, InnoDB outbox tables | New mail, incoming transfers, chat lines and grants reach the open page. |
| `realtime_transport` | `poll` | `realtime_enabled` | `poll` every `realtime_poll_seconds` (10), or `sse`: one open stream per player for `realtime_stream_seconds` (50). |
| `realtime_stream_max` | 0 | `sse` | Most streams open at once (0 = no limit); a player above it polls instead of waiting for a worker. |
| `realtime_retention_hours` | 24 | | How long relayed events are kept. |
| `grants_enabled` | off | `guarded_actions`, InnoDB `granted_navs` | Clan officers get a one-time link to accept an applicant, valid `grant_ttl_hours` (168). |
| `live_encounters` | off | realtime, grants, guarded actions | *The Duelling Ground*: presence, live challenges (`encounter_challenge_seconds`, 120) and duels in rounds (`duel_round_seconds` 20, `duel_max_rounds` 30); `duel_announce_inn` (on) tells the inn when a duel begins. A *serious* duel follows the PvP settings (`pvp`, `pvprange`, `pvpimmunity`, `pvpminexp`, `pvpattgain`, `pvpattlose`, `pvpdefgain`, `pvpdeflose`, `pvphardlimit*`) and spends one of the challenger's `playerfights`; `pvp.php` then also offers the warriors who are awake a live duel. |
| `notices_poll_seconds` | 60 | | How often every page looks for new mail and a new Message of the Day (0: only on page changes). |

**Migrations** (all applied by the automatic upgrade):

| Migration | Adds |
|---|---|
| `Version20261020000001` | `accounts.page_revision` |
| `Version20261021000001` | `accounts.version`, table `action_log` |
| `Version20261022000001` | tables `events`, `event_deliveries`, `relay_sequence` |
| `Version20261023000001` | table `granted_navs` |
| `Version20261024000001` | table `realtime_streams` |
| `Version20261025000001` | tables `presence`, `encounters`, `encounter_slots` |
| `Version20261026000001` | `encounters.stakes`, `encounters.data`, table `encounter_rounds` |
| `Version20261027000001` | `encounters.winner`, `encounters.loser` |
| `Version20261028000001` | `modules.filehash` |
| `Version20261029000001` | `modules.partial` |

`accounts.version` is in use as soon as its migration ran, whatever the settings: every save that changes the game
state moves it on by one (a transfer moves the recipient's on). Seeing a page (`laston`, the navigation, the page
revision) does not.

**InnoDB.** Guarded actions, the outbox, grants and encounters need their tables in InnoDB (MariaDB's XtraDB
counts too, Aria does not: it cannot roll a transaction back); an installation upgraded from an old release may
still have MyISAM or Aria tables, and the feature then stays off and the *Live features* table says why. Check with
`SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE();` and convert with, for
example, `ALTER TABLE accounts ENGINE=InnoDB;`.

**Cron.** If a daily cron job runs `cron.php`, add bit 16 (`php cron.php 31` instead of `15`): it relays events an
interrupted request left behind. Do not run a mask with bit 1 more often than once per game day; it performs the daily reset. Events are relayed right after each change anyway. The daily cleanup removes old
`action_log`, event, presence and encounter rows; a decided duel keeps one small row for the duel record.

**Files and endpoints.** Upload `assets/` with the rest (htmx 2.0.11 ships in `assets/vendor/htmx/`). Every async
call goes to `async/process.php` and needs the header `X-Lotgd-Async: 1`, else the answer is `400` (the shipped
client sends it; a page loaded before the upgrade needs a reload). The realtime poll follows
`ajax_rate_limit_seconds`. With `sse`, `async/stream.php` must be reachable too and must not be
buffered or compressed by any proxy. Each streaming player holds one PHP worker and one database connection
while online. Too few workers make every page wait, so set `realtime_stream_max` below your workers: a player
above it polls instead. Size workers and `max_connections` with the measurements in
[docs/RealtimeHosting.md](docs/RealtimeHosting.md).
On shared webspace keep `poll`. `async/poll.php` and Jaxon are gone; web server rules that mention them can go.
`config/async.settings.php` keeps its keys (rate limit, `csrf_mode`, intervals).

**Log lines.** `Jaxon csrf`, `Jaxon rate limit hit`, `Jaxon authorization:` and `Jaxon bad request` are now
`Async csrf`, `Async rate limit hit`, `Async authorization:` and `Async bad request`. Adjust alerts that match the
old text; the advice to move `csrf_mode` to `enforce` now refers to `Async csrf`.

**Modules after a deploy.** `Modules::inject()` now upgrades a module only when its file's content changed
(`modules.filehash`), not when only its modification time did, as after a new image or a checkout. The first
deploy with this change still upgrades them once. Run `php bin/modules-refresh` after an update to do that before
players arrive (Docker: `docker compose exec -T --user www-data web php bin/modules-refresh`). *Reinstall* in the module manager still forces an upgrade.

**The Doctrine metadata cache** is keyed to the entity files, so new columns are picked up without clearing it by
hand.

#### What changes for everyone

These apply whatever the live settings are:

- **Session timeout, new mail, new Message of the Day** show as notices in the upper right of every full page of a
  logged-in player (`<meta name="lotgd-session">`, `assets/js/lotgd.notices.js`), with *Stay logged in* and *Read*.
  `start_timeout_show_seconds` and `never_timeout_if_browser_open` in `config/async.settings.php` now apply to
  every player, not only those with the AJAX preference.
- **Mail and the Message of the Day open in a dialog** inside the page on every bundled skin, Twig and legacy.
  With *Force the MOTD popup* (`forcedmotdpopup`) a new MOTD opens there by itself, so the module
  `motd_js_popup` is no longer needed; deactivate it to avoid two popups.
- **A stale link is turned away.** For players with partial rendering, a link followed from a page that another tab
  or device has already left shows the latest page (`badnav.php`) instead of running a second time; Back and
  Forward show the latest page.
- **Player names are text.** A name, a clan's short name, a weapon and an armour are escaped wherever they are
  written into a page, colour codes kept (`Lotgd\Security\Escape::gameText()`). A name that held HTML on purpose
  now shows it as text.
- **The chat checks on posting.** The hook `insertcomment` (`mute`, `mutemsg`) and the daily posting limit now
  apply when a line is posted, not only when the form is drawn.
- **Clan membership** changes ranks and removes players only within the officer's own clan.
- *Game Settings* use the preferences' table (search field and tabs, *All* first); the preference *Show config
  sections in tabs* (`tabconfig`) no longer applies there. A `showFormTabIndex` row left in `settings` or
  `module_settings` by earlier saves is unused and may be deleted.

#### For module authors

- **Pages that change in place.** A page swaps in place only if it is on `Lotgd\Page\PartialMode::ALLOWLIST` or, for
  `runmodule.php`, if the module declares it in its info:

  ```php
  // Pages by GET, forms by POST; '' is the page without an op.
  'partial' => ['GET' => ['', 'list', 'enter'], 'POST' => ['buy']],
  ```

  The declaration is stored with the module the next time it is used (or by `bin/modules-refresh`); no reinstall
  is needed, and a module without the key is unchanged. Declare only pages whose links and form targets the page
  granted (`addnav()`, `addnav('', $target)`); leave out pages that log out or open a popup (a redirect still works:
  it becomes a page change). A module with `override_forced_nav` must call `do_forced_nav()` itself on those pages
  (as `cities` does). Module administration (`admin=1`) always loads in full. `cities` and `lovers` declare their
  pages.
- **No inline scripts on such pages.** A page that prints `<script>` or adds to `<head>` (`Output::addHeadMarkup()`,
  `Output::requireVendorAsset()` on that page only) falls back to the stored page, once, without running twice;
  the answer carries `X-Lotgd-Partial-Fallback` with the reason (for `script`, `X-Lotgd-Partial-Fallback-Detail` names
  the region and the start of the tag). Use instead: `autofocus` for focus,
  `Forms::previewField()` for a colour preview (`$talkline` may be `false`; `$formatting` shows bold and italic),
  `Forms::dataTableAttributes()` on a `<table>` for sorting and searching, and in the dialog the declarative
  attributes documented in `assets/js/lotgd.overlay.js` (or check `Overlay::isRequested()`).
- **Forms.** A module form posts as before unless declared under `POST`. A form the server does not take in place
  is sent again as an ordinary page change (`X-Lotgd-Resubmit`). A page lists only its own forms that post in
  place (`<meta name="lotgd-partial-forms">`), no longer the whole allow-list. `Forms::showFormTabbed()` writes no script any
  more; its tabs and search come from `assets/js/lotgd.showform.js` (`.prefs-tabs`, `[data-showform-tab]`,
  `.is-active` instead of the old `#showFormTablist…` buttons).
- **Popup links** get the dialog with `Lotgd\Page\Overlay::attribute()` on their `<a>`.
- **Async.** Browser code calls `lotgd.async.call('Class', 'method', [args])`. Server handlers register through the
  hook `async-handlers` (`['Name' => FQCN]`) and return `Lotgd\Async\Response` (`assign`, `append`, `title`, `call`,
  `data`) instead of `Jaxon\Response\Response`. `window.getJaxonHandlers()`, `window.Lotgd.Async.Handler.*` and `window.jaxon.config.requestURI` remain as
  a deprecated shim until the next major release ([docs/Deprecations.md](docs/Deprecations.md)). New calls:
  `Timeout.keepAlive()`, `Notices.status`; `Timeout.timeoutStatus` answers `data.session.remaining` and
  `Mail.mailStatus` answers data (`notices`) instead of assigning `#maillink`, setting the title and calling
  `lotgdMailNotify`.
- **Gone from the page:** `<div id='notify'>` and `<div id='maillink'>`. A module that wrote into `#notify` needs an
  element of its own.
- **Guarded actions.** `Accounts::saveUser()` is now `Accounts::persist()` followed by `Accounts::finishRequest()`,
  unchanged in behaviour. Code that may run inside `Action::run()` must not take `LOCK TABLES`, run DDL or
  `OPTIMIZE TABLE`; `module_sem_acquire()` throws a `LogicException` there. A write to an account's game state
  should move its version on (`… version = version + 1`), as the core does everywhere. `Mail::systemMail()` sends
  its e-mail after the guarded action it is part of commits.
- **Realtime.** Announce a change to a player's open page with `Realtime::announce('user-' . $acctid, '<type>',
  ['region' => 'mail'|'stats', 'version' => <int>])`, or `Realtime::publish()` inside `Action::run()`. New comments
  are announced by `injectrawcomment()`/`Commentary::injectRawComment()`; a module that inserts into `commentary`
  with its own SQL is not announced. The async comment calls answer only for a section a page showed the player
  (`Commentary::mayRead()`): module JavaScript asking for a section its page never rendered with
  `viewcommentary()`/`commentDisplay()` gets nothing.
- **Grants.** `Nav::grant($acctid, $action, $target, $groupKey, $text, $viewLink, $ttlSeconds)` offers a player a
  one-time link; the page behind it uses it with `Grant::claim()` inside `Action::run()` and still checks fresh rows.
- **Hooks.** `presence-place` (`['script', 'place']`) names the place of a module page; places in
  `Presence::PEACEFUL` (village, inn, gardens, arena) may be challenged. `encounter-accepted` (`['encounter']`) runs
  after an acceptance commits; announce what happens in the encounter on `Encounter::channel($id)` with
  `Realtime::publish()` inside `Action::run()`. `duel-finished` (`['encounter', 'outcome', 'payout']`) runs after a duel's end
  commits. `pvpwin` and `pvploss` do **not** run for a duel; buffs and companions do not count in one.
- **Fights.** Links added through `fightnav-specialties` work unchanged in place.

#### For skin authors

- Every bundled Twig skin and legacy template declares `regions` and `overlay`. A skin of your own keeps whole pages
  and popup windows until it marks its regions and declares them: `"regions": true, "overlay": true` in a Twig skin's
  `config.json`, or a `<!--!config-->` section in a legacy template. The region contract is in
  [docs/ReactiveCore.md](docs/ReactiveCore.md) (*Region contract for Twig skins*), the walk-throughs in
  `templates_twig/README.md` and `templates/README.md`; `tests/Templates/RegionContractTest.php` and
  `tests/Templates/LegacyRegionContractTest.php` check the result.
- A skin that brings its own htmx: its requests get ordinary full pages and plain redirects. The game answers with
  regions, `HX-Redirect` and its fallbacks only to requests that opt in with `X-Lotgd-Client: partial` (as
  `assets/js/lotgd.partial.js` does). Such a skin does not declare `regions`, or the game turns `partial_render` off; do not
  load both clients on one page. Why `HX-Redirect` cannot be switched off while the game's client runs:
  [docs/ReactiveCore.md](docs/ReactiveCore.md) (*Why `HX-Redirect`*).
- Header slots are `motd`, `mail`, `petition`, `petitiondisplay` and `grants`. A skin that styled `#maillink` styles
  `[data-lotgd-slot="mail"]` instead. Mobile menus marked `data-lotgd-close-on-swap` close after a swap.
- The dialog takes `--lotgd-overlay-bg`, `--lotgd-overlay-fg`, `--lotgd-overlay-border` and
  `--lotgd-overlay-scheme` (`dark`, or `light dark` for a skin that follows the system) from the skin; without them
  the dialog is dark.
- With `partial_render` on, `PageParts::mailLink()` (and so `{mail}` and `maillink()`) ends with a dot,
  `<span class='lotgd-live …'>`. `assets/css/lotgd.partial.css` loads on every full page (not in popups) and styles it (`.lotgd-live`,
  `--on`/`--off`) and the notices (`.lotgd-notices`, `.lotgd-notice`, `.lotgd-notice--mail`,
  `.lotgd-notice--motd`, `.lotgd-timeout`, `.lotgd-timeout--expired`); a skin can restyle or hide them.

## 4. Run Legacy Upgrade (1.x → 2.x bridge)

If you are coming directly from **1.3.2** (or earlier 1.x):

1. Open `installer.php` in the browser.
2. Run the **legacy upgrade** script.  
   - This brings your schema in line with the pre-Doctrine format.  
   - It also fixes historical issues (prefixes, indexes, null defaults).
3. Confirm the installer reports success.

---

## 5. Run Doctrine Migrations

Copying the new files alone is **not** a complete upgrade. Before permitting
players to log in, either finish the browser installer or run the Doctrine
migration command below. Migration `Version20250724000021` widens
`accounts.password` for bcrypt hashes and adds `accounts.password_algo`; logins
before those schema changes can truncate new hashes or fail.

Once the legacy upgrade is complete:

1. In your project root, run:
    ```bash
    php bin/doctrine migrations:migrate
    ```
2. The command reads `src/Lotgd/Config/migrations.php` and
   `src/Lotgd/Config/migrations-db.php` by default. If you use custom paths,
   supply `--configuration` and `--db-configuration` flags with the appropriate
   locations.
3. This will apply all new **2.x schema changes**.

With a table prefix (`DB_PREFIX`), skip this command and let the first page
request apply the migrations: the command line does not know the prefix, see
[Doctrine.md](docs/Doctrine.md#command-line).
4. Watch for any DB prefix issues — these are now supported and should migrate correctly.


### Password recovery for ancient accounts

The browser installer immediately converts the administrator credential used
to authorize an ancient upgrade to bcrypt. It preserves all other 32-character
MD5-shaped values because a single-MD5 hash and a double-MD5 hash cannot be
distinguished without knowing the plaintext password. It also does not guess
that arbitrary short database values are plaintext passwords. Players whose
single-MD5 or plaintext credentials cannot be verified must use the **Forgotten
Password** flow (or have an administrator set a new password); operators must
not apply another MD5 pass to stored account values.

### Advanced admins: CLI-only upgrade

If you prefer to skip the browser installer after copying a new **2.x** release,
you can complete the upgrade purely from the command line:

1. Copy the new release files over your existing installation (preserving the
   `config/` directory).
2. Run Composer to refresh vendor dependencies:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Execute the Doctrine migrations (not with a table prefix; step 4 does it then):
   ```bash
   php bin/doctrine migrations:migrate
   ```
4. Open the game. Its first page request finds nothing left to migrate and
   records the new version in the `installer_version` setting, so no manual SQL
   is needed. Step 3 is optional as well: without it, that first request applies
   the migrations itself.

Skipping the browser installer is **only** safe when you already
have an upgraded **2.x** database; fresh installs and legacy bridge upgrades
still need the web installer to seed legacy SQL data and verify required
modules.

---

## 6. Configuration Changes

- **Logging consolidation (this release)**
  - **New: `show_error_details`** (Error Notification section, default off).
    Detailed error output — message, file path, backtrace — used to be published
    to *every* visitor whenever `debug` was on. `debug` turns on page and hook
    profiling and its own warning text talks about load, so an operator enabling
    it to find a slow page had no reason to expect backtraces to become public.
    Detail is now shown to megausers, or to everyone only when this new setting
    is switched on deliberately. **If you relied on `debug` to see errors on a
    live site, enable `show_error_details` after upgrading.**
  - **New: `expiredebug`** (Server Maintenance / Debugging, default 7 days).
    The `debug` table had no retention at all and grew by two rows per page view
    plus one per module hook for as long as `debug` stayed on. It now carries a
    `date` column (migration `Version20250724000024`) and is trimmed by the
    comment cleanup cron routine like every other log table. Set it to `0` to
    keep the old unbounded behaviour.
  - Security-relevant outcomes — a denied superuser page, a refused CSRF token,
    a failed login, an automatic ban, a 2FA failure or lockout, a denied async
    call — now all go to **one** place: the game log under the `security`
    category, and PHP's error log with a matching `diag=` correlation id.
    Several of these were previously only in the per-character debug log or only
    in `error_log`. Nothing needs configuring; the entries simply appear in
    `gamelog.php` where the severity filter can reach them.
  - Events an unauthenticated caller can repeat at will — an individual failed
    login, an async authorization denial — stay in the error log only, so a
    caller cannot drive one database row per request. The durable outcome is
    what gets persisted: the automatic ban, not each guess.
  - Game log categories are a closed vocabulary now (`Lotgd\GameLog::CATEGORY_*`).
    `char expiration` and `char deletion failure` became `expiration`, and
    `comment expiration` became `maintenance`, with failure carried by the
    **severity** rather than by a separate category. Existing rows keep their old
    category strings, so both appear in the category navigation until they age
    out of the retention window.

- **Async (Ajax)**  
  - Config is in `config/async.settings.php`.  
  - Default rate limit: one request per second for each call (handler) and session (`ajax_rate_limit_seconds`).  
  - Requests beyond this return HTTP 429. Adjust if needed.
  - **New: `csrf_mode`** — `off`, `log` (new default) or `enforce`. The async
    endpoint now issues a per-session CSRF token and expects it back in an
    `X-LotGD-Csrf` header. Existing installs pick the default up automatically,
    because the loader merges `config/async.settings.php` over the shipped
    `.dist` defaults, so **no action is required to upgrade**.
  - **Still ships as `log`**, and the reason has changed. The transport is now
    verified — the client runtime (Jaxon until Phase 6a, now `assets/js/lotgd.async.js`) is served from your own installation
    instead of a CDN, and the header was confirmed to reach the server in a
    real browser against those files. What remains is the upgrade itself.
  - That check found a real defect, which is why the earlier release would have
    logged a failure on every poll: Jaxon defaults `httpRequestOptions.mode` to
    `no-cors`, under which the browser silently drops every non-safelisted
    request header — on same-origin requests too. The Jaxon client
    was fixed to `same-origin`; its replacement `assets/js/lotgd.async.js` uses
    `same-origin` too.
  - Set `'csrf_mode' => 'log'` if you carry local modifications to the async
    client and want evidence first. Failures are recorded as
    `Async csrf <reason>` in `error_log` (`Jaxon csrf <reason>` before Phase 6a), naming the handler.
  - A browser tab left open across the upgrade holds the **old** inlined client,
    which has neither the `same-origin` fix nor the recovery handler added here.
    Enforcing immediately would leave those tabs polling into a 403 with nothing
    but a manual reload to fix it, which is why this stays on `log` for now.
  - **When to promote:** deploy, let open tabs age out (any page load delivers
    the new client), confirm `error_log` carries no `Async csrf` lines, then set
    `'csrf_mode' => 'enforce'` at a time of your choosing. Clients rendered
    after the upgrade recover on their own: a refusal stops the polling loop and
    reloads the page once, guarded in `sessionStorage` so a persistent failure
    cannot turn into a reload loop.
  - Lines naming `TwoFactorAuthPasskey` are the deliberately observe-only
    pre-login pair and never refuse anything; other handlers are the ones to act
    on.
  - Only logged-in callers are recorded, so the log stays about players. An
    unauthenticated request is refused on authentication whatever its token
    says, and logging it would mean the signal never falls quiet: a tab whose
    session timed out keeps polling with the token inlined into the page it came
    from, and a bare POST to the endpoint carries no token at all. Neither says
    anything about whether the transport works.
  - Since the live features, async calls also carry game actions: with
    `live_encounters` on, a duel round's choice goes through `async/process.php`.

- **Async client assets**
  - The async browser client is no longer fetched from `cdn.jsdelivr.net`. It
    ships in `assets/js/lotgd.async.js` (Jaxon's runtime in `async/js/vendor/jaxon` before Phase 6a) and is served from your own installation.
    Nothing to configure; the files are part of the release archive.
  - If your deployment blocks or rewrites `/assets/js/`, allow it: without those
    files the async layer does not load at all.
  - `tests/Async/check-jaxon-assets.sh` (before Phase 6a) verified the vendored Jaxon files; it is removed together with them.

- **Mail**  
  - Uses **PHPMailer** via Composer.  
  - Check your SMTP settings in *Game Settings* (the `gamemail*` settings: host, user name, password, SMTP authentication, security mechanism and port).  
  - Without an SMTP password the game sends through the server's `sendmail`.

- **Templates**  
  - **Twig** is now the default.  
  - Templates live under `templates_twig/<skin>/`.  
  - Each skin requires a `config.json` and core files (`page.twig`, `popup.twig`).  
  - Old `.htm` templates still work but are deprecated.
  - Head rendering now supports `headscript_pre` and `headscript_mid` hook buckets, and base layouts emit head assets in the order: `headscript_pre`, Bootstrap assets, `headscript_mid`, `templates/common/colors.css`, template-specific styles, then `headscript`/`script`.

- **Doctrine Mapping**  
  - Entity mappings now rely on PHP attributes; annotation-based mappings are no longer supported.  
  - Ensure custom entities use attributes and remove any legacy annotation tooling dependencies.

- **Performance Defaults**  
  - Output compression via zlib is enabled by default when the `zlib` extension is present. Disable at the PHP level if undesired.  
  - Data cache requires a writable directory: set `DB_USEDATACACHE=1` and `DB_DATACACHEPATH=/path/to/cache` in `dbconnect.php`. The app will warn admins if the path is missing or not writable, even if a temporary fallback directory is used for resilience; those warnings are intentional and should be addressed by setting a stable, writable path.  
  - Twig will cache compiled templates under `<datacachepath>/twig` when writable; otherwise it runs without caching.
  - Runtime hardening is initialized before `session_start()` in `common.php`. Optional rollout switches live in `dbconnect.php` (`SESSION_COOKIE_*`, `SECURITY_*` keys described in `SECURITY.md`).

### Security rollout checklist (TLS / proxy / HSTS / CSP)

1. **Confirm HTTPS detection**
   - Verify your reverse proxy sets `X-Forwarded-Proto: https` for TLS traffic.
   - Enable `SECURITY_TRUST_FORWARDED_PROTO=true` and define `SECURITY_TRUSTED_PROXIES` with your proxy IPs.
   - Validate that direct HTTP requests do not report HTTPS accidentally.
2. **Session cookie rollout**
   - Keep `SESSION_COOKIE_SECURE_AUTO=true` (default).
   - Start with `SESSION_COOKIE_SAMESITE=Lax`; move to `Strict` only after verifying login/payment and cross-site flows.
3. **Header rollout**
   - Keep `SECURITY_HEADERS_ENABLED=true`.
   - Start with `X-Frame-Options` default; migrate to CSP framing with:
     - `SECURITY_USE_CSP_FRAME_ANCESTORS=true`
     - `SECURITY_CSP_FRAME_ANCESTORS='self'` (or stricter)
4. **HSTS phased enablement**
   - Enable with a low initial max age:
     - `SECURITY_HSTS_ENABLED=true`
     - `SECURITY_HSTS_MAX_AGE=300`
   - Increase `SECURITY_HSTS_MAX_AGE` gradually after validation.
   - Add `SECURITY_HSTS_INCLUDE_SUBDOMAINS=true` only when every subdomain is HTTPS-ready.
   - Add `SECURITY_HSTS_PRELOAD=true` only when you fully satisfy browser preload requirements.
5. **Session fixation controls**
   - Ensure custom authentication or privilege elevation code paths call session ID regeneration similarly to `login.php` after authentication success.

---

## 7. Breaking Changes

- **Removing a comment takes a posted button, and posting one takes the talk
  form's token.** `[Del]` beside a comment line was a link to
  `?removecomment=N`, and `addCommentary()` deleted the line on that link
  alone. It checked neither the token nor the rights the link is shown for:
  only the navigation allowlist stood in the way, which a page exempt from
  forced navigation does not have, and a link on another site could make a
  moderator's browser follow a removal URL it had been granted. `[Del]` is now
  a `Forms::postButton()` (`Commentary::removeButton()`). A removal needs the
  page's form token and `SU_EDIT_COMMENTS`, or `SU_IS_GAMEMASTER` for the game
  master's own line. The comment the talk form posts is refused without the
  form token the form has carried since September 2026.

  **Module authors:** a module that builds its own `removecomment` link, or its
  own form posting `insertcommentary`, stops working. Use
  `Commentary::removeButton()` for the first. For the second, render
  `Forms::csrfField()` into the form; the field must belong to the script the
  form posts to.

- **The `linkbutton` class is gone from the tree; those buttons now carry
  `button`.** It was used at 17 call sites -- `taunt.php`, `titleedit.php`,
  `masters.php`, `deathmessages.php`, `creatures.php`, `donators.php`,
  `modules.php`, `configuration.php`, the ban pages and clan membership -- and
  **none of the themes shipped with the game define it**, legacy or Twig. In a
  stock installation those buttons have therefore always rendered as bare
  browser chrome. They are still buttons and still boxes; the boxes are now the
  theme's.

  **Theme authors:** the class *was* on the rendered controls, so if your own
  stylesheet has a `.linkbutton` rule, it was matching and it will now stop.
  Move it to `.button` -- which those controls now carry, and which every
  bundled theme already styles -- or to a selector for the page in question.
  Those controls no longer have a class of their own to target; ask if you want
  one back.

- **`motd-del` and `user-del` are gone the same way.** That sweep searched for
  the literal string `linkbutton`, so it missed two buttons carrying the same
  defect under different names: the Del button in the MoTD editor
  (`src/Lotgd/Motd.php`) and the one that deletes a player's account
  (`pages/user/user_.php`). Neither class was defined in any stylesheet either.
  Both now carry `button`, so those two buttons change from browser chrome to
  the theme's styling. The same note to theme authors applies: a custom
  `.motd-del` or `.user-del` rule was matching and will now stop.

  A test enforces the rule from here on. `tests/Forms/ButtonClassesAreStyledTest`
  reads every class handed to `Forms::postButton()` or `formActionButton()` and
  fails if no stylesheet defines a selector that a `<button>` could match --
  which is stricter than "is it defined", because `a.motd` is defined in every
  theme and still cannot style a button. **If you add a button class, add a rule
  for it, or use `button`.**

- **Every bundled stylesheet gained an action-row block, and `.button` now
  carries its own padding.** This is the part theme authors have to copy.

  Two things made a themed row impossible before. A `<button>` gets its inner
  spacing from the browser and an `<a>` does not, so a link and a button
  standing next to each other were different heights; and no bundled theme set
  `padding`, `display` or `text-decoration` on `.button` at all, so a link
  wearing the button class rendered as underlined text in a box drawn tight
  around the letters. The block below fixes both, and adds the row container
  itself. It is geometry only -- colour, border and font still come from your
  own `.button` rule -- so a theme that takes it verbatim stays itself.

  **Append it to your stylesheet**, at the end, so it wins over whatever order
  your own rules are in:

  ```css
  /* --- Action rows --- */
  .button {
      padding: 2px 8px;
  }

  a.button,
  span.button {
      display: inline-block;
      text-decoration: none;
      cursor: pointer;
  }

  span.button[aria-disabled="true"] {
      cursor: default;
      opacity: 0.6;
  }

  .action-bar,
  .mail-nav {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 4px;
      margin-bottom: 4px;
  }

  .action-bar__link,
  .mail-nav__link {
      display: inline-flex;
      align-items: center;
      text-decoration: none;
  }

  /* Only the descendant inherits, never the control itself. */
  .action-bar__link a,
  .mail-nav__link a {
      color: inherit;
      text-decoration: none;
  }
  ```

  What changes visibly if you take it: buttons get 2px/8px of padding where
  they previously had the browser's own, and the mail row's controls gain two
  pixels of vertical padding (its horizontal 0.5rem was already 8px). Themes
  that had no `.mail-nav` rule at all -- `jade`, `yarbrough` and the legacy
  `puritanic_ai` -- get a wrapping row instead of controls laid out inline.

  `.action-bar` is new and is the class the administration rows will use.
  `.mail-nav` is unchanged in meaning. `a.button` and `span.button` are new
  selectors, not new classes: if you already style `.button`, they inherit it.

- **The administration rows are action bars, and the brackets are gone.** The
  `[ Edit | Delete ]` idiom in the weapon, armour, creature, master, taunt,
  title, death-message, mount, companion, MoTD and user editors is now a
  `Forms::actionBar($actions, 'action-bar')` row: a flex container that wraps,
  rather than bracket-and-pipe text that cannot.

  What changes for a player: the Edit half was a classless `<a>` sitting beside
  a themed button, and is now themed too; the row wraps on a narrow screen
  instead of forcing the table cell wider than the viewport; and `<td nowrap>`
  is gone from every one of those action cells, which would have defeated that
  in a theme that has not taken the `.action-bar` rules.

  Two smaller repairs ride along. Where an action is unavailable -- deleting an
  *active* mount or companion -- the page emitted the bare label `Del |` with no
  element at all, so the row changed shape at its edges; it renders an inert
  control now. And `companions.php` carried a hand-written copy of
  `Forms::postButton()`, with its own `htmlspecialchars`, its own hidden fields
  and the separating pipe emitted *inside* the `</form>` it belonged beside.
  That function is gone; the row describes its actions and the renderer builds
  them.

  **Theme authors:** these rows now need `.action-bar` and `.action-bar__link`,
  which the block above provides. A theme that has not taken that block will
  render them unstyled.

  **Module authors:** nothing hooks these rows yet. If you were matching the
  bracketed markup with a regex in an output filter, it is no longer there.

- **`Forms::actionBar()` composes each control's class from the container's.**
  A row created as `actionBar($actions, 'action-bar')` gives its controls
  `button action-bar__link`; the mail row, whose container is `mail-nav`,
  renders exactly what it did before, byte for byte. An entry's own `'class'`
  key still overrides. **If you call `actionBar()` with a container class of
  your own, your theme needs a `.<your-class>__link` rule** -- or pass `class`
  on the entries.


- **Modules can add controls to the bar under a mail message**, through the new
  `mail-read-actions` hook. See `docs/Hooks.md`. The module describes the
  control and the core renders it, so a contributed button gets the row's
  styling and escaping for free, and a CSRF field rendered into its form.
  **That field is not a check**: `runmodule.php` validates nothing, so a module
  whose control posts there is only protected once its own write branch calls
  `Forms::isUnverifiedRequest()`. Existing modules are unaffected.

- **Deleting a mail message now asks first.** The Delete button on the mail
  read view posted straight through; every other delete in the tree
  (`taunt.php`, `titleedit.php`, `masters.php`, and the mail inbox's own bulk
  delete) confirms before it acts. It now does too. Nothing about the operation
  itself changed -- it was already a POST carrying a token -- but a player who
  had learned to delete a message with one click will get a dialogue they did
  not get before.

  The same view's controls were unified in that change. They were three
  different HTML elements sharing one class: an `<a>`, a `<button>`, and a
  hand-written `<input type='submit'>`, all marked `motd` -- which every theme
  defines only as `a.motd`. The rule could therefore never match the two that
  were not anchors, so Delete, Mark Unread and Report to Admin rendered as bare
  browser chrome beside styled links. They now carry `button mail-nav__link`,
  the pair `mail.php` has always used for its own Inbox/Write strip, and both
  bars are flow containers rather than layout tables.

  **Theme authors:** if you styled these controls by targeting `a.motd` inside
  the mail popup, that selector no longer reaches them. Style `.button` or
  `.mail-nav__link` instead -- both are already defined in every theme shipped
  with the game. No stylesheet in the repository was changed.

- **The mail read view has its spacing back around the message text.** Turning
  the two layout tables into flow rows took their spacing with them: the upper
  one ended in `</table><br/>`, and the lower one was a
  `<table cellspacing='5'>`, whose spacing stood above its first row. Without
  either, the buttons sat flat on the first and last line of the message. The
  page emits a line break either side of the body again.

  **Theme authors: nothing to do.** The break is in the page rather than in the
  stylesheets on purpose, so it reaches a theme that has taken none of the
  action-row CSS. A margin would have had to go on `.action-bar` or
  `.mail-nav`, and both are worn elsewhere: `.action-bar` is the control cell of
  ten administration lists, where a top margin pushes it out of line with the
  text in the cell beside it, and `.mail-nav` is also the notification strip in
  every Twig theme's page header.

- **A mail operation refused for its CSRF token now says so.** The guard blanks
  the operation and drops the request onto the inbox, which on its own looks
  exactly like having pressed nothing: a message the player has just written
  does not arrive and the page says nothing about it. There is a one-line
  notice beside the existing "Your message was sent!" now. The refusal itself is
  unchanged -- same operations refused, still HTTP 400 -- and the notice
  deliberately does not say *which* way the token was wrong; that stays in the
  log.

  **Where that log is has changed.** The refusal went to `debuglog()`, which is
  a character's own audit trail of gold and experience rather than a record of
  what the server refused. It goes through `SecurityLog::event()` now, like the
  same refusal in `user.php`, `moderate.php`, `badword.php` and
  `weaponeditor.php`: the game log's `security` category, where an
  administrator reviews it in `gamelog.php`, and PHP's error log, with a shared
  `diag=` id tying the two together and the page and operation named. **If you
  were looking for these in a player's debug log, they are not there any more.**

  Only `mail.php` carries the notice. The sink is now corrected everywhere --
  see the entry below.

  **If you are seeing this refusal on a live game**, check your deployment
  before your code: a `pages/` directory older than the CSRF work renders forms
  without a token field, which a `mail.php` from after it correctly refuses.
  Re-deploying `pages/` is the fix; `pages/bans/`, `pages/clan/` and
  `pages/user/` have the same pairing.

- **Every refused CSRF check is now recorded in one place, and in the security
  log.** Thirty-six call sites used to write that line themselves: twenty-three
  through `debuglog()`, one through `DebugLog::add()`, and twelve through
  `SecurityLog::event()` with a wording of its own each time. Twelve of them
  said "Rejected a state change" word for word, and what actually tells one
  refusal from another -- the page, the operation, the scope -- appeared in none
  of them.

  `Forms::isUnverifiedCoreOp()` and `Forms::isUnverifiedRequest()` record it
  themselves now, once, with all four:

  ```
  [security] Refused a state change with an invalid CSRF token
  [diag=e40b07e19a68a85d page=bans.php op=delban scope=form:bans.php method=POST]
  ```

  **For operators:** every one of these entries is in `gamelog.php` under
  `security` now, and in PHP's error log with the same `diag=` id. The
  twenty-four that used to go to a character's debug log are not there any
  more. Nothing about *what* is refused changed -- same operations, same
  HTTP 400, same behaviour for the player.

  **For module and page authors:** do not write a log line beside the guard.
  It writes one, and a second puts the same event in the log twice. Two
  optional arguments cover what the guard cannot know: `$context`, for *which*
  record was about to be deleted, and `$severity`, for a refusal that is not a
  warning.

  **One thing to check if you maintain a page of your own.** The guard is no
  longer a pure predicate: a call that comes back true is filed. If your page
  keys its write off a posted field, test for the field *first* --
  `if (Http::postIsset('x') && Forms::isUnverifiedRequest())`, not the reverse
  -- or every ordinary view of the page will report a refused state change.
  Three bundled clan pages and the preferences page were in that shape and have
  been turned round.

- **Companions now actually gain levels, which they never did before.** The
  `companionslevelup` setting has existed and defaulted to on, and the code
  behind it computed each companion's new attack, defence and maximum hitpoints
  correctly — and then threw the result away. `train.php` built the updated list
  in `$newcompanions` and never assigned it back or serialised it into the
  session, so the whole block was a no-op for every release it has shipped in.

  It is kept now. A companion is already scaled by the player's level when it is
  hired (`companions.php`, `mercenarycamp.php`); this is what keeps that current
  as the player climbs, rather than leaving the companion frozen at hire-time
  strength.

  Measured over a climb from level 3 to 15:

  | Companion | hired at level 3 | after the climb |
  |---|---|---|
  | light scout (1/1/3 per level) | atk 5, def 4, hp 20 | atk 17, def 16, hp 56 |
  | hired blade (2/2/5 per level) | atk 10, def 8, hp 40 | atk 34, def 32, hp 100 |
  | war beast (3/1/8 per level) | atk 14, def 6, hp 60 | atk 50, def 18, hp 156 |

  Roughly **+240% to +260% attack** over a full climb, where before every figure
  stayed at the left-hand column. A companion is also healed to its new maximum
  on each master defeat.

  **To keep the old behaviour**, set `companionslevelup` to `0`. That switch now
  does what its name says in both positions.

  Two defects in the same block are fixed with it, because they only became
  observable once the result was kept: the healing step tested for an `attack`
  key and then read `maxhitpoints`, so a non-fighting companion was never healed
  and a fighting one without a maximum had its hitpoints set to `null` with an
  undefined-key warning.

- **A damaging regeneration aura can now kill a companion, which matters only
  to third-party modules.** A buff carrying both `regen` and `aura` extends the
  player's regeneration to their companions at a third of its strength. With a
  *negative* `regen` that is damage, and `Buffs::activateBuffs()` has always had
  a block meant to print the companion's `dyingtext` and drop it from the party
  when the damage takes it to zero. That block could not run, for two
  independent reasons — it read the companion's hitpoints from the copy made
  *before* the damage was applied, and its one effect was an assignment to a
  local variable nothing read. So companions took the damage, nothing was
  announced, and they stayed in the party at negative hitpoints.

  What changes:

  | | before | after |
  |---|---|---|
  | companion driven to 0 or below | kept, at negative hitpoints | removed from the party |
  | companion flagged `cannotdie` | kept, at negative hitpoints | kept, floored at 0 |
  | the companion's `dyingtext` | never shown | shown in both cases |

  **Nothing shipped with this game is affected.** No core page, script or module
  sets `aura` on a buff, and `auramsg` appears nowhere outside `Buffs.php` — so
  no existing content changes behaviour, and there is nothing to do on upgrade.

  **If you maintain a module that sets `regen` together with `aura`:** a
  negative one now removes companions, so anything of yours that assumed a
  companion would still be in `$companions` after a round of your own aura needs
  to stop assuming it. A companion you want kept should carry `cannotdie`. In
  the same change `auramsg` became optional: reading it unguarded put an
  `Undefined array key` on every companion an aura healed, and an aura with no
  wording of its own now adds nothing to the page rather than a line of bare
  colour codes.

- **Physical resistance no longer applies to a riposte, which changes combat
  balance.** A riposte is the counter-blow a combatant lands when their
  opponent's attack falls short. Until now, the *attacking* side's own physical
  resistance was subtracted from the riposte figure — and because that figure is
  negative, subtracting made the counter-blow **harder** instead of softer, on
  both sides of the exchange.

  Measured over 50,000 rounds against a creature with 15 attack and 12 defence,
  with a player carrying 5 physical resistance:

  | Creature resistance | Creature's riposte, before | after |
  |---|---|---|
  | 0 | 1.45 | 1.46 |
  | 3 | 3.95 | 1.47 |
  | 10 | **10.93** | 1.48 |

  A resistant creature absorbed more *and* hit back seven times harder for it.
  The player's own riposte drops likewise, from an average 6.6 to 2.0, because
  their resistance of 5 was being added to every counter-blow they landed.

  **What changes for players:** high-resistance creatures become noticeably less
  dangerous, and players with high resistance lose the riposte bonus they were
  silently getting. Resistance still works exactly as before on a blow that
  lands — that half was never wrong, and the player's average landed hit is
  unchanged (7.70 → 7.63 at creature resistance 0, 4.71 → 4.67 at 10).

  Damping instead of amplifying was tried and rejected: a riposte is already
  halved and therefore small, so subtracting any meaningful resistance floors it
  at zero and the mechanic disappears entirely. Dropping the term leaves the
  riposte at the halved margin times its damage modifier.

  Nothing to do on upgrade; no setting controls it. Listed here because your
  players will feel it.

- **The core's own state-changing operations now require a CSRF token, and
  every destructive trigger is a button rather than a link.**
  - A module or bookmark that links to a *core* state-changing operation stops
    working — `?op=del`, `?op=delete`, `?op=remove`, `?op=uninstall`,
    `?op=install`, `?op=activate`, `?op=deactivate`, `?op=reinstall`,
    `?op=delban`, `mail.php?op=unread`, `donators.php?op=add2` or a clan
    `&remove=`/`&setrank=` URL. A GET can never be verified, which is the point:
    following a crafted link was the original hole. These render through `Forms::postButton()` now, which
    emits an inline POST form with the token. Build one the same way rather than
    an anchor.
  - A handwritten form posting to one of *these operations* needs
    `Forms::csrfField()` inside it, or the page treats the submission as if
    nothing had been sent (HTTP 400, `$op` and the body cleared). A GET form —
    search, filtering, pagination — is unaffected.

  **Modules are deliberately not affected.** `runmodule.php` carries no guard at
  all, so `runmodule.php?module=yours&op=whatever` is untouched. On the core
  pages that run module hooks — `prefs.php`, `clan.php`, `mail.php`,
  `moderate.php` — the guard fires only for the operations that page implements
  itself, named in a list beside it. An `$op` the core does not know belongs to
  a module and passes through, so an old module that posts its own form keeps
  working without carrying a token it has never heard of. Pages whose writes key
  off a posted field rather than `$op` (`viewpetition.php`, the clan pages)
  guard at the write and name the fields, for the same reason.

  Output encoding moved into `Lotgd\Security\Escape`. If your module builds a
  `confirm()` handler by hand, use `Escape::confirmAttribute()`; `addslashes`
  and `htmlentities` into JavaScript were both wrong and are gone.

- **Destructive operations are POST-only and carry a CSRF token.** Three things
  that used to be reachable by making a browser issue a request no longer are:
  - `user.php?op=del&userid=N` (deleting an account) was a link in the user
    list; it is a form button now. A module or bookmark that links to that URL
    stops working — it needs to post `Csrf::hiddenField(Csrf::SCOPE_USER_EDITOR)`.
  - `prefs.php?op=suicide` (a player deleting their own character) requires a
    POST with `Csrf::SCOPE_SELF_DELETE`, and **the `userid` parameter is gone**:
    the account comes from the session. A link carrying `&userid=` now deletes
    nothing. `PlayerFunctions::charCleanup()` never compared that id to the
    session, so the parameter was doing more than it looked like.
  - `rawsql.php` refuses to execute SQL or PHP without `Csrf::SCOPE_RAW_SQL`.
    Anything driving that page programmatically must render its form first and
    submit the token it contains.

  A `Nav::add()` entry next to a form does not make a GET equivalent:
  `ForcedNavigation` matches the URI and ignores the method, and `SameSite=Lax`
  sends the session cookie on a top-level GET navigation.
- **Forms built by `Forms::showForm()` now carry a CSRF token, and the pages
  behind them validate it.** This affects custom code in two ways:
  - A submittable `showForm()`/`showFormTabbed()` form gains a hidden
    `form_csrf_token` input. A module that iterates the POST body and writes
    every key must run it through `Csrf::stripFrom()`, or it will store the
    token as data. Forms rendered with `$nosave = true` are unchanged: they
    cannot post, so they get no token.
  - Anything posting to `configuration.php`, `prefs.php`, `titleedit.php` or
    `user.php` (`op=save`, `savemodule`, `special`) without that field is now
    refused with 400. Render the page's form and submit the token it contains;
    a handwritten form posting to the same script can use
    `Forms::csrfField()`.

  The field is deliberately not named `csrf_token`: a page may render its own
  token *and* contain a `showForm()` form, and PHP keeps the last input of a
  given name.
- **Namespaces**: Core code moved to `Lotgd\...`. Custom modules calling internal functions may need refactoring.
- **Twig**: Default rendering pipeline. Legacy template hooks may not work without updates.
- **Doctrine**: Direct SQL hacks should be migrated to repositories or services.
- **Doctrine ORM 3**:
  - The ORM dependency now targets 3.x and requires Doctrine DBAL 4.0+.
  - Bootstraps must replace `EntityManager::create()` with `DriverManager::getConnection()` plus the `EntityManager` constructor.
  - Attribute metadata should enable the `reportFieldsWhereDeclared` mode to align with ORM 3 validation.
  - Event listeners must use the dedicated event args classes instead of the deprecated `LifecycleEventArgs`.
  - Custom repositories must continue to extend `EntityRepository` and should be fetched via `getRepository(Fully\Qualified\Entity::class)`; string shorthand is no longer supported.
  - Table prefix subscribers need to prefix both primary tables and join tables using the new mapping object structures.
- **PHP 8.3**: Old PHP 7.x-style code (e.g., deprecated array/string operations) will break.
- **Async**: All Ajax endpoints were rewritten. They used Jaxon at first; all calls now go to `async/process.php` without it (see *Live features (reactive core)* above).
- **Two-factor auth key derivation**:
  - The `twofactorauth` module now derives its crypto key from installation-secret material stored in the main settings table (`twofactorauth_key_material`) instead of only `serverurl` and `gameadminemail`.
  - Existing installs keep a compatibility window: encrypted TOTP secrets and signed disable links are still accepted with the legacy key and TOTP secrets are re-encrypted with the new key after a successful verification.
  - Rotating or deleting `twofactorauth_key_material` invalidates any TOTP secrets already re-encrypted with the new key and any disable links signed with it. Plan rotations carefully and keep backups if you must replace the secret.
  - **Fixed: that compatibility window locked roughly one account in 262 out of 2FA entirely.** The stored format is aes-256-cbc with no authentication tag, so decrypting with the wrong key fails only when the final block's PKCS#7 padding happens to be invalid — about 255 times in 256. The compatibility read tried the *current* key first and accepted any non-empty result, so a legacy-encrypted secret whose ciphertext fell in the remaining 0.4% "decrypted" into random bytes and the legacy key was never tried. Because the stored blob and both keys are fixed per account, this was permanent for whoever it landed on: every correct token refused, `failed_attempts` climbing toward the lockout, and retrying no help. The read now checks that the decrypted value can be a TOTP secret at all before accepting it. **An account that could not pass 2FA for no apparent reason should simply work after this upgrade** — no migration, no re-enrolment, nothing to run. Authenticating the stored ciphertext outright is the better long-term answer, but it changes the format and is a separate change.

### DBAL 4 Migration Inventory (2.x)

The 2.x branch is already aligned with Doctrine DBAL 4 result APIs and parameter typing, but legacy wrappers still exist for module compatibility. The list below inventories current DBAL usage and maps it to DBAL 4 migration guide sections so you can evaluate upgrades or custom modules consistently.

**Legacy layer usage (DBAL calls via compatibility wrappers):**
- `src/Lotgd/MySQL/Database.php` → `Connection::executeQuery/executeStatement`, `Result::fetchAssociative/fetchAllAssociative`, `Result::rowCount`, `Connection::quote`.
- `src/Lotgd/MySQL/DbMysqli.php` → legacy `mysqli` driver implementation (no DBAL APIs, kept for modules).
- `src/Lotgd/MySQL/TableDescriptor.php` → schema discovery and DDL via `Database::query()` plus selective `Connection::executeStatement()` calls.

**Direct DBAL usage in core (`src/Lotgd/*`):**
- `src/Lotgd/Mail.php` (DBAL fetch/execute + parameter typing).
- `src/Lotgd/PlayerSearch.php` (executeQuery → `fetchAllAssociative`).
- `src/Lotgd/AddNews.php`, `src/Lotgd/Settings.php`, `src/Lotgd/GameLog.php`, `src/Lotgd/ModuleManager.php` (executeStatement).
- `src/Lotgd/RefererLogger.php`, `src/Lotgd/Translator.php`, `src/Lotgd/Motd.php`, `src/Lotgd/Newday.php` (fetchAssociative/fetchAllAssociative).
- `src/Lotgd/Async/Handler/Commentary.php`, `src/Lotgd/Async/Handler/Bans.php` (fetchAllAssociative + typed params).

**DBAL 4 migration guide mapping (what to watch for):**
- **Result handling changes**: `Result::fetchAssociative()` / `fetchAllAssociative()` usage replaces legacy fetch loops.
- **Statement execution**: `executeQuery()` returns `Result` for reads; `executeStatement()` returns affected row count for writes.
- **Parameter typing changes**: `ParameterType` / `ArrayParameterType` are used for explicit binding (string/int/array parameters).
- **Removed connection fetch helpers**: avoid `fetchAssoc`/`fetchArray`/`fetchColumn` in favor of typed `fetchAssociative()` or `fetchOne()`.

If you maintain custom modules, update any legacy calls to `Database::fetchAssoc()` loops by switching to the DBAL `Result` APIs and named parameters as shown in the refactoring examples above.

### Superuser endpoint hardening update

Recent 2.x updates switched several superuser and security-sensitive endpoints to explicit Doctrine parameter binding (`executeStatement()` / `executeQuery()` with typed params) instead of string-built SQL:

**Migrated in this wave:**
- `moderate.php` (comment delete / restore writes, moderation inserts, dynamic `IN` list binding with `ArrayParameterType::INTEGER`).
- `payment.php` (IPN duplicate check, account donation credit update, and paylog persistence writes).
- `badword.php` (good/nasty word list rewrite operations).
- `masters.php` (training master insert/update/delete writes).
- `titleedit.php` (title insert/update/delete and account title reset updates).
- `creatures.php` (creature insert/update/delete writes with typed DBAL parameters).
- `referers.php` (cleanup delete + site rebuild updates now use typed parameter binding).
- `paylog.php` (process date backfill update is bound through DBAL).
- `configuration.php` (account location mass updates for village/inn rename flows).
- `create.php` (validation/forgot-password/email-change account writes now use bound parameters).
- Previously migrated: `deathmessages.php`, `taunt.php`, `untranslated.php`.

**Pending superuser pages still using legacy string-built writes (track for next waves):**
- None currently tracked in this hardening wave.

If you maintain custom overrides of any migrated page, update those overrides to match bound-parameter execution semantics (including explicit type maps and DBAL array binding for dynamic `IN` clauses).

### Two-factor secrets move to an authenticated at-rest format

Stored TOTP secrets were encrypted with `aes-256-cbc` and no authentication tag (`enc:`). That format cannot tell a wrong key from a right one: OpenSSL rejects a wrong key only when the final block's PKCS#7 padding comes out invalid, so roughly one decryption in 255 returns bytes instead of failing. Because an account's blob and the server's keys are both fixed, that outcome is **permanent for whoever it lands on** — every correct token refused, `failed_attempts` climbing toward the lockout, and no way for the player to clear it.

Secrets are now written as `enc2:`, which is `aes-256-gcm` with its tag stored alongside the ciphertext. A wrong key is refused, and so is a blob that has been altered in the database. This is the change the earlier note on that lockout called "the better long-term answer" and deferred.

**No action is required, and there is no migration to run.** The secret lives in a module preference, and the only moment the game holds both the plaintext and a reason to write is a successful verification — so each account is rewritten the next time its owner passes a 2FA challenge. Accounts that never log in again keep their old blob, which is still read.

Two things worth knowing:

- **Rolling back to an earlier release will lock out any account that has verified since the upgrade.** An older build does not know the `enc2:` prefix and reads it as an unknown format, which is an empty secret. If you need to roll back, restore the accounts' `secret_encrypted` preferences from a backup taken before the upgrade, or have affected players use the emailed disable link and enrol again.
- A PHP build without `aes-256-gcm` keeps writing the older format rather than failing to store a secret, and no configuration writes a format it cannot read back. `TwoFactorAuthService::supportsAuthenticatedRead()` and `supportsAuthenticatedStorage()` answer which path an installation is on — reading and writing are asked separately, because an installation that has disabled only `openssl_encrypt()` must still be able to read the secrets it stored earlier.

### SQL addslashes baseline status

The SQL addslashes QA baseline (`src/Lotgd/QA/SqlAddslashesUsageCheck.php`) remains empty: all previously tracked core call sites have been migrated to Doctrine DBAL parameter binding. Any new SQL-building `addslashes()` usage will fail QA and should be migrated to `executeQuery()` / `executeStatement()` with explicit parameter types.

The check now also scans the PHP files that sit directly in the repository root. It previously covered `pages/` and `src/` only, which is how `gamelog.php` kept building its category filter with `addslashes()` on a value taken straight from the query string long after the rest of the tree had moved on. That call site is now bound; it was the last one in the core.

A companion guard, `src/Lotgd/QA/SqlValueInterpolationCheck.php`, flags request values interpolated into the **value** position of an SQL string. It replaces an earlier `InterpolatedDatabaseQueryCheck` that required `Database::query()` to receive a string literal: 193 of 194 call sites in this codebase pass a previously assembled `$sql` variable, so that rule could never be switched on, and it never ran anywhere.

The new rule follows the value instead of the shape of the call. Identifier interpolation (a table name after `FROM`/`UPDATE`, or in backticks) is not reported, because identifiers cannot be bound. An `(int)` cast — at the query or at the assignment — is accepted; a `(string)` cast is not, since it changes the type and nothing about the content.

In CI it runs only over the lines a change actually adds (`--changed-since=<ref>`), so it blocks new cases in about a tenth of a second without touching the historical ones. Run `composer qa:sql-interpolation` for a full audit of the tree; that reports the existing findings too and is not part of `composer static`.

Recent hardening pass migration status:

- Fully migrated (DBAL parameter binding): `src/Lotgd/Security/PasskeyCredentialRepository.php`, `src/Lotgd/CheckBan.php`, `src/Lotgd/ForcedNavigation.php`, `src/Lotgd/Async/Handler/Timeout.php`, and `src/Lotgd/PlayerFunctions.php`.
- Partially migrated (legacy SQL still present in staged areas): `src/Lotgd/Modules.php`, `src/Lotgd/Newday.php`, `src/Lotgd/Commentary.php`, `src/Lotgd/Pvp.php`.

### Refactoring Legacy SQL to Prepared Statements

Legacy database calls often used `Lotgd\MySQL\Database::query()` together with manual escaping via `addslashes`. When upgrading, migrate those calls to Doctrine DBAL prepared statements obtained through `Lotgd\MySQL\Database::getDoctrineConnection()`. The following example shows how to convert a legacy lookup:

```php
// Before: manual escaping and direct query execution.
$db = Lotgd\MySQL\Database::getInstance();
$login = addslashes($login);
$sql = "SELECT acctid, name FROM accounts WHERE login='{$login}'";
$result = $db->query($sql);
```

Replace the manual escaping and `query()` call with a prepared statement that binds parameters. Doctrine handles quoting and typing, so `addslashes` (or similar functions) become unnecessary once the parameter is bound:

```php
$db = Lotgd\MySQL\Database::getInstance();
$conn = $db->getDoctrineConnection();

$sql = 'SELECT acctid, name FROM accounts WHERE login = :login';
$stmt = $conn->prepare($sql);
$stmt->bindValue('login', $login);
$result = $stmt->executeQuery();
```

You can also execute inline without calling `prepare()` explicitly when no cursor reuse is required:

```php
$result = $conn->executeQuery($sql, ['login' => $login]);
```

`executeQuery()` returns a `Result` object for `SELECT` statements, while `executeStatement()` returns the affected row count for `INSERT`, `UPDATE`, or `DELETE` queries. See [docs/Doctrine.md#prepared-statements](docs/Doctrine.md#prepared-statements) and the official [Doctrine DBAL prepared statement guide](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/data-retrieval-and-manipulation.html#prepared-statements) for more details.

### HTTP API Policy and Deprecation Timeline

To keep request handling explicit and secure during the 2.x modernization:

- **Core/refactored code policy (effective now in 2.x):**
  - Use `Lotgd\Http` (`Http::get()`, `Http::post()`, `Http::allGet()`, `Http::allPost()`) as the only HTTP API.
  - Do not introduce `httpget()` / `httppost()` in core/refactored paths.
- **Legacy compatibility policy (2.x only):**
  - `lib/http.php` wrappers remain for legacy/module compatibility.
  - Those wrappers intentionally preserve legacy escaped behaviour.
- **Planned major-version change (3.0 target):**
  - Escaped wrapper semantics are scheduled for retirement in the next major version.
  - Legacy wrappers will either be removed or aligned to raw `Lotgd\Http` semantics; module maintainers should migrate to `Lotgd\Http` and bound DBAL parameters before upgrading to 3.0.

As of this policy, static QA enforcement runs during `composer static` and fails when `httpget()` / `httppost()` usage appears in core/refactored paths.

---

## 8. After Upgrade

- Test **installer logs** for warnings.  
- Check **LoGDnet integration** (settings updated).  
- Verify **email sending** works.  
- Clear and rewarm the Twig cache, the `twig/` directory inside the data cache
  directory (`DB_DATACACHEPATH` in `dbconnect.php`):  
  ```bash
  rm -rf /path/to/cache/twig
  ```
- Run your site and verify:
  - Login works  
  - Commentary updates async  
  - MOTD loads  
  - PvP mail sends correctly

---

## 9. Optional for Developers

- Run PHPUnit tests (install the tools once with `composer tools:install`):
  ```bash
  composer test
  ```
- Explore new namespaces under `src/Lotgd/`.
- Review `CHANGELOG.md` for feature-by-feature changes.

---

## 10. Known Issues

- Modules using raw SQL or legacy template hooks may need manual updates.
- Some installer paths still produce warnings if cache is unwritable.
- If you used **custom commentary code**, review the new sanitization and pagination.

---

## Summary

- Backup → Update → Legacy Upgrade → Doctrine Migrate → Config Check → Test.  
- Expect to update **templates, modules, and custom code** for Twig, Composer/PSR-4, and Doctrine.  
- Once migrated, you’ll benefit from a modern stack: Composer dependencies, PHP 8.3 support, Twig theming, async UX, and Doctrine-managed DB schema.

---

👉 See also [CHANGELOG.md](CHANGELOG.md) for detailed release notes.

---

## 11. Operator Hardening Checklist

After upgrade and smoke tests, run this operator-focused hardening pass:

- Verify HTTPS termination correctness end-to-end (TLS at edge/proxy, forwarded scheme handling, and no mixed-content/login downgrade paths).
- Re-check cache path location and permissions (`DB_DATACACHEPATH` and Twig cache path): the directory lies outside the web root and is writable by the runtime user only as needed.
- Verify cookie and session behavior in production-like conditions (secure transport, expected login/session persistence, logout invalidation, and async/session continuity).
- Run post-upgrade admin endpoint smoke checks (superuser login, key admin pages, and at least one state-changing admin action with expected auth/CSRF behavior).
