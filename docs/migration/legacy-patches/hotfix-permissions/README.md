# Hotfix: permission checks in CI3 Interview and Strike & Settlement

Found 2026-11-12 in the security check of the ported modules. Apply **after** `hotfix-strike-upload` and
`hotfix-ported-modules-sql` (this patch is built on top of them).

**What was wrong.** These CI3 endpoints let any signed-in user in, whatever their role:

- Interview: `save_interview` (add/edit a candidate), `interview_listing` (the list data), `csv_download`,
  `approve_candidate` / `save_approve_candidate`, `unapprove_candidate` / `save_unapprove_candidate` (CI3 only hid the
  buttons), and `change_status`, which sets `status` on any table named in the URL.
- Strike & Settlement: every method (the controller never calls `accessauth`).

**The fix (`permissions.patch`, 15 lines marked `HOTFIX (permissions)` / `HOTFIX (any-table status)`):**

- Interview: saving needs `add_interview`; the list data and the CSV need `interview`; approve/unapprove need role
  admin, hr or office_assistant (the roles CI3 shows those buttons to); `change_status` only for
  `interview_candidate.int_id`, status 0/1, with `update_interview`.
- Strike & Settlement: the list, its data and the academy lookup need `strike_settlement`; adding, editing and
  resolving need `add_strike_settlement` (today only role 8, maintenance in charge, has them).

Refused requests get HTTP 403 ("You are not allowed to do this."). The same rules as the Laravel versions.

**Apply:** the round-1 install script applies all three hotfixes in order:
`bash "<scratchpad>/install-ci3-security-round-1.sh"`. On the live server: `git apply` the three patches in the order
above from the CI3 root, and copy `hotfix-strike-upload/uploads.htaccess` to `assets/uploads/.htaccess`.
