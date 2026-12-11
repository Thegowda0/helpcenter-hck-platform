# Archived child-theme source archive audit (superseded)

> Historical record only. This was the earlier child-theme overlay review. The site owner later supplied a plugin-conversion package and confirmed that the standalone plugin runs. The current updater workflow is documented in README.md and docs/UPDATE-PIPELINE.md.

## Identity

- User-provided archive: `elessi-theme-child-3 (1)(2).zip`
- Archive size: 3,619,507 bytes
- SHA-256: `46c4830087bacfa6dcde4f15e292b1e9a6d6759845ccad224ab9455f861d8e0c`
- ZIP entries: 1,226
- Files: 1,059
- Expanded file size: 10,472,852 bytes
- This archive supersedes the previously discussed V157 archive for this repository baseline.

## Included component directories

| Directory | Files | Main version / identity |
|---|---:|---|
| `helpcenter/` | 1,011 | HelpCenter `3.10.50` |
| `hck-ticket/` | 43 | HCK Ticket `HCK_VERSION 3.0.8`; rewrite marker `3.0.9-proxy-login-route` |
| `cloudflare-worker/` | 5 | Worker `hck-cloudflare-api`; compatibility date `2026-11-01` |

The archive contains no child-theme root `style.css` or root `functions.php`. It is a component overlay intended to sit inside the existing Elessi child theme, not a complete, directly installable WordPress theme ZIP.

## Contents and cleanup flags

- 829 PHP files, 14 JavaScript/CSS files, documentation, Composer metadata and lock file, Cloudflare Worker code/migrations, and bundled Composer dependencies.
- 827 files are under `helpcenter/vendor/`; retain the runtime dependencies in deployable packages unless a verified build step replaces them.
- 14 backup/rollback source files with `.bak`-style names.
- One nested archive: `helpcenter/HelpCenter-Agent-Realtime-Relay-Fix.zip`.
- Historical patch notes and implementation documents are included.

The backup files and nested ZIP should be excluded from the clean deployment artifact after their useful history is retained in Git or release notes. Do not delete them from this original user archive.

## Preliminary security scan

A static pattern scan did not identify obvious GitHub personal access tokens, AWS access keys, or WordPress authentication salts. The PEM marker found in `helpcenter/vendor/web-token/jwt-library/Core/Util/ECKey.php` was inspected: the vendor code constructs PEM header/footer strings as part of a key-encoding function; it is not an embedded private-key value. A full secret review is still required before source publication or deployment.

## Cloudflare scope confirmed by bundled documentation

The bundled Worker README describes the current Cloudflare work as a hardened archive/storage layer. It explicitly says that live HelpCenter conversations, HCK tickets, messages, assignments, availability, read states, attachment metadata and permissions still use WordPress/MySQL, with Ably remaining the realtime transport. This repository must not imply that the live support database has already migrated to Cloudflare.

## Safe update boundary

The future WordPress updater must update only the managed component directories:

- `helpcenter/`
- `hck-ticket/`
- `cloudflare-worker/` (Worker deployment source/configuration only)

It must not replace the Elessi child theme root, `functions.php`, `style.css`, WooCommerce code, or unrelated theme assets. The first release must create a timestamped backup of the managed directories and provide rollback before any file replacement.

## Validation status

This audit covers ZIP structure, selected version declarations, bundled project documentation, and a preliminary static secret-pattern scan. Local syntax checks are recorded separately in [SOURCE-VALIDATION.md](SOURCE-VALIDATION.md). No live WordPress, database, Ably, browser, or Cloudflare deployment test has been performed.


## Version metadata discrepancy

In `hck-ticket/hck-loader.php`, the file header comment says `@version 3.0.7`, while the runtime constant is `HCK_VERSION = 3.0.8`. The audit records the runtime constant as the current HCK version; the stale header should be reconciled during the first source cleanup, not silently changed as part of this import.
