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
    <div><h1>Email Templates</h1><p>Manage HelpCenter and HCK Ticket email notifications in one continuous template library. Each product retains its existing secure saving and delivery workflow.</p></div>
  </header>
  <div class="hck-email-templates-stream">
    <?php
    $hcops_hck_settings_section = 'email';
    include HCK_ADMIN . 'settings.php';
    ?>
    <?php
    if (defined('HC_PATH') && is_file(HC_PATH . 'admin/operations/email-template-data.php')) {
        require_once HC_PATH . 'admin/operations/email-template-data.php';
        include HC_PATH . 'admin/operations/email-templates-helpcenter.php';
    } else {
        echo '<div class="hck-admin-card"><div class="hck-admin-card-body"><p>HelpCenter email templates are unavailable because the HelpCenter module is not loaded.</p></div></div>';
    }
    ?>
  </div>
</div>
<style id="hck-unified-email-templates-v0273">
.hck-email-templates-page{display:grid;gap:14px;min-width:0;max-width:1320px;margin:0 auto;padding:6px 0 28px;color:#25334a}
.hck-email-templates-hero{display:flex;align-items:center;gap:14px;min-width:0;padding:18px 20px;border:1px solid #e4e8f1;border-radius:14px;background:linear-gradient(115deg,#fff 0%,#f7f8ff 100%);box-shadow:0 4px 14px rgba(31,42,68,.045)}
.hck-email-templates-icon{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;border-radius:12px;background:#eeedff;color:#574fc1;font-size:17px}
.hck-email-templates-hero h1{margin:0;color:#202c43;font-size:21px;line-height:1.25;font-weight:800;letter-spacing:-.025em}
.hck-email-templates-hero p{max-width:800px;margin:5px 0 0;color:#738198;font-size:11px;line-height:1.55}
.hck-email-templates-stream{display:grid;gap:12px;min-width:0}
.hck-email-templates-stream>.hck-admin-card{margin:0}
.hck-email-templates-stream>#hck-setting-email{margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;overflow:visible!important}
.hck-email-templates-stream>#hck-setting-email>.hck-admin-card-head{display:none!important}
.hck-email-templates-stream>#hck-setting-email>.hck-admin-card-body{min-width:0;padding:0!important}
.hck-email-templates-stream #hckEmailSettingsForm>.hck-admin-field-group:first-child{margin:0 0 14px!important;padding:14px 16px!important;border:1px solid #e3e8f0!important;border-radius:12px!important;background:#fff!important;box-shadow:0 3px 12px rgba(31,42,68,.035)!important}
.hck-email-templates-stream #hckEmailSettingsForm>.hck-admin-field-group:nth-child(2){margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important}
.hck-email-templates-stream #hckEmailSettingsForm>.hck-admin-field-group:nth-child(2)>h3{margin:0 0 5px!important;padding:0!important;color:#29374e!important;font-size:14px!important;font-weight:800!important}
.hck-email-templates-stream #hckEmailSettingsForm>.hck-admin-field-group:nth-child(2)>p{margin:0 0 12px!important;color:#7b8799!important;font-size:10px!important;line-height:1.5!important}
.hck-email-templates-stream #hckEmailSettingsForm .hck-email-template{width:100%;box-sizing:border-box}
.hck-email-templates-stream #hckEmailSettingsForm .hck-admin-form-actions{margin:10px 0 0!important;padding:10px 0 0!important;border-top:1px solid #e8ebf2!important}
.hck-email-templates-stream .hck-admin-card-head h2{font-size:13px}
.hck-email-templates-stream .hck-admin-card-body{min-width:0}
.hck-email-templates-stream .hck-settings-workspace-nav,.hck-email-templates-stream .hck-settings-workspace-intro{display:none!important}
.hck-email-templates-stream .hcops-native-settings{min-width:0;width:100%;max-width:100%;color:#25334a}
.hck-email-templates-stream .hcops-helpcenter-template-library{display:grid;gap:0;min-width:0}
.hck-email-templates-stream .hcops-email-template-editor{min-width:0;margin:0 0 10px;border:1px solid #E2E8F0;border-radius:10px;overflow:hidden;background:#fff}
.hck-email-templates-stream .hcops-email-template-editor>summary{display:flex;align-items:center;gap:10px;min-height:60px;padding:14px 18px;list-style:none;background:#F8FAFC;color:#0F172A;font-size:13px;font-weight:600;cursor:pointer}
.hck-email-templates-stream .hcops-email-template-editor>summary::-webkit-details-marker{display:none}
.hck-email-templates-stream .hcops-email-template-editor>summary::marker{display:none;content:""}
.hck-email-templates-stream .hcops-email-template-editor>summary:before,.hck-email-templates-stream .hcops-email-template-editor>summary:after{display:none!important;content:none!important}
.hck-email-templates-stream .hcops-email-template-editor>summary:hover{background:#F1F5F9}
.hck-email-templates-stream .hcops-email-template-editor>summary .hcops-template-summary-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 32px;width:32px;height:32px;margin:0;border-radius:8px;background:#6366F1;color:#fff;font-size:14px}
.hck-email-templates-stream .hcops-email-template-editor>summary .hcops-template-summary-copy{display:grid;gap:3px;min-width:0;margin:0}
.hck-email-templates-stream .hcops-email-template-editor>summary .hcops-template-summary-copy strong{color:#0F172A;font-size:13px;font-weight:600;line-height:1.35}
.hck-email-templates-stream .hcops-email-template-editor>summary .hcops-template-summary-copy small{color:#7b8799;font-size:10px;font-weight:400;line-height:1.45}
.hck-email-templates-stream .hcops-email-template-editor>summary .hcops-template-chevron{margin-left:auto;color:#94A3B8;font-size:12px;transition:transform .2s}
.hck-email-templates-stream .hcops-email-template-editor[open]{box-shadow:0 4px 12px rgba(15,23,42,.06)}
.hck-email-templates-stream .hcops-email-template-editor[open]>summary{border-bottom:1px solid #E2E8F0}
.hck-email-templates-stream .hcops-email-template-editor[open]>summary .hcops-template-chevron{transform:rotate(180deg)}
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field{display:grid;gap:6px;margin:14px 18px;min-width:0;color:#64748B;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px}
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field input,
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field textarea{display:block;width:100%;max-width:100%;min-width:0;box-sizing:border-box;padding:10px 11px;border:1px solid #dce2ec;border-radius:8px;background:#fff;color:#29364b;font:500 12px/1.5 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;text-transform:none;letter-spacing:normal}
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field input{min-height:40px}
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field textarea{min-height:220px;resize:vertical;font-family:"SF Mono",Monaco,Consolas,monospace;font-size:12px}
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field input:focus,
.hck-email-templates-stream .hcops-email-template-editor>.hc-template-field textarea:focus{outline:0;border-color:#8a82dc;box-shadow:0 0 0 3px #8178d51c}
.hck-email-templates-stream .hcops-template-tokens{display:flex;align-items:center;flex-wrap:wrap;gap:6px;margin:14px 18px;padding:10px 12px;border:1px solid #E2E8F0;border-radius:9px;background:#F8FAFC}
.hck-email-templates-stream .hcops-template-tokens>b{flex:0 0 100%;display:block;margin-bottom:2px;color:#475467;font-size:11px}
.hck-email-templates-stream .hcops-template-token-insert{display:inline-block;padding:4px 7px;border:1px solid #dcdaf4;border-radius:6px;background:#fff;color:#5146bd;font:600 10px/1.4 ui-monospace,SFMono-Regular,Consolas,monospace;cursor:pointer}
.hck-email-templates-stream .hcops-template-token-insert:hover{border-color:#aaa4e7;background:#f5f4ff}
.hck-email-templates-stream .hcops-template-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0 18px 16px}
.hck-email-templates-stream .hcops-template-actions button{display:inline-flex;align-items:center;gap:6px;min-height:32px;padding:7px 10px;border:1px solid #dce2ec;border-radius:8px;background:#fff;color:#475467;font-size:11px;font-weight:650;cursor:pointer}
.hck-email-templates-stream .hcops-template-actions .hcops-email-preview-trigger{border-color:#dcdaf4;background:#f7f6ff;color:#5146bd}
.hck-email-templates-stream .hcops-template-actions .hcops-email-reset-trigger{border-color:#dce2ec;background:#fff;color:#64748b}
.hck-email-templates-stream .hcops-native-settings>.hc-template-save{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:12px 0 0;padding:12px;border:1px solid #e4e8f0;border-radius:10px;background:#fafbfe}
.hck-email-templates-stream .hcops-native-settings>.hc-template-save span{max-width:760px;color:#758196;font-size:10px;line-height:1.5}
.hck-email-templates-stream .hcops-native-settings>.hc-template-save button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:34px;padding:8px 12px;border:1px solid #5148b9;border-radius:8px;background:#5b55c8;color:#fff;font-size:11px;font-weight:700;cursor:pointer}
.hck-email-templates-stream .hcops-native-settings>.hc-template-save button:hover{background:#4c46b3}
.hck-email-templates-stream .hcops-native-settings>.hc-template-save button:focus-visible,
.hck-email-templates-stream .hcops-template-actions button:focus-visible{outline:3px solid #8178d544;outline-offset:2px}
@media(max-width:680px){
 .hck-email-templates-page{gap:11px}
 .hck-email-templates-hero{align-items:flex-start;padding:14px}
 .hck-email-templates-hero h1{font-size:18px}
 .hck-email-templates-stream .hcops-email-template-editor>summary{min-height:54px;gap:8px;padding:10px 11px}
 .hck-email-templates-stream .hcops-email-template-editor>.hc-template-field{margin:11px}
 .hck-email-templates-stream .hcops-email-template-editor>.hc-template-field textarea{min-height:190px}
 .hck-email-templates-stream .hcops-template-tokens{margin:11px;padding:9px}
 .hck-email-templates-stream .hcops-template-actions{margin:0 11px 12px}
 .hck-email-templates-stream .hcops-native-settings>.hc-template-save{align-items:stretch;flex-direction:column}
 .hck-email-templates-stream .hcops-native-settings>.hc-template-save button{width:100%}
}
</style>
<?php
unset($hcops_hck_settings_section, $hcops_hck_embed);
