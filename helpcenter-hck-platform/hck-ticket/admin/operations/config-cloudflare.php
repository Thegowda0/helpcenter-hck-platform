<?php if ($hck_settings_section === 'cloudflare'): ?>
<?php
$cf_account = (string) get_option('hck_cf_account_id', '');
$cf_names = get_option('hck_cf_resource_config', array());
if (!is_array($cf_names)) $cf_names = array();
$cf_status = get_option('hck_cf_provision_status', array());
if (!is_array($cf_status)) $cf_status = array();
$cf_last_read = get_option('hck_cf_live_last_read_route', array());
if (!is_array($cf_last_read)) $cf_last_read = array();
$cf_live_state = function_exists('hck_cf_live_migration_state') ? hck_cf_live_migration_state() : array();
$cf_worker_url = function_exists('hck_cf_get_worker_url') ? hck_cf_get_worker_url() : '';
$cf_token_saved = function_exists('hck_cf_cf_token') && (bool) hck_cf_cf_token();
$cf_secret_saved = function_exists('hck_cf_get_api_secret') && (bool) hck_cf_get_api_secret();
$cf_sync_enabled = get_option('hck_cf_live_sync_enabled', '0') === '1';
$cf_reads_enabled = get_option('hck_cf_live_reads_enabled', '0') === '1';
$cf_last_error = (string) get_option('hck_cf_live_migration_last_error', '');
$cf_defaults = array(
    'database_name'=>'hck-ticket-db',
    'bucket_name'=>'hck-ticket-archive',
    'queue_name'=>'hck-ticket-archive-queue',
    'dead_letter_queue_name'=>'hck-support-archive-dlq',
    'worker_name'=>'hck-cloudflare-api'
);
$cf_names = array_merge($cf_defaults, $cf_names);
?>
<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-cloud"></i> Connect Cloudflare</h2><span class="hck-r2-pill <?php echo !empty($cf_status['completed_at']) ? 'is-active' : 'is-idle'; ?>"><?php echo !empty($cf_status['completed_at']) ? 'Infrastructure provisioned' : 'Setup required'; ?></span></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted">Connect the existing Cloudflare account and provision the Worker, D1 database, private R2 bucket and Queue consumers. Your Cloudflare token is encrypted in WordPress and never sent to customer or agent browsers.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
            <input type="hidden" name="action" value="hck_cf_save_cloudflare_account"><?php wp_nonce_field('hck_cf_save_cloudflare_account'); ?>
            <div class="hck-admin-field-row">
                <div class="hck-admin-field"><label for="hckCfAccountId">Cloudflare Account ID</label><input id="hckCfAccountId" class="hck-admin-input-full" name="account_id" required value="<?php echo esc_attr($cf_account); ?>" autocomplete="off"></div>
                <div class="hck-admin-field"><label for="hckCfApiToken">Scoped Cloudflare API token</label><input id="hckCfApiToken" class="hck-admin-input-full" name="cloudflare_token" type="password" autocomplete="new-password" placeholder="<?php echo $cf_token_saved ? 'Saved securely — leave blank to keep current token' : 'Paste scoped API token'; ?>"><small><?php echo $cf_token_saved ? 'A token is already saved. Enter a new token only when rotating it.' : 'Create a token scoped to this account with Account Read, D1 Read + D1 Write, R2 Read/Write, Queues Read/Write and Workers Scripts Read/Write.'; ?></small></div>
            </div>
            <h3 style="margin:18px 0 8px">Existing resource names</h3>
            <p class="hck-muted">These defaults match the existing HCK Cloudflare resources. Keep them unchanged to reuse those resources.</p>
            <div class="hck-admin-field-row">
                <div class="hck-admin-field"><label>D1 database</label><input class="hck-admin-input-full" name="database_name" required value="<?php echo esc_attr($cf_names['database_name']); ?>"></div>
                <div class="hck-admin-field"><label>Private R2 bucket</label><input class="hck-admin-input-full" name="bucket_name" required value="<?php echo esc_attr($cf_names['bucket_name']); ?>"></div>
                <div class="hck-admin-field"><label>Primary Queue</label><input class="hck-admin-input-full" name="queue_name" required value="<?php echo esc_attr($cf_names['queue_name']); ?>"></div>
                <div class="hck-admin-field"><label>Dead-letter Queue</label><input class="hck-admin-input-full" name="dead_letter_queue_name" required value="<?php echo esc_attr($cf_names['dead_letter_queue_name']); ?>"></div>
                <div class="hc-admin-field"><label>Worker name</label><input class="hck-admin-input-full" name="worker_name" required value="<?php echo esc_attr($cf_names['worker_name']); ?>"></div>
            </div>
            <div class="hck-admin-form-actions"><button type="submit" class="hck-admin-btn hck-admin-btn-primary"><i class="fas fa-lock"></i> Save Cloudflare connection</button></div>
        </form>
        <div class="hck-r2-status-grid" style="margin-top:16px">
            <div><small>Worker URL</small><strong style="overflow-wrap:anywhere"><?php echo $cf_worker_url ? esc_html($cf_worker_url) : 'Not deployed'; ?></strong></div>
            <div><small>Cloudflare API token</small><strong><?php echo $cf_token_saved ? 'Encrypted and saved' : 'Not saved'; ?></strong></div>
            <div><small>Worker API secret</small><strong><?php echo $cf_secret_saved ? 'Encrypted and saved' : 'Not configured'; ?></strong></div>
            <div><small>Last successful provisioning</small><strong><?php echo !empty($cf_status['completed_at']) ? esc_html($cf_status['completed_at']) : 'Not recorded'; ?></strong></div>
            <div><small>D1 regional read replication</small><strong id="hckCfReplicaMode"><?php echo esc_html((string)($cf_status['read_replication'] ?? 'not verified')); ?></strong></div>
            <div><small>Last D1 transcript read route</small><strong id="hckCfReadRoute"><?php echo !empty($cf_last_read['served_by_primary']) ? 'Primary' : (!empty($cf_last_read['served_by_region']) ? esc_html($cf_last_read['served_by_region']) : 'Not tested'); ?></strong></div>
        </div>
        <div class="hck-r2-actions" style="margin-top:14px">
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfProvision" <?php disabled(!$cf_account || !$cf_token_saved); ?>><i class="fas fa-wand-magic-sparkles"></i> Verify, provision and deploy Worker</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfHealth"><i class="fas fa-heart-pulse"></i> Test Worker / D1 / R2 / Queue</button>
            <span id="hckCfProvisionResult" class="hck-muted" role="status" aria-live="polite"></span>
        </div>
        <p class="hck-r2-help">Provisioning is idempotent: it reuses matching resources and does not delete existing data. It will stop rather than replace a Queue consumer owned by another Worker. D1 regional read replication is requested automatically; the Worker uses D1 Sessions and bookmarks for sequential consistency. The reported read route shows whether Cloudflare actually served the request from a replica or primary.</p>
        <?php if (!empty($cf_status['read_replication_warning'])): ?><p class="hck-r2-warning"><?php echo esc_html($cf_status['read_replication_warning']); ?> The Worker remains safe on the primary; check that your Cloudflare token has D1 Write permission and run provisioning again.</p><?php endif; ?>
    </div>
