<?php
if (!defined('ABSPATH') || !current_user_can('manage_options')) return;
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
$hc_template_notice = '';
if (isset($_POST['hc_agent_email_templates']) && check_admin_referer('hc_agent_email_templates')) {
 $values['welcome_subject'] = sanitize_text_field(wp_unslash($_POST['welcome_subject'] ?? ''));
 $values['welcome_body'] = sanitize_textarea_field(wp_unslash($_POST['welcome_body'] ?? ''));
 $values['reset_subject'] = sanitize_text_field(wp_unslash($_POST['reset_subject'] ?? ''));
 $values['reset_body'] = sanitize_textarea_field(wp_unslash($_POST['reset_body'] ?? ''));
 update_option('hc_escalation_agent_welcome_subject', $values['welcome_subject']);
 update_option('hc_escalation_agent_welcome_body', $values['welcome_body']);
 update_option('hc_escalation_reset_subject', $values['reset_subject']);
 update_option('hc_escalation_reset_body', $values['reset_body']);
 $hc_template_notice = 'Agent email templates saved.';
}
preg_match_all('/\{[a-z0-9_]+\}/i', $values['welcome_subject'] . "\n" . $values['welcome_body'], $hc_welcome_matches);
preg_match_all('/\{[a-z0-9_]+\}/i', $values['reset_subject'] . "\n" . $values['reset_body'], $hc_reset_matches);
$hc_welcome_tokens = array_values(array_unique($hc_welcome_matches[0] ?? array()));
$hc_reset_tokens = array_values(array_unique($hc_reset_matches[0] ?? array()));
?>
<section class="hc-ops-email-card" id="hc-agent-email-templates">
 <div class="hc-ops-email-card-head"><div><span>HELP CENTER AGENT COMMUNICATION</span><h2>Agent welcome & password reset</h2><p>Manage the only two emails sent from agent account administration. Password resets are sent only through the secure reset workflow.</p></div><i class="fa-regular fa-envelope"></i></div>
 <?php if ($hc_template_notice): ?><div class="hc-ops-email-notice" role="status"><?php echo esc_html($hc_template_notice); ?></div><?php endif; ?>
 <form method="post" id="hc-agent-template-form">
  <?php wp_nonce_field('hc_agent_email_templates'); ?><input type="hidden" name="hc_agent_email_templates" value="1">
  <div class="hc-template-layout">
   <div class="hc-template-editor">
    <div class="hc-template-tabs" role="tablist">
     <button type="button" class="is-active" data-template="welcome" role="tab" aria-selected="true"><i class="fa-solid fa-user-plus"></i> Agent welcome</button>
     <button type="button" data-template="reset" role="tab" aria-selected="false"><i class="fa-solid fa-key"></i> Password reset</button>
    </div>
    <div class="hc-template-panel is-active" data-panel="welcome">
     <label class="hc-template-field"><span>Email subject</span><input name="welcome_subject" value="<?php echo esc_attr($values['welcome_subject']); ?>" data-preview-subject="welcome"></label>
     <label class="hc-template-field"><span>Email message</span><textarea rows="10" name="welcome_body" data-preview-body="welcome"><?php echo esc_textarea($values['welcome_body']); ?></textarea></label>
     <div class="hc-template-tokens"><strong>Shortcodes for agent welcome</strong><p>Only placeholders used by this message are listed.</p><div><?php foreach ($hc_welcome_tokens as $token): ?><button type="button" data-token="<?php echo esc_attr($token); ?>"><?php echo esc_html($token); ?></button><?php endforeach; ?></div></div>
    </div>
    <div class="hc-template-panel" data-panel="reset" hidden>
     <label class="hc-template-field"><span>Email subject</span><input name="reset_subject" value="<?php echo esc_attr($values['reset_subject']); ?>" data-preview-subject="reset"></label>
     <label class="hc-template-field"><span>Email message</span><textarea rows="10" name="reset_body" data-preview-body="reset"><?php echo esc_textarea($values['reset_body']); ?></textarea></label>
     <div class="hc-template-tokens"><strong>Shortcodes for password reset</strong><p>Only placeholders used by this message are listed.</p><div><?php foreach ($hc_reset_tokens as $token): ?><button type="button" data-token="<?php echo esc_attr($token); ?>"><?php echo esc_html($token); ?></button><?php endforeach; ?></div></div>
    </div>
   </div>
   <aside class="hc-template-preview"><div class="hc-preview-top"><span><i class="fa-solid fa-eye"></i> LIVE PREVIEW</span><span class="hc-preview-live">Live</span></div><div class="hc-preview-mail"><div class="hc-preview-brand"><span class="hc-preview-brand-icon"><i class="fa-solid fa-life-ring"></i></span><span><b><?php echo esc_html(get_bloginfo('name')); ?></b><small>Help Center Support</small></span></div><div class="hc-preview-divider"></div><div class="hc-preview-subject-label">SUBJECT</div><h3 id="hc-template-preview-subject"></h3><div id="hc-template-preview-body" class="hc-preview-body"></div><div class="hc-preview-footer">This is an automated message from <?php echo esc_html(get_bloginfo('name')); ?>.</div></div><p class="hc-preview-note">Preview uses example values. Actual emails use the recipient’s account details and a secure, single-use reset link.</p></aside>
  </div>
  <div class="hc-template-save"><span>Changes apply to future agent invitations and password-reset requests.</span><button type="submit" class="button button-primary"><i class="fa-solid fa-floppy-disk"></i> Save agent email templates</button></div>
 </form>
