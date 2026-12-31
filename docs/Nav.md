# Navigation Helpers

This page documents `\Lotgd\Nav` and the classes in `\Lotgd\Nav\`. `\Lotgd\Nav` collects the links of the current page in static state, renders them with `buildNavs()` (the page footer does this) and records every rendered link in `$session['allowednavs']` (see [Forced Navigation](#forced-navigation)).

The legacy functions in `lib/nav.php` map to these methods: `addnav()` → `add()`, `addnav_notl()` → `addNotl()`, `addnavheader()` → `addHeader()`, `addnavsubheader()` → `addSubHeader()`, `addnavcoloredsubheader()` → `addColoredSubHeader()`, `blocknav()`, `unblocknav()`, `appendcount()`, `appendlink()`, `set_block_new_navs()`, `is_blocked()`, `count_viable_navs()`, `checknavs()`, `buildnavs()`, `navcount()`, `clearnav()`, `navsort()` and `clearoutput()`. `villagenav()` and `superusernav()` call the classes below.

## NavigationItem

```php
new \Lotgd\Nav\NavigationItem(string|array $text, string $link, bool $priv = false, bool $popup = false, string $popupSize = '500x300', bool $translate = true)
```

Represents a single navigation link. The constructor arguments are public properties. `render()` passes them to `Nav::privateAddNav()` and returns the HTML, or `''` when the link is blocked. The `translate` property is not used by `render()`.

## NavigationSection

```php
new \Lotgd\Nav\NavigationSection(string|array $headline, bool $collapse = true, bool $colored = false)
```

Holds a headline, its `NavigationItem`s and its subsections. Public properties: `headline`, `collapse`, `colored`. Methods: `addItem(NavigationItem $item)`, `addSubSection(NavigationSubSection $sub)`, `getItems()`, `getSubSections()`, `setItems(array $items)`, `setSubSections(array $subs)`.

## NavigationSubSection

```php
new \Lotgd\Nav\NavigationSubSection(string|array $headline, bool $translate = true)
```

Represents a sub headline within a section. Public properties: `headline`, `translate`, `colored`. Methods: `addItem(NavigationItem $item)`, `getItems()`, `setItems(array $items)`.

## VillageNav

```php
\Lotgd\Nav\VillageNav::render($extra = false): void
```

Adds the link back to the village, `"Return to <location>"` (`village.php` plus `$extra`, for example `"?c=1"`), with access key `V`. A dead player gets "Return to the Shades" (`S`, `shades.php`) instead. A module can set `handled` in the `villagenav` hook to replace the link. No headline is added.

## SuperuserNav

```php
\Lotgd\Nav\SuperuserNav::render(): void
```

Adds the headline "Navigation", "Return to the Grotto" (`G`, `superuser.php`) if the user has a superuser flag outside `SU_DOESNT_GIVE_GROTTO` and the page is not `superuser.php`, and "Return to the Mundane" (`M`, `village.php`). The hooks `grottonav` and `mundanenav` can set `handled` to replace these links.

## addColoredHeader

```php
addColoredHeader(string $text, bool $collapse = true): void
```

Adds a navigation headline with LOTGD colour codes. The section is marked coloured and `` `0`` is appended when it is rendered, so the colour does not spill over. Because of the appended code, the translated source string ends in `` `0``.

```php
\Lotgd\Nav::addColoredHeader('`!Important Section');
```

## addHeader

```php
addHeader(string|array $text, bool $collapse = true, bool $translate = true): void
```

Starts a navigation section and ends any subsection. Calling it again with the same text reuses the section (and updates `$collapse` and the headline). An array is a `sprintf` format with its arguments. The text is translated in the translator namespace that was active at the call. `$collapse = false` keeps the section always expanded. `$translate = false` shows the text as it is; it then applies to every headline with that text on the page.

A section is only shown if it contains at least one link or help line that is not blocked. Links added before the first headline form a section without headline.

## addSubHeader

```php
addSubHeader(string|array $text, bool $translate = true): void
```

Begins a subsection under the current headline. Links added afterwards belong to it until another subheader or header is set. An empty string ends the subsection. A subsection is only shown if one of its links is not blocked. `$translate = false` shows the text as it is.

## addColoredSubHeader

```php
addColoredSubHeader(string $text, bool $translate = true): void
```

Like `addSubHeader()`, with `` `0`` appended to the headline.

