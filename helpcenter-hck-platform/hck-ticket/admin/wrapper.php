<?php
/**
 * HCK Ticket System - Admin Wrapper
 * Standalone dark-sidebar layout. No theme header/footer.
 */

if (!defined('ABSPATH')) exit;

$hck_page = get_query_var('hck_page') ?: 'admin-dashboard';
$legacy_hck_settings = sanitize_key(get_query_var('hck_settings_section'));
if ($hck_page === 'admin-settings' && in_array($legacy_hck_settings, array('r2-storage','cloudflare'), true)) {
    $target = $legacy_hck_settings === 'r2-storage' ? 'r2' : 'cloudflare';
    wp_safe_redirect(home_url('/support-operations/configuration/' . $target . '/'));
    exit;
}
if ($hck_page === 'admin-settings') {
    $settings_target = in_array($legacy_hck_settings, array('email','automation'), true) ? 'email-hck' : 'general';
    wp_safe_redirect(home_url($settings_target === 'email-hck' ? '/ticket/admin/email-templates/' : '/support-operations/general/'));
    exit;
}
if ($hck_page === 'admin-sla' || ($hck_page === 'admin-hub' && sanitize_key(get_query_var('hck_hub')) === 'sla')) {
    wp_safe_redirect(home_url('/support-operations/sla/'));
    exit;
}
if ($hck_page === 'admin-team' || ($hck_page === 'admin-hub' && sanitize_key(get_query_var('hck_hub')) === 'agents-team')) {
    wp_safe_redirect(home_url('/support-operations/agents/'));
    exit;
}
if ($hck_page === 'admin-csat') {
    wp_safe_redirect(home_url('/support-operations/performance/hck-csat/'));
    exit;
}
if ($hck_page === 'admin-hub' && sanitize_key(get_query_var('hck_hub')) === 'settings') {
    wp_safe_redirect(home_url('/support-operations/general/'));
    exit;
}
$hcops_embed = isset($_GET['hcops_embed']) && sanitize_text_field(wp_unslash($_GET['hcops_embed'])) === '1';
$ticket_id = get_query_var('hck_ticket');

$current_user = wp_get_current_user();
$is_agent_workspace = !hck_is_supervisor_user();
if ($hck_page === 'admin-dashboard' && $is_agent_workspace) { wp_safe_redirect(home_url('/ticket/agent/')); exit; }
$site_name = hck_get_setting('hck_site_title', 'Support Center');

// Stats for sidebar badges
$stats = hck_get_admin_stats();

// Keep the admin/agent attachment picker aligned with the server-side policy.
$hck_upload_config = function_exists('hck_get_upload_config')
    ? hck_get_upload_config()
    : array('max_mb' => 10, 'allowed_extensions' => array('jpg','jpeg','png','webp','pdf','zip','doc','docx'));
$hck_upload_accept = implode(',', array_map(static function($extension) {
    return '.' . $extension;
}, $hck_upload_config['allowed_extensions']));

$css_file = HCK_PATH . 'assets/admin/admin.css';
$js_file  = HCK_PATH . 'assets/admin/admin.js';
$css_ver  = file_exists($css_file) ? filemtime($css_file) : HCK_VERSION;
$js_ver   = file_exists($js_file)  ? filemtime($js_file)  : HCK_VERSION;

