<?php
/**
 * Regression tests for independent HelpCenter live-support and HCK ticket workloads.
 * Run from the repository root with: php tests/test-shared-agent-workload.php
 */

define('ABSPATH', __DIR__ . '/../');

function absint($value) { return abs((int) $value); }
function wp_json_encode($value) { return json_encode($value); }
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { return true; }
function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) { return true; }

function get_userdata($user_id) {
    $user_id = (int) $user_id;
    if (!in_array($user_id, array(42, 43, 44, 45, 46), true)) return false;
    return (object) array('ID' => $user_id, 'roles' => $user_id === 45 ? array('hc_support_agent') : array());
}
function get_user_meta($user_id, $key, $single = true) {
    return $GLOBALS['test_user_meta'][(int) $user_id][$key] ?? '';
}
function update_user_meta($user_id, $key, $value) {
    if (!isset($GLOBALS['test_user_meta'][(int) $user_id])) $GLOBALS['test_user_meta'][(int) $user_id] = array();
    $GLOBALS['test_user_meta'][(int) $user_id][$key] = $value;
    return true;
}

class HC_Core {
    public static $settings = array('hc_ai_support_agent_capacity_json' => '{"42":5}');
    public static function get_setting($key, $default = '') { return self::$settings[$key] ?? $default; }
    public static function update_setting($key, $value) { self::$settings[$key] = $value; return true; }
}

class HCK_Test_WPDB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $fail_hck_count = false;
    public $queries = array();
    public function esc_like($value) { return addcslashes($value, '_%\\\\'); }
    public function prepare($query, $args = array()) {
        if (!is_array($args)) $args = array_slice(func_get_args(), 1);
        elseif (count($args) === 1 && is_array($args[0])) $args = $args[0];
        return preg_replace_callback('/%[dsf]/', function ($match) use (&$args) {
            $value = array_shift($args);
            if ($match[0] === '%d') return (string) (int) $value;
            if ($match[0] === '%f') return (string) (float) $value;
            return "'" . str_replace("'", "''", (string) $value) . "'";
        }, $query);
    }
    public function get_var($query) {
        $this->last_error = '';
        $this->queries[] = (string) $query;
        if (strpos($query, 'SHOW TABLES LIKE') === 0) {
            $normalized = str_replace('\\\\', '', $query);
            if (strpos($normalized, 'wp_hc_ai_escalations') !== false) return 'wp_hc_ai_escalations';
            if (strpos($normalized, 'wp_hck_tickets') !== false) return 'wp_hck_tickets';
            if (strpos($normalized, 'wp_hc_settings') !== false) return 'wp_hc_settings';
            return null;
        }
        if (strpos($query, 'SELECT setting_value FROM wp_hc_settings') === 0) {
            return HC_Core::$settings['hc_ai_support_agent_capacity_json'] ?? null;
        }
        if (strpos($query, 'SELECT GET_LOCK(') === 0 || strpos($query, 'SELECT RELEASE_LOCK(') === 0) return '1';
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hc_ai_escalations') === 0) {
            return preg_match('/\\bid\\s*<>\\s*\\d+/', $query) ? '1' : '2';
        }
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hck_tickets') === 0) {
            if ($this->fail_hck_count) { $this->last_error = 'Simulated HCK count query failure'; return null; }
            return preg_match('/\\bid\\s*<>\\s*\\d+/', $query) ? '2' : '3';
        }
        return null;
    }
}

