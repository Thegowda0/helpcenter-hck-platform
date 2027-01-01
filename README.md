# HelpCenter + HCK Support Platform

This repository contains the standalone WordPress plugin that hosts HelpCenter knowledge base, human support and HCK Ticket workflows previously loaded from the Elessi child theme.

## Current source and release

- Current plugin source version: `0.2.14`.
- Installable plugin directory: `helpcenter-hck-platform/`.
- Plugin entry point: `helpcenter-hck-platform/helpcenter-hck-platform.php`.
- The plugin header and `HC_PLATFORM_VERSION` are kept in sync.
- Stable releases are built from `main` after the complete validation workflow passes.

## Product architecture

- HelpCenter and HCK retain separate ticket tables, transcript formats, customer journeys, permissions, access checks and workspace wrappers.
- Existing admin and customer workspaces render through their own wrappers and remain visually isolated from the Elessi theme.
- Ably remains the realtime transport.
- WordPress/MySQL remains the live system of record and write path.
- Cloudflare provides the configured storage, archive, mirror and limited-read pilot. Publishing a plugin release does not itself enable a database cutover or deploy Worker changes.
- The child theme retains unrelated functionality such as WooCommerce review customizations, product feedback, OTP and RMA code.

## WordPress updater

The plugin's GitHub updater checks stable releases from this public repository and uses WordPress' native Plugins / Dashboard → Updates flow.

- A release must include both `helpcenter-hck-platform-VERSION.zip` and its matching `.sha256` sidecar.
- SHA-256 is verified before WordPress extracts the update.
- No GitHub token is stored in WordPress.
- Automatic stable updates are enabled by default and can be disabled under **Tools → HelpCenter Platform Updates**.
- Install the updater bootstrap manually only on installations that predate the updater-enabled 0.1.1 release. Later releases are offered through the native updater.

## Development and release process

1. Make and validate changes on `development`.
2. Review and merge the intended changes into `main` without force-pushing or discarding main-only audit files.
3. Update the plugin header, `HC_PLATFORM_VERSION` and the matching top section in `helpcenter-hck-platform/CHANGELOG.md`.
4. The validation workflow runs on pushes and pull requests for both `development` and `main`.
5. A version-header change on `main` triggers **Build and publish WordPress plugin release**. That workflow runs the PHP, JavaScript, regression and Cloudflare Worker configuration checks, builds a single-root WordPress ZIP, computes SHA-256, and publishes the ZIP plus checksum asset as a stable GitHub Release.

A GitHub Release makes the update available to the plugin updater; it does not directly install the plugin on the live WordPress site. The site must have the updater-enabled plugin active and be able to reach GitHub over HTTPS.

## Cloudflare and production boundary

The Cloudflare Worker and D1 integration are not proof of a full live support-data migration. WordPress/MySQL remains authoritative for live writes and permissions. Enable transcript reads only after the configured shadow migration and parity checks pass. This repository release does not deploy the Worker or change production Cloudflare resources automatically.

Automated syntax and regression checks do not replace live WordPress browser testing, real account/permission checks, database concurrency tests, Ably delivery tests or production backup/restore verification.
