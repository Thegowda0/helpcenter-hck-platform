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
hc_handoff_check(strpos($portal, 'data-tab="queue"') !== false && strpos($portal, 'elseif($tab===\'queue\')') !== false && strpos($portal, "t.status IN ('queued','pending_email') AND t.assigned_agent_id=0") !== false, 'queue endpoint returns only unassigned waiting conversations');
hc_handoff_check(strpos($portal, 'data-claim-id=') !== false && strpos($portal, 'claimQueueTicket(claim.dataset.claimId,claim)') !== false, 'queue cards provide a claim action');
hc_handoff_check(strpos($portal, 'HC_Live_Support::claim_queued_ticket($id,$uid)') !== false, 'agent claim endpoint delegates to the live-support assignment service');
hc_handoff_check(strpos($live, 'public static function claim_queued_ticket($ticket_id, $agent_id)') !== false, 'live-support exposes a guarded queued-conversation claim service');
hc_handoff_check(strpos($live, 'hck_acquire_agent_capacity_lock($agent_id, 3)') !== false && strpos($live, 'hck_get_agent_combined_workload_count') !== false, 'manual claim respects the shared HelpCenter and HCK capacity lock/workload');
hc_handoff_check(strpos($live, 'WHERE id=%d AND assigned_agent_id=0 AND status IN (\'queued\',\'pending_email\')') !== false, 'claim update is conditional so only one agent can win a queue race');
hc_handoff_check(strpos($live, 'self::agent_is_online($agent_id)') !== false, 'manual claim requires a fresh available-agent presence record');
hc_handoff_check(strpos($portal, 'if($state && class_exists(\\'HC_Live_Support\\')) {') !== false && strpos($portal, 'if($waiting_id) HC_Live_Support::dispatch_queue();') !== false, 'available-agent heartbeats retry missed queue dispatches without scanning an empty queue');
hc_handoff_check(strpos($ai, "var existing=msgs.querySelector('[data-hc-message-id=\"'+id+'\"]')") !== false, 'AI realtime handler deduplicates by persisted assistant message ID');
hc_handoff_check(strpos($ai, 'applyAiRealtimeMessage({id:assistantId,role:\'assistant\',content:answer,sources:') !== false, 'HTTP assistant response is reconciled through the same message-ID dedupe path');
hc_handoff_check(strpos($ai, 'if(existing){if(Array.isArray(m.sources)&&m.sources.length&&!existing.querySelector(\'.hc-ai-sources\'))') !== false, 'realtime-first assistant bubbles retain sources returned by the HTTP response');

echo "All human-handoff and AI duplicate-reply regression checks passed.\n";
