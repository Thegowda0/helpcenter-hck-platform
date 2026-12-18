<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) { echo '<div class="hck-admin-card"><div class="hck-admin-card-body">Only administrators can configure SLA policies.</div></div>'; return; }
global $wpdb; $t=$wpdb->prefix.'hck_tickets'; $policy=hck_sla_policy();
$sla_now=current_time('mysql');
$stats=array(
 'first_open'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status NOT IN ('resolved','closed') AND sla_first_responded_at IS NULL AND sla_first_response_due_at < %s",$sla_now)),
 'resolve_open'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status NOT IN ('resolved','closed') AND sla_resolution_due_at < %s",$sla_now)),
 'first_breached'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE sla_first_response_breached=1"),
 'resolve_breached'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE sla_resolution_breached=1")
);
$breaches=$wpdb->get_results($wpdb->prepare("SELECT id,ticket_number,subject,priority,status,sla_first_response_due_at,sla_resolution_due_at,sla_first_response_breached,sla_resolution_breached,sla_first_responded_at FROM $t WHERE status NOT IN ('resolved','closed') AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at < %s) OR sla_resolution_due_at < %s) ORDER BY priority='urgent' DESC,created_at ASC LIMIT 30",$sla_now,$sla_now));
?>
<div class="hck-admin-card"><div class="hck-admin-card-head"><h2><i class="fas fa-stopwatch"></i> SLA Management</h2></div><div class="hck-admin-card-body">
<p class="hck-muted">Configure first-response and resolution targets by priority. Targets use elapsed calendar time (24/7), not business hours. First response means the first public agent reply; internal notes do not count. The resolution timer currently runs continuously until the ticket is resolved or closed.</p>
<div class="hck-admin-stats" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:18px 0">
<?php foreach(array('first_open'=>'Open first-response breaches','resolve_open'=>'Open resolution breaches','first_breached'=>'First-response breaches recorded','resolve_breached'=>'Resolution breaches recorded') as $k=>$label): ?><div class="hck-admin-stat-card"><small><?php echo esc_html($label); ?></small><strong style="display:block;font-size:26px;margin-top:8px"><?php echo (int)$stats[$k]; ?></strong></div><?php endforeach; ?>
</div>
<form id="hckSlaPolicyForm"><h3>Targets by priority</h3><div style="overflow-x:auto"><table class="hck-admin-table"><thead><tr><th>Priority</th><th>First response (minutes)</th><th>Resolution (minutes)</th></tr></thead><tbody>
<?php foreach(array('urgent'=>'Urgent','high'=>'High','normal'=>'Normal','low'=>'Low') as $key=>$label): ?><tr><td><strong><?php echo esc_html($label); ?></strong></td><td><input class="hck-admin-input" type="number" min="5" max="43200" step="5" name="<?php echo esc_attr($key); ?>_first" value="<?php echo (int)$policy[$key]['first']; ?>" required></td><td><input class="hck-admin-input" type="number" min="5" max="43200" step="5" name="<?php echo esc_attr($key); ?>_resolve" value="<?php echo (int)$policy[$key]['resolve']; ?>" required></td></tr><?php endforeach; ?>
</tbody></table></div><p class="hck-muted">5–43,200 minutes (up to 30 days). New tickets receive the policy active at creation. Existing tickets with no SLA dates are initialized by the background scan.</p><button class="hck-admin-btn hck-admin-btn-primary" type="submit" id="hckSaveSla"><i class="fas fa-save"></i> Save SLA Policy</button><span id="hckSlaFeedback" role="status" style="margin-left:12px"></span></form>
</div></div>
<div class="hck-admin-card"><div class="hck-admin-card-head"><h2><i class="fas fa-exclamation-triangle"></i> Currently overdue tickets</h2></div><div class="hck-admin-card-body">
<?php if($breaches): ?><div style="overflow-x:auto"><table class="hck-admin-table"><thead><tr><th>Ticket</th><th>Subject</th><th>Priority</th><th>Status</th><th>Overdue target</th></tr></thead><tbody><?php foreach($breaches as $b): ?><tr><td><a href="<?php echo esc_url(hck_admin_url('view/'.(int)$b->id.'/')); ?>"><?php echo esc_html($b->ticket_number); ?></a></td><td title="<?php echo esc_attr($b->subject); ?>"><?php echo esc_html(hck_ticket_subject_short($b->subject,50)); ?></td><td><?php echo esc_html(ucfirst($b->priority)); ?></td><td><?php echo esc_html(hck_get_status_label($b->status)); ?></td><td><?php echo empty($b->sla_first_response_breached)&&empty($b->sla_first_response_due_at) ? '' : ((!$b->sla_first_response_breached && empty($b->sla_first_responded_at))?'First response':''); ?><?php echo (!empty($b->sla_first_response_breached)||(!empty($b->sla_first_response_due_at)&&strtotime($b->sla_first_response_due_at.' UTC')<current_time('timestamp')&&empty($b->sla_first_responded_at)))?'First response ':''; ?><?php echo (!empty($b->sla_resolution_breached)||(!empty($b->sla_resolution_due_at)&&strtotime($b->sla_resolution_due_at.' UTC')<current_time('timestamp')))?'Resolution':''; ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="hck-muted">No currently overdue tickets. The SLA scan runs every five minutes through WP-Cron.</p><?php endif; ?>
</div></div>
<script>
(function(){
 var form=document.getElementById('hckSlaPolicyForm');
 if(!form)return;
 var button=document.getElementById('hckSaveSla');
 var feedback=document.getElementById('hckSlaFeedback');
 function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}
 function show(message,type){
  if(feedback)feedback.textContent=message;
  notify(message,type);
 }
 function setBusy(busy){
  if(!button)return;
  button.disabled=!!busy;
  if(busy)button.setAttribute('aria-busy','true');else button.removeAttribute('aria-busy');
 }
 form.addEventListener('submit',function(event){
  event.preventDefault();
  if(!button||!feedback){show('SLA editor is incomplete. Refresh the page and try again.','error');return;}
  var fields=Array.prototype.slice.call(form.querySelectorAll('input[type="number"]'));
  if(fields.length!==8){show('SLA editor is missing one or more priority targets. No changes were submitted.','error');return;}
  for(var i=0;i<fields.length;i++){
   var field=fields[i],value=Number(field.value);
   if(!Number.isInteger(value)||value<5||value>43200||value%5!==0){
    field.focus();
    show('Enter all first-response and resolution targets as 5-minute increments between 5 and 43,200 minutes.','warning');
    return;
   }
  }
  if(!window.hckData||!window.hckData.ajaxUrl||!window.hckData.nonce){
   show('HCK security details are unavailable. Refresh the page and confirm your administrator session.','error');
   return;
  }
  setBusy(true);feedback.textContent='Saving SLA policy…';
  var data=new FormData(form);
  data.append('action','hck_save_sla_policy');
  data.append('nonce',window.hckData.nonce);
  fetch(window.hckData.ajaxUrl,{method:'POST',credentials:'same-origin',body:data})
   .then(function(response){
    return response.text().then(function(raw){
     var result;
     try{result=JSON.parse(raw);}catch(error){throw new Error('The SLA endpoint returned an invalid response (HTTP '+response.status+'). Check the WordPress/PHP error log.');}
     if(!response.ok||!result||!result.success)throw new Error(result&&result.data&&result.data.message||'SLA policy could not be saved (HTTP '+response.status+').');
     return result;
    });
   })
   .then(function(result){show(result.data&&result.data.message||'SLA policy saved.','success');})
   .catch(function(error){show(error&&error.message?error.message:'SLA policy could not be saved.','error');})
   .finally(function(){setBusy(false);});
 });
})();
</script>
