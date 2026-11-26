# Hotfix: Strike & Settlement accepts any file, including .php

> **Correction (2026-11-12, round 2):** CI3 has S3 storage on (`application/config/s3.php`). In that mode
> `MY_Upload::do_upload` sends files straight to S3 and never runs CodeIgniter's type check, so the `allowed_types`
> change below only matters with S3 off, and the "runs on the server" scenario does not apply while S3 is on (files are
> not on the web server). The S3-mode check is in `hotfix-round2` (`MY_Upload.php`). The `.htaccess` stays as a guard
> for the day S3 is switched off.

Found 2026-11-12 while porting module 4 (Strike & Settlement).

**The problem.** `Strikesettlement::do_upload_document()` is called with `allowed_types = '*'` (three places: new
record, edit, mark resolved). CodeIgniter's Upload library then accepts any file and keeps its extension
(`<time>_<original name>`), saving it under `assets/uploads/strikesettlement/...`, which Apache serves directly. Nothing
in `assets/uploads` stops a `.php` file from being run, and the controller checks no permission (only "signed in").
So any signed-in staff account (or anyone with a stolen one) could upload a PHP file and run code on the server.

**The fix (two parts, both small):**

1. `strike-upload-types.patch`: the three calls accept `pdf|jpg|jpeg|png|doc|docx|xls|xlsx` only.
2. `uploads.htaccess` → `assets/uploads/.htaccess`: Apache refuses to serve or run script files (`.php`, `.phtml`,
   `.phar`, `.cgi`, …) from any upload folder. This also protects every other module's uploads.

**Apply locally** (backs up the controller, applies the patch, checks syntax, installs the `.htaccess`, then checks
that a script in the uploads folder is refused and an existing image still loads):

    bash "<scratchpad>/install-strike-hotfix.sh"

**On the live server:** the same two steps. Then look for scripts that may already have been uploaded:

    find assets/uploads -type f \( -iname '*.php*' -o -iname '*.phtml' -o -iname '*.phar' \) -ls

Anything listed there was never a legitimate upload; keep a copy for investigation, then remove it.

**If uploads stop loading after the `.htaccess`** (HTTP 500 on images): the server does not allow `Require`/`Order` in
`.htaccess` (`AllowOverride` without `AuthConfig`/`Limit`). Remove the file and put the same `<FilesMatch>` block in
the virtual host configuration instead.

**Undo:** copy `Strikesettlement.php.pre-strike-hotfix.*.bak` back and delete `assets/uploads/.htaccess`.
