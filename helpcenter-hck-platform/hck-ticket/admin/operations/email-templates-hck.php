<?php
if (!defined('ABSPATH') || !defined('HCK_ADMIN')) exit;
if (!current_user_can('manage_options')) {
    wp_die('Administrator access is required to manage email templates.', 'Email Templates', array('response' => 403));
}

$hcops_hck_embed = true;
?>
<script>
window.hckData = window.hckData || {
  ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
  nonce: <?php echo wp_json_encode(wp_create_nonce('hck_nonce')); ?>
};
</script>
<div class="hck-email-templates-page">
  <header class="hck-email-templates-hero">
    <span class="hck-email-templates-icon"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i></span>
    <div><h1>Email Templates</h1><p>One place to manage every HCK Ticket and HelpCenter message. Changes continue using each product's existing saved settings and delivery workflow.</p></div>
  </header>

  <section class="hck-email-templates-group">
    <div class="hck-email-templates-group-heading"><span class="hck-email-templates-group-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span><div><h2>HCK Ticket email settings</h2><p>Customer/agent email notifications and ticket lifecycle messages.</p></div></div>
    <?php
    $hcops_hck_settings_section = 'automation';
    include HCK_ADMIN . 'settings.php';
    $hcops_hck_settings_section = 'email';
    include HCK_ADMIN . 'settings.php';
    ?>
  </section>

  <section class="hck-email-templates-group hck-helpcenter-email-templates">
    <div class="hck-email-templates-group-heading"><span class="hck-email-templates-group-icon"><i class="fa-solid fa-life-ring" aria-hidden="true"></i></span><div><h2>HelpCenter email settings</h2><p>Agent invitations and password resets, email follow-up replies and attachments, private side-conversation updates, and contact-form notifications.</p></div></div>
    <?php
    if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/email-template-data.php')) {
        require_once HC_PATH . 'admin/operations/email-template-data.php';
        include HC_PATH . 'admin/operations/email-templates-helpcenter.php';
    } else {
        echo '<div class="hck-admin-card"><div class="hck-admin-card-body"><p>HelpCenter email templates are unavailable because the HelpCenter module is not loaded.</p></div></div>';
    }
    ?>
  </section>
