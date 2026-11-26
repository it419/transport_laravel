# Formats and Documents: side-by-side review

Spec §11.3. Reviewer: a staff member who uses Formats and Documents. Open CI3 (`/transport/formats/formats`) and
Laravel (`/transport2/formats`) side by side on the same database. Tick each line or note the difference.

- [ ] List: same formats, newest added day first, same names, file names and dates. Formats added on the same day are
      listed newest first in Laravel; CI3 shows them in no fixed order.
- [ ] Search: the same formats for "form", "kit" and a word that matches nothing.
- [ ] Add a format with a PDF in Laravel: it shows in CI3's list, and CI3's link opens the same file (both apps use
      CI3's `assets/uploads/formats/format_doc_document`; set `LEGACY_UPLOADS_PATH` in `.env`).
- [ ] Edit the name in Laravel: CI3 shows the new name; the file is unchanged.
- [ ] Replace the file in Laravel: CI3 opens the new file. The old file stays on disk (decision F5).
- [ ] Remove a format in Laravel: it disappears from CI3's list too (status 0, as CI3's own delete).
- [ ] Open a PDF and an image: they open in the browser. Open a Word or Excel format: it downloads (F7).
- [ ] A format whose file is only on the live server says so, instead of a broken link (F3).
- [ ] Permissions: for admin and two office roles, the same people can open the list, add, edit, view and remove as
      in CI3 (with F6: edit needs both add_formats and update_formats).
- [ ] `php artisan migration:compare formats` reports "All … cases match." (2026-11-11, local: 25 formats, 12 for "form").

Deliberate differences from CI3 (decisions F1–F7): `docs/superpowers/plans/2026-11-11-formats-and-documents.md`.
