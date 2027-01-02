<?php
/**
 * Regression checks for supervisor force logout, cross-product ticket release and agent deletion.
 * Run from repository root: php tests/test-agent-force-logout-and-deletion.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$live = (string) file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_force_logout_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
function hc_force_logout_method($source, $start, $end) {
    $a = strpos($source, $start);
    $b = $a === false ? false : strpos($source, $end, $a + strlen($start));
    return ($a !== false && $b !== false) ? substr($source, $a, $b - $a) : '';
}

$transactional = hc_force_logout_method(
    $portal,
    'private static function support_tables_are_transactional(',
    'private static function set_availability_session('
);
hc_force_logout_check(
    $transactional !== ''
    && strpos($transactional, 'SHOW TABLE STATUS WHERE Name = %s') !== false
    && strpos($transactional, 'table_status->Engine') !== false
    && strpos($transactional, 'innodb') !== false,
    'transactional transitions reject missing or non-InnoDB tables before writing'
);

$availability = hc_force_logout_method(
    $portal,
    'private static function set_availability_session(',
    'private static function is_presence_fresh('
);
hc_force_logout_check(
    strpos($availability, 'support_tables_are_transactional(array($wpdb->users,$presence_table,$table))') !== false
    && strpos($availability, 'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE') !== false
    && strpos($availability, 'SELECT force_logged_out FROM {$presence_table} WHERE user_id=%d FOR UPDATE') !== false,
    'availability transitions validate transactional storage and lock the user plus forced-out marker'
);
hc_force_logout_check(
    strpos($availability, 'existing_forced===1 && !$force_logged_out && $status===') !== false
    && strpos($availability, '$source') !== false
    && strpos($availability, 'admin') !== false,
    'a stale self-service request cannot clear forced logout after waiting on the user-row lock'
);

$guard = hc_force_logout_method($portal, 'private static function guard() {', 'public static function restrict_agent_admin(');
hc_force_logout_check(
    strpos($guard, 'SELECT force_logged_out FROM {$presence_table} WHERE user_id=%d') !== false
    && strpos($guard, 'Your support access was ended by a supervisor.') !== false,
    'Agent Desk authorization rejects a durable force-logout marker even for an existing browser request'
);

$force = hc_force_logout_method(
    $portal,
    'public static function force_logout_agent_account(',
    'private static function verify_agent_work_release_commit('
);
$force_order = array(
    strpos($force, 'set_availability_session('),
    strpos($force, 'wp_destroy_all_sessions('),
    strpos($force, 'publish_agent_event('),
    strpos($force, 'release_agent_work_to_queue(')
);
hc_force_logout_check(
    $force !== '' && !in_array(false, $force_order, true)
    && $force_order[0] < $force_order[1] && $force_order[1] < $force_order[2] && $force_order[2] < $force_order[3],
    'shared force logout marks offline, invalidates all sessions and publishes presence before ticket release'
);
hc_force_logout_check(
    strpos($force, 'forced_logout_release_incomplete') !== false
    && strpos($force, 'all WordPress sessions have been invalidated, but ticket release failed') !== false,
    'ticket-release failure is reported without restoring the agent session'
);

$release = hc_force_logout_method(
    $portal,
    'private static function release_agent_work_to_queue(',
    'public static function manage_agent('
);
hc_force_logout_check(
    strpos($release, 'SHOW TABLES LIKE %s') !== false
    && strpos($release, '!empty($wpdb->last_error)') !== false
    && strpos($release, 'support_tables_are_transactional($required_tables)') !== false,
    'HCK discovery errors and non-transactional ticket/audit tables fail closed before release'
);
hc_force_logout_check(
    strpos($release, '$log_inserted=$wpdb->insert($hck_logs') !== false
    && strpos($release, '$log_id=$log_inserted===1?(int)$wpdb->insert_id:0') !== false
    && strpos($release, 'if (!$log_id)') !== false
    && strpos($release, 'hck_add_log(') === false,
    'each HCK unassignment requires its own checked audit insert inside the same transaction'
);
hc_force_logout_check(
    strpos($release, 'if (!$message_id)') !== false
    && strpos($release, 'verify_agent_work_release_commit(') !== false
    && strpos($release, "query('COMMIT')") < strpos($release, 'verify_agent_work_release_commit('),
    'HelpCenter messages and ambiguous commits are verified against durable queue and audit markers'
);
$commit_position = strpos($release, "query('COMMIT')");
$mirror_position = strpos($release, "hck_cf_live_enqueue_record('hck_log'");
$dispatch_position = strpos($release, 'HC_Live_Support::dispatch_queue()');
hc_force_logout_check(
    $commit_position !== false && $mirror_position !== false && $dispatch_position !== false
    && $commit_position < $mirror_position && $commit_position < $dispatch_position,
    'Cloudflare audit mirrors and both queue dispatchers run only after commit confirmation'
);

$manage = hc_force_logout_method($portal, 'public static function manage_agent_account(', 'public static function manage_agent()');
$manage_force_start = strpos($manage, "if (\$task === 'force_logout')");
$manage_force_branch = $manage_force_start === false ? '' : substr($manage, $manage_force_start, 900);
$legacy_manage = hc_force_logout_method($portal, 'public static function manage_agent()', 'public static function get_agent_directory_data(');
hc_force_logout_check(
    $manage_force_branch !== ''
    && strpos($manage_force_branch, 'self::force_logout_agent_account(') !== false
    && strpos($manage_force_branch, 'set_availability_session(') === false
    && strpos($manage_force_branch, 'wp_destroy_all_sessions(') === false
    && strpos($legacy_manage, 'self::manage_agent_account(') !== false,
    'Agent Directory force logout delegates to the shared account service and common session-first operation'
);

$delete = hc_force_logout_method($portal, 'public static function bulk_delete_agents()', 'public static function search_agents(');
$logout_call = strpos($delete, 'self::force_logout_agent_account(');
$user_delete = strpos($delete, 'wp_delete_user($id)');
$success_branch = strpos($delete, 'if ($result)', $user_delete);
$presence_delete = strpos($delete, 'hc_ai_support_presence');
hc_force_logout_check(
    $logout_call !== false && $user_delete !== false && $success_branch !== false && $presence_delete !== false
    && $logout_call < $user_delete && $user_delete < $success_branch && $success_branch < $presence_delete,
    'agent deletion returns tickets first and removes the forced presence marker only after WordPress confirms deletion'
);
$pre_delete_callback = strpos($delete, "array(__CLASS__,'handle_pre_delete_user')");
$pre_delete_remove = strpos($delete, 'remove_action(\'delete_user\',$pre_delete_callback');
$pre_delete_restore = strpos($delete, 'add_action(\'delete_user\',$pre_delete_callback');
$delete_try = strpos($delete, 'try {');
$delete_finally = strpos($delete, 'finally {');
hc_force_logout_check(
    $logout_call !== false && $user_delete !== false
    && $pre_delete_callback !== false && $pre_delete_remove !== false
    && $delete_try !== false && $delete_finally !== false && $pre_delete_restore !== false
    && $logout_call < $pre_delete_remove
    && $pre_delete_remove < $user_delete
    && $user_delete < $pre_delete_restore,
    'agent deletion runs the shared release once, suppresses only the duplicate pre-delete hook and restores it in finally'
);

hc_force_logout_check(
    strpos($delete, 'Retain force_logged_out=1 and the closed availability interval.') !== false
    && strpos($delete, 'if (is_wp_error($released))') !== false,
    'failed ticket release or WordPress deletion preserves a blocked account for safe retry'
);

$legacy = hc_force_logout_method($live, 'public static function force_logout_agent() {', 'public static function archive_ticket()');
hc_force_logout_check(
    strpos($legacy, 'HC_Agent_Portal::force_logout_agent_account(') !== false
    && strpos($legacy, 'UPDATE " . self::table() . " SET assigned_agent_id=0') === false
    && strpos($legacy, 'INSERT INTO " . self::presence_table()') === false,
    'legacy HelpCenter force-logout AJAX delegates to the shared cross-product operation'
);

$header_version = (preg_match('/^\s*\* Version:\s*([^\s]+)/m', $plugin, $m) ? $m[1] : '');
$runtime_version = (preg_match("/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/", $plugin, $m) ? $m[1] : '');
hc_force_logout_check($header_version !== '' && $runtime_version === $header_version,
    'plugin header and runtime updater version match the force-logout audit release');

echo "All supervisor force-logout and agent-deletion checks passed.\n";
