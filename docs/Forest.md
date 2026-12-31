# Forest Namespace

Forest play is spread over three places: the page `forest.php` (search, fights, events), the class `\Lotgd\Forest` (the forest menu) and `\Lotgd\Forest\Outcomes` in `src/Lotgd/Forest/` (rewards, defeat, creature buffs).

## Outcomes

`Outcomes` has three static methods. The legacy functions `forestvictory()`, `forestdefeat()` and `buffbadguy()` in `lib/forestoutcomes.php` call them.

### `victory(array $enemies, bool|string $denyflawless = false): void`

Call it after `battle.php` reports a win: it reads `$options['experience']` and `$options['experiencegained']`, which the battle fills. Each enemy needs `creaturename`, `creaturegold`, `creatureexp`, `creaturelevel`.

- **Gold:** for each creature a random amount from 0 to `creaturegold` (with `dropmingold`: a quarter to three quarters). The reward is a random value between the average and the sum of these.
- **Gem:** one chance in `forestgemchance` (default 25, changeable by hook `alter-gemchance`), only below `maxlevel`.
- **Experience:** the average `creatureexp` plus an average bonus or penalty for the level difference (25 % per level); with several enemies the bonus also gets `dragonkills × level / count`. A positive bonus grows by `addexp` percent (default 5) per extra enemy. The total is not below 1 after a penalty. With `instantexp` the experience was already given during the fight, and only the difference is added.
- **Flawless fight** (no enemy did damage): an extra turn if the player's level is at most the highest creature level (plus 0.5 per extra enemy). A string in `$denyflawless`, or an enemy's `denyflawless`, is shown instead.
- A player at 0 hit points is left with 1.

```php
// after require 'battle.php' in a page that ran the fight
if ($victory) {
    Lotgd\Forest\Outcomes::victory($newenemies, $options['denyflawless'] ?? false);
} elseif ($defeat) {
    Lotgd\Forest\Outcomes::defeat($newenemies);
}
```

### `defeat(array $enemies, string $where = 'in the forest'): void`

Adds a news entry (death message, possibly with taunt), sets the player to dead with 0 gold and 0 hit points, takes `forestexploss` percent (default 10) of experience, adds the "Daily news" link and **ends the request** with `Footer::pageFooter()`. The `forestdefeat()` wrapper also accepts `$where` as a `sprintf` array.

### `buffBadguy(array $badguy): array`

Adjusts a creature before the fight. `creatureexp` varies by up to 10 %. A number of points based on `PlayerFunctions::getPlayerDragonKillmod(true)` and the dragon kills is spread at random over attack, defense and health (5 health per point). If `disablebonuses` is true (default), gold and experience are raised for those points; despite its name, a true value enables the bonus. Then the hooks `creatureencounter` and `buffbadguy` can change the array.

### Interaction With Modules

`victory()` calls the hook `alter-gemchance`; `buffBadguy()` calls `creatureencounter` and `buffbadguy`; `defeat()` has no hook of its own. The experience per creature can be changed with `forest-victory-xp`, called by `battle.php` when `instantexp` is on. See [Hooks.md](Hooks.md).

## Forest Wrapper

```php
Lotgd\Forest::forest(bool $noshowmessage = false): void
```

Draws the forest menu and, unless `$noshowmessage` is true, the description. It does not search or fight. The legacy function is `forest()` in `lib/forest.php`.

| Headline | Link | Shown when |
| --- | --- | --- |
| Navigation | Return to the village (`VillageNav`) | always |
| Heal | Healer's Hut (`healer.php`) | always |
| Fight | Look for Something to Kill (`forest.php?op=search`) | always |
| Fight | Go Slumming (`type=slum`) | level above 1 |
| Fight | Go Thrillseeking (`type=thrill`) | always |
| Fight | Search Suicidally (`type=suicide`) | setting `suicide` on and dragon kills ≥ `suicidedk` (10) |
| Other | Seek Out the Green Dragon (`op=dragon`) | level ≥ `maxlevel` (15), dragon not yet seen, and the location is a key of the `validforestloc` hook result (or the result is empty) |

Hooks, in order: `validforestloc` (only for the dragon link), `forest-desc` (only with the description), `forest`. Developers (`SU_DEVELOPER`) also see the list of forest events with links to trigger them.

