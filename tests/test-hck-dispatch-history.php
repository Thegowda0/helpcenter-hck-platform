<?php
/**
 * Regression checks for durable HCK dispatch observability and failure recovery.
 * Run from the repository root with: php tests/test-hck-dispatch-history.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$paths = array(
    'history' => $root . 'hck-ticket/hck-dispatch-history.php',
    'integration' => $root . 'hck-ticket/hck-integration.php',
    'loader' => $root . 'hck-ticket/hck-loader.php',
    'ajax' => $root . 'hck-ticket/hck-ajax.php',
    'cron' => $root . 'hck-ticket/hck-cron.php',
    'operations' => $root . 'helpcenter/class-hc-operations-console.php',
    'operations_ui' => $root . 'helpcenter/admin/operations-console.php',
    'plugin' => $root . 'helpcenter-hck-platform.php',
);
$source = array();
foreach ($paths as $key => $file) {
    $source[$key] = file_get_contents($file);
    if ($source[$key] === false) {
        fwrite(STDERR, "FAIL: Could not read {$key} source.\n");
        exit(1);
    }
}
function hck_history_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$history = $source['history'];
$integration = $source['integration'];
$loader = $source['loader'];
$ajax = $source['ajax'];
$cron = $source['cron'];
$operations = $source['operations'];
$ui = $source['operations_ui'];
$plugin = $source['plugin'];

hck_history_check(
    strpos($history, 'function hck_dispatch_history_install()') !== false
    && strpos($history, 'CREATE TABLE {$table}') !== false
    && strpos($history, 'hck_dispatch_history_db_version') !== false
    && strpos($history, 'dbDelta(') !== false,
    'HCK dispatch history has an independently versioned dbDelta schema installer'
);
hck_history_check(
    strpos($history, 'trigger_name varchar(40)') !== false
    && strpos($history, 'outcome varchar(48)') !== false
    && strpos($history, 'lock_conflicts int(10) unsigned') !== false
    && strpos($history, 'conditional_write_conflicts int(10) unsigned') !== false
    && strpos($history, 'database_write_errors int(10) unsigned') !== false
    && strpos($history, 'KEY started_at (started_at)') !== false,
    'history table persists trigger, outcome, contention and conditional-write telemetry'
);
$format_line_start = strpos($history, '$formats = array(');
$format_line_end = $format_line_start !== false ? strpos($history, ';', $format_line_start) : false;
$format_line = ($format_line_start !== false && $format_line_end !== false)
    ? substr($history, $format_line_start, $format_line_end - $format_line_start)
    : '';
hck_history_check(
    $format_line !== ''
    && substr_count($format_line, "'%d'") === 15
    && substr_count($format_line, "'%s'") === 6,
    'HCK dispatch history insert format count matches every persisted column'
);
hck_history_check(
    strpos($history, 'function hck_record_dispatch_run($run)') !== false
    && strpos($history, 'wp_json_encode($details)') !== false
    && strpos($history, "'details_json' => \$details_json") !== false
    && strpos($history, 'function hck_get_dispatch_history($limit = 10)') !== false,
    'run writer and bounded history reader persist only structured operational detail'
);
hck_history_check(
    strpos($history, 'function hck_dispatch_history_retention_days()') !== false
    && strpos($history, 'max(7, min(365') !== false
    && strpos($history, 'function hck_prune_dispatch_history()') !== false
    && strpos($history, "add_action('hck_dispatch_history_prune'") !== false,
    'dispatch history has a bounded retention window and scheduled cleanup'
);
hck_history_check(
    strpos($loader, "'hck-integration.php'") !== false
    && strpos($loader, "'hck-dispatch-history.php'") !== false
    && strpos($loader, "'hck-r2-storage.php'") !== false
    && strpos($loader, "'hck-integration.php'") < strpos($loader, "'hck-dispatch-history.php'")
    && strpos($loader, "'hck-dispatch-history.php'") < strpos($loader, "'hck-r2-storage.php'"),
    'history helpers load after the HCK dispatcher and before runtime hooks execute'
);

$dispatcher_start = strpos($integration, 'function hck_dispatch_unassigned_tickets(');
$dispatcher_end = strpos($integration, 'Product-specific counts and capacities are the authoritative admission', $dispatcher_start);
$dispatcher = $dispatcher_start !== false && $dispatcher_end !== false
    ? substr($integration, $dispatcher_start, $dispatcher_end - $dispatcher_start)
    : '';
hck_history_check(
    $dispatcher !== ''
    && strpos($dispatcher, "hck_record_dispatch_run(\$stats)") !== false
    && strpos($dispatcher, "automatic_assignment_disabled") !== false
    && strpos($dispatcher, "lock_contended") !== false
    && strpos($dispatcher, "capacity_blocked") !== false
    && strpos($dispatcher, "workload_unavailable") !== false
    && strpos($dispatcher, "conditional_write_conflict") !== false
    && strpos($dispatcher, "database_write_failed") !== false,
    'HCK dispatcher stores distinct disabled, capacity, workload, lock, write and conflict outcomes'
);
hck_history_check(
    strpos($dispatcher, 'finally {') !== false
    && strpos($dispatcher, '$running = false;') !== false
    && strpos($dispatcher, 'hck_release_agent_capacity_lock($agent_id)') !== false,
    'dispatcher and per-agent locks are released through finally blocks after errors and rechecks'
);
hck_history_check(
    strpos($dispatcher, "if (\$stats['online_agents'] > 0) \$stats['presence_rechecks_failed']++;") !== false
    && strpos($dispatcher, "elseif (\$stats['online_agents'] < 1)") < strpos($dispatcher, "elseif (\$stats['presence_rechecks_failed'] > 0)"),
    'an initially empty HCK online-agent set is recorded as no_online_agents, not a later presence race'
);
hck_history_check(
    strpos($dispatcher, "'candidate_checks'") !== false
    && strpos($dispatcher, "'capacity_blocked'") !== false
    && strpos($dispatcher, "'presence_rechecks_failed'") !== false
    && strpos($dispatcher, "\$stats['duration_ms']") !== false
    && strpos($dispatcher, "'online_agents'") !== false,
    'dispatch telemetry captures the current run counters, agent snapshot and duration'
);

hck_history_check(
    strpos($ajax, "hck_dispatch_unassigned_tickets(20, 'new_customer_ticket')") !== false
    && strpos($ajax, "hck_dispatch_unassigned_tickets(20, 'customer_reply')") !== false
    && strpos($ajax, "hck_dispatch_unassigned_tickets(20, 'agent_created_ticket')") !== false
    && strpos($integration, "hck_dispatch_unassigned_tickets(20, 'shared_recovery')") !== false
    && strpos($integration, "hck_dispatch_unassigned_tickets(20, 'helpcenter_conversion')") !== false
    && strpos($cron, "hck_dispatch_unassigned_tickets(20, 'minute_cron')") !== false,
    'automatic dispatch records whether it was triggered by ticket creation, reply, recovery, cron or conversion'
);

hck_history_check(
    strpos($operations, "hck_get_dispatch_history(8)") !== false
    && strpos($operations, "'dispatch_history' => array()") !== false
    && strpos($operations, "'trigger_name' => sanitize_key") !== false,
    'Operations Command Center exposes the durable HCK run history in its read-only snapshot'
);
hck_history_check(
    strpos($ui, 'Recent HCK dispatch runs') !== false
    && strpos($ui, 'lock conflicts') !== false
    && strpos($ui, 'conditional write conflicts') !== false
    && strpos($ui, 'database write errors') !== false,
    'supervisor UI lists recent HCK outcomes and their specific contention/write counters'
);
hck_history_check(
    preg_match('/^[ \\t]*\\* Version: ([0-9]+\\.[0-9]+\\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?)[ \\t]*$/m', $plugin, $version_match) === 1
    && strpos($plugin, "define('HC_PLATFORM_VERSION', '" . $version_match[1] . "')") !== false,
    'plugin header and runtime updater version are aligned'
);

echo "All HCK dispatch history regression checks passed.\n";
