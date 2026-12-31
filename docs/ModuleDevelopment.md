# Module Development

A module is a PHP file in the game's `modules/` directory that adds content or
changes behaviour without editing core files. This guide covers what the core
calls, reads and stores for a module.

Related documents: [Hooks.md](Hooks.md) (hook list and lifecycle),
[Nav.md](Nav.md) (navigation), [MySQL.md](MySQL.md) (database classes),
[TranslationsGuide.md](TranslationsGuide.md), [ReactiveCore.md](ReactiveCore.md)
(pages that change in place), [Settings.md](Settings.md) (game settings).

## Table of Contents

- [File and function names](#file-and-function-names)
- [Module information](#module-information)
- [Setting and preference definitions](#setting-and-preference-definitions)
- [Install, activate, upgrade, uninstall](#install-activate-upgrade-uninstall)
- [Hooks](#hooks)
- [Events](#events)
- [Module pages](#module-pages)
- [Settings and preferences](#settings-and-preferences)
- [Navigation](#navigation)
- [Output and translation](#output-and-translation)
- [Database](#database)
- [Forms and CSRF](#forms-and-csrf)
- [Data cache](#data-cache)
- [Async handlers](#async-handlers)
- [Logging a player out](#logging-a-player-out)
- [Logging](#logging)
- [Errors](#errors)
- [Testing and debugging](#testing-and-debugging)
- [Publishing](#publishing)
- [Example module](#example-module)

## File and function names

The file is `modules/<name>.php`. `<name>` may contain only `A-Z`, `a-z`, `0-9`
and `_`; it is the module's short name in the database, in URLs and as the
prefix of every function the core calls.

| Function | Required | Called |
| --- | --- | --- |
| `<name>_getmoduleinfo(): array` | yes | Whenever the core needs the module's information. It can run several times in one request, so keep it cheap and free of side effects. |
| `<name>_install()` | yes | On install, reinstall and automatic upgrade. Return `true`. |
| `<name>_uninstall()` | yes | On uninstall. Return `true`. |
| `<name>_dohook(string $hookname, array $args)` | with hooks | For every hook the module registered without a callback of its own. Return `$args`. |
| `<name>_run()` | for a module page | By `runmodule.php?module=<name>`. |
| `<name>_runevent(string $type, string $link)` | for events | When one of the module's events happens. |

A file is loaded as a module only if `_install` and `_uninstall` exist. The
module manager lists a file as installable only if its source contains
`<name>_getmoduleinfo`, `<name>_install` and `<name>_uninstall`. Only `*.php`
files directly in `modules/` are modules; put further files in a subdirectory
(`modules/<name>/`) and `require_once` them.

Give every other function and every global name the module name as prefix. All
loaded modules share one PHP process, and declaring a function twice is a fatal
error.

Most core helpers exist twice: as a class (`Lotgd\...`) and as a procedural
function (`module_addhook()`, `get_module_pref()`, `output()`, ...). Both work.

## Module information

`<name>_getmoduleinfo()` returns an array. These are the keys the core reads:

| Key | Type | Default | Meaning |
| --- | --- | --- | --- |
| `name` | string | "Not specified (<name>)" | Display name. |
| `version` | string | `0.0` | Compared with `version_compare()` for `requires`. |
| `author` | string | "Not specified (<name>)" | Shown in the module manager. |
| `category` | string | "Not specified (<name>)" | Groups installed modules in the module manager. `Heading\|Subheading` puts the category under its own navigation heading. |
| `description` | string | empty | Tooltip in the module manager. |
| `download` | string | empty | Stored with the module row; bundled modules use `core_module`. |
| `requires` | array | `[]` | Modules that must be installed, see below. |
| `settings` | array | none | Game-wide settings, edited by administrators. |
| `prefs` | array | none | Per-player preferences. |
| `prefs-<type>` | array | none | Per-object preferences, for example `prefs-mounts`, `prefs-creatures`, `prefs-companions`. |
| `allowanonymous` | bool | `false` | The module page may be opened without a login. |
| `override_forced_nav` | bool | `false` | The module page skips the allowed-navigation check. |
| `partial` | array | none | Operations of the module page that may change in place. |

Which keys exist (not their values) is stored at install and upgrade; the module
manager, the settings page and the editors use that list to decide which modules
to show.

`requires` maps a module name to `"<minimum version>|<text shown in the manager>"`:

```php
'requires' => ['cities' => '1.0|By Eric Stevens'],
```

The other module must be installed with at least that version; it does not have
to be active. While a requirement is not met, the module cannot be installed and
its hooks and events do nothing.

## Setting and preference definitions

`settings`, `prefs` and `prefs-<type>` use the same format:

```php
'settings' => [
    'Shop settings,title',
    'Prices are in gold,note',
    'cost'  => 'Price of one item,int|100',
    'color' => 'Colour,enum,0,Red,1,Green|1',
    'greet' => 'Greeting,string,80|Welcome!',
    'free'  => ['First %s purchases are free,range,0,10,1|1', $count],
],
```

A definition is `Label,type,parameters...|default`.

- The text after the first `|` is the default; a default cannot contain `|`.
- Labels and parameters are split at every comma, so they cannot contain one.
- Without a type the field is a one-line text input.
- `title` and `note` entries have no key (or a numeric one). A `title` starts a
  new section or tab.
- The array form passes arguments for `%s` placeholders in the label: the first
  element is the definition, the rest are the arguments.

### Field types

The types are rendered by `Lotgd\Forms`.

| Type | Parameters | Field |
| --- | --- | --- |
| `title`, `note` | | Section heading, explanatory line. |
| `string` | maximum length (default 50) | Text input. This is the general text type. |
| `int`, `float` | | Short text input. The value is not validated. |
| `bool` | | Yes/No list, `1` or `0`. |
| `checkbox` | | Checkbox. See the warning below. |
| `password` | `autocomplete` value (optional) | Password input, filled with the stored value. |
| `textarea` | columns (default 70) | Multi-line text. `` `n `` is shown as a line break. |
| `textarearesizeable`, `rawtextarearesizeable` | columns | Text area with size buttons; the raw variant keeps `` `n `` as typed. |
| `range`, `floatrange` | minimum, maximum, step (default 1) | List of numbers. |
| `enum`, `enumpretrans` | value, label, value, label, ... | Drop-down list. |
| `radio`, `radiopretrans` | value, label, ... | Radio buttons. A value `0` ends the list, so do not use it. |
| `checklist`, `checkpretrans` | value, label, ... | Checkboxes; the value must be an array. |
| `bitfield`, `bitfieldpretrans` | editable bits (mask), bit, label, ... | One checkbox per bit of an integer. |
| `datelength` | | List of durations from "1 hour" to "1 year". |
| `dayrange` | end, step (both `strtotime()` expressions) | List of dates from today. |
| `theme` | | List of installed skins. |
| `location` | | List of village locations (hook `validlocation`). |
| `hidden` | | Hidden input, value also shown. |
| `viewonly` | | Value is shown, nothing is submitted. |
| `viewhiddenonly` | | Value is shown and submitted unchanged. |

The `pretrans` variants show the option labels without translating them.
Modules can add types through the hook `showformextensions`: return
`['mytype' => callable]`; the callable receives the field name, the value and
the split definition and prints the input.

The pages that save settings and preferences process only the fields the
browser sends, and handle single values only:

- an unchecked `checkbox` sends nothing, so it cannot be switched off there.
  Use `bool`;
- `checklist` and `bitfield` send arrays, which the settings page and the user
  editor skip and the player's preferences page cannot save reliably. Use them
  in your own forms only.

### Which preferences players see

In `prefs`, only the administrator sees and edits an ordinary key (user editor).
The player's preferences page shows, for active modules:

- keys starting with `user_`;
- keys starting with `check_`, after the hook `checkuserpref` of the same
  module (`name`, `pref`, `default`; set `allow` to `false` to hide the field, or
  change `pref` / `default`). Give such a definition a default;
- the `title` and `note` entries of sections that contain such a key.

When a player saves, the hook `notifyuserprefchange` fires with `name`, `old`
and `new`. It does not say which module the preference belongs to, so choose
distinct names if you listen for it.

When an administrator saves module settings, the module's own hook
`validatesettings` receives the posted values (set `validation_error` to refuse
them), and `changesetting` fires for each changed value. The user editor calls
`validateprefs` the same way. The two validation hooks reach only the module
being edited; `changesetting` reaches every module that registered it, with the
module's name in `module`.

### Object preferences

`prefs-<type>` adds fields to the editor of an object. The core editors for
mounts, creatures and companions show them and delete them with the object. For
your own object type, call `module_objpref_edit($type, $module, $id)` inside
your form and `module_delete_objprefs($type, $id)` when the object is removed.

## Install, activate, upgrade, uninstall

Administrators manage modules in `modules.php`.

**Install** checks `requires`, stores the module row (inactive), calls
`_install()` and then stores the default of every setting that declares one. `_install()` must
return a true value. Installing does not activate.

**Activate / deactivate** switches the module row. An inactive module's hooks,
events and page do not run; its data stays. For up to 15 minutes its event can
still be drawn (the list of events is cached); then nothing happens.

**Automatic upgrade.** When an active module is first used after its file
changed, the core re-reads the module information, removes all hooks and event
hooks of the module and calls `_install()` again. Points to note:

- The trigger is a change of the content of `modules/<name>.php` (modification
  time and hash), not of `version`. A change only in files the module includes
  does not trigger it; change the main file too, for example the version.
- `_install()` must therefore be safe to run again, and must register every
  hook the module still wants. See
  [Hooks.md](Hooks.md#registration-and-lifecycle).
- Defaults of new settings are not written. `get_module_setting()` returns the
  declared default until a value is saved.
- `php bin/modules-refresh` upgrades all active modules at once.

**Reinstall** (module manager) forces the same upgrade. Settings and preferences
are kept.

**Uninstall** calls `_uninstall()`; if it returns a false value, nothing else
happens. Otherwise the core deletes the module row, hooks, event hooks,
settings, user preferences and object preferences. Drop your own tables in
`_uninstall()`. **Remove** in the manager does the same and also works when the
module file is gone.

In `_install()`, registration functions apply to the module the core loaded
last. Do not load another module before you have registered your hooks.

## Hooks

Register hooks in `_install()`:

```php
module_addhook('village');                                // <name>_dohook, priority 50
module_addhook_priority('newday', 40);
module_addhook('forest', '<name>_forest_hook');           // own callback
module_addhook('village', false, 'return $session["user"]["dragonkills"] > 0;');
```

- Callbacks of one hook run by priority, lowest first, then by module name.
- The third argument of `module_addhook()` (fourth of
  `module_addhook_priority()`) is a PHP statement evaluated before each call. It
  must `return` a boolean.
- The callback is `function (string $hookname, array $args)` and must return the
  array. A missing return is reported as a warning and `$args` stays unchanged.
- During the call the translation namespace is `module-<name>` and the functions
  without a module argument (`get_module_setting('x')`) refer to the module.

To offer your own hook to other modules:

```php
$args = modulehook('mymodule-price', ['price' => $price]);
```

The hook names the core fires, their arguments, and what happens when a
callback throws are in [Hooks.md](Hooks.md).

## Events

An event is a random encounter in a location. Register it in `_install()`:

```php
module_addeventhook('forest', 'return 100;');
```

The second argument is PHP code that returns the chance (0-100). It is evaluated
each time the events are collected, possibly while the module is not loaded:
`require_once` your file in the string if it calls your functions, and pass the
module name to `get_module_setting()` and friends. A module has one event per
type; registering again replaces it.

| Type | Triggered from | Game setting for the base chance |
| --- | --- | --- |
| `forest` | forest search | `forestchance` |
| `village` | village | `villagechance` |
| `gardens` | gardens | `gardenchance` |
| `inn` | inn | `innchance` |
| `graveyard` | graveyard search | `gravechance` |
| `travel` | the `cities` module | that module's `travelspecialchance` |

A location first rolls its base chance. If it succeeds, one event is drawn: each
event gets its share of the total of all chances, but never more than its own
raw chance. A single event with chance 30 therefore happens in 30% of the
successful rolls. The list of events is cached for 15 minutes, so a newly activated
module can take that long to appear.

The core then calls `<name>_runevent($type, $link)` (and afterwards the hook
`runevent_<name>`). `$link` is the base URL of the location, ending in `?` or
`&`.

- To keep the player in the event, set
  `$session['user']['specialinc'] = 'module:<name>';` and add navigation links
  built on `$link` (`Nav::add('Open it', $link . 'op=open')`). The next request
  calls `_runevent()` again; read `op` with `Http::get('op')`.
- When the event is over, set `specialinc` to `''`.
- If `_runevent()` adds no navigation, the location page continues as usual.

Use `module:<name>` only with links back to the location. Links to
`runmodule.php` lead to your `_run()` instead.

Developers (`SU_DEVELOPER`) get a table of all events below the location page,
with a link that forces each one, including events of inactive modules.

## Module pages

`runmodule.php?module=<name>` calls `<name>_run()`. The function renders a whole
page:

```php
Header::pageHeader('Title');
// output and navigation
Footer::pageFooter();
```

The translation namespace is `module-<name>`. Always add a way back, for
example `\Lotgd\Nav\VillageNav::render()`.

Access:

- A logged-in player may only request URLs that the previous page offered as
  navigation; anything else ends on `badnav.php`. `override_forced_nav => true`
  switches the check off for this module's page.
- `allowanonymous => true` lets visitors without a login run the page.
- `runmodule.php` leaves permissions to the module, also for administration
  links (`admin=1`, which load inactive modules too, for accounts with Grotto access). Every administrative operation must call
  `\Lotgd\SuAccess::check(SU_...)` itself, and a page with `allowanonymous` or
  `override_forced_nav` must check in `_run()` who may do what.

Popups use `Header::popupHeader()` and `Footer::popupFooter()`, linked with
`Nav::add('FAQ', 'runmodule.php?module=<name>&op=faq', false, true, '600x400')`.

Operations that may be answered in place (partial rendering) are declared per
method and `op` value, `''` meaning no `op`:

```php
'partial' => ['GET' => ['', 'list'], 'POST' => ['buy']],
```

The core reads the declaration from the stored module row, so a change to it
takes effect with the next upgrade. `admin=1` requests always load in full; pages
with `override_forced_nav` are not changed in place either.
See [ReactiveCore.md](ReactiveCore.md) before declaring a page.

## Settings and preferences

`$module` defaults to the module the core is currently running; `$user` (an
account id) defaults to the current player. Stored values come back as strings.

| Function | Effect |
| --- | --- |
| `get_module_setting($name, $module)` | Stored value, else the declared default, else `null`. |
| `get_all_module_settings($module)` | Stored settings only. |
| `set_module_setting($name, $value, $module)` | Stores the value. |
| `increment_module_setting($name, $value, $module)` | Adds to the stored value. Without a stored value it starts from 0, not from the default. |
| `clear_module_settings($module)` | Drops the cached copy only. Deletes nothing in the database. |
| `get_module_pref($name, $module, $user)` | Stored value. Else, for an active module, the declared default, which is then stored. Else `null`. |
| `get_all_module_prefs($module, $user)` | Stored preferences only. |
| `set_module_pref($name, $value, $module, $user)` | Stores the value (see below). |
| `increment_module_pref($name, $value, $module, $user)` | Adds to the stored value. Without one it starts from 0. |
| `clear_module_pref($name, $module, $user)` | Deletes the value. |
| `get_module_objpref($type, $objid, $name, $module)` | Stored value, else the default from `prefs-<type>` (then stored), else `null`. |
| `set_module_objpref($type, $objid, $name, $value, $module)` | Stores the value. |
| `increment_module_objpref($type, $objid, $name, $value, $module)` | Adds to the value. Do not pass 0. |
| `module_delete_objprefs($type, $objid)` | Deletes all modules' preferences of one object. |

The same operations are static methods of `Lotgd\Modules\HookHandler`
(`HookHandler::getModulePref()`, ...).

`set_module_pref()`, `increment_module_pref()` and `clear_module_pref()` write
to the database only when the session player is logged in or a user id is passed
explicitly. Otherwise the change lasts for this request only. On pages for
visitors, and in code that runs without a player, pass the id.

After the first `increment_module_pref()` of a value that did not exist, a
`get_module_pref()` in the same request returns twice the increment; the
database holds the correct value.

Player values such as gold are fields of `$session['user']`. Change them there;
the account is saved at the end of the page.

`module_sem_acquire()` and `module_sem_release()` lock the `module_settings`
table around a read-modify-write of a setting. While the lock is held, the
request cannot use any other table, and it must not be taken inside a database
transaction.

### Other helper functions

| Function | Use |
| --- | --- |
| `is_module_active($name)`, `is_module_installed($name, $version)` | Check for an optional partner module before using it. |
| `get_module_info($name)` | The module's information array. |
| `module_events($type, $chance, $link)` | Offer events of your own type on your page: rolls the base chance, runs one event and returns 1, or returns 0. `module_do_event($type, $module, false, $link)` continues or forces one module's event. |
| `module_collect_events($type)` | The modules with an event of that type and their chances, without running one. |
| `module_display_events($type, $script)` | The developers' table of events for your page. |
| `module_editor_navs($like, $prefix)` | Links to every module with fields for an object type (`prefs-<type>`), for your own editor. |
| `blockmodule($name)`, `unblockmodule($name)` | Keep a module's hooks and events out of the current request. |
| `mass_module_prepare([$hook, ...])` | Loads the registrations of several hooks with one query, before a page fires many. |
| `module_compare_versions($a, $b)` | Compares two version strings. |

`load_module_settings()`, `load_module_prefs()`, `module_delete_userprefs()`,
`module_status()`, `module_check_requirements()`, `module_condition()`,
`module_wipehooks()`, `module_drophook()`, `module_dropeventhook()`,
`injectmodule()`, `get_module_install_status()` and the `install_`, `uninstall_`,
`activate_` and `deactivate_module()` functions belong to the core and the module
manager; a module does not need them.
`get_racename($race)` returns the translated name of a race, without an argument
that of the current player.

## Navigation

```php
use Lotgd\Nav;

Nav::addHeader('Actions');
Nav::add('Buy', 'runmodule.php?module=<name>&op=buy');
Nav::add(['Pay %s gold', $cost], 'runmodule.php?module=<name>&op=pay');
```

Link text is translated in the module's namespace; `Nav::addNotl()` skips that.
A link you print yourself (`rawOutput`, a form action) must also be registered
with `Nav::add('', $url)`, or following it ends on `badnav.php`. See
[Nav.md](Nav.md).

## Output and translation

```php
$output = \Lotgd\Output::getInstance();
$output->output('You pay `^%s gold`0.`n', $cost);  // translated
$output->outputNotl('%s', $playerText);            // not translated
$output->rawOutput('<div class="shop">');          // HTML, unchanged
```

`output()` translates the format string first and fills in the arguments
afterwards, so pass values as arguments instead of concatenating them.
`output()` and `outputNotl()` escape HTML and turn backtick codes into markup:
colours such as `` `^ `` and `` `0 ``, `` `n `` (line break), `` `b `` (bold),
`` `c `` (centre), `` `i `` (italic). A trailing argument `true` turns escaping
off; never combine it with player input.

`Translator::translateInline($text)` from `Lotgd\Translator` returns a
translated string, for button labels and the like. The namespace is
`module-<name>` in hooks, events and module pages; elsewhere set it with
`Translator::getInstance()->setSchema('module-<name>')` and revert with
`setSchema()`. See [TranslationsGuide.md](TranslationsGuide.md).

News entries use `addnews($format, ...$values)`; they are translated when shown.

## Database

Use the Doctrine connection and bind every value. Table names go through
`Database::prefix()`.

```php
use Doctrine\DBAL\ParameterType;
use Lotgd\MySQL\Database;

$rows = Database::getDoctrineConnection()->fetchAllAssociative(
    'SELECT itemid, name FROM ' . Database::prefix('mymodule_items') . ' WHERE owner = :owner',
    ['owner' => (int) $session['user']['acctid']],
    ['owner' => ParameterType::INTEGER]
);
```

Create and update own tables in `_install()` with
`Lotgd\MySQL\TableDescriptor::synctable()`; it can run again on every upgrade.
Prefix the table name with your module name.

```php
\Lotgd\MySQL\TableDescriptor::synctable(Database::prefix('mymodule_items'), [
    'itemid' => ['name' => 'itemid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
    'owner' => ['name' => 'owner', 'type' => 'int(11) unsigned', 'default' => '0'],
    'name' => ['name' => 'name', 'type' => 'varchar(100)'],
    'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'itemid'],
    'key-owner' => ['name' => 'owner', 'type' => 'key', 'columns' => 'owner'],
], true);
```

The third argument `true` keeps columns that are not in the descriptor; without
it they are dropped. Query caching and the other database classes are in
[MySQL.md](MySQL.md).

## Forms and CSRF

A module must check the CSRF token of every request that changes something.

A single button: `Forms::postButton()` returns a small form with a token.

```php
use Lotgd\Forms;

$url = 'runmodule.php?module=<name>&op=buy';
$output->rawOutput(Forms::postButton($url, Translator::translateInline('Buy')));
Nav::add('', $url);
```

For your own form, add `Forms::csrfField()` inside it. `Forms::showForm()` and
`Forms::showFormTabbed()` add the token and a Save button themselves (not when
`$nosave` is `true`); you write the `<form>` tag around them.

Check before writing:

```php
if ($op === 'buy' && Forms::validateCsrf()) {
    // change state
}
```

`validateCsrf()` is `false` for a GET request. The token scope is the script
name, so all module pages share `form:runmodule.php`. For a scope of your own,
pass it to `postButton()` (5th argument) or `Csrf::hiddenField($scope)` and
check with `\Lotgd\Security\Csrf::validatePostRequest($scope)`. Remove the token
fields from a posted array with `Csrf::stripFrom($post)` before storing it.

## Data cache

```php
$cache = \Lotgd\DataCache::getInstance();
$top = $cache->datacache('mymodule-top', 600);   // false when missing or older
if ($top === false) {
    $top = mymodule_load_top();
    $cache->updatedatacache('mymodule-top', $top);
}
$cache->invalidatedatacache('mymodule-top');     // one entry
$cache->massinvalidate('mymodule-');             // all entries with this prefix
```

Caching is off when the game setting `usedatacache` is off; every read then
returns `false`. Values are stored as JSON, so objects come back as arrays.
Start key names with your module name.

## Async handlers

A module can answer calls to `async/process.php`. Register a class through the
hook `async-handlers`:

```php
case 'async-handlers':
    require_once __DIR__ . '/<name>/Handler.php';
    $args['MyShop'] = \MyShop\Handler::class;
    break;
```

Callable methods are public, non-static methods the class declares itself. A method
returns a `Lotgd\Async\Response` (`assign()`, `append()`, `title()`, `call()`,
`data()`). The browser calls it with
`window.lotgd.async.call('MyShop', 'method', [arguments])`.

The entry point requires a login for module handlers and applies its rate limit
and CSRF mode. It does not check permissions: a method must check
`$session['user']['superuser']` itself (do not use `SuAccess::check()`, which
renders a page and punishes the character). Treat every argument as untrusted.
In the default CSRF mode (`log`) a wrong token is only logged. See
[ReactiveCore.md](ReactiveCore.md).

## Logging a player out

A module that ends a session itself must use
`\Lotgd\Accounts::logOut((int) $session['user']['acctid'])`. It clears
`loggedin`, the presence entry and the online-list caches and fires
`player-logout`. Call it while the session player is still logged in. It does
not end the PHP session; `pages/inn/inn_room.php` shows the whole sequence
(set `$session['user']['loggedin'] = 0`, save, empty `$session`, redirect).

## Logging

| Call | Writes to |
| --- | --- |
| `debuglog($message, $target, $user, $field, $value, $consolidate)` or `Lotgd\DebugLog::add()` | The player debug log. With `$field` and `$value`, entries of the same day are summed unless `$consolidate` is `false`. |
| `Lotgd\GameLog::log($message, $category, $filed, $acctId, $severity)` | The game log (`gamelog.php`). The procedural `gamelog()` needs `require_once 'lib/gamelog.php'`. |
| `Lotgd\SecurityLog::event($message, $context, $acctId, $severity, $persist)` | PHP error log and, unless `$persist` is `false`, the game log category `security`. |

Never log passwords, tokens or other secrets.

## Errors

A throwable in a hook, an event or an event chance does not end the page: the
core removes the module's output and in-request changes and reports the error.
Database writes already made stay. Critical hooks, open transactions and module
pages (`_run()`) are exceptions, as described in
[Hooks.md](Hooks.md#when-a-module-throws).

## Testing and debugging

- `php -l modules/<name>.php` before you copy a file to a server: a parse error
  cannot be caught.
- Install on a test server, activate, and watch the PHP error log.
- `$output->debug($value)` prints for users with the `SU_DEBUG_OUTPUT` flag;
  those users also see HTML comments for each hook call and a note for hooks
  slower than one second.
- The setting `show_error_details` shows the message and call stack of a module
  failure to everyone; leave it off on a live server.
- To test events, use the developer links under the location page.
- The core's tests are run with `composer test`; `tests/Modules/` shows how
  module behaviour is tested with the stubs in `tests/Stubs/`.

## Publishing

A module is its `modules/<name>.php` and, if used, the directory with its other
files. To install it, copy both into `modules/` and install it in
`modules.php`. Set `name`, `version`, `author`, `category` and `requires`, raise
`version` with each release, and state the licence and any manual steps in the
file header. Shared modules are collected at
<https://github.com/NB-Core/modules>.

## Example module

`modules/wishingwell.php`: a well in the village. It uses settings, a player
preference, a daily counter, two hooks, a village link and a protected page.

```php
<?php

declare(strict_types=1);

use Lotgd\Forms;
use Lotgd\Http;
use Lotgd\Nav;
use Lotgd\Nav\VillageNav;
use Lotgd\Output;
use Lotgd\Page\Footer;
use Lotgd\Page\Header;
use Lotgd\Random;
use Lotgd\Translator;

function wishingwell_getmoduleinfo(): array
{
    return [
        'name' => 'Wishing Well',
        'version' => '1.0',
        'author' => 'Your Name',
        'category' => 'Village',
        'download' => '',
        'settings' => [
            'Wishing Well settings,title',
            'cost' => 'Gold per wish,int|10',
            'chance' => 'Chance to find a gem (percent),range,0,100,5|10',
        ],
        'prefs' => [
            'Wishing Well,title',
            'wished' => 'Has wished today,bool|0',
            'user_hide' => 'Hide the wishing well in the village?,bool|0',
        ],
    ];
}

function wishingwell_install(): bool
{
    module_addhook('village');
    module_addhook('newday');

    return true;
}

function wishingwell_uninstall(): bool
{
    return true;
}

function wishingwell_dohook(string $hookname, array $args): array
{
    if ($hookname === 'newday') {
        set_module_pref('wished', 0);
    } elseif ($hookname === 'village' && !get_module_pref('user_hide')) {
        Nav::addHeader('Wishing Well');
        Nav::add('Visit the well', 'runmodule.php?module=wishingwell');
    }

    return $args;
}

function wishingwell_run(): void
{
    global $session;

    $output = Output::getInstance();
    $op = Http::get('op');
    $cost = (int) get_module_setting('cost');
    $wished = (bool) get_module_pref('wished');

    Header::pageHeader('The Wishing Well');

    if ($op === 'wish' && Forms::validateCsrf()) {
        if ($wished) {
            $output->output('The well has heard enough from you today.');
        } elseif ($session['user']['gold'] < $cost) {
            $output->output('You do not have enough gold.');
        } else {
            $session['user']['gold'] -= $cost;
            set_module_pref('wished', 1);
            $wished = true;
            debuglog("paid $cost gold at the wishing well");

            if (Random::eRand(1, 100) <= (int) get_module_setting('chance')) {
                $session['user']['gems']++;
                debuglog('found a gem at the wishing well');
                $output->output('`^Something glitters. You find a gem!`0');
            } else {
                $output->output('Your coin splashes. Nothing happens.');
            }
        }
    } elseif (!$wished) {
        $output->output('A wish costs `^%s`0 gold.`n`n', $cost);

        $url = 'runmodule.php?module=wishingwell&op=wish';
        $output->rawOutput(Forms::postButton($url, Translator::translateInline('Toss a coin')));
        Nav::add('', $url);
    } else {
        $output->output('Come back tomorrow.');
    }

    Nav::addHeader('Navigation');
    VillageNav::render();

    Footer::pageFooter();
}
```
