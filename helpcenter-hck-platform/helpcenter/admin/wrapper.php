<?php
/**
 * Help Center Admin - HTML Shell (fully isolated)
 */

if (!defined('ABSPATH')) exit;

$page = get_query_var('hc_page') ?: 'admin-dashboard';
$legacy_hub = sanitize_key(get_query_var('hc_hub'));
if ($page === 'admin-ai-platform' || ($page === 'admin-hub' && $legacy_hub === 'ai-platform')) {
    wp_safe_redirect(home_url('/support-operations/#configuration-ai'));
    exit;
}
if ($page === 'admin-web-push') {
    wp_safe_redirect(home_url('/support-operations/#configuration-push'));
    exit;
}
if ($page === 'admin-human-support') {
    wp_safe_redirect(home_url('/support-operations/#history-helpcenter'));
    exit;
}
if ($page === 'admin-agents' || ($page === 'admin-hub' && $legacy_hub === 'agents-team')) {
    wp_safe_redirect(home_url('/support-operations/#agents'));
    exit;
}
if ($page === 'admin-hub' && $legacy_hub === 'support-operations') {
    wp_safe_redirect(home_url('/support-operations/#general'));
    exit;
}
$hcops_embed = isset($_GET['hcops_embed']) && sanitize_text_field(wp_unslash($_GET['hcops_embed'])) === '1';
$user = wp_get_current_user();
$site_name = HC_Core::get_setting('hc_site_title', 'Help Center');
$counts = HC_Admin::get_counts();
$menu_items = array(
    array('id'=>'dashboard','group'=>'OVERVIEW','label'=>'Dashboard','url'=>home_url('/helpcenter/admin/'),'icon'=>'fa-chart-pie','pages'=>array('admin-dashboard')),
    array('id'=>'knowledge-base','group'=>'CONTENT','label'=>'Knowledge Base','url'=>home_url('/helpcenter/admin/section/knowledge-base/'),'icon'=>'fa-book-open','pages'=>array('admin-hub','admin-articles','admin-article-edit','admin-categories','admin-category-edit','admin-faqs','admin-faq-edit','admin-popular','admin-revisions')),
    array('id'=>'analytics-quality','group'=>'INSIGHTS','label'=>'Analytics & Quality','url'=>home_url('/helpcenter/admin/section/analytics-quality/'),'icon'=>'fa-chart-line','pages'=>array('admin-search-log','admin-seo-audit','admin-performance-audit')),
    array('id'=>'support-command-center','group'=>'SUPPORT','label'=>'Support Overview','url'=>home_url('/support-operations/'),'icon'=>'fa-gauge-high','pages'=>array('support-operations-console')),
    array('id'=>'settings','group'=>'ADMINISTRATION','label'=>'Settings','url'=>home_url('/helpcenter/admin/section/settings/'),'icon'=>'fa-sliders','pages'=>array('admin-settings')),
    array('id'=>'documentation','group'=>'ADMINISTRATION','label'=>'Documentation','url'=>home_url('/helpcenter/admin/documentation/'),'icon'=>'fa-book-open-reader','pages'=>array('admin-documentation')),
    array('id'=>'technical-docs','group'=>'ADMINISTRATION','label'=>'Technical Docs','url'=>'https://helpcenter-author-docs.pages.dev/','icon'=>'fa-book-open','pages'=>array(),'external'=>true),
);


if (!current_user_can('manage_options') && class_exists('HC_Live_Support') && HC_Live_Support::can_manage()) {
    $allowed_support_menu_ids = array();
    if (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user()) $allowed_support_menu_ids[] = 'support-command-center';
    $allowed_support_menu_ids[] = 'technical-docs';
    $menu_items = array_values(array_filter($menu_items, function($item) use ($allowed_support_menu_ids) { return in_array($item['id'], $allowed_support_menu_ids, true); }));
}

$current_id = '';
if ($page === 'admin-hub') {
    $hub_key = sanitize_key(get_query_var('hc_hub'));
    $current_id = in_array($hub_key, array('knowledge-base','analytics-quality','settings'), true) ? $hub_key : 'knowledge-base';
} else {
    foreach ($menu_items as $item) {
        if (in_array($page, $item['pages'], true)) { $current_id = $item['id']; break; }
    }
}

