<?php
/**
 * HCK Ticket System - Main Loader
 * Entry point. Loads all system files, registers hooks.
 * 
 * @version 3.0.8
 */

if (!defined('ABSPATH')) exit;

// =============================================
// CONSTANTS
// =============================================
if (!defined('HCK_VERSION')) define('HCK_VERSION',   '3.0.10');
if (!defined('HCK_REWRITE_VERSION')) define('HCK_REWRITE_VERSION', '3.0.10-email-template-route');
if (!defined('HCK_PATH')) define('HCK_PATH', trailingslashit(__DIR__));
if (!defined('HCK_URL')) define('HCK_URL', trailingslashit(plugin_dir_url(__FILE__)));
if (!defined('HCK_CUSTOMER')) define('HCK_CUSTOMER',  HCK_PATH . 'customer/');
if (!defined('HCK_ADMIN')) define('HCK_ADMIN',     HCK_PATH . 'admin/');
if (!defined('HCK_ASSETS')) define('HCK_ASSETS',    HCK_URL  . 'assets/');
if (!defined('HCK_CUST_URL')) define('HCK_CUST_URL',  HCK_URL  . 'customer/');
if (!defined('HCK_ADMIN_URL')) define('HCK_ADMIN_URL', HCK_URL  . 'admin/');

if (!function_exists('hck_include_template_or_die')) {
    function hck_include_template_or_die($path, $label, $response_code = 500) {
        $path = (string) $path;
        if ($path === '' || !is_file($path)) {
            error_log('[HCK Ticket System] Missing template file: ' . $label . ' (' . $path . ')');
            wp_die(
                '<h1>Support workspace template missing</h1><p>The installed plugin package is missing the ' . esc_html($label) . ' template. Reinstall the complete HelpCenter + HCK plugin ZIP.</p>',
                'Support workspace template missing',
                array('response' => (int) $response_code)
            );
        }

        include $path;
    }
}

// =============================================
// LOAD CORE FILES
// =============================================
$hck_files = array(
    'hck-database.php',
    'hck-core.php',
    'hck-rewrite.php',
    'hck-ajax.php',
    'hck-emails.php',
    'hck-files.php',
    'hck-cron.php',
    'hck-sla.php',
    'hck-phase2.php',
    'hck-integration.php',
    'hck-dispatch-history.php',
    'hck-r2-storage.php',
    'hck-cloudflare.php',
    'hck-cloudflare-setup.php',
    'hck-cloudflare-live.php',
    'hck-proxy-login.php',
);

foreach ($hck_files as $file) {
    $path = HCK_PATH . $file;
    if (file_exists($path)) {
        require_once $path;
    }
}

// =============================================
// INITIALIZE
// =============================================
add_action('init', 'hck_init', 5);
function hck_init() {
    // Create/update database tables
    if (function_exists('hck_install_database')) {
        hck_install_database();
    }
    
    // Register rewrite rules
    if (function_exists('hck_register_rewrites')) {
        hck_register_rewrites();
    }
    
    // Register AJAX handlers
    if (function_exists('hck_register_ajax')) {
        hck_register_ajax();
    }

    // Refresh permalinks once per version so new /ticket/ URLs work without visiting Settings > Permalinks
    if (get_option('hck_rewrite_version') !== HCK_REWRITE_VERSION) {
        flush_rewrite_rules(false);
        update_option('hck_rewrite_version', HCK_REWRITE_VERSION);
    }

    // Daily auto-close / reminders
    if (function_exists('hck_schedule_cron')) {
        hck_schedule_cron();
    }
}

// =============================================
// TEMPLATE REDIRECT - Route /ticket/* URLs
// =============================================
add_action('template_redirect', 'hck_template_router', 1);
function hck_template_router() {
    $page = get_query_var('hck_page');
    if (!$page) return;
    
    // Prevent WP from returning 404
    global $wp_query;
    $wp_query->is_404 = false;
    status_header(200);
    
    // Ticket pages are standalone HTML (no theme header/footer)
    add_filter('show_admin_bar', '__return_false');

    // Protected attachment download: access-checked, streams the file and exits
    if ($page === 'file') {
        hck_serve_attachment((int) get_query_var('hck_file'));
        exit;
    }

    // Customer pages requiring login
    $customer_pages = array('dashboard', 'create', 'my-tickets', 'view'); // Password recovery pages intentionally remain public.
    $admin_pages    = array('agent-dashboard', 'admin-dashboard', 'admin-hub', 'admin-tickets', 'admin-view', 'admin-customer', 'admin-customers', 'admin-settings', 'admin-sla', 'admin-team', 'admin-csat', 'admin-email-templates');
    
    // A non-supervisor agent's default landing page is the dedicated agent workspace.
    if ($page === 'admin-dashboard' && hck_is_agent() && !hck_is_supervisor_user()) { wp_safe_redirect(home_url('/ticket/agent/')); exit; }
    // Admin pages require staff access. The legacy HCK Settings and SLA routes
    // redirect to Support Operations, which already permits HCK supervisors.
    // Let supervisors reach only those redirect handlers; never render the old
    // settings/SLA templates for them. Browse-only staff remain read-only.
    $legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla','admin-email-templates'), true);
    $can_access_legacy_operations_redirect = $legacy_operations_redirect
        && function_exists('hck_is_supervisor_user')
        && hck_is_supervisor_user();
    $can_access_admin_page = function_exists('hck_is_agent') && hck_is_agent();
    if ($page === 'admin-view') {
        $staff_view_ticket = hck_get_ticket(absint(get_query_var('hck_ticket')));
        $can_access_admin_page = function_exists('hck_user_can_view_staff_ticket')
            && hck_user_can_view_staff_ticket($staff_view_ticket,get_current_user_id());
    }
    if (in_array($page, $admin_pages) && (!$can_access_admin_page || (in_array($page, array('admin-settings','admin-sla'), true) && !current_user_can('manage_options') && !$can_access_legacy_operations_redirect) || (in_array($page, array('admin-team','admin-csat','admin-hub','admin-tickets','admin-customers'), true) && !hck_is_supervisor_user()))) {
        wp_redirect(home_url('/ticket/login/'));
        exit;
    }
    
    // Customer pages require login (except login itself)
    // If logged in user tries to hit /ticket/login/, redirect them to /ticket/
    if ($page === 'login' && is_user_logged_in()) {
        $is_supervisor = hck_is_supervisor_user();

        if ($is_supervisor) {
            $destination = home_url('/ticket/admin/');
        } elseif (hck_is_agent()) {
            $destination = home_url('/ticket/agent/');
        } else {
            $destination = home_url('/ticket/');
        }

        wp_safe_redirect($destination);
        exit;
    }
    
    // Customer pages require login (except login itself)
    if (in_array($page, $customer_pages) && !is_user_logged_in()) {
        $guest_ticket = ($page === 'view') ? hck_guest_session_ticket_id((int)get_query_var('hck_ticket')) : 0;
        if (!$guest_ticket || $guest_ticket !== (int)get_query_var('hck_ticket')) {
            $redirect_to = home_url('/ticket/login/');
            wp_safe_redirect($redirect_to);
            exit;
        }
    }
    
    // Route to correct wrapper
    if (in_array($page, $admin_pages)) {
        hck_include_template_or_die(HCK_ADMIN . 'wrapper.php', 'admin wrapper');
    } else {
        hck_include_template_or_die(HCK_CUSTOMER . 'wrapper.php', 'customer wrapper');
    }
    exit;
}

// =============================================
// ACTIVATION - Flush rewrites on theme switch
// =============================================
// Rewrite rules are flushed by the standalone plugin activation hook.