</div>

<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-database"></i> Live support data · shadow migration</h2><span class="hck-r2-pill <?php echo $cf_sync_enabled ? 'is-active' : 'is-idle'; ?>"><?php echo $cf_sync_enabled ? 'Shadow sync enabled' : 'Not started'; ?></span></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted">This phase copies separate HelpCenter and HCK record types into D1 and mirrors later changes through a durable MySQL outbox. WordPress/MySQL remains the live source of truth while we reconcile counts. Agent accounts, passwords, capabilities and availability remain in WordPress.</p>
        <div class="hck-r2-warning"><i class="fas fa-shield-halved"></i><span><strong>This does not switch customer traffic to Cloudflare yet.</strong> It is a safe mirror/backfill stage. Do not disable MySQL, remove tables or change the existing WordPress database.</span></div>
        <div class="hck-r2-status-grid" style="margin-top:14px">
            <div><small>Migration state</small><strong id="hckCfLiveState"><?php echo esc_html(ucwords(str_replace('_',' ',(string)($cf_live_state['status']??'not started')))); ?></strong></div>
            <div><small>Current record type</small><strong id="hckCfLiveCurrent"><?php echo esc_html((string)($cf_live_state['current']??'—')); ?></strong></div>
            <div><small>Backfilled records</small><strong id="hckCfLiveSent"><?php echo number_format_i18n((int)($cf_live_state['sent']??0)); ?></strong></div>
            <div><small>Pending outbox events</small><strong id="hckCfLivePending">—</strong></div>
            <div><small>Agent transcript read pilot</small><strong id="hckCfLiveReadMode"><?php echo $cf_reads_enabled ? 'Cloudflare D1 pilot active' : 'MySQL'; ?></strong></div>
        </div>
        <?php if ($cf_last_error !== ''): ?><p class="hck-r2-live-result" id="hckCfLiveError"><?php echo esc_html($cf_last_error); ?></p><?php else: ?><p class="hck-r2-live-result" id="hckCfLiveError" role="status" aria-live="polite"></p><?php endif; ?>
        <div class="hck-r2-actions">
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfLiveStart" <?php disabled(!$cf_worker_url || !$cf_secret_saved); ?>><i class="fas fa-play"></i> Start / resume shadow migration</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveBatch"><i class="fas fa-forward"></i> Run next batch</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveFlush"><i class="fas fa-cloud-arrow-up"></i> Flush pending updates</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveVerify"><i class="fas fa-scale-balanced"></i> Verify counts + sample checksums</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfLiveEnableReads" <?php disabled(!$cf_sync_enabled || $cf_reads_enabled); ?>><i class="fas fa-cloud-arrow-down"></i> Enable D1 transcript reads</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveDisableReads" <?php disabled(!$cf_reads_enabled); ?>><i class="fas fa-database"></i> Revert transcript reads to MySQL</button>
        </div>
        <div id="hckCfLiveRecordCount" class="hck-r2-last-batch" aria-live="polite">Checking Cloudflare mirror count…</div>
        <div id="hckCfLiveParity" class="hck-r2-last-batch" aria-live="polite"></div>
        <p class="hck-r2-help">The migration is resumable and runs in small batches. Keep reliable WP-Cron/server cron enabled so outbox delivery and backfill continue. Parity checks compare per-type row counts and the latest three sampled payload checksums per type. This is a controlled pilot, not a full all-row audit or a migration of customer pages, attachments, AI context or WordPress users.</p>
    </div>
