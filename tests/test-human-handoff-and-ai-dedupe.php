<?php
/**
 * Regression checks for human-support queue visibility/claiming and AI
 * message rendering across HTTP and realtime delivery.
 *
 * Run from the repository root with:
 * php tests/test-human-handoff-and-ai-dedupe.php
 */
$portal_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php';
$live_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-live-support.php';
$ai_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ai.php';

$portal = file_get_contents($portal_file);
$live = file_get_contents($live_file);
$ai = file_get_contents($ai_file);
foreach (array('agent portal' => $portal, 'live support' => $live, 'AI assistant' => $ai) as $label => $source) {
    if ($source === false) {
        fwrite(STDERR, "FAIL: Could not read {$label} source.\n");
        exit(1);
    }
}

function hc_handoff_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

hc_handoff_check(strpos($portal, 'data-tab="queue"') !== false, 'agent workspace exposes an Unassigned Queue tab');
hc_handoff_check(strpos($portal, 'data-tab="queue"') !== false && strpos($portal, 'elseif($tab===\'queue\')') !== false && strpos($portal, "t.status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND t.assigned_agent_id=0") !== false, 'queue endpoint returns all unassigned live waiting states');
hc_handoff_check(strpos($portal, 'data-claim-id=') !== false && strpos($portal, 'claimQueueTicket(claim.dataset.claimId,claim)') !== false, 'queue cards provide a claim action');
hc_handoff_check(strpos($portal, 'HC_Live_Support::claim_queued_ticket($id,$uid)') !== false, 'agent claim endpoint delegates to the live-support assignment service');
hc_handoff_check(strpos($live, 'public static function claim_queued_ticket($ticket_id, $agent_id)') !== false, 'live-support exposes a guarded queued-conversation claim service');
hc_handoff_check(strpos($live, 'hck_acquire_agent_capacity_lock($agent_id, 3)') !== false && strpos($live, 'hck_get_agent_combined_workload_count') !== false, 'manual claim respects the shared HelpCenter and HCK capacity lock/workload');
hc_handoff_check(strpos($live, "WHERE id=%d AND assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')") !== false, 'claim update accepts every waiting state and remains conditional so only one agent can win a queue race');
hc_handoff_check(strpos($live, 'self::agent_is_online($agent_id)') !== false, 'manual claim requires a fresh available-agent presence record');
hc_handoff_check(strpos($live, "get_users(array('capability' => 'hc_agent_portal_access'") !== false && strpos($live, "get_users(array('capability' => 'hc_manage_ai_escalations'") !== false, 'both agent portal capabilities are included in automatic assignment eligibility');
$claim_service_start = strpos($live, 'public static function claim_queued_ticket($ticket_id, $agent_id)');
$claim_service = $claim_service_start === false ? '' : substr($live, $claim_service_start, 1400);
hc_handoff_check(strpos($claim_service, "array('queued', 'active', 'waiting_agent', 'waiting_customer', 'pending_email')") !== false, 'claim service accepts the same waiting states as the queue UI and assignment update');
hc_handoff_check(strpos($portal, 'user_can($u,\'hc_agent_portal_access\')') !== false && strpos($portal, 'user_can($u,\'hc_manage_ai_escalations\')') !== false, 'assignment eligibility mirrors the agent portal account-access rules');
hc_handoff_check(strpos($live, 'Attempt assignment immediately after the ticket transaction commits.') !== false && strpos($live, 'self::dispatch_queue();') !== false, 'new handoffs attempt assignment immediately without depending on WP-Cron');
hc_handoff_check(strpos($portal, '$waiting_id=$wpdb->get_var') !== false && strpos($portal, 'if($waiting_id) HC_Live_Support::dispatch_queue();') !== false, 'available-agent heartbeats retry missed queue dispatches without scanning an empty queue');
hc_handoff_check(strpos($ai, "var existing=msgs.querySelector('[data-hc-message-id=\"'+id+'\"]')") !== false, 'AI realtime handler deduplicates by persisted assistant message ID');
hc_handoff_check(strpos($ai, 'applyAiRealtimeMessage({id:assistantId,role:\'assistant\',content:answer,sources:') !== false, 'HTTP assistant response is reconciled through the same message-ID dedupe path');
hc_handoff_check(strpos($ai, 'if(existing){if(Array.isArray(m.sources)&&m.sources.length&&!existing.querySelector(\'.hc-ai-sources\'))') !== false, 'realtime-first assistant bubbles retain sources returned by the HTTP response');

echo "All human-handoff and AI duplicate-reply regression checks passed.\n";
