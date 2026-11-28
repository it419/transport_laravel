# UI design system

How the Laravel app looks and behaves: the tokens, the shell, the Blade components and the page patterns that every ported module uses.
Change a token or a component here and it changes everywhere, so a module never hard-codes its own colours or markup.

Live reference: **`/ui-kit`** (local environment only) shows every component working, with sample data.

**Status: version 1, final (07-11-2026).** Shell, home (admin and staff), login, error pages and the component library are done and signed off. Changes from here are new components for ported modules, not restyles.

## Principles

1. **Data first.** This is an operations tool used all day. Prefer density and scannability over decoration: compact rows, tabular figures, numbers right-aligned.
2. **Real numbers only.** A chart, comparison or indicator appears only when the data behind it exists, and its rule is written next to it (for example "Present rate = present ÷ marked, leaving out holidays and weekly offs"). Never fill a gap with invented or smoothed data.
3. **Quiet surfaces.** White cards with hairline borders on a cool grey canvas. Use no gradients and almost no shadow. Colour is for state and for the one primary action.
4. **Same rules as CI3.** A figure that also exists in the current system uses CI3's rule, and the code names the CI3 source line.

## Tokens ([`resources/css/app.css`](../../resources/css/app.css))

**Font:** Inter (400/500/600/700), downloaded at build time by `laravel-vite-plugin` and served from `public/build`. There is no CDN, so it works offline. Use `tabular-nums` for every number column and figure.

**Semantic colours.** Use these in views. They switch for dark mode by themselves.

| Token | Use | Light | Dark |
|---|---|---|---|
| `canvas` | page background | `#f5f6f8` | `#07080a` |
| `surface` | cards, inputs | `#ffffff` | `#111215` |
| `surface-muted` | table header, hover, footers | `#f8f9fb` | `#17181c` |
| `line` / `line-strong` | borders / input borders | `#e5e7eb` / `#d1d5db` | `#24252b` / `#34353c` |
| `ink` | headings, values | `#0f1a2e` | `#e7e7ea` |
| `ink-muted` | body text | `#334155` | `#a4a4ad` |
| `ink-subtle` | labels, meta, help | `#475569` | `#94949e` |
| `sidebar` / `sidebar-hover` / `sidebar-active` | sidebar background / hovered row / open or current row | `#dbe3ef` / `#e8edf5` / `#ffffff` | `#0b0c0f` / `#15161a` / `#1c1d22` |

Dark mode is **"Midnight"**: it continues the login page. Near-black page, each layer a clear step lighter, and cards lifted by
`shadow-card` (a faint top highlight; nothing in light mode). **Gold is the dark-mode accent**: primary buttons, the current
page in pagination, the selected sidebar search result, links and focus rings are gold; single-series charts are gold (history bars
translucent with a gold top edge, the latest solid with a glow). The sidebar's brand band is black, not navy. Status colours are a
step softer on black. A faint static gold glow sits at the top of the page. Grey text keeps at least 5.6:1 on every dark layer.

**Brand scales** (`50`–`950`):

| Scale | Use |
|---|---|
| `navy-*` | primary buttons (`navy-900`), the active sidebar item, avatar, tooltips, the login brand panel (`navy-950`) |
| `primary-*` | links, focus rings, single-series charts (`primary-300` for history, `primary-600` for the latest value) |
| `gold-*` | sparing accent from the logo: the open area's icon, counts that need attention, the login eyebrow. Never a button fill. |

**Status colours** are Tailwind's `emerald` (good / valid / on time), `amber` (warning / expiring / late) and `red` (danger / expired / absent). They mean state only, never "series 4", and always come with a text label.

**Shape:** `rounded-md` (6px) for buttons, inputs, badges and alerts. `rounded-lg` (8px) for cards, tables, menus and dialogs. `rounded-full` only for avatars, dots and progress bars.

