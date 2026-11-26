# Notification Management: side-by-side review

Spec §11.3. Reviewers: an admin (all pages) and a staff member whose role holds `notification`, `add_notification`,
`edit_notification`, `delete_notification`, `change_notificaton_status` and `viewed_notification` (menu group 18).
Open CI3 (`/transport/notification/notification`) and Laravel (`/transport2/notifications`) on the same database.

- [ ] List: the same notices (active and switched off), newest first, with the same role, text, document and date.
- [ ] Filters: the same rows for a role and for a word in the text.
- [ ] "Seen by X of Y": X matches the people on CI3's viewed page who still have that role; Y is the role's active,
      approved staff. The seen page also lists who has not seen it yet (NT1).
- [ ] Add a notice in Laravel with a PDF: CI3's list shows it and its document (`assets/uploads/notification/
      notification_document`, S3 in production); CI3's staff dashboard pops it up for that role.
- [ ] Edit in Laravel: the text and role change, the document stays unless replaced; a replaced one is deleted as in CI3.
- [ ] Switch off / on and delete ask first (confirm dialog) and act only on that notice (CI3 acted on any table by URL).
- [ ] A staff member of the role presses "OK, I've read it" on the Laravel dashboard: CI3's viewed page lists them, and
      CI3's popup no longer shows that notice to them (same `display_notification` row, NT2). Pressing again adds nothing.
- [ ] The dashboard's Document link opens the file through Laravel for the role's staff; another role gets 403.
- [ ] WhatsApp to a role (admin): Preview lists the active staff with a usable number and those left out; Send sends one
      message to all, and CI3's `whatsappmessage` table gets the row (NT3). A non-admin gets 403 (CI3 let anyone in).
- [ ] WhatsApp image / video (admin): Preview counts the CSV's numbers and shows the lines that are not numbers; Send
      sends each one and CI3's `whatsapp_attachment_logs` gets the counts (NT4). More than 200 numbers are refused.
- [ ] Bulk message (admin): the same numbers are queued as in CI3 (`whatsapp_bulk_message_queue`), the status page sends
      25 at a time and pauses while UltraMsg's queue is over 20; closing the page, the scheduler finishes the batch (NT5).
      The log lists every batch with CI3's counts; an emoji in the message is kept.
- [ ] Home: admins see "bulk messages still sending"; others with the list see "notices switched on".
- [ ] `php artisan migration:compare notifications` reports "All 4 cases match."

Deliberate differences from CI3 (NT1–NT6): `docs/superpowers/plans/2026-11-23-notification-management.md`.
