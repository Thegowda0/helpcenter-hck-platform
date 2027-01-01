<?php
/**
 * Regression tests for independent HelpCenter and HCK agent workload capacity.
 * Run from the repository root with: php tests/test-shared-agent-workload.php
 */

define('ABSPATH', __DIR__ . '/../');
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
if (!defined('DAY_IN_SECONDS')) define('DAY_IN_SECONDS', 86400);
function current_time($type = 'mysql', $gmt = false) {
    if ($type === 'timestamp') return time();
    if ($type === 'Y-m-d') return gmdate('Y-m-d');
    return gmdate('Y-m-d H:i:s');
}
function wp_date($format, $timestamp = null, $timezone = null) { return gmdate($format, $timestamp ?: time()); }

function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string) $value)); }
function hck_get_setting($key, $default = '') { return $GLOBALS['test_hck_settings'][$key] ?? $default; }
function user_can($user_id, $capability) { return !empty($GLOBALS['test_user_caps'][(int)$user_id][$capability]); }
function wp_json_encode($value) { return json_encode($value); }
$GLOBALS['test_cron_events'] = array();
function wp_next_scheduled($hook, $args = array()) {
    foreach ((array) $GLOBALS['test_cron_events'] as $event) {
        if ($event['hook'] === $hook && $event['args'] === $args) return $event['timestamp'];
    }
    return false;
}
function wp_schedule_single_event($timestamp, $hook, $args = array(), $wp_error = false) {
    $GLOBALS['test_cron_events'][] = array('timestamp'=>(int)$timestamp,'hook'=>$hook,'args'=>$args);
    return true;
}
function is_wp_error($value) { return false; }
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { return true; }
function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) { return true; }

function get_userdata($user_id) {
    $user_id = (int) $user_id;
    if (!in_array($user_id, array(42, 43, 44, 45, 46, 47, 100, 101), true)) return false;
    $roles = in_array($user_id, array(42, 43, 44, 45, 46, 47), true) ? array('hc_support_agent') : array('hc_support_manager');
    return (object) array('ID' => $user_id, 'roles' => $roles);
}
function get_user_meta($user_id, $key, $single = true) {
    return $GLOBALS['test_user_meta'][(int) $user_id][$key] ?? '';
}
function update_user_meta($user_id, $key, $value) {
    if (!isset($GLOBALS['test_user_meta'][(int) $user_id])) $GLOBALS['test_user_meta'][(int) $user_id] = array();
    $GLOBALS['test_user_meta'][(int) $user_id][$key] = $value;
    return true;
}
function delete_user_meta($user_id, $key) {
    unset($GLOBALS['test_user_meta'][(int) $user_id][$key]);
    return true;
}

class HC_Agent_Team_Management {
    public static $manager_map = array(42=>100, 43=>100, 44=>101, 45=>100, 46=>101, 47=>101);
    public static function get_agent_manager_id($agent_id) { return (int) (self::$manager_map[(int) $agent_id] ?? 0); }
}

class HC_Core {
    public static $settings = array('hc_ai_support_agent_capacity_json' => '{"42":5}');
    public static function get_setting($key, $default = '') { return self::$settings[$key] ?? $default; }
    public static function update_setting($key, $value) { self::$settings[$key] = $value; return true; }
}

