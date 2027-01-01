<?php
if (!defined('ABSPATH') || !current_user_can('manage_options')) return;
?>
<form id="hcOpsAblyForm" class="hc-admin-settings hc-ops-config-form">
<input type="hidden" name="hc_settings_scope" value="operations_ably">
<section class="hc-admin-card" id="support-realtime"><div class="hc-admin-card-head"><h3><i class="fas fa-tower-broadcast"></i> Real-time messaging · Ably</h3></div><div class="hc-admin-card-body">
<p class="hc-muted">Ably delivers live notifications to the customer chat, admin inbox and agent desk. WordPress/MySQL continue to store the complete ticket history; Ably history is not used for long-term retention.</p>
<div class="hc-admin-field"><label for="hcRealtimeAblyKey">Ably API key</label><input type="password" autocomplete="new-password" id="hcRealtimeAblyKey" name="settings[hc_realtime_ably_key]" value="" placeholder="<?php echo HC_Realtime::is_configured() ? 'API key already saved · enter a new key to replace' : 'appId.keyName:secret'; ?>" class="regular-text" style="width:min(100%,620px)"><small>Stored encrypted in WordPress options. The key is never sent to browser JavaScript. Leave blank to keep the currently saved key.</small></div>
<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px"><span class="hc-support-pill <?php echo HC_Realtime::is_configured() ? 'status-active' : 'status-queued'; ?>"><?php echo HC_Realtime::is_configured() ? 'API key configured' : 'Not configured'; ?></span><button type="button" class="hc-admin-btn hc-admin-btn-secondary" id="hcRealtimeTest"><i class="fas fa-plug"></i> Test Ably connection</button><span id="hcRealtimeTestResult" role="status" aria-live="polite" class="hc-muted"></span></div>
<p class="hc-field-guide">Each website owner must use their own Ably application and API key. Do not share API secrets or place them in frontend code. If Ably is unavailable, HelpCenter falls back to WordPress REST synchronization.</p>
</div></section>
<div class="hc-support-save-dock"><span>Ably credentials remain encrypted in WordPress. Blank key fields preserve the saved key.</span><button type="submit" class="hc-admin-btn hc-admin-btn-primary hc-admin-btn-lg"><i class="fas fa-save"></i> Save Ably Settings</button></div>
<div id="hcOpsAblySaveResult" class="hc-admin-notice" role="status" aria-live="polite" hidden></div>
</form>
<script>
(function(){
 var form=document.getElementById('hcOpsAblyForm'),result=document.getElementById('hcOpsAblySaveResult');
 function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}
 if(!form||form.dataset.bound==='1')return;form.dataset.bound='1';
 form.addEventListener('submit',function(event){
  event.preventDefault();
  var button=form.querySelector('button[type="submit"]'),original=button?button.innerHTML:'';
  if(button){button.disabled=true;button.innerHTML='<i class="fas fa-spinner fa-spin"></i> Saving…';}
  var data=new FormData(form);data.append('action','hc_save_settings');data.append('nonce',window.hcAdmin&&window.hcAdmin.nonce?window.hcAdmin.nonce:'');
  fetch(window.hcAdmin&&window.hcAdmin.ajaxUrl?window.hcAdmin.ajaxUrl:'/wp-admin/admin-ajax.php',{method:'POST',credentials:'same-origin',body:data})
   .then(function(response){return response.json();})
   .then(function(response){if(!response||!response.success)throw new Error(response&&response.data&&response.data.message?response.data.message:'Ably settings could not be saved.');result.hidden=false;result.className='hc-admin-notice is-success';result.textContent=response.data&&response.data.message?response.data.message:'Ably settings saved.';notify(result.textContent,'success');})
   .catch(function(error){result.hidden=false;result.className='hc-admin-notice is-error';result.textContent=error.message||'Ably settings could not be saved.';notify(result.textContent,'error');})
   .finally(function(){if(button){button.disabled=false;button.innerHTML=original;}});
 });
})();
</script>
