<div class="hcops-native-settings">
<form method="post" id="hc-agent-template-form"><?php wp_nonce_field('hc_agent_email_templates'); ?><input type="hidden" name="hc_agent_email_templates" value="1">
<section class="hcops-helpcenter-template-library" aria-label="HelpCenter email templates">
    <details class="hcops-email-template-editor" data-hc-template="welcome">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Agent welcome</strong><small>Welcome email sent when a HelpCenter support agent account is created.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="welcome_subject" value="<?php echo esc_attr($values['welcome_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="7" name="welcome_body"><?php echo esc_textarea($values['welcome_body']); ?></textarea></label>
     <div class="hcops-template-tokens" data-token-panel="welcome"><b>Placeholders for this email</b><code>{name}</code><code>{login}</code><code>{email}</code><code>{password}</code><code>{portal}</code></div>
    </details>

    <details class="hcops-email-template-editor" data-hc-template="reset">
     <summary><span class="hcops-template-summary-icon"><i class="fa-solid fa-key" aria-hidden="true"></i></span><span class="hcops-template-summary-copy"><strong>Password reset</strong><small>Secure password-reset message sent to a HelpCenter agent.</small></span><i class="fa-solid fa-chevron-down hcops-template-chevron" aria-hidden="true"></i></summary>
     <label class="hc-template-field"><span>Email subject</span><input class="large-text" name="reset_subject" value="<?php echo esc_attr($values['reset_subject']); ?>"></label>
     <label class="hc-template-field"><span>Email message</span><textarea class="large-text" rows="7" name="reset_body"><?php echo esc_textarea($values['reset_body']); ?></textarea></label>
     <div class="hcops-template-tokens" data-token-panel="reset"><b>Placeholders for this email</b><code>{name}</code><code>{login}</code><code>{email}</code><code>{portal}</code><code>{reset_url}</code></div>
    </details>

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
</div>






<script id="hcops-helpcenter-template-library-preview">
(function(){
 var root=document.querySelector('.hcops-native-settings');
 if(!root)return;
 var library=root.querySelector('.hcops-helpcenter-template-library');
 if(!library)return;
 var sample={
  customer_name:'Alex Morgan',message:'Thanks for the update. I have attached the requested information.',
  ticket_id:'HCK-2026-0142',attachment_name:'order-photo.png',
  side_subject:'Private follow-up about order #4812',agent_name:'Jordan Lee',
  login:'alex.support',password:'Temporary password',portal:'<?php echo esc_js(home_url('/support-agent/login/')); ?>',reset_url:'<?php echo esc_js(home_url('/support-agent/reset-password/?key=sample&login=agent')); ?>',
  side_url:'<?php echo esc_js(home_url('/support-agent/?tab=assigned&ticket=142')); ?>',
  name:'Alex Morgan',email:'alex@example.com',subject:'Help with my recent order',
  site_name:'<?php echo esc_js(get_bloginfo('name')); ?>',
  helpcenter_url:'<?php echo esc_js(home_url('/helpcenter/')); ?>',
  attachment_link:'Attachment received securely. No public download link is generated.',year:String(new Date().getFullYear()),
  admin_email:'<?php echo esc_js(get_option('admin_email')); ?>',
  submitted_at:'<?php echo esc_js(current_time('M j, Y g:i a')); ?>'
 };
 var defaults=<?php echo wp_json_encode($defaults); ?> || {};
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
  var actions=document.createElement('div');
  actions.className='hcops-template-actions';
  var preview=document.createElement('button');
  preview.type='button';preview.className='hcops-email-preview-trigger hck-admin-btn hck-admin-btn-primary hck-admin-btn-sm';
  preview.innerHTML='<i class="fa-solid fa-eye" aria-hidden="true"></i> Preview';
  preview.addEventListener('click',function(){openPreview(details)});
  actions.appendChild(preview);
  var subject=details.querySelector('input[name$="_subject"]');
  if(subject){
   var reset=document.createElement('button');
   reset.type='button';reset.className='hcops-email-reset-trigger hck-admin-btn hck-admin-btn-outline hck-admin-btn-sm';
   reset.innerHTML='<i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset to Default';
   reset.addEventListener('click',function(){
    if(Object.prototype.hasOwnProperty.call(defaults,subject.name))subject.value=defaults[subject.name];
    if(Object.prototype.hasOwnProperty.call(defaults,body.name))body.value=defaults[body.name];
    subject.dispatchEvent(new Event('input',{bubbles:true}));
    body.dispatchEvent(new Event('input',{bubbles:true}));
   });
   actions.appendChild(reset);
  }
  details.appendChild(actions);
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

