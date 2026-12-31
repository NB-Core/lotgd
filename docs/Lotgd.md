# Lotgd Root Namespace

This page describes the classes located directly under the `\Lotgd` namespace.  Most gameplay functions that were historically global have been refactored into these classes.  They can be autoloaded via Composer and used directly from modules or internal pages.

Each file in `src/Lotgd/` defines a single class.  Many are collections of static methods; some are singletons or instances (`Output`, `Settings`, `DataCache`, `Template`, `Page`, `Mounts`).  The following sections highlight the most important groups of functionality.  Classes in sub-namespaces are listed in [Namespaces.md](Namespaces.md).

## Gameplay and Player Helpers

Classes such as `Accounts`, `Newday`, `PlayerFunctions`, `Pvp`, `Specialty` and `Battle` operate on the player session and game state.  They manipulate the `$session` global and frequently call into the database layer.

Example – saving a change to the player:

```php
global $session;
$session['user']['turns']++;
Lotgd\Accounts::saveUser();
```

Pages that end with `Lotgd\Page\Footer::pageFooter()` save the account there; call `saveUser()` yourself only when a page ends another way.

## Output and Templates

`Output`, `PageParts`, `Template`, `TwigTemplate` and `CharStats` compose the HTML pages shown to the user.  They replace the historical `output_collector` and template system.

```php
$output = Lotgd\Output::getInstance();
$output->output("Welcome, %s!", $session['user']['name']);
$body = $output->getOutput();
```

`Translator` manages localisation.  The engine pushes and pops translation namespaces internally so module text can be isolated.  Custom pages can call `Lotgd\Translator::translate()` manually.

## Modules and Hooks

The module system allows third party code to extend the game.  `Modules` executes hooks and manages settings and preferences; `Modules\Installer` installs, activates and removes modules.  Module hooks fire throughout the engine via `Lotgd\Modules\HookHandler::hook()` (the legacy `modulehook()` function calls it), which proxies to `Lotgd\Modules::hook()`.  See [Hooks.md](Hooks.md).

## Data and Configuration

`Settings` and `DataCache` deal with persistence of configuration and cached data.  `Accounts::saveUser()` writes the changed fields of `$session['user']` back to the `accounts` table.

The `MySQL` sub-namespace (see [MySQL.md](MySQL.md)) implements the database wrapper used by most classes; newer code uses the Doctrine DBAL connection from `Database::getDoctrineConnection()` with bound parameters.

## Miscellaneous Utilities

Many other files provide focused helpers: `AddNews` writes stories to the news feed, `Http` reads and writes `$_GET` and `$_POST`, `Mail` implements the in-game mail system and outgoing e-mail, and `Substitute` replaces placeholders in battle texts.  The complete list is in [Namespaces.md](Namespaces.md). For translation tools and conventions see [TranslationsGuide.md](TranslationsGuide.md).

### Usage Example

A typical page combines several of these helpers (after `require_once 'common.php';`, which sets up error handling, the session and the translator):

```php
use Lotgd\Nav;
use Lotgd\Output;
use Lotgd\Page\Footer;
use Lotgd\Page\Header;

Header::pageHeader('Greetings');
Output::getInstance()->output("`@Hello %s!`0", $session['user']['name']);
Nav::add("Return", "village.php");
Footer::pageFooter();
```

Understanding these classes makes it easier to port old `lib/*.php` calls to the modern API (see [LegacyWrappers.md](LegacyWrappers.md)).

## Class Reference

Every class found directly in the `\Lotgd` namespace, in alphabetical order. Signatures are abbreviated to what a caller needs.

### Accounts

Saves the session user and handles logout.

- `saveUser(): void` – calls `persist()` and then `finishRequest()`. Does nothing when nobody is logged in or `NO_SAVE_USER` is defined.
- `persist(bool $checkVersion = false): void` – writes only the fields of `$session['user']` that changed since they were read, serializes `allowednavs` and `bufflist`, removes temporary buff modifications, and increments `accounts.version` for changes other than bookkeeping fields (`laston`, `allowednavs`, ...). With `$checkVersion` (used by `Action::run()`) the update is conditional on the version and throws `VersionConflict`.
- `finishRequest(): void` – stores the page output in `accounts_output` (for `badnav.php`) and reduces `$session['user']` to `acctid` and `login`. After it, the other user fields are gone for the rest of the request.
- `logOut(int $acctid): void` – everything a logout does besides ending the session: sets `loggedin=0`, marks the player gone in `Presence`, invalidates the online-list caches (`charlisthomepage*`, `list.php-warsonline`) and runs the `player-logout` hook. Call it while the session user is still set up, because hook modules write preferences for them; save the account first if the page has unsaved changes. Used by `login.php` and by the room at the inn.
- `setAccountEntity(?Entity\Account)` / `getAccountEntity(): ?Entity\Account` – the Doctrine entity of the session user, set at login.

