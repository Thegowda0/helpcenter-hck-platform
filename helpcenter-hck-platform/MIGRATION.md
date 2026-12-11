# One-time migration from child theme to plugin

The uploaded child-theme `functions.php` contains general site customizations plus the legacy HelpCenter/HCK bootstrap. Only the support-specific sections are being moved.

## Remove from the child theme `functions.php`

- The old `hc_load_help_center()` loader that looks for `helpcenter/helpcenter-loader.php`.
- The temporary `hc_test_search` and `hc_live_search` AJAX handlers. The current HelpCenter source registers its own `hc_search` handlers; the old handlers were not used by the supplied current HelpCenter JS.
- The complete `HCK Ticket System - Complete Integration` block: theme-based HCK loader, global style/script dequeue, dynamic HCK CSS, WooCommerce Support Tickets link, admin-bar links, install notice and theme-switch cleanup. The plugin now owns these hooks.
- The old `ticket_repair` database repair endpoint. It creates legacy `tickets`, `ticket_messages`, and `ticket_attachments` tables that are separate from the current HCK schema; do not carry this repair endpoint into the plugin.
- Both direct `require_once get_stylesheet_directory() . "/helpcenter/helpcenter.php";` statements.
- The temporary `hc_do_flush`, `hc_flush_now`, and `hc_debug_rules` URL endpoints.

The supplied `functions.php.cleaned` removes only these support-specific blocks. Other customizations (including review/order metadata, product feedback, OTP login, RMA interface modifications and the image-viewer page content) are retained.

## Nginx private-attachment rule — required before using the new storage path

New HelpCenter private attachments are stored in `wp-content/uploads/helpcenter-private/`, outside the plugin code directory. The plugin writes `.htaccess`, `index.php`, and `web.config` guards. Nginx ignores `.htaccess`, so on this Nginx-hosted site add this block inside the active HTTPS `server { ... }` block:

```nginx
location ^~ /wp-content/uploads/helpcenter-private/ {
    return 404;
}
```

Keep the existing deny rule for `/wp-content/themes/elessi-theme-child/helpcenter/storage/attachments/` while old files remain there. Validate and reload:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

## Install order

1. Back up the active child theme, existing HelpCenter/HCK folders, database and attachments.
2. Add and verify the Nginx deny rule above before any new HelpCenter attachment is uploaded.
3. Apply `functions.php.cleaned` once, or remove the blocks above manually. This is a one-time compatibility cleanup, not a recurring theme update process.
4. Upload and activate `helpcenter-hck-platform.zip` from WordPress → Plugins → Add New → Upload Plugin.
5. Open `/helpcenter/` and `/ticket/`, then test HelpCenter customer search, a customer support conversation, an HCK ticket, agent login and both admin workspaces.
6. Verify existing attachments, notification delivery and Cloudflare R2 settings before removing the old theme folders.
7. Keep the old theme folders backed up until all checks pass.

Do not activate the new plugin while old theme `require_once` calls still load the theme copy of `helpcenter.php` or `hck-loader.php`; PHP would load two copies of the same global classes/functions.


## GitHub update bootstrap

The first release with GitHub update support is plugin version 0.1.1. A site already running 0.1.0-alpha1 must install this updater-enabled ZIP once through WordPress. Subsequent published stable releases are discovered through the WordPress updater. Automatic installation can be disabled at Tools → HelpCenter Platform Updates. The updater fails closed when a release ZIP is missing its SHA-256 sidecar or the downloaded file does not match the checksum.
