# One-time source import

Upload the current archive supplied in this conversation to this folder using this exact filename:

`current-source.zip`

The full path on the `development` branch must be:

`incoming/current-source.zip`

Then open the repository's **Actions** tab, select **Import current HelpCenter + HCK source**, keep the workflow branch set to `main`, and run it.

The workflow checks the ZIP paths, imports only `helpcenter/`, `hck-ticket/`, and `cloudflare-worker/`, excludes backup files and nested ZIP archives, runs PHP/JavaScript/Worker configuration checks, and commits the imported source to `development`.

It does not deploy to WordPress or Cloudflare.
