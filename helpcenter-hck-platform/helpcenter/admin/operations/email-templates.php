<?php
/** Native Support Operations email template editor for HelpCenter agent messages. */
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) return;

$hc_agent_email_defaults = array(
    'welcome_subject' => 'Your HelpCenter agent account',
    'welcome_body' => "Hello {name},\n\nYour HelpCenter agent account has been created.\nLogin ID: {login}\nTemporary password: {password}\nAgent portal: {portal}\n\nPlease sign in and change your password if required.",
    'reset_subject' => 'Reset your HelpCenter agent password',
    'reset_body' => "Hello {name},\n\nUse this secure link to reset your password: {reset_url}\n\nIf you did not request this, you can ignore this email.",
    'live_reply_subject' => 'New reply to your Help Center support request #{ticket_id}',
    'live_reply_body' => "Hello {name},\n\n{message}\n\nThis ticket is in email follow-up mode. Further updates from our support team will be sent to this email address.\n\nTicket #{ticket_id}",
    'live_attachment_subject' => 'File attached to your Help Center support request #{ticket_id}',
    'live_attachment_body' => "Hello {name},\n\nOur support team sent you the file: {attachment_name}. Please find it attached.\n\nTicket #{ticket_id}",
    'agent_followup_subject' => '{subject}',
    'agent_followup_body' => '<p>Hello {customer_name},</p><p>{message}</p><p>Regards,<br>{agent_name}</p>',
    'side_created_subject' => 'HelpCenter side conversation · Ticket #{ticket_id}',
    'side_created_body' => "A private side conversation was started about ticket #{ticket_id}.\nSubject: {subject}\nFrom: {sender_name}\nOpen the agent workspace: {portal_url}",
    'side_reply_subject' => 'New reply · {subject}',
    'side_reply_body' => "{sender_name} replied to side conversation for ticket #{ticket_id}.\nOpen the agent workspace: {portal_url}",
    'contact_customer_subject' => 'We received your message — {site_name}',
    'contact_customer_body' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#263044;line-height:1.6"><h2>We received your message</h2><p>Hello {name},</p><p>Thanks for contacting {site_name}. We have received your message and will reply within 24 hours.</p><p><strong>Subject:</strong> {subject}</p><p><strong>Message:</strong><br>{message}</p>{attachment_row}<p><a href="{helpcenter_url}">Visit Help Center</a></p></body></html>',
    'contact_admin_subject' => '[New Inquiry] {subject}',
    'contact_admin_body' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#263044;line-height:1.6"><h2>New Help Center inquiry</h2><p><strong>From:</strong> {name} ({email})</p><p><strong>Subject:</strong> {subject}</p><p><strong>Message:</strong><br>{message}</p>{attachment_row}<p><small>{date} · {site_name}</small></p></body></html>'
);
$hc_agent_email_values = array(
    'welcome_subject' => get_option('hc_escalation_agent_welcome_subject', $hc_agent_email_defaults['welcome_subject']),
    'welcome_body' => get_option('hc_escalation_agent_welcome_body', $hc_agent_email_defaults['welcome_body']),
    'reset_subject' => get_option('hc_escalation_reset_subject', $hc_agent_email_defaults['reset_subject']),
    'reset_body' => get_option('hc_escalation_reset_body', $hc_agent_email_defaults['reset_body']),
    'live_reply_subject' => get_option('hc_live_email_reply_subject', $hc_agent_email_defaults['live_reply_subject']),
    'live_reply_body' => get_option('hc_live_email_reply_body', $hc_agent_email_defaults['live_reply_body']),
    'live_attachment_subject' => get_option('hc_live_email_attachment_subject', $hc_agent_email_defaults['live_attachment_subject']),
    'live_attachment_body' => get_option('hc_live_email_attachment_body', $hc_agent_email_defaults['live_attachment_body']),
    'agent_followup_subject' => get_option('hc_agent_followup_email_subject', $hc_agent_email_defaults['agent_followup_subject']),
    'agent_followup_body' => get_option('hc_agent_followup_email_body', $hc_agent_email_defaults['agent_followup_body']),
    'side_created_subject' => get_option('hc_side_conversation_created_subject', $hc_agent_email_defaults['side_created_subject']),
    'side_created_body' => get_option('hc_side_conversation_created_body', $hc_agent_email_defaults['side_created_body']),
    'side_reply_subject' => get_option('hc_side_conversation_reply_subject', $hc_agent_email_defaults['side_reply_subject']),
    'side_reply_body' => get_option('hc_side_conversation_reply_body', $hc_agent_email_defaults['side_reply_body']),
    'contact_customer_subject' => get_option('hc_contact_customer_subject', $hc_agent_email_defaults['contact_customer_subject']),
    'contact_customer_body' => get_option('hc_contact_customer_body', $hc_agent_email_defaults['contact_customer_body']),
    'contact_admin_subject' => get_option('hc_contact_admin_subject', $hc_agent_email_defaults['contact_admin_subject']),
    'contact_admin_body' => get_option('hc_contact_admin_body', $hc_agent_email_defaults['contact_admin_body'])
);
$hc_agent_email_notice = '';

