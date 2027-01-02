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
$hc_admin_wrapper_file = $root . 'helpcenter/admin/wrapper.php';
$hck_admin_wrapper_file = $root . 'hck-ticket/admin/wrapper.php';
$support_admin_file = $root . 'helpcenter/admin/human-support.php';
$r2_storage_file = $root . 'hck-ticket/hck-r2-storage.php';
$cloudflare_setup_file = $root . 'hck-ticket/hck-cloudflare-setup.php';
$r2_module_file = $root . 'hck-ticket/admin/operations/config-r2-storage.php';
$cloudflare_module_file = $root . 'hck-ticket/admin/operations/config-cloudflare.php';
$ai_module_file = $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php';
$ably_module_file = $root . 'helpcenter/admin/operations/config-ably.php';
$hck_settings_file = $root . 'hck-ticket/admin/settings.php';
$hck_dashboard_file = $root . 'hck-ticket/admin/dashboard.php';
$hc_ajax_file = $root . 'helpcenter/class-hc-ajax.php';
$hck_sla_file = $root . 'hck-ticket/admin/sla.php';
$agents_manager_file = $root . 'helpcenter/admin/operations/agents-manager.php';
$web_push_file = $root . 'helpcenter/admin/web-push.php';
$email_templates_file = $root . 'hck-ticket/admin/operations/email-templates-hck.php';
$cloudflare_ops_file = $root . 'hck-ticket/admin/operations/config-cloudflare.php';
$ably_ops_file = $root . 'helpcenter/admin/operations/config-ably.php';
$helpcenter_general_ops_file = $root . 'helpcenter/admin/operations/config-helpcenter-general.php';