class HCK_Test_WPDB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $fail_hc_count = false;
    public $fail_hck_count = false;
    public $fail_capacity_settings = false;
    public $queries = array();
    public function esc_like($value) { return addcslashes($value, '_%\\'); }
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
            $normalized = str_replace('\\', '', $query);
            if (strpos($normalized, 'wp_hc_ai_escalation_messages') !== false) return 'wp_hc_ai_escalation_messages';
            if (strpos($normalized, 'wp_hc_ai_escalations') !== false) return 'wp_hc_ai_escalations';
            if (strpos($normalized, 'wp_hck_ticket_messages') !== false) return 'wp_hck_ticket_messages';
            if (strpos($normalized, 'wp_hck_tickets') !== false) return 'wp_hck_tickets';
            if (strpos($normalized, 'wp_hc_settings') !== false) return 'wp_hc_settings';
            return null;
        }
        if (strpos($query, 'SELECT setting_value FROM wp_hc_settings') === 0) {
            if (strpos($query, 'hc_ai_support_default_workload_capacity') !== false) {
                return HC_Core::$settings['hc_ai_support_default_workload_capacity'] ?? null;
            }
            return HC_Core::$settings['hc_ai_support_agent_capacity_json'] ?? null;
        }
        if (strpos($query, 'SELECT GET_LOCK(') === 0 || strpos($query, 'SELECT RELEASE_LOCK(') === 0) return '1';
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hc_ai_escalations') === 0) {
            if ($this->fail_hc_count) { $this->last_error = 'Simulated HelpCenter count query failure'; return null; }
            return preg_match('/\\bid\\s*<>\\s*\\d+/', $query) ? '1' : '2';
        }
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hck_tickets') === 0) {
            if ($this->fail_hck_count) { $this->last_error = 'Simulated HCK count query failure'; return null; }
            return preg_match('/\\bid\\s*<>\\s*\\d+/', $query) ? '2' : '3';
        }
        return null;
    }
    public function get_results($query, $output = null) {
        $this->last_error = '';
        $this->queries[] = (string) $query;
        if (strpos($query, 'FROM wp_hc_settings') !== false) {
            if ($this->fail_capacity_settings) { $this->last_error = 'Simulated HelpCenter settings query failure'; return null; }
            return array(
                (object) array('setting_key'=>'hc_ai_support_agent_capacity_json','setting_value'=>HC_Core::$settings['hc_ai_support_agent_capacity_json'] ?? ''),
                (object) array('setting_key'=>'hc_ai_support_default_workload_capacity','setting_value'=>HC_Core::$settings['hc_ai_support_default_workload_capacity'] ?? ''),
            );
        }
        if (strpos($query, 'FROM wp_hck_tickets') !== false) {
            return array(array('agent_id'=>42,'sample_count'=>4,'avg_seconds'=>120));
        }
        if (strpos($query, 'FROM wp_hc_ai_escalations') !== false) {
            return array(
                array('agent_id'=>42,'sample_count'=>1,'avg_seconds'=>60),
                array('agent_id'=>43,'sample_count'=>5,'avg_seconds'=>240),
                array('agent_id'=>44,'sample_count'=>2,'avg_seconds'=>30),
            );
        }
        return array();
    }
}

$GLOBALS['wpdb'] = new HCK_Test_WPDB();
$GLOBALS['test_user_caps'] = array(47 => array('hc_manage_ai_escalations' => true));
$GLOBALS['test_user_meta'] = array(
    42 => array('hck_agent_capacity' => 9),
    43 => array('hck_agent_capacity' => 7),
);
$root = __DIR__ . '/../helpcenter-hck-platform/';
$hc_live_source = file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$hc_portal_source = file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$hc_agents_admin_source = file_get_contents($root . 'helpcenter/admin/agents.php');
$hck_ajax_source = file_get_contents($root . 'hck-ticket/hck-ajax.php');
$hck_team_source = file_get_contents($root . 'hck-ticket/admin/team.php');
$hck_cron_source = file_get_contents($root . 'hck-ticket/hck-cron.php');
$hck_integration_source = file_get_contents($root . 'hck-ticket/hck-integration.php');
$hck_core_source = file_get_contents($root . 'hck-ticket/hck-core.php');
$ops_console_source = file_get_contents($root . 'helpcenter/class-hc-operations-console.php');

require_once $root . 'hck-ticket/hck-integration.php';