$hc_agent_email_templates = array(
    'welcome' => array(
        'title' => 'Agent welcome email',
        'description' => 'Sent when an administrator creates a HelpCenter support-agent account.',
        'subject_key' => 'welcome_subject',
        'body_key' => 'welcome_body'
    ),
    'reset' => array(
        'title' => 'Agent password reset',
        'description' => 'Used only for the secure password-reset email flow. The password itself is never emailed.',
        'subject_key' => 'reset_subject',
        'body_key' => 'reset_body'
    ),
    'live_reply' => array(
        'title' => 'Human support email follow-up reply',
        'description' => 'Sent when an agent replies to a HelpCenter conversation that is in email-follow-up mode.',
        'subject_key' => 'live_reply_subject',
        'body_key' => 'live_reply_body'
    ),
    'live_attachment' => array(
        'title' => 'Human support email attachment',
        'description' => 'Sent when an agent shares a file with a customer in email-follow-up mode. The file remains attached by the existing secure delivery path.',
        'subject_key' => 'live_attachment_subject',
        'body_key' => 'live_attachment_body'
    ),
    'agent_followup' => array(
        'title' => 'Agent-sent customer follow-up',
        'description' => 'HTML wrapper and subject for the explicit follow-up email sent by the assigned agent. The message content remains composed by the agent.',
        'subject_key' => 'agent_followup_subject',
        'body_key' => 'agent_followup_body'
    ),
    'side_created' => array(
        'title' => 'Internal side conversation started',
        'description' => 'Notifies the selected agent when another agent starts a private side conversation about a ticket.',
        'subject_key' => 'side_created_subject',
        'body_key' => 'side_created_body'
    ),
    'side_reply' => array(
        'title' => 'Internal side conversation reply',
        'description' => 'Notifies the other participant when a private side conversation receives a reply.',
        'subject_key' => 'side_reply_subject',
        'body_key' => 'side_reply_body'
    ),
    'contact_customer' => array(
        'title' => 'Contact form customer confirmation',
        'description' => 'Sent to the person who submits the public Help Center contact form. HTML is allowed; message and customer fields are safely escaped before insertion.',
        'subject_key' => 'contact_customer_subject',
        'body_key' => 'contact_customer_body'
    ),
    'contact_admin' => array(
        'title' => 'Contact form administrator alert',
        'description' => 'Internal HTML summary sent to the configured Help Center support email when a contact request arrives.',
        'subject_key' => 'contact_admin_subject',
        'body_key' => 'contact_admin_body'
    )
);
?>
<section class="hcops-card hcops-email-template-module" id="hcops-agent-email-templates">
 <div class="hcops-card-head"><div><h3>HelpCenter email templates</h3><p>HelpCenter agent, customer contact, human-conversation and internal side-conversation emails. Only shortcodes supported by each individual email are shown.</p></div></div>
 <div class="hcops-card-body">
  <p class="hcops-template-notice" id="hcopsAgentEmailNotice" role="status" hidden></p>
  <form method="post" id="hcopsAgentEmailForm" class="hcops-agent-email-form">
   <?php wp_nonce_field('hc_agent_email_templates'); ?>
   <input type="hidden" name="hc_agent_email_templates" value="1">
   <div class="hcops-email-template-grid">
    <?php foreach ($hc_agent_email_templates as $template_id => $template): ?>
     <?php
      $subject = (string) $hc_agent_email_values[$template['subject_key']];
      $body = (string) $hc_agent_email_values[$template['body_key']];
      preg_match_all('/\{[a-zA-Z0-9_]+\}/', $subject . "\n" . $body, $matches);
      $tokens = array_values(array_unique($matches[0]));
     ?>
     <details class="hcops-email-template-card" <?php echo $template_id === 'welcome' ? 'open' : ''; ?>>
      <summary><span><strong><?php echo esc_html($template['title']); ?></strong><small><?php echo esc_html($template['description']); ?></small></span><i class="fa-solid fa-chevron-down"></i></summary>
      <div class="hcops-email-template-fields">
       <label>Subject line<input type="text" name="<?php echo esc_attr($template['subject_key']); ?>" value="<?php echo esc_attr($subject); ?>" maxlength="200"></label>
       <label>Email body<textarea name="<?php echo esc_attr($template['body_key']); ?>" rows="9"><?php echo esc_textarea($body); ?></textarea></label>
       <div class="hcops-template-tokens"><strong>Shortcodes used in this email</strong>
        <?php if ($tokens): foreach ($tokens as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; else: ?><small>No shortcodes are currently used by this template.</small><?php endif; ?>
       </div>
      </div>
     </details>
    <?php endforeach; ?>
   </div>
   <div class="hcops-email-template-actions"><span>These changes update existing HelpCenter email options; no messages are sent when you save.</span><button type="submit" class="hcops-small-btn is-primary"><i class="fa-solid fa-floppy-disk"></i> Save HelpCenter templates</button></div>
  </form>
 </div>
</section>
<style>
.hcops-email-template-module{margin-top:15px}
.hcops-email-template-grid{display:grid;gap:10px}
.hcops-email-template-card{border:1px solid #e5eaf1;border-radius:12px;background:#fff;overflow:hidden}
.hcops-email-template-card>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;cursor:pointer;list-style:none}
.hcops-email-template-card>summary::-webkit-details-marker{display:none}
.hcops-email-template-card>summary span{display:grid;gap:4px}
.hcops-email-template-card>summary strong{color:#26344b;font-size:12px}
.hcops-email-template-card>summary small{color:#8793a6;font-size:10px}
.hcops-email-template-card>summary i{color:#6b63c9}
.hcops-email-template-fields{display:grid;gap:12px;padding:16px;border-top:1px solid #edf0f5}
.hcops-email-template-fields label{display:grid;gap:6px;color:#526078;font-size:11px;font-weight:700}
.hcops-email-template-fields input,.hcops-email-template-fields textarea{width:100%;box-sizing:border-box;border:1px solid #dce3ed;border-radius:9px;padding:10px 11px;color:#29374e;font:500 12px Inter,sans-serif}
.hcops-email-template-fields textarea{min-height:170px;font-family:ui-monospace,SFMono-Regular,monospace;font-size:11px;line-height:1.6}
.hcops-template-tokens{padding:10px 12px;border:1px solid #e7eaf2;border-radius:9px;background:#f8faff}
.hcops-template-tokens strong{display:block;margin-bottom:6px;color:#66728a;font-size:10px}
.hcops-template-tokens code{display:inline-block;margin:3px 4px 3px 0;padding:4px 6px;border-radius:5px;background:#eeeffc;color:#5146bd;font-size:10px}
.hcops-email-template-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:14px}
.hcops-email-template-actions>span{color:#8793a6;font-size:10px}
.hcops-template-notice{padding:10px 12px;border:1px solid #d8eee2;border-radius:9px;background:#f4fbf6;color:#26734f;font-size:11px}
</style>

<script>
(function(){
 var form=document.getElementById('hcopsAgentEmailForm');
 if(!form)return;
 form.addEventListener('submit',function(event){
  event.preventDefault();
  var button=form.querySelector('button[type="submit"]');
  var notice=document.getElementById('hcopsAgentEmailNotice');
  var payload=new URLSearchParams();
  payload.set('action','hc_ops_save_agent_email_templates');
  payload.set('nonce',<?php echo wp_json_encode(wp_create_nonce('hc_ops_console')); ?>);
  var formData=new FormData(form);
  payload.set('form_nonce',String(formData.get('_wpnonce')||''));
  ['welcome_subject','welcome_body','reset_subject','reset_body','live_reply_subject','live_reply_body','live_attachment_subject','live_attachment_body','agent_followup_subject','agent_followup_body','side_created_subject','side_created_body','side_reply_subject','side_reply_body','contact_customer_subject','contact_customer_body','contact_admin_subject','contact_admin_body'].forEach(function(key){payload.set(key,String(formData.get(key)||''));});
  button.disabled=true;notice.hidden=false;notice.textContent='Saving email templates…';
  fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:payload.toString()})
   .then(function(response){return response.json();})
   .then(function(result){if(!result||!result.success)throw new Error(result&&result.data&&result.data.message?result.data.message:'Could not save templates.');notice.textContent=result.data.message||'Templates saved.';})
   .catch(function(error){notice.textContent=error.message||'Could not save templates.';})
   .finally(function(){button.disabled=false;});
 });
})();
</script>