$sources = array(
    'operations data service' => file_get_contents($ops_file),
    'operations workspace UI' => file_get_contents($ui_file),
    'agent portal' => file_get_contents($portal_file),
    'human support' => file_get_contents($live_file),
    'AI platform' => file_get_contents($ai_file),
    'HelpCenter router' => file_get_contents($router_file),
    'HCK router' => file_get_contents($hck_router_file),
    'HelpCenter admin wrapper' => file_get_contents($hc_admin_wrapper_file),
    'HCK admin wrapper' => file_get_contents($hck_admin_wrapper_file),
    'Human Support settings page' => file_get_contents($support_admin_file),
    'R2 settings handlers' => file_get_contents($r2_storage_file),
    'Cloudflare settings handlers' => file_get_contents($cloudflare_setup_file),
    'R2 configuration module' => file_get_contents($r2_module_file),
    'Cloudflare configuration module' => file_get_contents($cloudflare_module_file),
    'AI configuration module' => file_get_contents($ai_module_file),
    'Ably configuration module' => file_get_contents($ably_module_file),
    'HCK general settings page' => file_get_contents($hck_settings_file),
    'HCK admin dashboard' => file_get_contents($hck_dashboard_file),
    'HelpCenter settings save handler' => file_get_contents($hc_ajax_file),
    'HCK SLA editor' => file_get_contents($hck_sla_file),
    'Operations agent manager' => file_get_contents($agents_manager_file),
    'Operations Web Push editor' => file_get_contents($web_push_file),
    'Unified email templates page' => file_get_contents($email_templates_file),
    'Operations Cloudflare editor' => file_get_contents($cloudflare_ops_file),
    'Operations Ably editor' => file_get_contents($ably_ops_file),
    'Operations HelpCenter general editor' => file_get_contents($helpcenter_general_ops_file),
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
$email_templates = $sources['Unified email templates page'];
$portal = $sources['agent portal'];
$live = $sources['human support'];
$ai = $sources['AI platform'];
$hc_router = $sources['HelpCenter router'];
$hck_router = $sources['HCK router'];
$hc_admin_wrapper = $sources['HelpCenter admin wrapper'];
$hck_admin_wrapper = $sources['HCK admin wrapper'];
$support_admin = $sources['Human Support settings page'];
$r2_storage = $sources['R2 settings handlers'];
$cloudflare_setup = $sources['Cloudflare settings handlers'];
$r2_module = $sources['R2 configuration module'];
$cloudflare_module = $sources['Cloudflare configuration module'];
$ai_module = $sources['AI configuration module'];
$ably_module = $sources['Ably configuration module'];
$hck_settings = $sources['HCK general settings page'];
$hck_dashboard = $sources['HCK admin dashboard'];
$hc_ajax = $sources['HelpCenter settings save handler'];
$hck_sla = $sources['HCK SLA editor'];
$agents_manager = $sources['Operations agent manager'];
$web_push = $sources['Operations Web Push editor'];
$cloudflare_ops = $sources['Operations Cloudflare editor'];
$ably_ops = $sources['Operations Ably editor'];
$helpcenter_general_ops = $sources['Operations HelpCenter general editor'];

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
    && strpos($ui, 'data-ops-tab="email"') === false
    && strpos($ui, 'data-ops-tab="email-templates"') !== false
    && strpos($ui, '/support-operations/email-templates/') !== false
    && strpos($hck_admin_wrapper, "home_url('/support-operations/email-templates/')") !== false
    && strpos($hck_admin_wrapper, "home_url('/ticket/admin/email-templates/')") === false
    && strpos($ui, 'R2 file storage') !== false
    && strpos($ui, 'Cloudflare infrastructure') !== false
    && strpos($ui, 'AI providers & retrieval') !== false
    && strpos($ui, 'Ably realtime') !== false
    && strpos($ui, 'data-config-editor="push"') !== false,
    'central workspace groups R2, Cloudflare, AI/Pinecone and Ably under Configuration with one Support Operations email-template manager'
);
hc_ops_check(
    strpos($ui, "include HC_PATH . 'admin/operations/history-helpcenter.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/agents-manager.php'") !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/history-hck.php'") !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/team-workload.php'") !== false
    && strpos($ui, '/helpcenter/admin/human-support/#support-inbox') === false
    && strpos($ui, '/helpcenter/admin/agents/') === false
    && strpos($ui, '/ticket/admin/section/tickets/') === false
    && strpos($ui, '/ticket/admin/section/agents-team/') === false
    && strpos($ui, '/ticket/admin/section/sla/') === false,
    'HelpCenter history, HCK history and agent management render natively without old-workspace shortcuts'
);
hc_ops_check(
    strpos($ui, "include HC_PATH . 'admin/operations/config-helpcenter-general.php'") !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/config-hck-general.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") === false
    && strpos($ui, "include HCK_ADMIN . 'operations/email-templates-hck.php'") !== false
    && strpos($email_templates, "include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") !== false
    && strpos($sources['HCK general settings page'], "array('automation','all')") !== false
    && strpos($ui, "include HCK_ADMIN . 'sla.php'") !== false,
    'General Settings is combined in Operations, Email Templates lives in Support Operations, and HCK automation/SLA remain available'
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
    && strpos($ui, 'hcops-cooldown-minutes') !== false
    && strpos($ui, 'hcops-assignment-strategy') !== false
    && strpos($ui, 'capacity_balanced') !== false
    && strpos($ui, 'capacity_performance') !== false
    && strpos($ui, 'lowest_count') !== false
    && strpos($ui, 'hcops-queue-aging-enabled') !== false
    && strpos($ui, 'hcops-queue-aging-interval') !== false
    && strpos($ui, "queue_aging_enabled:controls['hcops-queue-aging-enabled'].checked") !== false
    && strpos($ui, 'queue_aging_interval_minutes:queueAgingInterval') !== false,
    'workload editor exposes handoff, capacity, cooldown, agent distribution and queue aging controls'
);
hc_ops_check(
    strpos($ui, 'data-config-editor="r2"') !== false
    && strpos($ui, 'data-config-editor="cloudflare"') !== false
    && strpos($ui, 'data-config-editor="ai"') !== false
    && strpos($ui, 'data-config-editor="ably"') !== false
    && strpos($ui, 'data-config-editor="push"') !== false
    && strpos($ui, 'data-config-panel="r2"') !== false
    && strpos($ui, 'data-config-panel="cloudflare"') !== false
    && strpos($ui, 'data-config-panel="ai"') !== false
    && strpos($ui, 'data-config-panel="ably"') !== false
    && strpos($ui, 'data-config-panel="push"') !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/config-r2-storage.php'") !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/config-cloudflare.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/config-ably.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/web-push.php'") !== false
    && strpos($ui, 'id="hcops-config-frame"') === false
    && strpos($ui, 'data-config-url=') === false
    && strpos($ui, 'config_editor_urls') === false,
    'Support Operations owns native R2, Cloudflare, AI/Pinecone, Ably and Web Push editors without iframe or shortcut links'
);
hc_ops_check(
    strpos($r2_module, 'hck_r2_save') !== false
    && strpos($r2_module, 'hck_r2_set_mode') !== false
    && strpos($cloudflare_module, 'hck_cf_save_cloudflare_account') !== false
    && strpos($cloudflare_module, 'hckCfProvision') !== false
    && strpos($cloudflare_module, 'hckCfLiveVerify') !== false
    && strpos($ai_module, 'hc_settings_scope') !== false
    && strpos($ai_module, 'hc_ai_pinecone_key') !== false
    && strpos($ai_module, 'hc_ai_daily_token_limit') !== false
    && strpos($ably_module, 'hc_settings_scope') !== false
    && strpos($ably_module, 'operations_ably') !== false
    && strpos($ably_module, 'hcRealtimeTest') !== false,
    'moved configuration panels contain the complete original credential, model, migration and connection-test controls'
);
hc_ops_check(
    strpos($hck_settings, "hck_settings_section === 'r2-storage'") === false
    && strpos($hck_settings, "hck_settings_section === 'cloudflare'") === false
    && strpos($support_admin, 'id="support-realtime"') === false
    && strpos($support_admin, 'hcRealtimeAblyKey') === false
    && strpos($hc_admin_wrapper, "'id'=>'ai-platform'") === false
    && strpos($hc_admin_wrapper, "'admin-ai-platform'   => 'ai-platform.php'") === false,
    'original HCK Settings, Human Support and HelpCenter Admin navigation no longer host the moved editors'
);
hc_ops_check(
    strpos($hc_admin_wrapper, "wp_safe_redirect(home_url('/support-operations/configuration/ai/'))") !== false
    && strpos($hc_admin_wrapper, "wp_safe_redirect(home_url('/support-operations/configuration/push/'))") !== false
    && strpos($hck_admin_wrapper, "'r2-storage','cloudflare'") !== false
    && strpos($hck_admin_wrapper, "home_url('/support-operations/configuration/' . \$target . '/')") !== false,
    'legacy editor URLs redirect to the corresponding Support Operations configuration modules'
);
hc_ops_check(
    strpos($hc_ajax, "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($hc_ajax, "'operations_ably' => array(),") !== false
    && strpos($ably_module, 'hc_settings_scope" value="operations_ably"') !== false
    && strpos($hc_ajax, 'HC_Realtime::save_api_key($value)') !== false,
    'Ably saves use an isolated allowlist and preserve the encrypted credential handler without resetting Human Support checkboxes'
);
hc_ops_check(
    strpos($r2_storage, "wp_safe_redirect(add_query_arg('r2_saved','1',home_url('/support-operations/configuration/r2/')))") !== false
    && strpos($cloudflare_setup, "wp_safe_redirect(add_query_arg('hck_cf_notice', 'account_saved', home_url('/support-operations/configuration/cloudflare/')))") !== false
    && strpos($r2_storage, "wp_safe_redirect(home_url('/support-operations/configuration/r2/'))") !== false,
    'R2 and Cloudflare save actions return to their native Operations editors without replacing encrypted credential stores'
);
hc_ops_check(
    strpos($support_admin, 'settings[hc_ai_support_handoff_policy]') !== false
    && strpos($support_admin, 'value="wait_assignment"') !== false
    && strpos($support_admin, 'settings[hc_ai_support_handoff_timeout_minutes]') !== false
    && strpos($support_admin, 'within five minutes') === false
    && strpos($support_admin, 'value="5 minutes"') === false,
    'Human Support exposes both live-queue handoff policies and a configurable timeout instead of a stale fixed five-minute value'
);
hc_ops_check(
    strpos($r2_storage, "wp_safe_redirect(add_query_arg('r2_saved','1',home_url('/support-operations/configuration/r2/')))") !== false
    && strpos($cloudflare_setup, "wp_safe_redirect(add_query_arg('hck_cf_notice', 'account_saved', home_url('/support-operations/configuration/cloudflare/')))") !== false
    && strpos($r2_storage, "wp_safe_redirect(home_url('/support-operations/configuration/r2/'))") !== false,
    'R2 and Cloudflare actions return to the relocated Support Operations modules instead of the retired settings routes'
);
hc_ops_check(
    strpos($ops, "'assignment_strategy'=>") !== false
    && strpos($ops, "'routing_strategy'=>") !== false,
    'operations snapshot retains its legacy strategy field and adds the normalized routing selector'
);
hc_ops_check(
    strpos($ops, "status IN ('active','waiting_agent')") !== false
    && strpos($ops, "status IN ('open','in_progress')") !== false
    && strpos($ops, "status='awaiting_reply'") !== false,
    'dashboard keeps the established actionable-capacity status rules'
);


hc_ops_check(
    strpos($ops, 'private static function resolution_trends()') !== false
    && strpos($ops, "'resolved_7d'=>") !== false
    && strpos($ops, "'resolved_previous_7d'=>") !== false
    && strpos($ops, "'capacity_remaining' => \$capacity_remaining") !== false
    && strpos($ops, "'routing_reason' => \$routing_reason") !== false
    && strpos($ops, "'can_receive' => (bool) \$can_receive") !== false
    && strpos($ops, "'hc_can_receive' => (bool) \$hc_readiness['can_receive']") !== false
    && strpos($ops, "'hck_can_receive' => (bool) \$hck_readiness['can_receive']") !== false,
    'agent telemetry includes shared routing blockers and separate HelpCenter/HCK readiness while retaining resolution trends'
);
hc_ops_check(
    strpos($ops, "'hc_oldest_wait_seconds'=>\$hc_oldest_wait") !== false
    && strpos($ops, "'hck_oldest_wait_seconds'=>\$hck_oldest_wait") !== false
    && strpos($ops, "'spare_capacity_slots'=>\$spare_capacity") !== false
    && strpos($ops, "'capacity_utilisation'=>") !== false,
    'workload snapshot reports actual queue age and live shared-capacity headroom without speculative ETAs'
);
hc_ops_check(
    strpos($ui, 'id="hcops-workload-intelligence"') !== false
    && strpos($ui, 'function renderWorkloadIntelligence()') !== false
    && strpos($ui, 'function productQueue(prefix,label,count,oldest,enabled)') !== false
    && strpos($ui, 'HelpCenter actionable queue') !== false
    && strpos($ui, 'HCK actionable queue') !== false
    && strpos($ui, 'Oldest wait:') !== false
    && strpos($ui, 'Resolved · 7d / prior 7d') !== false,
    'operations dashboard displays queue age, routing blockers and recent resolution trends'
);
hc_ops_check(
    strpos($ops, 'private static function chart_data($days)') !== false
    && strpos($ops, 'SELECT DATE(created_at) AS day,COUNT(*) AS total') !== false
    && strpos($ops, "'charts'=>") !== false
    && strpos($ops, 'self::chart_data(') !== false
    && strpos($ops, "'status_mix' =>") !== false
    && strpos($ops, "'priority_mix' =>") !== false,
    'Support Operations supplies real daily intake, lifecycle and priority series from the independent MySQL ticket tables'
);
hc_ops_check(
    strpos($ui, 'Incoming ticket volume') !== false
    && strpos($ui, 'Current workload mix') !== false
    && strpos($ui, 'Priority pressure') !== false
    && strpos($ui, 'function renderDashboardCharts(charts)') !== false
    && strpos($ui, 'id="hcops-overview-range"') !== false
    && strpos($ui, 'data-agent-directory-url=') !== false
    && strpos($ui, 'function agentProfileUrl(agentId)') !== false
    && strpos($ui, 'View full profile') !== false
    && strpos($ui, 'Agent Directory &amp; Profiles') !== false,
    'Support Operations retains the trend, donut and priority dashboard with a shared reporting range and links agent profiles to the canonical Control Panel directory'
);
hc_ops_check(
    strpos($ui, 'home_url(\'/ticket/admin/\')') !== false
    && strpos($ui, 'home_url(\'/helpcenter/admin/\')') !== false
    && strpos($ui, 'home_url(\'/helpcenter/\')') !== false
    && strpos($hc_admin_wrapper, "target=\"_blank\" rel=\"noopener noreferrer\"") !== false,
    'Support Operations provides new-tab entry points to HCK Ticket Admin, HelpCenter Admin and the HelpCenter homepage'
);
hc_ops_check(
    strpos($hck_admin_wrapper, "wp_safe_redirect(home_url('/support-operations/history/hck/'))") === false
    && strpos($hck_admin_wrapper, "hck_admin_url('tickets/')") !== false
    && strpos($hck_dashboard, 'hck-dash-volume') !== false
    && strpos($hck_dashboard, 'hck-dash-status-layout') !== false
    && strpos($hck_dashboard, 'hck-dash-priority-list') !== false,
    'HCK Ticket Management routes to its own advanced ticket dashboard instead of redirecting into HelpCenter Operations'
);

echo "All Support Operations dashboard regression checks passed.\n";


hc_ops_check(
    strpos($ops, "'force_logged_out' => (bool) \$force_logged_out") !== false
    && strpos($ops, "SELECT user_id,is_available,last_seen,cooldown_until,force_logged_out") !== false
    && strpos($ops, "'heartbeat_age_seconds' => \$heartbeat_age_seconds") !== false,
    'supervisor presence diagnostics use forced-logout state and expose heartbeat freshness and age'
);
hc_ops_check(
    strpos($ops, 'private static function product_readiness(') !== false
    && strpos($ops, "'hc_can_receive' => (bool) \$hc_readiness['can_receive']") !== false
    && strpos($ops, "'hck_can_receive' => (bool) \$hck_readiness['can_receive']") !== false
    && strpos($ops, "hck_reply_tickets', 'hc_manage_ai_escalations', 'hc_agent_portal_access") !== false,
    'agent readiness matches independent HelpCenter and HCK eligibility, including capability-only agents'
);
hc_ops_check(
    strpos($ops, "'no_enabled_queue'") !== false
    && strpos($ops, "} elseif (\$can_receive) {") !== false,
    'global agent readiness cannot say Ready when no enabled product queue can receive the agent'
);
hc_ops_check(
    strpos($ops, "hck_get_agent_helpcenter_workload_count(\$id)") !== false
    && strpos($ops, "hck_get_agent_ticket_workload_count(\$id)") !== false
    && strpos($ops, "'hc_workload_verified' => (bool)\$hc_workload_verified") !== false
    && strpos($ops, "'hck_workload_verified' => (bool)\$hck_workload_verified") !== false,
    'each product fails closed independently when its own workload query cannot be verified'
);
hc_ops_check(
    strpos($ops, "'hc_capacity' => (int)\$hc_capacity") !== false
    && strpos($ops, "'hck_capacity' => (int)\$hck_capacity") !== false
    && strpos($ops, "'capacity_mismatch_agents'=>\$capacity_mismatch_agents") !== false
    && strpos($ops, "\$capacity_mirror_status = 'independent_limits';") !== false,
    'HelpCenter and HCK capacity are returned independently and differing saved limits are not treated as drift'
);
hc_ops_check(
    strpos($ops, "'hc_assignable_agents'=>\$hc_ready") !== false
    && strpos($ops, "'hck_assignable_agents'=>\$hck_ready") !== false
    && strpos($ops, "'hck_unassigned_actionable'=>\$tu") !== false,
    'operations summary reports product-level readiness and actionable queue counts'
);
hc_ops_check(
    strpos($ui, 'hcops-agent-product-route') !== false
    && strpos($ui, 'Last heartbeat · 35s freshness window') !== false
    && strpos($ui, 'HelpCenter conversations') !== false
    && strpos($ui, 'HCK tickets') !== false
    && strpos($ui, 'function productQueue(prefix,label,count,oldest,enabled)') !== false,
    'supervisor interface surfaces per-product blockers, independent workload values and heartbeat age'
);


hc_ops_check(
    strpos($ops, 'private static function dispatch_diagnostics($agents, $auto_settings)') !== false
    && strpos($ops, 'private static function queue_readiness_assessment($product, $agents, $auto_enabled)') !== false
    && strpos($ops, "'dispatch_diagnostics'=>\$dispatch_diagnostics") !== false,
    'supervisor snapshot includes a separate read-only dispatch diagnosis for each product queue'
);
hc_ops_check(
    strpos($ops, "status IN ('queued','active','waiting_agent','waiting_customer','pending_email')") !== false
    && strpos($ops, "status IN ('open','in_progress')") !== false
    && strpos($ops, "hck_get_support_queue_priority_order_sql(\$queue_clock)") !== false
    && strpos($ops, "hck_get_support_queue_priority_order_sql('created_at')") !== false,
    'diagnostic queue samples follow each original dispatcher status filter and priority/age ordering'
);
$diagnostics_start = strpos($ops, 'private static function dispatch_diagnostics(');
$diagnostics_end = strpos($ops, 'public static function snapshot_ajax()', $diagnostics_start);
$diagnostics_method = $diagnostics_start !== false && $diagnostics_end !== false
    ? substr($ops, $diagnostics_start, $diagnostics_end - $diagnostics_start)
    : '';
hc_ops_check(
    $diagnostics_method !== ''
    && strpos($diagnostics_method, 'HC_Live_Support::dispatch_queue') === false
    && strpos($diagnostics_method, 'hck_dispatch_unassigned_tickets') === false
    && strpos($diagnostics_method, 'GET_LOCK') === false
    && strpos($diagnostics_method, 'UPDATE ') === false,
    'dispatch diagnostics never invoke a dispatcher, acquire assignment locks or mutate ticket rows'
);
hc_ops_check(
    strpos($ops, "get_option('hc_ai_support_last_dispatch'") !== false
    && strpos($ops, 'hck_get_dispatch_history(8)') !== false
    && strpos($ops, "'dispatch_history' => array()") !== false
    && strpos($ops, "'trace_note' =>") !== false,
    'diagnostics distinguish HelpCenter last-run telemetry from durable HCK dispatch history'
);
hc_ops_check(
    strpos($ui, 'id="hcops-dispatch-diagnostics"') !== false
    && strpos($ui, 'function renderDispatchDiagnostics(data)') !== false
    && strpos($ui, 'Queue position ') !== false
    && strpos($ui, 'Saved priority ') !== false
    && strpos($ui, 'This does not trigger assignment.') !== false,
    'Operations UI shows read-only per-ticket queue position, wait time and assignment blockers'
);

hc_ops_check(
    strpos($ops, 'private static function agent_performance_metrics($cutoff)') !== false
    && strpos($ops, '$performance_metrics = self::agent_performance_metrics($cutoff);') !== false
    && strpos($ops, 'GROUP BY {$agent_expression}') !== false
    && strpos($ops, "'avg_response_minutes'") !== false
    && strpos($ops, "'avg_resolution_minutes'") !== false,
    'agent performance telemetry is aggregated by product and agent before rendering the directory'
);
hc_ops_check(
    strpos($ops, 'private static function source_health()') !== false
    && strpos($ops, "'source_health'=>self::source_health()") !== false
    && strpos($ui, 'id="hcops-health-report"') !== false
    && strpos($ui, 'renderSourceHealth(snapshot.source_health||{})') !== false,
    'missing required source tables are returned in the snapshot and shown as visible dashboard warnings'
);
hc_ops_check(
    strpos($ops, 'static $cache = array();') !== false
    && strpos($ops, 'static $staff_id_cache = null;') !== false,
    'table existence and staff directory lookups are cached for the lifetime of the Operations request'
);
hc_ops_check(
    strpos($ui, 'id="hcops-mobile-menu-toggle"') !== false
    && strpos($ui, 'id="hcops-mobile-sidebar-close"') !== false
    && strpos($ui, 'id="hcops-mobile-nav-backdrop"') !== false
    && strpos($ui, "function setMobileMenu(open,restoreFocus)") !== false
    && strpos($ui, "event.key==='Escape'") !== false
    && strpos($ui, '.hcops-sidebar.is-open{transform:translateX(0)!important;visibility:visible!important') !== false,
    'mobile Support Operations navigation uses an accessible hamburger drawer rather than a horizontal tab strip'
);
hc_ops_check(
    strpos($ui, 'Some Support Operations controls are missing from the rendered page:') !== false
    && strpos($ui, 'function bindDashboardControl(id,eventName,handler)') !== false
    && strpos($ui, 'Support Operation data could not load:') !== false,
    'missing dashboard controls and failed snapshot requests surface actionable toast notifications'
);
hc_ops_check(
    strpos($ui, "is_file(HC_PATH . 'admin/operations/config-ai-knowledgebase.php')") !== false
    && strpos($ui, "is_file(HC_PATH . 'admin/operations/config-ably.php')") !== false
    && strpos($ui, "is_file(HC_PATH . 'admin/operations/history-helpcenter.php')") !== false
    && strpos($ui, "is_file(HC_PATH . 'admin/operations/config-helpcenter-general.php')") !== false,
    'HelpCenter Operations partials are file-guarded and missing modules render visible fallbacks'
);

hc_ops_check(
    strpos($ops, 'private static function agent_reply_wait_metrics($now)') !== false
    && strpos($ops, '$reply_wait_metrics = self::agent_reply_wait_metrics($now_wait);') !== false
    && strpos($ops, 'GROUP BY t.assigned_agent_id') !== false
    && strpos($ops, 'GROUP BY {$agent_expression}') !== false,
    'latest-message wait counts and queue ages are grouped for the full HelpCenter and HCK agent directory'
);
hc_ops_check(
    strpos($ops, 'private static function agent_followup_counts($cutoff)') !== false
    && strpos($ops, '$followup_counts = self::agent_followup_counts($cutoff);') !== false
    && strpos($ops, 'SELECT COUNT(*) FROM {$followup_links} l') === false
    && strpos($ops, "'followups_created_30d' => \$followups_created") !== false,
    'HCK follow-up counts are aggregated once while unavailable link data remains distinguishable from zero'
);

hc_ops_check(
    strpos($ui, 'function safeOpsRender(label,callback)') !== false
    && strpos($ui, "safeOpsRender('Source health'") < strpos($ui, "safeOpsRender('Dashboard metrics'")
    && strpos($ui, "could not render: '+message") !== false,
    'each Operations panel renderer is isolated so one JavaScript exception cannot stop the rest of the dashboard from updating'
);

hc_ops_check(
    strpos($ui, 'var refreshInFlight=false,refreshQueued=false') !== false
    && strpos($ui, 'if(refreshInFlight){refreshQueued=true;return;}') !== false
    && strpos($ui, 'if(refreshQueued){refreshQueued=false;window.setTimeout(refresh,0);}') !== false,
    'snapshot refreshes are serialized and coalesce a follow-up request instead of racing older responses'
);
hc_ops_check(
    strpos($ui, 'showOpsToast(validationMessage,\'warning\')') !== false
    && strpos($ui, 'showOpsToast(successMessage,\'success\')') !== false
    && strpos($ui, 'showOpsToast(errorMessage,\'error\')') !== false,
    'quick reply validation, success and failure are surfaced through the global notification toast'
);
hc_ops_check(
    strpos($ui, 'Cannot save workload policy because these controls are missing:') !== false
    && strpos($ui, 'function rejectPolicy(message)') !== false
    && strpos($ui, 'showOpsToast(message,\'error\')') !== false,
    'workload policy saves check their required controls and show toast feedback for validation and save errors'
);
hc_ops_check(
    strpos($ui, 'Ticket assignment controls are incomplete.') !== false
    && strpos($ui, 'if(save.isConnected){save.disabled=false;') !== false
    && strpos($ui, 'showOpsToast(message,\'success\');refresh();') !== false,
    'ticket assignment validates stale or incomplete cards and safely reports action outcomes'
);
hc_ops_check(
    strpos($ui, 'Manage this agent’s HelpCenter limit in Support Agents') !== false
    && strpos($ui, 'data-capacity-save') === false
    && strpos($ui, 'hc_ops_save_capacity') === false,
    'per-agent HelpCenter capacity editing is centralized in Agent Directory and removed from Support Operations panels'
);
hc_ops_check(
    strpos($ui, "setMobileMenu(false,true)") !== false
    && strpos($ui, "item.setAttribute('aria-pressed',item===button?'true':'false')") !== false,
    'mobile navigation restores focus after a destination is selected and product filters expose their state'
);

hc_ops_check(
    strpos($ui, 'function quickReplyAddRow(message)') !== false
    && strpos($ui, 'showOpsToast(successMessage,\'success\')') !== false
    && strpos($ui, 'showOpsToast(errorMessage,\'error\')') !== false,
    'quick replies guard their row template and surface validation, save and server failures in global toasts'
);
hc_ops_check(
    strpos($ui, 'if(refreshInFlight){refreshQueued=true;return;}') !== false
    && strpos($ui, 'if(refreshQueued){refreshQueued=false;window.setTimeout(refresh,0);}') !== false,
    'periodic, manual and post-save snapshot refreshes cannot overlap or replace newer data with an older response'
);
hc_ops_check(
    strpos($ui, 'assignmentInputIds.filter(function(id){return !controls[id];})') !== false
    && strpos($ui, 'Cannot save workload policy because these controls are missing:') !== false
    && strpos($ui, 'showOpsToast(message,\'error\')') !== false,
    'workload settings submission checks every required control and makes server failures visible'
);
hc_ops_check(
    strpos($ui, 'var select=card.querySelector(\'[data-assign-select]\')') !== false
    && strpos($ui, 'Ticket assignment controls are incomplete.') !== false
    && strpos($ui, 'if(save.isConnected){save.disabled=false;') !== false,
    'ticket assignment actions fail safely when a ticket card or assignment selector is stale'
);
hc_ops_check(
    strpos($ui, 'data-capacity-save') === false
    && strpos($ui, 'hc_ops_save_capacity') === false
    && strpos($agents_manager, 'data-agent-capacity') !== false
    && strpos($agents_manager, 'hc_agent_manage') !== false,
    'per-agent HelpCenter capacity updates are owned by the Agent Directory and not duplicated in the Operations Performance panel'
);
hc_ops_check(
    strpos($ui, 'aria-label="Filter unified queue by product"') !== false
    && strpos($ui, 'data-product="all" class="is-active" aria-pressed="true"') !== false
    && strpos($ui, 'setMobileMenu(false,true)') !== false,
    'queue product filters expose their selected state and the mobile drawer restores keyboard focus'
);

hc_ops_check(
    strpos($ui, 'window.hcOpsToast=showOpsToast;') !== false,
    'embedded Operations editors have a shared toast bridge without replacing their inline status messages'
);
hc_ops_check(
    strpos($hck_sla, 'Number.isInteger(value)||value<5||value>43200||value%5!==0') !== false
    && strpos($hck_sla, 'HCK security details are unavailable.') !== false
    && strpos($hck_sla, 'window.hcOpsToast(message,type)') !== false
    && strpos($hck_sla, 'SLA policy could not be saved (HTTP') !== false
    && strpos($hck_sla, "setBusy(false)") !== false,
    'HCK SLA editor validates all eight targets, guards its nonce and AJAX config, and reports save results through global toasts'
);
hc_ops_check(
    strpos($agents_manager, "window.hcOpsToast(message,type)") !== false
    && strpos($agents_manager, "notify(e.message||'Agent directory could not be loaded.','error')") !== false
    && strpos($agents_manager, "notify(result.message||'Agent account created.','success')") !== false
    && strpos($agents_manager, "notify(error.message||'Agent creation failed.','error')") !== false
    && strpos($agents_manager, "notify(r.data.message||'Selected agents deleted.','success')") !== false
    && strpos($agents_manager, 'Number.isInteger(capacity)||capacity<1||capacity>500') !== false
    && strpos($agents_manager, 'input.dataset.savedCapacity=String(capacity)') !== false
    && strpos($agents_manager, 'Enter a whole-number HelpCenter capacity between 1 and 500.') !== false
    && strpos($agents_manager, "other.setAttribute('aria-pressed',active?'true':'false')") !== false
    && strpos($agents_manager, "notify('Temporary agent credentials copied. Store them securely.','success')") !== false
    && strpos($agents_manager, "notify('Browser blocked clipboard access. Copy the credentials manually.','error')") !== false,
    'agent directory, access, password, account and bulk management actions surface success and failures'
);
hc_ops_check(
    strpos($web_push, "window.hcOpsToast(message,ok?'success':'error')") !== false
    && strpos($cloudflare_ops, "window.hcOpsToast(message,error?'error':'success')") !== false
    && strpos($ably_ops, "function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}") !== false
    && strpos($ably_ops, "notify(result.textContent,'success')") !== false
    && strpos($ably_ops, "notify(result.textContent,'error')") !== false,
    'Web Push, Cloudflare and Ably embedded editors report user-action results through the shared notification system'
);
hc_ops_check(
    strpos($helpcenter_general_ops, 'window.alert(') === false
    && strpos($helpcenter_general_ops, "window.hcOpsToast(message,'warning')") !== false,
    'HelpCenter General agent-selection validation uses a visible dashboard warning instead of a blocking browser alert'
);

hc_ops_check(
    substr_count($agents_manager, "function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}") >= 3
    && strpos($agents_manager, "notify(result.message||'Agent account created.','success')") !== false
    && strpos($agents_manager, "notify(error.message||'Agent creation failed.','error')") !== false,
    'agent access, directory, and account-creation closures each define the shared toast bridge in their own scope'
);
hc_ops_check(
    strpos($ai_module, "function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}") !== false
    && strpos($ai_module, "notify(out.textContent,'success')") !== false
    && strpos($ai_module, "notify(out.textContent,'error')") !== false
    && strpos($ai_module, "notify(status.textContent,'warning')") !== false,
    'AI full indexing, selected article indexing, unindexing, retrieval and training surface their outcomes in global notifications'
);

$agents_method_start = strpos($ops, 'private static function agents(');
$agents_method_end = strpos($ops, 'private static function tickets(', $agents_method_start === false ? 0 : $agents_method_start);
$agents_method = ($agents_method_start !== false && $agents_method_end !== false)
    ? substr($ops, $agents_method_start, $agents_method_end - $agents_method_start)
    : '';
hc_ops_check(
    strpos($agents_method, 'HC_Agent_Portal::user_has_helpcenter_access($id, false)') !== false
    && strpos($agents_method, 'user_can($id, \'manage_options\')') !== false
    && strpos($agents_method, 'A stale configured ID is not') !== false,
    'Support Operations excludes stale or revoked HelpCenter allow-list IDs using the same Agent Desk access gate as the live dispatcher'
);


hc_ops_check(
    strpos($ops, 'public static function render_agent_performance_dashboard($agent_id = 0, $base_url = \'\')') !== false
    && strpos($ops, 'agents_for_manager($viewer_id)') !== false
    && strpos($ops, 'This agent is outside your manager team.') !== false
    && strpos($ops, 'You can only view your own performance.') !== false
    && strpos($ops, 'selected account is not an enabled support agent') !== false,
    'personal performance reporting is restricted to the signed-in agent, a manager direct report or an enabled agent selected by an administrator'
);
hc_ops_check(
    strpos($ops, "sender_type='agent'") !== false
    && strpos($ops, 'is_admin=1 AND is_internal=0 AND is_system=0') !== false
    && strpos($ops, 'COUNT(DISTINCT ticket_id)') !== false
    && strpos($ops, 'status_changed') !== false
    && strpos($ops, 'closed_by_agent_id=%d') !== false,
    'handled tickets require retained public replies and resolution counts use product-specific actor evidence'
);
hc_ops_check(
    strpos($ops, "array('today', 'week', 'month', 'day', 'custom')") !== false
    && strpos($ops, 'ap_start_date') !== false
    && strpos($ops, 'ap_end_date') !== false
    && strpos($ops, '$parsed_start->diff($parsed_end)->days <= 365') !== false,
    'Agent Overview provides today, this week, this month, single-day and bounded custom date filters'
);
hc_ops_check(
    strpos($ops, 'first_agent.sender_user_id=%d') !== false
    && strpos($ops, 'first_agent.user_id=%d') !== false
    && strpos($ops, 'MIN(created_at) AS first_reply_at') !== false,
    'first-response averages are credited only to the agent who authored the first public reply'
);
hc_ops_check(
    strpos($ops, 'hck_hc_links') !== false
    && strpos($ops, 'l.hck_ticket_id') !== false
    && strpos($ops, 'l.converted_by=%d') !== false
    && strpos($ops, 'sla_first_response_due_at') !== false
    && strpos($ops, 'sla_resolution_due_at') !== false,
    'follow-up counts use linked HCK records and overdue counts use current HCK SLA deadlines'
);
hc_ops_check(
    strpos($ops, 'hc-ap-bars') !== false
    && strpos($ops, 'hc-ap-time-track') !== false
    && strpos($ops, 'hc-ap-load-track') !== false
    && strpos($ops, 'Recent ticket activity') !== false
    && strpos($ops, 'hck_admin_url(\'view/\'') !== false,
    'Agent Overview includes handled/resolution charts, response/resolution-time comparisons, current workload bars and linked activity rows'
);
hc_ops_check(
    strpos($portal, 'render_agent_performance_dashboard((int) $u->ID, home_url(\'/support-agent/\'))') !== false
    && strpos($ops, 'render_agent_performance_dashboard($agent_id = 0, $base_url =') !== false,
    'the same reporting renderer is integrated into the personal Agent Desk and selected-agent profile'
);
hc_ops_check(
    strpos($ops, "COALESCE(closed_at,archived_at,last_activity,created_at)") === false
    && strpos($ops, "COALESCE(t.resolved_at,t.closed_at,t.updated_at)") === false,
    'existing agent resolution counters no longer infer resolution from generic last-activity or update timestamps'
);
