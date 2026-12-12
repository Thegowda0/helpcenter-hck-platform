<?php
/**
 * Regression checks for the additive Support Operations workspace.
 * Run from the repository root with: php tests/test-operations-console.php
 */

$root = __DIR__ . '/../helpcenter-hck-platform/';
$ops_file = $root . 'helpcenter/class-hc-operations-console.php';
$ui_file = $root . 'helpcenter/admin/operations-console.php';
$portal_file = $root . 'helpcenter/class-hc-agent-portal.php';
$live_file = $root . 'helpcenter/class-hc-live-support.php';
$ai_file = $root . 'helpcenter/class-hc-ai-platform.php';
$router_file = $root . 'helpcenter/helpcenter.php';
$hck_router_file = $root . 'hck-ticket/hck-loader.php';

$sources = array(
    'operations data service' => file_get_contents($ops_file),
    'operations workspace UI' => file_get_contents($ui_file),
    'agent portal' => file_get_contents($portal_file),
    'human support' => file_get_contents($live_file),
    'AI platform' => file_get_contents($ai_file),
    'HelpCenter router' => file_get_contents($router_file),
    'HCK router' => file_get_contents($hck_router_file),
);
foreach ($sources as $label => $source) {
    if ($source === false) {
        fwrite(STDERR, "FAIL: Could not read {$label} source.\n");
        exit(1);
    }
}

function hc_ops_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$ops = $sources['operations data service'];
$ui = $sources['operations workspace UI'];
$portal = $sources['agent portal'];
$live = $sources['human support'];
$ai = $sources['AI platform'];
$hc_router = $sources['HelpCenter router'];
$hck_router = $sources['HCK router'];