$page_titles = array(
    'admin-dashboard'      => 'Dashboard',
    'admin-hub'            => array('knowledge-base'=>'Knowledge Base','analytics-quality'=>'Analytics & Quality','settings'=>'Settings')[sanitize_key(get_query_var('hc_hub'))] ?? 'Workspace',
    'admin-articles'       => 'Articles',
    'admin-article-edit'   => 'Edit Article',
    'admin-categories'     => 'Categories',
    'admin-category-edit'  => 'Edit Category',
    'admin-faqs'           => 'FAQs',
    'admin-faq-edit'       => 'Edit FAQ',
    'admin-revisions'      => 'Revision History',
    'admin-search-log'     => 'Search Log',
    'admin-seo-audit'      => 'SEO Audit',
    'admin-performance-audit' => 'Performance & Security',
    'admin-documentation' => 'Documentation & Guides',
    'admin-settings'       => 'Settings — ' . ucwords(str_replace('-', ' ', sanitize_key(get_query_var('hc_settings_section') ?: 'general'))),
    'admin-human-support'  => 'Human Support',
    'admin-agents' => 'Support Agents',
);
$page_title = isset($page_titles[$page]) ? $page_titles[$page] : 'Help Center';

$template_map = array(
    'admin-dashboard'     => 'dashboard.php',
    'admin-hub'           => 'section-hub.php',
    'admin-articles'      => 'articles-list.php',
    'admin-article-edit'  => 'article-edit.php',
    'admin-popular'       => 'popular-list.php',
    'admin-categories'    => 'categories-list.php',
    'admin-category-edit' => 'category-edit.php',
    'admin-faqs'          => 'faqs-list.php',
    'admin-faq-edit'      => 'faq-edit.php',
    'admin-revisions'     => 'revisions.php',
    'admin-search-log'    => 'search-log.php',
    'admin-seo-audit'     => 'seo-audit.php',
    'admin-performance-audit' => 'performance-audit.php',
    'admin-settings'      => 'settings.php',
    'admin-documentation' => 'documentation.php',
    'admin-human-support' => 'human-support.php',
    'admin-agents' => 'agents.php',
);

