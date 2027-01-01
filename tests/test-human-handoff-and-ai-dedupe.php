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
$admin_js_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/assets/js/live-support-admin.js';
$operations_admin_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/admin/operations-console.php';
$operations_class_file = __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-operations-console.php';

$operations_admin = file_get_contents($operations_admin_file);
$operations_class = file_get_contents($operations_class_file);
$portal = file_get_contents($portal_file);
$live = file_get_contents($live_file);
$ai = file_get_contents($ai_file);
$admin_js = file_get_contents($admin_js_file);
foreach (array('agent portal' => $portal, 'live support' => $live, 'AI assistant' => $ai, 'supervisor support JavaScript' => $admin_js, 'operations workspace' => $operations_admin, 'operations controller' => $operations_class) as $label => $source) {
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

hc_handoff_check(strpos($portal, 'data-tab="queue"') === false && strpos($portal, 'Unassigned Queue') === false, 'agent workspace no longer exposes an Unassigned Queue tab');
hc_handoff_check(strpos($portal, 'claimQueueTicket') === false && strpos($portal, 'data-claim-id=') === false, 'agent workspace no longer exposes manual queue-claim buttons');

hc_handoff_check(strpos($portal, 'HC_Live_Support::claim_queued_ticket($id,$uid)') !== false, 'agent claim endpoint delegates to the live-support assignment service');
hc_handoff_check(strpos($live, 'public static function claim_queued_ticket($ticket_id, $agent_id, $manual_claim = true)') !== false, 'live-support exposes a guarded queued-conversation claim service');

hc_handoff_check(strpos($live, 'self::claim_queued_ticket($ticket_id, $agent_id, false)') !== false, 'automatic dispatch delegates to the common transactional claim writer with automatic-assignment wording');
hc_handoff_check(strpos($live, 'if ($manual_claim) {') !== false && strpos($live, 'New support ticket assigned') !== false, 'manual and automatic assignment retain their distinct push-notification copy');
hc_handoff_check(strpos($live, 'private static function handoff_timeout_minutes()') !== false && strpos($live, 'hc_ai_support_handoff_timeout_minutes') !== false, 'human handoff timing is read from a bounded shared setting');
hc_handoff_check(strpos($live, 'self::handoff_timeout_minutes() * MINUTE_IN_SECONDS') !== false && strpos($live, "'wait_minutes' => \$wait_minutes") !== false && strpos($live, 'within %d minute%s') !== false, 'handoff scheduling, customer countdown and fallback copy use the configured timeout');
hc_handoff_check(strpos($live, '5*MINUTE_IN_SECONDS') === false && strpos($live, '5 * MINUTE_IN_SECONDS') === false, 'human handoff logic contains no remaining fixed five-minute timeout');
hc_handoff_check(strpos($live, "'wait_seconds_remaining'=>\$wait_remaining") !== false && strpos($live, "'queue_started_at'=>\$queue_start") !== false, 'reconnecting to an existing handoff returns the countdown from its original queue start');
hc_handoff_check(strpos($live, 'hck_acquire_agent_capacity_lock($agent_id, 3)') !== false && strpos($live, 'hck_get_agent_helpcenter_workload_count') !== false && strpos($live, 'hck_get_agent_helpcenter_capacity') !== false && strpos($live, 'hck_get_agent_ticket_workload_count') === false, 'manual live-support claim uses the shared concurrency lock with HelpCenter-only workload and capacity');
hc_handoff_check(strpos($live, "WHERE id=%d AND assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')") !== false, 'claim update accepts every waiting state and remains conditional so only one agent can win a queue race');
hc_handoff_check(strpos($live, 'self::agent_is_online($agent_id)') !== false, 'manual claim requires a fresh available-agent presence record');
hc_handoff_check(strpos($live, "get_users(array('capability' => 'hc_agent_portal_access'") !== false && strpos($live, "get_users(array('capability' => 'hc_manage_ai_escalations'") !== false, 'both agent portal capabilities are included in automatic assignment eligibility');
$claim_service_start = strpos($live, 'public static function claim_queued_ticket($ticket_id, $agent_id, $manual_claim = true)');
$claim_service = $claim_service_start === false ? '' : substr($live, $claim_service_start, 1400);
hc_handoff_check(strpos($claim_service, "array('queued', 'active', 'waiting_agent', 'waiting_customer', 'pending_email')") !== false, 'claim service accepts the same waiting states as the queue UI and assignment update');
hc_handoff_check(strpos($portal, 'public static function user_has_helpcenter_access(') !== false && strpos($portal, 'user_has_helpcenter_access(get_current_user_id(),false)') !== false, 'assignment eligibility mirrors the agent portal account-access rules through the common allow-list and capability policy');
hc_handoff_check(strpos($live, 'Attempt assignment immediately after the ticket transaction commits.') !== false && strpos($live, 'self::dispatch_queue();') !== false, 'new handoffs attempt assignment immediately without depending on WP-Cron');
hc_handoff_check(strpos($portal, '$waiting_id=$wpdb->get_var') !== false && strpos($portal, 'if($waiting_id) HC_Live_Support::dispatch_queue();') !== false, 'available-agent heartbeats retry missed queue dispatches without scanning an empty queue');
hc_handoff_check(
    strpos($portal, "if(\$state && isset(\$_POST['manual_toggle']))") !== false
    && strpos($portal, "hck_dispatch_unassigned_tickets(20, 'agent_manual_availability')") !== false
    && strpos($portal, "function_exists('hck_dispatch_unassigned_tickets')") !== false,
    'HCK automatic assignment runs on an explicitly requested Available transition, not on routine heartbeats'
);
$hck_integration = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-integration.php');
$hck_cron = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-cron.php');
hc_handoff_check($hck_integration !== false, 'HCK integration source is available for follow-up conversion checks');
hc_handoff_check(
    strpos($hck_integration, "in_array('hc_support_agent', (array) \$actor_user->roles, true)") !== false
    && strpos($hck_integration, "user_can(\$actor_user, 'hc_agent_portal_access')") !== false
    && strpos($hck_integration, 'if ((int)$hc->assigned_agent_id !== $actor_id && !user_can($actor_id,\'manage_options\') && !user_can($actor_id,\'hc_manage_ai_escalations\'))') !== false
    && substr_count($hck_integration, '!user_can($actor_id,\'manage_options\') && !user_can($actor_id,\'hc_manage_ai_escalations\')') >= 3
    && strpos($hck_integration, '$default_agent_id = in_array($mode, array(\'agent\', \'legacy\'), true)') !== false
    && strpos($hck_integration, 'hck_user_is_agent($actor_id)') !== false
    && strpos($hck_integration, 'hck_user_is_agent($legacy_agent_id)') !== false,
    'live follow-up conversion preserves Agent Desk access and the assigned-agent guard while only auto-assigning HCK-capable agents'
);
hc_handoff_check(strpos($portal, "post('hc_agent_live_convert',{conversation_id:id})") !== false && strpos($hck_integration, 'public static function agent_convert($hc_id, $actor_id)') !== false, 'Agent Desk follow-up button sends the conversation ID to the registered conversion service');
hc_handoff_check(strpos($hck_integration, 'HC_Live_Support::can_manage()') !== false && strpos($hck_integration, 'Only the assigned agent or a support supervisor can convert this live conversation.') !== false, 'supervisor conversion endpoint and service accept the same support-manager capability without removing ownership protection');
hc_handoff_check(strpos($hck_integration, 'function hck_dispatch_unassigned_tickets') !== false, 'HCK uses its own automatic ticket assignment dispatcher');
hc_handoff_check(strpos($hck_cron, "'hck_every_minute'") !== false && strpos($hck_cron, 'hck_auto_assign_unassigned_tickets') !== false, 'HCK has a scheduled recovery pass for unassigned tickets');
hc_handoff_check(strpos($live, "'hc_ai_support_queue_recovery'") !== false && strpos($live, "'hc_support_queue_every_minute'") !== false, 'HelpCenter retries unassigned work once per minute after missed events or expired cooldowns');
hc_handoff_check(strpos($hck_integration, 'hck_request_support_assignment_recovery') !== false && strpos($hck_integration, 'hck_run_support_assignment_recovery') !== false, 'shared recovery coordinates both product queues after workload changes');
hc_handoff_check(strpos($live, "GET_LOCK(%s,1)") !== false && strpos($live, "SELECT RELEASE_LOCK(%s)") !== false, 'queue dispatch uses a connection-scoped MySQL lock that is released even after exceptions');
hc_handoff_check(strpos($live, 'private static function assignment_snapshot()') !== false && strpos($live, "'assignable_agents'") !== false && strpos($live, "'capacity_blocked_agents'") !== false && strpos($live, '($capacity < 1 || $load >= PHP_INT_MAX || $load >= $capacity)') !== false && strpos($live, "(\$capacity < 1 || \$load >= PHP_INT_MAX) ? 'workload_unavailable'") !== false, 'assignment diagnostics fail closed when HelpCenter capacity is unavailable');
hc_handoff_check(strpos($live, 'catch (Throwable $dispatch_error)') !== false, 'a queue dispatch exception cannot turn a saved customer request into an HTTP 500');
hc_handoff_check(strpos($live, '\'assignment\' => $assignment') !== false, 'supervisor polling returns current assignment readiness diagnostics');
hc_handoff_check(strpos($admin_js, "payload && payload.data && payload.data.message") !== false && strpos($admin_js, "'Support server returned HTTP ' + response.status") !== false, 'supervisor AJAX errors expose the actual server message and HTTP status instead of a generic error');
hc_handoff_check(strpos($admin_js, "Claim ticket") === false && strpos($admin_js, "function claimSelected") === false, 'supervisor inbox does not attempt to claim work as the logged-in supervisor');
hc_handoff_check(strpos($admin_js, 'agents ready') !== false && strpos($admin_js, 'capacity') !== false, 'supervisor inbox displays assignment readiness and capacity blockers');
hc_handoff_check(strpos($operations_admin, 'data-ops-tab="configuration"') !== false && strpos($operations_admin, 'data-config-editor="r2"') !== false && strpos($operations_admin, 'data-config-editor="cloudflare"') !== false && strpos($operations_admin, 'data-config-editor="ai"') !== false && strpos($operations_admin, 'data-config-editor="ably"') !== false && strpos($operations_admin, 'R2 file storage') !== false && strpos($operations_admin, 'Cloudflare infrastructure') !== false && strpos($operations_admin, 'AI providers & retrieval') !== false && strpos($operations_admin, 'Ably realtime') !== false, 'command center groups R2, Cloudflare, AI/Pinecone and Ably under Configuration');
hc_handoff_check(strpos($operations_admin, 'hcops-handoff-timeout-minutes') !== false && strpos($operations_admin, 'hcops-default-capacity') !== false && strpos($operations_admin, 'hcops-cooldown-minutes') !== false, 'workload editor exposes handoff wait, default capacity and cooldown controls');
hc_handoff_check(strpos($operations_class, 'hc_ai_support_handoff_timeout_minutes') !== false && strpos($operations_class, 'hc_ai_support_default_workload_capacity') !== false, 'operations controller persists and returns the additional workload settings');
hc_handoff_check(strpos($ai, "var existing=msgs.querySelector('[data-hc-message-id=\"'+id+'\"]')") !== false, 'AI realtime handler deduplicates by persisted assistant message ID');
hc_handoff_check(strpos($ai, 'applyAiRealtimeMessage({id:assistantId,role:\'assistant\',content:answer,sources:') !== false, 'HTTP assistant response is reconciled through the same message-ID dedupe path');
hc_handoff_check(
    strpos($ai, "if(Array.isArray(m.sources)&&m.sources.length&&!existing.querySelector('.hc-ai-sources'))") !== false
    && strpos($ai, 'ensureSources(existing);') !== false
    && strpos($ai, "link.href=sourceUrl;link.textContent=item.title||'Help article'") !== false,
    'realtime-first assistant bubbles retain safe article sources returned by the HTTP response'
);

hc_handoff_check(strpos($ai, "hcRequestedTicketId=Math.max") !== false && strpos($ai, "hcRequestedTicketId=Math.max") < strpos($ai, "function hcInitialPageRestore"), 'explicit ticket deep links are resolved before the first chat restore');
hc_handoff_check(strpos($ai, "supportActiveViewKey=historyKey+'_active_view'") !== false && strpos($ai, "hcTabSet(supportActiveViewKey,'human')") !== false && strpos($ai, "hcTabSet(supportActiveViewKey,'ai')") !== false, 'refresh restoration preserves the selected human or AI conversation view');
hc_handoff_check(strpos($ai, "setTimeout(function(){openHumanTicket(requestedTicket);},450)") === false, 'ticket deep links do not race a second delayed ticket-open request');
hc_handoff_check(strpos($ai, 'function hcParseBubbleTime(value)') !== false && strpos($ai, 'function hcApplyChatGrouping()') !== false, 'AI and human transcripts share the timestamp and message-grouping renderer');
hc_handoff_check(strpos($ai, "previous.node.nextElementSibling===node") !== false && strpos($ai, 'delta<=300000') !== false && strpos($ai, 'delta>300000') !== false, 'same-sender messages group only when adjacent and within five minutes');
hc_handoff_check(strpos($ai, 'divider.textContent=hcFormatBubbleTime(item.raw)') !== false, 'long message gaps show the full timestamp in the reference-style divider');
hc_handoff_check(strpos($ai, 'function hcSetHumanTicketRoute(ticketId)') !== false && strpos($ai, "url.searchParams.set('hc_support_ticket',String(id))") !== false && strpos($ai, "window.history.replaceState") !== false, 'opening a human ticket writes a durable same-page refresh route');
hc_handoff_check(strpos($ai, 'hcSetHumanTicketRoute(ticketId);') !== false && strpos($ai, 'var savedTicketId=Number(hcRequestedTicketId)||Number(supportTicketId)||0;') !== false, 'opening and refreshing restore the exact selected human ticket before stored AI state');
hc_handoff_check(preg_match('/saveSupportContext\\(\\);\\s*if\\(currentTicket\\.id\\)hcSetHumanTicketRoute\\(currentTicket\\.id\\);/', $ai) === 1, 'a new AI-to-human escalation also records the ticket URL before refresh');
hc_handoff_check(strpos($ai, 'hcSetHumanTicketRoute(0);') !== false, 'closing the chat or switching to AI removes the human ticket route marker');
hc_handoff_check(strpos($ai, "node.classList.add('msg-row')") !== false && strpos($ai, "bubble.className='msg-bubble'") !== false && strpos($ai, "child.classList.add('msg-text')") !== false, 'message renderer uses the requested row, bubble and copyable text structure');
hc_handoff_check(
    strpos($ai, "senderLabel.className='hc-ai-sender-label '") !== false
    && strpos($ai, "if(!grouped){") !== false
    && strpos($ai, "senderIconName=item.type==='bot'?") !== false
    && strpos($ai, "item.type==='agent'?'fa-headset'") !== false
    && strpos($ai, "node.insertBefore(avatarNode") === false
    && strpos($ai, "bubbleNode.insertBefore(senderLabel,bubbleNode.firstChild)") !== false
    && strpos($ai, "node.insertBefore(senderLabel,bubbleNode)") === false
    && strpos($ai, "senderLabel.classList.add('is-uncopyable')") !== false
    && strpos($ai, "fragment.querySelectorAll('.hc-ai-sender-label.is-uncopyable')") !== false,
    'grouped rows place one configured sender label inside the bubble and keep Bot/agent labels out of copied text'
);
hc_handoff_check(strpos($ai, '#d9fdd3') !== false && strpos($ai, '#efeae2') !== false && strpos($ai, '#008069') !== false && strpos($ai, '#2563eb') !== false && strpos($ai, '#7c3aed') !== false, 'customer, AI and agent chat colours match the supplied reference design');
hc_handoff_check(strpos($ai, "time.className='msg-meta';time.textContent=''") !== false && strpos($ai, "time.className='hc-ai-support-time';time.textContent=m.created_at") === false, 'support timestamps are not stored as selectable text nodes');
hc_handoff_check(strpos($ai, ".msg-meta:after{content:attr(data-time)") !== false && strpos($ai, 'user-select:none;-webkit-user-select:none;pointer-events:none') !== false, 'timestamps render through CSS pseudo-elements and cannot be selected');
hc_handoff_check(strpos($ai, '#hc-ai-root #hc-ai-messages .msg-row.user .msg-bubble{background:#d9fdd3') !== false && strpos($ai, '#hc-ai-root #hc-ai-messages .msg-row.other .msg-bubble{background:#fff') !== false, 'visitor, AI and agent bubbles match the supplied green/white reference layout');
hc_handoff_check(
    strpos($ai, 'width:fit-content!important') !== false
    && strpos($ai, '.hc-ai-sender-label{') !== false
    && strpos($ai, '.avatar-spacer{display:none!important') !== false,
    'customer bot bubbles size to message content and no longer reserve an avatar lane'
);

echo "All human-handoff and AI duplicate-reply regression checks passed.\n";