</div>
<style id="hck-unified-email-templates-v0271">
.hck-email-templates-page{display:grid;gap:18px;min-width:0;max-width:1320px;margin:0 auto;padding:6px 0 28px;color:#25334a}
.hck-email-templates-hero{display:flex;align-items:center;gap:14px;min-width:0;padding:18px 20px;border:1px solid #e4e8f1;border-radius:14px;background:linear-gradient(115deg,#fff 0%,#f7f8ff 100%);box-shadow:0 4px 14px rgba(31,42,68,.045)}
.hck-email-templates-icon{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;border-radius:12px;background:#eeedff;color:#574fc1;font-size:17px}
.hck-email-templates-hero h1{margin:0;color:#202c43;font-size:21px;line-height:1.25;font-weight:800;letter-spacing:-.025em}
.hck-email-templates-hero p{max-width:800px;margin:5px 0 0;color:#738198;font-size:11px;line-height:1.55}
.hck-email-templates-group{min-width:0;padding:16px;border:1px solid #e3e8f0;border-radius:14px;background:#f8f9fc;box-shadow:0 3px 12px rgba(31,42,68,.035)}
.hck-email-templates-group-heading{display:flex;align-items:center;gap:11px;margin:0 0 14px}
.hck-email-templates-group-icon{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:10px;background:#eef0ff;color:#5146bd}
.hck-email-templates-group-heading h2{margin:0;color:#29374e;font-size:14px;font-weight:800;line-height:1.35}
.hck-email-templates-group-heading p{margin:3px 0 0;color:#7b8799;font-size:10px;line-height:1.5}
.hck-email-templates-group>.hck-admin-card{margin:0 0 12px}
.hck-email-templates-group>.hck-admin-card:last-child{margin-bottom:0}
.hck-email-templates-group .hck-admin-card-head h2{font-size:13px}
.hck-email-templates-group .hck-settings-workspace-nav,
.hck-email-templates-group .hck-settings-workspace-intro{display:none!important}
.hck-email-templates-group .hck-admin-card-body{min-width:0}
.hck-helpcenter-email-templates .hcops-native-settings{min-width:0;width:100%;max-width:100%;color:#25334a}
.hck-helpcenter-email-templates .hcops-native-settings-head{margin:0 0 12px;padding:0 2px}
.hck-helpcenter-email-templates .hcops-native-settings-head h2{margin:0;color:#29374e;font-size:15px;line-height:1.35}
.hck-helpcenter-email-templates .hcops-native-settings-head p{margin:5px 0 0;color:#7b8799;font-size:10px;line-height:1.55}
.hck-helpcenter-email-templates #hc-agent-templates.hc-agents-disclosure{min-width:0;max-width:100%;margin:0;border:1px solid #e2e7f0;border-radius:12px;background:#fff;overflow:hidden;box-shadow:0 3px 10px rgba(31,42,68,.035)}
.hck-helpcenter-email-templates #hc-agent-templates>summary{display:grid;grid-template-columns:34px minmax(0,1fr) 20px;align-items:center;gap:10px;padding:11px 13px;list-style:none;background:#fff;cursor:pointer}
.hck-helpcenter-email-templates #hc-agent-templates>summary::-webkit-details-marker{display:none}
.hck-helpcenter-email-templates #hc-agent-templates>summary .hc-template-disclosure-icon{display:grid;place-items:center;width:34px;height:34px;border-radius:9px;background:#f0efff;color:#5146bd}
.hck-helpcenter-email-templates #hc-agent-templates>summary .hc-template-disclosure-copy{display:grid;gap:3px;min-width:0}
.hck-helpcenter-email-templates #hc-agent-templates>summary strong{color:#29374e;font-size:11px}
.hck-helpcenter-email-templates #hc-agent-templates>summary small{color:#8390a3;font-size:9px;line-height:1.4}
.hck-helpcenter-email-templates #hc-agent-templates>summary .hc-template-disclosure-chevron{margin-left:auto;color:#8793a8;font-size:10px}
.hck-helpcenter-email-templates #hc-agent-templates[open]>summary{border-bottom:1px solid #edf0f5}
.hck-helpcenter-email-templates #hc-agent-templates-panel{padding:14px;border:0;background:#fff}
.hck-helpcenter-email-templates #hc-agent-templates-panel .hc-template-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(260px,.95fr);gap:14px}
.hck-helpcenter-email-templates #hc-agent-templates-panel .hc-template-preview{position:relative;top:auto;min-width:0;max-width:100%}
.hck-helpcenter-email-templates .hcops-helpcenter-template-library{margin-top:14px;padding:13px;border:1px solid #e4e8f0;border-radius:12px;background:#f8f9fc}
.hck-helpcenter-email-templates .hcops-native-template-heading h3{margin:0;color:#29374e;font-size:13px}
.hck-helpcenter-email-templates .hcops-native-template-heading p{margin:4px 0 10px;color:#7b8799;font-size:10px;line-height:1.5}
.hck-helpcenter-email-templates .hcops-email-template-editor{min-width:0;margin:8px 0;border:1px solid #e2e7ef;border-radius:10px;background:#fff;overflow:hidden}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary{display:grid;grid-template-columns:32px minmax(0,1fr) 18px;align-items:center;gap:9px;padding:10px 11px;list-style:none;cursor:pointer}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary::-webkit-details-marker{display:none}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary:before,
.hck-helpcenter-email-templates .hcops-email-template-editor>summary:after{display:none!important;content:none!important}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary .hcops-template-summary-icon{display:grid;place-items:center;flex:0 0 32px;width:32px;height:32px;margin:0;border-radius:8px;background:#f0efff;color:#5a51c6}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary .hcops-template-summary-copy{display:grid;gap:3px;min-width:0;margin:0}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary .hcops-template-summary-copy strong{color:#29374e;font-size:11px;line-height:1.35}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary .hcops-template-summary-copy small{color:#7b8799;font-size:9px;line-height:1.4}
.hck-helpcenter-email-templates .hcops-email-template-editor>summary .hcops-template-chevron{display:grid;place-items:center;margin-left:auto;color:#8994a6;font-size:10px}
.hck-helpcenter-email-templates .hcops-email-template-editor[open]>summary{border-bottom:1px solid #edf0f5;background:#fbfcff}
.hck-helpcenter-email-templates .hcops-email-template-editor>label,
.hck-helpcenter-email-templates .hcops-email-template-editor>.hcops-template-tokens{display:block;margin:11px}
.hck-helpcenter-email-templates .hcops-email-template-editor input.large-text,
.hck-helpcenter-email-templates .hcops-email-template-editor textarea.large-text{width:100%;max-width:100%;min-width:0;box-sizing:border-box}
.hck-email-templates-page .hc-template-save{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:13px;padding:12px;border:1px solid #e4e8f0;border-radius:10px;background:#fafbfe}
@media(max-width:900px){.hck-helpcenter-email-templates #hc-agent-templates-panel .hc-template-layout{grid-template-columns:minmax(0,1fr)}}
@media(max-width:680px){
 .hck-email-templates-page{gap:12px}
 .hck-email-templates-hero{align-items:flex-start;padding:14px}
 .hck-email-templates-hero h1{font-size:18px}
 .hck-email-templates-group{padding:11px}
 .hck-helpcenter-email-templates #hc-agent-templates>summary{grid-template-columns:30px minmax(0,1fr) 18px;gap:7px;padding:9px}
 .hck-helpcenter-email-templates #hc-agent-templates-panel{padding:10px}
 .hck-helpcenter-email-templates .hcops-helpcenter-template-library{padding:9px}
 .hck-helpcenter-email-templates .hcops-email-template-editor>summary{grid-template-columns:30px minmax(0,1fr) 18px;gap:7px;padding:9px}
 .hck-email-templates-page .hc-template-save{align-items:stretch;flex-direction:column}
 .hck-email-templates-page .hc-template-save button{width:100%;justify-content:center}
}
</style>
<?php
unset($hcops_hck_settings_section, $hcops_hck_embed);
