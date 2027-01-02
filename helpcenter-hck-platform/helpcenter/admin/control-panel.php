<?php
/**
 * Server-rendered Control Panel shell.
 *
 * Every workspace is a real route. Navigation uses ordinary links and GET
 * requests; write operations will use nonce-protected POST handlers.
 */
if (!defined('ABSPATH')) exit;

if (!is_user_logged_in()) {
    auth_redirect();
}

$cp_user = wp_get_current_user();
$cp_is_manager = in_array('hc_support_manager', (array) $cp_user->roles, true);
if (!current_user_can('manage_options') && !$cp_is_manager) {
    status_header(403);
    wp_die(
        '<h1>Control Panel access required</h1><p>Sign in with an administrator or authorised support manager account.</p>',
        'Control Panel access required',
        array('response' => 403)
    );
}

nocache_headers();

$cp_route = trim((string) get_query_var('hc_control_panel_route'), '/');
// Resolve the route from the canonical public path whenever this request is
// inside the Control Panel. This explicitly treats /control-panel/ as Overview
// even if an old rewrite rule or a cache leaves a stale custom query variable.
$cp_request_path = untrailingslashit((string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
$cp_base_path = untrailingslashit((string) wp_parse_url(home_url('/control-panel/'), PHP_URL_PATH));
if ($cp_base_path !== '' && $cp_request_path === $cp_base_path) {
    $cp_route = '';
} elseif ($cp_base_path !== '' && strpos($cp_request_path, $cp_base_path . '/') === 0) {
    $cp_route = trim(substr($cp_request_path, strlen($cp_base_path)), '/');
}
// Query-variable-only fallback for installations with a custom front controller.
if ($cp_route === '' && $cp_base_path === '' && !empty($_GET['hc_control_panel_route'])) {
    $cp_route = trim(sanitize_text_field(wp_unslash($_GET['hc_control_panel_route'])), '/');
}
$cp_segments = $cp_route === '' ? array() : array_values(array_filter(array_map('sanitize_title', explode('/', $cp_route))));
$cp_section = $cp_segments[0] ?? 'overview';
$cp_subsection = $cp_segments[1] ?? '';
$cp_agent_id = 0;
$cp_manager_id = 0;
$cp_agent_ticket_history = false;

$cp_url = static function ($path = '') {
    $path = trim((string) $path, '/');
    return home_url('/control-panel/' . ($path !== '' ? $path . '/' : ''));
};

$cp_sections = array(
    'overview' => array('label' => 'Overview', 'icon' => 'fa-chart-pie', 'description' => 'A live view of staff, teams and support operations.'),
    'create-account' => array('label' => 'Create Account', 'icon' => 'fa-user-plus', 'description' => 'Create a staff account and assign its manager.'),
    'agent-directory' => array('label' => 'Agent Directory', 'icon' => 'fa-users', 'description' => 'Find staff and manage individual operational settings.'),
    'teams-and-management' => array('label' => 'Teams & Management', 'icon' => 'fa-diagram-project', 'description' => 'Manage managers, teams, performance and team workload.'),
    'announcements' => array('label' => 'Announcements', 'icon' => 'fa-bullhorn', 'description' => 'Publish staff announcements and track who has read them.'),
    'bug-reports' => array('label' => 'Bug Reports', 'icon' => 'fa-bug', 'description' => 'Review, assign and resolve internal issue reports.'),
    'users-and-roles' => array('label' => 'Users & Roles', 'icon' => 'fa-user-shield', 'description' => 'Manage WordPress users and their staff roles.'),
    'settings' => array('label' => 'Control Panel Settings', 'icon' => 'fa-sliders', 'description' => 'Configure global assignment, team and staff behaviour.'),
);

$cp_team_views = array(
    'managers' => array('label' => 'Managers List', 'description' => 'Manager profiles, team membership and management controls.'),
    'performance' => array('label' => 'Team Performance', 'description' => 'Compare manager teams and product-specific performance.'),
    'workload' => array('label' => 'Team Workload', 'description' => 'Manage workload defaults for a team or an individual agent.'),
);
$cp_settings_views = array(
    'general' => array('label' => 'General', 'description' => 'Basic Control Panel behaviour and display preferences.'),
    'assignment' => array('label' => 'Ticket Assignment', 'description' => 'Global assignment defaults and capacity inheritance.'),
    'team' => array('label' => 'Team Settings', 'description' => 'Manager permissions and team-level controls.'),
    'availability' => array('label' => 'Availability', 'description' => 'Staff availability and queue participation defaults.'),
    'notifications' => array('label' => 'Notifications', 'description' => 'Staff alerts, sounds and email notification preferences.'),
    'security' => array('label' => 'Security & Access', 'description' => 'Session, access and audit settings.'),
    'advanced' => array('label' => 'Advanced', 'description' => 'Advanced platform controls and system diagnostics.'),
);

$cp_valid = isset($cp_sections[$cp_section]);
if ($cp_valid && $cp_section === 'teams-and-management') {
    if (count($cp_segments) === 1) {
        wp_safe_redirect($cp_url('teams-and-management/managers'), 301);
        exit;
    }
    if ($cp_subsection === 'managers' && count($cp_segments) === 3 && ctype_digit($cp_segments[2])) {
        $cp_manager_id = absint($cp_segments[2]);
        if (!$cp_manager_id) $cp_valid = false;
    } elseif (count($cp_segments) !== 2 || !isset($cp_team_views[$cp_subsection])) {
        $cp_valid = false;
    }
}
if ($cp_valid && $cp_section === 'settings') {
    if (count($cp_segments) === 1) {
        wp_safe_redirect($cp_url('settings/general'), 301);
        exit;
    }
    if (count($cp_segments) !== 2 || !isset($cp_settings_views[$cp_subsection])) {
        $cp_valid = false;
    }
}
if ($cp_valid && $cp_section === 'agent-directory') {
    if (count($cp_segments) === 3 && ctype_digit($cp_subsection) && $cp_segments[2] === 'tickets') {
        $cp_agent_id = absint($cp_subsection);
        $cp_agent_ticket_history = true;
        if (!$cp_agent_id) $cp_valid = false;
    } elseif (count($cp_segments) === 2 && ctype_digit($cp_subsection)) {
        $cp_agent_id = absint($cp_subsection);
        if (!$cp_agent_id) $cp_valid = false;
    } elseif (count($cp_segments) !== 1) {
        $cp_valid = false;
    }
}
if ($cp_valid && !in_array($cp_section, array('teams-and-management', 'settings', 'agent-directory'), true) && count($cp_segments) !== 1) {
    $cp_valid = false;
}

$cp_title = $cp_valid ? $cp_sections[$cp_section]['label'] : 'Page not found';
$cp_description = $cp_valid ? $cp_sections[$cp_section]['description'] : 'The requested Control Panel page does not exist.';
$cp_phase = 1;
$cp_context = 'CONTROL PANEL';
$cp_route_is_placeholder = true;

if ($cp_valid && $cp_section === 'teams-and-management') {
    $cp_title = $cp_manager_id ? 'Manager Profile' : $cp_team_views[$cp_subsection]['label'];
    $cp_description = $cp_manager_id
        ? 'Manager details, assigned agents, team workload and safe account controls.'
        : $cp_team_views[$cp_subsection]['description'];
    $cp_phase = 4;
    $cp_context = 'TEAMS & MANAGEMENT';
}
if ($cp_valid && $cp_section === 'settings') {
    $cp_title = $cp_settings_views[$cp_subsection]['label'];
    $cp_description = $cp_settings_views[$cp_subsection]['description'];
    $cp_phase = 5;
    $cp_context = 'CONTROL PANEL SETTINGS';
}
if ($cp_valid && $cp_section === 'create-account') $cp_phase = 6;
if ($cp_valid && $cp_section === 'agent-directory') {
    $cp_phase = 3;
    $cp_context = 'AGENT DIRECTORY';
    if ($cp_agent_ticket_history) {
        $cp_title = 'Agent Ticket History';
        $cp_description = 'Search and filter all retained HelpCenter and HCK tickets handled by this agent.';
    } elseif ($cp_agent_id) {
        $cp_title = 'Agent Profile';
        $cp_description = 'Operational profile, product workload, manager, availability and queue participation.';
    }
}
if ($cp_valid && $cp_section === 'announcements') $cp_phase = 7;
if ($cp_valid && $cp_section === 'bug-reports') $cp_phase = 8;
if ($cp_valid && $cp_section === 'users-and-roles') $cp_phase = 2;
if ($cp_valid && $cp_section === 'overview') $cp_phase = 9;

if ($cp_valid && in_array($cp_section, array('create-account', 'users-and-roles', 'settings'), true) && !current_user_can('manage_options')) {
    wp_die('<h1>Administrator access required</h1><p>This Control Panel page is available to site administrators only.</p>', 'Administrator access required', array('response' => 403));
}

if (!$cp_valid) status_header(404);

$cp_current_user_name = $cp_user->display_name ?: $cp_user->user_login;
$cp_current_role = current_user_can('manage_options') ? 'Administrator' : 'Support Manager';
$cp_initial = function_exists('mb_strtoupper') && function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($cp_current_user_name, 0, 1))
    : strtoupper(substr($cp_current_user_name, 0, 1));
$cp_search = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
$cp_primary_nav = current_user_can('manage_options')
    ? array('overview', 'create-account', 'agent-directory', 'teams-and-management', 'announcements', 'bug-reports')
    : array('overview', 'agent-directory', 'teams-and-management', 'announcements', 'bug-reports');
$cp_admin_nav = current_user_can('manage_options') ? array('users-and-roles', 'settings') : array();
$cp_render_nav = static function ($keys) use ($cp_sections, $cp_url, $cp_section) {
    foreach ($keys as $key) {
        if (!isset($cp_sections[$key])) continue;
        $item = $cp_sections[$key];
        $active = $cp_section === $key;
        $target_path = $key === 'teams-and-management'
            ? 'teams-and-management/managers'
            : ($key === 'settings' ? 'settings/general' : ($key === 'overview' ? '' : $key));
        echo '<a class="hcp-nav-link' . ($active ? ' is-active' : '') . '" href="' . esc_url($cp_url($target_path)) . '"' . ($active ? ' aria-current="page"' : '') . '>';
        echo '<i class="fa-solid ' . esc_attr($item['icon']) . '" aria-hidden="true"></i><span>' . esc_html($item['label']) . '</span>';
        if ($key === 'teams-and-management') echo '<i class="fa-solid fa-chevron-right hcp-nav-chevron" aria-hidden="true"></i>';
        echo '</a>';
    }
};

if (!$cp_valid) {
    $cp_title = 'Page not found';
    $cp_description = 'The requested Control Panel route is not available.';
}

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html($cp_title . ' · Control Panel · ' . get_bloginfo('name')); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<style>
:root{--hcp-ink:#1c2740;--hcp-muted:#748098;--hcp-line:#e7ebf2;--hcp-bg:#f4f6fa;--hcp-card:#fff;--hcp-primary:#6558d8;--hcp-primary-soft:#f0efff;--hcp-sidebar:#172238;--hcp-sidebar-muted:#aab5c8;--hcp-green:#18845b;--hcp-shadow:0 8px 28px rgba(28,39,64,.055)}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--hcp-ink);background:var(--hcp-bg)}
a{color:inherit;text-decoration:none}
button,input{font:inherit}
.hcp-app{min-height:100vh;display:grid;grid-template-columns:258px minmax(0,1fr)}
.hcp-sidebar{position:sticky;top:0;height:100vh;overflow:auto;background:var(--hcp-sidebar);color:#fff;padding:23px 16px 18px;display:flex;flex-direction:column}
.hcp-brand{display:flex;align-items:center;gap:11px;padding:2px 9px 26px;border-bottom:1px solid rgba(255,255,255,.1)}
.hcp-brand-mark{width:39px;height:39px;display:grid;place-items:center;border-radius:12px;background:linear-gradient(145deg,#887af4,#5548bd);font-size:17px;box-shadow:0 8px 22px rgba(92,78,204,.35)}
.hcp-brand strong{display:block;font-size:14px;letter-spacing:.01em}
.hcp-brand small{display:block;margin-top:4px;color:#aeb9cc;font-size:9px;font-weight:700;letter-spacing:.13em}
.hcp-nav-group{margin-top:23px}
.hcp-nav-label{padding:0 11px 9px;color:#8f9db5;font-size:9px;font-weight:800;letter-spacing:.14em;text-transform:uppercase}
.hcp-nav{display:grid;gap:4px}
.hcp-nav-link{min-height:42px;display:flex;align-items:center;gap:11px;padding:0 11px;border:1px solid transparent;border-radius:9px;color:#c5cedc;font-size:11px;font-weight:600;transition:background .15s,border-color .15s,color .15s}
.hcp-nav-link>i:first-child{width:17px;text-align:center;font-size:13px;color:#9caac1}
.hcp-nav-link:hover{background:rgba(255,255,255,.07);color:#fff}
.hcp-nav-link.is-active{background:rgba(126,111,244,.19);border-color:rgba(159,148,255,.19);color:#fff}
.hcp-nav-link.is-active>i:first-child{color:#b7adff}
.hcp-nav-chevron{margin-left:auto;font-size:9px;color:#8795ae}
.hcp-sidebar-bottom{margin-top:auto;padding-top:20px}
.hcp-sidebar-bottom a{display:flex;align-items:center;gap:10px;padding:11px;border-radius:8px;color:#aeb9cc;font-size:10px;font-weight:600}
.hcp-sidebar-bottom a:hover{background:rgba(255,255,255,.07);color:#fff}
.hcp-main{min-width:0;padding:0 34px 34px}
.hcp-topbar{min-height:77px;display:flex;align-items:center;justify-content:space-between;gap:18px;border-bottom:1px solid var(--hcp-line);margin-bottom:29px}
.hcp-topbar-left{display:flex;align-items:center;gap:15px;min-width:0}
.hcp-mobile-nav{display:none;position:relative}
.hcp-mobile-nav>summary{list-style:none;display:grid;place-items:center;width:39px;height:39px;border:1px solid var(--hcp-line);border-radius:10px;background:#fff;color:#47536b;cursor:pointer}
.hcp-mobile-nav>summary::-webkit-details-marker{display:none}
.hcp-mobile-nav[open] .hcp-mobile-menu{display:block}
.hcp-mobile-menu{display:none;position:absolute;top:47px;left:0;z-index:30;width:min(290px,calc(100vw - 30px));padding:12px;border:1px solid var(--hcp-line);border-radius:13px;background:#fff;box-shadow:0 15px 50px rgba(25,35,56,.18)}
.hcp-mobile-menu .hcp-nav-label{padding:10px 8px 7px;color:#909aae}
.hcp-mobile-menu .hcp-nav-link{color:#536078}
.hcp-mobile-menu .hcp-nav-link>i:first-child{color:#7f8aa0}
.hcp-mobile-menu .hcp-nav-link:hover,.hcp-mobile-menu .hcp-nav-link.is-active{background:var(--hcp-primary-soft);color:#5145bd}
.hcp-mobile-menu .hcp-nav-link.is-active>i:first-child{color:#5145bd}
.hcp-page-heading{min-width:0}
.hcp-page-heading small{display:block;margin-bottom:5px;color:var(--hcp-primary);font-size:9px;font-weight:800;letter-spacing:.13em}
.hcp-page-heading h1{margin:0;color:var(--hcp-ink);font-size:20px;line-height:1.25;font-weight:800;letter-spacing:-.035em}
.hcp-page-heading p{margin:5px 0 0;color:var(--hcp-muted);font-size:10px;line-height:1.5}
.hcp-topbar-actions{display:flex;align-items:center;gap:13px}
.hcp-search{position:relative;width:min(310px,28vw)}
.hcp-search i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#9aa4b6;font-size:12px}
.hcp-search input{width:100%;height:39px;padding:0 12px 0 34px;border:1px solid var(--hcp-line);border-radius:10px;background:#fff;color:var(--hcp-ink);font-size:10px;outline:none}
.hcp-search input:focus{border-color:#a9a1f2;box-shadow:0 0 0 3px rgba(101,88,216,.1)}
.hcp-user-menu{display:flex;align-items:center;gap:9px;padding-left:14px;border-left:1px solid var(--hcp-line)}
.hcp-user-avatar{width:35px;height:35px;display:grid;place-items:center;border-radius:50%;background:#eceafe;color:#5549bd;font-size:11px;font-weight:800}
.hcp-user-meta strong{display:block;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:10px}
.hcp-user-meta small{display:block;margin-top:3px;color:var(--hcp-muted);font-size:9px}
.hcp-logout{width:34px;height:34px;display:grid;place-items:center;border:1px solid var(--hcp-line);border-radius:9px;background:#fff;color:#718099;font-size:11px}
.hcp-content{max-width:1500px;margin:0 auto}
.hcp-content-intro{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;margin:0 0 20px}
.hcp-content-intro h2{margin:0;font-size:17px;letter-spacing:-.025em}
.hcp-content-intro p{margin:6px 0 0;color:var(--hcp-muted);font-size:10px;line-height:1.6}
.hcp-kicker{display:block;margin-bottom:7px;color:#8893a8;font-size:9px;font-weight:800;letter-spacing:.13em}
.hcp-status-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 9px;border:1px solid #dbeee5;border-radius:99px;background:#f0faf5;color:var(--hcp-green);font-size:9px;font-weight:750;white-space:nowrap}
.hcp-status-pill i{width:6px;height:6px;border-radius:50%;background:#24a574}
.hcp-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:20px}
.hcp-stat-card{padding:17px;border:1px solid var(--hcp-line);border-radius:13px;background:var(--hcp-card);box-shadow:var(--hcp-shadow)}
.hcp-stat-top{display:flex;align-items:center;justify-content:space-between;gap:8px;color:var(--hcp-muted);font-size:10px;font-weight:650}
.hcp-stat-icon{width:32px;height:32px;display:grid;place-items:center;border-radius:9px;background:var(--hcp-primary-soft);color:var(--hcp-primary);font-size:13px}
.hcp-stat-value{margin-top:13px;font-size:25px;font-weight:800;letter-spacing:-.04em}
.hcp-stat-note{margin-top:4px;color:#929caf;font-size:9px}
.hcp-surface{padding:19px;border:1px solid var(--hcp-line);border-radius:13px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-surface h3{margin:0 0 6px;font-size:12px}
.hcp-surface p{margin:0;color:var(--hcp-muted);font-size:10px;line-height:1.7}
.hcp-surface-grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(280px,.9fr);gap:14px}
.hcp-placeholder{display:flex;align-items:flex-start;gap:14px;max-width:850px;padding:22px;border:1px dashed #cbd3e1;border-radius:13px;background:rgba(255,255,255,.72)}
.hcp-placeholder-icon{flex:0 0 auto;width:42px;height:42px;display:grid;place-items:center;border-radius:12px;background:var(--hcp-primary-soft);color:var(--hcp-primary);font-size:16px}
.hcp-placeholder h3{margin:1px 0 6px;font-size:13px}
.hcp-placeholder p{margin:0;color:var(--hcp-muted);font-size:10px;line-height:1.7}
.hcp-phase-note{display:inline-flex;margin-top:12px;padding:6px 9px;border:1px solid var(--hcp-line);border-radius:7px;background:#fff;color:#6f7c92;font-size:9px;font-weight:750}
.hcp-subnav{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 18px;padding:5px;border:1px solid var(--hcp-line);border-radius:11px;background:#fff;width:max-content;max-width:100%}
.hcp-subnav a{display:inline-flex;align-items:center;min-height:32px;padding:0 12px;border-radius:7px;color:#6e7a91;font-size:9px;font-weight:750}
.hcp-subnav a:hover{background:#f6f5ff;color:#584bc3}
.hcp-subnav a.is-active{background:var(--hcp-primary-soft);color:#5549bd}
.hcp-home-link{display:inline-flex;align-items:center;gap:8px;margin-top:15px;color:var(--hcp-primary);font-size:10px;font-weight:750}
.hcp-footer{display:flex;justify-content:space-between;gap:12px;margin-top:26px;padding-top:15px;border-top:1px solid var(--hcp-line);color:#98a2b3;font-size:9px}
.hcp-agent-performance-card{max-width:1250px;margin:0 0 16px}
.hcp-agent-performance-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:14px}
.hcp-agent-performance-heading h3{margin:0 0 5px;font-size:13px}
.hcp-agent-performance-heading p{margin:0;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-profile-metric-state{flex:0 0 auto;padding:5px 8px;border:1px solid #e0e6ee;border-radius:99px;background:#f8fafc;color:#64728a;font-size:8px;font-weight:800}
.hcp-agent-performance-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.hcp-agent-performance-grid>article{display:grid;gap:5px;min-width:0;padding:12px;border:1px solid #edf0f5;border-radius:10px;background:#fafbfe}
.hcp-agent-performance-grid span{color:var(--hcp-muted);font-size:8px;font-weight:750}
.hcp-agent-performance-grid strong{overflow-wrap:anywhere;color:var(--hcp-ink);font-size:19px;font-weight:850;letter-spacing:-.035em}
.hcp-agent-performance-grid small{color:#929caf;font-size:8px;line-height:1.45}
.hcp-agent-performance-detail-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:12px}
.hcp-agent-performance-detail-grid>section{min-width:0;padding:12px;border:1px solid #edf0f5;border-radius:10px}
.hcp-agent-performance-detail-grid h4{margin:0 0 7px;color:#44516a;font-size:9px;font-weight:850}
.hcp-agent-performance-detail-grid dl{display:grid;gap:0;margin:0}
.hcp-agent-performance-detail-grid dl>div{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-top:1px solid #f0f2f6}
.hcp-agent-performance-detail-grid dt{color:#8390a4;font-size:8px}
.hcp-agent-performance-detail-grid dd{margin:0;color:#3d4a61;font-size:8px;font-weight:800;text-align:right;overflow-wrap:anywhere}
.hcp-agent-performance-detail-grid p{margin:8px 0 0;color:#8994a6;font-size:8px;line-height:1.5}
.hcp-agent-performance-footnote{margin:11px 0 0;color:#8994a6;font-size:8px;line-height:1.55}
.hcp-previous-account-history{max-width:100%;margin:18px 0 0}
.hcp-previous-account-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:12px}
.hcp-previous-account-heading h3{margin:3px 0 5px;font-size:13px}
.hcp-previous-account-heading p{max-width:760px;margin:0;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-previous-account-count{flex:0 0 auto;padding:5px 8px;border:1px solid var(--hcp-line);border-radius:99px;background:#f8f9fc;color:#64728a;font-size:9px;font-weight:800}
.hcp-previous-account-table-wrap{max-width:100%;overflow-x:auto;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch}
.hcp-previous-account-table{width:100%;min-width:980px;border-collapse:separate;border-spacing:0;font-size:9px}
.hcp-previous-account-table th{padding:10px 11px;background:#f7f8fc;color:#8792a5;text-align:left;font-size:8px;font-weight:850;white-space:nowrap}
.hcp-previous-account-table td{padding:10px 11px;border-bottom:1px solid #edf0f5;color:#536077;vertical-align:top;white-space:normal}
.hcp-previous-account-table td strong,.hcp-previous-account-table td small{display:block;overflow-wrap:anywhere}
.hcp-previous-deleted-status{display:inline-flex;padding:4px 7px;border:1px solid #f1d0c8;border-radius:99px;background:#fff2ef;color:#a34436;font-size:8px;font-weight:850;letter-spacing:.04em}
.hcp-previous-account-table td strong{color:#344158;font-size:9px}
.hcp-previous-account-table td small{margin-top:3px;color:#929caf;font-size:8px}
.hcp-previous-account-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:12px;color:#8792a5;font-size:9px}
.hcp-previous-account-pagination>div{display:flex;gap:7px}
.hcp-previous-account-pagination a{display:inline-flex;align-items:center;min-height:30px;padding:0 10px;border:1px solid var(--hcp-line);border-radius:8px;color:#5d6780;text-decoration:none;font-weight:700}
.hcp-previous-account-table-wrap[hidden],[data-hcp-previous-empty][hidden]{display:none!important}
.hcp-profile-assigned-work{margin-top:14px;padding-top:13px;border-top:1px solid #edf0f5}
.hcp-profile-assigned-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:10px}
.hcp-profile-assigned-heading h4{margin:0 0 4px;color:#44516a;font-size:10px;font-weight:850}
.hcp-profile-assigned-heading p{margin:0;color:#8994a6;font-size:8px;line-height:1.5}
.hcp-profile-assigned-heading>span{flex:0 0 auto;padding:5px 7px;border:1px solid #e7ebf2;border-radius:99px;background:#f8f9fc;color:#65728a;font-size:8px;font-weight:800}
.hcp-profile-assigned-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.hcp-profile-assigned-ticket{display:grid;gap:5px;min-width:0;padding:11px;border:1px solid #e7ebf2;border-radius:9px;background:#fcfdff;color:inherit;text-decoration:none}
.hcp-profile-assigned-ticket:hover{border-color:#c9c3f5;background:#faf9ff}
.hcp-profile-ticket-kind{color:#6558d8;font-size:7px;font-weight:850;letter-spacing:.1em}
.hcp-profile-assigned-ticket strong{color:#344158;font-size:9px;line-height:1.5;overflow-wrap:anywhere}
.hcp-profile-assigned-ticket small,.hcp-profile-assigned-ticket em{color:#8792a5;font-size:8px;font-style:normal;line-height:1.45;overflow-wrap:anywhere}

.hcp-team-summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 16px}
.hcp-team-summary-grid>article{display:grid;gap:6px;min-width:0;padding:15px;border:1px solid var(--hcp-line);border-radius:12px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-team-summary-grid span{color:var(--hcp-muted);font-size:9px;font-weight:700}
.hcp-team-summary-grid strong{font-size:23px;font-weight:800;letter-spacing:-.04em}
.hcp-team-summary-grid small{color:#929caf;font-size:9px;line-height:1.5}
.hcp-manager-card-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.hcp-manager-card{min-width:0;padding:17px;border:1px solid var(--hcp-line);border-radius:13px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-manager-card>header{display:flex;align-items:center;gap:10px;min-width:0}
.hcp-manager-avatar{flex:0 0 auto;width:39px;height:39px;display:grid;place-items:center;border-radius:11px;background:var(--hcp-primary-soft);color:var(--hcp-primary);font-size:15px}
.hcp-manager-identity{display:grid;gap:3px;min-width:0;flex:1}
.hcp-manager-identity strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px}
.hcp-manager-identity small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--hcp-muted);font-size:9px}
.hcp-manager-identity .hcp-role-badge{width:max-content}
.hcp-manager-agent-count{white-space:nowrap;color:#58647b;font-size:10px}
.hcp-manager-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:16px 0;padding:11px 0;border-top:1px solid var(--hcp-line);border-bottom:1px solid var(--hcp-line)}
.hcp-manager-metrics>div{display:grid;gap:5px;min-width:0}
.hcp-manager-metrics span{color:var(--hcp-muted);font-size:8px;line-height:1.4}
.hcp-manager-metrics strong{overflow-wrap:anywhere;font-size:12px}
.hcp-manager-agent-list{display:flex;flex-wrap:wrap;gap:6px;min-height:26px}
.hcp-manager-agent-list>a,.hcp-manager-agent-list>span{display:inline-flex;align-items:center;max-width:100%;padding:6px 8px;border:1px solid #edf0f5;border-radius:7px;background:#fafbfe;color:#57647b;font-size:9px}
.hcp-manager-agent-list>a:hover{border-color:#d5d0fb;background:var(--hcp-primary-soft);color:#5145bd}
.hcp-manager-card>footer{display:flex;align-items:center;flex-wrap:wrap;gap:12px;margin-top:15px;padding-top:12px;border-top:1px solid var(--hcp-line)}
.hcp-team-filter{display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px;margin:0 0 14px;padding:13px;border:1px solid var(--hcp-line);border-radius:11px;background:#fff}
.hcp-team-filter label{display:grid;gap:5px;min-width:165px;color:#59667c;font-size:9px;font-weight:700}
.hcp-team-filter input,.hcp-team-filter select{min-height:35px;padding:0 10px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font-size:10px}
.hcp-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin:0 0 14px}
.hcp-section-heading h3{margin:0 0 5px;font-size:12px}
.hcp-section-heading p{margin:0;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-table-wrap{width:100%;overflow:auto}
.hcp-team-table{width:100%;min-width:760px;border-collapse:separate;border-spacing:0;font-size:10px}
.hcp-team-table th{padding:10px 9px;border-bottom:1px solid var(--hcp-line);background:#fafbfe;color:#8590a4;text-align:left;font-size:8px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap}
.hcp-team-table td{padding:11px 9px;border-bottom:1px solid #f0f2f6;color:#4d5a72;vertical-align:middle}
.hcp-team-table tr:last-child td{border-bottom:0}
.hcp-team-table td small{display:block;margin-top:4px;color:#8b95a5;font-size:8px;line-height:1.45}
.hcp-team-table td>a strong{color:var(--hcp-ink)}
.hcp-team-table td>a:hover strong{color:var(--hcp-primary)}
.hcp-inline-capacity-form{display:flex;align-items:center;gap:5px;min-width:130px}
.hcp-inline-capacity-form input{width:68px;min-height:32px;padding:0 7px;border:1px solid var(--hcp-line);border-radius:7px;font-size:10px}
.hcp-inline-capacity-form .hcp-small-button{min-height:31px;padding:0 8px}
.hcp-small-button{display:inline-flex;align-items:center;justify-content:center;min-height:32px;padding:0 11px;border:1px solid #dcd8fb;border-radius:8px;background:#f5f4ff;color:#5549bd;font-size:9px;font-weight:750;white-space:nowrap;cursor:pointer}
.hcp-small-button:hover{border-color:#bdb5f5;background:#eeecff}
.hcp-text-link{color:var(--hcp-primary);font-size:9px;font-weight:750}
.hcp-workload-excluded{color:#ad5a38!important}
.hcp-capacity-unavailable{display:inline-block;color:#8b95a5;font-size:9px;font-weight:650;white-space:nowrap}
.hcp-presence-pill{display:inline-flex;padding:5px 7px;border-radius:20px;font-size:8px;font-weight:750}
.hcp-presence-pill.is-online{background:#edf9f3;color:#13845a}
.hcp-presence-pill.is-offline{background:#f2f4f7;color:#78849a}
.hcp-settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;align-items:start}
.hcp-settings-card{min-width:0;padding:18px;border:1px solid var(--hcp-line);border-radius:13px;background:#fff;box-shadow:var(--hcp-shadow);margin:0 0 14px}
.hcp-settings-grid>.hcp-settings-card{margin:0}
.hcp-settings-card-head{display:flex;align-items:flex-start;gap:11px;margin-bottom:15px}
.hcp-settings-icon{flex:0 0 auto;width:37px;height:37px;display:grid;place-items:center;border-radius:10px;background:var(--hcp-primary-soft);color:var(--hcp-primary);font-size:14px}
.hcp-settings-card-head h3{margin:1px 0 5px;font-size:12px;font-weight:800}
.hcp-settings-card-head p{margin:0;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-settings-form{display:grid;gap:13px}
.hcp-settings-card form{display:grid;gap:11px}
.hcp-settings-card label{display:grid;gap:6px;color:#59667c;font-size:9px;font-weight:750;min-width:0}
.hcp-settings-card label>span{display:block}
.hcp-settings-card input:not([type="checkbox"]):not([type="range"]):not([type="color"]),.hcp-settings-card select{width:100%;min-width:0;min-height:37px;padding:0 10px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font-size:10px}
.hcp-settings-card input[type="color"]{width:52px;height:37px;padding:3px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff}
.hcp-settings-card input[type="range"]{width:100%;accent-color:var(--hcp-primary)}
.hcp-settings-card label small{color:#8a95a8;font-size:8px;font-weight:500;line-height:1.5}
.hcp-settings-switch{display:flex!important;align-items:flex-start;gap:9px;padding:11px;border:1px solid #edf0f5;border-radius:9px;background:#fafbfe}
.hcp-settings-switch>input[type="checkbox"]{flex:0 0 auto;width:15px;height:15px;min-height:0;margin:1px 0 0;accent-color:var(--hcp-primary)}
.hcp-settings-switch>span{display:grid;gap:4px}
.hcp-settings-switch strong{font-size:9px;color:#45536c}
.hcp-settings-switch small{color:#8a95a8;font-size:8px;font-weight:500;line-height:1.5}
.hcp-settings-two-col{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}
.hcp-settings-card-foot,.hcp-settings-save-row{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding-top:12px;border-top:1px solid var(--hcp-line)}
.hcp-settings-card-foot>span,.hcp-settings-save-row>span{color:#8994a7;font-size:8px;line-height:1.5}
.hcp-settings-card-foot a{white-space:nowrap}
.hcp-settings-save-row{margin:0 0 12px;padding:13px 15px;border:1px solid var(--hcp-line);border-radius:11px;background:#fff}
.hcp-settings-stat-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:4px 0 13px}
.hcp-settings-stat-row>div{display:grid;gap:4px;padding:12px;border:1px solid #edf0f5;border-radius:9px;background:#fafbfe}
.hcp-settings-stat-row strong{font-size:21px;font-weight:800;letter-spacing:-.03em}
.hcp-settings-stat-row span{color:var(--hcp-muted);font-size:8px}
.hcp-settings-note{margin:0 0 13px!important;color:#748098!important;font-size:9px!important;line-height:1.7!important}
.hcp-settings-card .hcp-text-link{display:inline-flex;align-items:center;min-height:32px}
.hcp-settings-card .hcp-small-button{min-height:32px}
.hcp-settings-form .hcp-settings-card{margin-bottom:0}
.hcp-settings-grid .hcp-settings-card{height:100%}
.hcp-settings-card input:focus,.hcp-settings-card select:focus{outline:none;border-color:#aaa2f1;box-shadow:0 0 0 3px rgba(101,88,216,.1)}


@media(max-width:1160px){.hcp-main{padding-right:23px;padding-left:23px}.hcp-search{width:230px}.hcp-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:900px){.hcp-settings-grid{grid-template-columns:1fr}.hcp-team-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hcp-manager-card-grid{grid-template-columns:1fr}.hcp-app{grid-template-columns:1fr}.hcp-sidebar{display:none}.hcp-mobile-nav{display:block}.hcp-main{padding:0 18px 24px}.hcp-topbar{min-height:70px;margin-bottom:22px}.hcp-search{width:min(260px,35vw)}}
@media(max-width:620px){.hcp-settings-two-col{grid-template-columns:1fr}.hcp-settings-card{padding:14px}.hcp-settings-stat-row{gap:6px}.hcp-settings-stat-row>div{padding:9px}.hcp-settings-stat-row strong{font-size:18px}.hcp-team-summary-grid{gap:8px}.hcp-team-summary-grid>article{padding:12px}.hcp-team-summary-grid strong{font-size:20px}.hcp-manager-card{padding:13px}.hcp-manager-metrics{grid-template-columns:1fr;gap:9px}.hcp-manager-metrics>div{grid-template-columns:1fr auto;align-items:center}.hcp-section-heading{flex-direction:column}.hcp-team-filter{align-items:stretch}.hcp-team-filter label{min-width:0;width:100%}.hcp-main{padding-right:13px;padding-left:13px}.hcp-topbar{align-items:flex-start;padding:14px 0;gap:10px}.hcp-topbar-left{align-items:flex-start}.hcp-page-heading h1{font-size:17px}.hcp-page-heading p{max-width:235px}.hcp-topbar-actions{flex-wrap:wrap;justify-content:flex-end;gap:8px}.hcp-search{order:3;width:100%;max-width:none}.hcp-user-menu{padding-left:8px}.hcp-user-meta{display:none}.hcp-stat-grid{gap:8px}.hcp-stat-card{padding:13px}.hcp-stat-value{font-size:21px}.hcp-surface-grid{grid-template-columns:1fr}.hcp-content-intro{align-items:flex-start;flex-direction:column}.hcp-subnav{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.hcp-subnav a{justify-content:center}.hcp-footer{flex-direction:column}}
</style>
<style id="hcp-control-panel-staff-styles">
.hcp-notice{margin:0 0 16px;padding:12px 14px;border:1px solid var(--hcp-line);border-radius:10px;background:#fff;color:#43516a;font-size:11px;line-height:1.6}
.hcp-notice-success{border-color:#cfe9dc;background:#f3fbf7;color:#176a4b}
.hcp-notice-error{border-color:#f1d4d6;background:#fff7f7;color:#9a3840}
.hcp-form-card{padding:20px;border:1px solid var(--hcp-line);border-radius:14px;background:#fff;box-shadow:var(--hcp-shadow);max-width:1000px}
.hcp-form-heading{display:flex;align-items:center;gap:13px;margin-bottom:18px}
.hcp-form-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:11px;background:var(--hcp-primary-soft);color:var(--hcp-primary);font-size:15px}
.hcp-form-heading h3{margin:0;font-size:13px}
.hcp-form-heading p{margin:5px 0 0;color:var(--hcp-muted);font-size:10px;line-height:1.6}
.hcp-standard-form{display:grid;gap:16px}
.hcp-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}
.hcp-form-grid label{display:grid;gap:7px;min-width:0;color:#536078;font-size:10px;font-weight:700}
.hcp-form-grid label>span{display:flex;align-items:baseline;gap:6px}
.hcp-form-grid label small{color:#8a95a8;font-size:9px;font-weight:500}
.hcp-form-grid input,.hcp-form-grid select,.hcp-form-grid textarea,.hcp-role-table select{width:100%;min-height:39px;padding:8px 10px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:10px}
.hcp-form-grid input:focus,.hcp-form-grid select:focus,.hcp-form-grid textarea:focus,.hcp-role-table select:focus{outline:0;border-color:#aaa2ef;box-shadow:0 0 0 3px rgba(101,88,216,.1)}
.hcp-form-wide{grid-column:1/-1}
.hcp-form-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding-top:13px;border-top:1px solid var(--hcp-line)}
.hcp-form-foot>span{display:flex;align-items:center;gap:7px;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-form-foot>span i{color:var(--hcp-green)}
.hcp-primary-button,.hcp-small-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:36px;padding:8px 12px;border:1px solid var(--hcp-primary);border-radius:8px;background:var(--hcp-primary);color:#fff;font-size:10px;font-weight:750;cursor:pointer}
.hcp-primary-button:hover,.hcp-small-button:hover{background:#5145c6;color:#fff}
.hcp-form-note{margin:12px 0 0;color:#8590a3;font-size:9px;line-height:1.6}
.hcp-role-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:0 0 16px;max-width:1200px}
.hcp-role-summary article{padding:15px;border:1px solid var(--hcp-line);border-radius:12px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-role-summary span{display:block;color:var(--hcp-muted);font-size:9px;font-weight:700}
.hcp-role-summary strong{display:block;margin:9px 0 4px;font-size:24px;letter-spacing:-.04em}
.hcp-role-summary small{color:#929caf;font-size:9px;line-height:1.5}
.hcp-manager-create-card{margin-bottom:16px}
.hcp-role-directory{max-width:1200px;margin-bottom:16px}
.hcp-role-directory-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px}
.hcp-role-directory-head h3{margin:0;font-size:13px}
.hcp-role-directory-head p{margin:5px 0 0;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-role-table-wrap{overflow-x:auto;border:1px solid var(--hcp-line);border-radius:10px}
.hcp-role-table{width:100%;min-width:750px;border-collapse:collapse}
.hcp-role-table th{padding:10px;text-align:left;background:#f8f9fc;color:#78849a;font-size:8px;letter-spacing:.08em;text-transform:uppercase}
.hcp-role-table td{padding:11px 10px;border-top:1px solid #edf0f5;color:#48556b;font-size:10px;vertical-align:middle}
.hcp-role-table td strong{display:block;font-size:10px}
.hcp-role-table td small{display:block;margin-top:4px;color:#8c97a9;font-size:8px;overflow-wrap:anywhere}
.hcp-role-badge{display:inline-flex;padding:5px 8px;border:1px solid #dfe4ed;border-radius:99px;background:#f8f9fb;color:#66748a;font-size:8px;font-weight:800;white-space:nowrap}
.hcp-role-badge.is-manager{border-color:#dbd6fa;background:#f4f2ff;color:#584cb9}
.hcp-role-badge.is-agent{border-color:#d4e9df;background:#f3fbf6;color:#247452}
.hcp-role-action-form{display:flex;align-items:center;gap:7px;min-width:0}
.hcp-role-action-form select{min-width:150px;max-width:220px}
.hcp-small-button{min-height:31px;padding:6px 9px;font-size:8px;white-space:nowrap}
.hcp-role-explainer-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;max-width:1200px}
.hcp-role-explainer-grid .hcp-surface{padding:15px}
.hcp-role-explainer-grid h3{margin:0 0 7px;font-size:11px}
.hcp-role-explainer-grid p{font-size:9px}
.hcp-empty-state{padding:18px;border:1px dashed #d7deea;border-radius:10px;color:var(--hcp-muted);font-size:10px}
@media(max-width:900px){.hcp-role-explainer-grid{grid-template-columns:1fr 1fr}}
@media(max-width:620px){.hcp-form-grid{grid-template-columns:1fr}.hcp-form-wide{grid-column:auto}.hcp-role-summary{grid-template-columns:1fr}.hcp-role-explainer-grid{grid-template-columns:1fr}.hcp-form-foot{align-items:stretch;flex-direction:column}.hcp-form-foot .hcp-primary-button{width:100%}.hcp-role-directory-head{align-items:flex-start;flex-direction:column}}
.hcp-directory-toolbar{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;margin:0 0 16px}
.hcp-directory-toolbar h2{margin:0;font-size:18px;letter-spacing:-.03em}
.hcp-directory-toolbar p{margin:6px 0 0;color:var(--hcp-muted);font-size:10px;line-height:1.6}
.hcp-live-update-status{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 14px;color:var(--hcp-muted);font-size:9px;font-weight:650}
.hcp-live-update-dot{width:7px;height:7px;flex:0 0 7px;border-radius:50%;background:#d29a39;box-shadow:0 0 0 3px rgba(210,154,57,.12)}
.hcp-live-update-status.is-connected .hcp-live-update-dot{background:#20a36b;box-shadow:0 0 0 3px rgba(32,163,107,.12)}
.hcp-live-update-status.is-reconnecting .hcp-live-update-dot{background:#d29a39}
.hcp-live-update-status [data-hcp-live-updated]{margin-left:auto;color:#98a2b3;font-weight:500;font-variant-numeric:tabular-nums}
@media(max-width:600px){.hcp-live-update-status [data-hcp-live-updated]{margin-left:0;width:100%}}
.hcp-directory-filters{display:grid;grid-template-columns:minmax(180px,1.5fr) repeat(3,minmax(125px,1fr)) minmax(125px,1fr) auto auto;align-items:end;gap:9px;margin:0 0 17px;padding:13px;border:1px solid var(--hcp-line);border-radius:12px;background:#fff}
.hcp-directory-filters label{display:grid;gap:5px;color:#68758b;font-size:9px;font-weight:750}
.hcp-directory-filters input,.hcp-directory-filters select{width:100%;min-height:35px;padding:7px 8px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:9px}
.hcp-clear-filters{padding:8px;color:#7c879b;font-size:9px;font-weight:700}
.hcp-agent-card-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}
.hcp-agent-card{min-width:0;padding:15px;border:1px solid var(--hcp-line);border-radius:13px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-agent-card-head{display:flex;align-items:center;gap:9px;min-width:0}
.hcp-agent-avatar{flex:0 0 auto;width:35px;height:35px;display:grid;place-items:center;border-radius:50%;background:#eceafe;color:#5549bd;font-size:12px;font-weight:850}
.hcp-agent-card-head>div{min-width:0;flex:1}
.hcp-agent-card-head strong{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px}
.hcp-agent-card-head small{display:block;margin-top:3px;overflow-wrap:anywhere;color:#8b96a8;font-size:8px}
.hcp-presence-pill{flex:0 0 auto;display:inline-flex;align-items:center;gap:5px;padding:5px 7px;border:1px solid var(--hcp-line);border-radius:99px;color:#7c879b;font-size:8px;font-weight:800}
.hcp-presence-pill:before{content:"";width:6px;height:6px;border-radius:50%;background:#9ca3af}
.hcp-presence-pill.is-online{border-color:#d3eadf;background:#f3fbf6;color:#20724e}
.hcp-presence-pill.is-online:before{background:#20a36b}
.hcp-presence-pill.is-offline{background:#f8f9fb}
.hcp-agent-meta{display:flex;justify-content:space-between;gap:8px;margin-top:13px;padding:9px 0;border-top:1px solid #f0f2f6;border-bottom:1px solid #f0f2f6}
.hcp-agent-meta span,.hcp-product-load-grid span{color:#8792a5;font-size:8px;font-weight:750}
.hcp-agent-meta strong{font-size:9px;text-align:right}
.hcp-product-load-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:11px}
.hcp-product-load-grid>div{min-width:0;padding:9px;border:1px solid #edf0f5;border-radius:9px;background:#fafbfe}
.hcp-product-load-grid span{display:block}
.hcp-product-load-grid strong{display:block;margin-top:5px;font-size:12px;letter-spacing:-.02em}
.hcp-product-load-grid small{display:block;margin-top:3px;color:#96a0b1;font-size:8px}
.hcp-agent-queue-state{display:flex;flex-wrap:wrap;gap:6px;margin-top:11px}
.hcp-agent-queue-state span{padding:5px 7px;border:1px solid #dcece3;border-radius:6px;background:#f5fbf7;color:#267452;font-size:8px;font-weight:750}
.hcp-agent-queue-state span.is-excluded{border-color:#f0dddd;background:#fff7f7;color:#a44747}
.hcp-agent-card footer{margin-top:8px;padding-top:5px}
.hcp-agent-card footer .hcp-home-link{margin-top:4px;font-size:9px}
.hcp-agent-manage-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px;max-width:1250px}
.hcp-agent-manage-grid>.hcp-form-card{min-width:0}
.hcp-agent-manage-grid>.hcp-form-card h3{margin:0 0 7px;font-size:12px}
.hcp-agent-manage-grid>.hcp-form-card>p{margin:0 0 12px;color:var(--hcp-muted);font-size:9px;line-height:1.6}
.hcp-agent-manage-grid .hcp-form-foot{margin-top:10px;align-items:center}
.hcp-agent-post-form{display:inline-flex;align-items:center;gap:7px}
.hcp-small-button.is-danger{border-color:#c75c63;background:#fff;color:#a33d47}
.hcp-small-button.is-danger:hover{background:#fff4f4;color:#8e2f39}
.hcp-inline-field{display:grid;gap:5px;max-width:420px;color:#68758b;font-size:9px;font-weight:750}
.hcp-inline-field select{min-height:36px;padding:7px 9px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;font:inherit}
.hcp-current-manager{margin:8px 0 0;padding:9px;border:1px solid var(--hcp-line);border-radius:8px;background:#fafbfe;color:#47546b;font-size:10px;font-weight:700}
.hcp-capacity-form{grid-template-columns:minmax(0,1fr) auto;align-items:end;margin-top:10px}
.hcp-capacity-form label{display:grid;gap:6px;color:#68758b;font-size:9px;font-weight:750}
.hcp-capacity-form input{width:100%;min-height:37px;padding:7px 9px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;font:inherit;font-size:10px}
.hcp-capacity-form small,.hcp-queue-editor small{display:block;color:#8c97a9;font-size:8px;font-weight:500;line-height:1.5}
.hcp-queue-editor{padding:12px 0;border-top:1px solid #edf0f5}
.hcp-queue-editor-head{display:flex;align-items:center;justify-content:space-between;gap:9px;flex-wrap:wrap}
.hcp-queue-editor-head>div{min-width:0}
.hcp-queue-mode{display:inline-flex;align-items:center;flex:0 0 auto;padding:5px 8px;border-radius:99px;font-size:8px;font-weight:850;letter-spacing:.07em}
.hcp-queue-mode.is-readonly{border:1px solid #f0dfc7;background:#fff7eb;color:#98601d}
.hcp-queue-mode.is-included{border:1px solid #d7ecdf;background:#f2fbf5;color:#26734f}
.hcp-queue-workload{margin:9px 0 10px;padding:9px 10px;border:1px solid #edf0f5;border-radius:8px;background:#f8f9fc;color:#66728a;font-size:9px;line-height:1.55}
.hcp-queue-workload.has-open-work{border-color:#f0dfc7;background:#fff8ef;color:#93601f}
.hcp-queue-workload.is-unknown{border-color:#f0d8d8;background:#fff6f6;color:#a44444}
.hcp-queue-workload.is-clear{border-color:#d8ecdf;background:#f4fbf6;color:#28714f}
.hcp-queue-editor form button:disabled,.hcp-queue-editor select option:disabled{opacity:.55}
.hcp-queue-editor>div>strong{font-size:10px}
.hcp-queue-editor>div>small{margin-top:3px}
.hcp-queue-editor form{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:9px}
.hcp-queue-editor form label{display:grid;gap:5px;color:#68758b;font-size:8px;font-weight:750}
.hcp-queue-editor form label:last-of-type{grid-column:1/-1}
.hcp-queue-editor input,.hcp-queue-editor select,.hcp-queue-editor textarea{width:100%;min-height:34px;padding:6px 8px;border:1px solid var(--hcp-line);border-radius:7px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:9px}
.hcp-queue-editor textarea{min-height:76px;resize:vertical;line-height:1.5}
.hcp-queue-editor form label:has(textarea){grid-column:1/-1}
.hcp-queue-editor form button{justify-self:start}
.hcp-queue-editor form button:disabled{cursor:not-allowed;filter:saturate(.4);opacity:.6}
.hcp-agent-history-table-wrap{max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
.hcp-agent-history-table{width:100%;min-width:760px;border-collapse:collapse;font-size:11px}
.hcp-agent-history-table th,.hcp-agent-history-table td{padding:10px 9px;border-bottom:1px solid var(--hcp-line);text-align:left;vertical-align:top}
.hcp-agent-history-table th{color:var(--hcp-muted);font-size:9px;text-transform:uppercase;letter-spacing:.06em}
.hcp-agent-history-table td small{display:block;margin-top:4px;color:var(--hcp-muted);font-size:9px}
.hcp-history-state{display:inline-flex;padding:4px 7px;border-radius:99px;font-size:9px;font-weight:750}
.hcp-history-state.is-excluded{background:#fff2ed;color:#b34e32}
.hcp-history-state.is-included{background:#edf9f3;color:#18845b}
.hcp-agent-history-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:12px;color:var(--hcp-muted);font-size:9px}
.hcp-agent-history-pagination>div{display:flex;gap:7px}
.hcp-agent-history-pagination a{display:inline-flex;padding:7px 10px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font-weight:700}
.hcp-agent-history-pagination a:hover{border-color:#b9b2f6;color:var(--hcp-primary)}
.hcp-agent-queue-history{min-width:0;max-width:100%}
@media(max-width:1120px){.hcp-directory-filters{grid-template-columns:repeat(3,minmax(0,1fr))}.hcp-agent-card-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:720px){.hcp-agent-card-grid{grid-template-columns:1fr}.hcp-agent-manage-grid{grid-template-columns:1fr}.hcp-directory-toolbar{align-items:flex-start;flex-direction:column}.hcp-directory-filters{grid-template-columns:1fr 1fr}.hcp-directory-filters label:first-child{grid-column:1/-1}.hcp-capacity-form{grid-template-columns:1fr}.hcp-capacity-form button{width:100%}}
@media(max-width:420px){.hcp-directory-filters{grid-template-columns:1fr}.hcp-directory-filters label:first-child{grid-column:auto}.hcp-queue-editor form{grid-template-columns:1fr}.hcp-queue-editor form label:last-of-type{grid-column:auto}}

.hcp-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.hcp-section-heading h3{margin:0;font-size:12px}
.hcp-section-heading p{margin:5px 0 0;color:var(--hcp-muted);font-size:9px;line-height:1.55}
.hcp-cp-announcement-form{max-width:none;margin-bottom:16px}
.hcp-recipient-grid{padding:13px;border:1px solid var(--hcp-line);border-radius:10px;background:#fafbfe}
.hcp-recipient-grid>strong{display:block;margin-bottom:10px;font-size:10px}
.hcp-recipient-grid>div{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.hcp-recipient-grid label{display:flex;align-items:center;gap:7px;min-width:0;padding:8px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;font-size:9px}
.hcp-recipient-grid label span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hcp-recipient-grid label small{margin-left:auto;color:var(--hcp-muted);font-size:8px}
.hcp-cp-announcement-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.hcp-cp-announcement-card{min-width:0;padding:15px;border:1px solid var(--hcp-line);border-radius:12px;background:#fff}
.hcp-cp-announcement-card>header{display:flex;justify-content:space-between;align-items:center;gap:8px}
.hcp-announcement-priority{display:inline-flex;padding:5px 7px;border-radius:6px;background:#f1f3f8;color:#647089;font-size:8px;font-weight:850;letter-spacing:.06em}
.hcp-announcement-priority.is-important{background:#fff7e9;color:#97611d}
.hcp-announcement-priority.is-urgent{background:#fff0f0;color:#a33c45}
.hcp-cp-announcement-card h3{margin:11px 0 6px;font-size:13px;line-height:1.4}
.hcp-cp-announcement-card>p{margin:0;color:#59667d;font-size:10px;line-height:1.65;overflow-wrap:anywhere}
.hcp-cp-card-meta{display:flex;flex-wrap:wrap;gap:7px 12px;margin-top:10px;color:#8a95a7;font-size:8px}
.hcp-cp-announcement-card>.hcp-text-link{margin-top:10px}
.hcp-cp-card-action{margin-top:12px;padding-top:10px;border-top:1px solid #eef0f5}
.hcp-cp-filter{display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin-bottom:15px;padding:13px;border:1px solid var(--hcp-line);border-radius:11px;background:#fff}
.hcp-cp-filter label{display:grid;gap:5px;min-width:170px;color:#68758b;font-size:9px;font-weight:750}
.hcp-cp-filter input,.hcp-cp-filter select{min-height:35px;padding:7px 9px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:9px}
.hcp-cp-bug-list{display:grid;gap:12px;max-width:1200px}
.hcp-cp-pagination{max-width:1200px;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;padding:12px 14px;border:1px solid var(--hcp-line);border-radius:10px;background:#fff;color:var(--hcp-muted);font-size:9px}
.hcp-cp-pagination>div{display:flex;align-items:center;gap:8px}
.hcp-cp-pagination a{display:inline-flex;align-items:center;gap:7px}
.hcp-cp-bug-card{min-width:0}
.hcp-cp-bug-card>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.hcp-cp-bug-card>header h3{margin:3px 0 0;font-size:13px;line-height:1.4}
.hcp-cp-bug-meta,.hcp-cp-bug-context{display:flex;flex-wrap:wrap;gap:7px 13px;margin-top:10px;color:#8792a5;font-size:8px;overflow-wrap:anywhere}
.hcp-cp-bug-meta strong{color:#4d5a70;font-size:9px}
.hcp-cp-bug-description{margin:12px 0;color:#56637a;font-size:10px;line-height:1.65;white-space:normal;overflow-wrap:anywhere}
.hcp-cp-bug-context a,.hcp-cp-announcement-card a{color:var(--hcp-primary);font-weight:700}
.hcp-cp-bug-update{display:grid;grid-template-columns:170px minmax(0,1fr) auto;align-items:end;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid #edf0f5}
.hcp-cp-bug-update label{display:grid;gap:5px;color:#68758b;font-size:9px;font-weight:750}
.hcp-cp-bug-update select,.hcp-cp-bug-update textarea{width:100%;min-height:35px;padding:7px 9px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:9px}
.hcp-cp-bug-update textarea{min-height:54px;resize:vertical}

.hcp-cp-overview-filterbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 16px;padding:14px 16px;border:1px solid var(--hcp-line);border-radius:12px;background:#fff;box-shadow:var(--hcp-shadow)}
.hcp-cp-overview-filterbar>div{display:grid;gap:4px;min-width:140px}
.hcp-cp-overview-filterbar>div strong{font-size:10px;color:#354158}
.hcp-cp-overview-filterbar>div small{font-size:8px;color:#8994a7}
.hcp-cp-overview-filterbar form{display:flex;align-items:flex-end;flex-wrap:wrap;gap:8px}
.hcp-cp-overview-filterbar label{display:grid;gap:4px;color:#748098;font-size:8px;font-weight:750}
.hcp-cp-overview-filterbar input,.hcp-cp-overview-filterbar select{height:34px;min-width:116px;padding:0 8px;border:1px solid var(--hcp-line);border-radius:8px;background:#fff;color:var(--hcp-ink);font:inherit;font-size:9px}
.hcp-cp-filter-notice{margin:-5px 0 14px;color:#9b6726;font-size:9px}
.hcp-cp-overview-chart-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px;margin:0 0 14px}
.hcp-cp-trend-card{min-width:0;overflow:hidden}
.hcp-cp-trend-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
.hcp-cp-trend-heading h3{margin:0;font-size:12px}
.hcp-cp-trend-heading p{margin:4px 0 0;font-size:8px}
.hcp-cp-trend-heading>strong{font-size:18px;line-height:1.1;letter-spacing:-.03em;color:#29364d}
.hcp-cp-chart-legend{display:flex;gap:13px;margin:14px 0 7px;color:#78859a;font-size:8px}
.hcp-cp-chart-legend span{display:inline-flex;align-items:center;gap:5px}
.hcp-cp-chart-legend i{display:inline-block;width:8px;height:8px;border-radius:2px}
.hcp-cp-legend-hc,.hcp-cp-chart-hc{background:#6558d8}
.hcp-cp-legend-hck,.hcp-cp-chart-hck{background:#27a58a}
.hcp-cp-bar-chart{display:flex;align-items:stretch;gap:4px;min-height:142px;max-width:100%;overflow-x:auto;padding:5px 2px 0;border-bottom:1px solid #e9edf4}
.hcp-cp-chart-day{display:flex;flex:1 0 13px;flex-direction:column;justify-content:flex-end;min-width:13px;min-height:134px}
.hcp-cp-chart-bars{display:flex;align-items:flex-end;justify-content:center;gap:2px;height:112px;min-height:112px}
.hcp-cp-chart-bar{display:block;width:5px;min-height:0;border-radius:3px 3px 0 0}
.hcp-cp-chart-day small{display:block;height:16px;padding-top:4px;color:#8b96a8;font-size:7px;text-align:center;white-space:nowrap}
.hcp-cp-chart-footnote{margin-top:8px!important;font-size:8px!important}
.hcp-cp-team-distribution{margin:0 0 14px}
.hcp-cp-team-list{display:grid;margin-top:8px}
.hcp-cp-team-row{display:grid;grid-template-columns:minmax(120px,1.1fr) minmax(90px,2fr) minmax(90px,.75fr);align-items:center;gap:14px;padding:10px 2px;border-top:1px solid #edf0f5}
.hcp-cp-team-name{display:grid;gap:4px;min-width:0}
.hcp-cp-team-name strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#3f4b61;font-size:9px}
.hcp-cp-team-name small{color:#929caf;font-size:8px}
.hcp-cp-team-track{display:block;height:7px;overflow:hidden;border-radius:99px;background:#edf0f7}
.hcp-cp-team-track i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#8e82eb,#6558d8)}
.hcp-cp-team-workload{display:flex;align-items:center;justify-content:flex-end;gap:6px;color:#8a95a8}
.hcp-cp-team-workload small{font-size:7px}
.hcp-cp-team-workload strong{min-width:12px;color:#47546b;font-size:9px}

.hcp-cp-staff-snapshot{margin:0 0 14px}
.hcp-cp-staff-list{display:grid;margin-top:8px}
.hcp-cp-staff-row{display:grid;grid-template-columns:minmax(150px,1.5fr) 70px minmax(80px,.7fr) minmax(65px,.6fr);align-items:center;gap:12px;padding:10px 2px;border-top:1px solid #edf0f5}
.hcp-cp-staff-person{display:grid;gap:4px;min-width:0}
.hcp-cp-staff-person strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#3f4b61;font-size:9px}
.hcp-cp-staff-person small,.hcp-cp-staff-product small{color:#929caf;font-size:8px}
.hcp-cp-staff-row>em{justify-self:start;padding:4px 7px;border-radius:99px;font-size:8px;font-style:normal;font-weight:750}
.hcp-cp-staff-row>em.is-online{background:#ecf8f2;color:#19845e}
.hcp-cp-staff-row>em.is-offline{background:#f1f3f7;color:#7e899b}
.hcp-cp-staff-product{display:flex;align-items:center;justify-content:space-between;gap:8px}
.hcp-cp-staff-product strong{color:#3f4b61;font-size:10px}


.hcp-cp-overview-workload{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:14px}
.hcp-cp-overview-workload>.hcp-surface{min-width:0;padding:15px}
.hcp-cp-overview-workload h3{margin:3px 0 5px;font-size:22px;letter-spacing:-.04em}
.hcp-cp-overview-workload p{font-size:9px}
.hcp-cp-overview-columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}
.hcp-cp-overview-columns>.hcp-surface{min-width:0}
.hcp-cp-overview-list{display:grid}
.hcp-cp-overview-list>a,.hcp-cp-overview-list>div{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 0;border-top:1px solid #edf0f5}
.hcp-cp-overview-list>a:first-child,.hcp-cp-overview-list>div:first-child{border-top:0}
.hcp-cp-overview-list span{display:grid;gap:4px;min-width:0}
.hcp-cp-overview-list strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#39465d;font-size:9px}
.hcp-cp-overview-list small{color:#929caf;font-size:8px}
.hcp-cp-overview-list em{flex:0 0 auto;color:#8290a5;font-size:8px;font-style:normal}
.hcp-cp-quick-links{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:13px}
.hcp-cp-quick-links>a{display:flex;align-items:center;gap:10px;min-width:0;padding:12px;border:1px solid var(--hcp-line);border-radius:10px;background:#fff;color:#58657b}
.hcp-cp-quick-links>a>i:first-child{color:var(--hcp-primary)}
.hcp-cp-quick-links>a>span{display:grid;gap:4px;min-width:0;flex:1}
.hcp-cp-quick-links strong{font-size:9px}
.hcp-cp-quick-links small{color:#929caf;font-size:8px;line-height:1.4}
.hcp-cp-quick-links>a>i:last-child{font-size:9px;color:#9aa4b5}
@media(max-width:900px){.hcp-cp-overview-workload{grid-template-columns:1fr 1fr}.hcp-cp-overview-chart-grid{grid-template-columns:1fr}.hcp-cp-quick-links{grid-template-columns:1fr}}
@media(max-width:640px){.hcp-cp-announcement-grid,.hcp-cp-overview-columns{grid-template-columns:1fr}.hcp-recipient-grid>div{grid-template-columns:1fr}.hcp-cp-bug-update{grid-template-columns:1fr}.hcp-cp-bug-update button{width:100%}.hcp-cp-overview-workload{grid-template-columns:1fr}.hcp-cp-overview-filterbar{align-items:stretch;flex-direction:column}.hcp-cp-overview-filterbar form{display:grid;grid-template-columns:1fr 1fr}.hcp-cp-overview-filterbar form label:first-child{grid-column:1/-1}.hcp-cp-overview-filterbar input,.hcp-cp-overview-filterbar select{width:100%;min-width:0}.hcp-cp-overview-filterbar button{width:100%}.hcp-cp-team-row{grid-template-columns:minmax(0,1fr) auto;gap:8px}.hcp-cp-team-track{grid-column:1/-1;grid-row:2}.hcp-cp-team-workload{grid-column:2;grid-row:1}.hcp-cp-staff-row{grid-template-columns:minmax(0,1fr) auto auto auto;gap:8px}.hcp-cp-staff-product{display:grid;justify-items:end;gap:2px}.hcp-cp-filter{align-items:stretch;flex-direction:column}.hcp-cp-filter label{width:100%}}

</style>
<style id="hcp-control-panel-responsive-phase6">
/* Shared overflow rules: let grid/flex children shrink, while data tables keep
   an explicit horizontal-scroll boundary instead of widening the page. */
.hcp-main,.hcp-content,.hcp-topbar,.hcp-topbar-left,.hcp-topbar-actions,
.hcp-page-heading,.hcp-content-intro,.hcp-surface,.hcp-form-card,
.hcp-settings-card,.hcp-manager-card,.hcp-agent-card,.hcp-role-directory,
.hcp-cp-announcement-card,.hcp-cp-bug-card,.hcp-agent-queue-history{min-width:0}
.hcp-page-heading h1,.hcp-page-heading p,.hcp-content-intro h2,
.hcp-content-intro p,.hcp-section-heading p,.hcp-settings-card-head p,
.hcp-cp-announcement-card h3,.hcp-cp-bug-card h3{overflow-wrap:anywhere}
.hcp-table-wrap,.hcp-role-table-wrap,.hcp-agent-history-table-wrap{
 max-width:100%;overflow-x:auto;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch
}
.hcp-team-table,.hcp-role-table,.hcp-agent-history-table{max-width:none}
.hcp-cp-pagination,.hcp-cp-pagination>div,.hcp-agent-history-pagination,
.hcp-agent-history-pagination>div,.hcp-form-foot,.hcp-settings-save-row{
 min-width:0;flex-wrap:wrap
}
.hcp-role-action-form{min-width:0;flex-wrap:wrap}
.hcp-role-action-form select{min-width:min(150px,100%);max-width:100%}
.hcp-queue-editor form,.hcp-cp-bug-update,.hcp-directory-filters,
.hcp-settings-two-col,.hcp-form-grid{min-width:0}
.hcp-cp-bug-update>*{min-width:0}
.hcp-cp-bug-update textarea{max-width:100%}
@media(max-width:900px){
 .hcp-topbar{flex-wrap:wrap;align-items:flex-start;padding:12px 0}
 .hcp-topbar-left{flex:1 1 100%;width:100%;min-width:0}
 .hcp-topbar-actions{width:100%;min-width:0;justify-content:space-between;flex-wrap:wrap}
 .hcp-search{flex:1 1 220px;width:min(360px,45vw);min-width:0}
 .hcp-user-menu{min-width:0}
 .hcp-cp-pagination{align-items:flex-start}
}
@media(max-width:620px){
 .hcp-main{min-width:0;padding:0 13px 24px}
 .hcp-topbar{display:grid;grid-template-columns:minmax(0,1fr);gap:11px;align-items:start;padding:12px 0}
 .hcp-topbar-left{width:100%;gap:10px;align-items:flex-start}
 .hcp-page-heading{flex:1 1 auto;min-width:0}
 .hcp-page-heading p{max-width:none}
 .hcp-topbar-actions{width:100%;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:8px}
 .hcp-search{grid-column:1/-1;grid-row:2;width:100%;max-width:none;min-width:0}
 .hcp-user-menu{grid-column:2;grid-row:1;justify-self:end;padding-left:0;border-left:0}
 .hcp-user-avatar{width:33px;height:33px}
 .hcp-logout{width:36px;height:36px}
 .hcp-content-intro,.hcp-section-heading,.hcp-role-directory-head,
 .hcp-directory-toolbar{align-items:flex-start;flex-direction:column}
 .hcp-subnav{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
 .hcp-subnav a{min-width:0;white-space:normal;text-align:center;line-height:1.35;padding:7px 8px}
 .hcp-form-card,.hcp-surface,.hcp-settings-card{max-width:100%;padding:14px}
 .hcp-form-grid,.hcp-settings-grid,.hcp-settings-two-col,
 .hcp-manager-card-grid,.hcp-agent-manage-grid,.hcp-cp-announcement-grid,
 .hcp-cp-overview-columns,.hcp-cp-bug-update{grid-template-columns:minmax(0,1fr)}
 .hcp-form-wide{grid-column:auto}
 .hcp-form-foot{align-items:stretch;flex-direction:column}
 .hcp-form-foot .hcp-primary-button,.hcp-form-foot .hcp-small-button{width:100%}
 .hcp-cp-pagination{align-items:stretch;flex-direction:column}
 .hcp-cp-pagination>div{width:100%;flex-wrap:wrap}
 .hcp-cp-pagination a{min-height:34px}
 .hcp-directory-filters{grid-template-columns:repeat(2,minmax(0,1fr))}
 .hcp-directory-filters label{min-width:0}
 .hcp-directory-filters label:first-child{grid-column:1/-1}
 .hcp-role-action-form select{flex:1 1 100%}
 .hcp-agent-history-pagination{align-items:flex-start}
 .hcp-recipient-grid>div{grid-template-columns:minmax(0,1fr)}
}
@media(max-width:620px){
 .hcp-previous-account-heading,.hcp-previous-account-pagination{align-items:flex-start;flex-direction:column}
 .hcp-agent-performance-heading{align-items:flex-start;flex-direction:column}
 .hcp-agent-performance-grid,.hcp-profile-assigned-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
 .hcp-agent-performance-detail-grid{grid-template-columns:minmax(0,1fr)}
 .hcp-profile-assigned-heading{align-items:flex-start;flex-direction:column}
}
@media(max-width:420px){.hcp-agent-performance-grid,.hcp-profile-assigned-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:420px){
 .hcp-agent-performance-grid{grid-template-columns:minmax(0,1fr)}
 .hcp-main{padding-right:11px;padding-left:11px}
 .hcp-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
 .hcp-stat-card{min-width:0;padding:11px}
 .hcp-stat-value{font-size:19px}
 .hcp-team-summary-grid,.hcp-role-summary{grid-template-columns:repeat(2,minmax(0,1fr))}
 .hcp-manager-metrics{grid-template-columns:minmax(0,1fr)}
 .hcp-directory-filters{grid-template-columns:minmax(0,1fr)}
 .hcp-directory-filters label:first-child{grid-column:auto}
 .hcp-product-load-grid{grid-template-columns:minmax(0,1fr)}
 .hcp-cp-filter{align-items:stretch;flex-direction:column}
 .hcp-cp-filter label{width:100%;min-width:0}
 .hcp-cp-bug-card>header{align-items:flex-start;flex-direction:column}
 .hcp-team-filter{padding:10px}
 .hcp-footer{overflow-wrap:anywhere}
}
</style>
<style id="hcp-control-panel-typography-icons-final">
/* Isolate the workspace from theme/admin typography and preserve FA glyph fonts. */
.hcp-app{font-family:"Inter",ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif!important;font-size:14px!important;line-height:1.5!important;color:var(--hcp-ink)!important}
.hcp-app *:not(i):not(svg):not(path){box-sizing:border-box;font-family:inherit}
.hcp-app h1,.hcp-app h2,.hcp-app h3,.hcp-app h4,.hcp-app p,.hcp-app small,.hcp-app label,.hcp-app button,.hcp-app input,.hcp-app select,.hcp-app textarea{letter-spacing:normal}
.hcp-app .hcp-page-heading h1{font-size:22px!important;line-height:1.25!important;font-weight:750!important}
.hcp-app .hcp-page-heading p,.hcp-app .hcp-content-intro p{font-size:13px!important;line-height:1.55!important}
.hcp-app .hcp-content-intro h2,.hcp-app .hcp-directory-toolbar h2{font-size:22px!important;line-height:1.25!important;font-weight:750!important}
.hcp-app .hcp-nav-link{font-size:13px!important;line-height:1.35!important}
.hcp-app .hcp-nav-label{font-size:10px!important}
.hcp-app .hcp-app-icon,.hcp-app i.fa-solid,.hcp-app i.fa-regular{display:inline-block;line-height:1;vertical-align:middle}
.hcp-app i.fa-solid{font-family:"Font Awesome 7 Free","Font Awesome 6 Free"!important;font-weight:900!important;font-style:normal!important}
.hcp-app i.fa-regular{font-family:"Font Awesome 7 Free","Font Awesome 6 Free"!important;font-weight:400!important;font-style:normal!important}
.hcp-app i.fa-brands{font-family:"Font Awesome 7 Brands"!important;font-weight:400!important;font-style:normal!important}
.hcp-app button,.hcp-app input,.hcp-app select,.hcp-app textarea{font-size:13px}
.hcp-app .hcp-kicker,.hcp-app .hcp-form-note,.hcp-app .hcp-empty-state{font-size:11px;line-height:1.55}
.hcp-app .hcp-stat-value{font-size:23px!important}
.hcp-app .hcp-stat-note,.hcp-app .hcp-role-table td small,.hcp-app .hcp-previous-account-table td small{font-size:11px!important;line-height:1.45!important}
.hcp-app .hcp-role-table th,.hcp-app .hcp-previous-account-table th{font-size:11px!important}
.hcp-app .hcp-agent-card,.hcp-app .hcp-surface,.hcp-app .hcp-form-card{min-width:0}
.hcp-app .hcp-role-table-wrap,.hcp-app .hcp-previous-account-table-wrap{max-width:100%;overflow-x:auto}

.hcp-app i.fa-solid::before,.hcp-app i.fa-solid::after{font-family:"Font Awesome 7 Free"!important;font-weight:900!important}
.hcp-app i.fa-regular::before,.hcp-app i.fa-regular::after{font-family:"Font Awesome 7 Free"!important;font-weight:400!important}
.hcp-app i.fa-brands::before,.hcp-app i.fa-brands::after{font-family:"Font Awesome 7 Brands"!important;font-weight:400!important}
.hcp-app{--fa-style-family:"Font Awesome 7 Free";--fa-style:"Solid"}
</style>
<style id="hcp-control-panel-user-ticket-history">
.hcp-wp-user-toolbar{display:grid;gap:14px;padding:16px 0;border-bottom:1px solid #e9edf4}
.hcp-wp-user-views{display:flex;align-items:center;flex-wrap:wrap;gap:7px}
.hcp-wp-user-views a{display:inline-flex;align-items:center;gap:7px;padding:7px 10px;border:1px solid #e7ebf2;border-radius:8px;color:#65718a;font-size:12px;font-weight:650}
.hcp-wp-user-views a.is-active{border-color:#d7d2ff;background:#f2f0ff;color:#5548c6}
.hcp-wp-user-views strong{font-size:11px;color:inherit}
.hcp-wp-user-filters{display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px}
.hcp-wp-user-filters label{display:grid;gap:5px;min-width:145px;flex:1 1 150px}
.hcp-wp-user-filters label span{font-size:11px;font-weight:700;color:#65718a}
.hcp-wp-user-filters input,.hcp-wp-user-filters select{width:100%;min-height:38px;padding:8px 10px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#293951;font-size:12px}
.hcp-wp-user-filters .hcp-small-button{min-height:38px}
.hcp-wp-user-table td{vertical-align:middle;font-size:12px}
.hcp-wp-user-table td>a{color:#5146bd}
.hcp-wp-user-identity{display:flex;align-items:center;gap:9px;min-width:145px}
.hcp-wp-user-identity>span{display:grid;gap:2px}
.hcp-wp-user-identity strong{font-size:12px;color:#344158}
.hcp-wp-user-identity small{font-size:10px;color:#8994a6}
.hcp-wp-user-avatar{width:34px;height:34px;border-radius:50%;object-fit:cover}
.hcp-wp-user-roles{display:flex;flex-wrap:wrap;gap:4px;min-width:120px}
.hcp-wp-user-muted{color:#8994a6;font-size:11px}
.hcp-wp-user-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:13px 0 2px;color:#78849a;font-size:11px}
.hcp-wp-user-pagination>div{display:flex;align-items:center;gap:12px}
.hcp-wp-user-pagination strong{font-size:11px;color:#526078}
.hcp-wp-user-pagination a{display:inline-flex;align-items:center;gap:6px;color:#5548c6;font-size:11px;font-weight:700}
.hcp-profile-history-table-wrap{width:100%;max-width:100%;overflow-x:auto;border:1px solid #e7ebf2;border-radius:10px}
.hcp-profile-history-table{width:100%;min-width:900px;border-collapse:collapse;background:#fff}
.hcp-profile-history-table th{padding:11px 10px;background:#f8f9fc;color:#718098;text-align:left;font-size:10px;font-weight:800;white-space:nowrap}
.hcp-profile-history-table td{padding:11px 10px;border-top:1px solid #edf0f5;color:#526078;font-size:11px;vertical-align:middle}
.hcp-history-ticket-link{display:grid;gap:3px;min-width:180px;color:#4d43bc!important}
.hcp-history-ticket-link strong{font-size:12px;font-weight:800}
.hcp-history-ticket-link span{max-width:280px;overflow:hidden;color:#65718a;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.hcp-history-status{display:inline-flex;padding:4px 7px;border:1px solid #e8ecf3;border-radius:99px;background:#f8f9fc;color:#59667e;font-size:10px;font-weight:700;white-space:nowrap}
.hcp-ticket-history-count{flex:0 0 auto;padding:7px 10px;border:1px solid #e7ebf2;border-radius:99px;background:#f8f9fc;color:#59667e;font-size:11px;font-weight:800}
@media(max-width:680px){
 .hcp-wp-user-filters label{flex-basis:calc(50% - 8px)}
 .hcp-wp-user-pagination{align-items:flex-start;flex-direction:column}
 .hcp-agent-ticket-history .hcp-agent-performance-heading{align-items:flex-start;flex-direction:column}
}
</style>
<style id="hcp-agent-ticket-history-page-v0278">
.hcp-agent-history-page{display:grid;gap:16px;min-width:0}
.hcp-agent-history-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}
.hcp-agent-history-heading>div{display:grid;gap:6px;min-width:0}
.hcp-agent-history-heading .hcp-home-link{margin-bottom:5px}
.hcp-agent-history-heading h2{margin:0;color:#1c2740;font-size:22px;font-weight:800;line-height:1.25}
.hcp-agent-history-heading p{margin:0;color:#748098;font-size:12px;line-height:1.5}
.hcp-agent-history-filters{min-width:0}
.hcp-ticket-history-filter-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end}
.hcp-ticket-history-filter-form label{display:grid;gap:6px;min-width:0}
.hcp-ticket-history-filter-form label>span{color:#59677f;font-size:11px;font-weight:750}
.hcp-ticket-history-filter-form input,.hcp-ticket-history-filter-form select{width:100%;min-width:0;min-height:40px;padding:9px 10px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#293951;font:500 12px Inter,sans-serif;box-sizing:border-box}
.hcp-ticket-history-filter-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap;min-width:0}
.hcp-ticket-history-filter-actions .hcp-primary-button{min-height:40px}
.hcp-ticket-history-filter-actions .hcp-clear-filters{color:#5b50c4;font-size:11px;font-weight:700}
.hcp-agent-history-results{min-width:0}
.hcp-agent-ticket-history .hcp-agent-performance-heading{align-items:center}
.hcp-agent-ticket-history .hcp-primary-button{white-space:nowrap;flex:0 0 auto}
@media(max-width:1024px){.hcp-ticket-history-filter-form{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){
 .hcp-agent-history-heading{align-items:flex-start;flex-direction:column}
 .hcp-agent-history-heading h2{font-size:20px}
 .hcp-ticket-history-filter-form{grid-template-columns:minmax(0,1fr)}
 .hcp-ticket-history-filter-actions{align-items:stretch;flex-direction:column}
 .hcp-ticket-history-filter-actions .hcp-primary-button{width:100%;justify-content:center}
 .hcp-agent-ticket-history .hcp-agent-performance-heading{align-items:flex-start;flex-direction:column}
 .hcp-agent-ticket-history .hcp-primary-button{width:100%;justify-content:center}
}
</style>
<style id="hcp-control-panel-tablet-layout-final-v0278">
@media(max-width:1024px){
 html,body{width:100%;max-width:100%;overflow-x:hidden}
 .hcp-app{display:grid!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;min-width:0!important}
 .hcp-sidebar{display:none!important}
 .hcp-mobile-nav{display:block!important}
 .hcp-main{width:100%!important;max-width:100%!important;min-width:0!important;padding:0 16px 26px!important}
 .hcp-topbar{min-height:66px!important;margin-bottom:18px!important;gap:10px!important;flex-wrap:wrap!important}
 .hcp-topbar-left{min-width:0!important;flex:1 1 auto!important}
 .hcp-topbar-actions{min-width:0!important;max-width:100%!important}
 .hcp-search{width:min(280px,42vw)!important;max-width:100%!important}
 .hcp-content,.hcp-content-intro,.hcp-surface,.hcp-form-card{min-width:0!important;max-width:100%!important}
 .hcp-role-table-wrap,.hcp-previous-account-table-wrap,.hcp-profile-history-table-wrap{max-width:100%!important;overflow-x:auto!important}
}
@media(max-width:640px){
 .hcp-main{padding:0 11px 22px!important}
 .hcp-topbar{margin-right:-11px!important;margin-left:-11px!important;padding:8px 11px!important}
 .hcp-topbar-left{flex:1 1 100%!important}
 .hcp-topbar-actions{width:100%!important;justify-content:flex-end!important}
 .hcp-search{width:100%!important}
 .hcp-content-intro h2{font-size:20px!important}
 .hcp-agent-history-filter-form{grid-template-columns:minmax(0,1fr)!important}
}
</style>
</head>
<body>
<div class="hcp-app">
<aside class="hcp-sidebar" aria-label="Control Panel navigation">
    <a class="hcp-brand" href="<?php echo esc_url($cp_url()); ?>">
        <span class="hcp-brand-mark"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
        <span><strong>Control Panel</strong><small>STAFF OPERATIONS</small></span>
    </a>
    <div class="hcp-nav-group">
        <div class="hcp-nav-label">Workspace</div>
        <nav class="hcp-nav" aria-label="Workspace">
            <?php $cp_render_nav($cp_primary_nav); ?>
        </nav>
    </div>
    <div class="hcp-nav-group">
        <div class="hcp-nav-label">Administration</div>
        <nav class="hcp-nav" aria-label="Administration">
            <?php $cp_render_nav($cp_admin_nav); ?>
        </nav>
    </div>
    <div class="hcp-sidebar-bottom">
        <?php if (current_user_can('manage_options')): ?>
        <a href="<?php echo esc_url(home_url('/helpcenter/admin/')); ?>"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span>HelpCenter Admin</span></a>
        <?php endif; ?>
        <?php if (current_user_can('manage_options') || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())): ?>
        <a href="<?php echo esc_url(home_url('/support-operations/')); ?>"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Support Operations</span></a>
        <?php endif; ?>
    </div>
</aside>

<main class="hcp-main">
    <header class="hcp-topbar">
        <div class="hcp-topbar-left">
            <details class="hcp-mobile-nav">
                <summary aria-label="Open Control Panel navigation"><i class="fa-solid fa-bars" aria-hidden="true"></i></summary>
                <div class="hcp-mobile-menu">
                    <div class="hcp-nav-label">Workspace</div>
                    <nav class="hcp-nav" aria-label="Mobile workspace">
                        <?php $cp_render_nav($cp_primary_nav); ?>
                    </nav>
                    <div class="hcp-nav-label">Administration</div>
                    <nav class="hcp-nav" aria-label="Mobile administration">
                        <?php $cp_render_nav($cp_admin_nav); ?>
                    </nav>
                </div>
            </details>
            <div class="hcp-page-heading">
                <small><?php echo esc_html($cp_context); ?></small>
                <h1><?php echo esc_html($cp_title); ?></h1>
                <p><?php echo esc_html($cp_description); ?></p>
            </div>
        </div>
        <div class="hcp-topbar-actions">
            <form class="hcp-search" method="get" action="<?php echo esc_url($cp_url('agent-directory')); ?>">
                <label class="screen-reader-text" for="hcp-global-search">Search staff</label>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input id="hcp-global-search" type="search" name="q" value="<?php echo esc_attr($cp_search); ?>" placeholder="Search staff…">
            </form>
            <div class="hcp-user-menu">
                <span class="hcp-user-avatar" aria-hidden="true"><?php echo esc_html($cp_initial); ?></span>
                <span class="hcp-user-meta"><strong><?php echo esc_html($cp_current_user_name); ?></strong><small><?php echo esc_html($cp_current_role); ?></small></span>
                <a class="hcp-logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" aria-label="Sign out" title="Sign out"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i></a>
            </div>
        </div>
    </header>

    <div class="hcp-content">
        <?php if (!$cp_valid): ?>
            <section class="hcp-surface">
                <h3>We could not find that page</h3>
                <p>The address is not a recognised Control Panel route. Use the navigation to open a valid workspace.</p>
                <a class="hcp-home-link" href="<?php echo esc_url($cp_url()); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Return to Overview</a>
            </section>
        <?php elseif ($cp_section === 'overview'): ?>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_overview(); } else { echo '<div class="hcp-notice hcp-notice-error" role="alert">The Control Panel service did not load. Refresh after the plugin finishes updating; if this continues, check the HelpCenter plugin error log.</div>'; } ?>
        <?php elseif ($cp_section === 'create-account'): ?>
            <div class="hcp-content-intro"><div><span class="hcp-kicker">STAFF ACCOUNTS</span><h2>Create Account</h2><p>Create a restricted Support Agent account. The only team relationship required during creation is its manager.</p></div></div>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_create_agent(); } ?>
        <?php elseif ($cp_section === 'users-and-roles'): ?>
            <div class="hcp-content-intro"><div><span class="hcp-kicker">WORDPRESS USER MANAGEMENT</span><h2>Users & Roles</h2><p>Manage dedicated Support Agent and Support Manager WordPress roles without changing administrator accounts or creating duplicate staff records.</p></div></div>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_users_and_roles(); } ?>
        <?php elseif ($cp_section === 'agent-directory'): ?>
            <div class="hcp-content-intro"><div><span class="hcp-kicker"><?php echo esc_html($cp_agent_ticket_history ? 'AGENT TICKET HISTORY' : ($cp_agent_id ? 'AGENT PROFILE' : 'STAFF OPERATIONS')); ?></span><h2><?php echo esc_html($cp_title); ?></h2><p><?php echo esc_html($cp_agent_ticket_history ? 'View and filter the tickets this agent has handled, without crowding the operational profile.' : ($cp_agent_id ? 'Manage this agent using separate HelpCenter and HCK controls.' : 'Search staff, review separate product workloads, manage queue participation and open an individual agent profile.')); ?></p></div></div>
            <?php
                if (class_exists('HC_Control_Panel')) {
                    if ($cp_agent_ticket_history && method_exists('HC_Control_Panel', 'render_agent_ticket_history')) {
                        HC_Control_Panel::render_agent_ticket_history($cp_agent_id);
                    } else {
                        HC_Control_Panel::render_agent_directory($cp_agent_id);
                    }
                }
            ?>
        <?php elseif ($cp_section === 'teams-and-management'): ?>
            <div class="hcp-content-intro">
                <div><span class="hcp-kicker">TEAM OPERATIONS</span><h2><?php echo esc_html($cp_title); ?></h2><p><?php echo esc_html($cp_description); ?> Managers see only their own team; administrators can review all teams.</p></div>
            </div>
            <nav class="hcp-subnav" aria-label="Teams and management pages">
                <?php foreach ($cp_team_views as $key => $item): ?>
                    <a href="<?php echo esc_url($cp_url('teams-and-management/' . $key)); ?>" class="<?php echo $cp_subsection === $key ? 'is-active' : ''; ?>" <?php echo $cp_subsection === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html($item['label']); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php
                if (class_exists('HC_Control_Panel')) {
                    if ($cp_manager_id) {
                        HC_Control_Panel::render_team_manager_profile($cp_manager_id);
                    } elseif ($cp_subsection === 'managers') {
                        HC_Control_Panel::render_team_managers();
                    } elseif ($cp_subsection === 'performance') {
                        HC_Control_Panel::render_team_performance();
                    } elseif ($cp_subsection === 'workload') {
                        HC_Control_Panel::render_team_workload();
                    }
                } else {
                    echo '<div class="hcp-notice hcp-notice-error" role="alert">Team management services are unavailable.</div>';
                }
            ?>
        <?php elseif ($cp_section === 'settings'): ?>
            <div class="hcp-content-intro"><div><span class="hcp-kicker">ADMINISTRATION</span><h2><?php echo esc_html($cp_title); ?></h2><p><?php echo esc_html($cp_description); ?> Each save updates only the selected settings group.</p></div></div>
            <nav class="hcp-subnav" aria-label="Control Panel settings pages">
                <?php foreach ($cp_settings_views as $key => $item): ?>
                    <a href="<?php echo esc_url($cp_url('settings/' . $key)); ?>" class="<?php echo $cp_subsection === $key ? 'is-active' : ''; ?>" <?php echo $cp_subsection === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html($item['label']); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_settings($cp_subsection); } ?>
        <?php elseif ($cp_section === 'announcements'): ?>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_announcements(); } ?>
        <?php elseif ($cp_section === 'bug-reports'): ?>
            <?php if (class_exists('HC_Control_Panel')) { HC_Control_Panel::render_bug_reports(); } ?>
        <?php else: ?>
            <div class="hcp-content-intro"><div><span class="hcp-kicker"><?php echo esc_html($cp_context); ?></span><h2><?php echo esc_html($cp_title); ?></h2><p><?php echo esc_html($cp_description); ?></p></div></div>
            <section class="hcp-placeholder">
                <span class="hcp-placeholder-icon"><i class="fa-solid <?php echo esc_attr($cp_sections[$cp_section]['icon']); ?>" aria-hidden="true"></i></span>
                <div>
                    <h3><?php echo esc_html($cp_title); ?> workspace</h3>
                    <p>This is the dedicated page for <?php echo esc_html(strtolower($cp_sections[$cp_section]['label'])); ?>. Its data and actions will be connected in its planned implementation phase. This page is not using the old stacked-panel interface.</p>
                    <span class="hcp-phase-note">Functionality scheduled for Phase <?php echo (int) $cp_phase; ?></span>
                </div>
            </section>
        <?php endif; ?>
        <footer class="hcp-footer"><span>Control Panel · Server-rendered workspace</span><span>HelpCenter + HCK Support Platform</span></footer>
    </div>
</main>
</div>
<?php if ($cp_valid && $cp_section === 'agent-directory' && !$cp_agent_ticket_history): ?>
<script data-cfasync="false" src="https://cdn.ably.com/lib/ably.min-2.js"></script>
<script data-cfasync="false" src="<?php echo esc_url(HC_ASSETS . 'js/hc-realtime-client.js?v=' . (file_exists(HC_PATH . 'assets/js/hc-realtime-client.js') ? filemtime(HC_PATH . 'assets/js/hc-realtime-client.js') : HC_VERSION)); ?>"></script>
<script>
window.HCCPAgentDirectory = <?php echo wp_json_encode(array(
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'nonce' => wp_create_nonce('hc_cp_agent_snapshot'),
    'realtimeNonce' => wp_create_nonce('hc_agent_portal'),
    'agentId' => (int) $cp_agent_id,
    'previousPage' => max(1, absint($_GET['previous_page'] ?? 1)),
    'directoryUrl' => home_url('/control-panel/agent-directory/'),
)); ?>;
</script>
<script data-cfasync="false" src="<?php echo esc_url(HC_ASSETS . 'js/hc-control-panel-live-directory.js?v=' . (file_exists(HC_PATH . 'assets/js/hc-control-panel-live-directory.js') ? filemtime(HC_PATH . 'assets/js/hc-control-panel-live-directory.js') : HC_VERSION)); ?>"></script>
<?php endif; ?>
<script>
(function () {
    if (window.location.hash.toLowerCase() === '#hc-ai-tab-knowledge') {
        window.history.replaceState(window.history.state, document.title, window.location.pathname + window.location.search);
    }
})();
</script>
</body>
</html>
