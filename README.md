# HelpCenter + HCK Support Platform

This repository is the dedicated source-control home for the HelpCenter and HCK Ticket Center implementation used with the Elessi WordPress child theme.

## Source baseline

The currently identified latest full child-theme archive in the project library is:

- `elessi-theme-child-ai-support-agents-v157-responsive-ticket-header.zip`
- Archive size: 3,066,750 bytes
- Baseline identified: 2026-11-17
- Intended installation location: the existing Elessi child-theme directory.

**Important:** This initial repository bootstrap does not yet contain the extracted application source tree. The source archive must be imported and reviewed before this repository can be used for code changes or WordPress deployments. Do not install or deploy from this repository yet.

## Architecture constraints

- Preserve the existing HelpCenter and HCK ticket workflows, schemas, transcript formats, permissions, and access checks.
- Keep Ably as the realtime transport unless a separately reviewed change explicitly replaces it.
- Keep WordPress/WooCommerce functionality intact.
- Cloudflare Worker, D1, R2, and Queues changes must be versioned with the application code and deployed only after validation.
- Never commit credentials, API tokens, Worker secrets, customer data, database dumps, or production logs.

## Planned delivery pipeline

1. Import and audit the complete source baseline.
2. Develop changes on a development branch.
3. Run PHP lint, JavaScript syntax checks, package integrity checks, and targeted tests.
4. Build a versioned release ZIP preserving the existing child-theme folder structure.
5. Install approved releases through a WordPress updater with backup and rollback protection.
6. Deploy Cloudflare Worker changes through GitHub Actions using encrypted GitHub secrets.

## Current status

- Repository created and write access verified.
- Initial project documentation added.
- Source import, updater implementation, CI validation, and Cloudflare deployment workflow are not yet complete.
