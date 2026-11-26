# Vendor Management: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds `vendor`, `add_vendor`, `edit_vendor`,
`view_vendor`, `verify_vendor`, `download_vendor`, `assign_vendor`, `delete_assign_vehicle`, `discontinued_vendor` and
`continue_vendor` (menu group 7), an office assistant (who may discontinue), and an admin.
Open CI3 (`/transport/vendor/vendor`) and Laravel (`/transport2/vendors`) on the same database.

- [ ] List: the same active vendors of the user's academies, newest first, with zone, academy, name and Approved / Not
      Approved, code, PAN, GST, mobile and vehicles; the same rows for an academy, assigned / not assigned, approval
      and a keyword (name, code, mobile, PAN).
- [ ] Add in Laravel: "Check PAN" fills the name on the PAN when it is valid and linked with Aadhaar; the vendor shows in
      CI3's list with a KL code, its zone, Not Approved, and CI3's view shows its documents and PAN as verified.
- [ ] A PAN another vendor has is refused; a PAN changed after the check is saved as not verified.
- [ ] Edit in Laravel: CI3 shows the change; the vendor code and "created by" stay (CI3 changed both).
- [ ] Approve / Unapprove on the vendor page (after the confirm dialog) shows in CI3.
- [ ] Vehicles: only approved vendor vehicles that no other approved vendor has are offered; assigning shows in CI3's
      vehicle pages and payments for that vehicle, and the vendor gets the WhatsApp ending with the toll-free number;
      taking one off (after the confirm dialog) frees it.
- [ ] Discontinue (office assistant, with remarks): the vendor moves to the discontinued list in both apps, keeps its
      vehicles; Continue puts it back, not approved.
- [ ] CSV: CI3's 13 columns, every vendor of the user's academies, GST and account with the leading apostrophe.
- [ ] Another academy's vendor cannot be opened, edited, approved, discontinued or given vehicles by URL (CI3 allowed it).
- [ ] `php artisan migration:compare vendor` reports "All 7 cases match."

Deliberate differences from CI3 (VN1–VN5): `docs/superpowers/plans/2026-11-25-vendor-management.md`.
