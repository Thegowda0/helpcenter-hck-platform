<?php
/**
 * HelpCenter -> HCK Ticket System integration.
 * HCK remains the authoritative ticket store after an agent conversion.
 */
if (!defined('ABSPATH')) exit;

/**
 * Shared agent identity/presence and product-specific workload primitives.
 *
 * HelpCenter live conversations and HCK tickets remain in separate stores and
 * consume independent capacity limits. A shared per-agent lock serializes
 * concurrent assignment changes without combining the two workload counts.
 */
function hck_support_table_exists($table) {
    static $cache = array();
    global $wpdb;

    $table = (string) $table;
    if ($table === '') return false;
    if (array_key_exists($table, $cache)) return $cache[$table];

    $like = method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($table) : addcslashes($table, '_%\\\\');
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
    $cache[$table] = ($found === $table);
    return $cache[$table];
}


/**
 * Product-specific workload and capacity helpers.
 *
 * Agent identity and availability are shared, but a HelpCenter live conversation
 * must never consume an HCK ticket slot (or vice versa). Only actionable work is
 * counted: HelpCenter active/waiting_agent, HCK open/in_progress.
 */
function hck_get_agent_helpcenter_workload_count($agent_id, $exclude_hc_ticket_id = 0) {
    global $wpdb;
    $agent_id = absint($agent_id);
    if (!$agent_id) return 0;
    $table = $wpdb->prefix . 'hc_ai_escalations';
    if (!hck_support_table_exists($table)) {
        error_log('[HCK workload] HelpCenter workload table is missing: ' . $table);
        return PHP_INT_MAX;
    }
    $sql = "SELECT COUNT(*) FROM {$table} WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent')";
    $args = array($agent_id);
    if (absint($exclude_hc_ticket_id)) {
        $sql .= ' AND id<>%d';
        $args[] = absint($exclude_hc_ticket_id);
    }
    $value = $wpdb->get_var($wpdb->prepare($sql, $args));
    if ($value === null && !empty($wpdb->last_error)) {
        error_log('[HCK workload] HelpCenter workload query failed: ' . $wpdb->last_error);
        return PHP_INT_MAX;
    }
    return max(0, (int) $value);
}

function hck_get_agent_ticket_workload_count($agent_id, $exclude_hck_ticket_id = 0) {
    global $wpdb;
    $agent_id = absint($agent_id);
    if (!$agent_id) return 0;
    $table = $wpdb->prefix . 'hck_tickets';
    if (!hck_support_table_exists($table)) {
        error_log('[HCK workload] HCK ticket workload table is missing: ' . $table);
        return PHP_INT_MAX;
    }
    $sql = "SELECT COUNT(*) FROM {$table}
            WHERE (agent_id=%d OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))
              AND (merged_into IS NULL OR merged_into=0)
              AND status IN ('open','in_progress')";
    $args = array($agent_id, $agent_id);
    if (absint($exclude_hck_ticket_id)) {
        $sql .= ' AND id<>%d';
        $args[] = absint($exclude_hck_ticket_id);
    }
    $value = $wpdb->get_var($wpdb->prepare($sql, $args));
    if ($value === null && !empty($wpdb->last_error)) {
        error_log('[HCK workload] HCK ticket workload query failed: ' . $wpdb->last_error);
        return PHP_INT_MAX;
    }
    return max(0, (int) $value);
}

function hck_get_helpcenter_capacity_settings() {
    global $wpdb;
    if (isset($GLOBALS['hck_helpcenter_capacity_settings_cache'])) {
        return $GLOBALS['hck_helpcenter_capacity_settings_cache'];
    }
    if (empty($wpdb) || empty($wpdb->prefix)) {
        return $GLOBALS['hck_helpcenter_capacity_settings_cache'] = array('verified'=>false,'map'=>array(),'default'=>'');
    }
    $table = $wpdb->prefix . 'hc_settings';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT setting_key,setting_value FROM {$table} WHERE setting_key IN (%s,%s)",
        'hc_ai_support_agent_capacity_json',
        'hc_ai_support_default_workload_capacity'
    ));
    if (($rows === false || $rows === null) && !empty($wpdb->last_error)) {
        error_log('[HCK workload] HelpCenter capacity settings could not be verified: ' . $wpdb->last_error);
        return $GLOBALS['hck_helpcenter_capacity_settings_cache'] = array('verified'=>false,'map'=>array(),'default'=>'');
    }
    $settings = array();
    foreach ((array) $rows as $row) {
        if (is_object($row)) $settings[(string)($row->setting_key ?? '')] = (string)($row->setting_value ?? '');
        elseif (is_array($row)) $settings[(string)($row['setting_key'] ?? '')] = (string)($row['setting_value'] ?? '');
    }
    $map = json_decode((string)($settings['hc_ai_support_agent_capacity_json'] ?? ''), true);
    return $GLOBALS['hck_helpcenter_capacity_settings_cache'] = array(
        'verified'=>true,
        'map'=>is_array($map)?$map:array(),
        'default'=>(string)($settings['hc_ai_support_default_workload_capacity'] ?? ''),
    );
}

/**
 * Resolve a manager/team override without creating a second team store.
 * A blank manager value means that the agent inherits the global product default.
 */
function hck_get_agent_manager_capacity_override($agent_id, $product) {
    $agent_id = absint($agent_id);
    $product = sanitize_key($product);
    if (!$agent_id || !in_array($product, array('helpcenter', 'hck'), true)) return null;
    if (!class_exists('HC_Agent_Team_Management')
        || !is_callable(array('HC_Agent_Team_Management', 'get_agent_manager_id'))) {
        return null;
    }
    $manager_id = absint(HC_Agent_Team_Management::get_agent_manager_id($agent_id));
    if (!$manager_id) return null;
    $meta_key = $product === 'helpcenter'
        ? 'hc_cp_team_helpcenter_capacity'
        : 'hc_cp_team_hck_capacity';
    $raw = get_user_meta($manager_id, $meta_key, true);
    if ($raw === '' || $raw === null) return null;
    $value = absint($raw);
    return ($value >= 1 && $value <= 500) ? $value : null;
}

/** Describe the effective source used by the capacity getters for the Control Panel. */
function hck_get_agent_capacity_source($agent_id, $product) {
    $agent_id = absint($agent_id);
    $product = sanitize_key($product);
    if (!$agent_id || !in_array($product, array('helpcenter', 'hck'), true)) return 'unavailable';
    if ($product === 'helpcenter') {
        $settings = hck_get_helpcenter_capacity_settings();
        if (empty($settings['verified'])) return 'unavailable';
        if (array_key_exists((string) $agent_id, (array) ($settings['map'] ?? array()))) return 'individual';
        return hck_get_agent_manager_capacity_override($agent_id, 'helpcenter') !== null ? 'team' : 'global';
    }
    $saved = get_user_meta($agent_id, 'hck_agent_capacity', true);
    if ($saved !== '' && $saved !== null) return 'individual';
    return hck_get_agent_manager_capacity_override($agent_id, 'hck') !== null ? 'team' : 'global';
}

/**
 * Effective precedence is individual agent override > manager/team override > global default.
 * HelpCenter and HCK resolve their values independently.
 */
function hck_get_agent_helpcenter_capacity($agent_id) {
    $agent_id = absint($agent_id);
    if (!$agent_id) return 1;
    $settings = hck_get_helpcenter_capacity_settings();
    if (empty($settings['verified'])) return 0;
    $map = (array)($settings['map'] ?? array());
    if (array_key_exists((string) $agent_id, $map)) {
        return max(1, min(500, absint($map[(string) $agent_id])));
    }
    $team = hck_get_agent_manager_capacity_override($agent_id, 'helpcenter');
    if ($team !== null) return $team;
    $default = (string)($settings['default'] ?? '');
    return $default !== '' ? max(1, min(500, absint($default))) : 1;
}

function hck_get_agent_ticket_capacity($agent_id) {
    $agent_id = absint($agent_id);
    if (!$agent_id) return 15;
    $saved = get_user_meta($agent_id, 'hck_agent_capacity', true);
    if ($saved !== '' && $saved !== null) return max(1, min(500, absint($saved)));
    $team = hck_get_agent_manager_capacity_override($agent_id, 'hck');
    if ($team !== null) return $team;
    $default = function_exists('hck_get_setting')
        ? hck_get_setting('hck_default_agent_capacity', '15')
        : '15';
    $default = absint($default);
    return max(1, min(500, $default ?: 15));
}

function hck_sync_agent_helpcenter_capacity($agent_id, $capacity) {
    global $wpdb;
    $agent_id = absint($agent_id);
    $capacity = max(1, min(500, absint($capacity)));
    if (!$agent_id || !get_userdata($agent_id) || !class_exists('HC_Core')) return false;
    $table = $wpdb->prefix . 'hc_settings';
    $stored = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$table} WHERE setting_key=%s LIMIT 1", 'hc_ai_support_agent_capacity_json'));
    $map = json_decode((string) $stored, true);
    if (!is_array($map)) $map = array();
    $map[(string) $agent_id] = $capacity;
    HC_Core::update_setting('hc_ai_support_agent_capacity_json', wp_json_encode($map));
    $verify = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$table} WHERE setting_key=%s LIMIT 1", 'hc_ai_support_agent_capacity_json'));
    $verify = json_decode((string) $verify, true);
    $saved = is_array($verify) && (int) ($verify[(string) $agent_id] ?? 0) === $capacity;
    if ($saved && isset($GLOBALS['hck_helpcenter_capacity_settings_cache']) && is_array($GLOBALS['hck_helpcenter_capacity_settings_cache'])) {
        $GLOBALS['hck_helpcenter_capacity_settings_cache']['map'] = $verify;
    }
    if ($saved && function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
    return $saved;
}


