# Changelog

All notable changes to this project will be documented in this file.  
This project follows semantic versioning (MAJOR.MINOR.PATCH) starting from 2.0.0.  

The last **official 1.x release** was [`v1.3.2`](https://github.com/NB-Core/lotgd/commit/2be7254fc2b68bf91e86d71361556667e826ecf1) (2025-06-02).  
Everything below covers the path from 1.3.2 through the 2.0 release candidates and the 2.0.x releases.  

---

## [Unreleased]

### Changed

- A module that throws in a hook or an event no longer takes the page down. It is left out, its half-done changes to the page and the player are taken back, and players see one line naming the module; a megauser, or every visitor while `show_error_details` is on, sees the full error in the page. The error is logged and mailed (`notify_on_error`) as before. Hooks that guard something (`Lotgd\Modules\FailureGuard::CRITICAL_HOOKS`: login, two-factor, mutes, …) and errors inside a database transaction still end the page. See [docs/Hooks.md](docs/Hooks.md#when-a-module-throws).

### Security

- Two-factor login: an account without a stored token secret (passkeys only, or a secret that can no longer be read) accepts no token any more. It is asked for its passkey.
- Two-factor login: the lockout after too many wrong attempts survives a logout and a new password login. Only a successful check, or turning two-factor authentication off, clears it. `twofactorauth` is version 1.0.2.
- `runmodule.php?admin=1` loads an inactive module only for accounts with Grotto access. For everyone else a module that is switched off stays off.
- Files inside dot directories (`.git/config`) are denied by the shipped `.htaccess` and the Docker virtual host; so far only file names starting with a dot were. `/.well-known` stays reachable. Installations with their own Apache configuration should copy the rule.
- *Untranslated Texts* escapes the stored text in its form, and saves only for the language the translator may edit.
- The game log no longer contains the SMTP password when it is changed. Entries written before the update keep it: change the password if others can read the log.

### Fixed

- The recovery link of the two-factor challenge works. It goes to the account's e-mail address with the full address of the game (`serverurl`), can be opened while the challenge waits, and also removes passkeys. `twofactorauth` is version 1.0.3.
- Account verification, password reset, expiry and new-mail messages were empty on new installations: the shipped texts were never loaded. A missing or empty text now falls back to them. The notes in the form name the placeholders that are really replaced, and `` `n `` is a line break in the expiry notice too.
- *Notify the user how many days before expiration* (`expirenotificationdays`) had no effect. No notice is sent when old accounts never expire.
- A ban of duration 0 entered from the user editor is permanent instead of over at once.
- *One account per email address* turns on *Require users to enter/validate their email address* when the settings are saved, as intended. Where it is already on without them, the next save of the form turns them on.
- `oldmail` = 0 keeps mail, and `expirecontent` = 0 keeps referrers, instead of deleting all of them.
- Slumming reads `multislummax`; groups were reduced by up to `multibasemax` creatures. Check the value in *Game Settings*: it had no effect so far, and with 0 slumming no longer makes groups smaller.
- `Nav::blockNav()` and `Nav::unblockNav()` with a prefix no longer fail when an opposite prefix entry exists. Headlines and subheaders added with `$translate = false` are not translated, and subheaders escape HTML like headlines.
- `php bin/doctrine migrations:migrate` applies the table prefix (`DB_PREFIX`).
- `cron.php` marks the day's reset as done only when it performs it (bit 1). A frequent run for the realtime relay suppressed the reset by the first page view.
- Forms: an unchecked `checkbox` is saved, and a `radio` or `checklist` option with the value `0` no longer ends the list.
- Modules: a preference created by `increment_module_pref()` read double until the next page, `increment_module_objpref()` by 0 could fail, and activating or deactivating a module takes effect on its events at once.
- Hooks: `clan-setrank` with `handled` also stops a removal, `clan-delete` also fires when character deletion disbands a clan, and `notifyuserprefchange` names the module.
- PvP against a monster that a module puts in the player's place (`pvpadjust` with `acctid` 0) sends no mail to account 0 and no longer says that the player has leveled down.
- Viewing a petition that names no abusive player no longer looks for one in its text.

- Two-factor login could end in a loop: when the browser requested another page while the challenge was open (the Message of the Day, mail, a second tab), a passkey led to "your navigation is broken", from there back to the challenge, and that page offered only the logout. A token was refused once. The challenge's own steps now work whatever else the browser requested, and a challenge already passed takes the player on.
- After sleeping in a room at the inn, the next login showed "Your Navs Are Corrupted" instead of the inn.
- A player who took a room at the inn stayed in the lists of players online until those expired, and modules did not get the `player-logout` hook. Modules that log a player out themselves can call `Lotgd\Accounts::logOut()`.
- The forest and the village could not be opened by developers, and failed now and then for players, when a module with an event had been deleted without being uninstalled: the chance of its event loads a file that is gone.
- The message about a missing module file showed every visitor a call stack. Only those who may see error details get it now.
- Two-factor login: a player without two-factor authentication could still be asked for a token. During `player-login` the module's clean-up of a pending challenge and of the page to return to reached only the cache; it now names the account and reaches the database. `twofactorauth` is version 1.0.1.
- Live features: a table on the Aria engine counted as transactional, although Aria cannot roll a transaction back, so a guarded bank action could keep writes it reported as reverted. Only InnoDB and XtraDB count now. Live duels also require `encounter_rounds` to be transactional; with it on MyISAM, a rolled-back duel step kept the round resolved and refused the next move.
- The *Experience Bar* could show full while experience was still missing for the next level. It rounds the remaining share up now.

## [2.0.9] – 2026-11-04

2.0.9 brings the live features of the reactive core: pages that change in place, realtime updates, guarded bank actions, grants and live duels. They are off until an administrator turns them on in *Game Settings* (table **Live features**). Two changes reach every player right away: the notices in the upper right (the session countdown with *Stay logged in*, new mail, a new Message of the Day) and mail and the Message of the Day opening in a dialog inside the page. The migrations run automatically on the first page after the update. Operators and module authors: [UPGRADING.md](UPGRADING.md), *Live features (reactive core)*; hosting for server-sent events: [docs/RealtimeHosting.md](docs/RealtimeHosting.md).

### Added

- **Live features (reactive core).** Pages that change in place, realtime updates, guarded transactions and live duels, off until an administrator turns them on (the notices in the upper right and the mail dialog apply to everyone). *Game Settings* opens with a table **Live features**: each feature's state and what keeps it off (a setting, a table missing or not InnoDB, a pending migration, a default skin without regions), and a button *Turn on the recommended live features*. Migrations `Version20261020000001` to `Version20261029000001` add the tables and columns; nothing reads them until a feature is on. Operators and module authors: [UPGRADING.md](UPGRADING.md), *Live features*; how it works: [docs/ReactiveCore.md](docs/ReactiveCore.md); hosting: [docs/RealtimeHosting.md](docs/RealtimeHosting.md).
  - **Pages change in place** (`partial_render`; players who never chose get it, `partial_render_default`; preference *Change pages in place*): every page that only displays, the forms of the bank, the preferences, the player search, the bartender and the clans, the shops and the inn, and every fight round – forest, graveyard, master, dragon and PvP – swap in place over htmx 2.0.11 (`assets/vendor/htmx/`). A double click runs once; a link from a page another tab has left shows the latest page (`accounts.page_revision`); Back and Forward show the latest page. A page that prints an inline script falls back to the stored page without running twice. A small dot beside the mail link shows whether pages change in place for the player, and spins while one loads.
  - **Module pages** change in place where the module declares them under its info key `partial` (`modules.partial`); `cities` and `lovers` do. New helpers `Forms::dataTableAttributes()` and `Forms::previewField()` without a talk line replace inline scripts.
  - **Every bundled skin** – the Twig skins and the legacy templates jade, modern, yarbrough and puritanic_ai – declares regions and the in-page dialog; `templates/README.md`, `templates_twig/README.md` and two contract tests guide skins of your own.
  - **Mail and the Message of the Day** open in a dialog inside the page; links and forms stay in it, *Send and Close* closes it. With *Force the MOTD popup* a new MOTD opens there by itself.
  - **Notices in the upper right** for every logged-in player, whatever the settings: the session's countdown with *Stay logged in* (red with *Log in again* once it timed out), new mail and a new Message of the Day with *Read* (`notices_poll_seconds`, default 60). They replace `#notify` and the old mail notifier.
  - **Guarded bank actions** (`guarded_actions`): a deposit, withdrawal, loan or transfer runs once per form, in one transaction with the account locked and its version checked (`Lotgd\Action::run()`, `accounts.version`, `action_log`). A form sent twice shows the first booking; a booking racing another change books nothing and says so.
  - **Realtime** (`realtime_enabled`): new mail, incoming transfers, new chat lines and grants reach the open page. Changes write an event in their own transaction; a relay numbers them after the commit (`cron.php` bit 16 as a safety net). Pages poll (`realtime_poll_seconds`, 10) or, with `realtime_transport = sse`, read `async/stream.php` within about a second, one stream per player.
  - **The chat** posts its line over the async endpoint and clears the field, for players with realtime or the AJAX preference; a moderator's [Del] removes a line live for every reader.
  - **Grants** (`grants_enabled`): `Nav::grant()` offers a player a one-time link. Clan officers are offered *Accept … into the clan*; the first who accepts decides for all.
  - **Live duels** (`live_encounters`): *The Duelling Ground* lists who is online and where; a challenge appears in the other player's header at once. Accepted, it is fought in rounds – attack, guard or give up, chosen at once and in secret (`duel_round_seconds`, `duel_max_rounds`). A *friendly* duel changes nothing; a *serious* one pays and costs what PvP does. Rematch, spectators (*Watch*), the inn's announcement (`duel_announce_inn`), the record in bios and the hall of fame's *Duels*, and *Warriors about now* in the PvP list. Hooks `presence-place`, `encounter-accepted`, `duel-finished`.
  - **Game Settings** use the preferences' table: one table with a search field and tabs, *All* first, built by `assets/js/lotgd.showform.js` without an inline script, jQuery or DataTables.
  - Groundwork: `Footer::buildPageState()` assembles a `Lotgd\Page\PageState` once and `Lotgd\Page\PageRenderer` only renders; `composer qa:reactive-inventory` lists request ends, `accounts` writes, implicit commits and inline scripts ([docs/ReactiveCore-Inventory.md](docs/ReactiveCore-Inventory.md)).
- Players may use bold (`` `b ``) and italic (`` `i ``) in their texts, switched per area in *Game Settings* → *Text formatting*: chat (`formatting_commentary`), bio (`formatting_bio`), mail (`formatting_mail`) and clan texts, the Message of the Day and description (`formatting_clan`). A text always closes what it opens (new `Sanitize::balanceFormatting()`), so an unclosed `` `b `` no longer bolds the rest of the page; where an area is off, `` `b `` and `` `i `` show as typed (the other codes behave as before). The comment preview shows them too. Chat and bio are off by default, as before; mail and clan texts are on, as they rendered the codes before.
- Emoji in chat lines can be removed when they are shown: *Game Settings* → *Text formatting* → *Emoji in chat lines* (`commentary_emoji`; keep them, the default; remove pictographs but keep text symbols like © and arrows; or remove everything Unicode marks as emoji). The comment preview follows the setting. New `Sanitize::stripEmoji()`, also for modules.
- *Character Restorer* (`charrestore`) can restore a snapshot over the account it was taken from while that account still exists. *Restore anyway over the current user* writes the snapshot's account fields and module preferences over it and keeps its id, in one transaction: a preference that cannot be written takes the account update back with it. It is a button of its own that asks for confirmation, offered only when the snapshot's login is not another account's, and each overwrite, or refusal to overwrite, is filed in the security log with the administrator who asked. The restored user is logged out. The overwrite is neither offered nor carried out for the administrator's own account. Where `accounts` or `module_userprefs` is on a storage engine that cannot roll back, such as MyISAM left over from an old release, it is offered with a warning, and a failure there is reported, and filed in the security log, as one that may have left the account partly written. Running the restore again completes it. Shinobi Legends' copy of the module had this already. The two copies are the same again, with the core's CSRF token and game-log severities.

### Changed

- A server-sent event stream holds one database connection instead of two: it closes the legacy mysqli link as it starts (`Database::releaseLegacyLink()`) and works through Doctrine's alone; code that still uses the legacy link afterwards opens it again. New setting *Most server-sent event streams open at once* (`realtime_stream_max`, 0 = no limit, the default): above it a stream is turned away with `503` and the player's page polls, instead of every page waiting for a worker the streams hold ([docs/RealtimeHosting.md](docs/RealtimeHosting.md)).
- badnav.php sets the session's own async token in the page it shows again. The stored page may come from another session of the same player, whose token the async calls refused with `csrf_mode` enforced, until the page was reloaded.

- The navigation of the core pages starts with the way back, under *Navigation*: the village, forest or Shades first (the Grotto and the Mundane on staff pages), then the nearer place, such as the inn, the clan lobby or an editor's list. What the page offers follows under a heading of its own, *Actions* or one naming the topic. Pages that listed their options above the way back, in the same section as it or with no heading at all, are reordered: the inn (room, bartender), the dragon's cave, the weapon and armour shops, the PvP list, the mercenary camp, the Hunter's Lodge, the clan pages, the graveyard and the mausoleum, the news for a dead player, *About*, the referral page, the warrior list when logged out, biographies, character creation, and on the staff side the game settings, the companion, mount, title, master, taunt, death message, armour and weapon editors, the user editor, comment moderation and the biography moderation. The way back was headed *Other* (inn, stables), *Village* (clans), *Return* (biographies), a bold *Navigation* that was a section of its own (healer) or *Places* (the way to the Shades from the mausoleum); it is *Navigation* everywhere now, except for a dead player in the news, who keeps *You're dead, Jane!* above *Log Out*, so these pages have new texts to translate.
- Links a module adds through a page's hooks without a heading of its own appear under a heading of the page, not among the ways back: in the village under *Other* instead of *Superuser*, a heading every player got to see because of them; in the inn, the stables, the graveyard, the gardens, biographies, character creation, the Superuser Grotto, the payment log and the translator lounge under the page's *Actions*, *Things to do* or *Other*; on the login page under *Other* instead of *Legal*.
- *Graveyard Haunting* (`graveyard_haunt`) no longer has account 7 built into its code as the only account allowed to haunt. The restriction is now the module setting *Only these account IDs can haunt* (`testers`), which defaults to `7`, so nothing changes until an administrator edits it; clearing it opens haunting to every player.

- One transport for every async call: `async/process.php` dispatches through `Lotgd\Async\Dispatcher` (modules add handlers through the hook `async-handlers`), a request posts one field `call` (`{class, method, args}`) with the header `X-Lotgd-Async: 1` (else `400`), and handlers answer `Lotgd\Async\Response`. Authorization, the superuser bits, CSRF (`csrf_mode`) and rate limits (now per call) are kept. The browser runs one client, `assets/js/lotgd.async.js`, configured by `<meta name="lotgd-async">` instead of inline scripts. The log lines `Jaxon csrf`, `Jaxon rate limit hit`, `Jaxon authorization:` and `Jaxon bad request` are now `Async csrf`, `Async rate limit hit`, `Async authorization:` and `Async bad request`. `window.getJaxonHandlers()`, `window.Lotgd.Async.Handler.*` and `window.jaxon.config.requestURI` stay as a deprecated shim ([docs/Deprecations.md](docs/Deprecations.md)).
- The user editor's *Show last page viewed* folds out the stored page inline, in a sealed frame where its scripts do not run and its links do nothing, instead of loading it in a frame of its own.

### Removed

- Jaxon (`jaxon-php/jaxon-core` and its dependencies, `async/common/jaxon.php`, `async/js/lotgd.jaxon.js`, the vendored `async/js/vendor/jaxon`, `tests/Async/check-jaxon-assets.sh`), `async/maillink.php`, `async/poll.php` and `Lotgd\Realtime\Poll::handle()`. The poll and the region fetches are `Realtime.poll` and `Realtime.region` on `async/process.php`.

### Fixed

- A regeneration buff whose formula came out as infinity or not-a-number (a module's `level * log(dragonkills)` is `-INF` for a player without a dragon kill) raised "The float -INF is not representable as an int" on PHP 8.5 in every fight round. `Buffs::activateBuffs()` now counts such a regen as 0, for the player and for an aura's companions alike; it healed 0 before too.
- After posting in a chat, clicking a player's name in a line the chat added without a reload (the own post, or another player's line) showed the page again instead of the bio. The line's links were allowed in the async request only, which saves no navigation; they are now added to the navigation stored with the page that shows the chat (`ForcedNavigation::allowOnStoredPage()`), and only while it is still that page: once the player has moved on – into the forest, a fight – nothing is added (`Commentary::rememberPageNavs()`). A page shown again by badnav.php (a late partial fallback, as on dwelling boards that print a script) stays that page. The bio's way back also pointed at `process.php` instead of the page, because the async check compared `REQUEST_URI` with `/async/process.php`. Two requests for the same page at once no longer lose each other's links, and a page shown by badnav.php takes new lines' links too.
- The module manager's lists lost their search field, paging and sorting when a module loaded its own jQuery on every page (as a lightbox bundle does): it replaced the core's copy after DataTables had attached to it, and the page's script gave up. `modules.php` now marks its tables with `Forms::dataTableAttributes()` and has no script of its own; `lotgd.showform.js` loads DataTables onto whatever jQuery the page ends up with. The header checkbox that ticks every module is the generic `data-lotgd-select-all`, and DataTables restripes rows with `trlight`/`trdark` only in tables whose rows use them.
- A new character lost almost every forest fight at level 1. The creature's power attack (`forestpowerattackchance`, one in ten by default) was drawn again on every re-roll of an exchange, and with attack and defence 1 nearly every roll comes out at 0 – so the exchange was rolled again until a power attack landed. It is now drawn once per exchange, as the setting says, and creatures make no power attacks against a level-1 player. From level 8 up the odds hardly change.
- Buff, companion and battle messages, shop and trainer texts, village and travel texts, newday messages and other game texts were shown untranslated since 2.0.5: they were passed as `output('%s', $text)`, so the translator only saw `%s`. They go through `output($text)` again, which translates the text (or the format of a message with arguments) before filling it in. `Output::output()` now shows a missing text (`null`) as nothing instead of failing, and a QA test keeps `output('%s', …)` out of the code.
- A skin that brings its own htmx got the game's partial answers – fragments, `HX-Redirect`, fallbacks to badnav.php – because htmx sends `HX-Request` on every request. The partial path is opt-in per request now: only a request that also sends `X-Lotgd-Client: partial` (as `lotgd.partial.js` does; checked in `PartialMode::isRequested()`) gets it, and every page sends `Vary` on the request headers that shape its answer; any other htmx request gets the full page and a plain redirect. `docs/ReactiveCore.md` explains why `HX-Redirect` cannot be switched off while the game's client runs.
- On a page that changes in place, a navigation shortcut that is not a letter or a digit did nothing: the client took only A–Z and 0–9, while the core gives *Comment Moderation* the key `,`. It takes any one visible character now, as the full page did.
- A chat line sent without reloading the page lost its last characters when it began as an emote (`:`, `::`, `/me`, `/game` for a game master): the server took room for the talkline ("says, …") from every line, while the preview gives an emote the whole length. Both count the same now (`Commentary::postRoom()`).
- A picture link with a lightbox (`data-lightbox`, `rel="lightbox"`) opened and closed again: the in-place client took the click and asked for the picture as a page. Such links, and every link that does not lead to a `.php` page, stay ordinary links.
- *List Warriors* and *Daily News* on the home page ended on `index.php?op=timeout` for a visitor who is not logged in. The in-place client is only for logged-in players now (`PartialMode::isEnabledFor()` needs an account), and a partial request without a login loads in full before the page runs.
- Saving the preferences warned `unserialize(): Error at offset …` when a value held a line break: the form's old values travelled as serialized PHP, and the browser sends a line break as CRLF. They travel as base64 JSON now (`Forms::encodeOldValues()`/`decodeOldValues()`), also in the user editor, and are no longer passed to a plain `unserialize()`; a form from before the update is still read through `Serialization::safeUnserialize()`, which instantiates no class (an object in it comes back as `__PHP_Incomplete_Class`).
- A page that could not change in place (an inline `<script>` from a module, another `<head>`) showed under the address badnav.php, although the player had reached it normally. badnav.php still shows the stored page – the page does not run twice – but under the address asked for (`<meta name="lotgd-address">`, `StoredPage::withAddress()`, put back by `lotgd.partial.js`). For the reason `script` the answer also carries `X-Lotgd-Partial-Fallback-Detail`: the region and the start of the tag, so the module that prints it can be found.
- A redirect inside an async request – the realtime stream, the notices poll – saved the player's links: a module hook on `everyhit` that redirects (the two-factor challenge does while a token is pending) put its one link in place of the links of the page on screen, and the next click ended on badnav.php. After a wrong token the challenge page's stream did that, and the right token then led back to the challenge until the player logged out. `Redirect::redirect()` now answers an async request with HTTP 409 and JSON (`{"status":"error","error":"redirect","location":…}`) and saves nothing; the module `twofactorauth` answers async requests during a pending challenge with HTTP 403 (`2fa_pending`) itself.
- *Game Settings* drew a text field instead of a note or a Yes/No switch for entries whose text held a comma: the form splits an entry on commas, so the rest of the sentence became its field type. Affected were the *Text formatting* note (whose `` `b `` and `` `i `` also turned bold and italic instead of showing), the switches for realtime, live encounters and detailed error output, and the notes on notices, partial rendering, guarded bank actions, server-sent events, live encounters and error detail. The texts no longer contain a comma, and a test checks that every entry names a field type the form knows.
- After saving *Game Settings*, the next login showed an error page (HTTP 400): the page to return to (`restorepage`) was the form's target, `configuration.php?op=save`, which login.php opened with a GET and the form-token check refused. Every posted form could become that page – a bank booking, a clan form, the preferences. Only a GET request becomes the page to return to now (`Lotgd\Page\RestorePage`), so a posted form leaves the page that showed it. A player whose stored page is already a form's target gets that error once more, at the next login; the next page they open replaces it.
- A mail or clan text that opened `` `b `` or `` `i `` without closing it made the rest of the page bold or italic. And the page's own closing of tags left open at its end did nothing (`Output::getOutput()` looked at the tag names, not whether they were open); it now closes them, innermost first.
- The first pages after a deploy (a new Docker image, a fresh checkout) took seconds each, getting faster with every click. Every module file had a new modification time, so on its first use each module was upgraded again: its `_install()` ran, its hooks were rebuilt, and all hook caches were emptied, which the next page then filled again. A module whose content did not change is now recognised by a hash of the file (new column `modules.filehash`) and only gets its stored time updated. New command `php bin/modules-refresh` upgrades the modules that did change before players reach them.
- Saving *Game Settings* or a module's settings stored the open tab as a setting named `showFormTabIndex`. It is no longer stored; a row left by an earlier save is harmless and can be deleted.
- The preferences' check for a too short new password never ran: it looked for a field id the password field does not have. It now runs before the form is sent; the server checks as before.
- A muted player (hook `insertcomment`) and a player out of posts for today could still post a line: the limits were asked only when the talk form was drawn. A post asks them again.
- On the puritanic and puritanic_ai skins the header bar had a fixed height of 48 px; on a phone its columns wrap and grow taller, and the content below covered the menu buttons, which could not be tapped. It now grows with its content. On the modern skin the mail and petition links were squeezed beside the full-width MoTD link and spilled into the content column, where a commentary [Del] button could cover them; they now start below it.
- A biography (`bio.php?char=…`) put the `char` of its address into the account lookup unescaped; it is a bound parameter now.
- The async comment calls (`commentaryText`, `commentaryRefresh`, `pollUpdates`) took the section from the request, so any logged-in player could read a clan hall, the Superuser Grotto or a petition's comments by naming the section. A section is now read only if a page showed it to the player in this session and the account still passes that page's check (`Commentary::mayRead()`).
- The clan membership page let an officer change the rank of, or remove, a player of another clan by posting that player's account id. Rank changes and removals now apply to members of the officer's own clan only.
- An installation brought its database up to date by itself only when the game's version changed. A migration added without a new version (a development branch, a hotfix) was never applied unless an administrator ran `bin/doctrine migrations:migrate`, and a missing column then failed every login with "your login was incorrect". The game also records the newest migration it applied (setting `schema_migration`) and upgrades when the code ships a newer one (`Lotgd\Upgrade\SchemaUpgrade::LATEST_MIGRATION`); webspace-only installations need no command line for it.
- A database error while a login read the account (a migration that did not run, a lost connection) was shown to the player as "your login was incorrect" and recorded nowhere, so it looked like a wrong password. It is still shown that way, and counts as a failed attempt as before, but is now written to PHP's error log through `SecurityLog::event()` (severity `error`, with a `diag=` id) with the login name and the database's message; no password or hash. It is not written to the game log: anyone can repeat a login, and each attempt during the outage would add a row.
- *Character Restorer*'s e-mail hash conversion listed each snapshot with an account id it never read, which raised "Undefined variable $acctid_acc" once per snapshot.
- The game settings reported *Saved:* with nothing after it for a setting that was not saved. The red "No" was written as `"`$No`0"`, in double quotes, so PHP read `$No` as an undefined variable.
- *reCAPTCHA v2* (`recaptcha_v2`) reported every failed check as `not-available`: it read the error codes from `$answer`, a variable that does not exist, instead of from Google's answer.
- Deleting your own character in the preferences left a page with no navigation at all when it was refused (a missing form token) or failed. The page now offers the way back to the village, or to the news for a dead player, and to the preferences.
- The companion editor stopped with a TypeError when adding or editing a companion: the cost fields passed an int to `htmlentities()` under `strict_types`.
- The gypsy's tent listed the way back to the village twice when the player could not pay.
- The donator page showed *Return whence you came* as plain text when it was opened without a page to return to.
- In the Superuser Grotto, a megauser without `SU_EDIT_CONFIG` found *Core News*, *Global User Functions* and *Diagnostics* under *Editors*; they are under *Mechanics* with the other links of their kind.
- `Battle::unsuspendBuffByName()` and `Battle::isBuffActive()` (and their wrappers `unsuspend_buff_by_name()`, `is_buff_active()`) no longer raise "Undefined array key" for a buff the player does not have, such as `mount` for a player without one, or for a buff without a `suspended` flag. What they do for an existing buff is unchanged.
- Bundled modules that stopped with "Class not found" since the move to `AddNews::add()` and `Buffs::applyBuff()` work again; the classes were called without being imported. *Violet and Seth Lovers* (`lovers`) failed on every outcome that posts news or grants the lover's buff, among them a successful flirt and the wedding. *Name Colorization* (`namecolor`) and *Title Change* (`titlechange`) failed when a purchase posted its news, and *Graveyard Haunting* (`graveyard_haunt`) when a haunt did.
- *Violet and Seth Lovers* no longer takes a married player's charm below zero when the partner turns them down, and says a charm point was lost only when one was. *Name Colorization* no longer raises "Undefined array key" each time a player without the old `namechange` donation flag, which is almost everyone, opens the shop.
- *Mail PDF Downloader* (`mpdf_downloader`) stopped with an error on every export: it used `Connection::PARAM_INT_ARRAY`, which Doctrine DBAL 4 removed. It now uses `ArrayParameterType::INTEGER`.
- *Take* in the companion editor (`companions.php`) called a hook method that does not exist, `HookHandler::moduleHook()`, and stopped with an error. It now runs the `alter-companion` hook as the mercenary camp does.
- The legacy `loadtemplate()` called `PageParts::loadTemplate()`, which does not exist. It now calls `Template::loadTemplate()`.
- `PlayerFunctions::explainedGetPlayerAttack()` and `explainedGetPlayerDefense()` (and `explained_get_player_attack()`, `explained_get_player_defense()`) returned the int `0` for an account that does not exist, a TypeError under their `string` return type; they return an empty string. For another player's account they also read no weapon damage, armour or level, so the breakdown showed `0 Weapon` and `-1 Train`.

### Security

- A player's name, a clan's short name, a weapon and an armour could carry HTML into other players' pages: the chat line, the stats, the donation form and the mail inbox's *Check by Name* wrote them unescaped. Players cannot set such a name through the game's own name change, which strips HTML, but a superuser in the user editor or a module could. They are escaped now, colour codes kept.
- The armour shop looked up a purchase with the requested id written into its SQL between quotes, unescaped. Forced navigation lets a player request only the buy links the shop listed, so it could not be reached as it stood. The armour and weapon shops now bind the id, the player's dragon kills and the level they list as integers.
- *Mail PDF Downloader* (`mpdf_downloader`) exports only messages addressed to the player, as the mail pages show them. It selected the posted message ids alone, so a player could post another player's message id and get its subject and body in the PDF. In the core the export failed before reaching its query (see *Fixed*); an installation that already ran a DBAL 4 compatible copy of the module was exposed.
- *Mail PDF Downloader* downloads only chats the player was shown the download form for. The form posted the chat's section name and the download read whatever section was posted, so a player who had seen the form once could fetch any chat, the staff chat and other clans' halls included. The form now posts to a link carrying a key that the player's session maps back to the chat. Being part of the link, the key passes forced navigation only from the page that showed the chat, and it is good for one download, so a player who has since lost access to the chat, such as a clan member who was removed, cannot reuse it. Showing the chat again offers a new one. Only the posted form with its token uses a key up, so a link another site makes the browser follow cannot spend it. The new setting *Most lines one chat download may hold* (`maxlines`, default 500) caps the line count, which was unlimited.
- *Mail PDF Downloader* escapes the subject, names and body of an exported message. They were handed to mPDF as HTML, so a sender could put markup in a message, and mPDF fetches the images and stylesheets such markup names from the server when the recipient exports it. Line breaks are kept: they were lost in the PDF before.
- Removing a comment needs a posted `[Del]` button with the page's form token and the rights the button is shown for: `SU_EDIT_COMMENTS`, or `SU_IS_GAMEMASTER` for the game master's own line. Before, `?removecomment=N` deleted a comment on any page that calls `addcommentary()` without checking either; only the navigation allowlist stood in the way, and a link on another site could make a moderator's browser follow a granted removal URL. A posted comment now needs the talk form's token.
- The character stats escape the weapon and armour names. The stat block keeps markup, so a name containing a tag, which a module letting players name their weapon can store, was rendered as that tag in the sidebar. Colour codes still work.

### CI

- PHPStan (level 1) analyses the whole game, not only `src/`: the root scripts, `pages/`, `lib/`, `async/` and the bundled modules. A call to a class or method that is not there, such as the missing `AddNews` and `Buffs` imports fixed above, now fails CI. Two rules cover what PHPStan cannot follow: the variables a file under `pages/` gets from the script that requires it, and `$session`, `$settings` and `$output`, which `common.php` sets. `phpstan-baseline.neon` lists the 103 findings already there, so only new ones fail.
- Published releases get their text from `CHANGELOG.md`: the *Release notes* workflow puts the sections since the previous release at the top and folds GitHub's generated list of pull requests away underneath (`scripts/release-notes.php`). It can be run again by hand, which replaces only the changelog part.

## [2.0.8] – 2026-10-05

2.0.6 and 2.0.7 were not published as releases; upgrading from 2.0.5 includes their changes, listed below under their own headings. An installation that already runs a development state numbered 2.0.7 applies the migrations added since when it updates to 2.0.8, because the version changes.

### Added

- The game checks GitHub for new releases. *Core News* compares the installed version with the latest final release and shows its notes, the development version that `common.php` on `master` declares, and the last commit there. The Superuser Grotto shows megausers one line when a final release newer than the installation is out; release candidates, the development version and new commits are left to Core News. The lookups are anonymous requests for GitHub's public Atom feeds and raw `common.php` rather than the REST API, whose 60 anonymous requests an hour per IP a shared host exhausts. The release is asked for at most once a day and kept in the setting `versioncheck_release`, a failure is retried after an hour, and each request gives up after three seconds. Everything GitHub returns is validated or reduced to plain text, links are built locally, and a missing SimpleXML extension counts as an unavailable feed. The new setting *Check GitHub for new releases* (`versioncheck`, Game Setup, on by default) turns it off; the unused `corenewspath`, left from the old custom news URL, is removed. The Diagnostics page reads the stored release and never fetches. The service is `Lotgd\Update\UpstreamVersion`.

- `bin/install` installs the game from the command line, for containers: `docker compose exec -T --user www-data web php bin/install --admin=NAME`. It uses the container's database environment and runs the browser installer's own stages (dbconnect.php in the state volume, migrations and base data, recommended modules, the administrator, the completion marker). It then checks the result in the database. There is no default administrator: the name is required, and the password is read from standard input (`--password-stdin`, at least 12 characters) or generated and printed once. It refuses to run on a database that already holds a game. The browser installer, `LOTGD_INSTALL_ENABLED` and the SSH tunnel are no longer needed for a Docker install; `docs/RaspberryPiDocker.md` uses the command.
- Incomplete uploads are detected. The game ships `src/Lotgd/Upgrade/shipped-files.txt`, the files every installation needs (core PHP, `.htaccess`, `async/`, `lib/`, `migrations/`, `pages/`, `src/`, `vendor/`; not modules, themes or images, which administrators may remove).
  - `installer.php` lists missing files before loading the Composer autoloader, which a missing `vendor/` file would otherwise stop without naming it.
  - The automatic schema upgrade does not migrate while files are missing, so a version number that arrived before its migration cannot be recorded without it. Its waiting page names the files.
  - The Diagnostics page reports them under *Shipped files*.
  - The list names the game version it was made for. A list for another version, or no list, counts as a missing file, because during an FTP update the new `common.php` usually arrives before the new list and migrations.
  - The installer also checks its own files under `install/`, which a running game does not need.
  - Containers skip the check.
  - `.github/workflows/shipped-files.yml` regenerates the list on every push to master (`composer shipped-files` locally). CI checks that the list names the version in `common.php`, so a version bump carries its own list.
- An installation that runs on Doctrine migrations upgrades its database itself. When the code's version differs from the recorded `installer_version`, the first page request applies the pending migrations under a MySQL named lock, records the new version and serves the page; concurrent requests see the "upgrade in progress" page. Failures keep the game locked, go to the game log (`maintenance`) and PHP's error log, and are retried at most once a minute. Updates within 2.x therefore no longer need `installer.php`; fresh installs and 1.x upgrades still do. The superuser Diagnostics page lists pending migrations and can apply them. The installer and the upgrade share `Lotgd\Doctrine\MigrationRunner`; the upgrade lives in `Lotgd\Upgrade\SchemaUpgrade`. See `UPGRADING.md`.
- The production Docker image is published to GitHub Container Registry as `ghcr.io/nb-core/lotgd` for AMD64 and ARM64, on every push to `master` (`:master`, `:sha-<commit>`) and for version tags (`:X.Y.Z`, `:X.Y`, `:latest`), each only after passing the production smoke test. A deployment selects it with `LOTGD_WEB_IMAGE` in `.env` and pulls instead of building; a Raspberry Pi no longer builds anything. Building locally stays the default. The Composer build stage now runs on the build machine's own platform, so a cross-architecture build no longer runs Composer under emulation. See `docs/Docker.md#prebuilt-image`.

### Changed

- `composer.json` requires PHP 8.3, the documented minimum. Composer's platform check in `vendor/` accepted PHP 8.2 because only the dependencies' own floor applied; a PHP 8.2 server now stops with Composer's version message instead of running the game untested. The installer already checked for 8.3.
- `vendor/` holds the production packages only. PHPUnit, PHPStan and PHP_CodeSniffer moved to a separate Composer project in `tools/` (`composer tools:install`, installed into the uncommitted `tools/vendor/`), which removes 28 packages, about 30 MB and 2,400 files from every download and from the web root, and stops every request from loading PHPUnit's assertion functions and PHPStan's autoloader through `vendor/composer/autoload_files.php`. `scripts/check-vendor-production.php`, run by `composer static` and CI, fails when `vendor/` no longer matches `composer.lock` or holds a development package. `.htaccess` and the Docker virtual host deny `tools/`. See `UPGRADING.md`.
- Reworked mail controls and administration edit/delete rows into reusable, wrapping action bars. Modules can add mail read actions through `mail-read-actions`, and all bundled classic and Twig themes now give links, buttons, disabled controls, sidebars, and action rows consistent styling.
- Refactored combat damage, banking, character level-up, companion level-up, and companion death reporting into focused, testable services while preserving their legacy entry points.
- Improved the mail read view's action grouping, confirmation behavior, escaping, feedback, and vertical spacing; restored consistent Inbox/Write navigation and made module-provided labels safe to render.

### Fixed

- Passwords are compared exactly as typed. The login and the installer removed backslashes before comparing (`stripslashes()`, left over from magic quotes), while registration, the preferences page and the user editor stored them, so a player whose password contained a backslash could not log in. A hash of the stripped form, which the installer used to write, is still accepted (`Lotgd\PasswordHelper::matchTyped()`) and left as it is. `bin/install --password-stdin` now accepts backslashes. See `UPGRADING.md`.
- Docker: a completed container removes `installer.php`, so the first release with a new version number would have left every container on "Upgrade Needed" with no installer to finish it. The self-upgrade above closes that; `tests/Docker/smoke.sh` now models such an update end to end.
- Docker: Doctrine refused the `dbconnect.php` the image links into its state volume (`LOTGD_STATE_PATH`), because the link target lies outside the game directory, so every Doctrine query of an installed container failed. `Lotgd\Doctrine\DbconnectPath` accepts the game directory and the state directory, and nothing else.
- `installer.php` checks for the PHP extensions `mysqli`, `pdo_mysql` and `mbstring` before anything else and lists every missing one with a hint where hosting panels enable it. A server without `pdo_mysql` used to pass the database connection test and then stop at the migration stage with Doctrine's "could not find driver", which named neither the extension nor the fix. The check lives in `Lotgd\Installer\Requirements`.
- Two-factor secrets are now decoded case-insensitively, as RFC 4648 defines base32. The decoder stripped before it uppercased, so a lower-case secret was silently decoded into a different, much shorter one rather than rejected. Secrets this game generates are upper-case and decode byte-for-byte as before; the change affects only secrets that arrived from elsewhere — an import or a migration — which could never have verified.
- Corrected combat edge cases: resistance no longer amplifies ripostes, zero-damage rolls cannot loop forever or discard a hit on the final retry, regeneration uses its configured message, and damaging auras can remove companions while respecting `cannotdie`.
- Restored companion experience and level gains after training, including persistence after suspended hooks resume.
- Made warning suppression severity-aware and kept bootstrap/test diagnostics from being swallowed or overstating what they could observe.
- Updated `modules/twofactorauth.php` and `modules/TwoFactorAuth/TwoFactorAuthService.php` to restore legacy two-factor secrets when the active key cannot decrypt them, reject implausible decoded values before accepting a key, and preserve the stored encrypted blob during setup; incompatible CBC fixtures now skip with an accurate diagnostic.
- Kept mail navigation and action rendering stable for malformed hook payloads and recorded refused mail actions through the centralized security log.
- `Lotgd\SecurityLog` now makes its output valid UTF-8 instead of only detecting when it is not. A context or message value carrying a malformed byte sequence previously reached the game log's `utf8mb4` insert unchanged, so the write raised from inside the logger and the security event was lost. The output is now guaranteed to be valid UTF-8; where the mbstring extension is present the invalid sequences are marked with U+FFFD rather than dropped. Valid multi-byte text is untouched either way.
- The four bundled legacy templates have their `{lang}` and `{meta_description}` placeholders back, both escaped on the legacy head path, and the popup head gets the same title as the page head.
- The referral page formats each referred player's level as text before output instead of handing the raw database value to the output filters.
- Every legacy wrapper under `lib/` can be loaded beside every other, in any order. Four could not, all since 2.0.5: `lib/mail.php` redeclared `systemmail()`, `send_email()` and `is_email()`, so a module loading it beside `lib/systemmail.php`, `lib/sendmail.php` or `lib/is_email.php` died with "Cannot redeclare function"; it now includes those files instead, which also keeps the 1.x signatures — its own copy of `systemmail()` had rejected the translation array a module may pass as the subject. `lib/settings.class.php` and `lib/serverfunctions.class.php` declared classes extending themselves and could not load at all, and `lib/battle-functions.php` loaded only if `FightBar` happened to be loaded first; all three now provide their 1.x class names as aliases.

### Security

- Changing the password or the email address in the preferences takes the current password. Both used to change with nothing but an open session, so whoever held one, on a shared computer or with a stolen session cookie, could take the account for good: the address through "forgot password". A wrong current password changes neither, and is recorded in the game log's `security` category. Other preferences save without it. After a login through a forgotten-password link, the player may set a new password once without the current one, within 30 minutes (`ValidationLogin::allowPasswordReset()`); the email address still takes it.
- New passwords need at least 8 characters, configurable as *Minimum length of a new password* (`passwordminlength`, never below 4) under Account Creation. It applies at registration, on a change in the preferences, in the user editor and to the installer's administrator; existing passwords keep working. The browser-side check on the preferences page follows the same setting and escapes its message.
- Password fields carry the `autocomplete` tokens of the HTML standard, so browsers and password managers fill the right one: `current-password` where an existing password is asked for (the preferences, the installer's upgrade login, the legacy `jade`, `modern` and `yarbrough` login templates), `new-password` where one is chosen (registration, preferences, the user editor, the installer's administrator), and `username` beside them.
- Failed logins no longer store the password that was tried. `login.php` wrote a `serialize()` of the whole POST body into `faillog.post`, so the table held every failed password, often a near miss of the real one, plus any module field posted beside it. It now stores only the name tried, and no longer reads the column back. Migration `Version20250724000025` clears what earlier releases stored; with `expirefaillog` set to 0 those rows were never purged.
- The login offered after an email-validation or forgotten-password link no longer posts the account's stored password hash. `login.php` accepted a hash equal to the stored one as a password (`!md52!`), so anyone holding a hash, from a database dump, a backup or the page source, could log in without the password. The button now carries a single-use token bound to the session that opened the link and to that account, valid for five minutes (`Lotgd\Security\ValidationLogin`). `login.php` no longer accepts `!md52!` at all, and a posted `force=1` no longer bypasses the "server full" check; only a validated login does.
- The installer's upgrade login looks up the administrator with bound parameters instead of escaping the posted name into the SQL string.
- The tokens in validation and forgotten-password links are random. They were `md5()` of the current time and the email address, or of the time and the password hash, so whoever registered or changed an address could build the link without receiving the mail.
- Two-factor secrets are stored in an authenticated format (`aes-256-gcm`) instead of unauthenticated `aes-256-cbc`. The old format could not distinguish a wrong key from a right one, which permanently locked roughly one account in 262 out of 2FA; existing secrets are rewritten automatically the next time their owner verifies, and the old format is still read until then. See `UPGRADING.md` before rolling back to an earlier release.
- Centralized CSRF-refusal reporting in `Lotgd\Forms`: core operation and request guards now log each rejection once through `Lotgd\SecurityLog`, with the page, operation, scope, method, caller-supplied record context, severity, and a correlation diagnostic. Affected core pages no longer maintain duplicate per-page logging paths.
- Added executable CSRF coverage for guarded core pages and tightened bank request validation without blocking module-owned operations.
- Strengthened SQL-interpolation and request-normalization analysis so concatenation, helper-returned queries, comments, definitions, nullsafe calls, and token edge cases cannot hide unsafe request values.
- Added behavior-based coverage for automatic login bans without recording attacker-controlled failures as unlimited persistent log rows.
- The data cache is now documented, and recommended by the installer, as a directory outside the web root; earlier documentation suggested `data/cache` inside the game directory. The shipped `.htaccess` and the Docker virtual host deny the `data/` directory and every `datacache-*` file, the installer warns when the chosen directory is inside the web root and no longer suggests `chmod 777`, and admins with configuration rights see a security warning in the game while the configured cache directory is inside the web root, also with the cache switched off, since that does not remove entries already written. `tests/Webserver/htaccess.sh` runs the `.htaccess` rules against a real Apache in CI, at the document root and in a subdirectory. See `UPGRADING.md`.

### Tests

- Replaced brittle source-text assertions with behavioral coverage for request guards, combat, banks, level-ups, buffs, navigation, error handling, and login throttling; consolidated duplicated fixtures and made randomized execution reliable.
- Isolated cron exception fixtures and bootstrap logs in per-test temporary trees, protected the checkout from concurrent or interrupted runs, and report subprocess and cleanup failures precisely.
- Improved diagnostics for flaky environment-dependent tests so skips and failures state what was actually detected rather than guessing at the cause.
- Added stylesheet scanners that verify every generated button/action class is usable in every bundled theme and correctly parse nested rules, composed classes, and both quote styles.
- The suite no longer deletes a developer's `dbconnect.php`. Eleven suites resolved the repository-root file and removed it, so an ordinary `composer test` in an installed checkout destroyed its database configuration. They now borrow it by moving it aside and back, which preserves its contents, mode and owner, and a run that is killed outright leaves it recoverable: the next run puts it back.
- `LegacyRollDamageTest`'s god-mode check no longer fails at random. It asserted over a single random round, and `BellRand` clamps at about three sigma, so a roll against any range comes back at exactly zero about once in 750 and the "hopeless" control creature occasionally won; it now counts over thirty rounds.

### Docs

- Added `docs/InstallWebspace.md`, a step-by-step guide for shared hosting with FTP and a control panel: downloading the code from GitHub (Code → Download ZIP), where the game and its data cache go, the upload (keep `vendor/`, check `.htaccess` arrived), each installer stage, deleting `installer.php`, checking in a browser that internal files answer 403, first settings including mail, and updating. README's "Install from Release Archive" section, which pointed at release downloads that are not published, now points to it.
- Corrected the README's SMTP section: the settings are edited under Game Settings, not in `config/configuration.php`; the auth key is `gamemailsmtpauth`, not `gamailsmtpauth`; and it now says that SMTP is used only when a password is set and that port and encryption apply only with SMTP Auth on. Cron is described as optional, which it is.
- Documented the combat, companion-aura, mail action hook, CSRF execution harness, and custom-theme action-row behavior introduced above.
- Corrected the deprecation version of `Lotgd\UserLookup::lookup()` from 2.9.0, a release that does not exist, to 2.0.4, where it shipped — in `docs/Deprecations.md`, its docblock, and the runtime deprecation notice modules see. Added the missing entry for `Lotgd\Translator::tlbuttonClear()`, also deprecated in 2.0.4, and core no longer calls it.

## [2.0.7] – 2026-09-09

### Changed

- Refactored full and preference-only character restoration around a shared service, with safer serialized preference handling.
- Modernized administrator and installer password updates, including migration from legacy hashes to the current password format.
- Added a megauser-only, read-only Diagnostics console with time-window and severity filters, combining runtime and schema health, a security/warning/error/failed-login timeline, and detailed game, failed-login, character-audit, and profiling views.
- Renamed `Sanitize::fullSanitize()` to `Sanitize::stripAllColorCodes()` to clarify that it removes colour codes rather than providing general-purpose escaping. The old method remains a deprecated 2.x compatibility alias, and the legacy `full_sanitize()` wrapper delegates to the replacement.
- Replaced the async `mail_debug` setting with `debug_console`; the compatibility key remains accepted without changing polling intervals.
- Updated dependencies, including Twig 3.27, and upgraded PHPStan to 2.x.

### Fixed

- Normalized PayPal template placement without requiring custom template changes, clamped news pagination, validated resurrection-turn settings, and hardened legacy source and bad-word pages.
- Rendered combat round summaries only for rounds that were actually processed.
- Corrected MoTD poll choice handling, mount grants and serialized buffs, editor confirmation/translation behavior, and Docker installer/readiness edge cases.
- Resolved Jaxon dispatch from its callable descriptor and prevented legacy request fields from overriding a present Jaxon call.

### Security

- Added shared CSRF issuance and validation, protected state-changing core forms and destructive operations with POST tokens, kept module-owned operations reachable, and rejected state-changing GET requests.
- Added same-origin async CSRF headers and enforcement, vendored the matching Jaxon client, and required callable-specific superuser permissions instead of treating authentication as authorization.
- Parameterized request-derived SQL values and added changed-line CI enforcement against unsafe SQL interpolation.
- Centralized security outcomes in `Lotgd\SecurityLog`, with consistent categories, severity, and diagnostic correlation across the game and PHP logs.
- Hardened MoTD voting, legacy item editors, mount grants, forwarded-proxy trust, Docker secrets and file permissions, the web document boundary, and installer state persistence.

### Performance

- Released the PHP session lock before read-only async polling, cached and compressed Docker-served assets, and moved the container build to a maintained prebuilt PHP runtime.

### CI

- Moved workflow actions to Node.js 24, scoped workflow token permissions, strengthened multi-platform Docker smoke/readiness checks, and added stale base-image detection.

### Tests

- Isolated async configuration fixtures, expanded Docker security and readiness coverage, and added regression coverage for SQL binding, proxy trust, CSRF, MoTD, mount, password-migration, and async authorization behavior.

### Docs

- Expanded Docker installation, proxy, credential-rotation, backup/restore, update, resource-limit, and troubleshooting guidance; documented the navigation allowlist and deployment changes.

## [2.0.6] – 2026-04-19

### Dependencies/Tooling

- Refreshed Composer dependencies and committed vendor assets, including PHPUnit, Jaxon, Symfony polyfills, and related tooling updates.

## [2.0.5] – 2026-04-10

### Features
- Add centralized runtime hardening bootstrap so deployments get safer defaults for HTTPS detection, proxy signaling, and request-surface protections out of the box.
- Improve installer security defaults and enable stronger admin guidance via the recommendations module during first-run setup.
- Extend the charrestore module with a user-prefs-only restore option so admins can overwrite preference data without replacing full character records.

### Security
- Harden HTTPS/proxy detection by validating forwarded-proto handling paths, including `HTTP_FORWARDED_PROTO` and related trusted-header guardrails.
- Strengthen payment/IPN duplicate handling with canonical paylog resolution, idempotency checks, and safer failure behavior when canonical rows cannot be resolved.
- Continue the superuser/core SQL hardening wave by parameterizing high-risk paths across create/referers/creatures/masters/modules/paylog/payment code paths.
- Enforce and tighten the SQL `addslashes` QA baseline to block regressions back to unsafe query construction patterns.

### Bug Fixes
- Fix payment/IPN edge cases around duplicate callbacks, canonical paylog selection, and retry consistency so credits are applied exactly once.
- Resolve follow-up regressions in proxy-aware HTTPS detection and runtime hardening bootstrap behavior across mixed hosting/proxy setups.
- Correct module/object preference cache invalidation and related typing issues discovered during the SQL hardening migration wave.
- Keep navigation access-key generation stable during holiday mode so keybindings no longer depend on seasonal rendering changes.
- Fix user-account config save/load handling when optional settings are empty, preventing dropped values and inconsistent persistence.
- Cast moderated commentary timestamps to integers to avoid type-related moderation issues on timestamp handling.

### Refactor
- Migrate additional legacy SQL reads/writes to Doctrine DBAL with explicit typed bindings across superuser and core maintenance/admin flows.
- Normalize query structure in multiple admin endpoints to reduce ad-hoc SQL handling and improve long-term maintainability.

### Dependencies/Tooling
- Transition CI and release workflows to Node.js 24 in GitHub Actions.
- Raise static analysis memory defaults and tighten QA tooling heuristics to keep large security migration waves reliable in CI.
- Add a manual release `workflow_dispatch` path, increase release artifact retention, and tighten CI cache-key strategy for more reliable pipeline runs.

### Docs
- Clarify canonical payment idempotency policy and duplicate-IPN test scope for operators and contributors.
- Add/expand security review and hardening checklist guidance for repository contributors.

### Tests
- Add and extend regression coverage for runtime hardening, forwarded-proto handling, payment/IPN idempotency, and superuser endpoint SQL hardening waves.
- Strengthen SQL QA baseline tests to ensure `addslashes` enforcement remains stable as additional legacy paths are migrated.

## [2.0.4] – 2026-03-10

### Features
- Add optional two-factor authentication (TOTP) with QR/manual enrollment and a staged challenge flow during login.
- Add reCAPTCHA v3 integration for pre-login verification hardening.

### Security
- Migrate password handling to bcrypt with `password_algo` tracking and align installer/login password flows with the new helper behavior.
- Harden login and failed-attempt persistence paths against SQL injection risks and schema drift edge cases.
- Restrict public error rendering and expand security coverage around error handling and authentication flows.

### Bug Fixes
- Stabilize 2FA challenge navigation/redirect handling across repeated logins, subdirectory installs, and failed token submissions.
- Keep 2FA challenge state active across retries and normalize stored allowed-navigation data for resume flows.
- Guard invalid time preference values to prevent date argument type errors in preference handling.

## [2.0.3] – 2026-01-28

### Dependencies
- Upgrade Doctrine ORM to 3.x and Doctrine DBAL to 4.x, aligning the core stack with current Doctrine releases.

### Bug Fixes
- Adjust Doctrine bootstrap configuration to use the ORM 3 attribute driver and field declaration reporting so metadata validation matches ORM 3 expectations.
- Prefix Doctrine join tables when table prefixes are enabled, preventing mismatched table names during metadata loading.
- Normalize DBAL 4 result handling and connection setup so affected-row counts and write operations behave consistently across the legacy wrappers.
- Align mail persistence queries with the DBAL 4 execution flow to keep mailbox updates stable during upgrades.

### Docs
- Document ORM 3 attribute metadata and DBAL 4 migration guidance in the upgrade notes.

## [2.0.2] – 2025-11-27

### Bug Fixes
- Guard mount buff application on new day so characters without mounts do not trigger buff application errors.
- Initialize the output instance in the mercenary camp heal navigation to avoid rendering notices during heal flows.

## [2.0.0] – 2025-11-26
### Features
- Add asynchronous ban lookups so moderators can review affected accounts inline without leaving the list views.
- Refresh the mail popup navigation with button-style quick links and theme styling hooks for modern layouts.
- Enable zlib compression by default.
- Remove legacy settings stub and streamline cron handling.
- Expanded logging: game log entries can include account IDs, user management and module lifecycle actions, and anonymous entries show a system label.
- Account cleanup now runs inside a database transaction for safer deletions.
- Mail delivery helpers expose PHPMailer error details so admin tools can surface actionable diagnostics.
- Add "Test SMTP settings" action to `configuration.php` to send a diagnostics email.
- Introduced severity metadata and filtering support for game log entries, including database migrations and automated coverage.
- Added the Aurora Minimal Twig theme with responsive light and dark styling options.
- Restyled the installer confirmation stage to better communicate upgrade paths and requirements.
- Added example modules showcasing a forest reward encounter and a village gem shop integration.


### Refactor
- Centralize admin player lookup logic on the PlayerSearch service, extending reuse across bank transfers, mail compose flows, and donor tools.
- Migrate module installation routines to Doctrine parameter binding for activation, uninstall, and reinstall paths while keeping cache invalidation intact.
- Standardize top-level scripts to use `__DIR__` in `require` statements for safer path resolution.
- Remove redundant battle buff wrappers.
- Localized mount editor dependencies and continued migrating legacy entry points toward namespaced services.


### Docs
- Clarify the repository's expectations around adding new files to `lib/` in the contributor guidelines.
- Clarify newday cron configuration and cron job setup instructions.
- Add module hook reference documentation.
- Document contributor guidelines and static analysis in maintenance docs.
- Clarified cron job configuration details in the README and admin guide.
- Highlighted DragonPrime community resources and the successor project in the README.
- Documented Docker usage for the PHP 8.3 Apache image.

### Bug Fixes
- Parameterize ban creation, search, and removal flows so moderation tools log out affected players safely and avoid injection vectors.
- Bind parameters throughout petition submissions, news inserts, and debug logging helpers to harden persistence routines against crafted input.
- Rely on Doctrine-powered mail workflows for composing, sending, and listing messages so subject/body data stays sanitized and mailbox state remains accurate.
- Parameterize system mail lookups and inserts so notification deliveries stay sanitized when addressing account IDs.
- Guard admin search helpers by routing list, mail, and donation lookups through PlayerSearch, ensuring consistent escaping and locked-account handling.
- Stabilize asynchronous polling by parameterizing commentary refreshes and surfacing a timeout banner when sessions expire during background checks.
- Guard against missing city and theme parameters and ensure `diddamage` defaults to zero.
- Use safe array access for player name lookup and tighten module migration checks.
- Preserve the `Settings` singleton when loading extended settings or templates.
- Roll back character cleanup when skipped and log deletions only after commit.
- Add unsuspend buff wrappers and seed default navigation for new characters.
- Normalize withdraw log category to lowercase.
- Show system label for anonymous gamelog entries and record account IDs in maintenance logs.
- Show "Deleted User" placeholder when reading mail from deleted accounts instead of erroring.
- Extend the template preference cookie to one year to prevent theme resets.
- Cast equipment editor and hidden field values to strings to avoid PHP type errors on listings.
- Default the game log listing to newest-first ordering and preserve chosen sort parameters between requests.
- Hardened cron bootstrap and error handler wiring to initialize notifications safely before legacy includes.
- Resolved numerous installer upgrade edge cases, including table prefix syncing, stage gating, and migration auto-detection.
- Tightened validation across preference previews, mount editors, clan removal, referral handling, and mail replies to eliminate PHP warnings and bad input.
- Corrected malformed timestamps when reviewing pending email changes.

## [2.0.0-rc12] – 2025-09-06

### Dev / Tooling Enhancements
- Integrated **PHPStan** static analysis into the development workflow. Pulling in `phpstan/phpstan`, including configuration for Doctrine and PHPUnit extensions to ensure cleaner, more maintainable code.
- Added **Psalm** alongside PHPStan for additional static type coverage and complementary error detection.
- Enhanced CI pipeline with linting, PHPStan, Psalm, and PHPUnit; enabling pre-commit and GitHub Actions support for rapid feedback and code quality enforcement.
- Configured IDE integration (e.g., PhpStorm) to run Psalm/PHPStan on the fly, enabling real-time editor warnings and fixes. :contentReference[oaicite:0]{index=0}

### Bug Fixes & Minor Improvements
- Addressed minor issues discovered via static analyzers — cleaned up undefined variable notices, type-stability warnings, and optimized function signatures.
- Fixed legacy annotation compatibility in comments (`@psalm-` and `@phpstan-`) to avoid tool conflicts. :contentReference[oaicite:1]{index=1}

### Summary
These enhancements significantly improve code quality, developer trust, and long-term maintainability—while preserving the legacy engine compatibility.


---

## [2.0.0-rc11] – 2025-08-29
**Final release candidate for 2.0.0**

### Features
- Improved Twig template engine with caching.
- Finalized async/Ajax structure with Jaxon.
- Better admin notifications for async and LoGDnet errors.

### Bugfixes
- Final installer polish.
- Commentary and mail system stability.
- Minor LoGDnet fixes.

---

## [2.0.0-rc10] – 2025-08-25
### Features
- Admin notifications for LoGDnet/async errors (requires cache).
- Favicon handling in installer.

### Bugfixes
- DB prefix handling centralized and fixed in migrations/installer.
- Safe rollback tests in installer.
- Null/credential handling improvements in install stages.
- Logging for migration errors.

---

## [2.0.0-rc9] – 2025-08-22
### Features
- Async mail auto-refresh + incremental commentary without reload.
- Configurable async rate limiting (defaults ~1 request/sec).
- Translator placeholder hardening (`sprintf` style checks).
- LoGDnet listing guards and error handling.

### Bugfixes
- Async/Jaxon bootstrap sequence corrected.
- Commentary sanitization and pagination fixes.
- PvP mail translation now supported.
- Recipient selection and reply flow fixes in mail.
- Numerous installer polish issues resolved.

---

## [2.0.0-rc8] – 2025-08-05
### Features
- **Doctrine ORM + Migrations** integration.
- **Doctrine DBAL** used across core.
- Added `migrations/` tree with upgrade paths.
- PHP **8.3 baseline** documented.

### Refactor
- Broad PSR-4 namespacing (`Lotgd\...`).
- Composer autoload integration for game + modules.
- Strict typing introduced in many subsystems.
- Expanded `src/Lotgd/Config` structure.

---

## [2.0.0-rc6 → rc7] – July 2025
### Features
- Twig templating becomes default (classic HTML templates still supported).
- MOTD preview and UI options.
- Canonical link support.

### Bugfixes
- Commentary quote rendering tests.
- Forest fight XP calculation with floats.
- DK reset defaults corrected.
- Debug log sanitization.

---

## [1.3.2] – 2025-06-02
### Summary
- **Final 1.x line release.**
- Numerous small bugfixes across installer, gameplay, and UI.
- PHP 8 compatibility patches.
- Early Composer wiring for PHPMailer.
- Security patch for `motd.php` injection.

---

# Categories Overview

### Features
- Twig template engine with skin folders and caching.
- Async UX improvements (mail refresh, commentary updates, Jaxon).
- LoGDnet enhancements with safer listing and error logging.
- Mailing via PHPMailer (Composer-managed).
- Translation overhaul with positional placeholders and checks.
- SEO canonical links.

### Refactor / Architecture
- Composer-first, PSR-4 namespaces (`Lotgd\...`).
- Doctrine DBAL + ORM + migrations.
- PHP 8.3 baseline.
- New config structure (`src/Lotgd/Config`).
- Async code moved to dedicated directories.

### Bugfixes
- Installer hardened (stages, DB prefixes, rollback, favicon).
- Mail recipient/reply bugs resolved.
- Commentary sanitization and pagination.
- Forest XP/DK/biography/defeat translations fixed.
- Debug log and counter increments corrected.

### Security
- Safe unserialize for sessions.
- Auth guards on Ajax endpoints.
- LogdNet listing hardened.
- Ajax requests rate-limited (HTTP 429 on abuse).
- PHPMailer kept current via Composer.

### Developer Experience
- Extensive PHPUnit coverage for installer, async, translator, Doctrine.
- Migration logging and DB prefix tests.
- Improved error messages in upgrade/migrate paths.

### Breaking Changes
- Twig is default; template hooks updated.
- Namespacing and strict typing throughout.
- Doctrine migrations required; legacy upgrade first.
- Async endpoints rewritten for Jaxon.
- PHP 8.3 minimum version.

---

*👉 For step-by-step instructions, see [UPGRADING.md](UPGRADING.md).*
