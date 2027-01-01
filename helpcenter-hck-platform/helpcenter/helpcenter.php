<?php
/**
 * Help Center - Main Entry Point
 * @version 3.10.50
 */

if (!defined('ABSPATH')) exit;

// Optional Composer dependency for RFC 8291 encrypted Web Push delivery.
$hc_push_autoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($hc_push_autoload)) require_once $hc_push_autoload;

// The standalone plugin keeps HelpCenter and HCK in sibling directories.
$hc_hck_loader = dirname(__DIR__) . '/hck-ticket/hck-loader.php';
if (file_exists($hc_hck_loader) && !defined('HCK_VERSION')) {
    require_once $hc_hck_loader;
}

if (!defined('HC_VERSION')) define('HC_VERSION', '3.10.50');
if (!defined('HC_PATH')) define('HC_PATH', trailingslashit(__DIR__));
if (!defined('HC_URL')) define('HC_URL', trailingslashit(plugin_dir_url(__FILE__)));
if (!defined('HC_TEMPLATES')) define('HC_TEMPLATES', HC_PATH . 'templates/');
if (!defined('HC_ADMIN_PATH')) define('HC_ADMIN_PATH', HC_PATH . 'admin/');
if (!defined('HC_ASSETS')) define('HC_ASSETS', HC_URL . 'assets/');
if (!defined('HC_ADMIN_URL')) define('HC_ADMIN_URL', HC_URL . 'admin/');

/**
 * Validate that pre-existing global HelpCenter path constants point to this
 * combined plugin. A legacy theme bootstrap can define these constants before
 * the plugin; silently reusing its old paths can make include() warn and the
 * router exit with an empty response.
 */
if (!function_exists('hc_platform_helpcenter_path_conflicts')) {
    function hc_platform_helpcenter_path_conflicts() {
        if (!defined('HC_PLATFORM_DIR')) return array();

        // Only filesystem roots are fatal conflicts here. Asset URLs may be
        // intentionally rewritten to a CDN by the site's URL configuration.
        $expected = array(
            'HC_PATH'       => HC_PLATFORM_DIR . 'helpcenter/',
            'HC_ADMIN_PATH' => HC_PLATFORM_DIR . 'helpcenter/admin/',
            'HC_TEMPLATES'  => HC_PLATFORM_DIR . 'helpcenter/templates/',
        );
        $filesystem_constants = array('HC_PATH', 'HC_ADMIN_PATH', 'HC_TEMPLATES');
        $conflicts = array();

        foreach ($expected as $constant => $expected_value) {
            if (!defined($constant)) continue;
            $actual_value = (string) constant($constant);

            if (in_array($constant, $filesystem_constants, true)) {
                $actual_real = realpath($actual_value);
                $expected_real = realpath($expected_value);
                $actual_normalized = $actual_real !== false
                    ? str_replace('\\', '/', $actual_real)
                    : rtrim(str_replace('\\', '/', $actual_value), '/');
                $expected_normalized = $expected_real !== false
                    ? str_replace('\\', '/', $expected_real)
                    : rtrim(str_replace('\\', '/', $expected_value), '/');
            }

            if ($actual_normalized !== $expected_normalized) {
                $conflicts[$constant] = array(
                    'actual' => $actual_value,
                    'expected' => $expected_value,
                );
            }
        }

        return $conflicts;
    }
}

/**
 * v0.1.60: use the supplied chat-standard Inter family across HelpCenter,
 * HCK and WordPress admin pages. Isolated shells also link the assets directly.
 */
if (!function_exists('hc_platform_enqueue_typography')) {
    function hc_platform_enqueue_typography() {
        if (!defined('HC_ASSETS') || !defined('HC_PATH')) return;
        wp_enqueue_style('hc-platform-inter-font', 'https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap', array(), null);
        $css_file = HC_PATH . 'assets/css/hc-platform-typography.css';
        if (is_file($css_file)) {
            wp_enqueue_style('hc-platform-typography', HC_ASSETS . 'css/hc-platform-typography.css', array('hc-platform-inter-font'), filemtime($css_file));
        }
    }
}
add_action('wp_enqueue_scripts', 'hc_platform_enqueue_typography', 1001);
add_action('admin_enqueue_scripts', 'hc_platform_enqueue_typography', 1001);



$hc_files = array(
    'class-hc-database.php',
    'class-hc-core.php',
    'class-hc-lifecycle.php',
    'class-hc-rewrite.php',
    'class-hc-schema.php',
    'class-hc-seo.php',
    'class-hc-agent-discovery.php',
    'class-hc-ajax.php',
    'class-hc-assets.php',
    'class-hc-admin-assets.php',
    'class-hc-admin.php',
    'class-hc-ai-platform.php',
    'class-hc-web-push.php',
    'class-hc-ai.php',
    'class-hc-ai-index-manager.php',
    'class-hc-ai-upgrades.php',
    'class-hc-production-upgrades.php',
    'class-hc-live-support.php',
    'class-hc-realtime.php',
    'class-hc-agent-portal.php',
    'class-hc-agent-team-management.php',
    'class-hc-control-panel.php',
    'class-hc-agent-announcements.php',
    'class-hc-agent-notifications.php',
    'class-hc-agent-bug-reports.php',
    'class-hc-operations-console.php',
);