function check_result($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

check_result(hck_request_support_assignment_recovery(0) === true, 'workload event can request a shared queue-recovery retry');
check_result(count($GLOBALS['test_cron_events']) === 1, 'first recovery request schedules one event');
check_result(hck_request_support_assignment_recovery(5) === true && count($GLOBALS['test_cron_events']) === 1, 'simultaneous recovery requests coalesce instead of creating duplicate events');
check_result($GLOBALS['test_cron_events'][0]['timestamp'] >= time() + 1 && $GLOBALS['test_cron_events'][0]['hook'] === 'hck_support_assignment_recovery', 'recovery event is scheduled at a bounded future time on the shared hook');

HC_Core::$settings['hc_ai_support_assignment_strategy'] = 'capacity_balanced';
$capacity_candidates = array(
    'id' => 101, 'load' => 2, 'capacity' => 10,
);
$lower_utilization_candidate = array(
    'id' => 102, 'load' => 1, 'capacity' => 2,
);
check_result(
    hck_get_support_routing_strategy() === 'capacity_balanced'
    && hck_compare_support_routing_candidates($capacity_candidates, $lower_utilization_candidate) < 0,
    'capacity-balanced strategy prefers the lower utilization ratio when active counts differ'
);
HC_Core::$settings['hc_ai_support_assignment_strategy'] = 'least_workload';
check_result(
    hck_get_support_routing_strategy() === 'lowest_count'
    && hck_compare_support_routing_candidates($capacity_candidates, $lower_utilization_candidate) > 0,
    'legacy least_workload setting keeps lowest raw active count behavior'
);

HC_Core::$settings['hc_ai_support_assignment_strategy'] = 'capacity_performance';
$routing_performance = hck_get_support_agent_response_performance(array(42,43,44));
check_result(
    isset($routing_performance[42], $routing_performance[43], $routing_performance[44])
    && $routing_performance[42]['samples'] === 5
    && abs($routing_performance[42]['avg_response_seconds'] - 108) < 0.001
    && $routing_performance[43]['samples'] === 5
    && $routing_performance[44]['samples'] === 2,
    'routing response samples combine HelpCenter and HCK first-response records over one 30-day window'
);
check_result(
    hck_get_support_routing_strategy() === 'capacity_performance'
    && hck_compare_support_routing_candidates(
        array('id'=>103,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>240),
        array('id'=>102,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>108)
    ) > 0,
    'proven faster first response wins only after utilization and active load are tied'
);
check_result(
    hck_compare_support_routing_candidates(
        array('id'=>104,'load'=>1,'capacity'=>5,'response_samples'=>2,'avg_response_seconds'=>1),
        array('id'=>103,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>108)
    ) > 0,
    'low-sample agents are neutral and are not ranked by response performance'
);
check_result(
    hck_compare_support_routing_candidates(
        array('id'=>103,'load'=>2,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>1),
        array('id'=>102,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>600)
    ) > 0,
    'response performance can never override a lower active workload'
);
HC_Core::$settings['hc_ai_support_assignment_strategy'] = 'capacity_balanced';
check_result(
    hck_compare_support_routing_candidates(
        array('id'=>103,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>1),
        array('id'=>102,'load'=>1,'capacity'=>5,'response_samples'=>5,'avg_response_seconds'=>600)
    ) > 0,
    'existing capacity-balanced routing ignores performance metadata and remains deterministic'
);

check_result(hck_get_support_queue_aging_interval_minutes() === 0, 'queue age escalation is disabled by default for existing installations');
HC_Core::$settings['hc_ai_support_queue_aging_enabled'] = '1';
HC_Core::$settings['hc_ai_support_queue_aging_interval_minutes'] = '30';
$aged_order = hck_get_support_queue_priority_order_sql('created_at');
$hc_aged_order = hck_get_support_queue_priority_order_sql('COALESCE(queue_started_at,created_at)');
check_result(
    hck_get_support_queue_aging_interval_minutes() === 30
    && strpos($aged_order, 'TIMESTAMPDIFF(MINUTE,created_at,%s)') !== false
    && strpos($aged_order, 'FLOOR') !== false
    && strpos($hc_aged_order, 'COALESCE(queue_started_at,created_at)') !== false,
    'queue aging builds timestamp-aware effective-priority ordering for both product queues'
);
HC_Core::$settings['hc_ai_support_queue_aging_interval_minutes'] = '2000';
check_result(hck_get_support_queue_aging_interval_minutes() === 1440, 'queue aging interval is capped at 24 hours');
HC_Core::$settings['hc_ai_support_queue_aging_enabled'] = '0';
check_result(
    strpos(hck_get_support_queue_priority_order_sql('created_at'), 'TIMESTAMPDIFF') === false,
    'disabled queue aging retains the original priority-then-created-time ordering'
);

$combined = hck_get_agent_combined_workload_count(42);
check_result($combined === 5, 'combined actionable workload counts 2 HelpCenter items plus 3 HCK tickets');
$combined_queries = array_values(array_filter($GLOBALS['wpdb']->queries, function($query) { return strpos($query, 'SELECT COUNT(*) FROM') === 0; }));
check_result(
    count($combined_queries) === 2
    && strpos($combined_queries[0], 'wp_hc_ai_escalations') !== false
    && strpos($combined_queries[0], "status IN ('active','waiting_agent')") !== false
    && strpos($combined_queries[1], 'wp_hck_tickets') !== false
    && strpos($combined_queries[1], "status IN ('open','in_progress')") !== false
    && strpos($combined_queries[1], 'merged_into') !== false,
    'combined count reads both independent tables and only actionable statuses'
);
check_result(hck_get_agent_helpcenter_workload_count(42) === 2, 'HelpCenter workload counts only actionable HelpCenter conversations');
check_result(hck_get_agent_ticket_workload_count(42) === 3, 'HCK workload counts only actionable HCK tickets');
check_result(hck_get_agent_workload_count(42) === 3, 'legacy generic workload alias is HCK-only');
check_result(hck_get_agent_workload_count(42, 123, 0) === 3, 'legacy generic alias never subtracts a HelpCenter conversation from HCK capacity');
check_result(hck_get_agent_workload_count(42, 0, 456) === 2, 'legacy generic alias excludes the moving HCK ticket');

check_result(hck_get_agent_helpcenter_capacity(42) === 5, 'HelpCenter reads its own saved capacity map');
check_result(hck_get_agent_ticket_capacity(42) === 9, 'HCK reads its own saved user-meta capacity');
check_result(hck_get_agent_ticket_capacity(43) === 7, 'HCK preserves an existing individual ticket limit');
check_result(hck_get_agent_ticket_capacity(44) === 15, 'unconfigured HCK agents retain the 15-ticket default');
check_result(hck_get_agent_helpcenter_capacity(45) === 1, 'unconfigured HelpCenter agents retain the one-conversation default');
HC_Core::$settings['hc_ai_support_agent_ids'] = '46';
check_result(hck_get_agent_helpcenter_capacity(46) === 1, 'explicitly enabled HelpCenter agents retain their one-conversation default');
check_result(hck_get_agent_helpcenter_capacity(47) === 1, 'capability-only HelpCenter agents retain their one-conversation default');
HC_Core::$settings['hc_ai_support_default_workload_capacity'] = '4';
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
check_result(hck_get_agent_helpcenter_capacity(45) === 4, 'configured default applies to HelpCenter agents without an individual limit');
check_result(hck_get_agent_ticket_capacity(45) === 15, 'HelpCenter default never changes the HCK ticket limit');
check_result(hck_get_agent_ticket_capacity(43) === 7, 'HelpCenter default never overrides a saved HCK capacity');
check_result(hck_get_agent_helpcenter_capacity(42) === 5, 'HelpCenter default never overrides a saved HelpCenter capacity');

$GLOBALS['test_user_meta'][100]['hc_cp_team_helpcenter_capacity'] = 8;
check_result(hck_get_agent_helpcenter_capacity(45) === 8, 'HelpCenter inherits the assigned manager team default when no individual override exists');
check_result(hck_get_agent_capacity_source(45, 'helpcenter') === 'team', 'HelpCenter capacity source identifies the manager/team default');
$map = json_decode(HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
$map['45'] = 6;
HC_Core::$settings['hc_ai_support_agent_capacity_json'] = wp_json_encode($map);
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
check_result(hck_get_agent_helpcenter_capacity(45) === 6, 'individual HelpCenter override takes precedence over the manager/team default');
check_result(hck_get_agent_capacity_source(45, 'helpcenter') === 'individual', 'HelpCenter capacity source identifies an individual override');
unset($map['45']);
HC_Core::$settings['hc_ai_support_agent_capacity_json'] = wp_json_encode($map);
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
check_result(hck_get_agent_helpcenter_capacity(45) === 8, 'clearing the individual HelpCenter value restores the manager/team default');
unset($GLOBALS['test_user_meta'][100]['hc_cp_team_helpcenter_capacity']);
check_result(hck_get_agent_helpcenter_capacity(45) === 4, 'clearing the team HelpCenter value restores the global default');

$GLOBALS['test_hck_settings']['hck_default_agent_capacity'] = '12';
check_result(hck_get_agent_ticket_capacity(45) === 12, 'HCK agents inherit the independent global ticket default');
$GLOBALS['test_user_meta'][100]['hc_cp_team_hck_capacity'] = 11;
check_result(hck_get_agent_ticket_capacity(45) === 11, 'HCK agents inherit their manager team default above the global value');
check_result(hck_get_agent_capacity_source(45, 'hck') === 'team', 'HCK capacity source identifies the manager/team default');
update_user_meta(45, 'hck_agent_capacity', 9);
check_result(hck_get_agent_ticket_capacity(45) === 9, 'individual HCK capacity takes precedence over the manager/team default');
check_result(hck_get_agent_capacity_source(45, 'hck') === 'individual', 'HCK capacity source identifies an individual override');
check_result(hck_clear_agent_ticket_capacity_override(45) === true, 'an individual HCK capacity override can be reset');
check_result(hck_get_agent_ticket_capacity(45) === 11, 'resetting an HCK individual value restores the manager/team default');
unset($GLOBALS['test_user_meta'][100]['hc_cp_team_hck_capacity']);
check_result(hck_get_agent_ticket_capacity(45) === 12, 'clearing the HCK team value restores the independent global default');

$map = json_decode(HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
$map['47'] = 13;
HC_Core::$settings['hc_ai_support_agent_capacity_json'] = wp_json_encode($map);
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
check_result(hck_get_agent_helpcenter_capacity(47) === 13, 'individual HelpCenter capacity can be set before testing reset');
check_result(hck_clear_agent_helpcenter_capacity_override(47) === true, 'an individual HelpCenter capacity override can be reset');
check_result(hck_get_agent_helpcenter_capacity(47) === 4, 'resetting HelpCenter individual capacity restores the global default');
check_result(hck_get_agent_capacity_source(47, 'helpcenter') === 'global', 'capacity source changes back to global after individual reset');

check_result(hck_sync_agent_ticket_capacity(42, 8) === true, 'HCK ticket capacity can be saved independently');
check_result(hck_get_agent_ticket_capacity(42) === 8, 'HCK capacity reader returns the newly saved ticket limit');
check_result((int) get_user_meta(42, 'hck_agent_capacity', true) === 8, 'HCK capacity save updates only HCK user meta');
check_result(hck_get_agent_helpcenter_capacity(42) === 5, 'HCK capacity save leaves HelpCenter capacity unchanged');
check_result(hck_sync_agent_helpcenter_capacity(42, 6) === true, 'HelpCenter conversation capacity can be saved independently');
check_result(hck_get_agent_helpcenter_capacity(42) === 6, 'HelpCenter capacity reader returns the newly saved conversation limit');
check_result(hck_get_agent_ticket_capacity(42) === 8, 'HelpCenter capacity save leaves HCK capacity unchanged');
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
$GLOBALS['wpdb']->fail_capacity_settings = true;
check_result(hck_get_agent_helpcenter_capacity(42) === 0, 'HelpCenter capacity settings query errors fail closed instead of inventing a one-slot limit');
$GLOBALS['wpdb']->fail_capacity_settings = false;
unset($GLOBALS['hck_helpcenter_capacity_settings_cache']);
check_result(hck_sync_agent_shared_capacity(42, 10) === true, 'legacy shared capacity writer remains callable');
check_result(hck_get_agent_ticket_capacity(42) === 10, 'legacy shared capacity writer now updates HCK only');
check_result(hck_get_agent_shared_capacity(42) === 10, 'legacy shared capacity reader now reports HCK-only capacity');
check_result(hck_get_agent_helpcenter_capacity(42) === 6, 'legacy shared capacity writer cannot change HelpCenter capacity');
$map = json_decode(HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
check_result((int) ($map['42'] ?? 0) === 6, 'HelpCenter save updates only the HelpCenter capacity map');

check_result(
    strpos($hc_live_source, 'hck_get_agent_helpcenter_workload_count') !== false
    && strpos($hc_live_source, 'hck_get_agent_ticket_workload_count') === false,
    'HelpCenter live routing admits work using HelpCenter workload only'
);
check_result(strpos($hc_live_source, 'hck_get_agent_helpcenter_capacity') !== false, 'HelpCenter live routing enforces HelpCenter capacity only');
check_result(
    strpos($hck_ajax_source, 'hck_get_agent_ticket_workload_count(') !== false
    && strpos($hck_ajax_source, 'hck_get_agent_helpcenter_workload_count') === false,
    'HCK ticket actions admit work using HCK workload only'
);
check_result(
    strpos($hck_team_source, 'hck_get_agent_ticket_workload_count') !== false
    && strpos($hck_team_source, 'hck_get_agent_ticket_capacity') !== false,
    'HCK team dashboard displays HCK ticket workload and capacity only'
);
check_result(
    strpos($hc_portal_source, 'hck_commit_agent_assignment($hck_id, $uid, $uid, false, false, true, false)') !== false
    && strpos($hck_ajax_source, 'hck_get_agent_ticket_workload_count($agent_id, $ticket_id)') !== false
    && strpos($hck_ajax_source, 'hck_get_agent_ticket_capacity($agent_id)') !== false,
    'HCK ticket claims from the agent portal use the shared HCK-only capacity and assignment writer'
);
$agent_create_service_start = strpos($hc_portal_source, 'public static function create_support_agent_account(');
$agent_create_service_end = strpos($hc_portal_source, 'public static function create_agent()', $agent_create_service_start);
$agent_create_service = ($agent_create_service_start !== false && $agent_create_service_end !== false)
    ? substr($hc_portal_source, $agent_create_service_start, $agent_create_service_end - $agent_create_service_start)
    : '';
check_result(
    $agent_create_service !== ''
    && strpos($agent_create_service, 'hck_sync_agent_helpcenter_capacity') !== false
    && strpos($hc_portal_source, 'hck_get_agent_helpcenter_workload_count((int)$u->ID)') !== false,
    'shared agent creation and the admin directory use HelpCenter-only capacity'
);
check_result(
    strpos($hc_agents_admin_source, 'name="live_capacity"') === false
    && strpos($hc_agents_admin_source, "inherit the assigned manager's product capacity defaults") !== false
    && strpos($hc_agents_admin_source, 'hc-agent-storage') === false
    && strpos($hc_agents_admin_source, '<details class="hc-agents-disclosure"') !== false,
    'agent console leaves new-agent individual limits unset so manager/team then global capacity defaults apply'
);

check_result(
    strpos($hc_portal_source, "isset(\$input['live_capacity'])") !== false
    && strpos($hc_portal_source, '$default_live_capacity') === false
    && strpos($hck_integration_source, 'hck_get_helpcenter_capacity_settings()') !== false
    && strpos($hck_integration_source, "'hc_ai_support_default_workload_capacity'") !== false,
    'new HelpCenter agents inherit the configured global default unless an individual override is explicitly requested'
);

$dispatcher_start = strpos($hck_integration_source, 'function hck_dispatch_unassigned_tickets(');
$dispatcher_end = $dispatcher_start === false ? false : strpos($hck_integration_source, "\nfunction ", $dispatcher_start + 1);
$dispatcher = ($dispatcher_start === false) ? '' : substr($hck_integration_source, $dispatcher_start, $dispatcher_end === false ? null : $dispatcher_end - $dispatcher_start);
check_result(
    $dispatcher !== ''
    && strpos($dispatcher, 'hck_get_agent_ticket_workload_count(') !== false
    && strpos($dispatcher, 'hck_get_agent_ticket_capacity(') !== false
    && strpos($dispatcher, 'hck_get_agent_helpcenter_workload_count') === false,
    'HCK automatic assignment uses HCK-only workload under the per-agent lock'
);
check_result(strpos($hck_integration_source, 'hck_get_agent_ticket_workload_count($default_agent_id)') !== false, 'HelpCenter-to-HCK conversion checks only HCK ticket capacity');
check_result(strpos($hck_ajax_source, 'hck_get_agent_ticket_workload_count($agent_id, $ticket_id)') !== false, 'HCK reassignment excludes the moving ticket from HCK-only workload');
check_result(strpos($hck_ajax_source, 'hck_sync_agent_ticket_capacity($agent_id, $capacity)') !== false, 'HCK team capacity editor saves only the HCK ticket limit');
check_result(strpos($hck_cron_source, 'hck_auto_assign_unassigned_tickets') !== false && strpos($hck_cron_source, "'hck_every_minute'") !== false, 'a minute-based recovery event still retries unassigned HCK tickets');

check_result(hck_acquire_agent_capacity_lock(42, 1) === true, 'per-agent assignment lock can be acquired');
check_result(hck_release_agent_capacity_lock(42) === true, 'per-agent assignment lock can be released');
$GLOBALS['wpdb']->fail_hc_count = true;
check_result(hck_get_agent_helpcenter_workload_count(42) === PHP_INT_MAX, 'HelpCenter workload query errors fail closed instead of permitting over-assignment');
check_result(hck_get_agent_ticket_workload_count(42) === 3, 'a HelpCenter workload query failure does not block verified HCK workload');
$GLOBALS['wpdb']->fail_hc_count = false;
$GLOBALS['wpdb']->fail_hck_count = true;
check_result(hck_get_agent_ticket_workload_count(42) === PHP_INT_MAX, 'HCK workload query errors fail closed instead of permitting over-assignment');
check_result(hck_get_agent_helpcenter_workload_count(42) === 2, 'an HCK workload query failure does not block verified HelpCenter workload');


$hck_identity_start = strpos($hck_core_source, 'function hck_user_is_agent(');
$hck_identity_end = $hck_identity_start === false ? false : strpos($hck_core_source, 'function hck_is_agent(', $hck_identity_start + 1);
$hck_identity_source = $hck_identity_start === false ? '' : substr($hck_core_source, $hck_identity_start, $hck_identity_end === false ? null : $hck_identity_end - $hck_identity_start);
check_result(
    strpos($hck_identity_source, "user_can(\\$user_id,'manage_options')") !== false
    && strpos($hck_identity_source, "user_can(\\$user_id,'manage_woocommerce')") !== false
    && strpos($hck_identity_source, "user_can(\\$user_id,'hck_reply_tickets')") !== false
    && strpos($hck_identity_source, 'hc_manage_ai_escalations') === false
    && strpos($hck_identity_source, 'hc_agent_portal_access') === false,
    'the canonical HCK handling gate requires HCK-specific staff permissions and rejects HelpCenter-only escalation/portal capabilities'
);

$hck_online_start = strpos($hck_integration_source, 'function hck_get_online_support_agents()');
$hck_online_end = $hck_online_start === false ? false : strpos($hck_integration_source, "\nfunction ", $hck_online_start + 1);
$hck_online_source = $hck_online_start === false ? '' : substr($hck_integration_source, $hck_online_start, $hck_online_end === false ? null : $hck_online_end - $hck_online_start);
check_result(
    strpos($hck_online_source, "array('manage_options','manage_woocommerce','hck_reply_tickets')") !== false
    && strpos($hck_online_source, 'hc_manage_ai_escalations') === false
    && strpos($hck_online_source, 'hc_agent_portal_access') === false,
    'HCK automatic-assignment candidate discovery uses HCK grants rather than HelpCenter-only capability names'
);
$ops_agents_start = strpos($ops_console_source, 'private static function agents(');
$ops_agents_end = $ops_agents_start === false ? false : strpos($ops_console_source, 'private static function tickets(', $ops_agents_start + 1);
$ops_agents_source = $ops_agents_start === false ? '' : substr($ops_console_source, $ops_agents_start, $ops_agents_end === false ? null : $ops_agents_end - $ops_agents_start);
check_result(
    strpos($hck_online_source, "function_exists('hck_user_is_agent') && hck_user_is_agent(\$id)") !== false
    && strpos($ops_agents_source, "function_exists('hck_user_is_agent') && hck_user_is_agent(\$id)") !== false,
    'HCK dispatch candidates and Support Operations readiness use the same canonical HCK eligibility check'
);

$assignment_start = strpos($hck_ajax_source, 'function hck_commit_agent_assignment(');
$bulk_start = strpos($hck_ajax_source, 'function hck_ajax_bulk_assign_tickets(');
$create_on_behalf_start = strpos($hck_ajax_source, 'function hck_ajax_create_ticket_on_behalf(');
$assignment_source = ($assignment_start === false || $bulk_start === false) ? '' : substr($hck_ajax_source, $assignment_start, $bulk_start - $assignment_start);
$bulk_source = $bulk_start === false ? '' : substr($hck_ajax_source, $bulk_start, $create_on_behalf_start === false ? null : $create_on_behalf_start - $bulk_start);
$create_on_behalf_source = $create_on_behalf_start === false ? '' : substr($hck_ajax_source, $create_on_behalf_start);
check_result(
    strpos($assignment_source, 'hck_user_is_agent($agent_id)') !== false
    && strpos($bulk_source, 'hck_user_is_agent($agent_id)') !== false
    && strpos($create_on_behalf_source, 'hck_user_is_agent($agent_id)') !== false,
    'atomic reassignment, supervisor bulk assignment and create-on-behalf validate target agents through the canonical HCK access gate'
);


$ops_staff_start = strpos($ops_console_source, 'private static function staff_ids(');
$ops_staff_end = $ops_staff_start === false ? false : strpos($ops_console_source, 'private static function resolution_trends(', $ops_staff_start + 1);
$ops_staff_source = $ops_staff_start === false ? '' : substr($ops_console_source, $ops_staff_start, $ops_staff_end === false ? null : $ops_staff_end - $ops_staff_start);
check_result(
    strpos($hck_online_source, "'manage_options','manage_woocommerce'") !== false
    && strpos($ops_staff_source, "array('manage_options','manage_woocommerce'") !== false
    && strpos($ops_agents_source, "array('manage_options', 'manage_woocommerce'") !== false
    && strpos($hck_team_source, "'capability' => 'manage_options'") !== false
    && strpos($hck_team_source, "'capability' => 'manage_woocommerce'") !== false
    && strpos($hck_team_source, 'hck_user_is_agent((int) $person->ID)') !== false,
    'all HCK staff lists include capability-only administrators/managers and filter the final list through HCK handling permissions'
);

$legacy_conversion_start = strpos($hck_integration_source, '$legacy_agent_id=(int)$hc->assigned_agent_id');
$default_conversion_start = strpos($hck_integration_source, '$default_agent_id = in_array($mode, array(');
check_result(
    $legacy_conversion_start !== false
    && strpos(substr($hck_integration_source, $legacy_conversion_start, 500), 'hck_user_is_agent($legacy_agent_id)') !== false
    && $default_conversion_start !== false
    && strpos(substr($hck_integration_source, $default_conversion_start, 500), 'hck_user_is_agent($actor_id)') !== false,
    'HelpCenter-to-HCK conversion only auto-assigns an existing HCK-capable agent and otherwise leaves the new HCK ticket unassigned'
);
echo "All independent HelpCenter + HCK workload regression tests passed.\n";
