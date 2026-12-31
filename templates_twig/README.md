# Twig skins: partial rendering, realtime and the overlay

Every bundled Twig skin (aurora, aurora_minimal, aurora_test, modern, puritanic, puritanic_ai) takes part in the
reactive features:
- pages change in place instead of loading again;
- mail, stats and grants update live;
- live duels, spectators and rematches work;
- mail and the message of the day open in a dialog inside the page.

A skin of your own does too, once it carries the markers below. Until then it gets whole pages and popup windows,
as before.

Also see `docs/ReactiveCore.md` (*Region contract*) and `templates/README.md` for legacy `.htm` templates.

## How it works

A skin's `page.twig` receives the page as variables: `content`, `nav`, `stats`, `title`, `motd`, `mail`,
`petition`, `petitiondisplay`, `grants` and so on. A partial answer replaces the *inner HTML* of marked elements
with the new values. Every region therefore needs an element of its own that holds its variable and nothing
else.

## Files of a skin

A skin is a directory `templates_twig/<name>/`. Use letters, digits, `_` and `-` in the name: other names cannot
be selected. It is offered to players only if it has a `config.json`.

| File | Used for | Variables |
|---|---|---|
| `page.twig` (required) | every normal page | see *Page variables* |
| `popup.twig` (required) | popup pages | see *Page variables* |
| `statstart.twig`, `statend.twig` | opening and closing the stat table | none |
| `stathead.twig` | heading of a stat group | `title` |
| `statrow.twig` | one stat | `title`, `value` |
| `statbuff.twig` | a full-width entry with heading, used for the buff list | `title`, `value` |
| `navhead.twig`, `navheadsub.twig` | navigation headline and sub-headline | `title` |
| `navhelp.twig` | help text in the navigation | `text` |
| `navitem.twig` | one navigation link | `link`, `text`, `accesskey`, `popup` |
| `petitioncount.twig` | petition figures for staff, inside `petitiondisplay` | `petitioncount` |
| `login.twig` | the login form on the home page | `username`, `password`, `button` (labels), `message`, `template_path` |
| `loginfull.twig` | shown instead of `login.twig` when the server is full | `template_path` |
| `adwrapper.twig` | frame for an ad; the core never renders it, a module may | `content` |
| `config.json` | name and features | |
| `assets/` | the skin's stylesheet and images | |

A missing partial (any file but `page.twig` and `popup.twig`) renders as nothing.

The game wraps `login.twig` in `<form action='login.php' method='POST'>`, so the partial only has to supply the
fields `name` and `password` and a submit button. A `<form>` tag inside it is nested and ignored by browsers.

### config.json

| Key | Meaning |
|---|---|
| `name` | name shown in the skin selection; the directory name if absent |
| `regions` | `true`: pages change in place (see below) |
| `overlay` | `true`: mail and the MoTD open in an in-page dialog |

`author`, `license` and `version` appear in the bundled files; the game does not read them.

### Page variables

Twig escapes variables, so print HTML with `|raw`.

| Variable | Content |
|---|---|
| `title`, `lang`, `meta_description` | page title, language code, `meta_description` setting (printed escaped) |
| `headscript_pre`, `headscript_mid`, `headscript`, `script` | head markup: favicon and canonical links, vendor assets, `<meta>` tags, access-key script (empty in popups and for the partial client) |
| `content` | the page text |
| `nav` | navigation |
| `stats` | character stats; the list of online players when nobody is logged in |
| `motd`, `mail`, `petition` | links to the message of the day, mail and petitions |
| `petitiondisplay` | petition figures and links for staff |
| `grants` | one-time links offered by other players |
| `paypal` | donation buttons; already contains the output of the `paypal-below` hook |
| `paypal_below` | output of the `paypal-below` hook alone. Printing it next to `paypal` shows it twice |
| `copyright` | the game's copyright and licence notice. It must be shown |
| `source`, `version`, `pagegen` | source link, version text, page generation figures |
| `headerad`, `navad`, `verticalad`, `bodyad` | ad slots. On Twig skins the game resets `navad`, `verticalad` and `bodyad` to empty; `headerad` holds what module footer hooks add |
| `template_path` | `templates_twig/<name>`, without a leading slash |

A module's footer hooks can add further variables of their own. `popup.twig` gets `title`, `lang`,
`meta_description`, the head variables, `content`, `copyright`, `template_path` and what the `footer-popup` hook
adds; `mail` is empty there.

### Assets

Load them with the two filters the game provides:

