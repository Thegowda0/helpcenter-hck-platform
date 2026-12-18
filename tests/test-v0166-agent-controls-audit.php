<?php
/**
 * current release Support Agent control and request lifecycle audit.
 * Run: php tests/test-v0166-agent-controls-audit.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$live = (string) file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$hck_ajax = (string) file_get_contents($root . 'hck-ticket/hck-ajax.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0166_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0166_check(
    strpos($portal, '$can_assign=($is_assigned || $is_supervisor) && !in_array($ticket->status,array(\'closed\',\'archived\',\'converted\'),true);') !== false
    && substr_count($portal, "'can_assign'=>\$can_assign") === 2,
    'ticket detail returns server-derived assignment permission on initial and incremental loads'
);

$script = '';
if (preg_match_all('/<script\b[^>]*>([\s\S]*?)<\/script>/i', $portal, $matches)) {
    foreach ($matches[1] as $candidate) {
        if (strpos($candidate, 'const $=s=>document.querySelector') !== false) { $script = $candidate; break; }
    }
}
hc_v0166_check(
    $script !== ''
    && strpos($script, 'function setAssignmentControlsEnabled(enabled)') !== false
    && strpos($script, 'setAssignmentControlsEnabled(false)') !== false
    && strpos($script, 'setAssignmentControlsEnabled(canAssign)') !== false
    && strpos($script, "['assignAgent','assignAgentSearch','hcAssignmentPickerToggle','assignTicket']") !== false,
    'assignment picker, search, select and commit button follow the server permission after loading'
);

hc_v0166_check(
    strpos($script, 'const postFormData=async(form,nonceKind=') !== false
    && strpos($script, "postFormData(entry.formData,'hck'") !== false
    && strpos($script, "postFormData(fd,'agent'") !== false
    && strpos($script, 'await refreshPortalNonces();return postFormData(form,nonceKind,false,options);') !== false,
    'multipart HCK replies and staged HelpCenter replies retry once after refreshing stale nonces'
);

hc_v0166_check(
    strpos($live, "wp_ajax_hc_ai_escalation_stage_upload") !== false
    && strpos($live, "wp_ajax_hc_ai_escalation_cancel_staged") !== false
    && strpos($live, "wp_ajax_hc_ai_escalation_send_staged") !== false
    && strpos($hck_ajax, "wp_ajax_hck_admin_reply") !== false,
    'attachment stage, cancel, staged-send and HCK reply endpoints are registered'
);

hc_v0166_check(
    strpos($script, 'isNonceFailure(r,xhr.responseText)') !== false
    && strpos($script, 'uploadOne(file,true,uploadId,attempt)') !== false
    && strpos($script, "fd.append('client_upload_id',uploadId)") !== false
    && strpos($script, 'xhr.upload.onprogress=e=>{if(e.lengthComputable&&run===agentUploadSequence)') !== false
    && strpos($script, 'if(run!==agentUploadSequence||!agentUploading)return;') !== false
    && strpos($script, 'agentUploadSequence++') !== false
    && strpos($script, 'cancelAgentUpload.onclick=()=>{agentUploadSequence++;') !== false,
    'file uploads retain progress, reuse the same request ID after one nonce refresh, and do not restart after cancellation'
);

hc_v0166_check(
    strpos($script, 'hc_agent_realtime_relay') === false
    && strpos($script, 'publishAgentLiveMessage') === false
    && strpos($script, 'publishHckAgentMessage') === false
    && strpos($script, 'entry.requireRealtime') === false,
    'obsolete pre-save realtime code cannot block a database-first public reply'
);

hc_v0166_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and runtime updater version match current release'
);


$claim_start = strpos($portal, 'public static function claim()');
$claim_end = $claim_start === false ? false : strpos($portal, 'private static function send_json_success_fast', $claim_start);
$claim = ($claim_start !== false && $claim_end !== false) ? substr($portal, $claim_start, $claim_end - $claim_start) : '';
$claim_update = strpos($claim, "SET assigned_agent_id=%d,assigned_agent_name=%s,status='active'");
$claim_message = strpos($claim, 'HC_Live_Support::insert_message(');
$claim_commit = strpos($claim, "\$wpdb->query('COMMIT')");
hc_v0166_check(
    $claim !== ''
    && strpos($claim, "\$wpdb->query('START TRANSACTION')") !== false
    && $claim_update !== false
    && $claim_message !== false
    && strpos($claim, "'not_required',false,false") !== false
    && strpos($claim, "\$wpdb->query('ROLLBACK')") !== false
    && $claim_commit !== false
    && $claim_update < $claim_message
    && $claim_message < $claim_commit
    && strpos($claim, 'last_message_id=GREATEST(last_message_id,%d)') !== false,
    'reopening a closed ticket and writing its system audit message use one checked transaction'
);

hc_v0166_check(
    strpos($script, "claimButton.disabled=true;claimButton.dataset.canClaim='0';try{let r=await post('hc_agent_claim'") !== false
    && strpos($script, "catch(error){if(Number(activeSupportTicketId())===ticketId)await openTicket(ticketId,false);}") !== false
    && strpos($script, "finally{if(claimButton.isConnected&&Number(claimButton.dataset.ticketId)===ticketId)") !== false
    && strpos($script, "if(json.success===false)reportAgentApiFailure(action,json)") !== false
    && strpos($script, "reportAgentRequestFailure(action,requestError)") !== false
    && strpos($script, "await openTicket(ticketId,false)") !== false,
    'HelpCenter claim/reopen action disables during submission, catches failures and reloads authoritative ticket state'
);

$queue_claim_start = strpos($live, 'public static function claim_queued_ticket(');
$queue_claim_end = $queue_claim_start === false ? false : strpos($live, 'private static function auto_assign_waiting_tickets', $queue_claim_start);
$queue_claim = ($queue_claim_start !== false && $queue_claim_end !== false) ? substr($live, $queue_claim_start, $queue_claim_end - $queue_claim_start) : '';
$queue_update = strpos($queue_claim, 'SET assigned_agent_id=%d,assigned_agent_name=%s,status=CASE');
$queue_insert = strpos($queue_claim, 'self::insert_message(');
$queue_commit = strpos($queue_claim, "\$wpdb->query('COMMIT')");
hc_v0166_check(
    $queue_claim !== ''
    && strpos($queue_claim, "\$wpdb->query('START TRANSACTION')") !== false
    && strpos($queue_claim, 'FOR UPDATE') !== false
    && $queue_update !== false
    && $queue_insert !== false
    && strpos($queue_claim, "'not_required',") !== false
    && strpos($queue_claim, "false,\n            false") !== false
    && strpos($queue_claim, "\$wpdb->query('ROLLBACK')") !== false
    && $queue_commit !== false
    && $queue_update < $queue_insert
    && $queue_insert < $queue_commit
    && strpos($queue_claim, 'last_message_id=GREATEST(last_message_id,%d)') !== false
    && strrpos($queue_claim, 'hck_release_agent_capacity_lock($agent_id)') > $queue_commit,
    'unassigned queue claim, audit message and ticket cursor commit together while the shared capacity lock is held'
);

$auto_assign_start = strpos($live, 'private static function assign_available_agent(');
$auto_assign_end = $auto_assign_start === false ? false : strpos($live, 'public static function dispatch_queue', $auto_assign_start);
$auto_assign = ($auto_assign_start !== false && $auto_assign_end !== false) ? substr($live, $auto_assign_start, $auto_assign_end - $auto_assign_start) : '';
hc_v0166_check(
    $auto_assign !== ''
    && strpos($auto_assign, 'self::claim_queued_ticket($ticket_id, $agent_id, false)') !== false
    && strpos($auto_assign, 'self::insert_message(') === false
    && strpos($auto_assign, 'SET assigned_agent_id=%d') === false
    && strpos($live, 'if ($manual_claim) {') !== false
    && strpos($live, 'New support ticket assigned') !== false
    && strpos($live, 'has been assigned to your legacy email follow-up ticket.') !== false,
    'automatic dispatch delegates to the same atomic assignment writer while retaining automatic assignment message and push wording'
);
echo "All current release Support Agent audit checks passed.\n";