</div>

<script id="hck-cloudflare-infrastructure-ui">
(function(){
    var ajax=(window.hckData&&window.hckData.ajaxUrl)||'<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce=(window.hckData&&window.hckData.nonce)||'';
    var $=function(id){return document.getElementById(id);};
    function request(action,extra,requestNonce){
        var fd=new FormData();fd.append('action',action);
        if(requestNonce!==false)fd.append('nonce',typeof requestNonce==='string'?requestNonce:nonce);
        Object.keys(extra||{}).forEach(function(k){fd.append(k,extra[k]);});
        return fetch(ajax,{method:'POST',credentials:'same-origin',cache:'no-store',body:fd}).then(function(response){
            return response.text().then(function(raw){
                return {
                    ok:!!response.ok,
                    status:Number(response.status||0),
                    contentType:(response.headers.get('content-type')||'unknown response type').split(';')[0].toLowerCase(),
                    body:String(raw||'').trim()
                };
            });
        }).catch(function(){
            throw new Error('The browser could not reach WordPress admin-ajax.php for "'+action+'". Check the site connection and any firewall/CDN rule protecting admin-ajax.php.');
        });
    }
    function decodeResponse(action,result){
        var body=result.body,status=result.status,contentType=result.contentType;
        if(body==='-1')return {nonceRejected:true};
        if(body==='0'){
            throw new Error('WordPress did not find the AJAX handler for "'+action+'" (HTTP '+status+'). The HCK Cloudflare handler may not have loaded. Check for a plugin/PHP loading error.');
        }
        var payload=null;
        try{payload=body?JSON.parse(body):null;}catch(parseError){}
        if(result.ok&&payload&&payload.success===true)return {data:payload.data||{}};
        var data=payload&&payload.data?payload.data:{};
        var message=data&&typeof data.message==='string'?data.message.trim():'';
        var code=data&&typeof data.code==='string'?data.code.trim():'';
        var prefix='WordPress AJAX action "'+action+'" failed';
        if(message){
            throw new Error(prefix+' (HTTP '+status+')'+(code?' ['+code+']':'')+': '+message);
        }
        if(!payload||typeof payload!=='object'){
            if(status===401||status===403){
                throw new Error(prefix+' (HTTP '+status+'). WordPress, the admin session or a security/firewall layer rejected the request. Reload the page; if it repeats, check security and server logs.');
            }
            throw new Error(prefix+' returned a non-JSON response (HTTP '+status+', '+contentType+'). This points to a WordPress/PHP/server response or a rule blocking admin-ajax.php, not a confirmed Cloudflare API error. Check the WordPress/PHP error log.');
        }
        throw new Error(prefix+' (HTTP '+status+')'+(code?' ['+code+']':'')+': WordPress returned an error without a message. The failure is in the AJAX response path; Cloudflare itself has not been identified as the cause.');
    }
    function refreshNonce(){
        return request('hck_cf_refresh_nonce',{},false).then(function(result){
            var payload=null;
            try{payload=result.body?JSON.parse(result.body):null;}catch(parseError){}
            var data=payload&&payload.data?payload.data:{};
            if(!result.ok||!payload||payload.success!==true||typeof data.nonce!=='string'||!data.nonce){
                var message=data&&typeof data.message==='string'?data.message.trim():'';
                throw new Error('WordPress could not issue a fresh security nonce (HTTP '+result.status+'). '+(message?message+' ':'')+'Confirm that you are still logged in as an administrator and that a security plugin or firewall is not blocking admin-ajax.php.');
            }
            nonce=data.nonce;
            if(window.hckData)window.hckData.nonce=nonce;
            return nonce;
        });
    }
    function call(action,extra){
        return request(action,extra,nonce).then(function(result){
            var decoded=decodeResponse(action,result);
            if(!decoded.nonceRejected)return decoded.data;
            return refreshNonce().then(function(){
                return request(action,extra,nonce).then(function(retryResult){
                    var retried=decodeResponse(action,retryResult);
                    if(retried.nonceRejected){
                        throw new Error('WordPress rejected the request nonce again after a fresh nonce was issued. Your administrator session, page cache or a security/firewall rule may be interfering. No Cloudflare change was confirmed.');
                    }
                    return retried.data;
                });
            });
        });
    }
    function setResult(id,message,error){var el=$(id);if(el){el.textContent=message||'';el.style.color=error?'#b42318':'';}if(message&&typeof window.hcOpsToast==='function')window.hcOpsToast(message,error?'error':'success');}
    function busy(button,on){if(button){button.disabled=!!on;button.dataset.busy=on?'1':'0';}}
    function showLive(data){
        var state=data.state||{},worker=data.worker||{};
        if($('hckCfLiveState'))$('hckCfLiveState').textContent=String(state.status||'not started').replace(/_/g,' ');
        if($('hckCfLiveCurrent'))$('hckCfLiveCurrent').textContent=state.current||'—';
        if($('hckCfLiveSent'))$('hckCfLiveSent').textContent=Number(state.sent||0).toLocaleString();
        if($('hckCfLivePending'))$('hckCfLivePending').textContent=Number(data.pending_outbox||0).toLocaleString();
        var reads=!!data.reads_enabled;
        if($('hckCfLiveReadMode'))$('hckCfLiveReadMode').textContent=reads?'Cloudflare D1 pilot active':'MySQL';
        if($('hckCfReplicaMode'))$('hckCfReplicaMode').textContent=String(data.read_replication||'not verified');
        var route=data.last_read_route||{};
        if($('hckCfReadRoute'))$('hckCfReadRoute').textContent=route.served_by_primary?'Primary':(route.served_by_region||'Not tested');
        if($('hckCfLiveEnableReads'))$('hckCfLiveEnableReads').disabled=reads||String(state.status||'')!=='complete';
        if($('hckCfLiveDisableReads'))$('hckCfLiveDisableReads').disabled=!reads;
        if($('hckCfLiveRecordCount')&&worker.total_records!==undefined)$('hckCfLiveRecordCount').textContent='Cloudflare currently holds '+Number(worker.total_records||0).toLocaleString()+' live mirror records.';
    }
    function run(button,action,successText,id){
        if(!button||button.dataset.busy==='1')return;
        busy(button,true);setResult(id,'Working…',false);
        call(action).then(function(data){
            setResult(id,(data.message||successText||'Completed.')+(data.result&&data.result.entity?' · '+data.result.entity:'')+(data.result&&data.result.sent!==undefined?' · '+data.result.sent+' records sent':''),false);
            if(data.state){showLive({state:data.state});}
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult(id,e.message||'Request failed.',true);}).finally(function(){busy(button,false);});
    }
    var provision=$('hckCfProvision'),health=$('hckCfHealth');
    if(provision)provision.addEventListener('click',function(){
        busy(provision,true);setResult('hckCfProvisionResult','Verifying token and provisioning Cloudflare resources…',false);
        call('hck_cf_auto_provision').then(function(data){
            var details=data.details||{};
            var replicaNote=details.read_replication==='auto'
                ? ' D1 regional read replication: auto (verified).'
                : ' D1 replica mode not verified; primary reads remain available. '+(details.read_replication_warning||'Check D1 Write/Edit token permission and run provisioning again.');
            setResult('hckCfProvisionResult',data.message+' Worker: '+(details.worker_url||'deployed')+'.'+replicaNote,details.read_replication!=='auto');
            if($('hckCfLiveStart'))$('hckCfLiveStart').disabled=false;
            if($('hckCfLiveBatch'))$('hckCfLiveBatch').disabled=false;
            if($('hckCfLiveFlush'))$('hckCfLiveFlush').disabled=false;
            if($('hckCfLiveVerify'))$('hckCfLiveVerify').disabled=false;
            return call('hck_cf_live_status').then(showLive).catch(function(e){setResult('hckCfProvisionResult','Worker provisioned, but live D1 status failed: '+e.message,true);});
        }).catch(function(e){setResult('hckCfProvisionResult',e.message||'Provisioning failed.',true);}).finally(function(){busy(provision,false);});
    });
    if(health)health.addEventListener('click',function(){
        busy(health,true);setResult('hckCfProvisionResult','Running health checks…',false);
        call('hck_cf_health_check').then(function(data){setResult('hckCfProvisionResult',data.message||'Worker, D1, R2 and Queue checks passed.',false);}).catch(function(e){setResult('hckCfProvisionResult',e.message||'Health check failed.',true);}).finally(function(){busy(health,false);});
    });
    if($('hckCfLiveStart'))$('hckCfLiveStart').addEventListener('click',function(){run(this,'hck_cf_live_migrate_start','Shadow migration started.','hckCfLiveError');});
    if($('hckCfLiveBatch'))$('hckCfLiveBatch').addEventListener('click',function(){run(this,'hck_cf_live_migrate_batch','Migration batch completed.','hckCfLiveError');});
    if($('hckCfLiveFlush'))$('hckCfLiveFlush').addEventListener('click',function(){run(this,'hck_cf_live_flush','Outbox flushed.','hckCfLiveError');});
    if($('hckCfLiveEnableReads'))$('hckCfLiveEnableReads').addEventListener('click',function(){
        var button=this;
        if(!window.confirm('Enable Cloudflare D1 for agent transcript pages in HelpCenter and HCK? WordPress still checks ticket access first; reads fall back to MySQL when D1 is unavailable or the ticket has pending mirror writes.'))return;
        busy(button,true);setResult('hckCfLiveError','Checking migration parity before enabling D1 reads…',false);
        call('hck_cf_live_enable_reads').then(function(data){
            setResult('hckCfLiveError',data.message||'Cloudflare transcript reads enabled.',false);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Could not enable D1 reads.',true);}).finally(function(){busy(button,false);});
    });
    if($('hckCfLiveDisableReads'))$('hckCfLiveDisableReads').addEventListener('click',function(){
        var button=this;
        if(!window.confirm('Revert HelpCenter and HCK agent transcript reads to WordPress/MySQL?'))return;
        busy(button,true);setResult('hckCfLiveError','Reverting transcript reads to MySQL…',false);
        call('hck_cf_live_disable_reads').then(function(data){
            setResult('hckCfLiveError',data.message||'MySQL reads restored.',false);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Could not revert to MySQL.',true);}).finally(function(){busy(button,false);});
    });
    if($('hckCfLiveVerify'))$('hckCfLiveVerify').addEventListener('click',function(){
        busy(this,true);setResult('hckCfLiveError','Comparing per-type record counts and latest sample checksums…',false);
        call('hck_cf_live_verify').then(function(data){
            var result=data.result||{},rows=result.comparison||{},out=[];
            Object.keys(rows).forEach(function(k){var item=rows[k],countOK=!!item.count_matches,sampleOK=item.sample_matches===null||item.sample_matches===undefined||!!item.sample_matches;out.push(k+': MySQL '+item.mysql+' / D1 '+item.cloudflare+(countOK?' counts ✓':' count mismatch')+(sampleOK?' · sample ✓':' · sample mismatch'));});
            if($('hckCfLiveParity'))$('hckCfLiveParity').textContent=out.join(' · ')+' | Pending outbox: '+Number(result.pending_outbox||0);
            setResult('hckCfLiveError',data.message||'Verification complete.',!result.matches);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Parity verification failed.',true);}).finally(function(){busy(this,false);}.bind(this));
    });
    if(window.hckData&&nonce)call('hck_cf_live_status').then(showLive).catch(function(){});
})();
</script>
<?php endif; ?>
