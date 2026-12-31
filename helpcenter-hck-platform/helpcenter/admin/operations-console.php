<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options') && !(function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())) {
    wp_die(
        '<h1>Support Operations access required</h1><p>Sign in with a WordPress administrator account or an authorized HCK support supervisor account to open this workspace.</p>',
        'Support Operations access required',
        array('response' => 403)
    );
}
$hcops_route_segments = array_values(array_filter(array_map('sanitize_key', explode('/', trim((string) get_query_var('hc_ops_section'), '/')))));
$hcops_initial_section = $hcops_route_segments[0] ?? 'overview';
$hcops_initial_subsection = $hcops_route_segments[1] ?? '';
$hcops_route_sections = array('overview','tickets','agents','agent-details','workload','performance','sla','configuration','bot','indexing','training','ai-analytics','kb-health','history','quick-replies','email-templates','general');
if (!in_array($hcops_initial_section, $hcops_route_sections, true)) {
    $hcops_initial_section = 'overview';
    $hcops_initial_subsection = '';
}
$hcops_route_children = array(
    'configuration' => array('r2','cloudflare','ai','ably','push'),
    'performance' => array('team','hck-csat'),
    'history' => array('helpcenter','hck','ai')
);
if (isset($hcops_route_children[$hcops_initial_section])) {
    if (!in_array($hcops_initial_subsection, $hcops_route_children[$hcops_initial_section], true)) {
        $hcops_initial_subsection = $hcops_route_children[$hcops_initial_section][0];
    }
} else {
    $hcops_initial_subsection = '';
}
if ($hcops_initial_section === 'performance' && $hcops_initial_subsection === 'helpcenter-feedback') {
    $hcops_initial_section = 'ai-analytics';
    $hcops_initial_subsection = '';
}
$ajax_url = admin_url('admin-ajax.php');
$ops_nonce = wp_create_nonce('hc_ops_console');
$hc_nonce = wp_create_nonce('hc_nonce');
$hck_nonce = wp_create_nonce('hck_nonce');
$css_files = array('admin.css','admin-refresh.css','admin-final.css');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Support Command Center</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/hc-platform-typography.css?v=' . (defined('HC_PATH') && is_file(HC_PATH . 'assets/css/hc-platform-typography.css') ? filemtime(HC_PATH . 'assets/css/hc-platform-typography.css') : (defined('HC_VERSION') ? HC_VERSION : '1'))); ?>">
<?php foreach($css_files as $file): $full=HC_PATH.'assets/css/'.$file; if(file_exists($full)): ?>
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS.'css/'.$file.'?v='.filemtime($full)); ?>">
<?php endif; endforeach; ?>
<?php if (defined('HCK_PATH') && defined('HCK_ASSETS') && file_exists(HCK_PATH.'assets/admin/admin.css')): ?>
<link rel="stylesheet" href="<?php echo esc_url(HCK_ASSETS.'admin/admin.css?v='.filemtime(HCK_PATH.'assets/admin/admin.css')); ?>">
<?php endif; ?>
<style>
/* Support Command Center · isolated admin workspace */
body.hcops-body{margin:0!important;background:#f4f6fa!important;color:#1e293b!important;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif!important}
.hcops-app{--ops-ink:#1e293b;--ops-muted:#718096;--ops-line:#e5eaf1;--ops-primary:#5146bd;--ops-primary-soft:#f0efff;--ops-surface:#fff;display:grid;grid-template-columns:248px minmax(0,1fr);min-height:100vh;background:#f4f6fa}
.hcops-sidebar{position:sticky;top:0;display:flex;flex-direction:column;height:100vh;min-height:0;padding:20px 14px;background:linear-gradient(180deg,#172238 0%,#202a43 100%);color:#e9edfa;z-index:30}
.hcops-brand{display:flex;align-items:center;gap:11px;padding:4px 10px 22px;border-bottom:1px solid #ffffff18}
.hcops-brand-mark{display:grid;place-items:center;width:39px;height:39px;flex:0 0 39px;border:1px solid #ffffff20;border-radius:13px;background:linear-gradient(135deg,#7168df,#4e58b6);color:#fff;font-size:17px;box-shadow:0 7px 18px #0e153c55}
.hcops-brand strong{display:block;color:#fff;font-size:13px;letter-spacing:-.02em}
.hcops-brand small{display:block;margin-top:3px;color:#aab5cf;font-size:10px}
.hcops-nav-label{margin:23px 10px 8px;color:#8693af;font-size:9px;font-weight:800;letter-spacing:.13em}
.hcops-nav{display:grid;gap:5px;max-height:calc(100vh - 215px);overflow-y:auto;scrollbar-width:thin}
.hcops-nav button{display:flex;align-items:center;gap:11px;width:100%;min-height:42px;padding:10px 12px;border:1px solid transparent;border-radius:10px;background:transparent;color:#c0c9dc;text-align:left;font:600 12px Inter,sans-serif;cursor:pointer;transition:background .15s,color .15s,border-color .15s}
.hcops-nav button i{width:17px;color:#9eabd0;text-align:center}
.hcops-nav button:hover{background:#ffffff0d;color:#fff}
.hcops-nav button.is-active{background:linear-gradient(100deg,#5c54c3,#4d59a7);border-color:#8981e5;color:#fff;box-shadow:0 7px 18px #141a4150}
.hcops-nav button.is-active i{color:#fff}
.hcops-nav a[data-ops-tab]{display:flex;align-items:center;gap:11px;width:100%;min-height:42px;padding:10px 12px;border:1px solid transparent;border-radius:10px;background:transparent;color:#c0c9dc;text-align:left;text-decoration:none;font:600 12px Inter,sans-serif;cursor:pointer;transition:background .15s,color .15s,border-color .15s;box-sizing:border-box}
.hcops-nav a[data-ops-tab]>i{width:17px;color:#9eabd0;text-align:center}
.hcops-nav a[data-ops-tab]:hover{background:#ffffff0d;color:#fff}
.hcops-nav a[data-ops-tab].is-active{background:linear-gradient(100deg,#5c54c3,#4d59a7);border-color:#8981e5;color:#fff;box-shadow:0 7px 18px #141a4150}
.hcops-nav a[data-ops-tab].is-active i{color:#fff}

.hcops-nav-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:#fff;color:#4e45ae;font-size:9px;font-weight:850;font-variant-numeric:tabular-nums}
.hcops-source-count{display:inline-flex;align-items:center;justify-content:center;min-width:21px;height:21px;margin-left:5px;padding:0 6px;border-radius:999px;background:#f0efff;color:#4d43ae;font-size:10px;font-weight:850;font-variant-numeric:tabular-nums;vertical-align:middle}
.hcops-queue-heading-count{display:flex;align-items:center;gap:9px;flex-wrap:wrap;color:#68758a;font-size:10px}
.hcops-queue-heading-count>span:first-child{display:inline-flex;align-items:center;gap:7px;padding:6px 9px;border:1px solid #e3e7f0;border-radius:999px;background:#fff}
.hcops-queue-heading-count strong{color:#29374e;font-size:13px;font-variant-numeric:tabular-nums}
.hcops-admin-shortcuts{margin-top:14px}
.hcops-shortcut-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;padding:14px}
.hcops-shortcut-grid a{display:flex;align-items:center;gap:10px;min-width:0;padding:12px;border:1px solid #e7ebf2;border-radius:10px;color:#39475e;text-decoration:none;background:#fff}
.hcops-shortcut-grid a:hover{border-color:#beb9ed;background:#faf9ff}
.hcops-shortcut-grid a>i{display:grid;place-items:center;width:32px;height:32px;flex:0 0 32px;border-radius:9px;background:#f0efff;color:#5146bd}
.hcops-shortcut-grid a span{min-width:0}
.hcops-shortcut-grid a strong{display:block;font-size:10px;line-height:1.4}
.hcops-shortcut-grid a small{display:block;margin-top:3px;color:#8b96a8;font-size:9px;line-height:1.35}
.hcops-sidebar-foot{margin-top:auto;padding:16px 8px 4px;border-top:1px solid #ffffff18;display:grid;gap:8px}
.hcops-sidebar-foot a{display:flex;align-items:center;gap:9px;color:#b6c2d8;text-decoration:none;font-size:11px;font-weight:600}
.hcops-sidebar-foot a:hover{color:#fff}
.hcops-main{min-width:0;padding:0 26px 40px}
.hcops-topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:76px;margin:0 -26px 22px;padding:12px 26px;background:rgba(255,255,255,.9);border-bottom:1px solid #e7ebf1;box-shadow:0 2px 8px #18243b06}
.hcops-topbar-title{display:flex;align-items:center;gap:12px;min-width:0}
.hcops-topbar-title h1 .hc-doc-help{display:inline-flex;align-items:center;justify-content:center;margin-left:7px;color:#7884bd;font-size:13px;text-decoration:none}.hcops-topbar-title h1 .hc-doc-help:hover{color:#5146bd}.hcops-topbar-title h1{margin:0;color:#19263c;font-size:20px;line-height:1.2;font-weight:800;letter-spacing:-.04em}
.hcops-topbar-title p{margin:4px 0 0;color:#8792a4;font-size:11px}
.hcops-topbar-actions{display:flex;align-items:center;gap:8px}
.hcops-live-state{display:inline-flex;align-items:center;gap:7px;padding:8px 10px;border:1px solid #dcefe6;border-radius:999px;background:#f1faf5;color:#277c59;font-size:10px;font-weight:750;white-space:nowrap}
.hcops-live-state i{width:6px;height:6px;border-radius:50%;background:#25a46e;box-shadow:0 0 0 3px #25a46e20}
.hcops-refresh{display:inline-flex;align-items:center;gap:7px;min-height:36px;padding:8px 11px;border:1px solid #dfe5ef;border-radius:9px;background:#fff;color:#4d5a70;font:650 11px Inter,sans-serif;cursor:pointer}
.hcops-refresh:hover{border-color:#bcb7eb;color:#4c43a9;background:#faf9ff}
.hcops-page-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin:0 0 18px}
.hcops-page-heading h2{margin:0;color:#1d2a40;font-size:18px;letter-spacing:-.035em}
.hcops-page-heading p{max-width:690px;margin:5px 0 0;color:#7c899c;font-size:11px;line-height:1.55}
.hcops-page-heading small{color:#929caf;font-size:10px}
.hcops-panel{display:none;min-width:0;animation:hcops-in .16s ease}
.hcops-panel[hidden]{display:none!important}
.hcops-panel.is-active:not([hidden]){display:block!important}
.hcops-panel.is-active{display:block}
@keyframes hcops-in{from{opacity:.5;transform:translateY(3px)}to{opacity:1;transform:none}}
.hcops-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin:0 0 17px}
.hcops-kpi{position:relative;overflow:hidden;min-width:0;padding:16px;border:1px solid #e4e9f1;border-radius:14px;background:#fff;box-shadow:0 4px 14px rgba(25,39,66,.025)}
.hcops-kpi:after{content:"";position:absolute;right:-28px;top:-40px;width:100px;height:100px;border-radius:50%;background:var(--kpi-glow,#f0efff);opacity:.75}
.hcops-kpi-head{position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between;gap:8px;color:#7d889a;font-size:10px;font-weight:750}
.hcops-kpi-icon{display:grid;place-items:center;width:30px;height:30px;border-radius:10px;background:var(--kpi-icon-bg,#f1f0ff);color:var(--kpi-icon,#5b50bd);font-size:13px}
.hcops-kpi strong{position:relative;z-index:1;display:block;margin-top:11px;color:#1d2b42;font-size:26px;font-weight:800;letter-spacing:-.045em;font-variant-numeric:tabular-nums}
.hcops-kpi small{position:relative;z-index:1;display:block;margin-top:3px;color:#9aa4b4;font-size:9px}
.hcops-overview-grid{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:14px}
.hcops-card{min-width:0;border:1px solid #e4e9f1;border-radius:15px;background:#fff;box-shadow:0 4px 16px rgba(25,39,66,.025)}
.hcops-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border-bottom:1px solid #edf0f5}
.hcops-card-head h3{margin:0;color:#26344b;font-size:13px;font-weight:800}
.hcops-card-head p{margin:4px 0 0;color:#8a96a8;font-size:10px}
.hcops-card-body{padding:15px 18px}
.hcops-link{display:inline-flex;align-items:center;gap:6px;color:#5148b5;text-decoration:none;font-size:10px;font-weight:750}
.hcops-link:hover{color:#302a82;text-decoration:underline}
.hcops-mini-list{display:grid;gap:7px}
.hcops-mini-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:center;padding:10px 11px;border:1px solid #edf0f5;border-radius:10px;background:#fcfdff}
.hcops-mini-item-main{min-width:0}
.hcops-mini-item-main strong{display:block;overflow:hidden;color:#344159;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.hcops-mini-item-main small{display:block;margin-top:4px;color:#929caf;font-size:9px;overflow-wrap:anywhere}
.hcops-badge{display:inline-flex;align-items:center;justify-content:center;padding:4px 7px;border-radius:999px;background:#f1f3f7;color:#637086;font-size:9px;font-weight:750;white-space:nowrap}
.hcops-badge.status-active,.hcops-badge.status-open,.hcops-badge.status-in_progress{background:#eaf7f0;color:#18774f}
.hcops-badge.status-queued,.hcops-badge.status-waiting_agent{background:#fff5e4;color:#94631b}
.hcops-badge.status-awaiting_reply,.hcops-badge.status-waiting_customer,.hcops-badge.status-pending_email{background:#eff1f7;color:#67738a}
.hcops-badge.status-resolved,.hcops-badge.status-closed{background:#eef5ff;color:#42649b}
.hcops-ticket-toolbar{display:flex;align-items:center;gap:9px;flex-wrap:wrap;padding:13px 15px;border-bottom:1px solid #edf0f5}
.hcops-segment{display:inline-flex;gap:4px;padding:4px;border:1px solid #e5e8f0;border-radius:10px;background:#f7f8fb}
.hcops-segment button{min-height:30px;padding:6px 10px;border:0;border-radius:7px;background:transparent;color:#6d788a;font:700 10px Inter,sans-serif;cursor:pointer}
.hcops-segment button.is-active{background:#fff;color:#4a42a7;box-shadow:0 2px 6px #24265b10}
.hcops-input,.hcops-select{box-sizing:border-box;min-width:0;min-height:36px;padding:8px 10px;border:1px solid #dfe5ee;border-radius:9px;background:#fff;color:#344158;font:500 11px Inter,sans-serif}
.hcops-input:focus,.hcops-select:focus{outline:0;border-color:#8d86d9;box-shadow:0 0 0 3px #6d63d516}
.hcops-ticket-toolbar .hcops-input{flex:1;min-width:180px}
.hcops-ticket-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:14px}
.hcops-ticket-card{display:grid;gap:9px;min-width:0;padding:13px;border:1px solid #e6ebf2;border-radius:12px;background:#fff;transition:border-color .15s,box-shadow .15s}
.hcops-ticket-card:hover{border-color:#c9c5ee;box-shadow:0 6px 16px #28205c0c}
.hcops-ticket-top{display:flex;align-items:center;justify-content:space-between;gap:8px;min-width:0}
.hcops-ticket-number{color:#5a55b6;font-size:10px;font-weight:800}
.hcops-ticket-title{display:block;color:#29374e;font-size:12px;font-weight:800;line-height:1.45;text-decoration:none;overflow-wrap:anywhere}
.hcops-ticket-title:hover{color:#4e45b4;text-decoration:underline}
.hcops-ticket-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;color:#8a96a9;font-size:9px}
.hcops-ticket-assignment{display:flex;align-items:center;gap:6px;padding-top:8px;border-top:1px solid #f0f2f6}
.hcops-ticket-assignment .hcops-select{flex:1;max-width:100%;min-height:32px;padding:6px 8px;font-size:10px}
.hcops-small-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:32px;padding:6px 9px;border:1px solid #e1e5ed;border-radius:8px;background:#fff;color:#4d5870;font:700 10px Inter,sans-serif;cursor:pointer}
.hcops-small-btn.is-primary{border-color:#5146bd;background:#5146bd;color:#fff}
.hcops-small-btn:hover{border-color:#9e98df;color:#4d43a8}.hcops-small-btn.is-primary:hover{background:#4038a2;color:#fff}
.hcops-assignment-state{min-height:14px;color:#16835b;font-size:9px}
.hcops-agent-performance{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px;padding:14px}
.hcops-agent-card{min-width:0;padding:14px;border:1px solid #e5eaf1;border-radius:12px;background:#fff}
.hcops-agent-card-head{display:flex;align-items:center;gap:10px;min-width:0}
.hcops-agent-avatar{display:grid;place-items:center;width:37px;height:37px;flex:0 0 37px;border-radius:12px;background:#efefff;color:#5146bd;font-size:13px;font-weight:800}
.hcops-agent-identity{min-width:0;flex:1}
.hcops-agent-identity strong{display:block;overflow:hidden;color:#2b3950;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.hcops-agent-identity small{display:block;margin-top:3px;color:#919caf;font-size:9px;overflow-wrap:anywhere}
.hcops-agent-status{display:inline-flex;align-items:center;gap:5px;color:#8792a4;font-size:9px;font-weight:750;white-space:nowrap}
.hcops-agent-status:before{content:"";width:6px;height:6px;border-radius:50%;background:#adb6c4}
.hcops-agent-status.is-online{color:#1c875f}.hcops-agent-status.is-online:before{background:#24a471;box-shadow:0 0 0 3px #24a47120}
.hcops-meter{height:6px;overflow:hidden;margin:13px 0 6px;border-radius:999px;background:#eef0f5}
.hcops-meter span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#7770d4,#4f9d9a)}
.hcops-agent-load{display:flex;justify-content:space-between;gap:10px;color:#8591a4;font-size:9px}
.hcops-agent-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.hcops-agent-metrics>div{padding:8px;border-radius:9px;background:#f8f9fc}
.hcops-agent-metrics strong{display:block;color:#2c3a51;font-size:14px;font-weight:800}
.hcops-agent-metrics small{display:block;margin-top:3px;color:#8a95a6;font-size:8px;line-height:1.3}
.hcops-agent-capacity-note{display:flex;align-items:flex-start;gap:7px;margin:12px 0 0;padding:8px 10px;border:1px solid #e8ebf4;border-radius:8px;background:#fafbfe;color:#7b879a;font-size:9px;line-height:1.5}.hcops-agent-capacity-note i{color:#6e65c7;margin-top:2px}
.hcops-empty{padding:30px 14px;text-align:center;color:#929caf;font-size:11px}
.hcops-callout{display:flex;align-items:flex-start;gap:10px;padding:13px 14px;border:1px solid #e2e6f6;border-radius:11px;background:#f8f8ff;color:#656e84;font-size:10px;line-height:1.6}
.hcops-callout i{margin-top:2px;color:#5f58bd}
.hcops-settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:15px}
.hcops-setting-card{min-width:0;padding:15px;border:1px solid #e5eaf1;border-radius:12px;background:#fff}
.hcops-setting-card h3{margin:0 0 7px;color:#2b3950;font-size:12px}
.hcops-setting-card p{margin:0 0 11px;color:#8591a4;font-size:10px;line-height:1.55}
.hcops-setting-card label{display:block;margin:8px 0;color:#59667b;font-size:10px;font-weight:700}
.hcops-setting-card .hcops-select{width:100%;margin-top:5px}
.hcops-toast{min-height:16px;margin-top:8px;color:#16845c;font-size:10px}
.hcops-global-toast{position:fixed;top:16px;right:18px;z-index:99999;display:none;max-width:min(440px,calc(100vw - 32px));padding:12px 15px;border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#263449;box-shadow:0 12px 34px rgba(15,23,42,.18);font:650 12px/1.45 Inter,sans-serif}
.hcops-global-toast.is-visible{display:block}
.hcops-global-toast.is-error{border-color:#fecaca;background:#fff1f2;color:#991b1b}
.hcops-global-toast.is-success{border-color:#bbf7d0;background:#f0fdf4;color:#166534}
.hcops-callout.hcops-load-error{margin:12px 0;border-color:#fecaca;background:#fff7f7;color:#991b1b}
.hcops-callout.hcops-load-error i{color:#dc2626}
.hcops-footer-note{margin:18px 0 0;color:#99a3b2;font-size:9px;line-height:1.6}
#hcops-agents-panel #hc-agents-admin{max-width:none;margin:0;padding:0}
.hcops-live-list{display:grid;gap:8px}
.hcops-live-row{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:12px;padding:11px 12px;border:1px solid #e8edf3;border-radius:10px;background:#fcfdff}
.hcops-live-row-main{min-width:0}
.hcops-live-row-main strong{display:block;overflow:hidden;color:#304057;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.hcops-live-row-main small{display:block;margin-top:4px;color:#8995a8;font-size:9px;line-height:1.5}
.hcops-live-row-side{display:grid;justify-items:end;gap:6px;color:#7c899b;font-size:9px;text-align:right}
.hcops-link-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.hcops-link-card{display:flex;align-items:flex-start;gap:12px;min-width:0;padding:16px;border:1px solid #e5eaf1;border-radius:12px;background:#fff;color:inherit;text-decoration:none;transition:border-color .15s,box-shadow .15s}
.hcops-link-card:hover{border-color:#c5c0ee;box-shadow:0 6px 18px #28205c0c}
.hcops-link-card>i{display:grid;place-items:center;width:36px;height:36px;flex:0 0 36px;border-radius:11px;background:#f0efff;color:#5146bd}
.hcops-link-card span{min-width:0}
.hcops-link-card strong{display:block;color:#2c3a51;font-size:11px}
.hcops-link-card small{display:block;margin-top:5px;color:#8591a4;font-size:9px;line-height:1.55}
.hcops-policy-form{display:grid;grid-template-columns:minmax(0,1fr) 190px auto;gap:12px;align-items:end;padding:16px;border:1px solid #e6eaf1;border-radius:12px;background:#fff}
.hcops-policy-form label{display:block;color:#536176;font-size:10px;font-weight:750}
.hcops-policy-form input,.hcops-policy-form select{box-sizing:border-box;width:100%;min-height:38px;margin-top:6px;padding:8px 10px;border:1px solid #dfe5ee;border-radius:9px;background:#fff;color:#344158;font:500 11px Inter,sans-serif}
.hcops-policy-form button{min-height:38px;padding:8px 14px;border:1px solid #5146bd;border-radius:9px;background:#5146bd;color:#fff;font:700 10px Inter,sans-serif;cursor:pointer}
.hcops-policy-form button:disabled{opacity:.6;cursor:wait}
.hcops-policy-note{margin:10px 0 0;color:#8792a4;font-size:9px;line-height:1.6}
.hcops-config-intro{margin:0 0 14px}
#hcops-performance-panel .hcops-kpis,#hcops-workload-panel .hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}
@media(max-width:1350px){#hcops-performance-panel .hcops-kpis,#hcops-workload-panel .hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:780px){#hcops-performance-panel .hcops-kpis,#hcops-workload-panel .hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
.hcops-config-intro h2{margin:4px 0;color:#26344b;font-size:17px}
.hcops-config-intro p{margin:0;color:#8591a4;font-size:10px;line-height:1.6}
.hcops-config-shell{display:grid;gap:12px;min-width:0}
.hcops-config-tabs{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:9px}
.hcops-config-tab{display:flex;align-items:center;gap:10px;min-width:0;min-height:54px;padding:10px 12px;border:1px solid #e5eaf1;border-radius:11px;background:#fff;color:#58657a;text-align:left;font:650 11px Inter,sans-serif;cursor:pointer;transition:border-color .15s,background .15s,box-shadow .15s}
.hcops-config-tab i{display:grid;place-items:center;width:31px;height:31px;flex:0 0 31px;border-radius:9px;background:#f0efff;color:#5146bd;font-size:13px}
.hcops-config-tab:hover{border-color:#c8c3f0;background:#fcfbff}
.hcops-config-tab.is-active{border-color:#aaa4e7;background:#f7f6ff;color:#37317c;box-shadow:0 0 0 2px #5146bd12}
.hcops-config-panels{display:grid;gap:14px;min-width:0}
.hcops-config-content{min-width:0;padding:16px;border:1px solid #e5eaf1;border-radius:13px;background:#fff}
.hcops-config-content[hidden]{display:none!important}
.hcops-config-content .hc-admin-page-intro{margin:0 0 14px}
.hcops-config-content .hc-admin-settings{margin:0}
.hcops-config-content .hck-r2-page{display:grid;gap:14px}
.hcops-config-content .hck-admin-card,.hcops-config-content .hc-admin-card{min-width:0}
.hcops-config-tab:focus-visible{outline:2px solid #5146bd;outline-offset:2px}
.hcops-config-push-link{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #e5eaf1;border-radius:10px;background:#fff;color:#4b5680;text-decoration:none;font-size:10px;font-weight:700}
.hcops-config-push-link i{color:#5146bd}
@media(max-width:900px){.hcops-config-tabs{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.hcops-config-tabs{grid-template-columns:1fr 1fr;gap:7px}.hcops-config-tab{align-items:flex-start;gap:7px;padding:9px;font-size:10px}.hcops-config-tab i{width:27px;height:27px;flex-basis:27px}.hcops-config-content{padding:10px}}
@media(max-width:1350px){.hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:780px){.hcops-link-grid{grid-template-columns:1fr}.hcops-policy-form{grid-template-columns:1fr}.hcops-live-row{grid-template-columns:minmax(0,1fr)}.hcops-live-row-side{justify-items:start;text-align:left}}
#hcops-agents-panel #hc-agents-admin>.hc-agents-hero{margin-top:0}
@media(max-width:1350px){.hcops-app{grid-template-columns:220px minmax(0,1fr)}.hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:1050px){.hcops-app{grid-template-columns:76px minmax(0,1fr)}.hcops-sidebar{padding:18px 9px}.hcops-brand{justify-content:center;padding:2px 0 18px}.hcops-brand>span,.hcops-nav-label,.hcops-nav button span,.hcops-sidebar-foot span{display:none}.hcops-nav button{justify-content:center;padding:11px}.hcops-nav button i{width:auto;font-size:15px}.hcops-sidebar-foot a{justify-content:center}.hcops-overview-grid{grid-template-columns:1fr}}
@media(max-width:1050px){.hcops-shortcut-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}\n@media(max-width:780px){.hcops-app{display:block}.hcops-sidebar{position:sticky;top:0;height:auto;min-height:0;padding:7px 10px;background:#202a43;box-shadow:0 4px 18px #141d3020}.hcops-brand,.hcops-nav-label,.hcops-sidebar-foot{display:none}.hcops-nav{display:flex;overflow-x:auto;gap:6px;scrollbar-width:none}.hcops-nav button{width:auto;flex:0 0 auto;min-height:39px;padding:8px 10px;white-space:nowrap}.hcops-nav button span{display:inline}.hcops-nav button i{font-size:12px}.hcops-sidebar-foot{display:none}.hcops-main{padding:0 13px 30px}.hcops-topbar{min-height:63px;margin:0 -13px 17px;padding:10px 14px}.hcops-topbar-title h1{font-size:17px}.hcops-topbar-title p{display:none}.hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.hcops-kpi{padding:12px}.hcops-kpi strong{font-size:23px}.hcops-ticket-grid,.hcops-agent-performance,.hcops-settings-grid{grid-template-columns:1fr}.hcops-shortcut-grid{grid-template-columns:1fr}.hcops-page-heading{align-items:flex-start;flex-direction:column}.hcops-live-state{display:none}}
@media(max-width:460px){.hcops-main{padding:0 9px 24px}.hcops-topbar{margin-left:-9px;margin-right:-9px;padding:9px}.hcops-refresh{padding:7px 9px}.hcops-refresh span{display:none}.hcops-kpi{padding:10px}.hcops-kpi-head{font-size:9px}.hcops-kpi strong{font-size:21px}.hcops-ticket-toolbar{align-items:stretch}.hcops-ticket-toolbar .hcops-segment{width:100%;justify-content:stretch}.hcops-ticket-toolbar .hcops-segment button{flex:1}.hcops-ticket-toolbar .hcops-input{flex-basis:100%}.hcops-ticket-assignment{flex-wrap:wrap}.hcops-ticket-assignment .hcops-select{flex:1 1 100%;width:100%}.hcops-agent-metrics{gap:5px}.hcops-agent-metrics>div{padding:7px}}

/* Agent metric density follows the same responsive breakpoint as the cards. */
.hcops-agent-metrics{grid-template-columns:repeat(4,minmax(0,1fr))}
@media(max-width:1100px){.hcops-agent-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:780px){.hcops-agent-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}

.hcops-intelligence-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:14px 16px}
.hcops-intel-stat{min-width:0;padding:12px;border:1px solid #e8edf4;border-radius:11px;background:#fbfcfe}
.hcops-intel-stat small{display:block;color:#7e8ba0;font-size:9px;font-weight:700;letter-spacing:.03em}
.hcops-intel-stat strong{display:block;margin-top:6px;color:#25344b;font-size:20px;font-weight:850}
.hcops-intel-stat span{display:block;margin-top:3px;color:#8995a6;font-size:9px}
.hcops-intelligence-queues{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:0 16px 14px}
.hcops-intel-queue{padding:11px 12px;border-radius:10px;background:#f7f8fb}
.hcops-intel-queue strong{display:block;color:#2d3b52;font-size:10px}
.hcops-intel-queue span{display:block;margin-top:4px;color:#748197;font-size:9px}
.hcops-routing-explanation{margin:0 16px 15px;padding:11px 12px;border:1px solid #e3e9f1;border-radius:10px;color:#59677c;background:#fff;font-size:10px;line-height:1.55}
.hcops-agent-routing-reason{display:block;margin-top:4px;color:#8994a6;font-size:8px;line-height:1.35;white-space:normal;text-align:right;max-width:132px}
@media(max-width:780px){.hcops-intelligence-grid{grid-template-columns:repeat(2,minmax(0,1fr));padding:11px}.hcops-intelligence-queues{grid-template-columns:1fr;padding:0 11px 11px}.hcops-routing-explanation{margin-left:11px;margin-right:11px}}

.hcops-agent-product-routing{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin:10px 0 3px}
.hcops-agent-product-route{min-width:0;padding:8px 9px;border:1px solid #e7ebf2;border-radius:9px;background:#fafbfe}
.hcops-agent-product-route>div{display:flex;align-items:center;justify-content:space-between;gap:6px}
.hcops-agent-product-route strong{color:#536176;font-size:9px}
.hcops-agent-product-route b{color:#8a5360;font-size:8px;text-align:right}
.hcops-agent-product-route.is-ready b{color:#16835b}
.hcops-agent-product-route small{display:block;margin-top:5px;color:#8994a6;font-size:8px;line-height:1.4}
.hcops-agent-capacity-warning{margin-top:9px;padding:8px 10px;border:1px solid #f2d8a8;border-radius:8px;background:#fffaf0;color:#8b641f;font-size:9px;line-height:1.5}
@media(max-width:520px){.hcops-agent-product-routing{grid-template-columns:1fr}}
.hcops-dispatch-diagnostics-card{margin-bottom:14px}
.hcops-diagnostics-updated{color:#8a95a5;font-size:9px;white-space:nowrap}
.hcops-dispatch-diagnostics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:0 16px 14px}
.hcops-dispatch-queue{min-width:0;border:1px solid #e7ebf2;border-radius:11px;overflow:hidden;background:#fff}
.hcops-dispatch-queue-head{padding:12px;background:#fafbfe;border-bottom:1px solid #edf0f5}
.hcops-dispatch-queue-head>div{display:flex;align-items:center;justify-content:space-between;gap:8px}
.hcops-dispatch-queue-head strong{color:#29384e;font-size:11px}
.hcops-dispatch-queue-head small{color:#8994a6;font-size:8px}
.hcops-dispatch-queue-counts{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.hcops-dispatch-queue-counts span{padding:4px 7px;border-radius:6px;background:#f0f3f8;color:#66748a;font-size:8px}
.hcops-dispatch-assessment{padding:10px 12px;border-bottom:1px solid #edf0f5;color:#637187;font-size:9px;line-height:1.5}
.hcops-dispatch-assessment strong{display:block;margin-bottom:3px;color:#3d4c62;font-size:10px}
.hcops-dispatch-blockers{display:flex;flex-wrap:wrap;gap:5px;margin-top:7px}
.hcops-dispatch-blockers span{padding:3px 6px;border-radius:5px;background:#fff4e5;color:#93661f;font-size:8px}
.hcops-dispatch-ticket{padding:10px 12px;border-bottom:1px solid #f0f2f6}
.hcops-dispatch-ticket:last-child{border-bottom:0}
.hcops-dispatch-ticket-top{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.hcops-dispatch-ticket-top a{color:#294f83;font-size:9px;font-weight:800;text-decoration:none}
.hcops-dispatch-ticket-top span{color:#8290a4;font-size:8px}
.hcops-dispatch-ticket-subject{display:block;margin-top:4px;color:#44536a;font-size:9px;line-height:1.4}
.hcops-dispatch-ticket-meta{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:5px;color:#8994a6;font-size:8px}
.hcops-dispatch-ticket-reason{display:block;margin-top:6px;color:#8a5360;font-size:8px;line-height:1.45}
.hcops-dispatch-last-run{margin-top:7px;color:#8490a2;font-size:8px}
.hcops-dispatch-empty{padding:14px 12px;color:#8490a2;font-size:9px}
@media(max-width:780px){.hcops-dispatch-diagnostics{grid-template-columns:1fr;padding:0 11px 11px}}
.hcops-dispatch-history{margin-top:9px;border-top:1px solid #edf0f5;padding-top:8px}
.hcops-dispatch-history>strong{display:block;margin-bottom:6px;color:#5a687d;font-size:9px}
.hcops-dispatch-history-row{padding:7px 0;border-bottom:1px solid #f0f2f6}
.hcops-dispatch-history-row:last-child{border-bottom:0}
.hcops-dispatch-history-row>div{display:flex;justify-content:space-between;gap:8px}
.hcops-dispatch-history-row strong{color:#435168;font-size:9px}
.hcops-dispatch-history-row b{color:#16835b;font-size:9px}
.hcops-dispatch-history-row small{display:block;margin-top:3px;color:#8793a5;font-size:8px;line-height:1.4}
.hcops-dispatch-history-row .hcops-dispatch-history-signals{color:#93661f}

.hcops-native-workspace-section{margin:18px 0 22px;padding:18px;border:1px solid #e4e9f1;border-radius:16px;background:#fff;box-shadow:0 5px 18px rgba(25,39,66,.035)}
.hcops-native-workspace-title{margin:0 0 15px;padding-bottom:12px;border-bottom:1px solid #edf0f5}
.hcops-native-workspace-title h3{margin:0;color:#26344b;font-size:14px;font-weight:800}
.hcops-native-workspace-title p{margin:5px 0 0;color:#8692a5;font-size:10px;line-height:1.55}
.hcops-native-settings-head{margin:0 0 14px}
.hcops-native-settings-head h2{margin:0 0 5px;color:#26344b;font-size:17px}
.hcops-native-settings-head p{margin:0;color:#7b879b;font-size:11px;line-height:1.6}
.hcops-native-settings .hc-support-settings-form{padding-bottom:20px}
.hcops-native-settings .hc-support-save-dock{position:sticky;left:auto;right:auto;bottom:0;max-width:none}
#hcops-active-agent-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
.hcops-active-agent-card{min-width:0;padding:14px;border:1px solid #e5eaf1;border-radius:12px;background:#fff}
.hcops-active-agent-card-head{display:flex;align-items:center;gap:10px}
.hcops-active-agent-card-head strong{display:block;color:#2b3950;font-size:12px}
.hcops-active-agent-card-head small{display:block;margin-top:3px;color:#8d98a9;font-size:9px}
.hcops-active-agent-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.hcops-active-agent-stats>div{padding:8px;border-radius:9px;background:#f7f8fc}
.hcops-active-agent-stats strong{display:block;color:#28364d;font-size:14px;font-weight:800}
.hcops-active-agent-stats small{display:block;margin-top:3px;color:#8994a6;font-size:8px;line-height:1.3}
.hcops-active-agent-waits{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
.hcops-active-agent-waits span{padding:5px 7px;border-radius:7px;background:#fff5e7;color:#8d641e;font-size:9px}
@media(max-width:700px){#hcops-active-agent-grid{grid-template-columns:1fr}}

.hcops-history-tabs{display:flex;gap:7px;flex-wrap:wrap;margin:0 0 14px;padding:5px;border:1px solid #e5e9f0;border-radius:12px;background:#f7f8fb}
.hcops-history-tabs button{display:inline-flex;align-items:center;gap:8px;min-height:36px;padding:8px 12px;border:1px solid transparent;border-radius:8px;background:transparent;color:#68758a;font:700 10px Inter,sans-serif;cursor:pointer}
.hcops-history-tabs button.is-active{border-color:#e5e8f0;background:#fff;color:#4d43ae;box-shadow:0 2px 7px #1d27400c}
.hcops-history-content{display:none;min-width:0}
.hcops-history-content.is-active{display:block}
.hcops-history-content>.hc-support-page-intro{margin-top:0}
.hcops-history-content .hc-support-page-tabs{display:none}
.hcops-history-content #hc-ai-escalations-card{margin-top:0}

.hcops-analytics-tabs{display:flex;gap:7px;flex-wrap:wrap;margin:0 0 15px;padding:5px;border:1px solid #e5e9f0;border-radius:12px;background:#f7f8fb}
.hcops-analytics-tabs button{display:inline-flex;align-items:center;gap:8px;min-height:36px;padding:8px 12px;border:1px solid transparent;border-radius:8px;background:transparent;color:#68758a;font:700 10px Inter,sans-serif;cursor:pointer}
.hcops-analytics-tabs button.is-active{border-color:#e5e8f0;background:#fff;color:#4d43ae;box-shadow:0 2px 7px #1d27400c}
.hcops-analytics-content{display:none;min-width:0}
.hcops-analytics-content.is-active{display:block}

/* Central email studio — template cards */
.hcops-helpcenter-template-library{margin:18px 0 0;padding:18px;border:1px solid #e3e8f0;border-radius:14px;background:#f8f9fc}
.hcops-native-template-heading{margin:0 0 14px}
.hcops-native-template-heading h3{margin:0;color:#26344b;font-size:14px;font-weight:800}
.hcops-native-template-heading p{margin:5px 0 0;color:#7f8ba0;font-size:10px;line-height:1.6}
.hcops-email-template-editor{margin:9px 0;border:1px solid #e3e8f0;border-radius:11px;background:#fff;overflow:hidden}
.hcops-email-template-editor>summary{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;padding:13px 15px;cursor:pointer;list-style:none}
.hcops-email-template-editor>summary::-webkit-details-marker{display:none}
.hcops-email-template-editor>summary:after{content:"+";color:#6a62c3;font-size:18px;font-weight:700;line-height:1}
.hcops-email-template-editor[open]>summary:after{content:"−"}
.hcops-email-template-editor>summary strong{display:block;color:#344158;font-size:11px}
.hcops-email-template-editor>summary span{display:block;margin-top:4px;color:#8b96a8;font-size:9px;line-height:1.45}
.hcops-email-template-editor[open]>summary{border-bottom:1px solid #edf0f5;background:#fbfcff}
.hcops-email-template-editor .hc-template-field{display:block;margin:13px 15px}
.hcops-email-template-editor .hc-template-field>span{display:block;margin-bottom:6px;color:#526078;font-size:10px;font-weight:750}
.hcops-email-template-editor .hc-template-field input,.hcops-email-template-editor .hc-template-field textarea{box-sizing:border-box;width:100%;max-width:100%;padding:9px 10px;border:1px solid #dfe5ee;border-radius:8px;background:#fff;color:#344158;font:500 11px Inter,sans-serif}
.hcops-template-tokens{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:0 15px 14px;padding:9px 10px;border-radius:8px;background:#f6f7fb}
.hcops-template-tokens b{width:100%;margin-bottom:2px;color:#69758a;font-size:9px}
.hcops-template-tokens code{padding:3px 6px;border:1px solid #e3e7f0;border-radius:5px;background:#fff;color:#4d46a8;font:600 9px ui-monospace,monospace}
.hcops-contact-template-toggle{margin:15px 0;padding:12px 13px;border:1px solid #e1e6ef;border-radius:10px;background:#fff}
.hcops-contact-template-toggle label{display:flex;align-items:center;gap:8px;color:#344158;font-size:10px;font-weight:750}
.hcops-contact-template-toggle p{margin:6px 0 0 22px;color:#8792a5;font-size:9px;line-height:1.5}
@media(max-width:720px){.hcops-email-template-editor>summary{display:block}.hcops-email-template-editor>summary:after{float:right;margin-top:-20px}.hcops-helpcenter-template-library{padding:12px}}

/* Premium Support Operations refinement */
.hcops-nav-label{margin:17px 10px 5px!important;padding-top:9px;border-top:1px solid #ffffff12;font-size:9px!important;letter-spacing:.14em!important}
.hcops-nav-label:first-child{margin-top:4px!important;border-top:0!important;padding-top:0!important}
.hcops-nav{gap:4px!important;max-height:calc(100vh - 205px)!important}
.hcops-nav button{min-height:40px!important;padding:9px 11px!important;border-radius:10px!important}
.hcops-nav button span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hcops-native-workspace-section{margin:0 0 18px!important;padding:clamp(12px,1.8vw,20px)!important;border:1px solid #e3e8f1!important;border-radius:16px!important;background:#f9fbfe!important}
.hcops-native-workspace-title{margin-bottom:15px!important}
.hcops-workspace-tabs{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 16px;padding:5px;border:1px solid #e4e8f0;border-radius:13px;background:#f4f6fa}
.hcops-workspace-tabs button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:39px;padding:9px 14px;border:1px solid transparent;border-radius:9px;background:transparent;color:#69758a;font:700 11px Inter,sans-serif;cursor:pointer;transition:all .16s}
.hcops-workspace-tabs button:hover{background:#fff;color:#39465e}
.hcops-workspace-tabs button.is-active{border-color:#e2e6ef;background:#fff;color:#4b43ac;box-shadow:0 2px 8px rgba(26,36,60,.06)}
.hcops-workspace-content[hidden],.hcops-history-content[hidden]{display:none!important}
.hcops-workspace-content{min-width:0}
.hcops-config-tabs{grid-template-columns:repeat(auto-fit,minmax(180px,1fr))!important}
.hcops-config-tab{min-height:58px!important;padding:11px 13px!important;border-radius:12px!important}
.hcops-config-content{padding:clamp(12px,1.8vw,20px)!important;border-radius:16px!important}
.hcops-ai-workspace{min-width:0;padding:clamp(10px,1.7vw,18px);border:1px solid #e4e9f1;border-radius:16px;background:#fff;box-shadow:0 4px 16px rgba(25,39,66,.025)}
.hcops-ai-workspace .hc-ai-tab-panel{display:block!important;min-width:0!important}
.hcops-ai-workspace .hc-ai-tab-panel[hidden]{display:none!important}
.hcops-config-content .hc-ai-tabs{display:none!important}
#hcops-config-ai .hc-ai-tab-panel:not(#hc-ai-panel-knowledge){display:none!important}
#hcops-config-ai #hc-ai-panel-knowledge{display:block!important}
.hcops-history-content>.hcops-ai-workspace{margin-top:10px}
.hcops-agent-detail-selector-card{margin-bottom:14px}
.hcops-agent-detail-selector-card .hcops-card-body{max-width:560px}
.hcops-agent-detail-selector-card select{width:100%;min-height:42px}
.hcops-agent-profile-head{display:flex;align-items:center;gap:14px;min-width:0}
.hcops-agent-profile-head>div{min-width:0;flex:1}
.hcops-agent-profile-head h3{margin:0;color:#24324a;font-size:17px}
.hcops-agent-profile-head p{margin:4px 0;color:#65728a;font-size:11px;overflow-wrap:anywhere}
.hcops-agent-profile-head small{color:#939daf;font-size:9px}
.hcops-agent-profile-avatar{display:grid;place-items:center;width:50px;height:50px;flex:0 0 50px;border-radius:50%;background:linear-gradient(145deg,#e9e9ff,#f2efff);color:#4d45b2;font-size:18px;font-weight:850}
.hcops-agent-detail-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:20px}
.hcops-agent-detail-kpis>div{min-width:0;padding:13px;border:1px solid #edf0f5;border-radius:11px;background:#f9fafc}
.hcops-agent-detail-kpis strong{display:block;color:#27364e;font-size:19px;font-weight:850;overflow-wrap:anywhere}
.hcops-agent-detail-kpis small{display:block;margin-top:5px;color:#8994a6;font-size:9px;line-height:1.45}
.hcops-agent-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:14px 0}
.hcops-agent-detail-list{display:grid;gap:0;margin:0}
.hcops-agent-detail-list>div{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid #eff1f5}
.hcops-agent-detail-list>div:last-child{border-bottom:0}
.hcops-agent-detail-list dt{color:#7c879a;font-size:10px}
.hcops-agent-detail-list dd{margin:0;color:#2f3d53;font-size:10px;font-weight:750;text-align:right}
.hcops-agent-detail-note{margin:10px 0 0;color:#8b96a8;font-size:9px;line-height:1.55}
.hcops-agent-detail-tickets{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.hcops-agent-detail-ticket{display:grid;gap:6px;min-width:0;padding:12px;border:1px solid #e6eaf1;border-radius:11px;background:#fcfdff;color:inherit;text-decoration:none}
.hcops-agent-detail-ticket:hover{border-color:#c4c0ed;background:#fbfaff}
.hcops-agent-detail-ticket-kind{color:#6a62bd;font-size:8px;font-weight:850;letter-spacing:.1em}
.hcops-agent-detail-ticket strong{color:#2d3a50;font-size:11px;line-height:1.45;overflow-wrap:anywhere}
.hcops-agent-detail-ticket small,.hcops-agent-detail-ticket em{color:#8792a4;font-size:9px;font-style:normal;line-height:1.4}
.hcops-badge.status-warning{background:#fff4e5;color:#97641c}
.hcops-badge.status-neutral{background:#eff2f6;color:#66748a}
@media(max-width:1100px){
 .hcops-app{grid-template-columns:218px minmax(0,1fr)!important}
 .hcops-main{padding-left:18px!important;padding-right:18px!important}
 .hcops-topbar{margin-left:-18px!important;margin-right:-18px!important;padding-left:18px!important;padding-right:18px!important}
 .hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))!important}
}
@media(max-width:780px){
 .hcops-app{display:block!important}
 .hcops-sidebar{position:relative!important;top:auto!important;width:100%!important;height:auto!important;min-height:0!important;padding:12px!important}
 .hcops-brand{padding:3px 5px 12px!important}
 .hcops-nav{display:flex!important;flex-wrap:nowrap!important;max-height:none!important;overflow-x:auto!important;overflow-y:hidden!important;padding:9px 0 3px!important;scrollbar-width:thin}
 .hcops-nav-label{display:none!important}
 .hcops-nav button{flex:0 0 auto!important;min-height:38px!important;width:auto!important;white-space:nowrap!important;padding:8px 11px!important}
 .hcops-sidebar-foot{display:flex!important;flex-wrap:wrap!important;gap:14px!important;margin-top:10px!important;padding:11px 3px 2px!important}
 .hcops-main{padding:0 12px 28px!important}
 .hcops-topbar{min-height:64px!important;margin:0 -12px 16px!important;padding:10px 12px!important}
 .hcops-topbar-title h1{font-size:16px!important}
 .hcops-topbar-title p{font-size:9px!important}
 .hcops-live-state{display:none!important}
 .hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}
 .hcops-overview-grid,.hcops-link-grid,.hcops-agent-detail-grid{grid-template-columns:minmax(0,1fr)!important}
 .hcops-ticket-grid,.hcops-agent-performance,.hcops-agent-detail-tickets{grid-template-columns:minmax(0,1fr)!important}
 .hcops-policy-form{grid-template-columns:minmax(0,1fr)!important;align-items:stretch!important}
 .hcops-settings-grid{grid-template-columns:minmax(0,1fr)!important}
 .hcops-config-tabs{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .hcops-agent-detail-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .hcops-page-heading{display:block!important}
 .hcops-page-heading>small{display:block;margin-top:8px}
 .hcops-workspace-tabs,.hcops-history-tabs{overflow-x:auto;flex-wrap:nowrap!important}
 .hcops-workspace-tabs button,.hcops-history-tabs button{flex:0 0 auto!important;white-space:nowrap}
}
@media(max-width:430px){
 .hcops-config-tabs{grid-template-columns:minmax(0,1fr)!important}
 .hcops-agent-profile-head{align-items:flex-start;flex-wrap:wrap}
 .hcops-agent-profile-head .hcops-badge{margin-left:64px}
 .hcops-agent-detail-kpis{grid-template-columns:minmax(0,1fr)!important}
 .hcops-card-head{align-items:flex-start!important}
 .hcops-topbar-actions{gap:5px!important}
 .hcops-refresh{min-height:32px!important;padding:7px 9px!important;font-size:9px!important}
}


.hcops-general-workspace{display:grid;grid-template-columns:236px minmax(0,1fr);align-items:start;gap:16px;min-width:0}
.hcops-general-nav{position:sticky;top:12px;display:grid;gap:4px;min-width:0;padding:9px;border:1px solid #e3e8f0;border-radius:13px;background:#fff;box-shadow:0 4px 16px rgba(25,39,66,.045)}
.hcops-general-nav button{display:flex;align-items:center;gap:10px;min-width:0;min-height:43px;padding:10px 11px;border:1px solid transparent;border-radius:9px;background:transparent;color:#68758a;text-align:left;font:650 11px Inter,sans-serif;cursor:pointer;transition:background .15s,color .15s,border-color .15s}
.hcops-general-nav button i{display:grid;place-items:center;flex:0 0 18px;width:18px;color:#858da1}
.hcops-general-nav button:hover{background:#f7f8fc;color:#3d4860}
.hcops-general-nav button.is-active{border-color:#dcd9f5;background:#f3f2ff;color:#4d44ae;box-shadow:inset 3px 0 #6259cb}
.hcops-general-nav button.is-active i{color:#554bb8}
.hcops-general-stage{min-width:0}.hcops-general-content{display:none;min-width:0}.hcops-general-content.is-active{display:block}
.hcops-general-content>header{margin:0 0 13px;padding:2px 1px 11px;border-bottom:1px solid #e6eaf1}
.hcops-general-content>header h3{margin:0;color:#29374e;font-size:15px;font-weight:800}
.hcops-general-content>header p{margin:5px 0 0;color:#7f8ba0;font-size:11px;line-height:1.55}
.hcops-general-content-grid{display:block;columns:2;column-gap:13px;min-width:0}
.hcops-general-content-grid>.hcops-general-setting-card{display:inline-block;width:100%;margin:0 0 13px;vertical-align:top;break-inside:avoid;page-break-inside:avoid}
.hcops-general-setting-card{min-width:0;max-width:100%;overflow:hidden;border:1px solid #e3e8f0;border-radius:12px;background:#fff;box-shadow:0 3px 13px rgba(25,39,66,.04)}
.hcops-general-setting-owner{display:flex;align-items:center;min-height:30px;padding:7px 12px;border-bottom:1px solid #edf0f5;background:#fafbfe;color:#7b86a0;font-size:8px;font-weight:850;letter-spacing:.08em;text-transform:uppercase}
.hcops-general-setting-card>.hc-admin-card{margin:0!important;border:0!important;border-radius:0!important;box-shadow:none!important}
.hcops-general-setting-card .hc-admin-card-head{padding:13px 14px!important}.hcops-general-setting-card .hc-admin-card-body{padding:13px 14px!important}
.hcops-general-setting-card>.hck-admin-field-group{margin:0!important;padding:14px!important;border:0!important;border-radius:0!important;background:#fff!important;box-shadow:none!important}
.hcops-general-setting-card>.hck-admin-field-group h3{margin:0 0 11px!important;color:#2d3c53!important;font-size:12px!important;font-weight:850!important}
.hcops-general-setting-card .hck-admin-field-row{gap:10px!important}
.hcops-general-setting-card .hc-admin-field,.hcops-general-setting-card .hck-admin-field{min-width:0}
.hcops-general-setting-card .hc-admin-field input:not([type=checkbox]):not([type=radio]),.hcops-general-setting-card .hc-admin-field select,.hcops-general-setting-card .hck-admin-field input:not([type=checkbox]):not([type=radio]),.hcops-general-setting-card .hck-admin-field select{max-width:100%;min-width:0;box-sizing:border-box}
.hcops-general-setting-card .hc-admin-switch{display:flex;align-items:center;gap:11px;min-width:0;line-height:1.45}
.hcops-general-setting-card .hc-admin-switch>span,.hcops-general-setting-card .hck-admin-field-inline>label:last-child{min-width:0;overflow-wrap:anywhere}
.hcops-general-savebar{position:sticky;bottom:10px;z-index:30;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:14px 0 4px;padding:12px 14px;border:1px solid #dfe5ef;border-radius:12px;background:rgba(255,255,255,.97);box-shadow:0 8px 24px rgba(25,39,66,.09);backdrop-filter:blur(12px)}
.hcops-general-savebar>span:first-child{margin-right:auto;color:#748096;font-size:10px;line-height:1.45}
.hcops-general-save-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px!important;padding:9px 16px!important;border:1px solid #5148b9!important;border-radius:9px!important;background:#5b55c8!important;color:#fff!important;font-size:11px!important;font-weight:750!important;cursor:pointer;box-shadow:0 4px 10px rgba(81,72,185,.15)}
.hcops-general-save-button:hover{background:#4e48b9!important}
.hcops-general-save-button:disabled{opacity:.65;cursor:wait}
.hcops-general-source{display:none!important}
.hcops-internal-save-trigger{display:none!important}
.hcops-general-nav::-webkit-scrollbar,.hcops-sidebar .hcops-nav::-webkit-scrollbar{width:5px;height:5px}
.hcops-general-nav::-webkit-scrollbar-thumb,.hcops-sidebar .hcops-nav::-webkit-scrollbar-thumb{border-radius:99px;background:#c8cedb}
.hcops-sidebar .hcops-nav{scrollbar-width:thin;scrollbar-color:#68738f transparent}
.hcops-sidebar{padding:17px 12px}
.hcops-nav-label{margin:19px 9px 7px}
@media(max-width:1100px){.hcops-general-workspace{grid-template-columns:215px minmax(0,1fr);gap:12px}.hcops-general-content-grid{columns:1}}
@media(max-width:820px){.hcops-general-workspace{grid-template-columns:minmax(0,1fr)}.hcops-general-nav{position:relative;top:auto;display:flex;flex-wrap:nowrap;overflow-x:auto;scrollbar-width:thin;gap:6px}.hcops-general-nav button{flex:0 0 auto;white-space:nowrap}.hcops-general-content-grid{columns:2}}
@media(max-width:620px){.hcops-general-content-grid{columns:1}.hcops-general-nav{padding:7px}.hcops-general-nav button{min-height:38px;padding:8px 9px;font-size:10px}.hcops-general-savebar{align-items:stretch;justify-content:stretch;flex-direction:column}.hcops-general-savebar>span:first-child{flex:auto}.hcops-general-save-button{width:100%}.hcops-general-setting-card .hc-admin-field-row,.hcops-general-setting-card .hck-admin-field-row{display:grid;grid-template-columns:minmax(0,1fr)!important}.hcops-sidebar{padding:12px 10px}}

.hcops-analytics-tabs a,.hcops-history-tabs a{display:inline-flex;align-items:center;gap:7px;min-height:34px;padding:8px 11px;border:1px solid transparent;border-radius:8px;background:transparent;color:#6b778c;text-decoration:none;font:700 10px Inter,sans-serif}
.hcops-analytics-tabs a.is-active,.hcops-history-tabs a.is-active{border-color:#dcd9f5;background:#f3f2ff;color:#4c43ad}
.hcops-config-tabs a.hcops-config-tab{display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid transparent;border-radius:9px;background:transparent;color:#69768a;text-decoration:none;font:700 10px Inter,sans-serif}
.hcops-config-tabs a.hcops-config-tab.is-active{border-color:#dad8f5;background:#f3f2ff;color:#4f46b8}
.hcops-general-product-settings .hcops-native-workspace-title{margin-bottom:12px}
@media(max-width:720px){.hcops-general-product-settings{padding:11px}.hcops-general-product-heading{align-items:flex-start}.hcops-analytics-tabs a,.hcops-history-tabs a{max-width:100%;white-space:normal}}
</style>
<style id="hcops-navigation-readable-medium-screen">
@media(min-width:781px) and (max-width:1050px){
 .hcops-app{grid-template-columns:214px minmax(0,1fr)!important}
 .hcops-sidebar{position:sticky!important;top:0!important;height:100vh!important;min-height:0!important;padding:15px 10px!important;overflow:hidden!important}
 .hcops-brand{display:flex!important;justify-content:flex-start!important;align-items:center!important;gap:9px!important;padding:2px 6px 16px!important}
 .hcops-brand>span{display:block!important;min-width:0!important}
 .hcops-brand strong,.hcops-brand small{display:block!important}
 .hcops-brand strong{font-size:11px!important;white-space:nowrap!important}
 .hcops-brand small{font-size:9px!important}
 .hcops-nav-label{display:block!important;margin:14px 7px 6px!important;padding-top:8px!important;color:#8e9ab1!important;font-size:8px!important;letter-spacing:.1em!important}
 .hcops-nav{display:flex!important;flex-direction:column!important;gap:4px!important;flex:1 1 auto!important;min-height:0!important;max-height:none!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;scrollbar-width:thin!important}
 .hcops-nav button{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:9px!important;width:100%!important;min-width:0!important;min-height:39px!important;padding:8px 9px!important;text-align:left!important}
 .hcops-nav button i{display:inline-block!important;width:16px!important;flex:0 0 16px!important;font-size:12px!important}
 .hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:1 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow:hidden!important}
 .hcops-nav button .hcops-nav-label-text{display:block!important;width:100%!important;max-width:100%!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;font-size:10px!important}
 .hcops-nav button .hcops-nav-count{display:inline-flex!important;flex:0 0 auto!important}
 .hcops-nav button span:not(.hcops-nav-label-wrap):not(.hcops-nav-label-text){display:inline-flex!important}
 .hcops-sidebar-foot{display:grid!important;gap:5px!important}
 .hcops-sidebar-foot a{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:8px!important;padding:7px!important}
 .hcops-sidebar-foot span{display:inline!important}
 .hcops-main{min-width:0!important;padding-right:16px!important;padding-left:16px!important}
}
@media(min-width:781px) and (max-width:880px){
 .hcops-app{grid-template-columns:194px minmax(0,1fr)!important}
 .hcops-main{padding-right:10px!important;padding-left:10px!important}
 .hcops-topbar{margin-right:-10px!important;margin-left:-10px!important;padding-right:10px!important;padding-left:10px!important}
 .hcops-nav button .hcops-nav-label-text{font-size:9px!important}
}
@media(max-width:780px){
 .hcops-nav{display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;overflow-x:auto!important;overflow-y:hidden!important;max-height:none!important;min-height:0!important;scrollbar-width:none!important}
 .hcops-nav button{display:flex!important;flex:0 0 auto!important;justify-content:flex-start!important;width:auto!important;min-width:max-content!important}
 .hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:0 0 auto!important;width:auto!important;max-width:none!important;overflow:visible!important}
 .hcops-nav button .hcops-nav-label-text{display:inline-block!important;width:auto!important;max-width:none!important;overflow:visible!important;text-overflow:clip!important;white-space:nowrap!important}
 .hcops-nav button span:not(.hcops-nav-label-wrap):not(.hcops-nav-label-text){display:inline-flex!important}
}
#hc-agents-admin .hc-agents-workspace-nav{display:flex!important;flex-wrap:nowrap!important;align-items:center!important;max-width:100%!important;overflow-x:auto!important;overflow-y:hidden!important;scrollbar-width:thin!important}
#hc-agents-admin .hc-agents-workspace-nav a{flex:0 0 auto!important;white-space:nowrap!important}
@media(max-width:520px){#hc-agents-admin .hc-agents-workspace-nav{gap:6px!important;padding:6px!important}#hc-agents-admin .hc-agents-workspace-nav a{padding:9px 10px!important;font-size:10px!important}}
</style>
<style id="hcops-dashboard-insights-and-icon-alignment">
.hcops-overview-heading{align-items:flex-end!important}.hcops-overview-heading>div{min-width:0}
.hcops-chart-range{display:grid;gap:5px;min-width:150px;color:#758197;font-size:9px;font-weight:800}.hcops-chart-range select{min-width:150px;min-height:37px}
.hcops-dashboard-charts{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(250px,.85fr);gap:13px;margin:0 0 15px}.hcops-chart-card{min-width:0;overflow:hidden}.hcops-chart-card-volume{grid-row:span 2}.hcops-chart-card-priority{grid-column:2}
.hcops-chart-mark{display:grid;place-items:center;flex:0 0 31px;width:31px;height:31px;border-radius:9px;background:#f0efff;color:#5a50bb;font-size:12px}
.hcops-chart-visual{position:relative;min-width:0;min-height:198px}.hcops-volume-svg{display:block;width:100%;height:auto;min-height:190px;overflow:visible}
.hcops-chart-gridline{stroke:#e9edf3;stroke-width:1;stroke-dasharray:3 5}.hcops-chart-axis{fill:#919bad;font-size:10px;font-family:Inter,Arial,sans-serif}
.hcops-volume-line{fill:none;stroke-width:3;stroke-linecap:round;stroke-linejoin:round;vector-effect:non-scaling-stroke}.hcops-volume-line.is-helpcenter{stroke:#6259c8}.hcops-volume-line.is-hck{stroke:#309879;stroke-dasharray:7 4}
.hcops-chart-legend{display:flex;flex-wrap:wrap;gap:12px;margin-top:7px;color:#78859a;font-size:9px}.hcops-chart-legend span{display:inline-flex;align-items:center;gap:6px}.hcops-chart-legend i,.hcops-chart-key-row>i{display:inline-block;width:8px;height:8px;flex:0 0 8px;border-radius:50%;background:#5b51c7}.hcops-chart-legend i.is-hck{background:#309879}
.hcops-chart-volume-total{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:4px;padding-top:9px;border-top:1px solid #edf0f5;color:#8994a6;font-size:9px}.hcops-chart-volume-total strong{color:#2b3951;font-size:13px;font-variant-numeric:tabular-nums}
.hcops-donut-layout{display:flex;align-items:center;justify-content:center;gap:14px;min-height:172px}.hcops-donut{display:grid;place-items:center;width:132px;height:132px;flex:0 0 132px;border-radius:50%;position:relative}.hcops-donut:before{content:"";position:absolute;inset:23px;border-radius:50%;background:#fff}
.hcops-donut>span{position:relative;z-index:1;display:grid;justify-items:center;gap:2px}.hcops-donut>span strong{color:#2d3b52;font-size:19px;font-weight:850;font-variant-numeric:tabular-nums}.hcops-donut>span small{color:#929bad;font-size:8px;text-transform:uppercase;letter-spacing:.08em}
.hcops-chart-key{display:grid;gap:10px;min-width:0;flex:1}.hcops-chart-key-row{display:grid;grid-template-columns:9px minmax(0,1fr) auto auto;align-items:center;gap:6px;color:#778398;font-size:9px}.hcops-chart-key-row>i.is-actionable{background:#5b51c7}.hcops-chart-key-row>i.is-waiting{background:#d69b42}.hcops-chart-key-row>i.is-completed{background:#29956f}.hcops-chart-key-row strong{color:#344158;font-size:10px}.hcops-chart-key-row small{min-width:28px;color:#9aa4b3;text-align:right;font-size:8px}
.hcops-priority-bars{display:grid;gap:11px}.hcops-priority-row{display:grid;gap:6px}.hcops-priority-row>div:first-child{display:flex;align-items:center;justify-content:space-between;gap:10px;color:#6f7b91;font-size:9px}.hcops-priority-row>div:first-child strong{color:#344158;font-size:10px;font-variant-numeric:tabular-nums}.hcops-priority-track{display:block;height:7px;overflow:hidden;border-radius:99px;background:#eff2f6}.hcops-priority-track i{display:block;height:100%;min-width:0;border-radius:inherit}.hcops-priority-track i.is-urgent{background:#c94c54}.hcops-priority-track i.is-high{background:#d58a41}.hcops-priority-track i.is-normal{background:#6c63c6}.hcops-priority-track i.is-low{background:#6e9db7}
.hcops-agent-detail-tools{display:grid;grid-template-columns:minmax(200px,1fr) minmax(230px,.8fr);gap:10px;align-items:center}.hcops-agent-detail-search{position:relative;display:flex;align-items:center;min-width:0}.hcops-agent-detail-search>i{position:absolute;left:12px;color:#919bad;pointer-events:none}.hcops-agent-detail-search input{box-sizing:border-box;width:100%;min-width:0;min-height:39px;padding:8px 11px 8px 35px;border:1px solid #dfe5ee;border-radius:9px;background:#fff;color:#344158;font:550 11px Inter,sans-serif}.hcops-agent-detail-search input:focus{outline:0;border-color:#aaa4e5;box-shadow:0 0 0 3px #5146bd16}
.hcops-nav button{min-width:0}.hcops-nav button>i{display:grid;place-items:center;flex:0 0 18px;width:18px;height:18px;margin:0!important;line-height:1}
.hcops-workspace-tabs button,.hcops-history-tabs button,.hcops-analytics-tabs button{display:inline-flex;align-items:center;justify-content:center;gap:8px}.hcops-workspace-tabs button>i,.hcops-history-tabs button>i,.hcops-analytics-tabs button>i{display:inline-grid;place-items:center;flex:0 0 16px;width:16px;height:16px;margin:0!important;line-height:1}
.hcops-config-tab{align-items:center}.hcops-config-tab>i{display:grid;place-items:center;flex:0 0 31px;margin:0!important;line-height:1}.hcops-card-head h3>i,.hcops-page-heading h2>i{display:inline-grid;place-items:center;width:17px;height:17px;margin-right:7px;vertical-align:middle}
@media(max-width:1050px){.hcops-dashboard-charts{grid-template-columns:minmax(0,1fr) minmax(230px,.9fr)}.hcops-chart-card-volume{grid-row:auto}}
@media(max-width:780px){.hcops-overview-heading{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:10px!important}.hcops-chart-range,.hcops-chart-range select{width:100%;min-width:0}.hcops-dashboard-charts{grid-template-columns:minmax(0,1fr)}.hcops-chart-card-priority{grid-column:auto}.hcops-agent-detail-tools{grid-template-columns:minmax(0,1fr)}.hcops-donut-layout{justify-content:flex-start}}
@media(max-width:390px){.hcops-donut-layout{align-items:flex-start;flex-direction:column}.hcops-chart-key{width:100%}}
</style><style id="hcops-quick-reply-styles">
.hcops-quick-replies-guide{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(230px,.65fr);gap:16px;padding:17px;border:1px solid #e4e8f1;border-radius:14px;background:#fbfcff}
.hcops-quick-replies-guide strong{display:block;color:#26364f;font-size:13px}
.hcops-quick-replies-guide p,.hcops-quick-replies-toolbar p{margin:6px 0 0;color:#7b879a;font-size:10px;line-height:1.6}
.hcops-quick-replies-guide code,.hcops-quick-replies-toolbar code{padding:2px 5px;border-radius:5px;background:#f0efff;color:#554bb1;font-size:10px}
.hcops-quick-replies-guide-example{display:grid;justify-items:start;gap:5px;padding:12px 14px;border:1px solid #e4e5f4;border-radius:11px;background:#fff}
.hcops-quick-replies-guide-example small{color:#949db0;font-size:8px;font-weight:850;letter-spacing:.1em}
.hcops-quick-replies-guide-example span{color:#6f7b90;font-size:10px}
.hcops-quick-replies-guide-example>i{color:#a19ad7;font-size:11px}
.hcops-quick-replies-guide-example strong{padding:8px 12px;border:1px solid #d9e2ff;border-radius:10px 10px 3px 10px;background:#eaf0ff;color:#283e6c;font-size:12px}
.hcops-quick-replies-toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:20px 0 12px}
.hcops-quick-replies-toolbar h3{margin:0;color:#2c3b53;font-size:14px}
.hcops-quick-reply-rows{display:grid;gap:12px}
.hcops-quick-reply-row{padding:15px;border:1px solid #e5e9f1;border-radius:13px;background:#fff}
.hcops-quick-reply-row-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}
.hcops-quick-reply-row-head strong{color:#44536a;font-size:11px}
.hcops-quick-reply-remove{display:inline-flex;align-items:center;gap:6px;padding:6px 9px;border:1px solid #f0d9d9;border-radius:8px;background:#fff;color:#a34b4b;font-size:9px;font-weight:750;cursor:pointer}
.hcops-quick-reply-fields{display:grid;grid-template-columns:minmax(0,.7fr) minmax(0,1fr);gap:12px}
.hcops-quick-reply-row label{display:grid;gap:6px;color:#66748a;font-size:9px;font-weight:800}
.hcops-quick-reply-row input,.hcops-quick-reply-row textarea{width:100%;min-width:0;box-sizing:border-box;border:1px solid #dfe5ef;border-radius:8px;padding:9px 10px;background:#fff;color:#293951;font-family:inherit;font-size:11px;font-weight:500;line-height:1.45;outline:none}
.hcops-quick-reply-row input:focus,.hcops-quick-reply-row textarea:focus{border-color:#8d87e1;box-shadow:0 0 0 3px #665dc318}
.hcops-quick-reply-message-label{margin-top:12px}
.hcops-quick-reply-row textarea{resize:vertical;min-height:68px}
.hcops-quick-replies-savebar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:15px;padding:13px 0;border-top:1px solid #eceff4}
.hcops-quick-replies-savebar>span{color:#8792a4;font-size:10px;line-height:1.5}
.hcops-quick-replies-savebar button,.hcops-quick-replies-toolbar button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:36px;padding:8px 13px;border:1px solid #dce1ec;border-radius:9px;background:#fff;color:#44536a;font-size:10px;font-weight:800;cursor:pointer}
.hcops-quick-replies-savebar #hcopsQuickReplySave{border-color:#5a51c7;background:#5a51c7;color:#fff}
.hcops-quick-replies-savebar button:disabled{opacity:.6;cursor:wait}
@media(max-width:680px){.hcops-quick-replies-guide{grid-template-columns:minmax(0,1fr)}.hcops-quick-replies-toolbar,.hcops-quick-replies-savebar{align-items:stretch;flex-direction:column}.hcops-quick-reply-fields{grid-template-columns:minmax(0,1fr)}}

/* v0.1.49 — message-only quick reply library editor */
.hcops-quick-reply-row{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:7px!important;padding:10px!important;border-radius:10px!important;min-width:0}
.hcops-quick-reply-row-head{margin-bottom:0!important;min-width:0}
.hcops-quick-reply-row-head>strong{font-size:10px!important}
.hcops-quick-reply-row-actions{display:flex;align-items:center;gap:5px}
.hcops-quick-reply-row-actions button{display:inline-flex;align-items:center;gap:5px;min-height:28px;padding:4px 7px;border:1px solid #e2e6ef;border-radius:7px;background:#fff;color:#68748a;font-size:9px;font-weight:750;cursor:pointer}
.hcops-quick-reply-row-actions [data-qr-edit]:hover{border-color:#cbc7ef;background:#f7f6ff;color:#5146bd}
.hcops-quick-reply-remove{border-color:#f0d9d9!important;color:#a34b4b!important}
.hcops-quick-reply-row-actions{opacity:0;transition:opacity .15s ease}
.hcops-quick-reply-row:hover .hcops-quick-reply-row-actions,.hcops-quick-reply-row:focus-within .hcops-quick-reply-row-actions{opacity:1}
.hcops-quick-reply-preview{min-width:0;max-height:66px;overflow:auto;padding:8px 10px;border:1px solid #edf0f5;border-radius:8px;background:#fafbfe;color:#536179;font-size:11px;line-height:1.5;white-space:pre-wrap;overflow-wrap:anywhere}
.hcops-quick-reply-message-label{display:grid!important;gap:5px!important;margin-top:0!important;color:#66748a!important;font-size:9px!important;font-weight:800!important}
.hcops-quick-reply-row textarea{width:100%!important;min-height:58px!important;font-family:inherit!important;font-size:11px!important;line-height:1.5!important}
.hcops-quick-reply-row [hidden]{display:none!important}
@media(hover:none){.hcops-quick-reply-row-actions{opacity:1}}
.hcops-quick-replies-guide-example strong+span{margin-top:2px!important}
</style></head>
<body class="hc-admin-body hcops-body">
<div class="hcops-app" id="hc-support-command-center"
 data-initial-section="<?php echo esc_attr($hcops_initial_section); ?>"
 data-initial-subsection="<?php echo esc_attr($hcops_initial_subsection); ?>"
 data-ajax="<?php echo esc_url($ajax_url); ?>"
 data-nonce="<?php echo esc_attr($ops_nonce); ?>"
 data-hc-nonce="<?php echo esc_attr($hc_nonce); ?>"
 data-hck-nonce="<?php echo esc_attr($hck_nonce); ?>">
  <div class="hcops-global-toast" id="hcops-global-toast" role="status" aria-live="polite"></div>
  <button type="button" class="hcops-mobile-nav-backdrop" id="hcops-mobile-nav-backdrop" aria-label="Close navigation" hidden></button>
 <aside class="hcops-sidebar" id="hcops-sidebar" aria-label="Support Operations navigation">
  <div class="hcops-brand"><span class="hcops-brand-mark"><i class="fa-solid fa-headset"></i></span><span><strong>Support Command</strong><small>Unified operations</small></span><button type="button" class="hcops-mobile-sidebar-close" id="hcops-mobile-sidebar-close" aria-label="Close navigation"><i class="fa-solid fa-xmark"></i></button></div>
  <div class="hcops-nav-label">OVERVIEW & OPERATIONS</div>
  <nav class="hcops-nav" aria-label="Support Command Center">
   <a href="<?php echo esc_url(home_url('/support-operations/')); ?>" data-ops-tab="overview" class="<?php echo $hcops_initial_section === 'overview' ? 'is-active' : ''; ?>"><i class="fa-solid fa-gauge-high" title="Operational dashboard" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Operational dashboard</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/tickets/')); ?>" data-ops-tab="tickets" class="<?php echo $hcops_initial_section === 'tickets' ? 'is-active' : ''; ?>"><i class="fa-solid fa-ticket" title="Unified queue" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Unified queue</span></span><b class="hcops-nav-count" data-kpi="queue_total">—</b></a>
   <a href="<?php echo esc_url(home_url('/support-operations/workload/')); ?>" data-ops-tab="workload" class="<?php echo $hcops_initial_section === 'workload' ? 'is-active' : ''; ?>"><i class="fa-solid fa-scale-balanced" title="Workload &amp; assignment" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Workload & assignment</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/sla/')); ?>" data-ops-tab="sla" class="<?php echo $hcops_initial_section === 'sla' ? 'is-active' : ''; ?>"><i class="fa-solid fa-stopwatch" title="SLA monitoring" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">SLA monitoring</span></span></a>
   <div class="hcops-nav-label">TEAM MANAGEMENT</div>
   <a href="<?php echo esc_url(home_url('/support-operations/agents/')); ?>" data-ops-tab="agents" class="<?php echo $hcops_initial_section === 'agents' ? 'is-active' : ''; ?>"><i class="fa-solid fa-users-gear" title="Support agents" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Support agents</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/agent-details/')); ?>" data-ops-tab="agent-details" class="<?php echo $hcops_initial_section === 'agent-details' ? 'is-active' : ''; ?>"><i class="fa-solid fa-id-card-clip" title="Agent details" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Agent details</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/performance/')); ?>" data-ops-tab="performance" class="<?php echo $hcops_initial_section === 'performance' ? 'is-active' : ''; ?>"><i class="fa-solid fa-chart-line" title="Team analytics &amp; feedback" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Team analytics & feedback</span></span></a>
   <?php if (current_user_can('manage_options')): ?>
   <div class="hcops-nav-label">AI & KNOWLEDGE</div>
   <a href="<?php echo esc_url(home_url('/support-operations/bot/')); ?>" data-ops-tab="bot" class="<?php echo $hcops_initial_section === 'bot' ? 'is-active' : ''; ?>"><i class="fa-solid fa-robot" title="Bot customization" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Bot customization</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/indexing/')); ?>" data-ops-tab="indexing" class="<?php echo $hcops_initial_section === 'indexing' ? 'is-active' : ''; ?>"><i class="fa-solid fa-layer-group" title="Knowledge indexing" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Knowledge indexing</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/training/')); ?>" data-ops-tab="training" class="<?php echo $hcops_initial_section === 'training' ? 'is-active' : ''; ?>"><i class="fa-solid fa-graduation-cap" title="AI training" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">AI training</span></span></a>
   <a href="<?php echo esc_url(home_url('/support-operations/ai-analytics/')); ?>" data-ops-tab="ai-analytics" class="<?php echo $hcops_initial_section === 'ai-analytics' ? 'is-active' : ''; ?>"><i class="fa-solid fa-chart-pie" title="AI analytics &amp; feedback" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">AI analytics & feedback</span></span></a>
    <a href="<?php echo esc_url(home_url('/support-operations/kb-health/')); ?>" data-ops-tab="kb-health" class="<?php echo $hcops_initial_section === 'kb-health' ? 'is-active' : ''; ?>"><i class="fa-solid fa-heart-pulse" title="KB Health" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">KB Health</span></span></a>
   <?php endif; ?>
   <a href="<?php echo esc_url(home_url('/support-operations/history/')); ?>" data-ops-tab="history" class="<?php echo $hcops_initial_section === 'history' ? 'is-active' : ''; ?>"><i class="fa-solid fa-clock-rotate-left" title="Conversation history" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Conversation history</span></span></a>
   <div class="hcops-nav-label">PLATFORM SETTINGS</div>
   <?php if (current_user_can('manage_options')): ?><a href="<?php echo esc_url(home_url('/support-operations/configuration/')); ?>" data-ops-tab="configuration" class="<?php echo $hcops_initial_section === 'configuration' ? 'is-active' : ''; ?>"><i class="fa-solid fa-sliders" title="Configuration" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Configuration</span></span></a><?php endif; ?>
   <?php if (current_user_can('manage_options')): ?><a href="<?php echo esc_url(home_url('/support-operations/quick-replies/')); ?>" data-ops-tab="quick-replies" class="<?php echo $hcops_initial_section === 'quick-replies' ? 'is-active' : ''; ?>"><i class="fa-solid fa-wand-magic-sparkles" title="Quick replies" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Quick replies</span></span></a><a href="<?php echo esc_url(home_url('/support-operations/email-templates/')); ?>" data-ops-tab="email-templates" class="<?php echo $hcops_initial_section === 'email-templates' ? 'is-active' : ''; ?>"><i class="fa-solid fa-envelope-open-text" title="Email templates" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">Email templates</span></span></a><a href="<?php echo esc_url(home_url('/support-operations/general/')); ?>" data-ops-tab="general" class="<?php echo $hcops_initial_section === 'general' ? 'is-active' : ''; ?>"><i class="fa-solid fa-gear" title="General settings" aria-hidden="true"></i><span class="hcops-nav-label-wrap"><span class="hcops-nav-label-text">General settings</span></span></a><?php endif; ?>
  </nav>
  <div class="hcops-sidebar-foot">
   <a href="<?php echo esc_url(home_url('/helpcenter/admin/documentation/')); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-circle-info"></i><span>Documentation &amp; Guides</span></a>
   <a href="<?php echo esc_url(home_url('/helpcenter/admin/')); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-book-open"></i><span>HelpCenter Admin</span></a>
   <a href="<?php echo esc_url(home_url('/ticket/admin/')); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-ticket"></i><span>HCK Ticket Admin</span></a>
   <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>Help Center Homepage</span></a>
   <a href="<?php echo esc_url(wp_logout_url(home_url('/helpcenter/admin/'))); ?>"><i class="fa-solid fa-right-from-bracket"></i><span>Log out</span></a>
  </div>
 </aside>
 <main class="hcops-main">
  <header class="hcops-topbar">
   <button type="button" class="hcops-mobile-menu-toggle" id="hcops-mobile-menu-toggle" aria-label="Open navigation" aria-controls="hcops-sidebar" aria-expanded="false"><i class="fa-solid fa-bars" aria-hidden="true"></i><span>Menu</span></button>
   <div class="hcops-topbar-title"><div><h1>Support Command Center <?php if (class_exists("HC_Documentation")) echo HC_Documentation::help_icon("support-operations", "Support Overview guide"); ?></h1><p>One operational view for HelpCenter conversations and HCK tickets</p></div></div>
   <div class="hcops-topbar-actions"><span class="hcops-live-state"><i></i> Live workspace</span><button type="button" class="hcops-refresh" id="hcops-refresh"><i class="fa-solid fa-rotate"></i><span>Refresh data</span></button></div>
  </header>
  <div class="hcops-health-report" id="hcops-health-report" role="status" aria-live="polite" hidden></div>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'overview' ? ' is-active' : ''; ?>" id="hcops-overview-panel" data-ops-panel="overview"<?php echo $hcops_initial_section === 'overview' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading hcops-overview-heading"><div><h2>Operational intelligence</h2><p>Understand demand, backlog composition, priority pressure and team readiness across the two independent support systems.</p><small id="hcops-last-updated">Loading current metrics…</small></div><label class="hcops-chart-range">Reporting window<select class="hcops-select" id="hcops-overview-range"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="90">Last 90 days</option></select></label></div>
   <div class="hcops-kpis">
    <article class="hcops-kpi"><div class="hcops-kpi-head">Tickets in queue <span class="hcops-kpi-icon"><i class="fa-solid fa-ticket"></i></span></div><strong data-kpi="queue_total">—</strong><small>HelpCenter + HCK, kept separate</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#eef4ff;--kpi-icon-bg:#eef4ff;--kpi-icon:#416ca8"><div class="hcops-kpi-head">Active agents <span class="hcops-kpi-icon"><i class="fa-solid fa-user-check"></i></span></div><strong data-kpi="online_agents">—</strong><small><span data-kpi="assignable_agents">—</span> with free capacity</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#eaf7f0;--kpi-icon-bg:#eaf7f0;--kpi-icon:#20815d"><div class="hcops-kpi-head">Recent AI chats <span class="hcops-kpi-icon"><i class="fa-solid fa-robot"></i></span></div><strong data-kpi="active_ai_chats">—</strong><small>Updated in the last 10 minutes</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#fff5e6;--kpi-icon-bg:#fff5e6;--kpi-icon:#a66e19"><div class="hcops-kpi-head">SLA breached <span class="hcops-kpi-icon"><i class="fa-solid fa-stopwatch"></i></span></div><strong data-kpi="overdue">—</strong><small>HCK first-response / resolution</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#f2efff;--kpi-icon-bg:#f2efff;--kpi-icon:#655abd"><div class="hcops-kpi-head">Unassigned actionable work <span class="hcops-kpi-icon"><i class="fa-solid fa-inbox"></i></span></div><strong data-kpi="unassigned_actionable">—</strong><small>Open work that needs an agent</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#fff5e6;--kpi-icon-bg:#fff5e6;--kpi-icon:#a66e19"><div class="hcops-kpi-head">Waiting escalations <span class="hcops-kpi-icon"><i class="fa-solid fa-headset"></i></span></div><strong data-kpi="waiting_escalations">—</strong><small>Unassigned HelpCenter handoffs</small></article>
   </div>
   <section class="hcops-dashboard-charts" id="hcops-overview-charts" aria-label="Support demand analytics">
    <article class="hcops-card hcops-chart-card hcops-chart-card-volume">
     <div class="hcops-card-head"><div><h3>Incoming ticket volume</h3><p>New records created per day, split by product</p></div><span class="hcops-chart-mark"><i class="fa-solid fa-chart-line"></i></span></div>
     <div class="hcops-card-body"><div id="hcops-chart-volume" class="hcops-chart-visual"><div class="hcops-empty">Preparing volume trend…</div></div><div class="hcops-chart-legend"><span><i class="is-helpcenter"></i>HelpCenter</span><span><i class="is-hck"></i>HCK Tickets</span></div></div>
    </article>
    <article class="hcops-card hcops-chart-card">
     <div class="hcops-card-head"><div><h3>Current workload mix</h3><p>Actionable, waiting and completed records</p></div><span class="hcops-chart-mark"><i class="fa-solid fa-chart-pie"></i></span></div>
     <div class="hcops-card-body"><div class="hcops-donut-layout"><div id="hcops-chart-status" class="hcops-donut" role="img" aria-label="Ticket status distribution"><span><strong>—</strong><small>records</small></span></div><div id="hcops-chart-status-legend" class="hcops-chart-key"><div class="hcops-empty">Loading status distribution…</div></div></div></div>
    </article>
    <article class="hcops-card hcops-chart-card hcops-chart-card-priority">
     <div class="hcops-card-head"><div><h3>Priority pressure</h3><p>Open work by saved ticket priority</p></div><span class="hcops-chart-mark"><i class="fa-solid fa-bars-progress"></i></span></div>
     <div class="hcops-card-body"><div id="hcops-chart-priority" class="hcops-priority-bars"><div class="hcops-empty">Loading priority mix…</div></div></div>
    </article>
   </section>
   <div class="hcops-overview-grid">
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>HelpCenter live conversations <span class="hcops-source-count" data-kpi="hc_queue_total">—</span></h3><p>Current open and waiting conversations</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/tickets/')); ?>">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-mini-list" id="hcops-overview-hc"><div class="hcops-empty">Loading HelpCenter queue…</div></div></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>HCK tickets <span class="hcops-source-count" data-kpi="hck_queue_total">—</span></h3><p>Current open and awaiting-reply tickets</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/tickets/')); ?>">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-mini-list" id="hcops-overview-hck"><div class="hcops-empty">Loading HCK queue…</div></div></div></article>
   </div>
   <article class="hcops-card" id="hcops-active-agent-overview" style="margin-top:14px">
    <div class="hcops-card-head"><div><h3>Active agent overview</h3><p>Available-session duration, active workload, completed tickets and reply waits where the transcript records them.</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/agents/')); ?>">Manage agents <i class="fa-solid fa-arrow-right"></i></a></div>
    <div class="hcops-agent-performance" id="hcops-active-agent-grid"><div class="hcops-empty">Loading active agent details…</div></div>
   </article>
   <article class="hcops-card" id="hcops-workload-intelligence" style="margin-top:14px">
    <div class="hcops-card-head"><div><h3>Workload intelligence</h3><p>Live product-specific capacity headroom, routing readiness and actual queue age across both queues.</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/agents/')); ?>">Review agents <i class="fa-solid fa-arrow-right"></i></a></div>
    <div class="hcops-intelligence-grid">
     <div class="hcops-intel-stat"><small>HelpCenter active / capacity</small><strong id="hcops-intel-hc-load">—</strong><span id="hcops-intel-hc-utilisation">Conversation workload</span></div>
     <div class="hcops-intel-stat"><small>HCK active / capacity</small><strong id="hcops-intel-hck-load">—</strong><span id="hcops-intel-hck-utilisation">Ticket workload</span></div>
     <div class="hcops-intel-stat"><small>HelpCenter spare slots</small><strong data-kpi="hc_spare_capacity_slots">—</strong><span>Verified HelpCenter slots across ready agents</span></div>
     <div class="hcops-intel-stat"><small>HCK spare slots</small><strong data-kpi="hck_spare_capacity_slots">—</strong><span>Verified HCK slots across ready agents</span></div>
    </div>
    <div class="hcops-intelligence-queues" id="hcops-intelligence-queues">
     <div class="hcops-intel-queue"><strong>HelpCenter unassigned</strong><span>Loading current queue age…</span></div>
     <div class="hcops-intel-queue"><strong>HCK unassigned</strong><span>Loading current queue age…</span></div>
    </div>
      <div class="hcops-routing-explanation" id="hcops-routing-explanation">Checking product-specific capacity, shared availability and cooldown…</div>
   </article>

   <div class="hcops-overview-grid" style="margin-top:14px">
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Unassigned human escalations <span class="hcops-source-count" data-kpi="waiting_escalations">—</span></h3><p>Oldest HelpCenter handoffs first, with elapsed queue time</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/tickets/')); ?>">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-escalation-queue-list"><div class="hcops-empty">Loading human escalation queue…</div></div></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Recent chatbot activity <span class="hcops-source-count" data-kpi="active_ai_chats">—</span></h3><p>Active AI conversations updated within 10 minutes</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/configuration/ai/')); ?>">Conversation history <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-ai-session-list"><div class="hcops-empty">Loading recent chatbot activity…</div></div><p class="hcops-policy-note">Current visitor page path is not stored in existing AI session records, so it is not displayed or inferred here.</p></div></article>
   </div>
   <article class="hcops-card" style="margin-top:14px"><div class="hcops-card-head"><div><h3>HCK SLA breach monitoring <span class="hcops-source-count" data-kpi="overdue">—</span></h3><p>First-response and resolution deadlines from HCK's current SLA policy</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/sla/')); ?>">Manage SLA policy <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-sla-breach-list"><div class="hcops-empty">Checking HCK SLA deadlines…</div></div></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Assignment readiness</h3><p>Each queue checks its own active-work count and capacity limit.</p></div><a class="hcops-link" href="<?php echo esc_url(home_url('/support-operations/workload/')); ?>">Workload policy <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-callout"><i class="fa-solid fa-shield-halved"></i><span>Agent identity, availability, presence and cooldown are shared. HelpCenter conversations and HCK tickets have separate active-work limits and cannot consume each other’s capacity.</span></div></div></article>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'tickets' ? ' is-active' : ''; ?>" id="hcops-tickets-panel" data-ops-panel="tickets"<?php echo $hcops_initial_section === 'tickets' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading"><div><h2>Unified ticket queue</h2><p>Search and review both products in one place. Assignment is sent through each product’s existing guarded workflow.</p></div><div class="hcops-queue-heading-count"><span>Open queue <strong data-kpi="queue_total">—</strong></span><span id="hcops-ticket-count" class="hcops-badge">— tickets shown</span></div></div>
   <article class="hcops-card">
    <div class="hcops-ticket-toolbar">
     <div class="hcops-segment" id="hcops-product-switch" role="group" aria-label="Filter unified queue by product"><button type="button" data-product="all" class="is-active" aria-pressed="true">All queues</button><button type="button" data-product="helpcenter" aria-pressed="false">HelpCenter</button><button type="button" data-product="hck" aria-pressed="false">HCK tickets</button></div>
     <input class="hcops-input" type="search" id="hcops-ticket-search" placeholder="Search ticket, customer or agent…">
     <select class="hcops-select" id="hcops-ticket-status"><option value="">All statuses</option></select>
     <select class="hcops-select" id="hcops-ticket-priority"><option value="">All priorities</option><option value="urgent">Urgent</option><option value="high">High</option><option value="normal">Normal</option><option value="low">Low</option></select>
    </div>
    <div class="hcops-ticket-grid" id="hcops-ticket-list"><div class="hcops-empty">Loading support queues…</div></div>
   </article>
   <p class="hcops-footer-note">Ticket detail links open the existing authorized HelpCenter Agent Desk or HCK ticket detail view. Ticket records, transcripts and customer permissions are not copied or merged by this dashboard.</p>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'agents' ? ' is-active' : ''; ?>" id="hcops-agents-panel" data-ops-panel="agents"<?php echo $hcops_initial_section === 'agents' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading"><div><h2>Support agent administration</h2><p>Search, create, edit, set availability, force logout, send secure password-reset emails and remove agent accounts. HCK team workload remains visible here as a separate product view.</p></div></div>
   <?php if(current_user_can('manage_options')): ?>
   <div class="hcops-native-workspace-section"><div class="hcops-native-workspace-title"><h3>HelpCenter support agents</h3><p>Agent directory, account creation, availability, account access, force logout, workload eligibility and secure password-reset email.</p></div><?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/agents-manager.php')): include HC_PATH . 'admin/operations/agents-manager.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HelpCenter agent management could not load because its Operations module file is missing.</span></div><?php endif; ?></div>
   <?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Creating, editing, resetting and removing agent accounts is restricted to site administrators.</span></div><?php endif; ?>
   <?php if(current_user_can('manage_options') || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())): ?>
    <div class="hcops-native-workspace-section"><div class="hcops-native-workspace-title"><h3>HCK team workload</h3><p>HCK ticket throughput and HCK-specific capacity, with the existing supervisor-safe capacity editor.</p></div><?php if (defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/team-workload.php')): ?><script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script><?php include HCK_ADMIN . 'operations/team-workload.php'; ?><?php else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HCK team workload is unavailable because the HCK module did not load.</span></div><?php endif; ?></div>
   <?php endif; ?>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'agent-details' ? ' is-active' : ''; ?>" id="hcops-agent-details-panel" data-ops-panel="agent-details"<?php echo $hcops_initial_section === 'agent-details' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading"><div><h2>Agent details</h2><p>Operational profile across HelpCenter and HCK. Availability time is read from the agent availability-session ledger; response metrics are shown only where retained message timestamps support them.</p></div></div>
   <article class="hcops-card hcops-agent-detail-selector-card"><div class="hcops-card-head"><div><h3>Find a team member</h3><p>Search by agent name, work email, login ID or account ID. Select a result to inspect the operational profile.</p></div></div><div class="hcops-card-body"><div class="hcops-agent-detail-tools"><label class="hcops-agent-detail-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="hcops-agent-detail-search" placeholder="Search agents by name, email or login ID…" autocomplete="off"></label><select class="hcops-select" id="hcops-agent-detail-select" aria-label="Select support agent"><option value="">Loading agents…</option></select></div></div></article>
   <div id="hcops-agent-detail-view"><div class="hcops-empty">Choose an agent to view their operational details.</div></div>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'performance' ? ' is-active' : ''; ?>" id="hcops-performance-panel" data-ops-panel="performance"<?php echo $hcops_initial_section === 'performance' ? '' : ' hidden'; ?>>
   <nav class="hcops-analytics-tabs" role="tablist" aria-label="Analytics and feedback views">
    <a href="<?php echo esc_url(home_url('/support-operations/performance/team/')); ?>" class="is-active" data-analytics-view="team" aria-selected="true"><i class="fa-solid fa-chart-line"></i> Team performance</a>
    <a href="<?php echo esc_url(home_url('/support-operations/performance/hck-csat/')); ?>" data-analytics-view="hck-csat" aria-selected="false"><i class="fa-solid fa-star"></i> HCK satisfaction</a>
    <a href="<?php echo esc_url(home_url('/support-operations/ai-analytics/')); ?>" data-analytics-view="helpcenter-feedback" aria-selected="false"><i class="fa-solid fa-robot"></i> HelpCenter AI feedback</a>
   </nav>
   <div class="hcops-analytics-content<?php echo $hcops_initial_section === 'performance' && $hcops_initial_subsection === 'team' ? ' is-active' : ''; ?>" data-analytics-content="team"<?php echo $hcops_initial_section === 'performance' && $hcops_initial_subsection === 'team' ? '' : ' hidden'; ?>>
    <div class="hcops-page-heading"><div><h2>Team performance</h2><p>Compare separate HelpCenter and HCK workload, response performance and completed work across the combined team.</p></div><select class="hcops-select" id="hcops-performance-range"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="90">Last 90 days</option></select></div>
   <div class="hcops-kpis">
    <article class="hcops-kpi"><div class="hcops-kpi-head">Agents <span class="hcops-kpi-icon"><i class="fa-solid fa-users"></i></span></div><strong data-kpi="agent_count">—</strong><small>Eligible support staff</small></article>
     <article class="hcops-kpi" style="--kpi-glow:#eef4ff;--kpi-icon-bg:#eef4ff;--kpi-icon:#416ca8"><div class="hcops-kpi-head">HelpCenter active work <span class="hcops-kpi-icon"><i class="fa-solid fa-headset"></i></span></div><strong data-kpi="hc_active_workload">—</strong><small>Across HelpCenter conversations</small></article>
     <article class="hcops-kpi" style="--kpi-glow:#eaf7f0;--kpi-icon-bg:#eaf7f0;--kpi-icon:#20815d"><div class="hcops-kpi-head">HCK active work <span class="hcops-kpi-icon"><i class="fa-solid fa-ticket"></i></span></div><strong data-kpi="hck_active_workload">—</strong><small>Across actionable HCK tickets</small></article>
    <article class="hcops-kpi"><div class="hcops-kpi-head">Completed in period <span class="hcops-kpi-icon"><i class="fa-solid fa-circle-check"></i></span></div><strong data-kpi="completed">—</strong><small>Closed HelpCenter + resolved HCK</small></article>
   </div>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Agent workload & performance</h3><p>HelpCenter and HCK capacity are managed separately. Resolution and first-response signals are shown where recorded.</p></div></div><div class="hcops-agent-performance" id="hcops-performance-grid"><div class="hcops-empty">Loading agent performance…</div></div></article>
   <p class="hcops-footer-note">Average first-response time is calculated from HCK public replies with retained message timestamps. It is not inferred for agents or tickets that have no response record. Resolution totals combine HelpCenter closed / archived conversations with HCK resolved / closed tickets.</p>
  
   </div>
   <div class="hcops-analytics-content<?php echo $hcops_initial_section === 'performance' && $hcops_initial_subsection === 'hck-csat' ? ' is-active' : ''; ?>" data-analytics-content="hck-csat"<?php echo $hcops_initial_section === 'performance' && $hcops_initial_subsection === 'hck-csat' ? '' : ' hidden'; ?>>
    <div class="hcops-config-intro"><h2>Customer satisfaction & ticket feedback</h2><p>Recorded customer ratings, comments, resolution outcome and agent-level rating signals from HCK ticket history.</p></div>
    <?php if (function_exists('hck_phase2_admin_csat_page')): ?><script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script><?php hck_phase2_admin_csat_page(); ?><?php else: ?><div class="hcops-empty">HCK satisfaction reporting is available to administrators.</div><?php endif; ?>
   </div>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'workload' ? ' is-active' : ''; ?>" id="hcops-workload-panel" data-ops-panel="workload"<?php echo $hcops_initial_section === 'workload' ? '' : ' hidden'; ?>>
    <div class="hcops-config-intro"><h2>Workload & assignment</h2><p>HelpCenter conversations and HCK tickets use separate capacity limits. Agent identity, availability, presence and cooldown remain shared.</p></div>
   <div class="hcops-kpis">
     <article class="hcops-kpi"><div class="hcops-kpi-head">HelpCenter active work</div><strong data-kpi="hc_active_workload">—</strong><small>HelpCenter conversations only</small></article>
     <article class="hcops-kpi"><div class="hcops-kpi-head">HCK active work</div><strong data-kpi="hck_active_workload">—</strong><small>HCK tickets only</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#f2efff;--kpi-icon-bg:#f2efff;--kpi-icon:#655abd"><div class="hcops-kpi-head">Unassigned actionable work <span class="hcops-kpi-icon" aria-hidden="true"><i class="fa-solid fa-inbox"></i></span></div><strong data-kpi="unassigned">—</strong><small>Open work that needs an agent · both queues</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#eef4ff;--kpi-icon-bg:#eef4ff;--kpi-icon:#416ca8"><div class="hcops-kpi-head">Agents ready to receive <span class="hcops-kpi-icon"><i class="fa-solid fa-user-check"></i></span></div><strong data-kpi="assignable_agents">—</strong><small>At least one enabled queue; see product readiness below</small></article>
     <article class="hcops-kpi" style="--kpi-glow:#f2efff;--kpi-icon-bg:#f2efff;--kpi-icon:#655abd"><div class="hcops-kpi-head">HelpCenter spare slots <span class="hcops-kpi-icon"><i class="fa-solid fa-comments"></i></span></div><strong data-kpi="hc_spare_capacity_slots">—</strong><small>Verified slots across HelpCenter-ready agents</small></article>
     <article class="hcops-kpi" style="--kpi-glow:#fff5e6;--kpi-icon-bg:#fff5e6;--kpi-icon:#a66e19"><div class="hcops-kpi-head">HCK spare slots <span class="hcops-kpi-icon"><i class="fa-solid fa-ticket-simple"></i></span></div><strong data-kpi="hck_spare_capacity_slots">—</strong><small>Verified slots across HCK-ready agents</small></article>
   </div>
   <article class="hcops-card hcops-dispatch-diagnostics-card"><div class="hcops-card-head"><div><h3>Why tickets are still waiting</h3><p>Read-only snapshot of the next queued records, the product's routing eligibility and the current agent blockers. This does not trigger assignment.</p></div><span class="hcops-diagnostics-updated" id="hcops-diagnostics-updated"></span></div><div class="hcops-dispatch-diagnostics" id="hcops-dispatch-diagnostics"><div class="hcops-empty">Loading dispatch diagnostics…</div></div><p class="hcops-policy-note">Queue order follows each product's configured priority and queue-age rules. Agent readiness is a current snapshot, not proof that a past dispatcher run acquired its locks or completed a ticket write. HelpCenter exposes its last recorded dispatch summary; HCK does not yet persist an equivalent per-run trace.</p></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Queue timing & HelpCenter capacity defaults</h3><p>Control how long a human handoff waits, how soon agents can receive follow-up work and the default HelpCenter conversation capacity.</p></div></div><div class="hcops-card-body">
    <form class="hcops-policy-form" id="hcops-assignment-form">
     <div class="hcops-settings-grid">
      <div class="hcops-setting-card">
       <h3>HelpCenter human escalations</h3>
       <label class="hcops-setting-toggle"><input type="checkbox" id="hcops-helpcenter-auto-assign" <?php checked(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_auto_assign_enabled','0') : '1','1'); ?>> Automatically assign to available agents</label>
       <p>Off: new human escalations stay in the HelpCenter supervisor / agent queue for manual assignment. Existing owners are not changed.</p>
      </div>
      <div class="hcops-setting-card">
       <h3>HCK tickets</h3>
       <label class="hcops-setting-toggle"><input type="checkbox" id="hcops-hck-auto-assign" <?php checked(function_exists('hck_get_setting') ? hck_get_setting('hck_auto_assign_enabled','0') : '1','1'); ?>> Automatically assign new actionable tickets</label>
       <p>Off: new open tickets remain unassigned for manual routing. This setting does not disable HelpCenter escalation assignment.</p>
      </div>
      <div class="hcops-setting-card">
       <h3>Queue age escalation</h3>
       <label class="hcops-setting-toggle"><input type="checkbox" id="hcops-queue-aging-enabled" <?php checked(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_queue_aging_enabled','0') : '0','1'); ?>> Raise effective priority while unassigned</label>
       <label for="hcops-queue-aging-interval">Minutes per priority level</label>
       <input id="hcops-queue-aging-interval" type="number" min="1" max="1440" step="1" value="<?php echo esc_attr(max(1,min(1440,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_queue_aging_interval_minutes','30') : 30) ?: 30))); ?>" required>
       <p>Each full interval waiting promotes an unassigned ticket one level, up to Urgent. This changes routing order only; saved ticket priority is never overwritten.</p>
      </div>
      <div class="hcops-setting-card">
        <h3>Default HelpCenter conversation capacity</h3>
        <label for="hcops-default-capacity">Active HelpCenter conversations per agent</label>
       <input id="hcops-default-capacity" type="number" min="1" max="500" step="1" value="<?php echo esc_attr(max(1,min(500,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_default_workload_capacity','1') : 1) ?: 1))); ?>" required>
        <p>Used for new HelpCenter agent accounts and agents without an individual HelpCenter limit. HCK limits are managed separately in the HCK team workspace.</p>
      </div>
     </div>
      <div class="hcops-assignment-section-title"><h4>Dispatch and handoff controls</h4><p>Keep queue switches independent while each dispatcher checks its own product capacity.</p></div>
     <div class="hcops-assignment-tuning-grid"><div class="hcops-assignment-control-card"><label for="hcops-assignment-strategy">Agent distribution</label><select id="hcops-assignment-strategy">
      <option value="capacity_balanced" <?php selected(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload') : 'least_workload', 'capacity_balanced'); ?>>Balance by capacity usage (recommended)</option>
      <option value="capacity_performance" <?php selected(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload') : 'least_workload', 'capacity_performance'); ?>>Capacity balance + proven response speed</option>
      <option value="lowest_count" <?php selected(class_exists('HC_Core') && !in_array((string)HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload'), array('capacity_balanced','capacity_performance'), true) ? 'lowest_count' : 'capacity_balanced', 'lowest_count'); ?>>Lowest active count first (legacy)</option>
     </select><p>Ticket priority and queue age still decide which ticket is next. Capacity balance ranks utilization and active load first. The response-speed option is only a tie-breaker and requires at least five first-response samples per tied agent in the last 30 days; agents without enough history are not compared on response speed.</p></div>
     <div class="hcops-assignment-control-card"><label for="hcops-handoff-timeout-minutes">Human handoff wait (minutes)</label><input id="hcops-handoff-timeout-minutes" type="number" min="1" max="60" step="1" value="<?php echo esc_attr(max(1,min(60,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_handoff_timeout_minutes','5') : 5) ?: 5))); ?>" required></div>
     <div class="hcops-assignment-control-card"><label for="hcops-cooldown-minutes">Agent cooldown after closing (minutes)</label><input id="hcops-cooldown-minutes" type="number" min="0" max="240" step="1" value="<?php echo esc_attr(max(0,min(240,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7') : 7)))); ?>" required></div>
     </div>
     <div class="hcops-assignment-save-row"><span>Policy changes are validated before they are applied to the separate HelpCenter and HCK queues.</span><button type="submit" id="hcops-save-assignment">Save workload policy</button></div>
    </form>
    <p class="hcops-policy-note">Agent Available / Unavailable status and active-work capacity remain shared across both products. The default capacity applies only when an agent has no individual limit; saved personal limits are preserved. Human handoff wait controls how long an unassigned HelpCenter escalation remains in the queue before an HCK follow-up is created; an assigned or connected agent stops that fallback. Cooldown begins after an agent closes a HelpCenter human-support conversation. Each queue keeps priority-first, oldest-first ticket ordering. Capacity modes rank utilization and active load first; the optional response-speed tie-break is used only when both tied agents have at least five recent first-response samples. Agents without enough history are not compared on response speed. v0.1.37 migrates both queues to manual assignment once. You can independently enable HelpCenter or HCK automatic assignment here at any time.</p>
    <div class="hcops-toast" id="hcops-assignment-feedback" role="status"></div>
   </div></article>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'sla' ? ' is-active' : ''; ?>" id="hcops-sla-panel" data-ops-panel="sla"<?php echo $hcops_initial_section === 'sla' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>HCK SLA policies & breaches</h2><p>HCK first-response and resolution targets remain separate from HelpCenter human-handoff queue wait time. The live HCK breach list is also shown on the Operational Dashboard.</p></div>
   <?php if (current_user_can('manage_options')): ?>
    <?php if (defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'sla.php')): ?>
     <script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script>
     <?php include HCK_ADMIN . 'sla.php'; ?>
    <?php else: ?>
     <div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HCK SLA settings are unavailable because the HCK Ticket module or its SLA editor file did not load. Other HelpCenter operations remain available.</span></div>
    <?php endif; ?>
   <?php endif; ?>
  </section>

  <?php if (current_user_can('manage_options') && defined('HC_PATH')): ?>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'configuration' ? ' is-active' : ''; ?>" id="hcops-configuration-panel" data-ops-panel="configuration"<?php echo $hcops_initial_section === 'configuration' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Platform configuration</h2><p>Storage, infrastructure, realtime and AI provider/retrieval credentials live here. Bot appearance, indexing, training, AI analytics and conversation history have dedicated workspaces.</p></div>
   <div class="hcops-config-shell">
    <nav class="hcops-config-tabs" role="tablist" aria-label="Platform configuration modules">
     <a href="<?php echo esc_url(home_url('/support-operations/configuration/r2/')); ?>" class="hcops-config-tab is-active" role="tab" aria-selected="true" data-config-editor="r2" aria-controls="hcops-config-r2"><i class="fa-solid fa-database"></i><span>R2 file storage</span></a>
     <a href="<?php echo esc_url(home_url('/support-operations/configuration/cloudflare/')); ?>" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="cloudflare" aria-controls="hcops-config-cloudflare"><i class="fa-solid fa-cloud"></i><span>Cloudflare infrastructure</span></a>
     <a href="<?php echo esc_url(home_url('/support-operations/configuration/ai/')); ?>" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="ai" aria-controls="hcops-config-ai"><i class="fa-solid fa-brain"></i><span>AI providers & retrieval</span></a>
     <a href="<?php echo esc_url(home_url('/support-operations/configuration/ably/')); ?>" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="ably" aria-controls="hcops-config-ably"><i class="fa-solid fa-tower-broadcast"></i><span>Ably realtime</span></a>
     <a href="<?php echo esc_url(home_url('/support-operations/configuration/push/')); ?>" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="push" aria-controls="hcops-config-push"><i class="fa-solid fa-bell"></i><span>Push notifications</span></a>
    </nav>
    <div class="hcops-config-panels">
     <section class="hcops-config-content<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'r2' ? ' is-active' : ''; ?>" id="hcops-config-r2" data-config-panel="r2" role="tabpanel"<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'r2' ? '' : ' hidden'; ?>>
      <?php if (defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/config-r2-storage.php')): $hck_settings_section = 'r2-storage'; include HCK_ADMIN . 'operations/config-r2-storage.php'; else: ?>
       <div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HCK storage settings are unavailable because the HCK module did not load. HelpCenter AI and realtime settings remain available.</span></div>
      <?php endif; ?>
     </section>
     <section class="hcops-config-content<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'cloudflare' ? ' is-active' : ''; ?>" id="hcops-config-cloudflare" data-config-panel="cloudflare" role="tabpanel"<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'cloudflare' ? '' : ' hidden'; ?>>
      <?php if (defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/config-cloudflare.php')): $hck_settings_section = 'cloudflare'; include HCK_ADMIN . 'operations/config-cloudflare.php'; else: ?>
       <div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>Cloudflare settings are unavailable because the HCK module did not load.</span></div>
      <?php endif; ?>
     </section>
     <section class="hcops-config-content<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'ai' ? ' is-active' : ''; ?>" id="hcops-config-ai" data-config-panel="ai" role="tabpanel"<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'ai' ? '' : ' hidden'; ?>>
      <?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/config-ai-knowledgebase.php')): include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>AI provider and knowledge-base settings could not load because their module file is missing.</span></div><?php endif; ?>
     </section>
     <section class="hcops-config-content<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'ably' ? ' is-active' : ''; ?>" id="hcops-config-ably" data-config-panel="ably" role="tabpanel"<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'ably' ? '' : ' hidden'; ?>>
      <?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/config-ably.php')): include HC_PATH . 'admin/operations/config-ably.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>Ably settings could not load because their module file is missing.</span></div><?php endif; ?>
     </section>
     <section class="hcops-config-content<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'push' ? ' is-active' : ''; ?>" id="hcops-config-push" data-config-panel="push" role="tabpanel"<?php echo $hcops_initial_section === 'configuration' && $hcops_initial_subsection === 'push' ? '' : ' hidden'; ?>>
      <?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/web-push.php')): include HC_PATH . 'admin/web-push.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>Push notification controls could not load because the Web Push module file is missing.</span></div><?php endif; ?>
     </section>
    </div>
   </div>
   <p class="hcops-policy-note">HelpCenter and HCK keep their separate ticket/transcript stores. Ably remains realtime, WordPress/MySQL remains the live system of record, and Cloudflare remains the mirror/limited-read pilot. Saving credentials here does not enable a Cloudflare write cutover.</p>
 
  </section>
  <?php endif; ?>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'bot' ? ' is-active' : ''; ?>" id="hcops-bot-panel" data-ops-panel="bot"<?php echo $hcops_initial_section === 'bot' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Bot customization</h2><p>Customize visitor-facing assistant identity, welcome flow, appearance, launcher, message styles, prompts and handoff presentation. Provider credentials stay under Configuration.</p></div>
   <div class="hcops-ai-workspace" id="hcops-bot-content"><?php if (current_user_can('manage_options')): ?><div class="hcops-empty">Loading chatbot customization controls…</div><?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Bot Customization requires a site administrator account with the WordPress manage_options capability.</span></div><?php endif; ?></div>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'indexing' ? ' is-active' : ''; ?>" id="hcops-indexing-panel" data-ops-panel="indexing"<?php echo $hcops_initial_section === 'indexing' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Knowledge indexing</h2><p>Manage published-article selection, indexing controls, source registry and retrieval test quality. Pinecone credentials remain under Configuration.</p></div>
   <div class="hcops-ai-workspace" id="hcops-indexing-content"><?php if (current_user_can('manage_options')): ?><div class="hcops-empty">Loading indexing tools…</div><?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Knowledge indexing requires a site administrator account.</span></div><?php endif; ?></div>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'training' ? ' is-active' : ''; ?>" id="hcops-training-panel" data-ops-panel="training"<?php echo $hcops_initial_section === 'training' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Train AI</h2><p>Manage manually curated training material and custom knowledge separately from automatic HelpCenter article indexing.</p></div>
   <div class="hcops-ai-workspace" id="hcops-training-content"><?php if (current_user_can('manage_options')): ?><div class="hcops-empty">Loading AI training tools…</div><?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>AI training requires a site administrator account.</span></div><?php endif; ?></div>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'ai-analytics' ? ' is-active' : ''; ?>" id="hcops-ai-analytics-panel" data-ops-panel="ai-analytics"<?php echo $hcops_initial_section === 'ai-analytics' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>AI analytics & feedback</h2><p>Review visitor feedback, unanswered questions and available usage indicators from retained HelpCenter AI records.</p></div>
   <div class="hcops-ai-workspace" id="hcops-ai-analytics-content"><?php if (current_user_can('manage_options')): ?><div class="hcops-empty">Loading AI feedback and analytics…</div><?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>AI analytics and feedback require a site administrator account.</span></div><?php endif; ?></div>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'kb-health' ? ' is-active' : ''; ?>" id="hcops-kb-health-panel" data-ops-panel="kb-health"<?php echo $hcops_initial_section === 'kb-health' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>KB Health</h2><p>Monthly automated review of published HelpCenter articles. Potential contradictions are advisory and never modify published content.</p></div>
   <?php if (current_user_can('manage_options') && class_exists('HC_Production_Upgrades')): HC_Production_Upgrades::render_kb_health_panel(); else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>KB Health requires a site administrator account.</span></div><?php endif; ?>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'history' ? ' is-active' : ''; ?>" id="hcops-history-panel" data-ops-panel="history"<?php echo $hcops_initial_section === 'history' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Conversation history</h2><p>Review HelpCenter live support conversations and HCK tickets from one place. Their transcript storage, visibility rules and ticket workflows remain independent. AI chatbot history opens from the same workspace.</p></div>
   <nav class="hcops-history-tabs" role="tablist" aria-label="Conversation history sources">
    <a href="<?php echo esc_url(home_url('/support-operations/history/helpcenter/')); ?>" class="is-active" data-history-view="helpcenter" aria-selected="true"><i class="fa-solid fa-headset"></i> HelpCenter live conversations</a>
    <a href="<?php echo esc_url(home_url('/support-operations/history/hck/')); ?>" data-history-view="hck" aria-selected="false"><i class="fa-solid fa-ticket"></i> HCK ticket history</a>
    <a href="<?php echo esc_url(home_url('/support-operations/history/ai/')); ?>" data-history-view="ai" aria-selected="false"><i class="fa-solid fa-robot"></i> AI chatbot history</a>
   </nav>
   <div class="hcops-history-content<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'helpcenter' ? ' is-active' : ''; ?>" data-history-content="helpcenter"<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'helpcenter' ? '' : ' hidden'; ?>>
    <?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/history-helpcenter.php')): include HC_PATH . 'admin/operations/history-helpcenter.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HelpCenter conversation history could not load because its module file is missing.</span></div><?php endif; ?>
   </div>
   <div class="hcops-history-content<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'hck' ? ' is-active' : ''; ?>" data-history-content="hck"<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'hck' ? '' : ' hidden'; ?>>
    <div class="hcops-native-workspace-title"><h3>HCK ticket records</h3><p>Search and filter ticket history by customer, status, priority or assigned agent. Open a ticket to view its complete customer and internal transcript.</p></div>
    <?php if ((current_user_can('manage_options') || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())) && defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/history-hck.php')): ?><script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script><?php include HCK_ADMIN . 'operations/history-hck.php'; ?><?php else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HCK ticket history is unavailable because the HCK module or its history view file did not load.</span></div><?php endif; ?>
   </div>
   <div class="hcops-history-content<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'ai' ? ' is-active' : ''; ?>" data-history-content="ai"<?php echo $hcops_initial_section === 'history' && $hcops_initial_subsection === 'ai' ? '' : ' hidden'; ?>>
    <div class="hcops-native-workspace-title"><h3>AI chatbot conversations</h3><p>Search retained visitor sessions, inspect full visitor and assistant transcripts, review related chats and inspect recorded conversation attachments.</p></div>
    <div class="hcops-ai-workspace" id="hcops-ai-history-content"><div class="hcops-empty">Loading retained AI conversations…</div></div>
   </div>
  </section>

  <?php $hc_quick_reply_templates = class_exists('HC_Agent_Portal') ? HC_Agent_Portal::quick_reply_templates() : array(); ?>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'quick-replies' ? ' is-active' : ''; ?>" id="hcops-quick-replies-panel" data-ops-panel="quick-replies"<?php echo $hcops_initial_section === 'quick-replies' ? '' : ' hidden'; ?>>
   <div class="hcops-config-intro"><h2>Quick replies</h2><p>Add the reply text you want agents to reuse. As they type, the Agent Desk searches inside every saved message and shows matching suggestions. There are no trigger phrases or template names to maintain.</p></div>
   <?php if (current_user_can('manage_options')): ?>
   <div class="hcops-quick-replies-guide">
    <div><strong>Suggestions work as you type</strong><p>A single letter, word or part of a sentence can match any saved reply. For example, typing <code>refund</code> shows every saved message containing “refund”. Typing <code>Good</code> also shows separate morning, afternoon and evening greeting cards.</p></div>
    <div class="hcops-quick-replies-guide-example"><small>PERSONALIZATION</small><span>Saved reply</span><strong>Hi, {customer name}.</strong><span>Filled in the conversation</span><strong>Hi, Mohan.</strong></div>
   </div>
   <div class="hcops-quick-replies-toolbar"><div><h3>Saved replies</h3><p>Use <code>{customer name}</code> and <code>{agent name}</code> wherever a name should be filled automatically.</p></div><button type="button" id="hcopsQuickReplyAdd" class="hcops-button hcops-button-secondary"><i class="fa-solid fa-plus"></i> Add reply</button></div>
   <div id="hcopsQuickReplyRows" class="hcops-quick-reply-rows">
    <?php foreach ($hc_quick_reply_templates as $template): ?>
    <article class="hcops-quick-reply-row" data-quick-reply-row>
     <div class="hcops-quick-reply-row-head"><strong>Saved reply</strong><div class="hcops-quick-reply-row-actions"><button type="button" data-qr-edit aria-expanded="false"><i class="fa-regular fa-pen-to-square"></i> Edit</button><button type="button" data-qr-remove class="hcops-quick-reply-remove" aria-label="Remove reply"><i class="fa-solid fa-trash"></i><span>Delete</span></button></div></div>
     <div class="hcops-quick-reply-preview" data-qr-preview><?php echo esc_html($template['message'] ?? ''); ?></div>
     <label class="hcops-quick-reply-message-label" hidden><span>Reply message</span><textarea rows="2" maxlength="4000" data-qr-message placeholder="Hi, {customer name}."><?php echo esc_textarea($template['message'] ?? ''); ?></textarea></label>
    </article>
    <?php endforeach; ?>
   </div>
   <div class="hcops-quick-replies-savebar"><span id="hcopsQuickReplyStatus" role="status" aria-live="polite"><?php echo empty($hc_quick_reply_templates) ? 'No replies saved. Nothing will be suggested to agents.' : count($hc_quick_reply_templates) . ' replies ready for the Agent Desk.'; ?></span><button type="button" id="hcopsQuickReplySave" class="hcops-button hcops-button-primary"><i class="fa-solid fa-floppy-disk"></i> Save quick replies</button></div>
   <template id="hcopsQuickReplyRowTemplate">
    <article class="hcops-quick-reply-row is-editing" data-quick-reply-row>
     <div class="hcops-quick-reply-row-head"><strong>Saved reply</strong><div class="hcops-quick-reply-row-actions"><button type="button" data-qr-edit aria-expanded="true"><i class="fa-solid fa-check"></i> Done</button><button type="button" data-qr-remove class="hcops-quick-reply-remove" aria-label="Remove reply"><i class="fa-solid fa-trash"></i><span>Delete</span></button></div></div>
     <div class="hcops-quick-reply-preview" data-qr-preview hidden></div>
     <label class="hcops-quick-reply-message-label"><span>Reply message</span><textarea rows="2" maxlength="4000" data-qr-message placeholder="Hi, {customer name}."></textarea></label>
    </article>
   </template>
   <?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Quick reply editing is restricted to site administrators.</span></div><?php endif; ?>
  </section>

  <section class="hcops-panel<?php echo $hcops_initial_section === 'email-templates' ? ' is-active' : ''; ?>" id="hcops-email-templates-panel" data-ops-panel="email-templates"<?php echo $hcops_initial_section === 'email-templates' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading"><div><h2>Email templates</h2><p>Manage HCK Ticket and HelpCenter messages in one place. Existing placeholders, settings stores and delivery workflows remain connected.</p></div></div>
   <?php if (current_user_can('manage_options') && defined('HCK_ADMIN') && defined('HC_PATH') && is_file(HCK_ADMIN . 'operations/email-templates-hck.php')): ?>
    <?php include HCK_ADMIN . 'operations/email-templates-hck.php'; ?>
   <?php else: ?>
    <div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Email template editing requires a site administrator account and both support modules to be loaded.</span></div>
   <?php endif; ?>
  </section>
  <section class="hcops-panel<?php echo $hcops_initial_section === 'general' ? ' is-active' : ''; ?>" id="hcops-general-panel" data-ops-panel="general"<?php echo $hcops_initial_section === 'general' ? '' : ' hidden'; ?>>
   <div class="hcops-page-heading"><div><h2>General settings</h2><p>One workspace organised by how support operates, not by which product originally owned each option. HelpCenter and HCK retain their separate settings stores.</p></div></div>
   <?php if (current_user_can('manage_options')): ?>
   <div class="hcops-general-workspace" id="hcops-general-workspace">
    <nav class="hcops-general-nav" role="tablist" aria-label="General settings categories">
     <button type="button" class="is-active" data-general-view="experience" aria-selected="true"><i class="fa-solid fa-sliders"></i><span>Experience & identity</span></button>
     <button type="button" data-general-view="ticket-setup" aria-selected="false"><i class="fa-solid fa-ticket"></i><span>Ticket setup</span></button>
     <button type="button" data-general-view="automation" aria-selected="false"><i class="fa-solid fa-gears"></i><span>Automation & lifecycle</span></button>
     <button type="button" data-general-view="files" aria-selected="false"><i class="fa-solid fa-paperclip"></i><span>Files & attachments</span></button>
     <button type="button" data-general-view="notifications" aria-selected="false"><i class="fa-solid fa-bell"></i><span>Notifications</span></button>
    </nav>
    <div class="hcops-general-stage">
     <div id="hcops-general-status" aria-live="polite"></div>
     <section class="hcops-general-content is-active" data-general-content="experience"><header><h3>Experience & identity</h3><p>Set the customer-facing support identity and context available to agents.</p></header><div class="hcops-general-content-grid" data-general-target="experience"><div class="hcops-empty">Loading settings…</div></div></section>
     <section class="hcops-general-content" data-general-content="ticket-setup" hidden><header><h3>Ticket setup</h3><p>Manage ticket categories and identifiers customers and agents see.</p></header><div class="hcops-general-content-grid" data-general-target="ticket-setup"></div></section>
     <section class="hcops-general-content" data-general-content="automation" hidden><header><h3>Automation & lifecycle</h3><p>Control follow-up behaviour, reminders and ticket lifecycle automation.</p></header><div class="hcops-general-content-grid" data-general-target="automation"></div></section>
     <section class="hcops-general-content" data-general-content="files" hidden><header><h3>Files & attachments</h3><p>Configure conversation uploads and HCK ticket attachment limits in one workspace.</p></header><div class="hcops-general-content-grid" data-general-target="files"></div></section>
     <section class="hcops-general-content" data-general-content="notifications" hidden><header><h3>Notifications</h3><p>Configure shared agent sound and browser notification policy.</p></header><div class="hcops-general-content-grid" data-general-target="notifications"></div></section>
    </div>
   </div>
   <div class="hcops-general-savebar" id="hcops-general-actions"><span id="hcops-general-save-status" role="status" aria-live="polite">One action saves HelpCenter and HCK Ticket settings using their existing secure handlers.</span><button type="button" class="hcops-general-save-button" id="hcops-general-save-all"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Settings</button></div>
   <div class="hcops-general-source" id="hcops-general-source" hidden>
    <div id="hcops-general-hc-source"><?php if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/config-helpcenter-general.php')): include HC_PATH . 'admin/operations/config-helpcenter-general.php'; else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HelpCenter settings could not load because their module file is missing.</span></div><?php endif; ?></div>
    <div id="hcops-general-hck-source"><?php if (defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/config-hck-general.php')): ?><script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script><?php include HCK_ADMIN . 'operations/config-hck-general.php'; ?><?php else: ?><div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>HCK settings are unavailable because the HCK module did not load.</span></div><?php endif; ?></div>
   </div>
   <?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>General configuration is restricted to site administrators.</span></div><?php endif; ?>
  </section>
<script id="hcops-general-settings-unified-v0272">
(function(){
 'use strict';
 var workspace=document.getElementById('hcops-general-workspace'),source=document.getElementById('hcops-general-source');if(!workspace||!source)return;
 function setOwner(node,id){node.querySelectorAll('input,select,textarea,button').forEach(function(control){control.setAttribute('form',id);});}
 function move(id,key,owner,form){var node=document.getElementById(id),target=workspace.querySelector('[data-general-target="'+key+'"]');if(!node||!target)return;var card=document.createElement('article');card.className='hcops-general-setting-card';var meta=document.createElement('div');meta.className='hcops-general-setting-owner';meta.textContent=owner;card.appendChild(meta);setOwner(node,form);card.appendChild(node);target.appendChild(card);}
 var hcs=document.getElementById('hcops-general-hc-source'),hcks=document.getElementById('hcops-general-hck-source');
 var hcForm=hcs&&hcs.querySelector('#hcSettingsForm'),hckForm=hcks&&hcks.querySelector('#hckSettingsForm');
 if(!hcForm||!hckForm){var status=document.getElementById('hcops-general-status');if(status)status.textContent='One or more settings modules could not be loaded. Check the PHP error log and confirm both support modules are enabled.';return;}
 [['support-context','experience','HelpCenter','hcSettingsForm'],['hck-setting-general','experience','HCK Ticket','hckSettingsForm'],['hck-setting-categories','ticket-setup','HCK Ticket','hckSettingsForm'],['hck-setting-identity','ticket-setup','HCK Ticket','hckSettingsForm'],['support-followup','automation','HelpCenter','hcSettingsForm'],['hck-setting-automation','automation','HCK Ticket','hckSettingsForm'],['support-media','files','HelpCenter','hcSettingsForm'],['support-attachments','files','HelpCenter','hcSettingsForm'],['hck-setting-attachments','files','HCK Ticket','hckSettingsForm'],['support-notifications','notifications','HelpCenter','hcSettingsForm']].forEach(function(r){move(r[0],r[1],r[2],r[3]);});
 var cleanup=document.getElementById('hck-setting-cleanup'),fileTarget=workspace.querySelector('[data-general-target="files"]');if(cleanup&&fileTarget){var cc=document.createElement('article');cc.className='hcops-general-setting-card';var cm=document.createElement('div');cm.className='hcops-general-setting-owner';cm.textContent='HCK Ticket';cc.appendChild(cm);cc.appendChild(cleanup);fileTarget.appendChild(cc);}
 var dock=document.getElementById('hcops-general-actions'),saveAll=document.getElementById('hcops-general-save-all'),saveStatus=document.getElementById('hcops-general-save-status');
 var hcSubmit=hcForm.querySelector('#hcSettingsSaveBtn')||hcForm.querySelector('button[type="submit"]');
 var hckSubmit=hckForm.querySelector('button[type="submit"]');
 var hcActions=hcForm.querySelector('.hc-support-save-dock'),hckActions=hckForm.querySelector('.hck-admin-form-actions');
 if(hcSubmit){hcSubmit.type='submit';hcSubmit.setAttribute('form','hcSettingsForm');hcSubmit.classList.add('hcops-internal-save-trigger');}
 if(hckSubmit){hckSubmit.type='submit';hckSubmit.setAttribute('form','hckSettingsForm');hckSubmit.classList.add('hcops-internal-save-trigger');}
 if(hcActions){hcActions.hidden=true;hcActions.setAttribute('aria-hidden','true');}
 if(hckActions){hckActions.hidden=true;hckActions.setAttribute('aria-hidden','true');}
 if(saveAll&&hcSubmit&&hckSubmit){
  var saving=false,saveTimeout=0,received={helpcenter:false,hck:false},failed=[];
  function finishSave(){
   if(!received.helpcenter||!received.hck)return;
   saving=false;window.clearTimeout(saveTimeout);
   hcForm.removeEventListener('hcops:settings-save-result',onSaveResult);
   hckForm.removeEventListener('hcops:settings-save-result',onSaveResult);
   saveAll.disabled=false;saveAll.innerHTML='<i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Settings';
   if(failed.length){var errorText=failed.join(' ');if(saveStatus)saveStatus.textContent='Some settings were not saved: '+errorText;saveStatus.classList.add('is-error');}
   else{if(saveStatus)saveStatus.textContent='All HelpCenter and HCK Ticket settings were saved successfully.';saveStatus.classList.remove('is-error');}
  }
  function onSaveResult(event){
   var detail=event.detail||{},system=detail.system;
   if(system!=='helpcenter'&&system!=='hck')return;
   if(received[system])return;
   received[system]=true;
   if(!detail.success)failed.push((system==='helpcenter'?'HelpCenter: ':'HCK Ticket: ')+(detail.message||'Save failed.'));
   if(detail.success&&saveStatus)saveStatus.textContent=(system==='helpcenter'?'HelpCenter saved. ':'HCK Ticket saved. ')+(received.helpcenter&&received.hck?'':'Waiting for the other settings handler…');
   finishSave();
  }
  saveAll.addEventListener('click',function(){
   if(saving)return;
   if(!hcForm.reportValidity()||!hckForm.reportValidity())return;
   saving=true;received={helpcenter:false,hck:false};failed=[];
   saveAll.disabled=true;saveAll.innerHTML='<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Saving…';
   if(saveStatus){saveStatus.textContent='Saving HelpCenter and HCK Ticket settings…';saveStatus.classList.remove('is-error');}
   hcForm.addEventListener('hcops:settings-save-result',onSaveResult);
   hckForm.addEventListener('hcops:settings-save-result',onSaveResult);
   saveTimeout=window.setTimeout(function(){
    if(!saving)return;
    failed.push('A settings handler did not return a result. Check the network request and try again.');
    received.helpcenter=true;received.hck=true;finishSave();
   },30000);
   try{hcForm.requestSubmit(hcSubmit);hckForm.requestSubmit(hckSubmit);}
   catch(error){failed.push(error&&error.message?error.message:'Could not start both settings saves.');received.helpcenter=true;received.hck=true;finishSave();}
  });
 }else if(saveAll){saveAll.disabled=true;saveAll.title='Both settings forms must be available to save all settings.';if(saveStatus)saveStatus.textContent='Both HelpCenter and HCK Ticket settings forms must load before settings can be saved.';}
 var buttons=Array.prototype.slice.call(workspace.querySelectorAll('[data-general-view]')),panels=Array.prototype.slice.call(workspace.querySelectorAll('[data-general-content]'));
 function activate(key){if(!panels.some(function(p){return p.dataset.generalContent===key;}))key='experience';buttons.forEach(function(b){var on=b.dataset.generalView===key;b.classList.toggle('is-active',on);b.setAttribute('aria-selected',on?'true':'false');});panels.forEach(function(p){var on=p.dataset.generalContent===key;p.hidden=!on;p.classList.toggle('is-active',on);});}
 buttons.forEach(function(b){b.addEventListener('click',function(){activate(b.dataset.generalView);});});
 workspace.querySelectorAll('[data-general-target]').forEach(function(t){var empty=t.querySelector('.hcops-empty');if(empty)empty.remove();});activate('experience');source.hidden=true;
})();
</script>
  <p class="hcops-footer-note">Support Command Center · Existing MySQL records remain the live source of truth. Ably remains the realtime transport. Cloudflare remains the mirror / limited-read pilot.</p>
 </main>
</div>
<script>
(function(){
 'use strict';
 var root=document.getElementById('hc-support-command-center');if(!root)return;
 var ajax=root.dataset.ajax,opsNonce=root.dataset.nonce,hcNonce=root.dataset.hcNonce,hckNonce=root.dataset.hckNonce;
 var snapshot=null,product='all',range=30,assignmentPolicyDirty=false,agentDetailsSelectedId=0;
 var names={overview:'Operational dashboard',tickets:'Unified queue',agents:'Support agents','agent-details':'Agent details',workload:'Workload & assignment',performance:'Team analytics & feedback',sla:'SLA monitoring',configuration:'Configuration',bot:'Bot customization',indexing:'Knowledge indexing',training:'AI training','ai-analytics':'AI analytics & feedback','kb-health':'KB Health',history:'Conversation history','quick-replies':'Quick replies','email-templates':'Email templates',general:'General settings'};
 function esc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
 function fmt(v){return Number(v||0).toLocaleString()}
 function ago(v){if(!v)return '—';var d=new Date(String(v).replace(' ','T'));if(isNaN(d.getTime()))return esc(v);return d.toLocaleString()}
 var panelIds={
  overview:'hcops-overview-panel',
  tickets:'hcops-tickets-panel',
  agents:'hcops-agents-panel',
  'agent-details':'hcops-agent-details-panel',
  workload:'hcops-workload-panel',
  performance:'hcops-performance-panel',
  sla:'hcops-sla-panel',
  configuration:'hcops-configuration-panel',
  bot:'hcops-bot-panel',
  indexing:'hcops-indexing-panel',
  training:'hcops-training-panel',
  'ai-analytics':'hcops-ai-analytics-panel',
  'kb-health':'hcops-kb-health-panel',
  history:'hcops-history-panel',
  'quick-replies':'hcops-quick-replies-panel',
  'email-templates':'hcops-email-templates-panel',
  general:'hcops-general-panel'
 };
 function ensurePanelsInRoot(){
  var main=root.querySelector('.hcops-main');
  if(!main)return;
  Object.keys(names).forEach(function(key){
   var selector='[data-ops-panel="'+key+'"]';
   var panel=root.querySelector(selector);
   if(!panel&&panelIds[key])panel=document.getElementById(panelIds[key]);
   if(!panel)panel=document.querySelector(selector);
   if(!panel)return;
   // Keep each workspace as a direct child of the main area, even if an include
   // or browser HTML repair has detached or nested it elsewhere in the document.
   if(panel.parentElement!==main){
    var footer=main.querySelector('.hcops-footer-note');
    if(footer&&footer.parentElement===main)main.insertBefore(panel,footer);
    else main.appendChild(panel);
   }
   if(panel.getAttribute('data-ops-panel')!==key)panel.setAttribute('data-ops-panel',key);
   if(!panel.classList.contains('hcops-panel'))panel.classList.add('hcops-panel');
  });
 }
 function setTab(key,write){
  if(!names[key])key='overview';
  ensurePanelsInRoot();
  var target=root.querySelector('[data-ops-panel="'+key+'"]');
  if(!target){
   showOpsToast('The "'+names[key]+'" workspace panel is missing from the page. The current panel was left open.','error');
   return;
  }
  root.querySelectorAll('[data-ops-panel]').forEach(function(panel){
   var active=panel===target;
   panel.hidden=!active;
   panel.setAttribute('aria-hidden',active?'false':'true');
   panel.classList.toggle('is-active',active);
   // Inline important display wins over stale theme/admin CSS that could hide
   // a selected workspace or leave a previously selected workspace visible.
   if(panel.style&&typeof panel.style.setProperty==='function'){
    panel.style.setProperty('display',active?'block':'none','important');
   }
  });
  root.querySelectorAll('[data-ops-tab]').forEach(function(button){
   var active=button.dataset.opsTab===key;
   button.classList.toggle('is-active',active);
   if(active)button.setAttribute('aria-current','page');else button.removeAttribute('aria-current');
   if(active&&window.matchMedia&&window.matchMedia('(max-width:780px)').matches&&typeof button.scrollIntoView==='function'){
    button.scrollIntoView({block:'nearest',inline:'nearest',behavior:'smooth'});
   }
  });
  var title=root.querySelector('.hcops-topbar-title h1');
  if(title)title.textContent='Support Command Center · '+names[key];
 }
 // Recover the complete workspace before binding navigation; setTab repeats
 // this repair in case an optional module later detaches a panel.
 ensurePanelsInRoot();
 var kbHealthButton=document.getElementById('hcKbHealthRunNow');
 if(kbHealthButton)kbHealthButton.addEventListener('click',function(){
  var status=document.getElementById('hcKbHealthRunStatus'),fd=new FormData();
  fd.append('action','hc_kb_health_run_now');fd.append('nonce',root.dataset.hcNonce||'');
  kbHealthButton.disabled=true;if(status)status.textContent='Queueing scan…';
  fetch(root.dataset.ajax,{method:'POST',credentials:'same-origin',body:fd}).then(function(response){return response.json()}).then(function(result){
   if(!result||!result.success)throw new Error(result&&result.data&&result.data.message||'Could not queue KB Health scan');
   if(status)status.textContent=result.data.message||'Scan queued.';
   showOpsToast(result.data.message||'KB Health scan queued.','success');
  }).catch(function(error){if(status)status.textContent=error.message||'Scan could not be queued.';showOpsToast(error.message||'Scan could not be queued.','error')}).finally(function(){kbHealthButton.disabled=false});
 });
 var mobileMenuToggle=document.getElementById('hcops-mobile-menu-toggle'),mobileSidebar=document.getElementById('hcops-sidebar'),mobileBackdrop=document.getElementById('hcops-mobile-nav-backdrop'),mobileClose=document.getElementById('hcops-mobile-sidebar-close'),mobileMenuOpen=false;
 function setMobileMenu(open,restoreFocus){
  if(!mobileMenuToggle||!mobileSidebar||!mobileBackdrop)return;
  var isMobile=window.matchMedia&&window.matchMedia('(max-width:780px)').matches;
  if(!isMobile)open=false;
  mobileMenuOpen=!!open;mobileSidebar.classList.toggle('is-open',mobileMenuOpen);
  mobileSidebar.setAttribute('aria-hidden',isMobile&&!mobileMenuOpen?'true':'false');
  mobileBackdrop.hidden=!mobileMenuOpen;
  mobileMenuToggle.setAttribute('aria-expanded',mobileMenuOpen?'true':'false');
  mobileMenuToggle.setAttribute('aria-label',mobileMenuOpen?'Close navigation':'Open navigation');
  mobileMenuToggle.innerHTML=mobileMenuOpen?'<i class="fa-solid fa-xmark" aria-hidden="true"></i><span>Close</span>':'<i class="fa-solid fa-bars" aria-hidden="true"></i><span>Menu</span>';
  document.body.classList.toggle('hcops-nav-open',mobileMenuOpen);
  if(mobileMenuOpen){var first=mobileSidebar.querySelector('[data-ops-tab]:not([disabled])');if(first)first.focus();}
  else if(restoreFocus&&isMobile)mobileMenuToggle.focus();
 }
 if(mobileMenuToggle)mobileMenuToggle.addEventListener('click',function(){setMobileMenu(!mobileMenuOpen,false)});
 if(mobileBackdrop)mobileBackdrop.addEventListener('click',function(){setMobileMenu(false,true)});
 if(mobileClose)mobileClose.addEventListener('click',function(){setMobileMenu(false,true)});
 if(mobileSidebar)mobileSidebar.addEventListener('click',function(event){if(event.target.closest('[data-ops-tab],.hcops-sidebar-foot a'))setMobileMenu(false,true)});
 window.addEventListener('resize',function(){if(!window.matchMedia('(max-width:780px)').matches)setMobileMenu(false,false);else if(!mobileMenuOpen&&mobileSidebar)mobileSidebar.setAttribute('aria-hidden','true')},{passive:true});
 document.addEventListener('keydown',function(event){
  if(!mobileMenuOpen)return;
  if(event.key==='Escape'){event.preventDefault();setMobileMenu(false,true);return;}
  if(event.key==='Tab'&&mobileSidebar){
   var focusable=Array.prototype.slice.call(mobileSidebar.querySelectorAll('button:not([disabled]),a[href],[tabindex]:not([tabindex="-1"])')).filter(function(el){return el.offsetWidth||el.offsetHeight||el.getClientRects().length});
   if(!focusable.length)return;var first=focusable[0],last=focusable[focusable.length-1];
   if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
   else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
  }
 });
 if(mobileSidebar&&window.matchMedia&&window.matchMedia('(max-width:780px)').matches)mobileSidebar.setAttribute('aria-hidden','true');
 function setNestedView(buttonSelector,panelSelector,buttonAttr,panelAttr,key){
  if(!key)return;
  var buttons=Array.prototype.slice.call(root.querySelectorAll(buttonSelector));
  var panels=Array.prototype.slice.call(root.querySelectorAll(panelSelector));
  buttons.forEach(function(button){
   var active=button.getAttribute(buttonAttr)===key;
   button.classList.toggle('is-active',active);
   if(active)button.setAttribute('aria-current','page');else button.removeAttribute('aria-current');
  });
  panels.forEach(function(panel){
   var active=panel.getAttribute(panelAttr)===key;
   panel.hidden=!active;
   panel.classList.toggle('is-active',active);
   if(panel.style&&typeof panel.style.setProperty==='function')panel.style.setProperty('display',active?'block':'none','important');
  });
 }
 var initial=root.dataset.initialSection||'overview';
 var initialSubsection=root.dataset.initialSubsection||'';
 // Earlier releases emitted this obsolete AI-tab fragment on General Settings links.
 // Strip only that known legacy fragment; all current navigation uses clean routes.
 if(/#hc-ai-tab-[a-z0-9_-]+$/i.test(String(window.location.href||''))&&window.history&&window.history.replaceState){
  window.history.replaceState(null,document.title,window.location.pathname+window.location.search);
 }
 setTab(names[initial]?initial:'overview',false);
 if(initial==='performance')setNestedView('[data-analytics-view]','[data-analytics-content]','data-analytics-view','data-analytics-content',initialSubsection||'team');
 if(initial==='history')setNestedView('[data-history-view]','[data-history-content]','data-history-view','data-history-content',initialSubsection||'helpcenter');
 var configButtons=Array.prototype.slice.call(root.querySelectorAll('[data-config-editor]'));
 var configPanels=Array.prototype.slice.call(root.querySelectorAll('[data-config-panel]'));
 function chooseConfigEditor(button,writeHash){
  if(!button)return;
  var key=button.getAttribute('data-config-editor');
  configButtons.forEach(function(item){
   var active=item===button;
   item.classList.toggle('is-active',active);
   item.setAttribute('aria-selected',active?'true':'false');
   item.setAttribute('tabindex',active?'0':'-1');
  });
  configPanels.forEach(function(panel){
   var active=panel.getAttribute('data-config-panel')===key;
   panel.hidden=!active;
   panel.setAttribute('aria-hidden',active?'false':'true');
   panel.classList.toggle('is-active',active);
   if(panel.style&&typeof panel.style.setProperty==='function'){
    panel.style.setProperty('display',active?'block':'none','important');
   }
  });
  if(key==='ai'){var providers=root.querySelector('#hc-ai-panel-knowledge');if(providers){providers.hidden=false;providers.classList.add('is-active');var providerTab=root.querySelector('[data-hc-tab="knowledge"]');if(providerTab)providerTab.click();}}
 }
 function initialConfigKey(){
  return ['r2','cloudflare','ai','ably','push'].indexOf(initialSubsection)!==-1?initialSubsection:'r2';
 }
 if(configButtons.length){
  var initialConfig=initialConfigKey();
  var initialButton=configButtons.find(function(button){return button.getAttribute('data-config-editor')===initialConfig})||configButtons[0];
  chooseConfigEditor(initialButton,false);
 }

 function showOpsToast(message,type){var el=document.getElementById('hcops-global-toast');if(!el)return;el.textContent=String(message||'Support Operation request failed.');var state=type==='success'?'is-success':(type==='warning'?'is-warning':'is-error');el.className='hcops-global-toast is-visible '+state;el.setAttribute('role',type==='error'?'alert':'status');window.clearTimeout(el._hideTimer);el._hideTimer=window.setTimeout(function(){el.classList.remove('is-visible')},6500)}
 window.hcOpsToast=showOpsToast;
 function renderSourceHealth(health){
  var host=document.getElementById('hcops-health-report');if(!host)return;
  var warnings=health&&Array.isArray(health.warnings)?health.warnings:[];
  if(!warnings.length){host.hidden=true;host.textContent='';return;}
  host.hidden=false;
  host.innerHTML='<strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Some support data sources need attention</strong><ul>'+warnings.map(function(item){return '<li>'+esc(item)+'</li>'}).join('')+'</ul>';
  if(!renderSourceHealth.warned){renderSourceHealth.warned=true;showOpsToast(warnings.join(' '),'warning');}
 }
 function req(action,data,nonce){var p=new URLSearchParams();p.set('action',action);p.set('nonce',nonce||opsNonce);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k].forEach(function(v){p.append(k+'[]',v)});else p.set(k,data[k])});return fetch(ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:p.toString()}).then(function(response){return response.text().then(function(raw){var payload;try{payload=JSON.parse(raw)}catch(e){throw new Error('Support Operation returned an invalid response (HTTP '+response.status+'). Check the WordPress/PHP error log.')}if(!response.ok)throw new Error(payload&&payload.data&&payload.data.message||'Support Operation request failed (HTTP '+response.status+').');if(!payload||!payload.success)throw new Error(payload&&payload.data&&payload.data.message||'Support Operation request failed.');return payload.data})})}
 function statusLabel(s){return String(s||'').replace(/_/g,' ').replace(/\b\w/g,function(c){return c.toUpperCase()})}
 
 var quickReplyRows=document.getElementById('hcopsQuickReplyRows');
 var quickReplyStatus=document.getElementById('hcopsQuickReplyStatus');
 var quickReplyAdd=document.getElementById('hcopsQuickReplyAdd');
 var quickReplySave=document.getElementById('hcopsQuickReplySave');
 var quickReplyTemplate=document.getElementById('hcopsQuickReplyRowTemplate');
 function quickReplyAddRow(message){
   if(quickReplyRows&&quickReplyRows.querySelectorAll('[data-quick-reply-row]').length>=40){
    showOpsToast('You can save up to 40 quick replies. Remove one before adding another.','warning');
    return false;
   }
   if(!quickReplyRows||!quickReplyTemplate||!quickReplyTemplate.content.firstElementChild){
    showOpsToast('Quick reply editor is incomplete. Refresh the page and try again.','error');
    return false;
   }
   var row=quickReplyTemplate.content.firstElementChild.cloneNode(true);
   var field=row.querySelector('[data-qr-message]'),preview=row.querySelector('[data-qr-preview]'),label=row.querySelector('.hcops-quick-reply-message-label');
   if(!field){showOpsToast('The quick reply template is missing its message field.','error');return false;}
   field.value=message||'';
   row.classList.add('is-editing');
   if(label)label.hidden=false;
   if(preview)preview.hidden=true;
   quickReplyRows.appendChild(row);
   field.focus();
   return true;
  }
  quickReplyAdd?.addEventListener('click',function(){quickReplyAddRow('');});
  quickReplyRows?.addEventListener('click',function(event){
   var editButton=event.target.closest('[data-qr-edit]');
   if(editButton){
    var editRow=editButton.closest('[data-quick-reply-row]');if(!editRow)return;
    var editing=!editRow.classList.contains('is-editing'),field=editRow.querySelector('[data-qr-message]'),label=editRow.querySelector('.hcops-quick-reply-message-label'),preview=editRow.querySelector('[data-qr-preview]');
    editRow.classList.toggle('is-editing',editing);
    if(label)label.hidden=!editing;
    if(preview){preview.hidden=editing;if(!editing)preview.textContent=field&&field.value.trim()?field.value.trim():'No message yet.';}
    editButton.setAttribute('aria-expanded',editing?'true':'false');
    editButton.innerHTML=editing?'<i class="fa-solid fa-check"></i> Done':'<i class="fa-regular fa-pen-to-square"></i> Edit';
    if(editing&&field)field.focus();
    return;
   }
   var button=event.target.closest('[data-qr-remove]');if(!button)return;
   var row=button.closest('[data-quick-reply-row]');if(row)row.remove();
   if(quickReplyStatus)quickReplyStatus.textContent='Reply removed from this draft. Save to apply the change.';
  });
  quickReplyRows?.addEventListener('input',function(event){
   if(!event.target.matches('[data-qr-message]'))return;
   var row=event.target.closest('[data-quick-reply-row]'),preview=row&&row.querySelector('[data-qr-preview]');
   if(preview)preview.textContent=event.target.value.trim()||'No message yet.';
  });
  quickReplySave?.addEventListener('click',async function(){
   if(!quickReplyRows||!quickReplySave){
    showOpsToast('Quick reply editor is unavailable. Refresh the page and try again.','error');
    return;
   }
   var rows=Array.prototype.slice.call(quickReplyRows.querySelectorAll('[data-quick-reply-row]'));
   var templates=rows.map(function(row){
    var field=row.querySelector('[data-qr-message]');
    return {message:field&&typeof field.value==='string'?field.value.trim():''};
   }).filter(function(item){return item.message;});
   if(templates.some(function(item){return item.message.length>4000;})){
    var validationMessage='Each reply must be 4,000 characters or fewer.';
    if(quickReplyStatus)quickReplyStatus.textContent=validationMessage;
    showOpsToast(validationMessage,'warning');
    return;
   }
   quickReplySave.disabled=true;quickReplySave.setAttribute('aria-busy','true');
   if(quickReplyStatus)quickReplyStatus.textContent='Saving quick replies…';
   try{
    var result=await req('hc_ops_save_quick_replies',{templates:JSON.stringify(templates)});
    var successMessage=result.message||('Saved '+templates.length+' replies.');
    if(quickReplyStatus)quickReplyStatus.textContent=successMessage;
    showOpsToast(successMessage,'success');
   }catch(error){
    var errorMessage=error&&error.message?error.message:'Could not save quick replies.';
    if(quickReplyStatus)quickReplyStatus.textContent=errorMessage;
    showOpsToast(errorMessage,'error');
   }finally{
    quickReplySave.disabled=false;quickReplySave.removeAttribute('aria-busy');
   }
  });
  function duration(seconds){seconds=Math.max(0,Number(seconds||0));var d=Math.floor(seconds/86400),h=Math.floor((seconds%86400)/3600),m=Math.floor((seconds%3600)/60);if(d)return d+'d '+h+'h';if(h)return h+'h '+m+'m';return m+'m'}
 function paintKpis(data){root.querySelectorAll('[data-kpi]').forEach(function(el){el.textContent=fmt(data[el.dataset.kpi])})}
 function renderLiveLists(){
  var ai=document.getElementById('hcops-ai-session-list'),sessions=snapshot.chatbot_sessions||[];
  if(ai)ai.innerHTML=sessions.length?sessions.slice(0,8).map(function(c){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(c.title||'New conversation')+'</strong><small>'+esc(c.visitor)+' · '+fmt(c.message_count)+' messages</small></div><div class="hcops-live-row-side"><span>'+esc(ago(c.updated_at))+'</span><a class="hcops-link" href="'+esc(c.url)+'">Review <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No active AI conversations updated in the last 10 minutes.</div>';
  var queue=document.getElementById('hcops-escalation-queue-list'),waiting=(snapshot.tickets.helpcenter||[]).filter(function(t){return !Number(t.agent_id)&&['queued','active','waiting_agent'].indexOf(t.status)!==-1}).sort(function(a,b){return Number(b.queue_wait_seconds||0)-Number(a.queue_wait_seconds||0)});
  if(queue)queue.innerHTML=waiting.length?waiting.slice(0,8).map(function(t){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Human support request')+'</strong><small>'+esc(t.customer)+' · '+esc(statusLabel(t.status))+'</small></div><div class="hcops-live-row-side"><span>Waiting '+duration(t.queue_wait_seconds)+'</span><a class="hcops-link" href="'+esc(t.url)+'" target="_blank" rel="noopener">Open <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No unassigned HelpCenter human escalations are waiting.</div>';
  var breach=document.getElementById('hcops-sla-breach-list'),rows=snapshot.sla_breaches||[];
  if(breach)breach.innerHTML=rows.length?rows.slice(0,8).map(function(t){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Support ticket')+'</strong><small>'+esc(t.customer)+' · '+esc(t.agent_name||'Unassigned')+' · '+esc(t.priority.toUpperCase())+'</small></div><div class="hcops-live-row-side"><span class="hcops-badge" style="background:#fff0f0;color:#b42318">'+esc(t.sla_breach_type||'SLA breach')+'</span><a class="hcops-link" href="'+esc(t.url)+'" target="_blank" rel="noopener">Open ticket <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No currently overdue HCK first-response or resolution deadlines.</div>';
 }
 function renderDashboardCharts(charts){
  charts=charts||{};
  var volumeBox=document.getElementById('hcops-chart-volume'),statusBox=document.getElementById('hcops-chart-status');
  var statusLegend=document.getElementById('hcops-chart-status-legend'),priorityBox=document.getElementById('hcops-chart-priority');
  var volume=Array.isArray(charts.volume)?charts.volume:[];
  var status=charts.status_mix||{},priority=charts.priority_mix||{};
  function safeNumber(v){return Math.max(0,Number(v)||0)}
  function number(v){return safeNumber(v).toLocaleString()}
  if(volumeBox){
   if(!volume.length){volumeBox.innerHTML='<div class="hcops-empty">No ticket-creation history is available for this reporting window.</div>'}
   else{
    var width=720,height=230,left=42,right=16,top=16,bottom=34,plotW=width-left-right,plotH=height-top-bottom;
    var maxValue=Math.max(1,...volume.map(function(d){return safeNumber(d.helpcenter)+safeNumber(d.hck)}));
    var tick=Math.max(1,Math.ceil(maxValue/4));
    var xAt=function(i){return left+(volume.length<=1?plotW/2:(i/(volume.length-1))*plotW)};
    var yAt=function(v){return top+plotH-(safeNumber(v)/maxValue)*plotH};
    function series(key){return volume.map(function(d,i){return xAt(i).toFixed(1)+','+yAt(d[key]).toFixed(1)}).join(' ')}
    var grid='';
    for(var g=0;g<=4;g++){var val=tick*g,y=yAt(val);grid+='<line x1="'+left+'" y1="'+y+'" x2="'+(width-right)+'" y2="'+y+'" class="hcops-chart-gridline"/><text x="'+(left-9)+'" y="'+(y+3)+'" text-anchor="end" class="hcops-chart-axis">'+number(val)+'</text>'}
    var labels=volume.map(function(d,i){if(volume.length>14&&i%Math.ceil(volume.length/7)!==0&&i!==volume.length-1)return '';return '<text x="'+xAt(i).toFixed(1)+'" y="'+(height-9)+'" text-anchor="middle" class="hcops-chart-axis">'+esc(d.label||'')+'</text>'}).join('');
    volumeBox.innerHTML='<svg class="hcops-volume-svg" viewBox="0 0 '+width+' '+height+'" role="img" aria-label="Daily created tickets for HelpCenter and HCK">'+grid+
     '<polyline points="'+series('helpcenter')+'" class="hcops-volume-line is-helpcenter"/>'+
     '<polyline points="'+series('hck')+'" class="hcops-volume-line is-hck"/>'+labels+'</svg>'+
     '<div class="hcops-chart-volume-total"><span>Created in this window</span><strong>'+number(volume.reduce(function(sum,d){return sum+safeNumber(d.helpcenter)+safeNumber(d.hck)},0))+'</strong></div>';
   }
  }
  var statusKeys=[['actionable','Actionable work','is-actionable'],['waiting','Waiting','is-waiting'],['completed','Completed','is-completed']];
  var statusValues=statusKeys.map(function(item){return{key:item[0],label:item[1],className:item[2],value:safeNumber(status[item[0]])}});
  var statusTotal=statusValues.reduce(function(sum,item){return sum+item.value},0);
  if(statusBox&&statusLegend){
   var colors=['#5b51c7','#d69b42','#29956f'],angle=0,stops=[];
   statusValues.forEach(function(item,i){var next=angle+(statusTotal?item.value/statusTotal*360:0);stops.push(colors[i]+' '+angle.toFixed(2)+'deg '+next.toFixed(2)+'deg');angle=next;});
   statusBox.style.background=statusTotal?'conic-gradient('+stops.join(',')+')':'conic-gradient(#e9edf3 0deg 360deg)';
   statusBox.innerHTML='<span><strong>'+number(statusTotal)+'</strong><small>records</small></span>';
   statusLegend.innerHTML=statusValues.map(function(item){return '<div class="hcops-chart-key-row"><i class="'+item.className+'"></i><span>'+esc(item.label)+'</span><strong>'+number(item.value)+'</strong><small>'+(statusTotal?Math.round(item.value/statusTotal*100):0)+'%</small></div>'}).join('');
  }
  var priorityKeys=[['urgent','Urgent','is-urgent'],['high','High','is-high'],['normal','Normal','is-normal'],['low','Low','is-low']];
  var priorityValues=priorityKeys.map(function(item){return{label:item[1],className:item[2],value:safeNumber(priority[item[0]])}});
  var priorityMax=Math.max(1,...priorityValues.map(function(item){return item.value}));
  if(priorityBox)priorityBox.innerHTML=priorityValues.map(function(item){return '<div class="hcops-priority-row"><div><span>'+esc(item.label)+'</span><strong>'+number(item.value)+'</strong></div><span class="hcops-priority-track"><i class="'+item.className+'" style="width:'+Math.round(item.value/priorityMax*100)+'%"></i></span></div>'}).join('');
 }
 function renderMini(target,rows){var el=document.getElementById(target);if(!rows.length){el.innerHTML='<div class="hcops-empty">No current tickets in this queue.</div>';return;}el.innerHTML=rows.slice(0,5).map(function(t){return '<div class="hcops-mini-item"><div class="hcops-mini-item-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Support ticket')+'</strong><small>'+esc(t.customer)+' · '+esc(t.agent_name||'Unassigned')+'</small></div><span class="hcops-badge status-'+esc(t.status)+'">'+esc(statusLabel(t.status))+'</span></div>'}).join('')}
  function agentOptions(ticket){var agents=(snapshot&&snapshot.agents)||[];return '<option value="0" '+(!ticket.agent_id?'selected':'')+'>Unassigned</option>'+agents.map(function(a){var selected=Number(ticket.agent_id)===Number(a.id);var isHc=ticket.source==='helpcenter',eligible=isHc?a.hc_eligible:a.hck_eligible,active=isHc?a.hc_active:a.hck_active,capacity=isHc?a.hc_capacity:a.hck_capacity,verified=isHc?a.hc_workload_verified:a.hck_workload_verified,requiresCapacity=isHc?['queued','active','waiting_agent'].indexOf(ticket.status)!==-1:['open','in_progress'].indexOf(ticket.status)!==-1,disabled=!selected&&(!a.online||!eligible||(requiresCapacity&&(!verified||Number(active)>=Number(capacity))));if(!eligible&&!selected)return '';var load=verified?fmt(active)+'/'+fmt(capacity):'unverified';var readyLabel=disabled?' · '+(verified?'At product capacity':'Workload unavailable'):(a.online?' · Available':' · Offline');return '<option value="'+a.id+'" '+(selected?'selected':'')+(disabled?' disabled':'')+'>'+esc(a.name)+' · '+(isHc?'HelpCenter':'HCK')+' '+load+readyLabel+'</option>'}).join('')}
 function renderTicketList(){
  var box=document.getElementById('hcops-ticket-list');if(!snapshot){box.innerHTML='<div class="hcops-empty">Loading…</div>';return;}
  var rows=(product==='all'?(snapshot.tickets.helpcenter||[]).concat(snapshot.tickets.hck||[]):(snapshot.tickets[product]||[])).slice(),q=(document.getElementById('hcops-ticket-search').value||'').toLowerCase();if(product==='all')rows.sort(function(a,b){return String(b.updated_at||'').localeCompare(String(a.updated_at||''))});
  var status=document.getElementById('hcops-ticket-status').value,priority=document.getElementById('hcops-ticket-priority').value;
  rows=rows.filter(function(t){var hay=[t.number,t.subject,t.customer,t.email,t.agent_name].join(' ').toLowerCase();return (!q||hay.indexOf(q)!==-1)&&(!status||t.status===status)&&(!priority||t.priority===priority)});
  document.getElementById('hcops-ticket-count').textContent=rows.length+' tickets shown';
  if(!rows.length){box.innerHTML='<div class="hcops-empty">No tickets match these filters.</div>';return;}
  box.innerHTML=rows.map(function(t){var opts=agentOptions(t);var due=t.sla_overdue?'<span class="hcops-badge" style="background:#fff0f0;color:#b42318">SLA overdue</span>':'';var replyWait='';if(t.source==='helpcenter'&&t.reply_wait_seconds>0&&t.last_sender_type==='visitor')replyWait='<span class="hcops-badge">Agent reply pending · '+duration(t.reply_wait_seconds)+'</span>';else if(t.source==='helpcenter'&&t.reply_wait_seconds>0&&t.last_sender_type==='agent')replyWait='<span class="hcops-badge">Customer reply pending · '+duration(t.reply_wait_seconds)+'</span>';var queueWait=t.source==='helpcenter'&&!Number(t.agent_id)&&t.queue_wait_seconds>0?'<span class="hcops-badge">Queue wait · '+duration(t.queue_wait_seconds)+'</span>':'';var assignedAge=t.source==='helpcenter'&&Number(t.agent_id)&&t.assignment_age_seconds>0?'<span class="hcops-badge">Assigned for · '+duration(t.assignment_age_seconds)+'</span>':'';return '<article class="hcops-ticket-card" data-ticket="'+t.id+'" data-source="'+esc(t.source||product)+'"><div class="hcops-ticket-top"><span class="hcops-ticket-number">'+esc(t.number)+'</span><span class="hcops-badge">'+(t.source==='helpcenter'?'HelpCenter':'HCK')+'</span><span class="hcops-badge status-'+esc(t.status)+'">'+esc(statusLabel(t.status))+'</span></div><a class="hcops-ticket-title" href="'+esc(t.url)+'" target="_blank" rel="noopener">'+esc(t.subject||'Support ticket')+'</a><div class="hcops-ticket-meta"><span>'+esc(t.customer)+'</span><span>·</span><span>'+esc(t.priority||'normal').toUpperCase()+'</span><span>·</span><span>'+esc(ago(t.updated_at))+'</span>'+due+replyWait+queueWait+assignedAge+'</div><div class="hcops-ticket-meta"><span>Owner: '+esc(t.agent_name||'Unassigned')+'</span></div><div class="hcops-ticket-assignment"><select class="hcops-select" data-assign-select aria-label="Assign '+esc(t.number)+'">'+opts+'</select><button type="button" class="hcops-small-btn is-primary" data-assign-save>Save owner</button></div><div class="hcops-assignment-state" role="status"></div></article>'}).join('');
 }
 function buildStatusFilter(){var el=document.getElementById('hcops-ticket-status'),prior=el.value;var values=product==='helpcenter'?['queued','active','waiting_agent','waiting_customer','pending_email']:(product==='hck'?['open','in_progress','awaiting_reply','resolved','closed']:['queued','active','waiting_agent','waiting_customer','pending_email','open','in_progress','awaiting_reply','resolved','closed']);el.innerHTML='<option value="">All statuses</option>'+values.map(function(v){return '<option value="'+v+'">'+statusLabel(v)+'</option>'}).join('');el.value=values.indexOf(prior)!==-1?prior:''}
 function renderPerformance(){
  var el=document.getElementById('hcops-performance-grid'),agents=snapshot?snapshot.agents:[];
  if(!agents.length){el.innerHTML='<div class="hcops-empty">No eligible support agents were found.</div>';return}
  function productLine(label,a,prefix){
   var ready=!!a[prefix+'_can_receive'];
   return '<div class="hcops-agent-product-route '+(ready?'is-ready':'is-blocked')+'"><div><strong>'+esc(label)+'</strong><b>'+esc(a[prefix+'_routing_label']||'Unknown')+'</b></div><small>'+esc(a[prefix+'_routing_reason']||'')+'</small></div>';
  }
  el.innerHTML=agents.map(function(a){
    var hcLoad=a.hc_active==null?'Unavailable':fmt(a.hc_active)+' / '+fmt(a.hc_capacity),hckLoad=a.hck_active==null?'Unavailable':fmt(a.hck_active)+' / '+fmt(a.hck_capacity);
   var avg=a.avg_response_minutes==null?'—':(a.avg_response_minutes<60?Math.round(a.avg_response_minutes)+' min':Math.floor(a.avg_response_minutes/60)+'h '+Math.round(a.avg_response_minutes%60)+'m');
   var resolution=a.avg_resolution_minutes==null?'—':(a.avg_resolution_minutes<60?Math.round(a.avg_resolution_minutes)+' min':Math.floor(a.avg_resolution_minutes/60)+'h '+Math.round(a.avg_resolution_minutes%60)+'m');
   var available=a.online?'Available for '+duration(a.current_available_seconds):'Offline';
   var state=a.routing_label||'Unknown',ready=!!a.can_receive;
   var trend=fmt(a.resolved_7d)+' / '+fmt(a.resolved_previous_7d);
   var heartbeat='No heartbeat recorded';
   if(a.heartbeat_age_seconds!==null&&a.heartbeat_age_seconds!==undefined){
    heartbeat=(a.heartbeat_status==='stale'?'Stale · ':'Fresh · ')+duration(a.heartbeat_age_seconds)+' ago';
   }
   if(a.force_logged_out)heartbeat='Forced logout · sign-in required';
    var capacityWarning='';
    return '<article class="hcops-agent-card"><div class="hcops-agent-card-head"><span class="hcops-agent-avatar">'+esc((a.name||'?').trim().charAt(0).toUpperCase())+'</span><span class="hcops-agent-identity"><strong>'+esc(a.name)+'</strong><small>'+esc(a.email)+'</small></span><span><span class="hcops-agent-status '+(ready?'is-online':'')+'">'+esc(state)+'</span><small class="hcops-agent-routing-reason">'+esc(a.routing_reason||'')+'</small></span></div><div class="hcops-agent-product-routing">'+productLine('HelpCenter',a,'hc')+productLine('HCK',a,'hck')+'</div><div class="hcops-agent-load"><span>HelpCenter conversations</span><strong>'+esc(hcLoad)+'</strong></div><div class="hcops-agent-load"><span>HCK tickets</span><strong>'+esc(hckLoad)+'</strong></div><div class="hcops-agent-metrics"><div><strong>'+fmt(a.resolved_30d)+'</strong><small>Resolved · 30d</small></div><div><strong>'+esc(trend)+'</strong><small>Resolved · 7d / prior 7d</small></div><div><strong>'+fmt(a.overdue)+'</strong><small>Overdue HCK</small></div><div><strong>'+esc(avg)+'</strong><small>Avg first reply · HCK</small></div><div><strong>'+esc(resolution)+'</strong><small>Avg resolution · HCK</small></div><div><strong>'+esc(heartbeat)+'</strong><small>Last heartbeat · 35s freshness window</small></div><div><strong>'+esc(available)+'</strong><small>Current availability session</small></div></div><p class="hcops-agent-capacity-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Manage this agent’s HelpCenter limit in Support Agents → Agent directory.</span></p></article>'
  }).join('');
 }
 function renderDispatchDiagnostics(data){
  var box=document.getElementById('hcops-dispatch-diagnostics');
  if(!box)return;
  if(!data||!Array.isArray(data.queues)){
   box.innerHTML='<div class="hcops-empty">Dispatch diagnostics are unavailable.</div>';return;
  }
  var updated=document.getElementById('hcops-diagnostics-updated');
  if(updated)updated.textContent='Snapshot '+esc(data.generated_at||'');
  function queueCard(q){
   var assess=q.assessment||{},head='<div class="hcops-dispatch-queue-head"><div><strong>'+esc(q.label||'Queue')+'</strong><small>'+esc(q.status==='clear'?'Queue clear':q.status==='waiting'?'Unassigned work waiting':statusLabel(q.status||'Unavailable'))+'</small></div></div>';
   if(!q.table_available||q.status==='query_error'){
    return '<section class="hcops-dispatch-queue">'+head+'<div class="hcops-dispatch-empty">'+esc(q.message||'Queue diagnostics could not be read.')+'</div></section>';
   }
   var counts='<div class="hcops-dispatch-queue-counts"><span>'+fmt(q.total)+' unassigned</span><span>Oldest wait '+duration(q.oldest_wait_seconds||0)+'</span><span>'+fmt(assess.eligible_agents)+' eligible</span><span>'+fmt(assess.ready_agents)+' ready</span></div>';
   var blockers=(assess.blockers||[]).map(function(b){return '<span>'+fmt(b.count)+' '+esc(b.label)+'</span>'}).join('');
   var assessment='<div class="hcops-dispatch-assessment"><strong>'+esc(assess.label||'Current readiness unavailable')+'</strong>'+esc(assess.reason||'No assessment was returned.')+(blockers?'<div class="hcops-dispatch-blockers">'+blockers+'</div>':'')+'</div>';
   var tickets=(q.tickets||[]).map(function(t){
    return '<div class="hcops-dispatch-ticket"><div class="hcops-dispatch-ticket-top"><a href="'+esc(t.url)+'" target="_blank" rel="noopener">'+esc(t.number)+'</a><span>Queue position '+fmt(t.position)+'</span></div><span class="hcops-dispatch-ticket-subject">'+esc(t.subject||'Support request')+'</span><div class="hcops-dispatch-ticket-meta"><span>'+esc(statusLabel(t.status))+'</span><span>·</span><span>Saved priority '+esc((t.priority||'normal').toUpperCase())+'</span><span>·</span><span>Waiting '+duration(t.wait_seconds||0)+'</span></div><small class="hcops-dispatch-ticket-reason">'+esc(assess.label||'Current readiness')+': '+esc(assess.reason||'No diagnostic detail available.')+'</small></div>';
   }).join('');
   var last='';
   if(q.last_dispatch){
    var lastLabel=q.product==='hck'?'Last recorded HCK dispatch':'Last recorded HelpCenter dispatch';
    last='<div class="hcops-dispatch-last-run">'+esc(lastLabel)+': '+esc(statusLabel(q.last_dispatch.status||'unknown'))+' · '+esc(q.last_dispatch.checked_at||'time unavailable')+' · '+fmt(q.last_dispatch.assigned_this_run)+' assigned · '+fmt(q.last_dispatch.waiting_unassigned)+' still waiting'+(q.last_dispatch.trigger_name?' · trigger '+esc(q.last_dispatch.trigger_name):'')+'.</div>';
   }else if(q.trace_note){
    last='<div class="hcops-dispatch-last-run">'+esc(q.trace_note)+'</div>';
   }
   var history='';
   if(q.product==='hck'){
    var runs=Array.isArray(q.dispatch_history)?q.dispatch_history:[];
    var runRows=runs.map(function(r){
     var signals=[];
     if(Number(r.capacity_blocked))signals.push(fmt(r.capacity_blocked)+' capacity blocks');
     if(Number(r.workload_unavailable))signals.push(fmt(r.workload_unavailable)+' workload unavailable');
     if(Number(r.lock_conflicts))signals.push(fmt(r.lock_conflicts)+' lock conflicts');
     if(Number(r.presence_rechecks_failed))signals.push(fmt(r.presence_rechecks_failed)+' presence changes');
     if(Number(r.capacity_rechecks_failed))signals.push(fmt(r.capacity_rechecks_failed)+' capacity changes');
     if(Number(r.conditional_write_conflicts))signals.push(fmt(r.conditional_write_conflicts)+' conditional write conflicts');
     if(Number(r.database_write_errors))signals.push(fmt(r.database_write_errors)+' database write errors');
     var detail=signals.length?signals.join(' · '):'No assignment blockers recorded in this run.';
     return '<div class="hcops-dispatch-history-row"><div><strong>'+esc(statusLabel(r.outcome||'unknown'))+'</strong><b>'+fmt(r.assigned_count)+' assigned</b></div><small>'+esc(r.finished_at||r.started_at||'Time unavailable')+' · '+esc(r.trigger_name||'event')+' · '+fmt(r.duration_ms)+' ms</small><small>'+fmt(r.tickets_examined)+' examined · '+fmt(r.online_agents)+' online · '+fmt(r.queue_after)+' left</small><small class="hcops-dispatch-history-signals">'+esc(detail)+'</small></div>';
    }).join('');
    history='<div class="hcops-dispatch-history"><strong>Recent HCK dispatch runs</strong>'+(runRows||'<div class="hcops-dispatch-empty">No automatic HCK dispatch runs have been recorded yet.</div>')+'</div>';
   }
   var empty=q.total===0?'<div class="hcops-dispatch-empty">There are no unassigned actionable records in this product queue.</div>':(tickets||'<div class="hcops-dispatch-empty">No queue records were returned in the sample.</div>');
   return '<section class="hcops-dispatch-queue">'+head+'<div style="padding:0 12px 10px">'+counts+'</div>'+assessment+empty+'<div style="padding:0 12px 10px">'+last+history+'</div></section>';
  }
  box.innerHTML=data.queues.map(queueCard).join('');
 }
 function renderActiveAgentOverview(){
  var box=document.getElementById('hcops-active-agent-grid'),agents=snapshot&&snapshot.agents?snapshot.agents:[];
  if(!box)return;
  var active=agents.filter(function(a){return !!a.online});
  if(!active.length){box.innerHTML='<div class="hcops-empty">No agents are currently online with an active availability heartbeat.</div>';return;}
  function minutes(value){if(value==null||!Number.isFinite(Number(value)))return '—';var m=Math.max(0,Number(value));return m<60?Math.round(m)+'m':Math.floor(m/60)+'h '+Math.round(m%60)+'m';}
  box.innerHTML=active.map(function(a){
    var hcWorkload=a.hc_active==null?'Unverified':fmt(a.hc_active)+' / '+fmt(a.hc_capacity),hckWorkload=a.hck_active==null?'Unverified':fmt(a.hck_active)+' / '+fmt(a.hck_capacity);
   var available=duration(a.current_available_seconds||0);
   var needsAgent=(Number(a.hc_waiting_agent)||0)+(Number(a.hck_waiting_agent)||0);
   var waitingCustomer=(Number(a.hc_waiting_customer)||0)+(Number(a.hck_waiting_customer)||0);
   var longestAgentWait=Math.max(Number(a.hc_oldest_agent_wait_seconds)||0,Number(a.hck_oldest_agent_wait_seconds)||0);
   var longestCustomerWait=Math.max(Number(a.hc_oldest_customer_wait_seconds)||0,Number(a.hck_oldest_customer_wait_seconds)||0);
   var followups=a.followups_created_30d==null?'Not tracked':fmt(a.followups_created_30d);
   var hcWait='HC '+fmt(a.hc_waiting_agent||0)+' waiting for agent · '+fmt(a.hc_waiting_customer||0)+' waiting for customer';
   var hckWait='HCK '+fmt(a.hck_waiting_agent||0)+' waiting for agent · '+fmt(a.hck_waiting_customer||0)+' waiting for customer';
   return '<article class="hcops-active-agent-card">'
    +'<div class="hcops-active-agent-card-head"><span class="hcops-agent-avatar">'+esc((a.name||'?').trim().charAt(0).toUpperCase())+'</span><span><strong>'+esc(a.name||'Support agent')+'</strong><small>'+esc(a.email||'')+' · Available for '+esc(available)+'</small></span><span class="hcops-agent-status is-online">Online</span></div>'
     +'<div class="hcops-active-agent-stats"><div><strong>'+esc(hcWorkload)+'</strong><small>HelpCenter conversations / limit</small></div><div><strong>'+esc(hckWorkload)+'</strong><small>HCK tickets / limit</small></div><div><strong>'+fmt(a.resolved_30d||0)+'</strong><small>Resolved · 30d</small></div></div>'
    +'<div class="hcops-active-agent-stats"><div><strong>'+fmt(needsAgent)+'</strong><small>Replies waiting for agent · '+esc(duration(longestAgentWait))+' oldest</small></div><div><strong>'+fmt(waitingCustomer)+'</strong><small>Waiting for customer · '+esc(duration(longestCustomerWait))+' oldest</small></div><div><strong>'+esc(minutes(a.avg_response_minutes))+'</strong><small>HCK average first response</small></div></div>'
    +'<div class="hcops-active-agent-waits"><span>'+esc(hcWait)+'</span><span>'+esc(hckWait)+'</span><span>HCK average resolution: '+esc(minutes(a.avg_resolution_minutes))+'</span></div>'
    +'</article>';
  }).join('');
 }
 function relocateAiWorkspaces(){
  var form=document.getElementById('hcOpsAiSettingsForm');
  if(!form){
   ['hcops-bot-content','hcops-indexing-content','hcops-training-content','hcops-ai-analytics-content'].forEach(function(id){var host=document.getElementById(id);if(host)host.innerHTML='<div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>AI settings did not render. Check administrator access, the HelpCenter AI module and the WordPress/PHP error log.</span></div>'});
   showOpsToast('Bot Customization could not load: the AI settings form is missing from this page.','error');return;
  }
  var routes=[
   ['hc-ai-panel-experience','hcops-bot-content'],
   ['hc-ai-panel-indexing','hcops-indexing-content'],
   ['hc-ai-panel-training','hcops-training-content'],
   ['hc-ai-panel-feedback','hcops-ai-analytics-content'],
   ['hc-ai-panel-conversations','hcops-ai-history-content']
  ];
  routes.forEach(function(route){
   var panel=document.getElementById(route[0]),host=document.getElementById(route[1]);
   if(!panel||!host){if(host)host.innerHTML='<div class="hcops-callout hcops-load-error"><i class="fa-solid fa-triangle-exclamation"></i><span>The settings panel is missing. Refresh the page; if it persists, check plugin files and the PHP error log.</span></div>';showOpsToast('Support Operation workspace panel is missing: '+route[0]+'.','error');return;}
   panel.querySelectorAll('input,select,textarea,button').forEach(function(control){control.setAttribute('form',form.id);});
   host.innerHTML='';host.appendChild(panel);panel.hidden=false;panel.classList.add('hcops-ai-detached-panel');
  });
  var saveDock=form.querySelector('.hc-admin-settings-foot')||document.querySelector('#hcOpsAiSettingsSaveBtn')?.closest('.hc-admin-settings-foot');
  var botHost=document.getElementById('hcops-bot-content');
  if(saveDock&&botHost){
   var saveButton=saveDock.querySelector('#hcOpsAiSettingsSaveBtn');
   if(saveButton){saveButton.type='submit';saveButton.setAttribute('form',form.id);saveButton.setAttribute('aria-label','Save bot customization and AI settings');}
   botHost.appendChild(saveDock);saveDock.classList.add('hcops-bot-save-dock');
  }
  var tabs=form.querySelector('.hc-ai-tabs');if(tabs)tabs.hidden=true;
  var providers=document.getElementById('hc-ai-panel-knowledge');
  if(providers){providers.hidden=false;providers.classList.add('hcops-ai-provider-panel');}
  var providerTab=root.querySelector('[data-hc-tab="knowledge"]');if(providerTab)providerTab.click();
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',relocateAiWorkspaces,{once:true});else relocateAiWorkspaces();
 function renderAgentDetails(){
  var select=document.getElementById('hcops-agent-detail-select'),host=document.getElementById('hcops-agent-detail-view'),search=document.getElementById('hcops-agent-detail-search');
  if(!select||!host||!snapshot)return;
  var allAgents=Array.isArray(snapshot.agents)?snapshot.agents:[];
  if(!allAgents.length){select.innerHTML='<option value="">No support agents found</option>';host.innerHTML='<div class="hcops-empty">No eligible support agents are currently registered.</div>';return;}
  var query=String(search&&search.value||'').toLowerCase().trim();
  var agents=allAgents.filter(function(agent){return !query||[agent.name,agent.email,agent.login,agent.id].join(' ').toLowerCase().indexOf(query)!==-1;});
  if(!agents.length){select.innerHTML='<option value="">No matching agents</option>';host.innerHTML='<div class="hcops-empty">No agents match that search. Try a name, email or login ID.</div>';return;}
  if(!agents.some(function(a){return Number(a.id)===Number(agentDetailsSelectedId)}))agentDetailsSelectedId=Number(agents[0].id)||0;
  select.innerHTML=agents.map(function(a){return '<option value="'+Number(a.id)+'">'+esc(a.name||'Support agent')+' · '+esc(a.email||a.login||'')+' · '+esc(a.routing_label||'Status unavailable')+'</option>';}).join('');
  select.value=String(agentDetailsSelectedId);
  var a=agents.find(function(x){return Number(x.id)===Number(agentDetailsSelectedId)});if(!a)return;
  function seconds(value){var n=Math.max(0,Number(value)||0);if(n<60)return Math.floor(n)+'s';var m=Math.floor(n/60),sec=Math.floor(n%60);if(m<60)return m+'m '+sec+'s';return Math.floor(m/60)+'h '+(m%60)+'m';}
  function minutes(value){return value==null||!Number.isFinite(Number(value))?'—':(Number(value)<60?Math.round(Number(value))+' min':Math.floor(Number(value)/60)+'h '+Math.round(Number(value)%60)+'m');}
  var hc=(snapshot.tickets&&Array.isArray(snapshot.tickets.helpcenter)?snapshot.tickets.helpcenter:[]).filter(function(t){return Number(t.agent_id)===Number(a.id);});
  var hck=(snapshot.tickets&&Array.isArray(snapshot.tickets.hck)?snapshot.tickets.hck:[]).filter(function(t){return Number(t.agent_id)===Number(a.id)&&['open','in_progress','awaiting_reply'].indexOf(String(t.status))!==-1;});
  var pendingAgent=Number(a.hc_waiting_agent||0)+Number(a.hck_waiting_agent||0);
  var pendingCustomer=Number(a.hc_waiting_customer||0)+Number(a.hck_waiting_customer||0);
  var availability=a.online?seconds(a.current_available_seconds||0):'Not currently available';
  var state=a.force_logged_out?'Forced logout':(a.online?'Available':(a.is_available?'Heartbeat unavailable':'Offline'));
  var stateClass=a.force_logged_out?'status-warning':(a.online?'status-active':'status-neutral');
  var initial=String(a.name||a.login||'?').trim().charAt(0).toUpperCase();
  function ticket(t){
   var source=t.source==='helpcenter'?'HELP CENTER':'HCK TICKET';
   var assignmentAge=t.assignment_age_seconds==null?'':' · Assigned '+seconds(t.assignment_age_seconds);
   return '<a class="hcops-agent-detail-ticket" href="'+esc(t.url||'#')+'" target="_blank" rel="noopener"><span class="hcops-agent-detail-ticket-kind">'+source+'</span><strong>'+esc(t.number||('#'+t.id))+' · '+esc(t.subject||'Support request')+'</strong><small>'+esc(t.customer||'Customer')+' · '+esc(t.status||'')+' · '+esc(t.priority||'normal')+'</small><em>'+ago(t.updated_at||t.created_at)+assignmentAge+(t.reply_wait_seconds?' · Reply wait '+seconds(t.reply_wait_seconds):'')+'</em></a>';
  }
  var assigned=hc.concat(hck).sort(function(x,y){return String(y.updated_at||'').localeCompare(String(x.updated_at||''));});
  var html=''
   +'<article class="hcops-card hcops-agent-detail-card"><div class="hcops-card-body">'
   +'<div class="hcops-agent-profile-head"><div class="hcops-agent-profile-avatar">'+esc(initial)+'</div><div><h3>'+esc(a.name||'Support agent')+'</h3><p>'+esc(a.email||'No work email on record')+'</p><small>Login: '+esc(a.login||'—')+' · Agent ID: #'+Number(a.id)+'</small></div><span class="hcops-badge '+stateClass+'">'+esc(state)+'</span></div>'
   +'<div class="hcops-agent-detail-kpis"><div><strong>'+(a.hc_active==null?'Unverified':fmt(a.hc_active)+' / '+fmt(a.hc_capacity))+'</strong><small>HelpCenter conversations / limit</small></div><div><strong>'+(a.hck_active==null?'Unverified':fmt(a.hck_active)+' / '+fmt(a.hck_capacity))+'</strong><small>HCK tickets / limit</small></div><div><strong>'+fmt(a.resolved_30d||0)+'</strong><small>Resolved / closed · 30 days</small></div><div><strong>'+(a.followups_created_30d==null?'Not tracked':fmt(a.followups_created_30d))+'</strong><small>Follow-up tickets · 30 days</small></div><div><strong>'+fmt(pendingAgent)+'</strong><small>Replies waiting for agent</small></div><div><strong>'+fmt(pendingCustomer)+'</strong><small>Waiting for customer</small></div><div><strong>'+fmt(a.overdue||0)+'</strong><small>HCK SLA breaches</small></div></div>'
   +'</div></article>'
   +'<div class="hcops-agent-detail-grid"><article class="hcops-card"><div class="hcops-card-head"><div><h3>Availability & product routing</h3><p>Presence and independent capacity checks</p></div></div><div class="hcops-card-body"><dl class="hcops-agent-detail-list"><div><dt>Current available session</dt><dd>'+availability+'</dd></div><div><dt>Last workspace activity</dt><dd>'+(a.last_seen?ago(a.last_seen):'Not recorded')+'</dd></div><div><dt>Heartbeat</dt><dd>'+esc(a.heartbeat_status||'Not reported')+'</dd></div><div><dt>Available time today</dt><dd>'+seconds(a.available_seconds_today||0)+'</dd></div><div><dt>HelpCenter utilization</dt><dd>'+(a.hc_utilisation==null?'Unverified':fmt(a.hc_utilisation)+'%')+'</dd></div><div><dt>HelpCenter slots remaining</dt><dd>'+fmt(a.hc_capacity_remaining||0)+'</dd></div><div><dt>HCK utilization</dt><dd>'+(a.hck_utilisation==null?'Unverified':fmt(a.hck_utilisation)+'%')+'</dd></div><div><dt>HCK slots remaining</dt><dd>'+fmt(a.hck_capacity_remaining||0)+'</dd></div><div><dt>HelpCenter routing</dt><dd>'+esc(a.hc_routing_label||'Not reported')+'</dd></div><div><dt>HCK routing</dt><dd>'+esc(a.hck_routing_label||'Not reported')+'</dd></div></dl><p class="hcops-agent-detail-note">'+esc(a.hc_routing_reason||'HelpCenter routing unavailable')+' '+esc(a.hck_routing_reason||'HCK routing unavailable')+'</p></div></article>'
   +'<article class="hcops-card"><div class="hcops-card-head"><div><h3>Response & throughput</h3><p>Only stored measurements are displayed</p></div></div><div class="hcops-card-body"><dl class="hcops-agent-detail-list"><div><dt>Average first response (HCK)</dt><dd>'+minutes(a.avg_response_minutes)+'</dd></div><div><dt>Average resolution (HCK)</dt><dd>'+minutes(a.avg_resolution_minutes)+'</dd></div><div><dt>Resolved this week</dt><dd>'+fmt(a.resolved_7d||0)+'</dd></div><div><dt>Resolved previous week</dt><dd>'+fmt(a.resolved_previous_7d||0)+'</dd></div><div><dt>HelpCenter longest agent wait</dt><dd>'+seconds(a.hc_oldest_agent_wait_seconds||0)+'</dd></div><div><dt>HelpCenter longest customer wait</dt><dd>'+seconds(a.hc_oldest_customer_wait_seconds||0)+'</dd></div><div><dt>HCK longest agent wait</dt><dd>'+seconds(a.hck_oldest_agent_wait_seconds||0)+'</dd></div><div><dt>HCK longest customer wait</dt><dd>'+seconds(a.hck_oldest_customer_wait_seconds||0)+'</dd></div></dl><p class="hcops-agent-detail-note">HCK response and resolution averages use retained message timestamps; they are not inferred where timing evidence is absent.</p></div></article></div>'
   +'<article class="hcops-card"><div class="hcops-card-head"><div><h3>Currently assigned work</h3><p>'+fmt(hc.length)+' HelpCenter conversations · '+fmt(hck.length)+' HCK actionable tickets in the latest queue snapshot</p></div></div><div class="hcops-card-body"><p class="hcops-agent-detail-note">HelpCenter assignment age is shown where the queue records it. HCK does not persist a separate assigned_at timestamp, so an HCK handling duration is not inferred.</p><div class="hcops-agent-detail-tickets">'+(assigned.length?assigned.map(ticket).join(''):'<div class="hcops-empty">No active assigned tickets appear in the latest live queue snapshot.</div>')+'</div></div></article>';
  host.innerHTML=html;
 }
 function renderWorkloadIntelligence(){
  var s=snapshot&&snapshot.summary?snapshot.summary:{},agents=snapshot&&snapshot.agents?snapshot.agents:[];
   var hcLoad=document.getElementById('hcops-intel-hc-load'),hcUtil=document.getElementById('hcops-intel-hc-utilisation'),hckLoad=document.getElementById('hcops-intel-hck-load'),hckUtil=document.getElementById('hcops-intel-hck-utilisation');
   if(hcLoad)hcLoad.textContent=fmt(s.hc_active_workload)+' / '+fmt(s.hc_capacity_total);
   if(hcUtil)hcUtil.textContent=s.hc_capacity_utilisation==null?'HelpCenter utilisation unavailable':'HelpCenter capacity utilisation · '+fmt(s.hc_capacity_utilisation)+'%';
   if(hckLoad)hckLoad.textContent=fmt(s.hck_active_workload)+' / '+fmt(s.hck_capacity_total);
   if(hckUtil)hckUtil.textContent=s.hck_capacity_utilisation==null?'HCK utilisation unavailable':'HCK capacity utilisation · '+fmt(s.hck_capacity_utilisation)+'%';
  function productQueue(prefix,label,count,oldest,enabled){
   if(!count)return 'No unassigned actionable work'+(oldest===null?'':' · oldest wait '+duration(oldest))+'.';
   if(!enabled)return 'Automatic assignment is off; tickets remain in the '+label+' manual queue. '+count+' waiting.';
   var eligible=agents.filter(function(a){return !!a[prefix+'_eligible']});
   if(!eligible.length)return 'No agents are configured as eligible for '+label+'. '+count+' ticket(s) waiting.';
   var ready=eligible.filter(function(a){return !!a[prefix+'_can_receive']}).length;
   var waitText=oldest===null?'':' Oldest wait: '+duration(oldest)+'.';
   if(ready)return ready+' eligible agent(s) can receive '+label+' work.'+waitText;
   var groups={forced_logout:0,offline:0,heartbeat_stale:0,heartbeat_missing:0,cooldown:0,at_capacity:0,workload_unavailable:0};
   eligible.forEach(function(a){
    var state=a[prefix+'_routing_state']||'offline';
    if(state==='offline')groups.offline++;
    else if(state==='forced_logout')groups.forced_logout++;
    else if(state==='heartbeat_stale')groups.heartbeat_stale++;
    else if(state==='heartbeat_missing')groups.heartbeat_missing++;
    else if(state==='cooldown')groups.cooldown++;
    else if(state==='at_capacity'||state==='near_capacity')groups.at_capacity++;
    else if(state==='workload_unavailable')groups.workload_unavailable++;
   });
   var blockers=[];
   if(groups.forced_logout)blockers.push(groups.forced_logout+' forced logout');
   if(groups.offline)blockers.push(groups.offline+' manually offline');
   if(groups.heartbeat_stale)blockers.push(groups.heartbeat_stale+' stale heartbeat');
   if(groups.heartbeat_missing)blockers.push(groups.heartbeat_missing+' missing heartbeat');
   if(groups.cooldown)blockers.push(groups.cooldown+' in cooldown');
   if(groups.at_capacity)blockers.push(groups.at_capacity+' at capacity');
   if(groups.workload_unavailable)blockers.push(groups.workload_unavailable+' workload unverified');
   return 'No '+label+' agent can receive work: '+(blockers.length?blockers.join(' · '):'no eligible agent is currently ready')+'. '+count+' ticket(s) waiting.'+waitText;
  }
  var queues=document.getElementById('hcops-intelligence-queues');
  if(queues){
   var hcCount=Number(s.hc_unassigned_actionable)||0,hckCount=Number(s.hck_unassigned_actionable)||0;
   queues.innerHTML='<div class="hcops-intel-queue"><strong>HelpCenter actionable queue · '+fmt(hcCount)+'</strong><span>'+esc(productQueue('hc','HelpCenter',hcCount,s.hc_oldest_wait_seconds,snapshot.settings?!!snapshot.settings.helpcenter_auto_assign:true))+'</span></div>'+'<div class="hcops-intel-queue"><strong>HCK actionable queue · '+fmt(hckCount)+'</strong><span>'+esc(productQueue('hck','HCK',hckCount,s.hck_oldest_wait_seconds,snapshot.settings?!!snapshot.settings.hck_auto_assign:true))+'</span></div>';
  }
  var explanation=document.getElementById('hcops-routing-explanation');
  if(explanation){
   var mismatch=Number(s.capacity_mismatch_agents)||0;
    explanation.textContent='HelpCenter and HCK are assessed against independent active-work counts and capacity limits. Availability, heartbeat and cooldown are shared; product-specific workload failures do not block the other queue.';
  }
 }
 function safeOpsRender(label,callback){
  try{callback();return true;}
  catch(error){
   var message=error&&error.message?error.message:String(error||'Unknown rendering error');
   if(window.console&&typeof window.console.error==='function')window.console.error('[Support Operations] '+label+' render failed',error);
   showOpsToast(label+' could not render: '+message,'warning');
   return false;
  }
 }
 function render(){
  if(!snapshot)return;
  safeOpsRender('Source health',function(){renderSourceHealth(snapshot.source_health||{})});
  var updatedLabel=document.getElementById('hcops-last-updated');if(updatedLabel)updatedLabel.textContent='Updated '+ago(snapshot.generated_at);
  safeOpsRender('Dashboard metrics',function(){paintKpis(snapshot.summary||{})});
  safeOpsRender('Agent details',renderAgentDetails);
  safeOpsRender('Dashboard charts',function(){renderDashboardCharts(snapshot.charts||{})});
  var overviewRange=document.getElementById('hcops-overview-range');if(overviewRange)overviewRange.value=String(range);
  safeOpsRender('HelpCenter overview',function(){renderMini('hcops-overview-hc',snapshot.tickets.helpcenter||[])});
  safeOpsRender('HCK overview',function(){renderMini('hcops-overview-hck',snapshot.tickets.hck||[])});
  safeOpsRender('Workload intelligence',renderWorkloadIntelligence);
  safeOpsRender('Dispatch diagnostics',function(){renderDispatchDiagnostics(snapshot.dispatch_diagnostics)});
  safeOpsRender('Live support lists',renderLiveLists);
  safeOpsRender('Active agent overview',renderActiveAgentOverview);
  safeOpsRender('Ticket filters',buildStatusFilter);
  safeOpsRender('Ticket list',renderTicketList);
  safeOpsRender('Team performance',renderPerformance);
  safeOpsRender('Assignment settings',function(){
   if(assignmentPolicyDirty||!snapshot.settings)return;
   var cooldown=document.getElementById('hcops-cooldown-minutes'),handoff=document.getElementById('hcops-handoff-timeout-minutes'),defaultCapacity=document.getElementById('hcops-default-capacity'),routing=document.getElementById('hcops-assignment-strategy'),agingEnabled=document.getElementById('hcops-queue-aging-enabled'),agingInterval=document.getElementById('hcops-queue-aging-interval');
   if(cooldown)cooldown.value=Number(snapshot.settings.cooldown_minutes||0);
   if(handoff)handoff.value=Number(snapshot.settings.handoff_timeout_minutes||5);
   if(defaultCapacity)defaultCapacity.value=Number(snapshot.settings.default_workload_capacity||1);
   if(routing){var strategy=snapshot.settings.routing_strategy||'lowest_count';routing.value=['capacity_balanced','capacity_performance'].indexOf(strategy)!==-1?strategy:'lowest_count';}
   if(agingEnabled)agingEnabled.checked=!!snapshot.settings.queue_aging_enabled;
   if(agingInterval)agingInterval.value=Number(snapshot.settings.queue_aging_interval_minutes||30);
   var hcAuto=document.getElementById('hcops-helpcenter-auto-assign'),hckAuto=document.getElementById('hcops-hck-auto-assign');
   if(hcAuto)hcAuto.checked=!!snapshot.settings.helpcenter_auto_assign;
   if(hckAuto)hckAuto.checked=!!snapshot.settings.hck_auto_assign;
  });
 }
 var refreshInFlight=false,refreshQueued=false;
  function refresh(){
   if(refreshInFlight){refreshQueued=true;return;}
   refreshInFlight=true;
   var btn=document.getElementById('hcops-refresh');
   if(btn){btn.disabled=true;btn.setAttribute('aria-busy','true');btn.innerHTML='<i class="fa-solid fa-rotate fa-spin" aria-hidden="true"></i><span>Refreshing…</span>';}
   req('hc_ops_snapshot',{range:range})
    .then(function(data){snapshot=data;render();})
    .catch(function(error){
     var message=error&&error.message?error.message:'Unknown snapshot error.';
     var last=document.getElementById('hcops-last-updated');
     if(last)last.textContent='Live support data could not load: '+message;
     showOpsToast('Support Operation data could not load: '+message,'error');
    })
    .finally(function(){
     refreshInFlight=false;
     if(btn){btn.disabled=false;btn.removeAttribute('aria-busy');btn.innerHTML='<i class="fa-solid fa-rotate" aria-hidden="true"></i><span>Refresh data</span>';}
     if(refreshQueued){refreshQueued=false;window.setTimeout(refresh,0);}
    });
  }
 var missingDashboardControls=[];
 function bindDashboardControl(id,eventName,handler){var el=document.getElementById(id);if(!el){missingDashboardControls.push(id);return null;}el.addEventListener(eventName,handler);return el;}
 bindDashboardControl('hcops-refresh','click',refresh);
 bindDashboardControl('hcops-performance-range','change',function(){range=parseInt(this.value,10)||30;var overview=document.getElementById('hcops-overview-range');if(overview)overview.value=String(range);refresh()});
 var overviewRangeControl=document.getElementById('hcops-overview-range');
 if(overviewRangeControl)overviewRangeControl.addEventListener('change',function(){range=parseInt(this.value,10)||30;var performanceRange=document.getElementById('hcops-performance-range');if(performanceRange)performanceRange.value=String(range);refresh()});
 var assignmentForm=document.getElementById('hcops-assignment-form');
  if(assignmentForm){
   var assignmentInputIds=['hcops-helpcenter-auto-assign','hcops-hck-auto-assign','hcops-cooldown-minutes','hcops-handoff-timeout-minutes','hcops-default-capacity','hcops-assignment-strategy','hcops-queue-aging-enabled','hcops-queue-aging-interval'];
   assignmentInputIds.forEach(function(id){
    var input=document.getElementById(id);
    if(!input){missingDashboardControls.push(id);return;}
    input.addEventListener('change',function(){assignmentPolicyDirty=true;});
    input.addEventListener('input',function(){assignmentPolicyDirty=true;});
   });
   assignmentForm.addEventListener('submit',function(event){
    event.preventDefault();
    var controls={};
    assignmentInputIds.forEach(function(id){controls[id]=document.getElementById(id);});
    var missing=assignmentInputIds.filter(function(id){return !controls[id];});
    var button=document.getElementById('hcops-save-assignment');
    var feedback=document.getElementById('hcops-assignment-feedback');
    if(missing.length){
     var missingMessage='Cannot save workload policy because these controls are missing: '+missing.join(', ')+'. Refresh the page and try again.';
     if(feedback)feedback.textContent=missingMessage;
     showOpsToast(missingMessage,'error');
     return;
    }
    var cooldown=parseInt(controls['hcops-cooldown-minutes'].value,10);
    var handoffTimeout=parseInt(controls['hcops-handoff-timeout-minutes'].value,10);
    var defaultCapacity=parseInt(controls['hcops-default-capacity'].value,10);
    var routingStrategy=controls['hcops-assignment-strategy'].value;
    var queueAgingInterval=parseInt(controls['hcops-queue-aging-interval'].value,10);
    function rejectPolicy(message){
     if(feedback)feedback.textContent=message;
     showOpsToast(message,'warning');
    }
    if(!Number.isFinite(cooldown)||cooldown<0||cooldown>240){rejectPolicy('Enter a cooldown between 0 and 240 minutes.');return;}
    if(!Number.isFinite(handoffTimeout)||handoffTimeout<1||handoffTimeout>60){rejectPolicy('Enter a human handoff wait between 1 and 60 minutes.');return;}
    if(!Number.isFinite(defaultCapacity)||defaultCapacity<1||defaultCapacity>500){rejectPolicy('Enter a default capacity between 1 and 500.');return;}
    if(['capacity_balanced','capacity_performance','lowest_count'].indexOf(routingStrategy)===-1){rejectPolicy('Choose a valid agent distribution strategy.');return;}
    if(!Number.isFinite(queueAgingInterval)||queueAgingInterval<1||queueAgingInterval>1440){rejectPolicy('Enter a queue-aging interval between 1 and 1440 minutes.');return;}
    if(button){button.disabled=true;button.setAttribute('aria-busy','true');}
    if(feedback)feedback.textContent='Saving workload and assignment settings…';
    req('hc_ops_save_assignment',{
     strategy:routingStrategy,
     queue_aging_enabled:controls['hcops-queue-aging-enabled'].checked?'1':'0',
     queue_aging_interval_minutes:queueAgingInterval,
     cooldown:cooldown,
     handoff_timeout_minutes:handoffTimeout,
     default_workload_capacity:defaultCapacity,
     helpcenter_auto_assign:controls['hcops-helpcenter-auto-assign'].checked?'1':'0',
     hck_auto_assign:controls['hcops-hck-auto-assign'].checked?'1':'0'
    }).then(function(data){
     assignmentPolicyDirty=false;
     var message=data.message||'Workload policy saved.';
     if(feedback)feedback.textContent=message;
     showOpsToast(message,'success');
     refresh();
    }).catch(function(error){
     var message=error&&error.message?error.message:'Workload policy could not be saved.';
     if(feedback)feedback.textContent=message;
     showOpsToast(message,'error');
    }).finally(function(){
     if(button){button.disabled=false;button.removeAttribute('aria-busy');}
    });
   });
  }
  bindDashboardControl('hcops-product-switch','click',function(event){
   var button=event.target.closest('[data-product]');if(!button)return;
   product=button.dataset.product;
   this.querySelectorAll('button').forEach(function(item){item.classList.toggle('is-active',item===button);item.setAttribute('aria-pressed',item===button?'true':'false');});
   buildStatusFilter();renderTicketList();
  });
  ['hcops-ticket-search','hcops-ticket-status','hcops-ticket-priority'].forEach(function(id){
   var element=document.getElementById(id);
   if(element)element.addEventListener(id==='hcops-ticket-search'?'input':'change',renderTicketList);
   else missingDashboardControls.push(id);
  });
  bindDashboardControl('hcops-ticket-list','click',function(event){
   var save=event.target.closest('[data-assign-save]');if(!save)return;
   var card=save.closest('[data-ticket]');
   if(!card){showOpsToast('The selected ticket card is no longer available. Refresh the queue and try again.','warning');return;}
   var id=card.dataset.ticket,source=card.dataset.source||product;
   var select=card.querySelector('[data-assign-select]');
   var state=card.querySelector('.hcops-assignment-state');
   if(!id||!select||['helpcenter','hck'].indexOf(source)===-1){
    showOpsToast('Ticket assignment controls are incomplete. Refresh the queue and try again.','error');return;
   }
   save.disabled=true;save.setAttribute('aria-busy','true');
   if(state)state.textContent='Saving…';
   var call=source==='helpcenter'
    ?req('hc_ai_escalation_transfer',{ticket_id:id,agent_id:select.value},hcNonce)
    :req('hck_bulk_assign_tickets',{ticket_ids:[id],agent_id:select.value},hckNonce);
   call.then(function(data){
    var message=data.message||'Ticket assignment saved.';
    if(state)state.textContent=message;
    showOpsToast(message,'success');refresh();
   }).catch(function(error){
    var message=error&&error.message?error.message:'Ticket assignment failed.';
    if(state)state.textContent=message;
    showOpsToast(message,'error');
   }).finally(function(){
    if(save.isConnected){save.disabled=false;save.removeAttribute('aria-busy');}
   });
  });
  bindDashboardControl('hcops-agent-detail-select','change',function(){agentDetailsSelectedId=parseInt(this.value,10)||0;safeOpsRender('Agent details',renderAgentDetails);});
  bindDashboardControl('hcops-agent-detail-search','input',function(){safeOpsRender('Agent details',renderAgentDetails);});
  root.addEventListener('click',function(event){var trigger=event.target.closest('[data-open-agent-details]');if(!trigger)return;agentDetailsSelectedId=parseInt(trigger.getAttribute('data-agent'),10)||0;setTab('agent-details',true);renderAgentDetails();});
 var staticSettingsRoute=initial==='general'||initial==='email-templates';
 if(initial==='overview'&&missingDashboardControls.length)showOpsToast('Some Support Operations controls are missing from the rendered page: '+missingDashboardControls.join(', ')+'. Refresh and check the PHP error log if this continues.','warning');
 // Settings and template pages are server-rendered configuration workspaces. Do not request the
 // live dashboard snapshot or start its timer on those routes.
 if(!staticSettingsRoute){
  refresh();
  window.setInterval(function(){if(document.visibilityState==='visible')refresh()},60000);
 }
})();
</script>
<script>
window.hcAdmin = {
 ajaxUrl: <?php echo wp_json_encode($ajax_url); ?>,
 nonce: <?php echo wp_json_encode($hc_nonce); ?>,
 homeUrl: <?php echo wp_json_encode(home_url('/support-operations/')); ?>,
 standaloneSupport: true
};
</script>
<script src="<?php echo esc_url(includes_url('js/jquery/jquery.min.js')); ?>"></script>
<script src="<?php echo esc_url(HC_ASSETS.'js/admin.js?v='.(file_exists(HC_PATH.'assets/js/admin.js')?filemtime(HC_PATH.'assets/js/admin.js'):HC_VERSION)); ?>"></script>
<?php if (defined('HCK_ASSETS') && defined('HCK_PATH') && file_exists(HCK_PATH.'assets/admin/admin.js')): ?><script src="<?php echo esc_url(HCK_ASSETS.'admin/admin.js?v='.filemtime(HCK_PATH.'assets/admin/admin.js')); ?>"></script><?php endif; ?>
<?php if (current_user_can('manage_options') && class_exists('HC_Web_Push')) HC_Web_Push::print_client_bootstrap(false); ?>

<style id="hcops-workload-assignment-layout">
#hcops-workload-panel{min-width:0}
#hcops-workload-panel .hcops-config-intro{margin-bottom:16px}
#hcops-workload-panel .hcops-config-intro h2{font-size:20px;letter-spacing:-.025em}
#hcops-workload-panel .hcops-config-intro p{max-width:850px;font-size:11px;line-height:1.65}
#hcops-workload-panel>.hcops-kpis{grid-template-columns:repeat(4,minmax(0,1fr));gap:11px;margin-bottom:15px}
#hcops-workload-panel .hcops-kpi{min-width:0;padding:14px;border-radius:12px}
#hcops-workload-panel .hcops-kpi strong{font-size:25px}
#hcops-workload-panel .hcops-card{min-width:0;border-radius:13px}
#hcops-workload-panel .hcops-card-head{align-items:flex-start;gap:12px;padding:14px 16px}
#hcops-workload-panel .hcops-card-head h3{font-size:13px}
#hcops-workload-panel .hcops-card-head p{max-width:780px;font-size:10px;line-height:1.55}
#hcops-workload-panel .hcops-policy-form{display:grid;grid-template-columns:minmax(0,1fr);gap:14px;align-items:stretch;padding:0;border:0;border-radius:0;background:transparent}
#hcops-workload-panel .hcops-settings-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:0}
#hcops-workload-panel .hcops-setting-card{display:flex;flex-direction:column;align-items:stretch;gap:8px;min-width:0;padding:13px;border:1px solid #e4e9f1;border-radius:11px;background:#fbfcfe}
#hcops-workload-panel .hcops-setting-card h3{margin:0 0 2px;font-size:11px;line-height:1.4}
#hcops-workload-panel .hcops-setting-card p{margin:auto 0 0;color:#7e899c;font-size:9px;line-height:1.55}
#hcops-workload-panel .hcops-setting-card .hcops-setting-toggle{display:flex;align-items:flex-start;gap:8px;margin:0;color:#4f5c72;font-size:10px;font-weight:700;line-height:1.45}
#hcops-workload-panel .hcops-setting-card .hcops-setting-toggle input{flex:0 0 auto;width:15px;min-height:15px;margin:1px 0 0;padding:0}
#hcops-workload-panel .hcops-setting-card>label:not(.hcops-setting-toggle){margin:2px 0 0;color:#657187;font-size:9px}
#hcops-workload-panel .hcops-setting-card>input{box-sizing:border-box;width:100%;min-height:36px;margin:0;padding:7px 9px;border:1px solid #dce3ed;border-radius:8px;background:#fff;color:#344158;font:650 12px Inter,sans-serif}
#hcops-workload-panel .hcops-assignment-section-title{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin:2px 0 -3px;padding-bottom:9px;border-bottom:1px solid #edf0f5}
#hcops-workload-panel .hcops-assignment-section-title h4{margin:0;color:#344258;font-size:11px}
#hcops-workload-panel .hcops-assignment-section-title p{margin:0;color:#8792a3;font-size:9px;line-height:1.45;text-align:right}
#hcops-workload-panel .hcops-assignment-tuning-grid{display:grid;grid-template-columns:minmax(0,1.45fr) repeat(2,minmax(170px,.8fr));gap:10px}
#hcops-workload-panel .hcops-assignment-control-card{display:flex;flex-direction:column;align-items:stretch;gap:7px;min-width:0;padding:12px;border:1px solid #e4e9f1;border-radius:11px;background:#fff}
#hcops-workload-panel .hcops-assignment-control-card>label{display:block;margin:0;color:#4e5b70;font-size:10px;font-weight:750;line-height:1.4}
#hcops-workload-panel .hcops-assignment-control-card>select,#hcops-workload-panel .hcops-assignment-control-card>input{box-sizing:border-box;width:100%;min-width:0;min-height:38px;margin:0;padding:8px 10px;border:1px solid #dce3ed;border-radius:8px;background:#fff;color:#344158;font:550 11px Inter,sans-serif}
#hcops-workload-panel .hcops-assignment-control-card>p{margin:0;color:#7d899c;font-size:9px;line-height:1.5}
#hcops-workload-panel .hcops-assignment-save-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:11px;border-top:1px solid #edf0f5}
#hcops-workload-panel .hcops-assignment-save-row>span{color:#7d899c;font-size:9px;line-height:1.5}
#hcops-workload-panel .hcops-assignment-save-row button{display:inline-flex;align-items:center;justify-content:center;min-height:39px;padding:9px 15px;border:1px solid #4d43b2;border-radius:9px;background:linear-gradient(135deg,#5a50c8,#4940aa);color:#fff;font:750 11px Inter,sans-serif;cursor:pointer;box-shadow:0 4px 11px #5146bd25}
#hcops-workload-panel .hcops-assignment-save-row button:hover{background:#40389e}
#hcops-workload-panel .hcops-assignment-save-row button:disabled{opacity:.6;cursor:wait}
#hcops-workload-panel .hcops-policy-note{margin:12px 0 0;padding:10px 12px;border:1px solid #e8ebf1;border-radius:9px;background:#f8f9fc;color:#748095;font-size:9px;line-height:1.6}
#hcops-workload-panel #hcops-assignment-feedback{min-height:18px;margin-top:8px}
@media(max-width:1350px){#hcops-workload-panel>.hcops-kpis{grid-template-columns:repeat(4,minmax(0,1fr))}#hcops-workload-panel .hcops-settings-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:1050px){#hcops-workload-panel>.hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}#hcops-workload-panel .hcops-assignment-tuning-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#hcops-workload-panel .hcops-assignment-control-card:first-child{grid-column:1/-1}}
@media(max-width:680px){#hcops-workload-panel .hcops-settings-grid,#hcops-workload-panel .hcops-assignment-tuning-grid{grid-template-columns:minmax(0,1fr)}#hcops-workload-panel .hcops-assignment-control-card:first-child{grid-column:auto}#hcops-workload-panel .hcops-assignment-section-title{align-items:flex-start;flex-direction:column}#hcops-workload-panel .hcops-assignment-section-title p{text-align:left}#hcops-workload-panel .hcops-assignment-save-row{align-items:stretch;flex-direction:column}#hcops-workload-panel .hcops-assignment-save-row button{width:100%}}
</style>

<style id="hcops-navigation-scroll-and-marquee">
.hcops-sidebar{min-height:100vh!important}
.hcops-nav{flex:1 1 auto!important;min-height:0!important;max-height:none!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;scrollbar-gutter:stable!important}
.hcops-nav button{min-width:0!important;max-width:100%!important}
.hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:1 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow:hidden!important;white-space:nowrap!important;text-overflow:clip!important}
.hcops-nav button .hcops-nav-label-text{display:inline-block!important;max-width:100%!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;vertical-align:top!important;transform:translateX(0);will-change:transform}
.hcops-nav button .hcops-nav-label-text.is-scrolling{max-width:none!important;overflow:visible!important;text-overflow:clip!important;animation:hcops-nav-label-marquee 4.8s ease-in-out 1 both}
@keyframes hcops-nav-label-marquee{0%,12%{transform:translateX(0)}88%,100%{transform:translateX(var(--hcops-nav-shift,0px))}}
.hcops-nav-hover-flyout{position:fixed!important;z-index:10050!important;display:block!important;max-width:calc(100vw - 100px)!important;min-width:140px!important;padding:9px 12px!important;overflow:hidden!important;border:1px solid #ffffff22!important;border-radius:9px!important;background:#202d47!important;color:#fff!important;box-shadow:0 12px 30px rgba(12,20,38,.3)!important;font:650 11px/1.4 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif!important;pointer-events:none!important;white-space:nowrap!important}
.hcops-nav-hover-flyout-text{display:inline-block!important;max-width:none!important;white-space:nowrap!important;transform:translateX(0)}
.hcops-nav-hover-flyout-text.is-scrolling{animation:hcops-nav-flyout-marquee 4.4s ease-in-out 1 both}
@keyframes hcops-nav-flyout-marquee{0%,12%{transform:translateX(0)}88%,100%{transform:translateX(var(--hcops-nav-flyout-shift,0px))}}
.hcops-nav button:focus-visible{outline:2px solid #aaa4ee!important;outline-offset:2px}
@media(max-width:1050px){.hcops-sidebar{min-height:100vh!important}.hcops-nav{max-height:none!important;overflow-y:auto!important}.hcops-nav button>.hcops-nav-label-wrap{display:none!important}}
@media(max-width:780px){.hcops-sidebar{min-height:0!important;height:auto!important}.hcops-nav{flex:0 0 auto!important;min-height:0!important;max-height:none!important;overflow-x:auto!important;overflow-y:hidden!important;scrollbar-width:none!important}.hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:0 0 auto!important;width:auto!important;max-width:none!important;overflow:visible!important}.hcops-nav button .hcops-nav-label-text{max-width:none!important;overflow:visible!important;text-overflow:clip!important}.hcops-nav button .hcops-nav-label-text.is-scrolling{animation:none!important;transform:none!important}}
</style>
<script id="hcops-navigation-label-hover-js">
(function(){
 var nav=document.querySelector('.hcops-nav');if(!nav)return;
 var compactFlyout=null,compactFlyoutOwner=null;
 function hideCompactFlyout(){
  if(compactFlyout&&compactFlyout.parentNode)compactFlyout.parentNode.removeChild(compactFlyout);
  compactFlyout=null;compactFlyoutOwner=null;
 }
 function showCompactFlyout(button,label){
  hideCompactFlyout();
  var rect=button.getBoundingClientRect();
  var available=Math.max(140,window.innerWidth-rect.right-24);
  var width=Math.min(320,available);
  var flyout=document.createElement('span');
  flyout.className='hcops-nav-hover-flyout';
  flyout.setAttribute('aria-hidden','true');
  flyout.style.width=width+'px';
  flyout.style.left=Math.round(rect.right+9)+'px';
  var text=document.createElement('span');
  text.className='hcops-nav-hover-flyout-text';
  text.textContent=label.textContent.trim();
  flyout.appendChild(text);
  document.body.appendChild(flyout);
  var top=rect.top+(rect.height-flyout.offsetHeight)/2;
  top=Math.max(8,Math.min(top,window.innerHeight-flyout.offsetHeight-8));
  flyout.style.top=Math.round(top)+'px';
  var overflow=text.scrollWidth-flyout.clientWidth+22;
  if(overflow>3){
   text.style.setProperty('--hcops-nav-flyout-shift',(-overflow)+'px');
   text.classList.add('is-scrolling');
  }
  compactFlyout=flyout;compactFlyoutOwner=button;
 }
 nav.querySelectorAll('a[data-ops-tab]').forEach(function(button){
  var label=button.querySelector('.hcops-nav-label-text');if(!label)return;
  function reset(){
   label.classList.remove('is-scrolling');
   label.style.removeProperty('--hcops-nav-shift');
   if(compactFlyoutOwner===button)hideCompactFlyout();
  }
  function reveal(){
   reset();
   var width=window.innerWidth;
   if(width>=781&&width<=1050){showCompactFlyout(button,label);return;}
   if(width>1050){
    var overflow=label.scrollWidth-label.clientWidth;
    if(overflow>3){
     label.style.setProperty('--hcops-nav-shift',(-overflow-3)+'px');
     label.classList.add('is-scrolling');
    }
   }
  }
  button.addEventListener('mouseenter',reveal);
  button.addEventListener('mouseleave',reset);
  button.addEventListener('focusin',reveal);
  button.addEventListener('focusout',reset);
  button.setAttribute('aria-label',button.getAttribute('title')||label.textContent.trim());
 });
 window.addEventListener('resize',hideCompactFlyout,{passive:true});
 window.addEventListener('scroll',hideCompactFlyout,true);
 document.addEventListener('keydown',function(event){if(event.key==='Escape')hideCompactFlyout();});
})();
</script>


<style id="hcops-bot-save-dock-v0170">
#hcops-bot-panel #hcops-bot-content>.hc-admin-settings-foot.hcops-bot-save-dock{
 position:sticky!important;inset:auto!important;bottom:0!important;right:auto!important;left:auto!important;
 z-index:12!important;display:flex!important;justify-content:flex-end!important;
 width:100%!important;max-width:none!important;margin:16px 0 0!important;padding:12px!important;
 border:1px solid #e2e7f0!important;border-radius:13px!important;
 background:rgba(255,255,255,.97)!important;box-shadow:0 8px 24px rgba(25,39,66,.09)!important;
 backdrop-filter:blur(12px)!important;box-sizing:border-box!important;
}
#hcops-bot-panel #hcops-bot-content>.hc-admin-settings-foot.hcops-bot-save-dock button{
 min-width:190px!important;min-height:42px!important;margin:0!important;border-radius:9px!important;
}
#hcops-bot-panel #hcops-bot-content>.hc-settings-save-notice{margin:14px 0 0!important}
@media(max-width:700px){
 #hcops-bot-panel #hcops-bot-content>.hc-admin-settings-foot.hcops-bot-save-dock{padding:9px!important}
 #hcops-bot-panel #hcops-bot-content>.hc-admin-settings-foot.hcops-bot-save-dock button{width:100%!important}
}
</style>
<style id="hcops-navigation-readable-medium-screen-legacy-layer">
@media(min-width:781px) and (max-width:1050px){
 .hcops-app{grid-template-columns:214px minmax(0,1fr)!important}
 .hcops-sidebar{position:sticky!important;top:0!important;height:100vh!important;min-height:0!important;padding:15px 10px!important;overflow:hidden!important}
 .hcops-brand{display:flex!important;justify-content:flex-start!important;align-items:center!important;gap:9px!important;padding:2px 6px 16px!important}
 .hcops-brand>span{display:block!important;min-width:0!important}
 .hcops-brand strong,.hcops-brand small{display:block!important}
 .hcops-brand strong{font-size:11px!important;white-space:nowrap!important}
 .hcops-brand small{font-size:9px!important}
 .hcops-nav-label{display:block!important;margin:14px 7px 6px!important;padding-top:8px!important;color:#8e9ab1!important;font-size:8px!important;letter-spacing:.1em!important}
 .hcops-nav{display:flex!important;flex-direction:column!important;gap:4px!important;flex:1 1 auto!important;min-height:0!important;max-height:none!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;scrollbar-width:thin!important}
 .hcops-nav button{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:9px!important;width:100%!important;min-width:0!important;min-height:39px!important;padding:8px 9px!important;text-align:left!important}
 .hcops-nav button i{display:inline-block!important;width:16px!important;flex:0 0 16px!important;font-size:12px!important}
 .hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:1 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow:hidden!important}
 .hcops-nav button .hcops-nav-label-text{display:block!important;width:100%!important;max-width:100%!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;font-size:10px!important}
 .hcops-nav button .hcops-nav-count{display:inline-flex!important;flex:0 0 auto!important}
 .hcops-nav button span:not(.hcops-nav-label-wrap):not(.hcops-nav-label-text){display:inline-flex!important}
 .hcops-sidebar-foot{display:grid!important;gap:5px!important}
 .hcops-sidebar-foot a{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:8px!important;padding:7px!important}
 .hcops-sidebar-foot span{display:inline!important}
 .hcops-main{min-width:0!important;padding-right:16px!important;padding-left:16px!important}
}
@media(min-width:781px) and (max-width:880px){
 .hcops-app{grid-template-columns:194px minmax(0,1fr)!important}
 .hcops-main{padding-right:10px!important;padding-left:10px!important}
 .hcops-topbar{margin-right:-10px!important;margin-left:-10px!important;padding-right:10px!important;padding-left:10px!important}
 .hcops-nav button .hcops-nav-label-text{font-size:9px!important}
}
@media(max-width:780px){
 .hcops-nav{display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;overflow-x:auto!important;overflow-y:hidden!important;max-height:none!important;min-height:0!important;scrollbar-width:none!important}
 .hcops-nav button{display:flex!important;flex:0 0 auto!important;justify-content:flex-start!important;width:auto!important;min-width:max-content!important}
 .hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:0 0 auto!important;width:auto!important;max-width:none!important;overflow:visible!important}
 .hcops-nav button .hcops-nav-label-text{display:inline-block!important;width:auto!important;max-width:none!important;overflow:visible!important;text-overflow:clip!important;white-space:nowrap!important}
 .hcops-nav button span:not(.hcops-nav-label-wrap):not(.hcops-nav-label-text){display:inline-flex!important}
}
#hc-agents-admin .hc-agents-workspace-nav{display:flex!important;flex-wrap:nowrap!important;align-items:center!important;max-width:100%!important;overflow-x:auto!important;overflow-y:hidden!important;scrollbar-width:thin!important}
#hc-agents-admin .hc-agents-workspace-nav a{flex:0 0 auto!important;white-space:nowrap!important}
@media(max-width:520px){#hc-agents-admin .hc-agents-workspace-nav{gap:6px!important;padding:6px!important}#hc-agents-admin .hc-agents-workspace-nav a{padding:9px 10px!important;font-size:10px!important}}
</style>
<style id="hcops-mobile-layout-final">
.hcops-mobile-menu-toggle,.hcops-mobile-sidebar-close,.hcops-mobile-nav-backdrop{display:none}
.hcops-health-report{margin:0 0 16px;padding:13px 16px;border:1px solid #f4d28b;border-radius:12px;background:#fff9e8;color:#805a12;font:600 11px/1.55 Inter,sans-serif}
.hcops-health-report[hidden]{display:none!important}
.hcops-health-report strong{display:flex;align-items:center;gap:8px;color:#8a5d0a;font-size:12px}
.hcops-health-report ul{margin:7px 0 0;padding-left:20px}
.hcops-health-report li+li{margin-top:3px}
.hcops-global-toast.is-warning{border-color:#f4d28b;background:#fff9e8;color:#805a12}
@media(max-width:780px){
 html,body{width:100%;max-width:100%;overflow-x:hidden}
 body.hcops-nav-open{overflow:hidden!important}
 .hcops-app{display:block!important;grid-template-columns:minmax(0,1fr)!important;width:100%!important;min-width:0!important}
 .hcops-sidebar{position:fixed!important;top:0!important;left:0!important;bottom:0!important;z-index:10010!important;width:min(320px,88vw)!important;height:100dvh!important;min-height:0!important;max-height:100dvh!important;padding:18px 13px!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;transform:translateX(-105%)!important;visibility:hidden!important;pointer-events:none!important;transition:transform .22s ease,visibility .22s ease!important;box-shadow:16px 0 42px rgba(9,17,32,.28)!important}
 .hcops-sidebar.is-open{transform:translateX(0)!important;visibility:visible!important;pointer-events:auto!important}
 .hcops-mobile-nav-backdrop:not([hidden]){display:block!important;position:fixed!important;inset:0!important;z-index:10000!important;width:100%!important;height:100%!important;padding:0!important;border:0!important;border-radius:0!important;background:rgba(12,19,34,.56)!important;cursor:pointer!important}
 .hcops-mobile-menu-toggle{display:inline-flex!important;flex:0 0 auto!important;align-items:center!important;justify-content:center!important;gap:8px!important;min-width:42px!important;min-height:40px!important;padding:8px 11px!important;border:1px solid #dfe4ed!important;border-radius:10px!important;background:#fff!important;color:#344158!important;font:750 11px Inter,sans-serif!important;cursor:pointer!important}
 .hcops-mobile-menu-toggle i{font-size:15px!important}
 .hcops-brand{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:10px!important;padding:2px 3px 17px!important}
 .hcops-brand>span{display:block!important;min-width:0!important}
 .hcops-brand strong{font-size:13px!important}.hcops-brand small{font-size:10px!important}
 .hcops-mobile-sidebar-close{display:inline-flex!important;flex:0 0 34px!important;align-items:center!important;justify-content:center!important;width:34px!important;height:34px!important;margin-left:auto!important;border:1px solid #ffffff28!important;border-radius:9px!important;background:#ffffff12!important;color:#fff!important;font-size:15px!important;cursor:pointer!important}
 .hcops-nav-label{display:block!important;margin:17px 9px 7px!important;color:#8796b3!important;font-size:9px!important}
 .hcops-nav{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:5px!important;width:100%!important;min-width:0!important;min-height:0!important;max-height:none!important;padding:0!important;overflow:visible!important}
 .hcops-nav button{display:flex!important;flex:0 0 auto!important;align-items:center!important;justify-content:flex-start!important;width:100%!important;min-width:0!important;max-width:100%!important;min-height:43px!important;padding:10px 12px!important;white-space:normal!important;text-align:left!important}
 .hcops-nav button i{display:inline-block!important;flex:0 0 18px!important;width:18px!important;font-size:14px!important}
 .hcops-nav button>.hcops-nav-label-wrap{display:block!important;flex:1 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow:hidden!important}
 .hcops-nav button .hcops-nav-label-text{display:block!important;max-width:100%!important;overflow:visible!important;text-overflow:clip!important;white-space:normal!important;font-size:11px!important;line-height:1.35!important;transform:none!important;animation:none!important}
 .hcops-nav button .hcops-nav-count{display:inline-flex!important;flex:0 0 auto!important}
 .hcops-sidebar-foot{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:7px!important;margin-top:15px!important;padding:13px 3px 4px!important}
 .hcops-sidebar-foot a{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:9px!important;padding:8px 7px!important;font-size:10px!important}
 .hcops-sidebar-foot span{display:inline!important}
 .hcops-main{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;padding:0 12px 28px!important;box-sizing:border-box!important}
 .hcops-topbar{display:flex!important;align-items:center!important;gap:9px!important;min-height:60px!important;margin:0 -12px 15px!important;padding:9px 12px!important}
 .hcops-topbar-title{min-width:0!important;flex:1 1 auto!important}
 .hcops-topbar-title h1{font-size:15px!important;line-height:1.25!important;overflow-wrap:anywhere}
 .hcops-topbar-title p{display:none!important}.hcops-topbar-actions{flex:0 0 auto!important}.hcops-live-state{display:none!important}
 .hcops-refresh{min-height:39px!important;padding:8px 10px!important}
 .hcops-panel{display:none;float:none!important;width:100%!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important;overflow-x:hidden}
 .hcops-panel.is-active:not([hidden]){display:block!important}
 .hcops-panel[hidden]{display:none!important}
 .hcops-page-heading{display:flex!important;align-items:flex-start!important;flex-direction:column!important;gap:10px!important}
 .hcops-overview-grid,.hcops-dashboard-charts,.hcops-overview-content,.hcops-link-grid,.hcops-agent-detail-grid{grid-template-columns:minmax(0,1fr)!important}
 .hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}
 .hcops-kpi,.hcops-card,.hcops-ticket-card,.hcops-agent-card,.hcops-agent-detail-card{min-width:0!important;max-width:100%!important}
 .hcops-ticket-grid,.hcops-agent-performance,.hcops-settings-grid,.hcops-assignment-tuning-grid,.hcops-agent-detail-tickets{grid-template-columns:minmax(0,1fr)!important}
 .hcops-agent-metrics,.hcops-agent-detail-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .hcops-ticket-toolbar{align-items:stretch!important;flex-wrap:wrap!important}.hcops-ticket-toolbar>*{min-width:0!important;max-width:100%!important}
 .hcops-workspace-tabs,.hcops-history-tabs,.hcops-analytics-tabs,.hcops-config-tabs{display:flex!important;flex-wrap:nowrap!important;max-width:100%!important;overflow-x:auto!important;overflow-y:hidden!important;-webkit-overflow-scrolling:touch!important}
 .hcops-workspace-tabs button,.hcops-history-tabs button,.hcops-analytics-tabs button,.hcops-config-tabs button{flex:0 0 auto!important;white-space:nowrap!important}
 .hcops-config-content,.hcops-workspace-content,.hcops-history-content,.hcops-analytics-content{min-width:0!important;max-width:100%!important;box-sizing:border-box!important}
 .hcops-config-content input,.hcops-config-content select,.hcops-config-content textarea,.hcops-workspace-content input,.hcops-workspace-content select,.hcops-workspace-content textarea{max-width:100%!important;box-sizing:border-box!important}
 .hcops-card-head{align-items:flex-start!important}.hcops-shortcut-grid{grid-template-columns:minmax(0,1fr)!important}
 .hcops-health-report{font-size:10px;padding:11px}
}
@media(max-width:460px){
 .hcops-main{padding-right:9px!important;padding-left:9px!important}
 .hcops-topbar{margin-right:-9px!important;margin-left:-9px!important;padding-right:9px!important;padding-left:9px!important}
 .hcops-topbar-title h1{font-size:14px!important}
 .hcops-mobile-menu-toggle{min-width:39px!important;padding:7px 9px!important}.hcops-mobile-menu-toggle span{font-size:10px!important}
 .hcops-kpi{padding:10px!important}.hcops-kpi-head{font-size:9px!important}.hcops-kpi strong{font-size:20px!important}
 .hcops-agent-metrics,.hcops-agent-detail-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .hcops-assignment-save-row{align-items:stretch!important;flex-direction:column!important}
 .hcops-assignment-save-row button,.hcops-quick-replies-savebar button{width:100%!important}
}

/* v0.2.67: compact, responsive HelpCenter email template accordions */
.hcops-email-template-editor{min-width:0;max-width:100%;margin:0 0 9px;border:1px solid #e5e9f1;border-radius:11px;background:#fff;overflow:hidden}
.hcops-email-template-editor>summary{display:flex;align-items:center;gap:11px;min-width:0;max-width:100%;padding:12px 14px;background:#f8fafc;color:#26364d;cursor:pointer;list-style:none;box-sizing:border-box}
.hcops-email-template-editor>summary::-webkit-details-marker{display:none}
.hcops-template-summary-icon{display:inline-grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border-radius:9px;background:#eeedff;color:#5a51c6;font-size:13px}
.hcops-template-summary-copy{display:grid;gap:3px;flex:1 1 auto;min-width:0}
.hcops-template-summary-copy strong{display:block;color:#27364d;font-size:12px;font-weight:800;line-height:1.4;overflow-wrap:anywhere}
.hcops-template-summary-copy small{display:block;color:#7f8a9d;font-size:10px;font-weight:500;line-height:1.45;overflow-wrap:anywhere}
.hcops-template-chevron{flex:0 0 auto;margin-left:auto;color:#929caf;font-size:11px;transition:transform .16s ease}
.hcops-email-template-editor[open]>summary .hcops-template-chevron{transform:rotate(180deg)}
.hcops-email-template-editor>summary:hover{background:#f3f4fb}
.hcops-email-template-editor>summary:focus-visible{outline:3px solid rgba(99,91,219,.2);outline-offset:-3px}
.hcops-email-template-editor>label,.hcops-email-template-editor>.hcops-template-tokens{display:block;margin:12px 14px}
.hcops-email-template-editor input.large-text,.hcops-email-template-editor textarea.large-text{width:100%;min-width:0;max-width:100%;box-sizing:border-box}
@media(max-width:600px){
 .hcops-email-template-editor>summary{align-items:flex-start;gap:9px;padding:10px}
 .hcops-template-summary-icon{flex-basis:30px;width:30px;height:30px}
 .hcops-template-chevron{margin-top:8px}
 .hcops-email-template-editor>label,.hcops-email-template-editor>.hcops-template-tokens{margin:10px}
}

</style>

<style id="hcops-email-template-summary-icons-final-v0268">
.hcops-email-template-editor>summary{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:10px!important;min-width:0!important;max-width:100%!important;padding:11px 13px!important}
.hcops-email-template-editor>summary:after{content:none!important;display:none!important}
.hcops-email-template-editor>summary .hcops-template-summary-icon{display:grid!important;place-items:center!important;flex:0 0 32px!important;width:32px!important;height:32px!important;margin:0!important;border-radius:9px!important;background:#eeedff!important;color:#5a51c6!important;font-size:13px!important}
.hcops-email-template-editor>summary .hcops-template-summary-copy{display:grid!important;align-content:center!important;gap:3px!important;flex:1 1 auto!important;min-width:0!important;margin:0!important}
.hcops-email-template-editor>summary .hcops-template-summary-copy strong{display:block!important;margin:0!important;color:#27364d!important;font-size:11px!important;line-height:1.4!important;font-weight:800!important;overflow-wrap:anywhere!important}
.hcops-email-template-editor>summary .hcops-template-summary-copy small{display:block!important;margin:0!important;color:#7f8a9d!important;font-size:9px!important;line-height:1.45!important;font-weight:500!important;overflow-wrap:anywhere!important}
.hcops-email-template-editor>summary .hcops-template-chevron{display:inline-grid!important;place-items:center!important;flex:0 0 18px!important;width:18px!important;margin:0 0 0 auto!important;color:#929caf!important;font-size:11px!important}
.hcops-email-template-editor[open]>summary .hcops-template-chevron{transform:rotate(180deg)!important}
@media(max-width:600px){
 .hcops-email-template-editor>summary{align-items:flex-start!important;gap:8px!important;padding:10px!important}
 .hcops-email-template-editor>summary .hcops-template-summary-icon{flex-basis:29px!important;width:29px!important;height:29px!important}
 .hcops-email-template-editor>summary .hcops-template-chevron{margin-top:7px!important}
}
</style>
<script id="hcops-kpi-icon-fallback-v0268">
(function(){
 'use strict';
 document.querySelectorAll('.hcops-kpi strong[data-kpi="unassigned"],.hcops-kpi strong[data-kpi="unassigned_actionable"]').forEach(function(value){
  var card=value.closest('.hcops-kpi'),head=card&&card.querySelector('.hcops-kpi-head');
  if(!head||head.querySelector('.hcops-kpi-icon'))return;
  card.style.setProperty('--kpi-glow','#f2efff');
  card.style.setProperty('--kpi-icon-bg','#f2efff');
  card.style.setProperty('--kpi-icon','#655abd');
  var icon=document.createElement('span');icon.className='hcops-kpi-icon';icon.setAttribute('aria-hidden','true');
  var glyph=document.createElement('i');glyph.className='fa-solid fa-inbox';icon.appendChild(glyph);head.appendChild(icon);
 });
})();
</script>


<style id="hcops-pdf-card-polish-v0269">
#hcops-workload-panel>.hcops-kpis{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:12px!important}
.hcops-kpi-head{justify-content:flex-start!important;gap:9px!important}.hcops-kpi-head>.hcops-kpi-icon{order:-1!important;flex:0 0 32px!important}
#hcops-workload-panel .hcops-kpi{min-height:112px;padding:15px!important}
#hcops-workload-panel .hcops-kpi-head{align-items:center!important;min-height:31px!important;gap:9px!important}
#hcops-workload-panel .hcops-kpi-icon{flex:0 0 32px!important;width:32px!important;height:32px!important;border-radius:10px!important}
.hcops-agent-profile-head{padding:16px!important;border:1px solid #e5e9f1!important;border-radius:14px!important;background:linear-gradient(135deg,#fbfcff,#f5f6ff)!important}
.hcops-agent-profile-avatar{width:58px!important;height:58px!important;flex:0 0 58px!important;border-radius:50%!important;box-shadow:0 5px 14px rgba(70,65,160,.12)!important}
.hcops-agent-detail-kpis>div{min-height:86px!important;border-radius:12px!important;background:linear-gradient(145deg,#fff,#f8f9fd)!important}
.hcops-agent-detail-kpis>div{position:relative!important;padding:42px 13px 13px!important;overflow:hidden!important}
.hcops-agent-detail-kpis>div:before{position:absolute;top:11px;left:12px;display:grid;place-items:center;width:25px;height:25px;border-radius:8px;background:#efedff;color:#5a50bd;font-family:"Font Awesome 7 Free";font-weight:900;font-size:11px;content:"\f590"}
.hcops-agent-detail-kpis>div:nth-child(2):before{content:"\f145";background:#eaf7f0;color:#20815d}
.hcops-agent-detail-kpis>div:nth-child(3):before{content:"\f058";background:#eef4ff;color:#416ca8}
.hcops-agent-detail-kpis>div:nth-child(4):before{content:"\f021";background:#fff5e6;color:#a66e19}
.hcops-agent-detail-kpis>div:nth-child(5):before{content:"\f3e5";background:#f2efff;color:#655abd}
.hcops-agent-detail-kpis>div:nth-child(6):before{content:"\f007";background:#eef4ff;color:#416ca8}
.hcops-agent-detail-kpis>div:nth-child(7):before{content:"\f017";background:#fff5e6;color:#a66e19}

.hcops-agent-detail-grid>.hcops-card{min-width:0!important;border-radius:13px!important}
.hcops-email-template-editor{border-color:#e3e8f1!important;box-shadow:0 3px 12px rgba(28,39,67,.035)!important}
.hcops-email-template-editor>summary{display:flex!important;align-items:center!important;gap:12px!important;min-height:56px!important;padding:11px 14px!important;background:#fff!important}
.hcops-email-template-editor>summary .hcops-template-summary-icon{flex:0 0 34px!important;width:34px!important;height:34px!important}
.hcops-email-template-editor>summary .hcops-template-summary-copy{flex:1 1 auto!important;min-width:0!important}
.hcops-email-template-editor>summary .hcops-template-chevron{flex:0 0 auto!important;margin-left:auto!important}
@media(max-width:900px){#hcops-workload-panel>.hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:560px){#hcops-workload-panel>.hcops-kpis{grid-template-columns:minmax(0,1fr)!important}.hcops-agent-detail-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important}.hcops-agent-detail-grid{grid-template-columns:minmax(0,1fr)!important}.hcops-email-template-editor>summary{display:flex!important;align-items:center!important}}
</style>
</body>
</html>



