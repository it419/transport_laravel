# Document Management: side-by-side review

Spec §11.3. Reviewer: role 17 (the only non-admin role with the module). Open CI3 (`/transport/document/add_document`,
`/transport/document/document_log`) and Laravel (`/transport2/documents`, `/transport2/documents/issued`) on the same
database.

- [ ] For two categories, the same active vehicles with the same RC, permit and fitness statuses as CI3's page.
      `php artisan migration:compare documents` checks every category (2026-11-14: 532 vehicles identical; 1 vehicle
      whose record was saved under its old category shows it in Laravel, DM3).
- [ ] Change a status and save in Laravel: CI3's page shows it. "Apply to all" fills a paper's column without saving
      until Save (DM7); leaving or switching category with unsaved changes asks first.
- [ ] Permits and fitness certificates held at the office (or as photocopy) after their valid-up-to date are flagged
      "Expired on …"; the figure counts them (DM6).
- [ ] Papers issued out: the same 24 vehicles as CI3's issued list. Issue papers with a receipt: they show "Issued" in
      CI3's page and CI3's issue form shows the name, date and file. Mark returned: the papers are "At office" again in
      both; the history keeps the issue with both dates (DM4). An old-system issue can be closed too.
- [ ] CSV: the same columns as CI3's, for the category chosen (DM9).
- [ ] Permissions: role 17 sees both pages; a role without `add_document` / `document_log` within group 47 gets 403.

Deliberate differences from CI3 (DM1–DM9): `docs/superpowers/plans/2026-11-14-document-management.md`.
