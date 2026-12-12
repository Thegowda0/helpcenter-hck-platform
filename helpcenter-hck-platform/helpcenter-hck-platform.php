<?php
/**
 * Plugin Name: HelpCenter + HCK Support Platform
 * Description: Standalone HelpCenter knowledge base, human support workspace, HCK ticket system, and Cloudflare storage integration.
 * Version: 0.1.20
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
    define('HC_PLATFORM_VERSION', '0.1.20');

// v0.1.20: expand Support Operations with live queue, availability, chatbot activity and SLA monitoring.
// Preserve all original HelpCenter/HCK routes and keep each product's ticket tables, transcripts and settings independent.
// Existing assignment policies remain unchanged; this release adds observability and a cooldown editor only.
// WordPress/MySQL remains the live write store, Ably realtime and Cloudflare the mirror/limited-read pilot.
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
 * Safely seed product-specific auto-assignment defaults on first activation.
 * We snapshot which products already had their ticket tables before schema
 * installation. Existing installations retain the old enabled behaviour;
 * brand-new installs begin in manual-assignment mode. Explicit admin choices
 * are never overwritten on reactivation.
 */
function hc_platform_table_exists($table) {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
}

function hc_platform_seed_auto_assignment_defaults() {
    $seed = get_option('hc_platform_auto_assignment_default_seed', false);
    if (!is_array($seed)) return;
    global $wpdb;
    $pending = false;

    $hc_settings = $wpdb->prefix . 'hc_settings';
    if (hc_platform_table_exists($hc_settings)) {
        $key = 'hc_ai_support_auto_assignment_enabled';
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$hc_settings} WHERE setting_key=%s LIMIT 1", $key));
        if (!$exists) {
            $inserted = $wpdb->insert($hc_settings, array('setting_key'=>$key, 'setting_value'=>!empty($seed['helpcenter']) ? '1' : '0'));
            $verified = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$hc_settings} WHERE setting_key=%s LIMIT 1", $key));
            if (!$inserted || (string)$verified !== (!empty($seed['helpcenter']) ? '1' : '0')) $pending = true;
        }
    } else {
        $pending = true;
    }

    $hck_settings = $wpdb->prefix . 'hck_ticket_settings';
    if (hc_platform_table_exists($hck_settings)) {
        $key = 'hck_auto_assignment_enabled';
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$hck_settings} WHERE setting_key=%s LIMIT 1", $key));
        if (!$exists) {
            $inserted = $wpdb->insert($hck_settings, array('setting_key'=>$key, 'setting_value'=>!empty($seed['hck']) ? '1' : '0'));
            $verified = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$hck_settings} WHERE setting_key=%s LIMIT 1", $key));
            if (!$inserted || (string)$verified !== (!empty($seed['hck']) ? '1' : '0')) $pending = true;
        }
        wp_cache_delete('hck_setting_' . sanitize_key($key), 'hck');
    } else {
        $pending = true;
    }

    if (!$pending) delete_option('hc_platform_auto_assignment_default_seed');
}
add_action('init', 'hc_platform_seed_auto_assignment_defaults', 99);

/**
 * Flush the existing HelpCenter/HCK rewrite routes and WooCommerce endpoint
 * when the plugin is activated. No existing tables or settings are deleted.
 */
function hc_platform_activate() {
    global $wpdb;
    // Capture table existence before init-time installation creates new tables.
    $seed = array(
        'helpcenter' => hc_platform_table_exists($wpdb->prefix . 'hc_ai_escalations'),
        'hck' => hc_platform_table_exists($wpdb->prefix . 'hck_tickets'),
    );
    update_option('hc_platform_auto_assignment_default_seed', $seed, false);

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