## Entry Points

`forest.php` handles these steps:

1. `Events::handleEvent('forest')` continues a pending special event (`specialinc` = `module:<name>`). If the event leaves links, the page ends there.
2. `op=run`: one chance in three to flee; otherwise the fight continues.
3. `op=dragon`: cave text, links "Run away like a baby" and "Enter the cave" (`dragon.php`); sets `seendragon`.
4. `op=search`: see below.
5. `op=fight`, `run`, `newtarget`: includes `battle.php`, then `victory()`, `defeat()` or the fight menu.
6. With no `op` left: hook `forest_enter`, then `Forest::forest()`.

`healer.php` also calls `Forest::forest(true)`, and the `cities` module uses `Outcomes`.

### Searching

1. `DateTime::checkDay()`; with no turns left the player is told so.
2. Hooks `forestsearch` and `soberup` (`soberval` 0.9).
3. With probability `forestchance` percent (default 15) a module event is drawn (see [Special events](#special-events)). If one runs, no turn is used; if it leaves no links, the forest menu is shown again.
4. Otherwise hook `forestsearch_noevent`, one turn is used, and creatures are chosen.

**Level.** In one third of searches the level may shift: +1 with a chance of 1 in 5, −1 with 1 in 3. `slum` subtracts 1, `thrill` adds 1, `suicide` adds 1 (levels 1–7), 2 (8–13) or 1 (14 and above).

**Number of creatures.** One, unless dragon kills ≥ `multifightdk` (10) and a `multichance` percent (25) roll succeeds. Then the count is random between `multibasemin` (2) and `multibasemax` (3), adjusted by search type: `slum` subtracts a random value between `multislummin` and `multibasemax` (`multislummax` is not read), `thrill` adds `multithrillmin`–`multithrillmax` (1–2), `suicide` adds `multisuimin`–`multisuimax` (2–4). The count is capped at the player's level, and the range of creature levels widens downwards (and sometimes upwards).

**Creatures.** Random rows of `creatures` with `forest = 1` in the level range. With `allowpackmonsters`, a group has a one in six chance to be copies of one creature. Without a matching row, the player fights an evil doppelganger of their own character (not buffed). Creatures are passed through `buffBadguy()`; a single or mixed group also loads `scripts/<creatureaiscript>.php` if that file exists.

**Search type rewards.** `thrill`: +10 % experience and gold. `suicide`: +25 % experience and gold; attack, defense and health × 1.25 (× 1.65 from level 14), and a name prefix such as "Elite".

The enemies are offered to the hook `forestfight-start` (`['enemies' => …, 'options' => ['type' => 'forest']]`) and stored in `badguy`. An `auto` parameter in the search link starts the first round at once.

### Special events

A module registers an event with `module_addeventhook('forest', 'return 100;')`; the code returns a chance from 0 to 100. After the `forestchance` roll, `Modules::moduleEvents()` weights the events by their chances (an event never gets more than its own raw chance, so sometimes none runs; the hook `collect-events` can change the list) and calls `<module>_runevent('forest', 'forest.php?')`, followed by the hook `runevent_<module>`. An event that needs more steps sets `$session['user']['specialinc'] = 'module:<name>'`.

## Settings Used

| Setting | Default in code | Effect |
| --- | --- | --- |
| `turns` | – | Forest fights per day. |
| `forestchance` | 15 | Percent chance of a special event. |
| `suicide` / `suicidedk` | 0 / 10 | Suicide search. |
| `maxlevel` | 15 | Dragon link; no gems at this level. |
| `multifightdk` / `multichance` | 10 / 25 | Multiple enemies. |
| `multibasemin`, `multibasemax`, `multislummin`, `multithrillmin`, `multithrillmax`, `multisuimin`, `multisuimax` | 2, 3, 0, 1, 2, 2, 4 | Group size. `multislummax` exists but is not read. |
| `allowpackmonsters` | 0 | Packs of one creature. |
| `dropmingold` | 0 | Minimum gold drop. |
| `forestgemchance` | 25 | Gem odds (1 in X). |
| `instantexp` / `addexp` | false / 5 | Experience handling in group fights. |
| `disablebonuses` | 1 | Gold/experience bonus for buffed creatures. |
| `forestexploss` | 10 | Experience lost on defeat (percent). |