**Depth:** borders (`border-line`). `shadow-soft` (1px) on inputs and secondary buttons. Real shadows only on floating layers: menus and dialogs.

**Spacing:** `space-y-5` between page sections, `gap-5` between cards, `gap-3` between stat tiles. Card padding is `p-4`, with `px-4 py-2.5` headers. Table cells use `px-3 py-2`.

## Shell

| Part | File | Notes |
|---|---|---|
| Layout | [`layouts/app.blade.php`](../../resources/views/layouts/app.blade.php) | Sidebar, then the content column (`<main>` up to `max-w-[96rem]`), Desktop has no top bar: the page header is the top of the page. Phones get a slim bar (menu button, logo, search) that slides the sidebar in. The page title from `#[Title]` goes into `<title>` and a hidden `<h1>`. |
| Sidebar | [`components/shell/sidebar.blade.php`](../../resources/views/components/shell/sidebar.blade.php) | **Navy tint** (`bg-sidebar`: `#dbe3ef` light, `#131316` dark; text inside is darker than elsewhere: menu items `#1e293b`, headings and counts `#334155`, via `--app-sidebar-muted` / `--app-sidebar-subtle`), where hovered rows use `sidebar-hover` and the open module and current page turn into white cards (`sidebar-active`). Hairline border, with a **navy brand band** at the top (the gold logo is made for a dark background; a 2px gold line under it). **Each area has a colour**: Fleet sky, People violet, Attendance emerald, Billing amber, Routes teal, Office indigo, Reports rose, Home gold, More slate (`MenuArea::TONES`, shared with Home). Every module shows its icon in a small tile of its area's colour (`sb-tile`), and the area heading has a dot of that colour, so areas can be found at a glance. These hues are for navigation only, never for data or status. **One level of nesting only**: Home and the CI3 Dashboard link, then each area as a plain uppercase heading (FLEET, PEOPLE…) with its modules below. A module expands to its pages; `<details name="sb-module">` makes it an accordion, so only one is open at a time. Pages are drawn from `$store.nav` when a module opens. At the bottom: the account menu and the theme toggle. **Collapsed** (large screens): a 64px strip of area icons; hovering or focusing one opens a flyout with its modules and pages. The choice lives in the `tp_sidebar` cookie so the server renders the right width. **Small screens**: the same sidebar as a slide-in drawer. |
| Areas | [`app/Shell/MenuArea.php`](../../app/Shell/MenuArea.php) | Sorts the 53 CI3 menu groups into Home, Fleet, People, Attendance, Billing, Routes, Office and Reports by keyword. Anything unmatched goes to "More", so nothing is lost. Tested in `tests/Unit/MenuAreaTest.php`. |
| Navigation data | [`app/Shell/Navigation.php`](../../app/Shell/Navigation.php) | Builds the sidebar areas, plus the flat page list for the sidebar search, from `LegacyMenu`, so permissions are exactly CI3's. **When a module is ported**, add its route names to `ROUTE_AREAS` and its pages to that area's `links`. |
| Sidebar search | [`components/shell/sidebar.blade.php`](../../resources/views/components/shell/sidebar.blade.php) + `sidebarSearch` in [`resources/js/app.js`](../../resources/js/app.js) | Typing in the sidebar's search box replaces the menu with the matching pages, each with its area › module; no pop-up (user, 2026-11-25). Every word must match the page name or its area › module. Ctrl/Cmd+K, `/`, the phone bar's search icon and anything dispatching `open-search` put the cursor there (a collapsed sidebar opens; phones open the drawer). Keyboard: ↑ ↓ Enter, Esc clears. |
| Head | [`partials/head.blade.php`](../../resources/views/partials/head.blade.php) | Meta tags, `@fonts`, and the inline script that applies the saved theme before the first paint, so it never flashes. |

## Components (`x-ui.*`)

Extra attributes (`class`, `wire:*`, `x-*`) merge onto the root element.

