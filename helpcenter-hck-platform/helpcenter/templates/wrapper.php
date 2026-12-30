<?php
/**
 * Help Center - Frontend HTML Shell (fully isolated)
 */

if (!defined('ABSPATH')) exit;

$hc_page = get_query_var('hc_page') ?: '404';
$site_name = HC_Core::get_setting('hc_site_title', 'Help Center');
$tagline   = HC_Core::get_setting('hc_tagline', 'How can we help you today?');
$show_search = HC_Core::get_setting('hc_show_search', '1') === '1';

$primary = HC_Core::get_setting('hc_primary_color', '#6366F1');
$accent  = HC_Core::get_setting('hc_accent_color', '#F59E0B');
$bg      = HC_Core::get_setting('hc_bg_color', '#F8FAFC');
$header  = HC_Core::get_setting('hc_header_bg', '#FFFFFF');
$htext   = HC_Core::get_setting('hc_header_text', '#0F172A');

$nav_categories = HC_Core::get_categories(0, 'published');

// Cache-busted asset versions
$js_v  = file_exists(HC_PATH . 'assets/js/frontend.js')  ? filemtime(HC_PATH . 'assets/js/frontend.js')  : HC_VERSION;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if (class_exists('HC_SEO')) HC_SEO::output_meta(); else echo '<title>' . esc_html($site_name) . '</title>'; ?>

<!-- Fonts / Icons (CDN only — no theme CSS) -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/hc-platform-typography.css?v=' . (defined('HC_PATH') && is_file(HC_PATH . 'assets/css/hc-platform-typography.css') ? filemtime(HC_PATH . 'assets/css/hc-platform-typography.css') : (defined('HC_VERSION') ? HC_VERSION : '1'))); ?>">

<!-- Help Center CSS: load legacy components first, then the current responsive layers. -->
<?php
$hc_frontend_css_layers = array(
    'frontend.css',
    'frontend-cards.css',
    'frontend-article.css',
    'frontend-refresh.css',
    'frontend-final.css',
);
foreach ($hc_frontend_css_layers as $hc_frontend_css_file):
    $hc_frontend_css_path = HC_PATH . 'assets/css/' . $hc_frontend_css_file;
    if (!is_file($hc_frontend_css_path)) continue;
?>
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/' . $hc_frontend_css_file . '?v=' . filemtime($hc_frontend_css_path)); ?>">
<?php endforeach; ?>

<!-- Dynamic colors -->
<style id="hc-dynamic-css">
:root {
    --hc-primary: <?php echo esc_html($primary); ?>;
    --hc-primary-hover: <?php echo esc_html(HC_Assets::shade($primary, -20)); ?>;
    --hc-primary-light: <?php echo esc_html(HC_Assets::shade($primary, 180)); ?>;
    --hc-accent: <?php echo esc_html($accent); ?>;
    --hc-bg: <?php echo esc_html($bg); ?>;
    --hc-header-bg: <?php echo esc_html($header); ?>;
    --hc-header-text: <?php echo esc_html($htext); ?>;
}
</style>

