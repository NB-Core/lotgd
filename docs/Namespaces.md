# Namespace Overview

This document describes the main namespaces and helper classes within the `src/` directory. The project organizes most PHP code under the `\Lotgd` root namespace. Each file in `src/Lotgd` provides a class of the same name. The following lists name every class under `src/Lotgd` and what it is used for.

For in-depth explanations see:
- [Lotgd.md](Lotgd.md) – exhaustive reference for every class in the root namespace
- [MySQL.md](MySQL.md) – details on the database layer and connection handling
- [Nav.md](Nav.md) – how to create and render navigation links
- [Forest.md](Forest.md) – combat helpers and forest outcomes
- [Doctrine.md](Doctrine.md) – entities, repositories and migrations
- [ReactiveCore.md](ReactiveCore.md) – guarded actions, partial rendering, realtime, grants, encounters
- [PasskeyService.md](PasskeyService.md) – passkey (WebAuthn) two-factor login
- [Hooks.md](Hooks.md) – module hooks

## \Lotgd (root namespace)

Methods and pitfalls of each class are described in [Lotgd.md](Lotgd.md).

- **Accounts** – saves the session user (`saveUser()`, `persist()`) and does the work of a logout (`logOut()`).
- **Action** – runs a game action once, in one database transaction ([ReactiveCore.md](ReactiveCore.md#phase-3--as-built)).
- **AddNews** – adds news entries: `add()` for the current user, `addForUser()` for a given account.
- **AssetManifest** – versioned paths of the bundled frontend assets (`assets/vendor/manifest.json`).
- **Backtrace** – formats call stack information. Methods `show()` and `showNoBacktrace()` return HTML traces used by the error handler.
- **Bank** – deposit, withdrawal and transfer arithmetic without output or globals.
- **Battle** – common battle logic shared by combat modules.
- **BellRand** – normally distributed random numbers between two bounds.
- **BootstrapErrorHandler** – early error handler that logs to `logs/bootstrap.log`.
- **Buffs** – manipulation of buffs and companions. Includes `applyBuff()`, `stripBuff()`, `restoreBuffFields()` and related routines.
- **Censor** – replaces banned words in user supplied text.
- **CharStats** – instance holding the sidebar statistics and rendering them.
- **CheckBan** – checks IP, unique-id and account bans and turns banned visitors away.
- **Commentary** – handles the comment system. Important methods are `addCommentary()`, `commentDisplay()` and `viewCommentary()`.
- **Cookies** – cookie helper for storing template preference and similar data.
- **CreateString** – casts a value to string, serializing arrays.
- **DataCache** – file cache for JSON data with `datacache()`, `updatedatacache()` and invalidation.
- **DateTime** – date and game-time helpers such as `relativeDate()` and `secondsToNextGameDay()`.
- **DeathMessage** – picks a random death message and taunt from the database.
- **DebugLog** – writes entries to `debuglog` table.
- **Dhms** – converts seconds into `D H M S` strings.
- **Diagnostics** – read side of the logs and runtime state for the diagnostics page.
- **DumpItem** – exports PHP variables for debugging.
- **EDom** – outputs the script tag for the JavaScript DOM helpers (`e_dom.js`).
- **EmailValidator** – validates e‑mail addresses.
- **Encounter** – live encounters between two online players ([ReactiveCore.md](ReactiveCore.md#presence-and-live-encounters--as-built)).
- **ErrorHandler** – central error/exception handling. Registers handlers and renders debug output.
- **ErrorHandling** – sets the PHP error reporting level.
- **Events** – helper for the random event system.
- **ExpireChars** – maintenance job for expiring inactive characters.
- **FightBar** – builds the HTML health bar shown in fights (`getBar()`).
- **ForcedNavigation** – refuses requests for links the game did not offer the player, and claims the page's revision (`doForcedNav()`).
- **Forest** – renders the forest navigation and description ([Forest.md](Forest.md)).
- **Forms** – HTML forms from layout arrays, CSRF checks, post buttons and previews.
- **GameLog** – writes server events to `gamelog`.
- **Grant** – one-time links offered to a player for another player's request ([ReactiveCore.md](ReactiveCore.md#phase-5--as-built)).
- **HolidayText** – lets the `holiday` module hook replace words in texts.
- **Http** – reads and changes `$_GET`/`$_POST` values; it makes no HTTP requests (see `PullUrl`).
- **LocalConfig** – sets PHP's memory limit (128M) and execution time (90 s) for the request.
- **Mail** – in-game mail and outgoing e-mail.
- **Moderate** – moderation tools for the comment board.
- **ModuleManager** – static list, install and activation helpers for module administration.
- **Modules** – module hooks, settings, preferences and registration ([Hooks.md](Hooks.md)).
- **Motd** – message-of-the-day handling.
- **MountName** – display names of the player's mount.
- **Mounts** – mount data and granting a mount to the player.
- **Names** – reads and changes player names and titles (`getPlayerTitle()`, `changePlayerName()`, …).
- **Nav** – the navigation builder ([Nav.md](Nav.md)).
- **Newday** – new day and daily maintenance tasks.
- **Nltoappon** – converts newlines to the `` `n `` colour code.
- **Output** – collects page output and converts colour codes to HTML. Replaces the old `output_collector`.
- **OutputArray** – prints an array, or PHP code that recreates it.
- **Page** – singleton with page metadata (version, copyright, licence).
- **PageParts** – parts of the page frame: popups, mail and MOTD links, character stats.
- **Partner** – name of the inn partner or married partner.
- **PasswordHelper** – password hashing and verification, including legacy MD5 accounts.
- **PhpGenericEnvironment** – access to request and server values independent of the web server.
- **PlayerFunctions** – player statistics, temporary stats, titles, level-up and account cleanup.
- **PlayerSearch** – account search by login or display name with bound parameters.
- **Presence** – who is online and where.
- **PullUrl** – fetches a remote URL (file, cURL or socket).
- **Pvp** – PvP immunity warning, target list, victory and defeat.
- **Random** – integer and float random numbers (`eRand()`, `rRand()`).
- **Realtime** – outbox that tells open pages a region changed.
- **Redirect** – safe HTTP redirects.
- **RefererLogger** – counts external HTTP referrers.
- **RegisterGlobal** – recreates deprecated `register_globals` behaviour for compatibility.
- **SafeEscape** – adds backslashes before unescaped quotes; not SQL escaping.
- **Sanitize** – removes or balances colour codes and cleans names and texts.
- **SecurityLog** – records security events in the PHP log and `gamelog`.
- **Serialization** – wrappers around PHP serialisation with error handling.
- **ServerFunctions** – assorted helper utilities used across the project.
- **Settings** – loads and stores configuration options.
- **Specialty** – triggers the specialty increment hook.
- **Spell** – spell checker that marks words not in a dictionary file.
- **Sql** – debug text for a failed SQL statement.
- **Stripslashes** – `stripslashes()` recursively over arrays.
- **SuAccess** – determines superuser access rights.
- **Substitute** – simple text substitution engine used by buffs.
- **Template** – loads and selects templates; manages user template cookie.
- **Translator** – translation of user-facing text and namespace stack.
- **TwigTemplate** – Template adapter that renders Twig files.
- **UserLookup** – deprecated account search; use `PlayerSearch`.
- **VersionConflict** – exception: the account changed since it was read.

## \Lotgd\Action

Result types of `Lotgd\Action` ([ReactiveCore.md](ReactiveCore.md#phase-3--as-built)).

- **Action\ActionResult** – outcome of `Action::run()`: status `done`, `replayed`, `conflict` or `rejected`, plus the result data; `succeeded()` is true for done and replayed.
- **Action\ActionAborted** – thrown inside an action to roll it back and report `rejected` with the message as reason.

## \Lotgd\Async

The AJAX endpoint `async/process.php` and its handlers.

- **Async\Dispatcher** – runs the call named in the request (`{class, method, args}`) against a registry of handlers; modules add handlers with the hook `async-handlers` but cannot replace core ones.
- **Async\Response** – the commands (`assign`, `append`, `call`, `title`) and data a handler returns to the browser.
- **Async\CsrfMode** – how strictly the endpoint checks the CSRF token: `csrf_mode` in `config/async.settings.php` is `off`, `log` (also for unknown values) or `enforce`.
- **Async\DebugMode** – whether `debug_console` in `config/async.settings.php` enables console output of the client.

### \Lotgd\Async\Handler

- **Async\Handler\Bans** – lists the accounts a ban rule would affect.
- **Async\Handler\Commentary** – fetches, posts and removes chat lines and answers the combined poll.
- **Async\Handler\Duel** – a choice for a duel round and resolution of an expired round.
- **Async\Handler\Exception** – base exception of the handlers.
- **Async\Handler\Mail** – mail status (kept for modules; same answer as `Notices`).
- **Async\Handler\Notices** – the notices in the upper right: unread mail, MOTD, mail link and session time.
- **Async\Handler\Realtime** – poll of the realtime outbox and fetch of a page region.
- **Async\Handler\Timeout** – remaining session time and "Stay logged in".
- **Async\Handler\TwoFactorAuthPasskey** – passkey registration and verification ([PasskeyService.md](PasskeyService.md)).

## \Lotgd\Bank

Value types of `Lotgd\Bank`, all without database access.

- **Bank\Balance** – gold in hand, gold in the bank (negative means debt), level and amount transferred out today.
- **Bank\TransferLimits** – the settings a transfer is checked against.
- **Bank\DepositResult** – accepted flag, new balance and amount.
- **Bank\WithdrawResult** – outcome, new balance, withdrawn and borrowed amounts and borrowing limit.
- **Bank\WithdrawOutcome** – enum: withdrawn, borrowed, both, not enough in bank, over borrowing limit.
- **Bank\TransferResult** – refusal (or none), sender balance and the limits.
- **Bank\TransferRefusal** – enum of the reasons a transfer is refused, in the order they are checked.

## \Lotgd\Battle

Inputs and outputs of the damage calculation in `Lotgd\Battle`.

- **Battle\Combatant** – attack, defense, hitpoints and resistance of the side that strikes.
- **Battle\CombatContext** – the modifiers of a round (buffs, difficulty, power attack).
- **Battle\DamageRoll** – signed creature and self damage of one exchange and the attack rolls.
- **Battle\RandomSource** – interface for the dice (`int()`, `bell()`), so tests can script a round.
- **Battle\SystemRandomSource** – the game's implementation (`random_int()` and `BellRand`).

## \Lotgd\Clan

- **Clan\Application** – a clan application as a grant: every officer is offered to accept the applicant; the first decides (`offer()`, `withdraw()`, `accept()`). See [ReactiveCore.md](ReactiveCore.md#pilot-accepting-a-clan-applicant).

## \Lotgd\Config

Configuration files included by path, not autoloadable classes.

- **Config\constants** – the `define()`d game constants (superuser flags, clan ranks, ...), loaded by `common.php`.
- **Config\configuration** – the `$setup` layout of the game settings form (`configuration.php`).
- **Config\configuration_extended** – the `$setup_extended` layout of the long texts (e-mails) on the same page.
- **Config\settings_extended** – default texts for the extended settings.
- **Config\user_account** – the `$userinfo` layout of the user editor (`user.php`).
- **Config\migrations** – Doctrine Migrations configuration.
- **Config\migrations-db** – the database connection for the Doctrine Migrations command line.

## \Lotgd\Doctrine

Integrates the Doctrine ORM. See [Doctrine.md](Doctrine.md) for details on using repositories and running migrations.

- **Doctrine\Bootstrap** – creates the `EntityManager` used by the entities.
- **Doctrine\DbconnectPath** – locates `dbconnect.php` inside the game or state directory.
- **Doctrine\EntityFingerprint** – fingerprint of the entity files, used in the metadata cache namespace.
- **Doctrine\MigrationRunner** – lists (`pending()`) and runs (`migrate()`) the migrations; used by the installer and the automatic upgrade.
- **Doctrine\TablePrefixSubscriber** – adds `DB_PREFIX` to entity table names.

## \Lotgd\Encounter

Parts of live encounters ([ReactiveCore.md](ReactiveCore.md#live-duels--as-built)).

- **Encounter\Engine** – interface of what runs an accepted encounter: start state from the two players.
- **Encounter\RoundDuel** – the round-based duel: attack, guard or surrender, resolved with the PvP damage roll.
- **Encounter\Duel** – the stored duel: rounds, choices, deadlines and its HTML for players and spectators.
- **Encounter\Outcome** – winner, loser, reason and number of rounds.

## \Lotgd\Entity

Doctrine entities ([Doctrine.md](Doctrine.md#entities-and-repositories)).

- **Entity\Account** – a row of `accounts`; properties are reachable through magic getters and setters.
- **Entity\Setting** – a row of `settings`.
- **Entity\ExtendedSetting** – a row of `settings_extended`.

## \Lotgd\Forest

- **Forest\Outcomes** – `victory()`, `defeat()` and `buffBadguy()` for forest fights ([Forest.md](Forest.md)).

## \Lotgd\Legacy

- **Legacy\LegacySql** – `filterStatements()` picks the statements of the old SQL upgrade lists newer than a given version.

## \Lotgd\Mail

- **Mail\ReadActions** – the navigation and action buttons of the mail read view; modules add actions with the hook `mail-read-actions`.

## \Lotgd\Modules

Per-request module state and the parts of the module system. See [Hooks.md](Hooks.md).

- **Modules\HookHandler** – static entry point for hooks, settings and preferences; forwards to `Lotgd\Modules`.
- **Modules\Installer** – install, activate, deactivate and uninstall modules and report their status.
- **Modules\FailureGuard** – restores the request state when a module throws in a hook or event; on `CRITICAL_HOOKS` the error is rethrown ([Hooks.md](Hooks.md#when-a-module-throws)).
- **Modules\ModuleManager** – holds the loaded prefs and settings, the current hook and the most recent module (replaces the old globals).

## \Lotgd\MySQL

Database related classes ([MySQL.md](MySQL.md)).

- **MySQL\Database** – static connection manager with `query()`, `queryCached()`, `affectedRows()`, `prefix()` and `getDoctrineConnection()`.
- **MySQL\DbMysqli** – wrapper over `mysqli` used by `Database`.
- **MySQL\TableDescriptor** – synchronises schema definitions (`synctable()`) and generates `CREATE TABLE` statements.
- **MySQL\StorageEngine** – `nonTransactional()` names tables that are missing or cannot take part in a transaction.

## \Lotgd\Nav

Parts of the navigation builder ([Nav.md](Nav.md)).

- **Nav\NavigationItem** – one link.
- **Nav\NavigationSection** – items under a headline.
- **Nav\NavigationSubSection** – items under a sub headline.
- **Nav\VillageNav** – `render()` adds the link back to the village (or the shades).
- **Nav\SuperuserNav** – `render()` adds the common superuser links.

## \Lotgd\Page

Builds and renders pages ([ReactiveCore.md](ReactiveCore.md#phase-1--pagestate)).

- **Page\Header** – `pageHeader()` and `popupHeader()`; call before page output.
- **Page\Footer** – `pageFooter()` and `popupFooter()`: build the page state, run the page-end hooks, save the user and exit.
- **Page\CharStats** – static access to the sidebar statistics (`add()`, `get()`, `set()`, `wipe()`, `display()`).
- **Page\PageState** – everything a finished page consists of.
- **Page\PageRenderer** – turns a `PageState` into the full HTML document.
- **Page\PartialRenderer** – turns a `PageState` into the regions of a partial response.
- **Page\PartialMode** – decides whether a request is answered with regions; holds the allow list of pages.
- **Page\Overlay** – popup pages shown in a dialog on skins that declare `overlay`.
- **Page\Notices** – data of the mail and MOTD notices.
- **Page\SessionPanel** – the `lotgd-session` meta tag the session countdown and notices start from.
- **Page\StoredPage** – adapts a page stored earlier for `badnav.php` and editor previews.
- **Page\RestorePage** – remembers the page a login returns to (GET requests only).
- **Page\AntiCheatData** – not a class: a file of encoded data used by `Page::antiCheatProtection()`.

## \Lotgd\Paylog

- **Paylog\LegacyPayloadNormalizer** – turns stored paylog rows, also old or broken ones, into values safe to display.

## \Lotgd\Payment

PayPal IPN handling for `payment.php`.

- **Payment\IpnPaymentProcessor** – stores a verified notification and credits it once per transaction id.
- **Payment\IpnProcessingResult** – what processing did.
- **Payment\IpnStatus** – `normalize()` maps the payment status to accepted flag, fee and type.

## \Lotgd\Pvp

- **Pvp\Payout** – gold and experience of a serious duel, the formulas of `Pvp::victory()`/`defeat()` without session or output.

## \Lotgd\QA

Static checks used by the `composer qa:*` scripts; not used by the game.

- **QA\LegacyHttpWrapperUsageCheck** – finds `httpget()`/`httppost()` in core code.
- **QA\SqlAddslashesUsageCheck** – finds `addslashes()` used to build SQL.
- **QA\SqlValueInterpolationCheck** – finds request values interpolated into SQL.
- **QA\VendorProductionCheck** – checks that `vendor/` holds exactly the production packages.
- **QA\ReactiveCoreInventory** – report of code paths relevant for transactions, partial rendering and realtime.

## \Lotgd\Reactive

- **Reactive\Status** – which reactive features are on, off or blocked and why; shown in Game Settings.

## \Lotgd\Realtime

Delivery of the events written by `Lotgd\Realtime` ([ReactiveCore.md](ReactiveCore.md#phase-4--as-built)).

- **Realtime\Relay** – numbers committed events in order.
- **Realtime\Poll** – channels a player may read, events after a cursor and region content.
- **Realtime\Stream** – the same as server-sent events (`async/stream.php`).

## \Lotgd\Repository

Database access for entities and clans ([Doctrine.md](Doctrine.md)).

- **Repository\AccountRepository** – `findByLogin()`.
- **Repository\SettingRepository** – `findValue()` for `settings`.
- **Repository\ExtendedSettingRepository** – `findValue()` for `settings_extended`.
- **Repository\ClanRepository** – static clan queries: member name, counts by rank, highest member, promotion to leader.

## \Lotgd\Security

- **Security\Csrf** – per-session, per-scope CSRF tokens: render with `hiddenField()`, check with `validatePost()`/`validatePostRequest()`/`validateRequest()`.
- **Security\Escape** – output encoding: `html()`, `gameText()`, `js()`, `confirmAttribute()`.
- **Security\RequestValue** – validates request values before binding them (`optionalPositiveInt()`, `text()`).
- **Security\RuntimeHardening** – session cookie settings, security headers and session id regeneration.
- **Security\LoginFailureTally** – decides from recent failed logins whether an address is banned (weight 10; a superuser failure counts twice).
- **Security\ValidationLogin** – single-use login after an e-mail validation or password reset link, and the reset window.
- **Security\PasskeyService** – WebAuthn registration and authentication ([PasskeyService.md](PasskeyService.md)).
- **Security\PasskeyCredentialRepository** – stored passkey credentials.

## \Lotgd\Update

- **Update\UpstreamVersion** – compares the installed version with the releases and master on GitHub (setting `versioncheck`).

## \Lotgd\Upgrade

Automatic database upgrade after new code was installed.

- **Upgrade\SchemaUpgrade** – applies pending migrations once and records the version.
- **Upgrade\SchemaUpgradeLock** – interface so only one request upgrades at a time.
- **Upgrade\MysqlSchemaUpgradeLock** – the implementation with a MySQL named lock.
- **Upgrade\ShippedFiles** – the files an installation needs and which are missing after an incomplete upload.

## \Lotgd\Util

- **Util\ScriptName** – `current()`: name of the running script without extension.

# Why Namespaces?

The original codebase used many global functions defined in `lib/*.php`. Namespaces allow grouping related functionality into classes, improving autoloading and reducing name collisions. Modules should prefer these namespaced classes over the legacy wrappers documented in `docs/LegacyWrappers.md`.


