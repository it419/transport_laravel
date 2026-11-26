# Issue Notice: side-by-side review

Spec §11.3. Reviewers: a staff member with `issuenotice`, `issue_notice`, `update_issue_notice` and
`deactivate_issuenotice` in the Issue Notice group, and an admin. Open CI3 (`/transport/issuenotice/issuenotice`) and
Laravel (`/transport2/notices`) on the same database.

- [ ] List: the same notices for each reviewer (people of their academies; CTS notices for the admin only), newest
      first; CI3's year + month filter gives the same notices as Laravel's (Laravel shows each notice once).
- [ ] Issue a notice to a staff member in Laravel: it shows in CI3's list; the person gets CI3's WhatsApp text and the
      document; the notice page records both messages.
- [ ] Issue one to a vendor: as above, with the vendor's number.
- [ ] Edit a notice in Laravel without a new document: CI3 still shows its document; the change is listed on the
      Laravel notice page; the creator is unchanged.
- [ ] Delete a notice in Laravel: it leaves CI3's list; the reason is recorded.
- [ ] CSV: the same rows as the filtered list; a description starting with `=` is not a formula.
- [ ] `php artisan migration:compare notices` reports "All 3 cases match."

Deliberate differences from CI3 (IN1–IN7): `docs/superpowers/plans/2026-11-20-issue-notice.md`.
