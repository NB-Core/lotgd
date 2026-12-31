# Legacy templates (`.htm`): partial rendering, realtime and the overlay

The bundled legacy templates (`jade.htm`, `modern.htm`, `yarbrough.htm` and `puritanic_ai.htm`) take part in the
reactive features in the same way as the Twig skins in `templates_twig/`:
- pages change in place instead of loading again;
- mail, stats and grants update live;
- live duels, spectators and rematches work;
- mail and the message of the day open in a dialog inside the page.

A template of your own does too, once it carries the markers below. Until then it keeps working exactly as
before: whole pages, popup windows. Players on it see a notice on the duelling ground saying why live duels are
not available to them.

Also see `docs/ReactiveCore.md` (*Region contract*) and `templates_twig/README.md` for Twig skins.

## How a legacy page is put together

A template is cut into sections by `<!--!name-->` comments (`Template::loadTemplate()`). A page is the `header`
section, then the page's content, then the `footer` section. Placeholders such as `{nav}` or `{stats}` are
replaced with their values in both sections.

A partial answer replaces the *inner HTML* of marked elements. Every region therefore needs an element of its
own that holds its placeholder and nothing else.

Popups (mail, petition, message of the day and the like) are the `popuphead` section, the content, then the
`popupfoot` section.

## Sections

The text before the first marker is a section only if it happens to contain `-->`; keep the file starting with a
marker. Each section runs through the module hook `template-<section>` (argument and result: `content`) when the
template is loaded. A missing section other than `header`, `footer`, `popuphead` and `popupfoot` renders as
nothing.

| Section | Used for | Placeholders of its own |
|---|---|---|
| `header`, `footer` | every normal page | see below |
| `popuphead`, `popupfoot` | popup pages | see below |
| `statstart`, `statend` | opening and closing the stat table | none |
| `stathead` | heading of a stat group | `{title}` |
| `statrow` | one stat | `{title}`, `{value}` |
| `statbuff` | a full-width entry with heading, used for the buff list | `{title}`, `{value}` |
| `navhead` | navigation headline | `{title}` |
| `navheadsub` | navigation sub-headline | `{title}` |
| `navhelp` | help text in the navigation | `{text}` |
| `navitem` | one navigation link | `{link}`, `{text}`, `{accesskey}`, `{popup}` |
| `petitioncount` | petition figures for staff, inside `{petitiondisplay}` | `{petitioncount}` |
| `login` | the login form on the home page | `{username}`, `{password}`, `{button}` (labels), `{message}` |
| `loginfull` | shown instead of `login` when the server is full | none |
| `adwrapper` | frame for an ad; the core never renders it, a module may (`templatereplace('adwrapper', ['content' => ...])`) | `{content}` |
| `config` | feature flags, never printed | none |

`{accesskey}` is empty or a complete `accesskey="x"` attribute with spaces around it. `{popup}` is empty or
`target='_blank'`, with an `onClick` handler if the link has a popup size.

`login` supplies the fields only: the game wraps it in `<form action='login.php' method='POST'>`. The fields must
be named `name` and `password`, plus a submit button.

## Placeholders of the page sections

| Placeholder | Content | Where it can go |
|---|---|---|
| `{title}` | page title, colour codes removed, not escaped | `header`, `popuphead` |
| `{lang}`, `{meta_description}` | language code and the `meta_description` setting, escaped | `header`, `popuphead` |
| `{headscript_pre}` | favicon and canonical links (popups: canonical link only), the `headscript_pre` hook, early vendor assets | `header`, `popuphead`, inside `<head>` |
| `{headscript_mid}` | vendor assets, extra head markup and `<meta>` tags, the `headscript_mid` hook | `header`, `popuphead`, inside `<head>` |
| `{headscript}` | inline script block, usually empty | `header`, `popuphead` |
| `{script}` | access-key script (empty in popups and for the partial client) | `header`, `popuphead` |
| `{nav}` | navigation | `header`, `footer` |
| `{stats}` | character stats; the list of online players when nobody is logged in | `header`, `footer` |
| `{motd}`, `{mail}`, `{petition}` | links to the message of the day, mail and petitions (`{mail}` is empty when logged out) | `header`, `footer` |
| `{petitiondisplay}` | petition figures and links for staff | `header`, `footer` |
| `{grants}` | one-time links offered by other players | `header`, `footer` |
| `{paypal}` | donation buttons; without this placeholder they are printed right after `{stats}` | `header`, `footer` |
| `{paypal_below}` | output of the `paypal-below` hook; without this placeholder it is appended to the donation buttons | `header`, `footer` |
| `{copyright}` | the game's copyright and licence notice. It must be shown | `footer`, `popupfoot` |
| `{source}` | "View PHP Source" link | `header`, `footer` |
| `{version}` | "Version: ..." | `header`, `footer` |
| `{pagegen}` | page generation time and query count | `header`, `footer` |
| `{navad}`, `{verticalad}`, `{bodyad}`, `{headerad}` | ad slots; only module footer hooks fill them | `header`, `footer` |

