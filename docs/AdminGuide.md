# Administrator Guide

This guide covers essential administrative tasks for Legend of the Green Dragon (LotGD).

## Superuser Permissions

Superusers are accounts with one or more flags set in `superuser`, a bit field (constants `SU_*` in
[`constants.php`](../src/Lotgd/Config/constants.php)). Set them in the user editor (`user.php`, field group
*Superuser Flags*) and grant only what the person needs.

| Constant (value) | Editor label | What it unlocks |
| --- | --- | --- |
| `SU_MEGAUSER` (1) | enable all permissions | Diagnostics page, Core News, Global User Functions, the ban editor, error details, may set any flag and delete superuser accounts. Despite the label it adds only `SU_EDIT_USERS` by itself; every other page needs its own flag. |
| `SU_EDIT_MOUNTS` (2) | Edit Mounts | Mount and companion editors. |
| `SU_EDIT_CREATURES` (4) | Edit Creatures & Taunts | Creature, taunt, death message and master editors. |
| `SU_EDIT_PETITIONS` (8) | Handle Petitions | Petition viewer, open-petition count. |
| `SU_EDIT_COMMENTS` (16) | Moderate Comments | Comment moderation, bios, nasty words, the *Del* link in the daily news; editing other players' comments; exempt from mutes. |
| `SU_EDIT_DONATIONS` (32) | Manage Donations | Donator page. |
| `SU_EDIT_USERS` (64) | Edit Users | User and title editors; receives security mails (refused page access, failed superuser logins). |
| `SU_EDIT_CONFIG` (128) | Edit Game Configurations | [Game settings](Settings.md), module settings, Debug Analysis, Referring URLs, Stats, Game Log, log viewer; sees cache and debug warnings. |
| `SU_INFINITE_DAYS` (256) | Infinite Days | "New Day" link whenever wanted. |
| `SU_EDIT_EQUIPMENT` (512) | Edit Armor & Weapons | Weapon and armor editors. |
| `SU_EDIT_PAYLOG` (1024) | Manage Payment Log | Payment log. |
| `SU_DEVELOPER` (2048) | Game Developer | Forcing special events, abort and god mode in fights, "Superuser Gain level", SQL text of failed queries. |
| `SU_POST_MOTD` (4096) | Post MoTD's | Write, edit and delete news of the day and polls (`motd.php`). |
| `SU_DEBUG_OUTPUT` (8192) | Debug Output | Debug output, slow query and hook notices. |
| `SU_MODERATE_CLANS` (16384) | Moderate Clan Commentary | Moderate every clan hall. |
| `SU_EDIT_RIDDLES` (32768) | Edit Riddles | No core page; for modules. |
| `SU_MANAGE_MODULES` (65536) | Manage Modules | Module manager. |
| `SU_AUDIT_MODERATION` (131072) | Audit Moderated Comments | Restore removed comments; edit clan names and descriptions. |
| `SU_IS_TRANSLATOR` (262144) | Translation Tool | Translator Lounge, untranslated texts, translation popup. |
| `SU_RAW_SQL` (524288) | Execute Raw SQL | Run any SQL **and PHP**. Equal to full control of the server account. |
| `SU_VIEW_SOURCE` (1048576) | View source code | `source.php`. |
| `SU_NEVER_EXPIRE` (2097152) | Account never expires | Exempt from account expiry. |
| `SU_EDIT_ITEMS` (4194304) | (not offered) | Unused by the core. |
| `SU_GIVE_GROTTO` (8388608) | Grotto access | Entry to the Superuser Grotto without another right. |
| `SU_OVERRIDE_YOM_WARNING` (16777216) | Do NOT display YOM warning | Players writing to this account see no warning. |
| `SU_SHOW_PHPNOTICE` (33554432) | See PHP Notices | Notices, if `show_notices` is also on. |
| `SU_IS_GAMEMASTER` (67108864) | gamemaster | `/game` posts, `[GM]` tag, no daily post limit. |
| `SU_IS_BANMASTER` (134217728) | Edit Bans | Ban editor. |

Rules:

