# Translation System Guide

This guide explains how to work with the Legend of the Green Dragon (LotGD) translation engine.
It provides detailed instructions for translators, administrators, and developers.
Newcomers should start with the quickstart and then explore the specialised chapters.

## Introduction

LotGD stores nearly all player-facing text in the database so it can be translated at runtime.
Every translatable phrase belongs to a *namespace* (also called a schema).
When outputting text the engine searches the `translations` table for the phrase in the
current language and namespace.
If no match exists the original English text is shown and, when collection is enabled,
the text is written to the `untranslated` table for later review.

The language of a request is the player's `language` preference, else the `language` cookie,
else the setting `defaultlanguage`. Everything but letters is stripped from it.

### Core Components

- **Namespaces** – isolate phrases by page or module. Use `tlschema('page-name')` to switch.
- **translate()** – looks up a phrase in the current namespace.
- **translatorlounge.php** – a chat room for translators with a link to `untranslated.php`.
- **translatortool.php** – popup to add, change or delete one translation.
- **untranslated.php** – list of phrases still lacking a translation.

## Quickstart for New Translators

1. **Enable collection**
   - In the game settings, turn on "Permanently collect untranslated texts", or set the player
     limit below which texts are collected (see [Configuration](#configuration)).
   - Browse the site; missing strings are stored in the `untranslated` table.
2. **Gain translator access**
   - An administrator opens your account in the user editor, grants "Enable Translation Tool"
     (`SU_IS_TRANSLATOR`) and enters your languages in "Allowed languages to translate"
     (comma-separated codes, for example `de,fr`; default `en`).
   - Set your own language preference to one of those languages.
3. **Translate strings**
   - While you browse, a small **T** link appears next to translatable text (highlighted if it
     has no translation yet). It opens `translatortool.php` for that string: enter the
     translation and choose *Save & Close* or *Save No Close* (which goes on to the list of
     translations in that namespace).
4. **Review unknown entries**
   - `untranslated.php` (superuser grotto, *Untranslated Texts*) shows one random collected
     phrase in your language; save a translation or skip it. *Translate by Namespace* lists all
     collected phrases of a namespace. A saved translation is moved into `translations` and
     removed from `untranslated`. The page has no delete button for unwanted rows.

Both pages require the translator flag. `untranslated.php` also requires that your language
preference is one of your allowed languages; without that no **T** links appear either.

Example workflow:
```bash
# collect text by browsing the game
# then translate
https://example.com/untranslated.php
```

## Administrator Guide

Administrators control global translation behaviour and manage translators.

### Configuration
The settings are edited in the game settings (`configuration.php` in the game), not in a file:

| Setting | Meaning | Default |
|---|---|---|
| `serverlanguages` | languages offered, as `code,Name` pairs | `en,English,fr,Francais,dk,Danish,de,Deutsch,es,Espanol,it,Italian` (as installed) |
| `defaultlanguage` | language of players without a choice | `en` |
| `enabletranslation` | switches the translation engine on or off | on |
| `cachetranslations` | keep each namespace's translations in the data cache for 10 minutes (needs the data cache) | the code treats it as on until it is set |
| `permacollect` | always collect untranslated texts | off |
| `tl_maxallowed` | collect while no more than this many players are online; 0 never collects | 0 |
| `collecttexts` | current state, shown read-only | set by the game |

`Translator::translatorCheckCollectTexts()` sets `collecttexts` when a player logs in or out,
from `permacollect`, `tl_maxallowed` and the online count. A changed setting takes effect at the
next login or logout.

### Managing Translators
- Grant the translator flag ("Enable Translation Tool") and the allowed languages in the user
  editor.
- The core has no per-namespace permissions. The Translation Wizard module can restrict some of
  its functions to chosen accounts.

### Database Maintenance
- Back up translation tables regularly (add your table prefix to the names, if you use one):
  ```bash
  mysqldump -u lotgd -p lotgd translations untranslated > translations_backup.sql
  ```
- Remove orphaned namespaces or obsolete languages to keep lookups fast.
- When restoring from backup ensure the character set matches the game configuration
  (UTF‑8 is recommended).

### Optional Bulk Tools
- Administrators can install the `translationwizard` module for mass updates.
  It adds search+edit and search+replace utilities and surfaces untranslated
  entries without needing a raw SQL dump. See
  [Translation Wizard Module](#translation-wizard-module) for details.

## Developer Guide

Developers integrate the translation engine directly in PHP code.

### Basic API
```php
// Switch to the "inn" namespace
tlschema('inn');
// output() translates its format string, then fills in the values
output("`@Welcome, %s!`0", $name);
// translate() only returns the translation; print it without translating again
$greeting = translate('Welcome, traveller!');
output_notl("`@%s`0", $greeting);
// Return to the previous namespace
tlschema();
```
- Use `translate($string, $namespace)` when you do not want to change the global namespace.
- Place variables with `%s` or `%d` and pass them through `sprintf` or `output()` to keep word
  order flexible.

The functions above are wrappers around `Lotgd\Translator` (`lib/translator.php`), which core
code calls directly:

| Method (wrapper) | Result |
|---|---|
| `translate(string\|array $text, $namespace = false)` (`translate`) | the translation, or `$text` if there is none; arrays are translated element by element |
| `translateInline($text, $namespace = false)` (`translate_inline`) | as `translate()`, and prints the translator's **T** link |
| `tl(string $text)` (`tl`) | the **T** link followed by the translation |
| `sprintfTranslate($format, ...$args)` (`sprintf_translate`) | translates the format, then fills it in; array arguments are translated the same way; `true, 'namespace'` before the format selects a namespace |
| `translateMail($message, $toAccountId = 0)` (`translate_mail`) | translates in namespace `mail` in the recipient's language |
| `tlschema($namespace)` / `tlschema()` (`tlschema`) | push a namespace / return to the previous one |
| `translateLoadNamespace($namespace, $language = false)` (`translate_loadnamespace`) | all translations of a namespace as `original => translation` |
| `enableTranslation(bool $enable = true)` (`enable_translation`) | switch translation on or off for the rest of the request |

`output()` and `addnav()` translate their text; `output_notl()` does not. The namespace
`notranslate` disables lookup and collection.

### Namespaces
- Without `tlschema()` the namespace is the request's address, for example `village.php` or
  `runmodule.php?module=mymod`. A lookup matches both the full address and the page name
  without the query string, so a translation stored for `village.php` applies to all its views.
- Namespaces are cut to 200 characters; quotes, backticks and `;` are removed from them.
- Module hooks and `runmodule.php` run in the namespace `module-<modulename>`.
- Use lowercase identifiers separated by hyphens such as `forest-combat` or `module-market`
  for namespaces of your own.
- Wrap blocks of output with `tlschema()` when changing namespace temporarily.

### Collecting Strings During Development
- Enable text collection and exercise all code paths. Check `untranslated.php` to verify that
  all phrases appear with the expected namespace. Texts are collected for whatever language the
  request uses, English included, if it has no entry for the phrase.

### Module Internationalisation Checklist
- The namespace is `module-<modulename>` by itself; call `tlschema()` only for a different one.
- Print user-facing text with `output()` or pass it through `translate()`.
- Use `@` colour codes inside strings; translators can adjust colours if needed.
- Provide default English text that is concise and context aware.
- If your module adds superuser pages, ensure they also use namespaces so translators can
  localise the admin interface.

## Translation Wizard Module

The optional `translationwizard` module is a helper for mass translation by
translators, for those who want an in-game interface instead of working with
SQL dumps. It is not part of the core; it comes from the separate module
collection (`systems/translationwizard`).

### Features
- **Search + edit** existing translations across namespaces.
- **Search + replace** to update terminology in bulk.
- Review unresolved entries from the `untranslated` table and other
  housekeeping tools.

### Workflow
1. **Install** – copy `translationwizard.php` and the directory `translationwizard/` into the
   `modules/` directory.
2. **Activate** – install and activate it in the module manager. Translators then find
   *Translation Wizard* in the superuser grotto. Installing creates the table
   `temp_translations`; uninstalling drops it.
3. **Use the wizard** – choose a language and perform search/replace,
   edit strings, or step through untranslated phrases.
4. **Cleanup** – deactivate or remove the module after completing the batch.

Module settings: `blocktrans` (hide *Untranslated Texts* in the grotto), `query`, `page`
(results per page, 20), `restricted` and `blockedaccounts` (account IDs that get no wizard
link), `autoscan` (collect a module's texts when it is installed), `translationdelete` (offer to
delete translations when a module is uninstalled), `blockcentral` and `lookuppath` (central
translations service). User preferences: `language`, `allowed` (unrestricted access while
`restricted` is on) and `view`.

## Database Reference

Two tables drive the translation system:

| Table | Columns |
|---|---|
| `translations` | `tid`, `language`, `uri` (the namespace), `intext` (original), `outtext` (translation), `author` (login of the translator), `version` (game version when saved) |
| `untranslated` | `intext`, `language`, `namespace`; one row per combination, keyed on the first 200 bytes of the text |

`untranslated` holds collected strings until they are translated; it has no time stamp. Both
tables are `utf8mb4`.

### Exporting and Importing
- Export a single language to SQL for offline work:
  ```bash
  mysqldump --no-create-info --compact lotgd translations \
    --where="language='de'" > de.sql
  ```
- To import back into a different server use `mysql` or the database GUI:
  ```bash
  mysql lotgd < de.sql
  ```
  The rows keep their number (`tid`, the primary key). On a server that already has translations with
  the same numbers the import stops with a duplicate-key error; load the file into an empty copy of
  the table there and insert the other columns from it.
- When sharing translations with others consider committing the SQL file to version control.

## Best Practices

- **Use placeholders** – replace character names or dynamic values with `%s` or `%d` and supply
  them at runtime. This keeps translations reusable.
- **Keep namespaces small** – group related phrases together but avoid mixing unrelated pages.
- **Coordinate changes** – use version control or the translator lounge to avoid overwriting
  each other's work.
- **Review old entries** – periodically prune unused namespaces and clear stale entries in the
  `untranslated` table.
- **Test thoroughly** – after translating, browse the game in that language to ensure context
  still makes sense and text fits UI limits.
- **Consistent terminology** – maintain a glossary so that common game terms are translated the
  same way across modules.
- **Prefer UTF‑8** – store and edit files in UTF‑8 to avoid garbled characters.
- **Avoid hard coded HTML** – let translators adjust formatting by using colour codes or
  placeholder tokens instead of tags.

## Glossary

- **Namespace** – grouping of related phrases. Similar to a "module" name in other systems.
- **Original text** – the English source string shown when no translation is found.
- **Translation** – the localised version saved in the database.
- **Collector** – process that writes missing phrases to the `untranslated` table.
- **Author** – the login name stored with each translated string.

## Frequently Asked Questions

### Why do my translations not show up?
Check that:
- The language selected in your account settings matches the translated language.
- The phrase is stored in the `translations` table with the correct namespace (column `uri`).
- `enabletranslation` is on.
- With translation caching, a change made outside the game's tools appears after at most
  10 minutes; there is no button to clear the cache.

### How do I handle plural forms?
The core engine does not provide automatic plural handling. Write both forms and choose with
basic PHP logic:
```php
$gold = 3;
$phrase = ($gold == 1)
    ? translate('You gain %s gold.','forest')
    : translate('You gain %s gold pieces.','forest');
output_notl($phrase, $gold); // already translated
```

### Can I translate modules installed via Composer?
Yes, however a module got into `modules/`: it uses its own namespace. After installing it,
use its pages with collection on, then translate in `untranslated.php`.

### How do I revert a translation?
Open the string in `translatortool.php` (**T** link, or *Edit* in the namespace list), empty the
translation field and save. This deletes the translation in your current language, so the English
text shows again. You can also delete the row from the `translations` table.

## Troubleshooting

- **Collecttexts keeps turning off** – it is off while more than `tl_maxallowed` players are
  online. Raise the value or turn on `permacollect`.
- **Encoding issues** – ensure the MySQL connection and the tables use UTF‑8 (`utf8mb4`) and
  that your terminal/editor uses the same encoding.
- **Cached old text** – translations saved in the game show at once. After editing the database
  directly, wait 10 minutes or delete the data cache files (`DB_DATACACHEPATH` in
  `dbconnect.php`).
- **Missing translator flag** – only accounts with the translator flag see the tools. Grant it
  in the user editor.

## Advanced Workflows

### Batch Editing in Spreadsheets
1. Export a language with `mysqldump` as shown above.
2. Import the SQL into a spreadsheet program that supports UTF‑8.
3. Edit translations, then export back to SQL and import into the database.

### Programmatic Access
There is no entity class for translations. Importers and sync tools work on the `translations`
table (through the Doctrine DBAL connection, `Database::getDoctrineConnection()`, with bound
parameters). Delete the affected data cache entries with
`invalidatedatacache(Translator::translationCacheKey($namespace, $language))`.

### Deploying Translation Updates
Include SQL dumps of the `translations` table in your deployment pipeline. Run them after
code updates so new phrases are available immediately.

## Appendix: Sample Module Skeleton

```php
<?php
function mymod_getmoduleinfo()
{
    return [
        'name' => 'My Mod',
        'version' => '1.0',
        'author' => 'You',
        'category' => 'Example',
    ];
}

function mymod_install()
{
    return true;
}

function mymod_uninstall()
{
    return true;
}

function mymod_run()
{
    // Already in the namespace "module-mymod"; output() translates.
    page_header('My Mod');
    output('Hello from my module!');
    page_footer();
}
?>
```
This skeleton demonstrates the minimum structure required for a translatable module.

## Further Reading

- Original discussion forum: <https://dragonprime.net>
- Community translation packs and tools: <https://github.com/NB-Core/>
- For troubleshooting help join the Discord server listed in the main README.