A module's `footer-<script>`, `everyfooter` or (popups) `footer-popup` hook can fill any placeholder by adding
strings to the array entry of the same name.

Pitfalls:
- Placeholders nobody filled are removed from `footer` and `popupfoot`. Every `{...}` without spaces, tabs or
  line breaks counts as a placeholder there, so this also eats `{}` in an inline script or style.
- In `header` and `popuphead` only the four ad placeholders are removed; a misspelled placeholder stays visible.

## Step by step

### 1. Declare the features

Add a `config` section, anywhere in the file (the bundled templates put it at the end):

```
<!--!config-->
{"regions": true, "overlay": true}
```

- `regions`: pages change in place. Realtime and live duels need this.
- `overlay`: mail and the MoTD open in an in-page dialog instead of a window.

The game reads this section only for these two flags; it is never printed.

### 2. Content

Open an element at the very end of the `header` section, after any ads, and close it at the very start of the
`footer` section:

```html
	<td valign='top'>{verticalad}{bodyad}<div data-lotgd-region="content">
<!--!footer-->
	</div>
	...
```

Exactly one content element. Keep ads (`{bodyad}`, `{verticalad}`, `{headerad}`) and `{petitiondisplay}`
outside it.

### 3. Navigation and stats

Wrap `{nav}` and `{stats}` each in an element of their own. An existing cell or `div` works, as long as it holds
the placeholder alone:

```html
<td data-lotgd-region="nav">{nav}</td>
<div data-lotgd-region="stats">{stats}</div>
```

`{navad}` and `{paypal}` stay outside. Before, jade had `{stats} <p>&nbsp;</p> {paypal}` in one cell; now
`{stats}` gets its own `<div>`.

### 4. Header slots

Each of the five slots gets an element of its own, with both attributes:

```html
<span data-lotgd-region="header" data-lotgd-slot="motd">{motd}</span> |
<span data-lotgd-region="header" data-lotgd-slot="mail">{mail}</span> |
<span data-lotgd-region="header" data-lotgd-slot="petition">{petition}</span>
<span data-lotgd-region="header" data-lotgd-slot="grants">{grants}</span>
<div data-lotgd-region="header" data-lotgd-slot="petitiondisplay">{petitiondisplay}</div>
```

- Every slot is needed exactly once. Realtime updates `mail` and `grants` without a page change.
- `{grants}` is new for legacy templates: the one-time links other players offer (a clan applicant, a duel
  challenge). Without the slot they still appear in the navigation.
- Separators such as `|` or `<br>` stay outside the slot elements.

### 5. Optional: the title in the layout

Most templates also show the title inside the page (`<span class='pagetitle'>{title}</span>`). Wrap the
placeholder so the client refreshes it after a swap:

```html
<span class='pagetitle'>&#149; <span data-lotgd-title>{title}</span></span>
```

`<title>{title}</title>` in `<head>` is updated on its own.

### 6. Optional: dialog colours

The dialog falls back to a dark scheme. Set its colours in your stylesheet:

```css
:root {
    --lotgd-overlay-bg: #003800;
    --lotgd-overlay-fg: #cccccc;
    --lotgd-overlay-border: #015d01;
    --lotgd-overlay-scheme: dark;
}
```

## Keep these

- `{headscript_pre}{headscript_mid}` and `{headscript}{script}` in `<head>`: they load the partial client and its
  `<meta>` tags, and the access keys.
- `templates/common/colors.css`: it defines the classes the game's colour codes turn into (the bundled templates
  also load `templates/common/sidebar.css`).
- No `<script>` inside a region. A page whose regions contain a script is always loaded whole.

## Build a new template

1. Copy a bundled template, for example `templates/yarbrough.htm` with its `yarbrough.css`, to a new name. Use
   letters, digits, `_` and `-` only: other names cannot be selected.
2. Keep your images in `templates/<name>/` and refer to them by paths relative to the game root
   (`templates/<name>/logo.gif`).
3. Change the sections, then check the regions as below.

Every `*.htm` file in `templates/` is offered automatically. The file is read on each request; nothing is cached.

## Which template a player gets

1. The `template` cookie (set when the player picks a skin in the preferences or on the home page; the home page
   selector is shown when the setting `homeskinselect` is on). Legacy values read `legacy:<file>.htm`.
2. Otherwise the setting `defaultskin`.
3. Otherwise the constant `DEFAULT_TEMPLATE` (`twig:aurora`).

A choice whose file or directory no longer exists falls through to the next one.

## Check it

`tests/Templates/LegacyRegionContractTest.php` takes every `templates/*.htm`, fills each placeholder with a
marker and checks:
- the `config` section is there;
- exactly one content region holds only the content;
- every nav and stats region holds only its placeholder;
- every header slot appears once;
- no ad, `{paypal}` or `{copyright}` ends up inside a region;
- the stylesheet defines the dialog colours.

Copy your template into `templates/` and run `composer test`.

In the game, choose the template in your preferences and walk from the village to the forest: the page should
change without reloading. Then open your mail; it should appear in a dialog.
