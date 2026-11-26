# Hotfix round 2: what round 1 missed, and uploads in S3 mode

Found 2026-11-12 by the review of round 1 and the port of Service Schedule. Apply **after** the three round-1 patches
(`hotfix-strike-upload`, `hotfix-ported-modules-sql`, `hotfix-permissions`); `round2.patch` is built on top of them.

## Uploads: CI3 stores them in S3, where no type check ran

`application/config/s3.php` has S3 on (`'enable' => true`, `'storage' => 's3'`). In that mode `MY_Upload::do_upload`
sends the file straight to the bucket (`uploads/<folder>/<name>`) and **never runs CodeIgniter's own checks**, so
`allowed_types` was ignored everywhere, not only in Strike & Settlement. Round 1's `allowed_types` change therefore only
works with S3 off. Files in S3 are not run by the web server, so the round-1 "a .php upload runs on the server" risk
does not apply while S3 is on; the remaining risk is any file (HTML, SVG, executables) stored in the bucket and handed out
through CI3's links.

`MY_Upload.php` now checks the extension in S3 mode before uploading: refused when it is not in the controller's
`allowed_types`, and always refused for scripts and pages (`php…`, `phtml`, `phar`, `cgi`, `pl`, `py`, `sh`, `asp…`,
`jsp`, `js`, `html`, `htm`, `xhtml`, `svg`, `shtml`, `exe`, `bat`, `cmd`, `htaccess`).

## Permission checks round 1 missed

- **Formats:** `save_formats` (creates records and uploads files) needs `add_formats`; `formats_listing` needs `formats`;
  `do_multi_upload` was a **public** method, so `POST formats/do_multi_upload/<field>/<folder>/<types>/…` uploaded a file
  with types chosen in the URL. It is now private (not reachable by URL).
- **Material:** the six save/update methods need the list's add permission (`add_material_type`, `add_material_unit`,
  `add_material`), the three listings their list permission.
- **Interview:** the ids read from the URL in `add_interview` and the edit save are cast to numbers;
  `update_interview` no longer takes values from URL segments (`interview/update_interview/status/5` set
  `status = ''` on candidate 5).
- **Service Schedule:** `due_list_listing` (the due-list data) had no check; it needs `index`, like its page.
- **Strike & Settlement:** the academy lookup accepts `add_strike_settlement` too, so the add form works for a role
  that can add but not list.

## Apply

`bash "<scratchpad>/install-ci3-security.sh"` applies round 1 and round 2 in order (each step skipped when done). On
the live server: `git apply` the four patches in order from the CI3 root, and copy `uploads.htaccess`.
