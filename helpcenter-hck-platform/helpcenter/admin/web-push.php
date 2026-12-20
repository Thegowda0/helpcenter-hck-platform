<?php
/** HelpCenter administrator-only browser notification setup. */
if (!defined('ABSPATH') || !current_user_can('manage_options')) { return; }
$status = HC_Web_Push::dependency_status();
$keys = HC_Web_Push::keys();
global $wpdb;
$subscriptions = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . HC_Web_Push::table());
$outbox_health = HC_Web_Push::outbox_diagnostics();
$last_delivery = get_option('hc_web_push_last_delivery', array());
$delivery_history = get_option('hc_web_push_delivery_history', array());
if (!is_array($delivery_history)) $delivery_history = array();
$active_tabs = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . HC_Web_Push::presence_table() . ' WHERE is_visible=1 AND last_seen_at >= %s', wp_date('Y-m-d H:i:s', time()-20)));
$my_subscriptions = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . HC_Web_Push::table() . " WHERE audience_type='agent' AND user_id=%d", get_current_user_id()));
$agent_subscription_rows = $wpdb->get_results("SELECT user_id,COUNT(*) AS device_count FROM " . HC_Web_Push::table() . " WHERE audience_type='agent' GROUP BY user_id ORDER BY user_id ASC");
$push_test_agents = array();
foreach ((array) $agent_subscription_rows as $subscription_row) {
    $push_user_id = absint($subscription_row->user_id);
    $push_user = $push_user_id ? get_userdata($push_user_id) : false;
    if (!$push_user) continue;
    $is_support_agent = user_can($push_user_id, 'manage_options')
        || user_can($push_user_id, 'hc_agent_portal_access')
        || user_can($push_user_id, 'hc_manage_ai_escalations')
        || user_can($push_user_id, 'hck_reply_tickets');
    if ($is_support_agent) $push_test_agents[] = array('id'=>$push_user_id,'name'=>$push_user->display_name ?: $push_user->user_login,'devices'=>(int)$subscription_row->device_count);
}
$ready = !empty($status['installed']) && !empty($keys['publicKey']);
?>
<div class="hc-webpush-page">
    <div class="hc-webpush-hero">
        <div class="hc-webpush-hero-icon"><i class="fas fa-bell"></i></div>
        <div><span class="hc-webpush-eyebrow">CUSTOMER EXPERIENCE</span><h2>Browser notifications</h2><p>Let agents and customers receive important support alerts even when they are away from the HelpCenter tab.</p></div>
        <span class="hc-webpush-status <?php echo $ready ? 'is-ready' : 'is-pending'; ?>"><?php echo $ready ? 'Ready' : 'Setup required'; ?></span>
    </div>

    <div class="hc-webpush-grid">
        <section class="hc-webpush-card hc-webpush-main">
            <div class="hc-webpush-card-heading"><span class="hc-webpush-card-icon"><i class="fas fa-wand-magic-sparkles"></i></span><div><h3>Automatic setup</h3><p>Uses the Web Push library bundled in this plugin. No Composer or terminal command is run from this page.</p></div></div>
            <ol class="hc-webpush-steps">
                <li class="<?php echo $status['installed'] ? 'is-done' : ''; ?>"><span>1</span><div><strong>Verify the bundled push engine</strong><small>The PHP Web Push library is included in this release; setup only verifies it and creates VAPID keys.</small></div><em><?php echo $status['installed'] ? 'Loaded' : 'Missing'; ?></em></li>
                <li class="<?php echo !empty($keys['publicKey']) ? 'is-done' : ''; ?>"><span>2</span><div><strong>Create VAPID security keys</strong><small>Keys are generated automatically. The private key stays on your server.</small></div><em><?php echo !empty($keys['publicKey']) ? 'Generated' : 'Automatic'; ?></em></li>
                <li class="<?php echo $ready ? 'is-done' : ''; ?>"><span>3</span><div><strong>Activate browser push support</strong><small>HelpCenter registers its service worker and is ready to save browser subscriptions.</small></div><em><?php echo $ready ? 'Ready' : 'After setup'; ?></em></li>
            </ol>
            <div class="hc-webpush-action-row">
                <button type="button" class="hc-webpush-primary" id="hc-webpush-setup" <?php echo $ready ? 'disabled' : ''; ?>><i class="fas <?php echo $ready ? 'fa-check' : 'fa-wand-magic-sparkles'; ?>"></i><span><?php echo $ready ? 'Setup completed' : 'Set up notifications automatically'; ?></span></button>
                <span class="hc-webpush-action-note" id="hc-webpush-action-note"><?php echo $ready ? 'Server engine and VAPID keys are ready. Browser permission and subscription are per device.' : 'Run the quick server check. No long-running installation task is started.'; ?></span>
            </div>
            <div class="hc-webpush-action-row"><button type="button" class="hc-webpush-primary" id="hc-webpush-enable-device" data-hc-enable-push><i class="fas fa-bell"></i><span>Enable notifications on this browser</span></button></div>
            <div class="hc-webpush-action-row hc-webpush-test-target"><label for="hc-webpush-test-agent">Send test to an agent</label><select id="hc-webpush-test-agent" <?php echo empty($push_test_agents) ? 'disabled' : ''; ?>><option value="">Choose an agent with a saved subscription</option><?php foreach ($push_test_agents as $test_agent): ?><option value="<?php echo (int)$test_agent['id']; ?>" <?php selected((int)$test_agent['id'], get_current_user_id()); ?>><?php echo esc_html($test_agent['name'] . ' · ' . $test_agent['devices'] . ' device(s)'); ?></option><?php endforeach; ?></select><button type="button" class="hc-webpush-primary" id="hc-webpush-test" <?php echo empty($push_test_agents) ? 'disabled' : ''; ?>><i class="fas fa-paper-plane"></i><span>Send test notification</span></button></div>
            <div id="hc-webpush-device-check" class="hc-webpush-action-note" role="status" aria-live="polite" style="display:block;margin-top:8px">Checking browser permission and service-worker subscription…</div>
            <div id="hc-webpush-progress" class="hc-webpush-progress" hidden><span class="hc-webpush-spinner"></span><span>Checking the bundled push engine and generating VAPID keys…</span></div>
            <div id="hc-webpush-result" class="hc-webpush-result" role="status" aria-live="polite" hidden></div>
        </section>

        <aside class="hc-webpush-card hc-webpush-side">
            <h3>System check</h3>
            <div class="hc-webpush-check"><span>PHP version</span><strong><?php echo esc_html(PHP_VERSION); ?></strong></div>
            <div class="hc-webpush-check"><span>OpenSSL</span><strong class="<?php echo $status['openssl'] ? 'ok' : 'bad'; ?>"><?php echo $status['openssl'] ? 'Available' : 'Required'; ?></strong></div>
            <div class="hc-webpush-check"><span>cURL</span><strong class="<?php echo $status['curl'] ? 'ok' : 'bad'; ?>"><?php echo $status['curl'] ? 'Available' : 'Required'; ?></strong></div>
            <div class="hc-webpush-check"><span>mbstring</span><strong class="<?php echo $status['mbstring'] ? 'ok' : 'bad'; ?>"><?php echo $status['mbstring'] ? 'Available' : 'Required'; ?></strong></div>
            <div class="hc-webpush-check"><span>HelpCenter folder writable</span><strong class="<?php echo $status['writable'] ? 'ok' : 'bad'; ?>"><?php echo $status['writable'] ? 'Yes' : 'No'; ?></strong></div>
            <div class="hc-webpush-check"><span>Packaged dependency file</span><strong class="<?php echo !empty($status['bundle_autoload']) ? 'ok' : 'bad'; ?>"><?php echo !empty($status['bundle_autoload']) ? 'Present' : 'Missing'; ?></strong></div>
            <div class="hc-webpush-check"><span>Push engine</span><strong class="<?php echo $status['installed'] ? 'ok' : 'pending'; ?>"><?php echo $status['installed'] ? 'Installed' : 'Not installed'; ?></strong></div>
            <div class="hc-webpush-check"><span>VAPID keys</span><strong class="<?php echo !empty($keys['publicKey']) ? 'ok' : 'pending'; ?>"><?php echo !empty($keys['publicKey']) ? 'Generated' : 'Not generated'; ?></strong></div>
            <div class="hc-webpush-check"><span>Saved browser subscriptions</span><strong><?php echo number_format_i18n($subscriptions); ?></strong></div>
            <div class="hc-webpush-check"><span>This administrator’s saved devices</span><strong><?php echo number_format_i18n($my_subscriptions); ?></strong></div>
            <div class="hc-webpush-check"><span>Agents with saved devices</span><strong><?php echo number_format_i18n(count($push_test_agents)); ?></strong></div>
            <div class="hc-webpush-check"><span>Recently active browser tabs</span><strong><?php echo number_format_i18n($active_tabs); ?></strong></div>
            <?php if (!empty($last_delivery['time'])): ?>
            <div class="hc-webpush-last-delivery"><strong>Last push attempt</strong><span><?php echo esc_html($last_delivery['time']); ?></span><b><?php echo esc_html(str_replace('_',' ',(string)($last_delivery['status']??'unknown'))); ?></b><small>Attempted: <?php echo number_format_i18n((int)($last_delivery['attempted']??0)); ?> · Accepted: <?php echo number_format_i18n((int)($last_delivery['sent']??0)); ?> · Failed: <?php echo number_format_i18n((int)($last_delivery['failed']??0)); ?> · Suppressed (same ticket): <?php echo number_format_i18n((int)($last_delivery['suppressed']??0)); ?></small><?php if (!empty($last_delivery['error'])): ?><small><?php echo esc_html($last_delivery['error']); ?></small><?php endif; ?></div>
            <?php else: ?><div class="hc-webpush-last-delivery"><strong>Last push attempt</strong><small>No message-triggered push attempt has been recorded yet.</small></div><?php endif; ?>
            <?php if (!empty($delivery_history)): ?>
            <div class="hc-webpush-last-delivery" style="margin-top:14px"><strong>Recent delivery attempts</strong>
                <?php foreach (array_slice($delivery_history,0,12) as $entry): ?>
                <div style="display:grid;grid-template-columns:1fr auto;gap:3px 8px;padding:7px 0;border-top:1px solid #eceef4">
                    <span><?php echo esc_html($entry['time']??''); ?> · <?php echo esc_html(($entry['audience']??''). ' #'.(int)($entry['target']??0)); ?></span>
                    <b><?php echo esc_html(str_replace('_',' ',(string)($entry['status']??'unknown'))); ?></b>
                    <small>Ticket: <?php echo (int)($entry['ticket_id']??0); ?> · Attempted: <?php echo (int)($entry['attempted']??0); ?> · Accepted: <?php echo (int)($entry['sent']??0); ?> · Failed: <?php echo (int)($entry['failed']??0); ?> · Suppressed: <?php echo (int)($entry['suppressed']??0); ?></small>
                    <?php if (!empty($entry['error'])): ?><small><?php echo esc_html($entry['error']); ?></small><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="hc-webpush-last-delivery" style="margin-top:14px">
                <strong>Delivery queue health</strong>
                <?php if (empty($outbox_health['available'])): ?>
                    <small>Delivery queue metrics are currently unavailable. Check the WordPress database error log before assuming the queue is empty.</small>
                <?php else: ?>
                <small>Pending: <?php echo number_format_i18n((int)($outbox_health['pending_count']??0)); ?> · Ready now: <?php echo number_format_i18n((int)($outbox_health['ready_count']??0)); ?> · In progress: <?php echo number_format_i18n((int)($outbox_health['leased_count']??0)); ?> · Permanently failed: <?php echo number_format_i18n((int)($outbox_health['failed_count']??0)); ?></small>
                <small>Push endpoints accepted in last 24 hours: <?php echo number_format_i18n((int)($outbox_health['accepted_endpoints_last_24h']??0)); ?></small>
                <?php if (!empty($outbox_health['oldest_pending_at'])): ?><small>Oldest pending notification: <?php echo esc_html($outbox_health['oldest_pending_at']); ?></small><?php endif; ?>
                <?php if (!empty($outbox_health['next_retry_at'])): ?><small>Next scheduled retry: <?php echo esc_html($outbox_health['next_retry_at']); ?> (server time)</small><?php endif; ?>
                <?php if (!empty($outbox_health['failed_count'])): ?>
                    <div style="display:grid;gap:5px;margin-top:7px">
                        <strong style="font-size:10px">Recent failed queue records</strong>
                        <?php foreach (array_slice((array)($outbox_health['failed_items']??array()),0,8) as $failed_item): ?>
                        <small>#<?php echo (int)$failed_item['id']; ?> · <?php echo (int)$failed_item['attempts']; ?> attempts · <?php echo esc_html($failed_item['last_error_code'] ?: 'unknown error'); ?> · <?php echo esc_html($failed_item['updated_at']); ?></small>
                        <small>Last attempt: <?php echo (int)$failed_item['attempted']; ?> attempted · <?php echo (int)$failed_item['sent']; ?> accepted · <?php echo (int)$failed_item['failed']; ?> failed · <?php echo (int)$failed_item['expired']; ?> expired · <?php echo (int)$failed_item['suppressed']; ?> suppressed</small>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="hc-webpush-primary" id="hc-webpush-retry-failed" style="margin-top:10px"><i class="fas fa-rotate"></i><span>Retry up to 50 failed notifications</span></button>
                    <small>Only failed outbox records are requeued. Existing notification keys and partial-failure endpoint lists are preserved.</small>
                    <?php if (empty($outbox_health['failed_items_available'])): ?><small>Failed record details could not be read, but the aggregate failed count is still shown.</small><?php endif; ?>
                <?php else: ?>
                    <small>No permanently failed notification records are waiting for manual recovery.</small>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            <p class="hc-webpush-security"><i class="fas fa-shield-halved"></i> The private VAPID key is never sent to the browser. Customers and agents still choose whether to allow notifications on their own devices.</p>
        </aside>
    </div>

    <section class="hc-webpush-card hc-webpush-how">
        <h3>How notifications work</h3>
        <div class="hc-webpush-how-grid">
            <div><i class="fas fa-headset"></i><strong>Agent alerts</strong><p>Separate alerts for a newly assigned conversation and a customer reply.</p></div>
            <div><i class="fas fa-comment-dots"></i><strong>Customer alerts</strong><p>One notification type for a new reply from the support agent.</p></div>
            <div><i class="fas fa-window-restore"></i><strong>Works away from the tab</strong><p>Push notifications are delivered by the browser's push service through the registered service worker.</p></div>
        </div>
        <p class="hc-webpush-footnote">Requirements: HTTPS, PHP 8.2 or newer, OpenSSL, cURL, mbstring, browser notification permission, and a saved subscription on each device. A push service accepting a request is not proof that Android, iOS, or desktop displayed it; device settings and power-saving rules can still suppress notifications.</p>
    </section>
