<?php
/**
 * Regression checks for independent HelpCenter and HCK workload admission.
 * Run from the repository root with: php tests/test-v0175-independent-product-capacity.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$read = function($path) use ($root) {
    $value = file_get_contents($root . $path);
    if ($value === false) { fwrite(STDERR, "FAIL: could not read {$path}\n"); exit(1); }
    return $value;
};
$integration = $read('hck-ticket/hck-integration.php');
$live = $read('helpcenter/class-hc-live-support.php');
$ajax = $read('hck-ticket/hck-ajax.php');
$portal = $read('helpcenter/class-hc-agent-portal.php');
$hc_ajax = $read('helpcenter/class-hc-ajax.php');
$operations = $read('helpcenter/class-hc-operations-console.php');
$operations_ui = $read('helpcenter/admin/operations-console.php');
$agent_directory = $read('helpcenter/admin/agents.php');
$agent_manager = $read('helpcenter/admin/operations/agents-manager.php');
$team = $read('hck-ticket/admin/team.php');
function hc_v0175_check($ok, $label) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}
hc_v0175_check(
    strpos($integration, "function hck_get_agent_helpcenter_workload_count(") !== false
    && strpos($integration, "function hck_get_agent_ticket_workload_count(") !== false
    && strpos($integration, "function hck_get_agent_helpcenter_capacity(") !== false
    && strpos($integration, "function hck_get_agent_ticket_capacity(") !== false,
    'separate product-specific workload and capacity readers exist'
);
hc_v0175_check(
    strpos($integration, 'return hck_get_agent_ticket_workload_count($agent_id, $exclude_hck_ticket_id);') !== false
    && strpos($integration, 'return hck_get_agent_ticket_capacity($agent_id);') !== false,
    'legacy generic workload aliases are HCK-only and cannot combine HelpCenter work'
);
hc_v0175_check(
    strpos($integration, 'function hck_get_agent_shared_capacity($agent_id)') !== false
    && strpos($integration, 'return hck_get_agent_ticket_capacity($agent_id);') !== false
    && strpos($integration, 'return hck_sync_agent_ticket_capacity($agent_id, $capacity);') !== false,
    'legacy shared-capacity aliases cannot couple HelpCenter and HCK limits'
);
hc_v0175_check(
    strpos($integration, "'hc_ai_support_default_workload_capacity'") !== false
    && strpos($integration, 'HelpCenter capacity settings could not be verified') !== false
    && strpos($integration, "get_user_meta(\$agent_id, 'hck_agent_capacity', true)") !== false,
    'the configurable default belongs to HelpCenter while HCK keeps its own per-agent setting'
);
hc_v0175_check(
    strpos($live, 'hck_get_agent_helpcenter_workload_count') !== false
    && strpos($live, 'hck_get_agent_helpcenter_capacity') !== false
    && strpos($live, 'hck_get_agent_ticket_workload_count') === false,
    'HelpCenter automatic assignment checks only HelpCenter active conversations and capacity'
);
hc_v0175_check(
    strpos($integration, 'hck_get_agent_ticket_workload_count($agent_id)') !== false
    && strpos($integration, 'hck_get_agent_ticket_capacity($agent_id)') !== false,
    'HCK automatic assignment checks only HCK tickets and HCK capacity'
);
hc_v0175_check(
    strpos($ajax, 'hck_get_agent_ticket_workload_count(') !== false
    && strpos($ajax, 'hck_get_agent_ticket_capacity(') !== false
    && strpos($ajax, 'hck_get_agent_helpcenter_workload_count') === false,
    'HCK claim, reopen, reassignment and capacity checks stay inside HCK workload'
);
hc_v0175_check(
    strpos($portal, 'hck_get_agent_helpcenter_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_helpcenter_capacity($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_capacity($uid)') !== false,
    'agent self-profile reads both product workloads and both limits independently'
);
hc_v0175_check(
    strpos($operations, "'hc_workload_verified' => (bool)\$hc_workload_verified") !== false
    && strpos($operations, "'hck_workload_verified' => (bool)\$hck_workload_verified") !== false
    && strpos($operations, "'hc_capacity' => (int)\$hc_capacity") !== false
    && strpos($operations, "'hck_capacity' => (int)\$hck_capacity") !== false
    && strpos($operations, "'hc_spare_capacity_slots'") !== false
    && strpos($operations, "'hck_spare_capacity_slots'") !== false,
    'Operations snapshot returns separate product readiness, capacity and spare slots'
);
hc_v0175_check(
    strpos($operations_ui, 'HelpCenter active / capacity') !== false
    && strpos($operations_ui, 'HCK active / capacity') !== false
    && strpos($operations_ui, 'HelpCenter conversations') !== false
    && strpos($operations_ui, 'HCK tickets') !== false
    && strpos($operations_ui, 'a.hc_active') !== false
    && strpos($operations_ui, 'a.hck_active') !== false
    && strpos($operations_ui, "requiresCapacity=isHc?['queued','active','waiting_agent']") !== false
    && strpos($operations_ui, "['open','in_progress'].indexOf(ticket.status)") !== false,
    'Operations UI renders separate workload metrics and only applies capacity checks to actionable statuses'
);
hc_v0175_check(
    strpos($agent_directory, 'HelpCenter conversations') !== false
    && strpos($agent_directory, 'HCK tickets') !== false
    && strpos($agent_directory, 'helpcenter_capacity') !== false
    && strpos($agent_directory, 'hck_capacity') !== false
    && strpos($agent_directory, 'helpcenter_capacity_available') !== false
    && strpos($agent_directory, 'hck_capacity_available') !== false,
    'Support Agents directory displays separate product workloads and limits'
);
hc_v0175_check(
    strpos($agent_manager, 'Default HelpCenter conversation capacity') !== false
    && strpos($agent_manager, 'HCK tickets use their own separate limit') !== false
    && strpos($agent_manager, 'data-label="Product workload"') !== false,
    'Support Operations agent manager labels the editable default as HelpCenter-only'
);
hc_v0175_check(
    strpos($team, 'Active HCK workload / limit') !== false
    && strpos($team, 'HelpCenter live conversations use their own separate capacity') !== false
    && strpos($team, 'hck_get_agent_ticket_capacity') !== false,
    'HCK Team workspace displays HCK-only workload and explicitly describes separate HelpCenter capacity'
);
hc_v0175_check(
    strpos($integration, 'if ($saved && function_exists(\'hck_request_support_assignment_recovery\')) hck_request_support_assignment_recovery(2);') !== false,
    'saving either product capacity requests a deduplicated assignment recovery pass'
);
hc_v0175_check(
    strpos($hc_ajax, "'hc_ai_support_agent_capacity_json'") !== false
    && strpos($hc_ajax, "update_user_meta(\$capacity_agent_id, 'hck_agent_capacity'") === false,
    'saving HelpCenter capacity settings never copies values into the independent HCK per-agent capacity meta'
);
echo "All v0.1.75 independent product capacity regression checks passed.\n";
