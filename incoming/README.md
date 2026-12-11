# One-time source import

On the `development` branch, upload the current archive supplied in this conversation into this folder without renaming it:

`elessi-theme-child-3 (1)(2).zip`

The full repository path must be:

`incoming/elessi-theme-child-3 (1)(2).zip`

Then open the repository's **Actions** tab, select **Import current HelpCenter + HCK source**, keep the workflow branch set to `main`, and run it with the default archive path.

The workflow checks ZIP paths, imports only `helpcenter/`, `hck-ticket/`, and `cloudflare-worker/`, excludes historical backup files and the nested ZIP archive, runs PHP/JavaScript/Worker configuration checks, then commits the imported source to `development`.

It does not deploy to WordPress or Cloudflare.