function hck_clear_agent_helpcenter_capacity_override($agent_id) {
    global $wpdb;
    $agent_id = absint($agent_id);
    if (!$agent_id || !get_userdata($agent_id) || !class_exists('HC_Core')) return false;
    $settings = hck_get_helpcenter_capacity_settings();
    if (empty($settings['verified'])) return false;
    $map = (array) ($settings['map'] ?? array());
    unset($map[(string) $agent_id]);
    $value = wp_json_encode($map);
    if (!HC_Core::update_setting('hc_ai_support_agent_capacity_json', $value)) return false;
    $table = $wpdb->prefix . 'hc_settings';
    $wpdb->last_error = '';
    $verified = $wpdb->get_var($wpdb->prepare(
        "SELECT setting_value FROM {$table} WHERE setting_key=%s LIMIT 1",
        'hc_ai_support_agent_capacity_json'
    ));
    $decoded = json_decode((string) $verified, true);
    if (!empty($wpdb->last_error) || !is_array($decoded) || array_key_exists((string) $agent_id, $decoded)) return false;
    $GLOBALS['hck_helpcenter_capacity_settings_cache']['map'] = $decoded;
    if (function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
    if (class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
    return true;
}

function hck_clear_agent_ticket_capacity_override($agent_id) {
    $agent_id = absint($agent_id);
    if (!$agent_id || !get_userdata($agent_id)) return false;
    delete_user_meta($agent_id, 'hck_agent_capacity');
    $saved = get_user_meta($agent_id, 'hck_agent_capacity', true);
    $cleared = ($saved === '' || $saved === null);
    if ($cleared && function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
    return $cleared;
}

function hck_sync_agent_ticket_capacity($agent_id, $capacity) {
    $agent_id = absint($agent_id);
    $capacity = max(1, min(500, absint($capacity)));
    if (!$agent_id || !get_userdata($agent_id)) return false;
    update_user_meta($agent_id, 'hck_agent_capacity', $capacity);
    $saved = (int) get_user_meta($agent_id, 'hck_agent_capacity', true) === $capacity;
    if ($saved && function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
    return $saved;
}

/** Return enabled, online, available agents; availability remains one shared status. */
function hck_get_online_support_agents() {
    static $eligible_ids = null;
    global $wpdb;
    if (!class_exists('HC_Core')) return array();

    // Resolve WordPress role/capability membership once per request. Presence is
    // intentionally queried fresh so agents going offline are never assigned work.
    if ($eligible_ids === null) {
        $ids = array();
        $configured = preg_split('/[,;\\s]+/', (string) HC_Core::get_setting('hc_ai_support_agent_ids', ''));
        $ids = array_merge($ids, array_map('absint', (array) $configured));
        foreach (array('administrator','shop_manager','hc_support_agent') as $role) {
            $ids = array_merge($ids, array_map('absint', (array) get_users(array('role'=>$role,'fields'=>'ID','number'=>500))));
        }
        foreach (array('manage_options','manage_woocommerce','hck_reply_tickets') as $cap) {
            $ids = array_merge($ids, array_map('absint', (array) get_users(array('capability'=>$cap,'fields'=>'ID','number'=>500))));
        }
        // HelpCenter-only portal/escalation capabilities are not HCK grants.
        // Keep only users accepted by the same HCK-specific authorization helper.
        $eligible_ids = array_values(array_filter(array_unique(array_filter($ids)), static function($id) {
            return function_exists('hck_user_is_agent') && hck_user_is_agent($id);
        }));
    }
    if (!$eligible_ids) return array();

    $presence = $wpdb->prefix . 'hc_ai_support_presence';
    if (!hck_support_table_exists($presence)) return array();
    $marks = implode(',', array_fill(0, count($eligible_ids), '%d'));
    $cutoff = wp_date('Y-m-d H:i:s', time() - 35);
    $sql = $wpdb->prepare(
        "SELECT user_id,last_seen,cooldown_until FROM {$presence}
         WHERE is_available=1 AND force_logged_out=0 AND last_seen >= %s
           AND (cooldown_until IS NULL OR cooldown_until <= %s)
           AND user_id IN ({$marks})",
        array_merge(array($cutoff, current_time('mysql')), $eligible_ids)
    );
    $rows = $wpdb->get_results($sql);
    $out = array();
    foreach ((array) $rows as $row) {
        $uid = absint($row->user_id);
        if ($uid && get_userdata($uid)) {
            // HCK queue participation is checked independently from HelpCenter.
            // Existing ownership is untouched; this only removes excluded agents
            // from the automatic new-ticket candidate pool.
            if (class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::is_queue_excluded($uid,'hck')) continue;
            $out[$uid] = (string) $row->last_seen;
        }
    }
    return $out;
}

/**
 * Return the shared queue-aging interval. Disabled by default so existing
 * installations retain their current stored-priority ordering.
 */
function hck_get_support_queue_aging_interval_minutes() {
    if (!class_exists('HC_Core') || !method_exists('HC_Core', 'get_setting')) return 0;
    if ((string) HC_Core::get_setting('hc_ai_support_queue_aging_enabled', '0') !== '1') return 0;
    return max(1, min(1440, absint(HC_Core::get_setting('hc_ai_support_queue_aging_interval_minutes', '30')) ?: 30));
}

/**
 * Build the same priority order for HelpCenter and HCK. The supplied timestamp
 * expression is restricted to the two product-owned queue clocks. When aging
 * is enabled, each complete interval improves the effective rank by one level,
 * capped at Urgent. This expression is used only for ordering; source priority
 * fields and ticket records are never rewritten.
 */
function hck_get_support_queue_priority_order_sql($timestamp_expression) {
    $allowed_timestamps = array('created_at', 'COALESCE(queue_started_at,created_at)');
    if (!in_array($timestamp_expression, $allowed_timestamps, true)) $timestamp_expression = 'created_at';

    $priority_rank = "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END";
    $interval = hck_get_support_queue_aging_interval_minutes();
    if ($interval < 1) {
        return $priority_rank . " ASC, {$timestamp_expression} ASC";
    }

    $effective_rank = "GREATEST(0,{$priority_rank}-FLOOR(GREATEST(0,TIMESTAMPDIFF(MINUTE,{$timestamp_expression},%s)) / {$interval}))";
    return $effective_rank . " ASC, {$timestamp_expression} ASC";
}


/**
 * Build 30-day first-response performance for the supplied agents.
 *
 * The two ticket products remain separate sources. Results are aggregated by
 * agent only for routing tie-breaks; no ticket, SLA or transcript data is
 * rewritten. Agents without enough completed first-response samples are neutral.
 */
function hck_get_support_agent_response_performance($agent_ids) {
    static $cache = array();
    global $wpdb;

    $agent_ids = array_values(array_unique(array_filter(array_map('absint', (array) $agent_ids))));
    sort($agent_ids, SORT_NUMERIC);
    if (!$agent_ids) return array();

    $cache_key = implode(',', $agent_ids);
    if (isset($cache[$cache_key])) return $cache[$cache_key];

    $placeholders = implode(',', array_fill(0, count($agent_ids), '%d'));
    $now = function_exists('current_time') ? current_time('timestamp', true) : time();
    $window = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
    $cutoff = function_exists('wp_date')
        ? wp_date('Y-m-d H:i:s', $now - (30 * $window))
        : gmdate('Y-m-d H:i:s', $now - (30 * $window));
    $totals = array();

    $merge_rows = function($rows) use (&$totals) {
        foreach ((array) $rows as $row) {
            $agent_id = absint($row['agent_id'] ?? 0);
            $samples = max(0, (int) ($row['sample_count'] ?? 0));
            $average = $row['avg_seconds'] ?? null;
            if (!$agent_id || !$samples || !is_numeric($average)) continue;
            if (!isset($totals[$agent_id])) $totals[$agent_id] = array('samples' => 0, 'total_seconds' => 0.0);
            $totals[$agent_id]['samples'] += $samples;
            $totals[$agent_id]['total_seconds'] += max(0, (float) $average) * $samples;
        }
    };

    $hck_table = $wpdb->prefix . 'hck_tickets';
    if (hck_support_table_exists($hck_table)) {
        $agent_expression = 'COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))';
        $sql = "SELECT {$agent_expression} AS agent_id,
                       COUNT(*) AS sample_count,
                       AVG(TIMESTAMPDIFF(SECOND,created_at,sla_first_responded_at)) AS avg_seconds
                FROM {$hck_table}
                WHERE {$agent_expression} IN ({$placeholders})
                  AND (merged_into IS NULL OR merged_into=0)
                  AND created_at >= %s
                  AND sla_first_responded_at IS NOT NULL
                  AND sla_first_responded_at > created_at
                GROUP BY {$agent_expression}";
        $merge_rows($wpdb->get_results($wpdb->prepare($sql, array_merge($agent_ids, array($cutoff))), ARRAY_A));
    }

    $hc_table = $wpdb->prefix . 'hc_ai_escalations';
    $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
    if (hck_support_table_exists($hc_table) && hck_support_table_exists($hc_messages)) {
        // Use the first public agent message from the currently assigned agent.
        // The ticket index narrows each correlated message lookup to one ticket.
        $sql = "SELECT response_rows.agent_id,
                       COUNT(*) AS sample_count,
                       AVG(TIMESTAMPDIFF(SECOND,response_rows.created_at,response_rows.first_response_at)) AS avg_seconds
                FROM (
                    SELECT t.assigned_agent_id AS agent_id,
                           t.created_at,
                           (SELECT MIN(m.created_at)
                            FROM {$hc_messages} m
                            WHERE m.ticket_id=t.id
                              AND m.sender_type='agent'
                              AND m.sender_user_id=t.assigned_agent_id) AS first_response_at
                    FROM {$hc_table} t
                    WHERE t.assigned_agent_id IN ({$placeholders})
                      AND t.created_at >= %s
                ) response_rows
                WHERE response_rows.first_response_at IS NOT NULL
                  AND response_rows.first_response_at >= response_rows.created_at
                GROUP BY response_rows.agent_id";
        $merge_rows($wpdb->get_results($wpdb->prepare($sql, array_merge($agent_ids, array($cutoff))), ARRAY_A));
    }

    $result = array();
    foreach ($totals as $agent_id => $total) {
        $samples = (int) $total['samples'];
        if ($samples < 1) continue;
        $result[(int) $agent_id] = array(
            'samples' => $samples,
            'avg_response_seconds' => $total['total_seconds'] / $samples,
        );
    }
    $cache[$cache_key] = $result;
    return $result;
}

/**
 * Return the shared agent-distribution strategy.
 *
 * The historical least_workload value means lowest raw active count and is
 * intentionally mapped to lowest_count so existing installations keep their
 * current assignment behavior until an administrator selects another mode.
 */
function hck_get_support_routing_strategy() {
    if (!class_exists('HC_Core') || !method_exists('HC_Core', 'get_setting')) return 'lowest_count';
    $stored = (string) HC_Core::get_setting('hc_ai_support_assignment_strategy', 'least_workload');
    if ($stored === 'capacity_balanced' || $stored === 'capacity_performance') return $stored;
    return 'lowest_count';
}

/**
 * Compare eligible agents using one strategy for HelpCenter and HCK.
 *
 * Capacity strategies choose lower utilization first, then lower active count.
 * The optional performance mode compares 30-day first-response averages only
 * when both tied candidates have at least five samples. Others remain neutral.
 * Legacy routing chooses lower active count first.
 */
function hck_compare_support_routing_candidates($a, $b) {
    $load_a = max(0, (int) ($a['load'] ?? 0));
    $load_b = max(0, (int) ($b['load'] ?? 0));
    $capacity_a = max(1, (int) ($a['capacity'] ?? 1));
    $capacity_b = max(1, (int) ($b['capacity'] ?? 1));
    $ratio_a = $load_a / $capacity_a;
    $ratio_b = $load_b / $capacity_b;

    $strategy = hck_get_support_routing_strategy();
    if (in_array($strategy, array('capacity_balanced','capacity_performance'), true)) {
        $primary = $ratio_a <=> $ratio_b;
        $secondary = $load_a <=> $load_b;
    } else {
        $primary = $load_a <=> $load_b;
        $secondary = $ratio_a <=> $ratio_b;
    }

    if ($primary !== 0) return $primary;
    if ($secondary !== 0) return $secondary;

    if ($strategy === 'capacity_performance') {
        $samples_a = max(0, (int) ($a['response_samples'] ?? 0));
        $samples_b = max(0, (int) ($b['response_samples'] ?? 0));
        $response_a = $a['avg_response_seconds'] ?? null;
        $response_b = $b['avg_response_seconds'] ?? null;
        // Do not prefer an experienced agent over a new/low-sample agent.
        if ($samples_a >= 5 && $samples_b >= 5 && is_numeric($response_a) && is_numeric($response_b)) {
            $performance = (float) $response_a <=> (float) $response_b;
            if ($performance !== 0) return $performance;
        }
    }

    $fairness_a = isset($a['fairness_rank']) ? max(0, (int) $a['fairness_rank']) : PHP_INT_MAX;
    $fairness_b = isset($b['fairness_rank']) ? max(0, (int) $b['fairness_rank']) : PHP_INT_MAX;
    if ($fairness_a !== $fairness_b) return $fairness_a <=> $fairness_b;

    return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
}

/**
 * Assign the oldest unassigned actionable HCK tickets to online agents using
 * HCK ticket workload/capacity only. A per-agent database lock and
 * fresh eligibility/workload checks protect simultaneous assignment requests.
 * Queue candidates remain unassigned when no eligible agent is ready and are retried on recovery.
 */
function hck_dispatch_unassigned_tickets($limit = 20, $trigger = 'event') {
    static $running = false;
    global $wpdb;

    $limit = max(1, min(50, absint($limit) ?: 20));
    $trigger = sanitize_key((string) $trigger);
    if ($trigger === '') $trigger = 'event';
    $table = $wpdb->prefix . 'hck_tickets';
    $where = "(agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)
              AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')";
    $started_at = current_time('mysql');
    $started_clock = microtime(true);
    $assigned = 0;
    $stats = array(
        'trigger_name' => substr($trigger, 0, 40),
        'started_at' => $started_at,
        'batch_limit' => $limit,
        'queue_before' => 0,
        'queue_after' => 0,
        'tickets_examined' => 0,
        'online_agents' => 0,
        'candidate_checks' => 0,
        'capacity_blocked' => 0,
        'workload_unavailable' => 0,
        'lock_conflicts' => 0,
        'presence_rechecks_failed' => 0,
        'capacity_rechecks_failed' => 0,
        'conditional_write_conflicts' => 0,
        'database_write_errors' => 0,
        'assigned_count' => 0,
        'details' => array(),
    );
    $queue_count = function() use ($wpdb, $table, $where) {
        $value = $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        if ($value === null && !empty($wpdb->last_error)) return null;
        return max(0, (int) $value);
    };
    $finish = function($outcome, $error_type = '') use (&$stats, $started_clock) {
        $stats['outcome'] = sanitize_key((string) $outcome);
        $stats['error_type'] = sanitize_key((string) $error_type);
        $stats['finished_at'] = current_time('mysql');
        $stats['duration_ms'] = max(0, (int) round((microtime(true) - $started_clock) * 1000));
        if (function_exists('hck_record_dispatch_run')) hck_record_dispatch_run($stats);
    };

    if (!hck_support_table_exists($table)) {
        $finish('ticket_table_missing', 'missing_table');
        return 0;
    }

    $queue_before = $queue_count();
    if ($queue_before === null) {
        $finish('queue_read_failed', 'wpdb_query_error');
        return 0;
    }
    $stats['queue_before'] = $queue_before;
    $stats['queue_after'] = $queue_before;

    // Do not generate idle history rows on every minute cron tick.
    if ($queue_before < 1) return 0;

    if ($running) {
        $finish('reentrant_skipped');
        return 0;
    }

    $assignment_default = function_exists('hc_platform_auto_assignment_default')
        ? hc_platform_auto_assignment_default('hck')
        : '1';
    if (function_exists('hck_get_setting')
        && (string) hck_get_setting('hck_auto_assign_enabled', $assignment_default) !== '1') {
        $finish('automatic_assignment_disabled');
        return 0;
    }

    $running = true;
    try {
        $aging_interval = hck_get_support_queue_aging_interval_minutes();
        $priority_order = hck_get_support_queue_priority_order_sql('created_at');
        $ticket_query = "SELECT id FROM {$table}
             WHERE {$where}
             ORDER BY {$priority_order}, id ASC
             LIMIT %d";
        $ticket_ids = $aging_interval > 0
            ? $wpdb->get_col($wpdb->prepare($ticket_query, current_time('mysql'), $limit))
            : $wpdb->get_col($wpdb->prepare($ticket_query, $limit));
        if ($ticket_ids === null && !empty($wpdb->last_error)) {
            $finish('queue_sample_failed', 'wpdb_query_error');
            return 0;
        }
        $ticket_ids = array_values(array_filter(array_map('absint', (array) $ticket_ids)));
        if (!$ticket_ids) {
            $after = $queue_count();
            if ($after !== null) $stats['queue_after'] = $after;
            $finish($after === 0 ? 'queue_drained_before_dispatch' : 'queue_sample_empty');
            return 0;
        }

        $stats['details'] = array(
            'queue_aging_interval_minutes' => max(0, (int) $aging_interval),
            'routing_strategy' => function_exists('hck_get_support_routing_strategy')
                ? sanitize_key(hck_get_support_routing_strategy())
                : 'default',
            'sampled_tickets' => count($ticket_ids),
        );

        $loads = array();
        $capacities = array();
        $initial_online = (array) hck_get_online_support_agents();
        $stats['online_agents'] = count($initial_online);
        $routing_performance = ($ticket_ids && $initial_online && function_exists('hck_get_support_routing_strategy')
            && hck_get_support_routing_strategy() === 'capacity_performance'
            && function_exists('hck_get_support_agent_response_performance'))
                ? hck_get_support_agent_response_performance(array_keys($initial_online))
                : array();
        foreach ($initial_online as $agent_id => $last_seen) {
            $loads[$agent_id] = hck_get_agent_ticket_workload_count($agent_id);
            $capacities[$agent_id] = hck_get_agent_ticket_capacity($agent_id);
        }

        // Assignment ownership and its audit row must commit together.
        // Check both engines once per dispatch run rather than once per ticket.
        foreach (array($table, $wpdb->prefix . 'hck_ticket_logs') as $transaction_table) {
            $wpdb->last_error = '';
            $table_status = $wpdb->get_row($wpdb->prepare(
                'SHOW TABLE STATUS WHERE Name = %s',
                $transaction_table
            ));
            if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
                $stats['database_write_errors']++;
                $stats['error_type'] = 'transaction_storage_unavailable';
                error_log('[HCK assignment] Dispatcher requires InnoDB for ' . $transaction_table . '.');
                $finish('database_write_failed', 'transaction_storage_unavailable');
                return 0;
            }
        }

        $stop_dispatch = false;
        foreach ($ticket_ids as $ticket_id) {
            $stats['tickets_examined']++;
            $online = (array) hck_get_online_support_agents();
            if (!$online) {
                if ($stats['online_agents'] > 0) $stats['presence_rechecks_failed']++;
                break;
            }

            // Rotate exact workload ties by ticket ID. This prevents repeated
            // dispatch invocations from always favoring the lowest agent ID.
            $online_ids = array_values(array_filter(array_map('absint', array_keys($online))));
            sort($online_ids, SORT_NUMERIC);
            $online_count = count($online_ids);
            $fairness_ranks = array();
            if ($online_count > 0) {
                $rotation_offset = (absint($ticket_id) - 1) % $online_count;
                for ($rank = 0; $rank < $online_count; $rank++) {
                    $rotated_id = $online_ids[($rotation_offset + $rank) % $online_count];
                    $fairness_ranks[$rotated_id] = $rank;
                }
            }

            $candidates = array();
            foreach ($online as $agent_id => $last_seen) {
                $agent_id = absint($agent_id);
                if (!$agent_id) continue;
                $stats['candidate_checks']++;
                if (!array_key_exists($agent_id, $loads)) {
                    $loads[$agent_id] = hck_get_agent_ticket_workload_count($agent_id);
                    $capacities[$agent_id] = hck_get_agent_ticket_capacity($agent_id);
                }
                $load = (int) $loads[$agent_id];
                $capacity = max(1, (int) $capacities[$agent_id]);
                if ($load >= PHP_INT_MAX) {
                    $stats['workload_unavailable']++;
                    continue;
                }
                if ($load >= $capacity) {
                    $stats['capacity_blocked']++;
                    continue;
                }
                $performance = $routing_performance[$agent_id] ?? array();
                $candidates[] = array(
                    'id' => $agent_id,
                    'load' => $load,
                    'capacity' => $capacity,
                    'ratio' => $load / max(1, $capacity),
                    'seen' => (string) $last_seen,
                    'response_samples' => (int) ($performance['samples'] ?? 0),
                    'avg_response_seconds' => $performance['avg_response_seconds'] ?? null,
                    'fairness_rank' => $fairness_ranks[$agent_id] ?? PHP_INT_MAX,
                );
            }
            usort($candidates, 'hck_compare_support_routing_candidates');
            if (!$candidates) break;

            $did_assign = false;
            $ticket_no_longer_assignable = false;
            foreach ($candidates as $candidate) {
                $agent_id = (int) $candidate['id'];
                if (!hck_acquire_agent_capacity_lock($agent_id, 2)) {
                    $stats['lock_conflicts']++;
                    continue;
                }

                $transaction_started = false;
                $log_id = 0;
                $load = PHP_INT_MAX;
                $capacity = max(1, (int) ($candidate['capacity'] ?? 1));
                try {
                    if ($wpdb->query('START TRANSACTION') === false) {
                        $stats['database_write_errors']++;
                        $stats['error_type'] = 'transaction_start_failed';
                        $stop_dispatch = true;
                        continue;
                    }
                    $transaction_started = true;

                    // Lock the queued ticket before checking it again. This
                    // prevents another worker/status action changing it between
                    // candidate selection and the assignment/audit transaction.
                    $wpdb->last_error = '';
                    $locked_ticket = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$table} WHERE id = %d FOR UPDATE",
                        $ticket_id
                    ));
                    if (!empty($wpdb->last_error)) {
                        $stats['database_write_errors']++;
                        $stats['error_type'] = 'ticket_lock_failed';
                        $stop_dispatch = true;
                        continue;
                    }
                    if (!$locked_ticket
                        || !empty($locked_ticket->merged_into)
                        || !in_array((string) ($locked_ticket->status ?? ''), array('open', 'in_progress'), true)
                        || !empty($locked_ticket->agent_id)
                        || !empty($locked_ticket->assigned_to)) {
                        $stats['conditional_write_conflicts']++;
                        $ticket_no_longer_assignable = true;
                        continue;
                    }

                    // Presence, HCK workload and capacity are all refreshed
                    // while the shared HelpCenter/HCK agent lock is held.
                    $fresh_online = (array) hck_get_online_support_agents();
                    if (!isset($fresh_online[$agent_id])) {
                        $stats['presence_rechecks_failed']++;
                        continue;
                    }

                    $load = (int) hck_get_agent_ticket_workload_count($agent_id);
                    $capacity = max(1, (int) hck_get_agent_ticket_capacity($agent_id));
                    if ($load >= PHP_INT_MAX) {
                        $stats['workload_unavailable']++;
                        $loads[$agent_id] = $load;
                        $capacities[$agent_id] = $capacity;
                        continue;
                    }
                    if ($load >= $capacity) {
                        $stats['capacity_rechecks_failed']++;
                        $loads[$agent_id] = $load;
                        $capacities[$agent_id] = $capacity;
                        continue;
                    }

                    $now = current_time('mysql');
                    $updated = $wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET agent_id=%d,assigned_to=%d,updated_at=%s
                         WHERE id=%d AND (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)
                           AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')",
                        $agent_id, $agent_id, $now, $ticket_id
                    ));
                    if ($updated === false) {
                        $stats['database_write_errors']++;
                        $stats['error_type'] = 'ticket_assignment_write_failed';
                        $stop_dispatch = true;
                        continue;
                    }
                    if ($updated !== 1) {
                        $stats['conditional_write_conflicts']++;
                        $ticket_no_longer_assignable = true;
                        continue;
                    }

                    $agent = get_userdata($agent_id);
                    $agent_name = $agent ? (string) ($agent->display_name ?: $agent->user_login) : 'Support agent';
                    $log_saved = $wpdb->insert($wpdb->prefix . 'hck_ticket_logs', array(
                        'ticket_id' => $ticket_id,
                        'user_id' => 0,
                        'action' => 'auto_assigned',
                        'details' => 'Automatically assigned to ' . $agent_name . ' by the HCK workload router.',
                        'created_at' => $now,
                    ));
                    $log_id = $log_saved === 1 ? (int) $wpdb->insert_id : 0;
                    if (!$log_id) {
                        $stats['database_write_errors']++;
                        $stats['error_type'] = 'assignment_audit_write_failed';
                        $stop_dispatch = true;
                        continue;
                    }

                    $commit_result = $wpdb->query('COMMIT');
                    if ($commit_result === false) {
                        // A lost COMMIT response is ambiguous. Confirm both
                        // durable markers before reporting an assignment.
                        $wpdb->query('ROLLBACK');
                        $transaction_started = false;
                        $wpdb->last_error = '';
                        $verify_ticket = $wpdb->get_row($wpdb->prepare(
                            "SELECT agent_id,assigned_to FROM {$table} WHERE id=%d",
                            $ticket_id
                        ));
                        $ticket_read_error = (string) $wpdb->last_error;
                        $wpdb->last_error = '';
                        $verify_log = $wpdb->get_var($wpdb->prepare(
                            "SELECT id FROM {$wpdb->prefix}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s",
                            $log_id,
                            $ticket_id,
                            'auto_assigned'
                        ));
                        $log_read_error = (string) $wpdb->last_error;
                        if ($ticket_read_error !== '' || !$verify_ticket
                            || (int) $verify_ticket->agent_id !== $agent_id
                            || (int) $verify_ticket->assigned_to !== $agent_id
                            || $log_read_error !== '' || (int) $verify_log !== $log_id) {
                            $stats['database_write_errors']++;
                            $stats['error_type'] = 'assignment_commit_unconfirmed';
                            $stop_dispatch = true;
                            continue;
                        }
                    }

                    $transaction_started = false;
                    $loads[$agent_id] = $load + 1;
                    $capacities[$agent_id] = $capacity;
                    $stats['assigned_count']++;
                    $assigned++;
                    $did_assign = true;
                } catch (Throwable $error) {
                    if ($transaction_started) {
                        $wpdb->query('ROLLBACK');
                        $transaction_started = false;
                    }
                    $stats['database_write_errors']++;
                    $stats['error_type'] = 'dispatcher_assignment_exception';
                    $stop_dispatch = true;
                    error_log('[HCK assignment] Dispatcher assignment transaction failed; ticket=' . (int) $ticket_id . '; agent=' . (int) $agent_id . '; exception=' . get_class($error));
                } finally {
                    if ($transaction_started) $wpdb->query('ROLLBACK');
                    hck_release_agent_capacity_lock($agent_id);
                }

                if ($did_assign) {
                    if (function_exists('hck_cf_live_enqueue_record')) {
                        hck_cf_live_enqueue_record('hck_ticket', $ticket_id);
                        hck_cf_live_enqueue_record('hck_log', $log_id);
                    }
                    if (function_exists('hck_notify_agent_ticket_assigned')) {
                        hck_notify_agent_ticket_assigned($ticket_id, $agent_id);
                    }
                    break;
                }
                if ($stop_dispatch || $ticket_no_longer_assignable) break;
            }
            if ($stop_dispatch) break;
        }
        $queue_after = $queue_count();
        if ($queue_after !== null) $stats['queue_after'] = $queue_after;
        if ($assigned > 0 && class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload');
        if ($stats['assigned_count'] > 0) {
            $outcome = $stats['queue_after'] === 0 ? 'assigned_all' : 'partially_assigned';
        } elseif ($stats['database_write_errors'] > 0) {
            $outcome = 'database_write_failed';
        } elseif ($stats['conditional_write_conflicts'] > 0) {
            $outcome = 'conditional_write_conflict';
        } elseif ($stats['lock_conflicts'] > 0) {
            $outcome = 'lock_contended';
        } elseif ($stats['online_agents'] < 1) {
            $outcome = 'no_online_agents';
        } elseif ($stats['presence_rechecks_failed'] > 0) {
            $outcome = 'presence_changed';
        } elseif ($stats['capacity_rechecks_failed'] > 0) {
            $outcome = 'capacity_changed';
        } elseif ($stats['workload_unavailable'] > 0) {
            $outcome = 'workload_unavailable';
        } elseif ($stats['capacity_blocked'] > 0) {
            $outcome = 'capacity_blocked';
        } elseif ($stats['online_agents'] < 1) {
            $outcome = 'no_online_agents';
        } else {
            $outcome = 'no_assignable_candidates';
        }
        $finish($outcome, (string) ($stats['error_type'] ?? ''));
        return $assigned;
    } catch (Throwable $error) {
        $queue_after = $queue_count();
        if ($queue_after !== null) $stats['queue_after'] = $queue_after;
        $stats['assigned_count'] = $assigned;
        error_log('[HCK assignment] Dispatch run captured exception type=' . get_class($error));
        $finish('dispatcher_exception', get_class($error));
        return $assigned;
    } finally {
        // Never strand this request in a "dispatcher already running" state.
        $running = false;
    }
}

