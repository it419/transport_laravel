# Transport — Kalgidhar Society

Transport management for Kalgidhar Society (Kate Baa Transport): vehicles and their documents, drivers and conductors,
daily attendance, diesel and billing, routes and students. Built by Cracode Consulting LLP.

This repository is the **new Laravel app**, which is gradually replacing the CodeIgniter 3 (CI3) app that runs today.
Both run side by side on the same database. Pages that have not been moved yet open in CI3 through a single-sign-on
bridge, so users never sign in twice.

| | |
|---|---|
| **Live CI3 app** | `C:\xampp\htdocs\transport` and production. Never edited from here. |
| **CI3 reference copy** | [`legacy/`](legacy/). Read-only, never served. Used to read how CI3 does things. |
| **This app** | the repo root, served at `https://localhost/transport2/` |
| **Migration plan** | [`docs/superpowers/specs/2026-11-06-laravel-migration-design.md`](docs/superpowers/specs/2026-11-06-laravel-migration-design.md) |

## Status

- **Done:** Phase 0 (Laravel set up on the shared database) and Phase 1 (WhatsApp OTP login, CI3 menu permissions,
  SSO bridge both ways).
- **Also done:** the shell (sidebar, Ctrl K search, light and dark themes), the home dashboard, and design system v1.
- **Next:** Phase 2, the pilot module: **Interview Management** (see [`docs/migration/modules.md`](docs/migration/modules.md)).
  After that, modules move one at a time in the order of that inventory.

## Stack

PHP 8.3 · Laravel 13 · Livewire 4 (Alpine included) · Filament 5 standalone packages (tables, forms, actions; not the
panel) · Tailwind CSS 4 with Vite · Pest 4 · MySQL/MariaDB (the existing `transport2` database).

## Getting started (Windows, XAMPP)

You need XAMPP with **PHP 8.3+**, Composer, Node.js, and a copy of the `transport2` database.

```bash
git clone <repo> C:\xampp\htdocs\transport2
cd C:\xampp\htdocs\transport2
composer install
npm install
cp .env.example .env          # then fill it in: see below
php artisan key:generate
php artisan migrate           # creates only Laravel's own lv_* tables; never touches CI3 tables
npm run build
```

1. **Apache:** add the `Alias /transport2` block from [`docs/migration/local-setup.md`](docs/migration/local-setup.md)
   and restart Apache. The repo root is never served, only `public/`.
2. **`.env`:** set the database credentials, `APP_URL=https://localhost/transport2`, `LEGACY_URL` (the CI3 app),
   `SSO_SHARED_SECRET` (the same value as in the CI3 config), and the WhatsApp OTP keys. Ask the team lead for the values.
   **Secrets live only in `.env`, which is git-ignored. Never commit them.**
3. Open `https://localhost/transport2/` and sign in with your mobile number (the OTP arrives on WhatsApp).

**Troubleshooting:** curl errors under Apache, running without Apache (`php artisan serve`), and the speed settings
for MariaDB and compression are covered in [`docs/migration/local-setup.md`](docs/migration/local-setup.md).

## Everyday commands

| What | Command |
|---|---|
| Build CSS/JS (after any view or CSS change) | `npm run build` (or `npm run dev` while working) |
| Prepare the test database (once, or after the schema changes) | `php artisan testdb:prepare --env=testing` (add `--dump` to re-dump the schema from `transport2`) |
| Run the tests (feature, browser and end-to-end) | `composer test` (= `php -d extension=sockets vendor/bin/pest`) |
| Run one suite | `php -d extension=sockets vendor/bin/pest --testsuite=Browser` (Unit, Feature, Browser, EndToEnd) |
| Check the ported modules on the real database (read-only) | `php artisan migration:check` |
| See every UI component working (local only) | open `https://localhost/transport2/ui-kit` |
| Refresh the knowledge graph after code changes | `graphify update .` |

Tests run against `transport2_test`, a schema-only copy (`tests/schema.sql`), inside transactions on both connections.
Outgoing HTTP is blocked in tests.

- **Browser tests** (`tests/Browser`) drive a real Chromium through `pestphp/pest-plugin-browser` and Playwright, with the
  built assets (`npm run build` first). One-time setup: `npm install` and `npx playwright install chromium`. The plugin
  needs PHP's `sockets` extension, which `composer test` loads for the run (or enable `extension=sockets` in `php.ini`).
- **End-to-end tests** (`tests/EndToEnd`) cover what the plugin's in-process server cannot (file uploads): they start a
  real PHP server on the test database (a temporary `.env.e2e`), sign in through `/login/password` and use the pages.
  Their rows are committed, so each test deletes what it created.