hc_ops_check(
    strpos($ops, '$wpdb->prefix . \'support_agent_availability_sessions\'') !== false
    && strpos($ops, 'SUM(GREATEST(0,TIMESTAMPDIFF(SECOND,GREATEST(started_at') !== false
    && strpos($ops, 'MAX(CASE WHEN ended_at IS NULL AND status=\'available\' THEN started_at') !== false,
    'agent available duration is based on the existing availability-session ledger'
);
hc_ops_check(
    strpos($portal, 'support_agent_availability_sessions') !== false
    && strpos($portal, 'private static function availability_totals($user_id)') !== false,
    'operations telemetry does not invent a replacement availability timer'
);
hc_ops_check(
    strpos($ops, 'AS current_available_seconds') !== false
    && strpos($ops, "'current_available_seconds'") !== false
    && strpos($ui, 'duration(a.current_available_seconds)') !== false,
    'agent status displays the current availability session duration, not the day total'
);
hc_ops_check(
    strpos($ops, "'unassigned_actionable'=>".'$hu_actionable+$tu') !== false
    && strpos($ui, 'data-kpi="unassigned_actionable"') !== false,
    'unassigned headline excludes customer-waiting records that do not need an agent action'
);
hc_ops_check(
    strpos($ops, 'FROM {$ht} t') !== false
    && strpos($ops, 'FROM {$tt}') !== false
    && strpos($ops, 'hc_ai_escalations') !== false
    && strpos($ops, 'hck_tickets') !== false,
    'HelpCenter escalations and HCK tickets remain separate source tables'
);
hc_ops_check(
    strpos($ops, 'COALESCE(t.queue_started_at,t.created_at)') !== false
    && strpos($ops, 'AS queue_wait_seconds') !== false
    && strpos($ops, 'AS assignment_age_seconds') !== false,
    'HelpCenter handoff queue wait and assigned duration use recorded timestamps'
);
hc_ops_check(
    strpos($ops, 'AS last_sender_type') !== false
    && strpos($ops, 'IN (\'visitor\',\'customer\',\'agent\')') !== false
    && strpos($ui, 'Agent reply pending') !== false
    && strpos($ui, 'Customer reply pending') !== false,
    'last-message sender drives distinct agent-response and customer-response timers'
);
hc_ops_check(
    strpos($ops, 'private static function chatbot_sessions()') !== false
    && strpos($ops, "WHERE status='active' AND updated_at >= %s") !== false
    && strpos($ops, '(10 * MINUTE_IN_SECONDS)') !== false
    && strpos($ui, 'updated within 10 minutes') !== false,
    'chatbot activity is clearly time-bounded and not presented as permanent live presence'
);
hc_ops_check(
    strpos($ops, 'private static function sla_breaches()') !== false
    && strpos($ops, 'FROM {$table}') !== false
    && strpos($ops, 'sla_first_responded_at IS NULL') !== false
    && strpos($ops, 'sla_resolution_due_at<%s') !== false
    && strpos($ops, 'LIMIT 100') !== false,
    'HCK SLA breach rows are queried independently of the capped recent ticket list'
);
hc_ops_check(
    strpos($ops, 'hc_waiting_escalations') !== false
    && strpos($ops, "'active_ai_chats'") !== false
    && strpos($ops, "'waiting_escalations'") !== false
    && strpos($ui, 'data-kpi="queue_total"') !== false
    && strpos($ui, 'data-kpi="overdue"') !== false,
    'operational snapshot returns the distinct queue, chatbot and SLA headline metrics'
);
hc_ops_check(
    strpos($ui, 'data-ops-tab="workload"') !== false
    && strpos($ui, 'data-ops-tab="sla"') !== false
    && strpos($ui, 'data-ops-tab="configuration"') !== false
    && strpos($ui, 'data-ops-tab="history"') !== false
    && strpos($ui, 'data-ops-tab="email"') !== false
    && strpos($ui, 'R2 file storage') !== false
    && strpos($ui, 'Cloudflare infrastructure') !== false
    && strpos($ui, 'AI providers & knowledge base') !== false
    && strpos($ui, 'Ably realtime configuration') !== false,
    'central workspace groups R2, Cloudflare, AI/Pinecone and Ably under Configuration'
);
hc_ops_check(
    strpos($ui, '/helpcenter/admin/human-support/#support-inbox') !== false
    && strpos($ui, '/helpcenter/admin/agents/') !== false
    && strpos($ui, '/ticket/admin/section/tickets/') !== false
    && strpos($ui, '/ticket/admin/section/agents-team/') !== false
    && strpos($ui, '/ticket/admin/section/sla/') !== false,
    'original HelpCenter and HCK workspaces remain linked and accessible'
);
hc_ops_check(
    strpos($ui, "include HC_ADMIN_PATH.'human-support.php'") !== false
    && strpos($ui, 'hc_settings_scope') === false
    && strpos($ui, "include HCK_ADMIN.'sla.php'") !== false,
    'existing HelpCenter and HCK settings/editor handlers are reused without a combined save form'
);
hc_ops_check(
    strpos($hc_router, 'support-operations-console') !== false
    && strpos($hc_router, 'human-support') !== false
    && strpos($hc_router, 'ai-platform') !== false
    && strpos($hc_router, 'web-push') !== false
    && strpos($hck_router, 'admin-tickets') !== false,
    'the original HelpCenter and HCK route dispatchers remain in place'
);
hc_ops_check(
    strpos($ui, 'Cooldown begins after an agent closes a HelpCenter human-support conversation') !== false
    && strpos($ui, 'hcops-helpcenter-auto-assign') !== false
    && strpos($ui, 'hcops-hck-auto-assign') !== false
    && strpos($ui, 'hcops-handoff-timeout-minutes') !== false
    && strpos($ui, 'hcops-default-capacity') !== false
    && strpos($ui, 'hcops-cooldown-minutes') !== false,
    'workload editor explains cooldown and exposes handoff and default-capacity controls'
);
hc_ops_check(
    strpos($ops, "status IN ('active','waiting_agent')") !== false
    && strpos($ops, "status IN ('open','in_progress')") !== false
    && strpos($ops, "status='awaiting_reply'") !== false,
    'dashboard keeps the established actionable-capacity status rules'
);

echo "All Support Operations dashboard regression checks passed.\n";
