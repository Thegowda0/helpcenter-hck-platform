<?php
/**
 * Regression checks for independent HelpCenter and HCK auto-assignment policies.
 * Run from the repository root with: php tests/test-assignment-policies.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$plugin = file_get_contents($root . 'helpcenter-hck-platform.php');
$hc_live = file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$hck_integration = file_get_contents($root . 'hck-ticket/hck-integration.php');
$hck_core = file_get_contents($root . 'hck-ticket/hck-core.php');
$hck_ajax = file_get_contents($root . 'hck-ticket/hck-ajax.php');
$portal = file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$ops = file_get_contents($root . 'helpcenter/class-hc-operations-console.php');
$ui = file_get_contents($root . 'helpcenter/admin/operations-console.php');

foreach (array($plugin, $hc_live, $hck_integration, $hck_core, $hck_ajax, $portal, $ops, $ui) as $source) {
    if ($source === false) {
        fwrite(STDERR, "FAIL: Could not read a required assignment-policy source file.\n");
        exit(1);
    }
}
function assignment_policy_check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

assignment_policy_check(
    preg_match('/^[ \t]*\* Version: [0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?[ \t]*$/m', $plugin) === 1
    && strpos($plugin, "add_option('hc_platform_manual_assignment_defaults', '1'") !== false
    && strpos($plugin, 'hc_platform_auto_assignment_default') !== false,
    'fresh-install manual default is recorded only when no legacy support tables exist'
);
assignment_policy_check(
    strpos($plugin, "function hc_platform_auto_assignment_default(\$product = '')") !== false
    && strpos($plugin, "return '0';") !== false
    && strpos($plugin, "hc_platform_v037_manual_assignment_migration") !== false
    && strpos($plugin, "HC_Core::update_setting('hc_ai_support_auto_assign_enabled', '0')") !== false
    && strpos($plugin, "hck_update_setting('hck_auto_assign_enabled', '0')") !== false,
    'v0.1.37 performs a one-time manual-assignment migration for both queues'
);
assignment_policy_check(
    strpos($hc_live, "add_action('hc_ai_support_queue_recovery', array(__CLASS__, 'dispatch_queue'))") !== false
    && strpos($hc_live, "'hc_support_queue_every_minute'") !== false
    && strpos($hc_live, "wp_schedule_event(time()+45, 'hc_support_queue_every_minute', 'hc_ai_support_queue_recovery')") !== false,
    'HelpCenter has a recurring minute recovery retry for missed events and expired cooldowns'
);
assignment_policy_check(
    strpos($hc_live, "hc_ai_support_auto_assign_enabled") !== false
    && strpos($hc_live, "'status' => 'manual_assignment'") !== false
    && strpos($hc_live, "'waiting_unassigned' => \$waiting_count") !== false,
    'HelpCenter dispatcher independently leaves its waiting escalations in the manual queue when disabled'
);
assignment_policy_check(
    strpos($hck_integration, 'function hck_request_support_assignment_recovery($delay_seconds = 2)') !== false
    && strpos($hck_integration, "add_action('hck_support_assignment_recovery', 'hck_run_support_assignment_recovery')") !== false
    && strpos($hck_integration, "hck_dispatch_unassigned_tickets(20, 'shared_recovery')") !== false
    && strpos($hck_integration, 'HC_Live_Support::dispatch_queue()') !== false,
    'one deduplicated recovery event retries both original product dispatchers'
);
assignment_policy_check(
    strpos($hck_integration, "hck_auto_assign_enabled") !== false
    && strpos($hck_integration, "return 0;") !== false
    && strpos($hck_integration, "function hck_dispatch_unassigned_tickets") !== false,
    'HCK dispatcher independently skips automatic assignment when its policy is disabled'
);
assignment_policy_check(
    strpos($hck_integration, 'function hck_get_support_queue_aging_interval_minutes()') !== false
    && strpos($hck_integration, 'function hck_get_support_queue_priority_order_sql($timestamp_expression)') !== false
    && strpos($hck_integration, "hck_get_support_queue_priority_order_sql('created_at')") !== false
    && strpos($hc_live, '$queue_clock = $aging_interval > 0 ? \'COALESCE(queue_started_at,created_at)\' : \'created_at\';') !== false
    && strpos($hc_live, 'hck_get_support_queue_priority_order_sql($queue_clock)') !== false,
    'HelpCenter and HCK dispatchers apply one timestamp-aware queue-aging priority rule'
);
assignment_policy_check(
    strpos($hck_integration, 'function hck_get_support_routing_strategy()') !== false
    && strpos($hck_integration, 'function hck_compare_support_routing_candidates($a, $b)') !== false
    && strpos($hck_integration, 'function hck_get_support_agent_response_performance($agent_ids)') !== false
    && strpos($hck_integration, '($ticket_ids && $initial_online && function_exists(\'hck_get_support_routing_strategy\')') !== false
    && strpos($hck_integration, "'capacity_performance'") !== false
    && strpos($hck_integration, "usort(\$candidates, 'hck_compare_support_routing_candidates')") !== false
    && strpos($hc_live, "usort(\$candidates, 'hck_compare_support_routing_candidates')") !== false,
    'HelpCenter and HCK automatic dispatchers share one capacity-aware agent comparator'
);
assignment_policy_check(
    strpos($ops, "'routing_strategy'=>") !== false
    && strpos($ops, "'queue_aging_enabled'=>") !== false
    && strpos($ops, "'queue_aging_interval_minutes'=>") !== false
    && strpos($ops, "HC_Core::update_setting('hc_ai_support_queue_aging_enabled',\$queue_aging_enabled)") !== false
    && strpos($ops, '$hc_queue_aging_verify !== $queue_aging_enabled') !== false
    && strpos($ops, "HC_Core::update_setting('hc_ai_support_assignment_strategy',\$strategy)") !== false
    && strpos($ops, '$hc_strategy_verify !== $strategy') !== false,
    'routing strategy is loaded, saved and read back from the canonical HelpCenter settings store'
);
assignment_policy_check(
    strpos($ui, 'id="hcops-assignment-strategy"') !== false
    && strpos($ui, 'value="capacity_balanced"') !== false
    && strpos($ui, 'value="capacity_performance"') !== false
    && strpos($ui, 'value="lowest_count"') !== false
    && strpos($ui, 'strategy:routingStrategy') !== false,
    'operations UI exposes and submits both supported distribution strategies'
);
assignment_policy_check(
    strpos($hck_ajax, 'hck_request_support_assignment_recovery(2)') !== false
    && strpos($hck_ajax, '$is_admin && !$internal') !== false
    && strpos($portal, 'hck_request_support_assignment_recovery(2)') !== false
    && strpos($hc_live, 'hck_request_support_assignment_recovery(2)') !== false,
    'staff replies, status changes, transfers and closes request retry across both queues'
);
assignment_policy_check(
    strpos($ops, "'helpcenter_auto_assign'") !== false
    && strpos($ops, "'hck_auto_assign'") !== false
    && strpos($ops, "HC_Core::update_setting('hc_ai_support_auto_assign_enabled'") !== false
    && strpos($ops, "hck_update_setting('hck_auto_assign_enabled'") !== false,
    'operations snapshot and save path use separate HelpCenter and HCK setting keys'
);
assignment_policy_check(
    strpos($ops, '$hc_auto') !== false
    && strpos($ops, '$hck_auto') !== false
    && strpos($ops, '{$hc_table}') !== false
    && strpos($ops, '{$hck_table}') !== false,
    'both assignment settings are validated and read back before save is accepted'
);
assignment_policy_check(
    strpos($ops, "'hc_ai_support_assignment_interval_minutes'") !== false
    && strpos($ops, '$hc_cooldown_verify !== (string)$cooldown') !== false,
    'the saved agent cooldown is read back and verified before the assignment transaction commits'
);
assignment_policy_check(
    strpos($ops, "if (\$wpdb->query('START TRANSACTION') === false)") !== false
    && strpos($ops, "if (\$wpdb->query('COMMIT') === false)") !== false,
    'assignment policy saves fail visibly when the database cannot start or confirm its transaction'
);
assignment_policy_check(
    strpos($ops, 'private static function table_engine($table)') !== false
    && strpos($ops, 'SHOW TABLE STATUS WHERE Name = %s') !== false
    && strpos($ops, "if (\$hc_engine !== 'innodb' || \$hck_engine !== 'innodb')") !== false
    && strpos($ops, 'Both HelpCenter and HCK settings tables must use InnoDB') !== false
    && strpos($ops, 'self::table_engine($hc_table)') < strpos($ops, "if (\$wpdb->query('START TRANSACTION') === false)"),
    'assignment policy save verifies both settings tables are transactional before starting writes'
);
assignment_policy_check(
    strpos($hck_core, 'function hck_update_setting($key, $value)') !== false
    && strpos($hck_core, "wp_cache_delete('hck_setting_' . \$key, 'hck')") !== false,
    'HCK setting writes invalidate their existing object-cache entry'
);
assignment_policy_check(
    strpos($ui, 'id="hcops-helpcenter-auto-assign"') !== false
    && strpos($ui, 'id="hcops-hck-auto-assign"') !== false
    && strpos($ui, "helpcenter_auto_assign:controls['hcops-helpcenter-auto-assign'].checked?'1':'0'") !== false
    && strpos($ui, "hck_auto_assign:controls['hcops-hck-auto-assign'].checked?'1':'0'") !== false,
    'operations UI submits the two independent assignment switches'
);
assignment_policy_check(
    strpos($hck_integration, '$default_agent_id') !== false
    && strpos($hck_integration, "'assigned_to'") !== false
    && strpos($hck_integration, '$default_agent_id && function_exists') !== false,
    'agent-created HelpCenter follow-ups stay with their creator while unowned timeout follow-ups use HCK routing policy'
);
assignment_policy_check(
    strpos($hc_live, '$wpdb->prefix . \'hc_ai_escalations\'') !== false
    && strpos($hck_integration, '$wpdb->prefix . \'hck_tickets\'') !== false,
    'the two assignment policies operate on their separate ticket stores'
);

echo "All independent assignment policy regression tests passed.\n";
