<?php
/**
 * Plugin Name: HelpCenter + HCK Support Platform
 * Description: Standalone HelpCenter knowledge base, human support workspace, HCK ticket system, and Cloudflare storage integration.
 * Version: 0.1.18
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Text Domain: helpcenter-hck-platform
 */

if (!defined('ABSPATH')) {
    exit;
}

if (defined('HC_VERSION') || defined('HCK_VERSION')) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-error"><p><strong>HelpCenter + HCK Support Platform:</strong> another copy of HelpCenter or HCK has already been loaded. Disable the legacy theme loader or duplicate support plugin before enabling this package. Do not load the theme copy and plugin copy together.</p></div>';
    });
    return;
}

if (!defined('HC_PLATFORM_FILE')) {
    define('HC_PLATFORM_FILE', __FILE__);
}
if (!defined('HC_PLATFORM_DIR')) {
    define('HC_PLATFORM_DIR', plugin_dir_path(__FILE__));
}
if (!defined('HC_PLATFORM_URL')) {
    define('HC_PLATFORM_URL', plugin_dir_url(__FILE__));
}
if (!defined('HC_PLATFORM_VERSION')) {
    define('HC_PLATFORM_VERSION', '0.1.18');

// v0.1.18: consolidate queue, agent, assignment and performance operations in a standalone Support Command Center.
// Human Support settings no longer contain a redundant inbox; legacy support/admin routes lead to the Command Center.
// The agent directory, AI experience customizer and HelpCenter/HCK admin interfaces receive responsive layout refinements.
// HelpCenter and HCK retain separate ticket tables, statuses, transcripts and customer workflows; shared agent capacity remains.
// WordPress/MySQL remains the live write store, Ably remains realtime, and Cloudflare remains the mirror/limited-read pilot.
}

/*
 * HelpCenter's bootstrap loads the sibling HCK Ticket loader before registering
 * its own classes. Both products keep their existing, separate routers,
 * templates, permissions, database tables and transcript formats.
 */
require_once HC_PLATFORM_DIR . 'helpcenter/helpcenter.php';
require_once HC_PLATFORM_DIR . 'includes/theme-integration.php';
require_once HC_PLATFORM_DIR . 'includes/class-hc-platform-github-updater.php';

new HC_Platform_GitHub_Updater(HC_PLATFORM_FILE, HC_PLATFORM_VERSION);

/**
 * Flush the existing HelpCenter/HCK rewrite routes and WooCommerce endpoint
 * when the plugin is activated. No existing tables or settings are deleted.
 */
function hc_platform_activate() {
    if (function_exists('hck_register_rewrites')) {
        hck_register_rewrites();
    }
    if (class_exists('HC_Rewrite')) {
        HC_Rewrite::register();
    }
    if (function_exists('add_rewrite_endpoint') && defined('EP_ROOT') && defined('EP_PAGES')) {
        add_rewrite_endpoint('support-tickets', EP_ROOT | EP_PAGES);
    }
    flush_rewrite_rules(false);
}
register_activation_hook(__FILE__, 'hc_platform_activate');

/**
 * Flush plugin rewrite rules on deactivation. Data, transcripts, settings,
 * attachment files and scheduled one-time work are deliberately retained.
 */
function hc_platform_deactivate() {
    wp_clear_scheduled_hook('hck_daily_maintenance');
    wp_clear_scheduled_hook('hck_sla_five_minute_scan');
    flush_rewrite_rules(false);
}
register_deactivation_hook(__FILE__, 'hc_platform_deactivate');