- **`php artisan migration:check`** is the database check on real data: schema drift against the test schema, every
  `migration:compare` parity case, and every ported page opened as an admin. It only reads.

## Project layout

```
app/
  Auth/           Staff login over the legacy staff table, CI3 menu permissions (Gate "menu"), OTP, SSO tokens
  Shell/          Sidebar data: LegacyMenu (CI3 menu), MenuArea (sorts it into areas), Navigation, MenuIcon
  Livewire/       Pages (Home, Auth/Login, UiKit; one folder per module when ported)
  Queries/        Read-only queries per module (Dashboard/DashboardQuery, InsightsQuery)
  Services/       Business logic per module (as modules are ported)
  Integrations/   External clients (WhatsApp)
  Support/        Small helpers (Inr money formatting, Name display)
resources/views/
  components/ui/      Design-system components (x-ui.button, card, table, modal…)
  components/shell/   Sidebar and command palette
  layouts/            app (signed in) and guest (login)
  errors/             Branded error pages
legacy/           Read-only copy of the CI3 app (reference only)
docs/             Specs, plans, migration notes, design system (see below)
tests/            Pest tests; tests/Support/Legacy.php has fixtures for legacy tables
graphify-out/     Local knowledge graph (git-ignored)
```

## Rules that matter

- **Database.** Two connections on the same database. `mysql` is for the legacy CI3 tables (no prefix, same lax
  `sql_mode` as CI3). `laravel` is for Laravel's own tables only, all prefixed `lv_`.
  - Every migration declares `protected $connection = 'laravel';` and creates only `lv_` tables.
  - **Never alter a legacy table**, not even to add an index. A test enforces this.
- **SQL always uses bindings.** Never copy string-built SQL from `legacy/`.
- **Same rules as CI3.** When a page or figure also exists in CI3, copy CI3's rule and name its source line in a comment.
  When porting a module, its behaviour is checked against CI3 before the menu link switches over.
- **Permissions** come from CI3's menu tables: `Gate::authorize('menu', 'slug')` / `@can('menu', 'slug')`.
- **UI:** build every screen from the `x-ui.*` components and semantic colour tokens, never raw colours. Show real
  data only, with the rule that produced it. Check light and dark mode, phone width, and Firefox.
  → [`docs/ui/design-system.md`](docs/ui/design-system.md)
- **Speed:** check `EXPLAIN` on queries against the big legacy tables, cache organisation-wide figures, and don't print
  hidden markup. → [`docs/migration/local-setup.md`](docs/migration/local-setup.md) § Speed

## Knowledge graph (graphify)

The repository, CI3 copy included, is indexed as a knowledge graph in `graphify-out/` (git-ignored, built locally).
It answers "where does X live" and "what depends on Y" far faster than searching 100+ CI3 controllers.

- **Before searching or reading code**, ask the graph:
  `graphify query "<question>"`, `graphify explain "<name>"`, `graphify path "<A>" "<B>"`.
- **After changing code**, run `graphify update .` (fast, no API cost) so the graph stays current.
- Claude Code in this repo follows the same rules (see [`CLAUDE.md`](CLAUDE.md)).

## Documentation

| Document | What it is |
|---|---|
| [`CLAUDE.md`](CLAUDE.md) | Working notes for the Laravel app and the CI3 app (architecture, conventions, integrations) |
| [`docs/superpowers/specs/`](docs/superpowers/specs/) | Approved designs (the migration spec is the source of truth) |
| [`docs/superpowers/plans/`](docs/superpowers/plans/) | Implementation plans per phase |
| [`docs/migration/modules.md`](docs/migration/modules.md) | Every CI3 module: controllers, tables, size, risks, migration order, known legacy bugs |
| [`docs/migration/local-setup.md`](docs/migration/local-setup.md) | Local XAMPP setup, tests, speed |
| [`docs/migration/legacy-patches/`](docs/migration/legacy-patches/) | Changes to apply by hand to the live CI3 app (SSO side, hotfixes) |
| [`docs/ui/design-system.md`](docs/ui/design-system.md) | Colours, components, page patterns, checklist for new screens |

## Contributing

1. Work on a branch; the main line is `main` (the migration currently lives on `laravel-migration`).
2. Write the test first, then the code. Keep `./vendor/bin/pest` green.
3. Run `npm run build` after view or CSS changes, and `graphify update .` after code changes.
4. Commit messages: `type(scope): what changed`, for example `feat(ui): …`, `fix(dashboard): …`, `docs: …`.
5. Never edit the live CI3 app from here. If CI3 needs a change, put it in `docs/migration/legacy-patches/` with
   instructions, and the team lead applies it.
