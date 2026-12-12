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
<?php
$hc_support_email_defaults = array(
 'reply_subject' => 'New reply to your Help Center support request #{ticket_id}',
 'reply_body' => "Hello {customer_name},\n\n{message}\n\nThis ticket is in email follow-up mode. Further updates from our support team will be sent to this email address.\n\nTicket #{ticket_id}",
 'attachment_subject' => 'File attached to your Help Center support request #{ticket_id}',
 'attachment_body' => "Hello {customer_name},\n\nOur support team sent you the file: {attachment_name}. Please find it attached.\n\nTicket #{ticket_id}"
);
$hc_support_email_values = array();
foreach ($hc_support_email_defaults as $key=>$default) $hc_support_email_values[$key] = (string)get_option('hc_escalation_email_'.$key, $default);
$hc_support_email_notice = '';
if (isset($_POST['hc_support_email_templates']) && check_admin_referer('hc_support_email_templates')) {
 foreach ($hc_support_email_defaults as $key=>$default) {
  $field = 'hc_support_'.$key;
  $hc_support_email_values[$key] = $key === 'reply_subject' || $key === 'attachment_subject'
   ? sanitize_text_field(wp_unslash($_POST[$field] ?? ''))
   : sanitize_textarea_field(wp_unslash($_POST[$field] ?? ''));
  update_option('hc_escalation_email_'.$key, $hc_support_email_values[$key]);
 }
 $hc_support_email_notice = 'HelpCenter email-follow-up templates saved.';
}
preg_match_all('/\\{[a-z0-9_]+\\}/i', $hc_support_email_values['reply_subject']."\n".$hc_support_email_values['reply_body'], $hc_support_reply_matches);
preg_match_all('/\\{[a-z0-9_]+\\}/i', $hc_support_email_values['attachment_subject']."\n".$hc_support_email_values['attachment_body'], $hc_support_attachment_matches);
$hc_support_reply_tokens = array_values(array_unique($hc_support_reply_matches[0] ?? array()));
$hc_support_attachment_tokens = array_values(array_unique($hc_support_attachment_matches[0] ?? array()));
?>
<section class="hc-ops-email-card" id="hc-support-email-templates">
 <div class="hc-ops-email-card-head"><div><span>HELPCENTER HUMAN SUPPORT</span><h2>Email follow-up replies & attachments</h2><p>These messages are sent when an existing human-support conversation has moved to email follow-up mode. They do not affect live chat or HCK ticket mail.</p></div><i class="fa-solid fa-paper-plane"></i></div>
 <?php if ($hc_support_email_notice): ?><div class="hc-ops-email-notice" role="status"><?php echo esc_html($hc_support_email_notice); ?></div><?php endif; ?>
 <form method="post" id="hc-support-email-template-form">
  <?php wp_nonce_field('hc_support_email_templates'); ?><input type="hidden" name="hc_support_email_templates" value="1">
  <div class="hc-support-email-template-grid">
   <div class="hc-support-email-template">
    <h3>Agent text reply</h3>
    <label><span>Email subject</span><input name="hc_support_reply_subject" value="<?php echo esc_attr($hc_support_email_values['reply_subject']); ?>"></label>
    <label><span>Email message</span><textarea rows="8" name="hc_support_reply_body"><?php echo esc_textarea($hc_support_email_values['reply_body']); ?></textarea></label>
    <div class="hc-template-tokens"><strong>Shortcodes for text reply</strong><p>Only variables present in this template are listed.</p><div><?php foreach ($hc_support_reply_tokens as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?></div></div>
   </div>
   <div class="hc-support-email-template">
    <h3>Agent file attachment</h3>
    <label><span>Email subject</span><input name="hc_support_attachment_subject" value="<?php echo esc_attr($hc_support_email_values['attachment_subject']); ?>"></label>
    <label><span>Email message</span><textarea rows="8" name="hc_support_attachment_body"><?php echo esc_textarea($hc_support_email_values['attachment_body']); ?></textarea></label>
    <div class="hc-template-tokens"><strong>Shortcodes for attachment email</strong><p>Only variables present in this template are listed.</p><div><?php foreach ($hc_support_attachment_tokens as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?></div></div>
   </div>
  </div>
  <p class="hc-support-email-warning">Attachment emails keep the existing secure attachment retrieval and retry process. The template controls message text only; they do not expose a public file URL.</p>
  <div class="hc-template-save"><span>Existing templates remain active until you save edits.</span><button type="submit" class="button button-primary"><i class="fa-solid fa-floppy-disk"></i> Save HelpCenter follow-up emails</button></div>
 </form>
</section>
<style>
#hc-support-email-templates .hc-support-email-template-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
#hc-support-email-templates .hc-support-email-template{display:grid;align-content:start;gap:10px;padding:14px;border:1px solid #e8ebf2;border-radius:12px;background:#fafbfe}
#hc-support-email-templates .hc-support-email-template h3{margin:0;color:#334158;font-size:12px}
#hc-support-email-templates .hc-support-email-template label{display:grid;gap:5px;color:#566277;font-size:10px;font-weight:750}
#hc-support-email-templates .hc-support-email-template input,#hc-support-email-templates .hc-support-email-template textarea{width:100%;box-sizing:border-box;border:1px solid #dfe4ed;border-radius:8px;padding:9px 10px;font:12px Inter,sans-serif;background:#fff}
#hc-support-email-templates .hc-support-email-template textarea{line-height:1.55;resize:vertical}
#hc-support-email-templates .hc-template-tokens code{display:inline-block;margin:3px 4px 3px 0;padding:4px 7px;border:1px solid #e2e5ee;border-radius:6px;background:#fff;color:#5146bd;font:600 10px monospace}
#hc-support-email-templates .hc-support-email-warning{margin:13px 0 0;padding:10px 12px;border:1px solid #e5e9f2;border-radius:9px;background:#fafbfe;color:#738097;font-size:10px;line-height:1.5}
@media(max-width:900px){#hc-support-email-templates .hc-support-email-template-grid{grid-template-columns:1fr}}
</style>
<?php
$hc_contact_email_defaults = array(
 'customer_subject' => 'We received your message — {site_name}',
 'customer_body' => '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,sans-serif"><table role="presentation" width="100%" style="max-width:600px;margin:auto;background:#fff;border-radius:14px;padding:28px"><tr><td><h1 style="color:#4f46e5">We received your message</h1><p>Hi {customer_name},</p><p>Thanks for contacting {site_name}. We have received your message and our team will reply within 24 hours.</p><h3>Your message</h3><p><strong>Subject:</strong> {subject}</p><div>{message}</div>{attachment_row}<p><a href="{helpcenter_url}">Visit Help Center</a></p><small>This email was sent by {site_name}.</small></td></tr></table></body></html>',
 'admin_subject' => '[New Inquiry] {subject}',
 'admin_body' => '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,sans-serif"><table role="presentation" width="100%" style="max-width:600px;margin:auto;background:#fff;border-radius:12px;padding:24px"><tr><td><h2>New Help Center inquiry</h2><p><strong>From:</strong> {customer_name}</p><p><strong>Email:</strong> <a href="mailto:{customer_email}">{customer_email}</a></p><p><strong>Subject:</strong> {subject}</p>{attachment_row}<h3>Message</h3><div>{message}</div><p>Reply from your mail client — the response goes to {customer_email}.</p><small>Received {sent_at} UTC · {site_name}</small></td></tr></table></body></html>'
);
$hc_contact_email_values = array();
foreach ($hc_contact_email_defaults as $key=>$default) $hc_contact_email_values[$key] = (string)get_option('hc_contact_email_'.$key, $default);
$hc_contact_email_notice = '';
if (isset($_POST['hc_contact_email_templates']) && check_admin_referer('hc_contact_email_templates')) {
 foreach ($hc_contact_email_defaults as $key=>$default) {
  $field = 'hc_contact_'.$key;
  if (strpos($key, 'subject') !== false) {
   $hc_contact_email_values[$key] = sanitize_text_field(wp_unslash($_POST[$field] ?? ''));
  } else {
   $allowed = wp_kses_allowed_html('post');
   foreach (array('table','thead','tbody','tfoot','tr','td','th') as $tag) $allowed[$tag] = array('role'=>true,'width'=>true,'height'=>true,'align'=>true,'valign'=>true,'cellpadding'=>true,'cellspacing'=>true,'border'=>true,'style'=>true,'class'=>true);
   foreach (array('html','head','body','meta') as $tag) $allowed[$tag] = array('charset'=>true,'name'=>true,'content'=>true,'style'=>true);
   foreach (array('p','div','span','small','strong','b','i','h1','h2','h3','a') as $tag) { if (!isset($allowed[$tag])) $allowed[$tag] = array(); $allowed[$tag]['style']=true; }
   $hc_contact_email_values[$key] = wp_kses(wp_unslash($_POST[$field] ?? ''), $allowed);
  }
  update_option('hc_contact_email_'.$key, $hc_contact_email_values[$key]);
 }
 $hc_contact_email_notice = 'HelpCenter contact-form email templates saved.';
}
foreach ($hc_contact_email_defaults as $key=>$default) {
 preg_match_all('/\\{[a-z0-9_]+\\}/i', $hc_contact_email_values[$key], $hc_contact_email_matches[$key]);
 $hc_contact_email_tokens[$key] = array_values(array_unique($hc_contact_email_matches[$key][0] ?? array()));
}
?>
<section class="hc-ops-email-card" id="hc-contact-email-templates">
 <div class="hc-ops-email-card-head"><div><span>HELPCENTER PUBLIC CONTACT FORM</span><h2>Contact confirmation & team notification</h2><p>Customize the customer confirmation and the internal inquiry email. Leave the existing layout and message placeholders intact unless you are deliberately changing the email markup.</p></div><i class="fa-regular fa-envelope"></i></div>
 <?php if ($hc_contact_email_notice): ?><div class="hc-ops-email-notice" role="status"><?php echo esc_html($hc_contact_email_notice); ?></div><?php endif; ?>
 <form method="post" id="hc-contact-email-template-form">
  <?php wp_nonce_field('hc_contact_email_templates'); ?><input type="hidden" name="hc_contact_email_templates" value="1">
  <div class="hc-support-email-template-grid">
   <div class="hc-support-email-template">
    <h3>Customer confirmation</h3>
    <label><span>Email subject</span><input name="hc_contact_customer_subject" value="<?php echo esc_attr($hc_contact_email_values['customer_subject']); ?>"></label>
    <label><span>Email body (HTML)</span><textarea rows="13" name="hc_contact_customer_body" spellcheck="false"><?php echo esc_textarea($hc_contact_email_values['customer_body']); ?></textarea></label>
    <div class="hc-template-tokens"><strong>Shortcodes for customer confirmation</strong><div><?php foreach ($hc_contact_email_tokens['customer_subject'] as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?><?php foreach ($hc_contact_email_tokens['customer_body'] as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?></div></div>
   </div>
   <div class="hc-support-email-template">
    <h3>Internal team notification</h3>
    <label><span>Email subject</span><input name="hc_contact_admin_subject" value="<?php echo esc_attr($hc_contact_email_values['admin_subject']); ?>"></label>
    <label><span>Email body (HTML)</span><textarea rows="13" name="hc_contact_admin_body" spellcheck="false"><?php echo esc_textarea($hc_contact_email_values['admin_body']); ?></textarea></label>
    <div class="hc-template-tokens"><strong>Shortcodes for team notification</strong><div><?php foreach ($hc_contact_email_tokens['admin_subject'] as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?><?php foreach ($hc_contact_email_tokens['admin_body'] as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; ?></div></div>
   </div>
  </div>
  <p class="hc-support-email-warning">HTML is sanitized when saved. Script tags and inline JavaScript are removed. Keep the required message and attachment placeholders so customer details and secure attachment links appear.</p>
  <div class="hc-template-save"><span>Existing branded messages remain in use until this template is saved.</span><button type="submit" class="button button-primary"><i class="fa-solid fa-floppy-disk"></i> Save contact-form emails</button></div>
 </form>
</section>