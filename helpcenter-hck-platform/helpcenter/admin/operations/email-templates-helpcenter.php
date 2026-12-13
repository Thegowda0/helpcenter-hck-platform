<div class="hcops-native-settings"><div class="hcops-native-settings-head"><span class="hcops-eyebrow">HELP CENTER EMAIL</span><h2>HelpCenter agent email templates</h2><p>Agent welcome and secure password-reset templates. Only the relevant placeholders are shown beside these two templates.</p></div>
<details class="hc-agents-disclosure" id="hc-agent-templates"><summary><span><strong>Email templates</strong><small>Customize agent invitations and password resets, with a live preview.</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><section class="hc-agents-card hc-agent-templates" id="hc-agent-templates-panel"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">CUSTOMER & AGENT COMMUNICATION</span><h2>Email template studio</h2><p>Edit the emails sent for new agent accounts and password resets. Preview updates as you type.</p></div><span class="hc-agents-head-icon"><i class="fa-regular fa-envelope"></i></span></div>
  <form method="post" id="hc-agent-template-form"><?php wp_nonce_field('hc_agent_email_templates'); ?><input type="hidden" name="hc_agent_email_templates" value="1">
   <div class="hc-template-layout"><div class="hc-template-editor"><div class="hc-template-tabs" role="tablist"><button type="button" class="is-active" data-template="welcome" role="tab" aria-selected="true"><i class="fa-solid fa-user-plus"></i> Agent welcome</button><button type="button" data-template="reset" role="tab" aria-selected="false"><i class="fa-solid fa-key"></i> Password reset</button></div>
    <div class="hc-template-panel is-active" data-panel="welcome"><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="welcome_subject" value="<?php echo esc_attr($values['welcome_subject']); ?>" data-preview-subject="welcome"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="welcome_body" data-preview-body="welcome"><?php echo esc_textarea($values['welcome_body']); ?></textarea></label></div>
    <div class="hc-template-panel" data-panel="reset" hidden><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="reset_subject" value="<?php echo esc_attr($values['reset_subject']); ?>" data-preview-subject="reset"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="reset_body" data-preview-body="reset"><?php echo esc_textarea($values['reset_body']); ?></textarea></label></div>
    <div class="hc-template-tokens"><strong>Available placeholders</strong><p>Click a placeholder to copy it into the active email. Only placeholders used by that template are shown.</p><div data-token-panel="welcome"><button type="button" data-token="{name}">{name}</button><button type="button" data-token="{login}">{login}</button><button type="button" data-token="{email}">{email}</button><button type="button" data-token="{password}">{password}</button><button type="button" data-token="{portal}">{portal}</button></div><div data-token-panel="reset" hidden><button type="button" data-token="{name}">{name}</button><button type="button" data-token="{login}">{login}</button><button type="button" data-token="{email}">{email}</button><button type="button" data-token="{portal}">{portal}</button><button type="button" data-token="{reset_url}">{reset_url}</button></div></div>
   </div><aside class="hc-template-preview"><div class="hc-preview-top"><span><i class="fa-solid fa-eye"></i> LIVE PREVIEW</span><span class="hc-preview-live"><i></i> Live</span></div><div class="hc-preview-mail"><div class="hc-preview-brand"><span class="hc-preview-brand-icon"><i class="fa-solid fa-life-ring"></i></span><span><b><?php echo esc_html(get_bloginfo('name')); ?></b><small>Help Center Support</small></span></div><div class="hc-preview-divider"></div><div class="hc-preview-subject-label">SUBJECT</div><h3 id="hc-template-preview-subject"></h3><div id="hc-template-preview-body" class="hc-preview-body"></div><div class="hc-preview-footer">This is an automated message from <?php echo esc_html(get_bloginfo('name')); ?>.</div></div><p class="hc-preview-note">Sample values are used for preview only. Actual emails use the recipient’s account details and secure reset link.</p></aside></div>
   <section class="hcops-helpcenter-template-library">
    <div class="hcops-native-template-heading"><h3>HelpCenter support email templates</h3><p>Operational notification templates used by email follow-up, internal side conversations and the public contact form. Each editor lists only its own supported placeholders.</p></div>

    <details class="hcops-email-template-editor">
     <summary><strong>Pending email follow-up · reply</strong><span>Agent text reply sent to a customer in email follow-up mode.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="pending_reply_subject" value="<?php echo esc_attr($values['pending_reply_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="6" name="pending_reply_body"><?php echo esc_textarea($values['pending_reply_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{customer_name}</code><code>{message}</code><code>{ticket_id}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><strong>Pending email follow-up · attachment</strong><span>Customer email sent when the agent attaches a file.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="pending_attachment_subject" value="<?php echo esc_attr($values['pending_attachment_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="6" name="pending_attachment_body"><?php echo esc_textarea($values['pending_attachment_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{customer_name}</code><code>{attachment_name}</code><code>{ticket_id}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><strong>Agent side conversation · started</strong><span>Internal email notification when an agent starts a private side conversation.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="side_start_subject" value="<?php echo esc_attr($values['side_start_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="5" name="side_start_body"><?php echo esc_textarea($values['side_start_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{ticket_id}</code><code>{side_subject}</code><code>{agent_name}</code><code>{side_url}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><strong>Agent side conversation · reply</strong><span>Internal email notification when a colleague replies to the private side conversation.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="side_reply_subject" value="<?php echo esc_attr($values['side_reply_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="5" name="side_reply_body"><?php echo esc_textarea($values['side_reply_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{ticket_id}</code><code>{side_subject}</code><code>{agent_name}</code><code>{side_url}</code></div>
    </details>

    <div class="hcops-contact-template-toggle">
     <label><input type="checkbox" name="contact_templates_enabled" value="1" <?php checked($values['contact_templates_enabled'], '1'); ?>> Activate custom HelpCenter contact-form email templates</label>
     <p>When this is off, the existing built-in formatted contact emails remain unchanged. Turn it on to use and edit the two templates below.</p>
    </div>
    <details class="hcops-email-template-editor">
     <summary><strong>Contact form · customer confirmation</strong><span>Confirmation sent to the person who submits the HelpCenter contact form.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="contact_customer_subject" value="<?php echo esc_attr($values['contact_customer_subject']); ?>"></label>
     <label class="hc-template-field"><span>HTML email body</span><textarea class="large-text" rows="8" name="contact_customer_body"><?php echo esc_textarea($values['contact_customer_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{name}</code><code>{email}</code><code>{subject}</code><code>{message}</code><code>{site_name}</code><code>{helpcenter_url}</code><code>{attachment_link}</code><code>{year}</code></div>
    </details>
    <details class="hcops-email-template-editor">
     <summary><strong>Contact form · admin notification</strong><span>Internal inquiry notification sent to the configured support email.</span></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="contact_admin_subject" value="<?php echo esc_attr($values['contact_admin_subject']); ?>"></label>
     <label class="hc-template-field"><span>HTML email body</span><textarea class="large-text" rows="8" name="contact_admin_body"><?php echo esc_textarea($values['contact_admin_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{name}</code><code>{email}</code><code>{subject}</code><code>{message}</code><code>{site_name}</code><code>{attachment_link}</code><code>{admin_email}</code><code>{submitted_at}</code></div>
    </details>
   </section>
   <div class="hc-template-save"><span><i class="fa-solid fa-circle-info"></i> Changes apply to future emails. Agent account messages and support notifications use the saved templates; no general-purpose agent email sender is provided.</span><button type="submit" class="button button-primary"><i class="fa-solid fa-floppy-disk"></i> Save all HelpCenter templates</button></div>
  </form>
 </section>
</details>
</div>

<script>
(function(){
 var root=document.getElementById('hc-agent-templates-panel');if(!root)return;
 var active='welcome';
 var sample={name:'Alex Morgan',login:'alex.support',email:'alex@example.com',password:'Temp-Pass-2026!',portal:'<?php echo esc_js(home_url('/support-agent/login/')); ?>',reset_url:'<?php echo esc_js(home_url('/support-agent/reset-password/?key=sample&login=agent')); ?>'};
 function fields(key){return{subject:root.querySelector('[data-preview-subject="'+key+'"]'),body:root.querySelector('[data-preview-body="'+key+'"]')}}
 function render(){
  var current=fields(active);if(!current.subject||!current.body)return;
  var tokenPattern=/\{(name|login|email|password|portal|reset_url)\}/g;
  var subject=current.subject.value.replace(tokenPattern,function(match,key){return sample[key]||match});
  var body=current.body.value.replace(tokenPattern,function(match,key){return sample[key]||match});
  var subjectOut=root.querySelector('#hc-template-preview-subject'),bodyOut=root.querySelector('#hc-template-preview-body');
  if(subjectOut)subjectOut.textContent=subject;if(bodyOut)bodyOut.textContent=body;
 }
 root.querySelectorAll('.hc-template-tabs button').forEach(function(button){
  button.addEventListener('click',function(){
   active=button.dataset.template;
   root.querySelectorAll('.hc-template-tabs button').forEach(function(item){var yes=item===button;item.classList.toggle('is-active',yes);item.setAttribute('aria-selected',yes?'true':'false')});
   root.querySelectorAll('.hc-template-panel').forEach(function(panel){var yes=panel.dataset.panel===active;panel.hidden=!yes;panel.classList.toggle('is-active',yes)});
   root.querySelectorAll('[data-token-panel]').forEach(function(panel){panel.hidden=panel.dataset.tokenPanel!==active});
   render();
  });
 });
 root.querySelectorAll('[data-preview-subject],[data-preview-body]').forEach(function(field){field.addEventListener('input',render)});
 root.querySelectorAll('[data-token]').forEach(function(button){
  button.addEventListener('click',function(){
   var current=fields(active);if(!current.body)return;
   var target=current.body,token=button.dataset.token,start=target.selectionStart||target.value.length,end=target.selectionEnd||start;
   target.value=target.value.slice(0,start)+token+target.value.slice(end);target.focus();target.setSelectionRange(start+token.length,start+token.length);render();
  });
 });
 root.querySelectorAll('.hc-copy-agent-url').forEach(function(button){
  button.addEventListener('click',function(){
   var value=button.dataset.copy;
   if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(value).then(function(){button.innerHTML='<i class="fa-solid fa-check"></i>'}).catch(function(){button.title='Copy unavailable'});
   else button.title=value;
  });
 });
 render();
})();
</script>