foreach ($hc_files as $file) {
    $path = HC_PATH . $file;
    if (file_exists($path)) {
        require_once $path;
    }
}

// Register Support Operation AJAX endpoints immediately after loading their class.
 // Keep the later boot callback idempotent for normal runtime initialization.
 if (class_exists('HC_Operations_Console')) {
     HC_Operations_Console::register();
 }

 add_action('init', 'hc_boot', 5);
function hc_boot() {
    if (class_exists('HC_Database')) {
        HC_Database::init();
    }
    if (class_exists('HC_Rewrite')) {
        HC_Rewrite::register();
    }
    if (class_exists('HC_Ajax')) {
        HC_Ajax::register();
    }
    if (class_exists('HC_AI_Platform')) { HC_AI_Platform::init(); }
    if (class_exists('HC_Web_Push')) { HC_Web_Push::register(); }
    if (class_exists('HC_AI')) { HC_AI::register(); }
     if (class_exists('HC_AI_Index_Manager')) { HC_AI_Index_Manager::register(); }
    if (class_exists('HC_SEO_AI')) { HC_SEO_AI::register(); }
    if (class_exists('HC_RAG_Enhancements')) { HC_RAG_Enhancements::register(); }
    if (class_exists('HC_Production_Upgrades')) { HC_Production_Upgrades::register(); }
    if (class_exists('HC_Live_Support')) { HC_Live_Support::register(); }
    if (class_exists('HC_Realtime')) { HC_Realtime::register(); }
    if (class_exists('HC_Agent_Portal')) { HC_Agent_Portal::register(); }
    if (class_exists('HC_Agent_Team_Management')) { HC_Agent_Team_Management::register(); }
    if (class_exists('HC_Control_Panel')) { HC_Control_Panel::register(); }
    if (class_exists('HC_Agent_Announcements')) { HC_Agent_Announcements::register(); }
    if (class_exists('HC_Agent_Notifications')) { HC_Agent_Notifications::register(); }
    if (class_exists('HC_Agent_Bug_Reports')) { HC_Agent_Bug_Reports::register(); }
    if (class_exists('HC_Operations_Console')) { HC_Operations_Console::register(); }
    if (class_exists('HC_SEO')) {
        HC_SEO::register();
    }
    if (class_exists('HC_Agent_Discovery')) {
        HC_Agent_Discovery::register();
    }
}