```php
\Lotgd\Nav::addHeader('Main');
\Lotgd\Nav::addColoredSubHeader('`!Special');
\Lotgd\Nav::add('Link', 'foo.php');
```

## add

```php
add(string|array $text, string|false $link = false, bool $priv = false, bool $pop = false, string $popsize = '500x300'): void
```

Adds a translated navigation link to the current section or subsection.

| Call | Effect |
| --- | --- |
| `add($text)` | Same as `addHeader($text)`; nothing if `$text` is empty. |
| `add($text, 'page.php')` | A link. |
| `add($text, '')` | A help line without a link. |
| `add('', 'page.php')` | No visible entry; the URL is added to the allowed navigation at once (use it for links printed in the page text, forms and AJAX targets). |

`$priv` is passed to `appoencode()`: `false` (default) HTML-escapes the label, `true` keeps HTML. `$pop` opens the link in a new window; with a non-empty `$popsize` (`WIDTHxHEIGHT`) a popup of that size. `$text` may be an array `[format, arg, …]`.

```php
\Lotgd\Nav::addHeader('Forest');
\Lotgd\Nav::add('Explore', 'forest.php');
\Lotgd\Nav::add('You are too tired', '');
\Lotgd\Nav::add('Help', 'help.php', false, true, '400x200');
```

## addNotl

```php
addNotl(string|array $text, string|false $link = false, bool $priv = false, bool $pop = false, string $popsize = '500x300'): void
```

Like `add()`, but the link label is not translated. Use it for labels that already contain names or numbers. `addNotl($text)` without a link creates a header, which is still translated.

## Access keys

Each visible link gets a keyboard shortcut when the section is rendered (after sorting, so keys can depend on sort order):

- A label `"X?Text"` requests key `X`. If `X` is already taken, the next free character of the text is used instead.
- A label starting with `" ?"` gets no key.
- Otherwise the first free letter or digit of the label is used; HTML tags, entities and colour codes are skipped.
- A requested key that does not occur in the label is prefixed as `(X) ` (or replaces `__` in the label).
- Holiday text (`HolidayText::holidayize()`) changes only the display; the key is chosen from the original text.

The page footer turns `Nav::getQuickKeys()` into a `keypress` script (ignored while typing in an input or with Alt, Ctrl or Meta). `resetAccessKeys()` forgets all assigned keys.

## blockNav / unblockNav

```php
blockNav(string $link, bool $partial = false): void
unblockNav(string $link, bool $partial = false): void
```

Blocks or unblocks a link. With `$partial = true` the argument is a prefix of the link. Blocking is applied when the link is rendered, so it also affects links added before the call. An exact block always wins. A prefix block is overridden by an exact unblock of the link. Do not combine prefix blocks and prefix unblocks in one request: with an entry of the other kind already set, a call with `$partial = true` currently ends in a `TypeError`. `isBlocked(string $link): bool` tests a link. A blocked link is neither shown nor allowed.

## Other public methods

| Method | Purpose |
| --- | --- |
| `setBlockNewNavs(bool $block)` | While `true`, `add()`, `addNotl()` and the header methods do nothing. |
| `appendLink(string $link, string $new): string` | Appends `$new` with `?` or `&`. |
| `appendCount(string $link): string` | For logged-in users appends `c=<counter>-<time>`. |
| `grant(int $acctid, string $action, array $target, string $targetKey, string $text, string $viewLink, int $ttlSeconds): int` | Offers another player a one-time link; returns the grant id or `0` when grants are off. See [ReactiveCore.md](ReactiveCore.md). |
| `countViableNavs($section): int` | Unblocked entries in a section and its subsections. |
| `checkNavs(): bool` | `true` if `allowednavs` is not empty or a section has an unblocked entry. |
| `navCount(): int` | Number of allowed navs plus collected, not yet rendered entries. |
| `clearNav()` | Empties `allowednavs`, access keys, the rendered buffer, current section and the no-translate list. Collected sections stay. |
| `clearOutput()` | `clearNav()`, then replaces the `Output` instance and clears the header. |
| `resetState()` | `clearNav()` plus sections, schemas, block lists (for tests). |
| `capture(): array` / `restore(array $state)` | Snapshot and restore of all navigation state (used to undo the changes of a failing module hook). |
| `getSections(): array` | Collected sections (mainly for tests). |
| `getQuickKeys(): array` | Key → JavaScript action. |
| `privateAddNav($text, $link = false, $priv = false, $pop = false, $popsize = '500x300')` | Renders one entry immediately and records the link; returns the HTML or `false` if blocked. Use `add()` instead. |
| `getInstance()` | The instance that holds the buffer and current section; it has `getNav()`, `appendNav()`, `clearNavTree()`, `getNavSection()`, `setNavSection()`, `getHeader()`, `setHeader()`, `addNoTranslate()`, `isNoTranslate()`, `clearNoTranslate()`. |

## navsort

```php
navSort(string $sectionOrder = 'asc', string $subOrder = 'asc', string $itemOrder = 'asc'): void
```

Sorts the collected navigation. `$sectionOrder` orders headlines, `$subOrder` sub-headlines and `$itemOrder` the links within sections and subsections. Each is `'asc'`, `'desc'` or `'off'`. The comparison is a byte-wise `strcmp()` of the untranslated text without colour codes and without an `X?` key prefix.

The user preferences `sortedmenus` (headlines), `navsort_headers` (sub-headlines) and `navsort_subheaders` (links) hold the values; `1` counts as `'asc'`. `buildNavs()` applies them.

## Building the Final Menu

```php
Lotgd\Nav::addHeader('Main');
Lotgd\Nav::add('Return', 'village.php');
$html = Lotgd\Nav::buildNavs();
```

`buildNavs()` sorts (if the user asked for it), renders every section with the templates `navhead`, `navheadsub`, `navhelp` and `navitem`, records the links in `$session['allowednavs']` (logged-in users only) and empties the collected sections. `Page\Footer` calls it; a page normally does not. It does not reset the current section or subsection.

### Collapsible sections

Sections with a headline and `$collapse = true` are passed to the hook `collapse-nav{` with `name` (`nh-<headline>`) and `title`; the hook may return `content` (inserted before the links) and `style` (`classic` wraps the links in a table). The closing hook `}collapse-nav` may return `content`. Collapsing itself comes from whatever module answers these hooks; without one, all sections are shown expanded.

## Forced Navigation

A player may only open a page that the previous page linked to.

- Every rendered link is stored in `$session['allowednavs']` with the counter parameter `c=…` (also with spaces encoded as `%20` and `+`, and without a `#fragment`). `Accounts::saveUser()` writes the list to `accounts.allowednavs`.
- `common.php` calls `ForcedNavigation::doForcedNav(ALLOW_ANONYMOUS, OVERRIDE_FORCED_NAV)` for page requests; `async/common/bootstrap.php` does the same for async endpoints.

