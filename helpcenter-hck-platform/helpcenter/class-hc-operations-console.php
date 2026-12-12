<?php
/** Unified Support Command Center data and supervisor actions. */
if (!defined('ABSPATH')) exit;

final class HC_Operations_Console {
    public static function register() {
        add_action('wp_ajax_hc_ops_snapshot', array(__CLASS__,'snapshot_ajax'));
        add_action('wp_ajax_hc_ops_save_capacity', array(__CLASS__,'save_capacity_ajax'));
        add_action('wp_ajax_hc_ops_save_assignment', array(__CLASS__,'save_assignment_ajax'));
        add_action('wp_ajax_hc_ops_history_search', array(__CLASS__,'history_search_ajax'));
        add_action('wp_ajax_hc_ops_history_detail', array(__CLASS__,'history_detail_ajax'));
        add_action('wp_ajax_hc_ops_save_agent_email_templates', array(__CLASS__,'save_agent_email_templates_ajax'));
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
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table))) === $table;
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
        $ids=array();
        $raw=class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_agent_ids',''):'';
        $ids=array_merge($ids,array_map('absint',preg_split('/[,;\\s]+/',(string)$raw)));
        foreach(array('administrator','shop_manager','hc_support_agent') as $role)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('role'=>$role,'fields'=>'ID','number'=>500))));
        foreach(array('hc_agent_portal_access','hc_manage_ai_escalations','hck_reply_tickets') as $cap)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('capability'=>$cap,'fields'=>'ID','number'=>500))));
        return array_values(array_unique(array_filter($ids)));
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
            $resolved_at = 'COALESCE(closed_at,archived_at,last_activity,created_at)';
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
            $resolved_at = 'COALESCE(resolved_at,closed_at,updated_at)';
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
     * Read product auto-assignment settings once for the supervisor snapshot.
     * These values are diagnostic only; the original dispatchers remain authoritative.
     */
    private static function auto_assignment_settings() {
        return array(
            'helpcenter' => class_exists('HC_Core')
                ? (string) HC_Core::get_setting('hc_ai_support_auto_assign_enabled', function_exists('hc_platform_auto_assignment_default') ? hc_platform_auto_assignment_default('helpcenter') : '0') === '1'
                : false,
            'hck' => function_exists('hck_get_setting')
                ? (string) hck_get_setting('hck_auto_assign_enabled', function_exists('hc_platform_auto_assignment_default') ? hc_platform_auto_assignment_default('hck') : '0') === '1'
                : true,
        );
    }

    /**
     * Explain whether a named product's own dispatcher can accept another ticket.
     * Product eligibility and automatic-assignment policy remain independent;
     * active-work capacity is the one shared HelpCenter + HCK limit.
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
            $reason = 'The shared HelpCenter + HCK workload could not be verified; assignments are held safely.';
        } elseif ($cooldown) {
            $state = 'cooldown';
            $reason = 'The shared post-conversation cooldown is still active.';
        } elseif ($load >= $capacity) {
            $state = 'at_capacity';
            $reason = 'All shared active-work slots are occupied.';
        } elseif (($load / max(1, $capacity)) >= 0.8) {
            $state = 'near_capacity';
            $reason = 'The agent is near the shared workload limit but can still receive work.';
        } else {
            $state = 'ready';
            $remaining = max(0, (int) $capacity - (int) $load);
            $reason = $remaining . ' spare shared slot' . ($remaining === 1 ? '' : 's') . ' available.';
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

        // Match hck_get_online_support_agents(), including capability-only users.
        $hck_ids = array_map('absint', preg_split('/[,;\\s]+/', (string) $hc_raw));
        foreach (array('administrator', 'shop_manager', 'hc_support_agent') as $role) {
            $hck_ids = array_merge($hck_ids, array_map('absint', (array) get_users(array('role' => $role, 'fields' => 'ID', 'number' => 500))));
        }
        foreach (array('hck_reply_tickets', 'hc_manage_ai_escalations', 'hc_agent_portal_access') as $cap) {
            $hck_ids = array_merge($hck_ids, array_map('absint', (array) get_users(array('capability' => $cap, 'fields' => 'ID', 'number' => 500))));
        }
        $hck_ids = array_values(array_unique(array_filter($hck_ids)));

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
        $followup_counts = array();
        $followup_table = $wpdb->prefix . 'hck_hc_links';
        if (self::table_exists($followup_table)) {
            $followup_since = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (30 * DAY_IN_SECONDS));
            $followup_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT converted_by,COUNT(*) AS followups FROM {$followup_table} WHERE converted_by>0 AND created_at >= %s GROUP BY converted_by",
                $followup_since
            ), ARRAY_A);
            foreach ((array)$followup_rows as $followup_row) {
                $followup_counts[(int)$followup_row['converted_by']] = (int)$followup_row['followups'];
            }
        }
        $out = array();
        $wait_metrics = array();
        $wait_now = current_time('mysql');
        $merge_wait_metrics = static function($rows) use (&$wait_metrics) {
            foreach ((array)$rows as $metric) {
                $agent_id = (int)($metric['agent_id'] ?? 0);
                if (!$agent_id) continue;
                if (!isset($wait_metrics[$agent_id])) {
                    $wait_metrics[$agent_id] = array(
                        'customer_waiting_count'=>0,'agent_waiting_count'=>0,
                        'longest_customer_wait_seconds'=>0,'longest_agent_wait_seconds'=>0
                    );
                }
                foreach (array('customer_waiting_count','agent_waiting_count') as $key) {
                    $wait_metrics[$agent_id][$key] += max(0,(int)($metric[$key] ?? 0));
                }
                foreach (array('longest_customer_wait_seconds','longest_agent_wait_seconds') as $key) {
                    $wait_metrics[$agent_id][$key] = max($wait_metrics[$agent_id][$key],max(0,(int)($metric[$key] ?? 0)));
                }
            }
        };
        if (self::table_exists($hc_table = $wpdb->prefix . 'hc_ai_escalations') && self::table_exists($wpdb->prefix . 'hc_ai_escalation_messages')) {
            $hc_msg = $wpdb->prefix . 'hc_ai_escalation_messages';
            $hc_wait_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.assigned_agent_id AS agent_id,
                        SUM(CASE WHEN lm.sender_type IN ('visitor','customer') THEN 1 ELSE 0 END) AS customer_waiting_count,
                        SUM(CASE WHEN lm.sender_type='agent' THEN 1 ELSE 0 END) AS agent_waiting_count,
                        MAX(CASE WHEN lm.sender_type IN ('visitor','customer') THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lm.created_at,%s)) ELSE 0 END) AS longest_customer_wait_seconds,
                        MAX(CASE WHEN lm.sender_type='agent' THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lm.created_at,%s)) ELSE 0 END) AS longest_agent_wait_seconds
                 FROM {$hc_table} t
                 LEFT JOIN (
                    SELECT m.ticket_id,m.sender_type,m.created_at
                    FROM {$hc_msg} m
                    INNER JOIN (
                        SELECT ticket_id,MAX(id) AS latest_id
                        FROM {$hc_msg}
                        WHERE sender_type IN ('visitor','customer','agent')
                        GROUP BY ticket_id
                    ) latest ON latest.latest_id=m.id
                 ) lm ON lm.ticket_id=t.id
                 WHERE t.assigned_agent_id>0 AND t.status IN ('active','waiting_agent','waiting_customer')
                 GROUP BY t.assigned_agent_id",
                $wait_now,$wait_now
            ), ARRAY_A);
            $merge_wait_metrics($hc_wait_rows);
        }
        $hck_wait_table = $wpdb->prefix . 'hck_tickets';
        $hck_wait_messages = $wpdb->prefix . 'hck_ticket_messages';
        if (self::table_exists($hck_wait_table) && self::table_exists($hck_wait_messages)) {
            $hck_wait_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0)) AS agent_id,
                        SUM(CASE WHEN lm.is_admin=0 THEN 1 ELSE 0 END) AS customer_waiting_count,
                        SUM(CASE WHEN lm.is_admin=1 THEN 1 ELSE 0 END) AS agent_waiting_count,
                        MAX(CASE WHEN lm.is_admin=0 THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lm.created_at,%s)) ELSE 0 END) AS longest_customer_wait_seconds,
                        MAX(CASE WHEN lm.is_admin=1 THEN GREATEST(0,TIMESTAMPDIFF(SECOND,lm.created_at,%s)) ELSE 0 END) AS longest_agent_wait_seconds
                 FROM {$hck_wait_table} t
                 LEFT JOIN (
                    SELECT m.ticket_id,m.is_admin,m.created_at
                    FROM {$hck_wait_messages} m
                    INNER JOIN (
                        SELECT ticket_id,MAX(id) AS latest_id
                        FROM {$hck_wait_messages}
                        WHERE is_internal=0
                        GROUP BY ticket_id
                    ) latest ON latest.latest_id=m.id
                 ) lm ON lm.ticket_id=t.id
                 WHERE COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))>0
                   AND (t.merged_into IS NULL OR t.merged_into=0)
                   AND t.status IN ('open','in_progress','awaiting_reply')
                 GROUP BY COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0))",
                $wait_now,$wait_now
            ), ARRAY_A);
            $merge_wait_metrics($hck_wait_rows);
        }
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        $cutoff = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (30 * DAY_IN_SECONDS));
        $capacity_map = class_exists('HC_Core')
            ? json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true)
            : array();
        if (!is_array($capacity_map)) $capacity_map = array();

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

            // Never convert a missing workload helper or DB error sentinel into zero.
            $workload_verified = function_exists('hck_get_agent_workload_count') && function_exists('hck_get_agent_workload_capacity');
            $load = PHP_INT_MAX;
            $capacity = 1;
            if (function_exists('hck_get_agent_workload_capacity')) {
                try {
                    $capacity_value = hck_get_agent_workload_capacity($id);
                    if (is_numeric($capacity_value) && (int) $capacity_value >= 1) {
                        $capacity = max(1, min(500, (int) $capacity_value));
                    } else {
                        $workload_verified = false;
                    }
                } catch (Throwable $error) {
                    $workload_verified = false;
                }
            } else {
                $fallback_capacity = $capacity_map[(string) $id] ?? get_user_meta($id, 'hck_agent_capacity', true);
                $capacity = max(1, min(500, absint($fallback_capacity) ?: 1));
            }
            if (function_exists('hck_get_agent_workload_count')) {
                try {
                    $load_value = hck_get_agent_workload_count($id);
                    if (is_numeric($load_value) && (float) $load_value >= 0 && (float) $load_value < PHP_INT_MAX) {
                        $load = (int) $load_value;
                    } else {
                        $workload_verified = false;
                    }
                } catch (Throwable $error) {
                    $workload_verified = false;
                }
            }
            if (!$workload_verified) $load = PHP_INT_MAX;

            $map_has_capacity = array_key_exists((string) $id, $capacity_map);
            $legacy_value = get_user_meta($id, 'hck_agent_capacity', true);
            $legacy_capacity = ($legacy_value !== '' && $legacy_value !== null && is_numeric($legacy_value))
                ? max(1, min(500, (int) $legacy_value))
                : null;
            if ($map_has_capacity && $legacy_capacity !== null) {
                $shared_map_capacity = max(1, min(500, absint($capacity_map[(string) $id])));
                $capacity_mirror_status = $shared_map_capacity === $legacy_capacity ? 'synchronised' : 'mismatch';
            } elseif ($map_has_capacity) {
                $capacity_mirror_status = 'shared_map_only';
            } elseif ($legacy_capacity !== null) {
                $capacity_mirror_status = 'legacy_meta_only';
            } else {
                $capacity_mirror_status = 'default';
            }

            $hc_eligible = in_array($id, $hc_ids, true);
            $hck_eligible = in_array($id, $hck_ids, true);
            $eligible_for_any_product = $hc_eligible || $hck_eligible;
            $hc_readiness = self::product_readiness('helpcenter', !empty($auto_settings['helpcenter']), $hc_eligible, $online, $force_logged_out, $is_available, $heartbeat_status, $cooldown, $workload_verified, $load, $capacity);
            $hck_readiness = self::product_readiness('hck', !empty($auto_settings['hck']), $hck_eligible, $online, $force_logged_out, $is_available, $heartbeat_status, $cooldown, $workload_verified, $load, $capacity);
            $can_receive = !empty($hc_readiness['can_receive']) || !empty($hck_readiness['can_receive']);
            $capacity_remaining = ($can_receive && $workload_verified) ? max(0, (int) $capacity - (int) $load) : 0;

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
            } elseif (!$workload_verified) {
                $routing_state = 'workload_unavailable';
                $routing_reason = 'The shared HelpCenter + HCK workload could not be verified; assignments are held safely.';
            } elseif ($cooldown) {
                $routing_state = 'cooldown';
                $routing_reason = 'The shared post-conversation cooldown is still active.';
            } elseif ($load >= $capacity) {
                $routing_state = 'at_capacity';
                $routing_reason = 'All shared active-work slots are occupied.';
            } elseif (!$can_receive) {
                if (!$auto_settings['helpcenter'] && !$auto_settings['hck']) {
                    $routing_state = 'auto_assignment_disabled';
                    $routing_reason = 'Automatic assignment is disabled for both queues.';
                } else {
                    $routing_state = 'no_enabled_queue';
                    $routing_reason = 'This agent is not eligible for any queue that currently has automatic assignment enabled.';
                }
            } elseif (($load / max(1, $capacity)) >= 0.8) {
                $routing_state = 'near_capacity';
                $routing_reason = 'The agent is near the shared workload limit.';
            } else {
                $routing_state = 'ready';
                $routing_reason = $capacity_remaining . ' spare shared slot' . ($capacity_remaining === 1 ? '' : 's') . ' available.';
            }

            $session = $availability_sessions[$id] ?? array('available_seconds_today' => 0, 'current_available_seconds' => 0, 'available_since' => null);
            $trend = $resolution_trends[$id] ?? array('resolved_7d' => 0, 'resolved_previous_7d' => 0);
            $resolved = 0;
            $overdue = 0;
            $avg_response = null;
            $avg_resolution = null;
            if (self::table_exists($hc_table)) {
                $resolved += (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$hc_table} WHERE assigned_agent_id=%d AND status IN ('closed','archived') AND COALESCE(last_activity,created_at)>=%s",
                    $id, $cutoff
                ));
            }
            if (self::table_exists($hck_table)) {
                $resolved += (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$hck_table} WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d AND status IN ('resolved','closed') AND COALESCE(resolved_at,closed_at,updated_at)>=%s",
                    $id, $cutoff
                ));
                $now_sql = current_time('mysql');
                $overdue = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$hck_table} WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply') AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s) OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))",
                    $id, $now_sql, $now_sql
                ));
                if (self::table_exists($hck_messages)) {
                    $avg_response = $wpdb->get_var($wpdb->prepare(
                        "SELECT AVG(TIMESTAMPDIFF(SECOND,x.created_at,fr.first_reply_at))/60 FROM {$hck_table} x
                         INNER JOIN (SELECT ticket_id,MIN(created_at) AS first_reply_at FROM {$hck_messages} WHERE is_admin=1 AND is_internal=0 GROUP BY ticket_id) fr ON fr.ticket_id=x.id
                         WHERE COALESCE(NULLIF(x.agent_id,0),NULLIF(x.assigned_to,0))=%d AND x.created_at>=%s AND fr.first_reply_at>=x.created_at",
                        $id, $cutoff
                    ));
                }
                $avg_resolution = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(TIMESTAMPDIFF(SECOND,created_at,COALESCE(resolved_at,closed_at)))/60 FROM {$hck_table}
                     WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d
                       AND (merged_into IS NULL OR merged_into=0)
                       AND COALESCE(resolved_at,closed_at)>=%s
                       AND COALESCE(resolved_at,closed_at)>created_at",
                    $id, $cutoff
                ));
            }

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
                'active' => $workload_verified ? (int) $load : null,
                'workload_verified' => (bool) $workload_verified,
                'capacity' => (int) $capacity,
                'legacy_capacity' => $legacy_capacity,
                'capacity_mirror_status' => $capacity_mirror_status,
                'capacity_remaining' => $capacity_remaining,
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
                'followups_30d' => (int) ($followup_counts[$id] ?? 0),
                'customer_waiting_count' => (int) ($wait_metrics[$id]['customer_waiting_count'] ?? 0),
                'agent_waiting_count' => (int) ($wait_metrics[$id]['agent_waiting_count'] ?? 0),
                'longest_customer_wait_seconds' => (int) ($wait_metrics[$id]['longest_customer_wait_seconds'] ?? 0),
                'longest_agent_wait_seconds' => (int) ($wait_metrics[$id]['longest_agent_wait_seconds'] ?? 0),
                'resolved_7d' => (int) $trend['resolved_7d'],
                'resolved_previous_7d' => (int) $trend['resolved_previous_7d'],
                'overdue' => $overdue,
                'avg_response_minutes' => $avg_response !== null ? (float) $avg_response : null,
                'avg_resolution_minutes' => $avg_resolution !== null ? (float) $avg_resolution : null,
            );
        }
        return $out;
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
                    (SELECT m.sender_type FROM {$hc_messages} m WHERE m.ticket_id=t.id AND m.sender_type IN ('visitor','customer','agent') ORDER BY m.id DESC LIMIT 1) AS last_sender_type,
                    (SELECT m.created_at FROM {$hc_messages} m WHERE m.ticket_id=t.id AND m.sender_type IN ('visitor','customer','agent') ORDER BY m.id DESC LIMIT 1) AS last_message_at,
                    CASE WHEN (SELECT m.sender_type FROM {$hc_messages} m WHERE m.ticket_id=t.id AND m.sender_type IN ('visitor','customer','agent') ORDER BY m.id DESC LIMIT 1) IN ('visitor','customer','agent')
                         THEN GREATEST(0,TIMESTAMPDIFF(SECOND,(SELECT m.created_at FROM {$hc_messages} m WHERE m.ticket_id=t.id AND m.sender_type IN ('visitor','customer','agent') ORDER BY m.id DESC LIMIT 1),%s))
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
            $hck_message_table = $wpdb->prefix . 'hck_ticket_messages';
            $has_hck_messages = self::table_exists($hck_message_table);
            $last_sender_select = $has_hck_messages
                ? "(SELECT CASE WHEN hm.is_admin=1 THEN 'agent' ELSE 'customer' END FROM {$hck_message_table} hm WHERE hm.ticket_id=t.id AND hm.is_internal=0 ORDER BY hm.id DESC LIMIT 1) AS last_sender_type"
                : "'' AS last_sender_type";
            $last_message_select = $has_hck_messages
                ? "(SELECT hm.created_at FROM {$hck_message_table} hm WHERE hm.ticket_id=t.id AND hm.is_internal=0 ORDER BY hm.id DESC LIMIT 1) AS last_message_at"
                : "NULL AS last_message_at";
            $reply_wait_select = $has_hck_messages
                ? "GREATEST(0,TIMESTAMPDIFF(SECOND,(SELECT hm.created_at FROM {$hck_message_table} hm WHERE hm.ticket_id=t.id AND hm.is_internal=0 ORDER BY hm.id DESC LIMIT 1),%s)) AS reply_wait_seconds"
                : "0 AS reply_wait_seconds";
            $now_for_reply = current_time('mysql');
            $sql = "SELECT t.id,t.ticket_number,t.subject,t.customer_name,t.customer_email,t.priority,t.status,t.agent_id,t.assigned_to,t.created_at,t.updated_at,t.sla_first_response_due_at,t.sla_first_responded_at,t.sla_resolution_due_at,t.resolved_at,t.closed_at,
                    {$last_sender_select},{$last_message_select},{$reply_wait_select}
                    FROM {$tt} t WHERE (t.merged_into IS NULL OR t.merged_into=0) AND t.status IN ('open','in_progress','awaiting_reply','resolved','closed')
                    ORDER BY t.updated_at DESC,t.id DESC LIMIT 150";
            $rows=$wpdb->get_results($has_hck_messages ? $wpdb->prepare($sql,$now_for_reply) : $sql,ARRAY_A);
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
                    'last_sender_type'=>(string)($r['last_sender_type'] ?? ''),
                    'last_message_at'=>(string)($r['last_message_at'] ?? ''),
                    'reply_wait_seconds'=>(int)($r['reply_wait_seconds'] ?? 0),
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
        $message_table = $wpdb->prefix . 'hc_ai_messages';
        $has_messages = self::table_exists($message_table);
        $cutoff = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (10 * MINUTE_IN_SECONDS));
        $now = current_time('mysql');
        $message_fields = $has_messages
            ? ",(SELECT m.content FROM {$message_table} m WHERE m.conversation_id=c.id AND m.role='user' ORDER BY m.conversation_sequence DESC,m.id DESC LIMIT 1) AS last_user_message,
               (SELECT m.content FROM {$message_table} m WHERE m.conversation_id=c.id AND m.role='assistant' ORDER BY m.conversation_sequence DESC,m.id DESC LIMIT 1) AS last_assistant_message"
            : ",'' AS last_user_message,'' AS last_assistant_message";
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id,c.user_id,c.title,c.status,c.message_count,c.created_at,c.updated_at,
                    GREATEST(0,TIMESTAMPDIFF(SECOND,c.created_at,%s)) AS session_age_seconds,
                    GREATEST(0,TIMESTAMPDIFF(SECOND,c.updated_at,%s)) AS idle_seconds
                    {$message_fields}
             FROM {$table} c
             WHERE c.status='active' AND c.updated_at >= %s
             ORDER BY c.updated_at DESC,c.id DESC LIMIT 20",
            $now,$now,$cutoff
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
                'session_age_seconds' => (int) ($row['session_age_seconds'] ?? 0),
                'idle_seconds' => (int) ($row['idle_seconds'] ?? 0),
                'last_user_message' => wp_trim_words(wp_strip_all_tags((string) ($row['last_user_message'] ?? '')), 22, '…'),
                'last_assistant_message' => wp_trim_words(wp_strip_all_tags((string) ($row['last_assistant_message'] ?? '')), 22, '…'),
                'url' => home_url('/support-operations/#history'),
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
        $capacity_mismatch_agents=count(array_filter($agents,function($a){return ($a['capacity_mirror_status']??'')==='mismatch';}));
        $workload=0; $capacity_total=0; $spare_capacity=0;
        $near_capacity=0; $at_capacity=0; $cooldown_agents=0; $offline_agents=0; $workload_unavailable=0;
        foreach($agents as $a) {
            if(is_numeric($a['active'])) $workload+=(int)$a['active'];
            $capacity_total+=max(0,(int)($a['capacity']??0));
            $spare_capacity+=max(0,(int)($a['capacity_remaining']??0));
            if(($a['routing_state']??'')==='near_capacity') $near_capacity++;
            if(($a['routing_state']??'')==='at_capacity') $at_capacity++;
            if(($a['routing_state']??'')==='cooldown') $cooldown_agents++;
            if(empty($a['online'])) $offline_agents++;
            if(($a['routing_state']??'')==='workload_unavailable') $workload_unavailable++;
        }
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
        return array('queue_total'=>$hc_queue_total+$hck_queue_total,'hc_queue_total'=>$hc_queue_total,'hck_queue_total'=>$hck_queue_total,
            'unassigned'=>$hu+$tu,'active'=>$ha+$ta,'waiting_customer'=>$hw+$tw,'overdue'=>$overdue,'online_agents'=>$online,'assignable_agents'=>$ready,
            'agent_count'=>count($agents),'hc_unassigned'=>$hu,'hck_unassigned'=>$tu,'hc_active'=>$ha,'hck_active'=>$ta,'hc_waiting'=>$hw,'hck_waiting'=>$tw,
            'combined_workload'=>$workload,'completed'=>$tickets['completed']['total'],
            'unassigned_actionable'=>$hu_actionable+$tu,
            'active_ai_chats'=>(int)$active_ai_chats,'waiting_escalations'=>$hc_waiting_escalations,
            'capacity_total'=>$capacity_total,'spare_capacity_slots'=>$spare_capacity,
            'capacity_utilisation'=>$capacity_total>0?min(100,(int)round(($workload/$capacity_total)*100)):null,
            'near_capacity_agents'=>$near_capacity,'at_capacity_agents'=>$at_capacity,
            'cooldown_agents'=>$cooldown_agents,'offline_agents'=>$offline_agents,
            'workload_unavailable_agents'=>$workload_unavailable,
            'forced_logout_agents'=>$forced_logout_agents,
            'heartbeat_stale_agents'=>$heartbeat_stale_agents,
            'heartbeat_missing_agents'=>$heartbeat_missing_agents,
            'capacity_mismatch_agents'=>$capacity_mismatch_agents,
            'hc_assignable_agents'=>$hc_ready,'hck_assignable_agents'=>$hck_ready,
            'hc_eligible_agents'=>$hc_eligible,'hck_eligible_agents'=>$hck_eligible,
            'hc_auto_assign_enabled'=>!empty($auto_settings['helpcenter']),
            'hck_auto_assign_enabled'=>!empty($auto_settings['hck']),
            'hc_unassigned_actionable'=>$hu_actionable,'hc_oldest_wait_seconds'=>$hc_oldest_wait,
            'hck_unassigned_actionable'=>$tu,'hck_oldest_wait_seconds'=>$hck_oldest_wait);
    }
    /**
     * Evaluate current queue blockers without dispatching, acquiring assignment
     * locks, updating ticket rows, or changing availability.
     */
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
                'reason' => count($ready) . ' eligible agent(s) currently have spare shared capacity. A ticket still waiting may be between dispatcher passes, in a concurrent assignment race, or have encountered a conditional write failure. This read-only snapshot cannot prove which occurred.',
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
            'cooldown' => array('label' => 'Cooldown', 'reason' => 'The agent is still inside the shared post-conversation cooldown.'),
            'at_capacity' => array('label' => 'At capacity', 'reason' => 'The agent has no free shared active-work slots.'),
            'workload_unavailable' => array('label' => 'Workload unverified', 'reason' => 'The cross-product workload could not be verified, so assignment is held safely.'),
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

    /**
     * Search all three conversation stores without merging their ownership,
     * status or transcript formats. The unified result is read-only.
     */
    public static function history_search_ajax() {
        self::guard();
        global $wpdb;
        $query = trim(sanitize_text_field(wp_unslash($_POST['q'] ?? '')));
        if (function_exists('mb_strlen') && mb_strlen($query) > 120) $query = mb_substr($query, 0, 120);
        elseif (strlen($query) > 120) $query = substr($query, 0, 120);
        $source = sanitize_key(wp_unslash($_POST['source'] ?? 'all'));
        if (!in_array($source, array('all','ai','helpcenter','hck'), true)) $source = 'all';
        $like = '%' . $wpdb->esc_like($query) . '%';
        $results = array();

        if (in_array($source, array('all','ai'), true)) {
            $conversations = $wpdb->prefix . 'hc_ai_conversations';
            $messages = $wpdb->prefix . 'hc_ai_messages';
            if (self::table_exists($conversations) && self::table_exists($messages)) {
                $where = '1=1';
                $args = array();
                if ($query !== '') {
                    $where .= " AND (CAST(c.id AS CHAR) LIKE %s OR c.title LIKE %s OR CAST(c.user_id AS CHAR) LIKE %s
                        OR EXISTS (SELECT 1 FROM {$messages} sm WHERE sm.conversation_id=c.id AND sm.content LIKE %s))";
                    $args = array($like,$like,$like,$like);
                }
                $sql = "SELECT c.id,c.title,c.status,c.message_count,c.created_at,c.updated_at,c.user_id,
                        (SELECT m.content FROM {$messages} m WHERE m.conversation_id=c.id AND m.role IN ('user','assistant') ORDER BY m.conversation_sequence DESC,m.id DESC LIMIT 1) AS preview
                        FROM {$conversations} c WHERE {$where} ORDER BY c.updated_at DESC,c.id DESC LIMIT 30";
                $rows = $args ? $wpdb->get_results($wpdb->prepare($sql,$args), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
                foreach ((array) $rows as $row) {
                    $user = !empty($row['user_id']) ? get_userdata((int)$row['user_id']) : false;
                    $results[] = array(
                        'type'=>'ai','id'=>(int)$row['id'],'number'=>'AI-'.$row['id'],
                        'title'=>(string)($row['title'] ?: 'AI chatbot conversation'),
                        'customer'=>$user ? (string)($user->display_name ?: $user->user_login) : 'Guest visitor',
                        'status'=>(string)$row['status'],'message_count'=>(int)$row['message_count'],
                        'created_at'=>(string)$row['created_at'],'updated_at'=>(string)$row['updated_at'],
                        'preview'=>wp_trim_words(wp_strip_all_tags((string)$row['preview']),24,'…')
                    );
                }
            }
        }

        if (in_array($source, array('all','helpcenter'), true)) {
            $tickets = $wpdb->prefix . 'hc_ai_escalations';
            $messages = $wpdb->prefix . 'hc_ai_escalation_messages';
            if (self::table_exists($tickets)) {
                $has_messages = self::table_exists($messages);
                $where = '1=1';
                $args = array();
                if ($query !== '') {
                    $where .= " AND (CAST(t.id AS CHAR) LIKE %s OR t.ai_title LIKE %s OR t.visitor_name LIKE %s OR t.visitor_email LIKE %s OR t.issue LIKE %s";
                    array_push($args,$like,$like,$like,$like,$like);
                    if ($has_messages) {
                        $where .= " OR EXISTS (SELECT 1 FROM {$messages} sm WHERE sm.ticket_id=t.id AND sm.content LIKE %s)";
                        $args[] = $like;
                    }
                    $where .= ')';
                }
                $preview = $has_messages
                    ? "(SELECT m.content FROM {$messages} m WHERE m.ticket_id=t.id AND m.sender_type<>'internal_note' ORDER BY m.id DESC LIMIT 1)"
                    : "t.issue";
                $sql = "SELECT t.id,t.ai_title,t.visitor_name,t.visitor_email,t.issue,t.status,t.priority,t.assigned_agent_name,t.created_at,t.last_activity,{$preview} AS preview
                        FROM {$tickets} t WHERE {$where} ORDER BY COALESCE(t.last_activity,t.created_at) DESC,t.id DESC LIMIT 30";
                $rows = $args ? $wpdb->get_results($wpdb->prepare($sql,$args), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
                foreach ((array) $rows as $row) {
                    $results[] = array(
                        'type'=>'helpcenter','id'=>(int)$row['id'],'number'=>'HC-'.$row['id'],
                        'title'=>(string)($row['ai_title'] ?: wp_trim_words((string)$row['issue'],12,'…')),
                        'customer'=>(string)($row['visitor_name'] ?: 'Visitor'),
                        'status'=>(string)$row['status'],'message_count'=>null,
                        'created_at'=>(string)$row['created_at'],'updated_at'=>(string)($row['last_activity'] ?: $row['created_at']),
                        'preview'=>wp_trim_words(wp_strip_all_tags((string)$row['preview']),24,'…'),
                        'agent_name'=>(string)$row['assigned_agent_name']
                    );
                }
            }
        }

        if (in_array($source, array('all','hck'), true)) {
            $tickets = $wpdb->prefix . 'hck_tickets';
            $messages = $wpdb->prefix . 'hck_ticket_messages';
            if (self::table_exists($tickets)) {
                $has_messages = self::table_exists($messages);
                $where = "(t.merged_into IS NULL OR t.merged_into=0)";
                $args = array();
                if ($query !== '') {
                    $where .= " AND (CAST(t.id AS CHAR) LIKE %s OR t.ticket_number LIKE %s OR t.subject LIKE %s OR t.customer_name LIKE %s OR t.customer_email LIKE %s";
                    array_push($args,$like,$like,$like,$like,$like);
                    if ($has_messages) {
                        $where .= " OR EXISTS (SELECT 1 FROM {$messages} sm WHERE sm.ticket_id=t.id AND sm.message LIKE %s)";
                        $args[] = $like;
                    }
                    $where .= ')';
                }
                $preview = $has_messages
                    ? "(SELECT m.message FROM {$messages} m WHERE m.ticket_id=t.id AND m.is_internal=0 ORDER BY m.id DESC LIMIT 1)"
                    : "t.subject";
                $sql = "SELECT t.id,t.ticket_number,t.subject,t.customer_name,t.status,t.priority,t.created_at,t.updated_at,{$preview} AS preview
                        FROM {$tickets} t WHERE {$where} ORDER BY t.updated_at DESC,t.id DESC LIMIT 30";
                $rows = $args ? $wpdb->get_results($wpdb->prepare($sql,$args), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
                foreach ((array) $rows as $row) {
                    $results[] = array(
                        'type'=>'hck','id'=>(int)$row['id'],'number'=>(string)$row['ticket_number'],
                        'title'=>(string)$row['subject'],'customer'=>(string)($row['customer_name'] ?: 'Customer'),
                        'status'=>(string)$row['status'],'message_count'=>null,
                        'created_at'=>(string)$row['created_at'],'updated_at'=>(string)$row['updated_at'],
                        'preview'=>wp_trim_words(wp_strip_all_tags((string)$row['preview']),24,'…')
                    );
                }
            }
        }

        usort($results, static function($a,$b) {
            return strcmp((string)($b['updated_at'] ?? ''),(string)($a['updated_at'] ?? ''));
        });
        wp_send_json_success(array('results'=>array_slice($results,0,75),'count'=>count($results),'source'=>$source));
    }

    /** Return a bounded transcript page for the selected native history record. */
    public static function history_detail_ajax() {
        self::guard();
        global $wpdb;
        $type = sanitize_key(wp_unslash($_POST['type'] ?? ''));
        $id = absint($_POST['id'] ?? 0);
        if (!$id || !in_array($type,array('ai','helpcenter','hck'),true)) {
            wp_send_json_error(array('message'=>'Choose a valid conversation.'),400);
        }
        $rows = array();
        if ($type === 'ai') {
            $table = $wpdb->prefix . 'hc_ai_messages';
            if (self::table_exists($table)) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id,role AS sender_type,role AS sender_name,content,created_at,0 AS is_internal FROM {$table}
                     WHERE conversation_id=%d AND role IN ('user','assistant') ORDER BY conversation_sequence DESC,id DESC LIMIT 100",$id
                ), ARRAY_A);
            }
        } elseif ($type === 'helpcenter') {
            $table = $wpdb->prefix . 'hc_ai_escalation_messages';
            if (self::table_exists($table)) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id,sender_type,sender_name,content,created_at,CASE WHEN sender_type IN ('internal_note','system') THEN 1 ELSE 0 END AS is_internal FROM {$table}
                     WHERE ticket_id=%d ORDER BY id DESC LIMIT 100",$id
                ), ARRAY_A);
            }
        } else {
            $table = $wpdb->prefix . 'hck_ticket_messages';
            if (self::table_exists($table)) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id,COALESCE(NULLIF(sender_type,''),CASE WHEN is_admin=1 THEN 'agent' ELSE 'customer' END) AS sender_type,
                     sender_name,message AS content,created_at,is_internal FROM {$table}
                     WHERE ticket_id=%d ORDER BY id DESC LIMIT 100",$id
                ), ARRAY_A);
            }
        }
        $rows = array_reverse((array)$rows);
        $messages = array();
        foreach ($rows as $row) {
            $messages[] = array(
                'id'=>(int)($row['id'] ?? 0),
                'sender_type'=>sanitize_key((string)($row['sender_type'] ?? 'system')),
                'sender_name'=>sanitize_text_field((string)($row['sender_name'] ?? '')),
                'content'=>(string)($row['content'] ?? ''),
                'created_at'=>(string)($row['created_at'] ?? ''),
                'is_internal'=>!empty($row['is_internal'])
            );
        }
        wp_send_json_success(array('type'=>$type,'id'=>$id,'messages'=>$messages,'count'=>count($messages)));
    }

    /** Save HelpCenter's existing welcome/reset email options from the central email workspace. */
    public static function save_agent_email_templates_ajax() {
        self::guard();
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator access is required.'),403);
        $nonce = sanitize_text_field(wp_unslash($_POST['form_nonce'] ?? ''));
        if (!wp_verify_nonce($nonce,'hc_agent_email_templates')) wp_send_json_error(array('message'=>'The email editor session expired. Refresh and retry.'),403);
        $subject_fields = array(
            'welcome_subject' => 'hc_escalation_agent_welcome_subject',
            'reset_subject' => 'hc_escalation_reset_subject',
            'live_reply_subject' => 'hc_live_email_reply_subject',
            'live_attachment_subject' => 'hc_live_email_attachment_subject',
            'agent_followup_subject' => 'hc_agent_followup_email_subject',
            'side_created_subject' => 'hc_side_conversation_created_subject',
            'side_reply_subject' => 'hc_side_conversation_reply_subject',
            'contact_customer_subject' => 'hc_contact_customer_subject',
            'contact_admin_subject' => 'hc_contact_admin_subject'
        );
        foreach ($subject_fields as $field => $option) {
            $value = sanitize_text_field(wp_unslash($_POST[$field] ?? ''));
            update_option($option, $value);
        }
        $text_body_fields = array(
            'welcome_body' => 'hc_escalation_agent_welcome_body',
            'reset_body' => 'hc_escalation_reset_body',
            'live_reply_body' => 'hc_live_email_reply_body',
            'live_attachment_body' => 'hc_live_email_attachment_body',
            'side_created_body' => 'hc_side_conversation_created_body',
            'side_reply_body' => 'hc_side_conversation_reply_body'
        );
        foreach ($text_body_fields as $field => $option) {
            $value = sanitize_textarea_field(wp_unslash($_POST[$field] ?? ''));
            update_option($option, $value);
        }
        $html_body_fields = array(
            'agent_followup_body' => 'hc_agent_followup_email_body',
            'contact_customer_body' => 'hc_contact_customer_body',
            'contact_admin_body' => 'hc_contact_admin_body'
        );
        foreach ($html_body_fields as $field => $option) {
            $value = wp_kses_post(wp_unslash($_POST[$field] ?? ''));
            update_option($option, $value);
        }
        wp_send_json_success(array('message'=>'All HelpCenter email templates saved.'));
    }

    /** Cross-product feedback totals used by the Analytics & Feedback workspace. */
    private static function feedback_summary() {
        global $wpdb;
        $since = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (30 * DAY_IN_SECONDS));
        $out = array(
            'helpcenter'=>array('total'=>0,'helpful'=>0,'not_helpful'=>0,'recent'=>array()),
            'hck'=>array('total'=>0,'average_rating'=>null,'positive'=>0,'needs_help'=>0,'recent'=>array())
        );
        $ai = $wpdb->prefix . 'hc_ai_feedback';
        if (self::table_exists($ai)) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT COUNT(*) total,SUM(rating='helpful') helpful,SUM(rating='not_helpful') not_helpful
                 FROM {$ai} WHERE created_at >= %s",$since
            ), ARRAY_A);
            if ($row) {
                $out['helpcenter']['total'] = (int)$row['total'];
                $out['helpcenter']['helpful'] = (int)$row['helpful'];
                $out['helpcenter']['not_helpful'] = (int)$row['not_helpful'];
            }
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id,conversation_id,rating,comment,question,created_at,status FROM {$ai}
                 WHERE created_at >= %s ORDER BY created_at DESC,id DESC LIMIT 8",$since
            ), ARRAY_A);
            foreach ((array)$rows as $feedback) {
                $out['helpcenter']['recent'][] = array(
                    'id'=>(int)$feedback['id'],'conversation_id'=>(int)$feedback['conversation_id'],
                    'rating'=>sanitize_key((string)$feedback['rating']),
                    'comment'=>sanitize_textarea_field((string)($feedback['comment'] ?: $feedback['question'])),
                    'created_at'=>(string)$feedback['created_at'],'status'=>sanitize_key((string)$feedback['status'])
                );
            }
        }
        $ratings = $wpdb->prefix . 'hck_ticket_ratings';
        if (self::table_exists($ratings)) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT COUNT(*) total,ROUND(AVG(rating),2) average_rating,SUM(rating>=4) positive,SUM(resolved='no') needs_help
                 FROM {$ratings} WHERE created_at >= %s",$since
            ), ARRAY_A);
            if ($row) {
                $out['hck']['total'] = (int)$row['total'];
                $out['hck']['average_rating'] = $row['average_rating'] !== null ? (float)$row['average_rating'] : null;
                $out['hck']['positive'] = (int)$row['positive'];
                $out['hck']['needs_help'] = (int)$row['needs_help'];
            }
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id,ticket_id,rating,resolved,comment,created_at FROM {$ratings}
                 WHERE created_at >= %s ORDER BY created_at DESC,id DESC LIMIT 8",$since
            ), ARRAY_A);
            foreach ((array)$rows as $feedback) {
                $out['hck']['recent'][] = array(
                    'id'=>(int)$feedback['id'],'ticket_id'=>(int)$feedback['ticket_id'],
                    'rating'=>(int)$feedback['rating'],'resolved'=>sanitize_key((string)$feedback['resolved']),
                    'comment'=>sanitize_textarea_field((string)$feedback['comment']),
                    'created_at'=>(string)$feedback['created_at']
                );
            }
        }
        return $out;
    }

    public static function snapshot_ajax() {
        self::guard(); $days=absint($_POST['range']??30); if(!in_array($days,array(7,30,90),true))$days=30;
        $auto_settings=self::auto_assignment_settings();
        $agents=self::agents($auto_settings); $tickets=self::tickets($days); $chatbot_sessions=self::chatbot_sessions(); $sla_breaches=self::sla_breaches();
        $dispatch_diagnostics=self::dispatch_diagnostics($agents,$auto_settings); $feedback=self::feedback_summary();
        wp_send_json_success(array('summary'=>self::summary($tickets,$agents,count($chatbot_sessions),$auto_settings),'agents'=>$agents,'tickets'=>$tickets,
            'dispatch_diagnostics'=>$dispatch_diagnostics,
            'chatbot_sessions'=>$chatbot_sessions,'sla_breaches'=>$sla_breaches,'feedback'=>$feedback,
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
        if(!function_exists('hck_sync_agent_workload_capacity')||!hck_sync_agent_workload_capacity($id,$capacity))wp_send_json_error(array('message'=>'The shared capacity could not be saved.'),500);
        wp_send_json_success(array('message'=>'Shared workload capacity saved.','capacity'=>$capacity));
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
        }

        $wpdb->query('START TRANSACTION');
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
            || $hc_capacity_verify !== (string)$default_capacity) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The assignment policies could not be verified. No policy change was accepted; retry after checking the database connection.'),500);
        }
        $wpdb->query('COMMIT');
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
