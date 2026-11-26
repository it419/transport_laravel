# Notification Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Notification` (module #16: notices to a role, WhatsApp messages to a role, WhatsApp image/video to
a CSV of numbers, bulk WhatsApp documents to a CSV of numbers) to Laravel, with the user's three improvements.

**Architecture:** module pattern of spec §9: `app/Queries/Notification/NotificationQuery`, `app/Services/Notification/
{Notifications, RoleMessages, NumberLists, AttachmentSends, BulkMessages}`, `app/Livewire/Notification/{NotificationList,
NotificationForm, NotificationSeen, RoleMessageForm, AttachmentForm, BulkMessageForm, BulkStatus, BulkLog}`, a controller
for the notice document, an Artisan command for background bulk sending. Rows stay in CI3's tables in CI3's shapes.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4, `x-ui` components, the Laravel scheduler.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§9 module pattern, §11 parity).

## Where things live (for the user, who is learning Laravel)

| Piece | File(s) |
|---|---|
| Old CI3 code (reference only) | `legacy/application/controllers/Notification.php`, `legacy/application/views/admin/notification_management/` |
| URLs | `routes/web.php` (`notification.*`), `routes/console.php` (the every-minute schedule) |
| Screens | `app/Livewire/Notification/*.php` + `resources/views/livewire/notification/*.blade.php` |
| Reads | `app/Queries/Notification/NotificationQuery.php` |
| Writes and sending | `app/Services/Notification/*.php`, WhatsApp through `app/Integrations/WhatsApp/` |
| Background sender | `app/Console/Commands/SendBulkMessages.php` |
| Tests | `tests/Feature/Notification/`, `tests/Browser/NotificationBrowserTest.php` |
| Checks and docs | `docs/migration/parity/notification.md`, `docs/migration/security.md`, `app/Migration/Parity/NotificationComparison.php` |

## Global Constraints

- Menu group 18. Notices use CI3's slugs: `notification` (list, seen page, document), `add_notification` (add),
  `edit_notification` (edit), `delete_notification` (delete), `change_notificaton_status` (activate / deactivate; CI3's
  spelling). The WhatsApp message, WhatsApp attachment, bulk message and bulk log pages are not in CI3's `menu` table:
  CI3's hand-written admin sidebar shows them and checks no permission at all. Laravel: **admins only**, added to the
  admins' Notification group in `LegacyMenu`.
- `notification`, `display_notification` and `whatsappmessage` have no AUTO_INCREMENT: ids from `LegacyIds`.
- `whatsappmessage` is utf8 (no emoji: `StorableText`); `notification`, `display_notification` and the bulk log are
  utf8mb4.
- Uploads through `LegacyUploads`: notices `notification/notification_document` (PDF/JPG/PNG), attachments
  `whatsapp_attachments` (image or video), bulk `bulk_message` (CI3's document list). Checked by content (the whole
  file; Office files refused when macro-enabled). Up to 10 MB, the limit every module shares (`LegacyUploads::MAX_KB`;
  Livewire's own upload limit is about 12 MB), where CI3 allowed 16 MB.
- Review fixes (2026-11-23): each bulk row is claimed (status 0 -> 2) before it is sent and the counts move per row;
  a tick stops claiming after 90 s and its lock lasts 600 s; the attachment log is written first and kept up to date;
  the preview step is a locked property; CSV numbers must come out as 91 + 10 digits (a BOM is ignored).
- Migrations only create `lv_` tables; all SQL bound; tests never send WhatsApp (`FakeWhatsApp`) or touch S3.

## Decisions (user answers 2026-11-23 and deliberate differences)

- **NT1 Notices "seen / not seen" (user):** each notice shows "Seen by X of Y": Y = active, approved staff of the role,
  X = those with a `display_notification` row (viewed = 1). The seen page lists both groups with names and the time seen.
- **NT2 Recording "seen" in Laravel:** the Laravel dashboard's newest notice gets CI3's **OK** button, which inserts the
  same `display_notification` row as CI3's `disable_notification` (once per staff member and notice). Without it the
  numbers would stop growing once staff use Laravel.
- **NT3 WhatsApp to a role (user: show recipients first):** pick the role, type the message, **Preview** shows "This
  goes to N active staff" with their names and lists anyone without a usable mobile number; **Send** then sends exactly
  as CI3 (one gateway call to the comma-joined `+91` numbers) and records the `whatsappmessage` row when the gateway
  accepts it.
- **NT4 WhatsApp image / video to a CSV (user: recipients first):** after the upload, a preview of "N numbers" and the
  lines that are not numbers; **Send** sends one by one as CI3 and records `whatsapp_attachment_logs` with the counts.
- **NT5 Bulk documents (user: same as CI3, and it keeps sending when the page closes):** CSV parsing, queueing (500 rows a
  time) and 25-per-tick sending exactly as CI3, pausing when UltraMsg's own queue is over CI3's threshold. Ticks come
  from the open status page (as CI3) **and** from `notification:send-bulk`, run every minute by the Laravel scheduler.
  One cache lock per batch makes sure the page and the scheduler never send the same rows. The scheduler needs one
  Windows Task Scheduler entry (`php artisan schedule:run` every minute), set up by the owner.
- **Not ported here:** `Messages::send_message` (a Firebase push relay called by the apps, no sign-in) belongs to the
  mobile-API phase (user decision 2026-11-11); its open access is logged in `docs/migration/security.md`.
- **NT6 Hardening:** CI3's `delete_row` / `change_status` act on any table by URL: Laravel deletes and toggles only a
  notice. Saving a notice checks `add_notification` (CI3's check was commented out). Rate limits on every send.

## Tasks

1. `NotificationQuery` (list with role filter and search, find, roles, seen counts, seen / not-seen lists) + tests.
2. `Notifications` service (create with `LegacyIds`, update keeping or replacing the document, status, delete) +
   `NotificationList`, `NotificationForm` (full width, side panel: the role's recent notices and staff count),
   `NotificationSeen`, document controller, routes + tests.
3. Dashboard **OK** button (NT2) + tests.
4. `WhatsAppClient::sendVideo()` and `queueSize()` (UltraMsg + fake) + `RoleMessages` + `RoleMessageForm` (NT3) + tests.
5. `NumberLists` (CI3's CSV rules) + `AttachmentSends` + `AttachmentForm` (NT4) + tests.
6. `BulkMessages` (queue, tick with lock) + `BulkMessageForm`, `BulkStatus` (polling), `BulkLog`, the command and its
   schedule (NT5) + tests.
7. Menu: admin-only extras in `LegacyMenu`, `PortedPages`, `Navigation::ROUTE_AREAS`, Home figure in
   `ManagementFigures` (bulk batches still sending), browser tests, parity case, security log, docs, `migration:check`.