// Determine active menu
$menu = array(
    'agent-dashboard' => 'agent-dashboard',
    'admin-dashboard' => 'dashboard',
    'admin-hub' => 'hub',
    'admin-tickets'   => 'tickets',
    'admin-view'      => $is_agent_workspace ? 'agent-dashboard' : 'tickets',
    'admin-customer'  => 'customers',
    'admin-customers' => 'customers',
    'admin-settings'  => 'settings',
    'admin-sla'       => 'sla',
    'admin-team'      => 'team',
    'admin-csat'      => 'csat',
    'admin-email-templates' => 'email-templates',
);
$active = isset($menu[$hck_page]) ? $menu[$hck_page] : 'dashboard';
if ($hck_page === 'admin-hub') {
    $hub_key = sanitize_key(get_query_var('hck_hub'));
    $active = ($hub_key === 'tickets') ? 'tickets' : (($hub_key === 'customers') ? 'customers' : (($hub_key === 'agents-team') ? 'team' : (($hub_key === 'sla') ? 'sla' : (($hub_key === 'settings') ? 'settings' : 'hub'))));
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin - <?php echo esc_html($site_name); ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/hc-platform-typography.css?v=' . (defined('HC_PATH') && is_file(HC_PATH . 'assets/css/hc-platform-typography.css') ? filemtime(HC_PATH . 'assets/css/hc-platform-typography.css') : (defined('HC_VERSION') ? HC_VERSION : '1'))); ?>">
<link rel="stylesheet" href="<?php echo esc_url(HCK_ASSETS . 'admin/admin.css?v=' . $css_ver); ?>">
<?php if ($hcops_embed): ?>
<style id="hcops-embedded-hck-admin">
html,body.hck-admin-body.hcops-embedded{min-height:0!important;margin:0!important;padding:0!important;background:#f5f7fb!important;overflow-x:hidden!important}
body.hcops-embedded .hck-admin-layout{display:block!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;min-height:0!important;margin:0!important}
body.hcops-embedded .hck-sidebar,body.hcops-embedded .hck-admin-topbar,body.hcops-embedded .hck-sidebar-overlay{display:none!important}
body.hcops-embedded .hck-admin-main{display:block!important;width:100%!important;max-width:none!important;min-height:0!important;margin:0!important;padding:0!important}
body.hcops-embedded .hck-admin-content{width:100%!important;max-width:none!important;margin:0!important;padding:16px!important}
body.hcops-embedded .hck-settings-workspace-nav,body.hcops-embedded .hck-settings-workspace-intro{display:none!important}
</style>
<?php endif; ?>
</head>
<body class="hck-admin-body<?php echo $hcops_embed ? ' hcops-embedded' : ''; ?>">

<div class="hck-admin-layout">

    <!-- SIDEBAR -->
    <aside class="hck-sidebar" id="hckSidebar" aria-label="HCK ticket administration navigation">
        <div class="hck-sidebar-header">
            <i class="fas fa-headset"></i>
            <span><?php echo $is_agent_workspace ? 'Agent Workspace' : 'Support Admin'; ?></span>
            <button type="button" class="hck-sidebar-close" id="hckSidebarClose" aria-label="Close sidebar">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <nav class="hck-sidebar-nav">
            <?php if ($is_agent_workspace): ?>
            <?php $agent_view = sanitize_key(wp_unslash($_GET['view'] ?? 'active')); $agent_views = array('active'=>'My Workspace','action'=>'Needs action','waiting'=>'Waiting for customer','overdue'=>'Overdue','due-soon'=>'Due soon','completed'=>'Completed'); if (!isset($agent_views[$agent_view])) $agent_view='active'; ?>
            <div class="hck-sidebar-section-label">MY WORK</div>
            <?php foreach ($agent_views as $agent_view_key=>$agent_view_label): ?>
                <a href="<?php echo esc_url(add_query_arg(array('view'=>$agent_view_key),home_url('/ticket/agent/'))); ?>" class="hck-sidebar-link <?php echo $agent_view === $agent_view_key ? 'active' : ''; ?>" <?php echo $agent_view === $agent_view_key ? 'aria-current="page"' : ''; ?>>
                    <i class="fas <?php echo esc_attr(array('active'=>'fa-layer-group','action'=>'fa-reply','waiting'=>'fa-hourglass-half','overdue'=>'fa-triangle-exclamation','due-soon'=>'fa-stopwatch','completed'=>'fa-circle-check')[$agent_view_key]); ?>"></i><span><?php echo esc_html($agent_view_label); ?></span>
                </a>
            <?php endforeach; ?>
            <?php else: ?>
            <div class="hck-sidebar-section-label">OVERVIEW</div>
            <a href="<?php echo esc_url(hck_admin_url()); ?>" class="hck-sidebar-link <?php echo $active === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i>
                <span>Dashboard</span>
            </a>
            <div class="hck-sidebar-section-label">SUPPORT</div>
            <a href="<?php echo esc_url(home_url('/support-operations/')); ?>" target="_blank" rel="noopener noreferrer" class="hck-sidebar-link"><i class="fas fa-gauge-high"></i><span>Support Operations</span></a>
            <a href="<?php echo esc_url(hck_admin_url('tickets/')); ?>" class="hck-sidebar-link <?php echo in_array($active,array('tickets','hub'),true) && ($hck_page === 'admin-tickets' || ($hck_page === 'admin-hub' && sanitize_key(get_query_var('hck_hub')) === 'tickets')) ? 'active' : ''; ?>"><i class="fas fa-ticket-alt"></i><span>Ticket Management</span><?php if ($stats['unassigned'] > 0): ?><span class="hck-sidebar-badge"><?php echo (int)$stats['unassigned']; ?></span><?php endif; ?></a>
            <div class="hck-sidebar-section-label">CUSTOMERS</div>
            <a href="<?php echo esc_url(hck_admin_url('section/customers/')); ?>" class="hck-sidebar-link <?php echo $active === 'customers' || ($active === 'hub' && sanitize_key(get_query_var('hck_hub')) === 'customers') ? 'active' : ''; ?>"><i class="fas fa-users"></i><span>Customers</span></a>
            <?php if (hck_is_supervisor_user()): ?>
            <?php if (current_user_can('manage_options')): ?>
            <div class="hck-sidebar-section-label">ADMINISTRATION</div>
            <a href="<?php echo esc_url(home_url('/ticket/admin/email-templates/')); ?>" class="hck-sidebar-link <?php echo $hck_page === 'admin-email-templates' ? 'active' : ''; ?>" <?php echo $hck_page === 'admin-email-templates' ? 'aria-current="page"' : ''; ?>><i class="fas fa-envelope-open-text"></i><span>Email Templates</span></a>
            <?php endif; ?>
            <?php endif; ?>
            <?php endif; ?>
        </nav>
        
                <div class="hck-sidebar-footer">
            <?php if ($is_agent_workspace): ?>
            <a href="<?php echo esc_url(home_url('/support-agent/')); ?>" class="hck-sidebar-link"><i class="fas fa-comments"></i><span>HelpCenter Agent Desk</span></a>
            <?php else: ?>
            <a href="<?php echo esc_url(home_url('/ticket/')); ?>" target="_blank" class="hck-sidebar-link">
                <i class="fas fa-external-link-alt"></i>
                <span>Customer View</span>
            </a>
            <a href="<?php echo esc_url(home_url('/helpcenter/admin/')); ?>" target="_blank" class="hck-sidebar-link"><i class="fas fa-circle-question"></i><span>Help Center Admin</span></a>
            <a href="https://helpcenter-author-docs.pages.dev/" target="_blank" rel="noopener noreferrer" class="hck-sidebar-link"><i class="fas fa-book-open"></i><span>Technical Docs</span></a>
            <?php endif; ?>
            <a href="<?php echo esc_url(wp_logout_url($is_agent_workspace ? home_url('/support-agent/login/') : home_url('/ticket/admin/'))); ?>" class="hck-sidebar-link">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- MAIN -->
    <div class="hck-admin-main">
        
        <header class="hck-admin-topbar">
            <button type="button" class="hck-sidebar-toggle" id="hckSidebarToggle" aria-label="Open navigation menu" aria-controls="hckSidebar" aria-expanded="false">
    <i class="fas fa-bars"></i>
</button>
            <div class="hck-admin-topbar-title">
                <?php
                $titles = array(
                    'agent-dashboard' => 'My Workspace',
                    'admin-dashboard' => 'Dashboard',
                    'admin-hub' => array('tickets'=>'Ticket Management','customers'=>'Customers','agents-team'=>'Agents & Team','sla'=>'SLA Management','settings'=>'Settings')[sanitize_key(get_query_var('hck_hub'))] ?? 'Workspace',
                    'admin-tickets'   => 'All Tickets',
                    'admin-view'      => 'Ticket Details',
                    'admin-customer'  => 'Customer 360',
                    'admin-customers' => 'Customers',
                    'admin-settings'  => 'Settings — ' . ucwords(str_replace('-', ' ', sanitize_key(get_query_var('hck_settings_section') ?: 'general'))),
                    'admin-sla'       => 'SLA Management',
                    'admin-team'      => 'Team & Performance',
                    'admin-csat'      => 'Customer Satisfaction',
                    'admin-email-templates' => 'Email Templates',
                );
                echo isset($titles[$hck_page]) ? esc_html($titles[$hck_page]) : 'Admin';
                ?>
            </div>
            <div class="hck-header-alert-control" id="hckHeaderAlertControl">
                <button type="button" class="hck-header-alert-toggle" id="hckHeaderAlertToggle" aria-expanded="false" aria-controls="hckHeaderAlertPanel" title="Notification preferences"><i class="fas fa-bell"></i><span>Alerts</span></button>
                <section class="hck-header-alert-panel" id="hckHeaderAlertPanel" hidden>
                    <strong>Notification preferences</strong>
                    <p id="hckHeaderAlertStatus">Administrator-selected sound · preferences are saved in this browser.</p>
                    <label><span>Sound alerts</span><input type="checkbox" id="hckHeaderAlertEnabled"></label>
                    <label class="hck-alert-volume"><span>Volume</span><input type="range" id="hckHeaderAlertVolume" min="0" max="1" step="0.05"><output id="hckHeaderAlertVolumeValue">90%</output></label>
                    <div class="hck-header-alert-browser">
                        <div><span><i class="fas fa-desktop"></i> Desktop notifications</span><strong id="hckHeaderAlertPermission" aria-live="polite">Checking browser permission…</strong></div>
                        <small>Receive assignment and customer-reply alerts through the browser push service, including when you leave this ticket page.</small>
                        <button type="button" id="hckHeaderAlertDesktop" data-hc-enable-push>Enable background notifications</button><button type="button" id="hckHeaderAlertPushTest" hidden disabled>Send test notification to this device</button>
                    </div>
                    <div class="hck-header-alert-actions"><button type="button" id="hckHeaderAlertTest"><i class="fas fa-volume-high"></i> Test sound</button><button type="button" id="hckHeaderAlertClose">Close</button></div>
                </section>
            </div>
            <div class="hck-admin-topbar-user">
                <span><?php echo esc_html($current_user->display_name); ?></span>
                <img src="<?php echo esc_url(hck_get_avatar($current_user->ID, 32)); ?>" alt="">
            </div>
        </header>
        
        <div class="hck-admin-content">
            <?php
            switch ($hck_page) {
                case 'agent-dashboard': include HCK_ADMIN . 'agent-dashboard.php'; break;
                case 'admin-dashboard': include HCK_ADMIN . 'dashboard.php';     break;
                case 'admin-hub':       include HCK_ADMIN . 'section-hub.php'; break;
                case 'admin-tickets':   include HCK_ADMIN . 'tickets.php';       break;
                case 'admin-view':      include HCK_ADMIN . 'ticket-view.php';   break;
                case 'admin-customer':  include HCK_ADMIN . 'customer-view.php';  break;
                case 'admin-customers': include HCK_ADMIN . 'customers.php';       break;
                case 'admin-settings':  include HCK_ADMIN . 'settings.php';      break;
                case 'admin-email-templates': include HCK_ADMIN . 'operations/email-templates-hck.php'; break;
                case 'admin-sla':       include HCK_ADMIN . 'sla.php';           break;
                case 'admin-team':      include HCK_ADMIN . 'team.php';          break;
                case 'admin-csat':      hck_phase2_admin_csat_page();             break;
                default:
                    echo '<div class="hck-admin-empty"><h2>Page not found</h2></div>';
            }
            ?>
        </div>
        
    </div>

</div>

<div class="hck-sidebar-overlay" id="hckSidebarOverlay" aria-hidden="true"></div>

<script>
window.hckData = {
    ajaxUrl: '<?php echo esc_url(admin_url("admin-ajax.php")); ?>',
    nonce: '<?php echo wp_create_nonce("hck_nonce"); ?>',
    userId: <?php echo (int) get_current_user_id(); ?>,
    alertsEnabled: <?php echo class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_notifications_enabled','1') === '1' ? 'true' : 'false'; ?>,
    browserNotificationsEnabled: <?php echo class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_browser_notifications','1') === '1' ? 'true' : 'false'; ?>,
    pushConfigured: <?php echo class_exists('HC_Web_Push') && !empty(HC_Web_Push::keys()) ? 'true' : 'false'; ?>,
    alertSound: <?php echo wp_json_encode(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_alert_sound','urgent') : 'urgent'); ?>,
    alertVolume: <?php echo (float)max(0.2,min(1,(float)(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_alert_volume','0.9') : '0.9'))); ?>,
    homeUrl: '<?php echo esc_url(hck_admin_url()); ?>',
    ticketId: <?php echo $hck_page === 'admin-view' ? (int) $ticket_id : 0; ?>,
    maxAttachmentSizeMb: <?php echo (int) $hck_upload_config['max_mb']; ?>,
    allowedAttachmentTypes: <?php echo wp_json_encode(array_values($hck_upload_config['allowed_extensions'])); ?>,
    realtimeEnabled: <?php echo (class_exists('HC_Realtime') && HC_Realtime::is_configured()) ? 'true' : 'false'; ?>
};
window.HCAgentPushGetActiveTicket = function(){ return window.hckData ? Number(window.hckData.ticketId) || 0 : 0; };
</script>
<?php if ($hck_page === 'admin-view' && class_exists('HC_Realtime') && HC_Realtime::is_configured()): ?>
<script src="https://cdn.ably.com/lib/ably.min-2.js"></script>
<script src="<?php echo esc_url(HC_ASSETS . 'js/hc-realtime-client.js?v=' . (defined('HC_PATH') && file_exists(HC_PATH . 'assets/js/hc-realtime-client.js') ? filemtime(HC_PATH . 'assets/js/hc-realtime-client.js') : HCK_VERSION)); ?>"></script>
<?php endif; ?>
<script src="<?php echo esc_url(HCK_ASSETS . 'admin/admin.js?v=' . $js_ver); ?>"></script>

<script>
(function() {
    var sidebar = document.getElementById('hckSidebar');
    var overlay = document.getElementById('hckSidebarOverlay');
    var toggle = document.getElementById('hckSidebarToggle');
    var closeButton = document.getElementById('hckSidebarClose');
    if (!sidebar) return;

    var mobile = window.matchMedia ? window.matchMedia('(max-width: 900px)') : { matches: window.innerWidth <= 900 };
    var previousBodyOverflow = null;

    function focusableItems() {
        return Array.prototype.slice.call(sidebar.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])'))
            .filter(function(item) { return !item.hidden && item.getAttribute('aria-hidden') !== 'true'; });
    }
    function applyState(open) {
        var isOpen = !!(open && mobile.matches);
        sidebar.classList.toggle('open', isOpen);
        if (overlay) {
            overlay.classList.toggle('active', isOpen);
            overlay.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        }
        sidebar.setAttribute('aria-hidden', mobile.matches && !isOpen ? 'true' : 'false');
        sidebar.inert = !!(mobile.matches && !isOpen);
        if (toggle) toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (isOpen) {
            if (previousBodyOverflow === null) previousBodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
        } else if (previousBodyOverflow !== null) {
            document.body.style.overflow = previousBodyOverflow;
            previousBodyOverflow = null;
        }
        return isOpen;
    }
    function openSidebar() {
        if (!applyState(true)) return;
        var first = closeButton || focusableItems()[0];
        if (first && typeof first.focus === 'function') first.focus();
    }
    function closeSidebar(restoreFocus) {
        var wasOpen = sidebar.classList.contains('open');
        applyState(false);
        if (restoreFocus && wasOpen && mobile.matches && toggle) toggle.focus();
    }
    function toggleSidebar() {
        if (sidebar.classList.contains('open')) closeSidebar(true);
        else openSidebar();
    }

    if (toggle) toggle.addEventListener('click', function(event) {
        event.preventDefault();
        event.stopPropagation();
        toggleSidebar();
    });
    if (closeButton) closeButton.addEventListener('click', function(event) {
        event.preventDefault();
        event.stopPropagation();
        closeSidebar(true);
    });
    if (overlay) overlay.addEventListener('click', function(event) {
        event.preventDefault();
        event.stopPropagation();
        closeSidebar(true);
    });
    document.addEventListener('keydown', function(event) {
        if (!sidebar.classList.contains('open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeSidebar(true);
            return;
        }
        if (event.key !== 'Tab') return;
        var items = focusableItems();
        if (!items.length) {
            event.preventDefault();
            if (toggle) toggle.focus();
            return;
        }
        var first = items[0], last = items[items.length - 1];
        if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
            event.preventDefault(); last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault(); first.focus();
        }
    });
    sidebar.querySelectorAll('a[href]').forEach(function(link) {
        link.addEventListener('click', function() {
            if (mobile.matches) closeSidebar(false);
        });
    });
    function handleBreakpointChange() {
        if (!mobile.matches) applyState(false);
        else {
            sidebar.setAttribute('aria-hidden', sidebar.classList.contains('open') ? 'false' : 'true');
            sidebar.inert = !sidebar.classList.contains('open');
        }
    }
    if (typeof mobile.addEventListener === 'function') mobile.addEventListener('change', handleBreakpointChange);
    else if (typeof mobile.addListener === 'function') mobile.addListener(handleBreakpointChange);
    applyState(false);
})();
</script>



<?php
// HCK uses a standalone HTML shell and does not call wp_footer().
// Explicitly load the shared Web Push enrollment client for HCK agents.
if ($is_agent_workspace && class_exists('HC_Web_Push')) {
    HC_Web_Push::print_client_bootstrap(false);
}
?>
</body>
</html>
