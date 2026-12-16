<?php
/**
 * Integration formerly embedded in the Elessi child-theme functions.php.
 *
 * Keep this bridge narrowly scoped to HCK pages and the existing WooCommerce
 * account link. The customer and admin views themselves remain in the
 * standalone HelpCenter/HCK wrappers and do not inherit the theme header,
 * footer, navigation, or global layout.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keep the HCK customer and staff workspaces visually isolated from theme
 * styles/scripts, matching the previous child-theme integration behaviour.
 */
function hck_enqueue_ticket_assets() {
    $hck_page = get_query_var('hck_page');
    if (!$hck_page) {
        return;
    }

    global $wp_styles, $wp_scripts;

    if (isset($wp_styles->queue) && is_array($wp_styles->queue)) {
        foreach ($wp_styles->queue as $handle) {
            if (!in_array($handle, array('admin-bar', 'dashicons'), true)) {
                wp_dequeue_style($handle);
                wp_deregister_style($handle);
            }
        }
    }

    if (isset($wp_scripts->queue) && is_array($wp_scripts->queue)) {
        foreach ($wp_scripts->queue as $handle) {
            if (!in_array($handle, array('jquery', 'jquery-core', 'jquery-migrate', 'admin-bar'), true)) {
                wp_dequeue_script($handle);
                wp_deregister_script($handle);
            }
        }
    }

    // The HCK templates print their own full HTML shell and assets.
    remove_all_actions('wp_footer');
    add_action('wp_footer', 'wp_admin_bar_render');

    wp_enqueue_style(
        'hck-fontawesome',
        'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css',
        array(),
        '6.5.1'
    );

    wp_enqueue_style(
        'hck-google-fonts',
        'https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap',
        array(),
        null
    );

    // Keep compatibility with installations that still provide these legacy
    // optional bundles. The current wrappers load their own customer/admin JS.
    $css_file = HCK_PATH . 'assets/css/ticket.css';
    if (file_exists($css_file)) {
        wp_enqueue_style(
            'hck-ticket-css',
            HCK_ASSETS . 'css/ticket.css',
            array('hck-fontawesome', 'hck-google-fonts'),
            filemtime($css_file)
        );
    }

    wp_enqueue_script('jquery');

    $js_file = HCK_PATH . 'assets/js/ticket.js';
    if (file_exists($js_file)) {
        wp_enqueue_script(
            'hck-ticket-js',
            HCK_ASSETS . 'js/ticket.js',
            array('jquery'),
            filemtime($js_file),
            true
        );

        wp_localize_script('hck-ticket-js', 'hck_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('hck_nonce'),
            'home_url' => home_url('/ticket/'),
        ));
    }

    add_action('wp_head', 'hck_output_dynamic_css', 999);
}
add_action('wp_enqueue_scripts', 'hck_enqueue_ticket_assets', 999);

/**
 * Preserve HCK's configurable CSS variables on the isolated /ticket/ pages.
 */
function hck_output_dynamic_css() {
    if (!get_query_var('hck_page')) {
        return;
    }

    $primary_color = function_exists('hck_get_setting') ? hck_get_setting('primary_color', '#6366F1') : '#6366F1';
    $accent_color  = function_exists('hck_get_setting') ? hck_get_setting('accent_color', '#818CF8') : '#818CF8';
    $login_bg      = function_exists('hck_get_setting') ? hck_get_setting('login_bg_color', '#0F172A') : '#0F172A';
    $login_text    = function_exists('hck_get_setting') ? hck_get_setting('login_text_color', '#FFFFFF') : '#FFFFFF';

    echo '<style type="text/css" id="hck-dynamic-css">';
    echo ':root {';
    echo '--hck-primary: ' . esc_attr($primary_color) . ';';
    if (function_exists('hck_adjust_brightness')) {
        echo '--hck-primary-hover: ' . esc_attr(hck_adjust_brightness($primary_color, -20)) . ';';
        echo '--hck-primary-light: ' . esc_attr(hck_adjust_brightness($primary_color, 180)) . ';';
    }
    echo '--hck-accent: ' . esc_attr($accent_color) . ';';
    echo '--hck-login-bg: ' . esc_attr($login_bg) . ';';
    echo '--hck-login-text: ' . esc_attr($login_text) . ';';
    echo '}';
    echo '</style>';
}


/**
 * Load the customer bot palette bridge after the historical inline widget CSS.
 * High-specificity, root-scoped rules make Bot Customization authoritative
 * without changing HCK ticket pages or the agent dashboard.
 */
