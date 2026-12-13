<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) return;
$defaults = array(
 'welcome_subject' => 'Your HelpCenter agent account',
 'welcome_body' => "Hello {name},\n\nYour HelpCenter agent account has been created.\nLogin ID: {login}\nAgent portal: {portal}\n\nPlease sign in and change your password if required.",
 'reset_subject' => 'Reset your HelpCenter agent password',
 'reset_body' => "Hello {name},\n\nUse this secure link to reset your password: {reset_url}\n\nIf you did not request this, you can ignore this email."
);
$values = array(
 'welcome_subject' => get_option('hc_escalation_agent_welcome_subject', $defaults['welcome_subject']),
 'welcome_body' => get_option('hc_escalation_agent_welcome_body', $defaults['welcome_body']),
 'reset_subject' => get_option('hc_escalation_reset_subject', $defaults['reset_subject']),
 'reset_body' => get_option('hc_escalation_reset_body', $defaults['reset_body'])
);
global $wpdb;
$agent_users = get_users(array('role' => 'hc_support_agent', 'orderby' => 'display_name', 'order' => 'ASC', 'number' => 500));
$configured_agent_ids = array_filter(array_map('absint', preg_split('/[,;\s]+/', (string) HC_Core::get_setting('hc_ai_support_agent_ids', ''))));
if ($configured_agent_ids) { $configured_users = get_users(array('include' => $configured_agent_ids, 'number' => 500)); $by_id = array(); foreach (array_merge((array)$agent_users,(array)$configured_users) as $au) { if (in_array('hc_support_agent',(array)$au->roles,true)) $by_id[(int)$au->ID]=$au; } $agent_users = array_values($by_id); usort($agent_users,function($a,$b){return strcasecmp($a->display_name,$b->display_name);}); }
$capacity_map = json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true); if (!is_array($capacity_map)) $capacity_map = array();
$default_live_capacity = max(1, min(500, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity', '1')) ?: 1));
$presence_table = $wpdb->prefix . 'hc_ai_support_presence';
$agent_presence = array();
$presence_rows = $wpdb->get_results("SELECT user_id,is_available,last_seen,cooldown_until FROM {$presence_table}", ARRAY_A);
foreach ((array) $presence_rows as $presence_row) $agent_presence[(int)$presence_row['user_id']] = $presence_row;
$ticket_table = $wpdb->prefix . 'hc_ai_escalations';
if (isset($_POST['hc_agent_email_templates']) && check_admin_referer('hc_agent_email_templates')) {
 $values['welcome_subject'] = sanitize_text_field(wp_unslash($_POST['welcome_subject'] ?? ''));
 $values['welcome_body'] = sanitize_textarea_field(wp_unslash($_POST['welcome_body'] ?? ''));
 $values['reset_subject'] = sanitize_text_field(wp_unslash($_POST['reset_subject'] ?? ''));
 $values['reset_body'] = sanitize_textarea_field(wp_unslash($_POST['reset_body'] ?? ''));
 update_option('hc_escalation_agent_welcome_subject', $values['welcome_subject']);
 update_option('hc_escalation_agent_welcome_body', $values['welcome_body']);
 update_option('hc_escalation_reset_subject', $values['reset_subject']);
 update_option('hc_escalation_reset_body', $values['reset_body']);
 echo '<div class="notice notice-success is-dismissible"><p>Email templates saved successfully.</p></div>';
}

?>
<div id="hc-agents-admin" class="hc-agents-admin">
 <header class="hc-agents-hero"><div class="hc-agents-hero-icon"><i class="fa-solid fa-headset"></i></div><div><span class="hc-agents-eyebrow">HUMAN SUPPORT WORKSPACE</span><h1>Support Agents</h1><p>Manage agent access, account invitations and the email communication sent during escalation.</p></div><a class="hc-agents-portal-link" href="<?php echo esc_url(home_url('/support-agent/login/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open agent portal</a></header>
 <nav class="hc-agents-workspace-nav" aria-label="Agent workspace sections"><a href="#hc-agent-create"><i class="fa-solid fa-user-plus"></i><span>Create account</span></a><a href="#hc-agent-directory"><i class="fa-solid fa-users"></i><span>Agent directory</span></a><a href="#hc-agent-templates"><i class="fa-solid fa-envelope"></i><span>Email templates</span></a></nav>
 <div class="hc-agents-grid">
  <section class="hc-agents-card hc-agents-create" id="hc-agent-create"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">ACCESS MANAGEMENT</span><h2>Create an agent account</h2><p>Agent accounts are created by administrators and use a separate, restricted portal.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-user-plus"></i></span></div>
   <form id="hc-create-agent" class="hc-agent-form hc-agent-form-clean">
    <div class="hc-agent-primary-grid">
     <label><span>Agent full name</span><input name="name" required maxlength="120" autocomplete="name" placeholder="e.g. Alex Morgan"></label>
     <label><span>Work email address</span><input type="email" name="email" required autocomplete="email" placeholder="agent@example.com"></label>
    </div>
    <div class="hc-agent-capacity-row">
     <div><strong>Shared active-work capacity</strong><small>Maximum simultaneous work across HelpCenter conversations and actionable HCK tickets. Customer-waiting and resolved records do not use a slot.</small></div>
     <label><span class="screen-reader-text">Shared active-work capacity</span><input type="number" name="live_capacity" min="1" max="500" step="1" value="<?php echo esc_attr($default_live_capacity); ?>" required aria-label="Shared active-work capacity"></label>
     <small class="hc-agent-capacity-default">Default: <?php echo esc_html($default_live_capacity); ?></small>
    </div>
    <details class="hc-agent-advanced" id="hc-agent-account-options">
     <summary><span><strong>Account options</strong><small>Login ID and password settings · optional</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
     <div class="hc-agent-advanced-grid">
      <label><span>Login ID <small>Generated from the agent name; editable</small></span><input name="login" id="hc-agent-login-id" autocomplete="off" placeholder="Generated from agent name"><input type="hidden" name="login_auto" id="hc-agent-login-auto" value="1"></label>
      <label><span>Password setup</span><select name="password_mode" id="hc-agent-password-mode"><option value="auto">Generate a secure password automatically</option><option value="manual">Set a password manually</option></select></label>
      <div id="hc-agent-auto-password" class="hc-agent-auto-password"><p>A strong password is generated automatically when you create the account. You can generate one here first to review or copy it.</p><button type="button" class="button" id="hc-agent-generate-password"><i class="fa-solid fa-key"></i> Generate password now</button><div id="hc-agent-generated-password" hidden><input type="text" name="password" readonly autocomplete="new-password" placeholder="Generated secure password"><small>Copy the password after account creation. It is generated by WordPress.</small></div></div>
      <label id="hc-agent-manual-password" hidden><span>Manual password <small>Minimum 12 characters</small></span><input type="password" name="manual_password" minlength="12" autocomplete="new-password" placeholder="Enter a strong password" disabled></label>
     </div>
    </details>
    <div class="hc-agent-form-foot">
     <small><i class="fa-solid fa-shield-halved"></i> Restricted support access only. Agents cannot access WordPress administration or other agents’ tickets.</small>
     <button class="button button-primary" type="submit"><i class="fa-solid fa-user-check"></i> Create agent account</button>
    </div>
    <div id="hc-agent-result" class="hc-agent-result" aria-live="polite"></div>
   </form>
  </section>
  
 </div>
 <section class="hc-agents-card hc-agent-directory" id="hc-agent-directory"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">TEAM CONTROL CENTER</span><h2>Agent directory <span class="hc-agent-count"><?php echo count($agent_users); ?></span></h2><p>See who is available, review combined workload and adjust capacity. Account actions are grouped in one menu.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-users-gear"></i></span></div>
  <div class="hc-agent-directory-tools"><input type="search" id="hc-agent-directory-search" placeholder="Search by agent name, login ID or email…"><div><button type="button" class="button" id="hc-agent-refresh">Refresh</button> <button type="button" class="button button-link-delete" id="hc-agent-bulk-delete" disabled>Delete selected</button></div><span id="hc-agent-directory-status" aria-live="polite">Loading agent directory…</span></div>
  <div class="hc-agent-table-wrap"><table class="widefat striped"><thead><tr><th><input type="checkbox" id="hc-agent-select-all" aria-label="Select all agents"></th><th>Agent</th><th>Availability</th><th>Workload &amp; capacity</th><th>Actions</th></tr></thead><tbody id="hc-agent-directory-body"><tr><td colspan="5"><div class="hc-agent-empty">Loading agents…</div></td></tr></tbody></table></div><div id="hc-agent-manage-result" class="hc-agent-result" aria-live="polite"></div>
 </section>
 <details class="hc-agents-disclosure" id="hc-agent-templates"><summary><span><strong>Email templates</strong><small>Customize agent invitations and password resets, with a live preview.</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><section class="hc-agents-card hc-agent-templates" id="hc-agent-templates-panel"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">CUSTOMER & AGENT COMMUNICATION</span><h2>Email template studio</h2><p>Edit the emails sent for new agent accounts and password resets. Preview updates as you type.</p></div><span class="hc-agents-head-icon"><i class="fa-regular fa-envelope"></i></span></div>
  <form method="post" id="hc-agent-template-form"><?php wp_nonce_field('hc_agent_email_templates'); ?><input type="hidden" name="hc_agent_email_templates" value="1">
   <div class="hc-template-layout"><div class="hc-template-editor"><div class="hc-template-tabs" role="tablist"><button type="button" class="is-active" data-template="welcome" role="tab" aria-selected="true"><i class="fa-solid fa-user-plus"></i> Agent welcome</button><button type="button" data-template="reset" role="tab" aria-selected="false"><i class="fa-solid fa-key"></i> Password reset</button></div>
    <div class="hc-template-panel is-active" data-panel="welcome"><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="welcome_subject" value="<?php echo esc_attr($values['welcome_subject']); ?>" data-preview-subject="welcome"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="welcome_body" data-preview-body="welcome"><?php echo esc_textarea($values['welcome_body']); ?></textarea></label></div>
    <div class="hc-template-panel" data-panel="reset" hidden><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="reset_subject" value="<?php echo esc_attr($values['reset_subject']); ?>" data-preview-subject="reset"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="reset_body" data-preview-body="reset"><?php echo esc_textarea($values['reset_body']); ?></textarea></label></div>
    <div class="hc-template-tokens"><strong>Available placeholders</strong><p>Click a placeholder to copy it into your template.</p><div><button type="button" data-token="{name}">{name}</button><button type="button" data-token="{login}">{login}</button><button type="button" data-token="{email}">{email}</button><button type="button" data-token="{portal}">{portal}</button><button type="button" data-token="{password}">{password}</button><button type="button" data-token="{reset_url}">{reset_url}</button></div></div>
   </div><aside class="hc-template-preview"><div class="hc-preview-top"><span><i class="fa-solid fa-eye"></i> LIVE PREVIEW</span><span class="hc-preview-live"><i></i> Live</span></div><div class="hc-preview-mail"><div class="hc-preview-brand"><span class="hc-preview-brand-icon"><i class="fa-solid fa-life-ring"></i></span><span><b><?php echo esc_html(get_bloginfo('name')); ?></b><small>Help Center Support</small></span></div><div class="hc-preview-divider"></div><div class="hc-preview-subject-label">SUBJECT</div><h3 id="hc-template-preview-subject"></h3><div id="hc-template-preview-body" class="hc-preview-body"></div><div class="hc-preview-footer">This is an automated message from <?php echo esc_html(get_bloginfo('name')); ?>.</div></div><p class="hc-preview-note">Sample values are used for preview only. Actual emails use the recipient’s account details and secure reset link.</p></aside></div>
   <div class="hc-template-save"><span><i class="fa-solid fa-circle-info"></i> Changes apply to future agent invitations and password-reset emails.</span><button type="submit" class="button button-primary"><i class="fa-solid fa-floppy-disk"></i> Save email templates</button></div>
  </form>
 </section>
</details>
</div>
<style>
#hc-agents-admin{--ha-ink:#20243a;--ha-muted:#737990;--ha-line:#e8eaf1;--ha-primary:#5146bd;max-width:1420px;color:var(--ha-ink);padding:8px 12px 32px 0}#hc-agents-admin *{box-sizing:border-box}#hc-agents-admin .hc-agents-hero{display:flex;align-items:center;gap:17px;padding:24px 26px;margin:12px 0 20px;background:linear-gradient(115deg,#24234d,#5146bd 72%,#7770d6);border-radius:18px;color:#fff;box-shadow:0 12px 28px #29265f20}#hc-agents-admin .hc-agents-hero-icon{width:54px;height:54px;display:grid;place-items:center;border-radius:16px;background:#ffffff20;font-size:23px}#hc-agents-admin .hc-agents-eyebrow,#hc-agents-admin .hc-agents-kicker{font-size:10px;letter-spacing:.12em;font-weight:800;opacity:.78}#hc-agents-admin .hc-agents-hero h1{color:#fff;font-size:25px;margin:4px 0}#hc-agents-admin .hc-agents-hero p{color:#e5e4ff;margin:0;font-size:13px}#hc-agents-admin .hc-agents-portal-link{margin-left:auto;display:inline-flex;gap:8px;align-items:center;padding:10px 14px;border:1px solid #ffffff55;border-radius:10px;color:#fff;text-decoration:none;font-weight:650;font-size:12px}#hc-agents-admin .hc-agents-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:18px;margin-bottom:18px}#hc-agents-admin .hc-agents-card{background:#fff;border:1px solid var(--ha-line);border-radius:16px;padding:23px;box-shadow:0 5px 18px #25264a08}#hc-agents-admin .hc-agents-card-head{display:flex;justify-content:space-between;gap:15px;margin-bottom:19px}#hc-agents-admin h2{font-size:17px;line-height:1.3;margin:5px 0 6px;color:var(--ha-ink)}#hc-agents-admin .hc-agents-card p{color:var(--ha-muted);font-size:12px;margin:0;line-height:1.6}#hc-agents-admin .hc-agents-kicker{color:#7770bf;opacity:1}#hc-agents-admin .hc-agents-head-icon{width:40px;height:40px;flex:0 0 40px;border-radius:12px;display:grid;place-items:center;background:#f0efff;color:#5a50bf;font-size:16px}#hc-agents-admin .hc-agent-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}#hc-agents-admin .hc-agent-form label,#hc-agents-admin .hc-template-field{display:grid;gap:7px;font-size:12px;font-weight:700;color:#41465d}#hc-agents-admin input,#hc-agents-admin textarea,#hc-agents-admin select{width:100%;border:1px solid #dfe2ec;border-radius:9px;padding:10px 12px;min-height:40px;color:#252940;background:#fff;box-shadow:none;font-size:13px}#hc-agents-admin textarea{line-height:1.65;resize:vertical}#hc-agents-admin input:focus,#hc-agents-admin textarea:focus{border-color:#8279db;box-shadow:0 0 0 3px #8178d51c;outline:0}#hc-agents-admin .hc-agent-form-foot{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:5px}#hc-agents-admin .hc-agent-form-foot small{color:#7a8094;font-size:11px}#hc-agents-admin .hc-agent-form-foot small i{color:#258765;margin-right:5px}#hc-agents-admin .button-primary{background:var(--ha-primary)!important;border-color:var(--ha-primary)!important;border-radius:9px!important;padding:5px 15px!important;min-height:38px!important;display:inline-flex!important;align-items:center;gap:8px;font-weight:650!important}#hc-agents-admin .hc-agent-result{grid-column:1/-1;font-size:12px;color:#258765}#hc-agents-admin .hc-agent-url{display:flex;align-items:center;gap:8px;margin:17px 0;padding:10px;border:1px solid #e6e5f4;border-radius:10px;background:#f8f8fd}#hc-agents-admin .hc-agent-url code{font-size:11px;overflow-wrap:anywhere;flex:1;color:#5146bd}#hc-agents-admin .hc-copy-agent-url{border:0;background:#ecebfb;color:#5146bd;width:32px;height:32px;border-radius:8px;cursor:pointer}#hc-agents-admin .hc-agent-count{display:inline-grid;place-items:center;min-width:23px;height:23px;padding:0 6px;border-radius:99px;background:#efefff;color:#5146bd;font-size:11px;vertical-align:middle}#hc-agents-admin .hc-agent-table-wrap{overflow:auto}#hc-agents-admin .hc-agent-table-wrap table{border:0;box-shadow:none}#hc-agents-admin .hc-agent-table-wrap th{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#777d91;padding:12px}#hc-agents-admin .hc-agent-table-wrap td{font-size:12px;padding:13px 12px;color:#555b70;vertical-align:middle}#hc-agents-admin .hc-agent-state{display:inline-flex;align-items:center;gap:6px;padding:5px 8px;border-radius:99px;font-size:10px;font-weight:700}#hc-agents-admin .hc-agent-state i{width:6px;height:6px;border-radius:50%;background:currentColor}#hc-agents-admin .hc-agent-state.is-online{background:#eaf8f1;color:#22865e}#hc-agents-admin .hc-agent-state.is-offline{background:#f1f2f6;color:#777d90}#hc-agents-admin .hc-agent-empty{display:grid;justify-items:center;gap:7px;padding:28px;color:#888da0;font-size:12px}#hc-agents-admin .hc-agent-empty i{font-size:24px;color:#7770bf}#hc-agents-admin .hc-agent-empty strong{color:#41465d}#hc-agents-admin .hc-agents-guide ul{list-style:none;padding:0;margin:0;display:grid;gap:11px}#hc-agents-admin .hc-agents-guide li{font-size:12px;color:#555b70}#hc-agents-admin .hc-agents-guide li i{color:#26936d;margin-right:8px}#hc-agents-admin .hc-template-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(300px,.95fr);gap:22px}#hc-agents-admin .hc-template-tabs{display:flex;gap:7px;padding:5px;background:#f4f4fa;border-radius:11px;margin-bottom:18px}#hc-agents-admin .hc-template-tabs button{border:0;background:transparent;color:#70758a;padding:10px 13px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer}#hc-agents-admin .hc-template-tabs button.is-active{background:#fff;color:#5146bd;box-shadow:0 2px 8px #25264a12}#hc-agents-admin .hc-template-panel[hidden]{display:none}#hc-agents-admin .hc-template-panel{display:grid;gap:14px}#hc-agents-admin .hc-template-tokens{margin-top:17px;padding:14px;border:1px solid #e9e9f2;border-radius:11px;background:#fafaff}#hc-agents-admin .hc-template-tokens strong{font-size:12px}#hc-agents-admin .hc-template-tokens p{margin:3px 0 10px;font-size:11px}#hc-agents-admin .hc-template-tokens>div{display:flex;flex-wrap:wrap;gap:7px}#hc-agents-admin .hc-template-tokens button{border:1px solid #dedcf4;background:#fff;color:#5146bd;border-radius:7px;padding:6px 9px;font:600 11px monospace;cursor:pointer}#hc-agents-admin .hc-template-preview{border:1px solid #e7e8f0;border-radius:13px;background:#f7f8fc;padding:15px}#hc-agents-admin .hc-preview-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;color:#6d7288;font-size:10px;font-weight:800;letter-spacing:.09em}#hc-agents-admin .hc-preview-live{color:#258765;letter-spacing:0}#hc-agents-admin .hc-preview-live i{display:inline-block;width:6px;height:6px;border-radius:50%;background:#2cba82;margin-right:5px}#hc-agents-admin .hc-preview-mail{background:#fff;border:1px solid #e9eaf1;border-radius:10px;padding:20px;box-shadow:0 4px 14px #25264a08}#hc-agents-admin .hc-preview-brand{display:flex;align-items:center;gap:10px;margin-bottom:17px}#hc-agents-admin .hc-preview-brand-icon{width:34px;height:34px;border-radius:10px;background:#efefff;color:#5146bd;display:grid;place-items:center}#hc-agents-admin .hc-preview-brand b,#hc-agents-admin .hc-preview-brand small{display:block}#hc-agents-admin .hc-preview-brand b{font-size:12px}#hc-agents-admin .hc-preview-brand small{font-size:10px;color:#8a8fa1;margin-top:2px}#hc-agents-admin .hc-preview-divider{height:1px;background:#eceef3;margin-bottom:17px}#hc-agents-admin .hc-preview-subject-label{font-size:9px;color:#9297a7;font-weight:800;letter-spacing:.1em}#hc-agents-admin .hc-preview-mail h3{font-size:16px;margin:5px 0 15px;color:#252940;overflow-wrap:anywhere}#hc-agents-admin .hc-preview-body{font-size:12px;line-height:1.75;color:#50566b;white-space:pre-wrap;overflow-wrap:anywhere;min-height:130px}#hc-agents-admin .hc-preview-footer{border-top:1px solid #eceef3;margin-top:19px;padding-top:12px;color:#999eac;font-size:10px}#hc-agents-admin .hc-preview-note{font-size:10px!important;margin:10px 2px 0!important}#hc-agents-admin .hc-template-save{display:flex;justify-content:space-between;align-items:center;gap:14px;border-top:1px solid #eceef3;margin-top:22px;padding-top:17px}#hc-agents-admin .hc-template-save>span{font-size:11px;color:#7a8094}#hc-agents-admin .hc-template-save>span i{color:#7770bf;margin-right:5px}
@media(max-width:900px){#hc-agents-admin .hc-template-layout{grid-template-columns:1fr}#hc-agents-admin .hc-template-preview{max-width:none}}@media(max-width:680px){#hc-agents-admin{padding-right:10px}#hc-agents-admin .hc-agents-hero{align-items:flex-start;flex-wrap:wrap;padding:18px}#hc-agents-admin .hc-agents-portal-link{margin:4px 0 0 70px}#hc-agents-admin .hc-agents-grid{grid-template-columns:1fr}#hc-agents-admin .hc-agent-form{grid-template-columns:1fr}#hc-agents-admin .hc-agent-form-foot{align-items:flex-start;flex-direction:column}#hc-agents-admin .hc-template-save{align-items:flex-start;flex-direction:column}#hc-agents-admin .hc-agents-card{padding:17px}}

#hc-agents-admin .hc-agent-directory{margin:18px 0}.hc-agent-directory-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 14px}.hc-agent-directory-tools input{max-width:430px}.hc-agent-directory-tools span,.hc-agent-subline{font-size:11px;color:#858ba0}.hc-agent-subline{display:block;margin-top:4px}.hc-agent-capacity{max-width:72px!important;min-height:34px!important}.hc-agent-actions{display:flex;gap:6px;flex-wrap:wrap}.hc-agent-actions button{border:1px solid #e0e3ed;background:#fff;color:#454b60;border-radius:7px;padding:7px 9px;font-size:10px;font-weight:650;cursor:pointer}.hc-agent-actions button:hover{border-color:#8178d5;color:#5146bd;background:#f8f7ff}.hc-agent-result .hc-generated-credentials{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:10px 12px;margin-top:8px;background:#effaf4;border:1px solid #ccebd9;border-radius:9px;color:#176b47}.hc-generated-credentials code{font-size:13px;font-weight:700}.hc-generated-credentials button{border:0;background:#d9f2e4;color:#176b47;border-radius:6px;padding:6px 9px;cursor:pointer}

/* v87 storage governance layout */
#hc-agents-admin .hc-agent-retention{padding:clamp(17px,2.4vw,27px);background:linear-gradient(150deg,#fff 0%,#fbfbff 100%)}
#hc-agents-admin .hc-agent-retention .hc-agents-card-head{align-items:flex-start;margin-bottom:16px}
#hc-agents-admin .hc-retention-summary{display:flex;align-items:center;gap:12px;padding:13px 15px;margin:0 0 20px;border:1px solid #e2e4f4;border-radius:13px;background:#f7f7ff;min-width:0}
#hc-agents-admin .hc-retention-summary-icon{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;border-radius:11px;background:#e9e7ff;color:#5549b7}
#hc-agents-admin .hc-retention-summary>div{display:grid;gap:3px;min-width:0;flex:1}
#hc-agents-admin .hc-retention-summary strong{font-size:12px;color:#302d5a}
#hc-agents-admin .hc-retention-summary small{font-size:10px;line-height:1.5;color:#737990;overflow-wrap:anywhere}
#hc-agents-admin .hc-retention-summary code{font-size:10px;color:#5146bd;background:#eeedff;padding:2px 4px;border-radius:4px}
#hc-agents-admin .hc-retention-status{display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;padding:6px 9px;border-radius:99px;background:#eaf8f1;color:#21845e;font-size:10px;font-weight:750}
#hc-agents-admin .hc-retention-status i{width:6px;height:6px;border-radius:50%;background:#28a46d}
#hc-agents-admin .hc-retention-section-title{display:flex;align-items:center;gap:10px;margin:18px 0 12px;padding-top:15px;border-top:1px solid #eceef4}
#hc-agents-admin .hc-retention-section-title>span{display:grid;place-items:center;width:27px;height:27px;flex:0 0 27px;border-radius:9px;background:#eeedff;color:#5146bd;font-size:10px;font-weight:800}
#hc-agents-admin .hc-retention-section-title>div{display:grid;gap:2px}
#hc-agents-admin .hc-retention-section-title strong{font-size:12px;color:#30354a}
#hc-agents-admin .hc-retention-section-title small{font-size:10px;color:#81869a;line-height:1.45}
#hc-agents-admin .hc-retention-form{display:grid;grid-template-columns:minmax(0,1fr) minmax(180px,.7fr);gap:10px 15px;align-items:center}
#hc-agents-admin .hc-retention-form>label:not(.hc-retention-toggle){font-size:11px;font-weight:700;color:#555b70}
#hc-agents-admin .hc-retention-form>select{max-width:100%;min-height:42px}
#hc-agents-admin .hc-retention-form .hc-retention-section-title{grid-column:1/-1;margin-bottom:0}
#hc-agents-admin .hc-retention-toggle{grid-column:1/-1;display:flex;align-items:center;gap:11px;padding:13px;border:1px solid #e7e8f1;border-radius:12px;background:#fff;cursor:pointer}
#hc-agents-admin .hc-retention-toggle input{position:absolute;opacity:0;width:1px;height:1px}
#hc-agents-admin .hc-retention-toggle-ui{position:relative;width:36px;height:21px;flex:0 0 36px;border-radius:99px;background:#cbd0dc;transition:background .18s}
#hc-agents-admin .hc-retention-toggle-ui:after{content:'';position:absolute;top:3px;left:3px;width:15px;height:15px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0002;transition:transform .18s}
#hc-agents-admin .hc-retention-toggle input:checked+.hc-retention-toggle-ui{background:#5b50bd}
#hc-agents-admin .hc-retention-toggle input:checked+.hc-retention-toggle-ui:after{transform:translateX(15px)}
#hc-agents-admin .hc-retention-toggle>span:last-child{display:grid;gap:3px}
#hc-agents-admin .hc-retention-toggle strong{font-size:11px;color:#3e4358}
#hc-agents-admin .hc-retention-toggle small{font-size:10px;color:#81869a;line-height:1.45}
#hc-agents-admin .hc-retention-actions{grid-column:1/-1;display:flex;justify-content:flex-start;margin-top:3px}
#hc-agents-admin .hc-retention-actions .button-primary{min-height:40px!important}
#hc-agents-admin .hc-retention-manual{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:13px;border:1px solid #e7e8f1;border-radius:12px;background:#fff}
#hc-agents-admin .hc-retention-manual>div{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-retention-manual strong{font-size:11px;color:#41465d}
#hc-agents-admin .hc-retention-manual small{font-size:10px;line-height:1.5;color:#81869a}
#hc-agents-admin .hc-retention-manual form{flex:0 0 auto}
#hc-agents-admin .hc-retention-manual .button{display:inline-flex;align-items:center;gap:7px;min-height:37px;border-radius:9px;padding:5px 12px}
#hc-agents-admin .hc-retention-last-run{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px;color:#81869a;font-size:10px}
#hc-agents-admin .hc-retention-last-run strong{color:#555b70;font-weight:650}
#hc-agents-admin .hc-retention-count{margin-left:auto;padding:5px 8px;border-radius:7px;background:#f0f1f6;color:#626a7e;font-weight:700}
@media(max-width:782px){#hc-agents-admin .hc-retention-summary{align-items:flex-start;flex-wrap:wrap}#hc-agents-admin .hc-retention-status{margin-left:48px}#hc-agents-admin .hc-retention-form{grid-template-columns:1fr;gap:7px}#hc-agents-admin .hc-retention-form>select{width:100%}#hc-agents-admin .hc-retention-form .hc-retention-section-title{margin-top:14px}#hc-agents-admin .hc-retention-actions{width:100%}#hc-agents-admin .hc-retention-actions .button{width:100%;justify-content:center}#hc-agents-admin .hc-retention-manual{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-retention-manual form,.hc-retention-manual form .button{width:100%}#hc-agents-admin .hc-retention-manual .button{justify-content:center}#hc-agents-admin .hc-retention-count{margin-left:0}}

.hc-support-file-name{display:block;min-width:0;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

#hc-agents-admin .hc-agents-workspace-nav{position:sticky;top:14px;z-index:25;display:flex;flex-wrap:wrap;gap:7px;padding:8px;margin:0 0 18px;border:1px solid #e6e9f1;border-radius:13px;background:rgba(250,251,254,.96);box-shadow:0 4px 14px rgba(25,35,60,.04);backdrop-filter:blur(12px)}
#hc-agents-admin .hc-agents-workspace-nav a{display:inline-flex;align-items:center;gap:8px;padding:10px 13px;border:1px solid transparent;border-radius:9px;background:#fff;color:#515a70;text-decoration:none;font-size:11px;font-weight:750;transition:all .15s}
#hc-agents-admin .hc-agents-workspace-nav a:hover{border-color:#dcd9f5;background:#f8f7ff;color:#5146bd}
#hc-agents-admin .hc-agents-card[id]{scroll-margin-top:86px}
#hc-agents-admin .hc-agents-card{scroll-margin-top:86px}
#hc-agents-admin .hc-agent-directory-tools{flex-wrap:wrap;padding:12px;border:1px solid #edf0f5;border-radius:11px;background:#fafbfe}
#hc-agents-admin .hc-agent-table-wrap{border:1px solid #e9ecf2;border-radius:11px}
#hc-agents-admin .hc-agent-table-wrap table{min-width:760px}
#hc-agents-admin .hc-agent-table-wrap thead th{position:sticky;top:0;background:#f8f9fc;z-index:1}
#hc-agents-admin .hc-agent-actions button:focus-visible,#hc-agents-admin .hc-agents-workspace-nav a:focus-visible{outline:3px solid #aaa4ef;outline-offset:2px}
@media(max-width:850px){#hc-agents-admin .hc-agents-workspace-nav{position:static;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}#hc-agents-admin .hc-agents-workspace-nav a{justify-content:flex-start;min-width:0}}
@media(max-width:520px){#hc-agents-admin .hc-agents-workspace-nav{grid-template-columns:1fr}#hc-agents-admin .hc-agents-workspace-nav a{width:100%}#hc-agents-admin .hc-agent-directory-tools>div{display:flex;width:100%;gap:7px}#hc-agents-admin .hc-agent-directory-tools>div button{flex:1}}

/* v193 Support Agents console: consistent spacing, resilient grids and readable controls */
#hc-agents-admin{max-width:1540px;margin:18px 18px 34px 0;color:#253149}
#hc-agents-admin .hc-agents-hero{position:relative;overflow:hidden;border:1px solid #dfe5f0;border-radius:18px;padding:26px 28px;background:linear-gradient(120deg,#fff 0%,#f4f6ff 60%,#eef8ff 100%);box-shadow:0 10px 28px rgba(31,48,82,.055)}
#hc-agents-admin .hc-agents-hero:after{content:"";position:absolute;right:-70px;top:-120px;width:240px;height:240px;border-radius:50%;background:radial-gradient(circle,rgba(99,102,241,.14),transparent 70%);pointer-events:none}
#hc-agents-admin .hc-agents-hero h1{font-size:clamp(24px,2.5vw,32px);letter-spacing:-.04em;color:#1d2940;margin:5px 0 7px}
#hc-agents-admin .hc-agents-hero p{max-width:700px;color:#718096;font-size:13px;line-height:1.65}
#hc-agents-admin .hc-agents-grid{align-items:start;gap:18px;margin-top:18px}
#hc-agents-admin .hc-agents-card{min-width:0;border:1px solid #e4e9f1;border-radius:16px;background:#fff;box-shadow:0 5px 18px rgba(25,39,66,.035);padding:clamp(16px,2vw,23px)}
#hc-agents-admin .hc-agents-card-head{gap:14px;padding-bottom:15px;border-bottom:1px solid #edf0f5}
#hc-agents-admin .hc-agents-card-head h2{font-size:16px;letter-spacing:-.02em;color:#24334b}
#hc-agents-admin .hc-agents-card-head p{font-size:11px;line-height:1.6;color:#8290a4}
#hc-agents-admin .hc-agents-workspace-nav{top:8px;border:1px solid #e4e9f1;background:rgba(250,251,254,.96);box-shadow:0 5px 16px rgba(25,35,60,.045)}
#hc-agents-admin .hc-agent-form{gap:14px}
#hc-agents-admin .hc-agent-form label{min-width:0}
#hc-agents-admin .hc-agent-form input,#hc-agents-admin .hc-agent-form select,#hc-agents-admin textarea{box-sizing:border-box;max-width:100%;border:1px solid #dfe5ef;border-radius:9px;box-shadow:none;min-height:40px}
#hc-agents-admin .hc-agent-form input:focus,#hc-agents-admin .hc-agent-form select:focus,#hc-agents-admin textarea:focus{border-color:#8d8be0;box-shadow:0 0 0 3px rgba(99,102,241,.12);outline:0}
#hc-agents-admin .hc-agent-table-wrap{max-width:100%;overflow:auto;box-shadow:none}
#hc-agents-admin .hc-agent-table-wrap table{width:100%;border-collapse:separate;border-spacing:0}
#hc-agents-admin .hc-agent-table-wrap th{padding:12px 13px;color:#77849a;font-size:9px;letter-spacing:.07em;text-transform:uppercase}
#hc-agents-admin .hc-agent-table-wrap td{padding:12px 13px;vertical-align:middle}
#hc-agents-admin .hc-agent-actions{gap:6px}
#hc-agents-admin .hc-agent-actions button{min-height:32px;padding:7px 9px;border-radius:8px;font-size:10px}
#hc-agents-admin .hc-agent-result,#hc-agents-admin #hc-agent-manage-result,#hc-agents-admin #hc-agent-directory-status{overflow-wrap:anywhere;line-height:1.55}
#hc-agents-admin button:focus-visible,#hc-agents-admin a:focus-visible{outline:3px solid rgba(99,102,241,.35);outline-offset:2px}
@media(max-width:782px){#hc-agents-admin{margin-right:10px}#hc-agents-admin .hc-agents-grid{grid-template-columns:minmax(0,1fr)}#hc-agents-admin .hc-agent-table-wrap table{min-width:800px}}
@media(max-width:520px){#hc-agents-admin .hc-agents-hero{padding:17px;border-radius:14px}#hc-agents-admin .hc-agents-card{padding:15px}#hc-agents-admin .hc-agent-directory-tools{align-items:stretch}#hc-agents-admin .hc-agent-directory-tools input{width:100%;max-width:none}}


/* v195: restore the purple/blue support hero and its high-contrast action. */
#hc-agents-admin .hc-agents-hero{background:linear-gradient(118deg,#111827 0%,#24234d 38%,#5146bd 72%,#315f9e 100%)!important;border:1px solid #343b70!important;color:#fff!important}
#hc-agents-admin .hc-agents-hero h1{color:#fff!important}
#hc-agents-admin .hc-agents-hero p{color:#e3e7ff!important}
#hc-agents-admin .hc-agents-portal-link{position:relative;z-index:1;flex:0 0 auto;background:linear-gradient(135deg,#5146bd 0%,#6558d8 55%,#3974c9 100%);border:1px solid rgba(255,255,255,.32);color:#fff!important;text-shadow:0 1px 1px rgba(20,24,70,.18);box-shadow:0 7px 18px rgba(75,70,189,.22)}
#hc-agents-admin .hc-agents-portal-link:hover,#hc-agents-admin .hc-agents-portal-link:focus{background:linear-gradient(135deg,#40359f 0%,#5146bd 55%,#285eaa 100%);color:#fff!important;transform:translateY(-1px);outline:2px solid rgba(81,70,189,.18);outline-offset:2px}
#hc-agents-admin .hc-agents-disclosure{margin:0 0 22px;border:1px solid #e4e9f1;border-radius:15px;background:#fff;overflow:hidden;box-shadow:0 4px 14px rgba(25,39,66,.03)}
#hc-agents-admin .hc-agents-disclosure>summary{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 19px;cursor:pointer;list-style:none;color:#253149}
#hc-agents-admin .hc-agents-disclosure>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agents-disclosure>summary span{display:grid;gap:4px}
#hc-agents-admin .hc-agents-disclosure>summary strong{font-size:13px}
#hc-agents-admin .hc-agents-disclosure>summary small{font-size:11px;color:#8290a4}
#hc-agents-admin .hc-agents-disclosure>summary>i{color:#7770bf;transition:transform .18s}
#hc-agents-admin .hc-agents-disclosure[open]>summary{border-bottom:1px solid #edf0f5;background:#fafbff}
#hc-agents-admin .hc-agents-disclosure[open]>summary>i{transform:rotate(180deg)}
#hc-agents-admin .hc-agents-disclosure .hc-agents-card{border:0;border-radius:0;box-shadow:none;margin:0}

/* v0.1.30 — focused agent creation form */
#hc-agents-admin .hc-agent-form-clean{display:grid;grid-template-columns:minmax(0,1fr);gap:16px}
#hc-agents-admin .hc-agent-primary-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px}
#hc-agents-admin .hc-agent-primary-grid>label{display:grid;align-content:start;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-primary-grid>label>span,
#hc-agents-admin .hc-agent-advanced-grid>label>span{color:#41465d;font-size:12px;font-weight:750}
#hc-agents-admin .hc-agent-primary-grid input{min-height:44px}
#hc-agents-admin .hc-agent-capacity-row{display:grid;grid-template-columns:minmax(0,1fr) 112px auto;align-items:center;gap:14px;padding:14px 16px;border:1px solid #e4e7f0;border-radius:12px;background:#f8f9fd}
#hc-agents-admin .hc-agent-capacity-row>div{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-agent-capacity-row>div strong{font-size:12px;color:#343a50}
#hc-agents-admin .hc-agent-capacity-row>div small{font-size:10px;line-height:1.5;color:#7b8295}
#hc-agents-admin .hc-agent-capacity-row>label{display:block;margin:0}
#hc-agents-admin .hc-agent-capacity-row input{min-height:42px;text-align:center;font-size:15px;font-weight:800}
#hc-agents-admin .hc-agent-capacity-default{font-size:10px;color:#717990;white-space:nowrap}
#hc-agents-admin .hc-agent-advanced{border:1px solid #e7e9f0;border-radius:12px;background:#fff;overflow:hidden}
#hc-agents-admin .hc-agent-advanced>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;cursor:pointer;list-style:none}
#hc-agents-admin .hc-agent-advanced>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agent-advanced>summary>span{display:grid;gap:3px}
#hc-agents-admin .hc-agent-advanced>summary strong{font-size:12px;color:#3c4359}
#hc-agents-admin .hc-agent-advanced>summary small{font-size:10px;color:#858ca0;font-weight:500}
#hc-agents-admin .hc-agent-advanced>summary>i{color:#7770bf;transition:transform .18s}
#hc-agents-admin .hc-agent-advanced[open]>summary{border-bottom:1px solid #eceef3;background:#fafbff}
#hc-agents-admin .hc-agent-advanced[open]>summary>i{transform:rotate(180deg)}
#hc-agents-admin .hc-agent-advanced-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px;padding:16px}
#hc-agents-admin .hc-agent-advanced-grid>label{display:grid;align-content:start;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-auto-password{display:grid;align-content:start;gap:8px}
#hc-agents-admin .hc-agent-auto-password p{font-size:10px;margin:0;color:#7b8295}
#hc-agents-admin .hc-agent-auto-password>button{justify-self:start}
#hc-agents-admin #hc-agent-generated-password{display:grid;gap:6px;padding:10px;border:1px solid #dcefe4;border-radius:9px;background:#f4fbf6}
#hc-agents-admin #hc-agent-generated-password small{font-size:10px;color:#63806e}
#hc-agents-admin #hc-agent-manual-password{display:grid;align-content:start;gap:7px}
#hc-agents-admin .hc-agent-form-clean [hidden]{display:none!important}
#hc-agents-admin .hc-agent-form-foot{border-top:1px solid #eceef3;padding-top:15px;align-items:center}
#hc-agents-admin .hc-agent-form-foot>small{max-width:660px;line-height:1.5}
#hc-agents-admin .hc-agent-form-foot .button-primary{min-height:42px!important;padding:6px 18px!important}
#hc-agents-admin .hc-agent-result:empty{display:none}
@media(max-width:680px){
 #hc-agents-admin .hc-agent-primary-grid,#hc-agents-admin .hc-agent-advanced-grid{grid-template-columns:minmax(0,1fr)}
 #hc-agents-admin .hc-agent-capacity-row{grid-template-columns:minmax(0,1fr) 92px;gap:8px 12px}
 #hc-agents-admin .hc-agent-capacity-default{grid-column:1/-1}
 #hc-agents-admin .hc-agent-form-foot{align-items:stretch;flex-direction:column}
 #hc-agents-admin .hc-agent-form-foot .button-primary{justify-content:center;width:100%}
}

/* v0.1.31 — compact agent directory and grouped account actions */
#hc-agents-admin .hc-agent-table-wrap{overflow-x:auto}
#hc-agents-admin .hc-agent-table-wrap table{width:100%;min-width:760px;border-collapse:separate;border-spacing:0}
#hc-agents-admin .hc-agent-table-wrap th:first-child,#hc-agents-admin .hc-agent-table-wrap td:first-child{width:38px;text-align:center}
#hc-agents-admin .hc-agent-identity{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-agent-identity>strong{font-size:12px;color:#343a50;overflow-wrap:anywhere}
#hc-agents-admin .hc-agent-login{justify-self:start;padding:2px 5px;border-radius:5px;background:#f4f5fa;color:#788096;font-size:10px}
#hc-agents-admin .hc-agent-workload{display:grid;grid-template-columns:minmax(100px,1fr) 78px;align-items:center;gap:11px;min-width:0}
#hc-agents-admin .hc-agent-workload-main{display:grid;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-workload-summary{display:flex;align-items:baseline;gap:6px}
#hc-agents-admin .hc-agent-workload-summary strong{font-size:12px;color:#343a50;font-variant-numeric:tabular-nums}
#hc-agents-admin .hc-agent-workload-summary small{font-size:9px;color:#8a90a1}
#hc-agents-admin .hc-agent-workload-meter{height:6px;overflow:hidden;border-radius:99px;background:#edf0f5}
#hc-agents-admin .hc-agent-workload-meter span{display:block;height:100%;border-radius:inherit;background:#6c63ca;transition:width .2s ease}
#hc-agents-admin .hc-agent-workload-meter[aria-label^="0 of"] span{background:#aeb5c3}
#hc-agents-admin .hc-agent-capacity-field{display:grid;grid-template-columns:auto 1fr;align-items:center;gap:5px;margin:0;color:#8990a2;font-size:9px;font-weight:650}
#hc-agents-admin .hc-agent-capacity-field input{width:52px;min-height:32px;padding:5px 6px;text-align:center;font-size:11px;font-weight:750}
#hc-agents-admin .hc-agent-row-actions{display:flex;justify-content:flex-end}
#hc-agents-admin .hc-agent-menu{position:relative}
#hc-agents-admin .hc-agent-menu>summary{display:grid;place-items:center;width:34px;height:34px;border:1px solid #e1e5ed;border-radius:9px;background:#fff;color:#596176;cursor:pointer;list-style:none}
#hc-agents-admin .hc-agent-menu>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agent-menu>summary:hover,#hc-agents-admin .hc-agent-menu[open]>summary{border-color:#cecaf1;background:#f6f5ff;color:#5146bd}
#hc-agents-admin .hc-agent-menu-panel{position:static;display:grid;gap:3px;width:190px;max-width:min(190px,100%);margin:7px 0 0 auto;padding:6px;border:1px solid #e2e6ee;border-radius:11px;background:#fff;box-shadow:0 8px 20px rgba(24,34,58,.10)}
#hc-agents-admin .hc-agent-menu-panel button{display:flex;align-items:center;gap:9px;width:100%;min-height:35px;padding:7px 9px;border:0;border-radius:7px;background:transparent;color:#4c5368;text-align:left;font-size:11px;font-weight:650;cursor:pointer}
#hc-agents-admin .hc-agent-menu-panel button:hover{background:#f5f6fa;color:#443aa8}
#hc-agents-admin .hc-agent-menu-panel button i{width:14px;text-align:center;color:#858ca0}
#hc-agents-admin .hc-agent-menu-panel button.is-danger{color:#b33d4b}
#hc-agents-admin .hc-agent-menu-panel button.is-danger i{color:#b33d4b}
#hc-agents-admin .hc-agent-menu-panel button.is-danger:hover{background:#fff2f2}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{flex:1 1 100%;color:#788196}
@media(max-width:600px){
 #hc-admin-body{}
 #hc-agents-admin .hc-agent-table-wrap{overflow:visible!important}
 #hc-agents-admin .hc-agent-table-wrap table{display:block!important;width:100%!important;min-width:0!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap thead{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:9px!important;width:100%!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{position:relative!important;display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:7px 10px!important;width:100%!important;min-width:0!important;padding:12px!important;border:1px solid #e5eaf1!important;border-radius:13px!important;background:#fff!important;box-shadow:0 3px 12px rgba(25,39,66,.035)!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td{display:block!important;min-width:0!important;width:auto!important;padding:5px 2px!important;border:0!important;text-align:left!important;overflow-wrap:anywhere!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td:first-child{position:absolute!important;top:12px!important;right:12px!important;width:auto!important;padding:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Agent"]{grid-column:1/-1!important;padding-right:38px!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Availability"],
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Workload & capacity"]{grid-column:span 1!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Actions"]{grid-column:1/-1!important;padding-top:8px!important;border-top:1px solid #f0f2f6!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label]:before{content:attr(data-label);display:block;margin-bottom:5px;color:#9aa3b2;font-size:8px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
 #hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 78px;gap:8px}
 #hc-agents-admin .hc-agent-row-actions{justify-content:flex-end}
 #hc-agents-admin .hc-agent-menu-panel{margin-right:0}
 #hc-agents-admin .hc-agent-table-wrap tbody tr:not([data-agent-row]){display:block!important;width:100%!important}
}
</style>
<script>
(function(){var root=document.getElementById('hc-agents-admin');if(!root)return;root.querySelectorAll('.hc-agents-workspace-nav a').forEach(function(link){link.addEventListener('click',function(){var target=root.querySelector(link.getAttribute('href'));if(target&&target.tagName==='DETAILS')target.open=true;});});var active='welcome';var ajaxUrl=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;var nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;var login=root.querySelector('#hc-agent-login-id'),nameField=root.querySelector('[name=name]'),emailField=root.querySelector('[name=email]'),manual=root.querySelector('#hc-agent-manual-password'),mode=root.querySelector('#hc-agent-password-mode');function makeLogin(){if(!login||login.dataset.touched==='1')return;var src=(nameField.value||emailField.value.split('@')[0]||'agent').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9._-]+/g,'.').replace(/^[._-]+|[._-]+$/g,'');login.value=src||'agent';root.querySelector('#hc-agent-login-auto').value='1'}if(nameField)nameField.addEventListener('input',makeLogin);if(emailField)emailField.addEventListener('input',function(){if(!nameField.value)makeLogin()});if(login)login.addEventListener('input',function(){login.dataset.touched='1';root.querySelector('#hc-agent-login-auto').value='0'});if(mode)mode.addEventListener('change',function(){manual.hidden=mode.value!=='manual';var pw=manual.querySelector('input');pw.required=mode.value==='manual';pw.disabled=mode.value!=='manual';var gen=root.querySelector('#hc-agent-generate-password'),wrap=root.querySelector('#hc-agent-generated-password');if(gen)gen.hidden=mode.value!=='auto';if(wrap)wrap.hidden=true;});var genBtn=root.querySelector('#hc-agent-generate-password'),genWrap=root.querySelector('#hc-agent-generated-password');if(genBtn)genBtn.addEventListener('click',async function(){genBtn.disabled=true;try{var fd=new FormData();fd.append('action','hc_agent_generate_password');fd.append('nonce',nonce);var res=await fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(x){return x.json()});if(!res.success)throw new Error(res.data&&res.data.message||'Could not generate password');var field=genWrap.querySelector('input');field.value=res.data.password;genWrap.hidden=false;}catch(e){root.querySelector('#hc-agent-result').textContent=e.message;}finally{genBtn.disabled=false;}});if(manual){manual.hidden=true;manual.querySelector('input').disabled=true}var samples={name:'Alex Morgan',login:'alex.support',email:'alex@example.com',password:'Temp-Pass-2026!',portal:'<?php echo esc_js(home_url('/support-agent/login/')); ?>',reset_url:'<?php echo esc_js(home_url('/support-agent/reset-password/?key=sample&login=agent')); ?>'};function fields(key){return{subject:root.querySelector('[data-preview-subject="'+key+'"]'),body:root.querySelector('[data-preview-body="'+key+'"]')}}function render(){var f=fields(active),subject=(f.subject.value||'').replace(/\{(name|login|email|password|portal|reset_url)\}/g,function(m,k){return samples[k]||m}),body=(f.body.value||'').replace(/\{(name|login|email|password|portal|reset_url)\}/g,function(m,k){return samples[k]||m});root.querySelector('#hc-template-preview-subject').textContent=subject;root.querySelector('#hc-template-preview-body').textContent=body}root.querySelectorAll('.hc-template-tabs button').forEach(function(btn){btn.addEventListener('click',function(){active=btn.dataset.template;root.querySelectorAll('.hc-template-tabs button').forEach(function(b){var yes=b===btn;b.classList.toggle('is-active',yes);b.setAttribute('aria-selected',yes?'true':'false')});root.querySelectorAll('.hc-template-panel').forEach(function(p){var yes=p.dataset.panel===active;p.hidden=!yes;p.classList.toggle('is-active',yes)});render()})});root.querySelectorAll('[data-preview-subject],[data-preview-body]').forEach(function(el){el.addEventListener('input',render)});root.querySelectorAll('[data-token]').forEach(function(btn){btn.addEventListener('click',function(){var target=fields(active).body;var token=btn.dataset.token;var start=target.selectionStart||target.value.length,end=target.selectionEnd||start;target.value=target.value.slice(0,start)+token+target.value.slice(end);target.focus();target.setSelectionRange(start+token.length,start+token.length);render()})});root.querySelectorAll('.hc-copy-agent-url').forEach(function(btn){btn.addEventListener('click',function(){var value=btn.dataset.copy;if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(value).then(function(){btn.innerHTML='<i class="fa-solid fa-check"></i>'}).catch(function(){btn.title='Copy unavailable'});else{btn.title=value}})});render();var directorySearch=root.querySelector('#hc-agent-directory-search');if(directorySearch)directorySearch.addEventListener('input',function(){var q=this.value.toLowerCase();root.querySelectorAll('[data-agent-row]').forEach(function(row){row.hidden=row.dataset.search.indexOf(q)===-1})});async function manage(agent,task,extra){var fd=new FormData();fd.append('action','hc_agent_manage');fd.append('nonce',nonce);fd.append('agent_id',agent);fd.append('task',task);Object.keys(extra||{}).forEach(function(k){fd.append(k,extra[k])});var r=await fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(x){return x.json()});if(!r.success)throw new Error(r.data&&r.data.message||'Agent action failed');return r.data}root.querySelectorAll('[data-agent-action]').forEach(function(btn){btn.addEventListener('click',async function(){var task=btn.dataset.agentAction;if(task==='edit'){var nm=prompt('Agent display name:',btn.dataset.agentName||'');if(nm===null)return;var em=prompt('Agent email address:',btn.dataset.agentEmail||'');if(em===null)return;btn.disabled=true;try{var updated=await manage(btn.dataset.agent,'rename',{name:nm,email:em});root.querySelector('#hc-agent-manage-result').textContent=updated.message||'Agent profile updated. ';location.reload()}catch(err){root.querySelector('#hc-agent-manage-result').textContent=err.message}finally{btn.disabled=false}return}if(task==='force_logout'&&!confirm('Force logout this agent and return their active tickets to the queue?'))return;if(task==='reset_password'&&!confirm('Send a password-reset email to this agent?'))return;btn.disabled=true;try{var data=await manage(btn.dataset.agent,task,{available:btn.dataset.available||0});root.querySelector('#hc-agent-manage-result').textContent=data.message||'Agent updated.';if(task==='availability'){btn.dataset.available=btn.dataset.available==='1'?'0':'1';btn.textContent=btn.dataset.available==='1'?'Set available':'Set offline'}}catch(e){root.querySelector('#hc-agent-manage-result').textContent=e.message}finally{btn.disabled=false}})});root.querySelectorAll('[data-agent-capacity]').forEach(function(input){input.addEventListener('change',async function(){try{var data=await manage(input.dataset.agentCapacity,'capacity',{capacity:input.value});root.querySelector('#hc-agent-manage-result').textContent=data.message||'Capacity saved.'}catch(e){root.querySelector('#hc-agent-manage-result').textContent=e.message}})});var form=root.querySelector('#hc-create-agent');form.addEventListener('submit',async function(e){e.preventDefault();var fd=new FormData(form);fd.append('action','hc_agent_create');fd.append('nonce',nonce);var out=root.querySelector('#hc-agent-result'),submit=form.querySelector('button[type=submit]');out.textContent='Creating agent account…';submit.disabled=true;try{var r=await fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,{method:'POST',body:fd,credentials:'same-origin'}).then(function(x){return x.json()});if(!r.success)throw new Error(r.data&&r.data.message||'Could not create agent');out.textContent=r.data&&r.data.message||'Agent account created.';if(r.data&&r.data.temporary_password){var wrap=document.createElement('div');wrap.className='hc-generated-credentials';var code=document.createElement('code');code.textContent='Login: '+r.data.login+' · Password: '+r.data.temporary_password;var copy=document.createElement('button');copy.type='button';copy.textContent='Copy credentials';copy.onclick=function(){navigator.clipboard&&navigator.clipboard.writeText('Login: '+r.data.login+'\nPassword: '+r.data.temporary_password)};wrap.append(code,copy);out.appendChild(wrap)}form.reset();var accountOptions=root.querySelector('#hc-agent-account-options');if(accountOptions)accountOptions.open=false;if(mode)mode.value='auto';if(genBtn)genBtn.hidden=false;if(genWrap){genWrap.hidden=true;var generatedField=genWrap.querySelector('input');if(generatedField)generatedField.value='';}if(manual){manual.hidden=true;var manualField=manual.querySelector('input');if(manualField){manualField.value='';manualField.disabled=true;manualField.required=false;}}if(r.data&&r.data.id){var note=document.createElement('small');note.textContent='Refreshing the agent directory…';out.appendChild(note);setTimeout(function(){location.reload()},4500)}if(login)login.dataset.touched='';if(manual){manual.hidden=true;manual.querySelector('input').disabled=true;manual.querySelector('input').required=false}}catch(err){out.textContent=err.message||'Request failed'}finally{submit.disabled=false}})})();
</script>
<script>
(function(){var root=document.getElementById('hc-agents-admin');if(!root)return;var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,body=root.querySelector('#hc-agent-directory-body'),search=root.querySelector('#hc-agent-directory-search'),status=root.querySelector('#hc-agent-directory-status'),bulk=root.querySelector('#hc-agent-bulk-delete'),all=root.querySelector('#hc-agent-select-all'),refresh=root.querySelector('#hc-agent-refresh'),timer=null,rows=[];function request(action,data){var fd=new FormData();fd.append('action',action);fd.append('nonce',nonce);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k][0]!==undefined&&data[k].forEach(function(v){fd.append(k+'[]',v)});else fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}function esc(s){return String(s||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}function selected(){return Array.prototype.slice.call(body.querySelectorAll('[data-agent-select]:checked')).map(function(x){return x.value})}function updateBulk(){var n=selected().length;if(bulk)bulk.disabled=!n;if(all){var checks=body.querySelectorAll('[data-agent-select]');all.checked=checks.length>0&&n===checks.length;all.indeterminate=n>0&&n<checks.length}}function render(){var q=(search.value||'').toLowerCase();var visible=rows.filter(function(a){return (a.name+' '+a.email+' '+a.login).toLowerCase().indexOf(q)!==-1});body.innerHTML=visible.length?visible.map(function(a){var id=Math.max(0,parseInt(a.id,10)||0),name=esc(a.name),email=esc(a.email),login=esc(a.login),active=Math.max(0,parseInt(a.active,10)||0),capacity=Math.max(1,Math.min(500,parseInt(a.capacity,10)||1)),percent=Math.max(0,Math.min(100,Math.round(active/capacity*100))),online=!!a.online;return '<tr data-agent-row data-search="'+esc((a.name+' '+a.email+' '+a.login).toLowerCase())+'"><td class="hc-agent-select-cell"><input type="checkbox" data-agent-select value="'+id+'" aria-label="Select '+name+'"></td><td data-label="Agent"><div class="hc-agent-identity"><strong>'+name+'</strong><small class="hc-agent-subline">'+email+'</small><code class="hc-agent-login">'+login+'</code></div></td><td data-label="Availability"><span class="hc-agent-state '+(online?'is-online':'is-offline')+'"><i></i>'+(online?'Available':'Offline')+'</span></td><td data-label="Workload &amp; capacity"><div class="hc-agent-workload"><div class="hc-agent-workload-main"><div class="hc-agent-workload-summary"><strong data-agent-active>'+active+' / '+capacity+'</strong><small>active / limit</small></div><div class="hc-agent-workload-meter" role="img" aria-label="'+active+' of '+capacity+' active-work slots used"><span style="width:'+percent+'%"></span></div></div><label class="hc-agent-capacity-field"><span>Limit</span><input class="hc-agent-capacity" type="number" min="1" max="500" step="1" value="'+capacity+'" data-agent-capacity="'+id+'" aria-label="Shared active-work capacity for '+name+'"></label></div></td><td data-label="Actions"><div class="hc-agent-row-actions"><details class="hc-agent-menu"><summary aria-label="Actions for '+name+'"><i class="fa-solid fa-ellipsis"></i><span class="screen-reader-text">Agent actions</span></summary><div class="hc-agent-menu-panel"><button type="button" data-agent-action="edit" data-agent="'+id+'" data-agent-name="'+name+'" data-agent-email="'+email+'"><i class="fa-regular fa-pen-to-square"></i> Edit profile</button><button type="button" data-agent-action="availability" data-available="'+(online?0:1)+'" data-agent="'+id+'"><i class="fa-solid fa-power-off"></i> '+(online?'Set offline':'Set available')+'</button><button type="button" data-agent-action="reset_password" data-agent="'+id+'"><i class="fa-regular fa-envelope"></i> Send reset email</button><button type="button" class="is-danger" data-agent-action="force_logout" data-agent="'+id+'"><i class="fa-solid fa-right-from-bracket"></i> Force logout</button></div></details></div></td></tr>'}).join(''):'<tr><td colspan="5"><div class="hc-agent-empty"><strong>No agents found</strong><span>Try another search or create a new agent.</span></div></td></tr>';updateBulk();var countNode=root.querySelector('.hc-agent-count');if(countNode)countNode.textContent=rows.length;if(status){var available=visible.filter(function(a){return !!a.online}).length;status.textContent=visible.length+' of '+rows.length+' agents · '+available+' available · '+(visible.length-available)+' offline'}}async function load(){if(status)status.textContent='Loading agent directory…';try{var r=await request('hc_agent_directory',{});if(!r.success)throw new Error(r.data&&r.data.message||'Could not load agents');rows=r.data.agents||[];render()}catch(e){if(status)status.textContent=e.message;body.innerHTML='<tr><td colspan="5"><div class="hc-agent-empty">Directory request failed. Use Refresh to retry.</div></td></tr>'}}if(search)search.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(render,180)});if(refresh)refresh.addEventListener('click',load);if(all)all.addEventListener('change',function(){body.querySelectorAll('[data-agent-select]').forEach(function(x){x.checked=all.checked});updateBulk()});function refreshWorkloadCell(input){var cell=input.closest('.hc-agent-workload');if(!cell)return;var activeNode=cell.querySelector('[data-agent-active]'),active=Math.max(0,parseInt(activeNode?activeNode.textContent:'0',10)||0),capacity=Math.max(1,Math.min(500,parseInt(input.value,10)||1)),percent=Math.max(0,Math.min(100,Math.round(active/capacity*100))),label=cell.querySelector('[data-agent-active]'),fill=cell.querySelector('.hc-agent-workload-meter span'),meter=cell.querySelector('.hc-agent-workload-meter');input.value=capacity;if(label)label.textContent=active+' / '+capacity;if(fill)fill.style.width=percent+'%';if(meter)meter.setAttribute('aria-label',active+' of '+capacity+' active-work slots used')}body.addEventListener('change',function(e){if(e.target.matches('[data-agent-select]'))updateBulk();if(e.target.matches('[data-agent-capacity]')){var input=e.target,capacity=Math.max(1,Math.min(500,parseInt(input.value,10)||1));input.value=capacity;refreshWorkloadCell(input);if(status)status.textContent='Saving shared capacity…';input.disabled=true;request('hc_agent_manage',{agent_id:input.dataset.agentCapacity,task:'capacity',capacity:capacity}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Capacity update failed');if(status)status.textContent=r.data.message||'Shared capacity saved.'}).catch(function(err){if(status)status.textContent=err.message;load()}).finally(function(){input.disabled=false})}});body.addEventListener('click',async function(e){var b=e.target.closest('[data-agent-action]');if(!b)return;var id=b.dataset.agent,task=b.dataset.agentAction,extra={agent_id:id,task:task};if(task==='edit'){var nm=prompt('Agent display name:',b.dataset.agentName||'');if(nm===null)return;var em=prompt('Agent email address:',b.dataset.agentEmail||'');if(em===null)return;extra.name=nm;extra.email=em}else if(task==='availability'){extra.available=b.dataset.available}else if(task==='force_logout'&&!confirm('Force logout this agent and return their active tickets to the queue?'))return;else if(task==='reset_password'&&!confirm('Send a secure password-reset email to this agent?'))return;b.disabled=true;try{var r=await request('hc_agent_manage',extra);if(!r.success)throw new Error(r.data&&r.data.message||'Agent action failed');if(status)status.textContent=r.data.message||'Agent updated.';await load()}catch(err){if(status)status.textContent=err.message}finally{b.disabled=false}});if(bulk)bulk.addEventListener('click',async function(){var ids=selected();if(!ids.length)return;if(!confirm('Permanently delete '+ids.length+' selected agent accounts? Their active tickets will be returned to the support queue.'))return;bulk.disabled=true;if(status)status.textContent='Deleting selected agent accounts…';try{var r=await request('hc_agent_bulk_delete',{agent_ids:ids});if(!r.success)throw new Error(r.data&&r.data.message||'Bulk deletion failed');if(status)status.textContent=r.data.message;await load()}catch(e){if(status)status.textContent=e.message}finally{updateBulk()}});load();})();
</script>



<style id="hc-agent-actions-floating-menu">
#hc-agents-admin .hc-agent-row-actions{position:relative;overflow:visible!important}
#hc-agents-admin .hc-agent-menu{position:relative!important;display:inline-block!important;z-index:2}
#hc-agents-admin .hc-agent-menu[open]{z-index:100101}
#hc-agents-admin .hc-agent-menu>summary{position:relative;z-index:1}
#hc-agents-admin .hc-agent-menu-panel{position:fixed!important;top:0!important;left:0!important;right:auto!important;bottom:auto!important;display:grid!important;gap:3px!important;width:230px!important;max-width:calc(100vw - 24px)!important;max-height:min(360px,calc(100dvh - 24px))!important;margin:0!important;padding:6px!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;z-index:100102!important;visibility:hidden!important;opacity:0!important;pointer-events:none!important;transform:none!important;border:1px solid #e2e6ee!important;border-radius:11px!important;background:#fff!important;box-shadow:0 14px 36px rgba(18,28,48,.20)!important;transition:opacity .12s ease!important}
#hc-agents-admin .hc-agent-menu-panel.is-positioned{visibility:visible!important;opacity:1!important;pointer-events:auto!important}
#hc-agents-admin .hc-agent-menu-panel button{display:flex!important;align-items:center!important;gap:9px!important;width:100%!important;min-width:0!important;min-height:36px!important;padding:8px 10px!important;border:0!important;border-radius:7px!important;background:transparent!important;color:#465269!important;text-align:left!important;font-size:11px!important;font-weight:650!important;white-space:normal!important;overflow-wrap:anywhere!important;cursor:pointer!important}
#hc-agents-admin .hc-agent-menu-panel button:hover{background:#f4f5fa!important;color:#443aa8!important}
#hc-agents-admin .hc-agent-menu-panel button.is-danger{color:#b33d4b!important}
#hc-agents-admin .hc-agent-menu-panel button.is-danger:hover{background:#fff2f2!important}
#hc-agents-admin .hc-agent-menu-panel button i{flex:0 0 14px;width:14px;text-align:center}
</style>
<script id="hc-agent-actions-floating-menu-js">
(function(){
 var root=document.getElementById('hc-agents-admin');if(!root)return;
 function clearPosition(details){
  if(!details)return;
  var panel=details.querySelector('.hc-agent-menu-panel');
  if(panel){panel.classList.remove('is-positioned');panel.style.removeProperty('top');panel.style.removeProperty('left');panel.style.removeProperty('width');}
 }
 function closeMenu(details){if(!details)return;details.open=false;clearPosition(details);}
 function closeAll(){root.querySelectorAll('.hc-agent-menu[open]').forEach(closeMenu);}
 function placeMenu(details){
  if(!details||!details.open)return;
  root.querySelectorAll('.hc-agent-menu[open]').forEach(function(other){if(other!==details)closeMenu(other);});
  var summary=details.querySelector(':scope > summary'),panel=details.querySelector('.hc-agent-menu-panel');
  if(!summary||!panel)return;
  clearPosition(details);
  var rect=summary.getBoundingClientRect();
  var width=Math.max(180,Math.min(230,window.innerWidth-24));
  panel.style.width=width+'px';panel.style.left='0px';panel.style.top='0px';
  var height=Math.min(Math.max(panel.scrollHeight,80),360,window.innerHeight-24);
  var below=window.innerHeight-rect.bottom-12;
  var top=below>=Math.min(height,180)?rect.bottom+6:Math.max(12,rect.top-height-6);
  var left=Math.min(Math.max(12,rect.right-width),window.innerWidth-width-12);
  panel.style.top=Math.round(top)+'px';panel.style.left=Math.round(left)+'px';
  panel.classList.add('is-positioned');
 }
 document.addEventListener('click',function(event){
  var summary=event.target.closest&&event.target.closest('#hc-agents-admin .hc-agent-menu > summary');
  if(summary){var details=summary.parentElement;window.setTimeout(function(){if(details.open)placeMenu(details);else clearPosition(details);},0);return;}
  var panel=event.target.closest&&event.target.closest('#hc-agents-admin .hc-agent-menu-panel');
  if(panel){if(event.target.closest('button')){var menu=panel.closest('.hc-agent-menu');window.setTimeout(function(){closeMenu(menu);},0);}return;}
  if(!event.target.closest||!event.target.closest('#hc-agents-admin .hc-agent-menu'))closeAll();
 },true);
 document.addEventListener('keydown',function(event){if(event.key==='Escape')closeAll();});
 window.addEventListener('resize',closeAll,{passive:true});
})();
</script>