/**
 * Product-specific counts and capacities are the authoritative admission
 * helpers. Combined reporting functions remain for historical analytics only.
 *
 * @deprecated Historical reporting helper only; each product must use its own workload helper.
 * Count work that currently requires agent action across both products.
 *
 * A case waiting for the customer does not consume an active-work slot:
 * HelpCenter waiting_customer/pending_email and HCK awaiting_reply are excluded.
 * When the customer replies, the status returns to an actionable state and
 * the case starts consuming a slot again. Linked HelpCenter conversions are
 * counted only as their live HCK ticket because the source becomes converted.
 *
 * @param int $agent_id
 * @param int $exclude_hc_ticket_id Exclude an HC conversation while checking a transfer/claim.
 * @param int $exclude_hck_ticket_id Exclude an HCK ticket while checking a transfer/claim.
 * @return int PHP_INT_MAX on a database error (fail closed for assignments).
 */
function hck_get_agent_combined_workload_count($agent_id, $exclude_hc_ticket_id = 0, $exclude_hck_ticket_id = 0) {
    global $wpdb;

    $agent_id = absint($agent_id);
    if (!$agent_id) return 0;

    $total = 0;
    $hc_table = $wpdb->prefix . 'hc_ai_escalations';
    if (!hck_support_table_exists($hc_table)) {
        error_log('[HCK workload] Required HelpCenter workload table is missing: ' . $hc_table);
        return PHP_INT_MAX;
    }
    {
        $sql = "SELECT COUNT(*) FROM {$hc_table} WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent')";
        $args = array($agent_id);
        if (absint($exclude_hc_ticket_id)) {
            $sql .= ' AND id<>%d';
            $args[] = absint($exclude_hc_ticket_id);
        }
        $value = $wpdb->get_var($wpdb->prepare($sql, $args));
        if ($value === null && !empty($wpdb->last_error)) {
            error_log('[HCK workload] HelpCenter workload query failed: ' . $wpdb->last_error);
            return PHP_INT_MAX;
        }
        $total += max(0, (int) $value);
    }

    $hck_table = $wpdb->prefix . 'hck_tickets';
    if (!hck_support_table_exists($hck_table)) {
        error_log('[HCK workload] Required HCK workload table is missing: ' . $hck_table);
        return PHP_INT_MAX;
    }
    {
        $sql = "SELECT COUNT(*) FROM {$hck_table}
                WHERE (agent_id=%d OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))
                  AND (merged_into IS NULL OR merged_into=0)
                  AND status IN ('open','in_progress')";
        $args = array($agent_id, $agent_id);
        if (absint($exclude_hck_ticket_id)) {
            $sql .= ' AND id<>%d';
            $args[] = absint($exclude_hck_ticket_id);
        }
        $value = $wpdb->get_var($wpdb->prepare($sql, $args));
        if ($value === null && !empty($wpdb->last_error)) {
            error_log('[HCK workload] HCK workload query failed: ' . $wpdb->last_error);
            return PHP_INT_MAX;
        }
        $total += max(0, (int) $value);
    }

    return $total;
}

/**
 * @deprecated Legacy name retained for compatibility. It now reads HCK-only
 * capacity; HelpCenter must use hck_get_agent_helpcenter_capacity().
 */
function hck_get_agent_shared_capacity($agent_id) {
    return hck_get_agent_ticket_capacity($agent_id);
}

/**
 * @deprecated Legacy name retained for compatibility. It now writes HCK-only
 * capacity; HelpCenter capacity must be changed with hck_sync_agent_helpcenter_capacity().
 */
function hck_sync_agent_shared_capacity($agent_id, $capacity) {
    return hck_sync_agent_ticket_capacity($agent_id, $capacity);
}

/**
 * Backwards-compatible HCK-only workload aliases.
 *
 * Older HCK modules use the generic function names. They now resolve to the
 * HCK product's own actionable workload and capacity. HelpCenter admission
 * must call the explicit hck_get_agent_helpcenter_* helpers instead.
 */
function hck_get_agent_workload_count($agent_id, $exclude_hc_ticket_id = 0, $exclude_hck_ticket_id = 0) {
    // The second argument is retained for signature compatibility with older
    // cross-product callers; HCK tickets are excluded only by the third argument.
    return hck_get_agent_ticket_workload_count($agent_id, $exclude_hck_ticket_id);
}

function hck_get_agent_workload_capacity($agent_id) {
    // Legacy generic alias is now HCK-only. HelpCenter code uses its
    // explicit hck_get_agent_helpcenter_capacity() helper.
    return hck_get_agent_ticket_capacity($agent_id);
}

function hck_sync_agent_workload_capacity($agent_id, $capacity) {
    $saved = hck_sync_agent_ticket_capacity($agent_id, $capacity);
    if ($saved && function_exists('hck_request_support_assignment_recovery')) {
        hck_request_support_assignment_recovery(2);
    }
    return $saved;
}

/**
 * Request one deduplicated retry after a workload-changing event.
 * Both products retain their independent dispatcher, queue and assignment policy.
 */
function hck_request_support_assignment_recovery($delay_seconds = 2) {
    if (!function_exists('wp_schedule_single_event')) return false;
    $hook = 'hck_support_assignment_recovery';
    if (function_exists('wp_next_scheduled') && wp_next_scheduled($hook)) return true;

    $delay = max(1, min(30, absint($delay_seconds)));
    $scheduled = wp_schedule_single_event(time() + $delay, $hook, array(), true);
    if (function_exists('is_wp_error') && is_wp_error($scheduled)) {
        error_log('[Support assignment recovery] Could not schedule retry: ' . $scheduled->get_error_message());
        return false;
    }
    return $scheduled !== false;
}

/** Run both original dispatchers; their own locks and policies remain authoritative. */
function hck_run_support_assignment_recovery() {
    static $running = false;
    if ($running) return;
    $running = true;
    try {
        if (function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'shared_recovery');
        if (class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
    } catch (Throwable $error) {
        $message = substr(preg_replace('/[\\r\\n\\t]+/', ' ', (string) $error->getMessage()), 0, 350);
        error_log('[Support assignment recovery] ' . get_class($error) . ': ' . $message);
    } finally {
        $running = false;
    }
}
add_action('hck_support_assignment_recovery', 'hck_run_support_assignment_recovery');

/**
 * Serialize assignment checks and writes for one agent across both products.
 * MySQL releases named locks automatically if the request connection closes.
 */
function hck_acquire_agent_capacity_lock($agent_id, $wait_seconds = 3) {
    global $wpdb;
    $agent_id = absint($agent_id);
    if (!$agent_id) return false;
    $lock_name = 'hck_capacity_' . substr(hash('sha256', $wpdb->prefix . '|' . $agent_id), 0, 40);
    $result = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)', $lock_name, max(0, min(10, absint($wait_seconds)))));
    return (string) $result === '1';
}

function hck_release_agent_capacity_lock($agent_id) {
    global $wpdb;
    $agent_id = absint($agent_id);
    if (!$agent_id) return false;
    $lock_name = 'hck_capacity_' . substr(hash('sha256', $wpdb->prefix . '|' . $agent_id), 0, 40);
    return (string) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name)) === '1';
}

class HCK_HelpCenter_Integration {
    const VERSION = '1.6.2';

    public static function register() {
        add_action('init', array(__CLASS__, 'install'), 7);
        add_action('wp_ajax_hc_ai_escalation_convert_hck', array(__CLASS__, 'ajax_convert'));
        add_action('wp_ajax_hck_resend_guest_access', array(__CLASS__, 'ajax_resend_guest_access'));
        add_action('template_redirect', array(__CLASS__, 'claim_route'), 0);
        add_action('init', array(__CLASS__, 'register_rewrite'), 4);
        add_filter('query_vars', array(__CLASS__, 'query_vars'));
    }