```twig
<link rel="stylesheet" href="{{ 'bootstrap'|asset('css') }}">
<link rel="stylesheet" href="{{ '/templates/common/colors.css'|ver }}">
<link rel="stylesheet" href="{{ ('/' ~ template_path ~ '/assets/style.css')|ver }}">
```

- `ver` takes a path starting with `/` below the web root and appends `?v=<modification time>`. For a file that
  does not exist it appends the current time.
- `asset` looks a vendor library up in `assets/vendor/manifest.json` (`css` or `js`); unknown ones give an empty
  string.
- `templates/common/colors.css` is needed: it defines the classes the game's colour codes turn into.
- Bootstrap is optional. The bundled skins that use offcanvas menus load it. The game adds its own client
  scripts through the head variables.

## Build a new skin

1. Copy `templates_twig/aurora_minimal/` (few assets) or `aurora/` to a new directory.
2. Set `name` in `config.json`.
3. Adjust `page.twig`, `popup.twig`, the partials and `assets/style.css`.
4. Keep the markers below and run the check.

No registration is needed; the directory is found when the skin list is built.

## Selection and caching

A player gets the skin in the `template` cookie (set in the preferences, or on the home page when the setting
`homeskinselect` is on; Twig values read `twig:<name>`), else the setting `defaultskin`, else
`DEFAULT_TEMPLATE` (`twig:aurora`).

Compiled templates are stored in `twig/` below the data cache path (`DB_DATACACHEPATH` in `dbconnect.php`, the
system temporary directory if unset). If that directory cannot be written, nothing is cached. With
`APP_ENV=production` (the default of the Docker image) the game does not check the source files for changes:
delete the `twig/` directory after editing a skin. With any other value, or none, changes show at once.

## Step by step

### 1. Declare the features

In the skin's `config.json`:

```json
{
    "regions": true,
    "overlay": true
}
```

- `regions`: pages change in place. Realtime and live duels need this.
- `overlay`: mail and the MoTD open in an in-page dialog instead of a window.

### 2. Content

Exactly one element, around `{{ content }}` alone:

```twig
<main class="col main-content" data-lotgd-region="content">{{ content|raw }}</main>
```

If something else shares that element (ads, `petitiondisplay`), add an inner `<div data-lotgd-region="content">`
around `{{ content|raw }}` only. puritanic and modern do this.

### 3. Navigation and stats

Any number of elements (for example the sidebar and the mobile menu), each around its variable alone:

```twig
<div class="nav-container" data-lotgd-region="nav">{{ nav|raw }}</div>
<div data-lotgd-region="stats">{{ stats|raw }}</div>
```

### 4. Header slots

One element per slot, with both attributes:

```twig
<span data-lotgd-region="header" data-lotgd-slot="motd">{{ motd|raw }}</span>
<span data-lotgd-region="header" data-lotgd-slot="mail">{{ mail|raw }}</span>
<span data-lotgd-region="header" data-lotgd-slot="petition">{{ petition|raw }}</span>
<span data-lotgd-region="header" data-lotgd-slot="grants">{{ grants|raw }}</span>
<div data-lotgd-region="header" data-lotgd-slot="petitiondisplay">{{ petitiondisplay|raw }}</div>
```

### 5. Optional markers

- `data-lotgd-title` on an element that shows the page title in the layout: its text follows the new `<title>`.
- `data-lotgd-close-on-swap` on a mobile menu (a Bootstrap offcanvas): an open one closes after a page change.

### 6. Dialog colours

In `assets/style.css`:

```css
:root {
    --lotgd-overlay-bg: #352d20;
    --lotgd-overlay-fg: #cccccc;
    --lotgd-overlay-border: #433828;
    --lotgd-overlay-scheme: dark;
}
```

## Keep these

- `{{ headscript_pre|raw }}`, `{{ headscript_mid|raw }}`, `{{ headscript|raw }}` and `{{ script|raw }}` in
  `<head>`: they load the partial client and its `<meta>` tags.
- No inline `<script>` inside a region. A page whose regions contain a script is always loaded whole.

## Check it

`tests/Templates/RegionContractTest.php` renders every `templates_twig/*/page.twig` with a marker in each
variable and checks:
- the flags in `config.json`;
- exactly one content region;
- every nav and stats region holds only its variable;
- every header slot appears once;
- no ad, `paypal` or `copyright` ends up inside a region;
- the dialog colours are set.

Add your skin to `templates_twig/` and run `composer test`. The test requires `regions`, `overlay` and the dialog
colours of every skin found there.
