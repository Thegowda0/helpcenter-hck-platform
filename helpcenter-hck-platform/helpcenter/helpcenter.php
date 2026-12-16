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
    'class-hc-live-support.php',
    'class-hc-realtime.php',
    'class-hc-agent-portal.php',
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
    if (class_exists('HC_Live_Support')) { HC_Live_Support::register(); }
    if (class_exists('HC_Realtime')) { HC_Realtime::register(); }
    if (class_exists('HC_Agent_Portal')) { HC_Agent_Portal::register(); }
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

/**
 * v0.1.81: make /support-operations/ robust against stale or missing rewrite
 * entries and replace silent PHP fatal blank pages with an administrator-visible error.
 */
if (!function_exists('hc_platform_support_operations_request_fallback')) {
    function hc_platform_support_operations_request_fallback() {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $request_path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
        $target_path = (string) wp_parse_url(home_url('/support-operations/'), PHP_URL_PATH);
        if (untrailingslashit($request_path) !== untrailingslashit($target_path)) return;

        // This is deliberately earlier than both product routers. It repairs the
        // query variable directly when a proxy/host still has stale rewrite rules.
        if (function_exists('set_query_var')) set_query_var('hc_page', 'support-operations-console');
        if (isset($GLOBALS['wp_query']) && is_object($GLOBALS['wp_query']) && method_exists($GLOBALS['wp_query'], 'set')) {
            $GLOBALS['wp_query']->set('hc_page', 'support-operations-console');
            $GLOBALS['wp_query']->is_404 = false;
        }

        $GLOBALS['hc_platform_support_ops_buffer_level'] = ob_get_level();
        ob_start();
        register_shutdown_function('hc_platform_support_operations_fatal_diagnostic');
    }
}

if (!function_exists('hc_platform_support_operations_fatal_diagnostic')) {
    function hc_platform_support_operations_fatal_diagnostic() {
        $buffer_level = isset($GLOBALS['hc_platform_support_ops_buffer_level'])
            ? (int) $GLOBALS['hc_platform_support_ops_buffer_level']
            : ob_get_level();
        $error = error_get_last();
        $fatal_types = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
        $is_fatal = is_array($error) && in_array((int) ($error['type'] ?? 0), $fatal_types, true);

        if (!$is_fatal) {
            while (ob_get_level() > $buffer_level) ob_end_flush();
            return;
        }

        error_log(sprintf(
            '[HelpCenter Support Operations] Fatal PHP error: %s in %s:%d',
            (string) ($error['message'] ?? 'Unknown fatal error'),
            (string) ($error['file'] ?? 'unknown file'),
            (int) ($error['line'] ?? 0)
        ));
        while (ob_get_level() > $buffer_level) ob_end_clean();

        if (!headers_sent()) {
            status_header(500);
            header('Content-Type: text/html; charset=' . get_option('blog_charset', 'UTF-8'));
        }
        $detail = '';
        if (current_user_can('manage_options')) {
            $detail = '<pre style="white-space:pre-wrap;overflow-wrap:anywhere;margin:16px 0 0;padding:14px;border:1px solid #fecaca;border-radius:10px;background:#fff;color:#7f1d1d;font:12px/1.5 ui-monospace,monospace">'
                . htmlspecialchars((string) ($error['message'] ?? 'Unknown fatal error'), ENT_QUOTES, 'UTF-8')
                . "\n" . htmlspecialchars(basename((string) ($error['file'] ?? 'unknown file')), ENT_QUOTES, 'UTF-8')
                . ':' . (int) ($error['line'] ?? 0) . '</pre>';
        }
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Support Operations could not load</title><style>body{margin:0;padding:32px;background:#f4f6fa;color:#1e293b;font:14px/1.6 -apple-system,BlinkMacSystemFont,Segoe UI,sans-serif}.panel{max-width:760px;margin:7vh auto;padding:26px;border:1px solid #e5e7eb;border-radius:16px;background:#fff;box-shadow:0 12px 34px #0f172a12}h1{margin:0 0 10px;font-size:22px;color:#991b1b}p{color:#475569}small{color:#64748b}</style></head><body><main class="panel"><h1>Support Operations could not load</h1><p>A PHP fatal error stopped the workspace from rendering. The error has been written to the server PHP error log.</p>'
            . $detail
            . '<p><small>Reload this page after applying the correction. The error details above are visible only to site administrators.</small></p></main></body></html>';
    }
}

add_action('template_redirect', 'hc_platform_support_operations_request_fallback', 0);

add_action('template_redirect', 'hc_router', 1);
function hc_router() {
    $page = get_query_var('hc_page');
    if (!$page) return;

    global $wp_query;
    $wp_query->is_404 = false;
    status_header(200);

    // The Support Command Center is a standalone operations workspace, not
    // another HelpCenter or HCK admin subsection.
    if ($page === 'support-operations-console') {
        $allowed = current_user_can('manage_options')
            || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user());
        if (!$allowed) {
            wp_die(
                '<h1>Support Operations access required</h1><p>Sign in with a WordPress administrator account or an authorized HCK support supervisor account to open this workspace.</p>',
                'Support Operations access required',
                array('response' => 403)
            );
        }
        include HC_ADMIN_PATH . 'operations-console.php';
        exit;
    }

    $admin_pages = array(
        'admin-dashboard', 'admin-hub', 'admin-articles', 'admin-article-edit',
        'admin-categories', 'admin-category-edit', 'admin-popular',
        'admin-faqs', 'admin-faq-edit', 'admin-revisions',
        'admin-search-log', 'admin-seo-audit', 'admin-performance-audit', 'admin-settings', 'admin-ai-platform', 'admin-human-support', 'admin-agents', 'admin-web-push',
    );

    if (in_array($page, $admin_pages) && !current_user_can('manage_options') && !(class_exists('HC_Live_Support') && HC_Live_Support::can_manage() && ($page === 'admin-human-support' || ($page === 'admin-hub' && sanitize_key(get_query_var('hc_hub')) === 'support-operations')))) {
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
