# Settings Reference

Every game setting, grouped like the sections of **Game Settings** ([`configuration.php`](../configuration.php),
needs `SU_EDIT_CONFIG`). Administration tasks are described in the [Administrator Guide](AdminGuide.md).

## How settings work

- Values are stored in the `settings` table (extended texts in `settings_extended`) as strings. Booleans are `1`/`0`.
- A setting that has never been stored is written to the table with the code's default the first time the code reads it.
  Until then the form field is empty (a switch shows *No*). The **Default** column is that code default. Where the
  core reads one key with different defaults, the first read decides what is stored.
- With data caching on, the table is cached. Saving through the game clears the cache; a change made directly in the
  database shows up after the cache expires (60 seconds).
- Saving the form writes a Game Log entry (category `settings`) with the old and new value, for passwords too, and
  calls the `changesetting` hook. Renaming the village or the inn moves the players who are there.
- "`key` must be on" means the other setting has to be on as well.
- Modules have their own settings, edited from the module list (see the [Administrator Guide](AdminGuide.md#enabling-modules)).

## Game Setup

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `loginbanner` | Text under the login form | text (the label says 255 chars) | a "BETA" notice | Shown on the home page. Change it on a new server. |
| `maxonline` | Most players online | int, 0 = unlimited | 0 | When full, logins and account-validation links are refused. This applies to superusers too; e-mail validation logins pass the login check. |
| `allowcreation` | Allow new characters | bool | 1 | 0 closes `create.php` registration. |
| `serverurl` | Public base URL of the game | URL | built from the request in some places, `https://lotgd.com` or empty in others | Used in mails (validation, password reset, expiry, new-mail notices), referral links and LoGDnet. Set it before enabling any e-mail feature. The game appends a trailing `/` on some pages. |
| `emailpetitions` | Mail each new petition to `gameadminemail` | bool | 0 | Sent with PHP `mail()`, not the SMTP settings. |
| `petition_types` | Choices in the petition form | comma-separated list, no colour codes | `General` | |
| `serverlanguages` | Languages offered to players | `code,Name,code,Name,...` | `en,English,de,Deutsch,fr,Français,dk,Danish,es,Español,it,Italian` | Fills the preference and `defaultlanguage` lists. |
| `defaultlanguage` | Language for visitors with no choice of their own | one of the codes | `en` | |
| `versioncheck` | Check GitHub for new releases | bool | 1 | See [Version check](AdminGuide.md#version-check). |
| `edittitles` | DK title field visible in the user editor | bool | 1 | 0 only hides the `title` field there. |
| `forcedmotdpopup` | Open the MoTD when there is an unread one | bool | 0 | Skins with an overlay open it in the page; otherwise a popup, which browsers may block. |
| `motditems` | MoTD entries per page | int | 5 | Changing it clears the MoTD cache. |
| `ajax` | Server-wide switch for background updates (mail, commentary) | bool | 1 | Players also have their own preference. |
| `notices_poll_seconds` | Interval for new-mail and new-MoTD notices on an open page | 0–600, step 15 | 60 | 0 = only on page changes; other values below 15 count as 15. One small request per player per interval. |
| `partial_render` | Page changes swap only the changed parts | bool | 0 | Needs a Twig skin that declares regions. While a player uses it, a second click or tab on the same page is refused. |
| `partial_render_default` | Choice for players who never set the preference | bool | 1 | Applies only with `partial_render` on. |
| `guarded_actions` | Bank and similar actions as single transactions, a resubmitted form books once | bool | 0 | Needs the tables `accounts`, `action_log` and `mail` in InnoDB; otherwise the bank behaves as before. |
| `realtime_enabled` | Show new mail and transfers without a page change | bool | 0 | Needs `partial_render` for the player and the realtime tables in InnoDB. |
| `realtime_poll_seconds` | Poll interval | 5–120 | 10 | Values below 5 count as 5. |
| `realtime_retention_hours` | How long realtime events are kept | 1–168 | 24 | Old events are removed in the content cleanup. |
| `realtime_transport` | How pages get events | `poll`, `sse` | `poll` | `sse` needs a host that keeps one PHP worker per open page and does not buffer `async/stream.php`. See [RealtimeHosting.md](RealtimeHosting.md). |
| `realtime_stream_seconds` | Lifetime of one SSE stream | 20–80 | 50 | Values outside the range are clamped. |
| `realtime_stream_max` | Most SSE streams at once | int, 0 = no limit | 0 | Set below your PHP worker count; players over the limit poll. |
| `grants_enabled` | One-time link for clan officers to accept an applicant | bool | 0 | `guarded_actions` must be on; table in InnoDB. |
| `grant_ttl_hours` | How long such a link is valid | 1–720 | 168 | |
| `live_encounters` | Duels between players who are online | bool | 0 | Needs `realtime_enabled`, `grants_enabled`, `guarded_actions` and the encounter tables in InnoDB. |
| `encounter_challenge_seconds` | Time to answer a challenge | 60–600 | 120 | Clamped. |
| `duel_round_seconds` | Time for both choices in a round | 10–60 | 20 | Clamped. |
| `duel_max_rounds` | Rounds before hitpoints decide | 5–50 | 30 | Clamped. |
| `duel_announce_inn` | Post a line in the inn when a duel starts | bool | 1 | |

The **Live features** table above the form shows which of these run and what is missing.

## SMTP Mail Settings

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `gameadminemail` | Sender address of game mail; receives error, payment and petition mail | e-mail | `postmaster@localhost` or `postmaster@localhost.com`, depending on the caller | Needed for **Test SMTP settings**, which sends to it. |
| `gamemailhost` | SMTP server | host name | `localhost` | |
| `gamemailusername` | SMTP user | text | empty | |
| `gamemailpassword` | SMTP password | text | empty | **SMTP is used only when this is not empty.** Otherwise the game uses the local `sendmail` and ignores the other SMTP keys. The value is stored in plain text and is written to the Game Log when changed. |
| `gamemailsmtpauth` | Authenticate | bool | 0 | When off, `gamemailsmtpsecure` and `gamemailsmtpport` are not applied either. |
| `gamemailsmtpsecure` | Encryption | `starttls`, `tls` | `tls` | Choose **TLS**: it is PHPMailer's value for STARTTLS. The library does not recognise the value `starttls`. Implicit TLS (port 465) cannot be selected. |
| `gamemailsmtpport` | SMTP port | int | 587 | |

## Server Maintenance / Debugging

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `debug` | Collect page and hook runtimes | bool | 0 | Adds database writes on every request; use briefly. Results on `debug.php`. Does not show error details to players. |
| `expiredebug` | Days to keep runtimes | int, 0 = forever | 7 | |

## Main Page Display

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `homeskinselect` | Skin selector on the home page | bool | 1 | |
| `homecurtime` | Show the game time | bool | 1 | |
| `homenewdaytime` | Show the time to the next new day | bool | 1 | |
| `homenewestplayer` | Show the newest player | bool | 1 | |
| `defaultskin` | Skin for players without a choice | theme (`twig:aurora` ships) | the `DEFAULT_TEMPLATE` constant | A skin without regions turns partial rendering off for its users. |
| `listonlyonline` | Warrior list shows only online players | bool | 1 | With 1, the page links are offered to logged-in players only. |
| `homeonline_mode` | Which players the online list shows | 0 current online, 1 online within the login timeout, 2 online in the last X minutes | 0 | |
| `homeonline_minutes` | X for mode 2 | 1–480 | 15 | |
| `impressum` | Text about the operator (imprint) | textarea | empty | Non-empty text adds the *Imprint* link on the home page and shows it on *About*. |

## Beta Setup

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `beta` | Beta features for all players | bool | 0 | |
| `betaperplayer` | Beta flag per account | bool | 1 | The *Pavilion* link also needs a `pavilion.php` in the game directory. |

## Account Creation

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `defaultsuperuser` | Superuser flags every new account gets | bit field: Infinite Days, View Source Code, Developer, Debug Output | 0 | **Developer** gives god mode and more to every new player. Leave at 0 on a live server. |
| `newplayerstartgold` | Gold of a new character; also the base of the gold after a dragon kill | int | 50 | After a dragon kill: this value × (dragon kills + 1), capped by `maxrestartgold`. |
| `maxrestartgold` | Cap on gold after a dragon kill | int | 300 | |
| `maxrestartgems` | Cap on bonus gems after a dragon kill | int | 10 | Gems are given only when the gold cap is reached. |
| `playerchangeemail` | Players may change their address | bool | 0 | |
| `playerchangeemailauto` | Allow an unanswered change to be forced after a waiting time | bool | 0 | The player presses a button in the preferences after the time is up. |
| `playerchangeemaildays` | That waiting time | 1–30 days | 3 | |
| `validationtarget` | Which address gets the confirmation link | 0 old, 1 new | 0 | Used only with `requirevalidemail`. |
| `requireemail` | An address is required | bool | 0 | |
| `requirevalidemail` | The address must be confirmed | bool | 0 | Saving it turns `requireemail` on. Needs working mail **and non-empty** [verification texts](#extended-settings-mail-texts). |
| `blockdupeemail` | One account per address | bool | 0 | Works only while `requireemail` is on. Turn that on yourself: saving this setting switches no other one on. |
| `passwordminlength` | Shortest new password | 4–64 | 8 | Applies when a password is set; existing ones keep working. Values below 4 count as 4. |
| `spaceinname` | Spaces allowed in names | bool | 0 | |
| `allowoddadminrenames` | The user editor accepts names with any character | bool | 0 | |
| `selfdelete` | Players may delete their character | bool | 0 | Button in the preferences, only while alive. |

## Commentary/Chat

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `soap` | Bad-word filter and splitting of very long words | bool | 1 | Words are edited on `badword.php`. |
| `maxcolors` | Colour changes per comment | 5–40 | 10 | Further colour codes are removed. |
| `postinglimit` | One player may write at most half of a section's recent lines | bool | 1 | Superusers with grotto access are exempt. |
| `chatlinelength` | Width of the chat input field | 5–500 | 40 | |
| `maxchars` | Longest chat line | 50–500 | 200 | The `commentary` table limits the stored length. |
| `moderateexcludes` | Sections left out of the moderation overview | comma-separated section names (SQL `LIKE` patterns) | empty | |

## Text formatting

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `formatting_commentary` | Bold/italic (`` `b ``, `` `i ``) in chat | bool | 0 | When off the codes show as text. |
| `formatting_bio` | ... in bios | bool | 0 | |
| `formatting_mail` | ... in mail | bool | 1 | |
| `formatting_clan` | ... in clan message of the day and description | bool | 1 | |
| `commentary_emoji` | Emoji in chat | 0 keep, 1 remove pictographs, 2 remove all Unicode emoji | 0 | |

## Place names and People names

| Key | Meaning | Default | Effect / pitfall |
| --- | --- | --- | --- |
| `villagename` | Main village | the `LOCATION_FIELDS` constant | Saving a new name moves players who are there. |
| `innname` | Inn | the `LOCATION_INN` constant | Same. |
| `barkeep` | Barkeeper | `` `tCedrik `` | |
| `barmaid` | Barmaid | `` `%Violet `` | |
| `bard` | Bard | `` `^Seth `` | |
| `clanregistrar` | Clan registrar | `` `%Karissa `` | |
| `deathoverlord` | Lord of the graveyard | `` `$Ramius `` | |

All are free text and may contain colour codes.

## SU titles

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `enable_chat_tags` | Tags before staff names in chat | bool | 1 | |
| `chat_tag_megauser` | Tag for megausers | text | `[ADMIN]` | A megauser gets only this tag. |
| `chat_tag_gm` | Tag for `SU_IS_GAMEMASTER` | text | `[GM]` | |
| `chat_tag_mod` | Tag for `SU_EDIT_COMMENTS` | text | `[MOD]` | A GM who also moderates gets both. |

## Referral Settings

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `refereraward` | Donation points for a referral | int | 25 | Paid once per referred account. |
| `referminlevel` | Level the referred player must reach | int | 4 | A dragon kill also qualifies. Checked on level-up. |

## Random events

| Key | Where | Values | Default |
| --- | --- | --- | --- |
| `forestchance` | Forest special events | 0–100 % | 15 |
| `villagechance` | Village | 0–100 % | 0 |
| `innchance` | Inn | 0–100 % | 0 |
| `gravechance` | Graveyard | 0–100 % | 0 |
| `gardenchance` | Gardens | 0–100 % | 0 |

The events come from modules; without modules for a place nothing happens there.

## Paypal and Donations

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `dpointspercurrencyunit` | Donation points per currency unit | int | 100 | Used for automatic PayPal credits. |
| `paypalemail` | Your PayPal account | e-mail | empty | Adds the site's donate button; incoming payments must be addressed to it. |
| `paypalcurrency` | Currency code | e.g. `USD`, `EUR` | `USD` | |
| `paypalcountry-code` | Language of the PayPal page | country code from the list | `US` | |
| `paypaltext` | Item name on the PayPal page; the player name is appended | text | `Legend of the Green Dragon Site Donation from` | |

## General Combat

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `autofight` | Buttons to fight 5 or 10 rounds | bool | 0 | |
| `autofightfull` | "Until the end" button | 0 never, 1 always, 2 only when fleeing is not allowed | 0 | Only with `autofight`. |

## Training & Levelling

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `automaster` | Masters seek out players who have enough experience but did not challenge | bool | 1 | |
| `multimaster` | Several level gains per game day | bool | 1 | |
| `displaymasternews` | News entry for a won master fight | bool | 1 | |
| `maxlevel` | Highest level; the dragon appears here | int | 15 | Add masters for each level (`masters.php`). Some PvP rules use level 15 directly. |
| `exp-array` | Experience needed per level | comma-separated numbers | `100,400,1002,1912,3140,4707,6641,8985,11795,15143,19121,23840,29437,36071,43930` | If shorter than `maxlevel`, each missing level is the previous value × 1.3 (the form note says 20 %). Dragon kills raise all values. Changing it clears the cached tables. |

## Clans

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `allowclans` | Clan system | bool | 1 | |
| `goldtostartclan` | Gold to found a clan | int | 10000 | |
| `gemstostartclan` | Gems to found a clan | int | 15 | |
| `officermoderate` | Moderators who are officers may moderate their own clan hall | bool | 0 | Only matters without `SU_MODERATE_CLANS`. |
| `clannamesanitize` | Strip all but letters, spaces, `'` and `-` from new clan names | bool | 0 | |
| `clanshortnamesanitize` | Letters only in the short name | bool | 0 | |
| `clanshortnamelength` | Longest short name | int (max 20) | 5 | |

## New Days

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `daysperday` | Game days per real day | 1–24 | 4 (two help pages fall back to 2) | Changing it shifts the game clock. |
| `specialtybonus` | Extra daily specialty uses | 0–5 | 1 | Read by the specialty modules. |
| `newdaycron` | Run the daily server maintenance from cron only | bool | 0 | With 1 you must run `cron.php` with bit 1, or no server new day happens. See [Cron](AdminGuide.md#cron-and-background-tasks). |
| `resurrectionturns` | Forest fights gained or lost after a resurrection | `-6`, `3` or a percentage such as `-50%` | -6 | Never takes more than the day's turns. |
| `startweapon` | Weapon after a dragon kill | text | `Fists` | |
| `startarmor` | Armor after a dragon kill | text | `T-Shirt` | |

## Forest

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `turns` | Forest fights per day | 5–30 | 10 | Dragon-point bonuses are added. |
| `forestcreaturebar` | Creature health display for players without a choice | 0 text, 1 bar, 2 both | 0 | |
| `dropmingold` | Creatures drop a quarter to three quarters of their gold | bool | 0 | Off: anything from 0 to the maximum. |
| `suicide` | "Search Suicidally" | bool | 0 | |
| `suicidedk` | Dragon kills needed for it | int | 10 | |
| `forestpowerattackchance` | A power attack in one of N rounds | 0–100, 0 = none | 10 | Never against level 1. |
| `forestpowerattackmulti` | Power attack multiplier | 1–10 | 3 | |
| `forestgemchance` | A gem in one of N wins | 10–100 | 25 | Not at `maxlevel`. |
| `disablebonuses` | Creatures that were strengthened for the player's dragon kills give more gold and experience | bool | 1 | 1 = bonus on, despite the key name. |
| `forestexploss` | Percent of experience lost on death | 10–100 | 10 | Gold on hand is always lost. |

## Graveyard

| Key | Meaning | Values | Default |
| --- | --- | --- | --- |
| `resurrectioncost` | Favor a resurrection costs | int | 100 |

## Multiple Enemies

Multi-fights apply to forest searches from `multifightdk` dragon kills on. The number of enemies is a random value
between `multibasemin` and `multibasemax`, adjusted by the search type, and never above the player's level.

| Key | Meaning | Values | Default |
| --- | --- | --- | --- |
| `multifightdk` | Dragon kills from which several enemies can attack | 8–50 | 10 |
| `multichance` | Chance of it | 0–100 % | 25 |
| `allowpackmonsters` | Sometimes (1 in 6) a multi-fight is one creature several times | bool | 0 |
| `multicategory` | Enemies must be of different categories | bool | 0 (**no effect**: the grouping is commented out in `forest.php`) |
| `addexp` | Extra experience percent per additional enemy | 0–15 | 5 |
| `instantexp` | Experience as soon as each enemy falls | bool | 0 |
| `maxattacks` | Enemies attacking per round | 1–10 | 4 |
| `multibasemin` / `multibasemax` | Base number | 0–50 | 2 / 3 |
| `multislummin` / `multislummax` | Subtracted when slumming | 0–50 | 0 / (**`multislummax` is not read**: the code uses `multibasemax` as the upper bound) |
| `multithrillmin` / `multithrillmax` | Added when thrill seeking | 0–50 | 1 / 2 |
| `multisuimin` / `multisuimax` | Added when searching suicidally | 0–50 | 2 / 4 |

## Stables

| Key | Meaning | Values | Default |
| --- | --- | --- | --- |
| `allowfeed` | Mounts can be fed at the stables | bool | 0 |

## Companions/Mercenaries

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `enablecompanions` | Companions and the mercenary camp | bool | 1 | |
| `companionsallowed` | Companions per player | int | 1 | Modules may change it per player. |
| `companionslevelup` | Companions gain strength when the player levels | bool | 1 | |

## Bank Settings

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `moneydecimalpoint` | Decimal separator | one character | `.` | |
| `moneythousandssep` | Thousands separator | one character | `,` | |
| `fightsforinterest` | Most unused forest fights that still earn interest | 0–10 | 4 | Does not apply to debts. |
| `maxinterest` | Highest interest rate | 5–10 % | 10 | Each new day picks a rate between the two. |
| `mininterest` | Lowest interest rate | 0–5 % | 1 | |
| `maxgoldforinterest` | No interest from this balance on | int, 0 = no limit | 100000 | |
| `debtfloor` | Lowest balance interest can push a debt to | negative int | -50000 | |
| `borrowperlevel` | Loan limit per level | 5–200 (0 removes the loan links) | 20 | |
| `allowgoldtransfer` | Transfers between players | bool | 1 | |
| `transferperlevel` | Most one transfer may give, per recipient level | 5–100 | 25 | |
| `mintransferlev` | Level needed to transfer (players with a dragon kill always may) | 1–5 | 3 | |
| `transferreceive` | Transfers a player may receive per day | 0–5 | 3 | |
| `maxtransferout` | Most a player may send per day, per own level | 5–100 | 25 | |
| `innfee` | Surcharge for paying the inn room from the bank | number or percentage such as `5%` | `5%` | |

## Mail Settings

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `mailsizelimit` | Longest message | int (characters) | 1024 | Longer text is cut. |
| `inboxlimit` | Messages per inbox | int | 50 | A full inbox refuses new mail from players. |
| `oldmail` | Delete messages older than (days) | int | 14 | There is no "keep forever" value: 0 deletes all mail at the next cleanup. |
| `superuseryommessage` | Notice shown when writing to staff | textarea | a standard warning about asking for gold or items | |
| `onlyunreadmails` | Only unread mail counts toward `inboxlimit` | bool | 1 | |

## PvP

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `pvp` | Player versus player | bool | 1 | |
| `pvptimeout` | Seconds a player is safe after being attacked | int | 600 | |
| `pvpday` | Player fights per day | 1–30 | 3 | |
| `pvpdragonoptout` | Do not flag a player for PvP right after a dragon kill | bool | 0 | |
| `pvprange` | Level range | -1–15 | 2 | With value N the targets are level `own-N+1` to `own+N`. **0 allows nobody** (the form note says otherwise). -1 removes the filter in the PvP list, but duel challenges are then always refused. |
| `pvpimmunity` | New players are safe for this many game days | 1–5 | 5 | Also needs 0 dragon kills, no own attack and experience up to `pvpminexp`. |
| `pvpminexp` | Experience limit of that protection | int | 1500 | |
| `pvpattgain` | Winning attacker gets this % of the victim's experience | 0.25–20 | 10 | |
| `pvpattlose` | Losing attacker loses this % of own experience | 0.25–20 | 15 | |
| `pvpdefgain` | Winning defender gets this % of the attacker's experience | 0.25–20 | 10 | |
| `pvpdeflose` | Losing defender loses this % of experience | 0.25–20 | 5 | |
| `pvphardlimit` | Cap the experience gained | bool | 0 | |
| `pvphardlimitamount` | The cap | int | 15000 | |

## Content Expiration

The cleanups run with the daily maintenance (or `cron.php`, bits 4 and 8). Accounts with `SU_NEVER_EXPIRE`, or with
a flag that hides them from the Hall of Fame, never expire.

| Key | Meaning | Default | Effect / pitfall |
| --- | --- | --- | --- |
| `expirecontent` | Days to keep comments, news and the moderation archive; 0 = forever | 180 | Also the age limit for referrer rows: with 0, opening `referers.php` deletes them all. |
| `expiredebuglog` | Days to keep the character debug log; 0 = forever | 18 | |
| `expirefaillog` | Days to keep failed logins; 0 = forever | 1 | |
| `expiregamelog` | Days to keep the Game Log; 0 = forever | 30 | |
| `expiretrashacct` | Delete never-played accounts (level 1, under 10 experience, no dragon kill) after this many idle days plus one; 0 = never | 1 | |
| `expirenewacct` | Delete level-1 accounts without a dragon kill after this many idle days; 0 = never | 10 | |
| `expireoldacct` | Delete any account after this many idle days; 0 = never | 45 | |
| `expirenotificationdays` | Intended: days before expiry to send the warning mail | none | **Not read.** The code uses the key `notifydaysbeforedeletion` (default 5), which has no form field. The notice goes out `expireoldacct` minus that many days after the last visit, and also when `expireoldacct` is 0. |
| `LOGINTIMEOUT` | Seconds without activity before a player counts as logged out | 900 | |

## High Load Optimization

These three are read-only here. Their values come from `dbconnect.php`, not from the settings table.

| Key | Meaning |
| --- | --- |
| `usedatacache` | File cache on (`DB_USEDATACACHE`) |
| `datacachepath` | Cache directory (`DB_DATACACHEPATH`, else the system temp directory). Keep it outside the web root: it holds settings including the mail password. |
| `databasetype` | Database driver shown for information |

## LoGDnet Setup

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `logdnet` | Register with the LoGDnet server list | bool | 0 | Sends server URL, description, admin address, language and account count. |
| `serverdesc` | Server description | text (75) | `Another LoGD Server` | Also used by some modules. |
| `meta_description` | HTML meta description | text | `A browser game using the Legend of the Green Dragon Engine` | |
| `logdnetserver` | Master server | URL | `http://lotgd.net/` in the page footer, `http://logdnet.logd.com/` on `logdnet.php` | Set it explicitly if you use LoGDnet. |
| `logdnet_error_notify` | Mail errors from LoGDnet data through error notification | bool | 1 | |
| `curltimeout` | Timeout for outgoing requests | 1–10 s | 5 | |

## Game day Setup

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `gametime` | Format of the displayed game time | PHP `date()` format | `g:i a` | |
| `gameoffsetseconds` | Shifts the moment of the new day | choice list | 0 | |
| `dayduration`, `curgametime`, `curservertime`, `lastnewday`, `nextnewday` | Calculated information | read-only | | |

## Translation & Language Setup

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `enabletranslation` | Translation engine | bool | 1 | |
| `cachetranslations` | Cache translations | bool | 1 | Needs data caching; cached for 600 seconds. |
| `permacollect` | Always record untranslated texts | bool | 0 | Overrides `tl_maxallowed`. |
| `collecttexts` | Whether texts are recorded now | read-only | | Set by the game. |
| `tl_maxallowed` | Record texts while at most this many players are online | int, 0 = never | 0 | |
| `charset` | Character set | read-only | `UTF-8` | Forced back to UTF-8. |

See the [Translations guide](TranslationsGuide.md).

## Error Notification

| Key | Meaning | Values | Default | Effect / pitfall |
| --- | --- | --- | --- | --- |
| `show_notices` | Show PHP notices | bool | 0 | Only to accounts with `SU_SHOW_PHPNOTICE`. |
| `show_error_details` | Show error messages, files and backtraces to everyone | bool | 0 | Leave off on a live server. Megausers always see them. |
| `notify_on_warn` | Mail on PHP warnings | bool | 0 | |
| `notify_on_error` | Mail on PHP errors | bool | 0 | |
| `notify_address` | Recipients, separated by `;` | text | empty, then `gameadminemail` | |
| `notify_every` | Minutes between mails for the same error | int | 30 | The throttle is kept in the data cache. |

## Miscellaneous Settings

| Key | Meaning | Values | Default |
| --- | --- | --- | --- |
| `allowspecialswitch` | The barkeeper offers to change the specialty | bool | 1 |
| `maxlistsize` | Most results of a warrior list search | int | 100 |

## Extended settings (mail texts)

*Game Settings → Extended settings*, stored in `settings_extended`. **They start empty**: the English texts in
`src/Lotgd/Config/settings_extended.php` are not loaded into the table. Copy them (or write your own) before you
turn on `requirevalidemail` or rely on password reset, expiry or new-mail messages. Plain text, no colour codes.

| Keys (subject / text) | Sent when | Placeholders that are replaced |
| --- | --- | --- |
| `verificationmailsubject` / `verificationmailtext` | A new account must confirm its address | `{login}`, `{acctid}`, `{emailaddress}`, `{gameurl}` (`serverurl` + `/create.php`), `{validationid}` (required) |
| `forgottenpasswordmailsubject` / `forgottenpasswordmailtext` | A password reset is requested | `{login}`, `{acctid}`, `{emailaddress}`, `{gameurl}`, `{requester_ip}` (lower case, although the form note says `{requester_IP}`), `{forgottenid}` (required) |
| `expirationnoticesubject` / `expirationnoticetext` | An account is about to expire | In the text only: `{charname}` (the form note says `{charactername}`, which is not replaced) and `{server}`. Sent as HTML; `` `n `` is not converted. |
| `notificationmailsubject` / `notificationmailtext` | A player received mail and wants to be told | `{subject}`, `{body}`, `{sendername}`, `{receivername}`, `{gameurl}` |

The links in the default texts are `{gameurl}?op=val&id={validationid}` and `{gameurl}?op=forgotval&id={forgottenid}`.

## Settings without a form field

Read by the code but not listed in Game Settings. They can only be changed in the database (for example with
[Raw SQL](AdminGuide.md#raw-sql-and-php)).

| Key | Meaning | Default |
| --- | --- | --- |
| `notifydaysbeforedeletion` | See `expirenotificationdays` | 5 |
| `gravefightsperday` | Graveyard fights per day | 10 |
| `hauntcost` | Read by the graveyard page but not used; haunting is set up in the `graveyard_haunt` module | 25 |
| `newsperpage` | News entries per page | 50 |
| `servername` | Game name in the SMTP test mail | `Legend of the Green Dragon` |
| `dictionary` | Word list of the `spell()` helper | `/usr/share/dict/words` |

## Values the game writes itself: do not edit

| Key | Content | Why not |
| --- | --- | --- |
| `installer_version`, `schema_migration`, `schema_upgrade_failed_at` | Installed version and schema state | A wrong value triggers or blocks the upgrade. |
| `newdaySemaphore` | Time of the last server new day | Changing it can run the daily maintenance again or skip it. |
| `game_epoch` | Start of the game calendar (stored on first use) | Changing it shifts game dates. |
| `lastdboptimize` | Last table optimisation | |
| `last_char_expire` | Last account expiry run (at most every 23 hours) | Reset it only to force a run. |
| `OnlineCount`, `OnlineCountLast` | Cached number of players online | |
| `newestplayer` | Account id shown as newest player | |
| `collecttexts` | See above | Overwritten automatically. |
| `versioncheck_release` | Cached answer of the version check | |
| `charset` | Always `UTF-8` | |
| `twofactorauth_key_material` | Written by the `twofactorauth` module | **Secret.** Changing or losing it breaks the two-factor secrets already stored. Include it in backups. |

Modules may store further keys of their own.