- You can set or remove only flags you hold yourself, plus `SU_INFINITE_DAYS`, `SU_DEBUG_OUTPUT`,
  `SU_OVERRIDE_YOM_WARNING` and `SU_SHOW_PHPNOTICE`. A megauser can set all.
- The Grotto opens for any flag except these four alone: `SU_INFINITE_DAYS`, `SU_DEBUG_OUTPUT`,
  `SU_VIEW_SOURCE`, `SU_NEVER_EXPIRE`.
- Accounts with Megauser, Manage Donations, Edit Users, Edit Game Configurations, Infinite Days, Developer or Raw SQL
  are hidden from the Hall of Fame and never expire.
- **Opening a superuser page without the right kills the character** (dead, gold lost, a quarter of the experience
  lost), writes a news entry, logs a security event and mails everyone with `SU_EDIT_USERS`.
- The web installer's admin account gets all editor flags, Developer, Infinite Days, View source, Never expires and
  Raw SQL, but not Translator, Grotto access, Edit Bans
  or gamemaster (Megauser covers bans).

## Accessing the Control Panel

The administrative dashboard is the Superuser Grotto, [`superuser.php`](../superuser.php) (link *Superuser Grotto*
in the game). It lists the tools your flags allow, has its own staff chat, and offers *keepalive* (keeps the session
open) and *Quit to the heavens* (log out). Every value you can configure is described in the
[Settings reference](Settings.md).