function hc_platform_enqueue_customer_bot_theme_parity() {
    $css_file = HC_PLATFORM_DIR . 'helpcenter/assets/css/hc-ai-theme-parity.css';
    if (!file_exists($css_file)) {
        return;
    }

    wp_enqueue_style(
        'hc-customer-bot-theme-parity',
        HC_PLATFORM_URL . 'helpcenter/assets/css/hc-ai-theme-parity.css',
        array(),
        filemtime($css_file)
    );
}
add_action('wp_enqueue_scripts', 'hc_platform_enqueue_customer_bot_theme_parity', 1001);

/**
 * Keep the Support Tickets entry in WooCommerce My Account.
 */
function hck_platform_account_menu_items($items) {
    $new_items = array();
    foreach ($items as $key => $label) {
        $new_items[$key] = $label;
        if ($key === 'orders') {
            $new_items['support-tickets'] = 'Support Tickets';
        }
    }
    return $new_items;
}
add_filter('woocommerce_account_menu_items', 'hck_platform_account_menu_items');

function hck_platform_register_account_endpoint() {
    add_rewrite_endpoint('support-tickets', EP_ROOT | EP_PAGES);
}
add_action('init', 'hck_platform_register_account_endpoint');

function hck_platform_account_tickets_content() {
    echo '<div style="max-width:800px;margin:0 auto;padding:20px;">';
    echo '<h2 style="margin-bottom:16px;">My Support Tickets</h2>';
    echo '<p style="margin-bottom:20px;color:#64748B;">Manage your support tickets from the dedicated support center.</p>';
    echo '<a href="' . esc_url(home_url('/ticket/')) . '" class="woocommerce-Button button" style="display:inline-block;padding:12px 24px;background:#6366F1;color:#fff;border-radius:8px;text-decoration:none;font-weight:600;">';
    echo 'Go to Support Center';
    echo '</a>';
    echo '</div>';
}
add_action('woocommerce_account_support-tickets_endpoint', 'hck_platform_account_tickets_content');

/**
 * Retain the existing Support Center shortcuts in the WordPress admin bar.
 */
function hck_platform_admin_bar_links($admin_bar) {
    if (!current_user_can('manage_options')) {
        return;
    }

    $admin_bar->add_menu(array(
        'id'    => 'hck-support-center',
        'title' => '<span class="ab-icon dashicons-sos" style="top:2px;"></span> Support Center',
        'href'  => admin_url('admin.php?page=hck-dashboard'),
    ));
    $admin_bar->add_menu(array(
        'id'     => 'hck-support-tickets',
        'parent' => 'hck-support-center',
        'title'  => 'View Tickets',
        'href'   => admin_url('admin.php?page=hck-tickets'),
    ));
    $admin_bar->add_menu(array(
        'id'     => 'hck-support-settings',
        'parent' => 'hck-support-center',
        'title'  => 'Settings',
        'href'   => admin_url('admin.php?page=hck-settings'),
    ));
}
add_action('admin_bar_menu', 'hck_platform_admin_bar_links', 100);

/**
 * Keep the existing first-install notice, with nonce protection for dismissal.
 */
function hck_platform_install_notice() {
    if (!current_user_can('manage_options') || get_option('hck_installation_notice_dismissed')) {
        return;
    }

    $dismiss_nonce = wp_create_nonce('hck_dismiss_notice');
    ?>
    <div class="notice notice-success is-dismissible" id="hck-install-notice">
        <p>
            <strong>🎫 HCK Ticket System is ready!</strong><br>
            Your support center is now available at
            <a href="<?php echo esc_url(home_url('/ticket/')); ?>" target="_blank" rel="noopener"><?php echo esc_html(home_url('/ticket/')); ?></a><br>
            Manage tickets from <a href="<?php echo esc_url(admin_url('admin.php?page=hck-dashboard')); ?>">Support Center → Dashboard</a>
        </p>
        <p>
            <a href="<?php echo esc_url(admin_url('admin.php?page=hck-settings')); ?>" class="button button-primary">Configure Settings</a>
            <a href="<?php echo esc_url(home_url('/ticket/')); ?>" class="button" target="_blank" rel="noopener">View Support Center</a>
            <a href="#" class="button" onclick="jQuery.post(ajaxurl,{action:'hck_dismiss_notice',nonce:'<?php echo esc_js($dismiss_nonce); ?>'});jQuery('#hck-install-notice').remove();return false;">Dismiss</a>
        </p>
    </div>
    <?php
}
add_action('admin_notices', 'hck_platform_install_notice');

function hck_platform_dismiss_notice() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized.'), 403);
    }
    check_ajax_referer('hck_dismiss_notice', 'nonce');
    update_option('hck_installation_notice_dismissed', true, false);
    wp_send_json_success();
}
add_action('wp_ajax_hck_dismiss_notice', 'hck_platform_dismiss_notice');