$css_v = file_exists(HC_PATH . 'assets/css/admin.css') ? filemtime(HC_PATH . 'assets/css/admin.css') . '-' . wp_rand(1000,9999) : HC_VERSION;
$js_v  = file_exists(HC_PATH . 'assets/js/admin.js')  ? filemtime(HC_PATH . 'assets/js/admin.js')  : HC_VERSION;
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html($page_title); ?> — Help Center Admin</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/hc-platform-typography.css?v=' . (defined('HC_PATH') && is_file(HC_PATH . 'assets/css/hc-platform-typography.css') ? filemtime(HC_PATH . 'assets/css/hc-platform-typography.css') : (defined('HC_VERSION') ? HC_VERSION : '1'))); ?>">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/admin.css?v=' . $css_v); ?>">
<?php foreach (array('admin-refresh.css', 'admin-final.css') as $hc_layer): $hc_layer_path = HC_PATH . 'assets/css/' . $hc_layer; if (file_exists($hc_layer_path)): ?>
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/' . $hc_layer . '?v=' . filemtime($hc_layer_path)); ?>">
<?php endif; endforeach; ?>
<?php /* HC_ENQUEUE_EDITOR_WRAPPER + HC_EDITOR_HOOKS */
if (in_array($page, array('admin-article-edit','admin-faq-edit'), true)) {
    // Enqueue BEFORE printing so scripts actually appear in the head
    wp_enqueue_media();
    wp_enqueue_editor();
    // HC_NO_EMOJI: disable deprecated emoji functions
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    wp_print_styles();
    wp_print_head_scripts();
}
?>
<style id="hc-inline-table-fix">
/* Keep the three-column sizing fix limited to the compact dashboard summaries.
   Article, Category and FAQ management tables have their own column layouts. */
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table {
    table-layout: fixed !important;
    width: 100% !important;
    min-width: 0 !important;
    display: table !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table th,
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table td {
    display: table-cell !important;
    text-align: left !important;
    padding: 16px 24px !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) th:nth-child(1),
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) td:nth-child(1) {
    width: 60% !important;
    text-align: left !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) th:nth-child(2),
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) td:nth-child(2) {
    width: 15% !important;
    text-align: left !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) th:nth-child(3),
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table:not(.hc-dashboard-summary-table-two-col) td:nth-child(3) {
    width: 25% !important;
    text-align: right !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table-two-col th:first-child,
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table-two-col td:first-child {
    width: 75% !important;
}
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table-two-col th:last-child,
.hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table-two-col td:last-child {
    width: 25% !important;
    text-align: right !important;
}
@media (max-width: 767px) {
    .hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table th,
    .hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table td {
        padding: 10px 12px !important;
        font-size: 11px !important;
    }
}
@media (max-width: 520px) {
    .hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table th,
    .hc-admin-card-body.hc-flush table.hc-admin-table.hc-dashboard-summary-table td {
        padding: 9px 8px !important;
    }
}
</style>
<?php if ($hcops_embed): ?>
<style id="hcops-embedded-helpcenter-admin">
html,body.hc-admin-body.hcops-embedded{min-height:0!important;margin:0!important;padding:0!important;background:#f5f7fb!important;overflow-x:hidden!important}
body.hcops-embedded .hc-admin-layout{display:block!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;min-height:0!important;margin:0!important}
body.hcops-embedded .hc-admin-sidebar,body.hcops-embedded .hc-admin-topbar,body.hcops-embedded .hc-admin-overlay{display:none!important}
body.hcops-embedded .hc-admin-main{display:block!important;width:100%!important;max-width:none!important;min-height:0!important;margin:0!important;padding:0!important}
body.hcops-embedded .hc-admin-content{width:100%!important;max-width:none!important;margin:0!important;padding:16px!important}
body.hcops-embedded .hc-admin-content>.hc-admin-page-intro{display:none!important}
body.hcops-embedded .hc-ai-tabs{top:0!important}
body.hcops-embedded .hc-support-page-tabs{top:0!important}
body.hcops-embedded .hc-support-save-dock{left:12px!important;right:12px!important;bottom:12px!important;max-width:none!important}
</style>
<?php endif; ?>
</head>
<body class="hc-admin-body<?php echo $hcops_embed ? ' hcops-embedded' : ''; ?>">

<div class="hc-admin-layout">

    <aside class="hc-admin-sidebar" id="hcAdminSidebar" aria-label="Help Center admin navigation">
        <div class="hc-admin-sidebar-head">
            <i class="fas fa-circle-question"></i>
            <span>Help Center</span>
            <button type="button" class="hc-admin-sidebar-close" id="hcAdminSidebarClose" aria-label="Close navigation menu">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <nav class="hc-admin-nav">
            <?php $last_group = ''; foreach ($menu_items as $item):
                if ($item['group'] !== $last_group) { echo '<div class="hc-admin-nav-section-label">' . esc_html($item['group']) . '</div>'; $last_group = $item['group']; }
                $active = $item['id'] === $current_id;
                $badge = 0;
                if ($item['id'] === 'knowledge-base') $badge = $counts['articles'] + $counts['categories'] + $counts['faqs'];
                if ($item['id'] === 'support-command-center') $badge = $counts['support'];
            ?>
            <a href="<?php echo esc_url($item['url']); ?>" <?php echo !empty($item['external']) || $item['id'] === 'support-command-center' ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="hc-admin-nav-link <?php echo $active ? 'active' : ''; ?>">
                <i class="fas <?php echo esc_attr($item['icon']); ?>"></i>
                <span><?php echo esc_html($item['label']); ?></span>
                <?php if (in_array($item['id'], array('knowledge-base','support-command-center'), true) && $badge > 0): $badge_label = $badge > 999 ? '999+' : (string) $badge; $badge_title = number_format_i18n($badge) . ' ' . strtolower($item['label']); ?><span class="hc-admin-nav-badge" title="<?php echo esc_attr($badge_title); ?>" aria-label="<?php echo esc_attr($badge_title); ?>"><?php echo esc_html($badge_label); ?></span><?php endif; ?>
            </a>
            <?php if ($item['id'] === 'knowledge-base'): ?>
            <?php
                $hc_kb_submenu_items = array(
                    array('label'=>'Articles','url'=>home_url('/helpcenter/admin/articles/'),'pages'=>array('admin-articles','admin-article-edit')),
                    array('label'=>'Categories','url'=>home_url('/helpcenter/admin/categories/'),'pages'=>array('admin-categories','admin-category-edit')),
                    array('label'=>'FAQs','url'=>home_url('/helpcenter/admin/faqs/'),'pages'=>array('admin-faqs','admin-faq-edit')),
                    array('label'=>'Popular','url'=>home_url('/helpcenter/admin/popular/'),'pages'=>array('admin-popular')),
                    array('label'=>'Revisions','url'=>home_url('/helpcenter/admin/section/knowledge-base/'),'pages'=>array('admin-revisions'))
                );
                $hc_kb_current_page = sanitize_key($page);
            ?>
            <nav class="hc-admin-nav-submenu" aria-label="Knowledge Base pages" <?php echo $active ? '' : 'hidden'; ?>>
                <?php foreach ($hc_kb_submenu_items as $child): $child_active = in_array($hc_kb_current_page, $child['pages'], true); ?>
                <a href="<?php echo esc_url($child['url']); ?>" class="<?php echo $child_active ? 'active' : ''; ?>" <?php echo $child_active ? 'aria-current="page"' : ''; ?>><?php echo esc_html($child['label']); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="hc-admin-sidebar-foot">
            <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>" target="_blank" class="hc-admin-nav-link">
                <i class="fas fa-external-link-alt"></i>
                <span>View Help Center</span>
            </a>
            <a href="<?php echo esc_url(home_url('/ticket/admin/')); ?>" target="_blank" class="hc-admin-nav-link">
                <i class="fas fa-headset"></i>
                <span>Ticket Admin</span>
            </a>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/helpcenter/admin/'))); ?>" class="hc-admin-nav-link">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <div class="hc-admin-main">
        <header class="hc-admin-topbar">
            <button type="button" class="hc-admin-menu-toggle" id="hcAdminMenuToggle" aria-label="Open navigation menu" aria-controls="hcAdminSidebar" aria-expanded="false">
                <i class="fas fa-bars"></i>
            </button>
            <h1 class="hc-admin-topbar-title"><?php echo esc_html($page_title); ?> <?php if (class_exists("HC_Documentation")) { $hc_doc_topic = $page === "admin-documentation" ? "start-here" : (in_array($page, array("admin-articles","admin-categories","admin-category-edit","admin-faqs","admin-faq-edit","admin-revisions"), true) ? "knowledge-base" : ($page === "admin-settings" ? "support-operations" : ($page === "admin-dashboard" ? "start-here" : "support-operations"))); echo HC_Documentation::help_icon($hc_doc_topic, "Open help for " . $page_title); } ?></h1>
            <div class="hc-admin-topbar-user">
                <span><?php echo esc_html($user->display_name); ?></span>
                <img src="<?php echo esc_url(get_avatar_url($user->ID, array('size' => 32))); ?>" alt="">
            </div>
        </header>

        <div class="hc-admin-content">
            <?php HC_Admin::render_notice(); ?>

            <?php
            if (isset($template_map[$page])) {
                include HC_ADMIN_PATH . $template_map[$page];
            } else {
                echo '<div class="hc-admin-empty"><p>Page not found</p></div>';
            }
            ?>
        </div>
    </div>

</div>

<div class="hc-admin-overlay" id="hcAdminOverlay" aria-hidden="true"></div>


<script>
var hcAdmin = {
    ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
    nonce:   <?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,
    homeUrl: <?php echo wp_json_encode(home_url('/helpcenter/admin/')); ?>
};
</script>

<?php

?>

<?php /* HC_EDITOR_HOOKS: footer scripts */
if (in_array($page, array('admin-article-edit','admin-faq-edit'), true)) {
    wp_print_media_templates();
    wp_print_footer_scripts();
}
?>
<?php
// HC_INLINE_JQUERY: load jQuery and admin.js inline JUST BEFORE </body>
$jquery_path = ABSPATH . 'wp-includes/js/jquery/jquery.min.js';
if (file_exists($jquery_path)) {
    echo "<script data-cfasync=\"false\">\n" . file_get_contents($jquery_path) . "\n</script>\n";
}
$admin_js_path = HC_PATH . 'assets/js/admin.js';
if (file_exists($admin_js_path)) {
    echo "<script data-cfasync=\"false\">\n" . file_get_contents($admin_js_path) . "\n</script>\n";
}
?>
<?php

?>
</body>
</html>
<?php
exit;