add_action('template_redirect', 'hc_router', 1);
function hc_router() {
    $page = get_query_var('hc_page');
    if (!$page) return;

    // Fail visibly before any HelpCenter route includes a template through a
    // path constant inherited from an older theme/plugin copy.
    $path_conflicts = function_exists('hc_platform_helpcenter_path_conflicts')
        ? hc_platform_helpcenter_path_conflicts()
        : array();
    if (!empty($path_conflicts)) {
        $names = implode(', ', array_keys($path_conflicts));
        error_log('[HelpCenter] Legacy filesystem path constant conflict: ' . $names);
        $details = '';
        if (current_user_can('manage_options')) {
            $items = '';
            foreach ($path_conflicts as $constant => $paths) {
                $items .= '<li><code>' . esc_html($constant) . '</code><br>Current: ' . esc_html($paths['actual'])
                    . '<br>Expected: ' . esc_html($paths['expected']) . '</li>';
            }
            $details = '<ul style="line-height:1.7">' . $items . '</ul>';
        }
        wp_die(
            '<h1>HelpCenter path conflict</h1><p>A legacy HelpCenter bootstrap has already defined filesystem path constants that point outside this plugin. The request stopped safely rather than including an old or missing template. Remove the legacy HelpCenter loader from the theme or other plugin, then reload.</p>'
                . $details,
            'HelpCenter path conflict',
            array('response' => 503)
        );
    }

    global $wp_query;
    $wp_query->is_404 = false;
    status_header(200);

    // The Control Panel is a separate server-rendered workspace with path-based sections.
    if ($page === 'control-panel') {
        $cp_user = wp_get_current_user();
        $cp_is_manager = $cp_user instanceof WP_User
            && in_array('hc_support_manager', (array) $cp_user->roles, true);
        if (!current_user_can('manage_options') && !$cp_is_manager) {
            wp_die(
                '<h1>Control Panel access required</h1><p>Sign in with an administrator or authorised support manager account to open this workspace.</p>',
                'Control Panel access required',
                array('response' => 403)
            );
        }
        $control_panel_file = HC_PATH . 'admin/control-panel.php';
        if (!is_file($control_panel_file)) {
            error_log('[HelpCenter Control Panel] Canonical control-panel.php is missing from the plugin package.');
            wp_die(
                '<h1>Control Panel template missing</h1><p>The installed plugin package does not contain the Control Panel workspace template.</p>',
                'Control Panel template missing',
                array('response' => 500)
            );
        }
        include $control_panel_file;
        exit;
    }

    // The Support Command Center is a standalone operations workspace, not
    // another HelpCenter or HCK admin subsection.
    if ($page === 'support-operations-console') {
        $legacy_ops_section = trim((string) get_query_var('hc_ops_section'), '/');
        $legacy_cp_user = wp_get_current_user();
        $legacy_cp_manager = $legacy_cp_user instanceof WP_User
            && in_array('hc_support_manager', (array) $legacy_cp_user->roles, true);
        $legacy_cp_supervisor = function_exists('hck_is_supervisor_user') && hck_is_supervisor_user();
        if (in_array($legacy_ops_section, array('agents', 'agent-details'), true)
            && (current_user_can('manage_options') || $legacy_cp_manager || $legacy_cp_supervisor)) {
            wp_safe_redirect(home_url('/control-panel/agent-directory/'), 301);
            exit;
        }
        $allowed = current_user_can('manage_options')
            || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user());
        if (!$allowed) {
            wp_die(
                '<h1>Support Operations access required</h1><p>Sign in with a WordPress administrator account or an authorized HCK support supervisor account to open this workspace.</p>',
                'Support Operations access required',
                array('response' => 403)
            );
        }
        $operations_file = defined('HC_PLATFORM_DIR')
            ? HC_PLATFORM_DIR . 'helpcenter/admin/operations-console.php'
            : '';
        if ($operations_file === '' || !is_file($operations_file)) {
            error_log('[HelpCenter Support Operations] Canonical operations-console.php is missing from the plugin package.');
            wp_die(
                '<h1>Support Operations template missing</h1><p>The installed plugin package does not contain the Support Operations workspace template. Reinstall the complete HelpCenter + HCK plugin ZIP.</p>',
                'Support Operations template missing',
                array('response' => 500)
            );
        }

        include $operations_file;
        exit;
    }

    // Keep the former HelpCenter Agent page as a compatibility route.
    if ($page === 'admin-agents' && current_user_can('manage_options')) {
        wp_safe_redirect(home_url('/control-panel/agent-directory/'), 301);
        exit;
    }

    $admin_pages = array(
        'admin-dashboard', 'admin-hub', 'admin-documentation', 'admin-articles', 'admin-article-edit',
        'admin-categories', 'admin-category-edit', 'admin-popular',
        'admin-faqs', 'admin-faq-edit', 'admin-revisions',
        'admin-search-log', 'admin-seo-audit', 'admin-performance-audit', 'admin-settings', 'admin-ai-platform', 'admin-human-support', 'admin-agents', 'admin-web-push',
    );

    // Legacy Human Support links redirect to Support Operations. Match that
    // destination's supervisor rule here instead of HC_Live_Support::can_manage(),
    // which also includes regular agents who need live-chat conversion access.
    $legacy_support_operations_route = $page === 'admin-human-support'
        || ($page === 'admin-hub' && sanitize_key(get_query_var('hc_hub')) === 'support-operations');
    $can_access_legacy_support_operations = $legacy_support_operations_route
        && function_exists('hck_is_supervisor_user')
        && hck_is_supervisor_user();

    if (in_array($page, $admin_pages) && !current_user_can('manage_options') && !$can_access_legacy_support_operations) {
        wp_safe_redirect(home_url('/helpcenter/'));
        exit;
    }

    if (in_array($page, $admin_pages)) {
        include HC_ADMIN_PATH . 'wrapper.php';
    } else {
        include HC_TEMPLATES . 'wrapper.php';
    }
    exit;
}

// Rewrite rules are flushed by this plugin's activation hook, not by theme switches.

add_action('init', function() {
    $installed_version = get_option('hc_installed_version', '');
    if ($installed_version !== HC_VERSION) {
        if (class_exists('HC_Rewrite')) HC_Rewrite::register();
        flush_rewrite_rules(false);
        update_option('hc_installed_version', HC_VERSION, false);
    }
}, 999);

add_action('init', function() {
    if (!current_user_can('manage_options')) return;
    if (!isset($_GET['hc_flush'])) return;
    if (class_exists('HC_Rewrite')) HC_Rewrite::register();
    flush_rewrite_rules();
    wp_die('Help Center rewrites flushed. Remove ?hc_flush=1 from the URL.');
}, 999);