### `ForcedNavigation::doForcedNav(bool $anonymous, bool $overrideforced)`

For a logged-in session it reloads the account row into `$session['user']` (and `bufflist`, `dragonpoints`, `prefs`, `allowednavs`). If the account is gone, logged out, or `laston` is older than `LOGINTIMEOUT` (default 900 seconds), the session is dropped and the player is redirected to the login page (async requests only get the empty session). Then:

1. If the request URI (`script.php?query`) is in `allowednavs`, the list is cleared and the page runs.
2. A repeated guarded action (`Action::isReplayOf()`) or the view link of an open grant is also accepted.
3. Otherwise the player is redirected to `badnav.php`.

With `$overrideforced = true` none of these checks happen and the stored list is kept. Without a login and `$anonymous = false`, the player is redirected to `index.php?op=timeout`.

### Page revision

For players with partial rendering enabled, an accepted page also claims `accounts.page_revision` with one conditional `UPDATE` that increments it and clears `allowednavs`. A second request from the same page (double click, second tab) loses the claim: it gets `NO_SAVE_USER` and goes to `badnav.php` (a partial request gets HTTP 409). A partial request that reports an older revision loses too. If a request ends without saving the account, the claim is given back. `ForcedNavigation::claimedThisRequest()` tells whether this request claimed it, `claimSaved()` marks it as saved and `releaseUnsavedClaim()` (registered as a shutdown function) returns it.

`ForcedNavigation::allowOnStoredPage(int $acctid, array $links, callable $stillThePage): bool` adds links to the list stored for the page the player is on, for content appended later (async chat). It writes only if `$stillThePage($navs)` returns true and the list did not change meanwhile.

### Overriding the check

Define the constant before loading `common.php`:

```php
define('OVERRIDE_FORCED_NAV', true);
require_once 'common.php';
```

Use it only for pages that may be opened from anywhere (mail, petition, motd, `badnav.php`, async endpoints). Such a page must not change game state on a plain link. It is also excluded from `restorepage`.

For modules, `runmodule.php` enforces the check after loading the module unless `getmoduleinfo()` returns `'override_forced_nav' => true`. `'allowanonymous' => true` allows visitors without login. A page that changes in place requires forced navigation (it needs the page revision claim).

### `badnav.php` and `restorepage`

`badnav.php` shows the last page output stored in `accounts_output` again, without running that page, so an action is not repeated. Links to `motd.php`, `mail.php` and empty keys are removed from the list first. If no list or output is left, it shows "Your Navs Are Corrupted" with a link to the village (or the Shades).

`accounts.restorepage` is the address of the last page requested with `GET` (`Lotgd\Page\RestorePage::remember()`); `newday.php`, `badnav.php`, `motd.php`, `mail.php`, `petition.php` and override pages are not recorded. Login returns the player there; unless the logout added it to the allowed list, this ends on `badnav.php`, which shows the stored page.

`Lotgd\Redirect::redirect($location, $reason)` replaces the allowed list with `$location`, saves the account and sends the redirect. Async requests are answered with HTTP 409 JSON and nothing is saved.
