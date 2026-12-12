<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options') && !(function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())) {
    wp_safe_redirect(home_url('/helpcenter/')); exit;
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
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<?php foreach($css_files as $file): $full=HC_PATH.'assets/css/'.$file; if(file_exists($full)): ?>
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS.'css/'.$file.'?v='.filemtime($full)); ?>">
<?php endif; endforeach; ?>
<?php if (defined('HCK_PATH') && defined('HCK_ASSETS') && file_exists(HCK_PATH.'assets/admin/admin.css')): ?>
<link rel="stylesheet" href="<?php echo esc_url(HCK_ASSETS.'admin/admin.css?v='.filemtime(HCK_PATH.'assets/admin/admin.css')); ?>">
<?php endif; ?>
<style>
/* Support Command Center · isolated admin workspace */
.hcops-active-agent-overview{margin:0 0 14px}
.hcops-active-agent-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:14px}
.hcops-active-agent-card{padding:13px;border:1px solid #e6ebf2;border-radius:12px;background:#fff;min-width:0}
.hcops-active-agent-top{display:flex;justify-content:space-between;gap:9px;align-items:center}
.hcops-active-agent-top strong{color:#2a3951;font-size:11px}
.hcops-active-agent-top small{color:#1c875f;font-size:9px;font-weight:750}
.hcops-active-agent-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:7px;color:#8792a5;font-size:9px}
.hcops-active-agent-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;margin-top:10px}
.hcops-active-agent-stats div{padding:8px;border-radius:8px;background:#f7f8fb}
.hcops-active-agent-stats strong{display:block;color:#2d3c53;font-size:13px}
.hcops-active-agent-stats small{display:block;margin-top:3px;color:#8793a5;font-size:8px;line-height:1.3}
.hcops-history-layout{display:grid;grid-template-columns:minmax(260px,.85fr) minmax(0,1.15fr);min-height:430px}
.hcops-ai-live-row .hcops-live-row-main{max-width:100%}.hcops-ai-last-question,.hcops-ai-last-answer{display:block;margin-top:4px;color:#67748a!important;line-height:1.45;white-space:normal;overflow-wrap:anywhere}.hcops-ai-last-question b{color:#5146bd}.hcops-ai-last-answer b{color:#23835f}.hcops-history-results{padding:12px;border-right:1px solid #edf0f5;max-height:650px;overflow:auto}
.hcops-history-item{display:grid;gap:6px;width:100%;margin-bottom:8px;padding:11px;border:1px solid #e5eaf1;border-radius:10px;background:#fff;text-align:left;cursor:pointer}
.hcops-history-item.is-selected{border-color:#9c96df;background:#f9f8ff}
.hcops-history-item strong{color:#2b3950;font-size:11px}
.hcops-history-item small{color:#8994a7;font-size:9px;line-height:1.4}
.hcops-history-item p{margin:0;color:#65738a;font-size:10px;line-height:1.45}
.hcops-history-type{justify-self:start;padding:3px 6px;border-radius:5px;background:#eff0fb;color:#544bb4;font-size:8px;font-weight:800;text-transform:uppercase}
.hcops-history-transcript{padding:14px;max-height:650px;overflow:auto;background:#fbfcfe}
.hcops-transcript-title{margin:0 0 10px;color:#2d3b52;font-size:12px}
.hcops-transcript-message{margin:0 0 9px;padding:10px 11px;border:1px solid #e7ebf1;border-radius:10px;background:#fff}
.hcops-transcript-message.is-internal{border-color:#f1dfbb;background:#fffaf0}
.hcops-transcript-message header{display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;color:#768397;font-size:9px}
.hcops-transcript-message p{margin:0;color:#344158;font-size:10px;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}
.hcops-feedback-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:14px}
.hcops-feedback-product{padding:13px;border:1px solid #e6ebf2;border-radius:11px;background:#fff}
.hcops-feedback-product h4{margin:0 0 10px;color:#2c3a51;font-size:11px}
.hcops-feedback-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
.hcops-feedback-kpis div{padding:8px;border-radius:8px;background:#f7f8fb}
.hcops-feedback-kpis strong{display:block;color:#2d3b52;font-size:14px}
.hcops-feedback-kpis small{display:block;margin-top:3px;color:#8793a5;font-size:8px}
.hcops-feedback-recent{display:grid;gap:7px;margin-top:10px}
.hcops-feedback-recent p{margin:0;padding:8px 9px;border:1px solid #edf0f5;border-radius:8px;color:#66738a;font-size:9px;line-height:1.5;background:#fcfdff}
.hcops-embedded-module-heading{margin:19px 0 9px;padding:13px 15px;border:1px solid #e4e9f1;border-radius:12px;background:linear-gradient(100deg,#fff,#f8f9ff)}
.hcops-embedded-module-heading h3{margin:4px 0;color:#26344b;font-size:13px}
.hcops-embedded-module-heading p{margin:0;color:#8490a2;font-size:10px}
.hcops-hck-settings-module{margin-bottom:12px}
.hcops-hck-settings-module .hck-settings-workspace-nav,.hcops-hck-settings-module .hck-settings-workspace-intro{display:none!important}
.hcops-hck-settings-module .hck-admin-card{margin-top:10px}
.hcops-hck-settings-module form[id^="hcops-hck-settings-"] .hck-admin-form-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
@media(max-width:900px){.hcops-active-agent-grid,.hcops-history-layout,.hcops-feedback-grid{grid-template-columns:1fr}.hcops-history-results{border-right:0;border-bottom:1px solid #edf0f5;max-height:350px}.hcops-history-transcript{max-height:500px}}
@media(max-width:620px){.hcops-active-agent-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.hcops-feedback-kpis{grid-template-columns:1fr}}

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
.hcops-topbar-title h1{margin:0;color:#19263c;font-size:20px;line-height:1.2;font-weight:800;letter-spacing:-.04em}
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
.hcops-agent-capacity-edit{display:flex;align-items:center;gap:6px;margin-top:12px}
.hcops-agent-capacity-edit input{width:72px;min-height:31px;padding:5px 7px;border:1px solid #dfe5ee;border-radius:8px;font:600 10px Inter,sans-serif}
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
</style>
</head>
<body class="hc-admin-body hcops-body">
<div class="hcops-app" id="hc-support-command-center"
 data-ajax="<?php echo esc_url($ajax_url); ?>"
 data-nonce="<?php echo esc_attr($ops_nonce); ?>"
 data-hc-nonce="<?php echo esc_attr($hc_nonce); ?>"
 data-hck-nonce="<?php echo esc_attr($hck_nonce); ?>">
 <aside class="hcops-sidebar">
  <div class="hcops-brand"><span class="hcops-brand-mark"><i class="fa-solid fa-headset"></i></span><span><strong>Support Command</strong><small>Unified operations</small></span></div>
  <div class="hcops-nav-label">WORKSPACE</div>
  <nav class="hcops-nav" aria-label="Support Command Center">
   <button type="button" data-ops-tab="overview" class="is-active"><i class="fa-solid fa-gauge-high"></i><span>Operational dashboard</span></button>
   <button type="button" data-ops-tab="tickets"><i class="fa-solid fa-ticket"></i><span>Unified queue</span><b class="hcops-nav-count" data-kpi="queue_total">—</b></button>
   <button type="button" data-ops-tab="agents"><i class="fa-solid fa-users-gear"></i><span>Support agents</span></button>
   <button type="button" data-ops-tab="workload"><i class="fa-solid fa-scale-balanced"></i><span>Workload & assignment</span></button>
   <button type="button" data-ops-tab="performance"><i class="fa-solid fa-chart-line"></i><span>Analytics & feedback</span></button>
   <button type="button" data-ops-tab="sla"><i class="fa-solid fa-stopwatch"></i><span>SLA monitoring</span></button>
   <?php if (current_user_can('manage_options')): ?><button type="button" data-ops-tab="configuration"><i class="fa-solid fa-sliders"></i><span>Configuration</span></button><?php endif; ?>
   <button type="button" data-ops-tab="history"><i class="fa-solid fa-clock-rotate-left"></i><span>Conversation history</span></button>
   <button type="button" data-ops-tab="email"><i class="fa-solid fa-envelope-open-text"></i><span>Email templates</span></button>
   <button type="button" data-ops-tab="settings"><i class="fa-solid fa-sliders"></i><span>General settings</span></button>
  </nav>
  <div class="hcops-sidebar-foot">
   <a href="<?php echo esc_url(home_url('/helpcenter/admin/')); ?>"><i class="fa-solid fa-book-open"></i><span>Knowledge admin</span></a>
   <a href="<?php echo esc_url(home_url('/helpcenter/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>View Help Center</span></a>
   <a href="<?php echo esc_url(wp_logout_url(home_url('/helpcenter/admin/'))); ?>"><i class="fa-solid fa-right-from-bracket"></i><span>Log out</span></a>
  </div>
 </aside>
 <main class="hcops-main">
  <header class="hcops-topbar">
   <div class="hcops-topbar-title"><div><h1>Support Command Center</h1><p>One operational view for HelpCenter conversations and HCK tickets</p></div></div>
   <div class="hcops-topbar-actions"><span class="hcops-live-state"><i></i> Live workspace</span><button type="button" class="hcops-refresh" id="hcops-refresh"><i class="fa-solid fa-rotate"></i><span>Refresh data</span></button></div>
  </header>

  <section class="hcops-panel is-active" id="hcops-overview-panel" data-ops-panel="overview">
   <div class="hcops-page-heading"><div><h2>Operational overview</h2><p>Monitor incoming work, agent readiness and the shared capacity that protects both support queues from over-assignment.</p></div><small id="hcops-last-updated">Loading current metrics…</small></div>
   <div class="hcops-kpis">
    <article class="hcops-kpi"><div class="hcops-kpi-head">Tickets in queue <span class="hcops-kpi-icon"><i class="fa-solid fa-ticket"></i></span></div><strong data-kpi="queue_total">—</strong><small>HelpCenter + HCK, kept separate</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#eef4ff;--kpi-icon-bg:#eef4ff;--kpi-icon:#416ca8"><div class="hcops-kpi-head">Active agents <span class="hcops-kpi-icon"><i class="fa-solid fa-user-check"></i></span></div><strong data-kpi="online_agents">—</strong><small><span data-kpi="assignable_agents">—</span> with free capacity</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#eaf7f0;--kpi-icon-bg:#eaf7f0;--kpi-icon:#20815d"><div class="hcops-kpi-head">Recent AI chats <span class="hcops-kpi-icon"><i class="fa-solid fa-robot"></i></span></div><strong data-kpi="active_ai_chats">—</strong><small>Updated in the last 10 minutes</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#fff5e6;--kpi-icon-bg:#fff5e6;--kpi-icon:#a66e19"><div class="hcops-kpi-head">SLA breached <span class="hcops-kpi-icon"><i class="fa-solid fa-stopwatch"></i></span></div><strong data-kpi="overdue">—</strong><small>HCK first-response / resolution</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#f2efff;--kpi-icon-bg:#f2efff;--kpi-icon:#655abd"><div class="hcops-kpi-head">Unassigned actionable work <span class="hcops-kpi-icon"><i class="fa-solid fa-inbox"></i></span></div><strong data-kpi="unassigned_actionable">—</strong><small>Open work that needs an agent</small></article>
    <article class="hcops-kpi" style="--kpi-glow:#fff5e6;--kpi-icon-bg:#fff5e6;--kpi-icon:#a66e19"><div class="hcops-kpi-head">Waiting escalations <span class="hcops-kpi-icon"><i class="fa-solid fa-headset"></i></span></div><strong data-kpi="waiting_escalations">—</strong><small>Unassigned HelpCenter handoffs</small></article>
   </div>
   <article class="hcops-card hcops-active-agent-overview">
    <div class="hcops-card-head"><div><h3>Active agent overview</h3><p>Live availability time, assigned workload, customer/agent wait states and completed tickets from recorded support activity.</p></div><a class="hcops-link" href="#agents" data-ops-go="agents">Manage agents <i class="fa-solid fa-arrow-right"></i></a></div>
    <div class="hcops-active-agent-grid" id="hcops-active-agent-list"><div class="hcops-empty">Loading active agent activity…</div></div>
   </article>
   <div class="hcops-overview-grid">
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>HelpCenter live conversations <span class="hcops-source-count" data-kpi="hc_queue_total">—</span></h3><p>Current open and waiting conversations</p></div><a class="hcops-link" href="#tickets" data-ops-go="tickets">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-mini-list" id="hcops-overview-hc"><div class="hcops-empty">Loading HelpCenter queue…</div></div></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>HCK tickets <span class="hcops-source-count" data-kpi="hck_queue_total">—</span></h3><p>Current open and awaiting-reply tickets</p></div><a class="hcops-link" href="#tickets" data-ops-go="tickets">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-mini-list" id="hcops-overview-hck"><div class="hcops-empty">Loading HCK queue…</div></div></div></article>
   </div>
   <article class="hcops-card" id="hcops-workload-intelligence" style="margin-top:14px">
    <div class="hcops-card-head"><div><h3>Workload intelligence</h3><p>Live shared-capacity headroom, routing readiness and actual queue age across both products.</p></div><a class="hcops-link" href="#agents" data-ops-go="agents">Review agents <i class="fa-solid fa-arrow-right"></i></a></div>
    <div class="hcops-intelligence-grid">
     <div class="hcops-intel-stat"><small>Active work / total capacity</small><strong id="hcops-intel-load">—</strong><span id="hcops-intel-utilisation">Combined workload utilisation</span></div>
     <div class="hcops-intel-stat"><small>Spare slots right now</small><strong data-kpi="spare_capacity_slots">—</strong><span>Online, eligible agents outside cooldown</span></div>
     <div class="hcops-intel-stat"><small>Agents near capacity</small><strong data-kpi="near_capacity_agents">—</strong><span>At least 80% of shared limit used</span></div>
     <div class="hcops-intel-stat"><small>Agents at capacity</small><strong data-kpi="at_capacity_agents">—</strong><span>No spare active-work slots</span></div>
    </div>
    <div class="hcops-intelligence-queues" id="hcops-intelligence-queues">
     <div class="hcops-intel-queue"><strong>HelpCenter unassigned</strong><span>Loading current queue age…</span></div>
     <div class="hcops-intel-queue"><strong>HCK unassigned</strong><span>Loading current queue age…</span></div>
    </div>
    <div class="hcops-routing-explanation" id="hcops-routing-explanation">Checking live agent eligibility, availability, cooldown and shared capacity…</div>
   </article>

   <div class="hcops-overview-grid" style="margin-top:14px">
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Unassigned human escalations <span class="hcops-source-count" data-kpi="waiting_escalations">—</span></h3><p>Oldest HelpCenter handoffs first, with elapsed queue time</p></div><a class="hcops-link" href="#tickets" data-ops-go="tickets">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-escalation-queue-list"><div class="hcops-empty">Loading human escalation queue…</div></div></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Recent chatbot activity <span class="hcops-source-count" data-kpi="active_ai_chats">—</span></h3><p>Active AI conversations updated within 10 minutes</p></div><a class="hcops-link" href="#history" data-ops-go="history">Conversation history <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-ai-session-list"><div class="hcops-empty">Loading recent chatbot activity…</div></div><p class="hcops-policy-note">Current visitor page path is not stored in existing AI session records, so it is not displayed or inferred here.</p></div></article>
    <article class="hcops-card"><div class="hcops-card-head"><div><h3>Unassigned HCK tickets <span class="hcops-source-count" data-kpi="hck_unassigned_actionable">—</span></h3><p>New ticket work requiring manual routing</p></div><a class="hcops-link" href="#tickets" data-ops-go="tickets">Open queue <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-hck-unassigned-list"><div class="hcops-empty">Loading unassigned HCK tickets…</div></div></div></article>
   </div>
   <article class="hcops-card" style="margin-top:14px"><div class="hcops-card-head"><div><h3>HCK SLA breach monitoring <span class="hcops-source-count" data-kpi="overdue">—</span></h3><p>First-response and resolution deadlines from HCK's current SLA policy</p></div><a class="hcops-link" href="#sla" data-ops-go="sla">Manage SLA policy <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-live-list" id="hcops-sla-breach-list"><div class="hcops-empty">Checking HCK SLA deadlines…</div></div></div></article>
   <div class="hcops-card" style="margin-top:14px"><div class="hcops-card-head"><div><h3>Assignment readiness</h3><p>Shared capacity protects both support queues from over-assignment.</p></div><a class="hcops-link" href="#workload" data-ops-go="workload">Workload policy <i class="fa-solid fa-arrow-right"></i></a></div><div class="hcops-card-body"><div class="hcops-callout"><i class="fa-solid fa-shield-halved"></i><span>HelpCenter and HCK remain independent ticket systems. Shared capacity counts only HelpCenter active / waiting-agent conversations and HCK open / in-progress tickets. Customer-waiting, pending-email, awaiting-reply, resolved, closed and merged records do not consume an active-work slot.</span></div></div></div>
   
  </section>

  <section class="hcops-panel" id="hcops-tickets-panel" data-ops-panel="tickets">
   <div class="hcops-page-heading"><div><h2>Unified ticket queue</h2><p>Search and review both products in one place. Assignment is sent through each product’s existing guarded workflow.</p></div><div class="hcops-queue-heading-count"><span>Open queue <strong data-kpi="queue_total">—</strong></span><span id="hcops-ticket-count" class="hcops-badge">— tickets shown</span></div></div>
   <article class="hcops-card">
    <div class="hcops-ticket-toolbar">
     <div class="hcops-segment" id="hcops-product-switch"><button type="button" data-product="all" class="is-active">All queues</button><button type="button" data-product="helpcenter">HelpCenter</button><button type="button" data-product="hck">HCK tickets</button></div>
     <input class="hcops-input" type="search" id="hcops-ticket-search" placeholder="Search ticket, customer or agent…">
     <select class="hcops-select" id="hcops-ticket-status"><option value="">All statuses</option></select>
     <select class="hcops-select" id="hcops-ticket-priority"><option value="">All priorities</option><option value="urgent">Urgent</option><option value="high">High</option><option value="normal">Normal</option><option value="low">Low</option></select>
    </div>
    <div class="hcops-ticket-grid" id="hcops-ticket-list"><div class="hcops-empty">Loading support queues…</div></div>
   </article>
   <p class="hcops-footer-note">Ticket detail links open the existing authorized HelpCenter Agent Desk or HCK ticket detail view. Ticket records, transcripts and customer permissions are not copied or merged by this dashboard.</p>
  </section>

  <section class="hcops-panel" id="hcops-agents-panel" data-ops-panel="agents">
   <div class="hcops-page-heading"><div><h2>Agents & team management</h2><p>Create and manage accounts, check availability, edit the one shared capacity number and maintain agent communications.</p></div></div>
   <?php if(current_user_can('manage_options')): include HC_ADMIN_PATH.'agents.php'; else: ?>
   <div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Agent account administration is restricted to site administrators. Team workload and performance remain visible in the other workspace tabs.</span></div>
   <?php endif; ?>
  </section>

  <section class="hcops-panel" id="hcops-performance-panel" data-ops-panel="performance">
   <div class="hcops-page-heading"><div><h2>Team performance</h2><p>Compare active workload, shared capacity, response performance and completed work across the combined team.</p></div><select class="hcops-select" id="hcops-performance-range"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="90">Last 90 days</option></select></div>
   <div class="hcops-kpis">
    <article class="hcops-kpi"><div class="hcops-kpi-head">Agents <span class="hcops-kpi-icon"><i class="fa-solid fa-users"></i></span></div><strong data-kpi="agent_count">—</strong><small>Eligible support staff</small></article>
    <article class="hcops-kpi"><div class="hcops-kpi-head">Combined active work <span class="hcops-kpi-icon"><i class="fa-solid fa-layer-group"></i></span></div><strong data-kpi="combined_workload">—</strong><small>Across both ticket systems</small></article>
    <article class="hcops-kpi"><div class="hcops-kpi-head">Completed in period <span class="hcops-kpi-icon"><i class="fa-solid fa-circle-check"></i></span></div><strong data-kpi="completed">—</strong><small>Closed HelpCenter + resolved HCK</small></article>
   </div>
   <article class="hcops-card"><div class="hcops-card-head"><div><h3>Agent workload & performance</h3><p>Capacity and active work are shared. Resolution and first-response signals are shown where recorded.</p></div></div><div class="hcops-agent-performance" id="hcops-performance-grid"><div class="hcops-empty">Loading agent performance…</div></div></article>
   <article class="hcops-card hcops-feedback-card">
    <div class="hcops-card-head"><div><h3>Customer analytics & feedback</h3><p>HelpCenter AI helpfulness feedback and HCK ticket satisfaction ratings, last 30 days.</p></div></div>
    <div class="hcops-feedback-grid" id="hcops-feedback-grid"><div class="hcops-empty">Loading customer feedback…</div></div>
   </article>
   <p class="hcops-footer-note">Average first-response time is calculated from HCK public replies with retained message timestamps. It is not inferred for agents or tickets that have no response record. Resolution totals combine HelpCenter closed / archived conversations with HCK resolved / closed tickets.</p>
  </section>

  <section class="hcops-panel" id="hcops-workload-panel" data-ops-panel="workload">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">SHARED WORKLOAD ENGINE</span><h2>Workload & assignment</h2><p>One active-work capacity is shared across HelpCenter and HCK. Product ownership, eligibility, ticket records and transcripts remain separate.</p></div>
   <div class="hcops-kpis">
    <article class="hcops-kpi"><div class="hcops-kpi-head">Combined actionable work</div><strong data-kpi="active">—</strong><small>HelpCenter + HCK</small></article>
    <article class="hcops-kpi"><div class="hcops-kpi-head">Unassigned tickets</div><strong data-kpi="unassigned">—</strong><small>Both queues</small></article>
    <article class="hcops-kpi"><div class="hcops-kpi-head">Agents ready to receive</div><strong data-kpi="assignable_agents">—</strong><small>At least one enabled queue; see product readiness below</small></article>
   </div>
   <article class="hcops-card hcops-dispatch-diagnostics-card"><div class="hcops-card-head"><div><h3>Why tickets are still waiting</h3><p>Read-only snapshot of the next queued records, the product's routing eligibility and the current agent blockers. This does not trigger assignment.</p></div><span class="hcops-diagnostics-updated" id="hcops-diagnostics-updated"></span></div><div class="hcops-dispatch-diagnostics" id="hcops-dispatch-diagnostics"><div class="hcops-empty">Loading dispatch diagnostics…</div></div><p class="hcops-policy-note">Queue order follows each product's configured priority and queue-age rules. Agent readiness is a current snapshot, not proof that a past dispatcher run acquired its locks or completed a ticket write. HelpCenter exposes its last recorded dispatch summary; HCK does not yet persist an equivalent per-run trace.</p></article>
   <article class="hcops-card"><div class="hcops-card-head"><div><h3>Queue timing & workload defaults</h3><p>Control how long a human handoff waits, how soon agents can receive follow-up work and the default shared capacity.</p></div></div><div class="hcops-card-body">
    <form class="hcops-policy-form" id="hcops-assignment-form">
     <div class="hcops-settings-grid">
      <div class="hcops-setting-card">
       <h3>HelpCenter human escalations</h3>
       <label><input type="checkbox" id="hcops-helpcenter-auto-assign" <?php checked(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_auto_assign_enabled',function_exists('hc_platform_auto_assignment_default')?hc_platform_auto_assignment_default('helpcenter'):'0') : '0','1'); ?>> Automatically assign to available agents</label>
       <p>Off: new human escalations stay in the HelpCenter supervisor / agent queue for manual assignment. Existing owners are not changed.</p>
      </div>
      <div class="hcops-setting-card">
       <h3>HCK tickets</h3>
       <label><input type="checkbox" id="hcops-hck-auto-assign" <?php checked(function_exists('hck_get_setting') ? hck_get_setting('hck_auto_assign_enabled',function_exists('hc_platform_auto_assignment_default')?hc_platform_auto_assignment_default('hck'):'0') : '0','1'); ?>> Automatically assign new actionable tickets</label>
       <p>Off: new open tickets remain unassigned for manual routing. This setting does not disable HelpCenter escalation assignment.</p>
      </div>
      <div class="hcops-setting-card">
       <h3>Queue age escalation</h3>
       <label><input type="checkbox" id="hcops-queue-aging-enabled" <?php checked(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_queue_aging_enabled','0') : '0','1'); ?>> Raise effective priority while unassigned</label>
       <label for="hcops-queue-aging-interval">Minutes per priority level</label>
       <input id="hcops-queue-aging-interval" type="number" min="1" max="1440" step="1" value="<?php echo esc_attr(max(1,min(1440,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_queue_aging_interval_minutes','30') : 30) ?: 30))); ?>" required>
       <p>Each full interval waiting promotes an unassigned ticket one level, up to Urgent. This changes routing order only; saved ticket priority is never overwritten.</p>
      </div>
      <div class="hcops-setting-card">
       <h3>Default shared capacity</h3>
       <label for="hcops-default-capacity">Active work per agent</label>
       <input id="hcops-default-capacity" type="number" min="1" max="500" step="1" value="<?php echo esc_attr(max(1,min(500,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_default_workload_capacity','1') : 1) ?: 1))); ?>" required>
       <p>Used for new agent accounts and agents without an individual capacity. Existing per-agent capacity settings remain unchanged.</p>
      </div>
     </div>
     <div><label for="hcops-assignment-strategy">Agent distribution</label><select id="hcops-assignment-strategy">
      <option value="capacity_balanced" <?php selected(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload') : 'least_workload', 'capacity_balanced'); ?>>Balance by capacity usage (recommended)</option>
      <option value="capacity_performance" <?php selected(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload') : 'least_workload', 'capacity_performance'); ?>>Capacity balance + proven response speed</option>
      <option value="lowest_count" <?php selected(class_exists('HC_Core') && !in_array((string)HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload'), array('capacity_balanced','capacity_performance'), true) ? 'lowest_count' : 'capacity_balanced', 'lowest_count'); ?>>Lowest active count first (legacy)</option>
     </select><p>Ticket priority and queue age still decide which ticket is next. Capacity balance ranks utilization and active load first. The response-speed option is only a tie-breaker and requires at least five first-response samples per tied agent in the last 30 days; agents without enough history are not compared on response speed.</p></div>
     <div><label for="hcops-handoff-timeout-minutes">Human handoff wait (minutes)</label><input id="hcops-handoff-timeout-minutes" type="number" min="1" max="60" step="1" value="<?php echo esc_attr(max(1,min(60,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_handoff_timeout_minutes','5') : 5) ?: 5))); ?>" required></div>
     <div><label for="hcops-cooldown-minutes">Agent cooldown after closing (minutes)</label><input id="hcops-cooldown-minutes" type="number" min="0" max="240" step="1" value="<?php echo esc_attr(max(0,min(240,absint(class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7') : 7)))); ?>" required></div>
     <button type="submit" id="hcops-save-assignment">Save workload policy</button>
    </form>
    <p class="hcops-policy-note">Agent Available / Unavailable status and active-work capacity remain shared across both products. HCK ticket auto-assignment and HelpCenter human-escalation auto-assignment are independent switches; when a switch is off, new work stays in that product's manual queue. The default capacity applies only when an agent has no individual limit; saved personal limits are preserved. Human handoff wait controls how long an unassigned HelpCenter escalation remains in the queue before an HCK follow-up is created; an assigned or connected agent stops that fallback. A follow-up ticket explicitly created by an agent remains assigned to that same agent regardless of the HCK automatic-assignment switch. Cooldown begins after an agent closes a HelpCenter human-support conversation. Each queue keeps priority-first, oldest-first ticket ordering. Capacity modes rank utilization and active load first; the optional response-speed tie-break is used only when both tied agents have at least five recent first-response samples. Agents without enough history are not compared on response speed. Fresh installations start with both automatic-assignment switches off; existing installations retain their previous routing until changed here.</p>
    <div class="hcops-toast" id="hcops-assignment-feedback" role="status"></div>
   </div></article>
   </section>
  <section class="hcops-panel" id="hcops-sla-panel" data-ops-panel="sla">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">SERVICE LEVEL MONITORING</span><h2>HCK SLA policies & breaches</h2><p>HCK first-response and resolution targets remain separate from HelpCenter human-handoff queue wait time. The live HCK breach list is also shown on the Operational Dashboard.</p></div>
   <?php if (current_user_can('manage_options') && defined('HCK_ADMIN')): ?>
   <script>window.hckData=window.hckData||{ajaxUrl:<?php echo wp_json_encode($ajax_url); ?>,nonce:<?php echo wp_json_encode($hck_nonce); ?>};</script>
   <?php include HCK_ADMIN.'sla.php'; ?>
   <?php endif; ?>
  </section>

  <?php if (current_user_can('manage_options') && defined('HCK_ADMIN') && defined('HC_PATH')): ?>
  <section class="hcops-panel" id="hcops-configuration-panel" data-ops-panel="configuration">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">PLATFORM CONFIGURATION</span><h2>Platform configuration</h2><p>These are the live editors, now owned by Support Operations. Provider credentials, R2 secrets, Cloudflare tokens and existing saved settings stay in their current protected stores.</p></div>
   <div class="hcops-config-shell">
    <nav class="hcops-config-tabs" role="tablist" aria-label="Platform configuration modules">
     <button type="button" class="hcops-config-tab is-active" role="tab" aria-selected="true" data-config-editor="r2" aria-controls="hcops-config-r2"><i class="fa-solid fa-database"></i><span>R2 file storage</span></button>
     <button type="button" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="cloudflare" aria-controls="hcops-config-cloudflare"><i class="fa-solid fa-cloud"></i><span>Cloudflare infrastructure</span></button>
     <button type="button" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="ai" aria-controls="hcops-config-ai"><i class="fa-solid fa-brain"></i><span>AI & knowledge base</span></button>
     <button type="button" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="ably" aria-controls="hcops-config-ably"><i class="fa-solid fa-tower-broadcast"></i><span>Ably realtime</span></button>
     <button type="button" class="hcops-config-tab" role="tab" aria-selected="false" data-config-editor="push" aria-controls="hcops-config-push"><i class="fa-solid fa-bell"></i><span>Push notifications</span></button>
    </nav>
    <div class="hcops-config-panels">
     <section class="hcops-config-content is-active" id="hcops-config-r2" data-config-panel="r2" role="tabpanel">
      <?php $hck_settings_section = 'r2-storage'; include HCK_ADMIN . 'operations/config-r2-storage.php'; ?>
     </section>
     <section class="hcops-config-content" id="hcops-config-cloudflare" data-config-panel="cloudflare" role="tabpanel" hidden>
      <?php $hck_settings_section = 'cloudflare'; include HCK_ADMIN . 'operations/config-cloudflare.php'; ?>
     </section>
     <section class="hcops-config-content" id="hcops-config-ai" data-config-panel="ai" role="tabpanel" hidden>
      <?php include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'; ?>
     </section>
     <section class="hcops-config-content" id="hcops-config-ably" data-config-panel="ably" role="tabpanel" hidden>
      <?php include HC_PATH . 'admin/operations/config-ably.php'; ?>
     </section>
     <section class="hcops-config-content" id="hcops-config-push" data-config-panel="push" role="tabpanel" hidden>
      <?php include HC_PATH . 'admin/web-push.php'; ?>
     </section>
    </div>
   </div>
   <p class="hcops-policy-note">HelpCenter and HCK keep their separate ticket/transcript stores. Ably remains realtime, WordPress/MySQL remains the live system of record, and Cloudflare remains the mirror/limited-read pilot. Saving credentials here does not enable a Cloudflare write cutover.</p>
 
  </section>
  <?php endif; ?>
  <section class="hcops-panel" id="hcops-history-panel" data-ops-panel="history">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">CONVERSATION HISTORY</span><h2>Unified conversation history</h2><p>Search saved AI chatbot conversations, HelpCenter human escalations and HCK tickets. Open a record here to inspect its recorded transcript; each product remains in its own data store.</p></div>
   <article class="hcops-card">
    <div class="hcops-ticket-toolbar">
     <input class="hcops-input" type="search" id="hcops-history-search" placeholder="Search ID, customer, email, subject or message…">
     <select class="hcops-select" id="hcops-history-source"><option value="all">All conversations</option><option value="ai">AI chatbot</option><option value="helpcenter">HelpCenter human support</option><option value="hck">HCK tickets</option></select>
     <button type="button" class="hcops-small-btn is-primary" id="hcops-history-search-button"><i class="fa-solid fa-magnifying-glass"></i> Search history</button>
    </div>
    <div class="hcops-history-layout">
     <div class="hcops-history-results" id="hcops-history-results"><div class="hcops-empty">Loading recent conversation history…</div></div>
     <div class="hcops-history-transcript" id="hcops-history-transcript"><div class="hcops-empty">Select a conversation to read its transcript.</div></div>
    </div>
   </article>
   <p class="hcops-footer-note">Transcript access is supervisor-only. Internal HCK notes are identified separately from customer-visible replies. The dashboard does not merge, rewrite or reassign historical records.</p>
  </section>

  <section class="hcops-panel" id="hcops-email-panel" data-ops-panel="email">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">EMAIL TEMPLATES & LIFECYCLE</span><h2>Central email template studio</h2><p>Edit the existing HelpCenter agent and HCK customer/agent emails here. Templates retain their original option keys and delivery handlers. Each template displays only the shortcodes actually used by that email.</p></div>
   <?php if (current_user_can('manage_options') && defined('HC_PATH') && defined('HCK_ADMIN')): ?>
    <?php include HC_PATH . 'admin/operations/email-templates.php'; ?>
    <div class="hcops-embedded-module-heading"><span class="hcops-eyebrow">HCK TICKET COMMUNICATION</span><h3>HCK email delivery, templates and lifecycle automation</h3><p>Ticket notifications and automation are saved using HCK's isolated settings handler.</p></div>
    <?php $hcops_hck_settings_embed = true; $hcops_hck_settings_section = 'automation'; include HCK_ADMIN . 'settings.php'; ?>
    <?php $hcops_hck_settings_section = 'email'; include HCK_ADMIN . 'settings.php'; ?>
    <?php unset($hcops_hck_settings_embed, $hcops_hck_settings_section); ?>
   <?php else: ?><div class="hcops-callout"><i class="fa-solid fa-lock"></i><span>Email template administration is restricted to site administrators.</span></div><?php endif; ?>
  </section>

  <section class="hcops-panel" id="hcops-settings-panel" data-ops-panel="settings">
   <div class="hcops-config-intro"><span class="hcops-eyebrow">GENERAL SUPPORT SETTINGS</span><h2>HelpCenter & HCK general settings</h2><p>Conversation file sharing, notification behavior, queue policies and attachment limits are organized by product. Separate settings forms prevent one product's save from overwriting the other.</p></div>
   <div class="hcops-embedded-module-heading"><span class="hcops-eyebrow">HELPCENTER HUMAN SUPPORT</span><h3>Conversation, queue & notification settings</h3><p>Controls for file sharing, HelpCenter attachments, waiting behavior, follow-up and global chat alerts.</p></div>
   <?php $hcops_support_settings_embed = true; include HC_ADMIN_PATH.'human-support.php'; unset($hcops_support_settings_embed); ?>
   <?php if (current_user_can('manage_options') && defined('HCK_ADMIN')): ?>
    <div class="hcops-embedded-module-heading"><span class="hcops-eyebrow">HCK TICKET SETTINGS</span><h3>Ticket behavior & attachments</h3><p>These settings affect HCK ticket uploads and customer workflows only. HelpCenter attachment limits remain in the section above.</p></div>
    <?php $hcops_hck_settings_embed = true; ?>
    <?php foreach (array('general','categories','identity','attachments') as $hcops_hck_settings_section): ?>
     <div class="hcops-hck-settings-module" data-hck-settings-module="<?php echo esc_attr($hcops_hck_settings_section); ?>">
      <?php include HCK_ADMIN . 'settings.php'; ?>
     </div>
    <?php endforeach; ?>
    <?php unset($hcops_hck_settings_embed, $hcops_hck_settings_section); ?>
   <?php endif; ?>
  </section>
  <p class="hcops-footer-note">Support Command Center · Existing MySQL records remain the live source of truth. Ably remains the realtime transport. Cloudflare remains the mirror / limited-read pilot.</p>
 </main>
</div>
<script>
(function(){
 'use strict';
 var root=document.getElementById('hc-support-command-center');if(!root)return;
 var ajax=root.dataset.ajax,opsNonce=root.dataset.nonce,hcNonce=root.dataset.hcNonce,hckNonce=root.dataset.hckNonce;
 var snapshot=null,product='all',range=30,assignmentPolicyDirty=false;
 var names={overview:'Operational dashboard',tickets:'Unified queue',agents:'Support agents',workload:'Workload & assignment',performance:'Analytics & feedback',sla:'SLA monitoring',configuration:'Configuration',history:'Conversation history',email:'Email templates',settings:'General settings'};
 function esc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
 function fmt(v){return Number(v||0).toLocaleString()}
 function ago(v){if(!v)return '—';var d=new Date(String(v).replace(' ','T'));if(isNaN(d.getTime()))return esc(v);return d.toLocaleString()}
 function setTab(key,write){if(!names[key])key='overview';root.querySelectorAll('[data-ops-tab]').forEach(function(b){b.classList.toggle('is-active',b.dataset.opsTab===key)});root.querySelectorAll('[data-ops-panel]').forEach(function(p){p.classList.toggle('is-active',p.dataset.opsPanel===key)});if(write!==false)history.replaceState(null,'','#'+key);root.querySelector('.hcops-topbar-title h1').textContent='Support Command Center · '+names[key];}
 root.querySelectorAll('[data-ops-tab]').forEach(function(b){b.addEventListener('click',function(){setTab(b.dataset.opsTab,true)})});
 root.querySelectorAll('[data-ops-go]').forEach(function(b){b.addEventListener('click',function(e){e.preventDefault();setTab(b.dataset.opsGo,true)})});
 var currentHash=(location.hash||'').replace('#',''),initial=currentHash.indexOf('configuration-')===0?'configuration':currentHash;if(initial==='ai'||initial==='integrations')initial='configuration';setTab(names[initial]?initial:'overview',false);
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
   panel.classList.toggle('is-active',active);
  });
  if(writeHash&&window.history&&window.history.replaceState){
   window.history.replaceState(null,'','#configuration-'+key);
  }
 }
 configButtons.forEach(function(button,index){
  button.setAttribute('tabindex',index===0?'0':'-1');
  button.addEventListener('click',function(){chooseConfigEditor(button,true)});
  button.addEventListener('keydown',function(event){
   if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
   event.preventDefault();
   var next=event.key==='Home'?0:(event.key==='End'?configButtons.length-1:(index+(event.key==='ArrowRight'?1:-1)+configButtons.length)%configButtons.length);
   configButtons[next].focus();chooseConfigEditor(configButtons[next],true);
  });
 });
 function initialConfigKey(){
  var match=(location.hash||'').match(/^#configuration-(r2|cloudflare|ai|ably|push)$/);
  return match?match[1]:'r2';
 }
 if(configButtons.length){
  var initialConfig=initialConfigKey();
  var initialButton=configButtons.find(function(button){return button.getAttribute('data-config-editor')===initialConfig})||configButtons[0];
  chooseConfigEditor(initialButton,false);
 }
 function req(action,data,nonce){var p=new URLSearchParams();p.set('action',action);p.set('nonce',nonce||opsNonce);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k].forEach(function(v){p.append(k+'[]',v)});else p.set(k,data[k])});return fetch(ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:p.toString()}).then(function(r){return r.json()}).then(function(r){if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'Request failed');return r.data})}
 function statusLabel(s){return String(s||'').replace(/_/g,' ').replace(/\b\w/g,function(c){return c.toUpperCase()})}
 function duration(seconds){seconds=Math.max(0,Number(seconds||0));var d=Math.floor(seconds/86400),h=Math.floor((seconds%86400)/3600),m=Math.floor((seconds%3600)/60);if(d)return d+'d '+h+'h';if(h)return h+'h '+m+'m';return m+'m'}
 function paintKpis(data){root.querySelectorAll('[data-kpi]').forEach(function(el){el.textContent=fmt(data[el.dataset.kpi])})}
 function renderLiveLists(){
  var ai=document.getElementById('hcops-ai-session-list'),sessions=snapshot.chatbot_sessions||[];
  if(ai)ai.innerHTML=sessions.length?sessions.slice(0,8).map(function(c){return '<div class="hcops-live-row hcops-ai-live-row"><div class="hcops-live-row-main"><strong>'+esc(c.visitor)+' · '+esc(c.title||'New conversation')+'</strong><small>'+fmt(c.message_count)+' messages · Session '+duration(c.session_age_seconds)+' · Idle '+duration(c.idle_seconds)+'</small><small class="hcops-ai-last-question"><b>Visitor:</b> '+esc(c.last_user_message||'No user message recorded')+'</small><small class="hcops-ai-last-answer"><b>Assistant:</b> '+esc(c.last_assistant_message||'No assistant reply recorded')+'</small></div><div class="hcops-live-row-side"><span>'+esc(ago(c.updated_at))+'</span><a class="hcops-link" href="'+esc(c.url)+'">Review <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No active AI conversations updated in the last 10 minutes.</div>';
  var queue=document.getElementById('hcops-escalation-queue-list'),waiting=(snapshot.tickets.helpcenter||[]).filter(function(t){return !Number(t.agent_id)&&['queued','active','waiting_agent'].indexOf(t.status)!==-1}).sort(function(a,b){return Number(b.queue_wait_seconds||0)-Number(a.queue_wait_seconds||0)});
  if(queue)queue.innerHTML=waiting.length?waiting.slice(0,8).map(function(t){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Human support request')+'</strong><small>'+esc(t.customer)+' · '+esc(statusLabel(t.status))+'</small></div><div class="hcops-live-row-side"><span>Waiting '+duration(t.queue_wait_seconds)+'</span><a class="hcops-link" href="'+esc(t.url)+'" target="_blank" rel="noopener">Open <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No unassigned HelpCenter human escalations are waiting.</div>';
  var hckUnassigned=document.getElementById('hcops-hck-unassigned-list'),hckWaiting=(snapshot.tickets.hck||[]).filter(function(t){return !Number(t.agent_id)&&['open','in_progress'].indexOf(t.status)!==-1}).sort(function(a,b){return String(a.created_at||'').localeCompare(String(b.created_at||''));});
  if(hckUnassigned)hckUnassigned.innerHTML=hckWaiting.length?hckWaiting.slice(0,8).map(function(t){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(t.number)+' · '+esc(t.subject)+'</strong><small>'+esc(t.customer)+' · '+esc(t.priority.toUpperCase())+'</small></div><div class="hcops-live-row-side"><span>Unassigned</span><a class="hcops-link" href="'+esc(t.url)+'" target="_blank" rel="noopener">Open ticket <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No unassigned actionable HCK tickets.</div>';
  var breach=document.getElementById('hcops-sla-breach-list'),rows=snapshot.sla_breaches||[];
  if(breach)breach.innerHTML=rows.length?rows.slice(0,8).map(function(t){return '<div class="hcops-live-row"><div class="hcops-live-row-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Support ticket')+'</strong><small>'+esc(t.customer)+' · '+esc(t.agent_name||'Unassigned')+' · '+esc(t.priority.toUpperCase())+'</small></div><div class="hcops-live-row-side"><span class="hcops-badge" style="background:#fff0f0;color:#b42318">'+esc(t.sla_breach_type||'SLA breach')+'</span><a class="hcops-link" href="'+esc(t.url)+'" target="_blank" rel="noopener">Open ticket <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div></div>'}).join(''):'<div class="hcops-empty">No currently overdue HCK first-response or resolution deadlines.</div>';
 }
 function renderMini(target,rows){var el=document.getElementById(target);if(!rows.length){el.innerHTML='<div class="hcops-empty">No current tickets in this queue.</div>';return;}el.innerHTML=rows.slice(0,5).map(function(t){return '<div class="hcops-mini-item"><div class="hcops-mini-item-main"><strong>'+esc(t.number)+' · '+esc(t.subject||'Support ticket')+'</strong><small>'+esc(t.customer)+' · '+esc(t.agent_name||'Unassigned')+'</small></div><span class="hcops-badge status-'+esc(t.status)+'">'+esc(statusLabel(t.status))+'</span></div>'}).join('')}
 function agentOptions(ticket){var agents=(snapshot&&snapshot.agents)||[];return '<option value="0" '+(!ticket.agent_id?'selected':'')+'>Unassigned</option>'+agents.map(function(a){var selected=Number(ticket.agent_id)===Number(a.id);var eligible=ticket.source==='helpcenter'?a.hc_eligible:a.hck_eligible;if(!eligible&&!selected)return '';var disabled=ticket.source==='helpcenter'&&!a.online&&!selected;return '<option value="'+a.id+'" '+(selected?'selected':'')+(disabled?' disabled':'')+''+esc(a.name)+' · '+esc(a.routing_label||(a.online?'Online':'Offline'))+' · '+(a.active==null?'?':a.active)+'/'+a.capacity+'</option>'}).join('')}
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
   var load=a.active==null?'Unavailable':a.active;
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
   var capacityWarning=a.capacity_mirror_status==='mismatch'
    ? '<div class="hcops-agent-capacity-warning">Shared capacity '+fmt(a.capacity)+' is authoritative; legacy HCK setting is '+fmt(a.legacy_capacity)+'. The shared value is used for both queues.</div>'
    : '';
   return '<article class="hcops-agent-card"><div class="hcops-agent-card-head"><span class="hcops-agent-avatar">'+esc((a.name||'?').trim().charAt(0).toUpperCase())+'</span><span class="hcops-agent-identity"><strong>'+esc(a.name)+'</strong><small>'+esc(a.email)+'</small></span><span><span class="hcops-agent-status '+(ready?'is-online':'')+'">'+esc(state)+'</span><small class="hcops-agent-routing-reason">'+esc(a.routing_reason||'')+'</small></span></div><div class="hcops-agent-product-routing">'+productLine('HelpCenter',a,'hc')+productLine('HCK',a,'hck')+'</div><div class="hcops-meter"><span style="width:'+(a.utilisation==null?0:a.utilisation)+'%"></span></div><div class="hcops-agent-load"><span>Shared workload</span><strong>'+esc(load)+' / '+fmt(a.capacity)+'</strong></div><div class="hcops-agent-metrics"><div><strong>'+fmt(a.resolved_30d)+'</strong><small>Resolved · 30d</small></div><div><strong>'+esc(trend)+'</strong><small>Resolved · 7d / prior 7d</small></div><div><strong>'+fmt(a.overdue)+'</strong><small>Overdue HCK</small></div><div><strong>'+esc(avg)+'</strong><small>Avg first reply · HCK</small></div><div><strong>'+esc(resolution)+'</strong><small>Avg resolution · HCK</small></div><div><strong>'+esc(heartbeat)+'</strong><small>Last heartbeat · 35s freshness window</small></div><div><strong>'+esc(available)+'</strong><small>Current availability session</small></div></div>'+capacityWarning+'<div class="hcops-agent-capacity-edit"><label for="hcops-cap-'+a.id+'">Shared limit</label><input id="hcops-cap-'+a.id+'" type="number" min="1" max="500" value="'+a.capacity+'" data-capacity-input="'+a.id+'"><button class="hcops-small-btn" type="button" data-capacity-save="'+a.id+'">Save</button><span class="hcops-assignment-state" data-capacity-status="'+a.id+'"></span></div></article>';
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
 function renderWorkloadIntelligence(){
  var s=snapshot&&snapshot.summary?snapshot.summary:{},agents=snapshot&&snapshot.agents?snapshot.agents:[];
  var load=document.getElementById('hcops-intel-load'),util=document.getElementById('hcops-intel-utilisation');
  if(load)load.textContent=fmt(s.combined_workload)+' / '+fmt(s.capacity_total);
  if(util)util.textContent=s.capacity_utilisation==null?'Utilisation unavailable':'Combined capacity utilisation · '+fmt(s.capacity_utilisation)+'%';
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
   explanation.textContent='Readiness is evaluated separately for HelpCenter and HCK. Both still consume the same verified active-work capacity; product eligibility and auto-assignment switches are independent.'+(mismatch?' '+fmt(mismatch)+' agent(s) have a legacy HCK capacity value that differs from the authoritative shared capacity map.':'');
  }
 }

 function renderActiveAgents(){
  var box=document.getElementById('hcops-active-agent-list');
  if(!box)return;
  var agents=(snapshot&&snapshot.agents||[]).filter(function(a){return !!a.online;});
  if(!agents.length){box.innerHTML='<div class="hcops-empty">No agents are currently marked available with a fresh heartbeat.</div>';return;}
  box.innerHTML=agents.map(function(a){
   var activeWork=a.active===null?'—':fmt(a.active);
   var customerWait=Number(a.customer_waiting_count||0),agentWait=Number(a.agent_waiting_count||0);
   var maxCustomerWait=Number(a.longest_customer_wait_seconds||0),maxAgentWait=Number(a.longest_agent_wait_seconds||0);
   return '<article class="hcops-active-agent-card"><div class="hcops-active-agent-top"><strong>'+esc(a.name)+'</strong><small>AVAILABLE</small></div><div class="hcops-active-agent-meta"><span>Available for '+duration(a.current_available_seconds)+'</span><span>Available today '+duration(a.available_seconds_today)+'</span><span>Shared load '+activeWork+' / '+fmt(a.capacity)+'</span></div><div class="hcops-active-agent-stats"><div><strong>'+activeWork+'</strong><small>Active tickets / chats</small></div><div><strong>'+fmt(a.resolved_30d)+'</strong><small>Tickets handled · resolved in 30d</small></div><div><strong>'+fmt(customerWait)+'</strong><small>Customers waiting for agent</small></div><div><strong>'+fmt(agentWait)+'</strong><small>Customers to reply</small></div><div><strong>'+fmt(a.followups_30d)+'</strong><small>Follow-ups created · 30d</small></div></div><div class="hcops-active-agent-meta"><span>Longest customer wait: '+(maxCustomerWait?duration(maxCustomerWait):'—')+'</span><span>Longest time awaiting customer: '+(maxAgentWait?duration(maxAgentWait):'—')+'</span></div></article>';
  }).join('');
 }
 function renderFeedback(){
  var box=document.getElementById('hcops-feedback-grid'),data=snapshot&&snapshot.feedback;
  if(!box||!data)return;
  var ai=data.helpcenter||{},hck=data.hck||{};
  function recent(rows,formatter){return rows&&rows.length?rows.slice(0,4).map(formatter).join(''):'<p>No customer feedback recorded in this period.</p>';}
  box.innerHTML='<section class="hcops-feedback-product"><h4>HelpCenter AI feedback · last 30 days</h4><div class="hcops-feedback-kpis"><div><strong>'+fmt(ai.total)+'</strong><small>Responses</small></div><div><strong>'+fmt(ai.helpful)+'</strong><small>Helpful</small></div><div><strong>'+fmt(ai.not_helpful)+'</strong><small>Not helpful</small></div></div><div class="hcops-feedback-recent">'+recent(ai.recent,function(x){return '<p><strong>'+esc(statusLabel(x.rating))+'</strong> · '+esc(x.comment||'No comment')+'<br><small>'+esc(ago(x.created_at))+'</small></p>'})+'</div></section>'+
   '<section class="hcops-feedback-product"><h4>HCK ticket satisfaction · last 30 days</h4><div class="hcops-feedback-kpis"><div><strong>'+fmt(hck.total)+'</strong><small>Ratings</small></div><div><strong>'+(hck.average_rating===null?'—':Number(hck.average_rating).toFixed(2)+'/5')+'</strong><small>Average</small></div><div><strong>'+fmt(hck.needs_help)+'</strong><small>Needs more help</small></div></div><div class="hcops-feedback-recent">'+recent(hck.recent,function(x){return '<p><strong>'+fmt(x.rating)+'/5 stars</strong> · '+esc(x.resolved==='no'?'Needs more help':'Resolved')+' · '+esc(x.comment||'No comment')+'<br><small>Ticket #'+fmt(x.ticket_id)+' · '+esc(ago(x.created_at))+'</small></p>'})+'</div></section>';
 }
 function historySearch(){
  var box=document.getElementById('hcops-history-results');
  if(!box)return;
  box.innerHTML='<div class="hcops-empty">Searching conversation history…</div>';
  req('hc_ops_history_search',{q:document.getElementById('hcops-history-search').value||'',source:document.getElementById('hcops-history-source').value||'all'})
   .then(function(data){
    var rows=data.results||[];
    box.innerHTML=rows.length?rows.map(function(x){return '<button type="button" class="hcops-history-item" data-history-type="'+esc(x.type)+'" data-history-id="'+Number(x.id)+'"><span class="hcops-history-type">'+esc(x.type)+'</span><strong>'+esc(x.number)+' · '+esc(x.title)+'</strong><small>'+esc(x.customer)+' · '+esc(statusLabel(x.status))+' · '+esc(ago(x.updated_at))+'</small><p>'+esc(x.preview||'No message preview available')+'</p></button>'}).join(''):'<div class="hcops-empty">No matching conversation or ticket records were found.</div>';
   })
   .catch(function(error){box.innerHTML='<div class="hcops-empty">'+esc(error.message)+'</div>';});
 }
 function historyDetail(type,id,button){
  var box=document.getElementById('hcops-history-transcript');
  root.querySelectorAll('.hcops-history-item').forEach(function(x){x.classList.toggle('is-selected',x===button)});
  box.innerHTML='<div class="hcops-empty">Loading transcript…</div>';
  req('hc_ops_history_detail',{type:type,id:id}).then(function(data){
   var rows=data.messages||[];
   box.innerHTML='<h3 class="hcops-transcript-title">'+esc(statusLabel(type))+' #'+Number(id)+' · '+fmt(data.count)+' messages</h3>'+
    (rows.length?rows.map(function(m){var internal=!!m.is_internal;return '<article class="hcops-transcript-message '+(internal?'is-internal':'')+'"><header><strong>'+esc(internal?'Internal note':statusLabel(m.sender_type))+(m.sender_name?' · '+esc(m.sender_name):'')+'</strong><time>'+esc(ago(m.created_at))+'</time></header><p>'+esc(m.content)+'</p></article>'}).join(''):'<div class="hcops-empty">No messages are recorded for this item.</div>');
  }).catch(function(error){box.innerHTML='<div class="hcops-empty">'+esc(error.message)+'</div>';});
 }
 function bindHckSettingsForms(){
  root.querySelectorAll('form[id^="hcops-hck-settings-"]').forEach(function(form){
   if(form.dataset.hcopsBound==='1')return;
   form.dataset.hcopsBound='1';
   var status=document.createElement('span');status.className='hcops-hck-save-status';status.setAttribute('role','status');
   var actions=form.querySelector('.hck-admin-form-actions');if(actions)actions.appendChild(status);
   form.addEventListener('submit',function(event){
    event.preventDefault();
    var button=form.querySelector('button[type="submit"]'),payload=new FormData(form);
    payload.append('action','hck_save_settings');payload.append('nonce',window.hckData&&window.hckData.nonce?window.hckData.nonce:'');
    form.querySelectorAll('input[type="checkbox"]').forEach(function(input){if(!input.checked)payload.set(input.name,'0');});
    if(button)button.disabled=true;status.textContent='Saving this HCK settings section…';
    fetch(window.hckData&&window.hckData.ajaxUrl?window.hckData.ajaxUrl:ajax,{method:'POST',credentials:'same-origin',body:payload})
     .then(function(response){return response.json();})
     .then(function(result){if(!result||!result.success)throw new Error(result&&result.data&&result.data.message?result.data.message:'HCK settings could not be saved.');status.textContent='Saved. Other HCK/HelpCenter settings were not changed.';})
     .catch(function(error){status.textContent=error.message||'Save failed.';})
     .finally(function(){if(button)button.disabled=false;});
   });
  });
 }
 function render(){
  if(!snapshot)return;paintKpis(snapshot.summary||{});
  document.getElementById('hcops-last-updated').textContent='Updated '+ago(snapshot.generated_at);
  renderMini('hcops-overview-hc',snapshot.tickets.helpcenter||[]);
  renderMini('hcops-overview-hck',snapshot.tickets.hck||[]);
  renderWorkloadIntelligence();renderDispatchDiagnostics(snapshot.dispatch_diagnostics);renderLiveLists();renderActiveAgents();renderFeedback();buildStatusFilter();renderTicketList();renderPerformance();bindHckSettingsForms();
  if(!assignmentPolicyDirty&&snapshot.settings){var cooldown=document.getElementById('hcops-cooldown-minutes'),handoff=document.getElementById('hcops-handoff-timeout-minutes'),defaultCapacity=document.getElementById('hcops-default-capacity'),routing=document.getElementById('hcops-assignment-strategy'),agingEnabled=document.getElementById('hcops-queue-aging-enabled'),agingInterval=document.getElementById('hcops-queue-aging-interval');if(cooldown)cooldown.value=Number(snapshot.settings.cooldown_minutes||0);if(handoff)handoff.value=Number(snapshot.settings.handoff_timeout_minutes||5);if(defaultCapacity)defaultCapacity.value=Number(snapshot.settings.default_workload_capacity||1);if(routing){var strategy=snapshot.settings.routing_strategy||'lowest_count';routing.value=['capacity_balanced','capacity_performance'].indexOf(strategy)!==-1?strategy:'lowest_count';}if(agingEnabled)agingEnabled.checked=!!snapshot.settings.queue_aging_enabled;if(agingInterval)agingInterval.value=Number(snapshot.settings.queue_aging_interval_minutes||30);var hcAuto=document.getElementById('hcops-helpcenter-auto-assign'),hckAuto=document.getElementById('hcops-hck-auto-assign');if(hcAuto)hcAuto.checked=!!snapshot.settings.helpcenter_auto_assign;if(hckAuto)hckAuto.checked=!!snapshot.settings.hck_auto_assign;}
 
 }
 function refresh(){var btn=document.getElementById('hcops-refresh');if(btn){btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-rotate fa-spin"></i><span>Refreshing…</span>'}req('hc_ops_snapshot',{range:range}).then(function(data){snapshot=data;render()}).catch(function(e){document.getElementById('hcops-last-updated').textContent=e.message}).finally(function(){if(btn){btn.disabled=false;btn.innerHTML='<i class="fa-solid fa-rotate"></i><span>Refresh data</span>'}})}
 document.getElementById('hcops-refresh').addEventListener('click',refresh);
 var historySearchButton=document.getElementById('hcops-history-search-button');
 if(historySearchButton)historySearchButton.addEventListener('click',historySearch);
 var historyInput=document.getElementById('hcops-history-search');
 if(historyInput)historyInput.addEventListener('keydown',function(event){if(event.key==='Enter'){event.preventDefault();historySearch();}});
 var historySource=document.getElementById('hcops-history-source');
 if(historySource)historySource.addEventListener('change',historySearch);
 var historyResults=document.getElementById('hcops-history-results');
 if(historyResults)historyResults.addEventListener('click',function(event){var button=event.target.closest('[data-history-type]');if(button)historyDetail(button.dataset.historyType,Number(button.dataset.historyId),button);});
 if(initial==='history')historySearch();
 document.getElementById('hcops-performance-range').addEventListener('change',function(){range=parseInt(this.value,10)||30;refresh()});
 var assignmentForm=document.getElementById('hcops-assignment-form');
 if(assignmentForm){
  ['hcops-helpcenter-auto-assign','hcops-hck-auto-assign','hcops-cooldown-minutes','hcops-handoff-timeout-minutes','hcops-default-capacity','hcops-assignment-strategy','hcops-queue-aging-enabled','hcops-queue-aging-interval'].forEach(function(id){var input=document.getElementById(id);if(input){input.addEventListener('change',function(){assignmentPolicyDirty=true;});input.addEventListener('input',function(){assignmentPolicyDirty=true;});}});
  assignmentForm.addEventListener('submit',function(e){
   e.preventDefault();
   var button=document.getElementById('hcops-save-assignment'),feedback=document.getElementById('hcops-assignment-feedback'),cooldown=parseInt(document.getElementById('hcops-cooldown-minutes').value,10);
   var handoffTimeout=parseInt(document.getElementById('hcops-handoff-timeout-minutes').value,10),defaultCapacity=parseInt(document.getElementById('hcops-default-capacity').value,10);
   var routingStrategy=document.getElementById('hcops-assignment-strategy').value;
   var queueAgingEnabled=document.getElementById('hcops-queue-aging-enabled'),queueAgingInterval=parseInt(document.getElementById('hcops-queue-aging-interval').value,10);
   var hcAuto=document.getElementById('hcops-helpcenter-auto-assign'),hckAuto=document.getElementById('hcops-hck-auto-assign');
   if(!Number.isFinite(cooldown)||cooldown<0||cooldown>240){feedback.textContent='Enter a cooldown between 0 and 240 minutes.';return;}
   if(!Number.isFinite(handoffTimeout)||handoffTimeout<1||handoffTimeout>60){feedback.textContent='Enter a human handoff wait between 1 and 60 minutes.';return;}
   if(!Number.isFinite(defaultCapacity)||defaultCapacity<1||defaultCapacity>500){feedback.textContent='Enter a default capacity between 1 and 500.';return;}
   if(['capacity_balanced','capacity_performance','lowest_count'].indexOf(routingStrategy)===-1){feedback.textContent='Choose a valid agent distribution strategy.';return;}
   if(!Number.isFinite(queueAgingInterval)||queueAgingInterval<1||queueAgingInterval>1440){feedback.textContent='Enter a queue-aging interval between 1 and 1440 minutes.';return;}
   button.disabled=true;feedback.textContent='Saving workload and assignment settings…';
   req('hc_ops_save_assignment',{
    strategy:routingStrategy,
    queue_aging_enabled:queueAgingEnabled&&queueAgingEnabled.checked?'1':'0',
    queue_aging_interval_minutes:queueAgingInterval,
    cooldown:cooldown,
    handoff_timeout_minutes:handoffTimeout,
    default_workload_capacity:defaultCapacity,
    helpcenter_auto_assign:hcAuto&&hcAuto.checked?'1':'0',
    hck_auto_assign:hckAuto&&hckAuto.checked?'1':'0'
   }).then(function(data){assignmentPolicyDirty=false;feedback.textContent=data.message||'Workload policy saved.';refresh()})
    .catch(function(err){feedback.textContent=err.message})
    .finally(function(){button.disabled=false;});
  });
 }
 document.getElementById('hcops-product-switch').addEventListener('click',function(e){var b=e.target.closest('[data-product]');if(!b)return;product=b.dataset.product;this.querySelectorAll('button').forEach(function(x){x.classList.toggle('is-active',x===b)});buildStatusFilter();renderTicketList()});
 ['hcops-ticket-search','hcops-ticket-status','hcops-ticket-priority'].forEach(function(id){document.getElementById(id).addEventListener(id==='hcops-ticket-search'?'input':'change',renderTicketList)});
 document.getElementById('hcops-ticket-list').addEventListener('click',function(e){
  var save=e.target.closest('[data-assign-save]');if(save){var card=save.closest('[data-ticket]'),id=card.dataset.ticket,source=card.dataset.source||product,agent=card.querySelector('[data-assign-select]').value,state=card.querySelector('.hcops-assignment-state');save.disabled=true;state.textContent='Saving…';
   var call=source==='helpcenter'?req('hc_ai_escalation_transfer',{ticket_id:id,agent_id:agent},hcNonce):req('hck_bulk_assign_tickets',{ticket_ids:[id],agent_id:agent},hckNonce);
   call.then(function(d){state.textContent=d.message||'Assignment saved.';refresh()}).catch(function(err){state.textContent=err.message}).finally(function(){save.disabled=false});
  }
 });
 document.getElementById('hcops-performance-grid').addEventListener('click',function(e){
  var b=e.target.closest('[data-capacity-save]');if(!b)return;var id=b.dataset.capacitySave,input=document.getElementById('hcops-cap-'+id),status=document.querySelector('[data-capacity-status="'+id+'"]');b.disabled=true;status.textContent='Saving…';
  req('hc_ops_save_capacity',{agent_id:id,capacity:input.value}).then(function(d){status.textContent=d.message;refresh()}).catch(function(err){status.textContent=err.message}).finally(function(){b.disabled=false});
 });
 refresh();
 // Keep the operational summary current without forcing the user to reload the page.
 window.setInterval(function(){if(document.visibilityState==='visible')refresh()},60000);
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
<?php if (current_user_can('manage_options') && class_exists('HC_Web_Push')) HC_Web_Push::print_client_bootstrap(false); ?>
</body>
</html>