</div>
<style>
.hc-webpush-page{max-width:1180px;margin:0 auto;color:#20243a}.hc-webpush-hero{display:flex;align-items:center;gap:16px;padding:22px 24px;margin-bottom:18px;border:1px solid #e7e9f2;border-radius:18px;background:linear-gradient(125deg,#fff 0%,#f7f8ff 100%)}.hc-webpush-hero-icon{width:52px;height:52px;display:grid;place-items:center;border-radius:15px;background:#eeedff;color:#5c52b5;font-size:21px;flex:0 0 52px}.hc-webpush-hero h2{font-size:23px;margin:3px 0 5px;color:#20243a}.hc-webpush-hero p{margin:0;color:#73798d;font-size:13px}.hc-webpush-eyebrow{font-size:9px;letter-spacing:1.4px;font-weight:800;color:#7770bf}.hc-webpush-status{margin-left:auto;padding:7px 11px;border-radius:99px;font-size:11px;font-weight:800;white-space:nowrap}.hc-webpush-status.is-ready{background:#e8f8ef;color:#18734a}.hc-webpush-status.is-pending{background:#fff4df;color:#9b6500}.hc-webpush-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(270px,.8fr);gap:16px}.hc-webpush-card{background:#fff;border:1px solid #e7e9f1;border-radius:16px;padding:20px;box-shadow:0 3px 12px #1e244008;min-width:0}.hc-webpush-card-heading{display:flex;gap:12px;align-items:center;margin-bottom:15px}.hc-webpush-card-icon{width:40px;height:40px;display:grid;place-items:center;background:#f0efff;color:#5b52b5;border-radius:12px;font-size:16px}.hc-webpush-card h3{margin:0 0 4px;font-size:15px;color:#262944}.hc-webpush-card-heading p{margin:0;color:#858a9b;font-size:11px}.hc-webpush-steps{list-style:none;padding:0;margin:0}.hc-webpush-steps li{display:flex;align-items:center;gap:12px;padding:13px 0;border-bottom:1px solid #f0f1f5}.hc-webpush-steps li:last-child{border-bottom:0}.hc-webpush-steps li>span{width:27px;height:27px;display:grid;place-items:center;border-radius:9px;background:#f1f2f7;color:#656b7d;font-size:11px;font-weight:800;flex:0 0 27px}.hc-webpush-steps li.is-done>span{background:#e6f7ed;color:#16814d}.hc-webpush-steps li div{display:grid;gap:3px;min-width:0;flex:1}.hc-webpush-steps strong{font-size:12px;color:#30344b}.hc-webpush-steps small{font-size:10px;line-height:1.5;color:#858a9b}.hc-webpush-steps em{font-style:normal;font-size:10px;font-weight:700;color:#6d7185;white-space:nowrap}.hc-webpush-steps li.is-done em{color:#16814d}.hc-webpush-action-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px}.hc-webpush-primary{display:inline-flex;align-items:center;gap:9px;border:0;border-radius:10px;background:#5148a8;color:#fff;padding:12px 16px;font-weight:700;font-size:12px;cursor:pointer}.hc-webpush-primary:hover{background:#40388e}.hc-webpush-primary:disabled{background:#218451;cursor:default}.hc-webpush-action-note{font-size:10px;color:#7b8192}.hc-webpush-test-target{align-items:flex-end}.hc-webpush-test-target label{display:grid;gap:6px;color:#697084;font-size:11px;font-weight:700;min-width:220px}.hc-webpush-test-target select{min-height:42px;max-width:100%;border:1px solid #e2e5ee;border-radius:9px;padding:8px 10px;background:#fff;color:#30354a;font-size:12px}.hc-webpush-test-target .hc-webpush-primary{flex:0 0 auto}.hc-webpush-progress,.hc-webpush-result{display:flex;align-items:center;gap:10px;margin-top:13px;padding:12px;border-radius:10px;background:#f4f5fb;color:#555b72;font-size:11px;line-height:1.5}.hc-webpush-result.is-error{background:#fff0ef;color:#a42c24}.hc-webpush-result.is-success{background:#eaf8f0;color:#176d43}.hc-webpush-spinner{width:16px;height:16px;border:2px solid #d6d5ef;border-top-color:#5148a8;border-radius:50%;animation:hcwp-spin .8s linear infinite;flex:0 0 16px}@keyframes hcwp-spin{to{transform:rotate(360deg)}}.hc-webpush-side h3{margin-bottom:12px}.hc-webpush-check{display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-bottom:1px solid #f0f1f5;font-size:11px}.hc-webpush-check span{color:#72788a}.hc-webpush-check strong{font-size:10px;color:#555b70;text-align:right}.hc-webpush-check strong.ok{color:#16814d}.hc-webpush-check strong.bad{color:#b42318}.hc-webpush-check strong.pending{color:#a36a09}.hc-webpush-last-delivery{display:grid;gap:5px;margin-top:12px;padding:11px;border:1px solid #e7e9f1;border-radius:10px;background:#fafaff;font-size:10px}.hc-webpush-last-delivery strong{font-size:11px;color:#30344b}.hc-webpush-last-delivery span,.hc-webpush-last-delivery small{color:#747a8d;line-height:1.5}.hc-webpush-last-delivery b{color:#5148a8;text-transform:capitalize}.hc-webpush-security{margin:14px 0 0;padding:11px;border-radius:10px;background:#f5f6fc;color:#666c81;font-size:10px;line-height:1.6}.hc-webpush-security i{color:#5148a8;margin-right:5px}.hc-webpush-how{margin-top:16px}.hc-webpush-how-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:14px}.hc-webpush-how-grid>div{padding:14px;border:1px solid #eceef4;border-radius:12px;display:grid;gap:6px}.hc-webpush-how-grid i{color:#6259b7;font-size:16px}.hc-webpush-how-grid strong{font-size:12px}.hc-webpush-how-grid p{margin:0;color:#7d8293;font-size:10px;line-height:1.6}.hc-webpush-footnote{margin:14px 0 0;color:#8a8fa0;font-size:10px;line-height:1.6}@media(max-width:800px){.hc-webpush-grid{grid-template-columns:1fr}.hc-webpush-how-grid{grid-template-columns:1fr}}@media(max-width:520px){.hc-webpush-hero{align-items:flex-start;flex-wrap:wrap;padding:16px}.hc-webpush-status{margin-left:0}.hc-webpush-card{padding:15px}.hc-webpush-action-row{align-items:stretch}.hc-webpush-primary{width:100%;justify-content:center}.hc-webpush-action-note{width:100%}.hc-webpush-steps li{align-items:flex-start}.hc-webpush-steps em{font-size:9px}}
</style>
<script>
(function(){
 var button=document.getElementById('hc-webpush-setup'),testButton=document.getElementById('hc-webpush-test'),retryButton=document.getElementById('hc-webpush-retry-failed');
 var progress=document.getElementById('hc-webpush-progress'),result=document.getElementById('hc-webpush-result'),note=document.getElementById('hc-webpush-action-note'),device=document.getElementById('hc-webpush-device-check');
 var endpoint=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_web_push_admin')); ?>;
 function show(message,ok){result.hidden=false;result.className='hc-webpush-result '+(ok?'is-success':'is-error');result.textContent=message;if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,ok?'success':'error');}
 function refreshDevice(){
  var permission=('Notification' in window)?Notification.permission:'unsupported';if(!device)return;
  if(!('serviceWorker' in navigator)||!('PushManager' in window)){device.textContent='This browser does not support service-worker push notifications.';return;}
  navigator.serviceWorker.getRegistration('/').then(function(reg){
   if(!reg){device.textContent='Browser permission: '+permission+' · Service worker: not registered · Subscription: not saved';return;}
   return reg.pushManager.getSubscription().then(function(sub){device.textContent='Browser permission: '+permission+' · Service worker: registered · Subscription: '+(sub?'present in browser':'not present in browser');});
  }).catch(function(){device.textContent='Browser permission: '+permission+' · Could not inspect the service-worker registration. Check HTTPS and browser site settings.';});
 }
 if(button)button.addEventListener('click',function(){
  if(button.disabled)return;button.disabled=true;progress.hidden=false;result.hidden=true;
  if(note)note.textContent='Checking the bundled Web Push engine and generating VAPID keys…';
  var body=new URLSearchParams({action:'hc_web_push_install_dependency',nonce:nonce});
  fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()})
   .then(function(response){return response.json().then(function(data){if(!response.ok||!data.success)throw new Error(data.data&&data.data.message?data.data.message:'Setup check failed.');return data;});})
   .then(function(data){progress.hidden=true;show(data.data.message||'Push engine check passed.',true);if(note)note.textContent='Refreshing server status…';window.setTimeout(function(){window.location.reload();},1000);})
   .catch(function(error){progress.hidden=true;show(error.message||'Setup check failed.',false);if(note)note.textContent='The request has ended. No long-running Composer process was started.';button.disabled=false;});
 });
 if(testButton)testButton.addEventListener('click',function(){
  if(testButton.disabled)return;testButton.disabled=true;testButton.querySelector('span').textContent='Sending test…';result.hidden=true;
  var body=new URLSearchParams({action:'hc_web_push_test_notification',nonce:nonce}),target=document.getElementById('hc-webpush-test-agent'),controller=('AbortController' in window)?new AbortController():null;if(target&&target.value)body.set('agent_id',target.value);
  var timeout=window.setTimeout(function(){if(controller)controller.abort();},35000);
  fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString(),signal:controller?controller.signal:undefined})
   .then(function(response){return response.json().then(function(data){if(!response.ok||!data.success)throw new Error(data.data&&data.data.message?data.data.message:'Test notification failed.');return data;});})
   .then(function(data){show(data.data.message||'Push service accepted the test.',true);refreshDevice();})
   .catch(function(error){show(error.name==='AbortError'?'The push test timed out. Check the server delivery log and try again.':(error.message||'Test notification failed.'),false);})
   .finally(function(){window.clearTimeout(timeout);testButton.disabled=false;testButton.querySelector('span').textContent='Send test notification';});
 });
 if(retryButton)retryButton.addEventListener('click',function(){
  if(retryButton.disabled)return;
  if(!window.confirm('Requeue up to 50 permanently failed notifications? Existing customer and agent notification records will be retried.'))return;
  retryButton.disabled=true;retryButton.querySelector('span').textContent='Requeuing…';
  var body=new URLSearchParams({action:'hc_web_push_retry_failed',nonce:nonce});
  fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()})
   .then(function(response){return response.json().then(function(data){if(!response.ok||!data.success)throw new Error(data.data&&data.data.message?data.data.message:'Could not requeue failed notifications.');return data;});})
   .then(function(data){show(data.data.message||'Failed notifications requeued.',true);window.setTimeout(function(){window.location.reload();},900);})
   .catch(function(error){show(error.message||'Could not requeue failed notifications.',false);retryButton.disabled=false;retryButton.querySelector('span').textContent='Retry up to 50 failed notifications';});
 });
 refreshDevice();window.addEventListener('hc-web-push-enable-result',function(){window.setTimeout(refreshDevice,800);});
})();
</script>
