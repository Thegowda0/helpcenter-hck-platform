# HelpCenter + HCK Support Platform — standalone plugin

This package moves the HelpCenter and HCK Ticket system out of the Elessi child theme and into a standalone WordPress plugin.

## Preserved behaviour

- HelpCenter routes remain `/helpcenter/`, `/helpcenter/admin/`, `/support-agent/`, and the existing article/search/workspace routes.
- HCK customer and agent/admin routes remain under `/ticket/`.
- The existing HelpCenter and HCK standalone wrappers remain responsible for rendering their own complete HTML, CSS, JavaScript, navigation and responsive layout.
- The HelpCenter and HCK codebases retain separate database tables, transcript formats, customer flows, permissions and access checks.
- Existing Ably realtime integration and Cloudflare archive/storage integration are retained.
- The existing WooCommerce My Account Support Tickets endpoint and HCK admin-bar shortcuts are moved into the plugin integration layer.

## Important migration notes

1. Do not activate this plugin while the old HelpCenter/HCK code is still being loaded from the child-theme `functions.php`. Use the supplied cleaned `functions.php` once, or remove the support-only loader/integration blocks identified in `MIGRATION.md`.
2. Your current Nginx server must deny direct HTTP access to `/wp-content/uploads/helpcenter-private/` before new HelpCenter attachments are saved there. Add the location block shown in `MIGRATION.md`, then run `nginx -t` and reload Nginx. Apache protection files are generated automatically; Nginx does not read `.htaccess`.
3. Keep the old theme `helpcenter/` and `hck-ticket/` folders backed up until the new plugin has passed live tests. The plugin retains fallback reads for old HelpCenter attachment files in the former theme folder and existing uploads-private storage.
4. Activate the plugin after the theme support loaders are removed. Activation registers the existing rewrite routes and flushes rewrite rules.
5. Deactivation does not delete support tables, ticket transcripts, articles, settings, or attachment data.

## Runtime requirements

- WordPress 6.4+
- PHP 8.2+
- Existing site database and WordPress user accounts
- Ably and Cloudflare credentials remain in WordPress settings; no secrets are included in this package.

## GitHub updates

Starting with version 0.1.1, the plugin checks the public GitHub repository `Thegowda0/helpcenter-hck-platform` for the latest published stable release. WordPress displays available releases through its normal Plugins and Dashboard Updates screens.

- The updater is built into the plugin; no separate updater plugin or GitHub token is required for this public repository.
- The Tools → HelpCenter Platform Updates page allows administrators to turn automatic installation of stable releases on or off (enabled by default).
- Each release must include both `helpcenter-hck-platform-VERSION.zip` and its `.sha256` sidecar file.
- The updater verifies SHA-256 before WordPress unpacks the ZIP. If the checksum is absent or does not match, the update is blocked.
- The updater reads published releases only; a commit or an uploaded file alone does not update the site.

## Status

Version 0.1.1 adds the GitHub updater bootstrap. This updater itself must be installed once over version 0.1.0-alpha1. After that one-time bootstrap, approved GitHub Releases can be installed by WordPress automatically. The release pipeline must still be configured and tested before automatic releases are relied upon.
