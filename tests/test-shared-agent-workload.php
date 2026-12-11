<?php
/**
 * Lightweight regression test for cross-product agent workload/capacity helpers.
 * Run from the repository root with: php tests/test-shared-agent-workload.php
 */

define('ABSPATH', __DIR__ . '/../');

function absint($value) {
    return abs((int) $value);
}

function wp_json_encode($value) {
    return json_encode($value);
}

function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
    return true;
}

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
    return true;
}

function get_userdata($user_id) {
    $user_id = (int) $user_id;
    if (!in_array($user_id, array(42, 43, 44, 45, 46), true)) return false;
    return (object) array(
        'ID' => $user_id,
        'roles' => $user_id === 45 ? array('hc_support_agent') : array(),
    );
}

function get_user_meta($user_id, $key, $single = true) {
    return $GLOBALS['test_user_meta'][(int) $user_id][$key] ?? '';
}

function update_user_meta($user_id, $key, $value) {
    if (!isset($GLOBALS['test_user_meta'][(int) $user_id])) {
        $GLOBALS['test_user_meta'][(int) $user_id] = array();
    }
    $GLOBALS['test_user_meta'][(int) $user_id][$key] = $value;
    return true;
}

class HC_Core {
    public static $settings = array(
        'hc_ai_support_agent_capacity_json' => '{"42":5}',
    );

    public static function get_setting($key, $default = '') {
        return self::$settings[$key] ?? $default;
    }

    public static function update_setting($key, $value) {
        self::$settings[$key] = $value;
        return true;
    }
}

class HCK_Test_WPDB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $fail_hck_count = false;
    public $queries = array();

    public function esc_like($value) {
        return addcslashes($value, '_%\\\\');
    }

    public function prepare($query, $args = array()) {
        if (!is_array($args)) {
            $args = array_slice(func_get_args(), 1);
        } elseif (count($args) === 1 && is_array($args[0])) {
            $args = $args[0];
        }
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
            if (strpos($normalized, 'wp_hc_ai_escalations') !== false) return 'wp_hc_ai_escalations';
            if (strpos($normalized, 'wp_hck_tickets') !== false) return 'wp_hck_tickets';
            return null;
        }
        if (strpos($query, 'SELECT setting_value FROM wp_hc_settings') === 0) {
            return HC_Core::$settings['hc_ai_support_agent_capacity_json'] ?? null;
        }
        if (strpos($query, 'SELECT GET_LOCK(') === 0 || strpos($query, 'SELECT RELEASE_LOCK(') === 0) {
            return '1';
        }
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hc_ai_escalations') === 0) {
            return preg_match('/\\bid\\s*<>\\s*\\d+/', $query) ? '1' : '2';
        }
        if (strpos($query, 'SELECT COUNT(*) FROM wp_hck_tickets') === 0) {
            if ($this->fail_hck_count) {
                $this->last_error = 'Simulated HCK count query failure';
                return null;
            }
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

require_once __DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-integration.php';

function check_result($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

check_result(hck_get_agent_combined_workload_count(42) === 5, 'actionable workload adds HelpCenter and HCK counts');
check_result(strpos($GLOBALS['wpdb']->queries[1], "status IN ('active','waiting_agent')") !== false, 'HelpCenter workload excludes waiting_customer and legacy pending_email states');
check_result(strpos($GLOBALS['wpdb']->queries[3], "status IN ('open','in_progress')") !== false, 'HCK workload excludes awaiting_reply while the customer is expected to respond');
check_result(strpos($hc_live_source, "CASE WHEN status IN ('pending_email','waiting_customer') THEN status ELSE 'active' END") !== false, 'automatic assignment preserves HelpCenter cases waiting for the customer');
check_result(strpos($hc_portal_source, '$target_requires_capacity') !== false && strpos($hc_portal_source, "array('queued','active','waiting_agent')") !== false, 'HelpCenter transfers enforce capacity only when the target receives actionable work');
check_result(strpos($hck_ajax_source, '$ticket_requires_capacity = in_array((string) $current_ticket->status, array(\'open\',\'in_progress\'), true);') !== false, 'HCK transfer capacity checks ignore awaiting_reply');
check_result(strpos($hck_ajax_source, '$hck_reopening_requires_capacity') !== false, 'reopening an HCK ticket into awaiting_reply does not consume a capacity slot');
check_result(strpos($hc_portal_source, "status IN ('active','waiting_agent','waiting_customer','pending_email')") !== false, 'administrator force-logout still returns all assigned waiting conversations safely');
check_result(hck_get_agent_combined_workload_count(42, 123, 456) === 3, 'assignment check excludes the record being reassigned');
check_result(hck_get_agent_shared_capacity(42) === 5, 'explicit HelpCenter capacity is used as the existing shared limit');
check_result(hck_get_agent_shared_capacity(43) === 7, 'HCK per-user capacity is used when no HelpCenter override exists');
check_result(hck_get_agent_shared_capacity(44) === 15, 'unconfigured HCK-only staff retain the 15-ticket default');
check_result(hck_get_agent_shared_capacity(45) === 1, 'unconfigured HelpCenter agents retain the one-conversation default');
HC_Core::$settings['hc_ai_support_agent_ids'] = '46';
check_result(hck_get_agent_shared_capacity(46) === 1, 'agents explicitly enabled for HelpCenter retain its one-conversation default');
check_result(hck_sync_agent_shared_capacity(42, 8) === true, 'capacity can be synchronized for a valid agent');
check_result(hck_get_agent_shared_capacity(42) === 8, 'synchronized capacity is returned by the shared helper');
check_result((int) get_user_meta(42, 'hck_agent_capacity', true) === 8, 'synchronized capacity updates HCK user meta');
$map = json_decode(HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
check_result((int) ($map['42'] ?? 0) === 8, 'synchronized capacity updates HelpCenter settings');
check_result(hck_acquire_agent_capacity_lock(42, 1) === true, 'shared agent workload lock can be acquired');
check_result(hck_release_agent_capacity_lock(42) === true, 'shared agent workload lock can be released');

$GLOBALS['wpdb']->fail_hck_count = true;
check_result(hck_get_agent_combined_workload_count(42) === PHP_INT_MAX, 'database errors fail closed instead of allowing over-assignment');

echo "All shared agent workload tests passed.\n";