```php
Lotgd\Accounts::saveUser();
```

### Action

A guarded game action: one database transaction that locks the account row and runs at most once per submitted form. See [ReactiveCore.md](ReactiveCore.md#phase-3--as-built).

- `run(string $name, string $actionId, array $params, callable $fn): Action\ActionResult` – runs `$fn` in the transaction, saves the account and records the result in `action_log`. A repeated `$actionId` returns the stored result (`replayed`); a changed account returns `conflict`; `Action\ActionAborted` thrown by `$fn` rolls back and returns `rejected`. Throws `LogicException` inside another transaction.
- `enabled(): bool` – setting `guarded_actions` on and all written tables transactional.
- `idField(): string`, `postedId(): string`, `postedVersion(): ?int` – the hidden fields a form carries and their posted values.
- `afterCommit(callable $callback): void` – run side effects (mail, logs) only if the action commits; outside an action it runs immediately.
- `isRunning(): bool`, `newId(): string`.

Pitfall: statements that commit implicitly (DDL, `LOCK TABLES`, `OPTIMIZE TABLE`) must not run inside an action.

### AddNews

Adds entries to the `news` table. The text is stored untranslated with its `sprintf` arguments and the current translation namespace.

- `add(string $text, mixed ...$replacements)` – for the logged-in user.
- `addForUser(int $user, string $news, mixed ...$args)` – for a given account id. Passing `true` as the last argument stores the entry with account 0, so it does not show in that player's bio.

```php
Lotgd\AddNews::add('`@%s defeated the dragon!`0', $session['user']['name']);
```

### AssetManifest

Versioned paths of the bundled third-party frontend assets listed in `assets/vendor/manifest.json`.

- `url(string $library, string $type): string` – e.g. `url('jquery', 'js')`; `type` is `css` or `js`; `''` when unknown. The URL carries a cache-busting `?v=`.
- `version(string $library): string`, `libraries(): array`.

### Backtrace

Utility for displaying error traces.

- `show(?array $trace = null): string` – HTML call stack listing (of the current stack without argument).
- `showNoBacktrace(): string` – returns an empty string.
- `getType(mixed $in): string` – formats one argument value.

### Bank

The bank's arithmetic without output or globals; `bank.php` builds a `Bank\Balance`, calls a method and picks the message from the result. Nothing is written by these methods.

- `postedAmount(mixed $value): int` – a posted amount as a non-negative integer.
- `deposit(Balance $balance, int $amount): DepositResult` – 0 means all gold; also repays debt.
- `withdraw(Balance $balance, int $amount, bool $mayBorrow, int $borrowPerLevel): WithdrawResult` – 0 means the whole balance.
- `transfer(Balance $sender, int $senderAccountId, ?array $recipient, int $amount, TransferLimits $limits): TransferResult` – refusals are reported as `TransferRefusal` cases.

### Battle

Combat logic used by the fight pages. Most methods work on the battle globals (`$session`, `$badguy`, `$enemies`, `$companions`).

- `fightnav(bool $allowSpecial = true, bool $allowFlee = true, $script = false): void` – fight navigation for the current script or `$script`.
- `rollDamage(array &$badguy): array` – damage of one round, `['creaturedmg' => ..., 'selfdmg' => ...]`; negative values are ripostes. `computePlayerDamage()` and `computeCompanionDamage()` are the same arithmetic without globals (see `Battle\*` in [Namespaces.md](Namespaces.md)).
- `powerAttackChance(array $user, Settings $settings): int` – one power attack in N exchanges, 0 for none.
- `applySkill($skill, $l)`, `applyBodyguard($level)`, `isBuffActive($name)`, `reportPowerMove(int $crit, int $dmg)`.
- `suspendBuffs()`, `unsuspendBuffs()`, `suspendBuffByName()`, `unsuspendBuffByName()`, `suspendCompanions()`, `unsuspendCompanions()`.
- `prepareFight($options = false)` (options through hook), `prepareCompanions()`, `autoSetTarget($localenemies)`, `showEnemies()`, `showRoundSummary()`.
- `rollCompanionDamage()`, `reportCompanionMove()`, `announceCompanionDeath()`, `battleSpawn($creature)`, `battleHeal($amount, $target = false)`, `executeAiScript($script)` (runs a creature's AI script).
- `selectTaunt(): string`, `selectTauntArray(): array` – random PvP taunt with placeholders substituted.

### BellRand

`generate(int|float|null $min = null, int|float|null $max = null): int|float` – a random number normally distributed around the middle of the range. Without arguments the range is 0–1; with one argument it is 0–`$min`. The result is usually a float.

### BootstrapErrorHandler

Minimal error and exception handler used by `common.php` and `cron.php` before the full `ErrorHandler` is available.

- `register(): void`, `log(string $message): void`.
- `logFile(): string` – `logs/bootstrap.log`, or the path in the environment variable `LOTGD_BOOTSTRAP_LOG`.

### Buffs

Buffs and companions of the player in `$session['bufflist']` and `$companions`.

- `applyBuff(string $name, array $buff): void` – adds or replaces a buff (hook `modify-buff`); `schema` defaults to the current translation namespace.
- `stripBuff($name)`, `stripAllBuffs()`, `hasBuff($name): bool`.
- `applyCompanion($name, $companion, $ignorelimit = false)` – respects setting `companionsallowed` (hook `companionsallowed`) unless `$ignorelimit`; `stripCompanion(string $name): bool`, `stripCompanions(array $names): bool`.
- `activateBuffs($tag)`, `processLifetaps()`, `processDmgshield()`, `expireBuffs()`, `expireBuffsAfterbattle()` – used by the combat loop.
- `calculateBuffFields()` / `restoreBuffFields()` – apply and remove stat modifications of buffs. `Accounts::persist()` restores them before saving.

### Censor

Filters banned words from player supplied text.

- `soap(string $input, bool $debug = false, bool $skiphook = false): string` – returns the text with banned words replaced; no-op when setting `soap` is off.
- `goodWordList(): array` (exceptions), `nastyWordList(): array` (regular expressions).

### CharStats

Instance holding the sidebar statistics by section: `addStat($section, $label, $value)`, `setStat()`, `getStat()`, `clear()`, `render(string $buffs): string`. Page code normally uses the static facade `Lotgd\Page\CharStats` or `PageParts::addCharStat()`.

### CheckBan

`check(?string $login = null): void` – removes expired bans and checks the current IP and unique-id cookie, or with `$login` the last IP and id of that account. A banned visitor's session is cleared, a message is set and the request is redirected to `index.php` and ends. Accounts with `banoverride` or superuser rights are exempt when `$login` is given.

### Commentary

The commentary (chat) system. See [ReactiveCore.md](ReactiveCore.md#live-commentary--as-built) for the async behaviour.

- `commentDisplay(string $intro, string $section, string $message = 'Interject your own commentary?', int $limit = 10, string $talkline = 'says', $schema = false): void` – shows a block and the talk form unless the hook `blockcommentarea` blocks the section.
- `viewCommentary(string $section, $message, int $limit = 10, $talkline = 'says', $schema = false, bool $viewonly = false, bool $returnastext = false, $scriptname_pre = false): ?string`.
- `addCommentary(): void` – handles a posted comment or [Del]; call it before output on a page that shows commentary.
- `injectCommentary(string $section, string $talkline, string $comment, $schema = false): void` – a comment by the session user with sanitising, hooks and limits.
- `injectSystemComment(string $section, string $comment): void` – a `/game` line without author; `injectRawComment(string $section, int $author, string $comment): void` inserts as is.
- `talkForm()`, `talkLine()`, `renderCommentLine()`, `commentaryLocs()`, `mayRead(string $section, array $user): bool`.

### Cookies

`set(string $name, string $value, int $expires, bool $secure = false)`, `get(string $name): ?string`, `delete(string $name)`. `setTemplate()`/`getTemplate()` keep the chosen skin (`twig:name` or `legacy:name.htm`; other values delete the cookie). `setLgi()`/`getLgi()` keep the unique id cookie used by bans (ids shorter than 32 characters are ignored). Nothing is sent once headers are out.

### CreateString

`run(mixed $value): string` – arrays are serialized, everything else is cast to string.

### DataCache

File based cache for JSON encodable data. It does nothing unless the database cache is enabled (`DB_USEDATACACHE` in `dbconnect.php`); the directory is `DB_DATACACHEPATH`, else the system temp directory. Use `DataCache::getInstance()`.

- `datacache(string $name, int $duration = 60): mixed` – cached value, or `false` when missing or older than `$duration` seconds.
- `updatedatacache(string $name, mixed $data): bool`.
- `invalidatedatacache(string $name, bool $withpath = true): void`; `massinvalidate(string $name = ''): void` removes all entries starting with `$name` (all entries when empty).
- `makecachetempname()`, `isPathInside()` (used to warn when the cache lies in the web root).

Objects come back as arrays. Used by `Database::queryCached()` and `Settings`.

### DateTime

Real and game time. Include `Lotgd\DateTime` explicitly (`use`), otherwise PHP's `\DateTime` is meant.

- `relTime(int $date, bool $short = true): string` (age of a timestamp), `readableTime(float $seconds, bool $short = true): string`, `relativeDate(string $indate): string`.
- `checkDay()` – redirects to the new day when one is due; `isNewDay(int $now = 0): bool`.
- `gameTime(): int`, `getGameTime(): string`, `gameTimeDetails(): array`, `convertGameTime()`, `secondsToNextGameDay($details = false): int`.
- `dateDifference()`, `dateDifferenceEvents()`, `normalizeTimestamp()`, `newsTimestampFromOffset()`, `getMicroTime(): float`.

### DeathMessage

`select(bool $forest = true, array $extra = [], array $extrarep = []): array` – a random row of the `deathmessages` table (forest or graveyard) with placeholders substituted: `['deathmessage' => ..., 'taunt' => ...]`. `selectArray()` returns the parsed array form for `sprintf` translation.

### DebugLog

`add(string $message, int|false $target = false, int|false $user = false, string|false $field = false, int|false $value = false, bool $consolidate = true): void` – entry in the player audit log (`debuglog`). `$user` defaults to the session user. With `$field` and `$value`, entries of the same player and field on the same day are summed into one row unless `$consolidate` is false. For server events use `GameLog`.

### Dhms

`format(int|float $secs, bool $dec = false): string` – e.g. `1d2h3m4s` with translated unit letters.

### Diagnostics

Read side of the logs for the megauser diagnostics page: `gameLog()`, `debugLog()`, `failLog()`, `profiling()`, `counts()`, `timeline()`, `runtime()` and `pendingMigrations()`; `normalizeHours()`, `since()`, `windowLabel()` handle the time window.

### DumpItem

`dump(mixed $item): string` – printable representation of a variable, used by `Output::debug()` for arrays. `dumpAsCode(mixed $item, string $indent = "\t"): string` renders it as PHP code.

### EDom

`includeScript(): void` – outputs the script tag for `src/Lotgd/e_dom.js`, the JavaScript DOM helpers.

### EmailValidator

`isValid(string $email): bool` – a simple regular expression check of the address format.

### Encounter

Live encounters (player challenges player, duels). Enabled by setting `live_encounters` together with realtime and grants; see [ReactiveCore.md](ReactiveCore.md#presence-and-live-encounters--as-built).

- `challenge()`, `answer()`, `cancel()`, `leave()`, `rematch()` – each must run inside `Action::run()`.
- `find()`, `latest()`, `running()`, `record()`, `recordsSql()` – queries.
- `regionHtml()`, `presenceHtml()`, `watchHtml()`, `liveTargetsHtml()` – page regions; `liveHint()` says why a player cannot fight live.
- `settle()` ends a duel with an `Encounter\Outcome`; `cleanup(string $before)` removes old rows.

### ErrorHandler

Central error and exception handling.

- `register(): void` – installs the error, exception and shutdown handlers (`common.php` does this).
- `renderError()`, `handleError()`, `handleException()`, `fatalShutdown()`, `errorNotify()` (error mails when `notify_on_error` is on).
- `canShowDetailedErrorToCurrentUser(): bool` – details are shown only to megausers or when the operator opted in.
- `reportModuleFailure(string $module, string $where, \Throwable $e): void` – reports a throwing module without ending the page.

### ErrorHandling

`configure(): void` – sets `error_reporting(E_ALL ^ E_NOTICE)`.

### Events

`handleEvent(string $location, ?string $baseLink = null, ?string $needHeader = null): bool` – runs the module event queued in `specialinc`. When the event leaves navigation behind, the page ends inside this call; otherwise it returns true if the location description should be skipped.

### ExpireChars

`expire(): void` – deletes inactive characters (settings `expireoldacct`, `expirenewacct`, `expiretrashacct`, in days) and mails players whose accounts are about to expire. It runs at most once every 23 hours (setting `last_char_expire`); `Newday::charCleanup()` calls it.

### FightBar

`new FightBar()->getBar(int $current, int $max): string` – a small HTML health bar; empty when `$max` is 0.

### ForcedNavigation

Enforces that players only follow links the game gave them.

- `doForcedNav(bool $anonymous, bool $overrideforced): void` – run by `common.php`; a request for a link not in `allowednavs` ends on `badnav.php`.
- `claimedThisRequest()`, `claimSaved()`, `releaseUnsavedClaim()` – the page revision that turns away double clicks and second tabs.
- `allowOnStoredPage(int $acctid, array $links, callable $stillThePage): bool` – adds links to the stored page's navigation (async chat).

### Forest

`forest(bool $noshowmessage = false): void` – the forest description, navigation, the hooks `forest-desc` and `forest`, and developer event links. See [Forest.md](Forest.md) and `Forest\Outcomes`.

### Forms

Form builder and form security helpers.

- `showForm(array $layout, array $row, bool $nosave = false, $keypref = false): array` and `showFormTabbed()` – render an HTML form from a layout array (`"key" => "Label,type,..."`, a `"Title,title"` entry starts a section), filled with `$row`.
- `previewField(string $name, ...)` – text input with a live colour preview.
- CSRF: forms built here carry a token; the save branch must call `validateCsrf(): bool`. `isUnverifiedRequest(?string $scope = null): bool` / `isUnverifiedCoreOp($op, array $coreOps)` check a POST at page entry. `csrfField()`, `csrfScope()`.
- Controls: `postButton(string $url, string $label, ?string $confirm = null, ...)` (use for anything that changes data), `formActionButton()`, `linkButton()`, `disabledButton()`, `actionBar()`.
- `dataTableAttributes()` – attributes that make a table sortable and paged; `encodeOldValues()`/`decodeOldValues()`.

### GameLog

`log(string $message, string $category = GameLog::CATEGORY_GENERAL, bool $filed = false, ?int $acctId = null, string $severity = GameLog::SEVERITY_INFO): void` – a row in `gamelog`. Categories and severities are class constants; core code uses them, modules may pass their own category. Unknown severities become `info`.

### Grant

One-time links offered to a player for something another player started (see [ReactiveCore.md](ReactiveCore.md#phase-5--as-built)). Enabled by `grants_enabled` with guarded actions.

- `issue(int $acctid, string $action, array $target, string $targetKey, string $text, string $viewLink, int $ttlSeconds, int $grantedBy = 0): int` – returns the grant id.
- `claim(int $id, int $acctid, string $actionId): array` – inside `Action::run()`; closes the whole group (`$targetKey`), throws `ActionAborted` if not usable.
- `open()`, `find()`, `voidTarget(string $key)`, `addNavs()`, `regionHtml()`.

`Nav::grant()` is the shortcut for modules.

### HolidayText

`holidayize(string $text, string $type = 'unknown'): string` – passes text through the module hook `holiday`, which may replace words. Returns the text unchanged for players who opted out (`ihavenocheer`).

### Http

Access to the request variables. It does **not** make HTTP requests (see `PullUrl`).

- `get(string $var): string|false`, `post(string $var): string|array|false` – raw, unescaped values; `false` when absent.
- `allGet()`, `allPost()`, `postIsset(string $var): bool`.
- `set(string $var, mixed $val, bool $force = false)` – changes a GET variable only if it exists, unless `$force`; `postSet($var, $val, $sub)` only changes existing entries.
- `postParse(array|false $verify = false, string|false $subval = false): array` – `[columns, placeholders, parameters]` for a prepared statement; `$verify` limits the keys. Validate column names before using them in SQL.

Bind these values as query parameters and escape them on output.

### LocalConfig

`apply(): void` – sets `memory_limit` to 128M and `max_execution_time` to 90 seconds.

### Mail

In-game mail and outgoing e-mail.

- `systemMail(int $to, string|array $subject, string|array $body, int $from = 0, bool $noemail = false): void` – stores an in-game mail; arrays are translated `sprintf` calls. The body is cut to setting `mailsizelimit`; mail from players is censored unless the recipient allows it; an e-mail copy is sent according to the recipient's preferences.
- `send(array $to, string $body, string $subject, array $from, $cc = false, string $contenttype = 'text/plain', bool $withErrorInfo = false): bool|array` – e-mail via PHPMailer.
- `deleteMessage(int $userId, int $messageId)`, `deleteMessages()`, `markRead()`, `markUnread()`, `inboxCount(int $userId, bool $onlyUnread = false): int`, `isInboxFull()`, `getInbox()`, `getMessage(int $userId, int $messageId): ?array`, `adjacentMessageIds(int $userId, int $messageId): array`. All are restricted to messages of `$userId`.

### Moderate

`commentmoderate(string $intro, string $section, string $message, int $limit = 10, string $talkline = 'says', ?string $schema = null, bool $viewall = false): void` and `viewmoderatedcommentary()` – the moderation view of a commentary section.

### ModuleManager

Static administration helpers: `listInstalled(?string $category = null, string $sortBy = 'installdate', bool $ascending = false): array`, `listUninstalled()`, `getInstalledCategories()`, and `install()`, `uninstall()`, `activate()`, `deactivate()`, `reinstall()`, `forceUninstall()` (removes a module whose file is missing), each returning `bool`. Do not confuse it with `Modules\ModuleManager`, which holds per-request module state.

### Modules

The core of the module system. Modules usually call it through the legacy functions (`get_module_pref()` and so on); see [Hooks.md](Hooks.md).

- `hook(string $hookName, array $args = [], bool $allowInactive = false, $only = false)` – runs the registered callbacks by priority and returns the (possibly changed) `$args`. A throwing module is skipped and reported, except on critical hooks, inside a guarded action and inside an open transaction.
- Settings: `getModuleSetting(string $name, ?string $module = null)`, `setModuleSetting()`, `incrementModuleSetting()`, `getAllModuleSettings()`.
- User preferences: `getModulePref(string $name, ?string $module = null, ?int $user = null)`, `setModulePref(string $name, $value, ?string $module = null, ?int $user = null)`, `incrementModulePref()`, `clearModulePref()`, `getAllModulePrefs()`, `deleteUserPrefs()`. `$module` and `$user` default to the running module and the session user.
- Object preferences: `getObjPref(string $type, $objid, string $name, ?string $module = null)`, `setObjPref()`, `incrementObjPref()`, `deleteObjPrefs()`.
- Registration (in `_install()`): `addHook(string $hookname, $functioncall = false, $whenactive = false)`, `addHookPriority()`, `addEventHook(string $type, string $chance)`, `wipeHooks()`.
- Status: `isActive()`, `isInstalled()`, `getStatus()`, `checkRequirements()`, `block()`, `unblock()`, `inject()` (loads a module file).
- `partialDeclaration()` – pages a module allows to update in place.

### Motd

Message of the Day and polls: `motdItem()`, `pollItem()`, `motdForm()`, `motdPollForm()`, `motdAdmin()`, `saveMotd()`, `savePoll()`, `motdDel()`, `recordPollVote(int $motditem, int $choice, int $account)` with `validatePollVoteIdentifier()`/`validatePollVoteChoice()` for posted values.

### MountName

`getmountname(): array` – `[name, lowercase form]` of the player's mount (`Your X`/`your X`, or the player's own name for it); both empty without a mount.

### Mounts

- `getmount(int $horse = 0): array` – the mount row, cached for an hour, `[]` if unknown.
- `getInstance()->getPlayerMount()`, `setPlayerMount()`, `loadPlayerMount(int $horse)`.
- `grantToCurrentUser(int $mountId): string` – sets `hashorse` and applies the mount buff; returns `GRANT_SUCCESS`, `GRANT_NOT_FOUND` or `GRANT_INVALID_BUFF`.
- `prepareBuffForEditor(mixed $storedBuff, int $mountId): array` – used by the mount editor.

### Names

Player titles and names. Each method takes an optional account row (`$old`), else the session user. They return strings; saving is up to the caller.

- `getPlayerTitle($old = false)` – custom title, else title.
- `getPlayerBasename($old = false)` – name without title.
- `changePlayerName(string $newname, $old = false): string`, `changePlayerCtitle(string $nctitle, $old = false): string`, `changePlayerTitle(string $ntitle, $old = false): string` – the new full `name`.

### Nav

The navigation builder, documented in [Nav.md](Nav.md).

- `add($text, $link = false, $priv = false, $pop = false, $popsize = '500x300')` – without a link a section headline; with an empty text and a link the URL is allowed without being shown. `$text` may be an array for `sprintf`. `addNotl()` skips translation.
- `addHeader()`, `addSubHeader()`, `addColoredHeader()`, `addColoredSubHeader()`.
- `blockNav()`, `unblockNav()`, `setBlockNewNavs()`, `appendLink()`, `appendCount()`, `navSort()`.
- `checkNavs()`, `navCount()`, `countViableNavs()`, `buildNavs()`, `clearNav()`, `capture()`/`restore()`.
- `grant(...)` – see `Grant`.

Links that are not registered here are refused by `ForcedNavigation`.

### Newday

Work of the new day and daily maintenance (the per-player refill is in `newday.php`).

- `runOnce()` – once per game day: hook `newday-runonce`, removal of cache files older than 24 hours and, unless setting `newdaycron` is on, the three cleanups below.
- `dbCleanup()` (optimises tables), `commentCleanup()` (expires logs, mail, news, ...), `charCleanup()` (calls `ExpireChars::expire()`); also run by `cron.php`.
- `dragonPointRecalc()`, `dragonPointSpend()`, `setRace()`, `setSpecialty()` – steps of the new day page.

### Nltoappon

`convert(string $in): string` – turns newlines into the colour code `` `n ``.

### Output

Collects page output and converts colour codes to HTML. Use `Output::getInstance()`; the methods are not static (except the asset helpers).

- `output($format, ...$args)` – translates the format, then `sprintf`s the arguments (not translated). HTML is escaped; a trailing `true` argument disables escaping.
- `outputNotl($format, ...$args)` – the same without translation; `rawOutput(string $html)` – appended as is.
- `appoencode($data, $priv = false)` – colour codes to HTML.
- `debug($text, $force = false)` – visible to superusers with `SU_DEBUG_OUTPUT`, or with `$force` to everyone.
- `getOutput()` (closes open tags), `getRawOutput()`, `capture()`/`restore()`, `setBlockNewOutput()`.
- Static: `requireVendorAsset(string $library, string $type, ...)`, `addHeadMarkup(string $markup)`.

### OutputArray

`output(array $array, string $prefix = ''): string` – readable dump of an array; `code(array $array): string` – PHP code recreating it.

### Page

Singleton with page metadata: `getInstance()`, version (`setLogdVersion()`/`getLogdVersion()`), copyright and licence. Sub-namespace `Page\` renders pages.

### PageParts

Parts of the page frame: `popup(string $page, string $size = "550x300")`, `mailLink()`, `motdLink()`, `charStats()`, `addCharStat(string $label, mixed $value = null)`, `getCharStat()`, `setCharStat()`, `wipeCharStats()`, plus helpers the footer uses to assemble header and footer. `pageHeader()`, `pageFooter()`, `popupHeader()` and `popupFooter()` are deprecated wrappers of `Page\Header` and `Page\Footer`.

### Partner

`getPartner($player = false): string` – the name of the inn partner (settings `barmaid`/`bard`, by the player's preference) or, with `$player` true, of the married partner.

### PasswordHelper

Password hashing: `hash(string $plaintext): string` (bcrypt), `verify(string $plaintext, string $storedHash, int $algo): bool` (`ALGO_MODERN` or legacy double MD5), `matchTyped()`, `needsRehash()`, `isLegacy()`, `minLength(Settings)` and `isTooShort()` for newly chosen passwords. Never store or compare passwords any other way.

### PhpGenericEnvironment

Access to request and server values independent of the web server: `setup()`, `getSession()` (by reference), `getRequestUri()`, `getScriptName()`, `getPathInfo()`, `getRemoteAddr()`, `getServer(string $key, mixed $default = null)`, their setters, `getPageStartTime()` and `sanitizeUri()`.

### PlayerFunctions

- `charCleanup(int $id, int $type): bool` – cleanup before an account is deleted (hook `delete_character` can prevent it).
- `getPlayerAttack()`, `getPlayerDefense()`, `getPlayerSpeed()`, `getPlayerPhysicalResistance()` – each takes an account id or `false` for the session user; `explainedGetPlayerAttack()`/`Defense()` return the breakdown as text.
- `getPlayerDragonkillmod(bool $withhitpoints = false): float`, `expForNextLevel(int $curlevel, int $curdk): float`.
- `isPlayerOnline($player = false): bool`, `massIsPlayerOnline()`.
- `applyTempStat(string $name, int|float $value, string $type = 'add'): bool`, `checkTempStat()`, `suspendTempStats()`, `restoreTempStats()` – temporary stat changes that are not saved.
- `validDkTitle()`, `getDkTitle(int $dks, int $gender, ...)`, `levelUp(array $user, ...)`, `levelUpCompanion()`.

### PlayerSearch

Account search with bound parameters: `findExactLogin()`, `findByDisplayNamePattern()`, `findByDisplayNameFuzzy()`, `findForTransfer()`, `legacyLookup()`, `searchListByName()`, `createCharacterWildcardPattern()`. Pass the columns you need; results are arrays of rows.

### Presence

Who is online and where (realtime): `note(array $user, string $script)` is called by the footer, `leave(int $acctid)` on logout, `online()`, `placeOfPlayer(int $acctid): ?string`, `placeOf(string $script)` (hook `presence-place`), `placeName()`, `enabled()`.

### PullUrl

`pull(string $url)` – fetches a URL with `file()`, else cURL (timeout setting `curltimeout`), else a plain HTTP socket. Returns the lines of the response, or `false`.

### Pvp

Player versus player combat.

- `warn(bool $dokill = false): void` – shows the immunity warning; with `$dokill` the immunity is removed. Hook `pvpwarning`.
- `setupTarget($name)` – target data for an account id or login, or `false` if not attackable.
- `victory($badguy, $killedloc, $options = false)`, `defeat($badguy, $killedloc, $taunt, $options = false)`.
- `listTargets($location = false, $link = false, $extra = false, $sql = false): void` – the target table.

### Random

`eRand(?int $min = null, ?int $max = null): int` – uniform integer via `random_int()`; without arguments 0 to `mt_getrandmax()`, with one 0 to `$min`, reversed bounds are swapped. `rRand(?float $min, ?float $max): float` – three decimals. Legacy: `e_rand()`, `r_rand()`.

### Realtime

The outbox that tells open pages a region changed (see [ReactiveCore.md](ReactiveCore.md#phase-4--as-built)). `publish()` (inside an action), `notify()` (not part of an action), `announce()` (joins whatever transaction is open); the payload is `['region' => ..., 'version' => ...]`, never content. `userChannel(int $acctid)`, `sectionChannel(string $section)`, `enabled()`, `enabledFor(array $user)`.

### Redirect

`redirect(string $location, string|bool $reason = false): void` – allows only `$location` as the next navigation (except for `badnav.php`), saves the user, sends the `Location` header and ends the request. In an async request it answers HTTP 409 with JSON instead and saves nothing. `$reason` only appears in debug text.

### RefererLogger

`log(array $server, string $requestUri, string $remoteAddr): void` – counts external HTTP referrers in the `referers` table.

### RegisterGlobal

`register(array $var): void` – copies each key of the array into `$GLOBALS`. Only for old code; never pass request data.

### SafeEscape

`escape(string $input): string` – adds a backslash before quotes not already escaped. It is **not** SQL escaping; use bound parameters.

### Sanitize

Text cleaning, mostly of colour codes. None of it makes a value safe for SQL or HTML.

- Colour codes: `sanitize()`, `stripAllColorCodes()` (`fullSanitize()` is the deprecated alias), `colorSanitize()` (keeps formatting), `preventColors()`, `escapeCodes()`.
- Player formatting and emoji: `userFormatting()`, `balanceFormatting()`, `formattingAllowed(string $area)`, `stripEmoji()`, `commentaryEmojiMode()`.
- Names: `sanitizeName(bool $spaceallowed, string $inname)`, `sanitizeColorname()`, `modulenameSanitize()`.
- Other: `newlineSanitize()`, `commentSanitize()`, `cmdSanitize()`, `comscrollSanitize()`, `translatorUri()`, `translatorPage()`, `logdnetSanitize()`, `sanitizeHtml()` (removes HTML, script and style), `sanitizeMb()`, `stripslashesArray()`.

### SecurityLog

`event(string $message, array $context = [], ?int $acctId = null, string $severity = GameLog::SEVERITY_WARNING, bool $persist = true): string` – records a refused or detected security event in the PHP log and `gamelog`; returns the correlation id. Put no secrets in `$context`.

### Serialization

`safeUnserialize(mixed $data): mixed` – unserializes with `allowed_classes => false`; returns the input when it is not a valid serialized string. `isValidSerialized(mixed $data): bool`.

### ServerFunctions

`isTheServerFull(): bool` (setting `maxonline`), `resetAllDragonkillPoints(int|array|false $acctid = false)`, `isSecureConnection(): bool`, `isHttpsRequest(): bool` (also recognises forwarded-protocol headers of a proxy).

### Settings

Configuration values of the `settings` table (`Settings::getInstance()`; `new Settings('settings_extended')` for the long texts).

- `getSetting(string|int $name, mixed $default = false): mixed` – a missing setting is **written** with the default. `usedatacache` and `datacachepath` come from `dbconnect.php`.
- `saveSetting(string|int $name, mixed $value): bool`, `loadSettings()`, `clearSettings()`, `getArray()`, `setInstance()`, `hasInstance()`.

Values come back as strings; cast them.

### Specialty

`increment(string $colorcode, string|bool $spec = false): void` – lets the player's specialty (or `$spec` for this call) gain a point through the hook `incrementspecialty`.

### Spell

`check(string $input, string|false $words = false, string $prefix = ..., string $postfix = ...): string` – spell checker: wraps words not in the dictionary file (setting `dictionary`, default `/usr/share/dict/words`) in the prefix and postfix. Returns the input unchanged if the file is missing. It has nothing to do with magic.

### Sql

`error(string $sql): string` – debug text with the session, the statement and the last database error. Show it to developers only.

### Stripslashes

`deep(mixed $input): mixed` – `stripslashes()` recursively over arrays.

### SuAccess

`check(int $level): void` – call at the top of a superuser page. Without the right the character is killed, loses gold and 25% experience, the event is logged, superusers are mailed and the request ends. The hook `check_su_access` can also deny access.

### Substitute

`apply(string $string, array|false $extra = false, array|false $extrarep = false): string` – replaces placeholders such as `{goodguyname}` and `{badguyname}` in battle and buff texts; `$extra`/`$extrarep` add your own. `applyArray()` returns a `sprintf` array instead.

### Template

Skin selection and legacy templates (`Template::getInstance()`).

- `prepareTemplate(bool $force = false)` – loads the player's or default skin (setting `defaultskin`).
- `templateReplace(string $itemname, array|false $vals = false): string` – fills a template section (a Twig partial when the Twig skin has one); `''` for a missing section.
- `getAvailableTemplates()`, `isValidTemplate()`, `loadTemplate()`, `addTypePrefix()`, `setTemplateCookie()`, `getTemplateCookie()`, getters and setters of name, sections and message.

### Translator

Translation of user-facing text.

- `translate(string|array $in, $namespace = false): string|array` – unchanged when translation is off. `translateInline()` adds the translator controls, `sprintfTranslate(...)` translates the format and applies arguments, `translateMail($in, int $to)` uses the recipient's language, `tl()`.
- `tlschema($schema = false)` – push a namespace, or pop with no argument; always pair them.
- `translatorSetup()`, `getInstance()->getLanguage()`/`setLanguage()`, `enableTranslation()`, `translateLoadNamespace()`, `translationCacheKey()`.

### TwigTemplate

The Twig engine for skins in `templates_twig/`: `init(string $templateName, ?string $datacachePath = null)`, `render(string $view, array $context = []): string`, `isActive()`, `deactivate()`, `getPath()`, `shouldAutoReload()` (depends on `APP_ENV`).

### UserLookup

`lookup($query = false, $order = false, $fields = false, $where = false): array` – deprecated; returns `[rows, errorMessage]`. `$where` and `$order` are placed into the SQL as given, so never pass request data there. Use `PlayerSearch` in new code.

### VersionConflict

Exception thrown by `Accounts::persist(true)` when another request changed the account since it was read; `Action::run()` turns it into a `conflict` result.
