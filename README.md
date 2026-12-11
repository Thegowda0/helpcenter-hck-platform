# HelpCenter + HCK Support Platform

Dedicated source-control repository for the HelpCenter and HCK Ticket implementation used inside the existing Elessi WordPress child theme.

## Current baseline

The current source archive was supplied directly by the site owner:

- Archive: `elessi-theme-child-3 (1)(2).zip`
- SHA-256: `46c4830087bacfa6dcde4f15e292b1e9a6d6759845ccad224ab9455f861d8e0c`
- HelpCenter version: `3.10.50`
- HCK Ticket version: `3.0.8`
- Cloudflare Worker: `hck-cloudflare-api`
- Detailed archive audit: [docs/SOURCE-AUDIT.md](docs/SOURCE-AUDIT.md)

The archive contains `helpcenter/`, `hck-ticket/`, and `cloudflare-worker/`. It does **not** contain the child-theme root `style.css` or `functions.php`. It is therefore a component overlay, not a complete child-theme ZIP.

## One-time source import

1. On the `development` branch, upload the supplied ZIP to `incoming/elessi-theme-child-3 (1)(2).zip`.
2. Open **Actions** and run **Import current HelpCenter + HCK source** from the `main` branch.
3. The workflow imports only the three managed component folders, excludes historical backup files and the nested ZIP, runs static syntax/configuration checks, then commits the source to `development`.

The import workflow is in [`.github/workflows/import-source.yml`](.github/workflows/import-source.yml). It does not deploy to production.

## Safe update boundary

A future companion WordPress updater must update only:

- `helpcenter/`
- `hck-ticket/`
- `cloudflare-worker/` (deployment source/config only)

It must preserve the child-theme root, WooCommerce code, and unrelated theme files. It must create and verify a pre-update backup, provide rollback, and show the release changelog before any production files are changed.

## Architecture constraints

- Preserve separate HelpCenter and HCK workflows, tables, transcript formats, customer paths and permissions.
- Preserve shared agent identity, availability, assignment and combined workload behaviour.
- Keep Ably as the realtime transport until a separately reviewed migration is complete.
- Keep WordPress/MySQL as the current live system of record. The bundled Worker documentation describes archive storage, not a completed live database migration.
- Never commit credentials, Worker secrets, customer data, production logs or database exports.

## Status

- Repository and `main` / `development` branches created and write access verified.
- Current archive structurally audited; audit and import workflow committed.
- The application source tree has **not yet been imported**. Production auto-updates, release packaging, WordPress updater and Cloudflare deployment are not enabled.