$GLOBALS['wpdb'] = new HCK_Test_WPDB();
$GLOBALS['test_user_meta'] = array(
    42 => array('hck_agent_capacity' => 9),
    43 => array('hck_agent_capacity' => 7),
);
$hc_live_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
$hc_portal_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
$hck_ajax_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-ajax.php');
$hck_team_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/admin/team.php');
$hck_cron_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-cron.php');
$hck_integration_source = file_get_contents(__DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-integration.php');

require_once __DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-integration.php';

function check_result($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

check_result(hck_get_agent_helpcenter_workload_count(42) === 2, 'HelpCenter workload counts only live active and waiting-agent conversations');
$hc_query = end($GLOBALS['wpdb']->queries);
check_result(strpos($hc_query, 'wp_hc_ai_escalations') !== false && strpos($hc_query, "status IN ('active','waiting_agent')") !== false, 'HelpCenter query reads only the HelpCenter escalation table and actionable live states');

check_result(hck_get_agent_ticket_workload_count(42) === 3, 'HCK workload counts only open and in-progress tickets');
$hck_query = end($GLOBALS['wpdb']->queries);
check_result(strpos($hck_query, 'wp_hck_tickets') !== false && strpos($hck_query, "status IN ('open','in_progress')") !== false && strpos($hck_query, 'merged_into') !== false, 'HCK query reads only HCK actionable tickets and excludes merged records');

check_result(hck_get_agent_helpcenter_workload_count(42, 123) === 1, 'HelpCenter reassignment excludes the conversation being moved');
check_result(hck_get_agent_ticket_workload_count(42, 456) === 2, 'HCK reassignment excludes the ticket being moved');
check_result(hck_get_agent_helpcenter_capacity(42) === 5, 'HelpCenter uses its own configured live-conversation capacity');
check_result(hck_get_agent_ticket_capacity(42) === 9, 'HCK uses its own per-agent ticket capacity');
check_result(hck_get_agent_ticket_capacity(43) === 7, 'HCK retains existing per-agent ticket limits');
check_result(hck_get_agent_ticket_capacity(44) === 15, 'Unconfigured HCK agents retain the 15-ticket default');
check_result(hck_get_agent_helpcenter_capacity(45) === 1, 'Unconfigured HelpCenter agents retain the one-conversation default');
HC_Core::$settings['hc_ai_support_agent_ids'] = '46';
check_result(hck_get_agent_helpcenter_capacity(46) === 1, 'Explicitly enabled HelpCenter agents retain the one-conversation default');

check_result(hck_sync_agent_helpcenter_capacity(42, 8) === true, 'HelpCenter capacity can be saved independently');
check_result(hck_get_agent_helpcenter_capacity(42) === 8, 'HelpCenter capacity returns the updated value');
check_result((int) get_user_meta(42, 'hck_agent_capacity', true) === 9, 'Saving HelpCenter capacity does not modify HCK ticket capacity');
check_result(hck_sync_agent_ticket_capacity(42, 6) === true, 'HCK ticket capacity can be saved independently');
check_result(hck_get_agent_ticket_capacity(42) === 6, 'HCK capacity returns the updated value');
$map = json_decode(HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
check_result((int) ($map['42'] ?? 0) === 8, 'Saving HCK capacity does not modify HelpCenter live capacity');

check_result(strpos($hc_live_source, 'hck_get_agent_helpcenter_workload_count') !== false && strpos($hc_live_source, 'hck_get_agent_combined_workload_count') === false, 'HelpCenter live routing no longer reads combined cross-product workload');
check_result(strpos($hc_live_source, 'hck_get_agent_helpcenter_capacity') !== false, 'HelpCenter live routing enforces its own capacity');
check_result(strpos($hck_ajax_source, 'hck_get_agent_ticket_workload_count') !== false && strpos($hck_ajax_source, 'hck_get_agent_combined_workload_count') === false, 'HCK ticket actions no longer read combined cross-product workload');
check_result(strpos($hck_team_source, 'hck_get_agent_ticket_workload_count') !== false && strpos($hck_team_source, 'hck_get_agent_ticket_capacity') !== false, 'HCK team dashboard reports ticket-only workload and capacity');

$previous_claim_start = strpos($hc_portal_source, 'public static function hck_previous_ticket_claim()');
$previous_claim_block = $previous_claim_start === false ? '' : substr($hc_portal_source, $previous_claim_start, 6000);
check_result(strpos($previous_claim_block, 'hck_get_agent_ticket_workload_count') !== false && strpos($previous_claim_block, 'hck_get_agent_ticket_capacity') !== false, 'HCK ticket claims from the agent portal use HCK-only capacity');

check_result(strpos($hck_integration_source, 'function hck_dispatch_unassigned_tickets') !== false, 'HCK has a dedicated automatic assignment dispatcher');
check_result(strpos($hck_integration_source, "status IN ('open','in_progress')") !== false && strpos($hck_integration_source, 'SET agent_id=%d,assigned_to=%d') !== false, 'Automatic assignment routes only unassigned actionable HCK tickets and writes both owner fields');
check_result(strpos($hck_ajax_source, "hck_dispatch_unassigned_tickets(20)") !== false, 'New HCK customer tickets trigger immediate automatic assignment');
check_result(strpos($hck_cron_source, 'hck_auto_assign_unassigned_tickets') !== false && strpos($hck_cron_source, "'hck_every_minute'") !== false, 'A minute-based recovery event retries unassigned HCK tickets');
check_result(strpos($hc_portal_source, "isset(\$_POST['manual_toggle']) && function_exists('hck_dispatch_unassigned_tickets')") !== false, 'HCK dispatcher runs when an agent explicitly becomes available, not on every heartbeat');

check_result(hck_acquire_agent_capacity_lock(42, 1) === true, 'Agent workload lock can be acquired');
check_result(hck_release_agent_capacity_lock(42) === true, 'Agent workload lock can be released');
$GLOBALS['wpdb']->fail_hck_count = true;
check_result(hck_get_agent_ticket_workload_count(42) === PHP_INT_MAX, 'HCK workload query errors fail closed instead of permitting over-assignment');

echo "All independent agent workload and HCK auto-assignment tests passed.\n";