    public static function install() {
        if (get_option('hck_hc_integration_version') === self::VERSION) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $p = $wpdb->prefix;
        dbDelta("CREATE TABLE {$p}hck_hc_links (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            hc_ticket_id bigint(20) unsigned NOT NULL,
            hck_ticket_id bigint(20) unsigned NOT NULL,
            conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
            idempotency_key varchar(80) NOT NULL,
            converted_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY hc_ticket_id (hc_ticket_id),
            KEY hck_ticket_id (hck_ticket_id),
            UNIQUE KEY idempotency_key (idempotency_key)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hck_ticket_sequences (
            year smallint(4) unsigned NOT NULL,
            last_number bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (year)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hck_guest_claims (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            email varchar(190) NOT NULL,
            token_hash char(64) NOT NULL,
            expires_at datetime NOT NULL,
            claimed_at datetime NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY ticket_id (ticket_id),
            UNIQUE KEY token_hash (token_hash),
            KEY email (email)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hck_guest_access_tokens (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            email varchar(190) NOT NULL,
            token_hash char(64) NOT NULL,
            otp_hash varchar(255) NOT NULL DEFAULT '',
            otp_expires_at datetime NULL,
            otp_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            otp_sent_at datetime NULL,
            expires_at datetime NOT NULL,
            used_at datetime NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY token_hash (token_hash),
            KEY ticket_id (ticket_id),
            KEY email (email),
            KEY expires_at (expires_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hck_guest_sessions (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            email varchar(190) NOT NULL,
            token_hash char(64) NOT NULL,
            expires_at datetime NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY token_hash (token_hash),
            KEY ticket_id (ticket_id),
            KEY expires_at (expires_at)
        ) {$charset};");
        $tickets = $p . 'hck_tickets';
        $messages = $p . 'hck_ticket_messages';
        self::ensure_column($tickets, 'customer_email', "VARCHAR(190) NOT NULL DEFAULT ''");
        self::ensure_column($tickets, 'customer_name', "VARCHAR(120) NOT NULL DEFAULT ''");
        self::ensure_column($tickets, 'source', "VARCHAR(32) NOT NULL DEFAULT 'portal'");
        self::ensure_column($tickets, 'hc_ticket_id', "BIGINT(20) UNSIGNED DEFAULT NULL");
        self::ensure_column($tickets, 'ticket_type', "VARCHAR(8) NOT NULL DEFAULT 'tc'");
        self::ensure_column($tickets, 'ticket_sequence', "BIGINT(20) UNSIGNED NOT NULL DEFAULT 0");
        $seq_v2=$p.'hck_ticket_sequences_v2';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$seq_v2))!==$seq_v2) $wpdb->query("CREATE TABLE `{$seq_v2}` (year smallint(4) unsigned NOT NULL,ticket_type varchar(8) NOT NULL,last_number bigint(20) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (year,ticket_type)) {$charset}");
        $wpdb->query("UPDATE {$tickets} SET ticket_type=CASE WHEN source LIKE 'helpcenter%' THEN 'hc' ELSE 'tc' END WHERE ticket_sequence=0");
        $legacy=$wpdb->get_results("SELECT id,created_at,ticket_number,ticket_type FROM {$tickets} WHERE ticket_sequence=0");
        foreach ((array)$legacy as $legacy_row) { $seq=0; if (preg_match('/-(\\d{6,})/',(string)$legacy_row->ticket_number,$mm)) $seq=(int)$mm[1]; if($seq<1)$seq=(int)$legacy_row->id; $wpdb->update($tickets,array('ticket_sequence'=>$seq),array('id'=>(int)$legacy_row->id)); }
        $wpdb->query("INSERT INTO {$p}hck_ticket_sequences_v2 (year,ticket_type,last_number) SELECT COALESCE(YEAR(created_at),YEAR(CURRENT_DATE())),ticket_type,MAX(ticket_sequence) FROM {$tickets} GROUP BY COALESCE(YEAR(created_at),YEAR(CURRENT_DATE())),ticket_type ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number))");
        self::ensure_column($messages, 'sender_name', "VARCHAR(120) NOT NULL DEFAULT ''");
        self::ensure_column($messages, 'sender_type', "VARCHAR(20) NOT NULL DEFAULT ''");
        self::ensure_column($messages, 'source_message_id', "VARCHAR(80) DEFAULT NULL");
        self::ensure_column($messages, 'is_system', "TINYINT(1) NOT NULL DEFAULT 0");
        $indexes=$wpdb->get_results("SHOW INDEX FROM {$p}hck_hc_links");
        $legacy_unique_hck_link=false;
        foreach ((array)$indexes as $idx) if ($idx->Key_name==='hck_ticket_id' && (int)$idx->Non_unique===0) { $wpdb->query("ALTER TABLE {$p}hck_hc_links DROP INDEX hck_ticket_id"); $legacy_unique_hck_link=true; break; }
        if ($legacy_unique_hck_link) $wpdb->query("ALTER TABLE {$p}hck_hc_links ADD KEY hck_ticket_id (hck_ticket_id)");
        // Backfill HelpCenter closure state for tickets that were already resolved
        // or closed before this integration version was installed.
        $hc_table=$p.'hc_ai_escalations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hc_table))===$hc_table) {
            $closed_rows=$wpdb->get_results("SELECT DISTINCT t.id,t.status FROM {$tickets} t INNER JOIN {$p}hck_hc_links l ON l.hck_ticket_id=t.id WHERE t.status IN ('resolved','closed')");
            foreach((array)$closed_rows as $closed_row) self::sync_helpcenter_status((int)$closed_row->id,(string)$closed_row->status);
        }
        update_option('hck_hc_integration_version', self::VERSION, false);
    }

    private static function ensure_column($table, $column, $definition) {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", $column));
        if (!$found) $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }

    /** Ensure the extension columns exist even on sites upgraded from an older HCK schema. */
    private static function ensure_ticket_schema() {
        global $wpdb;
        $p=$wpdb->prefix;
        $tickets=$p.'hck_tickets';
        $messages=$p.'hck_ticket_messages';
        foreach (array($tickets,$messages) as $table) {
            $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
            if ($exists!==$table) {
                if (function_exists('hck_install_database')) hck_install_database();
                $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
            }
            if ($exists!==$table) throw new Exception('Required HCK table is missing: '.$table);
        }
        self::ensure_column($tickets,'customer_email',"VARCHAR(190) NOT NULL DEFAULT ''");
        self::ensure_column($tickets,'customer_name',"VARCHAR(120) NOT NULL DEFAULT ''");
        self::ensure_column($tickets,'source',"VARCHAR(32) NOT NULL DEFAULT 'portal'");
        self::ensure_column($tickets,'hc_ticket_id',"BIGINT(20) UNSIGNED DEFAULT NULL");
        self::ensure_column($tickets,'ticket_type',"VARCHAR(8) NOT NULL DEFAULT 'tc'");
        self::ensure_column($tickets,'ticket_sequence',"BIGINT(20) UNSIGNED NOT NULL DEFAULT 0");
        $number_col=$wpdb->get_row("SHOW COLUMNS FROM `{$tickets}` LIKE 'ticket_number'");
        if ($number_col && strtolower((string)$number_col->Type)!=='varchar(64)') $wpdb->query("ALTER TABLE `{$tickets}` MODIFY ticket_number VARCHAR(64) DEFAULT NULL");
        $seq_v2=$p.'hck_ticket_sequences_v2';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$seq_v2))!==$seq_v2) $wpdb->query("CREATE TABLE `{$seq_v2}` (year smallint(4) unsigned NOT NULL,ticket_type varchar(8) NOT NULL,last_number bigint(20) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (year,ticket_type)) {$wpdb->get_charset_collate()}");
        $legacy_count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tickets} WHERE ticket_sequence=0");
        if($legacy_count){
            $wpdb->query("UPDATE {$tickets} SET ticket_type=CASE WHEN source LIKE 'helpcenter%' THEN 'hc' ELSE 'tc' END WHERE ticket_sequence=0");
            $legacy=$wpdb->get_results("SELECT id,created_at,ticket_number FROM {$tickets} WHERE ticket_sequence=0");
            foreach((array)$legacy as $legacy_row){$seq=0;if(preg_match('/-(\\d{6,})/',(string)$legacy_row->ticket_number,$mm))$seq=(int)$mm[1];if($seq<1)$seq=(int)$legacy_row->id;$wpdb->update($tickets,array('ticket_sequence'=>$seq),array('id'=>(int)$legacy_row->id));}
            $wpdb->query("INSERT INTO {$seq_v2} (year,ticket_type,last_number) SELECT COALESCE(YEAR(created_at),YEAR(CURRENT_DATE())),ticket_type,MAX(ticket_sequence) FROM {$tickets} GROUP BY COALESCE(YEAR(created_at),YEAR(CURRENT_DATE())),ticket_type ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number))");
        }
        self::ensure_column($messages,'sender_name',"VARCHAR(120) NOT NULL DEFAULT ''");
        self::ensure_column($messages,'sender_type',"VARCHAR(20) NOT NULL DEFAULT ''");
        self::ensure_column($messages,'source_message_id',"VARCHAR(80) DEFAULT NULL");
        self::ensure_column($messages,'is_system',"TINYINT(1) NOT NULL DEFAULT 0");
        if ($wpdb->last_error) throw new Exception('Could not prepare the HCK ticket sequence table: '.$wpdb->last_error);
        foreach (array('customer_email','customer_name','source','hc_ticket_id','ticket_type','ticket_sequence') as $col) {
            if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$tickets}` LIKE %s",$col))) throw new Exception('HCK ticket schema is missing column '.$col);
        }
        foreach (array('sender_name','sender_type','source_message_id','is_system') as $col) {
            if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$messages}` LIKE %s",$col))) throw new Exception('HCK message schema is missing column '.$col);
        }
    }

    public static function register_rewrite() { add_rewrite_rule('^ticket/claim/([A-Za-z0-9]{48,96})/?$', 'index.php?hck_page=claim&hck_claim_token=$matches[1]', 'top'); }
    public static function query_vars($vars) { $vars[] = 'hck_claim_token'; return $vars; }

    /** Create a unique, expiring link for each guest ticket email. */
    public static function create_guest_access_link($ticket_id,$email,$name='Customer') {
        global $wpdb;
        $email=sanitize_email($email); $ticket_id=absint($ticket_id);
        if (!$ticket_id || !is_email($email)) return false;
        $wpdb->last_error='';
        $ticket=hck_get_ticket($ticket_id);
        if (!empty($wpdb->last_error) || !$ticket || !empty($ticket->merged_into)
            || hck_get_ticket_user_id($ticket)>0
            || strtolower(sanitize_email((string)($ticket->customer_email??'')))!==strtolower($email)) {
            return false;
        }
        $token=bin2hex(random_bytes(32)); $now=current_time('mysql');
        $expires=wp_date('Y-m-d H:i:s',time()+7*DAY_IN_SECONDS);
        $tickets=$wpdb->prefix.'hck_tickets';
        $tokens=$wpdb->prefix.'hck_guest_access_tokens';
        $wpdb->last_error='';
        // INSERT ... SELECT checks the owner/email predicate in the same
        // InnoDB statement that creates the token. If an account claim wins
        // the ticket-row lock first, no guest token can be issued afterward.
        $ok=$wpdb->query($wpdb->prepare(
            "INSERT INTO {$tokens} (ticket_id,email,token_hash,expires_at,created_at)
             SELECT id,%s,%s,%s,%s
             FROM {$tickets}
             WHERE id=%d
               AND (user_id IS NULL OR user_id=0)
               AND (customer_id IS NULL OR customer_id=0)
               AND (merged_into IS NULL OR merged_into=0)
               AND LOWER(customer_email)=LOWER(%s)",
            $email,hash('sha256',$token),$expires,$now,$ticket_id,$email
        ));
        return $ok===1 && empty($wpdb->last_error) ? home_url('/ticket/claim/'.$token.'/') : false;
    }

    /** Consume one stale guest OTP token and confirm the invalidation persisted. */
    private static function revoke_stale_guest_claim_token($claim) {
        global $wpdb;
        $claim_id=absint($claim->id??0);
        $token_hash=strtolower(trim((string)($claim->token_hash??'')));
        if (!$claim_id || !preg_match('/^[a-f0-9]{64}$/',$token_hash)) return false;

        $table=$wpdb->prefix.'hck_guest_access_tokens';
        $wpdb->last_error='';
        $revoked=$wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET used_at=%s WHERE id=%d AND token_hash=%s AND used_at IS NULL",
            current_time('mysql'),$claim_id,$token_hash
        ));
        if ($revoked===false || !empty($wpdb->last_error)) return false;

        $wpdb->last_error='';
        $confirmed=$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE id=%d AND token_hash=%s AND used_at IS NOT NULL",
            $claim_id,$token_hash
        ));
        return empty($wpdb->last_error) && (int)$confirmed===$claim_id;
    }

    /** Check that a guest OTP token still belongs to the ticket's current unowned customer identity. */
    private static function guest_claim_ticket_matches($claim) {
        global $wpdb;
        if (!$claim || empty($claim->ticket_id) || empty($claim->email)) return false;

        $wpdb->last_error='';
        $ticket=hck_get_ticket((int)$claim->ticket_id);
        if (!empty($wpdb->last_error)) return false;
        if (!$ticket || !empty($ticket->merged_into) || hck_get_ticket_user_id($ticket)>0) {
            self::revoke_stale_guest_claim_token($claim);
            return false;
        }

        $claim_email=strtolower(sanitize_email((string)$claim->email));
        $ticket_email=strtolower(sanitize_email((string)($ticket->customer_email??'')));
        if ($claim_email==='' || $ticket_email==='' || !hash_equals($ticket_email,$claim_email)) {
            // Consume stale links on first detection so a later email change
            // cannot make an old OTP URL valid again.
            self::revoke_stale_guest_claim_token($claim);
            return false;
        }
        return true;
    }

    private static function create_guest_claim($ticket_id,$email,$name) {
        return self::create_guest_access_link($ticket_id,$email,$name);
    }

    /** Return a reusable chatbot CTA only while its one-time token is still unused. */
    public static function guest_link_for_chat($hc_id,$ticket_id,$email,$name='Customer') {
        global $wpdb;
        $key='hc_hck_guest_url_'.absint($hc_id); $url=(string)get_transient($key);
        if ($url) {
            $token=basename((string)wp_parse_url($url,PHP_URL_PATH));
            $valid=preg_match('/^[A-Fa-f0-9]{64}$/',$token) ? $wpdb->get_row($wpdb->prepare('SELECT * FROM '.$wpdb->prefix.'hck_guest_access_tokens WHERE token_hash=%s AND used_at IS NULL AND expires_at>%s',hash('sha256',$token),current_time('mysql'))) : false;
            if ($valid && self::guest_claim_ticket_matches($valid)) return $url;
        }
        $url=self::create_guest_access_link($ticket_id,$email,$name);
        if ($url) set_transient($key,$url,DAY_IN_SECONDS);
        return $url;
    }

    /**
     * Consume an OTP-verified guest link exactly once. The token row serializes
     * competing submissions; the ticket row prevents two different active
     * guest links from claiming the same ticket concurrently.
     */
    private static function claim_guest_access_token($claim_id,$otp,$user=null) {
        global $wpdb;
        $claim_id=absint($claim_id);
        if (!$claim_id) return new WP_Error('guest_claim_invalid','This secure ticket link is invalid. Please request a new access email.');

        $tickets=$wpdb->prefix.'hck_tickets';
        $tokens=$wpdb->prefix.'hck_guest_access_tokens';
        $sessions=$wpdb->prefix.'hck_guest_sessions';
        $logs=$wpdb->prefix.'hck_ticket_logs';
        $links=$wpdb->prefix.'hck_hc_links';
        $hc_tickets=$wpdb->prefix.'hc_ai_escalations';
        // Guest-only sessions do not depend on the optional HelpCenter link
        // tables. Account claims verify those tables only when links exist.
        $required_tables=array($tickets,$tokens,$sessions,$logs);
        if ($user) $required_tables[]=$links;
        foreach ($required_tables as $table) {
            $wpdb->last_error='';
            $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
            if (!empty($wpdb->last_error)||$exists!==$table) {
                return new WP_Error('guest_claim_storage_missing','Ticket access storage is not ready. Please retry or contact support.');
            }
            $wpdb->last_error='';
            $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table));
            if (!empty($wpdb->last_error)||!$status||strtolower((string)($status->Engine??''))!=='innodb') {
                return new WP_Error('guest_claim_storage_not_transactional','Ticket access cannot be completed safely because database storage is not transaction-ready.');
            }
        }

        $now=current_time('mysql');
        if ($wpdb->query('START TRANSACTION')===false) {
            return new WP_Error('guest_claim_transaction_start','Ticket access could not be started safely. Please retry.');
        }
        $wpdb->last_error='';
        $locked_claim=$wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tokens} WHERE id=%d AND used_at IS NULL AND expires_at>%s FOR UPDATE",
            $claim_id,$now
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_token_lock','The secure ticket link could not be locked safely. Please request a new link.');
        }
        if (!$locked_claim) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_already_used','This secure ticket link has expired or has already been used. Please request a new access email.');
        }

        $otp_valid=(int)$locked_claim->otp_attempts<5
            && !empty($locked_claim->otp_hash)
            && !empty($locked_claim->otp_expires_at)
            && (string)$locked_claim->otp_expires_at >= $now
            && preg_match('/^\d{6}$/',(string)$otp)
            && password_verify((string)$otp,(string)$locked_claim->otp_hash);
        if (!$otp_valid) {
            $attempt=$wpdb->query($wpdb->prepare(
                "UPDATE {$tokens} SET otp_attempts=LEAST(5,otp_attempts+1) WHERE id=%d AND used_at IS NULL",
                $claim_id
            ));
            if ($attempt===false||$wpdb->query('COMMIT')===false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_otp_update','The verification attempt could not be recorded safely. Please retry.');
            }
            return new WP_Error('guest_claim_otp_invalid','The code is incorrect or expired. You can request a new ticket access email.');
        }

        $ticket_id=(int)$locked_claim->ticket_id;
        $wpdb->last_error='';
        $ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_ticket_lock','The ticket could not be locked safely. Please retry.');
        }
        if (!$ticket || !empty($ticket->merged_into) || hck_get_ticket_user_id($ticket)>0
            || strtolower(sanitize_email((string)($ticket->customer_email??'')))!==strtolower((string)$locked_claim->email)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_ticket_changed','This ticket is no longer available for guest claiming. Please contact support.');
        }

        $actor_id=0;
        $session_token='';
        $log_action='';
        $log_details='';
        if ($user) {
            $actor_id=(int)$user->ID;
            if (!$actor_id||strtolower((string)$user->user_email)!==strtolower((string)$locked_claim->email)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_email_mismatch','The account email does not match the ticket email.');
            }
            $ticket_updated=$wpdb->query($wpdb->prepare(
                "UPDATE {$tickets} SET user_id=%d,customer_id=%d,updated_at=%s
                 WHERE id=%d AND (user_id IS NULL OR user_id=0)
                   AND (customer_id IS NULL OR customer_id=0)
                   AND (merged_into IS NULL OR merged_into=0)
                   AND LOWER(customer_email)=LOWER(%s)",
                $actor_id,$actor_id,$now,$ticket_id,(string)$locked_claim->email
            ));
            if ($ticket_updated!==1) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_ticket_update','The ticket could not be linked to this account. Refresh and try again.');
            }

            // Account ownership supersedes every anonymous session previously
            // issued for this ticket. Revoke them before the claim can commit.
            $wpdb->last_error='';
            $revoked_sessions=$wpdb->query($wpdb->prepare(
                "DELETE FROM {$sessions} WHERE ticket_id=%d",
                $ticket_id
            ));
            if ($revoked_sessions===false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_session_revoke','Previously issued guest sessions could not be revoked. No account changes were committed.');
            }
            $wpdb->last_error='';
            $remaining_sessions=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$sessions} WHERE ticket_id=%d",
                $ticket_id
            ));
            if (!empty($wpdb->last_error)||$remaining_sessions!==0) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_session_revoke_unconfirmed','Previously issued guest sessions could not be confirmed as revoked. No account changes were committed.');
            }

            // A guest ticket may have several notification-issued links. Once
            // an account claims it, invalidate every sibling OTP token as part
            // of the same ownership transaction; the current token is consumed
            // by the compare-and-set below.
            $wpdb->last_error='';
            $revoked_sibling_tokens=$wpdb->query($wpdb->prepare(
                "UPDATE {$tokens} SET used_at=%s
                 WHERE ticket_id=%d AND id<>%d AND used_at IS NULL",
                $now,$ticket_id,$claim_id
            ));
            if ($revoked_sibling_tokens===false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_token_revoke','Other guest access links could not be revoked. No account changes were committed.');
            }
            $wpdb->last_error='';
            $remaining_sibling_tokens=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tokens} WHERE ticket_id=%d AND id<>%d AND used_at IS NULL",
                $ticket_id,$claim_id
            ));
            if (!empty($wpdb->last_error)||$remaining_sibling_tokens!==0) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_token_revoke_unconfirmed','Other guest access links could not be confirmed as revoked. No account changes were committed.');
            }

            $wpdb->last_error='';
            $linked_ids=$wpdb->get_col($wpdb->prepare(
                "SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id=%d FOR UPDATE",
                $ticket_id
            ));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_links_read','Linked HelpCenter conversations could not be verified. No account link was committed.');
            }
            if ($linked_ids) {
                $wpdb->last_error='';
                $hc_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hc_tickets)));
                $hc_status=$hc_exists===$hc_tickets
                    ? $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$hc_tickets))
                    : null;
                if (!empty($wpdb->last_error)||$hc_exists!==$hc_tickets||!$hc_status
                    ||strtolower((string)($hc_status->Engine??''))!=='innodb') {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('guest_claim_linked_storage','A linked HelpCenter conversation is not transaction-ready. No account changes were committed.');
                }
            }
            foreach ((array)$linked_ids as $linked_id) {
                $linked_id=absint($linked_id);
                if (!$linked_id) continue;
                $wpdb->last_error='';
                $hc_row=$wpdb->get_row($wpdb->prepare(
                    "SELECT id,user_id,visitor_email FROM {$hc_tickets} WHERE id=%d FOR UPDATE",
                    $linked_id
                ));
                $hc_user_id = $hc_row ? (int)$hc_row->user_id : 0;
                $hc_email = $hc_row ? strtolower(sanitize_email((string)($hc_row->visitor_email??''))) : '';
                $claim_email = strtolower(sanitize_email((string)$locked_claim->email));
                if (!empty($wpdb->last_error)||!$hc_row
                    || ($hc_user_id>0 && $hc_user_id!==$actor_id)
                    || ($hc_user_id===0 && ($hc_email==='' || !hash_equals($claim_email,$hc_email)))) {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('guest_claim_linked_conversation_changed','A linked HelpCenter conversation does not belong to the verified customer account. No account changes were committed.');
                }
                if ((int)$hc_row->user_id===0) {
                    $hc_updated=$wpdb->query($wpdb->prepare(
                        "UPDATE {$hc_tickets} SET user_id=%d WHERE id=%d AND (user_id IS NULL OR user_id=0)",
                        $actor_id,$linked_id
                    ));
                    if ($hc_updated!==1) {
                        $wpdb->query('ROLLBACK');
                        return new WP_Error('guest_claim_linked_conversation_update','A linked HelpCenter conversation could not be updated. No account changes were committed.');
                    }
                }
            }
            $log_action='guest_ticket_claimed';
            $log_details='Ticket linked to account after email OTP verification.';
        } else {
            try {
                $session_token=bin2hex(random_bytes(32));
            } catch (Throwable $error) {
                $wpdb->query('ROLLBACK');
                error_log('[HCK guest access] Secure session token generation failed for ticket '.$ticket_id.': '.$error->getMessage());
                return new WP_Error('guest_claim_session_token','A secure ticket session could not be created. Please retry.');
            }
            $session_saved=$wpdb->insert($sessions,array(
                'ticket_id'=>$ticket_id,'email'=>(string)$locked_claim->email,
                'token_hash'=>hash('sha256',$session_token),
                'expires_at'=>wp_date('Y-m-d H:i:s',time()+14*DAY_IN_SECONDS),
                'created_at'=>$now
            ),array('%d','%s','%s','%s','%s'));
            if ($session_saved!==1) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('guest_claim_session_create','We verified your email but could not open the guest ticket session. Please try again.');
            }
            $log_action='guest_ticket_accessed';
            $log_details='Guest ticket accessed after email OTP verification.';
        }

        // This compare-and-set is the single-use guarantee. A second POST
        // that waited on the token row lock can never consume the same token.
        $claim_updated=$wpdb->query($wpdb->prepare(
            "UPDATE {$tokens} SET used_at=%s WHERE id=%d AND used_at IS NULL AND expires_at>%s",
            $now,$claim_id,$now
        ));
        if ($claim_updated!==1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_token_consume','The secure ticket link was already used or expired. No access session was created.');
        }
        $log_saved=$wpdb->insert($logs,array(
            'ticket_id'=>$ticket_id,'user_id'=>$actor_id,'action'=>$log_action,
            'details'=>$log_details,'created_at'=>$now
        ),array('%d','%d','%s','%s','%s'));
        if ($log_saved!==1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_claim_audit','Ticket access could not be audited safely. No claim was committed.');
        }
        $log_id=(int)$wpdb->insert_id;

        if ($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            $wpdb->last_error='';
            $persisted_claim=$wpdb->get_var($wpdb->prepare(
                "SELECT used_at FROM {$tokens} WHERE id=%d AND used_at IS NOT NULL",
                $claim_id
            ));
            $claim_error=(string)$wpdb->last_error;
            $wpdb->last_error='';
            $persisted_log=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$logs} WHERE id=%d AND ticket_id=%d AND action=%s",
                $log_id,$ticket_id,$log_action
            ));
            $log_error=(string)$wpdb->last_error;
            $wpdb->last_error='';
            $session_revoke_error='';
            $token_revoke_error='';
            if ($user) {
                $persisted_owner=$wpdb->get_row($wpdb->prepare(
                    "SELECT user_id,customer_id FROM {$tickets} WHERE id=%d",
                    $ticket_id
                ));
                $owner_error=(string)$wpdb->last_error;
                $wpdb->last_error='';
                $persisted_guest_sessions=(int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$sessions} WHERE ticket_id=%d",
                    $ticket_id
                ));
                $session_revoke_error=(string)$wpdb->last_error;
                $wpdb->last_error='';
                $persisted_unused_tokens=(int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$tokens} WHERE ticket_id=%d AND used_at IS NULL",
                    $ticket_id
                ));
                $token_revoke_error=(string)$wpdb->last_error;
                $confirmed_owner=$persisted_owner&&(int)$persisted_owner->user_id===$actor_id
                    &&(int)$persisted_owner->customer_id===$actor_id
                    &&$persisted_guest_sessions===0
                    &&$persisted_unused_tokens===0;
            } else {
                $persisted_session=$wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$sessions} WHERE ticket_id=%d AND token_hash=%s AND expires_at>%s",
                    $ticket_id,hash('sha256',$session_token),current_time('mysql')
                ));
                $owner_error=(string)$wpdb->last_error;
                $confirmed_owner=(bool)$persisted_session;
            }
            if ($claim_error!==''||$log_error!==''||$owner_error!==''||$session_revoke_error!==''||$token_revoke_error!==''||!$persisted_claim
                ||(int)$persisted_log!==$log_id||!$confirmed_owner) {
                return new WP_Error('guest_claim_commit_unconfirmed','The database could not confirm whether ticket access completed. Refresh before retrying.');
            }
        }

        if (function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hck_log',$log_id);
        return array('ticket_id'=>$ticket_id,'user_id'=>$actor_id,'session_token'=>$session_token);
    }

    public static function claim_route() {
        if (get_query_var('hck_page')!=='claim') return;
        global $wpdb;
        $token=(string)get_query_var('hck_claim_token');
        if (!preg_match('/^[A-Fa-f0-9]{64}$/',$token)) wp_die('This secure ticket link is invalid. Please request a new link.', 'Ticket access unavailable', array('response'=>410));
        $hash=hash('sha256',$token); $table=$wpdb->prefix.'hck_guest_access_tokens';
        $claim=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE token_hash=%s AND used_at IS NULL AND expires_at>%s",$hash,current_time('mysql')));
        if (!$claim || !self::guest_claim_ticket_matches($claim)) {
            wp_die('This secure ticket link has expired or no longer matches the current ticket customer. Please contact support for a new access link.', 'Ticket access unavailable', array('response'=>410));
        }
        $message='';
        if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['hck_guest_otp'])) {
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'hck_guest_access_'.$claim->id)) {
                wp_die('Security check failed. Refresh the page and try again.','Ticket access unavailable',array('response'=>403));
            }
            $otp=preg_replace('/\D+/','',(string)wp_unslash($_POST['hck_guest_otp']));
            $now=current_time('mysql');
            $wpdb->last_error='';
            $fresh=$wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE id=%d AND used_at IS NULL AND expires_at>%s",
                (int)$claim->id,$now
            ));
            if (!empty($wpdb->last_error)) {
                $message='Ticket verification is temporarily unavailable. Please try again.';
            } elseif (!$fresh || (int)$fresh->otp_attempts>=5 || empty($fresh->otp_hash)
                || empty($fresh->otp_expires_at) || (string)$fresh->otp_expires_at<$now
                || !preg_match('/^\d{6}$/',$otp) || !password_verify($otp,(string)$fresh->otp_hash)) {
                if ($fresh && (int)$fresh->otp_attempts<5) {
                    $attempt=$wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET otp_attempts=LEAST(5,otp_attempts+1)
                         WHERE id=%d AND used_at IS NULL AND expires_at>%s",
                        (int)$fresh->id,$now
                    ));
                    if ($attempt===false) error_log('[HCK guest access] Failed to record OTP attempt for token row '.(int)$fresh->id.': '.$wpdb->last_error);
                }
                $message='The code is incorrect or expired. You can request a new ticket access email.';
            } else {
                $create=!empty($_POST['hck_create_account']);
                $user=get_user_by('email',$fresh->email);
                if ($create && !$user) {
                    $login=sanitize_user(current(explode('@',$fresh->email)),true);
                    if (!$login) $login='customer';
                    $base=$login;$n=1;
                    while(username_exists($login)){$login=$base.$n++;}
                    $claim_ticket=hck_get_ticket((int)$fresh->ticket_id);
                    $display_name=$claim_ticket&&!empty($claim_ticket->customer_name)?$claim_ticket->customer_name:'Customer';
                    $new_id=wp_insert_user(array(
                        'user_login'=>$login,'user_email'=>$fresh->email,
                        'user_pass'=>wp_generate_password(32,true,true),
                        'display_name'=>sanitize_text_field($display_name),
                        'role'=>get_role('customer')?'customer':'subscriber'
                    ));
                    if (is_wp_error($new_id)) {
                        $message='We verified your email, but could not create your account. Please try again without selecting account creation.';
                    } else {
                        $user=get_user_by('id',$new_id);
                        $key=get_password_reset_key($user);
                        if (!is_wp_error($key)) {
                            $reset=add_query_arg(array('key'=>$key,'login'=>$user->user_login),hck_customer_url('reset-password/'));
                            hck_send_template_mail($fresh->email,'email_guest_account_password',array(
                                '{reset_url}'=>$reset,'{customer_name}'=>$display_name,
                                '{site_name}'=>hck_get_setting('hck_site_title',get_bloginfo('name'))
                            ));
                        }
                    }
                }
                if ($message==='') {
                    $result=self::claim_guest_access_token((int)$fresh->id,$otp,$user);
                    if (is_wp_error($result)) {
                        $message=$result->get_error_message();
                    } elseif ($user) {
                        wp_set_current_user((int)$user->ID);
                        wp_set_auth_cookie((int)$user->ID,true,is_ssl());
                        wp_safe_redirect(hck_customer_url('view/'.(int)$result['ticket_id'].'/'));
                        exit;
                    } else {
                        setcookie('hck_guest_ticket_'.(int)$result['ticket_id'],(string)$result['session_token'],array(
                            'expires'=>time()+14*DAY_IN_SECONDS,'path'=>'/',
                            'secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'
                        ));
                        wp_safe_redirect(hck_customer_url('view/'.(int)$result['ticket_id'].'/'));
                        exit;
                    }
                }
            }
        }
        // OTP send is throttled to one request per minute and expires after ten minutes.
        $claim=$wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE id=%d AND used_at IS NULL AND expires_at>%s",
            (int)$claim->id,current_time('mysql')
        ));
        if (!$claim || !self::guest_claim_ticket_matches($claim)) {
            wp_die('This secure ticket link has expired or no longer matches the current ticket customer. Please contact support for a new access link.','Ticket access unavailable',array('response'=>410));
        }
        $last_sent_gmt = !empty($claim->otp_sent_at) ? get_gmt_from_date($claim->otp_sent_at) : '';
        $last_sent_ts = $last_sent_gmt ? strtotime($last_sent_gmt . ' UTC') : 0;
        if (!$last_sent_ts || (time()-$last_sent_ts)>60) {
            $otp=(string)random_int(100000,999999);
            $otp_now=current_time('mysql');
            $otp_cutoff=wp_date('Y-m-d H:i:s',time()-60);
            $otp_reserved=$wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET otp_hash=%s,otp_expires_at=%s,otp_attempts=0,otp_sent_at=%s
                 WHERE id=%d AND used_at IS NULL AND expires_at>%s
                   AND (otp_sent_at IS NULL OR otp_sent_at<%s)",
                password_hash($otp,PASSWORD_DEFAULT),
                wp_date('Y-m-d H:i:s',time()+10*MINUTE_IN_SECONDS),
                $otp_now,(int)$claim->id,$otp_now,$otp_cutoff
            ));
            if ($otp_reserved===false) {
                $message='We could not reserve a verification code safely. Please retry in a moment.';
            } elseif ($otp_reserved===1) {
                $ticket=hck_get_ticket((int)$claim->ticket_id); $number=$ticket?hck_get_ticket_number($ticket):('Ticket #'.(int)$claim->ticket_id);
                $body='<p>Your one-time verification code for support ticket <strong>'.esc_html($number).'</strong> is:</p><p style="font-size:28px;font-weight:700;letter-spacing:6px">'.esc_html($otp).'</p><p>This code expires in 10 minutes. Do not share it with anyone.</p>';
                $otp_tags = array('{ticket_number}' => $number, '{verification_code}' => $otp, '{customer_name}' => 'Customer');
                $sent = hck_send_template_mail($claim->email, 'email_guest_otp', $otp_tags);
                if (!$sent) $message='We could not send the verification code. Please try again later or contact support.';
            } else {
                // Another concurrent GET request reserved the one-minute OTP window.
                // Reload its row without issuing a second code that would overwrite it.
                $wpdb->last_error='';
                $claim=$wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table} WHERE id=%d AND used_at IS NULL AND expires_at>%s",
                    (int)$claim->id,current_time('mysql')
                ));
                if (!empty($wpdb->last_error)||!$claim) {
                    wp_die('This secure ticket link has expired or has already been used. Please request a new ticket access email.','Ticket access unavailable',array('response'=>410));
                }
            }
        }
        status_header(200); nocache_headers();
        $ticket=hck_get_ticket((int)$claim->ticket_id); $number=$ticket?hck_get_ticket_number($ticket):'Support ticket';
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Verify ticket access</title><style>body{font:16px/1.5 system-ui;background:#f5f7fb;margin:0;padding:28px;color:#172033}.card{max-width:460px;margin:7vh auto;background:#fff;padding:30px;border-radius:18px;box-shadow:0 10px 35px #10204012}h1{font-size:24px;margin:0 0 8px}p{color:#596579}.email{background:#f1f4f9;padding:12px;border-radius:9px;font-weight:600;overflow-wrap:anywhere}input[type=text]{width:100%;box-sizing:border-box;padding:14px;border:1px solid #ccd4e0;border-radius:9px;font-size:22px;letter-spacing:5px;text-align:center;margin:14px 0}label{display:flex;gap:9px;align-items:flex-start;margin:14px 0;color:#39465a}button{width:100%;border:0;border-radius:9px;background:#4f46e5;color:#fff;padding:14px;font-weight:700;font-size:16px;cursor:pointer}.error{color:#b42318;background:#fff1f0;padding:10px;border-radius:8px}</style></head><body><main class="card"><h1>Access your support ticket</h1><p>'.esc_html($number).'</p><p>We sent a one-time code to this email address. The address is fixed to protect your ticket.</p><div class="email">'.esc_html($claim->email).'</div>'.($message?'<p class="error">'.esc_html($message).'</p>':'').'<form method="post">'; wp_nonce_field('hck_guest_access_'.$claim->id); echo '<label for="hck_guest_otp">Enter your 6-digit email code</label><input id="hck_guest_otp" name="hck_guest_otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>'; if (get_user_by('email',$claim->email)) echo '<p>An account already exists for this email address. Verifying the code will sign you into that account.</p>'; else echo '<label><input type="checkbox" name="hck_create_account" value="1"> Create a website account for me so I can access my tickets more easily in the future.</label>'; echo '<button type="submit">Verify and open ticket</button></form><p style="font-size:13px">If you leave account creation unchecked, you can still reply to this ticket as a guest. New ticket email links will be unique and require email verification. If the code does not arrive, refresh this page after one minute to request another code.</p></main></body></html>';
        exit;
    }

    public static function ajax_convert() {
        if (!class_exists('HC_Live_Support') || !HC_Live_Support::can_manage()) wp_send_json_error(array('message'=>'You are not authorized to convert this conversation.'),403);
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'hc_nonce')) wp_send_json_error(array('message'=>'Please refresh the Agent Desk and try again.'),403);
        $hc_id = absint($_POST['ticket_id'] ?? 0);
        if (!$hc_id) wp_send_json_error(array('message'=>'Invalid conversation reference.'),400);
        $result = self::convert_conversation($hc_id, get_current_user_id(), 'agent');
        if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()), 500);
        wp_send_json_success($result);
    }

    /** Convert an assigned HelpCenter live conversation from the isolated Agent Desk. */
    public static function agent_convert($hc_id, $actor_id) {
        $hc_id = absint($hc_id); $actor_id = absint($actor_id);
        $actor_user = $actor_id ? get_userdata($actor_id) : false;
        $is_agent_account = $actor_user && (in_array('hc_support_agent', (array) $actor_user->roles, true) || user_can($actor_user, 'hc_agent_portal_access') || user_can($actor_user, 'hc_manage_ai_escalations'));
        if (!$hc_id || !$actor_id || !$is_agent_account) return new WP_Error('forbidden','You are not allowed to convert this live conversation.');
        global $wpdb;
        $hc = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.$wpdb->prefix.'hc_ai_escalations WHERE id=%d',$hc_id));
        if (!$hc) return new WP_Error('missing_conversation','The live conversation no longer exists.');
        if ((int)$hc->assigned_agent_id !== $actor_id && !user_can($actor_id,'manage_options') && !user_can($actor_id,'hc_manage_ai_escalations')) return new WP_Error('not_assigned','Only the assigned agent or a support supervisor can convert this live conversation.');
        return self::convert_conversation($hc_id,$actor_id,'agent');
    }

    /** Shared, idempotent conversion used by an agent and the five-minute timeout. */
    public static function auto_convert($hc_id) {
        $hc_id = absint($hc_id);
        if (!$hc_id) return new WP_Error('invalid_conversation', 'Invalid HelpCenter conversation.');
        global $wpdb;
        $hc = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.$wpdb->prefix.'hc_ai_escalations WHERE id=%d', $hc_id));
        if (!$hc) return new WP_Error('missing_conversation', 'The HelpCenter conversation no longer exists.');
        if ($hc->status === 'converted') {
            $link = self::linked($hc_id);
            return $link ? self::response_for_link($link) : new WP_Error('missing_link','The conversation is marked converted but its ticket link is missing.');
        }
        // Assignment is the cutoff for automatic conversion. Once any agent owns the
        // conversation, only an explicit agent conversion may create the HCK ticket.
        $legacy = $hc->status === 'pending_email';
        if (!empty($hc->assigned_agent_id) || !empty($hc->accepted_at) || !empty($hc->agent_connected_at)) return new WP_Error('agent_assigned','A support agent has already been assigned to this conversation.');
        if (!in_array($hc->status, array('queued','active','waiting_agent','waiting_customer','pending_email'), true)) return new WP_Error('not_eligible','This conversation is not eligible for automatic follow-up.');
        $legacy_agent_id=(int)$hc->assigned_agent_id; $legacy_agent=$legacy_agent_id?get_userdata($legacy_agent_id):false;
        if (!$legacy_agent_id || !function_exists('hck_user_is_agent') || !hck_user_is_agent($legacy_agent_id)) $legacy_agent_id=0;
        return self::convert_conversation($hc_id, $legacy ? $legacy_agent_id : 0, $legacy ? 'legacy' : 'timeout');
    }

    private static function convert_conversation($hc_id, $actor_id, $mode) {
        global $wpdb;
        $hc_table = $wpdb->prefix.'hc_ai_escalations';
        $hc = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$hc_table} WHERE id=%d", (int)$hc_id));
        if (!$hc) return new WP_Error('missing_conversation','The HelpCenter conversation no longer exists.');
        $existing = self::linked($hc_id);
        if ($existing) return self::response_for_link($existing);
        if (!in_array($hc->status, array('active','waiting_agent','waiting_customer','pending_email','queued'), true)) return new WP_Error('not_eligible','This conversation is not eligible for conversion.');
        if ($mode === 'agent' && (int)$hc->assigned_agent_id !== (int)$actor_id && !user_can($actor_id,'manage_options') && !user_can($actor_id,'hc_manage_ai_escalations')) return new WP_Error('not_assigned','Only the assigned agent or a support supervisor can convert this conversation.');
        try { self::ensure_ticket_schema(); }
        catch (Throwable $schema_error) {
            error_log('[HCK integration] Ticket schema preparation failed for HC ticket '.$hc_id.': '.$schema_error->getMessage());
            return new WP_Error('hck_schema_unavailable','The ticket system database is not ready. No conversation data was changed. Please contact support.');
        }
        $conversion_transaction_tables = array(
            $wpdb->prefix.'hc_ai_escalations',
            $wpdb->prefix.'hc_ai_escalation_messages',
            $wpdb->prefix.'hck_tickets',
            $wpdb->prefix.'hck_ticket_messages',
            $wpdb->prefix.'hck_ticket_attachments',
            $wpdb->prefix.'hck_ticket_logs',
            $wpdb->prefix.'hck_hc_links'
        );
        // A conversion and every mirror snapshot must commit as one operation.
        // Install the outbox before opening the conversion transaction because dbDelta may issue DDL.
        $conversion_mirror_enabled = function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled();
        if ($conversion_mirror_enabled) {
            if (!function_exists('hck_cf_live_install')
                || !function_exists('hck_cf_live_outbox_table')
                || !function_exists('hck_cf_live_enqueue_record')) {
                return new WP_Error('conversion_mirror_unavailable','Cloudflare mirror storage could not be prepared. No conversation data was changed.');
            }
            hck_cf_live_install();
            $conversion_transaction_tables[] = hck_cf_live_outbox_table();
        }
        if (!function_exists('hck_phase2_tables_are_transactional') || !hck_phase2_tables_are_transactional($conversion_transaction_tables)) {
            return new WP_Error('conversion_storage_unavailable','HelpCenter and HCK ticket, transcript, attachment, link and audit storage must support transactions. No conversion was made.');
        }
        $email = sanitize_email($hc->visitor_email);
        if (!is_email($email)) return new WP_Error('missing_email','A valid customer email is required before this conversation can become a ticket.');
        $name = sanitize_text_field($hc->visitor_name ?: 'Customer');
        $wp_user_id = (int)$hc->user_id;
        $user = $wp_user_id ? get_userdata($wp_user_id) : false;
        if (!$user || strtolower($user->user_email) !== strtolower($email)) $wp_user_id = 0;
        $idempotency = 'hc-'.$hc_id;

        // A manual conversion may assign the new HCK ticket to the current
        // agent. The HCK ticket's own capacity applies; the source HelpCenter
        // conversation stops consuming its product slot once converted. Keep
        // the shared per-agent lock only to serialize assignment writes.
        $default_agent_id = in_array($mode, array('agent', 'legacy'), true)
            && $actor_id > 0
            && function_exists('hck_user_is_agent')
            && hck_user_is_agent($actor_id)
                ? (int) $actor_id
                : 0;
        $has_capacity_lock = false;
        if ($default_agent_id) {
            if (!function_exists('hck_acquire_agent_capacity_lock')
                || !function_exists('hck_release_agent_capacity_lock')
                || !function_exists('hck_get_agent_ticket_workload_count')
                || !function_exists('hck_get_agent_ticket_capacity')) {
                return new WP_Error('agent_capacity_unavailable','HCK ticket capacity could not be verified. The conversation was not converted.');
            }
            if (!hck_acquire_agent_capacity_lock($default_agent_id, 3)) {
                return new WP_Error('agent_workload_busy','The selected agent HCK workload is being updated. Please retry the conversion shortly.');
            }
            $has_capacity_lock = true;
        }
        // Another identical conversion may have completed while this request
        // waited for the agent lock. Return that ticket before testing capacity.
        $existing_after_lock = self::linked($hc_id);
        if ($existing_after_lock) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
            return self::response_for_link($existing_after_lock);
        }
        if ($default_agent_id) {
            $ticket_load = (int) hck_get_agent_ticket_workload_count($default_agent_id);
            $ticket_capacity = max(1, (int) hck_get_agent_ticket_capacity($default_agent_id));
            if ($ticket_load >= PHP_INT_MAX) {
                if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
                return new WP_Error('agent_workload_unavailable','The selected agent HCK workload could not be verified. Please retry the conversion.');
            }
            if ($ticket_load >= $ticket_capacity) {
                if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
                return new WP_Error('agent_capacity_reached','The assigned agent has reached their HCK ticket capacity (' . $ticket_capacity . '). Choose another agent or return the conversation to the queue.');
            }
        }

        // Install/reconcile the staged registry before opening the HCK
        // conversion transaction. Schema DDL must never run inside the
        // all-or-nothing ticket/transcript/attachment transaction below.
        if (!class_exists('HC_Live_Support')
            || !method_exists('HC_Live_Support','prepare_staged_conversion_guard')
            || !HC_Live_Support::prepare_staged_conversion_guard()) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
            return new WP_Error('staged_registry_unavailable','Staged attachment state could not be prepared safely. The original conversation was not changed; please retry.');
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
            return new WP_Error('transaction_start_failed','The database could not start a safe HCK conversion. The original conversation was not changed.');
        }
        $copied_files = array();
        $guest_access_url = '';
        $conversion_link_id = 0;
        $conversion_source_message_id = 0;
        $conversion_log_id = 0;
        $system_message_id = 0;
        $conversion_mirror_outbox_ids = array();
        $preserve_copied_files = false;
        $conversion_commit_unconfirmed = false;
        try {
            // Serialize conversion against agent connection and duplicate conversion requests.
            $wpdb->last_error = '';
            $locked_hc=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$hc_table} WHERE id=%d FOR UPDATE",(int)$hc_id));
            if (!empty($wpdb->last_error)) throw new Exception('The HelpCenter conversation could not be locked safely. Please retry.');
            if (!$locked_hc) throw new Exception('The HelpCenter conversation no longer exists.');
            $hc=$locked_hc;
            $existing = self::linked($hc_id, true);
            if ($existing) {
                $wpdb->query('COMMIT');
                if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
                return self::response_for_link($existing);
            }
            if (!in_array($hc->status,array('active','waiting_agent','waiting_customer','pending_email','queued'),true)) throw new Exception('This conversation is no longer eligible for conversion.');

            // stage_attachment reserves under this same HelpCenter conversation
            // row lock. That closes the race where a timeout/agent conversion
            // could otherwise commit while a multipart upload or attachment send
            // was still writing local/R2 storage.
            if (!class_exists('HC_Live_Support') || !method_exists('HC_Live_Support','staged_conversion_inflight')) {
                throw new Exception('The staged-upload safety check is unavailable. No conversion was made.');
            }
            $staged_inflight = HC_Live_Support::staged_conversion_inflight((int)$hc_id);
            if (is_wp_error($staged_inflight)) {
                throw new Exception('Staged attachment operations could not be verified safely. '.$staged_inflight->get_error_message());
            }
            if ($staged_inflight) {
                $wpdb->query('ROLLBACK');
                if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
                return new WP_Error('staged_uploads_in_progress','A file upload, send or removal is still finishing. Your conversation has not been converted; wait for the attachment operation to finish and retry.');
            }

            if (in_array($mode,array('timeout','legacy'),true) && (!empty($hc->assigned_agent_id) || !empty($hc->accepted_at) || !empty($hc->agent_connected_at))) {
                $wpdb->query('ROLLBACK');
                if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
                return new WP_Error('agent_assigned','A support agent was assigned before automatic conversion completed.');
            }
            if ($mode==='agent' && (int)$hc->assigned_agent_id !== (int)$actor_id && !user_can($actor_id,'manage_options') && !user_can($actor_id,'hc_manage_ai_escalations')) throw new Exception('Only the assigned agent or a support supervisor can convert this conversation.');
            $email=sanitize_email($hc->visitor_email);
            if (!is_email($email)) throw new Exception('A valid customer email is required before this conversation can become a ticket.');
            $name=sanitize_text_field($hc->visitor_name ?: 'Customer');
            $wp_user_id=(int)$hc->user_id; $user=$wp_user_id?get_userdata($wp_user_id):false;
            if (!$user || strtolower($user->user_email)!==strtolower($email)) $wp_user_id=0;
            $category_map = function_exists('hck_get_ticket_categories') ? hck_get_ticket_categories() : array();
            $configured_hc_category = sanitize_title((string)hck_get_setting('hck_helpcenter_category', 'helpcenter'));
            $category = isset($category_map[$configured_hc_category]) ? $configured_hc_category : ($category_map ? (string)array_key_first($category_map) : 'helpcenter');
            $issue = self::original_issue_text($hc);
            $subject_issue = $issue !== '' ? $issue : 'Customer support request';
            $stable_title = !empty($hc->ai_title) ? (string)$hc->ai_title : $subject_issue;
            $subject = sanitize_text_field('HelpCenter follow-up: '.mb_substr($stable_title,0,220));
            if (mb_strlen($subject)<5) $subject='HelpCenter support follow-up';
            $now=current_time('mysql');
            $ticket_sequence=0; $ticket_year=0; $ticket_number=hck_generate_ticket_number('hc',$ticket_sequence,$ticket_year);
            // Agent-initiated follow-up tickets are assigned to the exact agent who
            // moved the HelpCenter conversation. Timeout conversions have actor_id=0
            // and therefore remain unassigned; legacy migrations retain their verified actor.
            $ticket_row=array(
                'ticket_number'=>$ticket_number, 'ticket_type'=>'hc', 'ticket_sequence'=>$ticket_sequence, 'user_id'=>$wp_user_id, 'customer_id'=>$wp_user_id ?: 0,
                'subject'=>$subject, 'category'=>$category,
                'priority'=>in_array($hc->priority,array('low','normal','high','urgent'),true)?$hc->priority:'normal',
                'status'=>'open','agent_id'=>$default_agent_id,'assigned_to'=>$default_agent_id,'created_at'=>$now,'updated_at'=>$now,
                'customer_email'=>$email,'customer_name'=>$name,'source'=>($mode==='timeout'?'helpcenter_timeout':($mode==='legacy'?'helpcenter_legacy_followup':'helpcenter_chat')),'hc_ticket_id'=>(int)$hc_id
            );
            if (!$wpdb->insert($wpdb->prefix.'hck_tickets',$ticket_row)) throw new Exception('Could not create the HCK ticket: '.$wpdb->last_error);
            $hck_id=(int)$wpdb->insert_id;
            if (function_exists('hck_sla_initialize_ticket')) hck_sla_initialize_ticket($hck_id);
            $timeline=self::build_timeline($hc);
            // Ensure the customer's complete, detailed concern is always present as a distinct first-class ticket entry.
            $issue_found=false;
            foreach ($timeline as $entry) if (($entry['source_id']??'')==='hcissue:'.(int)$hc_id || trim(wp_strip_all_tags((string)($entry['message']??'')))===trim(wp_strip_all_tags($issue))) {$issue_found=true;break;}
            if (!$issue_found && $issue!=='') {
                $timeline[]=array('time'=>$hc->created_at,'created_at'=>$hc->created_at,'type'=>'visitor','name'=>$name,'user_id'=>(int)$hc->user_id,'message'=>$issue,'source_id'=>'hcissue:'.(int)$hc_id,'internal'=>false);
                usort($timeline,function($a,$b){$ta=(string)($a['time']??$a['created_at']??'');$tb=(string)($b['time']??$b['created_at']??'');$cmp=strcmp($ta,$tb);return $cmp?:strcmp((string)($a['source_id']??''),(string)($b['source_id']??''));});
            }
            foreach ($timeline as $entry) {
                $row=array('ticket_id'=>$hck_id,'user_id'=>(int)($entry['user_id']??0),'message'=>(string)$entry['message'],
                    'is_admin'=>in_array($entry['type'],array('agent','ai','internal_note','system'),true)?1:0,
                    'is_internal'=>!empty($entry['internal'])?1:0,'is_system'=>$entry['type']==='system'?1:0,
                    'sender_name'=>sanitize_text_field($entry['name']),'sender_type'=>$entry['type'],
                    'source_message_id'=>$entry['source_id'],'created_at'=>$entry['created_at']?:$now);
                if (!$wpdb->insert($wpdb->prefix.'hck_ticket_messages',$row)) throw new Exception('Could not transfer the conversation transcript: '.$wpdb->last_error);
                $msg_id=(int)$wpdb->insert_id;
                if (!empty($entry['attachment'])) {
                    $copied=self::copy_attachment($entry['attachment'],$hck_id,$msg_id,(int)($entry['user_id']??0));
                    if ($copied) $copied_files[]=$copied;
                    else throw new Exception('An attachment could not be securely transferred. The original conversation remains available; retry conversion after resolving the attachment.');
                }
            }
            // A private, structured handoff brief makes the background and latest state easy for the next assigned agent to understand.
            $handoff_brief=self::build_handoff_brief($hc,$timeline,$actor_id,$mode);
            $brief_saved=$wpdb->insert($wpdb->prefix.'hck_ticket_messages',array(
                'ticket_id'=>$hck_id,'user_id'=>(int)$actor_id,'message'=>$handoff_brief,
                'is_admin'=>1,'is_internal'=>1,'is_system'=>0,
                'sender_name'=>'HelpCenter Handoff Brief','sender_type'=>'internal_note','created_at'=>$now
            ));
            if (!$brief_saved) throw new Exception('Could not save the private HelpCenter handoff brief: '.$wpdb->last_error);
            $link_inserted=$wpdb->insert($wpdb->prefix.'hck_hc_links',array('hc_ticket_id'=>(int)$hc_id,'hck_ticket_id'=>$hck_id,'conversation_id'=>(int)$hc->conversation_id,'idempotency_key'=>$idempotency,'converted_by'=>(int)$actor_id,'created_at'=>$now));
            $conversion_link_id=$link_inserted===1?(int)$wpdb->insert_id:0;
            if (!$conversion_link_id) throw new Exception('Could not save the HelpCenter ticket link: '.$wpdb->last_error);
            $hc_updated=$wpdb->update($hc_table,array('status'=>'converted','closed_at'=>$now,'last_activity'=>$now),array('id'=>(int)$hc_id));
            if ($hc_updated!==1) throw new Exception('Could not lock the original HelpCenter conversation as read-only: '.$wpdb->last_error);
            $cancel_pending_email=$wpdb->query($wpdb->prepare("UPDATE ".$wpdb->prefix."hc_ai_escalation_messages SET email_status='cancelled',email_error='Migrated to HCK ticket portal; customer replies are portal-only.' WHERE ticket_id=%d AND sender_type='agent' AND email_status IN ('pending','failed','sending')",(int)$hc_id));
            if ($cancel_pending_email===false) throw new Exception('Pending email replies could not be cancelled for HCK follow-up.');
            $conversion_note = $mode==='timeout'
                ? 'No support agent joined within five minutes. This concern has automatically become HCK follow-up ticket '.hck_get_ticket_number(hck_get_ticket($hck_id)).'. Please use the ticket portal for all further replies.'
                : ($mode==='legacy'?'This existing email follow-up was migrated to HCK ticket '.hck_get_ticket_number(hck_get_ticket($hck_id)).'. The original chat is now read-only. Continue all replies in the ticket portal.':'This conversation has been created as a follow-up ticket by a support agent ('.hck_get_ticket_number(hck_get_ticket($hck_id)).'). For more details, please open the follow-up ticket. The original AI conversation is now read-only; continue all further replies in the ticket portal.');
            $conversion_source_message_saved=$wpdb->insert($wpdb->prefix.'hc_ai_escalation_messages',array('ticket_id'=>(int)$hc_id,'conversation_id'=>(int)$hc->conversation_id,'sender_type'=>'system','sender_user_id'=>(int)$actor_id,'sender_name'=>'System','content'=>$conversion_note,'created_at'=>$now));
            $conversion_source_message_id=$conversion_source_message_saved===1?(int)$wpdb->insert_id:0;
            if (!$conversion_source_message_id) throw new Exception('The HelpCenter conversion notice could not be saved.');
            $conversion_log_action=$mode==='timeout'?'auto_created_from_helpcenter':'created_from_helpcenter';
            $conversion_log_saved=$wpdb->insert($wpdb->prefix.'hck_ticket_logs',array('ticket_id'=>$hck_id,'user_id'=>(int)$actor_id,'action'=>$conversion_log_action,'details'=>'Converted from HelpCenter conversation #'.$hc_id.' ('.$mode.')','created_at'=>$now));
            $conversion_log_id=$conversion_log_saved===1?(int)$wpdb->insert_id:0;
            if (!$conversion_log_id) throw new Exception('The HCK conversion audit entry could not be saved.');
            if (!$wp_user_id) { $guest_access_url=self::guest_link_for_chat((int)$hc_id,$hck_id,$email,$name); if (!$guest_access_url) throw new Exception('Could not create secure guest ticket access.'); }

            // Save the customer-facing conversion notice with the ticket itself.
            // A committed conversion must never depend on a later best-effort INSERT.
            $customer_message='Your concern has been moved to follow-up ticket '.$ticket_number.'. The original chatbot conversation is now read-only. Please use your secure ticket link for all further replies.';
            $system_saved=$wpdb->insert($wpdb->prefix.'hck_ticket_messages',array(
                'ticket_id'=>$hck_id,'user_id'=>(int)$actor_id,'message'=>$customer_message,
                'is_admin'=>1,'is_system'=>1,'sender_name'=>'Support','sender_type'=>'system','created_at'=>$now
            ));
            $system_message_id=$system_saved===1?(int)$wpdb->insert_id:0;
            if (!$system_message_id) throw new Exception('Could not save the HCK conversion notice.');

            if ($conversion_mirror_enabled) {
                $wpdb->last_error='';
                $copied_message_ids=$wpdb->get_col($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}hck_ticket_messages WHERE ticket_id=%d ORDER BY id ASC",
                    $hck_id
                ));
                if (!empty($wpdb->last_error) || !is_array($copied_message_ids)) {
                    throw new Exception('The converted HCK transcript could not be prepared for Cloudflare mirroring.');
                }
                $wpdb->last_error='';
                $copied_attachment_ids=$wpdb->get_col($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}hck_ticket_attachments WHERE ticket_id=%d ORDER BY id ASC",
                    $hck_id
                ));
                if (!empty($wpdb->last_error) || !is_array($copied_attachment_ids)) {
                    throw new Exception('The converted HCK attachments could not be prepared for Cloudflare mirroring.');
                }

                // Insert all outbox snapshots before commit. The outbox is part
                // of the transaction preflight, so a crash cannot leave a
                // committed conversion without durable mirror work to retry.
                $mirror_records=array(
                    array('hck_ticket',(int)$hck_id),
                    array('hck_log',(int)$conversion_log_id),
                    array('hc_conversation',(int)$hc_id),
                    array('hc_message',(int)$conversion_source_message_id)
                );
                foreach ($mirror_records as $mirror_record) {
                    $queued=hck_cf_live_enqueue_record($mirror_record[0],$mirror_record[1]);
                    if (!is_numeric($queued) || (int)$queued<=0) {
                        throw new Exception('A required Cloudflare conversion snapshot could not be queued for '.$mirror_record[0].' #'.$mirror_record[1].'.');
                    }
                    $conversion_mirror_outbox_ids[]=(int)$queued;
                }
                foreach ((array)$copied_message_ids as $copied_message_id) {
                    $queued=hck_cf_live_enqueue_record('hck_message',(int)$copied_message_id);
                    if (!is_numeric($queued) || (int)$queued<=0) {
                        throw new Exception('A converted HCK message could not be queued for Cloudflare mirroring.');
                    }
                    $conversion_mirror_outbox_ids[]=(int)$queued;
                }
                foreach ((array)$copied_attachment_ids as $copied_attachment_id) {
                    $queued=hck_cf_live_enqueue_record('hck_attachment',(int)$copied_attachment_id);
                    if (!is_numeric($queued) || (int)$queued<=0) {
                        throw new Exception('A converted HCK attachment could not be queued for Cloudflare mirroring.');
                    }
                    $conversion_mirror_outbox_ids[]=(int)$queued;
                }
            }

            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                $wpdb->last_error = '';
                $persisted_hc=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$hc_table} WHERE id=%d",(int)$hc_id));
                $hc_verify_error=(string)$wpdb->last_error;
                $wpdb->last_error = '';
                $persisted_link=$wpdb->get_row($wpdb->prepare("SELECT id,hck_ticket_id FROM {$wpdb->prefix}hck_hc_links WHERE hc_ticket_id=%d AND idempotency_key=%s LIMIT 1",(int)$hc_id,$idempotency));
                $link_verify_error=(string)$wpdb->last_error;
                $wpdb->last_error = '';
                $persisted_ticket=$wpdb->get_row($wpdb->prepare("SELECT id,hc_ticket_id FROM {$wpdb->prefix}hck_tickets WHERE id=%d",(int)$hck_id));
                $ticket_verify_error=(string)$wpdb->last_error;
                $wpdb->last_error = '';
                $persisted_source_message=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}hc_ai_escalation_messages WHERE id=%d AND ticket_id=%d AND sender_type='system'",(int)$conversion_source_message_id,(int)$hc_id));
                $source_message_verify_error=(string)$wpdb->last_error;
                $wpdb->last_error = '';
                $persisted_log=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s",(int)$conversion_log_id,(int)$hck_id,$conversion_log_action));
                $log_verify_error=(string)$wpdb->last_error;
                $wpdb->last_error = '';
                $persisted_system_message=(int)$wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}hck_ticket_messages WHERE id=%d AND ticket_id=%d AND is_system=1",
                    (int)$system_message_id,(int)$hck_id
                ));
                $system_message_verify_error=(string)$wpdb->last_error;
                $mirror_outbox_verify_error='';
                $persisted_mirror_outbox_count=0;
                if ($conversion_mirror_enabled) {
                    $mirror_ids=array_values(array_unique(array_filter(array_map('absint',$conversion_mirror_outbox_ids))));
                    if (!$mirror_ids || count($mirror_ids)!==count($conversion_mirror_outbox_ids)) {
                        $mirror_outbox_verify_error='Cloudflare conversion outbox IDs were incomplete.';
                    } else {
                        $marks=implode(',',array_fill(0,count($mirror_ids),'%d'));
                        $wpdb->last_error='';
                        $persisted_mirror_outbox_count=(int)$wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM ".hck_cf_live_outbox_table()." WHERE id IN ({$marks})",
                            $mirror_ids
                        ));
                        $mirror_outbox_verify_error=(string)$wpdb->last_error;
                    }
                }
                if ($hc_verify_error!=='' || $link_verify_error!=='' || $ticket_verify_error!=='' || $source_message_verify_error!=='' || $log_verify_error!=='' || $system_message_verify_error!=='' || $mirror_outbox_verify_error!=='') {
                    $preserve_copied_files=true;
                    $conversion_commit_unconfirmed=true;
                    throw new Exception('The database could not verify whether the HCK conversion and its Cloudflare mirror records committed. Copied attachments were retained to prevent data loss.');
                }
                if (!$persisted_hc || (string)$persisted_hc->status!=='converted'
                    || !$persisted_link || (int)$persisted_link->id!==$conversion_link_id || (int)$persisted_link->hck_ticket_id!==(int)$hck_id
                    || !$persisted_ticket || (int)$persisted_ticket->id!==(int)$hck_id || (int)$persisted_ticket->hc_ticket_id!==(int)$hc_id
                    || $persisted_source_message!==(int)$conversion_source_message_id || $persisted_log!==(int)$conversion_log_id
                    || $persisted_system_message!==(int)$system_message_id
                    || ($conversion_mirror_enabled && $persisted_mirror_outbox_count!==count($conversion_mirror_outbox_ids))) {
                    $preserve_copied_files=true;
                    $conversion_commit_unconfirmed=true;
                    throw new Exception('The HCK conversion transaction did not commit all required ticket, transcript, audit and mirror records.');
                }
            }
        } catch (Throwable $e) {
            $db_error=(string)$wpdb->last_error;
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
            if (!$preserve_copied_files) {
                foreach ($copied_files as $file) {
                    if (!is_string($file) || $file === '') continue;
                    // Stored paths may be private R2 references or upload URLs,
                    // not local filesystem paths. Use the shared reference-aware
                    // cleanup helper; if it is unavailable, leave the R2 key
                    // tracked for the scheduled orphan-cleanup worker.
                    if (function_exists('hck_cleanup_failed_agent_upload_file')) {
                        hck_cleanup_failed_agent_upload_file($file);
                    } elseif (strpos($file, 'r2://') === 0 && function_exists('hck_r2_delete_staged_object')) {
                        hck_r2_delete_staged_object(substr($file, 5));
                    }
                }
            }
            error_log('[HCK integration] Conversion failed for HC ticket '.$hc_id.'; actor='.$actor_id.'; mode='.$mode.'; error='.$e->getMessage().($db_error!==''?'; db='.$db_error:''));
            if ($conversion_commit_unconfirmed) return new WP_Error('conversion_commit_unconfirmed','The database could not confirm whether conversion completed. The original conversation and copied attachments were preserved. Refresh the conversation before retrying.');
            return new WP_Error('conversion_failed','Ticket conversion could not be completed. Your original conversation is preserved. Please retry; if it fails again, share the matching [HCK integration] error from the server log.');
        }
        if ($has_capacity_lock) hck_release_agent_capacity_lock($default_agent_id);
        // Timeout/unowned conversions enter the same automatic HCK assignment queue as customer-created tickets.
        if (!$default_agent_id && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'helpcenter_conversion');
        $ticket=hck_get_ticket($hck_id);
        if (function_exists('hck_notify_new_ticket_admin')) hck_notify_new_ticket_admin($hck_id);
        $portal_url=$wp_user_id?hck_customer_url('view/'.$hck_id.'/'):$guest_access_url;
        if (!$wp_user_id && $guest_access_url) set_transient('hc_hck_guest_url_'.(int)$hc_id,$guest_access_url,DAY_IN_SECONDS);
        // HCK's ticket-created notification and HelpCenter's follow-up notification are deliberately separate.
        // HCK's configured new-ticket email template is used for both account and guest customers.
        // Guest tickets receive a unique OTP access link through the template's {ticket_url} tag.
        $hck_customer_sent = function_exists('hck_notify_new_ticket_customer') ? hck_notify_new_ticket_customer($hck_id) : false;
        if (!$hck_customer_sent) {
            $fallback_ticket_link=$wp_user_id?$portal_url:self::create_guest_access_link($hck_id,$email,$name);
            $fallback_body='<p>Hello '.esc_html($name).',</p><p>Your HCK support ticket has been created.</p><p><strong>Ticket: '.esc_html(hck_get_ticket_number($ticket)).'</strong></p><p>Open this secure link. If you do not have a website account, enter the one-time code sent to this email and choose whether to create an account or continue as a guest.</p>'.hck_email_button('Open your support ticket',$fallback_ticket_link?:$portal_url);
            $fallback_tags = hck_email_build_tags($ticket, get_userdata((int)$wp_user_id));
            $fallback_tags['{ticket_url}'] = $fallback_ticket_link ?: $portal_url;
            $hck_customer_sent = hck_send_template_mail($email, 'email_new_ticket_customer', $fallback_tags);
        }
        $followup_link=$wp_user_id?$portal_url:self::create_guest_access_link($hck_id,$email,$name);
        $followup_reason=$mode==='timeout'?'No support agent connected within five minutes, so your concern has become a follow-up ticket.':($mode==='legacy'?'Your existing email follow-up has been moved into the HCK ticket system.':'Our support agent has moved your conversation to follow-up.');
        $followup_tags = hck_email_build_tags($ticket, get_userdata((int)$wp_user_id));
        $followup_tags['{customer_name}'] = $name;
        $followup_tags['{followup_reason}'] = $followup_reason;
        $followup_tags['{ticket_url}'] = $followup_link ?: $portal_url;
        $followup_sent = hck_send_template_mail($email, 'email_followup_created_customer', $followup_tags);
        if (!$hck_customer_sent || !$followup_sent) error_log('[HCK integration] Customer notification transport issue for ticket '.$hck_id.'; email='.$email.'; HCK-created='.($hck_customer_sent?'accepted':'failed').'; HC-followup='.($followup_sent?'accepted':'failed').'; mail_error='.(isset($GLOBALS['phpmailer']) && is_object($GLOBALS['phpmailer']) ? 'check SMTP provider log' : 'wp_mail did not confirm acceptance'));
        if ($mode==='timeout' && HC_Core::get_setting('hc_ai_escalation_offline_email','1')!=='0') {
            $raw=(string)HC_Core::get_setting('hc_ai_escalation_recipients',get_option('admin_email'));
            $recipients=array_values(array_unique(array_filter(array_map('sanitize_email',preg_split('/[,;\s]+/',$raw)))));
            $internal_tags = hck_email_build_tags($ticket, get_userdata((int)$wp_user_id));
            $internal_tags['{customer_name}'] = $name;
            $internal_tags['{reason}'] = wp_strip_all_tags((string)$hc->issue);
            foreach($recipients as $recipient) if(is_email($recipient)) hck_send_template_mail($recipient, 'email_followup_created_internal', $internal_tags);
        }
        return array('ticket_id'=>$hck_id,'ticket_number'=>hck_get_ticket_number($ticket),'url'=>$wp_user_id?$portal_url:'','admin_url'=>hck_admin_url('view/'.$hck_id.'/'),'guest'=>!$wp_user_id,'guest_access_url'=>$wp_user_id?'':$guest_access_url,'email_sent'=>(bool)$hck_customer_sent,'followup_email_sent'=>(bool)$followup_sent,'auto_created'=>$mode==='timeout','message'=>$mode==='timeout'?'No agent joined within five minutes. Your concern has been recorded as a follow-up ticket. Please continue in the ticket portal.':'Conversation converted to a follow-up ticket. The original chat is now read-only.');
    }

    /** Keep the original HelpCenter conversation closed when its HCK ticket is resolved/closed. */
    public static function sync_helpcenter_status($hck_ticket_id, $status, $actor_id = 0) {
        global $wpdb;
        $hck_ticket_id=absint($hck_ticket_id);
        if (!$hck_ticket_id || !in_array($status,array('resolved','closed'),true)) return;
        $links=$wpdb->prefix.'hck_hc_links'; $hc=$wpdb->prefix.'hc_ai_escalations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))!==$links) return;
        $ticket=hck_get_ticket($hck_ticket_id);
        $closed_by=absint($actor_id) ?: ($ticket && function_exists('hck_get_ticket_agent_id') ? hck_get_ticket_agent_id($ticket) : 0);
        $closed_at=$ticket ? ((string)($ticket->closed_at ?: ($ticket->resolved_at ?: current_time('mysql')))) : current_time('mysql');
        $ids=$wpdb->get_col($wpdb->prepare("SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id=%d",$hck_ticket_id));
        foreach ((array)$ids as $hc_id) {
            $now=current_time('mysql');
            // A converted HelpCenter chat becomes formally closed when its HCK source
            // ticket is resolved/closed. The link keeps it identifiable as migrated.
            $hc_updated=$wpdb->update($hc,array('status'=>'closed','closed_at'=>$closed_at,'closed_by_agent_id'=>$closed_by,'last_activity'=>$now),array('id'=>(int)$hc_id));
            if ($hc_updated !== false && function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation', (int)$hc_id);
            $note='The linked HCK ticket has been '.$status.'. This HelpCenter conversation remains closed and read-only. Start a new conversation for a new concern.';
            $already=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}hc_ai_escalation_messages WHERE ticket_id=%d AND sender_type='system' AND content=%s",(int)$hc_id,$note));
            if(!$already) {
                $note_saved=$wpdb->insert($wpdb->prefix.'hc_ai_escalation_messages',array('ticket_id'=>(int)$hc_id,'sender_type'=>'system','sender_user_id'=>0,'sender_name'=>'System','content'=>$note,'created_at'=>$now));
                if ($note_saved && function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_message', (int)$wpdb->insert_id);
            }
        }
    }

    /** Block a new human handoff while an earlier HelpCenter follow-up has no public agent response. */
    public static function blocking_followup($user_id,$email,$visitor_hash = '') {
        global $wpdb;
        $tickets=$wpdb->prefix.'hck_tickets'; $links=$wpdb->prefix.'hck_hc_links'; $messages=$wpdb->prefix.'hck_ticket_messages'; $hc_table=$wpdb->prefix.'hc_ai_escalations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))!==$links) return null;
        $email=sanitize_email($email); $user_id=absint($user_id);
        if (!$user_id && !is_email($email) && !preg_match('/^[a-f0-9]{64}$/',(string)$visitor_hash)) return null;
        $identity=$user_id ? $wpdb->prepare('(t.user_id=%d OR (t.user_id=0 AND t.customer_email=%s))',$user_id,$email) : (is_email($email) ? $wpdb->prepare('t.customer_email=%s',$email) : '1=0');
        $visitor_hash=sanitize_text_field($visitor_hash);
        if (preg_match('/^[a-f0-9]{64}$/',$visitor_hash)) $identity='('.$identity.' OR hc.visitor_hash='.$wpdb->prepare('%s',$visitor_hash).')';
        $row=$wpdb->get_row("SELECT t.*,l.hc_ticket_id FROM {$tickets} t INNER JOIN {$links} l ON l.hck_ticket_id=t.id INNER JOIN {$hc_table} hc ON hc.id=l.hc_ticket_id WHERE {$identity} AND t.status NOT IN ('closed','resolved') AND NOT EXISTS (SELECT 1 FROM {$messages} m WHERE m.ticket_id=t.id AND m.is_internal=0 AND m.is_system=0 AND (m.sender_type='agent' OR (m.is_admin=1 AND m.sender_type<>'ai')) AND (m.source_message_id IS NULL OR m.source_message_id='')) ORDER BY t.created_at DESC LIMIT 1");
        if (!$row) return null;
        $row->portal_url=(int)$row->user_id>0 ? hck_customer_url('view/'.(int)$row->id.'/') : '';
        if (!(int)$row->user_id) {
            $guest_url=self::guest_link_for_chat((int)$row->hc_ticket_id,(int)$row->id,(string)$row->customer_email,(string)$row->customer_name);
            if ($guest_url) $row->portal_url=$guest_url;
        }
        return $row;
    }

    public static function ajax_resend_guest_access() {
        if (!function_exists('hck_is_agent') || !hck_is_agent()) {
            wp_send_json_error(array('message'=>'You are not authorized to resend guest ticket access.'),403);
        }
        check_ajax_referer('hck_nonce','nonce');
        if (!function_exists('hck_emails_enabled') || !hck_emails_enabled()) {
            wp_send_json_error(array('message'=>'HCK email notifications are disabled. Enable them before resending guest access.'),503);
        }

        global $wpdb;
        $ticket_id=absint($_POST['ticket_id']??0);
        if (!$ticket_id) wp_send_json_error(array('message'=>'Invalid ticket.'),400);

        $tickets=$wpdb->prefix.'hck_tickets';
        $tokens=$wpdb->prefix.'hck_guest_access_tokens';
        $logs=$wpdb->prefix.'hck_ticket_logs';
        if (!function_exists('hck_notification_transaction_tables')) {
            wp_send_json_error(array('message'=>'Secure guest-access notification storage is unavailable. No link was changed.'),503);
        }
        $transaction_tables=hck_notification_transaction_tables(array($tickets,$tokens,$logs),true);
        if ($transaction_tables===false) {
            wp_send_json_error(array('message'=>'Guest-access token or email-outbox storage is not ready. No link was changed.'),503);
        }
        foreach (array_unique(array_merge($transaction_tables,array($tickets,$tokens,$logs))) as $table) {
            $wpdb->last_error='';
            $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table));
            if (!empty($wpdb->last_error)||!$status||strtolower((string)($status->Engine??''))!=='innodb') {
                wp_send_json_error(array('message'=>'Guest-access changes are temporarily unavailable because database storage is not transaction-ready. No link was changed.'),503);
            }
        }
        if (!function_exists('hck_queue_template_mail') || !function_exists('hck_email_build_tags')
            || !function_exists('hck_email_outbox_table') || !function_exists('hck_email_outbox_dispatch_after_commit')) {
            wp_send_json_error(array('message'=>'The durable email service is unavailable. No guest-access link was changed.'),503);
        }

        $wpdb->last_error='';
        if ($wpdb->query('START TRANSACTION')===false) {
            wp_send_json_error(array('message'=>'A safe guest-access rotation could not be started. Please retry.'),503);
        }
        $locked=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE",$ticket_id));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket could not be locked safely. No guest-access link was changed.'),503);
        }
        if (!$locked || hck_get_ticket_user_id($locked)>0 || !empty($locked->merged_into)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is already linked to an account, was merged, or no longer exists.'),404);
        }
        if (!hck_user_can_handle_ticket($locked)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the currently assigned agent can resend guest access for this ticket.'),403);
        }
        $email=sanitize_email((string)($locked->customer_email??''));
        if (!is_email($email)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket does not have a valid customer email address.'),400);
        }

        try {
            $claim_url=self::create_guest_access_link($ticket_id,$email,$locked->customer_name?:'Customer');
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            error_log('[HCK guest access] Could not create a secure token for ticket '.$ticket_id.': '.$error->getMessage());
            wp_send_json_error(array('message'=>'A secure access link could not be created. Please retry.'),500);
        }
        if (!$claim_url) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Could not create a secure access link. Please try again.'),500);
        }
        $claim_path=(string)wp_parse_url($claim_url,PHP_URL_PATH);
        if (!preg_match('~/ticket/claim/([A-Fa-f0-9]{64})/?$~',$claim_path,$token_match)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The generated secure access link failed validation. No older link was disabled.'),500);
        }
        $new_token_hash=hash('sha256',$token_match[1]);
        $now=current_time('mysql');

        // Only invalidate older, unused, unexpired links after the replacement
        // token has been created. Both changes remain reversible until the
        // replacement email and audit row are durably queued in this transaction.
        $revoked=$wpdb->query($wpdb->prepare(
            "UPDATE {$tokens} SET used_at=%s
             WHERE ticket_id=%d AND email=%s AND token_hash<>%s
               AND used_at IS NULL AND expires_at>%s",
            $now,$ticket_id,$email,$new_token_hash,$now
        ));
        if ($revoked===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Older guest-access links could not be invalidated safely. No replacement was sent.'),503);
        }

        $tags=hck_email_build_tags($locked,false);
        $tags['{customer_name}']=$locked->customer_name?:'there';
        $tags['{ticket_url}']=$claim_url;
        $notification_key='hck:guest-access-resent:'.$ticket_id.':'.$new_token_hash;
        $queued=hck_queue_template_mail(
            $email,'email_guest_access_link',$tags,'',$notification_key,'guest_access_resent',true
        );
        if ($queued!==true) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The replacement access email could not be saved to the durable email queue. No older link was disabled.'),503);
        }

        $log_saved=$wpdb->insert($logs,array(
            'ticket_id'=>$ticket_id,'user_id'=>get_current_user_id(),
            'action'=>'guest_access_resent',
            'details'=>'A replacement secure guest access link was queued; all earlier unused links were invalidated.',
            'created_at'=>$now
        ),array('%d','%d','%s','%s','%s'));
        if ($log_saved!==1) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The guest-access audit entry could not be saved. No link was changed.'),500);
        }
        $log_id=(int)$wpdb->insert_id;
        $outbox_key_hash=hash('sha256',$notification_key);
        $commit=$wpdb->query('COMMIT');
        if ($commit===false) {
            $wpdb->query('ROLLBACK');
            $wpdb->last_error='';
            $persisted_token=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$tokens} WHERE ticket_id=%d AND email=%s AND token_hash=%s AND used_at IS NULL AND expires_at>%s",
                $ticket_id,$email,$new_token_hash,current_time('mysql')
            ));
            $token_error=(string)$wpdb->last_error;
            $wpdb->last_error='';
            $persisted_log=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$logs} WHERE id=%d AND ticket_id=%d AND action='guest_access_resent'",
                $log_id,$ticket_id
            ));
            $log_error=(string)$wpdb->last_error;
            $wpdb->last_error='';
            $persisted_email=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM ".hck_email_outbox_table()." WHERE notification_key=%s",
                $outbox_key_hash
            ));
            $email_error=(string)$wpdb->last_error;
            $wpdb->last_error='';
            $still_valid=$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tokens}
                 WHERE ticket_id=%d AND email=%s AND token_hash<>%s
                   AND used_at IS NULL AND expires_at>%s",
                $ticket_id,$email,$new_token_hash,current_time('mysql')
            ));
            $old_error=(string)$wpdb->last_error;
            if ($token_error!==''||$log_error!==''||$email_error!==''||$old_error!==''||!$persisted_token
                ||(int)$persisted_log!==$log_id||!$persisted_email||(int)$still_valid!==0) {
                wp_send_json_error(array('message'=>'The database could not confirm whether the replacement guest-access email was queued. Refresh before retrying.'),503);
            }
        }

        if (function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hck_log',$log_id);
        // hck_queue_template_mail(..., defer_dispatch=true) registers a
        // shutdown dispatcher, so delivery starts after this transaction commits.
        wp_send_json_success(array(
            'message'=>'A new secure access email was queued for '.$email.'. All previously unused guest-access links for this ticket have been disabled.',
            'email_queued'=>true
        ));
    }

    private static function linked($hc_id,$lock=false) { global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.$wpdb->prefix.'hck_hc_links WHERE hc_ticket_id=%d'.($lock?' FOR UPDATE':''),(int)$hc_id)); }
    private static function response_for_link($link) {
        $t=hck_get_ticket($link->hck_ticket_id); $guest=!$t || !(int)$t->user_id;
        $url=$guest?self::guest_link_for_chat((int)$link->hc_ticket_id,(int)$link->hck_ticket_id,(string)($t->customer_email??''),(string)($t->customer_name??'Customer')):hck_customer_url('view/'.(int)$link->hck_ticket_id.'/');
        return array('ticket_id'=>(int)$link->hck_ticket_id,'ticket_number'=>$t?hck_get_ticket_number($t):'','url'=>$url,'admin_url'=>hck_admin_url('view/'.(int)$link->hck_ticket_id.'/'),'guest'=>$guest,'already_converted'=>true);
    }

    /**
     * Resolve the original handoff concern from the first visitor handoff message.
     * The dedicated issue column is a fallback because older records may have no
     * message row. Strip known timeout UI text if an older record contains it.
     */
    private static function original_issue_text($hc) {
        global $wpdb;
        $clean = function($value) {
            $value = trim(wp_strip_all_tags((string) $value));
            $value = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', $value);
            $value = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*)+/iu', ' ', (string) $value);
            $value = preg_replace('/(?:\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', (string) $value);
            $value = preg_replace('/[ \\t]+/u', ' ', (string) $value);
            $value = preg_replace('/\\n{3,}/u', "\\n\\n", (string) $value);
            return trim((string) $value);
        };

        // The issue column is the authoritative value submitted by the handoff form.
        $issue = $hc ? $clean($hc->issue ?? '') : '';
        if (mb_strlen($issue) >= 100 || !$hc || empty($hc->id)) return $issue;

        // Older/broken records may have a status message in issue or no issue at all.
        // Recover the first detailed visitor handoff message as a fallback.
        $table = $wpdb->prefix . 'hc_ai_escalation_messages';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists === $table) {
            $message_issue = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT content FROM {$table} WHERE ticket_id=%d AND sender_type='visitor' AND CHAR_LENGTH(TRIM(content))>=100 ORDER BY id ASC LIMIT 1",
                (int) $hc->id
            ));
            $message_issue = $clean($message_issue);
            if ($message_issue !== '') return $message_issue;
        }
        return $issue;
    }

    /** Build a concise internal handoff note; the full source timeline remains separately preserved. */
    private static function build_handoff_brief($hc, $timeline, $actor_id, $mode) {
        $clean = static function($value, $limit = 900) {
            $value = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$value)));
            if (function_exists('mb_strlen') && mb_strlen($value) > $limit) $value = mb_substr($value, 0, $limit) . '…';
            elseif (strlen($value) > $limit) $value = substr($value, 0, $limit) . '…';
            return $value;
        };
        $counts = array('visitor'=>0, 'ai'=>0, 'agent'=>0, 'internal_note'=>0, 'system'=>0);
        $last_customer = ''; $last_agent = '';
        foreach ((array)$timeline as $entry) {
            $type = (string)($entry['type'] ?? '');
            if (isset($counts[$type])) $counts[$type]++;
            $message = $clean($entry['message'] ?? '', 900);
            if ($type === 'visitor' && $message !== '') $last_customer = $message;
            if ($type === 'agent' && $message !== '') $last_agent = $message;
        }
        $agent = $actor_id ? get_userdata((int)$actor_id) : false;
        $agent_name = $agent ? ($agent->display_name ?: $agent->user_login) : 'Automatic HelpCenter follow-up';
        $reason = $mode === 'timeout' ? 'No human agent connected within the five-minute waiting window.' : ($mode === 'legacy' ? 'An existing HelpCenter email follow-up was migrated into HCK.' : 'The assigned support agent moved this conversation into HCK follow-up.');
        $issue = self::original_issue_text($hc);
        $lines = array(
            'HELPCENTER HANDOFF BRIEF — INTERNAL / AGENTS ONLY',
            'Source conversation: #'.(int)$hc->id,
            'Customer: '.sanitize_text_field((string)($hc->visitor_name ?: 'Customer')).' <'.sanitize_email((string)$hc->visitor_email).'>',
            'Transferred by: '.$clean($agent_name, 160),
            'Transferred at: '.current_time('mysql'),
            'Handoff reason: '.$reason,
            '',
            'CUSTOMER’S ORIGINAL CONCERN',
            $issue !== '' ? $clean($issue, 1800) : 'No separate detailed concern was recorded.',
            '',
            'CONVERSATION BACKGROUND',
            'Customer messages: '.$counts['visitor'].' · AI replies: '.$counts['ai'].' · Human-agent replies: '.$counts['agent'].' · Private notes: '.$counts['internal_note'].' · System events: '.$counts['system'],
            'The complete imported AI and human-support transcript, including transferred attachments where available, is preserved in this ticket history.',
            '',
            'LATEST CUSTOMER UPDATE',
            $last_customer !== '' ? $last_customer : 'No separate customer message was found in the source transcript.',
            '',
            'LATEST HUMAN-AGENT UPDATE',
            $last_agent !== '' ? $last_agent : 'No human-agent reply was recorded before the handoff.'
        );
        if (!empty($hc->ai_summary)) {
            $lines[] = '';
            $lines[] = 'EXISTING AI CONVERSATION SUMMARY';
            $lines[] = $clean($hc->ai_summary, 1400);
        }
        $lines[] = '';
        $lines[] = 'This note is private to authorized support agents. It is not sent to the customer. Use the original messages below for the exact wording and chronology.';
        return implode("\n", $lines);
    }

    private static function build_timeline($hc) {
        global $wpdb; $out=array();
        // Transfer only the AI conversation explicitly linked to this support ticket.
        // Do not merge unrelated conversations merely because they share a browser session.
        if (!empty($hc->conversation_id)) {
            $ai = $wpdb->get_results($wpdb->prepare("SELECT id,role,content,created_at FROM {$wpdb->prefix}hc_ai_messages WHERE conversation_id=%d AND role IN ('user','assistant') ORDER BY id ASC",(int)$hc->conversation_id), ARRAY_A);
            foreach ((array)$ai as $m) $out[]=array('time'=>$m['created_at'],'created_at'=>$m['created_at'],'type'=>$m['role']==='user'?'visitor':'ai','name'=>$m['role']==='user'?$hc->visitor_name:'AI Assistant','user_id'=>$m['role']==='user'?(int)$hc->user_id:0,'message'=>(string)$m['content'],'source_id'=>'ai:'.(int)$m['id'],'internal'=>false);
        }
        $ai_user_texts = array();
        foreach ($out as $prior) if ($prior['type'] === 'visitor') $ai_user_texts[hash('sha256',trim(wp_strip_all_tags($prior['message'])))] = true;
        $msgs=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.$wpdb->prefix.'hc_ai_escalation_messages WHERE ticket_id=%d ORDER BY id ASC',(int)$hc->id));
        foreach ((array)$msgs as $m) {
            if ($m->sender_type === 'visitor' && isset($ai_user_texts[hash('sha256',trim(wp_strip_all_tags((string)$m->content)))])) continue;
            $att=null; $message_content=(string)$m->content;
            if (!empty($m->attachment_path)) {
                if (self::attachment_source_available($m)) $att=$m;
                else $message_content .= ($message_content!==''?"\n\n":'').'[Attachment could not be transferred because the original file is no longer available: '.sanitize_text_field($m->attachment_name ?: basename((string)$m->attachment_path)).']';
            } elseif (!empty($m->attachment_name) && !empty($m->attachment_deleted_at)) {
                $message_content .= ($message_content!==''?"\n\n":'').'[Attachment expired in HelpCenter storage: '.sanitize_text_field($m->attachment_name).']';
            }
            $is_internal = $m->sender_type === 'internal_note';
            $source_message_id='hcmsg:'.(int)$m->id;
            // A previously delivered agent email in a legacy pending_email conversation counts as an agent response for the re-escalation gate.
            if ($hc->status==='pending_email' && $m->sender_type==='agent' && ($m->email_status??'')==='sent') $source_message_id='';
            $out[]=array('time'=>$m->created_at,'created_at'=>$m->created_at,'type'=>$is_internal?'internal_note':($m->sender_type==='visitor'?'visitor':($m->sender_type==='system'?'system':'agent')),'name'=>$m->sender_name ?: ($m->sender_type==='visitor'?$hc->visitor_name:'Support'),'user_id'=>(int)$m->sender_user_id,'message'=>$message_content,'source_id'=>$source_message_id,'attachment'=>$att,'internal'=>$is_internal);
        }
        if (!empty($hc->ai_summary)) $out[]=array('time'=>$hc->created_at,'created_at'=>$hc->created_at,'type'=>'internal_note','name'=>'AI Support Summary','user_id'=>0,'message'=>"AI-generated conversation summary (internal):\n".(string)$hc->ai_summary,'source_id'=>'aisummary:'.(int)$hc->id,'internal'=>true);
        usort($out,function($a,$b){$c=strcmp($a['time'],$b['time']);return $c?:strcmp($a['source_id'],$b['source_id']);});
        if (!$out) {
            $issue = self::original_issue_text($hc);
            if ($issue !== '') $out[]=array('time'=>$hc->created_at,'created_at'=>$hc->created_at,'type'=>'visitor','name'=>$hc->visitor_name,'user_id'=>(int)$hc->user_id,'message'=>$issue,'source_id'=>'hcissue:'.(int)$hc->id);
        }
        return $out;
    }

    /**
     * Check availability without materializing an R2 object to a temporary file.
     * build_timeline() calls this for every attachment before the transactional
     * copy; using attachment_source() there used to create an unowned temp file
     * and then download the same R2 object a second time in copy_attachment().
     */
    private static function attachment_source_available($m) {
        $stored=(string)($m->attachment_path??'');
        if (strpos($stored,'r2://')===0) {
            if (!function_exists('hck_r2_request')) return false;
            $response=hck_r2_request('HEAD',substr($stored,5));
            return !is_wp_error($response) && (int)wp_remote_retrieve_response_code($response)===200;
        }
        return (bool)self::attachment_source($m);
    }

    private static function attachment_source($m) {
        $stored=(string)$m->attachment_path;
        if (strpos($stored,'r2://')===0 && function_exists('hck_r2_get_object')) {
            $bytes=hck_r2_get_object(substr($stored,5));
            if(is_wp_error($bytes)||!is_string($bytes)) return false;
            $tmp=wp_tempnam($m->attachment_name ?: 'hc-attachment');
            if(!$tmp) return false;
            $written=file_put_contents($tmp,$bytes,LOCK_EX);
            if($written===false || $written!==strlen($bytes)) {
                @unlink($tmp);
                return false;
            }
            return $tmp;
        }
        $file=basename($stored); $uploads=wp_upload_dir();
        $bases=array(HC_PATH.'storage/attachments',trailingslashit(get_stylesheet_directory()).'helpcenter/storage/attachments',trailingslashit($uploads['basedir']).'helpcenter-private');
        foreach($bases as $candidate){$base=realpath($candidate);$path=$base?realpath($base.DIRECTORY_SEPARATOR.$file):false;if($path&&$base&&strpos($path,$base.DIRECTORY_SEPARATOR)===0&&is_readable($path))return $path;}
        return false;
    }

    private static function copy_attachment($m,$ticket_id,$message_id,$user_id) {
        global $wpdb;
        $file=basename((string)$m->attachment_path); $src=self::attachment_source($m);
        if (!$src) return false;
        $safe=sanitize_file_name($m->attachment_name ?: $file); $new=wp_generate_password(24,false,false).'_'.$safe;
        $size=filesize($src); if($size===false||$size<0){if(strpos($src,get_temp_dir())===0)@unlink($src);return false;} $stored_path='';
        if (function_exists('hck_r2_storage_mode') && hck_r2_storage_mode()==='r2') {
            $key='hck-tickets/'.$new;
            if (!function_exists('hck_r2_track_staged') || !hck_r2_track_staged($key, 2 * HOUR_IN_SECONDS)) {
                if (strpos($src,get_temp_dir())===0) @unlink($src);
                error_log('[HCK integration] Could not register copied attachment for R2 orphan cleanup.');
                return false;
            }
            $put=hck_r2_put_file($key,$src,(string)($m->attachment_mime ?: 'application/octet-stream'));
            if(is_wp_error($put)){if(strpos($src,get_temp_dir())===0)@unlink($src);return false;}
            $stored_path='r2://'.$key;
        } else {
            $dir=hck_upload_dir();
            if (is_wp_error($dir)) { if(strpos($src,get_temp_dir())===0)@unlink($src); return false; }
            $dest=$dir.$new;
            if (!copy($src,$dest)) { if(strpos($src,get_temp_dir())===0)@unlink($src); return false; }
            $upload=wp_upload_dir(); $stored_path=trailingslashit($upload['baseurl']).'hck-tickets/'.$new;
        }
        if(strpos($src,get_temp_dir())===0)@unlink($src);
        $saved=$wpdb->insert($wpdb->prefix.'hck_ticket_attachments',array('ticket_id'=>$ticket_id,'message_id'=>$message_id,'filename'=>$safe,'file_path'=>$stored_path,'file_size'=>$size,'file_type'=>pathinfo($safe,PATHINFO_EXTENSION),'uploaded_by'=>$user_id,'created_at'=>current_time('mysql')));
        if (!$saved) {
            if (strpos($stored_path,'r2://')===0) {
                // Without the reference-aware helper the object stays tracked for retry cleanup.
                if (function_exists('hck_r2_delete_staged_object')) {
                    hck_r2_delete_staged_object(substr($stored_path,5));
                }
            } else {
                @unlink($dest);
            }
            return false;
        }
        return $stored_path;
    }


}
HCK_HelpCenter_Integration::register();
