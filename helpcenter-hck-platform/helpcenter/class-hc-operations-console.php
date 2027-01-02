<?php
/** Unified Support Command Center data and supervisor actions. */
if (!defined('ABSPATH')) exit;

final class HC_Operations_Console {
    private static $registered = false;

    public static function register() {
        if (self::$registered) return;
        self::$registered = true;
        add_action('wp_ajax_hc_ops_snapshot', array(__CLASS__,'snapshot_ajax'));
        add_action('wp_ajax_hc_ops_save_capacity', array(__CLASS__,'save_capacity_ajax'));
        add_action('wp_ajax_hc_ops_save_assignment', array(__CLASS__,'save_assignment_ajax'));
        add_action('wp_ajax_hc_ops_save_quick_replies', array(__CLASS__,'save_quick_replies_ajax'));
    }
    private static function allowed() {
        return current_user_can('manage_options') || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user());
    }
    private static function guard() {
        if (!is_user_logged_in() || !self::allowed()) wp_send_json_error(array('message'=>'Supervisor access is required.'),403);
        if (!check_ajax_referer('hc_ops_console','nonce',false)) wp_send_json_error(array('message'=>'Session expired. Refresh and retry.'),403);
    }
    private static function table_exists($table) {
        global $wpdb;
        // Table membership cannot change during a normal request. Cache the
        // existence check so per-agent analytics never repeats SHOW TABLES.
        static $cache = array();
        $table = (string) $table;
        if (array_key_exists($table, $cache)) return $cache[$table];
        $cache[$table] = $wpdb->get_var($wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table)
        )) === $table;
        return $cache[$table];
    }
    /**
     * Confirm a settings table can participate in an all-or-nothing MySQL transaction.
     * START TRANSACTION succeeds even when a table uses a non-transactional engine.
     */
    private static function table_engine($table) {
        global $wpdb;
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table), ARRAY_A);
        return is_array($status) ? strtolower((string) ($status['Engine'] ?? '')) : '';
    }
    /**
     * Return availability-session evidence from the existing agent session ledger.
     * The current presence heartbeat decides whether the agent is online; this
     * table supplies elapsed available time and is never used to infer online state.
     */
    private static function availability_sessions() {
        global $wpdb;
        $table = $wpdb->prefix . 'support_agent_availability_sessions';
        if (!self::table_exists($table)) return array();

        $now = current_time('mysql');
        $today_start = current_time('Y-m-d') . ' 00:00:00';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id,
                    SUM(GREATEST(0,TIMESTAMPDIFF(SECOND,GREATEST(started_at,%s),LEAST(COALESCE(ended_at,%s),%s)))) AS available_seconds_today,
                    MAX(CASE WHEN ended_at IS NULL AND status='available' THEN started_at ELSE NULL END) AS available_since,
                    MAX(CASE WHEN ended_at IS NULL AND status='available' THEN GREATEST(0,TIMESTAMPDIFF(SECOND,started_at,%s)) ELSE 0 END) AS current_available_seconds
             FROM {$table}
             WHERE status='available' AND started_at<%s AND (ended_at IS NULL OR ended_at>%s)
             GROUP BY user_id",
            $today_start, $now, $now, $now, $now, $today_start
        ), ARRAY_A);
        $out = array();
        foreach ((array) $rows as $row) {
            $out[(int) $row['user_id']] = array(
                'available_seconds_today' => max(0, (int) $row['available_seconds_today']),
                'current_available_seconds' => max(0, (int) $row['current_available_seconds']),
                'available_since' => !empty($row['available_since']) ? (string) $row['available_since'] : null,
            );
        }
        return $out;
    }

    private static function staff_ids() {
        static $staff_id_cache = null;
        if (is_array($staff_id_cache)) return $staff_id_cache;
        $ids=array();
        $raw=class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_agent_ids',''):'';
        $ids=array_merge($ids,array_map('absint',preg_split('/[,;\\s]+/',(string)$raw)));
        foreach(array('administrator','shop_manager','hc_support_agent') as $role)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('role'=>$role,'fields'=>'ID','number'=>500))));
        foreach(array('manage_options','manage_woocommerce','hc_agent_portal_access','hc_manage_ai_escalations','hck_reply_tickets') as $cap)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('capability'=>$cap,'fields'=>'ID','number'=>500))));
        $staff_id_cache = array_values(array_unique(array_filter($ids)));
        return $staff_id_cache;
    }

    /**
     * Resolution throughput for the last seven days and the preceding seven-day
     * period. Both products are aggregated once, separately, without per-agent
     * query loops or changes to their ticket records.
     */
    private static function resolution_trends() {
        global $wpdb;
        $seven_days_ago = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (7 * DAY_IN_SECONDS));
        $fourteen_days_ago = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (14 * DAY_IN_SECONDS));
        $out = array();
        $merge = function($rows) use (&$out) {
            foreach ((array) $rows as $row) {
                $agent_id = (int) ($row['agent_id'] ?? 0);
                if (!$agent_id) continue;
                if (!isset($out[$agent_id])) $out[$agent_id] = array('resolved_7d'=>0,'resolved_previous_7d'=>0);
                $out[$agent_id]['resolved_7d'] += max(0, (int) ($row['resolved_7d'] ?? 0));
                $out[$agent_id]['resolved_previous_7d'] += max(0, (int) ($row['resolved_previous_7d'] ?? 0));
            }
        };
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        if (self::table_exists($hc_table)) {
            $resolved_at = 'COALESCE(closed_at,archived_at)';
            $sql = "SELECT assigned_agent_id AS agent_id,
                           SUM(CASE WHEN {$resolved_at}>=%s THEN 1 ELSE 0 END) AS resolved_7d,
                           SUM(CASE WHEN {$resolved_at}>=%s AND {$resolved_at}<%s THEN 1 ELSE 0 END) AS resolved_previous_7d
                    FROM {$hc_table}
                    WHERE assigned_agent_id>0 AND status IN ('closed','archived') AND {$resolved_at}>=%s
                    GROUP BY assigned_agent_id";
            $merge($wpdb->get_results($wpdb->prepare($sql, array($seven_days_ago,$fourteen_days_ago,$seven_days_ago,$fourteen_days_ago)), ARRAY_A));
        }
        $hck_table = $wpdb->prefix . 'hck_tickets';
        if (self::table_exists($hck_table)) {
            $agent_expression = 'COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))';
            $resolved_at = 'COALESCE(resolved_at,closed_at)';
            $sql = "SELECT {$agent_expression} AS agent_id,
                           SUM(CASE WHEN {$resolved_at}>=%s THEN 1 ELSE 0 END) AS resolved_7d,
                           SUM(CASE WHEN {$resolved_at}>=%s AND {$resolved_at}<%s THEN 1 ELSE 0 END) AS resolved_previous_7d
                    FROM {$hck_table}
                    WHERE {$agent_expression}>0 AND (merged_into IS NULL OR merged_into=0)
                      AND status IN ('resolved','closed') AND {$resolved_at}>=%s
                    GROUP BY {$agent_expression}";
            $merge($wpdb->get_results($wpdb->prepare($sql, array($seven_days_ago,$fourteen_days_ago,$seven_days_ago,$fourteen_days_ago)), ARRAY_A));
        }
        return $out;
    }

    /**
     * Aggregate 30-day agent metrics once per product instead of issuing
     * several ticket/message queries for every agent in the directory.
     * Product records remain in their original tables and are not modified.
     */
    private static function agent_performance_metrics($cutoff) {
        global $wpdb;
        $out = array();
        $merge = static function($rows) use (&$out) {
            foreach ((array) $rows as $row) {
                $agent_id = (int) ($row['agent_id'] ?? 0);
                if (!$agent_id) continue;
                if (!isset($out[$agent_id])) {
                    $out[$agent_id] = array(
                        'resolved_30d' => 0,
                        'overdue' => 0,
                        'avg_response_minutes' => null,
                        'avg_resolution_minutes' => null,
                    );
                }
                $out[$agent_id]['resolved_30d'] += max(0, (int) ($row['resolved_30d'] ?? 0));
                $out[$agent_id]['overdue'] += max(0, (int) ($row['overdue'] ?? 0));
                if (array_key_exists('avg_response_minutes', $row) && $row['avg_response_minutes'] !== null) {
                    $out[$agent_id]['avg_response_minutes'] = $row['avg_response_minutes'];
                }
                if (array_key_exists('avg_resolution_minutes', $row) && $row['avg_resolution_minutes'] !== null) {
                    $out[$agent_id]['avg_resolution_minutes'] = $row['avg_resolution_minutes'];
                }
            }
        };

        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        if (self::table_exists($hc_table)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT assigned_agent_id AS agent_id, COUNT(*) AS resolved_30d, 0 AS overdue,
                        NULL AS avg_response_minutes, NULL AS avg_resolution_minutes
                 FROM {$hc_table}
                 WHERE assigned_agent_id>0 AND status IN ('closed','archived')
                   AND COALESCE(closed_at,archived_at)>=%s
                 GROUP BY assigned_agent_id",
                $cutoff
            ), ARRAY_A);
            $merge($rows);
        }

        $hck_table = $wpdb->prefix . 'hck_tickets';
        if (self::table_exists($hck_table)) {
            $agent_expression = 'COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))';
            $resolved_at = 'COALESCE(t.resolved_at,t.closed_at)';
            $resolution_timestamp = 'COALESCE(t.resolved_at,t.closed_at)';
            $now = current_time('mysql');
            $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
            $has_messages = self::table_exists($hck_messages);
            $reply_join = $has_messages
                ? "LEFT JOIN (
                       SELECT ticket_id,MIN(created_at) AS first_reply_at
                       FROM {$hck_messages}
                       WHERE is_admin=1 AND is_internal=0
                       GROUP BY ticket_id
                   ) fr ON fr.ticket_id=t.id"
                : '';
            $reply_metric = $has_messages
                ? "AVG(CASE WHEN t.created_at>=%s AND fr.first_reply_at>=t.created_at
                           THEN TIMESTAMPDIFF(SECOND,t.created_at,fr.first_reply_at) END)/60"
                : 'NULL';
            $sql = "SELECT {$agent_expression} AS agent_id,
                           SUM(CASE WHEN t.status IN ('resolved','closed') AND {$resolved_at}>=%s THEN 1 ELSE 0 END) AS resolved_30d,
                           SUM(CASE WHEN t.status IN ('open','in_progress','awaiting_reply')
                                    AND ((t.sla_first_responded_at IS NULL AND t.sla_first_response_due_at IS NOT NULL AND t.sla_first_response_due_at<%s)
                                         OR (t.sla_resolution_due_at IS NOT NULL AND t.sla_resolution_due_at<%s))
                                    THEN 1 ELSE 0 END) AS overdue,
                           {$reply_metric} AS avg_response_minutes,
                           AVG(CASE WHEN t.status IN ('resolved','closed') AND {$resolution_timestamp}>=%s AND {$resolution_timestamp}>t.created_at
                                    THEN TIMESTAMPDIFF(SECOND,t.created_at,{$resolution_timestamp}) END)/60 AS avg_resolution_minutes
                    FROM {$hck_table} t
                    {$reply_join}
                    WHERE {$agent_expression}>0 AND (t.merged_into IS NULL OR t.merged_into=0)
                    GROUP BY {$agent_expression}";
            $args = array($cutoff, $now, $now);
            if ($has_messages) $args[] = $cutoff;
            $args[] = $cutoff;
            $merge($wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A));
        }

        return $out;
    }

    /**
     * Report missing required source tables separately from optional telemetry.
     * Missing optional transcript tables degrade reply-time metrics but do not
     * invalidate the other product's support queue.
     */
    private static function source_health() {
        global $wpdb;
        $hck_active = function_exists('hck_get_setting') || defined('HCK_ADMIN');
        $definitions = array(
            array('label' => 'HelpCenter conversations', 'table' => $wpdb->prefix . 'hc_ai_escalations', 'required' => true),
            array('label' => 'HelpCenter messages', 'table' => $wpdb->prefix . 'hc_ai_escalation_messages', 'required' => false),
            array('label' => 'Agent presence', 'table' => $wpdb->prefix . 'hc_ai_support_presence', 'required' => true),
            array('label' => 'HelpCenter settings', 'table' => $wpdb->prefix . 'hc_settings', 'required' => class_exists('HC_Core')),
        );
        if ($hck_active) {
            $definitions[] = array('label' => 'HCK tickets', 'table' => $wpdb->prefix . 'hck_tickets', 'required' => true);
            $definitions[] = array('label' => 'HCK ticket messages', 'table' => $wpdb->prefix . 'hck_ticket_messages', 'required' => false);
            $definitions[] = array('label' => 'HCK settings', 'table' => $wpdb->prefix . 'hck_ticket_settings', 'required' => true);
        }
        $checks = array();
        $warnings = array();
        foreach ($definitions as $definition) {
            $available = self::table_exists($definition['table']);
            $status = $available ? 'available' : ($definition['required'] ? 'missing' : 'optional_missing');
            $checks[] = array(
                'label' => $definition['label'],
                'status' => $status,
                'required' => (bool) $definition['required'],
            );
            if (!$available && $definition['required']) {
                $warnings[] = $definition['label'] . ' table is missing. Related live data or routing readiness may be unavailable.';
            }
        }
        if ($wpdb->last_error) {
            $warnings[] = 'The database reported an error while preparing the latest support snapshot. Check the WordPress database error log.';
        }
        return array('checks' => $checks, 'warnings' => array_values(array_unique($warnings)));
    }

    /**
     * Read product auto-assignment settings once for the supervisor snapshot.
     * These values are diagnostic only; the original dispatchers remain authoritative.
     */
    private static function auto_assignment_settings() {
        return array(
            'helpcenter' => class_exists('HC_Core')
                ? (string) HC_Core::get_setting('hc_ai_support_auto_assign_enabled', '0') === '1'
                : true,
            'hck' => function_exists('hck_get_setting')
                ? (string) hck_get_setting('hck_auto_assign_enabled', '0') === '1'
                : true,
        );
    }

    /**
     * Explain whether a named product's own dispatcher can accept another ticket.
     * Product eligibility and automatic-assignment policy remain independent;
      * Each product's active-work capacity is independent; presence and cooldown remain shared.
     */
    private static function product_readiness($product, $auto_enabled, $eligible, $online, $force_logged_out, $is_available, $heartbeat_status, $cooldown, $workload_verified, $load, $capacity) {
        if (!$eligible) {
            $state = 'not_eligible';
            $reason = 'This account is not enabled for the ' . ($product === 'hck' ? 'HCK' : 'HelpCenter') . ' queue.';
        } elseif (!$auto_enabled) {
            $state = 'auto_assignment_disabled';
            $reason = 'Automatic assignment is disabled for this queue; tickets remain in its manual queue.';
        } elseif ($force_logged_out) {
            $state = 'forced_logout';
            $reason = 'A supervisor forced this agent out; the agent must sign in again.';
        } elseif (!$is_available) {
            $state = 'offline';
            $reason = 'The agent has set availability to Offline.';
        } elseif ($heartbeat_status === 'missing') {
            $state = 'heartbeat_missing';
            $reason = 'No presence heartbeat has been recorded from the agent workspace.';
        } elseif ($heartbeat_status === 'stale') {
            $state = 'heartbeat_stale';
            $reason = 'The agent heartbeat is stale; the workspace must refresh within 35 seconds.';
        } elseif (!$online) {
            $state = 'offline';
            $reason = 'The agent is not currently online and available.';
        } elseif (!$workload_verified) {
            $state = 'workload_unavailable';
            $reason = 'The ' . ($product === 'hck' ? 'HCK ticket' : 'HelpCenter conversation') . ' workload could not be verified; assignments are held safely.';
        } elseif ($cooldown) {
            $state = 'cooldown';
            $reason = 'The shared post-conversation cooldown is still active.';
        } elseif ($load >= $capacity) {
            $state = 'at_capacity';
            $reason = 'The ' . ($product === 'hck' ? 'HCK ticket' : 'HelpCenter conversation') . ' capacity is full.';
        } elseif (($load / max(1, $capacity)) >= 0.8) {
            $state = 'near_capacity';
            $reason = 'The ' . ($product === 'hck' ? 'HCK ticket' : 'HelpCenter conversation') . ' workload is near its limit but can still receive work.';
        } else {
            $state = 'ready';
            $remaining = max(0, (int) $capacity - (int) $load);
            $reason = $remaining . ' spare ' . ($product === 'hck' ? 'HCK ticket' : 'HelpCenter conversation') . ' slot' . ($remaining === 1 ? '' : 's') . ' available.';
        }

        $labels = array(
            'not_eligible' => 'Not eligible',
            'auto_assignment_disabled' => 'Auto-assignment off',
            'forced_logout' => 'Forced logout',
            'offline' => 'Offline',
            'heartbeat_missing' => 'Heartbeat missing',
            'heartbeat_stale' => 'Heartbeat stale',
            'workload_unavailable' => 'Workload unverified',
            'cooldown' => 'In cooldown',
            'at_capacity' => 'At capacity',
            'near_capacity' => 'Near capacity',
            'ready' => 'Ready',
        );
        return array(
            'state' => $state,
            'label' => $labels[$state] ?? 'Unknown',
            'reason' => $reason,
            'can_receive' => in_array($state, array('ready', 'near_capacity'), true),
        );
    }

    /**
     * Read last-message wait state for all assigned agents in two grouped queries.
     * This avoids repeating the latest-message subquery once per staff account.
     */
    private static function agent_reply_wait_metrics($now) {
        global $wpdb;
        $out = array();
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
        if (self::table_exists($hc_table) && self::table_exists($hc_messages)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.assigned_agent_id AS agent_id,
                        SUM(CASE WHEN lastm.sender_type IN ('visitor','customer') THEN 1 ELSE 0 END) AS waiting_agent,
                        SUM(CASE WHEN lastm.sender_type='agent' THEN 1 ELSE 0 END) AS waiting_customer,
                        MAX(CASE WHEN lastm.sender_type IN ('visitor','customer') THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lastm.created_at,%s)) ELSE 0 END) AS oldest_agent_wait,
                        MAX(CASE WHEN lastm.sender_type='agent' THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lastm.created_at,%s)) ELSE 0 END) AS oldest_customer_wait
                 FROM {$hc_table} t
                 LEFT JOIN (SELECT ticket_id,MAX(id) AS message_id FROM {$hc_messages} GROUP BY ticket_id) latest ON latest.ticket_id=t.id
                 LEFT JOIN {$hc_messages} lastm ON lastm.id=latest.message_id
                 WHERE t.assigned_agent_id>0 AND t.status IN ('active','waiting_agent','waiting_customer','pending_email')
                 GROUP BY t.assigned_agent_id",
                $now, $now
            ), ARRAY_A);
            foreach ((array) $rows as $row) {
                $id = (int) ($row['agent_id'] ?? 0);
                if (!$id) continue;
                $out[$id]['hc_waiting_agent'] = (int) ($row['waiting_agent'] ?? 0);
                $out[$id]['hc_waiting_customer'] = (int) ($row['waiting_customer'] ?? 0);
                $out[$id]['hc_oldest_agent_wait_seconds'] = (int) ($row['oldest_agent_wait'] ?? 0);
                $out[$id]['hc_oldest_customer_wait_seconds'] = (int) ($row['oldest_customer_wait'] ?? 0);
            }
        }

        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        if (self::table_exists($hck_table) && self::table_exists($hck_messages)) {
            $agent_expression = 'COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$agent_expression} AS agent_id,
                        SUM(CASE WHEN lastm.is_admin=0 THEN 1 ELSE 0 END) AS waiting_agent,
                        SUM(CASE WHEN lastm.is_admin=1 THEN 1 ELSE 0 END) AS waiting_customer,
                        MAX(CASE WHEN lastm.is_admin=0 THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lastm.created_at,%s)) ELSE 0 END) AS oldest_agent_wait,
                        MAX(CASE WHEN lastm.is_admin=1 THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lastm.created_at,%s)) ELSE 0 END) AS oldest_customer_wait
                 FROM {$hck_table} t
                 LEFT JOIN (
                    SELECT ticket_id,MAX(id) AS message_id
                    FROM {$hck_messages}
                    WHERE is_internal=0 AND is_system=0
                    GROUP BY ticket_id
                 ) latest ON latest.ticket_id=t.id
                 LEFT JOIN {$hck_messages} lastm ON lastm.id=latest.message_id
                 WHERE {$agent_expression}>0 AND (t.merged_into IS NULL OR t.merged_into=0)
                   AND t.status IN ('open','in_progress','awaiting_reply')
                 GROUP BY {$agent_expression}",
                $now, $now
            ), ARRAY_A);
            foreach ((array) $rows as $row) {
                $id = (int) ($row['agent_id'] ?? 0);
                if (!$id) continue;
                $out[$id]['hck_waiting_agent'] = (int) ($row['waiting_agent'] ?? 0);
                $out[$id]['hck_waiting_customer'] = (int) ($row['waiting_customer'] ?? 0);
                $out[$id]['hck_oldest_agent_wait_seconds'] = (int) ($row['oldest_agent_wait'] ?? 0);
                $out[$id]['hck_oldest_customer_wait_seconds'] = (int) ($row['oldest_customer_wait'] ?? 0);
            }
        }
        return $out;
    }

    /**
     * Count follow-up tickets by current HCK owner once for the full directory.
     * A null return means the link/ticket source is unavailable; an empty array
     * means the source exists but no matching follow-ups were found.
     */
    private static function agent_followup_counts($cutoff) {
        global $wpdb;
        $links = $wpdb->prefix . 'hck_hc_links';
        $tickets = $wpdb->prefix . 'hck_tickets';
        if (!self::table_exists($links) || !self::table_exists($tickets)) return null;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0)) AS agent_id,COUNT(*) AS followups_created
             FROM {$links} l
             INNER JOIN {$tickets} t ON t.id=l.hck_ticket_id
             WHERE COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))>0
               AND t.created_at >= %s
             GROUP BY COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))",
            $cutoff
        ), ARRAY_A);
        $out = array();
        foreach ((array) $rows as $row) {
            $id = (int) ($row['agent_id'] ?? 0);
            if ($id) $out[$id] = max(0, (int) ($row['followups_created'] ?? 0));
        }
        return $out;
    }

    private static function agents($auto_settings = null) {
        global $wpdb;
        if (!is_array($auto_settings)) $auto_settings = self::auto_assignment_settings();

        $ids = self::staff_ids();
        $users = $ids ? get_users(array('include' => $ids, 'orderby' => 'display_name', 'order' => 'ASC', 'number' => 500)) : array();

        // Match the HelpCenter dispatcher's eligibility rule.
        $hc_raw = class_exists('HC_Core') ? HC_Core::get_setting('hc_ai_support_agent_ids', '') : '';
        $hc_ids = array_map('absint', preg_split('/[,;\\s]+/', (string) $hc_raw));
        foreach (array('hc_support_agent') as $role) {
            $hc_ids = array_merge($hc_ids, array_map('absint', (array) get_users(array('role' => $role, 'fields' => 'ID', 'number' => 500))));
        }
        foreach (array('hc_agent_portal_access', 'hc_manage_ai_escalations') as $cap) {
            $hc_ids = array_merge($hc_ids, array_map('absint', (array) get_users(array('capability' => $cap, 'fields' => 'ID', 'number' => 500))));
        }
        $hc_ids = array_values(array_unique(array_filter($hc_ids)));
        if (!$hc_ids) {
            $hc_ids = array_map('absint', (array) get_users(array('role' => 'administrator', 'fields' => 'ID', 'number' => 200)));
        }

        // Match the HelpCenter dispatcher exactly. A stale configured ID is not
        // an eligible agent merely because the WordPress account still exists.
        $hc_ids = array_values(array_filter($hc_ids, static function($id) {
            $id = absint($id);
            if (!$id || !get_userdata($id)) return false;
            if (class_exists('HC_Agent_Portal')) {
                return HC_Agent_Portal::user_has_helpcenter_access($id, false) || user_can($id, 'manage_options');
            }
            return user_can($id, 'manage_options')
                || user_can($id, 'hc_agent_portal_access')
                || user_can($id, 'hc_manage_ai_escalations');
        }));

        // Match hck_get_online_support_agents(), including capability-only users.
        $hck_ids = array_map('absint', preg_split('/[,;\\s]+/', (string) $hc_raw));
        foreach (array('administrator', 'shop_manager', 'hc_support_agent') as $role) {
            $hck_ids = array_merge($hck_ids, array_map('absint', (array) get_users(array('role' => $role, 'fields' => 'ID', 'number' => 500))));
        }
        foreach (array('manage_options', 'manage_woocommerce', 'hck_reply_tickets', 'hc_manage_ai_escalations', 'hc_agent_portal_access') as $cap) {
            $hck_ids = array_merge($hck_ids, array_map('absint', (array) get_users(array('capability' => $cap, 'fields' => 'ID', 'number' => 500))));
        }
        // Keep dashboard readiness identical to the HCK reply/handling gate.
        // hc_agent_portal_access by itself grants HelpCenter entry, not HCK access.
        $hck_ids = array_values(array_filter(array_unique(array_filter($hck_ids)), static function($id) {
            return function_exists('hck_user_is_agent') && hck_user_is_agent($id);
        }));

        $pt = $wpdb->prefix . 'hc_ai_support_presence';
        $presence = array();
        $now_mysql = current_time('mysql');
        $heartbeat_cutoff = wp_date('Y-m-d H:i:s', time() - 35);
        if (self::table_exists($pt)) {
            // Use MySQL's timestamp difference so local DATETIME values are not
            // interpreted using the PHP server's timezone.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT user_id,is_available,last_seen,cooldown_until,force_logged_out,
                        CASE WHEN last_seen IS NULL THEN NULL ELSE GREATEST(0,TIMESTAMPDIFF(SECOND,last_seen,%s)) END AS heartbeat_age_seconds
                 FROM {$pt}",
                $now_mysql
            ), ARRAY_A);
            foreach ((array) $rows as $row) $presence[(int) $row['user_id']] = $row;
        }

        $availability_sessions = self::availability_sessions();
        $resolution_trends = self::resolution_trends();
        $out = array();
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
        $cutoff = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (30 * DAY_IN_SECONDS));
        $performance_metrics = self::agent_performance_metrics($cutoff);
        $now_wait = current_time('mysql');
        $reply_wait_metrics = self::agent_reply_wait_metrics($now_wait);
        $followup_counts = self::agent_followup_counts($cutoff);

        foreach ($users as $u) {
            $id = (int) $u->ID;
            $p = $presence[$id] ?? array();
            $is_available = !empty($p['is_available']);
            $force_logged_out = !empty($p['force_logged_out']);
            $last_seen = !empty($p['last_seen']) ? (string) $p['last_seen'] : null;
            $heartbeat_status = !$last_seen ? 'missing' : (strcmp($last_seen, $heartbeat_cutoff) >= 0 ? 'fresh' : 'stale');
            $online = (bool) ($is_available && $last_seen && $heartbeat_status === 'fresh' && !$force_logged_out);
            $heartbeat_age_seconds = isset($p['heartbeat_age_seconds']) && is_numeric($p['heartbeat_age_seconds'])
                ? max(0, (int) $p['heartbeat_age_seconds'])
                : null;
            $cooldown = !empty($p['cooldown_until']) && strcmp((string) $p['cooldown_until'], $now_mysql) > 0;

            // Workload limits are independent. Only availability, heartbeat and cooldown remain shared.
            $hc_workload_verified = function_exists('hck_get_agent_helpcenter_workload_count') && function_exists('hck_get_agent_helpcenter_capacity');
            $hc_load = PHP_INT_MAX; $hc_capacity = 1;
            if ($hc_workload_verified) {
                try {
                    $hc_load_value = hck_get_agent_helpcenter_workload_count($id);
                    $hc_capacity_value = hck_get_agent_helpcenter_capacity($id);
                    if (is_numeric($hc_load_value) && (float)$hc_load_value >= 0 && (float)$hc_load_value < PHP_INT_MAX && is_numeric($hc_capacity_value) && (int)$hc_capacity_value >= 1) {
                        $hc_load = (int)$hc_load_value;
                        $hc_capacity = max(1,min(500,(int)$hc_capacity_value));
                    } else { $hc_workload_verified = false; }
                } catch (Throwable $error) { $hc_workload_verified = false; }
            }
            $hck_workload_verified = function_exists('hck_get_agent_ticket_workload_count') && function_exists('hck_get_agent_ticket_capacity');
            $hck_load = PHP_INT_MAX; $hck_capacity = 15;
            if ($hck_workload_verified) {
                try {
                    $hck_load_value = hck_get_agent_ticket_workload_count($id);
                    $hck_capacity_value = hck_get_agent_ticket_capacity($id);
                    if (is_numeric($hck_load_value) && (float)$hck_load_value >= 0 && (float)$hck_load_value < PHP_INT_MAX && is_numeric($hck_capacity_value) && (int)$hck_capacity_value >= 1) {
                        $hck_load = (int)$hck_load_value;
                        $hck_capacity = max(1,min(500,(int)$hck_capacity_value));
                    } else { $hck_workload_verified = false; }
                } catch (Throwable $error) { $hck_workload_verified = false; }
            }
            // Combined values below are for aggregate reporting only; they never gate either dispatcher.
            $workload_verified = $hc_workload_verified && $hck_workload_verified;
            $load = $workload_verified ? ($hc_load + $hck_load) : PHP_INT_MAX;
            $capacity = $hc_capacity + $hck_capacity;
            $hc_capacity_remaining = $hc_workload_verified ? max(0,$hc_capacity-$hc_load) : 0;
            $hck_capacity_remaining = $hck_workload_verified ? max(0,$hck_capacity-$hck_load) : 0;
            $capacity_remaining = $hc_capacity_remaining + $hck_capacity_remaining;
            $hc_eligible = in_array($id, $hc_ids, true);
            $hck_eligible = in_array($id, $hck_ids, true);
            $eligible_for_any_product = $hc_eligible || $hck_eligible;
            $hc_readiness = self::product_readiness('helpcenter', !empty($auto_settings['helpcenter']), $hc_eligible, $online, $force_logged_out, $is_available, $heartbeat_status, $cooldown, $hc_workload_verified, $hc_load, $hc_capacity);
            $hck_readiness = self::product_readiness('hck', !empty($auto_settings['hck']), $hck_eligible, $online, $force_logged_out, $is_available, $heartbeat_status, $cooldown, $hck_workload_verified, $hck_load, $hck_capacity);
            $can_receive = !empty($hc_readiness['can_receive']) || !empty($hck_readiness['can_receive']);
            $enabled_product_states = array();
            if ($hc_eligible && !empty($auto_settings['helpcenter'])) $enabled_product_states[] = $hc_readiness;
            if ($hck_eligible && !empty($auto_settings['hck'])) $enabled_product_states[] = $hck_readiness;
            $hc_utilisation = $hc_workload_verified ? min(100,(int)round(($hc_load/max(1,$hc_capacity))*100)) : null;
            $hck_utilisation = $hck_workload_verified ? min(100,(int)round(($hck_load/max(1,$hck_capacity))*100)) : null;
            $legacy_value = get_user_meta($id, 'hck_agent_capacity', true);
            $legacy_capacity = ($legacy_value !== '' && $legacy_value !== null && is_numeric($legacy_value)) ? max(1,min(500,(int)$legacy_value)) : null;
            // A different HC map and HCK user-meta limit is intentional, not a mismatch.
            $capacity_mirror_status = 'independent_limits';

            if (!$eligible_for_any_product) {
                $routing_state = 'not_eligible';
                $routing_reason = 'Not configured as an eligible agent for either queue.';
            } elseif ($force_logged_out) {
                $routing_state = 'forced_logout';
                $routing_reason = 'A supervisor forced this agent out; the agent must sign in again.';
            } elseif (!$is_available) {
                $routing_state = 'offline';
                $routing_reason = 'The agent has set availability to Offline.';
            } elseif ($heartbeat_status === 'missing') {
                $routing_state = 'heartbeat_missing';
                $routing_reason = 'No presence heartbeat has been recorded from the agent workspace.';
            } elseif ($heartbeat_status === 'stale') {
                $routing_state = 'heartbeat_stale';
                $routing_reason = 'The agent heartbeat is stale; the workspace should refresh within 35 seconds.';
            } elseif ($cooldown) {
                $routing_state = 'cooldown';
                $routing_reason = 'The shared post-conversation cooldown is still active.';
            } elseif (!$enabled_product_states) {
                $routing_state = (!$auto_settings['helpcenter'] && !$auto_settings['hck']) ? 'auto_assignment_disabled' : 'no_enabled_queue';
                $routing_reason = 'No enabled product queue can currently receive work for this agent.';
            } elseif ($can_receive) {
                $has_ready_product = false; $ready_reasons = array();
                foreach (array($hc_readiness,$hck_readiness) as $product_state) {
                    if (!empty($product_state['can_receive'])) {
                        if (($product_state['state'] ?? '') === 'ready') $has_ready_product = true;
                        $ready_reasons[] = (string)($product_state['reason'] ?? 'A product queue can receive work.');
                    }
                }
                $routing_state = $has_ready_product ? 'ready' : 'near_capacity';
                $routing_reason = implode(' ',array_unique($ready_reasons));
            } elseif (array_filter($enabled_product_states,static function($state){return ($state['state']??'')==='workload_unavailable';})) {
                $routing_state = 'workload_unavailable';
                $routing_reason = 'At least one enabled product workload could not be verified. Review each queue separately.';
            } elseif (array_filter($enabled_product_states,static function($state){return ($state['state']??'')==='at_capacity';})) {
                $routing_state = 'at_capacity';
                $routing_reason = 'All enabled product queues for this agent are at their own capacity limits.';
            } else {
                $routing_state = 'no_enabled_queue';
                $routing_reason = 'This agent is not eligible for an enabled queue that can currently receive work.';
            }
            $session = $availability_sessions[$id] ?? array('available_seconds_today' => 0, 'current_available_seconds' => 0, 'available_since' => null);
            $trend = $resolution_trends[$id] ?? array('resolved_7d' => 0, 'resolved_previous_7d' => 0);
            $performance = $performance_metrics[$id] ?? array(
                'resolved_30d' => 0,
                'overdue' => 0,
                'avg_response_minutes' => null,
                'avg_resolution_minutes' => null,
            );
            $resolved = (int) ($performance['resolved_30d'] ?? 0);
            $overdue = (int) ($performance['overdue'] ?? 0);
            $avg_response = $performance['avg_response_minutes'] !== null
                ? (float) $performance['avg_response_minutes']
                : null;
            $avg_resolution = $performance['avg_resolution_minutes'] !== null
                ? (float) $performance['avg_resolution_minutes']
                : null;

            $reply_wait_data = $reply_wait_metrics[$id] ?? array();
            $reply_waits = array(
                'hc_waiting_agent' => (int) ($reply_wait_data['hc_waiting_agent'] ?? 0),
                'hc_waiting_customer' => (int) ($reply_wait_data['hc_waiting_customer'] ?? 0),
                'hc_oldest_agent_wait_seconds' => (int) ($reply_wait_data['hc_oldest_agent_wait_seconds'] ?? 0),
                'hc_oldest_customer_wait_seconds' => (int) ($reply_wait_data['hc_oldest_customer_wait_seconds'] ?? 0),
                'hck_waiting_agent' => (int) ($reply_wait_data['hck_waiting_agent'] ?? 0),
                'hck_waiting_customer' => (int) ($reply_wait_data['hck_waiting_customer'] ?? 0),
                'hck_oldest_agent_wait_seconds' => (int) ($reply_wait_data['hck_oldest_agent_wait_seconds'] ?? 0),
                'hck_oldest_customer_wait_seconds' => (int) ($reply_wait_data['hck_oldest_customer_wait_seconds'] ?? 0),
            );
            $followups_created = is_array($followup_counts)
                ? (int) ($followup_counts[$id] ?? 0)
                : null;

            $out[] = array(
                'id' => $id,
                'name' => (string) ($u->display_name ?: $u->user_login),
                'login' => (string) $u->user_login,
                'email' => (string) $u->user_email,
                'online' => (bool) $online,
                'is_available' => (bool) $is_available,
                'force_logged_out' => (bool) $force_logged_out,
                'last_seen' => $last_seen,
                'heartbeat_status' => $heartbeat_status,
                'heartbeat_age_seconds' => $heartbeat_age_seconds,
                'cooldown' => (bool) $cooldown,
                'active' => $workload_verified ? (int) $load : null, // aggregate reporting only
                'workload_verified' => (bool) $workload_verified,
                'capacity' => (int) $capacity, // aggregate reporting only
                'capacity_remaining' => $capacity_remaining,
                'hc_active' => $hc_workload_verified ? (int)$hc_load : null,
                'hc_workload_verified' => (bool)$hc_workload_verified,
                'hc_capacity' => (int)$hc_capacity,
                'hc_capacity_remaining' => (int)$hc_capacity_remaining,
                'hc_utilisation' => $hc_utilisation,
                'hck_active' => $hck_workload_verified ? (int)$hck_load : null,
                'hck_workload_verified' => (bool)$hck_workload_verified,
                'hck_capacity' => (int)$hck_capacity,
                'hck_capacity_remaining' => (int)$hck_capacity_remaining,
                'hck_utilisation' => $hck_utilisation,
                'legacy_capacity' => $legacy_capacity,
                'capacity_mirror_status' => $capacity_mirror_status,
                'can_receive' => (bool) $can_receive,
                'routing_state' => $routing_state,
                'routing_label' => ucwords(str_replace('_', ' ', $routing_state)),
                'routing_reason' => $routing_reason,
                'hc_eligible' => (bool) $hc_eligible,
                'hck_eligible' => (bool) $hck_eligible,
                'hc_can_receive' => (bool) $hc_readiness['can_receive'],
                'hc_routing_state' => (string) $hc_readiness['state'],
                'hc_routing_label' => (string) $hc_readiness['label'],
                'hc_routing_reason' => (string) $hc_readiness['reason'],
                'hck_can_receive' => (bool) $hck_readiness['can_receive'],
                'hck_routing_state' => (string) $hck_readiness['state'],
                'hck_routing_label' => (string) $hck_readiness['label'],
                'hck_routing_reason' => (string) $hck_readiness['reason'],
                'available_seconds_today' => (int) $session['available_seconds_today'],
                'current_available_seconds' => (int) $session['current_available_seconds'],
                'available_since' => $online ? $session['available_since'] : null,
                'utilisation' => $workload_verified ? min(100, (int) round(($load / max(1, $capacity)) * 100)) : null,
                'resolved_30d' => $resolved,
                'hc_waiting_agent' => (int) $reply_waits['hc_waiting_agent'],
                'hc_waiting_customer' => (int) $reply_waits['hc_waiting_customer'],
                'hc_oldest_agent_wait_seconds' => (int) $reply_waits['hc_oldest_agent_wait_seconds'],
                'hc_oldest_customer_wait_seconds' => (int) $reply_waits['hc_oldest_customer_wait_seconds'],
                'hck_waiting_agent' => (int) $reply_waits['hck_waiting_agent'],
                'hck_waiting_customer' => (int) $reply_waits['hck_waiting_customer'],
                'hck_oldest_agent_wait_seconds' => (int) $reply_waits['hck_oldest_agent_wait_seconds'],
                'hck_oldest_customer_wait_seconds' => (int) $reply_waits['hck_oldest_customer_wait_seconds'],
                'followups_created_30d' => $followups_created,
                'resolved_7d' => (int) $trend['resolved_7d'],
                'resolved_previous_7d' => (int) $trend['resolved_previous_7d'],
                'overdue' => $overdue,
                'avg_response_minutes' => $avg_response !== null ? (float) $avg_response : null,
                'avg_resolution_minutes' => $avg_resolution !== null ? (float) $avg_resolution : null,
            );
        }
        return $out;
    }

    /**
     * Return operational metrics for one authorised agent profile.
     *
     * The Control Panel validates the selected agent independently, and this
     * method repeats team scoping so managers cannot query another manager's
     * profile metrics by changing a path ID. Only the requested agent row is
     * returned; the complete staff snapshot is never exposed to the browser.
     */

    /**
     * Render a date-filtered performance dashboard for one authorised agent.
     *
     * Attribution is event-based: handled work requires a retained public
     * agent reply; HCK resolution requires a status_changed audit row by the
     * acting agent. Current assignment/workload is reported separately.
     */
    public static function render_agent_performance_dashboard($agent_id = 0, $base_url = '') {
        global $wpdb;
        $viewer_id = get_current_user_id();
        $viewer = wp_get_current_user();
        $agent_id = absint($agent_id);
        $is_admin = current_user_can('manage_options');
        $is_manager = $viewer && in_array('hc_support_manager', (array) $viewer->roles, true);

        if (!$agent_id && !$is_admin && !$is_manager) $agent_id = $viewer_id;
        if (!$agent_id && $is_manager) {
            echo '<div class="hcp-notice hcp-notice-error">Choose an agent profile to view performance.</div>';
            return;
        }
        $agent_user = $agent_id ? get_userdata($agent_id) : false;
        if (!$agent_user) {
            echo '<div class="hcp-notice hcp-notice-error">The selected agent account is unavailable.</div>';
            return;
        }

        $is_self = $agent_id === $viewer_id;
        $target_has_support_access = in_array('hc_support_agent', (array) $agent_user->roles, true)
            || (class_exists('HC_Agent_Portal') && HC_Agent_Portal::user_has_helpcenter_access($agent_id, false))
            || (function_exists('hck_user_is_agent') && hck_user_is_agent($agent_id));
        if (!$target_has_support_access) {
            echo '<div class="hcp-notice hcp-notice-error">The selected account is not an enabled support agent.</div>';
            return;
        }
        if (!$is_admin && !$is_self) {
            if (!$is_manager || !class_exists('HC_Agent_Team_Management')) {
                echo '<div class="hcp-notice hcp-notice-error">You can only view your own performance.</div>';
                return;
            }
            $team = HC_Agent_Team_Management::agents_for_manager($viewer_id);
            $team_ids = array_values(array_unique(array_filter(array_map(static function($user) {
                return is_object($user) ? absint($user->ID ?? 0) : 0;
            }, (array) $team))));
            if (!in_array($agent_id, $team_ids, true)) {
                echo '<div class="hcp-notice hcp-notice-error">This agent is outside your manager team.</div>';
                return;
            }
        } elseif (!$is_admin && $is_self) {
            $has_agent_access = in_array('hc_support_agent', (array) $viewer->roles, true)
                || (class_exists('HC_Agent_Portal') && HC_Agent_Portal::user_has_helpcenter_access($viewer_id, false))
                || (function_exists('hck_user_is_agent') && hck_user_is_agent($viewer_id));
            if (!$has_agent_access) {
                echo '<div class="hcp-notice hcp-notice-error">An authorised support-agent account is required.</div>';
                return;
            }
        }

        if ($base_url === '') {
            $base_url = $is_self
                ? home_url('/support-agent/')
                : home_url('/control-panel/agent-directory/' . $agent_id . '/');
        }

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $today = new DateTimeImmutable(wp_date('Y-m-d'), $timezone);
        $period = isset($_GET['ap_period']) && !is_array($_GET['ap_period'])
            ? sanitize_key(wp_unslash($_GET['ap_period']))
            : 'month';
        if (!in_array($period, array('today', 'week', 'month', 'day', 'custom'), true)) $period = 'month';

        $start_date = $today->modify('first day of this month')->format('Y-m-d');
        $end_date = $today->format('Y-m-d');
        $notice = '';
        $raw_start = isset($_GET['ap_start_date']) && !is_array($_GET['ap_start_date'])
            ? sanitize_text_field(wp_unslash($_GET['ap_start_date'])) : '';
        $raw_end = isset($_GET['ap_end_date']) && !is_array($_GET['ap_end_date'])
            ? sanitize_text_field(wp_unslash($_GET['ap_end_date'])) : '';

        if ($period === 'today') {
            $start_date = $end_date;
        } elseif ($period === 'week') {
            $start_date = $today->modify('monday this week')->format('Y-m-d');
        } elseif ($period === 'day' || $period === 'custom') {
            $input_start = $period === 'day' ? ($raw_start ?: $today->format('Y-m-d')) : $raw_start;
            $input_end = $period === 'day' ? $input_start : $raw_end;
            $parsed_start = DateTimeImmutable::createFromFormat('!Y-m-d', $input_start, $timezone);
            $parsed_end = DateTimeImmutable::createFromFormat('!Y-m-d', $input_end, $timezone);
            $valid_start = $parsed_start && $parsed_start->format('Y-m-d') === $input_start;
            $valid_end = $parsed_end && $parsed_end->format('Y-m-d') === $input_end;
            if ($valid_start && $valid_end && $parsed_start <= $parsed_end && $parsed_start->diff($parsed_end)->days <= 365) {
                $start_date = $parsed_start->format('Y-m-d');
                $end_date = ($parsed_end > $today ? $today : $parsed_end)->format('Y-m-d');
                if ($start_date > $end_date) {
                    $period = 'month';
                    $start_date = $today->modify('first day of this month')->format('Y-m-d');
                    $end_date = $today->format('Y-m-d');
                    $notice = 'The selected date is in the future. Showing this month instead.';
                }
            } else {
                $period = 'month';
                $start_date = $today->modify('first day of this month')->format('Y-m-d');
                $end_date = $today->format('Y-m-d');
                $notice = 'Choose a valid date or a range of no more than 366 days.';
            }
        }

        $start_at = $start_date . ' 00:00:00';
        $end_at = (new DateTimeImmutable($end_date . ' 00:00:00', $timezone))->modify('+1 day')->format('Y-m-d H:i:s');
        $days = array();
        $cursor = new DateTimeImmutable($start_date . ' 00:00:00', $timezone);
        $end_exclusive = new DateTimeImmutable($end_date . ' 00:00:00', $timezone);
        $end_exclusive = $end_exclusive->modify('+1 day');
        while ($cursor < $end_exclusive) {
            $day_key = $cursor->format('Y-m-d');
            $days[$day_key] = array(
                'handled' => array('helpcenter' => 0, 'hck' => 0),
                'resolved' => array('helpcenter' => 0, 'hck' => 0),
            );
            $cursor = $cursor->modify('+1 day');
        }

        $metrics = array(
            'handled' => array('helpcenter' => null, 'hck' => null),
            'resolved' => array('helpcenter' => null, 'hck' => null),
            'followups' => null,
            'overdue_hck' => null,
            'avg_response' => array('helpcenter' => null, 'hck' => null),
            'avg_resolution' => array('helpcenter' => null, 'hck' => null),
            'current' => array('helpcenter' => null, 'hck' => null),
            'capacity' => array('helpcenter' => null, 'hck' => null),
        );
        $activity = array();
        $trend_available = array(
            'handled' => array('helpcenter' => false, 'hck' => false),
            'resolved' => array('helpcenter' => false, 'hck' => false),
        );
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        $hck_logs = $wpdb->prefix . 'hck_ticket_logs';

        if (self::table_exists($hc_table) && self::table_exists($hc_messages)) {
            $args = array($agent_id, $start_at, $end_at);
            $wpdb->last_error = '';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DATE(created_at) AS bucket,COUNT(DISTINCT ticket_id) AS total
                 FROM {$hc_messages}
                 WHERE sender_user_id=%d AND sender_type='agent' AND created_at>=%s AND created_at<%s
                 GROUP BY DATE(created_at)",
                $args
            ), ARRAY_A);
            if (empty($wpdb->last_error) && is_array($rows)) {
                $trend_available['handled']['helpcenter'] = true;
                foreach ($rows as $row) {
                    $key = (string) ($row['bucket'] ?? '');
                    if (isset($days[$key])) $days[$key]['handled']['helpcenter'] = max(0, (int) $row['total']);
                }
            }
            $wpdb->last_error = '';
            $handled_hc_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT ticket_id) FROM {$hc_messages}
                 WHERE sender_user_id=%d AND sender_type='agent' AND created_at>=%s AND created_at<%s",
                $args
            ));
            $metrics['handled']['helpcenter'] = empty($wpdb->last_error) && $handled_hc_count !== null ? (int) $handled_hc_count : null;
            $wpdb->last_error = '';
            $resolved_hc_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT id) FROM {$hc_table}
                 WHERE closed_by_agent_id=%d AND status='closed' AND closed_at>=%s AND closed_at<%s",
                $args
            ));
            $metrics['resolved']['helpcenter'] = empty($wpdb->last_error) && $resolved_hc_count !== null ? (int) $resolved_hc_count : null;
            $wpdb->last_error = '';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DATE(closed_at) AS bucket,COUNT(DISTINCT id) AS total
                 FROM {$hc_table}
                 WHERE closed_by_agent_id=%d AND status='closed' AND closed_at>=%s AND closed_at<%s
                 GROUP BY DATE(closed_at)",
                $args
            ), ARRAY_A);
            $trend_available['resolved']['helpcenter'] = empty($wpdb->last_error) && is_array($rows);
            foreach ((array) $rows as $row) {
                $key = (string) ($row['bucket'] ?? '');
                if (isset($days[$key])) $days[$key]['resolved']['helpcenter'] = max(0, (int) $row['total']);
            }

            $hc_response = $wpdb->get_var($wpdb->prepare(
                "SELECT AVG(TIMESTAMPDIFF(SECOND,t.created_at,first_reply.first_reply_at))/60
                 FROM {$hc_table} t
                 INNER JOIN (
                    SELECT ticket_id,MIN(created_at) AS first_reply_at
                    FROM {$hc_messages}
                    WHERE sender_type='agent'
                    GROUP BY ticket_id
                 ) first_reply ON first_reply.ticket_id=t.id
                 WHERE t.created_at>=%s AND t.created_at<%s
                   AND first_reply.first_reply_at>=t.created_at
                   AND EXISTS (SELECT 1 FROM {$hc_messages} first_agent
                       WHERE first_agent.ticket_id=t.id AND first_agent.sender_type='agent'
                         AND first_agent.sender_user_id=%d AND first_agent.created_at=first_reply.first_reply_at)",
                array($start_at, $end_at, $agent_id)
            ));
            $metrics['avg_response']['helpcenter'] = is_numeric($hc_response) ? (float) $hc_response : null;
            $hc_resolution = $wpdb->get_var($wpdb->prepare(
                "SELECT AVG(TIMESTAMPDIFF(SECOND,created_at,closed_at))/60
                 FROM {$hc_table}
                 WHERE closed_by_agent_id=%d AND status='closed' AND closed_at>=%s AND closed_at<%s
                   AND closed_at>=created_at",
                $args
            ));
            $metrics['avg_resolution']['helpcenter'] = is_numeric($hc_resolution) ? (float) $hc_resolution : null;

            $recent = $wpdb->get_results($wpdb->prepare(
                "SELECT m.ticket_id,m.created_at,t.ai_title,t.issue,t.visitor_name,t.status
                 FROM {$hc_messages} m INNER JOIN {$hc_table} t ON t.id=m.ticket_id
                 WHERE m.sender_user_id=%d AND m.sender_type='agent' AND m.created_at>=%s AND m.created_at<%s
                 ORDER BY m.created_at DESC,m.id DESC LIMIT 20",
                $args
            ), ARRAY_A);
            foreach ((array) $recent as $row) {
                $ticket_id = absint($row['ticket_id'] ?? 0);
                if (!$ticket_id) continue;
                $activity[] = array(
                    'product' => 'HelpCenter',
                    'number' => 'HC-' . $ticket_id,
                    'subject' => (string) (($row['ai_title'] ?? '') ?: ($row['issue'] ?? 'Support conversation')),
                    'customer' => (string) (($row['visitor_name'] ?? '') ?: 'Visitor'),
                    'status' => (string) ($row['status'] ?? ''),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'url' => home_url('/support-agent/ticket/' . $ticket_id . '/'),
                );
            }
        }

        if (self::table_exists($hck_table)) {
            $owner_sql = 'COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))';
            $hck_owner_args = array($agent_id, $start_at, $end_at);
            if (self::table_exists($hck_messages)) {
                $wpdb->last_error = '';
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT DATE(m.created_at) AS bucket,COUNT(DISTINCT m.ticket_id) AS total
                     FROM {$hck_messages} m INNER JOIN {$hck_table} t ON t.id=m.ticket_id
                     WHERE m.user_id=%d AND m.is_admin=1 AND m.is_internal=0 AND m.is_system=0
                       AND m.created_at>=%s AND m.created_at<%s
                       AND (t.merged_into IS NULL OR t.merged_into=0)
                     GROUP BY DATE(m.created_at)",
                    $hck_owner_args
                ), ARRAY_A);
                if (empty($wpdb->last_error) && is_array($rows)) {
                    $trend_available['handled']['hck'] = true;
                    foreach ($rows as $row) {
                        $key = (string) ($row['bucket'] ?? '');
                        if (isset($days[$key])) $days[$key]['handled']['hck'] = max(0, (int) $row['total']);
                    }
                }
                $wpdb->last_error = '';
                $handled_hck_count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT m.ticket_id) FROM {$hck_messages} m
                     INNER JOIN {$hck_table} t ON t.id=m.ticket_id
                     WHERE m.user_id=%d AND m.is_admin=1 AND m.is_internal=0 AND m.is_system=0
                       AND m.created_at>=%s AND m.created_at<%s
                       AND (t.merged_into IS NULL OR t.merged_into=0)",
                    $hck_owner_args
                ));
                $metrics['handled']['hck'] = empty($wpdb->last_error) && $handled_hck_count !== null ? (int) $handled_hck_count : null;

                $hck_response = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(TIMESTAMPDIFF(SECOND,t.created_at,first_reply.first_reply_at))/60
                     FROM {$hck_table} t
                     INNER JOIN (
                        SELECT ticket_id,MIN(created_at) AS first_reply_at
                        FROM {$hck_messages}
                        WHERE is_admin=1 AND is_internal=0 AND is_system=0
                        GROUP BY ticket_id
                     ) first_reply ON first_reply.ticket_id=t.id
                     WHERE t.created_at>=%s AND t.created_at<%s
                       AND first_reply.first_reply_at>=t.created_at
                       AND (t.merged_into IS NULL OR t.merged_into=0)
                       AND EXISTS (SELECT 1 FROM {$hck_messages} first_agent
                           WHERE first_agent.ticket_id=t.id AND first_agent.is_admin=1
                             AND first_agent.is_internal=0 AND first_agent.is_system=0
                             AND first_agent.user_id=%d AND first_agent.created_at=first_reply.first_reply_at)",
                    array($start_at, $end_at, $agent_id)
                ));
                $metrics['avg_response']['hck'] = is_numeric($hck_response) ? (float) $hck_response : null;

                $recent = $wpdb->get_results($wpdb->prepare(
                    "SELECT m.ticket_id,m.created_at,t.ticket_number,t.subject,t.customer_name,t.status
                     FROM {$hck_messages} m INNER JOIN {$hck_table} t ON t.id=m.ticket_id
                     WHERE m.user_id=%d AND m.is_admin=1 AND m.is_internal=0 AND m.is_system=0
                       AND m.created_at>=%s AND m.created_at<%s
                       AND (t.merged_into IS NULL OR t.merged_into=0)
                     ORDER BY m.created_at DESC,m.id DESC LIMIT 20",
                    $hck_owner_args
                ), ARRAY_A);
                foreach ((array) $recent as $row) {
                    $ticket_id = absint($row['ticket_id'] ?? 0);
                    if (!$ticket_id) continue;
                    $activity[] = array(
                        'product' => 'HCK Ticket',
                        'number' => (string) (($row['ticket_number'] ?? '') ?: ('HCK-' . $ticket_id)),
                        'subject' => (string) (($row['subject'] ?? '') ?: 'Support ticket'),
                        'customer' => (string) (($row['customer_name'] ?? '') ?: 'Customer'),
                        'status' => (string) ($row['status'] ?? ''),
                        'created_at' => (string) ($row['created_at'] ?? ''),
                        'url' => function_exists('hck_admin_url') ? hck_admin_url('view/' . $ticket_id . '/') : home_url('/ticket/agent/?ticket=' . $ticket_id),
                    );
                }
            }

            if (self::table_exists($hck_logs)) {
                $resolved_like = '%-> resolved%';
                $closed_like = '%-> closed%';
                $wpdb->last_error = '';
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT DATE(created_at) AS bucket,COUNT(DISTINCT ticket_id) AS total
                     FROM {$hck_logs}
                     WHERE user_id=%d AND action='status_changed'
                       AND (details LIKE %s OR details LIKE %s)
                       AND created_at>=%s AND created_at<%s
                     GROUP BY DATE(created_at)",
                    array($agent_id, $resolved_like, $closed_like, $start_at, $end_at)
                ), ARRAY_A);
                $trend_available['resolved']['hck'] = empty($wpdb->last_error) && is_array($rows);
                foreach ((array) $rows as $row) {
                    $key = (string) ($row['bucket'] ?? '');
                    if (isset($days[$key])) $days[$key]['resolved']['hck'] = max(0, (int) $row['total']);
                }
                $wpdb->last_error = '';
                $resolved_hck_count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT ticket_id) FROM {$hck_logs}
                     WHERE user_id=%d AND action='status_changed'
                       AND (details LIKE %s OR details LIKE %s)
                       AND created_at>=%s AND created_at<%s",
                    array($agent_id, $resolved_like, $closed_like, $start_at, $end_at)
                ));
                $metrics['resolved']['hck'] = empty($wpdb->last_error) && $resolved_hck_count !== null ? (int) $resolved_hck_count : null;
                $wpdb->last_error = '';
                $hck_resolution = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(TIMESTAMPDIFF(SECOND,t.created_at,events.resolved_at))/60
                     FROM {$hck_table} t
                     INNER JOIN (
                        SELECT ticket_id,MIN(created_at) AS resolved_at
                        FROM {$hck_logs}
                        WHERE user_id=%d AND action='status_changed'
                          AND (details LIKE %s OR details LIKE %s)
                          AND created_at>=%s AND created_at<%s
                        GROUP BY ticket_id
                     ) events ON events.ticket_id=t.id
                     WHERE events.resolved_at>=t.created_at
                       AND (t.merged_into IS NULL OR t.merged_into=0)",
                    array($agent_id, $resolved_like, $closed_like, $start_at, $end_at)
                ));
                $metrics['avg_resolution']['hck'] = is_numeric($hck_resolution) ? (float) $hck_resolution : null;
            }
        }

        // Current assignment and capacity values are independent snapshots,
        // deliberately not plotted as if historical workload samples existed.
        foreach (array(
            'helpcenter' => array('hck_get_agent_helpcenter_workload_count', 'hck_get_agent_helpcenter_capacity'),
            'hck' => array('hck_get_agent_ticket_workload_count', 'hck_get_agent_ticket_capacity'),
        ) as $product => $functions) {
            if (!function_exists($functions[0]) || !function_exists($functions[1])) continue;
            try {
                $load = call_user_func($functions[0], $agent_id);
                $capacity = call_user_func($functions[1], $agent_id);
                if (is_numeric($load) && (float) $load >= 0 && (float) $load < PHP_INT_MAX
                    && is_numeric($capacity) && (int) $capacity >= 1 && (int) $capacity <= 500) {
                    $metrics['current'][$product] = (int) $load;
                    $metrics['capacity'][$product] = (int) $capacity;
                }
            } catch (Throwable $error) {
                error_log('[HelpCenter Agent Performance] Could not verify ' . $product . ' workload: ' . $error->getMessage());
            }
        }

        if (self::table_exists($hck_table) && self::table_exists($wpdb->prefix . 'hck_hc_links')) {
            $links = $wpdb->prefix . 'hck_hc_links';
            $wpdb->last_error = '';
            $followup_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$links} l INNER JOIN {$hck_table} t ON t.id=l.hck_ticket_id
                 WHERE {$owner_sql}=%d AND t.created_at>=%s AND t.created_at<%s
                   AND (t.merged_into IS NULL OR t.merged_into=0)",
                $hck_owner_args
            ));
            $metrics['followups'] = empty($wpdb->last_error) && $followup_count !== null ? (int) $followup_count : null;
        }

        if (self::table_exists($hck_table)) {
            $now = current_time('mysql');
            $wpdb->last_error = '';
            $overdue_hck_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$hck_table} t
                 WHERE {$owner_sql}=%d AND (t.merged_into IS NULL OR t.merged_into=0)
                   AND t.status IN ('open','in_progress','awaiting_reply')
                   AND ((t.sla_first_responded_at IS NULL AND t.sla_first_response_due_at IS NOT NULL AND t.sla_first_response_due_at<%s)
                     OR (t.sla_resolution_due_at IS NOT NULL AND t.sla_resolution_due_at<%s))",
                array($agent_id, $now, $now)
            ));
            $metrics['overdue_hck'] = empty($wpdb->last_error) && $overdue_hck_count !== null ? (int) $overdue_hck_count : null;
        }

        usort($activity, static function($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        $activity = array_slice($activity, 0, 12);

        $range_label = wp_date(get_option('date_format') ?: 'M j, Y', (new DateTimeImmutable($start_date, $timezone))->getTimestamp())
            . ' – ' . wp_date(get_option('date_format') ?: 'M j, Y', (new DateTimeImmutable($end_date, $timezone))->getTimestamp());
        $format_minutes = static function($value) {
            if ($value === null || !is_numeric($value)) return 'Not recorded';
            $minutes = max(0, (float) $value);
            if ($minutes < 60) return number_format_i18n($minutes, 1) . ' min';
            $hours = (int) floor($minutes / 60);
            return $hours . 'h ' . (int) round($minutes % 60) . 'm';
        };
        $sum_metric = static function($values) {
            if (!is_numeric($values['helpcenter'] ?? null) || !is_numeric($values['hck'] ?? null)) return '—';
            return number_format_i18n((int) $values['helpcenter'] + (int) $values['hck']);
        };
        $product_metric = static function($value) {
            return is_numeric($value) ? number_format_i18n((int) $value) : '—';
        };
        $time_bar_width = static function($value, $maximum) {
            return is_numeric($value) && $maximum > 0 ? max(2, min(100, (int) round(((float) $value / $maximum) * 100))) : 0;
        };
        $max_handled = 0;
        $max_resolved = 0;
        $max_response = max((float) ($metrics['avg_response']['helpcenter'] ?? 0), (float) ($metrics['avg_response']['hck'] ?? 0));
        $max_resolution_time = max((float) ($metrics['avg_resolution']['helpcenter'] ?? 0), (float) ($metrics['avg_resolution']['hck'] ?? 0));
        $current_assignments_total = is_numeric($metrics['current']['helpcenter']) && is_numeric($metrics['current']['hck'])
            ? (int) $metrics['current']['helpcenter'] + (int) $metrics['current']['hck']
            : null;
        foreach ($days as $counts) {
            $max_handled = max($max_handled, (int) $counts['handled']['helpcenter'], (int) $counts['handled']['hck']);
            $max_resolved = max($max_resolved, (int) $counts['resolved']['helpcenter'], (int) $counts['resolved']['hck']);
        }
        ?>
        <style id="hc-agent-performance-dashboard-styles">
        .hc-agent-performance-dashboard{margin:16px 0 20px;padding:17px;border:1px solid #e6eaf1;border-radius:14px;background:#fff;box-shadow:0 8px 28px rgba(28,39,64,.045);color:#1d2940}
        .hc-ap-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:13px}
        .hc-ap-heading h2{margin:0;font-size:15px;font-weight:800;letter-spacing:-.025em}
        .hc-ap-heading p{margin:5px 0 0;color:#77839a;font-size:9px;line-height:1.55}
        .hc-ap-filter{display:flex;align-items:flex-end;flex-wrap:wrap;gap:8px;margin:0 0 13px;padding:11px;border:1px solid #edf0f5;border-radius:10px;background:#fafbfe}
        .hc-ap-filter label{display:grid;gap:4px;color:#758198;font-size:8px;font-weight:750}
        .hc-ap-filter select,.hc-ap-filter input{height:33px;min-width:112px;padding:0 8px;border:1px solid #e0e5ee;border-radius:8px;background:#fff;color:#26334a;font:inherit;font-size:9px}
        .hc-ap-filter button{height:33px;padding:0 13px;border:0;border-radius:8px;background:#5c50cf;color:#fff;font-size:9px;font-weight:750;cursor:pointer}
        .hc-ap-notice{margin:0 0 10px;color:#936522;font-size:9px}
        .hc-ap-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:9px;margin-bottom:12px}
        .hc-ap-kpi{min-width:0;padding:11px;border:1px solid #edf0f5;border-radius:10px;background:#fff}
        .hc-ap-kpi span{display:block;color:#78849a;font-size:8px;font-weight:750}
        .hc-ap-kpi strong{display:block;margin:6px 0 3px;color:#27344a;font-size:20px;font-weight:850;letter-spacing:-.035em}
        .hc-ap-kpi small{display:block;color:#9aa4b4;font-size:8px;line-height:1.45}
        .hc-ap-kpi-split{display:flex;gap:7px;align-items:center;flex-wrap:wrap;color:#59667e;font-size:8px}
        .hc-ap-charts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:0 0 11px}
        .hc-ap-chart{min-width:0;padding:13px;border:1px solid #edf0f5;border-radius:10px;background:#fff}
        .hc-ap-chart h3{margin:0 0 5px;font-size:10px}
        .hc-ap-chart p{margin:0;color:#8d98aa;font-size:8px}
        .hc-ap-legend{display:flex;gap:12px;margin:10px 0 6px;color:#7f8ba0;font-size:8px}
        .hc-ap-legend span{display:inline-flex;align-items:center;gap:5px}
        .hc-ap-legend i{width:7px;height:7px;border-radius:2px;display:inline-block}
        .hc-ap-hc{background:#6a5bd2}.hc-ap-hck{background:#249f86}
        .hc-ap-bars{display:flex;align-items:flex-end;gap:3px;min-height:112px;overflow-x:auto;padding-top:5px;border-bottom:1px solid #edf0f4}
        .hc-ap-day{flex:1 0 9px;min-width:9px;display:flex;flex-direction:column;justify-content:flex-end;min-height:104px}
        .hc-ap-columns{height:85px;display:flex;align-items:flex-end;justify-content:center;gap:1px}
        .hc-ap-bar{width:4px;min-height:0;border-radius:3px 3px 0 0;display:block}
        .hc-ap-day small{height:15px;padding-top:3px;text-align:center;color:#99a3b2;font-size:6px;white-space:nowrap}
        .hc-ap-time-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin:0 0 11px}
        .hc-ap-time-card{padding:12px;border:1px solid #edf0f5;border-radius:10px;background:#fff}
        .hc-ap-time-card h3{margin:0 0 8px;font-size:10px}
        .hc-ap-time-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 0;border-top:1px solid #f0f2f6;font-size:8px;color:#8691a4}
        .hc-ap-time-row strong{color:#344158;font-size:9px}
        .hc-ap-time-track{height:6px;overflow:hidden;border-radius:99px;background:#edf0f6}
        .hc-ap-time-track i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#8c80e8,#5c50cf)}
        .hc-ap-workload{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin:0 0 11px}
        .hc-ap-load-card{padding:12px;border:1px solid #edf0f5;border-radius:10px;background:#fff}
        .hc-ap-load-head{display:flex;justify-content:space-between;gap:10px;font-size:9px;font-weight:750}
        .hc-ap-load-head strong{color:#35425a}
        .hc-ap-load-head span{color:#7f8ba0}
        .hc-ap-load-track{height:8px;margin-top:9px;overflow:hidden;border-radius:99px;background:#edf0f6}
        .hc-ap-load-track i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#8779e5,#5c50cf)}
        .hc-ap-activity{margin-top:4px;border:1px solid #edf0f5;border-radius:10px;overflow:hidden}
        .hc-ap-activity-head{padding:11px 12px;border-bottom:1px solid #edf0f5}
        .hc-ap-activity-head h3{margin:0;font-size:10px}
        .hc-ap-activity-list{display:grid}
        .hc-ap-activity-row{display:grid;grid-template-columns:80px minmax(0,1fr) auto;gap:10px;align-items:center;padding:9px 12px;border-top:1px solid #f0f2f6;color:inherit;text-decoration:none}
        .hc-ap-activity-row:first-child{border-top:0}
        .hc-ap-activity-row:hover{background:#fafbfe}
        .hc-ap-activity-product{color:#78849a;font-size:7px;font-weight:800;letter-spacing:.06em}
        .hc-ap-activity-copy{display:grid;gap:3px;min-width:0}
        .hc-ap-activity-copy strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#344158;font-size:9px}
        .hc-ap-activity-copy small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#8f9aad;font-size:8px}
        .hc-ap-activity-time{color:#98a2b1;font-size:7px;white-space:nowrap}
        .hc-ap-empty{padding:13px;color:#8f9aad;font-size:9px}
        .hc-ap-footnote{margin:10px 0 0;color:#97a1b1;font-size:8px;line-height:1.55}
        @media(max-width:800px){.hc-ap-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.hc-ap-charts{grid-template-columns:1fr}}
        @media(max-width:560px){.hc-agent-performance-dashboard{padding:11px}.hc-ap-heading{flex-direction:column}.hc-ap-filter{display:grid;grid-template-columns:1fr 1fr}.hc-ap-filter label:first-child{grid-column:1/-1}.hc-ap-filter select,.hc-ap-filter input,.hc-ap-filter button{width:100%;min-width:0}.hc-ap-time-grid,.hc-ap-workload{grid-template-columns:1fr}.hc-ap-activity-row{grid-template-columns:62px minmax(0,1fr);gap:7px}.hc-ap-activity-time{grid-column:2}.hc-ap-activity-product{font-size:6px}}
        </style>
        <section class="hc-agent-performance-dashboard" aria-labelledby="hc-ap-title">
            <div class="hc-ap-heading">
                <div><span class="hcp-kicker">AGENT PERFORMANCE</span><h2 id="hc-ap-title"><?php echo esc_html($is_self ? 'My performance overview' : ($agent_user->display_name ?: $agent_user->user_login) . ' · Performance'); ?></h2><p>Handled work is based on retained public replies. Resolutions are attributed using explicit close or status-change events.</p></div>
                <span class="hc-profile-metric-state"><?php echo esc_html($range_label); ?></span>
            </div>
            <form method="get" action="<?php echo esc_url($base_url); ?>" class="hc-ap-filter">
                <label><span>Period</span><select name="ap_period">
                    <option value="today" <?php selected($period, 'today'); ?>>Today</option>
                    <option value="week" <?php selected($period, 'week'); ?>>This week</option>
                    <option value="month" <?php selected($period, 'month'); ?>>This month</option>
                    <option value="day" <?php selected($period, 'day'); ?>>Single day</option>
                    <option value="custom" <?php selected($period, 'custom'); ?>>Custom range</option>
                </select></label>
                <label><span>From / day</span><input type="date" name="ap_start_date" value="<?php echo esc_attr($start_date); ?>"></label>
                <label><span>To</span><input type="date" name="ap_end_date" value="<?php echo esc_attr($end_date); ?>"></label>
                <button type="submit">Apply</button>
            </form>
            <?php if ($notice !== ''): ?><p class="hc-ap-notice" role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
            <div class="hc-ap-kpis">
                <article class="hc-ap-kpi"><span>Tickets handled · selected period</span><strong><?php echo $sum_metric($metrics['handled']); ?></strong><small>HC <?php echo number_format_i18n($metrics['handled']['helpcenter']); ?> · HCK <?php echo number_format_i18n($metrics['handled']['hck']); ?></small></article>
                <article class="hc-ap-kpi"><span>Tickets resolved · selected period</span><strong><?php echo $sum_metric($metrics['resolved']); ?></strong><small>HC <?php echo number_format_i18n($metrics['resolved']['helpcenter']); ?> · HCK <?php echo number_format_i18n($metrics['resolved']['hck']); ?></small></article>
                <article class="hc-ap-kpi"><span>Follow-up tickets</span><strong><?php echo $metrics['followups'] === null ? '—' : number_format_i18n($metrics['followups']); ?></strong><small>Linked HCK follow-ups created in period, grouped by current owner</small></article>
                <article class="hc-ap-kpi"><span>Overdue tickets · HCK</span><strong><?php echo $metrics['overdue_hck'] === null ? '—' : number_format_i18n($metrics['overdue_hck']); ?></strong><small>Current open tickets with a breached first response or resolution target</small></article>
                <article class="hc-ap-kpi"><span>Current assignments</span><strong><?php echo $current_assignments_total === null ? '—' : number_format_i18n($current_assignments_total); ?></strong><small>HC <?php echo $product_metric($metrics['current']['helpcenter']); ?> · HCK <?php echo $product_metric($metrics['current']['hck']); ?></small></article>
            </div>
            <div class="hc-ap-charts">
                <?php foreach (array('handled' => array('Tickets handled','Distinct tickets with a public reply by this agent'), 'resolved' => array('Tickets resolved','HC close timestamps and HCK status-change audit events')) as $metric_key => $meta):
                    $maximum = $metric_key === 'handled' ? $max_handled : $max_resolved;
                    $hc_series_available = !empty($trend_available[$metric_key]['helpcenter']);
                    $hck_series_available = !empty($trend_available[$metric_key]['hck']);
                ?>
                    <section class="hc-ap-chart">
                        <h3><?php echo esc_html($meta[0]); ?></h3><p><?php echo esc_html($meta[1]); ?></p>
                        <?php if (!$hc_series_available && !$hck_series_available): ?>
                            <div class="hc-ap-empty">Trend source is currently unavailable.</div>
                        <?php else: ?>
                            <div class="hc-ap-legend">
                                <?php if ($hc_series_available): ?><span><i class="hc-ap-hc"></i> HelpCenter</span><?php endif; ?>
                                <?php if ($hck_series_available): ?><span><i class="hc-ap-hck"></i> HCK</span><?php endif; ?>
                            </div>
                            <div class="hc-ap-bars" role="img" aria-label="<?php echo esc_attr($meta[0] . ' daily, ' . $range_label); ?>">
                                <?php foreach ($days as $day_key => $counts):
                                    $hc_value = (int) ($counts[$metric_key]['helpcenter'] ?? 0);
                                    $hck_value = (int) ($counts[$metric_key]['hck'] ?? 0);
                                    $hc_height = $maximum > 0 ? (int) round(($hc_value / $maximum) * 100) : 0;
                                    $hck_height = $maximum > 0 ? (int) round(($hck_value / $maximum) * 100) : 0;
                                    $date_object = new DateTimeImmutable($day_key, $timezone);
                                    $show_day = count($days) <= 14 || $date_object->format('N') === '1' || $day_key === $start_date || $day_key === $end_date;
                                ?>
                                    <div class="hc-ap-day" title="<?php echo esc_attr($day_key . ' · HC ' . ($hc_series_available ? $hc_value : 'N/A') . ' · HCK ' . ($hck_series_available ? $hck_value : 'N/A')); ?>">
                                        <div class="hc-ap-columns">
                                            <?php if ($hc_series_available): ?><span class="hc-ap-bar hc-ap-hc" style="height:<?php echo $hc_height; ?>%"></span><?php endif; ?>
                                            <?php if ($hck_series_available): ?><span class="hc-ap-bar hc-ap-hck" style="height:<?php echo $hck_height; ?>%"></span><?php endif; ?>
                                        </div>
                                        <small><?php echo $show_day ? esc_html(wp_date('M j', $date_object->getTimestamp())) : ''; ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
            <div class="hc-ap-time-grid">
                <section class="hc-ap-time-card"><h3>Average first response</h3>
                    <div class="hc-ap-time-row"><span>HelpCenter</span><strong><?php echo esc_html($format_minutes($metrics['avg_response']['helpcenter'])); ?></strong></div>
                    <div class="hc-ap-time-track"><i style="width:<?php echo $time_bar_width($metrics['avg_response']['helpcenter'], $max_response); ?>%"></i></div>
                    <div class="hc-ap-time-row"><span>HCK</span><strong><?php echo esc_html($format_minutes($metrics['avg_response']['hck'])); ?></strong></div>
                    <div class="hc-ap-time-track"><i style="width:<?php echo $time_bar_width($metrics['avg_response']['hck'], $max_response); ?>%"></i></div>
                </section>
                <section class="hc-ap-time-card"><h3>Average resolution time</h3>
                    <div class="hc-ap-time-row"><span>HelpCenter</span><strong><?php echo esc_html($format_minutes($metrics['avg_resolution']['helpcenter'])); ?></strong></div>
                    <div class="hc-ap-time-track"><i style="width:<?php echo $time_bar_width($metrics['avg_resolution']['helpcenter'], $max_resolution_time); ?>%"></i></div>
                    <div class="hc-ap-time-row"><span>HCK</span><strong><?php echo esc_html($format_minutes($metrics['avg_resolution']['hck'])); ?></strong></div>
                    <div class="hc-ap-time-track"><i style="width:<?php echo $time_bar_width($metrics['avg_resolution']['hck'], $max_resolution_time); ?>%"></i></div>
                </section>
            </div>
            <div class="hc-ap-workload">
                <?php foreach (array('helpcenter' => 'HelpCenter', 'hck' => 'HCK Ticket') as $product => $label):
                    $load = $metrics['current'][$product];
                    $capacity = $metrics['capacity'][$product];
                    $percent = $load !== null && $capacity ? min(100, (int) round(($load / $capacity) * 100)) : null;
                ?>
                    <section class="hc-ap-load-card">
                        <div class="hc-ap-load-head"><span><?php echo esc_html($label); ?> · Current workload</span><strong><?php echo $load === null || $capacity === null ? 'Unavailable' : number_format_i18n($load) . ' / ' . number_format_i18n($capacity); ?></strong></div>
                        <?php if ($percent !== null): ?><div class="hc-ap-load-track" role="progressbar" aria-label="<?php echo esc_attr($label . ' current workload'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $percent; ?>"><i style="width:<?php echo $percent; ?>%"></i></div><?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
            <section class="hc-ap-activity">
                <div class="hc-ap-activity-head"><h3>Recent ticket activity</h3></div>
                <?php if (!$activity): ?><div class="hc-ap-empty">No public ticket replies by this agent were recorded in the selected period.</div><?php else: ?>
                    <div class="hc-ap-activity-list">
                        <?php foreach ($activity as $item): ?>
                            <a class="hc-ap-activity-row" href="<?php echo esc_url($item['url']); ?>">
                                <span class="hc-ap-activity-product"><?php echo esc_html($item['product']); ?></span>
                                <span class="hc-ap-activity-copy"><strong><?php echo esc_html($item['number'] . ' · ' . $item['subject']); ?></strong><small><?php echo esc_html($item['customer'] . ' · ' . ucwords(str_replace('_', ' ', $item['status']))); ?></small></span>
                                <time class="hc-ap-activity-time"><?php echo esc_html((string) $item['created_at']); ?></time>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <p class="hc-ap-footnote">A ticket is counted as handled when a public reply by this agent is retained in its transcript. HCK resolution uses the acting agent's status-change audit log; HelpCenter uses closed_by_agent_id and closed_at. Current workload is a live snapshot, not historical capacity. Historical assignments without retained event evidence are not reconstructed.</p>
        </section>
        <?php
    }

    public static function agent_profile_metrics($agent_id) {
        $agent_id = absint($agent_id);
        if (!$agent_id) {
            return new WP_Error('invalid_agent_profile', 'Choose a valid support agent.');
        }

        if (!current_user_can('manage_options')) {
            $viewer = wp_get_current_user();
            if (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true)
                || !class_exists('HC_Agent_Team_Management')) {
                return new WP_Error('agent_profile_metrics_forbidden', 'Manager or administrator access is required.');
            }
            $team = HC_Agent_Team_Management::agents_for_manager((int) $viewer->ID);
            $team_ids = array_values(array_unique(array_filter(array_map(static function($user) {
                return is_object($user) ? absint($user->ID ?? 0) : 0;
            }, (array) $team))));
            if (!in_array($agent_id, $team_ids, true)) {
                return new WP_Error('agent_profile_metrics_scope', 'You can only view operational metrics for agents in your own team.');
            }
        }

        $agents = self::agents();
        foreach ((array) $agents as $agent) {
            if (absint($agent['id'] ?? 0) !== $agent_id) continue;
            $fields = array(
                'id','online','is_available','force_logged_out','last_seen',
                'heartbeat_status','heartbeat_age_seconds','cooldown',
                'hc_active','hc_workload_verified','hc_capacity','hc_capacity_remaining','hc_utilisation',
                'hck_active','hck_workload_verified','hck_capacity','hck_capacity_remaining','hck_utilisation',
                'hc_can_receive','hc_routing_state','hc_routing_label','hc_routing_reason',
                'hck_can_receive','hck_routing_state','hck_routing_label','hck_routing_reason',
                'available_seconds_today','current_available_seconds','available_since',
                'resolved_30d','resolved_7d','resolved_previous_7d','overdue',
                'followups_created_30d','avg_response_minutes','avg_resolution_minutes',
                'hc_waiting_agent','hc_waiting_customer','hc_oldest_agent_wait_seconds','hc_oldest_customer_wait_seconds',
                'hck_waiting_agent','hck_waiting_customer','hck_oldest_agent_wait_seconds','hck_oldest_customer_wait_seconds',
            );
            $result = array();
            foreach ($fields as $field) {
                if (array_key_exists($field, $agent)) $result[$field] = $agent[$field];
            }

            // Retain the former Agent Details assigned-work list, but return
            // only records assigned to this one already-authorised profile.
            $ticket_snapshot = self::tickets(30);
            $assigned_tickets = array();
            foreach ((array) ($ticket_snapshot['helpcenter'] ?? array()) as $ticket) {
                if (absint($ticket['agent_id'] ?? 0) !== $agent_id) continue;
                $assigned_tickets[] = $ticket;
            }
            foreach ((array) ($ticket_snapshot['hck'] ?? array()) as $ticket) {
                if (absint($ticket['agent_id'] ?? 0) !== $agent_id) continue;
                if (!in_array((string) ($ticket['status'] ?? ''), array('open','in_progress','awaiting_reply'), true)) continue;
                $assigned_tickets[] = $ticket;
            }
            usort($assigned_tickets, static function($left, $right) {
                return strcmp((string) ($right['updated_at'] ?? ''), (string) ($left['updated_at'] ?? ''));
            });
            $result['assigned_tickets'] = $assigned_tickets;
            return $result;
        }

        return new WP_Error('agent_profile_metrics_unavailable', 'Operational metrics for this agent are not available in the current support snapshot.');
    }

    /**
     * Return a paginated history of tickets recorded against, replied to, or
     * acted on by one authorised Support Agent. It intentionally includes
     * resolved and closed records; the live queue snapshot is not a history.
     *
     * Historical ownership is inferred only from retained assignment, message
     * author and ticket-log evidence. It never invents an assignment that the
     * database did not retain.
     */
    public static function agent_all_tickets($agent_id, $page = 1, $per_page = 25, $filters = array()) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $page = max(1, absint($page));
        $per_page = max(10, min(100, absint($per_page) ?: 25));
        if (!$agent_id) {
            return new WP_Error('invalid_agent_history', 'Choose a valid support agent.');
        }

        $agent_user = get_userdata($agent_id);
        if (!$agent_user || !in_array('hc_support_agent', (array) $agent_user->roles, true)) {
            return new WP_Error('invalid_agent_history_role', 'The selected account is not an active Support Agent.');
        }

        if (!current_user_can('manage_options')) {
            $viewer = wp_get_current_user();
            if (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true)
                || !class_exists('HC_Agent_Team_Management')) {
                return new WP_Error('agent_history_forbidden', 'Manager or administrator access is required.');
            }
            $team = HC_Agent_Team_Management::agents_for_manager((int) $viewer->ID);
            $team_ids = array_values(array_unique(array_filter(array_map(static function($user) {
                return is_object($user) ? absint($user->ID ?? 0) : 0;
            }, (array) $team))));
            if (!in_array($agent_id, $team_ids, true)) {
                return new WP_Error('agent_history_scope', 'You can only view ticket history for agents in your own team.');
            }
        }

        $filters = is_array($filters) ? $filters : array();
        $product = sanitize_key((string) ($filters['product'] ?? 'all'));
        if (!in_array($product, array('all', 'helpcenter', 'hck'), true)) $product = 'all';

        $allowed_statuses = array(
            'open', 'in_progress', 'awaiting_reply', 'queued', 'active',
            'waiting_agent', 'waiting_customer', 'pending_email',
            'resolved', 'closed', 'converted',
        );
        $status = sanitize_key((string) ($filters['status'] ?? ''));
        if (!in_array($status, $allowed_statuses, true)) $status = '';

        $allowed_priorities = array('low', 'normal', 'medium', 'high', 'urgent');
        $priority = sanitize_key((string) ($filters['priority'] ?? ''));
        if (!in_array($priority, $allowed_priorities, true)) $priority = '';

        $search = sanitize_text_field((string) ($filters['search'] ?? ''));
        if (function_exists('mb_substr')) $search = mb_substr($search, 0, 100);
        else $search = substr($search, 0, 100);

        $valid_date = static function($value) {
            $value = sanitize_text_field((string) $value);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return '';
            $parts = array_map('intval', explode('-', $value));
            return checkdate($parts[1], $parts[2], $parts[0]) ? $value : '';
        };
        $date_from = $valid_date($filters['date_from'] ?? '');
        $date_to = $valid_date($filters['date_to'] ?? '');
        if ($date_from !== '' && $date_to !== '' && $date_from > $date_to) {
            $swap = $date_from;
            $date_from = $date_to;
            $date_to = $swap;
        }

        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        $hck_logs = $wpdb->prefix . 'hck_ticket_logs';
        $has_hc = self::table_exists($hc_table);
        $has_hck = self::table_exists($hck_table);
        if (!$has_hc && !$has_hck) {
            return array('available' => false, 'rows' => array(), 'total' => 0, 'page' => $page, 'pages' => 1, 'per_page' => $per_page, 'filters' => array());
        }

        $selects = array();
        $select_args = array();

        if ($has_hc) {
            $hc_where = array('t.assigned_agent_id=%d', 't.closed_by_agent_id=%d');
            $hc_args = array($agent_id, $agent_id);
            if (self::table_exists($hc_messages)) {
                $hc_where[] = "EXISTS (SELECT 1 FROM {$hc_messages} hm WHERE hm.ticket_id=t.id AND hm.sender_user_id=%d AND hm.sender_type IN ('agent','staff'))";
                $hc_args[] = $agent_id;
            }
            $hc_where_sql = implode(' OR ', $hc_where);
            $selects[] = "SELECT 'helpcenter' AS source,t.id AS id,CONCAT('HC-',t.id) AS number,
                COALESCE(NULLIF(t.ai_title,''),NULLIF(t.issue,''),'Support request') AS subject,
                COALESCE(NULLIF(t.visitor_name,''),'Visitor') AS customer,
                t.status AS status,COALESCE(NULLIF(t.priority,''),'normal') AS priority,
                t.created_at AS created_at,COALESCE(t.last_activity,t.closed_at,t.created_at) AS updated_at
                FROM {$hc_table} t WHERE ({$hc_where_sql})";
            $select_args = array_merge($select_args, $hc_args);
        }

        if ($has_hck) {
            $hck_where = array('COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))=%d');
            $hck_args = array($agent_id);
            if (self::table_exists($hck_messages)) {
                $hck_where[] = "EXISTS (SELECT 1 FROM {$hck_messages} hm WHERE hm.ticket_id=t.id AND hm.user_id=%d AND (hm.is_admin=1 OR hm.sender_type IN ('agent','staff')) AND hm.is_system=0)";
                $hck_args[] = $agent_id;
            }
            if (self::table_exists($hck_logs)) {
                $hck_where[] = "EXISTS (SELECT 1 FROM {$hck_logs} hl WHERE hl.ticket_id=t.id AND hl.user_id=%d)";
                $hck_args[] = $agent_id;
            }
            $hck_where_sql = implode(' OR ', $hck_where);
            $selects[] = "SELECT 'hck' AS source,t.id AS id,
                COALESCE(NULLIF(t.ticket_number,''),CONCAT('HCK-',t.id)) AS number,
                COALESCE(NULLIF(t.subject,''),'Support request') AS subject,
                COALESCE(NULLIF(t.customer_name,''),'Customer') AS customer,
                t.status AS status,COALESCE(NULLIF(t.priority,''),'normal') AS priority,
                t.created_at AS created_at,COALESCE(t.updated_at,t.closed_at,t.resolved_at,t.created_at) AS updated_at
                FROM {$hck_table} t WHERE (t.merged_into IS NULL OR t.merged_into=0) AND ({$hck_where_sql})";
            $select_args = array_merge($select_args, $hck_args);
        }

        $union_sql = implode(' UNION ALL ', $selects);
        $filter_where = array('1=1');
        $filter_args = array();
        if ($product !== 'all') {
            $filter_where[] = 'source=%s';
            $filter_args[] = $product;
        }
        if ($status !== '') {
            $filter_where[] = 'status=%s';
            $filter_args[] = $status;
        }
        if ($priority !== '') {
            $filter_where[] = 'priority=%s';
            $filter_args[] = $priority;
        }
        if ($date_from !== '') {
            $filter_where[] = 'DATE(created_at)>=%s';
            $filter_args[] = $date_from;
        }
        if ($date_to !== '') {
            $filter_where[] = 'DATE(created_at)<=%s';
            $filter_args[] = $date_to;
        }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $filter_where[] = '(number LIKE %s OR subject LIKE %s OR customer LIKE %s)';
            array_push($filter_args, $like, $like, $like);
        }
        $filter_sql = implode(' AND ', $filter_where);

        $wpdb->last_error = '';
        $count_sql = "SELECT COUNT(*) FROM ({$union_sql}) AS agent_ticket_history WHERE {$filter_sql}";
        $total_value = $wpdb->get_var($wpdb->prepare($count_sql, array_merge($select_args, $filter_args)));
        if (!empty($wpdb->last_error) || $total_value === null) {
            return new WP_Error('agent_history_count', 'Ticket history could not be counted safely. No partial results were displayed.');
        }
        $total = max(0, (int) $total_value);
        $pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per_page;

        $history_sql = "SELECT * FROM ({$union_sql}) AS agent_ticket_history
            WHERE {$filter_sql}
            ORDER BY updated_at DESC,created_at DESC,source ASC,id DESC LIMIT %d OFFSET %d";
        $history_args = array_merge($select_args, $filter_args, array($per_page, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($history_sql, $history_args), ARRAY_A);
        if (!empty($wpdb->last_error) || !is_array($rows)) {
            return new WP_Error('agent_history_query', 'The complete ticket history could not be loaded. No partial history was displayed.');
        }

        foreach ($rows as &$row) {
            $row['id'] = absint($row['id'] ?? 0);
            $row['source'] = ($row['source'] ?? '') === 'helpcenter' ? 'helpcenter' : 'hck';
            $row['url'] = $row['source'] === 'helpcenter'
                ? home_url('/support-agent/?tab=assigned&ticket=' . $row['id'])
                : home_url('/ticket/admin/view/' . $row['id'] . '/');
        }
        unset($row);

        return array(
            'available' => true,
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $per_page,
            'filters' => array(
                'product' => $product,
                'status' => $status,
                'priority' => $priority,
                'date_from' => $date_from,
                'date_to' => $date_to,
                'search' => $search,
            ),
        );
    }

    private static function tickets($days) {
        global $wpdb;
        $hc=array(); $hck=array(); $ht=$wpdb->prefix.'hc_ai_escalations'; $tt=$wpdb->prefix.'hck_tickets';
        if(self::table_exists($ht)) {
            $hc_messages = $wpdb->prefix . 'hc_ai_escalation_messages';
            $now_mysql = current_time('mysql');
            $message_fields = '';
            if (self::table_exists($hc_messages)) {
                $message_fields = ",
                    (SELECT m.sender_type FROM {$hc_messages} m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_sender_type,
                    (SELECT m.created_at FROM {$hc_messages} m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_message_at,
                    CASE WHEN (SELECT m.sender_type FROM {$hc_messages} m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1) IN ('visitor','customer','agent')
                         THEN GREATEST(0,TIMESTAMPDIFF(SECOND,(SELECT m.created_at FROM {$hc_messages} m WHERE m.ticket_id=t.id ORDER BY m.id DESC LIMIT 1),%s))
                         ELSE 0 END AS reply_wait_seconds";
            }
            $query = "SELECT t.id,t.ai_title,t.visitor_name,t.visitor_email,t.issue,t.priority,t.status,t.assigned_agent_id,t.assigned_agent_name,
                             t.created_at,t.queue_started_at,t.accepted_at,t.agent_connected_at,t.last_activity,t.last_visitor_seen_at,t.last_agent_seen_at
                             {$message_fields},
                             CASE WHEN t.assigned_agent_id=0 AND t.status IN ('queued','active','waiting_agent')
                                  THEN GREATEST(0,TIMESTAMPDIFF(SECOND,COALESCE(t.queue_started_at,t.created_at),%s))
                                  ELSE 0 END AS queue_wait_seconds,
                             CASE WHEN t.assigned_agent_id>0 AND t.accepted_at IS NOT NULL
                                  THEN GREATEST(0,TIMESTAMPDIFF(SECOND,t.accepted_at,%s))
                                  ELSE 0 END AS assignment_age_seconds
                      FROM {$ht} t
                      WHERE t.status IN ('queued','active','waiting_agent','waiting_customer','pending_email')
                      ORDER BY COALESCE(t.queue_started_at,t.created_at) ASC,t.id ASC LIMIT 150";
            $query_args = self::table_exists($hc_messages) ? array($now_mysql,$now_mysql,$now_mysql) : array($now_mysql,$now_mysql);
            $rows=$wpdb->get_results($wpdb->prepare($query,$query_args),ARRAY_A);
            foreach((array)$rows as $r) {
                $id=(int)$r['id'];
                $hc[]=array('id'=>$id,'source'=>'helpcenter','number'=>'HC-'.$id,'subject'=>(string)($r['ai_title']?:wp_trim_words((string)$r['issue'],12,'…')),
                    'customer'=>(string)($r['visitor_name']?:'Visitor'),'email'=>(string)$r['visitor_email'],'status'=>(string)$r['status'],
                    'priority'=>(string)($r['priority']?:'normal'),'agent_id'=>(int)$r['assigned_agent_id'],'agent_name'=>(string)$r['assigned_agent_name'],
                    'created_at'=>(string)$r['created_at'],'updated_at'=>(string)($r['last_activity']?:$r['created_at']),
                    'queue_wait_seconds'=>(int)($r['queue_wait_seconds']??0),
                    'assignment_age_seconds'=>(int)($r['assignment_age_seconds']??0),
                    'last_sender_type'=>(string)($r['last_sender_type']??''),
                    'last_message_at'=>(string)($r['last_message_at']??''),
                    'reply_wait_seconds'=>(int)($r['reply_wait_seconds']??0),
                    'last_visitor_seen_at'=>(string)($r['last_visitor_seen_at']??''),
                    'last_agent_seen_at'=>(string)($r['last_agent_seen_at']??''),
                    'url'=>home_url('/support-agent/?tab=assigned&ticket='.$id));
            }
        }
        if(self::table_exists($tt)) {
            $rows=$wpdb->get_results("SELECT id,ticket_number,subject,customer_name,customer_email,priority,status,agent_id,assigned_to,created_at,updated_at,sla_first_response_due_at,sla_first_responded_at,sla_resolution_due_at,resolved_at,closed_at FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply','resolved','closed') ORDER BY updated_at DESC,id DESC LIMIT 150",ARRAY_A);
            $names=array();
            foreach(self::staff_ids() as $id){$u=get_userdata($id);if($u)$names[$id]=$u->display_name?:$u->user_login;}
            foreach((array)$rows as $r) {
                $id=(int)$r['id']; $agent=(int)($r['agent_id']?:$r['assigned_to']);
                $due=!empty($r['sla_first_responded_at'])?(string)$r['sla_resolution_due_at']:(string)($r['sla_first_response_due_at']?:$r['sla_resolution_due_at']);
                $complete=in_array((string)$r['status'],array('resolved','closed'),true);
                $now_sql=current_time('mysql');
                $first_breached=!$complete && empty($r['sla_first_responded_at']) && !empty($r['sla_first_response_due_at']) && strcmp((string)$r['sla_first_response_due_at'],$now_sql)<0;
                $resolution_breached=!$complete && !empty($r['sla_resolution_due_at']) && strcmp((string)$r['sla_resolution_due_at'],$now_sql)<0;
                $sla_overdue=$first_breached || $resolution_breached;
                $breach_type=$first_breached && $resolution_breached ? 'First response + resolution' : ($first_breached ? 'First response' : ($resolution_breached ? 'Resolution' : ''));
                $hck[]=array('id'=>$id,'source'=>'hck','number'=>(string)$r['ticket_number'],'subject'=>(string)$r['subject'],'customer'=>(string)($r['customer_name']?:'Customer'),
                    'email'=>(string)$r['customer_email'],'status'=>(string)$r['status'],'priority'=>(string)($r['priority']?:'normal'),
                    'agent_id'=>$agent,'agent_name'=>$agent?($names[$agent]??'Agent #'.$agent):'Unassigned','created_at'=>(string)$r['created_at'],'updated_at'=>(string)$r['updated_at'],
                    'sla_due'=>$due,'sla_overdue'=>(bool)$sla_overdue,'sla_breach_type'=>$breach_type,
                    'sla_first_response_due_at'=>(string)$r['sla_first_response_due_at'],
                    'sla_first_responded_at'=>(string)$r['sla_first_responded_at'],
                    'sla_resolution_due_at'=>(string)$r['sla_resolution_due_at'],
                    'url'=>home_url('/ticket/admin/view/'.$id.'/'));
            }
        }
        $cutoff=wp_date('Y-m-d H:i:s',current_time('timestamp',true)-($days*DAY_IN_SECONDS));
        $hc_done=self::table_exists($ht)?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ht} WHERE status IN ('closed','archived') AND COALESCE(closed_at,last_activity,created_at)>=%s",$cutoff)):0;
        $hck_done=self::table_exists($tt)?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tt} WHERE status IN ('resolved','closed') AND COALESCE(resolved_at,closed_at,updated_at)>=%s",$cutoff)):0;
        $sla_breaches = array_values(array_filter($hck, function($ticket) { return !empty($ticket['sla_overdue']); }));
        return array('helpcenter'=>$hc,'hck'=>$hck,'sla_breaches'=>$sla_breaches,'completed'=>array('helpcenter'=>$hc_done,'hck'=>$hck_done,'total'=>$hc_done+$hck_done));
    }

    /**
     * A recently-updated AI conversation is evidence of recent chat activity,
     * not proof that a visitor is still on a particular page. The platform does
     * not currently persist visitor page context, so this snapshot avoids
     * inventing that telemetry.
     */
    private static function chatbot_sessions() {
        global $wpdb;
        $table = $wpdb->prefix . 'hc_ai_conversations';
        if (!self::table_exists($table)) return array();
        $cutoff = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (10 * MINUTE_IN_SECONDS));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,user_id,title,status,message_count,created_at,updated_at
             FROM {$table}
             WHERE status='active' AND updated_at >= %s
             ORDER BY updated_at DESC,id DESC LIMIT 20",
            $cutoff
        ), ARRAY_A);
        $out = array();
        foreach ((array) $rows as $row) {
            $user_id = (int) $row['user_id'];
            $user = $user_id ? get_userdata($user_id) : false;
            $out[] = array(
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'status' => (string) $row['status'],
                'message_count' => (int) $row['message_count'],
                'visitor' => $user ? (string) ($user->display_name ?: $user->user_login) : 'Guest visitor',
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
                'url' => home_url('/helpcenter/admin/ai-platform/#hc-ai-tab-conversations'),
            );
        }
        return $out;
    }

    /**
     * Return a dedicated oldest-first HCK SLA breach list. The queue snapshot is
     * intentionally capped for responsiveness, so it must not determine which
     * overdue tickets supervisors are shown.
     */
    private static function sla_breaches() {
        global $wpdb;
        $table = $wpdb->prefix . 'hck_tickets';
        if (!self::table_exists($table)) return array();
        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,ticket_number,subject,customer_name,priority,status,agent_id,assigned_to,created_at,updated_at,
                    sla_first_response_due_at,sla_first_responded_at,sla_resolution_due_at
             FROM {$table}
             WHERE (merged_into IS NULL OR merged_into=0)
               AND status IN ('open','in_progress','awaiting_reply')
               AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s)
                    OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))
             ORDER BY CASE
                          WHEN sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s THEN sla_first_response_due_at
                          ELSE sla_resolution_due_at
                        END ASC,id ASC
             LIMIT 100",
            $now, $now, $now
        ), ARRAY_A);
        $names = array();
        foreach (self::staff_ids() as $user_id) {
            $user = get_userdata($user_id);
            if ($user) $names[$user_id] = $user->display_name ?: $user->user_login;
        }
        $out = array();
        foreach ((array) $rows as $row) {
            $id = (int) $row['id'];
            $agent = (int) ($row['agent_id'] ?: $row['assigned_to']);
            $first_breached = empty($row['sla_first_responded_at']) && !empty($row['sla_first_response_due_at']) && strcmp((string)$row['sla_first_response_due_at'],$now)<0;
            $resolution_breached = !empty($row['sla_resolution_due_at']) && strcmp((string)$row['sla_resolution_due_at'],$now)<0;
            $out[] = array(
                'id' => $id, 'source' => 'hck', 'number' => (string)$row['ticket_number'],
                'subject' => (string)$row['subject'], 'customer' => (string)($row['customer_name'] ?: 'Customer'),
                'status' => (string)$row['status'], 'priority' => (string)($row['priority'] ?: 'normal'),
                'agent_id' => $agent, 'agent_name' => $agent ? ($names[$agent] ?? 'Agent #'.$agent) : 'Unassigned',
                'sla_breach_type' => $first_breached && $resolution_breached ? 'First response + resolution' : ($first_breached ? 'First response' : 'Resolution'),
                'sla_first_response_due_at' => (string)$row['sla_first_response_due_at'],
                'sla_resolution_due_at' => (string)$row['sla_resolution_due_at'],
                'sla_due' => $first_breached ? (string)$row['sla_first_response_due_at'] : (string)$row['sla_resolution_due_at'],
                'url' => home_url('/ticket/admin/view/'.$id.'/'),
            );
        }
        return $out;
    }

    /**
     * Read-only chart series for the command center. Each data point is derived
     * from retained MySQL ticket records; no samples or estimated values are used.
     */
    private static function chart_data($days) {
        global $wpdb;
        $days = in_array((int)$days, array(7,30,90), true) ? (int)$days : 30;
        $today_ts = (int) current_time('timestamp', true);
        $start_ts = $today_ts - (($days - 1) * DAY_IN_SECONDS);
        $start = wp_date('Y-m-d 00:00:00', $start_ts);
        $end = current_time('mysql');
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hc_daily = array();
        $hck_daily = array();
        $labels = array();

        for ($i = 0; $i < $days; $i++) {
            $day = wp_date('Y-m-d', $start_ts + ($i * DAY_IN_SECONDS));
            $labels[] = array('date' => $day, 'label' => wp_date('M j', $start_ts + ($i * DAY_IN_SECONDS)));
            $hc_daily[$day] = 0;
            $hck_daily[$day] = 0;
        }

        if (self::table_exists($hc_table)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DATE(created_at) AS day,COUNT(*) AS total
                 FROM {$hc_table}
                 WHERE created_at >= %s AND created_at <= %s
                 GROUP BY DATE(created_at)",
                $start, $end
            ), ARRAY_A);
            foreach ((array)$rows as $row) {
                $day = (string)($row['day'] ?? '');
                if (array_key_exists($day, $hc_daily)) $hc_daily[$day] = max(0, (int)($row['total'] ?? 0));
            }
        }
        if (self::table_exists($hck_table)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DATE(created_at) AS day,COUNT(*) AS total
                 FROM {$hck_table}
                 WHERE created_at >= %s AND created_at <= %s
                   AND (merged_into IS NULL OR merged_into=0)
                 GROUP BY DATE(created_at)",
                $start, $end
            ), ARRAY_A);
            foreach ((array)$rows as $row) {
                $day = (string)($row['day'] ?? '');
                if (array_key_exists($day, $hck_daily)) $hck_daily[$day] = max(0, (int)($row['total'] ?? 0));
            }
        }

        $volume = array();
        foreach ($labels as $label) {
            $day = $label['date'];
            $volume[] = array(
                'date' => $day,
                'label' => $label['label'],
                'helpcenter' => (int)$hc_daily[$day],
                'hck' => (int)$hck_daily[$day],
            );
        }

        $status_mix = array('actionable' => 0, 'waiting' => 0, 'completed' => 0);
        if (self::table_exists($hc_table)) {
            $row = $wpdb->get_row(
                "SELECT
                    SUM(status IN ('queued','active','waiting_agent')) AS actionable,
                    SUM(status IN ('waiting_customer','pending_email')) AS waiting,
                    SUM(status IN ('closed','archived')) AS completed
                 FROM {$hc_table}",
                ARRAY_A
            );
            if (is_array($row)) {
                $status_mix['actionable'] += max(0, (int)($row['actionable'] ?? 0));
                $status_mix['waiting'] += max(0, (int)($row['waiting'] ?? 0));
                $status_mix['completed'] += max(0, (int)($row['completed'] ?? 0));
            }
        }
        if (self::table_exists($hck_table)) {
            $row = $wpdb->get_row(
                "SELECT
                    SUM(status IN ('open','in_progress')) AS actionable,
                    SUM(status='awaiting_reply') AS waiting,
                    SUM(status IN ('resolved','closed')) AS completed
                 FROM {$hck_table}
                 WHERE (merged_into IS NULL OR merged_into=0)",
                ARRAY_A
            );
            if (is_array($row)) {
                $status_mix['actionable'] += max(0, (int)($row['actionable'] ?? 0));
                $status_mix['waiting'] += max(0, (int)($row['waiting'] ?? 0));
                $status_mix['completed'] += max(0, (int)($row['completed'] ?? 0));
            }
        }

        $priority_mix = array('urgent' => 0, 'high' => 0, 'normal' => 0, 'low' => 0);
        if (self::table_exists($hc_table)) {
            $rows = $wpdb->get_results(
                "SELECT LOWER(priority) AS priority,COUNT(*) AS total
                 FROM {$hc_table}
                 WHERE status IN ('queued','active','waiting_agent')
                 GROUP BY LOWER(priority)",
                ARRAY_A
            );
            foreach ((array)$rows as $row) {
                $key = sanitize_key($row['priority'] ?? '');
                if (isset($priority_mix[$key])) $priority_mix[$key] += max(0, (int)($row['total'] ?? 0));
            }
        }
        if (self::table_exists($hck_table)) {
            $rows = $wpdb->get_results(
                "SELECT LOWER(priority) AS priority,COUNT(*) AS total
                 FROM {$hck_table}
                 WHERE (merged_into IS NULL OR merged_into=0)
                   AND status IN ('open','in_progress','awaiting_reply')
                 GROUP BY LOWER(priority)",
                ARRAY_A
            );
            foreach ((array)$rows as $row) {
                $key = sanitize_key($row['priority'] ?? '');
                if (isset($priority_mix[$key])) $priority_mix[$key] += max(0, (int)($row['total'] ?? 0));
            }
        }

        return array(
            'range_days' => $days,
            'volume' => $volume,
            'status_mix' => $status_mix,
            'priority_mix' => $priority_mix,
            'generated_at' => $end,
        );
    }

    private static function summary($tickets,$agents,$active_ai_chats=0,$auto_settings=null) {
        if (!is_array($auto_settings)) $auto_settings = self::auto_assignment_settings();
        global $wpdb; $ht=$wpdb->prefix.'hc_ai_escalations'; $tt=$wpdb->prefix.'hck_tickets';
        $hu=$ha=$hw=$tu=$ta=$tw=$overdue=$hu_actionable=0;
        $hc_queue_total=0; $hck_queue_total=0;
        if(self::table_exists($ht)) {
            $hc_queue_total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email')");
        }
        if(self::table_exists($tt)) {
            $hck_queue_total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply')");
        }
        if(self::table_exists($ht)) {
            $hu=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')");
            $hu_actionable=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent')");
            $ha=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('active','waiting_agent')");
            $hw=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('waiting_customer','pending_email')");
        }
        if(self::table_exists($tt)) {
            $tu=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0) AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')");
            $ta=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')");
            $tw=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status='awaiting_reply'");
            $now=current_time('mysql');
            $overdue=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply') AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s) OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))",$now,$now));
        }
        $hc_waiting_escalations = self::table_exists($ht)
            ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent')")
            : 0;
        $online=count(array_filter($agents,function($a){return !empty($a['online']);}));
        $ready=count(array_filter($agents,function($a){return !empty($a['can_receive']);}));
        $hc_ready=count(array_filter($agents,function($a){return !empty($a['hc_can_receive']);}));
        $hck_ready=count(array_filter($agents,function($a){return !empty($a['hck_can_receive']);}));
        $hc_eligible=count(array_filter($agents,function($a){return !empty($a['hc_eligible']);}));
        $hck_eligible=count(array_filter($agents,function($a){return !empty($a['hck_eligible']);}));
        $forced_logout_agents=count(array_filter($agents,function($a){return !empty($a['force_logged_out']);}));
        $heartbeat_stale_agents=count(array_filter($agents,function($a){return ($a['heartbeat_status']??'')==='stale';}));
        $heartbeat_missing_agents=count(array_filter($agents,function($a){return ($a['heartbeat_status']??'')==='missing';}));
        // Aggregate totals are reporting only. Each admission decision uses
        // the corresponding product-specific workload and capacity below.
        $hc_workload_total=0; $hck_workload_total=0;
        $hc_capacity_total=0; $hck_capacity_total=0;
        $hc_spare_capacity=0; $hck_spare_capacity=0;
        $near_capacity=0; $at_capacity=0; $cooldown_agents=0; $offline_agents=0;
        $workload_unavailable=0; $hc_workload_unavailable=0; $hck_workload_unavailable=0;
        foreach($agents as $a) {
            $hc_near = false; $hck_near = false; $agent_workload_unavailable = false;
            if(!empty($a['hc_eligible'])) {
                if(is_numeric($a['hc_active']??null)) $hc_workload_total+=(int)$a['hc_active'];
                else { $hc_workload_unavailable++; $agent_workload_unavailable=true; }
                $hc_capacity_total+=max(0,(int)($a['hc_capacity']??0));
                $hc_spare_capacity+=max(0,(int)($a['hc_capacity_remaining']??0));
                $hc_near = ($a['hc_routing_state']??'')==='near_capacity';
            }
            if(!empty($a['hck_eligible'])) {
                if(is_numeric($a['hck_active']??null)) $hck_workload_total+=(int)$a['hck_active'];
                else { $hck_workload_unavailable++; $agent_workload_unavailable=true; }
                $hck_capacity_total+=max(0,(int)($a['hck_capacity']??0));
                $hck_spare_capacity+=max(0,(int)($a['hck_capacity_remaining']??0));
                $hck_near = ($a['hck_routing_state']??'')==='near_capacity';
            }
            if($hc_near||$hck_near) $near_capacity++;
            if(($a['routing_state']??'')==='at_capacity') $at_capacity++;
            if(($a['routing_state']??'')==='cooldown') $cooldown_agents++;
            if(empty($a['online'])) $offline_agents++;
            if($agent_workload_unavailable) $workload_unavailable++;
        }
        $workload=$hc_workload_total+$hck_workload_total;
        $capacity_total=$hc_capacity_total+$hck_capacity_total;
        $spare_capacity=$hc_spare_capacity+$hck_spare_capacity;
        $capacity_mismatch_agents=0; // independent product limits are not a mirror mismatch.
        $now=current_time('mysql');
        $hc_oldest_wait=null;
        if(self::table_exists($ht)) {
            $hc_oldest_wait=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(GREATEST(0,TIMESTAMPDIFF(SECOND,MIN(COALESCE(queue_started_at,created_at)),%s)),0)
                 FROM {$ht} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent')",$now
            ));
        }
        $hck_oldest_wait=null;
        if(self::table_exists($tt)) {
            $hck_oldest_wait=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(GREATEST(0,TIMESTAMPDIFF(SECOND,MIN(created_at),%s)),0)
                 FROM {$tt} WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)
                   AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')",$now
            ));
        }
        return array(
            'queue_total'=>$hc_queue_total+$hck_queue_total, 'hc_queue_total'=>$hc_queue_total, 'hck_queue_total'=>$hck_queue_total,
            'unassigned'=>$hu+$tu, 'active'=>$ha+$ta, 'waiting_customer'=>$hw+$tw, 'overdue'=>$overdue,
            'online_agents'=>$online, 'assignable_agents'=>$ready, 'agent_count'=>count($agents),
            'hc_unassigned'=>$hu, 'hck_unassigned'=>$tu, 'hc_active'=>$ha, 'hck_active'=>$ta, 'hc_waiting'=>$hw, 'hck_waiting'=>$tw,
            'hc_active_workload'=>$hc_workload_total, 'hck_active_workload'=>$hck_workload_total,
            'hc_capacity_total'=>$hc_capacity_total, 'hck_capacity_total'=>$hck_capacity_total,
            'hc_spare_capacity_slots'=>$hc_spare_capacity, 'hck_spare_capacity_slots'=>$hck_spare_capacity,
            'hc_capacity_utilisation'=>$hc_capacity_total>0?min(100,(int)round(($hc_workload_total/$hc_capacity_total)*100)):null,
            'hck_capacity_utilisation'=>$hck_capacity_total>0?min(100,(int)round(($hck_workload_total/$hck_capacity_total)*100)):null,
            // Retained aggregate-only fields for older admin integrations; these are not admission limits.
            'combined_workload'=>$workload, 'capacity_total'=>$capacity_total, 'spare_capacity_slots'=>$spare_capacity,
            'capacity_utilisation'=>$capacity_total>0?min(100,(int)round(($workload/$capacity_total)*100)):null,
            'completed'=>$tickets['completed']['total'], 'unassigned_actionable'=>$hu_actionable+$tu,
            'active_ai_chats'=>(int)$active_ai_chats, 'waiting_escalations'=>$hc_waiting_escalations,
            'near_capacity_agents'=>$near_capacity, 'at_capacity_agents'=>$at_capacity,
            'cooldown_agents'=>$cooldown_agents, 'offline_agents'=>$offline_agents,
            'workload_unavailable_agents'=>$workload_unavailable,
            'hc_workload_unavailable_agents'=>$hc_workload_unavailable, 'hck_workload_unavailable_agents'=>$hck_workload_unavailable,
            'forced_logout_agents'=>$forced_logout_agents, 'heartbeat_stale_agents'=>$heartbeat_stale_agents,
            'heartbeat_missing_agents'=>$heartbeat_missing_agents, 'capacity_mismatch_agents'=>$capacity_mismatch_agents,
            'hc_assignable_agents'=>$hc_ready, 'hck_assignable_agents'=>$hck_ready,
            'hc_eligible_agents'=>$hc_eligible, 'hck_eligible_agents'=>$hck_eligible,
            'hc_auto_assign_enabled'=>!empty($auto_settings['helpcenter']), 'hck_auto_assign_enabled'=>!empty($auto_settings['hck']),
            'hc_unassigned_actionable'=>$hu_actionable, 'hc_oldest_wait_seconds'=>$hc_oldest_wait,
            'hck_unassigned_actionable'=>$tu, 'hck_oldest_wait_seconds'=>$hck_oldest_wait
        );
        }
    private static function queue_readiness_assessment($product, $agents, $auto_enabled) {
        $prefix = $product === 'hck' ? 'hck' : 'hc';
        $label = $product === 'hck' ? 'HCK' : 'HelpCenter';
        $eligible_key = $prefix . '_eligible';
        $ready_key = $prefix . '_can_receive';
        $state_key = $prefix . '_routing_state';
        $eligible = array_values(array_filter((array) $agents, function($agent) use ($eligible_key) {
            return !empty($agent[$eligible_key]);
        }));

        if (!$auto_enabled) {
            return array(
                'code' => 'manual_assignment',
                'label' => 'Automatic assignment is off',
                'reason' => 'Automatic assignment is disabled for ' . $label . '. New actionable records stay in its manual queue.',
                'eligible_agents' => count($eligible),
                'ready_agents' => 0,
                'blockers' => array(),
            );
        }
        if (!$eligible) {
            return array(
                'code' => 'no_eligible_agents',
                'label' => 'No eligible agents',
                'reason' => 'No WordPress account currently matches the ' . $label . ' dispatcher eligibility rules.',
                'eligible_agents' => 0,
                'ready_agents' => 0,
                'blockers' => array(),
            );
        }

        $ready = array_values(array_filter($eligible, function($agent) use ($ready_key) {
            return !empty($agent[$ready_key]);
        }));
        if ($ready) {
            return array(
                'code' => 'ready_candidates',
                'label' => 'Eligible agent capacity is available',
                'reason' => count($ready) . ' eligible agent(s) currently have product-specific capacity available. A ticket still waiting may be between dispatcher passes, in a concurrent assignment race, or have encountered a conditional write failure. This read-only snapshot cannot prove which occurred.',
                'eligible_agents' => count($eligible),
                'ready_agents' => count($ready),
                'blockers' => array(),
            );
        }

        $definitions = array(
            'forced_logout' => array('label' => 'Forced logout', 'reason' => 'Supervisor-forced logout requires the agent to sign in again.'),
            'offline' => array('label' => 'Manually offline', 'reason' => 'The agent has set availability to Offline.'),
            'heartbeat_stale' => array('label' => 'Stale heartbeat', 'reason' => 'The agent workspace has not refreshed presence inside the 35-second window.'),
            'heartbeat_missing' => array('label' => 'Missing heartbeat', 'reason' => 'No agent-workspace heartbeat is recorded.'),
            'cooldown' => array('label' => 'Cooldown', 'reason' => 'The agent is still inside the team post-conversation cooldown.'),
            'at_capacity' => array('label' => 'At capacity', 'reason' => 'The agent has no free capacity in this product queue.'),
            'workload_unavailable' => array('label' => 'Workload unverified', 'reason' => 'This product workload could not be verified, so assignment is held safely.'),
            'no_enabled_queue' => array('label' => 'No enabled queue', 'reason' => 'No enabled assignment queue can accept this agent.'),
        );
        $counts = array();
        foreach ($eligible as $agent) {
            $state = sanitize_key((string) ($agent[$state_key] ?? 'unknown'));
            if (!isset($definitions[$state])) $state = 'offline';
            $counts[$state] = (int) ($counts[$state] ?? 0) + 1;
        }
        $blockers = array();
        foreach ($definitions as $state => $definition) {
            if (empty($counts[$state])) continue;
            $blockers[] = array(
                'code' => $state,
                'label' => $definition['label'],
                'count' => (int) $counts[$state],
                'reason' => $definition['reason'],
            );
        }
        $summary = array_map(function($blocker) {
            return $blocker['count'] . ' ' . $blocker['label'];
        }, $blockers);
        return array(
            'code' => 'no_ready_agents',
            'label' => 'No eligible agent can receive work',
            'reason' => $summary
                ? implode(' · ', $summary) . '.'
                : 'Eligible agents exist, but none currently passes the queue readiness checks.',
            'eligible_agents' => count($eligible),
            'ready_agents' => 0,
            'blockers' => $blockers,
        );
    }

    /**
     * Read-only queue diagnostics. Queue selection order is copied from the
     * corresponding dispatcher, but this method never calls either dispatcher.
     */
    private static function dispatch_diagnostics($agents, $auto_settings) {
        global $wpdb;
        $now = current_time('mysql');
        $sample_limit = 12;
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $aging_interval = function_exists('hck_get_support_queue_aging_interval_minutes')
            ? hck_get_support_queue_aging_interval_minutes()
            : 0;

        $build_queue = function($product) use ($wpdb, $now, $sample_limit, $agents, $auto_settings, $aging_interval, $hc_table, $hck_table) {
            $is_hck = $product === 'hck';
            $label = $is_hck ? 'HCK' : 'HelpCenter';
            $table = $is_hck ? $hck_table : $hc_table;
            $queue = array(
                'product' => $product,
                'label' => $label,
                'table_available' => self::table_exists($table),
                'total' => 0,
                'oldest_wait_seconds' => 0,
                'sample_limit' => $sample_limit,
                'sampled_count' => 0,
                'assessment' => self::queue_readiness_assessment($product, $agents, !empty($auto_settings[$product === 'hck' ? 'hck' : 'helpcenter'])),
                'tickets' => array(),
                'last_dispatch' => null,
                'dispatch_history' => array(),
                'trace_note' => $is_hck ? 'No HCK dispatch history has been recorded yet.' : '',
            );
            if (!$queue['table_available']) {
                $queue['status'] = 'table_unavailable';
                $queue['message'] = 'The ' . $label . ' queue table is not available.';
                return $queue;
            }

            if ($is_hck) {
                $where = "(agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)
                          AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')";
                $aggregate = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) AS queue_total,
                            COALESCE(GREATEST(0,TIMESTAMPDIFF(SECOND,MIN(created_at),%s)),0) AS oldest_wait_seconds
                     FROM {$table} WHERE {$where}",
                    $now
                ), ARRAY_A);
                if (!is_array($aggregate)) {
                    $queue['status'] = 'query_error';
                    $queue['message'] = 'HCK queue state could not be read. Check the WordPress database error log.';
                    return $queue;
                }
                $queue['total'] = max(0, (int) $aggregate['queue_total']);
                $queue['oldest_wait_seconds'] = max(0, (int) $aggregate['oldest_wait_seconds']);
                $priority_order = function_exists('hck_get_support_queue_priority_order_sql')
                    ? hck_get_support_queue_priority_order_sql('created_at')
                    : "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC, created_at ASC";
                $query = "SELECT id,ticket_number,subject,priority,status,created_at,
                                 GREATEST(0,TIMESTAMPDIFF(SECOND,created_at,%s)) AS wait_seconds
                          FROM {$table} WHERE {$where}
                          ORDER BY {$priority_order},id ASC LIMIT {$sample_limit}";
                $args = $aging_interval > 0 ? array($now, $now) : array($now);
                $rows = $wpdb->get_results($wpdb->prepare($query, $args), ARRAY_A);
            } else {
                $where = "assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')";
                $aggregate = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) AS queue_total,
                            COALESCE(GREATEST(0,TIMESTAMPDIFF(SECOND,MIN(COALESCE(queue_started_at,created_at)),%s)),0) AS oldest_wait_seconds
                     FROM {$table} WHERE {$where}",
                    $now
                ), ARRAY_A);
                if (!is_array($aggregate)) {
                    $queue['status'] = 'query_error';
                    $queue['message'] = 'HelpCenter queue state could not be read. Check the WordPress database error log.';
                    return $queue;
                }
                $queue['total'] = max(0, (int) $aggregate['queue_total']);
                $queue['oldest_wait_seconds'] = max(0, (int) $aggregate['oldest_wait_seconds']);
                $queue_clock = $aging_interval > 0 ? 'COALESCE(queue_started_at,created_at)' : 'created_at';
                $priority_order = function_exists('hck_get_support_queue_priority_order_sql')
                    ? hck_get_support_queue_priority_order_sql($queue_clock)
                    : "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC, {$queue_clock} ASC";
                $query = "SELECT id,ai_title,issue,priority,status,created_at,queue_started_at,
                                 GREATEST(0,TIMESTAMPDIFF(SECOND,COALESCE(queue_started_at,created_at),%s)) AS wait_seconds
                          FROM {$table} WHERE {$where}
                          ORDER BY {$priority_order},id ASC LIMIT {$sample_limit}";
                $args = $aging_interval > 0 ? array($now, $now) : array($now);
                $rows = $wpdb->get_results($wpdb->prepare($query, $args), ARRAY_A);
            }

            if (!is_array($rows)) {
                $queue['status'] = 'query_error';
                $queue['message'] = $label . ' queue ticket sample could not be read. Check the WordPress database error log.';
                return $queue;
            }
            $queue['status'] = $queue['total'] > 0 ? 'waiting' : 'clear';
            $queue['sampled_count'] = count($rows);
            foreach ($rows as $index => $row) {
                $id = absint($row['id'] ?? 0);
                if (!$id) continue;
                if ($is_hck) {
                    $number = (string) ($row['ticket_number'] ?? '');
                    if ($number === '') $number = 'HCK-' . $id;
                    $subject = (string) ($row['subject'] ?? '');
                    $url = home_url('/ticket/admin/view/' . $id . '/');
                } else {
                    $number = 'HC-' . $id;
                    $subject = (string) ($row['ai_title'] ?? '');
                    if ($subject === '') $subject = wp_trim_words((string) ($row['issue'] ?? ''), 12, '…');
                    $url = home_url('/support-agent/?tab=assigned&ticket=' . $id);
                }
                $queue['tickets'][] = array(
                    'id' => $id,
                    'number' => $number,
                    'subject' => $subject !== '' ? $subject : 'Support request',
                    'status' => sanitize_key((string) ($row['status'] ?? '')),
                    'priority' => sanitize_key((string) ($row['priority'] ?? 'normal')),
                    'position' => $index + 1,
                    'wait_seconds' => max(0, (int) ($row['wait_seconds'] ?? 0)),
                    'url' => $url,
                );
            }

            if ($is_hck && function_exists('hck_get_dispatch_history')) {
                $history = hck_get_dispatch_history(8);
                $queue['dispatch_history'] = is_array($history) ? $history : array();
                if (!empty($queue['dispatch_history'][0])) {
                    $last = $queue['dispatch_history'][0];
                    $queue['last_dispatch'] = array(
                        'checked_at' => sanitize_text_field((string) ($last['finished_at'] ?? $last['started_at'] ?? '')),
                        'status' => sanitize_key((string) ($last['outcome'] ?? 'unknown')),
                        'waiting_unassigned' => max(0, (int) ($last['queue_after'] ?? 0)),
                        'assigned_this_run' => max(0, (int) ($last['assigned_count'] ?? 0)),
                        'trigger_name' => sanitize_key((string) ($last['trigger_name'] ?? 'event')),
                    );
                    $queue['trace_note'] = 'HCK dispatch history is stored in MySQL; showing the latest ' . count($queue['dispatch_history']) . ' runs.';
                }
            }

            if (!$is_hck) {
                $last = get_option('hc_ai_support_last_dispatch', array());
                if (is_array($last) && !empty($last['checked_at'])) {
                    $queue['last_dispatch'] = array(
                        'checked_at' => sanitize_text_field((string) $last['checked_at']),
                        'status' => sanitize_key((string) ($last['status'] ?? 'unknown')),
                        'waiting_unassigned' => max(0, (int) ($last['waiting_unassigned'] ?? 0)),
                        'assigned_this_run' => max(0, (int) ($last['assigned_this_run'] ?? 0)),
                    );
                }
            }
            return $queue;
        };

        return array(
            'generated_at' => $now,
            'read_only' => true,
            'queues' => array(
                $build_queue('helpcenter'),
                $build_queue('hck'),
            ),
        );
    }

    public static function snapshot_ajax() {
        self::guard(); $days=absint($_POST['range']??30); if(!in_array($days,array(7,30,90),true))$days=30;
        $auto_settings=self::auto_assignment_settings();
        $agents=self::agents($auto_settings); $tickets=self::tickets($days); $chatbot_sessions=self::chatbot_sessions(); $sla_breaches=self::sla_breaches();
        $dispatch_diagnostics=self::dispatch_diagnostics($agents,$auto_settings);
        wp_send_json_success(array('summary'=>self::summary($tickets,$agents,count($chatbot_sessions),$auto_settings),'charts'=>self::chart_data($days),'agents'=>$agents,'tickets'=>$tickets,
            'dispatch_diagnostics'=>$dispatch_diagnostics,
            'chatbot_sessions'=>$chatbot_sessions,'sla_breaches'=>$sla_breaches,
            'source_health'=>self::source_health(),
            'settings'=>array(
                // Keep the prior response field for integrations; expose the normalized selector separately.
                'assignment_strategy'=>class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload'):'least_workload',
                'routing_strategy'=>function_exists('hck_get_support_routing_strategy')
                    ? hck_get_support_routing_strategy()
                    : (class_exists('HC_Core') && in_array((string)HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload'), array('capacity_balanced','capacity_performance'), true) ? (string)HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload') : 'lowest_count'),
                'queue_aging_enabled'=>class_exists('HC_Core') ? (string) HC_Core::get_setting('hc_ai_support_queue_aging_enabled','0') === '1' : false,
                'queue_aging_interval_minutes'=>class_exists('HC_Core') ? max(1,min(1440,absint(HC_Core::get_setting('hc_ai_support_queue_aging_interval_minutes','30')) ?: 30)) : 30,
                'cooldown_minutes'=>class_exists('HC_Core')?absint(HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7')):7,
                'handoff_timeout_minutes'=>class_exists('HC_Core')?max(1,min(60,absint(HC_Core::get_setting('hc_ai_support_handoff_timeout_minutes','5'))?:5)):5,
                'default_workload_capacity'=>class_exists('HC_Core')?max(1,min(500,absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity','1'))?:1)):1,
                'helpcenter_auto_assign'=>!empty($auto_settings['helpcenter']),
                'hck_auto_assign'=>!empty($auto_settings['hck']),
                'agent_ids'=>class_exists('HC_Core')?(string)HC_Core::get_setting('hc_ai_support_agent_ids',''):''
            ),
            'generated_at'=>current_time('mysql')));
    }
    public static function save_capacity_ajax() {
        self::guard(); $id=absint($_POST['agent_id']??0); $capacity=absint($_POST['capacity']??0); $u=$id?get_userdata($id):false;
        $eligible=$u&&(user_can($id,'manage_options')||user_can($id,'hc_agent_portal_access')||user_can($id,'hc_manage_ai_escalations')||user_can($id,'hck_reply_tickets')||in_array('hc_support_agent',(array)$u->roles,true));
        if(!$eligible||$capacity<1||$capacity>500)wp_send_json_error(array('message'=>'Choose a valid support agent and a capacity from 1 to 500.'),400);
        if(!function_exists('hck_sync_agent_helpcenter_capacity')||!hck_sync_agent_helpcenter_capacity($id,$capacity))wp_send_json_error(array('message'=>'The HelpCenter conversation capacity could not be saved.'),500);
        wp_send_json_success(array('message'=>'HelpCenter conversation capacity saved.','capacity'=>$capacity));
    }
    public static function save_quick_replies_ajax() {
        self::guard();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Site administrator access is required to edit quick replies.'), 403);
        }
        $raw = isset($_POST['templates']) ? wp_unslash($_POST['templates']) : '';
        $templates = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($templates) || count($templates) > 40) {
            wp_send_json_error(array('message' => 'Provide no more than 40 quick reply messages.'), 400);
        }
        $clean = array();
        foreach (array_slice($templates, 0, 40) as $template) {
            $message = is_string($template)
                ? sanitize_textarea_field($template)
                : (is_array($template) ? sanitize_textarea_field($template['message'] ?? '') : '');
            if ($message === '') continue;
            if (strlen($message) > 4000) {
                wp_send_json_error(array('message' => 'Each reply must be 4,000 characters or fewer.'), 400);
            }
            $clean[] = array('message' => $message);
        }
        update_option('hc_agent_quick_replies', $clean, false);
        $saved = get_option('hc_agent_quick_replies', null);
        if (!is_array($saved) || $saved !== $clean) {
            wp_send_json_error(array('message' => 'The quick replies could not be verified after saving.'), 500);
        }
        wp_send_json_success(array('message' => 'Quick replies saved.', 'count' => count($clean)));
    }

    public static function save_assignment_ajax() {
        self::guard();
        global $wpdb;
        $strategy = sanitize_key(wp_unslash($_POST['strategy'] ?? 'lowest_count'));
        $queue_aging_enabled = isset($_POST['queue_aging_enabled']) ? (string) wp_unslash($_POST['queue_aging_enabled']) : '';
        $queue_aging_interval = absint($_POST['queue_aging_interval_minutes'] ?? 30);
        $cooldown = absint($_POST['cooldown'] ?? 7);
        $handoff_timeout = absint($_POST['handoff_timeout_minutes'] ?? 5);
        $default_capacity = absint($_POST['default_workload_capacity'] ?? 1);
        $hc_auto = isset($_POST['helpcenter_auto_assign']) ? (string) wp_unslash($_POST['helpcenter_auto_assign']) : '';
        $hck_auto = isset($_POST['hck_auto_assign']) ? (string) wp_unslash($_POST['hck_auto_assign']) : '';
        if (!in_array($strategy, array('capacity_balanced','capacity_performance','lowest_count'), true)
            || !in_array($queue_aging_enabled, array('0','1'), true) || $queue_aging_interval < 1 || $queue_aging_interval > 1440
            || $cooldown > 240 || $handoff_timeout < 1 || $handoff_timeout > 60
            || $default_capacity < 1 || $default_capacity > 500
            || !in_array($hc_auto, array('0','1'), true)
            || !in_array($hck_auto, array('0','1'), true)) {
            wp_send_json_error(array('message'=>'Choose a valid agent distribution strategy, a queue-aging interval from 1 to 1440 minutes, a cooldown from 0 to 240 minutes, a handoff wait from 1 to 60 minutes and a default capacity from 1 to 500.'),400);
        }
        if (!class_exists('HC_Core') || !function_exists('hck_update_setting')) {
            wp_send_json_error(array('message'=>'Support settings are unavailable.'),503);
        }

        $hc_table = $wpdb->prefix . 'hc_settings';
        $hck_table = $wpdb->prefix . 'hck_ticket_settings';
        if (!self::table_exists($hc_table) || !self::table_exists($hck_table)) {
            wp_send_json_error(array('message'=>'The HelpCenter and HCK settings stores must both be available before saving assignment policies.'),503);
        }        $hc_engine = self::table_engine($hc_table);
        $hck_engine = self::table_engine($hck_table);
        if ($hc_engine !== 'innodb' || $hck_engine !== 'innodb') {
            error_log('[Support Operations] Assignment policy save requires InnoDB settings tables. HelpCenter engine=' . ($hc_engine !== '' ? $hc_engine : 'unknown') . '; HCK engine=' . ($hck_engine !== '' ? $hck_engine : 'unknown'));
            wp_send_json_error(array('message'=>'Both HelpCenter and HCK settings tables must use InnoDB for a safe all-or-nothing save. No settings were changed. Check the database table engines before retrying.'),503);
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            error_log('[Support Operations] Could not start the assignment policy transaction: ' . $wpdb->last_error);
            wp_send_json_error(array('message'=>'The assignment policy save could not start a database transaction. No settings were changed.'),503);
        }
        HC_Core::update_setting('hc_ai_support_assignment_strategy',$strategy);
        HC_Core::update_setting('hc_ai_support_queue_aging_enabled',$queue_aging_enabled);
        HC_Core::update_setting('hc_ai_support_queue_aging_interval_minutes',(string)$queue_aging_interval);
        HC_Core::update_setting('hc_ai_support_assignment_interval_minutes',(string)$cooldown);
        HC_Core::update_setting('hc_ai_support_handoff_timeout_minutes',(string)$handoff_timeout);
        HC_Core::update_setting('hc_ai_support_default_workload_capacity',(string)$default_capacity);
        HC_Core::update_setting('hc_ai_support_auto_assign_enabled',$hc_auto);
        $hck_updated = hck_update_setting('hck_auto_assign_enabled',$hck_auto);

        $hc_strategy_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_assignment_strategy'
        ));
        $hc_queue_aging_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_queue_aging_enabled'
        ));
        $hc_queue_interval_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_queue_aging_interval_minutes'
        ));
        $hc_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_auto_assign_enabled'
        ));
        $hc_timeout_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_handoff_timeout_minutes'
        ));
        $hc_cooldown_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_assignment_interval_minutes'
        ));
        $hc_capacity_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hc_table} WHERE setting_key=%s LIMIT 1",
            'hc_ai_support_default_workload_capacity'
        ));
        $hck_verify = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$hck_table} WHERE setting_key=%s LIMIT 1",
            'hck_auto_assign_enabled'
        ));
        if (!$hck_updated || $hc_strategy_verify !== $strategy || $hc_queue_aging_verify !== $queue_aging_enabled
            || $hc_queue_interval_verify !== (string)$queue_aging_interval
            || $hc_verify !== $hc_auto || $hck_verify !== $hck_auto
            || $hc_timeout_verify !== (string)$handoff_timeout
            || $hc_cooldown_verify !== (string)$cooldown
            || $hc_capacity_verify !== (string)$default_capacity) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The assignment policies could not be verified. No policy change was accepted; retry after checking the database connection.'),500);
        }
        if ($wpdb->query('COMMIT') === false) {
            error_log('[Support Operations] Could not confirm the assignment policy transaction commit: ' . $wpdb->last_error);
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The assignment policy save could not be confirmed by the database. Reload the page and verify the saved values before retrying.'),500);
        }
        wp_send_json_success(array(
            'message'=>'HelpCenter and HCK assignment policies saved independently.',
            'routing_strategy'=>$strategy,
            'queue_aging_enabled'=>$queue_aging_enabled === '1',
            'queue_aging_interval_minutes'=>$queue_aging_interval,
            'helpcenter_auto_assign'=>$hc_auto === '1',
            'hck_auto_assign'=>$hck_auto === '1',
            'cooldown_minutes'=>$cooldown,
            'handoff_timeout_minutes'=>$handoff_timeout,
            'default_workload_capacity'=>$default_capacity
        ));
    }
}
