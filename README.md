# HelpCenter + HCK Support Platform

This repository contains the standalone WordPress plugin that hosts the HelpCenter and HCK Ticket system previously loaded from the Elessi child theme.

## Product architecture

- Installable plugin folder: `helpcenter-hck-platform/`
- Plugin entry point: `helpcenter-hck-platform/helpcenter-hck-platform.php`
- The HelpCenter and HCK codebases remain separate. Their ticket tables, transcript formats, customer journeys, permissions, access checks, and workspace wrappers are preserved.
- Existing admin and customer workspaces render through their own wrappers and remain visually isolated from the Elessi theme.
- Ably remains the realtime transport.
- WordPress/MySQL remains the live system of record. The bundled Cloudflare Worker is not evidence of a completed live support-data migration.
- The child theme retains unrelated functionality such as WooCommerce review customizations, product feedback, OTP and RMA code.

## Current versions

- Installed working baseline confirmed by the site owner: `0.1.0-alpha1`
- Updater bootstrap package prepared: `0.1.1`
- The updater-enabled source package is not yet committed to this repository. See [one-time source import](incoming/README.md).

## GitHub updater

Version 0.1.1 adds an updater inside the plugin:

- Checks the latest published stable GitHub Release.
- Publishes updates through the native WordPress Plugins / Dashboard → Updates system.
- Requires both the versioned plugin ZIP and matching `.sha256` sidecar asset.
- Downloads the package and verifies SHA-256 before WordPress unpacks it.
- Uses the public GitHub repository; no GitHub token is stored in WordPress.
- Automatic installation is enabled by default and can be disabled at **Tools → HelpCenter Platform Updates**.

The updater bootstrap itself must be installed once manually over 0.1.0-alpha1. After that, future published stable releases can be installed automatically by WordPress.

## Development and releases

1. Upload the updater-enabled 0.1.1 ZIP to `incoming/` on the `development` branch.
2. Run **Import working WordPress plugin source** from GitHub Actions on `main`. This imports and validates the plugin source into `helpcenter-hck-platform/` on `development`.
3. Review the source and its validation workflow result.
4. Run **Build and publish WordPress plugin release** from `main`, providing the exact version in the plugin header and release notes.
5. GitHub Actions builds `helpcenter-hck-platform-VERSION.zip`, calculates its SHA-256 checksum, and publishes both as a GitHub Release asset.

Only the release workflow publishes a version that WordPress can install. A normal commit does not deploy to the website.

## Current status

- Public repository and `main` / `development` branches are ready.
- Import and release workflows are configured on `main`.
- The working 0.1.1 updater bootstrap ZIP has been built and statically validated locally.
- One-time plugin source upload/import is pending.
- The first 0.1.1 GitHub Release is not yet published.
- The installed 0.1.0-alpha1 plugin does not yet contain the updater; install 0.1.1 once after the first release is published.