<?php if (class_exists('HC_Schema')) HC_Schema::output(); ?>
<!-- HC_INLINE_HEADER_V1: critical header CSS inline to bypass cache -->
<style id="hc-header-inline">
.hc-header-inner {
    max-width: 1600px !important;
    margin: 0 auto !important;
    padding: 0 48px !important;
    height: 72px !important;
    display: grid !important;
    grid-template-columns: auto auto !important;
    justify-content: space-between !important;
    align-items: center !important;
    gap: 40px !important;
}
.hc-logo {
    display: flex !important;
    align-items: center !important;
    gap: 11px !important;
    font-size: 17px !important;
    font-weight: 800 !important;
    color: #0F172A !important;
    letter-spacing: -0.02em !important;
    flex-shrink: 0 !important;
    text-decoration: none !important;
}
.hc-logo i {
    font-size: 24px !important;
    color: #FFFFFF !important;
    background: linear-gradient(135deg, #4F46E5 0%, #6366F1 100%) !important;
    padding: 8px !important;
    border-radius: 11px !important;
    box-shadow: 0 4px 12px rgba(79,70,229,0.28) !important;
}
.hc-header-search {
    max-width: none !important;
    width: 100% !important;
    margin: 0 !important;
    position: relative !important;
}
.hc-search-input-wrap input {
    width: 100% !important;
    padding: 12px 20px 12px 44px !important;
    font-size: 14.5px !important;
    background: #F4F6F8 !important;
    border: 1px solid #E2E8F0 !important;
    border-radius: 12px !important;
}
.hc-search-input-wrap i {
    left: 16px !important;
    color: #94A3B8 !important;
}
.hc-header-nav {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    flex-shrink: 0 !important;
}
.hc-nav-link {
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 9px 16px !important;
    border-radius: 10px !important;
    font-size: 14px !important;
    font-weight: 600 !important;
    color: #475569 !important;
    transition: all 180ms ease !important;
    text-decoration: none !important;
}
.hc-nav-link:hover {
    background: #F4F6F8 !important;
    color: #4F46E5 !important;
}
.hc-nav-link.active {
    background: #EEF2FF !important;
    color: #4F46E5 !important;
}
.hc-container {
    max-width: 1600px !important;
    margin: 0 auto !important;
    padding: 0 48px !important;
}
@media (max-width: 768px) {
    .hc-header-inner {
        padding: 10px 16px !important;
        height: auto !important;
        min-height: 60px !important;
        display: grid !important;
        grid-template-columns: minmax(0,1fr) auto !important;
        grid-template-rows: auto auto;
        align-items: center !important;
        gap: 8px 10px !important;
    }
    .hc-logo { grid-column: 1; grid-row: 1; min-width: 0; }
    .hc-logo span { display: none !important; }
    .hc-header-nav { grid-column: 2; grid-row: 1; justify-self: end; gap: 4px !important; }
    .hc-nav-link { font-size: 11px !important; padding: 8px 9px !important; gap: 5px !important; white-space: nowrap; }
    .hc-nav-link i { display: inline-block !important; font-size: 13px !important; }
    .hc-header-search { grid-column: 1 / -1; grid-row: 2; min-width: 0; width: 100% !important; }
    .hc-container { padding: 0 16px !important; max-width: 100% !important; }
}

/* Search overlay: keep controls/results above the backdrop without blurring the active header. */
.hc-header{position:sticky!important;top:0!important;z-index:1300!important;filter:none!important}
.hc-header-inner{grid-template-columns:minmax(0,1fr) minmax(180px,min(38vw,420px)) minmax(0,1fr)!important;gap:24px!important}
.hc-logo{grid-column:1!important;justify-self:start!important}
.hc-header-search{grid-column:2!important;justify-self:center!important;position:relative!important;z-index:1302!important;width:100%!important;max-width:420px!important;min-width:0!important;margin:0!important}
.hc-header-nav{grid-column:3!important;justify-self:end!important;margin-left:0!important;justify-content:flex-end!important;width:max-content!important;flex-shrink:0!important}
.hc-header-nav .hc-nav-link:last-child{margin-left:0!important}
.hc-search-input-wrap{position:relative!important;z-index:1302!important}
.hc-search-dropdown{position:absolute!important;z-index:1303!important;top:calc(100% + 10px)!important;left:0!important;right:0!important;max-height:min(70vh,520px)!important;overflow:auto!important;background:#fff!important;color:#172033!important;opacity:1!important;filter:none!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;border:1px solid rgba(226,232,240,.95)!important;border-radius:16px!important;box-shadow:0 24px 60px rgba(15,23,42,.22)!important;isolation:isolate!important}
.hc-hero-search{position:relative!important;z-index:1301!important}
.hc-hero-search .hc-search-dropdown{z-index:1303!important}
body.hc-search-active:before{content:'';position:fixed;inset:0;background:rgba(15,23,42,.28);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px);z-index:1200!important;pointer-events:auto!important}
html.hc-search-active,body.hc-search-active{overflow:hidden!important;overscroll-behavior:none!important}
body.hc-search-active .hc-header{position:sticky!important;z-index:1300!important;filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important}
body.hc-search-active .hc-header-search,body.hc-search-active .hc-search-input-wrap{position:relative!important;z-index:1302!important;filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important}
body.hc-search-active .hc-search-dropdown{z-index:1303!important;background:#fff!important;color:#172033!important;opacity:1!important;filter:none!important;-webkit-filter:none!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;pointer-events:auto!important}
body.hc-search-active .hc-search-dropdown *{filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important}
body.hc-search-active .hc-hero{position:relative!important;z-index:1100!important;filter:none!important;-webkit-filter:none!important;opacity:1!important}
body.hc-search-active .hc-hero-search.hc-hero-search-portal{position:fixed!important;z-index:1301!important;isolation:isolate!important;overflow:visible!important;transform:none!important;filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important;box-sizing:border-box!important}
body.hc-search-active .hc-hero-search.hc-hero-search-portal .hc-search-dropdown,body.hc-search-active .hc-search-dropdown-fixed{position:fixed!important;z-index:1302!important;display:block!important;max-height:min(65vh,520px)!important;overflow-y:auto!important;background:#fff!important;color:#172033!important;opacity:1!important;filter:none!important;-webkit-filter:none!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;pointer-events:auto!important}
body.hc-search-active .hc-hero-search.hc-hero-search-portal .hc-search-dropdown *{filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important}
body.hc-home-page .hc-header{display:block!important}
body.hc-home-page .hc-header-inner{grid-template-columns:minmax(0,1fr) auto!important}
body.hc-home-page .hc-logo{grid-column:1!important}
body.hc-home-page .hc-header-nav{grid-column:2!important;justify-self:end!important;margin-left:0!important}
.admin-bar .hc-header{top:32px!important}
@media(max-width:782px){.admin-bar .hc-header{top:46px!important}}
@media(max-width:850px){
 .hc-header-inner{grid-template-columns:minmax(0,1fr) auto!important;grid-template-rows:auto auto!important;gap:12px!important}
 .hc-logo{grid-column:1!important;grid-row:1!important}
 .hc-header-nav{grid-column:2!important;grid-row:1!important;justify-self:end!important}
 .hc-header-search{grid-column:1/-1!important;grid-row:2!important;justify-self:center!important;width:100%!important;max-width:560px!important}
}
@media(max-width:640px){
 .hc-header-inner{gap:8px 10px!important}
 .hc-search-dropdown{max-height:55vh!important}
 body.hc-search-active .hc-hero-search.hc-hero-search-portal{left:8px!important;width:calc(100vw - 16px)!important}
}

/* HC_MOBILE_HEADER_COMPACT_SEARCH_V1: logo, search and Contact share one row. */
@media(max-width:850px){
 body.hc-has-header-search .hc-header-inner{
  width:100%!important;max-width:100%!important;
  grid-template-columns:40px minmax(0,1fr) auto!important;
  grid-template-rows:minmax(44px,auto)!important;
  padding:10px 12px!important;gap:8px!important;
  height:auto!important;min-height:64px!important;align-items:center!important;
 }
 body.hc-has-header-search .hc-logo{grid-column:1!important;grid-row:1!important;min-width:36px!important;justify-self:start!important}
 body.hc-has-header-search .hc-logo span{display:none!important}
 body.hc-has-header-search .hc-header-search{display:block!important;grid-column:2!important;grid-row:1!important;width:100%!important;max-width:none!important;min-width:0!important;justify-self:stretch!important}
 body.hc-has-header-search .hc-header-nav{grid-column:3!important;grid-row:1!important;justify-self:end!important;min-width:0!important;width:auto!important;gap:0!important}
 body.hc-has-header-search .hc-header-nav .hc-nav-link:first-child{display:none!important}
 body.hc-has-header-search .hc-header-nav .hc-nav-link:last-child{display:inline-flex!important;align-items:center!important;gap:6px!important;width:auto!important;min-width:max-content!important;padding:8px 10px!important;min-height:40px!important;font-size:12px!important;white-space:nowrap!important}
 body.hc-has-header-search .hc-header-nav .hc-nav-link:last-child span{display:inline!important}
 body.hc-has-header-search .hc-search-input-wrap{width:100%!important;min-width:0!important}
 body.hc-has-header-search .hc-search-input-wrap input{width:100%!important;min-width:0!important;max-width:100%!important;min-height:40px!important;padding:9px 10px 9px 34px!important;font-size:13px!important;box-sizing:border-box!important}
 body.hc-has-header-search .hc-search-input-wrap>i{left:12px!important}
 body.hc-has-header-search .hc-search-dropdown{max-height:55vh!important}
 body:not(.hc-has-header-search) .hc-header-inner{grid-template-columns:minmax(0,1fr) auto!important;grid-template-rows:minmax(44px,auto)!important;padding:10px 12px!important;gap:8px!important}
 body:not(.hc-has-header-search) .hc-logo{grid-column:1!important;grid-row:1!important}
 body:not(.hc-has-header-search) .hc-header-nav{grid-column:2!important;grid-row:1!important}
}
@media(max-width:360px){
 /* Keep the logo's 40px icon box intact; let only the middle search track shrink. */
 body.hc-has-header-search .hc-header-inner{padding-inline:6px!important;gap:6px!important;grid-template-columns:40px minmax(0,1fr) auto!important}
 body.hc-has-header-search .hc-logo{width:40px!important;min-width:40px!important}
 body.hc-has-header-search .hc-header-nav .hc-nav-link:last-child{padding-inline:6px!important;font-size:11px!important}
 body.hc-has-header-search .hc-search-input-wrap input{padding:8px 5px 8px 30px!important;font-size:12px!important;box-sizing:border-box!important}
 body.hc-has-header-search .hc-search-input-wrap>i{left:10px!important}
}
/* The header's own glass blur creates a second compositing layer over its live results. */
body.hc-search-active .hc-header{
 background:#fff!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;
 filter:none!important;-webkit-filter:none!important;isolation:isolate!important;
}
body.hc-search-active .hc-header-search,
body.hc-search-active .hc-header-search *,
body.hc-search-active .hc-search-dropdown,
body.hc-search-active .hc-search-dropdown *{
 filter:none!important;-webkit-filter:none!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;
 opacity:1!important;text-shadow:none!important;
}
</style>

</head>
<body class="hc-body <?php echo $hc_page === 'home' ? 'hc-home-page' : ''; ?> <?php echo ($hc_page !== 'home' && $show_search) ? 'hc-has-header-search' : ''; ?>">

<header class="hc-header">
    <!-- HC_HEADER_CLEAN -->
    <div class="hc-header-inner">
        <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>" class="hc-logo" aria-label="<?php echo esc_attr($site_name); ?> — Help Center Home">
            <i class="fas fa-circle-question" aria-hidden="true"></i>
            <span><?php echo esc_html($site_name); ?></span>
        </a>

        <?php if ($hc_page !== 'home' && $show_search): ?>
        <form action="<?php echo esc_url(home_url('/helpcenter/search/')); ?>" method="get" class="hc-header-search" role="search">
            <div class="hc-search-input-wrap"><i class="fas fa-search" aria-hidden="true"></i><input type="search" name="q" id="hcSearchInput" placeholder="Search help articles…" autocomplete="off" aria-label="Search help articles"></div>
            <div class="hc-search-dropdown" id="hcSearchDropdown" aria-live="polite"></div>
        </form>
        <?php endif; ?>

        <nav class="hc-header-nav">
            <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>" class="hc-nav-link <?php echo $hc_page === 'home' ? 'active' : ''; ?>" aria-label="Help Center home">
                <i class="fas fa-home" aria-hidden="true"></i> Home
            </a>
            <a href="<?php echo esc_url(home_url('/helpcenter/contact/')); ?>" class="hc-nav-link <?php echo $hc_page === 'contact' ? 'active' : ''; ?>" aria-label="Contact support">
                <i class="fas fa-headset" aria-hidden="true"></i> Contact
            </a>
        </nav>
    </div>

    
</header>

<!-- HC_NAV_OUTSIDE: category nav moved outside sticky header -->
<!-- HC_NAV_REMOVED: category nav removed -->

<main class="hc-main">
    <div class="hc-container">
        <?php if (class_exists('HC_SEO')) HC_SEO::render_breadcrumbs(); ?>
        <?php
        switch ($hc_page) {
            case 'home':     include HC_TEMPLATES . 'home.php'; break;
            case 'categories-all': include HC_TEMPLATES . 'categories-all.php'; break;
            case 'category': include HC_TEMPLATES . 'category.php'; break;
            case 'article':  include HC_TEMPLATES . 'article.php'; break;
            case 'search':   include HC_TEMPLATES . 'search.php'; break;
            case 'latest':   include HC_TEMPLATES . 'archive.php'; break;
            case 'popular':  include HC_TEMPLATES . 'archive.php'; break;
            case 'contact':  include HC_TEMPLATES . 'contact.php'; break;
            default:         include HC_TEMPLATES . '404.php'; break;
        }
        ?>
    </div>
</main>

<footer class="hc-footer">
    <div class="hc-footer-inner">
        <p>&copy; <?php echo date('Y'); ?> <?php echo esc_html(get_bloginfo('name')); ?> &middot; <?php echo esc_html($site_name); ?></p>
        <div class="hc-footer-links">
            <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>">Home</a>
            <a href="<?php echo esc_url(home_url('/helpcenter/contact/')); ?>">Contact</a>
        </div>
    </div>
</footer>

<button type="button" class="hc-back-top" id="hcBackTop" aria-label="Back to top">
    <i class="fas fa-arrow-up"></i>
</button>

<script src="<?php echo esc_url(includes_url('js/jquery/jquery.min.js')); ?>"></script>
<script>
var hcData = {
    ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
    nonce:   <?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,
    homeUrl: <?php echo wp_json_encode(home_url('/helpcenter/')); ?>,
    liveSearch: <?php echo HC_Core::get_setting('hc_show_live_search', '1') === '1' ? 'true' : 'false'; ?>,
    aiEnabled: <?php echo HC_Core::get_setting('hc_ai_enabled', '0') === '1' ? 'true' : 'false'; ?>
};
</script>
<script src="<?php echo esc_url(HC_ASSETS . 'js/frontend.js?v=' . $js_v); ?>"></script>

<?php
// Render the floating assistant inside the isolated Help Center document.
// Do not fire wp_footer: theme callbacks can inject the main site's footer widgets/content here.
if (class_exists('HC_AI')) { HC_AI::widget(); }
// Still print scripts explicitly enqueued for this request without firing theme footer callbacks.
if (function_exists('wp_print_footer_scripts')) { wp_print_footer_scripts(); }
?>

</body>
</html>
<?php
exit;
