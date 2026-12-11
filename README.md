# HelpCenter + HCK Support Platform

Dedicated source-control repository for the HelpCenter and HCK Ticket implementation used inside the existing Elessi WordPress child theme.

## Current baseline

The baseline is the latest archive supplied directly by the site owner:

- Archive: `elessi-theme-child-3 (1)(2).zip`
- SHA-256: `46c4830087bacfa6dcde4f15e292b1e9a6d6759845ccad224ab9455f861d8e0c`
- Components: HelpCenter 3.10.50, HCK Ticket 3.0.8, Cloudflare Worker `hck-cloudflare-api`
- Archive structure and limitations: [Source audit](docs/SOURCE-AUDIT.md)

**Important:** The supplied ZIP contains the `helpcenter/`, `hck-ticket/`, and `cloudflare-worker/` component directories, but not the child-theme root `style.css` or `functions.php`. It is not a complete child-theme package. The WordPress updater must therefore be a companion plugin that updates only these managed component folders and leaves the theme root and unrelated WooCommerce/theme files untouched.

## Architecture constraints

- Preserve HelpCenter and HCK as separate workflows with their existing tables, transcript formats, customer journeys, authorization checks and permissions.
- Preserve shared agent identity, availability, assignment and combined workload behaviour.
- Keep Ably as the realtime transport until a separately reviewed migration is completed.
- Keep WordPress/MySQL as the current live system of record. The bundled Cloudflare Worker is an archive/storage layer, not proof of a completed live database migration.
- Never commit access tokens, Worker secrets, customer data, database exports, or production logs.

## Release pipeline (planned)

1. Keep source changes on `development` until validated.
2. Run PHP lint, JavaScript syntax checks, Worker checks, package integrity and targeted tests.
3. Create a clean versioned release ZIP containing only the managed component folders.
4. Publish the ZIP as a GitHub Release asset.
5. Let a companion WordPress updater install approved versions with pre-update backup, integrity verification, rollback and an admin-visible changelog.
6. Deploy Worker changes only from reviewed release versions, using encrypted GitHub Actions secrets.

## Current status

- Repository access verified; `main` and `development` branches exist.
- Current uploaded source archive structurally audited and recorded in `docs/SOURCE-AUDIT.md`.
- The raw application source files have **not yet been imported into Git history**.
- CI, clean release packaging, GitHub Release automation, WordPress updater and Cloudflare deployment workflow are not yet implemented.
- Do not connect this repository to production auto-deploy until source import and updater tests are complete.
