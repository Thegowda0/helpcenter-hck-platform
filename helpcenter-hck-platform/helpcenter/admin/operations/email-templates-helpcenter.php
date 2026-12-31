<div class="hcops-native-settings"><div class="hcops-native-settings-head"><span class="hcops-eyebrow">HELP CENTER EMAIL</span><h2>HelpCenter agent email templates</h2><p>Agent welcome and secure password-reset templates. Only the relevant placeholders are shown beside these two templates.</p></div>
<details class="hc-agents-disclosure" id="hc-agent-templates" open><summary><span class="hc-template-disclosure-icon"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i></span><span class="hc-template-disclosure-copy"><strong>Email templates</strong><small>Customize agent invitations and password resets, with a live preview.</small></span><i class="fa-solid fa-chevron-down hc-template-disclosure-chevron" aria-hidden="true"></i></summary><section class="hc-agents-card hc-agent-templates" id="hc-agent-templates-panel"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">CUSTOMER & AGENT COMMUNICATION</span><h2>Email template studio</h2><p>Edit the emails sent for new agent accounts and password resets. Preview updates as you type.</p></div><span class="hc-agents-head-icon"><i class="fa-regular fa-envelope"></i></span></div>
  <form method="post" id="hc-agent-template-form"><?php wp_nonce_field('hc_agent_email_templates'); ?><input type="hidden" name="hc_agent_email_templates" value="1">
   <div class="hc-template-layout"><div class="hc-template-editor"><div class="hc-template-tabs" role="tablist"><button type="button" class="is-active" data-template="welcome" role="tab" aria-selected="true"><i class="fa-solid fa-user-plus"></i> Agent welcome</button><button type="button" data-template="reset" role="tab" aria-selected="false"><i class="fa-solid fa-key"></i> Password reset</button></div>
    <div class="hc-template-panel is-active" data-panel="welcome"><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="welcome_subject" value="<?php echo esc_attr($values['welcome_subject']); ?>" data-preview-subject="welcome"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="welcome_body" data-preview-body="welcome"><?php echo esc_textarea($values['welcome_body']); ?></textarea></label></div>
    <div class="hc-template-panel" data-panel="reset" hidden><label class="hc-template-field"><span>Email subject</span><input class="large-text" name="reset_subject" value="<?php echo esc_attr($values['reset_subject']); ?>" data-preview-subject="reset"></label><label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="10" name="reset_body" data-preview-body="reset"><?php echo esc_textarea($values['reset_body']); ?></textarea></label></div>
    <div class="hc-template-tokens"><strong>Available placeholders</strong><p>Click a placeholder to copy it into the active email. Only placeholders used by that template are shown.</p><div data-token-panel="welcome"><button type="button" data-token="{name}">{name}</button><button type="button" data-token="{login}">{login}</button><button type="button" data-token="{email}">{email}</button><button type="button" data-token="{password}">{password}</button><button type="button" data-token="{portal}">{portal}</button></div><div data-token-panel="reset" hidden><button type="button" data-token="{name}">{name}</button><button type="button" data-token="{login}">{login}</button><button type="button" data-token="{email}">{email}</button><button type="button" data-token="{portal}">{portal}</button><button type="button" data-token="{reset_url}">{reset_url}</button></div></div>
   </div><aside class="hc-template-preview"><div class="hc-preview-top"><span><i class="fa-solid fa-eye"></i> LIVE PREVIEW</span><span class="hc-preview-live"><i></i> Live</span></div><div class="hc-preview-mail"><div class="hc-preview-brand"><span class="hc-preview-brand-icon"><i class="fa-solid fa-life-ring"></i></span><span><b><?php echo esc_html(get_bloginfo('name')); ?></b><small>Help Center Support</small></span></div><div class="hc-preview-divider"></div><div class="hc-preview-subject-label">SUBJECT</div><h3 id="hc-template-preview-subject"></h3><div id="hc-template-preview-body" class="hc-preview-body"></div><div class="hc-preview-footer">This is an automated message from <?php echo esc_html(get_bloginfo('name')); ?>.</div></div><p class="hc-preview-note">Sample values are used for preview only. Actual emails use the recipient’s account details and secure reset link.</p></aside></div>
   <section class="hcops-helpcenter-template-library">
    <div class="hcops-native-template-heading"><h3>HelpCenter support email templates</h3><p>Operational notification templates used by email follow-up, internal side conversations and the public contact form. Each editor lists only its own supported placeholders.</p></div>

    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-reply" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Pending email follow-up · reply</strong><small>Agent text reply sent to a customer in email follow-up mode.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="pending_reply_subject" value="<?php echo esc_attr($values['pending_reply_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="6" name="pending_reply_body"><?php echo esc_textarea($values['pending_reply_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{customer_name}</code><code>{message}</code><code>{ticket_id}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Pending email follow-up · attachment</strong><small>Customer email sent when the agent attaches a file.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="pending_attachment_subject" value="<?php echo esc_attr($values['pending_attachment_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="6" name="pending_attachment_body"><?php echo esc_textarea($values['pending_attachment_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{customer_name}</code><code>{attachment_name}</code><code>{ticket_id}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-comments" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Agent side conversation · started</strong><small>Internal email notification when an agent starts a private side conversation.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="side_start_subject" value="<?php echo esc_attr($values['side_start_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="5" name="side_start_body"><?php echo esc_textarea($values['side_start_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{ticket_id}</code><code>{side_subject}</code><code>{agent_name}</code><code>{side_url}</code></div>
    </details>

    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-comment-dots" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Agent side conversation · reply</strong><small>Internal email notification when a colleague replies to the private side conversation.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="side_reply_subject" value="<?php echo esc_attr($values['side_reply_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="5" name="side_reply_body"><?php echo esc_textarea($values['side_reply_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{ticket_id}</code><code>{side_subject}</code><code>{agent_name}</code><code>{side_url}</code></div>
    </details>

    <div class="hcops-contact-template-toggle">
     <label><input type="checkbox" name="contact_templates_enabled" value="1" <?php checked($values['contact_templates_enabled'], '1'); ?>> Activate custom HelpCenter contact-form email templates</label>
     <p>When this is off, the existing built-in formatted contact emails remain unchanged. Turn it on to use and edit the two templates below.</p>
    </div>
    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Contact form · customer confirmation</strong><small>Confirmation sent to the person who submits the HelpCenter contact form.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="contact_customer_subject" value="<?php echo esc_attr($values['contact_customer_subject']); ?>"></label>
     <label class="hc-template-field"><span>HTML email body</span><textarea class="large-text" rows="8" name="contact_customer_body"><?php echo esc_textarea($values['contact_customer_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{name}</code><code>{email}</code><code>{subject}</code><code>{message}</code><code>{site_name}</code><code>{helpcenter_url}</code><code>{attachment_link}</code><code>{year}</code></div>
     <p class="hcops-contact-attachment-note">Use {attachment_link} as a standalone item in the email body. It now renders a secure attachment receipt notice, not a public download URL. The uploaded file is attached only to the support-team notification.</p>
    </details>
    <details class="hcops-email-template-editor">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Contact form · admin notification</strong><small>Internal inquiry notification sent to the configured support email.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="contact_admin_subject" value="<?php echo esc_attr($values['contact_admin_subject']); ?>"></label>
     <label class="hc-template-field"><span>HTML email body</span><textarea class="large-text" rows="8" name="contact_admin_body"><?php echo esc_textarea($values['contact_admin_body']); ?></textarea></label>
     <div class="hcops-template-tokens"><b>Placeholders for this email</b><code>{name}</code><code>{email}</code><code>{subject}</code><code>{message}</code><code>{site_name}</code><code>{attachment_link}</code><code>{admin_email}</code><code>{submitted_at}</code></div>
     <p class="hcops-contact-attachment-note">Use {attachment_link} as a standalone item in the email body. It now renders a secure attachment receipt notice, not a public download URL. The uploaded file is attached to this support-team notification email.</p>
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


<style id="hcops-helpcenter-email-template-layout">
.hcops-native-settings{min-width:0;width:100%;max-width:100%;color:#263247}
.hcops-native-settings *{box-sizing:border-box}
.hcops-native-settings-head{margin:0 0 16px}
.hcops-native-settings-head h2{margin:4px 0 6px;color:#202b3e;font-size:20px;line-height:1.3}
.hcops-native-settings-head p{max-width:760px;color:#788499;font-size:12px;line-height:1.6}
#hc-agent-templates{min-width:0;overflow:visible;border:1px solid #e4e9f1;border-radius:14px;background:#fff}
#hc-agent-templates>summary{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 17px;cursor:pointer;list-style:none}
#hc-agent-templates>summary::-webkit-details-marker{display:none}
#hc-agent-templates>summary>span{display:grid;gap:4px;min-width:0}
#hc-agent-templates>summary strong{color:#263247;font-size:13px}
#hc-agent-templates>summary small{color:#7c8799;font-size:11px;line-height:1.45}
#hc-agent-templates>summary>i{flex:0 0 auto;color:#756bd0;transition:transform .18s}
#hc-agent-templates[open]>summary{border-bottom:1px solid #edf0f5;background:#fafbfe}
#hc-agent-templates[open]>summary>i{transform:rotate(180deg)}
#hc-agent-templates-panel{display:block;min-width:0;max-width:100%;padding:clamp(13px,2vw,20px);border:0;border-radius:0;background:#fff;box-shadow:none}
#hc-agent-templates-panel .hc-agents-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin:0 0 16px}
#hc-agent-templates-panel .hc-agents-card-head h2{margin:4px 0;color:#253148;font-size:17px}
#hc-agent-templates-panel .hc-agents-card-head p{margin:0;color:#7b879a;font-size:11px;line-height:1.55}
#hc-agent-template-form{display:grid;gap:18px;min-width:0;max-width:100%;margin:0}
#hc-agent-templates-panel .hc-template-layout{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(290px,.9fr);align-items:start;gap:16px;min-width:0}
#hc-agent-templates-panel .hc-template-editor,#hc-agent-templates-panel .hc-template-preview{min-width:0;max-width:100%}
#hc-agent-templates-panel .hc-template-tabs{display:flex;flex-wrap:wrap;gap:7px;margin:0 0 13px;padding:5px;border:1px solid #e8eaf2;border-radius:10px;background:#f7f8fb}
#hc-agent-templates-panel .hc-template-tabs button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:36px;padding:8px 11px;border:1px solid transparent;border-radius:8px;background:transparent;color:#6d7589;font-size:11px;font-weight:700;cursor:pointer}
#hc-agent-templates-panel .hc-template-tabs button.is-active{border-color:#e5e4f5;background:#fff;color:#5146bd;box-shadow:0 2px 7px #25264a0b}
#hc-agent-templates-panel .hc-template-panel{display:grid;gap:12px;min-width:0}
#hc-agent-templates-panel .hc-template-panel[hidden],#hc-agent-templates-panel [data-token-panel][hidden]{display:none!important}
#hc-agent-templates-panel .hc-template-field{display:grid;gap:6px;min-width:0;margin:0;color:#445069;font-size:11px;font-weight:700}
#hc-agent-templates-panel .hc-template-field input,#hc-agent-templates-panel .hc-template-field textarea{display:block;box-sizing:border-box;width:100%;max-width:100%;min-width:0;padding:10px 11px;border:1px solid #dce2ec;border-radius:9px;background:#fff;color:#29364b;font:500 12px/1.5 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;box-shadow:none}
#hc-agent-templates-panel .hc-template-field input{min-height:39px}
#hc-agent-templates-panel .hc-template-field textarea{min-height:175px;resize:vertical;white-space:pre-wrap;overflow-wrap:anywhere}
#hc-agent-templates-panel .hc-template-field input:focus,#hc-agent-templates-panel .hc-template-field textarea:focus{outline:0;border-color:#8a82dc;box-shadow:0 0 0 3px #8178d51c}
#hc-agent-templates-panel .hc-template-tokens{display:grid;gap:8px;margin:13px 0 0;padding:12px;border:1px solid #e6e9f1;border-radius:10px;background:#fafbfe}
#hc-agent-templates-panel .hc-template-tokens strong{color:#39465c;font-size:11px}
#hc-agent-templates-panel .hc-template-tokens p{margin:0;color:#7c8799;font-size:10px;line-height:1.5}
#hc-agent-templates-panel .hc-template-tokens>div{display:flex;flex-wrap:wrap;gap:6px}
#hc-agent-templates-panel .hc-template-tokens button{padding:5px 8px;border:1px solid #dcdaf4;border-radius:7px;background:#fff;color:#5146bd;font:600 10px/1.4 ui-monospace,SFMono-Regular,Consolas,monospace;cursor:pointer}
#hc-agent-templates-panel .hc-template-preview{position:sticky;top:18px;align-self:start;padding:13px;border:1px solid #e4e8f0;border-radius:12px;background:#f7f8fc}
#hc-agent-templates-panel .hc-preview-top{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 0 10px;color:#6f7890;font-size:9px;font-weight:800;letter-spacing:.08em}
#hc-agent-templates-panel .hc-preview-mail{min-width:0;padding:clamp(12px,1.8vw,18px);border:1px solid #e5e9f0;border-radius:10px;background:#fff;box-shadow:0 3px 12px #19294408}
#hc-agent-templates-panel .hc-preview-brand{display:flex;align-items:center;gap:9px;min-width:0;margin-bottom:13px}
#hc-agent-templates-panel .hc-preview-brand b,#hc-agent-templates-panel .hc-preview-brand small{display:block;overflow-wrap:anywhere}
#hc-agent-templates-panel .hc-preview-brand b{color:#263247;font-size:11px}
#hc-agent-templates-panel .hc-preview-brand small{margin-top:2px;color:#8993a3;font-size:9px}
#hc-agent-templates-panel .hc-preview-subject-label{color:#8b95a5;font-size:8px;font-weight:800;letter-spacing:.1em}
#hc-agent-templates-panel .hc-preview-mail h3{margin:5px 0 12px;color:#263247;font-size:15px;line-height:1.4;overflow-wrap:anywhere}
#hc-agent-templates-panel .hc-preview-body{min-height:110px;color:#4e5a70;font-size:11px;line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word}
#hc-agent-templates-panel .hc-preview-footer{margin-top:15px;padding-top:10px;border-top:1px solid #edf0f4;color:#929baa;font-size:9px;line-height:1.5}
#hc-agent-templates-panel .hc-preview-note{margin:8px 2px 0;color:#7d8899;font-size:9px;line-height:1.5}
.hcops-helpcenter-template-library{display:grid;gap:9px;min-width:0;padding-top:3px}
.hcops-native-template-heading{margin:0 0 3px}
.hcops-native-template-heading h3{margin:0 0 4px;color:#29364b;font-size:14px}
.hcops-native-template-heading p{margin:0;color:#7c8799;font-size:10px;line-height:1.55}
.hcops-email-template-editor{min-width:0;padding:11px 13px;border:1px solid #e5e9f0;border-radius:10px;background:#fff}
.hcops-email-template-editor>summary{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;cursor:pointer;list-style:none}
.hcops-email-template-editor>summary::-webkit-details-marker{display:none}
.hcops-email-template-editor>summary strong{color:#354258;font-size:11px}
.hcops-email-template-editor>summary span{max-width:55%;color:#8590a2;font-size:10px;line-height:1.45;text-align:right}
.hcops-email-template-editor[open]{display:grid;gap:11px;border-color:#d9dcef;background:#fcfcff}
.hcops-email-template-editor[open]>summary{padding-bottom:9px;border-bottom:1px solid #eceef4}
.hcops-email-template-editor .hc-template-field{margin:0}
.hcops-template-tokens{display:flex;align-items:center;flex-wrap:wrap;gap:6px}
.hcops-template-tokens b{flex:0 0 100%;color:#69758a;font-size:9px}
.hcops-template-tokens code{padding:4px 6px;border:1px solid #e6e9f1;border-radius:6px;background:#f7f8fb;color:#5452a1;font-size:9px}
.hcops-contact-attachment-note{margin:5px 0 0;color:#68758a;font-size:10px;line-height:1.55}
.hcops-contact-template-toggle{padding:12px;border:1px solid #e3e6f2;border-radius:10px;background:#f7f8ff}
.hcops-contact-template-toggle label{display:flex;align-items:flex-start;gap:8px;color:#39465a;font-size:11px;font-weight:700;line-height:1.5}
.hcops-contact-template-toggle input{margin:2px 0 0;flex:0 0 auto}
.hcops-contact-template-toggle p{margin:5px 0 0 24px;color:#7c8799;font-size:10px;line-height:1.5}
#hc-agent-templates-panel .hc-template-save{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0;padding:13px 14px;border:1px solid #e4e8f0;border-radius:11px;background:#fafbfe}
#hc-agent-templates-panel .hc-template-save>span{flex:1 1 auto;min-width:0;color:#7a8497;font-size:10px;line-height:1.5}
#hc-agent-templates-panel .hc-template-save button{display:inline-flex;align-items:center;justify-content:center;gap:7px;flex:0 0 auto;min-height:39px;padding:9px 13px;border:1px solid #4f46b7;border-radius:9px;background:#5146bd;color:#fff;font-size:11px;font-weight:750;cursor:pointer}
#hc-agent-templates-panel .hc-template-save button:hover{background:#42399f}
#hc-agent-templates-panel .hc-template-save button:focus-visible{outline:3px solid #5146bd35;outline-offset:2px}
@media(max-width:980px){#hc-agent-templates-panel .hc-template-layout{grid-template-columns:minmax(0,1fr) minmax(260px,.8fr);gap:12px}}
@media(max-width:820px){#hc-agent-templates-panel .hc-template-layout{grid-template-columns:minmax(0,1fr)}#hc-agent-templates-panel .hc-template-preview{position:relative;top:auto;max-width:100%}}
@media(max-width:600px){#hc-agent-templates-panel{padding:12px}#hc-agent-templates-panel .hc-agents-card-head{gap:8px}#hc-agent-templates-panel .hc-template-field textarea{min-height:145px}#hc-agent-templates-panel .hc-template-save{align-items:stretch;flex-direction:column}#hc-agent-templates-panel .hc-template-save button{width:100%}.hcops-email-template-editor>summary{display:grid;gap:4px}.hcops-email-template-editor>summary span{max-width:100%;text-align:left}.hcops-contact-template-toggle p{margin-left:0}}
</style>

<script id="hcops-helpcenter-template-library-preview">
(function(){
 var root=document.getElementById('hc-agent-templates-panel');
 if(!root)return;
 var library=root.querySelector('.hcops-helpcenter-template-library');
 if(!library)return;
 var sample={
  customer_name:'Alex Morgan',message:'Thanks for the update. I have attached the requested information.',
  ticket_id:'HCK-2026-0142',attachment_name:'order-photo.png',
  side_subject:'Private follow-up about order #4812',agent_name:'Jordan Lee',
  side_url:'<?php echo esc_js(home_url('/support-agent/?tab=assigned&ticket=142')); ?>',
  name:'Alex Morgan',email:'alex@example.com',subject:'Help with my recent order',
  site_name:'<?php echo esc_js(get_bloginfo('name')); ?>',
  helpcenter_url:'<?php echo esc_js(home_url('/helpcenter/')); ?>',
  attachment_link:'Attachment received securely. No public download link is generated.',year:String(new Date().getFullYear()),
  admin_email:'<?php echo esc_js(get_option('admin_email')); ?>',
  submitted_at:'<?php echo esc_js(current_time('M j, Y g:i a')); ?>'
 };
 function escHtml(value){return String(value==null?'':value).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
 function replaceTokens(value){return String(value||'').replace(/\{([a-z0-9_]+)\}/ig,function(full,key){return Object.prototype.hasOwnProperty.call(sample,key)?escHtml(sample[key]):full})}
 function activeFields(details){
  return{subject:details.querySelector('input[name$="_subject"]'),body:details.querySelector('textarea[name$="_body"]')};
 }
 function insertToken(textarea,token){
  if(!textarea)return;
  var start=typeof textarea.selectionStart==='number'?textarea.selectionStart:textarea.value.length;
  var end=typeof textarea.selectionEnd==='number'?textarea.selectionEnd:start;
  textarea.value=textarea.value.slice(0,start)+token+textarea.value.slice(end);
  textarea.focus();
  if(textarea.setSelectionRange)textarea.setSelectionRange(start+token.length,start+token.length);
  textarea.dispatchEvent(new Event('input',{bubbles:true}));
 }
 var modal=null;
 function closePreview(){
  if(!modal)return;
  modal.hidden=true;
  document.body.classList.remove('hcops-helpcenter-email-preview-open');
 }
 function ensureModal(){
  if(modal)return modal;
  modal=document.createElement('div');
  modal.id='hcops-helpcenter-email-preview-modal';
  modal.hidden=true;
  modal.innerHTML='<div class="hcops-email-preview-backdrop" data-hc-email-preview-close></div><section class="hcops-email-preview-dialog" role="dialog" aria-modal="true" aria-labelledby="hcops-email-preview-title"><header><div><span>EMAIL TEMPLATE PREVIEW</span><h3 id="hcops-email-preview-title">Preview email</h3><p data-hc-email-preview-subject></p></div><button type="button" data-hc-email-preview-close aria-label="Close preview"><i class="fa-solid fa-xmark"></i></button></header><iframe title="Rendered email preview" sandbox=""></iframe><footer><span>Sample values only. Real messages use the recipient and ticket values at send time.</span><button type="button" data-hc-email-preview-close>Close preview</button></footer></section>';
  document.body.appendChild(modal);
  modal.addEventListener('click',function(event){if(event.target===modal||event.target.closest('[data-hc-email-preview-close]'))closePreview()});
  return modal;
 }
 function openPreview(details){
  var fields=activeFields(details);
  if(!fields.subject||!fields.body)return;
  var title=details.querySelector('summary strong');
  var modalNode=ensureModal();
  var raw=fields.body.value||'';
  var body=replaceTokens(raw);
  var looksHtml=/<\/?[a-z][\s\S]*>/i.test(raw);
  var rendered=looksHtml?body:'<div style="white-space:pre-wrap;line-height:1.65">'+body.replace(/\r?\n/g,'<br>')+'</div>';
  var documentHtml='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{margin:0;padding:0;background:#f3f5f9;color:#344054;font-family:Arial,sans-serif}body{padding:22px}.hcops-preview-shell{max-width:700px;margin:0 auto;padding:26px;border:1px solid #e5e9f0;border-radius:12px;background:#fff;box-shadow:0 4px 16px rgba(20,30,50,.05);overflow-wrap:anywhere}.hcops-preview-brand{margin-bottom:18px;padding-bottom:12px;border-bottom:1px solid #edf0f4;color:#45536b;font-size:12px;font-weight:700}.hcops-preview-subject{margin:0 0 16px;color:#29364b;font-size:17px;line-height:1.4}.hcops-preview-content{font-size:13px;line-height:1.7;overflow-wrap:anywhere}img{max-width:100%;height:auto}a{color:#5146bd}</style></head><body><main class="hcops-preview-shell"><div class="hcops-preview-brand">'+escHtml(sample.site_name)+' · HelpCenter</div><h1 class="hcops-preview-subject">'+replaceTokens(fields.subject.value)+'</h1><div class="hcops-preview-content">'+rendered+'</div></main></body></html>';
  modalNode.querySelector('#hcops-email-preview-title').textContent=title?title.textContent.trim():'Preview email';
  modalNode.querySelector('[data-hc-email-preview-subject]').textContent=replaceTokens(fields.subject.value);
  var frame=modalNode.querySelector('iframe');
  frame.srcdoc=documentHtml;
  modalNode.hidden=false;
  document.body.classList.add('hcops-helpcenter-email-preview-open');
 }
 library.querySelectorAll('.hcops-email-template-editor').forEach(function(details){
  var tokenPanel=details.querySelector('.hcops-template-tokens');
  var body=details.querySelector('textarea[name$="_body"]');
  if(!tokenPanel||!body)return;
  tokenPanel.querySelectorAll('code').forEach(function(code){
   var token=code.textContent.trim();
   if(!/^\{[a-z0-9_]+\}$/i.test(token))return;
   var button=document.createElement('button');
   button.type='button';button.className='hcops-template-token-insert';button.textContent=token;
   button.setAttribute('data-hc-email-token',token);button.setAttribute('aria-label','Insert '+token+' into email body');
   code.replaceWith(button);
  });
  var preview=document.createElement('button');
  preview.type='button';preview.className='hcops-email-preview-trigger';
  preview.innerHTML='<i class="fa-solid fa-eye" aria-hidden="true"></i> Preview email';
  preview.addEventListener('click',function(){openPreview(details)});
  tokenPanel.appendChild(preview);
  tokenPanel.addEventListener('click',function(event){
   var button=event.target.closest('[data-hc-email-token]');
   if(button)insertToken(body,button.dataset.hcEmailToken);
  });
 });
 document.addEventListener('keydown',function(event){if(event.key==='Escape'&&modal&&!modal.hidden)closePreview()});
})();
</script>
<style id="hcops-helpcenter-email-library-preview">
.hcops-helpcenter-template-library .hcops-template-tokens{display:flex;align-items:center;flex-wrap:wrap;gap:6px;padding:10px;border:1px solid #e8ebf2;border-radius:9px;background:#f9faff}
.hcops-helpcenter-template-library .hcops-template-tokens b{flex:0 0 100%;color:#647187;font-size:9px}
.hcops-helpcenter-template-library .hcops-template-token-insert{padding:5px 7px;border:1px solid #dcdaf4;border-radius:7px;background:#fff;color:#5146bd;font:650 9px ui-monospace,SFMono-Regular,Consolas,monospace;cursor:pointer}
.hcops-helpcenter-template-library .hcops-template-token-insert:hover{border-color:#aaa4e7;background:#f5f4ff}
.hcops-helpcenter-template-library .hcops-email-preview-trigger{display:inline-flex;align-items:center;gap:6px;min-height:30px;margin-left:auto;padding:6px 9px;border:1px solid #dcdaf4;border-radius:8px;background:#f7f6ff;color:#5146bd;font-size:9px;font-weight:800;cursor:pointer}
.hcops-helpcenter-template-library .hcops-email-preview-trigger:hover{background:#efedff}
#hcops-helpcenter-email-preview-modal[hidden]{display:none!important}
#hcops-helpcenter-email-preview-modal{position:fixed;inset:0;z-index:100500;display:grid;place-items:center;padding:18px}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog{position:relative;z-index:1;display:grid;grid-template-rows:auto minmax(280px,1fr) auto;width:min(860px,100%);max-height:min(90vh,900px);overflow:hidden;border:1px solid #e2e7f0;border-radius:16px;background:#fff;box-shadow:0 24px 80px rgba(10,20,40,.28)}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header,#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer{display:flex;align-items:center;justify-content:space-between;gap:13px;padding:13px 17px}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header{border-bottom:1px solid #edf0f5;background:#fafbfe}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header span{color:#827abf;font-size:8px;font-weight:850;letter-spacing:.12em}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog h3{margin:3px 0;color:#28364d;font-size:14px}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog p{margin:0;color:#8792a4;font-size:9px;overflow-wrap:anywhere}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header button{display:grid;place-items:center;width:32px;height:32px;border:1px solid #e2e7ef;border-radius:8px;background:#fff;color:#68758b;cursor:pointer}
#hcops-helpcenter-email-preview-modal iframe{display:block;width:100%;height:100%;min-height:340px;border:0;background:#f3f5f9}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer{border-top:1px solid #edf0f5}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer span{color:#8792a4;font-size:9px;line-height:1.45}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer button{min-height:32px;padding:7px 10px;border:1px solid #dcdaf4;border-radius:8px;background:#f7f6ff;color:#5146bd;font-size:9px;font-weight:750}
body.hcops-helpcenter-email-preview-open{overflow:hidden}
@media(max-width:600px){#hcops-helpcenter-email-preview-modal{padding:8px}#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header,#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer{align-items:flex-start;flex-direction:column;padding:11px}#hcops-helpcenter-email-preview-modal iframe{min-height:300px}}
</style>

<style id="hcops-hck-email-design-parity">
/* Use the HCK email-template visual language for HelpCenter templates. */
.hcops-email-template-editor{padding:0!important;margin:0 0 10px!important;border:1px solid #e2e8f0!important;border-radius:10px!important;overflow:hidden!important;background:#fff!important}
.hcops-email-template-editor>summary{display:flex;align-items:center!important;justify-content:flex-start!important;gap:10px!important;min-height:60px;padding:13px 18px!important;background:#f8fafc!important;color:#0f172a!important;cursor:pointer;list-style:none}
.hcops-email-template-editor>summary:before{content:"\f0e0";display:inline-grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border-radius:8px;background:#eef2ff;color:#5146bd;font-family:"Font Awesome 6 Free";font-weight:900;font-size:13px}
.hcops-email-template-editor>summary strong{color:#0f172a!important;font-size:13px!important;font-weight:700}
.hcops-email-template-editor>summary span{max-width:56%!important;margin-left:auto;color:#64748b!important;font-size:10px!important;text-align:right!important}
.hcops-email-template-editor>summary:hover{background:#f1f5f9!important}
.hcops-email-template-editor[open]{display:grid;gap:12px!important;padding-bottom:16px!important;border-color:#d8deed!important;background:#fff!important;box-shadow:0 4px 12px rgba(15,23,42,.06)}
.hcops-email-template-editor[open]>summary{margin-bottom:3px;padding-bottom:13px!important;border-bottom:1px solid #e2e8f0}
.hcops-email-template-editor>.hc-template-field,.hcops-email-template-editor>.hcops-template-tokens{margin-right:18px!important;margin-left:18px!important}
.hcops-email-template-editor .hc-template-field>span{font-size:10px!important;font-weight:800!important;letter-spacing:.45px;text-transform:uppercase;color:#64748b!important}
.hcops-email-template-editor .hc-template-field input,.hcops-email-template-editor .hc-template-field textarea{border-color:#dce3ed!important;border-radius:8px!important;background:#fff!important;font-size:12px!important}
.hcops-email-template-editor .hcops-template-tokens{padding:10px 12px!important;border-color:#e2e8f0!important;border-radius:9px!important;background:#f8fafc!important}
.hcops-email-template-editor .hcops-template-token-insert{padding:4px 7px!important;border-color:#e0e7ff!important;border-radius:5px!important;background:#eef2ff!important;color:#4338a3!important;font-size:10px!important}
.hcops-email-template-library .hcops-email-preview-trigger{margin-left:auto!important;border-color:#c7d2fe!important;border-radius:8px!important;background:#eef2ff!important;color:#4338a3!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog{width:min(720px,100%)!important;max-height:90vh!important;border-radius:16px!important;box-shadow:0 30px 80px rgba(0,0,0,.4)!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header{padding:16px 20px!important;background:#fff!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header span{color:#94a3b8!important;font-size:10px!important;letter-spacing:1px!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog h3{color:#0f172a!important;font-size:14px!important;font-weight:700!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>header button{width:34px!important;height:34px!important;border-radius:50%!important;background:#f1f5f9!important}
#hcops-helpcenter-email-preview-modal .hcops-email-preview-dialog>footer{padding:12px 16px!important;background:#fff!important}
#hcops-helpcenter-email-preview-modal iframe{min-height:340px!important;background:#f1f5f9!important}
@media(max-width:600px){.hcops-email-template-editor>summary{display:grid!important;grid-template-columns:32px minmax(0,1fr)!important;align-items:center!important;gap:5px 9px!important}.hcops-email-template-editor>summary:before{grid-row:1/3}.hcops-email-template-editor>summary span{grid-column:2;max-width:none!important;margin-left:0!important;text-align:left!important}.hcops-email-template-editor>.hc-template-field,.hcops-email-template-editor>.hcops-template-tokens{margin-right:12px!important;margin-left:12px!important}}
</style>


<style id="hc-helpcenter-email-template-studio-polish-v0269">
#hc-agent-templates-panel .hcops-helpcenter-template-library{display:grid;gap:8px;min-width:0;max-width:100%;padding:14px;border:1px solid #e4e8f0;border-radius:14px;background:#f8f9fc}
#hc-agent-templates-panel .hcops-email-template-editor{margin:0;border:1px solid #e4e8f0;border-radius:11px;background:#fff;box-shadow:0 2px 8px rgba(24,36,60,.035)}
#hc-agent-templates-panel .hcops-email-template-editor>summary{display:grid;grid-template-columns:34px minmax(0,1fr) 22px;align-items:center;gap:11px;min-height:58px;padding:11px 13px}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-icon{display:grid;place-items:center;width:32px;height:32px;border-radius:9px;background:#efedff;color:#5a50bd}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy{min-width:0}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy strong{font-size:11px;line-height:1.4}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy small{display:block;overflow-wrap:anywhere}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-chevron{justify-self:end;color:#7c83a0}
@media(max-width:600px){#hc-agent-templates-panel .hcops-helpcenter-template-library{padding:9px}#hc-agent-templates-panel .hcops-email-template-editor>summary{grid-template-columns:30px minmax(0,1fr) 18px;gap:8px;padding:10px}}
</style>


<style id="hcops-email-template-rows-final-v0270">
#hc-agent-templates.hc-agents-disclosure{min-width:0!important;max-width:100%!important;overflow:hidden!important;border:1px solid #e3e8f0!important;border-radius:12px!important;background:#fff!important}
#hc-agent-templates.hc-agents-disclosure>summary{display:grid!important;grid-template-columns:36px minmax(0,1fr) 20px!important;align-items:center!important;gap:10px!important;min-width:0!important;padding:11px 14px!important;list-style:none!important;background:#fbfcff!important;cursor:pointer!important}
#hc-agent-templates.hc-agents-disclosure>summary::-webkit-details-marker{display:none!important}
#hc-agent-templates.hc-agents-disclosure>summary:before,#hc-agent-templates.hc-agents-disclosure>summary:after{display:none!important;content:none!important}
#hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-icon{display:grid!important;place-items:center!important;width:36px!important;height:36px!important;border:1px solid #e4e1fb!important;border-radius:10px!important;background:#f0efff!important;color:#5b53bf!important;font-size:14px!important}
#hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-copy{display:grid!important;gap:3px!important;min-width:0!important;margin:0!important;text-align:left!important}
#hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-copy strong{display:block!important;margin:0!important;color:#2c3a51!important;font-size:11px!important;font-weight:800!important;line-height:1.4!important}
#hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-copy small{display:block!important;margin:0!important;color:#8490a3!important;font-size:9px!important;line-height:1.45!important;overflow-wrap:anywhere!important}
#hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-chevron{display:grid!important;place-items:center!important;width:20px!important;height:20px!important;margin:0!important;border-radius:7px!important;background:#f0f1f7!important;color:#818da0!important;font-size:10px!important;transition:transform .16s ease!important}
#hc-agent-templates.hc-agents-disclosure[open]>summary{border-bottom:1px solid #edf0f5!important;background:#fff!important}
#hc-agent-templates.hc-agents-disclosure[open]>summary .hc-template-disclosure-chevron{transform:rotate(180deg)!important;color:#5b53bf!important;background:#f0efff!important}
#hc-agent-templates.hc-agents-disclosure #hc-agent-templates-panel{border:0!important;border-radius:0!important;box-shadow:none!important}
#hc-agent-templates-panel .hcops-email-template-editor{display:block!important;min-width:0!important;margin:0!important;padding:0!important;border:1px solid #e5e9f0!important;border-radius:10px!important;background:#fff!important;overflow:hidden!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary{display:grid!important;grid-template-columns:34px minmax(0,1fr) 20px!important;align-items:center!important;gap:10px!important;min-width:0!important;padding:10px 12px!important;cursor:pointer!important;list-style:none!important;background:#fff!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary::-webkit-details-marker{display:none!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary:before,#hc-agent-templates-panel .hcops-email-template-editor>summary:after{display:none!important;content:none!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-icon{display:grid!important;place-items:center!important;width:34px!important;height:34px!important;border:1px solid #e4e1fb!important;border-radius:9px!important;background:#f0efff!important;color:#5c53c4!important;font-size:13px!important;flex:0 0 34px!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy{display:grid!important;gap:3px!important;min-width:0!important;max-width:none!important;margin:0!important;text-align:left!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy strong{display:block!important;margin:0!important;color:#344158!important;font-size:10px!important;font-weight:800!important;line-height:1.4!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy small{display:block!important;margin:0!important;color:#8390a3!important;font-size:9px!important;line-height:1.45!important;overflow-wrap:anywhere!important}
#hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-chevron{display:grid!important;place-items:center!important;width:20px!important;height:20px!important;margin:0!important;border-radius:7px!important;background:#f2f3f8!important;color:#8a94a5!important;font-size:10px!important;transition:transform .16s ease!important}
#hc-agent-templates-panel .hcops-email-template-editor[open]>summary{border-bottom:1px solid #edf0f5!important;background:#fafaff!important;padding-bottom:10px!important}
#hc-agent-templates-panel .hcops-email-template-editor[open]>summary .hcops-template-chevron{transform:rotate(180deg)!important;background:#efedff!important;color:#5c53c4!important}
#hc-agent-templates-panel .hcops-email-template-editor .hc-template-field{display:grid!important;gap:6px!important;margin:12px!important;min-width:0!important}
#hc-agent-templates-panel .hcops-email-template-editor .hcops-template-tokens{margin:0 12px 12px!important}
@media(max-width:720px){
 #hc-agent-templates-panel .hcops-helpcenter-template-library{gap:7px!important;padding:10px!important}
 #hc-agent-templates-panel .hcops-email-template-editor>summary{grid-template-columns:30px minmax(0,1fr) 18px!important;gap:8px!important;padding:9px!important}
 #hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-icon{width:30px!important;height:30px!important}
 #hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-summary-copy{max-width:none!important;text-align:left!important}
 #hc-agent-templates-panel .hcops-email-template-editor>summary .hcops-template-chevron{width:18px!important;height:18px!important}
}
@media(max-width:600px){
 #hc-agent-templates.hc-agents-disclosure>summary{grid-template-columns:31px minmax(0,1fr) 18px!important;gap:8px!important;padding:9px!important}
 #hc-agent-templates.hc-agents-disclosure>summary .hc-template-disclosure-icon{width:31px!important;height:31px!important}
 #hc-agent-templates-panel{padding:10px!important}
}
</style>

