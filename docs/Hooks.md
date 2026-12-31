# Module Hook Reference

Legend of the Green Dragon exposes hook points so modules can extend or override core behaviour without
patching the engine. Each hook receives an array of arguments and should return the (potentially modified)
array so downstream listeners see the latest values.

When a page renders, the footer is populated by these hooks (`Lotgd\PageParts::applyFooterHooks()`):

- `footer-$script` fires first with the current script name (for example, `footer-village` or `footer-newday`).
- If the script is `runmodule.php`, `footer-{module}` follows, with the value of the `module` request parameter.
- `everyfooter` runs last. While it runs, the arguments also hold `__scriptfile__` (the script name); the core removes it afterwards.

Popup pages fire `footer-popup` instead of the three above (`applyPopupFooterHooks()`).

These hooks return an associative array of template token => **list of output fragments**. The core joins each
list with `implode()` and swaps it into the template, so append (`$args['token'][] = $html;`) instead of
assigning. A string in place of the list is a `TypeError` that the module guard does not catch.

How to write a module around these hooks is described in [ModuleDevelopment.md](ModuleDevelopment.md).

The tables list every hook the core fires, by topic. "Return value: ignored" means the hook only lets a module
act (output, navigation, state changes); changes to the arguments have no effect. Hooks fired by the modules
bundled in `modules/` are in [their own section](#hooks-fired-by-bundled-modules).

## Table of Contents

- [Registration and Lifecycle](#registration-and-lifecycle)
- [Event Hooks](#event-hooks)
- [When a Module Throws](#when-a-module-throws)
- [Core Pages](#core-pages)
- [Combat and Progression](#combat-and-progression)
- [Town Services and Shops](#town-services-and-shops)
- [Locations and Travel](#locations-and-travel)
- [Communication and Social Features](#communication-and-social-features)
- [Administration and Tools](#administration-and-tools)
- [Module Utilities](#module-utilities)
- [Installer and Configuration](#installer-and-configuration)
- [Hooks Fired by Bundled Modules](#hooks-fired-by-bundled-modules)

## Registration and Lifecycle

Declare all desired hooks in `<module>_install()` using
`module_addhook()`, `module_addhook_priority()` and `module_addeventhook()`
(or the corresponding `Lotgd\Modules\HookHandler` methods). Registration uses
`ModuleManager::getMostRecentModule()` as the module name. Normal hooks match by
module, location and callback; event hooks match by module and event type.
Registering the same match replaces it rather than adding a duplicate.

The core's lifecycle paths differ:

| Path | Existing hook cleanup |
| --- | --- |
| Automatic update in `Modules::inject()` | Calls `wipeHooks()` before rerunning `<module>_install()`. All normal and event hooks of that module are removed and the callback redeclares the desired set. Omitting an obsolete hook is sufficient. |
| Successful uninstall / forced uninstall cleanup | Calls `wipeHooks()` to remove that module's normal and event hooks. |
| Explicit `Installer::install()` | Does not itself wipe hooks before the callback. In particular, `$force = true` deletes the module row before injection, bypassing the automatic update's cleanup of that row. Do not assume every `_install()` invocation starts with an empty hook set. |
| Direct call to `<module>_install()` | Bypasses the core lifecycle; no automatic cleanup. |

An automatic update happens when the module is injected and its stored row is out
of date: the file's modification time differs from the stored one and its content
hash differs too (or none is stored yet), or `infokeys` or `version` is missing, or a reinstall was asked
for. A file whose timestamp alone changed (a new checkout or image) only gets the
new time stored; its hooks stay. Changing an output condition alone does not
require manually dropping a registration.

`wipeHooks()` also invalidates the shared `hook-*`, `module_prepare-*` and
`event-*` cache families in memory/on disk and clears request-local hook
preloads. This prevents removed registrations from surviving in cached lists;
other modules' registrations remain in the database and are loaded again.

`wipeHooks()`, `dropHook()` and `dropEventHook()` are low-level helpers for core
lifecycle/registration work. Normal module code should declare registrations in
`_install()` and let the automatic update rebuild them. `addHookPriority()`
already calls `dropHook()` for its matching registration, and `addEventHook()`
likewise calls `dropEventHook()`. Calling a drop helper first is unnecessary.
The legacy `module_wipehooks()`, `module_drophook()` and
`module_dropeventhook()` wrappers remain callable for backward compatibility;
this guidance does not introduce an access restriction or remove those APIs.

These helpers persistently delete registrations for the implicit current
module. They do not just hide output or disable a callback for one request, and
calling them under the wrong module context can affect another module's
registrations. To hide a link or text on a particular page, keep the hook and
guard only the relevant output inside its callback.

### Registration functions

| Function | Effect |
| --- | --- |
| `module_addhook($hookname, $functioncall = false, $whenactive = false)` | Same as `module_addhook_priority()` with priority 50. |
| `module_addhook_priority($hookname, $priority = 50, $functioncall = false, $whenactive = false)` | Registers the current module for `$hookname`. |
| `module_addeventhook($type, $chance)` | Registers an event, see [Event Hooks](#event-hooks). |
| `module_drophook($hookname, $functioncall = false)` / `module_dropeventhook($type)` / `module_wipehooks()` | Removal helpers, see above. |

- `$functioncall` is the callback's function name; the default is `<module>_dohook`.
- `$whenactive` is PHP code that the core `eval()`s before each call, for example
  `'return date("N") > 5;'`. The callback runs only if the result is true when cast
  to bool. Empty means always.
- Callbacks on one hook run in ascending priority, then by module name.

### How a hook is called

Core code calls `Lotgd\Modules\HookHandler::hook($name, $args = [], $allowInactive = false, $only = false)`;
`modulehook()` is the legacy wrapper with the same parameters. The callback signature is
`function <module>_dohook(string $hookname, array $args): array`.

- Each callback receives what the one before it returned. Always return `$args`; a return value that is
  not an array raises a warning and is discarded. A registration whose function does not exist raises a warning.
- Only active modules are called. `$allowInactive = true` includes inactive ones; `$only` restricts the
  call to one module.
- While a callback runs, `module_*` settings and preferences default to that module, and the translation
  schema is `module-<name>`.
- Modules blocked with `blockmodule()` are skipped (`unblockmodule()` lifts it).
- In the installer no hook is run; the arguments come back unchanged.
- A module may fire its own hooks with the same functions.

## When a Module Throws

An exception or error a module throws in a hook, in an event or in the chance of
an event does not end the page. The module is left out, the page goes on
(`Lotgd\Modules\FailureGuard`):

- The hook's arguments stay as they were before the module. Its output, open
  buffers and translation schema are taken back, and so are its changes to
  `$session['user']`, the buffs and the companions. An event also loses its
  links, and the player leaves it (`specialinc` is cleared). What the module
  already wrote to the database stays.
- Players see one line naming the module. A megauser, or everyone with
  `show_error_details` on, also sees the message, the file and the call stack.
  The PHP error log gets a line, and `notify_on_error` sends its mail.

The error still ends the page:

- in the hooks listed in `FailureGuard::CRITICAL_HOOKS`, whose answer is a
  permission, a check or a step that must not be skipped: `addpetition`,
  `blockcommentarea`, `check-create`, `check-login`, `check_su_access`,
  `clan-setrank`, `delete_character`, `dk-preserve`, `donation_adjustments`,
  `everyhit`, `header-mail`, `insertcomment`, `newday-intercept`,
  `player-login`, `pre-login`, `process-createclan`, `pvpmodifytargets`,
  `rawsql-execphp`, `rawsql-execsql`, `validateprefs`, `validatesettings`. Add a
  new hook there when going on without its answer would be unsafe. When a module
  fires such a hook itself, that module is left out instead, before it does what
  it asked for;
- inside an open database transaction or a running `Lotgd\Action`, so that its
  owner rolls it back;
- in a module's own page function (`<module>_run()` on `runmodule.php`); other
  modules' hooks fired on that page are still recovered.

PHP cannot catch every failure: a function declared twice, exhausted memory or
the time limit still end the page.

## Event Hooks

Random events ("Something Special!") are registered separately from normal hooks:

```php
module_addeventhook('forest', 'return 100;');
```

The second argument is PHP code, `eval()`ed each time events are collected, that returns the raw chance
(clamped to 0–100; a chance that throws counts as 0). A module has one registration per type. The module
must define `<module>_runevent(string $type, string $link)`; `$link` is the URL prefix for the event's own
navigation.

| Type | Triggered in | Chance that any event happens |
| --- | --- | --- |
| `forest` | `forest.php` (searching) | setting `forestchance` |
| `village` | `village.php` | setting `villagechance` |
| `inn` | `pages/inn/inn_default.php` | setting `innchance` |
| `gardens` | `gardens.php` | setting `gardenchance` |
| `graveyard` | `pages/graveyard/case_battle_search.php` | setting `gravechance` |
| `travel` | `modules/cities/run.php` | cities module setting `travelspecialchance` |

`module_events($type, $basechance, $baseLink = null)` first rolls against `$basechance`; then picks one event
by its normalized chance (each raw chance as a share of the sum, never above the raw chance, so the shares can
add up to less than 100 and no event happens). It returns 1 if an event ran, else 0. `module_do_event()` runs
one module's event directly. `module_display_events($type, $script)` shows developers (`SU_DEVELOPER`) a
table of triggers, including inactive modules. A module may use its own type names.

Two hooks belong to events:

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `collect-events` | `Lotgd\Modules::collectEvents()` | List of `['modulename', 'rawchance', 'normchance']` | The list to choose from | Change or block chances. `normchance` is already computed; `rawchance` 0 skips an entry. |
| `runevent_{module}` | `Lotgd\Modules::doEvent()` | `['type' => string, 'baselink' => string, 'get' => array, 'post' => array]` | ignored | React after that module's event ran. `post` is the `$_POST` array, unescaped. |

## Core Pages

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `accountstats` | `account.php` | List of `['title' => string, 'value' => string]` rows | The rows to show | Add account statistics. Titles of the core rows are already translated. |
| `check-create` | `create.php` | All POST fields (`Http::allPost()`), including the passwords | Set `blockaccount` => true and `msg` => string to refuse | Validate a registration. Critical. |
| `create-form` | `create.php` | None | ignored | Print extra registration fields. |
| `process-create` | `create.php` | All POST fields (including the passwords) plus `acctid` | ignored | Follow-up after the account was inserted. Do not log the arguments. |
| `pre-login` | `login.php` | None | ignored | Fires when a name was posted and the visitor is not logged in, before any account query (rate limits, CAPTCHA). To refuse, the module must end the request itself. Critical. |
| `check-login` | `login.php` | None | ignored | Fires after the password matched and the ban checks. To refuse, the module must end the request itself. Critical. |
| `player-login` | `login.php` | None | ignored | A player logged in (refresh caches, messages). Critical. |
| `player-logout` | `Lotgd\Accounts::logOut()` (`login.php`, a room at the inn) | None | ignored | A player leaves. `$session['user']` is still set and the account is already written as logged out. |
| `index` | `home.php` | None | ignored | Add navigation or text to the public home page. |
| `index-login` | `home.php` | None | ignored | Extend the login form area. Not fired when the server is full. |
| `index_bottom` | `home.php` | None | ignored | Append to the bottom of the home page. |
| `newday-intercept` | `newday.php` | None | ignored | Runs before the new-day page. A module that replaces it must end the request. Critical. |
| `news-intercept` | `news.php` | None | ignored | Runs before the news page; a replacement must end the request. |
| `everyheader` | `src/Lotgd/Page/Header.php` | `['script' => string]` | ignored | Once per script and request, from `Header::pageHeader()`. |
| `header-{script}` | `src/Lotgd/Page/Header.php` | None | ignored | Family, for example `header-village`. Fired right after `everyheader`. |
| `header-popup` | `src/Lotgd/Page/Header.php` | None | ignored | Before a popup page's header is built. |
| `footer-{script}` | `src/Lotgd/PageParts.php` | Token => list of fragments | Same map | Family, for example `footer-village`; see the introduction. |
| `footer-{module}` | `src/Lotgd/PageParts.php` | Token => list of fragments | Same map | Only on `runmodule.php`. |
| `everyfooter` | `src/Lotgd/PageParts.php` | Token => list, plus `__scriptfile__` | Same map | Every non-popup page. |
| `footer-popup` | `src/Lotgd/PageParts.php` | Token => list of fragments | Same map | Popup pages. |
| `holiday` | `Lotgd\HolidayText::holidayize()` | `['text' => string, 'type' => string]` (`nav`, `output`, `comment`) | `text` replaces the string | Seasonal text replacement. Runs very often; keep it cheap. Skipped for players with the pref `ihavenocheer` and for calls made while this hook runs. |
| `motd-item-intercept` | `Lotgd\Motd::motdItem()` | `['id' => int]` | ignored | Print something between a MoTD item's subject and body. |
| `motd-link` | `Lotgd\Page\Footer` | `['link' => string]` | `link` is used as the MoTD link | Replace the MoTD link in the page template. |
| `pageparts-favicon` | `Lotgd\Page\Footer`, `async/setup.php` | `['favicon-link' => string]` | `favicon-link` markup | Replace the favicon tags. `async/setup.php` reads the 32x32 icon only from a tag with `rel="icon"`, `sizes="32x32"`, `href` in that order. |
| `headscript_pre` / `headscript_mid` | `src/Lotgd/PageParts.php` | `['markup' => []]` | `markup`: string or list of strings | Raw HTML in `<head>`: `pre` before the pre-bucket vendor assets, `mid` after the collected head markup. Escape it yourself. |
| `paypal-below` | `src/Lotgd/PageParts.php` | `['paypal_below' => string]` | String or list of strings | Raw HTML for the `{paypal_below}` template token. Sanitize untrusted input. |
| `presence-place` | `Lotgd\Presence::placeOf()` | `['script' => string, 'place' => string]` | `place`, cut to 32 characters | Name where the player is (default `elsewhere`). |
| `async-handlers` | `src/Lotgd/Async/Dispatcher.php` | Empty array | Map of handler name => class name | Add AJAX handler classes ([ReactiveCore](ReactiveCore.md)). Invalid names or missing classes are dropped; core handlers cannot be replaced. |
| `showformextensions` | `src/Lotgd/Forms.php` | Empty array | Map of field type => callable `($name, $value, $info)` | Add field types to `Forms::showForm()`; the callable prints the input. |
| `hof-add` | `hof.php` | None | ignored | Add navigation to the Hall of Fame. |

## Combat and Progression

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `battle` | `battle.php` | List of enemy arrays | ignored | Fight round starts. Changes to the passed enemies are lost. |
| `apply-specialties` | `Lotgd\Battle::applySkill()` | None | ignored | Fires every time `op=fight` is processed, also without a skill; read `skill` and `l` from the request and apply buffs. |
| `fightnav-specialties` | `Lotgd\Battle::fightnav()` | `['script' => string]` | ignored | Add specialty links; only when special abilities are allowed. |
| `fightnav` | `Lotgd\Battle::fightnav()` | `['script' => string]` | ignored | Add other fight links; same condition. |
| `fightoptions` | `Lotgd\Battle::prepareFight()` | The fight's options, at least `maxattacks` | Options used for the fight | Change per-player combat options. |
| `battle-victory` / `battle-defeat` | `battle.php` | The last processed `$badguy` with `type` | The `$badguy` array | React to the end of a fight. The returned value is not written back to the fight. |
| `forest-victory-xp` | `battle.php` | `['experience' => int]` | `experience` is awarded | Fires per defeated enemy with the `instantexp` setting, outside PvP and training fights (not only forest fights). |
| `modify-buff` | `Lotgd\Buffs::applyBuff()` | `['name' => string, 'buff' => array]` | `buff` is stored | Change any buff as it is applied. Keep the `buff` key. |
| `companionsallowed` | `Lotgd\Buffs::applyCompanion()` | `['maxallowed' => int]` | `maxallowed` | Raise or lower the companion limit. |
| `incrementspecialty` | `Lotgd\Specialty` | `['color' => string]` | ignored | The module of `$session['user']['specialty']` raises its skill. |
| `forestsearch` | `forest.php` | None | ignored | A forest search starts (before events). |
| `soberup` | `forest.php`, `modules/cities/run.php` | `['soberval' => float, 'sobermsg' => string, 'schema' => string]` | ignored | A module lowers its own intoxication value by the factor `soberval` and prints `sobermsg`. |
| `forestsearch_noevent` | `forest.php` | None | ignored | No event happened; a normal fight follows. |
| `forest_enter` | `forest.php` | None | ignored | Before the forest menu is shown (no `op`). |
| `validforestloc` | `Lotgd\Forest` | Empty array | Map with location names as keys | Locations where the dragon can be sought. Empty means everywhere. Only asked for players at `maxlevel` who have not seen the dragon. |
| `forest-desc` | `Lotgd\Forest` | None | ignored | Append to the forest description (only when the text is shown). |
| `forest` | `Lotgd\Forest` | Empty array | ignored | Add forest navigation or output. |
| `forestfight-start` | `forest.php` | `['enemies' => array, 'options' => ['type' => 'forest']]` | The attack stack that is fought | Change the generated enemies. |
| `creatureencounter` | `Lotgd\Forest\Outcomes::buffBadguy()` | `$badguy` array | The `$badguy` array | Adjust a generated creature before the flux messages. |
| `buffbadguy` | `Lotgd\Forest\Outcomes::buffBadguy()` | `$badguy` array | The `$badguy` array, used as the enemy | Last adjustment of a generated creature. |
| `alter-gemchance` | `Lotgd\Forest\Outcomes` | `['chance' => int]` | `chance` | A gem drops with probability 1 in `chance` (lower is better; keep it at least 1). |
| `pvpstart` | `pvp.php` | `['atkmsg' => string, 'schemas' => ['atkmsg' => string]]` | Same keys | Change the PvP introduction. `atkmsg` receives the remaining fights as `%s`. |
| `pvpwarning` | `Lotgd\Pvp::warn()` | `['dokill' => bool]` | ignored | PvP immunity warning; `dokill` true means the immunity is being given up. |
| `pvpmodifytargets` | `Lotgd\Pvp` | List of target account rows | The rows listed | Filter or mark targets. Critical. |
| `pvpcount` | `Lotgd\Pvp` | `['count' => int, 'loc' => string]` | `handled` => true suppresses the core line | Per other location with sleeping targets. |
| `pvpadjust` | `Lotgd\Pvp::setupTarget()` | The opponent row | The row that is fought | Change the opponent's stats. With `acctid` 0 the player fights a monster instead: no account is changed and no mail is sent; `pvpwin` and `pvploss` still fire. |
| `pvpwin` | `Lotgd\Pvp::victory()` | `['pvpmessageadd' => string, 'handled' => bool, 'badguy' => array, 'options' => array]` | `pvpmessageadd` goes into the mail; `handled` => true | `handled` only suppresses the core news entry; gold and experience are still processed. |
| `pvploss` | `Lotgd\Pvp::defeat()` | `['pvpmsgadd' => string, 'taunt' => string, 'handled' => bool, 'badguy' => array, 'options' => array]` | `pvpmsgadd`, `handled` | As `pvpwin`. Note the different key name for the mail text. |
| `encounter-accepted` | `Lotgd\Encounter` | `['encounter' => array]` | ignored | A live duel or other encounter was accepted. Runs after the action committed: an exception is only logged and undoes nothing. |
| `duel-finished` | `Lotgd\Encounter` | `['encounter' => array, 'outcome' => array, 'payout' => ?array]` | ignored | A duel was settled; also after the commit. |
| `master-autochallenge` | `train.php` | None | ignored | The master hunts down a player who skipped training. |
| `training-victory` / `training-defeat` | `train.php` | `$badguy` array | ignored | React to the outcome. |
| `buffdragon` | `dragon.php` | Dragon `$badguy` array | The dragon that is fought | Change the final boss. |
| `hprecalc` | `dragon.php` | `['total', 'dkpoints', 'extra', 'base']` (ints) | `dkpoints` and `extra` are used | New maximum hitpoints are `10 + dkpoints + extra`; `total` and `base` are ignored. |
| `dk-preserve` | `dragon.php` | Map of account column => 1 | Columns with a true value survive the dragon kill | Add your column: `$args['column'] = 1`; every other column is reset to its default. Critical. |
| `dragonkilltext` | `dragon.php` | None | ignored | Print more text after the victory narrative (it does not replace it). |
| `dragonkill` | `dragon.php` | Empty array | ignored | Rewards or resets after the character was reset. |
| `dragondeath` | `dragon.php` | Empty array | ignored | The dragon killed the player; gold and hitpoints are already 0. |
| `dkpointlabels` | `newday.php` | `['desc' => array, 'buy' => array]` | `desc` and `buy` | Label dragon point choices (`desc`) and which of them can be bought (`buy`, key => 0 or 1). |
| `pdkpointrecalc` | `Lotgd\Newday::dragonPointRecalc()` | None | ignored | Dragon points are being reassigned (POST values are the new counts). |
| `dragonpointreset` | `Lotgd\ServerFunctions::resetAllDragonkillPoints()` | `[0 => account row]` | ignored | Fired per account after its dragon points were reset. |
| `chooserace` | `Lotgd\Newday::setRace()` | None | ignored | Describe your race and link to `newday.php?setrace=…`. With no link added, the player becomes Human. |
| `setrace` | `Lotgd\Newday::setRace()` | None | ignored | The race was chosen and stored in `$session['user']['race']`; react if it is yours. |
| `choose-specialty` | `Lotgd\Newday::setSpecialty()` | None | ignored | Offer a specialty with a link to `newday.php?setspecialty=…`. |
| `set-specialty` | `Lotgd\Newday::setSpecialty()` | None | ignored | The specialty was chosen. |
| `pre-newday` | `newday.php` | `['resurrection' => string, 'turnstoday' => string]` | `turnstoday` | Before the day's gains. `resurrection` is `'true'` after a resurrection; `turnstoday` is a text for the log. |
| `newday` | `newday.php` | Same as `pre-newday` | `turnstoday` | Main per-player daily reset. |
| `newday-runonce` | `Lotgd\Newday::runOnce()` (`newday.php` or `cron.php`) | Empty array | ignored | Once per game day for the whole game. Can run without a logged-in player (cron). |
| `favortoheal` | `graveyard.php` | `['favor' => int]` | `favor` | Favor cost to restore the soul. |
| `deathoverlord` | `graveyard.php` | Empty array | ignored | Add actions on every graveyard page. |
| `graveyard-desc` | `pages/graveyard/case_default.php` | None | ignored | Extend the graveyard description. |
| `graveyard` | `pages/graveyard/case_default.php` | None | ignored | Add graveyard navigation. |
| `graveyardfight-start` | `pages/graveyard/case_battle_search.php` | `['enemies' => array, 'options' => ['type' => 'graveyard']]` | The attack stack | Change the tormented soul. |
| `mausoleum` | `pages/graveyard/case_enter.php` | None | ignored | Add mausoleum navigation. |
| `deathoverlord_actions` | `pages/graveyard/case_question.php` | List of `['link', 'linktext', 'linkhardcoded', 'favor', 'text', 'titletext', 'hidden']` | The offers shown | Append an offer. Unless `linkhardcoded`, `link` is prefixed with `runmodule.php?module=`. An offer the player cannot afford is dropped unless `hidden` is true. |
| `ramiusfavors` | `pages/graveyard/case_question.php` | None | ignored | Add links under "Other". |

## Town Services and Shops

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `inn-desc` | `pages/inn/inn_default.php` | Empty array | ignored | Extend the common room text (not shown after an event). |
| `inn` | `pages/inn/inn_default.php` | Empty array | ignored | Add inn navigation. |
| `innchatter` | `pages/inn/inn_default.php` | List of chat topics | The list | One entry is picked by index `0..count-1`: append with `$args[] =`, do not leave gaps. |
| `innrooms` | `pages/inn/inn_room.php` | None | ignored | Other lodging; only if no room was bought today. |
| `bartenderbribe` | `pages/inn/inn_bartender.php` | Empty array | ignored | Add offers after a successful bribe. |
| `ale` | `pages/inn/inn_bartender.php`, `modules/racedwarf.php` | Empty array | ignored | Add drinks. |
| `gardens` | `gardens.php` | Empty array | ignored | Add garden actions. |
| `gypsy` | `gypsy.php` | None | ignored | Add options to the seer's tent. |
| `healmultiply` | `healer.php` | `['alterpct' => float]` | `alterpct` | Price factor: multiply it, do not overwrite. |
| `potion` | `healer.php` | None | ignored | More healing offers; only when the player is hurt. |
| `mercenarycamptext` | `mercenarycamp.php` | Text array with a `schemas` map | Same | Change the camp's texts. |
| `alter-companion` | `mercenarycamp.php`, `companions.php` | Companion row | The row | Change stats or cost. Fired in the list and again when the companion is taken; change both alike. |
| `camplocs` | `companions.php` | Map of location => label | The map | Locations offered in the companion editor. |
| `armortext` | `armor.php` | Text array with a `schemas` map | Same | Change the armor shop's texts. |
| `modify-armor` | `armor.php` | Armor row | The row; `skip` => true hides it, `unavailable` => true removes the link | The same hook runs on purchase, where `skip` and `unavailable` are not checked: enforce a restriction there yourself. |
| `weaponstext` | `weapons.php` | Text array with a `schemas` map | Same | Change the weapon shop's texts. |
| `modify-weapon` | `weapons.php` | Weapon row | As `modify-armor` | Same pitfall. |
| `lodge-desc` | `lodge.php` | None | ignored | Extend the Lodge text (players with access only). |
| `lodge` | `lodge.php` | None | ignored | Add Lodge services. |
| `pointsdesc` | `lodge.php` | `['format' => string, 'count' => int]` | `count` | Print your purchase line with `format` and increment `count`; 0 prints "None". |
| `donator_point_messages` | `lodge.php` | `['messages' => ['default' => string]]` | `messages` are printed | Explain how points are earned. |
| `mountfeatures` | `mounts.php` | `['id' => int, 'features' => array]` | ignored; `features` is a reference | Add `$args['features'][$label] = $value` for the mount editor list. |
| `stablelocs` | `mounts.php` | Map of location => label | The map | Locations offered in the mount editor. |
| `mount-modifycosts` | `stables.php` | Mount row | The row | Change `mountcostgold`/`mountcostgems`. Fired on examining and on buying. |
| `stable-mount` / `boughtmount` | `stables.php` | Empty array / None | ignored | Both fire after a purchase is done; neither can refuse it. |
| `soldmount` | `stables.php` | None | ignored | The mount was sold. |
| `stabletext` | `stables.php` | Text array with a `schemas` map | Same | Change the stable's texts. |
| `stables-nav` | `stables.php` | None | ignored | Add stable navigation. |
| `stables-desc` | `stables.php` | None | ignored | Append to the stable description. |
| `rock` | `rock.php` | None | ignored | Only for visitors of the Veterans' Club (dragon kill or comment editor). |
| `shades` | `shades.php` | Empty array | ignored | Add to the Land of the Shades. |

## Locations and Travel

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `validlocation` | `village.php`, `Lotgd\Forms` (`location` field) | Map with location names as keys | The map | Register your village. In `village.php` a player whose location is missing is sent to the capital. In forms the map also holds `all` while the hook runs. |
| `villagetext` / `villagetext-{location}` | `village.php` | Village text array with a `schemas` map (e.g. `title`, `text`, `talk`, `section`, `sayline`) | Same array | Family by the player's location. Rewrite village prose. |
| `village-desc` / `village-desc-{location}` | `village.php` | The text array | ignored | Print additional description. |
| `village` / `village-{location}` | `village.php` | The text array | The array; `section`, `talk`, `sayline` and `schemas` are used afterwards | Add features and navigation. |
| `villagenav` | `Lotgd\Nav\VillageNav::render()` | Empty array | `handled` => true suppresses "Return to the village" | Add your own return link. |
| `collapse{` / `}collapse` | `village.php`, `modules/cities/run.php`, `pages/clan/clan_default.php`, `Lotgd\Commentary`, `Lotgd\Moderate` | `['name' => string]` / none | ignored | Print the opening and closing markup of a collapsible block; keep them balanced. |
| `blockcommentarea` | `village.php`, `pages/inn/inn_default.php`, `modules/darkhorse.php`, `Lotgd\Commentary`, `Lotgd\Moderate` | `['section' => string]` | `block` => `'yes'` hides the section | Critical. |

## Communication and Social Features

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `header-mail` | `mail.php` | `['done' => 0]` | `done` true | Skips the core's single and bulk delete. Critical. |
| `mailfunctions` | `mail.php` | List of `[url, label]` pairs | The list, shown as buttons | Entries that are not two strings are skipped. |
| `mail-read-actions` | `src/Lotgd/Mail/ReadActions.php` | List of controls | The list | See [below](#mail-read-actions). |
| `mailform` | `pages/mail/case_default.php` | Empty array | ignored | Print inside the inbox form, after the delete button. |
| `mail-write-notify` | `pages/mail/case_write.php` | `['acctid_to' => int]` | ignored | Print a warning about this recipient. |
| `addpetition` | `pages/petition/petition_default.php` | POST data of the petition | Array to store; `cancelpetition` => true drops it | Inspect or alter petitions. Critical. |
| `petitionform` | `pages/petition/petition_default.php` | Empty array | ignored | Add fields or text to the form. |
| `petition-status` | `viewpetition.php` | Map of status id => label | The map | Add workflow states. |
| `petitions-descriptions` | `viewpetition.php` | Empty array | ignored | Explain custom states. |
| `petition-abuse` | `viewpetition.php` | `['acctid' => int, 'abused' => int]` | ignored | `acctid` is the reported player, `abused` the petition's author. Fires when the petition is viewed. |
| `faq-pretoc` / `faq-toc` / `faq-posttoc` | `pages/petition/petition_faq.php` | None | ignored | Extend the FAQ contents. `toc` and `posttoc` fire back to back. |
| `about` | `pages/about/about_default.php` | None | ignored | Add credits or server information. |
| `showsettings` | `pages/about/about_setup.php` | `['settings' => array, 'values' => array]` | Form definition and values to show | Publish settings on the game setup page. |
| `biotarget` | `bio.php` | Target account row | The row | Supply or change the data the bio shows. |
| `biotop` / `biostat` / `bioinfo` / `bioend` | `bio.php` | Target account row with `return_link` | ignored | Output at the top, in the statistics, after the bio text and at the end. |
| `bio-mount` | `bio.php` | Mount row plus `acctid` | The row; `mountname` is shown | Change how the creature appears. |
| `clanranks` | `bio.php`, `clan.php`, `user.php`, `pages/clan/detail.php` | `['ranks' => array, 'clanid' => ?int]`; `user.php` adds `userid` | `ranks` | Rename or add clan ranks. |
| `specialtynames` | `bio.php`, `user.php`, `pages/inn/inn_bartender.php` | Map of specialty id => name (one default entry, or empty at the bartender) | The map | Register your specialty. The bartender turns each entry into a switch link. |
| `racenames` | `user.php` | Empty array | List of race names | Add races to the user editor. |
| `warriorlist` | `list.php`, `Lotgd\PlayerFunctions::massIsPlayerOnline()` | List of player rows | The rows | The two callers pass different columns (the second only `acctid`, `laston`, `loggedin`); check keys before use. |
| `is-player-online` | `Lotgd\PlayerFunctions::isPlayerOnline()` | Row `acctid`, `laston`, `loggedin` | The row | Override whether a player counts as online. Results are cached for the request. |
| `commentary` | `Lotgd\Commentary` | `['section' => string, 'commentline' => string, 'commenttalk' => string]` | `commentline`, `commenttalk` | Rewrite a comment before it is stored. |
| `gmcommentarea` | `Lotgd\Commentary` | `['section' => string, 'allow_gm' => false, 'commentary' => string]` | `allow_gm`, `commentary` | `allow_gm` must be the boolean `true` to permit `/game`. |
| `insertcomment` | `Lotgd\Commentary`, `Lotgd\Moderate` | `['section' => string]` | `mute` true and `mutemsg` string | Mute a player; always set `mutemsg` with `mute`. Comment editors are exempt. Asked when the form is drawn and again for a post. Critical. |
| `viewcommentary` | `Lotgd\Commentary`, `Lotgd\Moderate`, async commentary handler | `['commentline' => string]` | `commentline` | Change one rendered line; runs per line. |
| `censor` | `Lotgd\Censor` | `['input' => string]` | ignored | The word filter changed a text (not when a comment editor is let through or the caller skips the hook). |
| `clan-enter` | `pages/clan/applicant.php` | None | ignored | The clan lobby is shown. |
| `clan-applymember` | `pages/clan/applicant_apply.php` | Clan row with member count | `handled` => true omits the clan | Restrict which clans can be applied to. |
| `process-createclan` | `pages/clan/applicant_new.php` | `['ocn', 'ocs', 'clanname', 'clanshort']` | `blocked` => true with `blockmsg` refuses | Validate a new clan's names. Critical. |
| `clan-setrank` | `pages/clan/clan_membership.php`, `Lotgd\Clan\Application` | `['setrank', 'login', 'name', 'acctid', 'clanid', 'oldrank']`; `setrank` 0 is a removal | `handled` => true | Before a rank change or admission; `handled` stops the core's rank change or removal. Critical. |
| `clan-withdraw` | `pages/clan/clan_withdraw.php` | `['clanid', 'clanrank', 'acctid']` | ignored | A player leaves a clan. |
| `clan-delete` | `pages/clan/clan_withdraw.php`, `Lotgd\PlayerFunctions::charCleanup()` | `['clanid']` | ignored | The last member left; the clan is about to be deleted. Also when the last member's character is deleted. |
| `clan-commentary` | `pages/clan/clan_default.php` | `['section' => string, 'clanid' => int]` | `section` | Change the hall's commentary section. |
| `clanhall` | `pages/clan/clan_default.php` | None | ignored | Add to the clan hall, below the chat. |

### `mail-read-actions`

Fired by `Lotgd\Mail\ReadActions` for the bar under a message. The arguments are
the list of controls (the core's delete, mark-unread and report entries included);
the returned list is rendered. Each entry describes a control; the core renders it, so a contributed button
inherits the row's class and its escaping without the module supplying either,
and a posting entry gets a CSRF field rendered into its form.

```php
case 'mail-read-actions':
    $args[] = [
        'kind'    => 'post',                  // 'link', 'post' or 'disabled'
        'url'     => 'runmodule.php?module=yourmodule&op=archive',
        'label'   => translate_inline('Archive'),
        'confirm' => null,                    // optional, 'post' only
        'fields'  => [],                      // optional, 'post' only
    ];
    return $args;
```

**The rendered token is not a validation.** `runmodule.php` does not check
`form_csrf_token` -- it is not guarded at all, as `AGENTS.md` states -- so a
control posting there is only protected once the module's own write branch
asks. `Forms::isUnverifiedRequest()` is the check to use. Mind its sense: it
returns **true when the request did _not_ carry a valid token**, so the branch
you refuse in is the one where it is true, as below. The field is rendered for
you; making it mean something is yours:

```php
if (Forms::isUnverifiedRequest()) {
    return;   // or however the module refuses a request
}
```

**Append to the list and return it.** The engine assigns each module's return
value over the payload rather than merging it, so returning a fresh array
discards every entry before yours -- here that means the player loses Delete and
Mark Unread. Returning something that is not an array is safe: the engine warns
and keeps the previous payload.

An entry that does not describe a control is skipped when the bar is rendered,
so one malformed contribution costs only itself. There is no equivalent
protection against an emptied list, which is why the rule above is the one to
follow.

To suppress the core's *own* deletion rather than add to it, use `header-mail`
and its `done` flag.

## Administration and Tools

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `superuser-headlines` | `superuser.php` | Empty array | List of lines (string, or `output()` argument array) | Translate the text yourself. |
| `superusertop` | `superuser.php` | `['section' => 'superuser']` | `section` | Choose the grotto's commentary section. |
| `superuser` | `superuser.php` | Empty array | ignored | Add configuration links. Called for inactive modules too. |
| `check_su_access` | `Lotgd\SuAccess::check()` | `['enabled' => true, 'level' => int]` | `enabled` false blocks the page | Asked only if the player already has the flag. Critical. |
| `grottonav` | `Lotgd\Nav\SuperuserNav` | Empty array | `handled` => true suppresses "Return to the Grotto" | Not fired on `superuser.php`. |
| `mundanenav` | `Lotgd\Nav\SuperuserNav` | Empty array | `handled` => true suppresses "Return to the Mundane" | Add your own return link. |
| `moderate` | `moderate.php`, `Lotgd\Commentary::commentaryLocs()` | Map of section => name (empty in `moderate.php`) | The map | Register your commentary sections. |
| `paylog` | `paylog.php` | Empty array | ignored | Extend the payment log. |
| `modifyuserview` | `pages/user/user_edit.php` | `['userinfo' => form definition, 'user' => account row]` | Both are shown | Only add `viewonly` fields; other added fields are not handled on save. |
| `delete_character` | `Lotgd\PlayerFunctions::charCleanup()` | `['acctid' => int, 'deltype' => int]` (`CHAR_DELETE_*`) | `prevent_cleanup` true keeps the character | Fires for expiry, suicide and manual deletion. The core removes the module userprefs itself; clean your own tables. Critical. |
| `donation_adjustments` | `donators.php`, `payment.php` | `['points', 'amount', 'acctid', 'messages' => array]` | `points` are credited; `messages` go to the debug log | In `donators.php` only when a transaction id is given. Critical. |
| `donation` | `donators.php`, `payment.php` | `['id' => int, 'amt' => int\|float, 'manual' => bool]` | ignored | Points were granted. From `payment.php`, `amt` is amount × `dpointspercurrencyunit`, without the `donation_adjustments` change. |
| `donation-error` | `payment.php` | Payment POST data | ignored | A verified notification whose status was not accepted. |
| `donation-processed` | `payment.php` | Payment POST data | ignored | A new payment log row was written. |
| `rawsql-execsql` | `rawsql.php` | `['sql' => string]` | ignored | Before the query runs; for audit logs. The SQL cannot be changed here. Critical: a throw ends the page before execution. |
| `rawsql-modsql` | `rawsql.php` | `['sql' => string]` | `sql` fills the query box | Changes the editor text, after execution. |
| `rawsql-execphp` | `rawsql.php` | `['php' => string]` | ignored | Before `eval()`; like `rawsql-execsql`. Critical. |
| `rawsql-modphp` | `rawsql.php` | `['php' => string]` | `php` fills the code box | Changes the editor text. |
| `modules_slowmodule` | `runmodule.php` | `['modulename', 'date', 'duration']` | ignored | Only if the module's run function returned after at least 1 s and the viewer has debug output on (pages ending in `page_footer()` never get here). |

## Module Utilities

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `everyhit` | `common.php` | Empty array | ignored | Every request, also anonymous ones. Keep it small. Critical. |
| `core-colors` | `common.php` | Colour code map | The map | Add colour codes. |
| `core-nestedtags` | `common.php` | Nested tag map | The map | Add markup tags. |
| `core-nestedtags-eval` | `common.php` | Tag evaluation list | The list | Controls which tags evaluate PHP code; treat with care. |
| `charstats` | `src/Lotgd/PageParts.php` | Empty array | ignored | Add stats with `addcharstat()`. |
| `loggedin` | `src/Lotgd/PageParts.php` | List of online player rows | The rows listed | Each row needs `name`. Not fired when the cached list is used or `onlinecharlist` handled it. |
| `onlinecharlist` | `src/Lotgd/PageParts.php` | `['count' => 0, 'list' => '']` | `handled` true with `count` and `list` | Replace the "who is online" block. The result is cached, so it is not asked on every page. |
| `petitioncount` | `src/Lotgd/PageParts.php` | `['petitioncount' => string]` | `petitioncount` | Change the petition counters shown to petition editors. |
| `template-{fieldname}` | `src/Lotgd/Template.php` | `['content' => string]` | `content` | Family: one per template section as the template is loaded. |
| `collapse-nav{` | `Lotgd\Nav` | `['name' => 'nh-…', 'title' => string]` | `content` (header markup), `style` (`classic` or default) | Opening of a collapsible navigation section. |
| `}collapse-nav` | `Lotgd\Nav` | Empty array | `content` (footer markup) | Closing of it. |

## Installer and Configuration

No hooks run inside the installer itself (see [How a hook is called](#how-a-hook-is-called)). These hooks
belong to module configuration and preferences. `showsettings` and `addpetition` are described under
[Communication and Social Features](#communication-and-social-features).

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `changesetting` | `configuration.php` | `['module' => string ('core' for core settings), 'setting' => string, 'old', 'new']` | ignored | A setting was saved. Called for inactive modules too. |
| `mod-dyn-settings` | `configuration.php` | Settings form definition of the module being configured (setting => definition) | The definition shown | Every active module that registered it gets it, not only the one shown: check the request's `module` before changing anything. |
| `validatesettings` | `configuration.php` | Posted settings (CSRF token removed) | The values to save; `validation_error` refuses all | Only the module being configured is called, even if inactive. Critical. |
| `validateprefs` | `pages/user/user_savemodule.php` | Posted preferences | As above | Only the edited module is called, even if inactive. Critical. |
| `checkuserpref` | `prefs.php` | `['name' => string, 'pref' => definition, 'default' => value]` | `allow` false hides it; `pref` and `default` are used | For preferences declared as `check_`; only the owning module (if active) is called. |
| `notifyuserprefchange` | `prefs.php` | `['module' => string, 'name' => string, 'old' => string, 'new' => string]` | ignored | Before a changed module preference is stored. Every registered module gets it; `module` names the owner of the preference. |

## Hooks Fired by Bundled Modules

These are fired by modules in `modules/`, not by the core, and only while the module is installed.

| Hook name | Fired in | Arguments | Return value | Use and pitfalls |
| --- | --- | --- | --- | --- |
| `count-travels` | `modules/cities.php`, `modules/cities/run.php` | `['available' => 0, 'used' => 0]` (empty in the `cities-usetravel` branch) | `available`, `used` | Add to (`+=`) free travels; `used` counts travels made today. |
| `cities-usetravel` | `modules/cities.php`, `modules/cities/run.php` | `foresttext`, `traveltext`, optional `nonetext` | `success`, `type` (`travel`, `forest`, `none`) | Uses up a travel or else a forest fight. Handled by the cities module itself. |
| `pre-travel` | `modules/cities/run.php` | None | ignored | Before the travel links. |
| `travel` | `modules/cities/run.php` | None | ignored | Add destinations; only if the player can travel. |
| `travel-cost` | `modules/cities/run.php` | `['from' => string, 'to' => string, 'cost' => 0]` | `cost` | Travels needed. The final cost is at least 1 and at least the `cost` request parameter. |
| `darkhorse-learning` | `modules/darkhorse.php` | Empty array | ignored | Add topics at the Dark Horse bartender. |
| `darkhorsegame` | `modules/darkhorse.php` | `['return' => string]` (return URL) | ignored | Add games at the old man. |
| `adjuststats` | `modules/darkhorse.php` | Account row of the player asked about | The row shown | Hide or change the displayed stats. |
| `namechange` | `modules/titlechange.php`, `modules/namecolor.php` | Empty array | ignored | The player changed their title or name colour. |
| `charrestore_nosavemodules` | `modules/charrestore/lib/snapshot.php` | Empty array | Map with module names as keys | Those modules' preferences are left out of the deletion snapshot. |

The bundled modules also fire the core hooks `ale` (`racedwarf`), `blockcommentarea` (`darkhorse`), `soberup`,
`collapse{` and `}collapse` (`cities`).
