<?php
/**
 * Plugin Name: HelpCenter + HCK Support Platform
 * Description: Standalone HelpCenter knowledge base, human support workspace, HCK ticket system, and Cloudflare storage integration.
 * Version: 0.1.81
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Text Domain: helpcenter-hck-platform
 */

// v0.1.81: Recover direct Support Operations requests, tolerate a separately loaded HCK module and show PHP fatal diagnostics.
// v0.1.80: Restore Admin and Support Operation route/AJAX boot reliability and expose backend load errors.
// v0.1.79: Restore the pre-v0.1.77 customer bot frontend; retain saved Bot Customization settings and v0.1.78 realtime recovery.
// v0.1.78: Recover customer AI Ably connections after terminal failure; retain HTTP sync fallback.
// v0.1.77: Premium customer bot UI, saved palette parity and responsive AI/human surfaces.
// v0.1.57: Apply the approved social-style Support Chat UI while preserving transcript and realtime workflows.
 // v0.1.56: match Agent Desk chat visuals to HCK, render timestamps, group sender headers and repair refresh-safe routes.

if (!defined('ABSPATH')) {
    exit;
}

if (defined('HC_VERSION')) {
    add_action('template_redirect', function () {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $request_path = (string) parse_url($request_uri, PHP_URL_PATH);
        $target_path = (string) parse_url(home_url('/support-operations/'), PHP_URL_PATH);
        if (rtrim($request_path, '/') !== rtrim($target_path, '/')) return;
        wp_die(
            '<h1>Support Operations is blocked by a duplicate HelpCenter loader</h1><p>The HelpCenter core is already loaded before this plugin. Disable the legacy theme HelpCenter loader or duplicate HelpCenter plugin, then reload this page. HCK may remain loaded independently.</p>',
            'Duplicate HelpCenter installation',
            array('response' => 503)
        );
    }, -100);
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-error"><p><strong>HelpCenter + HCK Support Platform:</strong> another HelpCenter copy has already been loaded. Disable the legacy HelpCenter theme loader or duplicate HelpCenter plugin before enabling this package. A separately loaded HCK module is supported and does not prevent this plugin from starting.</p></div>';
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
    define('HC_PLATFORM_VERSION', '0.1.81');

// v0.1.25: deduplicated cross-product queue recovery after workload-changing events.
// v0.1.37 migrates both product queues to manual assignment once.
// Agent-created HelpCenter follow-ups remain pinned to their creating agent; timeout follow-ups use HCK policy.
// WordPress/MySQL remains the live write store, Ably realtime and Cloudflare the mirror/limited-read pilot.
}

/**
 * Unconfigured assignment defaults to manual for both products. The v0.1.37
 * one-time migration also disables any previously enabled automatic-assign
 * switches; administrators can independently re-enable either product.
 */
if (!function_exists('hc_platform_auto_assignment_default')) {
    function hc_platform_auto_assignment_default($product = '') {
        // Unconfigured policies always start in manual mode. An explicitly
        // saved HelpCenter or HCK setting still takes precedence in its
        // product-specific dispatcher.
        return '0';
    }
}

/**
 * v0.1.37: make both incoming work queues manual by default as explicitly
 * requested. Existing queue records and agent ownership are untouched.
 * Administrators can independently re-enable either queue from Operations.
 */
function hc_platform_v037_manual_assignment_migration() {
    if (get_option('hc_platform_v037_manual_assignment_migrated', '') === '1') return;
    if (!class_exists('HC_Core') || !function_exists('hck_update_setting') || !function_exists('hck_get_setting')) return;

    HC_Core::update_setting('hc_ai_support_auto_assign_enabled', '0');
    hck_update_setting('hck_auto_assign_enabled', '0');

    $hc_saved = (string) HC_Core::get_setting('hc_ai_support_auto_assign_enabled', '1') === '0';
    $hck_saved = (string) hck_get_setting('hck_auto_assign_enabled', '1') === '0';
    if ($hc_saved && $hck_saved) update_option('hc_platform_v037_manual_assignment_migrated', '1', false);
}
add_action('plugins_loaded', 'hc_platform_v037_manual_assignment_migration', 999);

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
 * Flush Agent Desk ticket, queue, search and profile routes after route changes.
 * This is a one-time, non-destructive rewrite refresh for the v0.1.49 Created queue.
 */
function hc_platform_v0149_agent_routes_migration() {
    if (get_option('hc_platform_v0149_agent_routes_flushed', '') === '1') {
        return;
    }
    if (!function_exists('flush_rewrite_rules')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('hc_platform_v0149_agent_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0149_agent_routes_migration', 9999);


/**
 * v0.1.53: refresh the HelpCenter Agent Desk deep-link rules once.
 * Existing installations may have flushed v0.1.49 routes before the ticket
 * detail route was added. This is additive and does not modify support data.
 */
function hc_platform_v0153_agent_dashboard_routes_migration() {
    if (get_option('hc_platform_v0153_agent_dashboard_routes_flushed', '') === '1') {
        return;
    }
    if (!function_exists('flush_rewrite_rules')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('hc_platform_v0153_agent_dashboard_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0153_agent_dashboard_routes_migration', 9999);

/**
 * v0.1.56: refresh Agent Desk rewrite rules after adding the request-path
 * fallback. This repairs installs whose older rewrite option was already set.
 */
function hc_platform_v0156_agent_routes_migration() {
    if (get_option('hc_platform_v0156_agent_routes_flushed', '') === '1') return;
    if (!function_exists('flush_rewrite_rules')) return;
    flush_rewrite_rules(false);
    update_option('hc_platform_v0156_agent_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0156_agent_routes_migration', 10000);


/**
 * Flush the existing HelpCenter/HCK rewrite routes and WooCommerce endpoint
 * when the plugin is activated. No existing tables or settings are deleted.
 */
function hc_platform_activate() {
    global $wpdb;

    // Detect a truly fresh support installation without mistaking an upgrade
    // from the former theme-based HelpCenter/HCK installation for a new site.
    $legacy_tables = array(
        $wpdb->prefix . 'hc_settings',
        $wpdb->prefix . 'hc_ai_escalations',
        $wpdb->prefix . 'hck_ticket_settings',
        $wpdb->prefix . 'hck_tickets',
    );
    $has_legacy_support = false;
    foreach ($legacy_tables as $legacy_table) {
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($legacy_table)));
        if ($found === $legacy_table) {
            $has_legacy_support = true;
            break;
        }
    }
    if (!$has_legacy_support && get_option('hc_platform_manual_assignment_defaults', null) === null) {
        add_option('hc_platform_manual_assignment_defaults', '1', '', false);
    }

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