| Component | Props | Use |
|---|---|---|
| `page-header` | `title`, `description`, `breadcrumbs` (`['Fleet' => url, 'Vehicles' => null]`); slot = actions; `banner` (+ `icon`) for a navy band with gold rings | Top of every page. The banner (the Home welcome block's look) is on every add / edit form page (`*-form` views; user, 2026-11-25), with an icon that fits the module; `tests/Feature/Shell/PageHeaderTest.php` fails a form page without it. Lists and detail pages stay plain. |
| `button` | `variant` (`primary`, `secondary`, `ghost`, `danger`, `danger-outline`), `size` (`sm`, `md`, `lg`), `href`, `icon`, `type` | One primary per area. Use `danger` only inside a confirm dialog. |
| `card` | `title`, `meta`, `icon`, `info`, `flush`, `bodyClass`; slots `actions`, `footer` | `info` = how the figures are counted, shown as an ⓘ tooltip by the title (prefer it to footnotes). `flush` for tables and lists. `body-class="flex flex-col"` lets a chart fill the card. |
| `stat` | `label`, `value`, `icon`, `href`; slot = one line of real context | Pass `value` already formatted. Leave the slot empty when no real context exists. |
| `badge` | `tone` (`neutral`, `primary`, `accent`, `success`, `warning`, `danger`), `dot`, `icon` | States and counts. |
| `alert` | `tone` (`info`, `success`, `warning`, `danger`), `title` | Has an icon and the right ARIA role. |
| `table` | `sticky`, `maxHeight`; slots `toolbar`, `footer` | Wraps a `<table class="ui-table">` with horizontal scroll and a sticky header. Number cells get `class="num"`. |
| `th` | `sortable`, `direction` (`asc`, `desc`, null), `num` | Sort indicator and `aria-sort`. Wire the click yourself: `wire:click="sortBy('seats')"`. |
| `pagination` | `paginator` | "1–25 of 1,906" plus page links. Goes in the table's `footer`. |
| `field` | `label`, `for`, `name`, `hint`, `required` | Label, control, then the validation message from `$errors` (or the hint). |
| `input` / `select` / `textarea` | `name` (+ `icon` on input, `options`/`placeholder` on select) | Native controls, including `type="date"` for dates. Set `aria-invalid` on error. |
| `search-select` | `search` (Livewire text property), `choose` (method taking the id), `results` (`[id, name, hint]`), `chosen` (label), `name`, `placeholder`, `empty` | Type-to-search picker for lists too long for a `select` (hundreds or more rows): the component searches on the server and passes one page of matches; `choose` checks the id before setting it. Chosen value shows in the box; ↓ ↑ Enter Esc work. Used by: Staff in Van's stoppage, GPS access's staff member. |
| `modal` | `name`, `title`, `description`, `width`; slot `footer` | `$dispatch('open-modal', 'name')` / `'close-modal'`. Focus is trapped; closes with Esc or the backdrop. |
| `confirm` | `name`, `title`, `confirm`, `cancel`, `tone`; slot = the consequence | Every destructive action. Attributes go to the confirm button (`wire:click="delete"`). |
| `dropdown` + `dropdown-item` | `align`, `width` / `href`, `icon`, `danger` | Row action menus (the "⋯" button). |
| `tooltip` | `text`, `position` | Short help on hover and focus. |
| `empty-state` | `icon`, `title`; slot = what to do | Every list or chart without data. |
| `skeleton` | `lines` | Loading placeholder with `wire:loading`. |
| `icon` | `name` | Inline stroke icons on a 24px grid. The list is in `icon.blade.php`; an unknown name falls back to `dot`. Pass a size (`class="h-4 w-4"`); the default `h-5 w-5` is added only when you give none. |
| `toasts` | | Mounted once in the layout. `$this->dispatch('toast', message: 'Saved', tone: 'success')`, `$dispatch('toast', {...})` or `->with('toast', [...])` on a redirect. |
| `theme-toggle` | | Light/dark switch. |

**Charts:** `x-chart.columns` (`points`, `caption`, `height`) draws one series over time: one hue, 4px rounded tops, a direct label on the latest value only, a tooltip on every column, and a hidden data table for screen readers. `x-dashboard.attendance-summary` is the attendance view (one day for the organisation, one month for a person).

**Money:** `App\Support\Inr::short()` gives `₹4.57 Cr` or `₹26.7 L`; `Inr::full()` gives `₹4,56,99,351` (Indian grouping). Put the full value in a `title` when you show the short one.

**Filament:** the packages are installed, but their CSS and JS are **not** in the base layout (they tripled the stylesheet). A page that uses Filament tables or forms adds a Vite entry with the imports it needs and pushes it with `@push('styles')`, plus `@filamentStyles` / `@filamentScripts` via `@push`.

**Speed rules:** see `docs/migration/local-setup.md` § Speed. Do not print repeated markup for hidden UI; navigation data reaches the browser once as JSON (`#nav-data`, `$store.nav`).

## Motion

One vocabulary, defined in `resources/css/app.css` (`--animate-*`):

| Animation | Use |
|---|---|
| `animate-fade-up` | Sections arriving on load. Stagger with `[animation-delay:140ms]`; keep the whole page under ~0.5 s. |
| `animate-step-in` | A step or panel replacing another (login phone → code). Give the new element its own `wire:key` so it mounts fresh. |
| `animate-grow-y` / `animate-grow-x` | Bars growing from their baseline (`origin-bottom` / `origin-left`), staggered per bar. |
| `animate-shake` | An error message appearing (once). |
| `countUp(value)` (Alpine, `resources/js/app.js`) | Headline numbers counting up. The final value is already in the HTML, so no JavaScript, tests and reduced motion all see the real number. |
| `animate-draw` | A line drawing itself start to end (`pathLength="1" stroke-dasharray="1"`; used as an SVG mask over the login roads). |
| `animate-pop`, `animate-fade-in` | Small marks appearing (route stops) and groups fading in (the buses after the roads). |
| `animate-glow-drift`, `animate-pulse-ring`, `animate-shimmer`, `animate-bus-x`, SVG `animateMotion` | Ambient loops: **login page only**. Never loop on working screens. |

Rules: motion only on arrival or in answer to an action, never decoration that loops on working screens. Durations of 0.4–0.9 s,
ease-out. Under `prefers-reduced-motion` every animation finishes instantly with no delay, and purely decorative moving parts
(class `motion-decor`) are removed.

**Login page:** always dark (`html.dark`, canvas `#05060a`) with a live route map. On load the roads draw themselves in, the
stops pop in, then gold school buses (`x-brand.bus`, and an SVG copy in the map) drive the roads, turning with the curves and
halting at each stop (`animateMotion` `keyPoints`/`keyTimes`, computed in the layout from each road's stop positions; a small
script puts the stop marks at the same points). On the card, a mini bus drives along the step bar to "Enter code" when the code
is sent (a CSS transition on `left`/`width`). Then a glass card, the gold primary button and
the 6-box code entry (one real `autocomplete="one-time-code"` input; a plain visible field when JavaScript is off). It signs
in by itself on the sixth digit, once per code.

## Error pages, names and icon

- **Error pages** (`resources/views/errors/`): 403, 404, 419 (session expired, with "Sign in again"), 500 and 503 share `errors/layout.blade.php`. It is standalone on purpose (no `auth()`, no database, no menu), so it still renders when the session or the database is the problem.
- **Names:** most staff names are stored in capitals in CI3. Show them with `$staff->displayName()` / `displayFirstName()` (title case for all-capital names, e.g. "PARGAT SINGH" becomes "Pargat Singh"; mixed case is kept), and roles with `$staff->roleLabel()` (`roles.role_name`, e.g. "CTS"). Never alter the stored values or `AdminInfo`, which must stay identical to CI3's session.
- **Tab icon:** `public/favicon.svg` (navy tile, gold bus), linked from `partials/head` and the error layout.

## Page pattern for a ported module

```blade
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicles' => null]" title="Vehicles" description="Active vehicles and their documents">
        <x-ui.button variant="secondary" icon="file-text">Export</x-ui.button>
        <x-ui.button icon="bus" href="{{ route('vehicles.create') }}">Add vehicle</x-ui.button>
    </x-ui.page-header>

    <x-ui.table sticky>
        <x-slot:toolbar>
            <x-ui.input icon="search" type="search" placeholder="Search vehicles…" wire:model.live.debounce.250ms="search" class="w-64" />
        </x-slot:toolbar>
        <thead><tr><x-ui.th sortable :direction="$sort === 'rc' ? $dir : null" wire:click="sortBy('rc')">Vehicle</x-ui.th>…</tr></thead>
        <tbody>…</tbody>
        <x-slot:footer><x-ui.pagination :paginator="$vehicles" /></x-slot:footer>
    </x-ui.table>
</div>
```

### Forms use the whole width

Most staff work on laptops and desktops. A form never sits in a narrow column with empty space beside it: wrap it in
`<x-ui.with-aside>` and give the side column (sticky, ≥ 1280 px; under the form on smaller screens) **real information
that helps while filling the form in**, never decoration:

- what already exists that this entry could duplicate (Material: names like the one being typed; Interview: the same
  mobile number; Formats: recently added formats);
- the history of the thing chosen (Strike & Settlement: the academy's or zone's strikes, pending ones linked);
- a short "what makes a useful record" list when the content is free text.

Put related short fields on one row (`lg:grid-cols-…`), give free text room (`rows="6"`–`8`), and end the form with
the buttons under a top border. File inputs use `<x-ui.file-drop id="…" model="…" hint="…" :current="…" />` (drag or
browse; it keeps the real `<input type="file">` and its `wire:model`).

```blade
<x-ui.with-aside>
    <x-ui.card><form wire:submit="save" class="grid gap-5">…</form></x-ui.card>
    <x-slot:aside>
        <x-ui.card title="Already in the list" icon="search">…</x-ui.card>
    </x-slot:aside>
</x-ui.with-aside>
```

### Maps

`<x-ui.map :points="[…]" :circle="…" :pick="['lat' => 'latitude', 'lng' => 'longitude']" :fit="true" label="…" />`
draws real points only (`kind`: `place` navy, `vehicle` brown, `report` teal, `pick` red, `near` amber), with a legend
under the map when more than one kind is shown. Leaflet loads on first use; tiles are OpenStreetMap (attribution shown,
no key), turned off with `MAP_TILES=` (the tests do). Labels are set as text, never HTML. With `pick`, a click or a drag
of the red pin sets the two Livewire properties; keep the typed coordinates next to the map.

`<x-ui.google-map :data="['points' => […], 'path' => [[lat, lng], …], 'fit' => true, 'focus' => id]" label="…" />` is the
Google Maps map Map Management uses (user decision 2026-11-18: keep Google Maps). Points have `state` (`moving` green
arrow turned to `course`, `idle` amber, `offline` red, `start`, `end`, `event`), a `title`, `lines` of text and an
optional `url`; pop-ups are built with `textContent`, never HTML (GPS names and addresses come from outside). The Maps
script loads once, only when `GOOGLE_MAPS_KEY` is set; without it (tests) the area says so. Livewire re-renders the JSON
and the markers move in place; `$dispatch('gmap-focus', { id })` centres one.

## Home (`/`): the blocks

The page after login ([`HomePage`](../../app/Livewire/Shell/HomePage.php)), built by
[`Launcher`](../../app/Shell/Launcher.php) from `LegacyMenu`, so it shows exactly what CI3 lets the user open.

- **Top grid (bento)**, 4 columns on desktop, 2 on tablets, 1 on phones; rows are at least 6.5rem and grow with their content (made a little smaller on 21-11-2026):
  - the **welcome block** (navy, 2×2): greeting, role and date, how many managements and pages the user can open, a chip per area (its colour dot and count) that jumps to that area below, and "Find any page" (puts the cursor in the sidebar search);
  - one **figure block** per live figure, linking to the filtered page it counts (arrow at the bottom right). The largest figure above zero is the tall **gold** block; the others are navy;
  - the light **Dashboard** block, opening the charts at `/dashboard` and naming the chart cards it holds for the user's role (`App\Livewire\Home::SECTIONS`, checked against the page by a test).
  - `HomePage::bento()` sizes the Dashboard block (and a lone figure) so the grid has no holes. Use full class names there: Tailwind reads `app/Livewire/Shell` for them.
- **Favourites** and **Most visited** (two light panels side by side under the grid, [`ModuleUsage`](../../app/Shell/ModuleUsage.php)): Favourites are the managements the person starred (the star on any management block; at most 8, in starring order, `lv_module_pins`); Most visited are the ones they opened at least twice in the last 30 days, favourites left out, at most 6 (`lv_module_visits`). Visits are counted by [`RecordModuleVisit`](../../app/Http/Middleware/RecordModuleVisit.php) on full page loads of a ported page, an old-system page opened through the bridge or a management's page of pages, only for managements in the person's own menu, and never during `migration:check` (`shell.record_visits`). Each panel says how it fills while it is empty.
- **A block opens its sheet** ([`x-shell.module-block`](../../resources/views/components/shell/module-block.blade.php), used by the management blocks, Favourites and Most visited; Alpine `homeLauncher` in `resources/js/app.js`): a panel that slides in from the right (from the bottom on phones) over the blurred page. Navy header with gold rings: the area chip, the module icon on a gold tile, the name and "N pages · M in this app". Then the live figure as a card ("Right now", gold when above zero, navy at zero) linking to its filtered list, a search box when there are more than 6 pages, and the pages as tiles (the area's icon tile, the name, an "Old system" chip on pages not yet ported) that fade in one after another. Esc, the close button or a click on the page closes it; focus stays inside while open and returns to the block. Home never sends people to a page of pages. The data reaches the browser once as JSON (`#home-modules`, `HomePage::modules()`); icons come from a hidden sprite (`#hi-<icon>`), so the sheet uses no `x-html`.
- **Managements**: a "Filter managements or pages…" box (Alpine, no server round trip; it matches a management's name and its page names, Esc clears it), then each area as a heading with its colour dot, count and a hairline, and its managements as **light blocks**: an icon tile in the area's colour, the name (up to two lines) and the figure (gold when above zero) or page count. Navy and gold stay reserved for the top grid, so the figures stand out.
- **Area colours** live in `MenuArea::TONES` (`MenuArea::tone($area)`), shared by the sidebar and Home. Navigation only, never data or status.
- **A management** (`/managements/{management_type_id}`, [`ManagementPage`](../../app/Livewire/Shell/ManagementPage.php)): its pages as the same light blocks in its area's colour, in CI3 menu order; pages not yet ported open CI3 and say "old system". A management the user cannot see is a 404.
- **Live figures** live in [`ManagementFigures`](../../app/Shell/ManagementFigures.php), keyed by the CI3 menu path of the page they link to (shown only if the user has that page; the page's academy limits apply; cached 5 minutes per user; a failing figure is logged and left out). **When a module is ported**, add its figure there.
- No made-up charts or chart-like decoration: the rings on the welcome block are the only ornament.
- **Menu cards** (management blocks, Favourites and Most visited items, the sheet's page tiles, a management's page blocks) have a `line-strong` border and a visible shadow, and the area icon tiles are a shade deep (`-200` fill, `-800` icon), so they stand out from the page (darker since 21-11-2026, with the text a step darker too).

## Dashboard (`/dashboard`)

Linked from the sidebar (Home section) and from Home's Dashboard block. CI3's own dashboard is listed as "Dashboard (old system)".

- **Admins** get organisation insights:
  - totals, each with one line of real context;
  - **Fleet on the road**: the latest marked day, the latest mark per vehicle (CI3's incentive rule), a 14-day trend, and unresolved CTS issues;
  - **Waiting for approval**: app leave, attendance issues, completed tasks, extra km claims at the in-charge, and diesel bills, each linking to its CI3 page;
  - **Vehicle documents**: expired, expiring and valid counts;
  - **Staff attendance**: the grouped statuses and the present rate;
  - **Diesel bills**: approved base amount per bill month. The latest month is compared only once it has as many bills as the previous one.
  - The rules live in [`InsightsQuery`](../../app/Queries/Dashboard/InsightsQuery.php) and [`DashboardQuery`](../../app/Queries/Dashboard/DashboardQuery.php), with the CI3 source lines.
- **Everyone else** sees their own attendance this month and their role's notices. Organisation figures stay admin-only, because CI3 scopes every list to the user's academies.

## Checklist for a new screen

- [ ] Built from `x-ui.*` components and semantic tokens (`bg-surface`, `text-ink`, `border-line`); no raw hex or one-off colours.
- [ ] Page header with breadcrumbs and one primary action.
- [ ] Tables: toolbar search, sortable headers where it helps, `num` cells, pagination, an empty state.
- [ ] Loading (`wire:loading`), empty and error states all designed.
- [ ] Destructive actions go through `x-ui.confirm`.
- [ ] No inline event handlers (`onclick="…"`): the CSP blocks them in real browsers (the browser tests bypass the CSP). Use Alpine, or `data-page-action="print|reload|back"` with `@include('partials.page-actions')` on standalone pages.
- [ ] **Alpine in CSP-safe mode** (no `'unsafe-eval'`, security review S8): each `x-…`, `@…` and `:attr` holds **one expression**: assignments, `? :`, `&&` `||`, calls, `$dispatch(…)`, `$wire.method(…)`. Not allowed in a view: `if`, `;` between two expressions, arrow functions, methods written inside `x-data="{ … }"`, template strings, `new`, `?.`, and `window` / `document` / `Math` / `JSON` / `Date` / `setTimeout` / `confirm` / `localStorage`. Put that logic in an `Alpine.data('name', …)` component in `resources/js/csp-components.js` (or `app.js`) and call it by name (`x-data="name"`, `@click="method($event)"`). Pass arrays to a component in a `data-` attribute (`data-options="{{ json_encode($x) }}"`, read in `init()`), never `@json` / `Js::from` (they write `JSON.parse`); `@js()` only for one string, number or boolean. `tests/Feature/Security/CspSafeAlpineTest.php` checks every view.
- [ ] Checked in light and dark mode, at 390px (phone) and 768px (tablet), and in Firefox as well as Edge/Chrome.
- [ ] Text at least 12px (11px only for keyboard hints); grey text keeps at least 4.5:1 contrast (the tokens do; don't fade them further with opacity).
- [ ] On phones: no squeezed columns (hide secondary columns below `sm:`), tap targets at least 40px high.
- [ ] Screen-reader-only tables: put `sr-only` on a wrapper `div`, not on the `<table>` (its `<caption>` escapes it in Firefox).
- [ ] Text the tests assert on (for example "Logout", "You are not authorised to access this page.") kept.

## Working on the UI

1. `graphify query "<screen or component>"` first, to find the views, components and tests involved (see CLAUDE.md § graphify).
2. `npm run dev` while working, `npm run build` before committing.
3. `php artisan testdb:prepare --env=testing` once, then `./vendor/bin/pest`.
4. Open `/ui-kit` (local) to check components in both themes.
5. After changing code: `graphify update .` to keep the knowledge graph current.