| Grotto entry | Page | Needs | Purpose |
| --- | --- | --- | --- |
| Petition Viewer | `viewpetition.php` | `SU_EDIT_PETITIONS` | [Petitions](#petitions) |
| Comment Moderation | `moderate.php` | `SU_EDIT_COMMENTS` | [Moderation](#moderation-and-bans) |
| Player Bios | `bios.php` | `SU_EDIT_COMMENTS` | Block or unblock bios |
| Donator Page | `donators.php` | `SU_EDIT_DONATIONS` | [Donations](#payments-and-donations) |
| Payment Log | `paylog.php` | `SU_EDIT_PAYLOG` | [Donations](#payments-and-donations) |
| Run Raw SQL | `rawsql.php` | `SU_RAW_SQL` | [Raw SQL](#raw-sql-and-php) |
| Untranslated Texts / Translator Lounge | `untranslated.php`, `translatorlounge.php` | `SU_IS_TRANSLATOR` | [Translation tools](#translation-tools) |
| User Editor | `user.php` | `SU_EDIT_USERS` | [Users](#user-editor) |
| Ban Editor | `bans.php` | `SU_MEGAUSER` or `SU_IS_BANMASTER` | [Bans](#moderation-and-bans) |
| Title Editor | `titleedit.php` | `SU_EDIT_USERS` | [Content editors](#content-editors) |
| Creature, Taunt, Death Message, Master editors | `creatures.php`, `taunt.php`, `deathmessages.php`, `masters.php` | `SU_EDIT_CREATURES` | [Content editors](#content-editors) |
| Mount and Companion editors | `mounts.php`, `companions.php` | `SU_EDIT_MOUNTS` | [Content editors](#content-editors) |
| Weapon and Armor editors | `weaponeditor.php`, `armoreditor.php` | `SU_EDIT_EQUIPMENT` | [Content editors](#content-editors) |
| Nasty Word Editor | `badword.php` | `SU_EDIT_COMMENTS` | Filter words and exceptions |
| Manage Modules | `modules.php` | `SU_MANAGE_MODULES` | [Modules](#enabling-modules) |
| Game Settings | `configuration.php` | `SU_EDIT_CONFIG` | [Settings reference](Settings.md) |
| Core News | `corenews.php` | `SU_MEGAUSER` | [Version check](#version-check) |
| Global User Functions | `globaluserfunctions.php` | `SU_MEGAUSER` | One action: reset the dragon points of **all** players |
| Debug Analysis | `debug.php` | `SU_EDIT_CONFIG` | Runtimes collected while `debug` is on |
| Referring URLs | `referers.php` | `SU_EDIT_CONFIG` | Sites players came from. Opening it deletes rows older than `expirecontent` days (with 0: all). |
| Stats | `stats.php` | `SU_EDIT_CONFIG` | Totals, top player referrers, logon graph |
| Game Log | `gamelog.php` | `SU_EDIT_CONFIG` | [Logs](#where-each-kind-of-message-goes); 500 rows per page, filter by category and severity |
| View Log Files | `logviewer.php` | `SU_EDIT_CONFIG` | `*.log` files in `logs/` and the installer log |
| Diagnostics | `diagnostics.php` | `SU_MEGAUSER` | [Diagnostics](#the-diagnostics-page) |
| Module Configurations | | per module | Entries added by modules |

Not in the list: `motd.php` (`SU_POST_MOTD`) and the translation popup `translatortool.php`
(`SU_IS_TRANSLATOR`).

## User editor

`user.php` searches accounts by any field and offers per row: Edit, Del, Ban and Log (the character's debug log).

- **Edit** changes account fields, flags, preferences and module preferences. Buttons: *Grant New Day*,
  *Fix Broken Navs* (for a player stuck with no working link), *Mark Email As Valid*. You are warned when the player
  seems to be logged in. Further links: last page viewed, debug log, bio, donation points, set up ban.
- A password set here must satisfy `passwordminlength`.
- **Del** removes the character for good, adds a news entry and a Game Log line. Only a megauser can delete an
  account with any superuser flag.
- The optional `charrestore` module keeps snapshots of deleted characters (by default automatic expiry above a
  dragon-kill threshold and permadeath; manual deletion and self-deletion only if switched on) and restores them
  from *Restore a deleted char* in the Grotto.

## Moderation and bans

`moderate.php` shows commentary by section (village, inn, clan halls, module sections and so on).

- Delete selected comments; they are kept in an archive. *Delete and ban* also bans the authors for 3 days by IP and
  browser ID and logs them out.
- With `SU_AUDIT_MODERATION`, the audit view lists recent removals by moderator and restores them.
- `SU_MODERATE_CLANS` covers all clan halls; otherwise see `officermoderate`.

`bans.php` adds, lists, lifts and searches bans.

- A ban matches an **IP prefix** (the start of an address covers the range) or a **browser ID** (a cookie, lost when
  the player clears cookies).
- The duration is in days; 0 is permanent. You cannot ban yourself; affected players are logged out.
- A `banoverride` flag on the account, or any flag that opens the Grotto, gets past bans at login.
- Repeated failed logins from one address add a 15-minute ban automatically (10 failures in a day; a failure against
  a superuser account counts twice).

## Petitions

Players use `petition.php`; at most 5 per 24 hours per network (/24) or browser, superusers exempt. In
`viewpetition.php` they are sorted by status (Top Level, Escalated, Unhandled, In-Progress, Bug, Awaiting Points,
Informational, Closed; modules may add more). Staff can change the status, discuss in the petition's own chat, mail
the player and open the user record. **Closed petitions are deleted 7 days after closing** (when the list is viewed).
Settings: `petition_types`, `emailpetitions`.

## Enabling Modules

Modules extend core gameplay. To enable one:

1. Place the module's file (`modules/<name>.php`) and any support directory in `modules/`.
2. Open [`modules.php`](../modules.php) (needs `SU_MANAGE_MODULES`).
3. Select the *Uninstalled* list, **Install** the module, then **Activate** it in its category.
4. Configure it with **Settings** (needs `SU_EDIT_CONFIG`).

The module tables have a search field (*Search modules*), sortable columns, a page length of 10 to 100 rows
(default 50) and checkboxes for bulk actions. Per module:

| Action | Effect |
| --- | --- |
| Activate / Deactivate | Switches its hooks on or off; data is kept. |
| Uninstall | Runs the module's uninstall function and **deletes its settings and preferences**. |
| Reinstall | Loads the module again as changed, keeping its data. |
| Remove | Like Uninstall, but also works when the module's file is missing. |

A module shown as *Not installable* has invalid or unmet metadata. After updating module files on the server,
`bin/modules-refresh` upgrades the changed modules.

See the [Hooks guide](Hooks.md) for details on how modules integrate with the engine.

## Content editors

| Editor | Notes |
| --- | --- |
| Creatures | By level with search; flags for forest and graveyard; module object preferences. |
| Masters | Training masters per level. Cover every level up to `maxlevel`. |
| Weapons, Armor | Grouped by dragon-kill level; the price follows from the damage or defense value (1–15). |
| Mounts | Add, edit, deactivate, activate, give yourself one for testing. Only inactive mounts can be deleted; owners get the full price back. |
| Companions | Add, edit, deactivate, activate, take along; delete only inactive ones. |
| Titles | Male and female title per dragon-kill count; several with the same count are picked at random. *Reset Users Titles* rewrites every player's title. |
| Taunts, Death messages | Texts with placeholders such as `{goodguyname}`, `{badguyname}`, `{weapon}`; death messages also take `{where}` and go into the daily news. |
| Nasty words | `*` at either end is a wildcard; exceptions and a test box. Applied while `soap` is on. |

## Translation tools

Set the translator's languages (`translatorlanguages`, two-letter codes separated by commas) in the user editor; the
translator's own interface language must be one of them.
`untranslated.php` lists collected texts by namespace and saves translations; `translatortool.php` edits or deletes
single entries (saving an empty translation deletes it). Collection is controlled by `permacollect` and
`tl_maxallowed`. See the [Translations guide](TranslationsGuide.md).

## Payments and donations

- `paylog.php` lists PayPal notifications by month with yearly totals; unassigned payments link to the Donator Page.
- `donators.php` finds a player and adds donation points with a reason (a negative number removes points); the
  player is told by system mail, except when you credit an entry of the payment log.
- `payment.php` is the public PayPal IPN endpoint. It verifies each notification with PayPal, expects the receiver
  to be `paypalemail`, and credits `dpointspercurrencyunit` points per unit. It also accepts the receiver
  `logd@mightye.org`, which is written into the code. Errors are mailed to `gameadminemail`.

## Raw SQL and PHP

`rawsql.php` runs SQL statements and PHP code with the game's rights. Grant `SU_RAW_SQL` only to people who may have
full access to the database and server, and back up first.

## Backups and caches

The Grotto has no backup or cache-clearing tool.

- Back up the database and `dbconnect.php` with server tools, see [Docker backups](Docker.md#backups) or
  [Backup First](../UPGRADING.md#2-backup-first).
- The data cache is configured in `dbconnect.php` (`DB_USEDATACACHE`, `DB_DATACACHEPATH`). Files older than 24 hours
  are removed at the daily maintenance. Keep the directory outside the web root; admins with `SU_EDIT_CONFIG` are
  warned if it is inside it or not writable.

## Cron and Background Tasks

LotGD uses `cron.php` for housekeeping: the server's daily maintenance, database upkeep, expiry and realtime relay.
Run it from your system's scheduler, but ensure it cannot be accessed directly over HTTP. Follow the
[Cron Job Setup guidance](../README.md#cron-job-setup) and confirm your web server denies requests to the script:

```bash
# Example: all maintenance routines, once per game day (setting `newdaycron` on)
5 0 * * * php /path/to/lotgd/cron.php 15 >/dev/null 2>&1
```

`cron.php` **requires** a bitmask that selects the routines; without it, it prints its usage and exits with an error.

| Constant              | Bit value | Routine              | Notes |
| --------------------- | --------- | -------------------- | ----- |
| `CRON_NEWDAY`         | `1`       | Daily reset          | Calls `Newday::runOnce()`: the `newday-runonce` hook and cache cleanup; while `newdaycron` is off also the three cleanups below. |
| `CRON_DBCLEANUP`      | `2`       | Database maintenance | Runs `Newday::dbCleanup()` at most once a day (pass a second CLI argument of `1` to force it). |
| `CRON_COMMENTCLEANUP` | `4`       | Content cleanup      | Executes `Newday::commentCleanup()` to purge aged commentary, news, mail, and logs. |
| `CRON_CHARCLEANUP`    | `8`       | Character expiration | Invokes `Newday::charCleanup()` / `ExpireChars::expire()` to remove inactive characters. |
| `CRON_REALTIME`       | `16`      | Realtime relay       | Passes on realtime events, if realtime is enabled. |

Add the values: `15` is all maintenance, `31` includes the realtime relay. `php cron.php 15 1` runs all maintenance
and forces the database optimization; the second argument has an effect only with bit `2`. Bit `1` performs the
daily reset on every run, so do not schedule it more often than once per game day.

With the setting `newdaycron` on, bit `1` does not clean up by itself, so include bits `2`, `4` and `8`. With it off,
the first page view of a new game day runs the maintenance. Note that any run of `cron.php`, whatever the mask,
marks the day's server new day as done: with `newdaycron` off, a frequent cron job stops the built-in maintenance.

Every routine writes its activity to the Game Log (`gamelog.php`, available from the Superuser
navigation). Review that log after a cron run to confirm each maintenance step completed; bootstrap
failures are additionally written to `logs/bootstrap.log`. In the Docker image that directory is
root-owned and not writable by the web user on purpose — there, bootstrap and PHP errors go to the
container log instead, so use `docker compose logs web` (the file is denied over HTTP either way).

## Where each kind of message goes

The game keeps several logs, and which one to open depends on what you are looking for.

| Log | What belongs in it | Where to read it |
| --- | --- | --- |
| **Game Log** (`gamelog` table) | What the game and its administrators did: maintenance runs, expirations, module installs, settings changes, and — under the `security` category — every refused or suspicious action. Each row carries a category and a severity (`info`, `warning`, `error`, `debug`) you can filter on. | `gamelog.php` |
| **Debug Log** (`debuglog` table) | A single character's audit trail: gold, gems and experience earned, spent or lost. It answers "what happened to this player's account", not "what did the server refuse". | `user.php?op=debuglog` for one account |
| **PHP error log** | Technical faults, plus a copy of every security event. On Docker this is the container log (`docker compose logs web`). | Container/web server log |
| **`logs/bootstrap.log`** | Failures too early for the game to handle them — a broken `common.php`, a cron that could not start. | `logviewer.php` |
| **`debug` table** | Page and hook runtimes, collected only while the `debug` setting is on. | `debug.php` |
| **`faillog` table** | Every failed login attempt, kept for `expirefaillog` days. Individual attempts are also written to the PHP error log; the automatic ban that follows repeated failures is copied into the Game Log's `security` category, which is the one to watch. | `diagnostics.php` |

All of the above, for a chosen time window, are also pulled together on one screen by
**`diagnostics.php`** — see below.

Security events appear in **both** the Game Log and the PHP error log, and both carry the same
`diag=` correlation id, so a line in the container log can be matched to the row an administrator
sees in the game. Events that an unauthenticated caller can repeat at will — an individual failed
login, a denied or rate-limited async call — are written to the error log only, so that nobody can
drive one database write per request. What reaches the Game Log is the durable outcome: the
automatic ban that follows repeated failures, not each guess.

> ⚠️ **`debug` mode does not publish error details.** Turning `debug` on collects runtimes and
> nothing more. To show error messages, file paths and backtraces to visitors who are not
> megausers you must enable `show_error_details` separately, and you should leave it off on a live
> server.

## Live features and realtime hosting

*Game Settings* opens with a *Live features* table: what is on, and what each
feature still needs. Realtime polls by default and works on any host.
Server-sent events are faster but need a host that keeps one PHP worker per
open page and passes the stream unbuffered. Set them up with
[RealtimeHosting.md](RealtimeHosting.md).

## The diagnostics page

`diagnostics.php`, reachable from the Superuser Grotto under **Diagnostics**, answers "is
everything still running?" on one screen. It requires `SU_MEGAUSER` — stricter than the other
operational pages, because it puts their contents together with IP addresses and environment
detail in one place.

It reads only, with one exception: when database migrations are pending, it offers a button that applies them. It
does not refresh itself. Pick
a time window from the navigation (one hour up to thirty days, twenty-four hours by default) and
the page shows:

- a **runtime snapshot** — game and schema version, PHP and database versions, missing PHP
  extensions, how many players are online, when the last new day and the last maintenance run
  happened, the configured retention for each log, and whether `debug` mode or
  `show_error_details` is switched on. The two versions are reference information rather than a
  check: when they differ the game serves "Upgrade Needed" instead of any page, so reaching this
  one already means they match;
- a **timeline** merging the events worth noticing across sources: security events, anything
  logged as a warning or an error, and failed logins;
- **collapsible sections** per source with the detail — game log, failed logins, the character
  audit trail (read from both `debuglog` and `debuglog_archive`, because the new day routine moves
  the live table into the archive), and the collected runtimes.

Two things it deliberately does **not** show:

- **The submitted form data of a failed login.** The `faillog.post` column records only the name
  that was tried. Earlier releases stored the whole POST body there, including the password
  that was tried; migration `Version20250724000025` clears those rows. The page still never reads
  the column, so a database restored from an older backup cannot expose it here.
- **The PHP error log itself.** In the Docker image `error_log` points at `/dev/stderr`, which is
  write-only, so nothing in PHP can read it back. The page names the destination and tells you
  where to look instead. This is why the async diagnostics (`Async csrf`, `Async rate limit hit`, `Async authorization:` and
  `Async bad request` lines) and individual failed-login records do not appear there: use
  `docker compose logs web`. Failed logins are still visible on the page through the `faillog`
  table.

> ⚠️ **Security reminder:** `cron.php` must never be reachable over HTTP. Depending on the
> `register_argc_argv` setting, a web request can supply the execution bitmask through the query
> string and start a newday or database-cleanup run without any authentication.
>
> The rule now ships with the project: the root [`.htaccess`](../.htaccess) denies it, and the Docker
> virtual host (`docker/apache/lotgd.conf`) denies it independently — Docker deployments set
> `AllowOverride None`, so `.htaccess` files inside the document root are never read there and every
> access rule has to live in the virtual host.
>
> Verify it after every deployment or web-server change; the request must answer `403 Forbidden`:
>
> ```bash
> curl -s -o /dev/null -w '%{http_code}\n' https://your.game/cron.php
> ```
>
> If your server ignores `.htaccess` (Nginx, or Apache with `AllowOverride None`), port the rules
> from the comment block at the end of `.htaccess` into the server configuration, or move the script
> out of the document root so only CLI cron jobs can invoke it.

## Version check

The Superuser Grotto tells megausers when a new release of the game is out, and
**Core News** (in the Grotto's navigation) shows the details:

- the latest release on GitHub, compared with the installed version: up to date,
  an update is available, or this installation is a development build newer than
  the release; with the release notes;
- the development version, read from the `$logd_version` line of `common.php` on
  `master`, and the last commit there, for information.

The Grotto only mentions a final release newer than the installed version — never
a release candidate, the development version or new commits — in one line at the
top of the page.

The lookups are anonymous requests for the public Atom feeds on `github.com`
(`releases.atom`, `commits/master.atom`) and for `common.php` on
`raw.githubusercontent.com`; nothing about the server or its players is sent. The
feeds are used instead of GitHub's REST API because the API allows only 60
anonymous requests an hour per IP address, which a shared host easily exhausts. The
release is asked for at most once a day and kept in the setting
`versioncheck_release`, a failure is retried after an hour, and each request gives
up after three seconds. Master is looked up only when Core News is opened. The
**Latest upstream release** row of the diagnostics page shows what was last stored
and never asks GitHub itself.

The feeds are read with PHP's SimpleXML extension; without it the release and the
last commit are reported as unreachable, and the development version is still shown.

To turn the check off, set **Check GitHub for new releases** in *Game Settings →
Game Setup* to *No*; the game then makes no requests at all.

## SMTP and Email

Configure SMTP in the in-game settings editor ([`configuration.php`](../configuration.php), section
*SMTP Mail Settings*); the values are stored as game settings (`gamemail*`, `gameadminemail`), not in a file under
`config/`. The game uses SMTP only when an SMTP password is set, and the local `sendmail` otherwise; see
[Settings](Settings.md#smtp-mail-settings). Use authenticated TLS connections and monitor logs for delivery
failures. Avoid running an open relay. **Test SMTP settings** sends a mail to `gameadminemail` and reports only
success or a general failure. The texts of account mails start empty, see
[Extended settings](Settings.md#extended-settings-mail-texts). Petition and payment mails use PHP `mail()`, not SMTP.

For translation details, consult the [Translations guide](TranslationsGuide.md).

