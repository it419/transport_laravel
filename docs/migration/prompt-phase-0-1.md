Implement Phases 0 and 1 of the Laravel migration in `c:\xampp\htdocs\transport2`.

## Read first
1. `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. This is the approved design and the source of truth; don't redesign it. If something in it is wrong or impossible, stop and tell me.
2. `CLAUDE.md`. It describes the CI3 app that is moving to `legacy/`.

## Decisions already made
- **Laravel 13 on PHP 8.3+.** Local XAMPP has PHP 8.2.12. Before installing anything, check `php -v`. If it is still 8.2, stop and give me upgrade steps for XAMPP on Windows; don't try to upgrade PHP yourself.
- Livewire 4, plus Filament 5's **standalone** Table, Form and Action packages (not the Filament panel). Pest for tests.
- The database is the existing `transport2` MySQL database. Credentials are in `application/config/database.php`; copy them into `.env`, never into committed files.

## Process
1. Use the `superpowers:writing-plans` skill to write an implementation plan for **Phase 0 and Phase 1 only** (spec §10), saved to `docs/superpowers/plans/`. Show it to me and wait for my approval before changing any files.
2. After approval, execute the plan task by task with TDD where it applies (`superpowers:test-driven-development`), committing after each task.
3. Use `superpowers:verification-before-completion` before saying any phase is done.
4. Stop when Phase 1 is complete. Don't start the pilot module.

## Phase 0: the parts that are easy to get wrong
- **Baseline commit first.** `transport2` is already a git repo with one commit (the spec). Before moving anything, extend `.gitignore` so large and runtime content stays out of git (`uploads/`, `student-uploads/`, `known_faces/`, `vendor/`, `ci_sessions/`, `sql_cache/`, `application/cache/`, `mysql/`, PDFs and SQL dumps at the root, any archive files). Check folder sizes first. Then commit the CI3 copy as-is.
- **Moving files:** move the CI3 code (`application/`, `system/`, `index.php`, `.htaccess`, `assets/` and the other CI3 root files) into `legacy/` with `git mv`, so history is kept. Keep `docs/`, `graphify-out/`, `.claude/` and `CLAUDE.md` at the root. List exactly what you will move and what you will keep, and confirm with me before running the move.
- Install Laravel into the existing folder. `composer create-project` needs an empty directory, so create it in a temporary folder and move the files in, without overwriting `docs/`, `.claude/` or `.git/`.
- Set `DB_PREFIX` handling so Laravel's own tables are created as `lv_*` (spec §6). Only run migrations that create `lv_` tables, and **never** a migration that alters an existing table.
- Create `transport2_test` from `mysqldump --no-data transport2`, saved as `tests/schema.sql`. Tests use `DatabaseTransactions`, not `RefreshDatabase`.
- Build the module inventory at `docs/migration/modules.md` from `legacy/application/config/routes.php`, the controllers and graphify. For each module, record its controllers, tables, integrations, hard-coded staff IDs, size, and a suggested migration order. Recommend a pilot module (small, self-contained, with a listing, a form and a report), but don't build it.

## Phase 1: the parts that are easy to get wrong
- Port the OTP login from `legacy/application/controllers/Adminlogin.php` (`verifyUser_2`) **without** the master password (L35), the OTP shortcut for `staff_id = 1` (L143), or the reversible `encoder()` passwords (spec §7). Use a custom user provider over the `staff` table.
- Port the `menu` gate exactly as described in spec §8, including the case where role 14 has no `office_staff_permission` row. Write tests for every branch before implementing it. `permission_data` is PHP-serialized: unserialize with `allowed_classes => false`.
- SSO bridge, as in spec §7: HMAC-SHA256 token, 60-second expiry, single-use nonce in `lv_sso_nonces`, and the shared secret read from `.env`.
- The CI3 side of the bridge (`Sso.php`, plus the shared-secret config) goes in `docs/migration/legacy-patches/`, ready to copy into the live app. It must build the same `admininfo` array as `verifyUser_2`. **Don't edit `c:\xampp\htdocs\transport` or anything in production.** Tell me when the patch is ready; I'll apply it myself.
- Main layout: Livewire, with a menu where every module links to its CI3 URL (base URL from `.env`, `LEGACY_URL`) through the bridge.

## Rules
- Exploring code: per `CLAUDE.md`, run `graphify query "<question>"` before grepping or reading source files, and put this rule in every subagent prompt that explores code. After the move, the graph's file paths point to the old locations. Prefix them with `legacy/`, and run `graphify update .` after code changes.
- Never port string-concatenated SQL as-is; always use bindings.
- Don't change business behaviour. If you find a bug in legacy code, record it in `docs/migration/modules.md` and keep going.
- Ask me before anything that is hard to undo: deleting files, dropping or altering tables, touching the live `transport` app, or pushing anywhere.

## Done when
- Laravel serves pages from `transport2` against the real `transport2` database.
- I can log in with OTP on Laravel, click a menu item, and land in the CI3 app already logged in, and come back the other way.
- `menu` gate tests pass for every branch, and the full Pest suite is green (show me the output).
- `docs/migration/modules.md` exists with a recommended pilot module.
- The CI3 patch is in `docs/migration/legacy-patches/`, with instructions for applying it.