</section>
<style>
#hc-agent-email-templates{padding:22px;border:1px solid #e5e9f1;border-radius:15px;background:#fff;box-shadow:0 4px 16px rgba(25,39,66,.025)}
#hc-agent-email-templates .hc-ops-email-card-head{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:18px;padding-bottom:15px;border-bottom:1px solid #edf0f5}
#hc-agent-email-templates .hc-ops-email-card-head span{font-size:9px;font-weight:800;letter-spacing:.12em;color:#6259bd}
#hc-agent-email-templates .hc-ops-email-card-head h2{margin:5px 0;color:#1d2a40;font-size:17px}
#hc-agent-email-templates .hc-ops-email-card-head p{margin:0;color:#7c899c;font-size:11px}
#hc-agent-email-templates .hc-ops-email-card-head>i{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#f0efff;color:#5146bd}
#hc-agent-email-templates .hc-ops-email-notice{margin:0 0 14px;padding:10px 12px;border:1px solid #d4eadc;border-radius:9px;background:#f2fbf5;color:#246f4e;font-size:12px}
#hc-agent-email-templates .hc-template-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.8fr);gap:18px}
#hc-agent-email-templates .hc-template-tabs{display:flex;gap:6px;padding:5px;border-radius:10px;background:#f4f5fa;margin-bottom:14px}
#hc-agent-email-templates .hc-template-tabs button{padding:9px 12px;border:0;border-radius:8px;background:transparent;color:#68738a;font-size:11px;font-weight:750;cursor:pointer}
#hc-agent-email-templates .hc-template-tabs button.is-active{background:#fff;color:#5146bd;box-shadow:0 2px 8px #25264a12}
#hc-agent-email-templates .hc-template-panel[hidden]{display:none}
#hc-agent-email-templates .hc-template-panel{display:grid;gap:12px}
#hc-agent-email-templates .hc-template-field{display:grid;gap:6px;color:#42495f;font-size:11px;font-weight:700}
#hc-agent-email-templates input,#hc-agent-email-templates textarea{box-sizing:border-box;width:100%;border:1px solid #dfe3ec;border-radius:9px;padding:10px 12px;font:12px Inter,sans-serif}
#hc-agent-email-templates textarea{line-height:1.6;resize:vertical}
#hc-agent-email-templates .hc-template-tokens{padding:11px;border:1px solid #e9e9f2;border-radius:10px;background:#fafaff}
#hc-agent-email-templates .hc-template-tokens strong{font-size:11px;color:#42495f}
#hc-agent-email-templates .hc-template-tokens p{margin:4px 0 8px;color:#7a8094;font-size:10px}
#hc-agent-email-templates .hc-template-tokens>div{display:flex;gap:6px;flex-wrap:wrap}
#hc-agent-email-templates .hc-template-tokens button{padding:5px 7px;border:1px solid #dedcf4;border-radius:7px;background:#fff;color:#5146bd;font:600 10px monospace;cursor:pointer}
#hc-agent-email-templates .hc-template-preview{padding:13px;border:1px solid #e7e8f0;border-radius:12px;background:#f7f8fc}
#hc-agent-email-templates .hc-preview-top{display:flex;justify-content:space-between;margin-bottom:10px;color:#6d7288;font-size:10px;font-weight:800}
#hc-agent-email-templates .hc-preview-mail{padding:18px;border:1px solid #e9eaf1;border-radius:10px;background:#fff}
#hc-agent-email-templates .hc-preview-brand{display:flex;align-items:center;gap:9px;margin-bottom:12px}
#hc-agent-email-templates .hc-preview-brand-icon{display:grid;place-items:center;width:32px;height:32px;border-radius:9px;background:#efefff;color:#5146bd}
#hc-agent-email-templates .hc-preview-divider{border-top:1px solid #edf0f5;margin:12px 0}
#hc-agent-email-templates .hc-preview-subject-label{font-size:9px;color:#8d95a6;font-weight:800}
#hc-agent-email-templates #hc-template-preview-subject{font-size:14px;color:#27324a}
#hc-agent-email-templates #hc-template-preview-body{white-space:pre-wrap;color:#50596d;font-size:11px;line-height:1.65}
#hc-agent-email-templates .hc-template-save{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:16px;padding-top:14px;border-top:1px solid #edf0f5}
#hc-agent-email-templates .hc-template-save span{color:#7b8497;font-size:10px}
@media(max-width:900px){#hc-agent-email-templates .hc-template-layout{grid-template-columns:1fr}#hc-agent-email-templates .hc-template-save{align-items:stretch;flex-direction:column}}
</style>
<script>
(function(){
 var root=document.getElementById('hc-agent-email-templates');if(!root)return;
 var active='welcome',tabs=root.querySelectorAll('[data-template]'),panels=root.querySelectorAll('[data-panel]');
 function sample(value){return String(value||'').replace(/\{name\}/g,'Alex Morgan').replace(/\{login\}/g,'alex.morgan').replace(/\{email\}/g,'alex@example.com').replace(/\{portal\}/g,'https://example.com/support-agent/').replace(/\{password\}/g,'A-secure-password').replace(/\{reset_url\}/g,'https://example.com/reset/secure-token');}
 function preview(){var subject=root.querySelector('[data-preview-subject="'+active+'"]'),body=root.querySelector('[data-preview-body="'+active+'"]'),s=root.querySelector('#hc-template-preview-subject'),b=root.querySelector('#hc-template-preview-body');if(s)s.textContent=sample(subject&&subject.value);if(b)b.textContent=sample(body&&body.value);}
 function choose(key){active=key;tabs.forEach(function(t){var on=t.dataset.template===key;t.classList.toggle('is-active',on);t.setAttribute('aria-selected',on?'true':'false')});panels.forEach(function(p){p.hidden=p.dataset.panel!==key;p.classList.toggle('is-active',!p.hidden)});preview();}
 tabs.forEach(function(t){t.addEventListener('click',function(){choose(t.dataset.template)})});
 root.querySelectorAll('[data-preview-subject],[data-preview-body]').forEach(function(el){el.addEventListener('input',preview)});
 root.addEventListener('click',function(e){var token=e.target.closest('[data-token]');if(!token)return;var field=root.querySelector('[data-preview-body="'+active+'"]');if(!field)return;var start=field.selectionStart||0,end=field.selectionEnd||0;field.value=field.value.slice(0,start)+token.dataset.token+field.value.slice(end);field.focus();field.selectionStart=field.selectionEnd=start+token.dataset.token.length;preview();});
 choose('welcome');
})();
</script>