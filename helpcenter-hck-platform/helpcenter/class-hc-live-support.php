<?php
/**
 * HelpCenter Live Support: persistent threaded tickets, exclusive agent ownership,
 * visitor/admin message APIs and near-real-time incremental synchronization.
 */
if (!defined('ABSPATH')) exit;

class HC_Live_Support {
    const DB_VERSION = '21';
    const POLL_ACTIONS = array('queued', 'pending_email', 'active', 'waiting_agent', 'waiting_customer');

    public static function register() {
        self::install();
        // v83: explicitly enable the two support capabilities requested for this release.
        // The one-time marker prevents later administrator changes from being overwritten.
        if (!get_option('hc_v83_support_features_migrated')) {
            HC_Core::update_setting('hc_ai_support_ai_overview_enabled', '1');
            HC_Core::update_setting('hc_ai_support_media_enabled', '1');
            HC_Core::update_setting('hc_ai_support_max_files_per_message', '3');
            update_option('hc_v83_support_features_migrated', 1, false);
        }
        // v121: restore visitor/agent file sharing once. The setting remains
        // administrator-controlled after this migration and is never forced on again.
        if (!get_option('hc_v121_media_sharing_enabled')) {
            HC_Core::update_setting('hc_ai_support_media_enabled', '1');
            update_option('hc_v121_media_sharing_enabled', 1, false);
        }
        if (!wp_next_scheduled('hc_ai_support_stage_cleanup')) wp_schedule_event(time()+HOUR_IN_SECONDS, 'hourly', 'hc_ai_support_stage_cleanup');
        add_action('init', array(__CLASS__, 'grant_capabilities'), 20);
        add_action('wp_ajax_hc_ai_escalate', array(__CLASS__, 'create_ticket'));
        add_action('wp_ajax_nopriv_hc_ai_escalate', array(__CLASS__, 'create_ticket'));
        add_action('wp_ajax_hc_ai_escalation_check_followup', array(__CLASS__, 'check_followup'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_check_followup', array(__CLASS__, 'check_followup'));
        add_action('wp_ajax_hc_ai_escalation_status', array(__CLASS__, 'visitor_status'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_status', array(__CLASS__, 'visitor_status'));
        add_action('wp_ajax_hc_ai_escalation_history', array(__CLASS__, 'visitor_history'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_history', array(__CLASS__, 'visitor_history'));
        add_action('wp_ajax_hc_ai_escalation_send', array(__CLASS__, 'visitor_send'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_send', array(__CLASS__, 'visitor_send'));
        add_action('wp_ajax_hc_ai_escalation_typing', array(__CLASS__, 'visitor_typing'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_typing', array(__CLASS__, 'visitor_typing'));
        add_action('wp_ajax_hc_ai_escalation_admin_typing', array(__CLASS__, 'admin_typing'));
        add_action('wp_ajax_hc_ai_support_presence', array(__CLASS__, 'support_presence'));
        add_action('wp_ajax_hc_ai_escalation_upload', array(__CLASS__, 'upload_attachment'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_upload', array(__CLASS__, 'upload_attachment'));
        add_action('wp_ajax_hc_ai_escalation_stage_upload', array(__CLASS__, 'stage_attachment'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_stage_upload', array(__CLASS__, 'stage_attachment'));
        add_action('wp_ajax_hc_ai_escalation_restore_staged', array(__CLASS__, 'restore_staged_attachments'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_restore_staged', array(__CLASS__, 'restore_staged_attachments'));
        add_action('wp_ajax_hc_ai_escalation_cancel_staged', array(__CLASS__, 'cancel_staged_attachment'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_cancel_staged', array(__CLASS__, 'cancel_staged_attachment'));
        add_action('wp_ajax_hc_ai_escalation_send_staged', array(__CLASS__, 'send_staged_message'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_send_staged', array(__CLASS__, 'send_staged_message'));
        add_action('hc_ai_support_stage_cleanup', array(__CLASS__, 'cleanup_staged_attachments'));
        add_action('wp_ajax_hc_ai_escalation_download', array(__CLASS__, 'download_attachment'));
        add_action('wp_ajax_nopriv_hc_ai_escalation_download', array(__CLASS__, 'download_attachment')); 
        add_action('wp_ajax_hc_ai_conversations_live', array(__CLASS__, 'admin_conversations_live'));
        add_action('wp_ajax_hc_ai_conversation_messages_live', array(__CLASS__, 'admin_conversation_messages_live')); 
        add_action('wp_ajax_hc_ai_escalation_admin_poll', array(__CLASS__, 'admin_poll'));
        add_action('wp_ajax_hc_ai_escalation_ticket', array(__CLASS__, 'admin_ticket'));
        add_action('wp_ajax_hc_ai_escalation_accept', array(__CLASS__, 'claim_ticket'));
        add_action('wp_ajax_hc_ai_escalation_transfer', array(__CLASS__, 'transfer_ticket'));
        add_action('wp_ajax_hc_ai_escalation_admin_send', array(__CLASS__, 'admin_send'));
        add_action('wp_ajax_hc_ai_escalation_reply', array(__CLASS__, 'admin_send')); // Backward-compatible action name.
        add_action('wp_ajax_hc_ai_escalation_close', array(__CLASS__, 'close_ticket'));
        add_action('wp_ajax_hc_ai_escalation_archive', array(__CLASS__, 'archive_ticket'));
        add_action('wp_ajax_hc_ai_escalation_restore', array(__CLASS__, 'restore_ticket'));
        add_action('wp_ajax_hc_ai_support_force_logout', array(__CLASS__, 'force_logout_agent'));
        add_action('wp_ajax_hc_ai_escalation_summary', array(__CLASS__, 'generate_ticket_summary'));
        add_action('wp_ajax_hc_ai_escalation_admin_send_note', array(__CLASS__, 'admin_send_note'));
        add_action('wp_ajax_hc_ai_escalation_priority', array(__CLASS__, 'set_ticket_priority'));
        add_action('hc_ai_dispatch_support_queue', array(__CLASS__, 'dispatch_queue'));
        add_action('hc_ai_support_queue_recovery', array(__CLASS__, 'dispatch_queue'));
        add_action('hc_ai_escalation_timeout', array(__CLASS__, 'timeout_ticket'));
        add_action('hc_ai_escalation_timeout_watchdog', array(__CLASS__, 'timeout_watchdog'));
        add_filter('cron_schedules', array(__CLASS__, 'timeout_cron_schedules'));
        if (wp_get_schedule('hc_ai_escalation_timeout_watchdog') !== 'hc_every_15_seconds_v2') {
            wp_clear_scheduled_hook('hc_ai_escalation_timeout_watchdog');
            wp_schedule_event(time()+15, 'hc_every_15_seconds_v2', 'hc_ai_escalation_timeout_watchdog');
        }
        // Retry after missed availability events and when an agent cooldown expires.
        if (wp_get_schedule('hc_ai_support_queue_recovery') !== 'hc_support_queue_every_minute') {
            wp_clear_scheduled_hook('hc_ai_support_queue_recovery');
            wp_schedule_event(time()+45, 'hc_support_queue_every_minute', 'hc_ai_support_queue_recovery');
        }
        add_action('hc_ai_classify_ticket_priority', array(__CLASS__, 'run_ai_priority_classifier'));
        add_action('hc_ai_support_retry_message_email', array(__CLASS__, 'retry_message_email'));
        add_action('hc_ai_attachment_cleanup_daily', array(__CLASS__, 'cleanup_attachments'));
        add_filter('cron_schedules', array(__CLASS__, 'attachment_cron_schedules'));
        $cleanup_enabled = HC_Core::get_setting('hc_ai_support_attachment_auto_cleanup', '1') === '1';
        $desired_schedule = $cleanup_enabled ? sanitize_key(HC_Core::get_setting('hc_ai_support_attachment_cleanup_frequency', 'daily')) : false;
        if (!in_array($desired_schedule, array('daily','hc_weekly','hc_monthly'), true)) $desired_schedule = 'daily';
        $current_schedule = wp_get_schedule('hc_ai_attachment_cleanup_daily');
        if ($current_schedule !== $desired_schedule) { wp_clear_scheduled_hook('hc_ai_attachment_cleanup_daily'); if ($desired_schedule) wp_schedule_event(time() + HOUR_IN_SECONDS, $desired_schedule, 'hc_ai_attachment_cleanup_daily'); }
        add_action('wp_ajax_hc_ai_attachment_cleanup_now', array(__CLASS__, 'manual_cleanup_attachments'));
    }

    /**
     * Configurable time that an unassigned human handoff may remain in HelpCenter
     * before it is converted into an HCK follow-up. Assignment or agent connection
     * prevents conversion regardless of this timer.
     */
    private static function handoff_timeout_minutes() {
        if (!class_exists('HC_Core')) return 5;
        $saved = HC_Core::get_setting('hc_ai_support_handoff_timeout_minutes', '5');
        return max(1, min(60, absint($saved) ?: 5));
    }

    private static function handoff_waits_for_assignment() {
        return class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_handoff_policy', 'timeout') === 'wait_assignment';
    }

    public static function timeout_cron_schedules($schedules) {
        $schedules['hc_every_15_seconds_v2'] = array('interval' => 15, 'display' => 'Every 15 seconds (HelpCenter timeout watchdog)');
        $schedules['hc_support_queue_every_minute'] = array('interval' => 60, 'display' => 'Every minute (HelpCenter queue recovery)');
        return $schedules;
    }

    /** Process overdue handoffs even if an individual single event was missed. */
    public static function timeout_watchdog() {
        global $wpdb;
        $table = self::table();
        // A wait-for-assignment policy disables the live-chat timeout. Legacy
        // pending_email records still pass through their existing migration path.
        if (self::handoff_waits_for_assignment()) {
            $ids = $wpdb->get_col("SELECT id FROM {$table} WHERE status='pending_email' AND assigned_agent_id=0 ORDER BY id ASC LIMIT 50");
        } else {
            $cutoff = wp_date('Y-m-d H:i:s', time() - (self::handoff_timeout_minutes() * MINUTE_IN_SECONDS));
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0 AND accepted_at IS NULL AND agent_connected_at IS NULL AND COALESCE(queue_started_at,created_at) <= %s ORDER BY id ASC LIMIT 50",
                $cutoff
            ));
        }
        foreach ((array)$ids as $id) {
            $id=(int)$id;
            $guard='hc_timeout_watchdog_'.$id;
            if (get_transient($guard)) continue;
            set_transient($guard,1,12);
            self::timeout_ticket($id);
        }
    }

    public static function attachment_cron_schedules($schedules) {
        $schedules['hc_weekly'] = array('interval' => 7 * DAY_IN_SECONDS, 'display' => 'Once weekly');
        $schedules['hc_monthly'] = array('interval' => 30 * DAY_IN_SECONDS, 'display' => 'Once every 30 days');
        return $schedules;
    }

    public static function grant_capabilities() {
        $role = get_role('administrator');
        if ($role && !$role->has_cap('hc_manage_ai_escalations')) $role->add_cap('hc_manage_ai_escalations');
        $selected = self::eligible_agent_ids();
        foreach ($selected as $user_id) {
            $user = get_user_by('id', $user_id);
            if ($user && !$user->has_cap('hc_manage_ai_escalations')) $user->add_cap('hc_manage_ai_escalations');
        }
        $previous = get_option('hc_ai_support_agent_cap_ids', array());
        if (!is_array($previous)) $previous = array();
        foreach (array_diff(array_map('absint', $previous), $selected) as $user_id) {
            $user = get_user_by('id', $user_id);
            if ($user && !$user->has_cap('manage_options')) $user->remove_cap('hc_manage_ai_escalations');
        }
        update_option('hc_ai_support_agent_cap_ids', $selected, false);
    }

    private static function eligible_agent_ids() {
        $raw = HC_Core::get_setting('hc_ai_support_agent_ids', '');
        $ids = array_values(array_unique(array_filter(array_map('absint', preg_split('/[,;\s]+/', (string) $raw)))));
        // The agent portal accepts both the custom role and either of these
        // capabilities. Assignment must use that exact same eligibility rule:
        // otherwise a capability-only agent can sign in and show Available but
        // will never be considered by the automatic dispatcher.
        $role_users = get_users(array('role' => 'hc_support_agent', 'fields' => 'ID', 'number' => 500));
        $portal_capability_users = get_users(array('capability' => 'hc_agent_portal_access', 'fields' => 'ID', 'number' => 500));
        $manage_capability_users = get_users(array('capability' => 'hc_manage_ai_escalations', 'fields' => 'ID', 'number' => 500));
        $ids = array_values(array_unique(array_merge(
            $ids,
            array_map('absint', (array) $role_users),
            array_map('absint', (array) $portal_capability_users),
            array_map('absint', (array) $manage_capability_users)
        )));
        if (!$ids) {
            $users = get_users(array('role' => 'administrator', 'fields' => 'ID', 'number' => 200));
            $ids = array_map('absint', (array) $users);
        }
        // Do not dispatch new HelpCenter conversations to a former staff member
        // just because their numeric ID remains in an old allow-list row.
        return array_values(array_filter(array_unique(array_map('absint',(array)$ids)),function($id) {
            if (!get_userdata($id)) return false;
            $allowed = class_exists('HC_Agent_Portal')
                ? (HC_Agent_Portal::user_has_helpcenter_access($id,false) || user_can($id,'manage_options'))
                : (user_can($id,'manage_options') || user_can($id,'hc_agent_portal_access') || user_can($id,'hc_manage_ai_escalations'));
            if (!$allowed) return false;
            // Queue exclusion is independent of login/availability and blocks only
            // new automatic HelpCenter assignment; existing ownership is untouched.
            if (class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::is_queue_excluded($id,'helpcenter')) return false;
            return true;
        }));
    }

    private static function agent_capacity($agent_id) {
        if (function_exists('hck_get_agent_helpcenter_capacity')) {
            return hck_get_agent_helpcenter_capacity((int) $agent_id);
        }
        $map = json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
        if (!is_array($map)) $map = array();
        return max(1, min(500, absint($map[(string)(int)$agent_id] ?? 1)));
    }


    private static function agent_cooldown_status($agent_id) {
        global $wpdb;
        $agent_id = absint($agent_id);
        if (!$agent_id) return 'unavailable';

        $wpdb->last_error = '';
        $until = $wpdb->get_var($wpdb->prepare(
            "SELECT cooldown_until FROM " . self::presence_table() . " WHERE user_id=%d",
            $agent_id
        ));
        if ($until === null && !empty($wpdb->last_error)) {
            error_log('[HelpCenter availability] Cooldown could not be verified for agent ' . $agent_id . ': ' . $wpdb->last_error);
            return 'unavailable';
        }
        if (empty($until)) return 'clear';

        $until_timestamp = self::mysql_timestamp($until);
        if (!$until_timestamp) {
            error_log('[HelpCenter availability] Invalid cooldown timestamp for agent ' . $agent_id . '; holding assignment.');
            return 'unavailable';
        }
        return $until_timestamp > time() ? 'active' : 'clear';
    }

    private static function agent_in_cooldown($agent_id) {
        // Treat an unreadable or malformed cooldown as blocked, never as clear.
        return self::agent_cooldown_status($agent_id) !== 'clear';
    }

    private static function agent_active_count($agent_id) {
        global $wpdb;
        if (function_exists('hck_get_agent_helpcenter_workload_count')) {
            return hck_get_agent_helpcenter_workload_count((int) $agent_id);
        }
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::table() . " WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent')", (int)$agent_id));
    }

    private static function presence_table() {
        global $wpdb;
        return $wpdb->prefix . 'hc_ai_support_presence';
    }

    private static function agent_is_online($user_id) {
        if (!$user_id) return false;
        global $wpdb;
        $cutoff = wp_date('Y-m-d H:i:s', time() - 35);
        $wpdb->last_error = '';
        $online = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM " . self::presence_table() . "
             WHERE user_id=%d AND is_available=1 AND force_logged_out=0 AND last_seen >= %s",
            (int) $user_id,
            $cutoff
        ));
        if ($online === null && !empty($wpdb->last_error)) {
            error_log('[HelpCenter availability] Online state could not be verified for agent ' . (int) $user_id . ': ' . $wpdb->last_error);
            return false;
        }
        return (int) $online > 0;
    }

    private static function online_agent_ids() {
        global $wpdb;
        $ids = self::eligible_agent_ids();
        if (!$ids) return array();
        $cutoff = wp_date('Y-m-d H:i:s', time() - 35);
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $sql = $wpdb->prepare(
            "SELECT user_id FROM " . self::presence_table() . "
             WHERE is_available=1 AND force_logged_out=0 AND last_seen >= %s
               AND user_id IN ({$marks}) ORDER BY last_seen ASC",
            array_merge(array($cutoff), $ids)
        );
        $online_ids = $wpdb->get_col($sql);
        if ($online_ids === null && !empty($wpdb->last_error)) {
            error_log('[HelpCenter availability] Online agent list could not be verified: ' . $wpdb->last_error);
            return array();
        }
        return array_map('absint', (array) $online_ids);
    }

    /**
     * A supervisor-safe snapshot of the automatic assignment inputs. This makes
     * the difference between "available", "eligible", and "has spare shared
     * capacity" explicit instead of leaving tickets unexplained in a queue.
     */
    private static function assignment_snapshot() {
        global $wpdb;
        $eligible = self::eligible_agent_ids();
        $online_ids = self::online_agent_ids();
        $online_lookup = array_fill_keys(array_map('absint', $online_ids), true);
        $agents = array();
        $assignable = 0;
        $at_capacity = 0;
        $cooldown = 0;
        foreach ($eligible as $agent_id) {
            $agent_id = absint($agent_id);
            $user = get_userdata($agent_id);
            if (!$user) continue;
            $is_online = isset($online_lookup[$agent_id]);
            $load = self::agent_active_count($agent_id);
            $capacity = self::agent_capacity($agent_id);
            $cooldown_status = self::agent_cooldown_status($agent_id);
            $reason = 'offline';
            if ($is_online && $cooldown_status === 'active') {
                $reason = 'cooldown';
                $cooldown++;
            } elseif ($is_online && $cooldown_status === 'unavailable') {
                $reason = 'workload_unavailable';
                $at_capacity++;
            } elseif ($is_online && ($capacity < 1 || $load >= PHP_INT_MAX || $load >= $capacity)) {
                $reason = ($capacity < 1 || $load >= PHP_INT_MAX) ? 'workload_unavailable' : 'at_capacity';
                $at_capacity++;
            } elseif ($is_online) {
                $reason = 'ready';
                $assignable++;
            }
            $agents[] = array(
                'id' => $agent_id,
                'name' => (string) ($user->display_name ?: $user->user_login),
                'online' => $is_online,
                'active' => $load >= PHP_INT_MAX ? null : (int) $load,
                'capacity' => (int) $capacity,
                'reason' => $reason,
            );
        }
        $waiting_unassigned = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::table() . " WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0");
        return array(
            'waiting_unassigned' => $waiting_unassigned,
            'eligible_agents' => count($agents),
            'online_agents' => count($online_ids),
            'assignable_agents' => $assignable,
            'capacity_blocked_agents' => $at_capacity,
            'cooldown_agents' => $cooldown,
            'agents' => $agents,
        );
    }

    private static function save_dispatch_result($result) {
        if (!is_array($result)) return;
        $result['checked_at'] = current_time('mysql');
        update_option('hc_ai_support_last_dispatch', $result, false);
    }

    private static function assign_available_agent($ticket_id) {
        global $wpdb;
        $ticket_id = absint($ticket_id);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        if (!$ticket || $ticket->status === 'closed' || (int) $ticket->assigned_agent_id) return $ticket;

        $online = self::online_agent_ids();
        if (!$online) return $ticket;

        $routing_performance = function_exists('hck_get_support_routing_strategy')
            && hck_get_support_routing_strategy() === 'capacity_performance'
            && function_exists('hck_get_support_agent_response_performance')
                ? hck_get_support_agent_response_performance($online)
                : array();
        $candidates = array();
        foreach ($online as $agent_id) {
            $load = self::agent_active_count($agent_id);
            $capacity = self::agent_capacity($agent_id);
            if ($load >= $capacity) continue;
            $presence_row = $wpdb->get_row($wpdb->prepare("SELECT last_seen FROM " . self::presence_table() . " WHERE user_id=%d", $agent_id));
            if (self::agent_in_cooldown($agent_id)) continue;
            $presence = $presence_row ? $presence_row->last_seen : '';
            $performance = $routing_performance[$agent_id] ?? array();
            $candidates[] = array(
                'id'=>$agent_id, 'load'=>$load, 'capacity'=>$capacity,
                'ratio'=>$load / $capacity, 'seen'=>(string)$presence,
                'response_samples'=>(int)($performance['samples'] ?? 0),
                'avg_response_seconds'=>$performance['avg_response_seconds'] ?? null,
            );
        }

        if (function_exists('hck_compare_support_routing_candidates')) {
            usort($candidates, 'hck_compare_support_routing_candidates');
        } else {
            // Compatibility fallback for installs where the HCK bridge is not loaded.
            usort($candidates, function($a,$b) {
                return ($a['load'] <=> $b['load']) ?: (($a['ratio'] <=> $b['ratio']) ?: ((int)$a['id'] <=> (int)$b['id']));
            });
        }

        // Manual claims and automatic dispatch share one transactional writer.
        // The writer obtains the capacity lock and checks the live queue row again.
        foreach ($candidates as $candidate) {
            $agent_id = (int) $candidate['id'];
            if (!get_userdata($agent_id)) continue;
            $assigned = self::claim_queued_ticket($ticket_id, $agent_id, false);
            if (is_wp_error($assigned) || !$assigned) continue;
            return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        }

        return $ticket;
    }

    public static function dispatch_queue() { return self::auto_assign_waiting_tickets(); }

    /**
     * Let an available agent claim an unassigned live conversation from the
     * agent workspace. This uses the same eligibility, presence, cooldown and
     * cross-product workload rules as automatic assignment.
     */
    public static function claim_queued_ticket($ticket_id, $agent_id, $manual_claim = true) {
        global $wpdb;
        $ticket_id = absint($ticket_id);
        $agent_id = absint($agent_id);
        if (!$ticket_id || !$agent_id || !in_array($agent_id, self::eligible_agent_ids(), true)) {
            return new WP_Error('hc_queue_claim_forbidden', 'You are not enabled to claim this support conversation.');
        }

        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        if (!$ticket || !in_array((string) $ticket->status, array('queued', 'active', 'waiting_agent', 'waiting_customer', 'pending_email'), true) || (int) $ticket->assigned_agent_id !== 0) {
            return new WP_Error('hc_queue_claim_unavailable', 'This conversation has already been assigned or is no longer waiting in the queue.');
        }
        if (!self::agent_is_online($agent_id)) {
            return new WP_Error('hc_queue_claim_offline', 'Set your availability to Available before claiming an incoming conversation.');
        }
        if (self::agent_in_cooldown($agent_id)) {
            return new WP_Error('hc_queue_claim_cooldown', 'You are temporarily in a workload cooldown. Please retry shortly.');
        }

        if (!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')) {
            return new WP_Error('hc_queue_claim_lock_unavailable', 'The shared support workload lock is unavailable. No assignment was made; please retry after the support service is restored.');
        }
        if (!hck_acquire_agent_capacity_lock($agent_id, 3)) {
            return new WP_Error('hc_queue_claim_busy', 'Your HelpCenter workload is being updated. Please retry shortly.');
        }
        $has_capacity_lock = true;
        if (class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::is_queue_excluded($agent_id, 'helpcenter')) {
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_excluded', 'You have been removed from the HelpCenter queue. Existing records remain readable, but you cannot claim new work.');
        }

        $current_load = self::agent_active_count($agent_id);
        $current_capacity = self::agent_capacity($agent_id);
        if ($current_load >= $current_capacity) {
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_capacity', 'You have reached your HelpCenter conversation capacity (' . $current_capacity . '). Finish or transfer a conversation before claiming another.');
        }
        if (!self::agent_is_online($agent_id)) {
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_offline', 'Your availability could not be verified. Set your status to Available and retry.');
        }
        $cooldown_status = self::agent_cooldown_status($agent_id);
        if ($cooldown_status !== 'clear') {
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error(
                $cooldown_status === 'active' ? 'hc_queue_claim_cooldown' : 'hc_queue_claim_availability_unverified',
                $cooldown_status === 'active'
                    ? 'You are temporarily in a workload cooldown. Please retry shortly.'
                    : 'Your workload cooldown could not be verified. No assignment was made; please retry shortly.'
            );
        }

        $user = get_userdata($agent_id);
        if (!$user) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_agent_missing', 'Your agent account could not be verified. Please sign in again.');
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime', 'enqueue_ticket_event')
            || !method_exists('HC_Realtime', 'schedule_outbox_flush')
            || !HC_Realtime::outbox_storage_ready()) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_realtime_unavailable', 'The HelpCenter realtime audit queue is not transaction-ready. No assignment was made; please retry shortly.');
        }


        $now = current_time('mysql');
        $agent_name = $user->display_name ?: $user->user_login;
        $ticket_table = self::table();
        $message_id = 0;
        if ($wpdb->query('START TRANSACTION') === false) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_transaction', 'The conversation claim could not be started safely. Please retry.');
        }

        // Re-read and lock the queue row after capacity admission. The owner
        // change and its system audit message must commit as one operation.
        $locked_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT id,conversation_id,status,assigned_agent_id FROM {$ticket_table} WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if (!$locked_ticket
            || (int) $locked_ticket->assigned_agent_id !== 0
            || !in_array((string) $locked_ticket->status, array('queued','active','waiting_agent','waiting_customer','pending_email'), true)) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_race', 'Another agent or the automatic dispatcher claimed this conversation first. Refresh the queue.');
        }
        if (!self::agent_is_online($agent_id)) {
            $wpdb->query('ROLLBACK');
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_offline', 'Your availability changed before the conversation could be claimed. Refresh and try again.');
        }
        $cooldown_status = self::agent_cooldown_status($agent_id);
        if ($cooldown_status !== 'clear') {
            $wpdb->query('ROLLBACK');
            hck_release_agent_capacity_lock($agent_id);
            return new WP_Error(
                $cooldown_status === 'active' ? 'hc_queue_claim_cooldown' : 'hc_queue_claim_availability_unverified',
                $cooldown_status === 'active'
                    ? 'Your workload cooldown became active before the conversation could be claimed. Refresh and try again.'
                    : 'Your workload cooldown could not be verified. No changes were committed; retry shortly.'
            );
        }

        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET assigned_agent_id=%d,assigned_agent_name=%s,status=CASE WHEN status IN ('pending_email','waiting_customer') THEN status ELSE 'active' END,accepted_at=%s,last_activity=%s,last_agent_seen_at=NULL WHERE id=%d AND assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')",
            $agent_id, $agent_name, $now, $now, $ticket_id
        ));
        if ($changed !== 1) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_race', 'Another agent or the automatic dispatcher claimed this conversation first. Refresh the queue.');
        }

        // update_ticket=false keeps the message insert inside this transaction;
        // its sequence counter and message row will roll back with the assignment.
        $was_duplicate = false;
        $message_content = $manual_claim
            ? $agent_name . ' has claimed this support conversation and will join shortly.'
            : $agent_name . ((string) $locked_ticket->status === 'pending_email'
                ? ' has been assigned to your legacy email follow-up ticket.'
                : ' has been assigned to your conversation and will join shortly.');
        $message_id = self::insert_message(
            $ticket_id,
            (int) $locked_ticket->conversation_id,
            'system',
            0,
            'System',
            $message_content,
            '',
            $was_duplicate,
            'not_required',
            false,
            false
        );
        if (!$message_id) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_audit', 'The claim audit message could not be saved. No changes were committed; please retry.');
        }
        $cursor_updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET last_message_id=GREATEST(last_message_id,%d),last_activity=GREATEST(COALESCE(last_activity,%s),%s) WHERE id=%d AND assigned_agent_id=%d",
            (int) $message_id, $now, $now, $ticket_id, $agent_id
        ));
        if ($cursor_updated === false || $cursor_updated === 0) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_audit_link', 'The claim audit message could not be linked to the conversation. No changes were committed.');
        }

        if (!HC_Realtime::enqueue_ticket_event($ticket_id, 'ticket.assigned', (int)$message_id)
            || ($manual_claim && !HC_Realtime::enqueue_ticket_event($ticket_id, 'ticket.claimed', 0))) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_realtime_queue', 'The claim realtime event could not be saved. No assignment was committed; please retry.');
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            return new WP_Error('hc_queue_claim_commit', 'The conversation claim could not be committed. Please refresh and retry.');
        }
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        HC_Realtime::schedule_outbox_flush();
        HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $agent_id));

        wp_clear_scheduled_hook('hc_ai_escalation_timeout', array($ticket_id));
        if (class_exists('HC_Web_Push')) {
            if ($manual_claim) {
                HC_Web_Push::send('agent', $agent_id, 'Support conversation claimed', 'You have claimed a new customer conversation.', home_url('/support-agent/?tab=assigned&ticket=' . $ticket_id), 'hc-agent-claim-' . $ticket_id . '-' . $agent_id . '-' . sanitize_key(str_replace(array(' ', ':', '-'), '', $now)), $ticket_id, $now);
            } else {
                HC_Web_Push::send('agent', $agent_id, 'New support ticket assigned', 'A new customer conversation has been assigned to you.', home_url('/support-agent/?tab=assigned&ticket=' . $ticket_id), 'hc-agent-new-ticket-' . $ticket_id . '-assign-' . sanitize_key(str_replace(array(' ',':','-'), '', $now)), $ticket_id, $now);
            }
        }
        return true;
    }

    private static function auto_assign_waiting_tickets() {
        global $wpdb;
        $table = self::table();
        $waiting_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0");
        if ($waiting_count < 1) return array('status'=>'idle','waiting_unassigned'=>0);

        $assignment_default = function_exists('hc_platform_auto_assignment_default')
            ? hc_platform_auto_assignment_default('helpcenter')
            : '1';
        $auto_assignment = class_exists('HC_Core')
            ? HC_Core::get_setting('hc_ai_support_auto_assign_enabled', $assignment_default)
            : $assignment_default;
        if ((string) $auto_assignment !== '1') {
            $result = array(
                'status' => 'manual_assignment',
                'waiting_unassigned' => $waiting_count,
                'assigned_this_run' => 0,
            );
            self::save_dispatch_result($result);
            return $result;
        }

        // Use a MySQL advisory lock instead of a transient option. MySQL releases
        // this automatically if PHP exits unexpectedly, so one failed dispatch
        // cannot leave the whole queue locked for the next 30 seconds.
        $lock_key = 'hc_ai_queue_' . substr(md5($wpdb->prefix), 0, 20);
        $locked = (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,1)', $lock_key)) === '1';
        if (!$locked) {
            $result = array('status'=>'dispatch_busy','waiting_unassigned'=>$waiting_count);
            self::save_dispatch_result($result);
            return $result;
        }

        $assigned = 0;
        $status = 'checked';
        $snapshot = array();
        try {
            $snapshot = self::assignment_snapshot();
            if (empty($snapshot['online_agents'])) {
                $status = empty($snapshot['eligible_agents']) ? 'no_eligible_agents' : 'no_available_agents';
            } elseif (empty($snapshot['assignable_agents'])) {
                $status = !empty($snapshot['capacity_blocked_agents']) ? 'agents_at_capacity' : 'agents_in_cooldown';
            }

            $aging_interval = function_exists('hck_get_support_queue_aging_interval_minutes')
                ? hck_get_support_queue_aging_interval_minutes()
                : 0;
            $queue_clock = $aging_interval > 0 ? 'COALESCE(queue_started_at,created_at)' : 'created_at';
            $priority_order = function_exists('hck_get_support_queue_priority_order_sql')
                ? hck_get_support_queue_priority_order_sql($queue_clock)
                : "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC, {$queue_clock} ASC";
            $queue_query = "SELECT id FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0 ORDER BY {$priority_order},id ASC LIMIT 40";
            $ids = $aging_interval > 0
                ? $wpdb->get_col($wpdb->prepare($queue_query, current_time('mysql')))
                : $wpdb->get_col($queue_query);
            foreach ((array) $ids as $id) {
                $before = $wpdb->get_var($wpdb->prepare("SELECT assigned_agent_id FROM {$table} WHERE id=%d", (int) $id));
                if ($before === null || (int) $before > 0) continue;
                self::assign_available_agent((int) $id);
                $after = (int) $wpdb->get_var($wpdb->prepare("SELECT assigned_agent_id FROM {$table} WHERE id=%d", (int) $id));
                if ($after > 0) $assigned++;
            }
            $remaining = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0");
            if ($assigned > 0) $status = 'assigned';
            elseif ($remaining > 0 && !empty($snapshot['assignable_agents'])) $status = 'assignment_write_failed';
            $result = array(
                'status' => $status,
                'waiting_unassigned' => $remaining,
                'assigned_this_run' => $assigned,
                'eligible_agents' => (int) ($snapshot['eligible_agents'] ?? 0),
                'online_agents' => (int) ($snapshot['online_agents'] ?? 0),
                'assignable_agents' => (int) ($snapshot['assignable_agents'] ?? 0),
                'capacity_blocked_agents' => (int) ($snapshot['capacity_blocked_agents'] ?? 0),
                'cooldown_agents' => (int) ($snapshot['cooldown_agents'] ?? 0),
            );
            self::save_dispatch_result($result);
        } catch (Throwable $error) {
            $safe_message = substr(preg_replace('/[\\r\\n\\t]+/', ' ', (string) $error->getMessage()), 0, 350);
            error_log('[HelpCenter assignment] dispatch exception=' . get_class($error) . ' message=' . $safe_message);
            $result = array('status'=>'dispatch_exception','waiting_unassigned'=>$waiting_count,'error'=>$safe_message);
            self::save_dispatch_result($result);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_key));
        }
        // Keep the external Ably request outside the dispatcher advisory lock.
        if (!empty($result['assigned_this_run']) && class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload');
        return $result;
    }

    private static function reassign_offline_owned_tickets() {
        // Offline is a presence state, not an ownership change. Existing tickets remain
        // assigned to their owner until the agent returns, transfers, or a supervisor
        // explicitly force-logs them out.
        return;
    }

    public static function support_presence() {
        self::admin_nonce();
        global $wpdb;
        $user_id = get_current_user_id();
        if (!in_array($user_id, self::eligible_agent_ids(), true) && !current_user_can('manage_options')) wp_send_json_error(array('message'=>'You are not enabled as a support agent.'),403);
        $requested_available = isset($_POST['available']) ? (absint($_POST['available']) ? 1 : 0) : 0;
        $manual_toggle = !empty($_POST['manual_toggle']);
        $now = current_time('mysql');
        $presence = $wpdb->get_row($wpdb->prepare("SELECT is_available,force_logged_out FROM " . self::presence_table() . " WHERE user_id=%d", $user_id));
        // A heartbeat proves the agent is still present; it must never overwrite
        // an availability choice made in another tab or the Agent Portal.
        $available = $presence ? (int) $presence->is_available : 0;
        if ($manual_toggle) {
            $available = $requested_available;
            $wpdb->query($wpdb->prepare("INSERT INTO " . self::presence_table() . " (user_id,is_available,last_seen,force_logged_out) VALUES (%d,%d,%s,0) ON DUPLICATE KEY UPDATE is_available=VALUES(is_available),last_seen=VALUES(last_seen),force_logged_out=0", $user_id, $available, $now));
        } else {
            if ($presence && !empty($presence->force_logged_out)) $available = 0;
            $wpdb->query($wpdb->prepare("INSERT INTO " . self::presence_table() . " (user_id,is_available,last_seen) VALUES (%d,%d,%s) ON DUPLICATE KEY UPDATE last_seen=VALUES(last_seen)", $user_id, $available, $now));
        }
        if ($available) self::auto_assign_waiting_tickets();
        if ($manual_toggle && $available && function_exists('hck_dispatch_unassigned_tickets')) {
            hck_dispatch_unassigned_tickets(20, 'legacy_presence_enable');
        }
        $online = count(self::online_agent_ids());
        if ($manual_toggle && class_exists('HC_Realtime')) HC_Realtime::publish_agent_event($user_id, 'agent.presence', array('available'=>(bool)$available, 'online_agents'=>$online));
        wp_send_json_success(array('available'=>(bool)$available,'online_agents'=>$online,'server_time'=>$now));
    }

    public static function can_manage() {
        return current_user_can('manage_options') || current_user_can('hc_manage_ai_escalations');
    }

    public static function install() {
        global $wpdb;
        $ticket_table = $wpdb->prefix . 'hc_ai_escalations';
        $message_table = $wpdb->prefix . 'hc_ai_escalation_messages';
        $migration_lock = 'hc_ai_ticket_seq_' . md5($wpdb->prefix);
        $migration_acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $migration_lock));
        if ($migration_acquired !== 1) return;
        if (get_option('hc_ai_live_support_db_version') === self::DB_VERSION) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        // v21: repair installations where the physical column remained NOT NULL
        // even though the application schema has always allowed messages without
        // a browser-generated deduplication ID. This ALTER must run BEFORE the
        // legacy cleanup below, because that cleanup intentionally stores NULL.
        $existing_messages = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $message_table));
        if ($existing_messages === $message_table) {
            $client_id_column = $wpdb->get_row("SHOW COLUMNS FROM {$message_table} LIKE 'client_message_id'", ARRAY_A);
            if ($client_id_column && strtoupper((string)($client_id_column['Null'] ?? '')) !== 'YES') {
                $altered = $wpdb->query("ALTER TABLE {$message_table} MODIFY client_message_id varchar(64) NULL DEFAULT NULL");
                if ($altered === false) {
                    error_log('[HelpCenter schema migration] version=21 stage=client_message_id_nullable db_error=' . substr(preg_replace('/[\r\n\t]+/', ' ', (string)$wpdb->last_error), 0, 500));
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock));
                    return;
                }
            }
            $client_id_column = $wpdb->get_row("SHOW COLUMNS FROM {$message_table} LIKE 'client_message_id'", ARRAY_A);
            if (!$client_id_column || strtoupper((string)($client_id_column['Null'] ?? '')) !== 'YES') {
                error_log('[HelpCenter schema migration] version=21 stage=client_message_id_verify db_error=' . substr(preg_replace('/[\r\n\t]+/', ' ', (string)$wpdb->last_error), 0, 500));
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock));
                return;
            }
            $wpdb->query("UPDATE {$message_table} SET client_message_id=NULL WHERE client_message_id=''");
            $wpdb->query("UPDATE {$message_table} m INNER JOIN (SELECT ticket_id,client_message_id,MIN(id) keep_id FROM {$message_table} WHERE client_message_id IS NOT NULL AND client_message_id<>'' GROUP BY ticket_id,client_message_id HAVING COUNT(*)>1) d ON d.ticket_id=m.ticket_id AND d.client_message_id=m.client_message_id AND m.id<>d.keep_id SET m.client_message_id=NULL");
        }
        dbDelta("CREATE TABLE {$ticket_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            session_hash char(64) NOT NULL DEFAULT '',
            visitor_hash char(64) NOT NULL DEFAULT '',
            conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            visitor_name varchar(120) NOT NULL,
            visitor_email varchar(190) NOT NULL,
            issue longtext NOT NULL,
            ai_title varchar(180) NOT NULL DEFAULT '',
            status varchar(24) NOT NULL DEFAULT 'queued',
            assigned_agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            assigned_agent_name varchar(120) NOT NULL DEFAULT '',
            admin_reply longtext NULL,
            created_at datetime NOT NULL,
            queue_started_at datetime NULL,
            replied_at datetime NULL,
            accepted_at datetime NULL,
            agent_connected_at datetime NULL,
            closed_at datetime NULL,
            last_activity datetime NULL,
            last_visitor_seen_at datetime NULL,
            last_agent_seen_at datetime NULL,
            visitor_typing_at datetime NULL,
            agent_typing_at datetime NULL,
            last_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
            last_committed_sequence bigint(20) unsigned NOT NULL DEFAULT 0,
            timed_out_at datetime NULL,
            archived_from_status varchar(24) NOT NULL DEFAULT '',
            archived_at datetime NULL,
            queued_extra_messages smallint(5) unsigned NOT NULL DEFAULT 0,
            ai_summary longtext NULL,
            ai_summary_at datetime NULL,
            priority varchar(16) NOT NULL DEFAULT 'normal',
            closed_by_agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY status_created (status,created_at),
            KEY user_lookup (user_id,last_activity),
            KEY session_lookup (session_hash,status),
            KEY visitor_hash_lookup (visitor_hash,status),
            KEY session_history (session_hash,last_activity,id),
            KEY visitor_history (visitor_hash,last_activity,id),
            KEY agent_lookup (assigned_agent_id,status),
            KEY conversation_lookup (conversation_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$message_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
            ticket_sequence bigint(20) unsigned NOT NULL DEFAULT 0,
            sender_type varchar(20) NOT NULL,
            sender_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sender_name varchar(120) NOT NULL DEFAULT '',
            content longtext NOT NULL,
            attachment_path varchar(255) DEFAULT NULL,
            attachment_name varchar(255) DEFAULT NULL,
            attachment_mime varchar(120) DEFAULT NULL,
            attachment_size bigint(20) unsigned NOT NULL DEFAULT 0,
            attachment_kind varchar(20) DEFAULT NULL,
            attachment_deleted_at datetime NULL,
            client_message_id varchar(64) NULL DEFAULT NULL,
            read_by_agent_at datetime NULL,
            read_by_visitor_at datetime NULL,
            email_status varchar(16) NOT NULL DEFAULT 'not_required',
            email_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            email_attempted_at datetime NULL,
            email_sent_at datetime NULL,
            email_error text NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY ticket_order (ticket_id,id),

            KEY conversation_order (conversation_id,id),
            KEY sender_unread (ticket_id,sender_type,read_by_agent_at,read_by_visitor_at),
            UNIQUE KEY ticket_client_message (ticket_id,client_message_id)
        ) {$charset};");

        $presence_table = $wpdb->prefix . 'hc_ai_support_presence';
        dbDelta("CREATE TABLE {$presence_table} (
            user_id bigint(20) unsigned NOT NULL,
            is_available tinyint(1) NOT NULL DEFAULT 1,
            last_seen datetime NOT NULL,
            cooldown_until datetime NULL,
            force_logged_out tinyint(1) NOT NULL DEFAULT 0,
            PRIMARY KEY  (user_id),
            KEY availability_seen (is_available,last_seen)
        ) {$charset};");
        // Verify dbDelta did not restore a NOT NULL definition on older schemas.
        // Keep this explicit because dbDelta is not reliable for every existing
        // MySQL/MariaDB column-definition mismatch.
        $client_id_column = $wpdb->get_row("SHOW COLUMNS FROM {$message_table} LIKE 'client_message_id'", ARRAY_A);
        if (!$client_id_column || strtoupper((string)($client_id_column['Null'] ?? '')) !== 'YES') {
            $altered = $wpdb->query("ALTER TABLE {$message_table} MODIFY client_message_id varchar(64) NULL DEFAULT NULL");
            $client_id_column = $wpdb->get_row("SHOW COLUMNS FROM {$message_table} LIKE 'client_message_id'", ARRAY_A);
            if ($altered === false || !$client_id_column || strtoupper((string)($client_id_column['Null'] ?? '')) !== 'YES') {
                error_log('[HelpCenter schema migration] version=21 stage=client_message_id_post_dbdelta_verify db_error=' . substr(preg_replace('/[\r\n\t]+/', ' ', (string)$wpdb->last_error), 0, 500));
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock));
                return;
            }
        }
        // NULL is required for messages without a client-side deduplication key.
        $wpdb->query("UPDATE {$message_table} SET client_message_id=NULL WHERE client_message_id=''");
        $wpdb->query("UPDATE {$message_table} SET email_status='not_required' WHERE email_status='none' OR email_status=''");

        // Migrate the v60 one-reply model without deleting any existing ticket data.
        $wpdb->query("UPDATE {$ticket_table} SET status='queued' WHERE status='open'");
        $wpdb->query("UPDATE {$ticket_table} SET status='active' WHERE status IN ('accepted','replied')");
        $legacy = $wpdb->get_results("SELECT * FROM {$ticket_table} ORDER BY id ASC", ARRAY_A);
        foreach ((array) $legacy as $ticket) {
            $ticket_id = (int) $ticket['id'];
            $session_hash = (string) ($ticket['session_hash'] ?? '');
            $conversation_id = (int) ($ticket['conversation_id'] ?? 0);
            if (!$conversation_id && $session_hash) {
                $conversation_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}hc_ai_conversations WHERE session_hash=%s ORDER BY updated_at DESC LIMIT 1",
                    $session_hash
                ));
                if ($conversation_id) $wpdb->update($ticket_table, array('conversation_id' => $conversation_id), array('id' => $ticket_id), array('%d'), array('%d'));
            }
            $has_messages = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$message_table} WHERE ticket_id=%d", $ticket_id));
            if (!$has_messages && !empty($ticket['issue'])) {
                self::insert_message($ticket_id, $conversation_id, 'visitor', 0, (string) ($ticket['visitor_name'] ?? 'Visitor'), (string) $ticket['issue']);
            }
            if (!$has_messages && !empty($ticket['admin_reply'])) {
                self::insert_message($ticket_id, $conversation_id, 'agent', 0, 'Support team', (string) $ticket['admin_reply']);
            }
        }
        $wpdb->query("UPDATE {$ticket_table} SET closed_by_agent_id=assigned_agent_id WHERE status='closed' AND closed_by_agent_id=0 AND assigned_agent_id>0");
        // Backfill stable browser identity for existing tickets from their original AI conversation.
        $ai_conversation_table = $wpdb->prefix . 'hc_ai_conversations';
        $ai_conversation_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ai_conversation_table));
        if ($ai_conversation_exists === $ai_conversation_table) {
            $wpdb->query("UPDATE {$ticket_table} t INNER JOIN {$ai_conversation_table} c ON c.id=t.conversation_id SET t.visitor_hash=c.visitor_hash WHERE (t.visitor_hash='' OR t.visitor_hash IS NULL) AND c.visitor_hash<>''");
        }
        // Backfill first-assignment evidence for older tickets. Once assigned, a conversation must never auto-convert due to an agent taking time to reply.
        $wpdb->query("UPDATE {$ticket_table} SET accepted_at=COALESCE(last_agent_seen_at,created_at) WHERE assigned_agent_id>0 AND accepted_at IS NULL");
        // Preserve evidence of an actual agent reply in older conversations. Assignment/claim alone is not a connection.
        $wpdb->query("UPDATE {$ticket_table} t SET agent_connected_at=(SELECT MIN(m.created_at) FROM {$message_table} m WHERE m.ticket_id=t.id AND m.sender_type='agent' AND m.sender_user_id>0) WHERE t.agent_connected_at IS NULL AND EXISTS (SELECT 1 FROM {$message_table} m2 WHERE m2.ticket_id=t.id AND m2.sender_type='agent' AND m2.sender_user_id>0)");
        // Older versions updated last_agent_seen_at when an agent actually opened the chat; a claim alone writes the same timestamp as accepted_at.
        $wpdb->query("UPDATE {$ticket_table} SET agent_connected_at=last_agent_seen_at WHERE agent_connected_at IS NULL AND last_agent_seen_at IS NOT NULL AND accepted_at IS NOT NULL AND last_agent_seen_at>accepted_at");
        // Migrate legacy read timestamps into per-message receipts once. New
        // receipts are written only after the corresponding message is visible.
        $wpdb->query("UPDATE {$message_table} m INNER JOIN {$ticket_table} t ON t.id=m.ticket_id SET m.read_by_agent_at=t.last_agent_seen_at WHERE m.sender_type='visitor' AND m.read_by_agent_at IS NULL AND t.last_agent_seen_at IS NOT NULL AND m.created_at<=t.last_agent_seen_at");
        // Older versions counted only extra replies. Include the initial concern in the new three-message total.
        $wpdb->query("UPDATE {$ticket_table} SET queued_extra_messages=LEAST(3,queued_extra_messages+1) WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0 AND accepted_at IS NULL AND agent_connected_at IS NULL");
        // Re-time existing, not-yet-connected conversations using the configured handoff wait.
        $waiting_rows=$wpdb->get_results("SELECT id,status,queue_started_at,accepted_at,created_at FROM {$ticket_table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0 AND accepted_at IS NULL AND agent_connected_at IS NULL");
        foreach ((array)$waiting_rows as $waiting_row) {
            $started=self::mysql_timestamp($waiting_row->queue_started_at ?: $waiting_row->created_at);
            $legacy_pending = !empty($waiting_row->status) && $waiting_row->status==='pending_email';
            if (!$started && !$legacy_pending) continue;
            wp_clear_scheduled_hook('hc_ai_escalation_timeout',array((int)$waiting_row->id));
            if ($legacy_pending || !self::handoff_waits_for_assignment()) {
                $due=$legacy_pending?time()+5:max(time()+5,$started+self::handoff_timeout_minutes()*MINUTE_IN_SECONDS);
                wp_schedule_single_event($due,'hc_ai_escalation_timeout',array((int)$waiting_row->id));
            }
        }
        // Backfill under the migration advisory lock and verify every write.
        // A failed backfill/index must leave the DB version unchanged for retry.
        $legacy_rows = $wpdb->get_results("SELECT id,ticket_id,ticket_sequence FROM {$message_table} ORDER BY ticket_id ASC,id ASC", ARRAY_A);
        if ($legacy_rows === null) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $ticket_sequences = array();
        foreach ((array)$legacy_rows as $legacy_row) { $tid=(int)$legacy_row['ticket_id']; if(!isset($ticket_sequences[$tid]))$ticket_sequences[$tid]=0; $ticket_sequences[$tid]=max($ticket_sequences[$tid],(int)$legacy_row['ticket_sequence']); }
        foreach ((array)$legacy_rows as $legacy_row) {
            $tid=(int)$legacy_row['ticket_id'];
            if ((int)$legacy_row['ticket_sequence'] > 0) continue;
            $ticket_sequences[$tid]++;
            if ($wpdb->update($message_table, array('ticket_sequence'=>$ticket_sequences[$tid]), array('id'=>(int)$legacy_row['id'],'ticket_sequence'=>0), array('%d'), array('%d','%d')) === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        }
        foreach ($ticket_sequences as $tid=>$last_sequence) if ($wpdb->query($wpdb->prepare("UPDATE {$ticket_table} SET last_committed_sequence=GREATEST(last_committed_sequence,%d) WHERE id=%d", $last_sequence, $tid)) === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $remaining=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$message_table} WHERE ticket_sequence=0");
        $duplicates=(int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT ticket_id,ticket_sequence FROM {$message_table} GROUP BY ticket_id,ticket_sequence HAVING COUNT(*)>1) hc_ticket_seq_dupes");
        if ($remaining !== 0 || $duplicates !== 0) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $ticket_indexes = $wpdb->get_results("SHOW INDEX FROM {$message_table} WHERE Key_name='ticket_sequence'", ARRAY_A);
        if (!$ticket_indexes && $wpdb->query("ALTER TABLE {$message_table} ADD UNIQUE KEY ticket_sequence (ticket_id,ticket_sequence)") === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $ticket_indexes = $wpdb->get_results("SHOW INDEX FROM {$message_table} WHERE Key_name='ticket_sequence'", ARRAY_A);
        if (!$ticket_indexes) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        update_option('hc_ai_live_support_db_version', self::DB_VERSION, false);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock));
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'hc_ai_escalations';
    }

    private static function messages_table() {
        global $wpdb;
        return $wpdb->prefix . 'hc_ai_escalation_messages';
    }

    private static function public_nonce() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'hc_ai_public')) {
            wp_send_json_error(array('message' => 'Please refresh the chat and try again.'), 403);
        }
    }

    private static function admin_nonce() {
        // The legacy wp-admin Human Support endpoints are supervisor-only.
        // Support agents use the isolated Agent Portal endpoints, which enforce
        // per-ticket assignment. A shared support capability is not admin access.
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['nonce'] ?? '', 'hc_nonce')) {
            wp_send_json_error(array('message' => 'Supervisor permission is required for the legacy Human Support administration endpoints.'), 403);
        }
    }

    public static function ticket_for_session($session_hash, $visitor_hash = '') {
        if (!$session_hash && !$visitor_hash) return null;
        global $wpdb;
        // When a session ID is available, it is the authoritative ticket
        // association. Do not let a different active ticket belonging to the
        // same visitor hash win an OR query merely because it has newer activity.
        if ($session_hash) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM " . self::table() . " WHERE session_hash=%s AND status NOT IN ('closed','archived','converted') ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 1",
                (string)$session_hash
            ));
        }
        if ($visitor_hash) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM " . self::table() . " WHERE visitor_hash=%s AND status NOT IN ('closed','archived','converted') ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 1",
                (string)$visitor_hash
            ));
        }
        return null;
    }

    private static function current_conversation_id($session_hash) {
        global $wpdb;
        if (!$session_hash) return 0;
        $table = $wpdb->prefix . 'hc_ai_conversations';
        $id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE session_hash=%s ORDER BY updated_at DESC,id DESC LIMIT 1",
            $session_hash
        ));
        if ($id) $wpdb->update($table, array('status'=>'active','updated_at'=>current_time('mysql')), array('id'=>$id), array('%s','%s'), array('%d'));
        return $id;
    }

    /**
     * Return only AI turns from the exact conversation that initiated this
     * HelpCenter handoff. Other chats sharing a session, visitor hash, or user
     * account belong in customer history, not in this ticket transcript.
     */
    public static function get_ticket_ai_history($ticket, $after_id = 0, $limit = 1000, $latest = false, $before_id = 0, $after_sequence = null, $before_sequence = null) {
        global $wpdb;
        if (!$ticket || !is_object($ticket) || empty($ticket->conversation_id)) return array();
        $message_table = $wpdb->prefix . 'hc_ai_messages';
        $conversation_id = (int) $ticket->conversation_id;
        $limit = max(1, min(2000, (int) $limit));
        $after_id = max(0, (int) $after_id);
        $before_id = max(0, (int) $before_id);

        // AI handoff history is scoped to the exact conversation_id already
        // bound to the authorized support ticket. D1 only supplies rows here;
        // all ownership checks remain in the calling WordPress endpoint.
        if (function_exists('hck_cf_live_get_records') && get_option('hck_cf_live_reads_enabled', '0') === '1') {
            $d1_args = array('limit'=>min(200,$limit),'roles'=>array('user','assistant'));
            $mode = 'from_start';
            if ($after_sequence !== null) {
                $mode = 'after_sort';
                $d1_args['after_sort'] = max(0,(int)$after_sequence);
            } elseif ($before_sequence !== null && (int)$before_sequence > 0) {
                $mode = 'before_sort';
                $d1_args['before_sort'] = (int)$before_sequence;
            } elseif ($before_id > 0) {
                $mode = 'before_id';
                $d1_args['before_id'] = $before_id;
                $d1_args['order_by_id'] = true;
            } elseif ($latest && $after_id <= 0) {
                $mode = 'latest';
                $d1_args['latest'] = true;
            } elseif ($after_id > 0) {
                // Preserve the established overlap used to recover messages
                // that may have committed out of AUTO_INCREMENT order.
                $mode = 'after_id';
                $d1_args['after_id'] = max(0,$after_id - 250);
                $d1_args['order_by_id'] = true;
            }

            // The Worker intentionally caps one D1 response at 200 rows.
            // Page sequentially to satisfy this method's larger legacy limits
            // without returning a silently truncated handoff transcript.
            $target = ($mode === 'after_id') ? min(2250,$limit + 250) : $limit;
            $output = array();
            $d1_failed = false;
            for ($page = 0; $page < 12 && count($output) < $target; $page++) {
                $page_args = $d1_args;
                $page_limit = min(200,$target - count($output));
                $page_args['limit'] = $page_limit;
                $page_rows = hck_cf_live_get_records('hc_ai_message', (string)$conversation_id, $page_args);
                if (is_wp_error($page_rows)) { $d1_failed = true; break; }

                $page_output = array();
                foreach ((array)$page_rows as $d1_row) {
                    $row = get_object_vars($d1_row);
                    if (in_array((string)($row['role'] ?? ''), array('user','assistant'), true)) $page_output[] = $row;
                }
                if (!$page_output) break;

                if (in_array($mode,array('before_sort','before_id','latest'),true)) {
                    $output = array_merge($page_output,$output);
                } else {
                    $output = array_merge($output,$page_output);
                }

                if (count($page_output) < $page_limit || count($output) >= $target) break;
                $first = $page_output[0];
                $last = $page_output[count($page_output)-1];
                if ($mode === 'before_sort' || $mode === 'latest') {
                    $cursor = (int)($first['conversation_sequence'] ?? 0);
                    if ($cursor <= 0) break;
                    $d1_args['before_sort'] = $cursor;
                    unset($d1_args['latest']);
                    $mode = 'before_sort';
                } elseif ($mode === 'before_id') {
                    $cursor = (int)($first['id'] ?? 0);
                    if ($cursor <= 0) break;
                    $d1_args['before_id'] = $cursor;
                } elseif ($mode === 'after_sort') {
                    $cursor = (int)($last['conversation_sequence'] ?? 0);
                    if ($cursor <= 0) break;
                    $d1_args['after_sort'] = $cursor;
                } elseif ($mode === 'after_id') {
                    $cursor = (int)($last['id'] ?? 0);
                    if ($cursor <= 0) break;
                    $d1_args['after_id'] = $cursor;
                } else {
                    $cursor = (int)($last['conversation_sequence'] ?? 0);
                    if ($cursor <= 0) break;
                    $d1_args['after_sort'] = $cursor;
                    $mode = 'after_sort';
                }
            }
            if (!$d1_failed) return $output;
            // A partial D1 history is never returned as if complete. Use the
            // full authoritative MySQL query below if any page failed.
        }

        if ($after_sequence !== null) {
            $after_sequence = max(0, (int)$after_sequence);
            $sql = $wpdb->prepare(
                "SELECT id,conversation_id,conversation_sequence,role,content,created_at FROM {$message_table} WHERE conversation_id=%d AND conversation_sequence>%d AND role IN ('user','assistant') ORDER BY conversation_sequence ASC LIMIT %d",
                $conversation_id, $after_sequence, $limit
            );
            return (array)$wpdb->get_results($sql, ARRAY_A);
        }
        if ($before_sequence !== null && (int)$before_sequence > 0) {
            $sql = $wpdb->prepare(
                "SELECT id,conversation_id,conversation_sequence,role,content,created_at FROM {$message_table} WHERE conversation_id=%d AND conversation_sequence<%d AND role IN ('user','assistant') ORDER BY conversation_sequence DESC LIMIT %d",
                $conversation_id, (int)$before_sequence, $limit
            );
            return array_reverse((array) $wpdb->get_results($sql, ARRAY_A));
        }
        if ($before_id > 0) {
            $sql = $wpdb->prepare(
                "SELECT id,conversation_id,conversation_sequence,role,content,created_at FROM {$message_table} WHERE conversation_id=%d AND id<%d AND role IN ('user','assistant') ORDER BY id DESC LIMIT %d",
                $conversation_id, $before_id, $limit
            );
            return array_reverse((array) $wpdb->get_results($sql, ARRAY_A));
        }
        if ($latest && $after_id <= 0) {
            $sql = $wpdb->prepare(
                "SELECT id,conversation_id,conversation_sequence,role,content,created_at FROM {$message_table} WHERE conversation_id=%d AND role IN ('user','assistant') ORDER BY conversation_sequence DESC LIMIT %d",
                $conversation_id, $limit
            );
            return array_reverse((array) $wpdb->get_results($sql, ARRAY_A));
        }
        // A small overlap closes the common AUTO_INCREMENT/commit-order race.
        // Consumers reconcile by stable AI message ID; the cursor remains monotonic.
        $query_after = max(0, $after_id - 250);
        $sql = $wpdb->prepare(
            "SELECT id,conversation_id,conversation_sequence,role,content,created_at FROM {$message_table} WHERE conversation_id=%d AND id>%d AND role IN ('user','assistant') ORDER BY id ASC LIMIT %d",
            $conversation_id, $query_after, min(2250, $limit + 250)
        );
        return (array) $wpdb->get_results($sql, ARRAY_A);
    }

    public static function insert_message($ticket_id, $conversation_id, $sender_type, $sender_user_id, $sender_name, $content, $client_id = '', &$was_duplicate = null, $email_status = 'not_required', $update_ticket = true, $publish_event = true, $extra_fields = array(), $expected_assigned_agent_id = null, &$ownership_conflict = null) {
        global $wpdb;
        $was_duplicate = false;
        if ($ownership_conflict !== null) $ownership_conflict = false;
        $content = trim((string) $content);
        $extra_fields=is_array($extra_fields)?$extra_fields:array();
        if ($content === '' && empty($extra_fields['attachment_name'])) return 0;
        if (in_array($sender_type, array('agent','internal_note'), true) && absint($sender_user_id)) {
            $sender_user = get_userdata(absint($sender_user_id));
            $sender_is_supervisor = $sender_user && (
                user_can($sender_user, 'manage_options')
                || user_can($sender_user, 'hc_manage_support_team')
                || in_array('hc_support_manager', (array) $sender_user->roles, true)
            );
            if (!$sender_is_supervisor && (!class_exists('HC_Agent_Team_Management')
                || HC_Agent_Team_Management::is_queue_excluded(absint($sender_user_id), 'helpcenter'))) {
                return 0;
            }
        }

        $expected_agent_id = $expected_assigned_agent_id !== null ? absint($expected_assigned_agent_id) : null;
        if ($expected_assigned_agent_id !== null && !$expected_agent_id) return 0;

        $table = self::messages_table();
        // Preserve the fast idempotency path for legacy callers. Agent writes
        // defer this lookup until after the parent ticket row is locked so an
        // old assignee cannot use a retry to bypass a just-completed transfer.
        if ($client_id !== '' && $expected_agent_id === null) {
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                (int) $ticket_id, $client_id
            ));
            if ($existing) { $was_duplicate = true; return $existing; }
        }

        $now = current_time('mysql');
        $owns_transaction=(bool)$update_ticket;
        if($owns_transaction && $wpdb->query('START TRANSACTION')===false)return 0;

        // Lock the stable parent record first. The row contains both the
        // sequence counter and current assignment, so ownership and message
        // sequencing are validated under the same lock.
        $parent=$wpdb->get_row($wpdb->prepare(
            "SELECT id,last_committed_sequence,assigned_agent_id,status FROM " . self::table() . " WHERE id=%d FOR UPDATE",
            (int)$ticket_id
        ));
        if(!$parent) {
            if($owns_transaction)$wpdb->query('ROLLBACK');
            return 0;
        }
        if($expected_agent_id !== null
            && ((int)$parent->assigned_agent_id !== $expected_agent_id
                || in_array((string)$parent->status,array('closed','archived','converted'),true))) {
            if ($ownership_conflict !== null) $ownership_conflict = true;
            if($owns_transaction)$wpdb->query('ROLLBACK');
            return 0;
        }

        if ($client_id !== '' && $expected_agent_id !== null) {
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                (int) $ticket_id, $client_id
            ));
            if ($existing) {
                $was_duplicate = true;
                if($owns_transaction && $wpdb->query('COMMIT')===false) {
                    $wpdb->query('ROLLBACK');
                    return 0;
                }
                return $existing;
            }
        }

        $ticket_sequence=(int)$parent->last_committed_sequence+1;
        $sequence_updated=$wpdb->query($wpdb->prepare(
            "UPDATE " . self::table() . " SET last_committed_sequence=%d WHERE id=%d",
            $ticket_sequence,(int)$ticket_id
        ));
        if($sequence_updated===false) {
            error_log('[HelpCenter sequence writer] stage=parent_sequence_update ticket_id='.(int)$ticket_id.' db_error='.substr(preg_replace('/[\r\n\t]+/',' ',(string)$wpdb->last_error),0,500));
            if($owns_transaction)$wpdb->query('ROLLBACK');
            return 0;
        }

        // A missing client ID is normal for internally-created messages (for
        // example the initial escalation message and legacy backfills). Some
        // production databases still have a NOT NULL column until v21 completes;
        // give these rows a deterministic per-ticket/per-sequence key as a second
        // line of defence. The parent-row lock makes this key unique per ticket.
        $stored_client_id = sanitize_text_field((string)$client_id);
        if ($stored_client_id === '') $stored_client_id = 'hc-auto-' . (int)$ticket_id . '-' . (int)$ticket_sequence;
        $message_data=array_merge(array(
            'ticket_id' => (int) $ticket_id,
            'conversation_id' => (int) $conversation_id,
            'ticket_sequence' => $ticket_sequence,
            'sender_type' => sanitize_key($sender_type),
            'sender_user_id' => (int) $sender_user_id,
            'sender_name' => mb_substr(sanitize_text_field($sender_name), 0, 120),
            'content' => mb_substr($content, 0, 5000),
            'client_message_id' => $stored_client_id,
            'email_status' => in_array($email_status, array('pending','not_required'), true) ? $email_status : 'not_required',
            'created_at' => $now,
        ),$extra_fields);
        $inserted = $wpdb->insert($table, $message_data);
        $message_id = $inserted ? (int) $wpdb->insert_id : 0;
        if (!$message_id) error_log('[HelpCenter sequence writer] stage=message_insert ticket_id='.(int)$ticket_id.' db_error='.substr(preg_replace('/[\r\n\t]+/',' ',(string)$wpdb->last_error),0,500));
        if (!$message_id && $client_id !== '') {
            // A parallel request may have inserted the same client ID after our first lookup.
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                (int) $ticket_id, $client_id
            ));
            if ($existing) { if($owns_transaction)$wpdb->query('ROLLBACK'); $was_duplicate = true; return $existing; }
        }
        if ($message_id) {
            // Persist push intent in the same transaction as the message whenever
            // the caller owns a transaction (or is already inside its own).
            if (class_exists('HC_Web_Push')) {
                $ticket_row=$wpdb->get_row($wpdb->prepare('SELECT assigned_agent_id FROM '.self::table().' WHERE id=%d',(int)$ticket_id));
                $snippet=wp_trim_words(wp_strip_all_tags($content),22,'…');if($snippet===''&&!empty($extra_fields['attachment_name']))$snippet='Shared an attachment: '.sanitize_text_field($extra_fields['attachment_name']);
                if($sender_type==='visitor'&&$ticket_row&&(int)$ticket_row->assigned_agent_id>0)HC_Web_Push::send('agent',(int)$ticket_row->assigned_agent_id,'New customer reply',$snippet,home_url('/support-agent/?tab=assigned&ticket='.(int)$ticket_id),'hc-agent-reply-'.$ticket_id.'-'.$message_id,(int)$ticket_id,$now);
                elseif($sender_type==='agent')HC_Web_Push::send('customer',(int)$ticket_id,'New support reply',$snippet,home_url('/helpcenter/?hc_support_ticket='.(int)$ticket_id),'hc-customer-ticket-'.$ticket_id.'-'.$message_id,(int)$ticket_id,$now);
            }
            // Message and ticket cursor/activity move together for normal visitor
            // and agent message writes. Delivery happens only after COMMIT.
            if ($update_ticket) {
                $update_sql = "UPDATE " . self::table() . " SET last_message_id=GREATEST(last_message_id,%d), last_activity=GREATEST(COALESCE(last_activity,%s),%s) WHERE id=%d";
                $update_args = array($message_id, $now, $now, (int)$ticket_id);
                if ($expected_agent_id !== null) {
                    $update_sql .= " AND assigned_agent_id=%d AND status NOT IN ('closed','archived','converted')";
                    $update_args[] = $expected_agent_id;
                }
                $updated=$wpdb->query($wpdb->prepare($update_sql,$update_args));
                if($updated===false || ($expected_agent_id !== null && $updated===0)){$wpdb->query('ROLLBACK');return 0;}
                if (function_exists('hck_cf_live_enqueue_record')) {
                    hck_cf_live_enqueue_record('hc_message', $message_id);
                    hck_cf_live_enqueue_record('hc_conversation', $ticket_id);
                }
                if($publish_event&&class_exists('HC_Realtime')&&!HC_Realtime::enqueue_ticket_event((int)$ticket_id,'message.created',$message_id)){$wpdb->query('ROLLBACK');return 0;}
                if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 0;}
                if($publish_event&&class_exists('HC_Realtime'))HC_Realtime::schedule_outbox_flush();
            }
            if (!$update_ticket && function_exists('hck_cf_live_enqueue_record')) {
                // The caller owns the surrounding transaction; enqueue before it commits.
                hck_cf_live_enqueue_record('hc_message', $message_id);
                hck_cf_live_enqueue_record('hc_conversation', $ticket_id);
            }
            if ($publish_event && !$owns_transaction && class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event((int)$ticket_id, 'message.created', $message_id);
            if (in_array((string)$sender_type, array('visitor','agent'), true) && !wp_next_scheduled('hc_agent_generate_handover_summary', array((int)$ticket_id))) {
                wp_schedule_single_event(time() + 30, 'hc_agent_generate_handover_summary', array((int)$ticket_id));
            }
        } elseif($owns_transaction) {
            $wpdb->query('ROLLBACK');
        }
        return $message_id;
    }
    private static function format_message($row, $session_id = '', $session_hash_override = '') {
        $out = array(
            'id' => (int) $row->id,
            'ticket_sequence' => (int) ($row->ticket_sequence ?? 0),
            'client_message_id' => (string) ($row->client_message_id ?? ''),
            'sender_type' => (string) $row->sender_type,
            'sender_user_id' => (int) $row->sender_user_id,
            'sender_name' => (string) $row->sender_name,
            'content' => (string) $row->content,
            'created_at' => (string) $row->created_at,
            'avatar_url' => !empty($row->sender_user_id) ? get_avatar_url((int)$row->sender_user_id, array('size'=>48)) : '',
        );
        if (!empty($row->attachment_name)) {
            $attachment = array('name'=>(string)$row->attachment_name,'mime'=>(string)$row->attachment_mime,'size'=>(int)$row->attachment_size,'kind'=>(string)$row->attachment_kind,'expired'=>empty($row->attachment_path) && !empty($row->attachment_deleted_at));
            if (!empty($row->attachment_path)) {
                $attachment['url'] = self::signed_preview_url((int)$row->ticket_id, (int)$row->id, $session_id, $session_hash_override);
            }
            $out['attachment'] = $attachment;
        }
        return $out;
    }

    private static function mysql_timestamp($value) {
        if (!$value) return 0;
        try { $date = date_create_from_format('Y-m-d H:i:s', (string) $value, wp_timezone()); return $date ? $date->getTimestamp() : 0; }
        catch (Exception $e) { return 0; }
    }

    /**
     * Deliver a single agent message only when its ticket is in email-follow-up mode.
     * The database state acts as a small outbox so failed wp_mail calls can be retried.
     */
    private static function deliver_email_message($message_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT m.*,t.visitor_name,t.visitor_email,t.status AS ticket_status FROM " . self::messages_table() . " m INNER JOIN " . self::table() . " t ON t.id=m.ticket_id WHERE m.id=%d",
            (int)$message_id
        ));
        if (!$row || $row->sender_type !== 'agent' || !in_array((string)$row->email_status, array('pending','failed','sending'), true)) return null;
        if ($row->ticket_status === 'converted') { $wpdb->update(self::messages_table(),array('email_status'=>'cancelled','email_error'=>'Conversation was moved to the HCK ticket portal; email replies are no longer used.'),array('id'=>(int)$message_id),array('%s','%s'),array('%d')); return false; }
        $now = current_time('mysql');
        $stale = wp_date('Y-m-d H:i:s', time() - 300);
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE " . self::messages_table() . " SET email_status='sending',email_attempts=email_attempts+1,email_attempted_at=%s,email_error=NULL WHERE id=%d AND email_attempts<5 AND (email_status IN ('pending','failed') OR (email_status='sending' AND (email_attempted_at IS NULL OR email_attempted_at<%s)))",
            $now, (int)$message_id, $stale
        ));
        if (!$claimed) {
            $status = (string)$wpdb->get_var($wpdb->prepare("SELECT email_status FROM " . self::messages_table() . " WHERE id=%d", (int)$message_id));
            return $status === 'sent';
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::messages_table() . " WHERE id=%d", (int)$message_id));
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT visitor_name,visitor_email FROM " . self::table() . " WHERE id=%d", (int)$row->ticket_id));
        if (!$ticket) { $wpdb->update(self::messages_table(), array('email_status'=>'failed','email_error'=>'Support ticket record was not found.'), array('id'=>(int)$message_id), array('%s','%s'), array('%d')); return false; }
        $attempt = (int)$row->email_attempts;
        $attachments = array();
        $temporary_attachments = array();
        $ticket_id = (int) $row->ticket_id;
        $customer_name = (string) ($ticket->visitor_name ?: 'there');
        $subject_template = (string) get_option('hc_escalation_pending_reply_subject', 'New reply to your Help Center support request #{ticket_id}');
        $body_template = (string) get_option('hc_escalation_pending_reply_body', "Hello {customer_name},\n\n{message}\n\nThis ticket is in email follow-up mode. Further updates from our support team will be sent to this email address.\n\nTicket #{ticket_id}");
        $replace = array('{customer_name}' => $customer_name, '{message}' => (string) $row->content, '{ticket_id}' => (string) $ticket_id);
        $subject = str_replace('{ticket_id}', (string) $ticket_id, $subject_template);
        $body = str_replace(array_keys($replace), array_values($replace), $body_template);
        if (!empty($row->attachment_path)) {
            $path = self::attachment_absolute_path($row->attachment_path);
            if (is_string($path) && strpos($path, 'r2://') === 0 && function_exists('hck_r2_get_object')) {
                $bytes = hck_r2_get_object(substr($path, 5));
                if (!is_wp_error($bytes)) {
                    $tmp = wp_tempnam($row->attachment_name ?: 'hc-attachment');
                    if ($tmp && file_put_contents($tmp, $bytes) !== false) {
                        $path = $tmp;
                        $temporary_attachments[] = $tmp;
                    } else {
                        // wp_tempnam() creates the file before its contents are written.
                        if ($tmp && is_file($tmp)) @unlink($tmp);
                        $path = false;
                    }
                } else {
                    $path = false;
                }
            }
            if ($path && is_file($path)) {
                $attachments[] = $path;
                $subject_template = (string) get_option('hc_escalation_pending_attachment_subject', 'File attached to your Help Center support request #{ticket_id}');
                $body_template = (string) get_option('hc_escalation_pending_attachment_body', "Hello {customer_name},\n\nOur support team sent you the file: {attachment_name}. Please find it attached.\n\nTicket #{ticket_id}");
                $attachment_values = array(
                    '{customer_name}' => $customer_name,
                    '{attachment_name}' => (string) $row->attachment_name,
                    '{ticket_id}' => (string) $ticket_id,
                );
                $subject = str_replace('{ticket_id}', (string) $ticket_id, $subject_template);
                $body = str_replace(array_keys($attachment_values), array_values($attachment_values), $body_template);
            } else {
                $body .= "\n\nAttachment " . (string)$row->attachment_name . " is currently unavailable. Please contact our support team if you need it resent.";
            }
        }
        $sent = false;
        try {
            $sent = $ticket && is_email($ticket->visitor_email)
                ? wp_mail($ticket->visitor_email, $subject, $body, array(), $attachments)
                : false;
        } catch (Throwable $exception) {
            error_log('[HelpCenter email] Attachment email delivery threw an exception for message ' . (int)$message_id . ': ' . $exception->getMessage());
            $sent = false;
        } finally {
            // Always remove private R2 copies, even when a mail hook throws.
            foreach ($temporary_attachments as $temporary_file) {
                if (is_file($temporary_file)) @unlink($temporary_file);
            }
        }
        if ($sent) {
            $wpdb->update(self::messages_table(), array('email_status'=>'sent','email_sent_at'=>current_time('mysql'),'email_error'=>null), array('id'=>(int)$message_id), array('%s','%s','%s'), array('%d'));
            return true;
        }
        $wpdb->update(self::messages_table(), array('email_status'=>'failed','email_error'=>'WordPress mail transport did not confirm delivery.'), array('id'=>(int)$message_id), array('%s','%s'), array('%d'));
        if ($attempt < 5) {
            wp_schedule_single_event(time() + min(900, 60 * $attempt), 'hc_ai_support_retry_message_email', array((int)$message_id));
        }
        return false;
    }

    public static function retry_message_email($message_id) {
        self::deliver_email_message((int)$message_id);
    }

    private static function retry_due_email_messages() {
        global $wpdb;
        $stale = wp_date('Y-m-d H:i:s', time() - 300);
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT m.id FROM " . self::messages_table() . " m INNER JOIN " . self::table() . " t ON t.id=m.ticket_id WHERE t.status IN ('pending_email','closed') AND m.sender_type='agent' AND m.email_attempts<5 AND (m.email_status IN ('pending','failed','sending') AND (m.email_attempted_at IS NULL OR m.email_attempted_at<%s)) LIMIT 20",
            $stale
        ));
        foreach ((array)$ids as $id) self::deliver_email_message((int)$id);
    }

    private static function maybe_timeout($ticket) {
        if (!$ticket || in_array($ticket->status,array('converted','closed'),true)) return $ticket;
        $legacy_followup = $ticket->status === 'pending_email';
        if (!empty($ticket->assigned_agent_id) || !empty($ticket->accepted_at) || !empty($ticket->agent_connected_at)) return $ticket;
        $prejoin = in_array($ticket->status,array('queued','active','waiting_agent','waiting_customer'),true) && empty($ticket->agent_connected_at);
        if (!$legacy_followup && (!$prejoin || self::handoff_waits_for_assignment())) return $ticket;
        // Legacy pending_email conversations are migrated immediately. New requests
        // use the configured wait from their original queue start, not from later messages.
        if (!$legacy_followup) {
            $created=self::mysql_timestamp($ticket->queue_started_at ?: $ticket->created_at);
            if (!$created || time() < $created + (self::handoff_timeout_minutes() * MINUTE_IN_SECONDS)) return $ticket;
        }
        if (class_exists('HCK_HelpCenter_Integration')) {
            $result=HCK_HelpCenter_Integration::auto_convert((int)$ticket->id);
            if (!is_wp_error($result)) {
                global $wpdb;
                $fresh=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d',(int)$ticket->id));
                return $fresh ?: $ticket;
            }
            if (in_array($result->get_error_code(),array('agent_joined','agent_assigned'),true)) return $ticket;
            error_log('[HelpCenter] Automatic HCK follow-up conversion will retry for conversation '.(int)$ticket->id.': '.$result->get_error_message());
            if (!wp_next_scheduled('hc_ai_escalation_timeout',array((int)$ticket->id))) wp_schedule_single_event(time()+60,'hc_ai_escalation_timeout',array((int)$ticket->id));
            return $ticket;
        }
        error_log('[HelpCenter] HCK integration is unavailable; cannot convert timed-out conversation '.(int)$ticket->id);
        if (!wp_next_scheduled('hc_ai_escalation_timeout',array((int)$ticket->id))) wp_schedule_single_event(time()+60,'hc_ai_escalation_timeout',array((int)$ticket->id));
        return $ticket;
    }

    private static function is_recent($value, $seconds) {
        $ts = self::mysql_timestamp($value);
        return $ts > 0 && (time() - $ts) <= (int) $seconds;
    }

    public static function visitor_typing() {
        self::public_nonce();
        global $wpdb;
        $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $hash = HC_AI_Platform::session_hash($session);
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $typing = !empty($_POST['typing']);
        if (!$hash || !$ticket_id) wp_send_json_error(array('message' => 'Conversation not found.'), 404);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d AND session_hash=%s", $ticket_id, $hash));
        if (!$ticket || $ticket->status === 'closed') wp_send_json_error(array('message' => 'This support conversation is closed.'), 403);
        if ($apply_timeout) $ticket = self::maybe_timeout($ticket);
        if (in_array($ticket->status, array('pending_email','converted'), true)) wp_send_json_error(array('message' => $ticket->status === 'converted' ? 'This conversation has been moved to the ticket portal. Please use the secure ticket link sent to your email.' : 'This chat has moved to email follow-up.', 'converted' => $ticket->status === 'converted'), 403);
        $now = $typing ? current_time('mysql') : null;
        $wpdb->update(self::table(), array('visitor_typing_at' => $now, 'last_visitor_seen_at' => current_time('mysql')), array('id' => $ticket_id), array('%s','%s'), array('%d'));
        if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($ticket_id, 'typing.visitor', 0, array('typing'=>(bool)$typing));
        wp_send_json_success(array('typing' => $typing));
    }

    public static function admin_typing() {
        self::admin_nonce();
        global $wpdb;
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $typing = !empty($_POST['typing']);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT id,status,assigned_agent_id FROM " . self::table() . " WHERE id=%d", $ticket_id));
        if (!$ticket || in_array($ticket->status, array('closed','converted'), true)) wp_send_json_error(array('message' => 'This ticket is closed, converted, or unavailable.'), 404);
        if ((int) $ticket->assigned_agent_id !== get_current_user_id()) wp_send_json_error(array('message' => 'Only the assigned agent can update typing status.'), 403);
        $now = $typing ? current_time('mysql') : null;
        $wpdb->update(self::table(), array('agent_typing_at' => $now, 'last_agent_seen_at' => current_time('mysql'), 'agent_connected_at' => current_time('mysql')), array('id' => $ticket_id), array('%s','%s','%s'), array('%d'));
        if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($ticket_id, 'typing.agent', 0, array('typing'=>(bool)$typing));
        wp_send_json_success(array('typing' => $typing));
    }

    public static function admin_conversations_live() {
        self::admin_nonce();
        global $wpdb;
        $table = $wpdb->prefix . 'hc_ai_conversations';
        $messages = $wpdb->prefix . 'hc_ai_messages';
        $tickets_table = self::table();
        $ticket_messages_table = self::messages_table();
        $users = $wpdb->users;
        $q = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
        $page = max(1, absint($_POST['page'] ?? 1));
        $per_page = max(1, min(50, absint($_POST['per_page'] ?? 10)));
        $sort_by = sanitize_key($_POST['sort_by'] ?? 'updated');
        $sort_dir = strtoupper(sanitize_key($_POST['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $sort_map = array(
            'updated' => 'c.updated_at', 'created' => 'c.created_at', 'id' => 'c.id',
            'messages' => 'message_count', 'username' => 'COALESCE(NULLIF(u.display_name,\'\'),u.user_login)',
        );
        $order_sql = $sort_map[$sort_by] ?? 'c.updated_at';
        $where = '1=1'; $args = array();
        if ($q !== '') {
            $like = '%' . $wpdb->esc_like($q) . '%';
            $ticket_search = ltrim($q, "# \t\n\r\0\x0B");
            $ticket_like = '%' . $wpdb->esc_like($ticket_search) . '%';
            $where .= " AND (CAST(c.id AS CHAR) LIKE %s OR CAST(c.user_id AS CHAR) LIKE %s OR c.title LIKE %s OR c.visitor_hash LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s OR c.created_at LIKE %s OR c.updated_at LIKE %s OR EXISTS (SELECT 1 FROM {$tickets_table} stq WHERE (stq.conversation_id=c.id OR (c.session_hash<>'' AND stq.session_hash=c.session_hash) OR (c.visitor_hash<>'' AND stq.visitor_hash=c.visitor_hash)) AND CAST(stq.id AS CHAR) LIKE %s))";
            array_push($args, $like,$like,$like,$like,$like,$like,$like,$like,$like,$ticket_like);
        }
        $from = " FROM {$table} c LEFT JOIN {$users} u ON u.ID=c.user_id ";
        $total_sql = "SELECT COUNT(*)" . $from . " WHERE {$where}";
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare($total_sql,$args) : $total_sql);
        $offset = ($page - 1) * $per_page;
        $support_count = "(SELECT COUNT(*) FROM {$ticket_messages_table} sm INNER JOIN {$tickets_table} st ON st.id=sm.ticket_id WHERE (st.conversation_id=c.id OR (c.session_hash<>'' AND st.session_hash=c.session_hash) OR (c.visitor_hash<>'' AND st.visitor_hash=c.visitor_hash)) AND sm.sender_type<>'internal_note')";
        $ticket_ids_sql = "(SELECT GROUP_CONCAT(DISTINCT stc.id ORDER BY stc.id DESC SEPARATOR ',') FROM {$tickets_table} stc WHERE (stc.conversation_id=c.id OR (c.session_hash<>'' AND stc.session_hash=c.session_hash) OR (c.visitor_hash<>'' AND stc.visitor_hash=c.visitor_hash)))";
        $sql = "SELECT c.id,c.title,c.created_at,c.updated_at,c.user_id,c.visitor_hash,COALESCE(u.display_name,'') AS display_name,COALESCE(u.user_login,'') AS user_login,{$ticket_ids_sql} AS ticket_ids,((SELECT COUNT(*) FROM {$messages} mm WHERE mm.conversation_id=c.id)+{$support_count}) AS message_count" . $from . " WHERE {$where} ORDER BY {$order_sql} {$sort_dir},c.id DESC LIMIT %d OFFSET %d";
        $query_args = $args; $query_args[] = $per_page; $query_args[] = $offset;
        $rows = $wpdb->get_results($wpdb->prepare($sql,$query_args), ARRAY_A);
        $items = array();
        foreach ((array) $rows as $row) {
            $visitor = $row['display_name'] ?: ($row['user_login'] ?: (!empty($row['visitor_hash']) ? 'Anonymous visitor · ' . substr((string)$row['visitor_hash'],0,7) : 'Anonymous visitor'));
            $items[] = array(
                'id'=>(int)$row['id'], 'title'=>(string)($row['title'] ?: 'New conversation'),
                'message_count'=>(int)$row['message_count'], 'created_at'=>(string)$row['created_at'],
                'updated_at'=>(string)$row['updated_at'], 'visitor'=>$visitor, 'is_user'=>(bool)$row['user_id'],
                'ticket_ids'=>array_values(array_filter(array_map('absint', explode(',', (string)($row['ticket_ids'] ?? ''))))),
                'url'=>add_query_arg('hc_ai_conversation',(int)$row['id'],home_url('/helpcenter/admin/ai-platform/')).'#hc-ai-conversations-card',
            );
        }
        wp_send_json_success(array('items'=>$items,'page'=>$page,'per_page'=>$per_page,'total'=>$total,'pages'=>(int)ceil($total/$per_page),'sort_by'=>$sort_by,'sort_dir'=>$sort_dir,'server_time'=>current_time('mysql')));
    }

    public static function admin_conversation_messages_live() {
        self::admin_nonce();
        global $wpdb;
        $conversation_id = absint($_POST['conversation_id'] ?? 0);
        $after_id = absint($_POST['after_id'] ?? 0);
        $ticket_after_id = absint($_POST['ticket_after_id'] ?? 0);
        if (!$conversation_id) wp_send_json_error(array('message' => 'Conversation not found.'), 404);
        $conversation_table = $wpdb->prefix . 'hc_ai_conversations';
        $conversation = $wpdb->get_row($wpdb->prepare("SELECT id,session_hash,visitor_hash FROM {$conversation_table} WHERE id=%d", $conversation_id));
        if (!$conversation) wp_send_json_error(array('message' => 'Conversation not found.'), 404);

        // AI messages and human-support messages live in separate tables. Resolve
        // every ticket linked by conversation ID or the same visitor/session hash.
        $ticket_table = self::table();
        $ticket_message_table = self::messages_table();
        $ticket_where = array('conversation_id=%d');
        $ticket_args = array($conversation_id);
        if (!empty($conversation->session_hash)) { $ticket_where[] = 'session_hash=%s'; $ticket_args[] = (string)$conversation->session_hash; }
        if (!empty($conversation->visitor_hash)) { $ticket_where[] = 'visitor_hash=%s'; $ticket_args[] = (string)$conversation->visitor_hash; }
        $ticket_sql = "SELECT id FROM {$ticket_table} WHERE (" . implode(' OR ', $ticket_where) . ") ORDER BY id ASC";
        $ticket_ids = array_values(array_filter(array_map('absint', (array)$wpdb->get_col($wpdb->prepare($ticket_sql, $ticket_args)))));

        $messages_table = $wpdb->prefix . 'hc_ai_messages';
        $ai_rows = $wpdb->get_results($wpdb->prepare("SELECT id,conversation_sequence,role,content,sources,created_at FROM {$messages_table} WHERE conversation_id=%d AND id>%d ORDER BY id ASC LIMIT 200", $conversation_id, $after_id), ARRAY_A);
        $last_ai = $after_id;
        $out = array();
        foreach ((array)$ai_rows as $row) {
            $last_ai = max($last_ai, (int)$row['id']);
            $out[] = array('id'=>(int)$row['id'],'source_type'=>'ai','source_id'=>(int)$row['id'],'role'=>(string)$row['role'],'content'=>(string)$row['content'],'sources'=>(string)$row['sources'],'created_at'=>(string)$row['created_at']);
        }

        $ticket_rows = array();
        $last_ticket = $ticket_after_id;
        $total_ticket_messages = 0;
        if ($ticket_ids) {
            $placeholders = implode(',', array_fill(0, count($ticket_ids), '%d'));
            $count_sql = "SELECT COUNT(*) FROM {$ticket_message_table} WHERE ticket_id IN ({$placeholders}) AND sender_type<>'internal_note'";
            $total_ticket_messages = (int)$wpdb->get_var($wpdb->prepare($count_sql, $ticket_ids));
            $query_args = array_merge($ticket_ids, array($ticket_after_id));
            $ticket_rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$ticket_message_table} WHERE ticket_id IN ({$placeholders}) AND id>%d AND sender_type<>'internal_note' ORDER BY id ASC LIMIT 200", $query_args));
            foreach ((array)$ticket_rows as $row) {
                $last_ticket = max($last_ticket, (int)$row->id);
                $formatted = self::format_message($row, '');
                $role = (string)$row->sender_type;
                $out[] = array(
                    'id'=>(int)$row->id,'source_type'=>'ticket','source_id'=>(int)$row->id,
                    'role'=>$role,'sender_name'=>(string)$row->sender_name,
                    'content'=>(string)$row->content,'sources'=>'','created_at'=>(string)$row->created_at,
                    'attachment'=>$formatted['attachment'] ?? null
                );
            }
        }
        usort($out, function($a,$b){$cmp=strcmp((string)($a['created_at']??''),(string)($b['created_at']??''));if($cmp!==0)return $cmp;return (($a['source_type']??'ai')==='ai'?0:1) <=> (($b['source_type']??'ai')==='ai'?0:1);});
        $total_ai = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$messages_table} WHERE conversation_id=%d", $conversation_id));
        wp_send_json_success(array(
            'messages'=>$out,
            'last_message_id'=>$last_ai,
            'last_ticket_message_id'=>$last_ticket,
            'total_messages'=>$total_ai + $total_ticket_messages
        ));
    }

    public static function run_ai_priority_classifier($ticket_id) {
        global $wpdb; $ticket_id=absint($ticket_id); $ticket=$wpdb->get_row($wpdb->prepare("SELECT id,issue,priority,status FROM ".self::table()." WHERE id=%d",$ticket_id));
        if(!$ticket || in_array($ticket->status,array('closed','archived'),true) || !class_exists('HC_AI') || !method_exists('HC_AI','chat_model')) return;
        $prompt="Classify this customer support ticket priority. Return ONLY one word: low, normal, high, or urgent. Criteria: URGENT = immediate safety/security risk, suspected account takeover/fraud/data breach, serious harm, or critical payment compromise; HIGH = money deducted/payment failure, repeated charge, undelivered time-sensitive order, spoiled/damaged essential goods, severe service interruption, or refund significantly overdue; NORMAL = ordinary refund, replacement, missing/wrong item, cancellation, complaint or delivery delay; LOW = general information, how-to, product details, or non-urgent request. Do not escalate ordinary dissatisfaction to urgent. Ticket text: ".wp_strip_all_tags((string)$ticket->issue);
        $result=HC_AI::chat_model(array(array('role'=>'system','content'=>'You are a conservative support-ticket triage classifier. Follow the priority criteria exactly.'),array('role'=>'user','content'=>$prompt)));
        if(is_wp_error($result)||!is_string($result)) return; $priority=strtolower(trim(wp_strip_all_tags($result))); $priority=preg_replace('/[^a-z]/','',$priority); if(!in_array($priority,array('low','normal','high','urgent'),true)) return;
        $wpdb->update(self::table(),array('priority'=>$priority),array('id'=>$ticket_id),array('%s'),array('%d'));
    }

    private static function classify_ticket_priority($text) {
        $v = strtolower(wp_strip_all_tags((string)$text));
        // Conservative deterministic triage: urgent is reserved for immediate safety/security or severe service-impact signals.
        $urgent = array('account hacked','unauthorized access','fraud','stolen','safety issue','serious injury','emergency','data breach','payment charged multiple times');
        $high = array('payment failed','money deducted','double charged','wrong amount charged','order not delivered','delivery driver','perishable','spoiled','damaged','refund overdue','cannot access account','cancel immediately','today delivery');
        foreach ($urgent as $term) if (strpos($v,$term)!==false) return 'urgent';
        foreach ($high as $term) if (strpos($v,$term)!==false) return 'high';
        if (preg_match('/\b(refund|replacement|missing item|wrong item|cancel|late delivery|complaint|unavailable)\b/',$v)) return 'normal';
        return 'low';
    }

    public static function check_followup() {
        self::public_nonce();
        if (!class_exists('HCK_HelpCenter_Integration')) wp_send_json_success(array('followup_blocked'=>false));
        $visitor_raw=sanitize_text_field(wp_unslash($_POST['visitor_id']??''));
        $visitor_hash=HC_AI_Platform::session_hash($visitor_raw);
        $email=sanitize_email(wp_unslash($_POST['email']??''));
        if (get_current_user_id()) { $u=wp_get_current_user(); if ($u && $u->exists()) $email=$u->user_email; }
        $row=HCK_HelpCenter_Integration::blocking_followup(get_current_user_id(),$email,$visitor_hash);
        if (!$row) wp_send_json_success(array('followup_blocked'=>false));
        wp_send_json_success(array('followup_blocked'=>true,'hck_ticket_id'=>(int)$row->id,'hck_ticket_number'=>hck_get_ticket_number($row),'ticket_portal_url'=>$row->portal_url,'guest_access_pending'=>!(int)$row->user_id,'guest_contact_email'=>(string)$row->customer_email,'message'=>'You already have an open follow-up ticket. Please reply there first. Once an agent responds, you can request human support again.'));
    }

    /** Log a non-PII escalation failure stage so HTTP 500s can be diagnosed from the WP/PHP error log. */
    private static function log_escalation_db_failure($stage, $ticket_id = 0) {
        global $wpdb;
        $error = preg_replace('/[\r\n\t]+/', ' ', (string)($wpdb->last_error ?? ''));
        error_log('[HelpCenter escalation] stage=' . sanitize_key($stage) . ' ticket_id=' . absint($ticket_id) . ' db_error=' . substr($error, 0, 600));
    }

    public static function create_ticket() {
        self::public_nonce();
        global $wpdb;
        if (get_option('hc_ai_live_support_db_version') !== self::DB_VERSION) {
            self::install();
            if (get_option('hc_ai_live_support_db_version') !== self::DB_VERSION) {
                self::log_escalation_db_failure('schema_not_ready');
                wp_send_json_error(array('message' => 'Human support is completing a database update. Please wait a moment and try again.'), 503);
            }
        }
        $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $session_hash = HC_AI_Platform::session_hash($session);
        $support_session_raw = sanitize_text_field(wp_unslash($_POST['support_session_id'] ?? ''));
        $support_session_hash = HC_AI_Platform::session_hash($support_session_raw);
        // The source AI session owns the knowledge transcript; the dedicated
        // support session owns live ticket messages, typing, uploads and Ably.
        $ticket_session_hash = $support_session_hash ?: $session_hash;
        $visitor_raw = sanitize_text_field(wp_unslash($_POST['visitor_id'] ?? ''));
        $visitor_hash = HC_AI_Platform::session_hash($visitor_raw);
        if (!$session_hash || !$ticket_session_hash) wp_send_json_error(array('message' => 'Your chat session has expired. Please refresh and try again.'), 400);
        // Serialize concurrent escalations for the same visitor/support session.
        // This closes the lookup-then-insert race across tabs and timeout/manual
        // requests on MySQL/MariaDB. The shutdown release also covers wp_send_json_*.
        $escalation_lock='hc_escalate_'.substr(hash('sha256',$ticket_session_hash.'|'.$visitor_hash),0,48);
        $lock_acquired=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$escalation_lock));
        if($lock_acquired!==1)wp_send_json_error(array('message'=>'Your support request is already being processed. Please wait a moment and try again.'),409);
        register_shutdown_function(static function() use ($wpdb,$escalation_lock) {
            $fatal = error_get_last();
            if ($fatal && in_array((int)($fatal['type'] ?? 0), array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR), true)) {
                error_log('[HelpCenter escalation] fatal type='.(int)$fatal['type'].' file='.basename((string)($fatal['file'] ?? '')).' line='.(int)($fatal['line'] ?? 0).' message='.substr(preg_replace('/[\r\n\t]+/',' ',(string)($fatal['message'] ?? '')),0,500));
            }
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$escalation_lock));
        });
        self::reassign_offline_owned_tickets();
        // A converted support conversation can never create or reopen another
        // HelpCenter live ticket under the same original session. Its follow-up
        // belongs exclusively to the linked HCK ticket.
        $current_ai_conversation_id = self::current_conversation_id($session_hash);
        // A converted conversation blocks only that exact AI conversation. A genuinely
        // new chatbot conversation in the same browser/session may start a fresh request.
        $links_table=$wpdb->prefix.'hck_hc_links';
        $has_links=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links_table))===$links_table;
        $linked_only=$has_links ? " AND EXISTS (SELECT 1 FROM {$links_table} hcl WHERE hcl.hc_ticket_id=".self::table().".id)" : " AND status='converted'";
        if ($current_ai_conversation_id) {
            // Session hashes are intentionally separate after handoff. The
            // originating AI conversation ID remains the durable link to its
            // converted HCK ticket and is therefore the authoritative lookup.
            $converted = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE conversation_id=%d AND status IN ('converted','closed') {$linked_only} ORDER BY id DESC LIMIT 1", $current_ai_conversation_id));
        } else {
            $converted = null;
        }
        if ($converted) {
            $hck_id = $wpdb->get_var($wpdb->prepare('SELECT hck_ticket_id FROM '.$wpdb->prefix.'hck_hc_links WHERE hc_ticket_id=%d',(int)$converted->id));
            $hck_row = ($hck_id && function_exists('hck_get_ticket')) ? hck_get_ticket((int)$hck_id) : null;
            $hck_number = ($hck_row && function_exists('hck_get_ticket_number')) ? hck_get_ticket_number($hck_row) : '';
            $portal = ($hck_id && (int)$converted->user_id > 0) ? home_url('/ticket/view/'.(int)$hck_id.'/') : '';
            $guest_url=''; if($hck_id && !(int)$converted->user_id && class_exists('HCK_HelpCenter_Integration')) { $guest_url=HCK_HelpCenter_Integration::guest_link_for_chat((int)$converted->id,(int)$hck_id,(string)$converted->visitor_email,(string)$converted->visitor_name); }
            wp_send_json_success(array('ticket_id'=>(int)$converted->id,'existing_ticket'=>true,'status'=>'converted','hck_ticket_id'=>(int)$hck_id,'hck_ticket_number'=>$hck_number,'auto_created'=>($hck_row && ($hck_row->source??'')==='helpcenter_timeout'),'ticket_portal_url'=>$portal,'guest_access_url'=>$guest_url,'guest_access_pending'=>(int)$converted->user_id===0,'guest_contact_email'=>(string)$converted->visitor_email,'message'=>'This conversation has already been converted. It is read-only; please continue in your HCK ticket portal or start a new AI chat.'));
        }
        // A new human escalation is blocked while the same customer has a follow-up
        // ticket that has not yet received a public agent response. AI chat remains available.
        if (class_exists('HCK_HelpCenter_Integration')) {
            $candidate_email=sanitize_email(wp_unslash($_POST['email'] ?? ''));
            if (get_current_user_id()) { $cu=wp_get_current_user(); if ($cu && $cu->exists()) $candidate_email=$cu->user_email; }
            $blocking=HCK_HelpCenter_Integration::blocking_followup(get_current_user_id(),$candidate_email,$visitor_hash);
            if ($blocking) {
                wp_send_json_success(array('followup_blocked'=>true,'hck_ticket_id'=>(int)$blocking->id,'hck_ticket_number'=>hck_get_ticket_number($blocking),'ticket_portal_url'=>$blocking->portal_url,'guest_access_pending'=>!(int)$blocking->user_id,'guest_contact_email'=>(string)$blocking->customer_email,'status'=>'followup_blocked','message'=>'You already have an open follow-up request. Please reply in that ticket first. Once our agent responds, you can request human support again.'));
            }
        }
        $existing = self::ticket_for_session($ticket_session_hash, $visitor_hash);
        // Closed support conversations are historical records. A fresh request gets a new
        // HelpCenter conversation; only an active unresolved request is reused above.
        if ($existing) {
            // A customer may submit a fresh concern while an earlier human request is
            // still active. Reuse the ticket, but persist the new concern as a message;
            // the deterministic client ID makes a retried escalation idempotent.
            $reuse_name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
            $reuse_email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
            $reuse_issue = trim(sanitize_textarea_field(wp_unslash($_POST['issue'] ?? '')));
            $reuse_user = wp_get_current_user();
            if ($reuse_user && $reuse_user->exists()) {
                $reuse_name = $reuse_name ?: ($reuse_user->display_name ?: $reuse_user->user_login);
                $reuse_email = $reuse_email ?: $reuse_user->user_email;
            }
            if (mb_strlen($reuse_issue) < 100) wp_send_json_error(array('message'=>'Please describe your new concern in at least 100 characters.'),400);
            if (!$reuse_name) $reuse_name = (string)($existing->visitor_name ?: 'Customer');
            if (!is_email($reuse_email)) $reuse_email = (string)$existing->visitor_email;
            if (!is_email($reuse_email)) wp_send_json_error(array('message'=>'A valid email address is required to continue this support request.'),400);
            $reuse_client_id = 'hc-escalate-' . substr(hash('sha256', (int)$existing->id . '|' . $session_hash . '|' . $reuse_issue), 0, 48);
            $already_recorded = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM " . self::messages_table() . " WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                (int)$existing->id, $reuse_client_id
            ));
            if (!$already_recorded) {
                $duplicate_reuse = false;
                $reuse_message_id = self::insert_message((int)$existing->id, (int)$existing->conversation_id, 'visitor', get_current_user_id(), $reuse_name, $reuse_issue, $reuse_client_id, $duplicate_reuse);
                if (!$reuse_message_id) wp_send_json_error(array('message'=>'Your new concern could not be added to the existing support conversation. Please retry.'),500);
            }
            $agent_id = (int)($existing->assigned_agent_id ?? 0);
            $agent_user = $agent_id ? get_userdata($agent_id) : false;
            $wait_for_assignment = self::handoff_waits_for_assignment();
            $wait_minutes = $wait_for_assignment ? 0 : self::handoff_timeout_minutes();
            $queue_start = $existing->queue_started_at ?: $existing->created_at;
            $queue_epoch = self::mysql_timestamp($queue_start);
            $wait_remaining = ($agent_id || !empty($existing->accepted_at) || !empty($existing->agent_connected_at))
                ? 0
                : ($queue_epoch ? max(0, ($queue_epoch + $wait_minutes * MINUTE_IN_SECONDS) - time()) : ($wait_minutes * MINUTE_IN_SECONDS));
            wp_send_json_success(array('ticket_id' => (int) $existing->id, 'existing_ticket' => true, 'status' => $existing->status, 'agent_id'=>$agent_id, 'agent_name'=>$agent_user ? ($agent_user->display_name ?: $agent_user->user_login) : (string)$existing->assigned_agent_name, 'agent_connected'=>!empty($existing->agent_connected_at), 'agent_assigned'=>(bool)($agent_id || !empty($existing->accepted_at)), 'queue_started_at'=>$queue_start, 'wait_seconds_remaining'=>$wait_remaining, 'queued_extra_messages'=>(int)$existing->queued_extra_messages, 'max_wait_messages'=>3, 'wait_minutes'=>$wait_minutes, 'wait_for_assignment'=>$wait_for_assignment, 'no_agents_online'=>!self::online_agent_ids(), 'message' => 'Your existing human-support request is still active. We have restored the same support conversation.'));
        }
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $issue = trim(sanitize_textarea_field(wp_unslash($_POST['issue'] ?? '')));
        $user = wp_get_current_user();
        $requested_conversation_id=absint($_POST['conversation_id']??0);
        $conversation_id=0;
        if($requested_conversation_id){
            $ai_conversations=$wpdb->prefix.'hc_ai_conversations';
            if($visitor_hash){$conversation_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$ai_conversations} WHERE id=%d AND session_hash=%s AND visitor_hash=%s LIMIT 1",$requested_conversation_id,$session_hash,$visitor_hash));}
            else{$conversation_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$ai_conversations} WHERE id=%d AND session_hash=%s LIMIT 1",$requested_conversation_id,$session_hash));}
            if(!$conversation_id)wp_send_json_error(array('message'=>'The chatbot conversation changed before support was connected. Please retry from the current conversation.'),409);
        } else {
            // Compatibility fallback for older clients. New clients always send
            // the immutable active conversation ID above.
            $conversation_id=self::current_conversation_id($session_hash);
        }
        if (mb_strlen($issue) < 100 && $conversation_id) {
            $ai_table = $wpdb->prefix . 'hc_ai_messages';
            $recent_user = $wpdb->get_col($wpdb->prepare("SELECT content FROM {$ai_table} WHERE conversation_id=%d AND role='user' ORDER BY conversation_sequence DESC LIMIT 8", $conversation_id));
            $handoff_re = '/\b(agent|human|person|real person|support|customer service|representative|connect me|talk to|speak to)\b/i';
            $substantive = array();
            foreach (array_reverse((array)$recent_user) as $candidate) {
                $candidate = trim(wp_strip_all_tags((string)$candidate));
                if ($candidate !== '' && !preg_match($handoff_re, $candidate)) $substantive[] = $candidate;
            }
            if ($substantive) $issue = mb_substr(implode("\n", $substantive), 0, 3000);
        }
        if (mb_strlen($issue) < 100) wp_send_json_error(array('message'=>'Please describe your complete concern in at least 100 characters so the support team can understand the issue without asking you to repeat it.'), 400);
        if ($user && $user->exists()) {
            $name = $name ?: ($user->display_name ?: $user->user_login);
            $email = $email ?: $user->user_email;
        }
        if (!$name || !is_email($email)) wp_send_json_error(array('message' => 'Please provide your name and a valid email address.'));

        $now = current_time('mysql');
        // The ticket and its first customer message are one logical record.
        // Keep them in one DB transaction so a failed initial-message insert
        // cannot leave an empty queued ticket behind.
        if ($wpdb->query('START TRANSACTION') === false) {
            self::log_escalation_db_failure('ticket_transaction_start');
            wp_send_json_error(array('message' => 'We could not start your support request safely. Please retry in a moment.'), 503);
        }
        $inserted = $wpdb->insert(self::table(), array(
            'session_hash' => $ticket_session_hash,
            'visitor_hash' => $visitor_hash,
            'conversation_id' => $conversation_id,
            'user_id' => get_current_user_id(),
            'visitor_name' => mb_substr($name, 0, 120),
            'visitor_email' => $email,
            'issue' => $issue,
            'ai_title' => '', // Keep the title area in a stable loading state until the AI-generated case title is ready.
            'status' => 'queued',
            'priority' => self::classify_ticket_priority($issue),
            'created_at' => $now,
            'queue_started_at' => $now,
            'last_activity' => $now,
            'last_visitor_seen_at' => $now,
            'queued_extra_messages' => 1,
        ), array('%s','%s','%d','%d','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d'));
        $ticket_id = (int) $wpdb->insert_id;
        if (!$inserted || !$ticket_id) { self::log_escalation_db_failure('ticket_insert'); $wpdb->query('ROLLBACK'); wp_send_json_error(array('message' => 'We could not create your support request. Please try again.'), 500); }
        $first_duplicate=false;
        $first_id = self::insert_message($ticket_id, $conversation_id, 'visitor', get_current_user_id(), $name, $issue, '', $first_duplicate, 'not_required', false, false);
        if (!$first_id) { self::log_escalation_db_failure('initial_message_insert', $ticket_id); $wpdb->query('ROLLBACK'); wp_send_json_error(array('message' => 'Your support request could not save its initial concern. Please retry.'), 500); }
        $ticket_update=$wpdb->update(self::table(), array('last_message_id'=>$first_id,'last_activity'=>$now), array('id'=>$ticket_id), array('%d','%s'), array('%d'));
        if ($ticket_update===false) { self::log_escalation_db_failure('ticket_finalize', $ticket_id); $wpdb->query('ROLLBACK'); wp_send_json_error(array('message' => 'Your support request could not be finalized. Please retry.'), 500); }
        if (function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation', $ticket_id);
        if(class_exists('HC_Realtime')){
            $queued_ticket_event=HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.created',$first_id);
            $queued_message_event=HC_Realtime::enqueue_ticket_event($ticket_id,'message.created',$first_id);
            if(!$queued_ticket_event||!$queued_message_event){self::log_escalation_db_failure('realtime_outbox_insert', $ticket_id);$wpdb->query('ROLLBACK');wp_send_json_error(array('message'=>'Your support request could not queue live delivery safely. Please retry.'),500);}
        }
        $committed=$wpdb->query('COMMIT');
        if ($committed===false) { self::log_escalation_db_failure('ticket_commit', $ticket_id); $wpdb->query('ROLLBACK'); wp_send_json_error(array('message' => 'Your support request could not be committed. Please retry.'), 500); }
        if(class_exists('HC_Realtime'))HC_Realtime::schedule_outbox_flush();
        wp_schedule_single_event(time()+2, 'hc_ai_classify_ticket_priority', array($ticket_id));
        if (!wp_next_scheduled('hc_agent_generate_ticket_title', array($ticket_id))) wp_schedule_single_event(time()+3, 'hc_agent_generate_ticket_title', array($ticket_id));
        // Schedule the configured timeout from the original handoff creation.
        $wait_for_assignment = self::handoff_waits_for_assignment();
        $wait_minutes = $wait_for_assignment ? 0 : self::handoff_timeout_minutes();
        if (!$wait_for_assignment) wp_schedule_single_event(time() + $wait_minutes * MINUTE_IN_SECONDS, 'hc_ai_escalation_timeout', array($ticket_id));
        // Do not make the customer's connect request wait on agent assignment, push or realtime fan-out.
        // Queue dispatch runs after the response; the normal agent heartbeat is a second recovery trigger.
        if (!wp_next_scheduled('hc_ai_dispatch_support_queue')) wp_schedule_single_event(time() + 1, 'hc_ai_dispatch_support_queue');
        // Attempt assignment immediately after the ticket transaction commits.
        // Queue-dispatch failures must never turn a successfully saved customer
        // request into an HTTP 500. The durable cron and agent-heartbeat retries
        // will run again, and the dispatcher records the precise blocker.
        try {
            self::dispatch_queue();
        } catch (Throwable $dispatch_error) {
            error_log('[HelpCenter assignment] ticket_id=' . $ticket_id . ' exception=' . get_class($dispatch_error) . ' message=' . substr(preg_replace('/[\\r\\n\\t]+/', ' ', (string)$dispatch_error->getMessage()), 0, 350));
        }
        $fresh = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        $assigned_id = $fresh ? (int)$fresh->assigned_agent_id : 0;
        $assigned_user = $assigned_id ? get_userdata($assigned_id) : false;
        $first_row = $first_id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::messages_table().' WHERE id=%d AND ticket_id=%d', $first_id, $ticket_id)) : null;
        $first_message = $first_row ? self::format_message($first_row, $support_session_raw ?: $session) : null;
        $queue_start = $fresh ? ($fresh->queue_started_at ?: $fresh->created_at) : $now;
        $queue_epoch = self::mysql_timestamp($queue_start);
        $remaining = ($assigned_id || ($fresh && !empty($fresh->accepted_at))) ? 0 : ($queue_epoch ? max(0, ($queue_epoch + $wait_minutes * MINUTE_IN_SECONDS) - time()) : ($wait_minutes * MINUTE_IN_SECONDS));
        $queue_message = $assigned_id
            ? 'Your support request has been assigned to ' . ($assigned_user->display_name ?: $assigned_user->user_login) . '.'
            : ($wait_for_assignment
                ? 'Your request will remain in the live support queue until a specialist is assigned. It will not be automatically converted to a ticket while waiting.'
                : sprintf('Your request has been added to the support queue. A specialist will be assigned when an eligible agent becomes available. If no agent is assigned within %d minute%s, we will create a support ticket and send you a secure link to continue there.', $wait_minutes, $wait_minutes === 1 ? '' : 's'));
        wp_send_json_success(array('ticket_id' => $ticket_id, 'status' => $fresh ? $fresh->status : 'queued', 'first_message' => $first_message, 'queue_started_at' => $queue_start, 'wait_seconds_remaining' => $remaining, 'queued_extra_messages' => $fresh ? (int)$fresh->queued_extra_messages : 1, 'max_wait_messages' => 3, 'wait_minutes' => $wait_minutes,
            'wait_for_assignment' => $wait_for_assignment, 'agent_id' => $assigned_id, 'agent_name' => $assigned_user ? ($assigned_user->display_name ?: $assigned_user->user_login) : '', 'agent_connected' => $fresh ? !empty($fresh->agent_connected_at) : false, 'agent_assigned' => (bool)($assigned_id || ($fresh && !empty($fresh->accepted_at))), 'no_agents_online' => !self::online_agent_ids(), 'message' => $queue_message));
    }

    /**
     * List only the human-support tickets owned by this browser visitor.
     * The random visitor token and/or the current session token are required;
     * no account-wide ticket search is performed from this public endpoint.
     */
    public static function visitor_history() {
        self::public_nonce();
        global $wpdb;
        $session_raw = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $visitor_raw = sanitize_text_field(wp_unslash($_POST['visitor_id'] ?? ''));
        $session_hash = HC_AI_Platform::session_hash($session_raw);
        $visitor_hash = HC_AI_Platform::session_hash($visitor_raw);
        if (!$session_hash && !$visitor_hash) {
            wp_send_json_error(array('message' => 'Your conversation identity could not be verified. Please refresh the page.'), 400);
        }
        $table = self::table();
        $where = array(); $args = array();
        if ($session_hash && $visitor_hash) { $where[]='(visitor_hash=%s OR session_hash=%s)'; $args[]=$visitor_hash; $args[]=$session_hash; }
        elseif ($visitor_hash) { $where[]='visitor_hash=%s'; $args[]=$visitor_hash; }
        else { $where[]='session_hash=%s'; $args[]=$session_hash; }
        $before_id=absint($_POST['before_id']??0);
        $before_activity=sanitize_text_field(wp_unslash($_POST['before_activity']??''));
        if($before_id && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$before_activity)){
            $where[]='(COALESCE(last_activity,created_at)<%s OR (COALESCE(last_activity,created_at)=%s AND id<%d))';
            $args[]=$before_activity;$args[]=$before_activity;$args[]=$before_id;
        }
        $sql="SELECT id,status,issue,ai_title,created_at,last_activity,assigned_agent_id,assigned_agent_name,agent_connected_at,COALESCE(last_activity,created_at) AS sort_activity FROM {$table} WHERE ".implode(' AND ',$where)." ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 101";
        $rows=(array)$wpdb->get_results($wpdb->prepare($sql,$args));
        $has_more=count($rows)>100;
        if($has_more)$rows=array_slice($rows,0,100);
        $items = array();
        foreach ($rows as $row) {
            $title = trim(wp_strip_all_tags((string)($row->ai_title ?: $row->issue)));
            $title = preg_replace('/\s+/u', ' ', $title);
            if ($title === '') $title = 'Human support conversation';
            if (function_exists('mb_strlen') && mb_strlen($title) > 72) $title = mb_substr($title, 0, 69) . '…';
            elseif (strlen($title) > 72) $title = substr($title, 0, 69) . '…';
            $agent_name = trim((string)($row->assigned_agent_name ?? ''));
            if (!empty($row->assigned_agent_id)) {
                $agent_user = get_userdata((int)$row->assigned_agent_id);
                if ($agent_user) $agent_name = (string)($agent_user->display_name ?: $agent_user->user_login);
            }
            $items[] = array(
                'ticket_id' => (int)$row->id,
                'status' => (string)$row->status,
                'title' => $title,
                'created_at' => (string)$row->created_at,
                'last_activity' => (string)($row->last_activity ?: $row->created_at),
                'agent_name' => $agent_name,
                'agent_connected' => !empty($row->agent_connected_at),
            );
        }
        $last=$rows?end($rows):null;
        $next_cursor=$last?array('before_id'=>(int)$last->id,'before_activity'=>(string)($last->sort_activity?:$last->created_at)):null;
        wp_send_json_success(array('tickets'=>$items,'count'=>count($items),'has_more'=>$has_more,'next_cursor'=>$next_cursor));
    }

    public static function visitor_status() {
        self::public_nonce();
        global $wpdb;
        $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $hash = HC_AI_Platform::session_hash($session);
        $visitor_hash = HC_AI_Platform::session_hash(sanitize_text_field(wp_unslash($_POST['visitor_id'] ?? '')));
        $current_user_id = get_current_user_id();
        if (!$hash && !$visitor_hash && !$current_user_id) wp_send_json_error(array('message' => 'Conversation not found.'), 404);
        // Frequent status polls must stay scoped to this visitor's ticket. The
        // scheduled 15-second watchdog and per-ticket maybe_timeout() check keep
        // timeout conversion reliable without scanning the global ticket table
        // on every customer's poll.
        $ticket = null;
        $session_only = !empty($_POST['session_only']);
        $requested_ticket_id = absint($_POST['ticket_id'] ?? 0);
        // A refreshed browser already has the exact active ticket ID saved locally.
        // Resolve that ticket directly instead of deriving it from whichever AI/bot
        // conversation happens to be selected in this tab. The unguessable session
        // hash remains mandatory, so a ticket ID alone never grants access.
        if ($requested_ticket_id) {
            // Ticket navigation must resolve the exact selected ticket. A stale
            // or different AI session must never silently load another active
            // ticket. The visitor token is an independent browser ownership proof.
            if ($hash) {
                $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d AND session_hash=%s LIMIT 1", $requested_ticket_id, $hash));
            }
            if (!$ticket && $visitor_hash) {
                $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d AND visitor_hash=%s LIMIT 1", $requested_ticket_id, $visitor_hash));
            }
            if (!$ticket) {
                wp_send_json_error(array('message' => 'This support conversation does not belong to the current browser session.'), 403);
            }
        }
        if (!$ticket && $session_only) {
            $active_statuses = "('queued','active','waiting_agent','waiting_customer')";
            if ($hash) {
                $ticket = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM " . self::table() . " WHERE session_hash=%s AND status IN {$active_statuses} ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 1",
                    $hash
                ));
            }
            // The visitor token is a second, browser-held ownership proof. It
            // recovers an active ticket if the current AI session key changed
            // during a refresh or a previous conversation-history selection.
            if (!$ticket && $visitor_hash) {
                $ticket = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM " . self::table() . " WHERE visitor_hash=%s AND status IN {$active_statuses} ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 1",
                    $visitor_hash
                ));
            }
            // When the customer is browsing a bot conversation, allow an explicit
            // "view previous human conversation" action to discover the latest closed
            // ticket using the same browser ownership token. Never expose internal notes.
            if (!$ticket && !empty($_POST['include_recent']) && $visitor_hash) {
                $ticket = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM " . self::table() . " WHERE visitor_hash=%s AND status IN ('closed','converted','pending_email','archived') ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 1",
                    $visitor_hash
                ));
            }
        } elseif (!$ticket && $hash && !$session_only) {
            $current_ai_conversation_id = self::current_conversation_id($hash);
            if ($current_ai_conversation_id) {
                $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE session_hash=%s AND conversation_id=%d ORDER BY id DESC LIMIT 1", $hash, $current_ai_conversation_id));
            } else {
                $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE session_hash=%s ORDER BY id DESC LIMIT 1", $hash));
            }
        }
        if (!$ticket) wp_send_json_success(array('status' => 'none', 'messages' => array(), 'last_message_id' => 0));
        if ($requested_ticket_id && $hash && $visitor_hash && hash_equals((string)$ticket->visitor_hash, (string)$visitor_hash) && !hash_equals((string)$ticket->session_hash, (string)$hash)) {
            // The explicit ticket ID plus the unguessable browser visitor token
            // authorizes opening this exact historical ticket. Rebind it only to
            // the dedicated human-support session supplied by the customer widget;
            // the AI session remains separate and is never changed here.
            $wpdb->update(self::table(), array('session_hash'=>$hash), array('id'=>(int)$ticket->id), array('%s'), array('%d'));
            $ticket->session_hash = $hash;
        }
        if ($hash && hash_equals((string)$ticket->session_hash, (string)$hash) && $visitor_hash && !hash_equals((string)$ticket->visitor_hash, (string)$visitor_hash)) {
            // Refresh the secondary browser ownership token only when this exact
            // ticket's primary human-support session has already been validated.
            $wpdb->update(self::table(), array('visitor_hash'=>$visitor_hash), array('id'=>(int)$ticket->id), array('%s'), array('%d'));
            $ticket->visitor_hash = $visitor_hash;
        }
        // Older v162/v163 tickets can have the human-support session stored as
        // session_hash while their originating AI conversation_id is missing or
        // stale. The browser sends the original AI session only for this exact
        // ticket; bind it only when the unguessable visitor token matches both
        // the ticket and the AI conversation. This repairs the transcript link
        // without ever searching by account or attaching another chat by recency.
        $source_session_raw = sanitize_text_field(wp_unslash($_POST['source_session_id'] ?? ''));
        $source_session_hash = HC_AI_Platform::session_hash($source_session_raw);
        // A non-zero conversation_id is an immutable origin link. Never
        // rebind an existing human ticket to whichever AI conversation happens
        // to be latest for a shared session/visitor. Only repair legacy rows
        // that have no origin ID, and require the exact session + visitor pair.
        if ($requested_ticket_id && $source_session_hash && $visitor_hash
            && empty($ticket->conversation_id)
            && hash_equals((string)($ticket->visitor_hash ?? ''), (string)$visitor_hash)) {
            $ai_conversation_table = $wpdb->prefix . 'hc_ai_conversations';
            $ai_message_table = $wpdb->prefix . 'hc_ai_messages';
            $source_conversation_id = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT c.id FROM {$ai_conversation_table} c WHERE c.session_hash=%s AND c.visitor_hash=%s AND EXISTS (SELECT 1 FROM {$ai_message_table} m WHERE m.conversation_id=c.id AND m.role IN ('user','assistant')) ORDER BY c.updated_at DESC,c.id DESC LIMIT 1",
                $source_session_hash, $visitor_hash
            ));
            if ($source_conversation_id) {
                $wpdb->update(self::table(), array('conversation_id'=>$source_conversation_id), array('id'=>(int)$ticket->id,'conversation_id'=>0), array('%d'), array('%d','%d'));
                $ticket->conversation_id = $source_conversation_id;
            }
        }
        $ticket = self::maybe_timeout($ticket);
        if ($ticket->status === 'active' && (int)$ticket->assigned_agent_id) $ticket = self::maybe_timeout($ticket);
        $id = (int) $ticket->id;
        $after = absint($_POST['after_id'] ?? 0);
        $after_sequence = absint($_POST['after_sequence'] ?? 0);
        $now_ts = time();
        $seen = self::mysql_timestamp($ticket->last_visitor_seen_at ?? '');
        if (!$seen || $now_ts - $seen > 8) {
            $wpdb->update(self::table(), array('last_visitor_seen_at' => current_time('mysql')), array('id' => $id), array('%s'), array('%d'));
        }
        $messages_table = self::messages_table();
        // A status read is not proof that the browser rendered the messages.
        // Acknowledge only explicit agent/system message IDs that the client
        // rendered and later confirmed visible at the end of the transcript.
        $read_acknowledged = true;
        $ack_ids_raw = isset($_POST['ack_read_ids']) ? (array)wp_unslash($_POST['ack_read_ids']) : array();
        $ack_ids = array_values(array_unique(array_filter(array_map('absint', array_slice($ack_ids_raw, 0, 500)))));
        if ($ack_ids) {
            $ack_placeholders = implode(',', array_fill(0, count($ack_ids), '%d'));
            $ack_args = array_merge(array(current_time('mysql'), $id), $ack_ids);
            $ack_result = $wpdb->query($wpdb->prepare("UPDATE {$messages_table} SET read_by_visitor_at=%s WHERE ticket_id=%d AND id IN ({$ack_placeholders}) AND sender_type IN ('agent','system') AND read_by_visitor_at IS NULL", $ack_args));
            $read_acknowledged = ($ack_result !== false);
        }
        $before = absint($_POST['before_id'] ?? 0);
        $ai_before = absint($_POST['ai_before_id'] ?? 0);
        $before_sequence = absint($_POST['before_sequence'] ?? 0);
        $ai_before_sequence = absint($_POST['ai_before_sequence'] ?? 0);
        $page_size = 500;
        $has_older_messages = false;
        if ($before_sequence > 0) {
            $page_rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$messages_table} WHERE ticket_id=%d AND ticket_sequence<%d AND sender_type<>'internal_note' ORDER BY ticket_sequence DESC LIMIT %d", $id, $before_sequence, $page_size + 1));
            $has_older_messages = count((array)$page_rows) > $page_size;
            if ($has_older_messages) array_pop($page_rows);
            $rows = array_reverse((array)$page_rows);
        } elseif ($before > 0) {
            $page_rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$messages_table} WHERE ticket_id=%d AND id<%d AND sender_type<>'internal_note' ORDER BY id DESC LIMIT %d", $id, $before, $page_size + 1));
            $has_older_messages = count((array)$page_rows) > $page_size;
            if ($has_older_messages) array_pop($page_rows);
            $rows = array_reverse((array)$page_rows);
        } elseif ($ai_before_sequence > 0 || $ai_before > 0) {
            $rows = array();
        } elseif (isset($_POST['after_sequence']) && $after_sequence > 0) {
            // ticket_sequence is allocated under the ticket row lock and committed
            // with the message. It is the durable incremental cursor; message IDs
            // remain the permanent DOM/read-receipt identity only.
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$messages_table} WHERE ticket_id=%d AND ticket_sequence>%d AND sender_type<>'internal_note' ORDER BY ticket_sequence ASC LIMIT %d", $id, $after_sequence, $page_size));
        } elseif ($after > 0) {
            // Compatibility for an older cached customer bundle.
            $query_after = max(0, $after - 250);
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$messages_table} WHERE ticket_id=%d AND id>%d AND sender_type<>'internal_note' ORDER BY id ASC LIMIT %d", $id, $query_after, $page_size + 250));
        } else {
            $page_rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$messages_table} WHERE ticket_id=%d AND sender_type<>'internal_note' ORDER BY ticket_sequence DESC LIMIT %d", $id, $page_size + 1));
            $has_older_messages = count((array)$page_rows) > $page_size;
            if ($has_older_messages) array_pop($page_rows);
            $rows = array_reverse((array)$page_rows);
        }
        $ticket_session_hash = (string)($ticket->session_hash ?? '');
        $messages = array_map(function($row) use ($session, $ticket_session_hash) { return self::format_message($row, $session, $ticket_session_hash); }, (array) $rows);
        // On the initial transcript load, include the AI conversation that led to
        // this human handoff. AI IDs are namespaced and do not affect ticket cursors.
        $has_older_ai_messages = false;
        if ($after === 0 && $before === 0 && $ai_before === 0 && $before_sequence === 0 && $ai_before_sequence === 0 && method_exists(__CLASS__, 'get_ticket_ai_history')) {
            $ai_history = self::get_ticket_ai_history($ticket, 0, 1001, true);
            $has_older_ai_messages = count((array)$ai_history) > 1000;
            if ($has_older_ai_messages) array_shift($ai_history);
            foreach ((array) $ai_history as $ai_row) {
                $messages[] = array(
                    'id' => 0,
                    'message_key' => 'ai:' . (int)($ai_row['id'] ?? 0),
                    'source_id' => (int)($ai_row['id'] ?? 0),
                    'conversation_sequence' => (int)($ai_row['conversation_sequence'] ?? 0),
                    'sender_type' => (($ai_row['role'] ?? '') === 'user') ? 'visitor' : 'ai',
                    'sender_name' => (($ai_row['role'] ?? '') === 'user') ? (string)$ticket->visitor_name : 'AI Assistant',
                    'content' => (string)($ai_row['content'] ?? ''),
                    'created_at' => (string)($ai_row['created_at'] ?? ''),
                );
            }
        }
        if (($ai_before_sequence > 0 || $ai_before > 0) && method_exists(__CLASS__, 'get_ticket_ai_history')) {
            $older_ai = self::get_ticket_ai_history($ticket, 0, 501, false, $ai_before, null, $ai_before_sequence > 0 ? $ai_before_sequence : null);
            $has_older_ai_messages = count((array)$older_ai) > 500;
            if ($has_older_ai_messages) array_shift($older_ai);
            foreach ((array)$older_ai as $ai_row) {
                $messages[] = array(
                    'id' => 0,
                    'message_key' => 'ai:' . (int)($ai_row['id'] ?? 0),
                    'source_id' => (int)($ai_row['id'] ?? 0),
                    'conversation_sequence' => (int)($ai_row['conversation_sequence'] ?? 0),
                    'sender_type' => (($ai_row['role'] ?? '') === 'user') ? 'visitor' : 'ai',
                    'sender_name' => (($ai_row['role'] ?? '') === 'user') ? (string)$ticket->visitor_name : 'AI Assistant',
                    'content' => (string)($ai_row['content'] ?? ''),
                    'created_at' => (string)($ai_row['created_at'] ?? ''),
                );
            }
        }
        // Guarantee that the detailed handoff concern is visible even when an
        // older message row is missing or falls outside the recent-message window.
        if ($after === 0 && $before === 0 && $ai_before === 0 && $before_sequence === 0 && $ai_before_sequence === 0) {
            $handoff_issue = trim(wp_strip_all_tags((string) $ticket->issue));
            $handoff_issue = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', $handoff_issue);
            $handoff_issue = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*)+/iu', ' ', (string) $handoff_issue);
            $handoff_issue = preg_replace('/(?:\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', (string) $handoff_issue);
            $handoff_issue = trim((string) $handoff_issue);
            if (mb_strlen($handoff_issue) < 100) {
                foreach ((array) $rows as $issue_row) {
                    $candidate = trim(wp_strip_all_tags((string) ($issue_row->content ?? '')));
                    $candidate = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', $candidate);
                    $candidate = preg_replace('/(?:\\s*Five minutes have passed\\.?\\s*)+/iu', ' ', (string) $candidate);
                    $candidate = preg_replace('/(?:\\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\\s*)+/iu', ' ', (string) $candidate);
                    $candidate = trim((string) $candidate);
                    if (($issue_row->sender_type ?? '') === 'visitor' && mb_strlen($candidate) >= 100) {
                        $handoff_issue = $candidate;
                        break;
                    }
                }
            }
            $issue_key = preg_replace('/\\s+/u', ' ', mb_strtolower($handoff_issue));
            $issue_found = false;
            if ($handoff_issue !== '') {
                foreach ($messages as $existing_message) {
                    if (($existing_message['sender_type'] ?? '') === 'visitor' && preg_replace('/\\s+/u', ' ', mb_strtolower(trim(wp_strip_all_tags((string) ($existing_message['content'] ?? ''))))) === $issue_key) {
                        $issue_found = true;
                        break;
                    }
                }
                if (!$issue_found) {
                    $messages[] = array(
                        'id' => 0,
                        'message_key' => 'hcissue:' . $id,
                        'source_id' => 0,
                        'sender_type' => 'visitor',
                        'sender_name' => (string) ($ticket->visitor_name ?: 'Customer'),
                        'content' => $handoff_issue,
                        'created_at' => (string) $ticket->created_at,
                    );
                }
            }
        }
        // Every transcript page (initial, retry, incremental and mixed AI/human
        // history) uses the same chronological order and stable stream tie-breaker.
        usort($messages, function($a,$b){
            $ak=(string)($a['message_key']??'');$bk=(string)($b['message_key']??'');
            $rank=function($key){if(strpos($key,'ai:')===0)return 0;if(strpos($key,'hcissue:')===0)return 1;return 2;};
            $ar=$rank($ak);$br=$rank($bk);
            // Sequence numbers are authoritative only within their own stream.
            // Never let a late commit with a smaller AUTO_INCREMENT ID move a
            // later ticket message ahead of an earlier committed ticket message.
            $as=$ar===0?(int)($a['conversation_sequence']??0):(int)($a['ticket_sequence']??0);
            $bs=$br===0?(int)($b['conversation_sequence']??0):(int)($b['ticket_sequence']??0);
            if($ar===$br&&$as>0&&$bs>0&&$as!==$bs)return $as<=>$bs;
            // AI and ticket counters are independent; use the server timestamp
            // only when comparing across streams or legacy rows without sequence.
            $at=(string)($a['created_at']??'');$bt=(string)($b['created_at']??'');
            if($at!==$bt)return strcmp($at,$bt);
            if($ar!==$br)return $ar<=>$br;
            if($as!==$bs&&($as>0||$bs>0))return ($as>0&&$bs>0)?($as<=>$bs):($as>0?-1:1);
            $aid=(int)($a['source_id']??$a['id']??0);$bid=(int)($b['source_id']??$b['id']??0);
            if($aid!==$bid)return $aid<=>$bid;
            return strcmp($ak,$bk);
        });
        $last_delivered_id = $after;
        $last_delivered_sequence = $after_sequence;
        $next_before_sequence = 0;
        foreach ((array) $rows as $delivered_row) { $last_delivered_id = max($last_delivered_id, (int)($delivered_row->id ?? 0)); $last_delivered_sequence = max($last_delivered_sequence, (int)($delivered_row->ticket_sequence ?? 0)); if (!empty($delivered_row->ticket_sequence)) $next_before_sequence = $next_before_sequence ? min($next_before_sequence, (int)$delivered_row->ticket_sequence) : (int)$delivered_row->ticket_sequence; }
        $agent = $ticket->assigned_agent_id ? get_userdata((int) $ticket->assigned_agent_id) : false;
        $hck_ticket_id = 0;
        $hck_ticket_number = '';
        $hck_row = null;
        if ($ticket->status === 'converted' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix.'hck_hc_links')) === $wpdb->prefix.'hck_hc_links') {
            $hck_ticket_id = (int)$wpdb->get_var($wpdb->prepare('SELECT hck_ticket_id FROM '.$wpdb->prefix.'hck_hc_links WHERE hc_ticket_id=%d', $id));
            $hck_row = ($hck_ticket_id && function_exists('hck_get_ticket')) ? hck_get_ticket($hck_ticket_id) : null;
            $hck_ticket_number = ($hck_row && function_exists('hck_get_ticket_number')) ? hck_get_ticket_number($hck_row) : '';
        }
        $guest_access_url='';
        if ($hck_ticket_id && (int)$ticket->user_id===0 && class_exists('HCK_HelpCenter_Integration')) { $guest_access_url=HCK_HelpCenter_Integration::guest_link_for_chat((int)$id,(int)$hck_ticket_id,(string)$ticket->visitor_email,(string)$ticket->visitor_name); }
        $wait_for_assignment = self::handoff_waits_for_assignment();
        $wait_minutes = $wait_for_assignment ? 0 : self::handoff_timeout_minutes();
        $next_ai_before_sequence = 0;
        foreach ((array)($ai_history ?? array()) as $ai_cursor_row) { if (!empty($ai_cursor_row['conversation_sequence'])) $next_ai_before_sequence = $next_ai_before_sequence ? min($next_ai_before_sequence, (int)$ai_cursor_row['conversation_sequence']) : (int)$ai_cursor_row['conversation_sequence']; }
        foreach ((array)($older_ai ?? array()) as $ai_cursor_row) { if (!empty($ai_cursor_row['conversation_sequence'])) $next_ai_before_sequence = $next_ai_before_sequence ? min($next_ai_before_sequence, (int)$ai_cursor_row['conversation_sequence']) : (int)$ai_cursor_row['conversation_sequence']; }
        wp_send_json_success(array(
            'ticket_id' => $id,
            'hck_ticket_id' => $hck_ticket_id,
            'hck_ticket_number' => $hck_ticket_number,
            'auto_created' => ($hck_row && ($hck_row->source??'')==='helpcenter_timeout'),
            'ticket_portal_url' => ($hck_ticket_id && (int)$ticket->user_id > 0) ? home_url('/ticket/view/'.$hck_ticket_id.'/') : '',
            'guest_access_url' => $guest_access_url,
            'guest_access_pending' => ($ticket->status === 'converted' && (int)$ticket->user_id === 0),
            'guest_contact_email' => ($ticket->status === 'converted' && (int)$ticket->user_id === 0) ? (string)$ticket->visitor_email : '',
            'status' => (string) $ticket->status,
            'visitor_name' => (string) $ticket->visitor_name,
            'visitor_email' => (string) $ticket->visitor_email,
            'agent_name' => $agent ? ($agent->display_name ?: $ticket->assigned_agent_name) : (string) $ticket->assigned_agent_name,
            'agent_id' => (int) $ticket->assigned_agent_id,
            'messages' => $messages,
            'has_older_messages' => (bool)$has_older_messages,
            'has_older_ai_messages' => (bool)$has_older_ai_messages,
            'read_acknowledged' => (bool)$read_acknowledged,
            'last_message_id' => (int) $last_delivered_id,
            'last_sequence' => (int) $last_delivered_sequence,
            'next_before_sequence' => (int) $next_before_sequence,
            'next_ai_before_sequence' => (int) $next_ai_before_sequence,
            'wait_minutes' => $wait_minutes,
            'wait_for_assignment' => $wait_for_assignment,
            'queue_started_at' => (string) ($ticket->queue_started_at ?: $ticket->created_at),
            'wait_seconds_remaining' => ($wait_for_assignment || !empty($ticket->assigned_agent_id) || !empty($ticket->accepted_at) || !empty($ticket->agent_connected_at) || !in_array($ticket->status,array('queued','active','waiting_agent','waiting_customer'),true)) ? 0 : max(0, (self::mysql_timestamp($ticket->queue_started_at ?: $ticket->created_at) + $wait_minutes * MINUTE_IN_SECONDS) - time()),
            'agent_assigned' => (!empty($ticket->assigned_agent_id) || !empty($ticket->accepted_at)),
            'max_wait_messages' => 3,
            'queued_extra_messages' => (int) $ticket->queued_extra_messages,
            'agent_typing' => self::is_recent($ticket->agent_typing_at ?? '', 5),
            'agent_online' => self::agent_is_online((int)$ticket->assigned_agent_id),
            'agent_joined' => !empty($ticket->agent_connected_at),
            'agent_connected' => !empty($ticket->agent_connected_at),
            'no_agents_online' => !self::online_agent_ids(),
            'email_mode' => $ticket->status === 'pending_email',
            'converted' => $ticket->status === 'converted',
        ));
    }

    private static function send_json_success_fast($data, $started_at = 0) {
        if (!function_exists('fastcgi_finish_request')) wp_send_json_success($data);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-cache, must-revalidate, max-age=0');
            if ($started_at) header('Server-Timing: app;dur=' . number_format(max(0, (microtime(true) - $started_at) * 1000), 1, '.', ''));
        }
        echo wp_json_encode(array('success' => true, 'data' => $data));
        @fastcgi_finish_request();
        exit;
    }

    /**
     * Publish a visitor message to the assigned agent's private Ably channel
     * BEFORE the transcript write. The visitor session hash is the authority;
     * the endpoint never accepts an arbitrary ticket/session pairing.
     */
    public static function visitor_realtime_publish() {
        wp_send_json_error(array('message' => 'Pre-save realtime publishing is disabled. Messages are delivered after database commit.'), 410);
        self::public_nonce();
        $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $hash = HC_AI_Platform::session_hash($session);
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        $message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')));
        if (!$hash || !$ticket_id || !$message || mb_strlen($message) > 5000 || !preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_id)) {
            wp_send_json_error(array('message' => 'Invalid realtime message request.'), 400);
        }
        global $wpdb;
        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT id,session_hash,status,visitor_name FROM " . self::table() . " WHERE id=%d AND session_hash=%s LIMIT 1",
            $ticket_id, $hash
        ));
        if (!$ticket || !in_array((string)$ticket->status, array('queued','active','waiting_agent','waiting_customer'), true)) {
            wp_send_json_error(array('message' => 'This support conversation is no longer available.'), 403);
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime', 'publish_customer_message')) {
            wp_send_json_error(array('message' => 'Realtime publishing is unavailable.'), 503);
        }
        $payload = array(
            'ticket_id' => $ticket_id,
            'message' => array(
                'id' => 0,
                'client_message_id' => $client_id,
                'sender_type' => 'visitor',
                'sender_name' => sanitize_text_field((string)($ticket->visitor_name ?: 'Customer')),
                'content' => $message,
                'created_at' => current_time('mysql'),
            ),
        );
        if (!HC_Realtime::publish_customer_message($ticket_id, $payload)) {
            wp_send_json_error(array('message' => 'Realtime delivery could not be confirmed.'), 502);
        }
        wp_send_json_success(array('published' => true, 'client_message_id' => $client_id));
    }

    public static function visitor_send() {
        $send_started_at = microtime(true);
        self::public_nonce();
        global $wpdb;
        $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
        $hash = HC_AI_Platform::session_hash($session);
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')));
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        $realtime_delivered = !empty($_POST['realtime_delivered']);
        if (!$hash || !$ticket_id || mb_strlen($message) < 1 || mb_strlen($message) > 5000) wp_send_json_error(array('message' => 'Enter a message of up to 5,000 characters.'));

        $ticket_table = self::table();
        $message_table = self::messages_table();
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d AND session_hash=%s", $ticket_id, $hash));
        if (!$ticket || in_array($ticket->status, array('closed','converted'), true)) wp_send_json_error(array('message' => $ticket && $ticket->status === 'converted' ? 'This conversation has been converted. Continue in the HCK ticket portal.' : 'This support conversation is closed or unavailable.'), 403);
        $ticket = self::maybe_timeout($ticket);
        if (in_array($ticket->status, array('pending_email','converted','closed'), true)) wp_send_json_error(array('message' => $ticket->status === 'converted' ? 'This conversation is now read-only. Please continue in your HCK ticket portal.' : 'This conversation has moved to email follow-up or is closed.'), 403);

        // Unique client IDs make retries idempotent. Check before reserving one of
        // the three pre-agent messages so a duplicate retry does not consume quota.
        $existing_id = $client_id !== '' ? (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$message_table} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1", $ticket_id, $client_id
        )) : 0;
        if ($existing_id) {
            // A retry is also a reconciliation opportunity: re-emit the durable
            // event so a recipient that missed the original live publish can catch up.
            if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($ticket_id, 'message.created', $existing_id);
            $existing_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d", $existing_id));
            $message_data = $existing_row ? self::format_message($existing_row, $session) : null;
            wp_send_json_success(array('message_id'=>$existing_id,'message_data'=>$message_data,'message'=>'Message was already saved.','duplicate'=>true));
        }

        $prejoin = in_array($ticket->status, array('queued','active','waiting_agent','waiting_customer'), true) && empty($ticket->agent_connected_at);
        $reserved_wait_slot = false;
        $release_wait_slot = function() use (&$reserved_wait_slot, $wpdb, $ticket_table, $ticket_id) {
            if (!$reserved_wait_slot) return;
            $released = $wpdb->query($wpdb->prepare("UPDATE {$ticket_table} SET queued_extra_messages=GREATEST(queued_extra_messages-1,0) WHERE id=%d",$ticket_id));
            if ($released === false) error_log('[HelpCenter visitor send] Could not release a pre-agent message reservation for ticket '.$ticket_id.': '.$wpdb->last_error);
            else $reserved_wait_slot = false;
        };
        if ($prejoin) {
            // Atomic quota reservation prevents simultaneous requests from all
            // passing a stale queued_extra_messages value.
            $reserved = $wpdb->query($wpdb->prepare(
                "UPDATE {$ticket_table} SET queued_extra_messages=queued_extra_messages+1 WHERE id=%d AND status IN ('queued','active','waiting_agent','waiting_customer') AND agent_connected_at IS NULL AND queued_extra_messages<3",
                $ticket_id
            ));
            if ($reserved === 1) {
                $reserved_wait_slot = true;
            } else {
                $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d AND session_hash=%s", $ticket_id, $hash));
                if (!$ticket || in_array($ticket->status, array('closed','converted','pending_email'), true)) wp_send_json_error(array('message'=>'This support conversation is closed or unavailable.'),403);
                $prejoin = in_array($ticket->status, array('queued','active','waiting_agent','waiting_customer'), true) && empty($ticket->agent_connected_at);
                if ($prejoin && (int)$ticket->queued_extra_messages >= 3) wp_send_json_error(array('message'=>'You have used all three messages allowed before an agent connects. Please wait for a support specialist.'),429);
            }
        }

        $insert_duplicate = false;
        if ($wpdb->query('START TRANSACTION') === false) {
            $release_wait_slot();
            wp_send_json_error(array('message'=>'Your message could not start a safe save. Please retry.'),503);
        }
        $wpdb->last_error='';
        $locked_ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d AND session_hash=%s FOR UPDATE",$ticket_id,$hash));
        $ticket_lock_error=(string)$wpdb->last_error;
        if($ticket_lock_error!==''||!$locked_ticket||!in_array((string)($locked_ticket->status??''),array('queued','active','waiting_agent','waiting_customer'),true)){
            $wpdb->query('ROLLBACK');$release_wait_slot();
            if($ticket_lock_error!=='')wp_send_json_error(array('message'=>'The conversation state could not be verified. Please retry.'),503);
            wp_send_json_error(array('message'=>'This conversation is closed or has moved to follow-up. Please refresh the page.'),403);
        }
        $ticket=$locked_ticket;
        $message_id=self::insert_message(
            $ticket_id,(int)$ticket->conversation_id,'visitor',(int)$ticket->user_id,
            (string)$ticket->visitor_name,$message,$client_id,$insert_duplicate,'not_required',false,false
        );
        if (!$message_id) {
            $wpdb->query('ROLLBACK');
            $release_wait_slot();
            wp_send_json_error(array('message' => 'Your message could not be saved. Please try again.'), 500);
        }
        if ($insert_duplicate) {
            $wpdb->query('ROLLBACK');
            $release_wait_slot();
            if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($ticket_id, 'message.created', $message_id);
            $message_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d", $message_id));
            $message_data = $message_row ? self::format_message($message_row, $session) : null;
            wp_send_json_success(array('message_id'=>$message_id,'message_data'=>$message_data,'message'=>'Message was already saved.','duplicate'=>true));
        }

        $now = current_time('mysql');
        // One atomic ticket-row update per new message. GREATEST protects the
        // latest-message pointer when customer and agent requests overlap.
        $ticket_update=$wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET status=CASE WHEN last_message_id<=%d AND status NOT IN ('closed','converted','pending_email') THEN IF(agent_connected_at IS NULL,status,'waiting_agent') ELSE status END, last_message_id=GREATEST(last_message_id,%d), last_activity=GREATEST(COALESCE(last_activity,%s),%s), last_visitor_seen_at=GREATEST(COALESCE(last_visitor_seen_at,%s),%s), visitor_typing_at=NULL WHERE id=%d",
            $message_id, $message_id, $now, $now, $now, $now, $ticket_id
        ));
        if($ticket_update===false){$wpdb->query('ROLLBACK');$release_wait_slot();wp_send_json_error(array('message'=>'Your message could not be committed. Please retry.'),500);}
        if(class_exists('HC_Realtime')&&!HC_Realtime::enqueue_ticket_event($ticket_id,'message.created',$message_id)){$wpdb->query('ROLLBACK');$release_wait_slot();wp_send_json_error(array('message'=>'Your message delivery could not be queued safely. Please retry.'),500);}
        if($wpdb->query('COMMIT')===false){
            $wpdb->query('ROLLBACK');$wpdb->last_error='';
            $persisted_message=$wpdb->get_row($wpdb->prepare("SELECT id,ticket_id,sender_type,content FROM {$message_table} WHERE id=%d AND ticket_id=%d",$message_id,$ticket_id));
            $message_read_error=(string)$wpdb->last_error;$wpdb->last_error='';
            $persisted_ticket=$wpdb->get_row($wpdb->prepare("SELECT last_message_id FROM {$ticket_table} WHERE id=%d",$ticket_id));
            $ticket_read_error=(string)$wpdb->last_error;
            if($message_read_error!==''||$ticket_read_error!=='')wp_send_json_error(array('message'=>'The database could not confirm whether your message was saved. Refresh the conversation before retrying.'),503);
            if(!$persisted_message){$release_wait_slot();wp_send_json_error(array('message'=>'Your message could not be committed. Please retry.'),500);}
            $message_confirmed=(int)$persisted_message->ticket_id===$ticket_id&&(string)$persisted_message->sender_type==='visitor'&&(string)$persisted_message->content===$message;
            $ticket_cursor_confirmed=$persisted_ticket&&(int)$persisted_ticket->last_message_id>=(int)$message_id;
            if(!$message_confirmed||!$ticket_cursor_confirmed)wp_send_json_error(array('message'=>'The database could not fully confirm your saved message. Refresh the conversation before retrying.'),503);
            $reserved_wait_slot=false;
        }
        if(class_exists('HC_Realtime'))HC_Realtime::schedule_outbox_flush();
        $message_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d", $message_id));
        $message_data = $message_row ? self::format_message($message_row, $session) : array(
            'id'=>$message_id,'client_message_id'=>$client_id,'sender_type'=>'visitor','sender_user_id'=>(int)$ticket->user_id,
            'sender_name'=>(string)$ticket->visitor_name,'content'=>$message,'created_at'=>$now,'avatar_url'=>''
        );
        self::send_json_success_fast(array('message_id'=>$message_id,'message_data'=>$message_data,'message'=>'Message saved.','realtime_delivered'=>(bool)$realtime_delivered), $send_started_at);
    }

    public static function admin_poll() {
        self::admin_nonce();
        global $wpdb;
        $table = self::table();
        self::retry_due_email_messages();
        // Queue distribution is triggered by an agent becoming available, not by admin polling.
        $queued_to_check = $wpdb->get_results("SELECT * FROM {$table} WHERE status='pending_email' OR status='queued' OR (status IN ('active','waiting_agent') AND agent_connected_at IS NULL) ORDER BY created_at ASC LIMIT 40");
        foreach ((array)$queued_to_check as $queued_ticket) self::maybe_timeout($queued_ticket);
        $message_table = self::messages_table();
        $ticket_select = "SELECT t.*, (SELECT COUNT(*) FROM {$message_table} m WHERE m.ticket_id=t.id AND m.sender_type='visitor' AND m.read_by_agent_at IS NULL) AS unread_count, (SELECT sender_type FROM {$message_table} lm WHERE lm.ticket_id=t.id ORDER BY lm.id DESC LIMIT 1) AS last_sender_type, (SELECT content FROM {$message_table} lm2 WHERE lm2.ticket_id=t.id ORDER BY lm2.id DESC LIMIT 1) AS last_message_preview FROM {$table} t";
        // Keep archived tickets independently retrievable even when the active inbox is busy.
        $rows = $wpdb->get_results($ticket_select . " WHERE t.status<>'archived' ORDER BY CASE WHEN t.status IN ('queued','active','waiting_agent','waiting_customer','pending_email') THEN 0 WHEN t.status NOT IN ('closed') THEN 1 ELSE 2 END, CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC, CASE WHEN t.status IN ('queued','active','waiting_agent','waiting_customer','pending_email') THEN t.created_at ELSE t.last_activity END ASC, t.id ASC LIMIT 150");
        $archived_rows = $wpdb->get_results($ticket_select . " WHERE t.status='archived' ORDER BY t.archived_at DESC,t.id DESC LIMIT 150");
        $rows = array_merge((array)$rows, (array)$archived_rows);
        $tickets = array();
        foreach ((array) $rows as $ticket) {
            $agent = $ticket->assigned_agent_id ? get_userdata((int) $ticket->assigned_agent_id) : false;
            $tickets[] = array(
                'id' => (int) $ticket->id,
                'visitor_name' => (string) $ticket->visitor_name,
                'visitor_email' => (string) $ticket->visitor_email,
                'issue' => (string) $ticket->issue,
                'ai_summary' => (string) ($ticket->ai_summary ?? ''),
                'ai_summary_at' => (string) ($ticket->ai_summary_at ?? ''),
                'visitor_avatar' => get_avatar_url((int)$ticket->user_id, array('size'=>64)),
                'agent_avatar' => $agent ? get_avatar_url((int)$agent->ID, array('size'=>64)) : '',
                'status' => (string) $ticket->status,
                'priority' => (string) ($ticket->priority ?? 'normal'),
                'created_at' => (string) $ticket->created_at,
                'queue_started_at' => (string) ($ticket->queue_started_at ?: $ticket->created_at),
                'last_activity' => (string) $ticket->last_activity,
                'assigned_agent_id' => (int) $ticket->assigned_agent_id,
                'assigned_agent_name' => $agent ? ($agent->display_name ?: $ticket->assigned_agent_name) : (string) $ticket->assigned_agent_name,
                'closed_by_name' => !empty($ticket->closed_by_agent_id) && get_userdata((int)$ticket->closed_by_agent_id) ? (get_userdata((int)$ticket->closed_by_agent_id)->display_name . ' (' . get_userdata((int)$ticket->closed_by_agent_id)->user_email . ')') : '',
                'last_message_id' => (int) $ticket->last_message_id,
                'unread_count' => (int) $ticket->unread_count,
                'last_sender_type' => (string) $ticket->last_sender_type,
                'last_message_preview' => mb_substr((string) $ticket->last_message_preview, 0, 140),
            );
        }
        $counts = array(
            'queued' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0"),
            'active' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('active','waiting_agent','waiting_customer') AND assigned_agent_id>0"),
            'mine' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE assigned_agent_id=%d AND status NOT IN ('closed','archived')", get_current_user_id())),
            'unread' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::messages_table() . " m INNER JOIN {$table} t ON t.id=m.ticket_id WHERE m.sender_type='visitor' AND m.read_by_agent_at IS NULL AND t.status NOT IN ('closed','archived')"),
            'closed' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status='closed'"),
            'archived' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status='archived'"),
            'active_pending' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email')"),
            'online_agents' => count(self::online_agent_ids()),
        );
        // Include an actionable assignment snapshot for supervisors. It reports
        // readiness and capacity blockers without exposing customer transcript data.
        $assignment = self::assignment_snapshot();
        $last_dispatch = get_option('hc_ai_support_last_dispatch', array());
        wp_send_json_success(array('tickets' => $tickets, 'counts' => $counts, 'assignment' => $assignment, 'last_dispatch' => is_array($last_dispatch) ? $last_dispatch : array(), 'server_time' => current_time('mysql')));
    }

    public static function admin_ticket() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $id));
        if (!$ticket) wp_send_json_error(array('message' => 'Ticket not found.'), 404);
        $ticket = self::maybe_timeout($ticket);
        // Legacy supervisor inspection is read-only. Opening this endpoint does
        // not mean every customer message was actually visible to an agent.
        $after = absint($_POST['after_id'] ?? 0);
        $ai_after = absint($_POST['ai_after_id'] ?? 0);
        $after_sequence = absint($_POST['after_sequence'] ?? 0);
        $ai_after_sequence = absint($_POST['ai_after_sequence'] ?? 0);
        if ($after_sequence > 0) {
            $messages = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM " . self::messages_table() . " WHERE ticket_id=%d AND ticket_sequence>%d ORDER BY ticket_sequence ASC LIMIT 350",
                $id, $after_sequence
            ));
        } elseif ($after > 0) {
            // Compatibility for an older cached supervisor script.
            $query_after = max(0, $after - 250);
            $messages = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM " . self::messages_table() . " WHERE ticket_id=%d AND id>%d ORDER BY id ASC LIMIT 350",
                $id, $query_after
            ));
        } else {
            // Bounded latest transcript; message IDs remain permanent identities.
            $page_rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM ".self::messages_table()." WHERE ticket_id=%d ORDER BY ticket_sequence DESC LIMIT 501",$id));
            $messages=array_reverse(array_slice((array)$page_rows,0,500));
        }
        $ai_incremental = ($ai_after_sequence > 0 || $ai_after > 0);
        $context = self::get_ticket_ai_history($ticket, $ai_after, 1000, !$ai_incremental, 0, $ai_after_sequence > 0 ? $ai_after_sequence : null);
        $last_ai_id = $ai_after; $last_ai_sequence = $ai_after_sequence; $last_sequence = $after_sequence;
        foreach ((array) $context as $context_row) { $last_ai_id = max($last_ai_id, (int)($context_row['id'] ?? 0)); $last_ai_sequence = max($last_ai_sequence, (int)($context_row['conversation_sequence'] ?? 0)); }
        foreach ((array) $messages as $message_row) $last_sequence = max($last_sequence, (int)($message_row->ticket_sequence ?? 0));
        $related = array();
        if ($after === 0 && $after_sequence === 0 && (int) $ticket->user_id) {
            $related = $wpdb->get_results($wpdb->prepare("SELECT id,visitor_name,status,created_at,last_activity FROM " . self::table() . " WHERE user_id=%d AND id<>%d ORDER BY last_activity DESC LIMIT 10", (int) $ticket->user_id, $id), ARRAY_A);
        } elseif ($after === 0 && $after_sequence === 0 && !empty($ticket->session_hash)) {
            $related = $wpdb->get_results($wpdb->prepare("SELECT id,visitor_name,status,created_at,last_activity FROM " . self::table() . " WHERE session_hash=%s AND id<>%d ORDER BY last_activity DESC LIMIT 10", $ticket->session_hash, $id), ARRAY_A);
        }
        $agent = $ticket->assigned_agent_id ? get_userdata((int) $ticket->assigned_agent_id) : false;
        $hck_link = null;
        if (function_exists('hck_get_ticket') && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix.'hck_hc_links')) === $wpdb->prefix.'hck_hc_links') {
            $hck_link = $wpdb->get_row($wpdb->prepare('SELECT hck_ticket_id FROM '.$wpdb->prefix.'hck_hc_links WHERE hc_ticket_id=%d', $id));
        }
        $hck_ticket_id = $hck_link ? (int)$hck_link->hck_ticket_id : 0;
        $hck_ticket = ($hck_ticket_id && function_exists('hck_get_ticket')) ? hck_get_ticket($hck_ticket_id) : null;
        $agents = array();
        if (self::can_manage() && $after === 0 && $after_sequence === 0) {
            $users = get_users(array('capability' => 'hc_manage_ai_escalations', 'fields' => array('ID', 'display_name', 'user_login', 'user_email'), 'number' => 100, 'orderby' => 'display_name', 'order' => 'ASC'));
            foreach ((array) $users as $support_user) {
                $agents[] = array('id' => (int) $support_user->ID, 'name' => (string) ($support_user->display_name ?: $support_user->user_login), 'email' => (string) $support_user->user_email, 'online' => self::agent_is_online((int)$support_user->ID));
            }
        }
        wp_send_json_success(array(
            'ticket' => array(
                'id' => (int) $ticket->id,
                'hck_ticket_id' => $hck_ticket_id,
                'hck_ticket_url' => $hck_ticket_id ? (current_user_can('manage_options') ? home_url('/ticket/admin/view/'.$hck_ticket_id.'/') : home_url('/ticket/admin/view/'.$hck_ticket_id.'/')) : '',
                'hck_ticket_number' => ($hck_ticket && function_exists('hck_get_ticket_number')) ? hck_get_ticket_number($hck_ticket) : '',
                'conversation_id' => (int) $ticket->conversation_id,
                'visitor_name' => (string) $ticket->visitor_name,
                'visitor_email' => (string) $ticket->visitor_email,
                'user_id' => (int) $ticket->user_id,
                'status' => (string) $ticket->status,
                'priority' => (string) ($ticket->priority ?? 'normal'),
                'assigned_agent_id' => (int) $ticket->assigned_agent_id,
                'assigned_agent_name' => $agent ? ($agent->display_name ?: $ticket->assigned_agent_name) : (string) $ticket->assigned_agent_name,
                'closed_by_name' => !empty($ticket->closed_by_agent_id) && get_userdata((int)$ticket->closed_by_agent_id) ? (get_userdata((int)$ticket->closed_by_agent_id)->display_name . ' (' . get_userdata((int)$ticket->closed_by_agent_id)->user_email . ')') : '',
                'created_at' => (string) $ticket->created_at,
                'last_activity' => (string) $ticket->last_activity,
                'issue' => (string) $ticket->issue,
                'ai_summary' => (string) ($ticket->ai_summary ?? ''),
                'ai_summary_at' => (string) ($ticket->ai_summary_at ?? ''),
                'visitor_avatar' => get_avatar_url((int)$ticket->user_id, array('size'=>64)),
                'agent_avatar' => $agent ? get_avatar_url((int)$agent->ID, array('size'=>64)) : '',
                'visitor_online' => self::is_recent($ticket->last_visitor_seen_at ?? '', 25),
                'visitor_typing' => self::is_recent($ticket->visitor_typing_at ?? '', 5),
                'agent_online' => self::agent_is_online((int)$ticket->assigned_agent_id),
            'agent_joined' => !empty($ticket->agent_connected_at),
            'agent_connected' => !empty($ticket->agent_connected_at),
            'no_agents_online' => !self::online_agent_ids(),
            'email_mode' => $ticket->status === 'pending_email',
                'agent_typing' => self::is_recent($ticket->agent_typing_at ?? '', 5),
            ),
            'messages' => array_map(function($row) { return self::format_message($row); }, (array) $messages),
            'context' => array_map(function($row) { return array('id'=>(int)($row['id']??0),'conversation_sequence'=>(int)($row['conversation_sequence']??0),'message_key'=>'ai:'.(int)($row['id']??0),'role' => $row['role'], 'content' => $row['content'], 'created_at' => $row['created_at']); }, (array) $context),
            'last_ai_id' => (int) $last_ai_id,
            'last_sequence' => (int) $last_sequence,
            'last_ai_sequence' => (int) $last_ai_sequence,
            'related' => array_map(function($row) { return array('id' => (int) $row['id'], 'visitor_name' => $row['visitor_name'], 'status' => $row['status'], 'created_at' => $row['created_at'], 'last_activity' => $row['last_activity']); }, (array) $related),
            'current_user_id' => get_current_user_id(),
            'agents' => $agents,
        ));
    }

    public static function claim_ticket() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $user = wp_get_current_user();
        if (!$id || !$user || !$user->exists()) wp_send_json_error(array('message' => 'Ticket or agent account is invalid.'));
        if (!in_array((int) $user->ID, self::eligible_agent_ids(), true)) {
            wp_send_json_error(array('message' => 'Your account is not enabled as a Human Support agent. Ask a supervisor to enable it in AI settings.'), 403);
        }

        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $id));
        if (!$ticket || in_array((string) $ticket->status, array('closed', 'converted'), true)) {
            wp_send_json_error(array('message' => 'This ticket is closed or has been converted to HCK.'), 409);
        }
        $ticket = self::maybe_timeout($ticket);
        $assigned_agent_id = (int) ($ticket->assigned_agent_id ?? 0);
        if ($assigned_agent_id && $assigned_agent_id !== (int) $user->ID) {
            wp_send_json_error(array(
                'message' => 'This ticket is already assigned to ' . (string) ($ticket->assigned_agent_name ?? 'another agent') . '. Ask a supervisor to reassign it.'
            ), 409);
        }

        if ($assigned_agent_id === (int) $user->ID) {
            // Preserve idempotent Accept behaviour for the agent who already owns it.
            if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($id, 'ticket.claimed', 0);
            wp_send_json_success(array('message' => 'Ticket assigned to you. Human support now owns this conversation.'));
        }

        $claimed = self::claim_queued_ticket($id, (int) $user->ID, true);
        if (is_wp_error($claimed)) {
            $code = (string) $claimed->get_error_code();
            $http_status = 409;
            if ($code === 'hc_queue_claim_forbidden') $http_status = 403;
            elseif ($code === 'hc_queue_claim_lock_unavailable' || $code === 'hc_queue_claim_transaction') $http_status = 503;
            wp_send_json_error(array('message' => $claimed->get_error_message(), 'code' => $code), $http_status);
        }
        if (!$claimed) {
            wp_send_json_error(array('message' => 'The conversation could not be claimed. Refresh the queue and retry.'), 500);
        }

        // ticket.assigned and legacy ticket.claimed were queued atomically by the shared claim writer.
        wp_send_json_success(array('message' => 'Ticket assigned to you. Human support now owns this conversation.'));
    }

        public static function transfer_ticket() {
        self::admin_nonce();global $wpdb;
        $id=absint($_POST['ticket_id']??0);$target_id=absint($_POST['agent_id']??0);$ticket=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM ".self::table()." WHERE id=%d",$id)):null;
        if(!$ticket||in_array((string)$ticket->status,array('closed','converted','archived'),true))wp_send_json_error(array('message'=>'This ticket is closed, archived, converted, or unavailable. Restore it before transferring.'),409);
        $owner=(int)$ticket->assigned_agent_id===get_current_user_id();
        $supervisor=current_user_can('manage_options')||(function_exists('hck_is_supervisor_user')&&hck_is_supervisor_user())||(current_user_can('hc_manage_ai_escalations')&&!current_user_can('hc_agent_portal_access'));
        if(!$owner&&!$supervisor)wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can transfer this ticket.'),403);
        if($target_id===(int)$ticket->assigned_agent_id)wp_send_json_success(array('message'=>$target_id?'This agent already owns the conversation.':'This conversation is already unassigned.'));
        $target=$target_id?get_userdata($target_id):false;
        if($target_id&&(!$target||!in_array($target_id,self::eligible_agent_ids(),true)))wp_send_json_error(array('message'=>'Choose an enabled Human Support agent.'),400);
        if($target_id&&!self::agent_is_online($target_id))wp_send_json_error(array('message'=>'That agent is currently offline. Choose an online agent so the visitor is not left waiting.'),409);
        if($target_id&&self::agent_in_cooldown($target_id))wp_send_json_error(array('message'=>'That agent is still in the post-resolution cooldown period.'),409);
        $capacity_lock_held=false;
        if($target_id){$admission=self::acquire_helpcenter_admission_lock($target_id);if(is_wp_error($admission)){$meta=$admission->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):503;wp_send_json_error(array('message'=>$admission->get_error_message()),$http);}$capacity_lock_held=true;if((class_exists('HC_Agent_Team_Management')&&HC_Agent_Team_Management::is_queue_excluded($target_id,'helpcenter'))||!self::agent_is_online($target_id)||self::agent_in_cooldown($target_id)){hck_release_agent_capacity_lock($target_id);wp_send_json_error(array('message'=>'The selected agent is no longer eligible to receive this conversation. They may have been removed from the HelpCenter queue.'),409);}}
        $now=current_time('mysql');$new_name=$target?(string)($target->display_name?:$target->user_login):'Unassigned';$new_status=(string)$ticket->status==='pending_email'?'pending_email':($target?'active':'queued');
        $result=self::persist_ticket_lifecycle_transition($id,(string)$ticket->status,array('queued','active','waiting_agent','waiting_customer','pending_email'),array(
            'assigned_agent_id'=>$target?(int)$target->ID:0,'assigned_agent_name'=>$new_name,'status'=>$new_status,
            'agent_typing_at'=>null,'visitor_typing_at'=>null,'agent_connected_at'=>null,'last_agent_seen_at'=>null,
            'accepted_at'=>$target?$now:null,'last_activity'=>$now,'queue_started_at'=>(string)($ticket->queue_started_at?:$ticket->created_at)
        ),static function($locked_ticket)use($new_name){$old=trim((string)($locked_ticket->assigned_agent_name??''))?:'Unassigned';return 'Ticket ownership changed from '.$old.' to '.$new_name.'.';},(int)$ticket->assigned_agent_id,'ticket.transferred');
        if($capacity_lock_held)hck_release_agent_capacity_lock($target_id);
        if(is_wp_error($result)){$meta=$result->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):500;wp_send_json_error(array('message'=>$result->get_error_message()),$http);}
        if($target)wp_clear_scheduled_hook('hc_ai_escalation_timeout',array((int)$id));
        if(class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $target_id));
        if($target&&class_exists('HC_Web_Push'))HC_Web_Push::send('agent',$target_id,'Support ticket assigned','A customer conversation has been transferred to you.',home_url('/support-agent/?tab=assigned&ticket='.(int)$id),'hc-agent-transfer-'.$id.'-'.$now,$id,$now);
        if(function_exists('hck_request_support_assignment_recovery'))hck_request_support_assignment_recovery(2);
        wp_send_json_success(array('message'=>'Ticket reassigned to '.$new_name.'.'));
    }


    public static function admin_send() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? ($_POST['reply'] ?? ''))));
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        if (!$id || mb_strlen($message) < 1 || mb_strlen($message) > 5000) {
            wp_send_json_error(array('message'=>'Enter a reply of up to 5,000 characters.'),400);
        }

        $ticket_table = self::table();
        $message_table = self::messages_table();
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d",$id));
        if (!$ticket) wp_send_json_error(array('message'=>'Ticket not found.'),404);
        $ticket = self::maybe_timeout($ticket);
        if (!$ticket || in_array((string)$ticket->status,array('closed','converted'),true)) {
            wp_send_json_error(array('message'=>'This ticket is closed or has been converted to HCK.'),409);
        }
        if ((int)$ticket->assigned_agent_id !== get_current_user_id() && !current_user_can('manage_options')) {
            wp_send_json_error(array('message'=>'Claim this ticket before replying. Only the assigned agent or a supervisor can send replies.'),403);
        }

        foreach (array($ticket_table,$message_table) as $transaction_table) {
            $wpdb->last_error = '';
            $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
            if (!empty($wpdb->last_error) || !$table_status || strtolower((string)($table_status->Engine ?? '')) !== 'innodb') {
                wp_send_json_error(array('message'=>'Replies are unavailable because ticket/transcript storage is not transaction-ready. No reply was sent.'),503);
            }
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
            || !method_exists('HC_Realtime','enqueue_ticket_event') || !method_exists('HC_Realtime','schedule_outbox_flush')
            || !HC_Realtime::outbox_storage_ready()) {
            wp_send_json_error(array('message'=>'The realtime reply-delivery queue is unavailable. No reply was sent.'),503);
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            wp_send_json_error(array('message'=>'A safe reply transaction could not be started. Please retry.'),503);
        }

        $wpdb->last_error = '';
        $locked_ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$id));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket could not be locked safely. No reply was sent.'),503);
        }
        if (!$locked_ticket || in_array((string)$locked_ticket->status,array('closed','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is closed or has been converted to HCK.'),409);
        }
        if ((int)$locked_ticket->assigned_agent_id !== get_current_user_id() && !current_user_can('manage_options')) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you. Refresh before replying.'),403);
        }

        $user = wp_get_current_user();
        $email_mode = (string)$locked_ticket->status === 'pending_email';
        $duplicate = false;
        $message_id = self::insert_message(
            $id,(int)$locked_ticket->conversation_id,'agent',get_current_user_id(),
            $user->display_name ?: $user->user_login,$message,$client_id,$duplicate,
            $email_mode ? 'pending' : 'not_required',false,false
        );
        if (!$message_id) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply could not be saved. Please try again.'),500);
        }
        if ($duplicate) {
            $wpdb->query('ROLLBACK');
            // Re-emit the previously committed row so a reconnecting recipient
            // can reconcile even if the original event was missed.
            HC_Realtime::publish_ticket_event($id,'message.created',$message_id);
            $existing_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d",$message_id));
            wp_send_json_success(array('message'=>'Reply was already saved.','message_id'=>$message_id,
                'message_data'=>$existing_row ? self::format_message($existing_row) : null,'duplicate'=>true));
        }

        $now = current_time('mysql');
        $next_status = $email_mode ? 'pending_email' : 'waiting_customer';
        $ticket_update = $wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET admin_reply=IF(last_message_id<=%d,%s,admin_reply),status=IF(last_message_id<=%d,%s,status),replied_at=IF(last_message_id<=%d,%s,replied_at),last_activity=GREATEST(COALESCE(last_activity,%s),%s),last_message_id=GREATEST(last_message_id,%d),agent_typing_at=NULL,last_agent_seen_at=GREATEST(COALESCE(last_agent_seen_at,%s),%s),agent_connected_at=GREATEST(COALESCE(agent_connected_at,%s),%s) WHERE id=%d",
            $message_id,$message,$message_id,$next_status,$message_id,$now,$now,$now,$message_id,$now,$now,$now,$now,$id
        ));
        if ($ticket_update === false || $ticket_update === 0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply could not be committed. Please retry.'),500);
        }
        if (!HC_Realtime::enqueue_ticket_event($id,'message.created',$message_id)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply delivery could not be queued safely. No reply was committed.'),503);
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The database could not confirm whether the reply was committed. Refresh the ticket before retrying.'),503);
        }
        HC_Realtime::schedule_outbox_flush();

        $email_sent = null;
        if ($email_mode) {
            $email_state = (string)$wpdb->get_var($wpdb->prepare("SELECT email_status FROM {$message_table} WHERE id=%d",$message_id));
            if ($email_state === 'sent') $email_sent = true;
            elseif (in_array($email_state,array('pending','failed','sending'),true)) wp_schedule_single_event(time(),'hc_ai_support_retry_message_email',array((int)$message_id));
        }
        $message_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d",$message_id));
        wp_send_json_success(array(
            'message'=>$email_mode ? ($email_sent === true ? 'Email follow-up already delivered.' : 'Reply saved in the ticket. Email delivery has been queued and will retry automatically if needed.') : 'Reply sent in the live conversation.',
            'message_id'=>$message_id,'message_data'=>$message_row ? self::format_message($message_row) : null,
            'email_sent'=>$email_sent,'email_mode'=>$email_mode
        ));
    }


    public static function set_ticket_priority() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $priority = sanitize_key(wp_unslash($_POST['priority'] ?? 'normal'));
        if (!$id || !in_array($priority, array('low','normal','high','urgent'), true)) {
            wp_send_json_error(array('message'=>'Choose a valid ticket and priority.'),400);
        }

        $ticket_table = self::table();
        $message_table = self::messages_table();
        foreach (array($ticket_table,$message_table) as $transaction_table) {
            $wpdb->last_error = '';
            $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
            if (!empty($wpdb->last_error) || !$table_status || strtolower((string)($table_status->Engine ?? '')) !== 'innodb') {
                wp_send_json_error(array('message'=>'Priority updates are unavailable because ticket/transcript storage is not transaction-ready. No change was made.'),503);
            }
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
            || !method_exists('HC_Realtime','enqueue_ticket_event')
            || !method_exists('HC_Realtime','schedule_outbox_flush')
            || !HC_Realtime::outbox_storage_ready()) {
            wp_send_json_error(array('message'=>'The realtime audit queue is unavailable. No priority change was made.'),503);
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            wp_send_json_error(array('message'=>'A safe priority update could not be started. Please retry.'),503);
        }

        $wpdb->last_error = '';
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$id));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket could not be locked safely. No priority change was made.'),503);
        }
        if (!$ticket || in_array((string)$ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This HelpCenter conversation is no longer editable.'),409);
        }
        if ((int)$ticket->assigned_agent_id !== get_current_user_id() && !current_user_can('manage_options')) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can change priority.'),403);
        }
        if ((string)$ticket->priority === $priority) {
            $wpdb->query('ROLLBACK');
            wp_send_json_success(array('priority'=>$priority,'message'=>'Priority unchanged.'));
        }

        $now = current_time('mysql');
        $updated = $wpdb->update($ticket_table,array('priority'=>$priority,'last_activity'=>$now),array('id'=>$id),array('%s','%s'),array('%d'));
        if ($updated !== 1) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Ticket priority could not be updated. Please retry.'),500);
        }

        $duplicate = false;
        $message_id = self::insert_message(
            $id,(int)$ticket->conversation_id,'system',0,'System',
            'Ticket priority changed to '.ucfirst($priority).'.','',
            $duplicate,'not_required',false,false
        );
        if (!$message_id || $duplicate) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The priority audit message could not be saved. No change was committed.'),500);
        }
        $cursor_updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET last_message_id=GREATEST(last_message_id,%d),last_activity=GREATEST(COALESCE(last_activity,%s),%s) WHERE id=%d",
            (int)$message_id,$now,$now,$id
        ));
        if ($cursor_updated === false || $cursor_updated === 0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The priority audit message could not be linked to the ticket. No change was committed.'),500);
        }
        if (!HC_Realtime::enqueue_ticket_event($id,'message.created',(int)$message_id)
            || !HC_Realtime::enqueue_ticket_event($id,'ticket.priority',(int)$message_id)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The priority realtime event could not be saved. No change was committed.'),503);
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The database could not confirm whether the priority update completed. Refresh the ticket before retrying.'),503);
        }
        HC_Realtime::schedule_outbox_flush();
        wp_send_json_success(array('priority'=>$priority,'message'=>'Ticket priority updated.'));
    }

    public static function admin_send_note() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')));
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        if (!$id || mb_strlen($message) < 1 || mb_strlen($message) > 5000) {
            wp_send_json_error(array('message'=>'Enter an internal note of up to 5,000 characters.'),400);
        }

        $ticket_table = self::table();
        $message_table = self::messages_table();
        foreach (array($ticket_table,$message_table) as $transaction_table) {
            $wpdb->last_error = '';
            $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
            if (!empty($wpdb->last_error) || !$table_status || strtolower((string)($table_status->Engine ?? '')) !== 'innodb') {
                wp_send_json_error(array('message'=>'Internal notes are unavailable because ticket/transcript storage is not transaction-ready. No note was saved.'),503);
            }
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
            || !method_exists('HC_Realtime','enqueue_ticket_event') || !method_exists('HC_Realtime','schedule_outbox_flush')
            || !HC_Realtime::outbox_storage_ready()) {
            wp_send_json_error(array('message'=>'The realtime ticket update queue is unavailable. No note was saved.'),503);
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            wp_send_json_error(array('message'=>'A safe internal-note transaction could not be started. Please retry.'),503);
        }

        $wpdb->last_error = '';
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$id));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket could not be locked safely. No note was saved.'),503);
        }
        if (!$ticket || in_array((string)$ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is not active or has been converted to HCK.'),409);
        }
        if ((int)$ticket->assigned_agent_id !== get_current_user_id() && !current_user_can('manage_options')) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can add an internal note.'),403);
        }

        $user = wp_get_current_user();
        $duplicate = false;
        $message_id = self::insert_message(
            $id,(int)$ticket->conversation_id,'internal_note',get_current_user_id(),
            $user->display_name ?: $user->user_login,$message,$client_id,$duplicate,
            'not_required',false,false
        );
        if (!$message_id) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Internal note could not be saved.'),500);
        }
        if ($duplicate) {
            $wpdb->query('ROLLBACK');
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d",$message_id));
            wp_send_json_success(array('message'=>'Internal note was already saved. It is visible only to support staff.',
                'message_id'=>$message_id,'message_data'=>$row ? self::format_message($row) : null,'duplicate'=>true));
        }

        $now = current_time('mysql');
        $ticket_update = $wpdb->query($wpdb->prepare(
            "UPDATE {$ticket_table} SET last_message_id=GREATEST(last_message_id,%d),last_activity=GREATEST(COALESCE(last_activity,%s),%s),last_agent_seen_at=%s,agent_connected_at=%s WHERE id=%d",
            (int)$message_id,$now,$now,$now,$now,$id
        ));
        if ($ticket_update === false || $ticket_update === 0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Internal note could not be linked to the ticket. No note was committed.'),500);
        }
        // ticket.updated contains invalidation metadata only. Never publish the
        // internal-note message itself to customer or visitor channels.
        if (!HC_Realtime::enqueue_ticket_event($id,'ticket.updated',0)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The internal-note update event could not be saved. No note was committed.'),503);
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The database could not confirm whether the internal note was saved. Refresh before retrying.'),503);
        }
        HC_Realtime::schedule_outbox_flush();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$message_table} WHERE id=%d",$message_id));
        wp_send_json_success(array('message'=>'Internal note saved. It is visible only to support staff.',
            'message_id'=>$message_id,'message_data'=>$row ? self::format_message($row) : null));
    }


    public static function generate_ticket_summary() {
        self::admin_nonce();
        global $wpdb;
        $id = absint($_POST['ticket_id'] ?? 0);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $id));
        if (!$ticket) wp_send_json_error(array('message'=>'Ticket not found.'),404);
        // AI summaries are available to authorized support staff whenever the AI provider is configured.
        if (!class_exists('HC_AI') || !method_exists('HC_AI','chat_model')) wp_send_json_error(array('message'=>'The configured AI chat provider is not available.'),503);
        $events = array();
        foreach (self::get_ticket_ai_history($ticket, 0, 1500) as $row) {
            $events[] = array('at'=>(string)$row['created_at'],'text'=>(($row['role']==='user'?'Customer':'AI assistant').': '.wp_strip_all_tags((string)$row['content'])));
        }
        $human_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT sender_type,sender_name,content,created_at FROM " . self::messages_table() . " WHERE ticket_id=%d AND sender_type<>'internal_note' ORDER BY id ASC LIMIT 1000",
            $id
        ));
        foreach ((array)$human_rows as $row) {
            $label = $row->sender_type === 'visitor' ? 'Customer' : ($row->sender_type === 'system' ? 'System' : 'Support agent ' . $row->sender_name);
            $events[] = array('at'=>(string)$row->created_at,'text'=>$label.': '.wp_strip_all_tags((string)$row->content));
        }
        usort($events, function($a,$b){ return strcmp($a['at'],$b['at']); });
        $history = array_slice(array_column($events,'text'), -180);
        $prompt = "Create a concise internal support-agent handover overview using ONLY the transcript below. Format the answer in clean Markdown with a short heading and 4-6 bullet points: customer issue, important facts/order references, what AI/support already tried or promised, unresolved questions, and recommended next step. Clearly identify missing information. Do not invent facts or claim an action is complete unless the transcript says so.\n\nTicket issue: " . (string)$ticket->issue . "\n\nTranscript:\n" . implode("\n", $history);
        try {
            $summary = HC_AI::chat_model(array(
                array('role'=>'system','content'=>'You are a precise customer-support case summarizer. Do not answer the customer. Produce an internal agent handover only. Follow the requested Markdown format. Summarize only verified transcript facts.'),
                array('role'=>'user','content'=>$prompt)
            ));
        } catch (Throwable $e) {
            error_log('[HelpCenter] Ticket summary exception for ticket '.$id.': '.$e->getMessage());
            wp_send_json_error(array('message'=>'Summary generation failed inside the AI provider. Check the HelpCenter PHP error log for the ticket summary exception.'),502);
        }
        if (is_wp_error($summary) || !is_string($summary) || trim($summary)==='') {
            $reason = is_wp_error($summary) ? $summary->get_error_message() : 'The AI provider returned an empty summary.';
            error_log('[HelpCenter] Ticket summary provider error for ticket '.$id.': '.$reason);
            wp_send_json_error(array('message'=>$reason),502);
        }
        $summary = mb_substr(trim($summary),0,8000);
        $now = current_time('mysql');
        $wpdb->update(self::table(), array('ai_summary'=>$summary,'ai_summary_at'=>$now), array('id'=>$id), array('%s','%s'), array('%d'));
        wp_send_json_success(array('summary'=>$summary,'generated_at'=>$now));
    }

    public static function force_logout_agent() {
        self::admin_nonce();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message'=>'Only a site administrator can force logout an agent.'),403);
        }
        $agent_id=absint($_POST['agent_id']??0);
        if (!$agent_id || !in_array($agent_id,self::eligible_agent_ids(),true)) {
            wp_send_json_error(array('message'=>'Choose an enabled support agent.'),400);
        }
        if (!class_exists('HC_Agent_Portal') || !method_exists('HC_Agent_Portal','force_logout_agent_account')) {
            wp_send_json_error(array('message'=>'The shared agent logout and ticket-release service is unavailable.'),503);
        }

        $released=HC_Agent_Portal::force_logout_agent_account(
            $agent_id,
            get_current_user_id(),
            'This ticket was returned to the support queue by an administrator.'
        );
        if (is_wp_error($released)) {
            wp_send_json_error(array('message'=>$released->get_error_message()),500);
        }

        $user=get_userdata($agent_id);
        $name=$user?($user->display_name?:$user->user_login):'Agent';
        $hc_count=(int)($released['helpcenter_released']??0);
        $hck_count=(int)($released['hck_released']??0);
        wp_send_json_success(array(
            'message'=>$name.' has been force-logged out. '.$hc_count.' HelpCenter conversation(s) and '.$hck_count.' HCK ticket(s) were returned to their queues or reassigned.',
            'helpcenter_released'=>$hc_count,
            'hck_released'=>$hck_count
        ));
    }

        public static function archive_ticket() {
        self::admin_nonce();global $wpdb;
        $id=absint($_POST['ticket_id']??0);$ticket=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM ".self::table()." WHERE id=%d",$id)):null;
        if(!$ticket)wp_send_json_error(array('message'=>'Ticket not found.'),404);
        if((string)$ticket->status==='archived')wp_send_json_success(array('message'=>'Ticket is already archived.'));
        if((string)$ticket->status!=='closed')wp_send_json_error(array('message'=>'Close the ticket before archiving it. Active conversations cannot be archived.'),409);
        $now=current_time('mysql');$user=wp_get_current_user();$name=$user?(string)($user->display_name?:$user->user_login):'a support supervisor';
        $result=self::persist_ticket_lifecycle_transition($id,'closed',array('closed'),array('archived_from_status'=>'closed','archived_at'=>$now,'status'=>'archived','last_activity'=>$now),'Ticket archived by '.$name.'. The full transcript and attachments have been preserved.',(int)$ticket->assigned_agent_id,'ticket.archived');
        if(is_wp_error($result)){$meta=$result->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):500;wp_send_json_error(array('message'=>$result->get_error_message()),$http);}
        wp_send_json_success(array('message'=>'Ticket archived. Its transcript and attachments have been preserved.'));
    }


        public static function restore_ticket() {
        self::admin_nonce();global $wpdb;
        $id=absint($_POST['ticket_id']??0);$target_id=absint($_POST['agent_id']??0);$ticket=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM ".self::table()." WHERE id=%d",$id)):null;
        if(!$ticket||(string)$ticket->status!=='archived')wp_send_json_error(array('message'=>'Archived ticket not found.'),404);
        if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'Only a supervisor can restore archived tickets.'),403);
        $target=$target_id?get_userdata($target_id):false;
        if($target_id&&(!$target||!in_array($target_id,self::eligible_agent_ids(),true)))wp_send_json_error(array('message'=>'Choose an enabled support agent.'),400);
        if($target_id&&!self::agent_is_online($target_id))wp_send_json_error(array('message'=>'The selected agent is currently offline.'),409);
        if($target_id&&self::agent_in_cooldown($target_id))wp_send_json_error(array('message'=>'The selected agent is still in the post-resolution cooldown period.'),409);
        $capacity_lock_held=false;
        if($target_id){$admission=self::acquire_helpcenter_admission_lock($target_id);if(is_wp_error($admission)){$meta=$admission->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):503;wp_send_json_error(array('message'=>$admission->get_error_message()),$http);}$capacity_lock_held=true;if((class_exists('HC_Agent_Team_Management')&&HC_Agent_Team_Management::is_queue_excluded($target_id,'helpcenter'))||!self::agent_is_online($target_id)||self::agent_in_cooldown($target_id)){hck_release_agent_capacity_lock($target_id);wp_send_json_error(array('message'=>'The selected agent is no longer eligible to receive a restored conversation. They may have been removed from the HelpCenter queue.'),409);}}
        $now=current_time('mysql');$name=$target?(string)($target->display_name?:$target->user_login):'';
        $result=self::persist_ticket_lifecycle_transition($id,'archived',array('archived'),array(
            'status'=>$target?'active':'queued','assigned_agent_id'=>$target?(int)$target->ID:0,'assigned_agent_name'=>$name,
            'archived_from_status'=>'','archived_at'=>null,'queue_started_at'=>(string)($ticket->queue_started_at?:$ticket->created_at),
            'accepted_at'=>$target?$now:null,'agent_connected_at'=>null,'last_agent_seen_at'=>null,'agent_typing_at'=>null,'visitor_typing_at'=>null,'last_activity'=>$now
        ),$target?('Archived ticket restored and assigned to '.$name.'.'):'Archived ticket restored to the unassigned support queue.',(int)$ticket->assigned_agent_id,'ticket.restored');
        if($capacity_lock_held)hck_release_agent_capacity_lock($target_id);
        if(is_wp_error($result)){$meta=$result->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):500;wp_send_json_error(array('message'=>$result->get_error_message()),$http);}
        if(!$target)self::assign_available_agent($id);
        wp_send_json_success(array('message'=>$target?'Ticket restored and assigned to '.$name.'.':'Ticket restored to the unassigned queue.'));
    }


    private static function persist_ticket_lifecycle_transition($ticket_id, $expected_status, $allowed_statuses, $data, $message_content, $expected_assigned_agent_id = null, $realtime_event = '') {
        global $wpdb;
        $ticket_id=absint($ticket_id);$ticket_table=self::table();$message_table=self::messages_table();
        $allowed_statuses=array_values(array_unique(array_map('strval',(array)$allowed_statuses)));
        if(!$ticket_id||!in_array((string)$expected_status,$allowed_statuses,true)||!is_array($data)||empty($data['status']))return new WP_Error('hc_lifecycle_invalid_transition','This ticket transition request is invalid.',array('status'=>400));
        foreach(array($ticket_table,$message_table)as$transaction_table){
            $wpdb->last_error='';$table_status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
            if(!empty($wpdb->last_error)||!$table_status||strtolower((string)($table_status->Engine??''))!=='innodb')return new WP_Error('hc_lifecycle_storage_unavailable','Ticket history storage is not transaction-ready. No change was made.',array('status'=>503));
        }
        $realtime_event=sanitize_key((string)$realtime_event);
        if($realtime_event!=='') {
            if(!class_exists('HC_Realtime')||!method_exists('HC_Realtime','enqueue_ticket_event')
                ||!method_exists('HC_Realtime','schedule_outbox_flush')
                ||!HC_Realtime::outbox_storage_ready())
                return new WP_Error('hc_lifecycle_realtime_unavailable','The realtime audit queue is not transaction-ready. No ticket change was made.',array('status'=>503));
        }

        if($wpdb->query('START TRANSACTION')===false)return new WP_Error('hc_lifecycle_transaction_start','The ticket change could not start safely. Please retry.',array('status'=>503));
        try{
            $wpdb->last_error='';$locked_ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$ticket_id));
            if(!empty($wpdb->last_error)){$wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_ticket_lock_failed','The ticket could not be locked safely.',array('status'=>503));}
            if(!$locked_ticket){$wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_ticket_missing','Ticket not found.',array('status'=>404));}
            if((string)$locked_ticket->status!==(string)$expected_status||!in_array((string)$locked_ticket->status,$allowed_statuses,true)){
                $wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_status_changed','This conversation changed before the action completed. Refresh and try again.',array('status'=>409));
            }
            if($expected_assigned_agent_id!==null&&(int)$locked_ticket->assigned_agent_id!==absint($expected_assigned_agent_id)){
                $wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_assignment_changed','The conversation assignment changed. Refresh and try again.',array('status'=>409));
            }
            $old_agent_id=(int)($locked_ticket->assigned_agent_id??0);
            $updated=$wpdb->update($ticket_table,$data,array('id'=>$ticket_id,'status'=>(string)$locked_ticket->status,'assigned_agent_id'=>$old_agent_id));
            if($updated!==1){$wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_ticket_update_failed','The ticket state could not be saved. No change was committed.',array('status'=>500));}
            $content=is_callable($message_content)?(string)call_user_func($message_content,$locked_ticket):(string)$message_content;
            $was_duplicate=false;
            $message_id=self::insert_message($ticket_id,(int)$locked_ticket->conversation_id,'system',0,'System',$content,'',$was_duplicate,'not_required',false,false);
            if(!$message_id||$was_duplicate){$wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_transcript_failed','The ticket history entry could not be saved. No state change was committed.',array('status'=>500));}
            $now=(string)($data['last_activity']??current_time('mysql'));
            $cursor_updated=$wpdb->query($wpdb->prepare("UPDATE {$ticket_table} SET last_message_id=GREATEST(last_message_id,%d),last_activity=GREATEST(COALESCE(last_activity,%s),%s) WHERE id=%d AND status=%s",(int)$message_id,$now,$now,$ticket_id,(string)$data['status']));
            if($cursor_updated===false||$cursor_updated===0){$wpdb->query('ROLLBACK');return new WP_Error('hc_lifecycle_cursor_failed','The ticket history cursor could not be updated. No state change was committed.',array('status'=>500));}
            if($realtime_event!==''&&!HC_Realtime::enqueue_ticket_event($ticket_id,$realtime_event,(int)$message_id)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('hc_lifecycle_realtime_queue_failed','The ticket realtime audit event could not be saved. No state change was committed.',array('status'=>503));
            }

            if($wpdb->query('COMMIT')===false){
                $wpdb->query('ROLLBACK');$wpdb->last_error='';
                $persisted_ticket=$wpdb->get_row($wpdb->prepare("SELECT status,assigned_agent_id,last_message_id FROM {$ticket_table} WHERE id=%d",$ticket_id));
                $ticket_error=(string)$wpdb->last_error;$wpdb->last_error='';
                $persisted_message=$wpdb->get_row($wpdb->prepare("SELECT ticket_id,sender_type,content FROM {$message_table} WHERE id=%d AND ticket_id=%d",(int)$message_id,$ticket_id));
                $message_error=(string)$wpdb->last_error;
                $expected_agent_id=array_key_exists('assigned_agent_id',$data)?(int)$data['assigned_agent_id']:$old_agent_id;
                $expected_content=function_exists('mb_substr')?mb_substr(trim($content),0,5000):substr(trim($content),0,5000);
                if($ticket_error!==''||$message_error!==''||!$persisted_ticket||(string)$persisted_ticket->status!==(string)$data['status']||(int)$persisted_ticket->assigned_agent_id!==$expected_agent_id||(int)$persisted_ticket->last_message_id<(int)$message_id||!$persisted_message||(int)$persisted_message->ticket_id!==$ticket_id||(string)$persisted_message->sender_type!=='system'||(string)$persisted_message->content!==$expected_content)
                    return new WP_Error('hc_lifecycle_commit_unconfirmed','The database could not confirm whether the ticket action completed. Refresh before retrying.',array('status'=>503));
            }
            if($realtime_event!=='') HC_Realtime::schedule_outbox_flush();
            return array('ticket'=>$locked_ticket,'message_id'=>(int)$message_id,'status'=>(string)$data['status']);
        }catch(Throwable $error){
            $wpdb->query('ROLLBACK');error_log('[HelpCenter lifecycle] Transition failed for ticket '.$ticket_id.': '.substr(preg_replace('/[\r\n\t]+/',' ',(string)$error->getMessage()),0,350));
            return new WP_Error('hc_lifecycle_exception','The ticket action could not be completed safely. Please retry.',array('status'=>500));
        }
    }

    private static function acquire_helpcenter_admission_lock($agent_id) {
        $agent_id=absint($agent_id);
        if(!$agent_id||!function_exists('hck_acquire_agent_capacity_lock')||!function_exists('hck_release_agent_capacity_lock')||!function_exists('hck_get_agent_helpcenter_workload_count')||!function_exists('hck_get_agent_helpcenter_capacity'))
            return new WP_Error('hc_capacity_lock_unavailable','HelpCenter workload capacity could not be verified. No assignment was made.',array('status'=>503));
        if(!hck_acquire_agent_capacity_lock($agent_id,3))return new WP_Error('hc_capacity_lock_busy','The selected agent workload is being updated. Please retry shortly.',array('status'=>409));
        $load=(int)hck_get_agent_helpcenter_workload_count($agent_id);$capacity=(int)hck_get_agent_helpcenter_capacity($agent_id);
        if($load>=PHP_INT_MAX||$capacity<1||$capacity>500){hck_release_agent_capacity_lock($agent_id);return new WP_Error('hc_capacity_unverified','The selected agent HelpCenter workload or capacity could not be verified.',array('status'=>503));}
        if($load>=$capacity){hck_release_agent_capacity_lock($agent_id);return new WP_Error('hc_capacity_reached','The selected agent has reached their HelpCenter conversation capacity ('.$capacity.').',array('status'=>409));}
        return true;
    }

        public static function close_ticket() {
        self::admin_nonce();global $wpdb;
        $id=absint($_POST['ticket_id']??0);$ticket=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM ".self::table()." WHERE id=%d",$id)):null;
        if(!$ticket)wp_send_json_error(array('message'=>'Ticket not found.'),404);
        if((string)$ticket->status==='converted')wp_send_json_error(array('message'=>'This conversation has been converted to HCK and can no longer be closed here.'),409);
        if((string)$ticket->status==='closed')wp_send_json_success(array('message'=>'Ticket is already closed.'));
        if((string)$ticket->status==='archived')wp_send_json_error(array('message'=>'Restore the archived conversation before closing it.'),409);
        $now=current_time('mysql');$user=wp_get_current_user();$name=$user?(string)($user->display_name?:$user->user_login):'a support supervisor';
        $result=self::persist_ticket_lifecycle_transition($id,(string)$ticket->status,array('queued','active','waiting_agent','waiting_customer','pending_email'),
            array('status'=>'closed','closed_at'=>$now,'closed_by_agent_id'=>get_current_user_id(),'last_activity'=>$now,'visitor_typing_at'=>null,'agent_typing_at'=>null),
            'Support ticket closed by '.$name.'. The AI assistant can now resume.',(int)$ticket->assigned_agent_id,'ticket.closed');
        if(is_wp_error($result)){
            $meta=$result->get_error_data();$http=is_array($meta)&&!empty($meta['status'])?absint($meta['status']):500;
            if($http===409){$latest=$wpdb->get_row($wpdb->prepare("SELECT status FROM ".self::table()." WHERE id=%d",$id));if($latest&&(string)$latest->status==='closed')wp_send_json_success(array('message'=>'Ticket is already closed.'));}
            wp_send_json_error(array('message'=>$result->get_error_message()),$http);
        }
        $agent_id=(int)($result['ticket']->assigned_agent_id??0);$cooldown=max(0,min(240,absint(HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7'))));
        if($agent_id>0&&$cooldown>0){$until=wp_date('Y-m-d H:i:s',time()+($cooldown*MINUTE_IN_SECONDS));$saved=$wpdb->update(self::presence_table(),array('cooldown_until'=>$until),array('user_id'=>$agent_id),array('%s'),array('%d'));if($saved===false)error_log('[HelpCenter lifecycle] Ticket '.$id.' closed, but cooldown could not be saved for agent '.$agent_id.': '.$wpdb->last_error);}
        self::auto_assign_waiting_tickets();if(function_exists('hck_request_support_assignment_recovery'))hck_request_support_assignment_recovery(2);
        wp_send_json_success(array('message'=>'Ticket closed. The AI assistant can now resume in this conversation.'));
    }


    private static function attachment_storage_dir($subdir = '') {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error']) || empty($uploads['basedir'])) return '';
        $base = trailingslashit($uploads['basedir']) . 'helpcenter-private';
        $dir = $subdir !== '' ? trailingslashit($base) . trim($subdir, '/\\') : $base;
        if (!is_dir($dir) && !wp_mkdir_p($dir)) return '';
        foreach (array(
            'index.php' => "<?php // HelpCenter private storage.\n",
            '.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>Require all denied</IfModule>\n<IfModule !mod_authz_core.c>Order deny,allow\nDeny from all\n</IfModule>\n",
            'web.config' => '<?xml version="1.0"?><configuration><system.webServer><directoryBrowse enabled="false"/><security><authorization><clear/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>'
        ) as $name => $body) {
            $target = trailingslashit($base) . $name;
            if (!file_exists($target)) @file_put_contents($target, $body);
        }
        return $dir;
    }

    /**
     * Resolve allowed private storage roots. Canonical real paths prevent
     * symlinks from escaping the current or either legacy attachment folder.
     */
    private static function attachment_storage_roots() {
        $uploads = wp_upload_dir();
        $candidates = array(
            empty($uploads['error']) && !empty($uploads['basedir'])
                ? trailingslashit($uploads['basedir']) . 'helpcenter-private'
                : '',
            defined('HC_PATH') ? trailingslashit(HC_PATH) . 'storage/attachments' : '',
            function_exists('get_stylesheet_directory')
                ? trailingslashit(get_stylesheet_directory()) . 'helpcenter/storage/attachments'
                : ''
        );
        $roots = array();
        foreach ($candidates as $candidate) {
            if (!$candidate) continue;
            $real = realpath($candidate);
            if (!$real || !is_dir($real)) continue;
            $roots[wp_normalize_path($real)] = $real;
        }
        return array_values($roots);
    }

    private static function attachment_absolute_path($stored) {
        $stored = (string) $stored;
        if (strpos($stored, 'r2://') === 0) {
            $key = substr($stored, 5);
            if ($key === '') return false;
            if (function_exists('hck_r2_normalize_object_key')) {
                $normalized_key = hck_r2_normalize_object_key($key);
                if (is_wp_error($normalized_key)) return false;
                return 'r2://' . $normalized_key;
            }
            return $stored;
        }

        $roots = self::attachment_storage_roots();
        if (!$roots) return false;
        $raw_path = $stored;
        $is_url = preg_match('~^[a-z][a-z0-9+.-]*://~i', $stored) === 1;
        $url_path = wp_parse_url($stored, PHP_URL_PATH);
        if ($is_url && is_string($url_path) && $url_path !== '') {
            $raw_path = rawurldecode($url_path);
        }
        $is_explicit_path = $is_url || (isset($raw_path[0]) && ($raw_path[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\\/]/', $raw_path)));

        // Prefer an exact stored filesystem path when it is inside a known root.
        $direct = realpath($raw_path);
        if ($direct && is_file($direct) && is_readable($direct)) {
            $normalized_direct = wp_normalize_path($direct);
            foreach ($roots as $root) {
                $prefix = trailingslashit(wp_normalize_path($root));
                if (strpos($normalized_direct, $prefix) === 0) return $direct;
            }
        }
        // Never turn a missing or out-of-root absolute path/URL into a different
        // attachment merely because another private directory has the same basename.
        if ($is_explicit_path) return false;

        // Filename-only legacy records are safe to resolve only when exactly
        // one storage root contains that name. Never guess between customers.
        $filename = basename($raw_path);
        if ($filename === '' || $filename === '.' || $filename === '..' || strpos($filename, "\0") !== false) return false;
        $matches = array();
        foreach ($roots as $root) {
            $candidate = realpath(trailingslashit($root) . $filename);
            if ($candidate && is_file($candidate) && is_readable($candidate)) {
                $normalized_candidate = wp_normalize_path($candidate);
                $prefix = trailingslashit(wp_normalize_path($root));
                if (strpos($normalized_candidate, $prefix) === 0) $matches[$normalized_candidate] = $candidate;
            }
        }
        if (count($matches) !== 1) return false;
        return reset($matches);
    }

    /** Share the same resolver with the sibling R2 migration routine. */
    public static function resolve_attachment_storage_reference($stored) {
        return self::attachment_absolute_path($stored);
    }

    public static function attachment_preview_url($ticket_id, $message_id, $session_id = '') {
        return self::signed_preview_url($ticket_id, $message_id, $session_id);
    }

    private static function signed_preview_url($ticket_id, $message_id, $session_id = '', $session_hash_override = '') {
        $expires = time() + HOUR_IN_SECONDS;
        $session_hash = $session_hash_override !== '' ? (string)$session_hash_override : ($session_id !== '' ? HC_AI_Platform::session_hash($session_id) : '');
        $viewer = $session_hash !== '' ? 'v:' . $session_hash : 'u:' . get_current_user_id();
        $payload = (int)$ticket_id . '|' . (int)$message_id . '|' . $expires . '|' . $viewer;
        $signature = hash_hmac('sha256', $payload, wp_salt('auth'));
        $args = array('action'=>'hc_ai_escalation_download','ticket_id'=>(int)$ticket_id,'message_id'=>(int)$message_id,'expires'=>$expires,'viewer'=>$viewer,'sig'=>$signature);
        return add_query_arg($args, admin_url('admin-ajax.php'));
    }

    private static function attachment_message_is_internal($message) {
        $sender=sanitize_key((string)($message->sender_type??''));
        return in_array($sender,array('internal_note','internal'),true);
    }

    /**
     * Re-evaluate the current HelpCenter staff identity before returning a
     * previously signed attachment URL. Assignee IDs alone are not credentials.
     */
    private static function can_view_signed_agent_attachment($viewer_id,$ticket) {
        $viewer_id=absint($viewer_id);
        if (!$viewer_id || !is_user_logged_in() || !$ticket) return false;
        if (user_can($viewer_id,'manage_options') || user_can($viewer_id,'manage_woocommerce')) return true;
        if (!class_exists('HC_Agent_Portal')
            || !HC_Agent_Portal::user_has_helpcenter_access($viewer_id,false)
            || HC_Agent_Portal::agent_is_forced_logged_out($viewer_id)) return false;
        if (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user($viewer_id)) return true;
        return ((int)($ticket->assigned_agent_id??0)===$viewer_id)
            || ((string)($ticket->status??'')==='closed' && (int)($ticket->closed_by_agent_id??0)===$viewer_id);
    }

    private static function verify_preview_signature($ticket_id, $message_id) {
        $expires = absint($_GET['expires'] ?? 0);
        $viewer = sanitize_text_field(wp_unslash($_GET['viewer'] ?? ''));
        $sig = sanitize_text_field(wp_unslash($_GET['sig'] ?? ''));
        if (!$expires || $expires < time() || $expires > time() + (2 * HOUR_IN_SECONDS) || !$viewer || !preg_match('/^[a-f0-9]{64}$/', $sig)) return false;
        $payload = (int)$ticket_id . '|' . (int)$message_id . '|' . $expires . '|' . $viewer;
        if (!hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $sig)) return false;
        if (strpos($viewer, 'v:') === 0) {
            return preg_match('/^v:[a-f0-9]{32,64}$/', $viewer) === 1;
        }
        return strpos($viewer, 'u:') === 0 && is_user_logged_in() && (int)substr($viewer, 2) === get_current_user_id();
    }

    private static function staged_upload_context($apply_timeout = true) {
        // The staged-upload endpoint is shared by the public chatbot and Agent Desk.
        // Do not infer an admin request from manage_options: a logged-in site owner can
        // also be a customer using the public widget, whose nonce is hc_ai_public.
        // Only the restricted Agent Desk uses the agent nonce; everyone else is a visitor.
        $current_user = is_user_logged_in() ? wp_get_current_user() : false;
        $is_agent = is_user_logged_in()
            && $current_user
            && class_exists('HC_Agent_Portal')
            && HC_Agent_Portal::user_has_helpcenter_access((int)$current_user->ID,false);
        if ($is_agent && HC_Agent_Portal::agent_is_forced_logged_out((int)$current_user->ID)) {
            wp_send_json_error(array('message'=>'Your support access was ended by a supervisor. Sign in again to restore access.'),403);
        }
        $is_admin = $is_agent; // Existing ownership checks below use this as the agent flag.
        if ($is_agent) {
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'hc_agent_portal')) wp_send_json_error(array('message'=>'Agent session expired. Please refresh the Agent Desk.'),403);
        } else {
            self::public_nonce();
        }
        if (HC_Core::get_setting('hc_ai_support_media_enabled','1') !== '1') wp_send_json_error(array('message'=>'File sharing is disabled in Human Support settings.'),403);
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        global $wpdb;
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        if (!$ticket || in_array($ticket->status,array('closed','archived'),true)) wp_send_json_error(array('message'=>'This support conversation is closed or unavailable.'),403);
        if ($apply_timeout) $ticket = self::maybe_timeout($ticket);
        if ($is_admin) {
            if ((int)$ticket->assigned_agent_id !== get_current_user_id()) wp_send_json_error(array('message'=>'Only the assigned agent can exchange files in this ticket.'),403);
            $owner = 'user:' . get_current_user_id(); $sender = 'agent';
        } else {
            if (!(int)$ticket->assigned_agent_id && !in_array((string)$ticket->status,array('queued','converted'),true)) wp_send_json_error(array('message'=>'File sharing becomes available when your support conversation is active.'),403);
            if ($ticket->status === 'pending_email') wp_send_json_error(array('message'=>'This conversation has moved to email follow-up.'),403);
            $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
            if (!$session || HC_AI_Platform::session_hash($session) !== $ticket->session_hash) wp_send_json_error(array('message'=>'Conversation not found.'),403);
            $owner = 'visitor:' . $ticket->session_hash; $sender = 'visitor';
        }
        return array($ticket,$sender,$owner,$session ?? '');
    }

    /** Persistent staging registry; transients and their index are caches only. */
    private static function staged_registry_table() {
        global $wpdb;
        return $wpdb->prefix . 'hc_ai_staged_uploads';
    }

    private static function staged_registry_install() {
        global $wpdb;
        $table = self::staged_registry_table();
        if (get_option('hc_ai_staged_uploads_schema', '') === '1') {
            $wpdb->last_error = '';
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            if (empty($wpdb->last_error) && $exists === $table) return true;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            token char(36) NOT NULL,
            scope_hash char(64) NOT NULL,
            scope_slot tinyint(3) unsigned NOT NULL,
            client_upload_hash char(64) NOT NULL,
            ticket_id bigint(20) unsigned NOT NULL,
            owner_hash char(64) NOT NULL,
            sender varchar(16) NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'uploading',
            stored_path varchar(1024) NOT NULL DEFAULT '',
            stored_name varchar(255) NOT NULL DEFAULT '',
            original_name varchar(255) NOT NULL DEFAULT '',
            mime_type varchar(120) NOT NULL DEFAULT '',
            file_size bigint(20) unsigned NOT NULL DEFAULT 0,
            file_kind varchar(20) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            lease_until datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            UNIQUE KEY scope_slot (scope_hash,scope_slot),
            UNIQUE KEY scope_client (scope_hash,client_upload_hash),
            KEY ticket_owner_status (ticket_id,owner_hash,status),
            KEY status_expiry (status,expires_at,lease_until)
        ) {$charset};");
        $wpdb->last_error = '';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if (!empty($wpdb->last_error) || $exists !== $table) {
            error_log('[HelpCenter staged uploads] Could not install the staging registry: ' . $wpdb->last_error);
            return false;
        }
        update_option('hc_ai_staged_uploads_schema', '1', false);
        return true;
    }

    private static function staged_registry_scope_hash($ticket_id, $owner) {
        return hash('sha256', (int)$ticket_id . '|' . (string)$owner);
    }

    private static function staged_registry_owner_hash($owner) {
        return hash('sha256', (string)$owner);
    }

    /** Expired reservations release their slot; object storage cleanup remains independently tracked. */
    private static function staged_registry_cleanup_expired() {
        global $wpdb;
        if (!self::staged_registry_install()) return false;
        $now = current_time('mysql');
        $table = self::staged_registry_table();
        $wpdb->last_error = '';
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table}
             WHERE (status='ready' AND expires_at < %s)
                OR (status IN ('uploading','sending','deleting') AND lease_until IS NOT NULL AND lease_until < %s)",
            $now, $now
        ));
        if ($deleted === false || !empty($wpdb->last_error)) {
            error_log('[HelpCenter staged uploads] Could not expire stale reservations: ' . $wpdb->last_error);
            return false;
        }
        return true;
    }

    /**
     * Reserve one of the configured slots with unique database keys. This makes
     * the max-files limit atomic across PHP workers, tabs and browser retries.
     */
    private static function staged_registry_reserve($ticket_id, $sender, $owner, $client_upload_id, $maximum, $name, $mime, $size, $kind) {
        global $wpdb;
        if (!self::staged_registry_install() || !self::staged_registry_cleanup_expired()) return new WP_Error('hc_stage_registry', 'File staging is temporarily unavailable. Please retry.');
        $table = self::staged_registry_table();
        $scope = self::staged_registry_scope_hash($ticket_id, $owner);
        $owner_hash = self::staged_registry_owner_hash($owner);
        $client_hash = hash('sha256', $scope . '|' . (string)$client_upload_id);
        $maximum = max(1, min(3, (int)$maximum));

        // GET_LOCK serializes only the tiny reservation window for this ticket
        // and owner. The lock is never held while bytes are written to disk/R2.
        $lock_name = 'hc_stage_' . substr($scope, 0, 48);
        $wpdb->last_error = '';
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name));
        if (!empty($wpdb->last_error) || (string)$locked !== '1') {
            return new WP_Error('hc_stage_lock', 'Another file upload is reserving a slot. Please retry in a moment.');
        }
        try {
            $wpdb->last_error = '';
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE scope_hash=%s AND client_upload_hash=%s LIMIT 1",
                $scope, $client_hash
            ));
            if (!empty($wpdb->last_error)) return new WP_Error('hc_stage_registry', 'The existing upload could not be checked safely. Please retry.');
            if ($existing) {
                if ($existing->status === 'ready' && strtotime((string)$existing->expires_at) > time() && !empty($existing->stored_path)) {
                    if ((int)$existing->file_size !== (int)$size
                        || (string)$existing->original_name !== (string)$name
                        || (string)$existing->mime_type !== (string)$mime
                        || (string)$existing->file_kind !== (string)$kind) {
                        return new WP_Error('hc_stage_idempotency_conflict', 'This upload request ID is already linked to a different file. Please select the file again.');
                    }
                    return array('kind'=>'existing','row'=>$existing);
                }
                return new WP_Error('hc_stage_busy', 'This file upload is already being processed. Please retry in a moment.');
            }

            $now = current_time('mysql');
            $wpdb->last_error = '';
            $active_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE scope_hash=%s AND expires_at >= %s",
                $scope, $now
            ));
            if (!empty($wpdb->last_error) || !is_numeric($active_count)) {
                return new WP_Error('hc_stage_registry', 'The active upload limit could not be verified safely. Please retry.');
            }
            if ((int)$active_count >= $maximum) {
                return new WP_Error('hc_stage_limit', 'You can stage up to ' . $maximum . ' files for one message. Remove an existing file before adding another.');
            }

            $token = bin2hex(random_bytes(18));
            $stored = time() . '-' . $token . '.' . strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
            $expires = wp_date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS);
            $lease = wp_date('Y-m-d H:i:s', time() + MINUTE_IN_SECONDS * 5);
            // Three physical slots remain available even when the setting is
            // lowered after older rows were allocated to higher slot numbers.
            for ($slot = 0; $slot < 3; $slot++) {
                $wpdb->last_error = '';
                $inserted = $wpdb->insert($table, array(
                    'token'=>$token, 'scope_hash'=>$scope, 'scope_slot'=>$slot, 'client_upload_hash'=>$client_hash,
                    'ticket_id'=>(int)$ticket_id, 'owner_hash'=>$owner_hash, 'sender'=>$sender, 'status'=>'uploading',
                    'stored_path'=>'', 'stored_name'=>$stored, 'original_name'=>$name, 'mime_type'=>$mime,
                    'file_size'=>(int)$size, 'file_kind'=>$kind, 'created_at'=>$now, 'expires_at'=>$expires, 'lease_until'=>$lease
                ), array('%s','%s','%d','%s','%d','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s','%s'));
                if ($inserted === 1 && empty($wpdb->last_error)) {
                    return array('kind'=>'reserved','token'=>$token,'stored'=>$stored,'scope_hash'=>$scope,'owner_hash'=>$owner_hash,'client_upload_hash'=>$client_hash,'slot'=>$slot);
                }
                // A simultaneous retry of the same client upload may have won the unique scope/client key.
                $wpdb->last_error = '';
                $existing = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table} WHERE scope_hash=%s AND client_upload_hash=%s LIMIT 1",
                    $scope, $client_hash
                ));
                if (!empty($wpdb->last_error)) return new WP_Error('hc_stage_registry', 'The upload reservation could not be verified. Please retry.');
                if ($existing) {
                    if ($existing->status === 'ready' && strtotime((string)$existing->expires_at) > time() && !empty($existing->stored_path)) {
                        if ((int)$existing->file_size !== (int)$size
                            || (string)$existing->original_name !== (string)$name
                            || (string)$existing->mime_type !== (string)$mime
                            || (string)$existing->file_kind !== (string)$kind) {
                            return new WP_Error('hc_stage_idempotency_conflict', 'This upload request ID is already linked to a different file. Please select the file again.');
                        }
                        return array('kind'=>'existing','row'=>$existing);
                    }
                    return new WP_Error('hc_stage_busy', 'This file upload is already being processed. Please retry in a moment.');
                }
            }
            return new WP_Error('hc_stage_registry', 'A file-upload slot could not be reserved. Please retry.');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    /**
     * Adopt still-live pre-registry transients on upgrade. This keeps an upload
     * already staged on v0.1.99 counted against the v0.1.100 atomic slot limit.
     */
    private static function staged_registry_adopt_legacy($ticket_id, $sender, $owner) {
        global $wpdb;
        if (!self::staged_registry_install() || !self::staged_registry_cleanup_expired()) return false;
        $index_key = self::staged_index_key($ticket_id, $owner);
        $tokens = get_transient($index_key);
        if (!is_array($tokens) || !$tokens) return true;

        $table = self::staged_registry_table();
        $scope = self::staged_registry_scope_hash($ticket_id, $owner);
        $owner_hash = self::staged_registry_owner_hash($owner);
        $lock_name = 'hc_stage_' . substr($scope, 0, 48);
        $wpdb->last_error = '';
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name));
        if (!empty($wpdb->last_error) || (string)$locked !== '1') return false;

        try {
            foreach (array_values(array_unique($tokens)) as $token) {
                if (!preg_match('/^[a-f0-9]{36}$/', (string)$token)) continue;
                $record = get_transient('hc_ai_stage_' . $token);
                if (!is_array($record) || !empty($record['registry_version']) || (int)($record['ticket_id']??0)!==(int)$ticket_id || ($record['owner']??'')!==$owner || empty($record['path'])) continue;
                if (strpos((string)$record['path'],'r2://')!==0 && !is_file((string)$record['path'])) {
                    delete_transient('hc_ai_stage_' . $token);
                    continue;
                }

                // A committed old token is already idempotent; don't resurrect
                // it as an active staged upload during an upgrade.
                $wpdb->last_error = '';
                $committed = $wpdb->get_var($wpdb->prepare(
                    'SELECT id FROM ' . self::messages_table() . ' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',
                    (int)$ticket_id, 'hcfile-' . substr((string)$token,0,24)
                ));
                if (!empty($wpdb->last_error)) return false;
                if ($committed) {
                    delete_transient('hc_ai_stage_' . $token);
                    continue;
                }

                $wpdb->last_error = '';
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$table} WHERE token=%s AND ticket_id=%d AND owner_hash=%s",
                    (string)$token, (int)$ticket_id, $owner_hash
                ));
                if (!empty($wpdb->last_error)) return false;
                if ($existing) {
                    $record['registry_version']=1;
                    set_transient('hc_ai_stage_'.$token,$record,HOUR_IN_SECONDS);
                    continue;
                }

                // Preserve already-staged files across a settings decrease.
                // The historical hard cap is three; new reservations still
                // count every imported row and enforce the current lower limit.
                $now = current_time('mysql');
                $client_hash = hash('sha256', $scope . '|legacy:' . $token);
                $expires = wp_date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS);
                $inserted = false;
                for ($slot=0; $slot<3; $slot++) {
                    $wpdb->last_error = '';
                    $result = $wpdb->insert($table, array(
                        'token'=>(string)$token,'scope_hash'=>$scope,'scope_slot'=>$slot,'client_upload_hash'=>$client_hash,
                        'ticket_id'=>(int)$ticket_id,'owner_hash'=>$owner_hash,'sender'=>$sender,'status'=>'ready',
                        'stored_path'=>(string)$record['path'],'stored_name'=>(string)($record['stored']??basename((string)$record['path'])),
                        'original_name'=>(string)($record['name']??'attachment'),'mime_type'=>(string)($record['mime']??'application/octet-stream'),
                        'file_size'=>(int)($record['size']??0),'file_kind'=>(string)($record['kind']??'file'),
                        'created_at'=>$now,'expires_at'=>$expires
                    ), array('%s','%s','%d','%s','%d','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s'));
                    if ($result===1 && empty($wpdb->last_error)) { $inserted=true; break; }
                    $wpdb->last_error = '';
                    $check = $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$table} WHERE token=%s AND ticket_id=%d AND owner_hash=%s",
                        (string)$token, (int)$ticket_id, $owner_hash
                    ));
                    if (!empty($wpdb->last_error)) return false;
                    if ($check) { $inserted=true; break; }
                }
                if (!$inserted) return false;
                $record['registry_version']=1;
                set_transient('hc_ai_stage_'.$token,$record,HOUR_IN_SECONDS);
            }
            self::staged_index_rebuild($ticket_id,$owner);
            return true;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    private static function staged_registry_record($row, $owner) {
        if (!$row || !is_object($row)) return array();
        return array(
            'ticket_id'=>(int)$row->ticket_id, 'owner'=>(string)$owner, 'token'=>(string)$row->token,
            'sender'=>(string)$row->sender, 'path'=>(string)$row->stored_path, 'stored'=>(string)$row->stored_name,
            'name'=>(string)$row->original_name, 'mime'=>(string)$row->mime_type, 'size'=>(int)$row->file_size,
            'kind'=>(string)$row->file_kind, 'created'=>strtotime((string)$row->created_at), 'registry_version'=>1
        );
    }

    private static function staged_registry_get($token, $ticket_id, $owner) {
        global $wpdb;
        if (!self::staged_registry_install()) return new WP_Error('hc_stage_registry', 'The staged upload registry is unavailable.');
        $table = self::staged_registry_table();
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE token=%s AND ticket_id=%d AND owner_hash=%s LIMIT 1",
            (string)$token, (int)$ticket_id, self::staged_registry_owner_hash($owner)
        ));
        if (!empty($wpdb->last_error)) return new WP_Error('hc_stage_registry', 'The staged upload could not be verified safely.');
        return $row;
    }

    /**
     * Rehydrate ready upload chips after a customer or agent reloads the widget.
     * The caller is scoped by the same ticket/session or assigned-agent check as
     * upload, send and cancel. File paths and storage keys are never returned.
     */
    public static function restore_staged_attachments() {
        list($ticket,$sender,$owner) = self::staged_upload_context();
        if (!self::staged_registry_adopt_legacy((int)$ticket->id,$sender,$owner)) {
            wp_send_json_error(array('message'=>'Existing staged uploads could not be recovered safely. Please refresh and retry.'),503);
        }

        global $wpdb;
        $table = self::staged_registry_table();
        $owner_hash = self::staged_registry_owner_hash($owner);
        $now = current_time('mysql');
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT token,stored_path,original_name,file_size,file_kind
             FROM {$table}
             WHERE ticket_id=%d AND owner_hash=%s AND sender=%s
               AND status='ready' AND expires_at >= %s AND stored_path<>''
             ORDER BY created_at ASC,id ASC LIMIT 3",
            (int)$ticket->id,$owner_hash,$sender,$now
        ));
        if (!empty($wpdb->last_error) || !is_array($rows)) {
            wp_send_json_error(array('message'=>'The staged attachments could not be verified. Please refresh and retry.'),503);
        }

        if ((string)$ticket->status === 'converted') {
            // These files were selected but never committed as transcript
            // messages. Report safe metadata only; do not restore sendable chips
            // or silently move them into the HCK ticket.
            $unsent = array();
            foreach ((array)$rows as $row) {
                $stored_path = (string)($row->stored_path ?? '');
                if ($stored_path === '') continue;
                if (strpos($stored_path,'r2://') === 0) {
                    if (function_exists('hck_r2_request')) {
                        $head = hck_r2_request('HEAD',substr($stored_path,5));
                        if (is_wp_error($head) || (int)wp_remote_retrieve_response_code($head) !== 200) continue;
                    } else continue;
                } elseif (!is_file($stored_path) || !is_readable($stored_path)) continue;
                $unsent[] = array(
                    'name'=>sanitize_file_name((string)($row->original_name ?? 'attachment')),
                    'size'=>max(0,(int)($row->file_size ?? 0)),
                    'kind'=>sanitize_key((string)($row->file_kind ?? 'file'))
                );
            }
            $wpdb->last_error = '';
            $pending = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE ticket_id=%d AND owner_hash=%s AND sender=%s
                   AND status IN ('uploading','sending','deleting') AND expires_at >= %s",
                (int)$ticket->id,$owner_hash,$sender,$now
            ));
            if (!empty($wpdb->last_error) || !is_numeric($pending)) {
                wp_send_json_error(array('message'=>'The staged upload state could not be verified. Please refresh and retry.'),503);
            }
            self::send_json_success_fast(array(
                'files'=>array(),'unsent_files'=>$unsent,'pending_count'=>(int)$pending,'converted'=>true
            ));
        }

        $files = array();
        foreach ($rows as $row) {
            $token = (string)($row->token ?? '');
            $stored_path = (string)($row->stored_path ?? '');
            if (!preg_match('/^[a-f0-9]{36}$/',$token) || $stored_path === '') continue;
            // Local paths must still exist inside the private storage; R2 paths
            // are resolved by the existing send/download storage adapters.
            if (strpos($stored_path,'r2://') !== 0 && (!is_file($stored_path) || !is_readable($stored_path))) continue;
            $files[] = array(
                'token'=>$token,
                'name'=>sanitize_file_name((string)($row->original_name ?? 'attachment')),
                'size'=>max(0,(int)($row->file_size ?? 0)),
                'kind'=>sanitize_key((string)($row->file_kind ?? 'file'))
            );
        }

        $wpdb->last_error = '';
        $pending = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE ticket_id=%d AND owner_hash=%s AND sender=%s
               AND status IN ('uploading','sending','deleting') AND expires_at >= %s",
            (int)$ticket->id,$owner_hash,$sender,$now
        ));
        if (!empty($wpdb->last_error) || !is_numeric($pending)) {
            wp_send_json_error(array('message'=>'The staged upload state could not be verified. Please refresh and retry.'),503);
        }

        self::staged_index_rebuild((int)$ticket->id,$owner);
        self::send_json_success_fast(array(
            'files'=>$files,
            'pending_count'=>(int)$pending,
            'message'=>$files ? 'Your staged attachments have been restored.' : ''
        ));
    }

    /**
     * Return whether upload/send/delete operations are still in flight for a
     * HelpCenter conversation. Call while holding the conversation row lock so
     * stage_attachment cannot create a new reservation between this check and
     * the conversion commit.
     *
     * true = wait, false = safe to convert, WP_Error = fail closed.
     */
    /** Prepare the registry schema and expiry state before a conversion transaction starts. */
    public static function prepare_staged_conversion_guard() {
        return self::staged_registry_install() && self::staged_registry_cleanup_expired();
    }

    /**
     * Return whether upload/send/delete operations are still in flight for a
     * HelpCenter conversation. This read-only check is called inside the source
     * conversation transaction after prepare_staged_conversion_guard() has
     * installed the table outside that transaction.
     *
     * true = wait, false = safe to convert, WP_Error = fail closed.
     */
    public static function staged_conversion_inflight($ticket_id) {
        global $wpdb;
        $table = self::staged_registry_table();
        $wpdb->last_error = '';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if (!empty($wpdb->last_error) || $exists !== $table) {
            return new WP_Error('hc_stage_registry','The staged-upload registry is unavailable.');
        }
        $wpdb->last_error = '';
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE ticket_id=%d
               AND status IN ('uploading','sending','deleting')
               AND lease_until IS NOT NULL AND lease_until >= %s",
            (int)$ticket_id,current_time('mysql')
        ));
        if (!empty($wpdb->last_error) || !is_numeric($count)) {
            return new WP_Error('hc_stage_registry','The active attachment operations could not be checked safely.');
        }
        return (int)$count > 0;
    }

    private static function staged_registry_mark_ready($reservation, $path) {
        global $wpdb;
        $table = self::staged_registry_table();
        $expires = wp_date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS);
        $wpdb->last_error = '';
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET stored_path=%s,status='ready',expires_at=%s,lease_until=NULL WHERE token=%s AND status='uploading'",
            (string)$path, $expires, (string)$reservation['token']
        ));
        return $updated === 1 && empty($wpdb->last_error);
    }

    private static function staged_registry_release_uploading($token) {
        global $wpdb;
        if (!self::staged_registry_install()) return false;
        $wpdb->last_error = '';
        $deleted = $wpdb->delete(self::staged_registry_table(), array('token'=>(string)$token,'status'=>'uploading'), array('%s','%s'));
        return $deleted !== false && empty($wpdb->last_error);
    }

    private static function staged_registry_claim_send($row) {
        global $wpdb;
        if (!$row || empty($row->token)) return false;
        $table = self::staged_registry_table();
        $now = current_time('mysql');
        $lease = wp_date('Y-m-d H:i:s', time() + 2 * HOUR_IN_SECONDS);
        $wpdb->last_error = '';
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='sending',lease_until=%s,expires_at=%s WHERE id=%d AND status='ready' AND expires_at >= %s",
            $lease, $lease, (int)$row->id, $now
        ));
        if ($updated === 1 && empty($wpdb->last_error)) return true;
        $wpdb->last_error = '';
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='sending',lease_until=%s,expires_at=%s WHERE id=%d AND status='sending' AND lease_until < %s",
            $lease, $lease, (int)$row->id, $now
        ));
        return $updated === 1 && empty($wpdb->last_error);
    }

    private static function staged_registry_release_send($tokens) {
        global $wpdb;
        if (!is_array($tokens) || !$tokens || !self::staged_registry_install()) return;
        $table = self::staged_registry_table();
        $expires = wp_date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS);
        foreach (array_unique($tokens) as $token) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status='ready',lease_until=NULL,expires_at=%s WHERE token=%s AND status='sending'",
                $expires, (string)$token
            ));
        }
    }

    private static function staged_registry_claim_delete($row) {
        global $wpdb;
        if (!$row || empty($row->id)) return false;
        $lease = wp_date('Y-m-d H:i:s', time() + MINUTE_IN_SECONDS * 5);
        $wpdb->last_error = '';
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE " . self::staged_registry_table() . " SET status='deleting',lease_until=%s WHERE id=%d AND status='ready' AND expires_at >= %s",
            $lease, (int)$row->id, current_time('mysql')
        ));
        return $claimed === 1 && empty($wpdb->last_error);
    }

    private static function staged_registry_release_delete($token) {
        global $wpdb;
        $expires = wp_date('Y-m-d H:i:s', time() + HOUR_IN_SECONDS);
        $wpdb->query($wpdb->prepare(
            "UPDATE " . self::staged_registry_table() . " SET status='ready',lease_until=NULL,expires_at=%s WHERE token=%s AND status='deleting'",
            $expires, (string)$token
        ));
    }

    private static function staged_registry_delete($token, $ticket_id, $owner) {
        global $wpdb;
        if (!self::staged_registry_install()) return false;
        $wpdb->last_error = '';
        $deleted = $wpdb->delete(self::staged_registry_table(), array('token'=>(string)$token,'ticket_id'=>(int)$ticket_id,'owner_hash'=>self::staged_registry_owner_hash($owner)), array('%s','%d','%s'));
        return $deleted !== false && empty($wpdb->last_error);
    }

    private static function staged_index_rebuild($ticket_id, $owner) {
        global $wpdb;
        $key = self::staged_index_key($ticket_id, $owner);
        if (self::staged_registry_install()) {
            $table = self::staged_registry_table();
            $wpdb->last_error = '';
            $tokens = $wpdb->get_col($wpdb->prepare(
                "SELECT token FROM {$table} WHERE ticket_id=%d AND owner_hash=%s AND status IN ('ready','sending') AND expires_at >= %s ORDER BY created_at ASC",
                (int)$ticket_id, self::staged_registry_owner_hash($owner), current_time('mysql')
            ));
            if (empty($wpdb->last_error) && is_array($tokens)) {
                if ($tokens) set_transient($key, array_values($tokens), HOUR_IN_SECONDS); else delete_transient($key);
                return;
            }
        }
        // Compatibility cache for pre-registry staged uploads during upgrades.
        $tokens = get_transient($key);
        if (!is_array($tokens)) return;
        $tokens = array_values(array_diff($tokens, array()));
        if ($tokens) set_transient($key, $tokens, HOUR_IN_SECONDS); else delete_transient($key);
    }

    private static function staged_index_remove($ticket_id, $owner, $token) {
        self::staged_index_rebuild($ticket_id, $owner);
    }

    /**
     * Check whether a staged/final R2 object is referenced by a committed
     * HelpCenter message. Null means the query failed and cleanup must stop.
     */
    private static function staged_attachment_reference_state($stored_path) {
        global $wpdb;
        $wpdb->last_error = '';
        $found = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . self::messages_table() . ' WHERE attachment_path=%s LIMIT 1',
            (string) $stored_path
        ));
        if (!empty($wpdb->last_error)) return null;
        return !empty($found);
    }

    public static function stage_attachment() {
        list($ticket,$sender,$owner,$session) = self::staged_upload_context();
        if ($sender === 'agent' && class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::is_queue_excluded(get_current_user_id(), 'helpcenter')) {
            wp_send_json_error(array('message'=>'Your HelpCenter queue access is read-only. Existing records remain available for viewing and download.'),403);
        }
        // Converted conversations belong to HCK. Do not allow a new
        // HelpCenter staged upload to be created after the handoff.
        if ((string)$ticket->status === 'converted') {
            wp_send_json_error(array('message'=>'This conversation has been converted to an HCK ticket. Add new attachments in the linked HCK ticket instead.'),409);
        }
        $upload_error = isset($_FILES['file']['error']) ? (int)$_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;
        if ($upload_error !== UPLOAD_ERR_OK || empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $upload_errors = array(
                UPLOAD_ERR_INI_SIZE => 'The file exceeds the PHP upload_max_filesize limit. Choose a smaller file or ask the site administrator to increase the upload limit.',
                UPLOAD_ERR_FORM_SIZE => 'The file exceeds the form upload limit. Choose a smaller file.',
                UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
                UPLOAD_ERR_NO_FILE => 'Choose a file before uploading.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary folder is missing. Please contact the site administrator.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file. Check disk space and upload-folder permissions.',
                UPLOAD_ERR_EXTENSION => 'A server extension stopped this upload. Please contact the site administrator.',
            );
            $msg = $upload_errors[$upload_error] ?? 'The upload failed. Please try again with a different file.';
            wp_send_json_error(array('message'=>$msg),400);
        }

        $file = $_FILES['file'];
        $original = sanitize_file_name(wp_unslash($file['name'] ?? ''));
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $rules = array(
            'jpg'=>array('image/jpeg','image'), 'jpeg'=>array('image/jpeg','image'),
            'png'=>array('image/png','image'), 'gif'=>array('image/gif','image'),
            'webp'=>array('image/webp','image'), 'mp4'=>array('video/mp4','video'),
            'webm'=>array('video/webm','video'), 'txt'=>array('text/plain','text'),
            'csv'=>array('text/csv','text'), 'pdf'=>array('application/pdf','file'),
            'zip'=>array('application/zip','zip')
        );
        if (!isset($rules[$ext])) wp_send_json_error(array('message'=>'Allowed formats: JPG, PNG, GIF, WebP, MP4, WebM, TXT, CSV, PDF and ZIP.'),400);
        list($mime,$kind) = $rules[$ext];
        $actual = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : $mime;
        $actual_allowed = array($mime);
        if ($ext === 'csv') $actual_allowed = array('text/csv','text/plain','application/vnd.ms-excel','application/csv');
        if ($ext === 'zip') $actual_allowed = array('application/zip','application/x-zip','application/x-zip-compressed','application/octet-stream');
        if (!in_array($actual,$actual_allowed,true)) wp_send_json_error(array('message'=>'The uploaded file type does not match its extension.'),400);
        $default = ($kind === 'video' || $kind === 'zip') ? '20' : (($kind === 'file') ? '10' : (($kind === 'text') ? '2' : '5'));
        $limit = max(1,min(100,absint(HC_Core::get_setting('hc_ai_support_'.$kind.'_max_mb',$default))));
        if ((int)$file['size'] > $limit * MB_IN_BYTES) wp_send_json_error(array('message'=>'This file exceeds the '.$limit.' MB limit for '.$kind.' files.'),400);

        $client_upload_id = sanitize_text_field(wp_unslash($_POST['client_upload_id'] ?? ''));
        if ($client_upload_id === '') $client_upload_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : bin2hex(random_bytes(16));
        if (strlen($client_upload_id) > 128 || !preg_match('/^[a-zA-Z0-9._:-]{8,128}$/', $client_upload_id)) {
            wp_send_json_error(array('message'=>'Invalid upload request identifier. Please select the file again.'),400);
        }
        $maximum = max(1,min(3,absint(HC_Core::get_setting('hc_ai_support_max_files_per_message','3'))));
        if (!self::staged_registry_adopt_legacy((int)$ticket->id,$sender,$owner)) {
            wp_send_json_error(array('message'=>'Existing staged uploads could not be reconciled safely. Please refresh the conversation and retry.'),503);
        }
        // Serialize reservation creation against HCK conversion using the
        // HelpCenter conversation row. Conversion takes the same row lock and
        // refuses to proceed while an upload/send/delete lease is active.
        global $wpdb;
        $wpdb->last_error = '';
        if ($wpdb->query('START TRANSACTION') === false) {
            wp_send_json_error(array('message'=>'A safe upload reservation could not be started. Please retry.'),503);
        }
        $locked_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT id,status,session_hash,assigned_agent_id FROM " . self::table() . " WHERE id=%d FOR UPDATE",
            (int)$ticket->id
        ));
        if (!empty($wpdb->last_error) || !$locked_ticket) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The support conversation could not be verified for upload. Please refresh and retry.'),503);
        }
        if (in_array((string)$locked_ticket->status,array('closed','archived','converted','pending_email'),true)
            || ($sender === 'agent' && (int)$locked_ticket->assigned_agent_id !== get_current_user_id())
            || ($sender === 'visitor' && !(int)$locked_ticket->assigned_agent_id && (string)$locked_ticket->status !== 'queued')
            || ($sender === 'visitor' && !hash_equals((string)$locked_ticket->session_hash,HC_AI_Platform::session_hash($session)))) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>(string)$locked_ticket->status === 'converted'
                ? 'This conversation has been converted to an HCK ticket. Add new attachments in the linked ticket instead.'
                : 'The conversation changed while this file was uploading. Refresh the conversation and retry.'),409);
        }

        $reservation = self::staged_registry_reserve((int)$ticket->id,$sender,$owner,$client_upload_id,$maximum,$original,$mime,(int)$file['size'],$kind);
        if (is_wp_error($reservation)) {
            $wpdb->query('ROLLBACK');
            $code = $reservation->get_error_code();
            $http = in_array($code,array('hc_stage_busy','hc_stage_idempotency_conflict'),true) ? 409 : ($code === 'hc_stage_limit' ? 429 : 503);
            wp_send_json_error(array('message'=>$reservation->get_error_message()),$http);
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The upload reservation could not be committed safely. Please retry the same upload.'),503);
        }
        if (($reservation['kind'] ?? '') === 'existing') {
            $record = self::staged_registry_record($reservation['row'],$owner);
            $record['registry_version'] = 1;
            set_transient('hc_ai_stage_'.$record['token'],$record,HOUR_IN_SECONDS);
            self::staged_index_rebuild((int)$ticket->id,$owner);
            wp_send_json_success(array(
                'token'=>$record['token'],'name'=>$record['name'],'size'=>$record['size'],
                'kind'=>$record['kind'],'duplicate'=>true,'message'=>'File uploaded and ready to send.'
            ));
        }

        $token = (string)$reservation['token'];
        $stored = (string)$reservation['stored'];
        $reservation_ready = false;
        // A fatal error or process exit during the file write must release the
        // database slot. R2/local object cleanup remains handled by its own sweeper.
        register_shutdown_function(static function() use (&$reservation_ready,$token) {
            if (!$reservation_ready) self::staged_registry_release_uploading($token);
        });

        $use_r2 = function_exists('hck_r2_storage_mode') && hck_r2_storage_mode() === 'r2';
        $dir = $use_r2 ? '' : self::attachment_storage_dir('staged');
        if (!$use_r2 && (!$dir || !wp_mkdir_p($dir))) {
            wp_send_json_error(array('message'=>'The private upload folder could not be created. Check WordPress uploads permissions or select R2 storage.'),500);
        }
        if (!$use_r2) {
            foreach (array(
                'index.php'=>"<?php // no direct access\n",
                '.htaccess'=>"Deny from all\n<IfModule mod_authz_core.c>Require all denied</IfModule>\n"
            ) as $name=>$body) {
                if (!file_exists($dir.'/'.$name)) @file_put_contents($dir.'/'.$name,$body);
            }
        }
        $path = $use_r2 ? '' : trailingslashit($dir).$stored;
        if ($use_r2) {
            $stage_key = 'helpcenter/staged/'.$stored;
            // Persist the R2 cleanup entry before PUT. The registry reservation
            // is already durable and prevents a concurrent upload exceeding the cap.
            if (!function_exists('hck_r2_track_staged') || !hck_r2_track_staged($stage_key)) {
                wp_send_json_error(array('message'=>'The staged upload could not be registered safely. Please retry.'),503);
            }
            $put = hck_r2_put_file($stage_key,$file['tmp_name'],$mime);
            if (is_wp_error($put)) wp_send_json_error(array('message'=>'The file could not be staged in R2: '.$put->get_error_message()),503);
            $path = 'r2://'.$stage_key;
        } elseif (!$path || !move_uploaded_file($file['tmp_name'],$path)) {
            wp_send_json_error(array('message'=>'The file could not be staged on the server. Check WordPress uploads permissions and free disk space.'),500);
        }

        $record = array(
            'ticket_id'=>(int)$ticket->id,'owner'=>$owner,'sender'=>$sender,'path'=>$path,
            'stored'=>$stored,'name'=>$original,'mime'=>$mime,'size'=>(int)$file['size'],
            'kind'=>$kind,'created'=>time(),'token'=>$token,'client_upload_id'=>$client_upload_id,
            'registry_version'=>1
        );
        if (!self::staged_registry_mark_ready($reservation,$path)) {
            wp_send_json_error(array('message'=>'The upload completed but its reservation could not be finalized safely. Please retry the same upload.'),503);
        }
        set_transient('hc_ai_stage_'.$token,$record,HOUR_IN_SECONDS);
        self::staged_index_rebuild((int)$ticket->id,$owner);
        $reservation_ready = true;
        wp_send_json_success(array(
            'token'=>$token,'name'=>$original,'size'=>(int)$file['size'],'kind'=>$kind,
            'message'=>'File uploaded and ready to send.'
        ));
    }

    public static function cancel_staged_attachment() {
        list($ticket,$sender,$owner) = self::staged_upload_context();
        global $wpdb;
        $token=sanitize_text_field(wp_unslash($_POST['staged_id']??''));
        if(!preg_match('/^[a-f0-9]{36}$/',$token))wp_send_json_error(array('message'=>'Invalid staged upload token.'),400);
        if(!self::staged_registry_adopt_legacy((int)$ticket->id,$sender,$owner))wp_send_json_error(array('message'=>'Staged uploads could not be reconciled safely. Please refresh and retry.'),503);
        $key='hc_ai_stage_'.$token;
        $record=get_transient($key);
        $registry=self::staged_registry_get($token,(int)$ticket->id,$owner);
        if(is_wp_error($registry))wp_send_json_error(array('message'=>$registry->get_error_message()),503);
        if($registry) {
            $record=self::staged_registry_record($registry,$owner);
        } elseif(is_array($record)&&!empty($record['registry_version'])) {
            $wpdb->last_error='';
            $committed=$wpdb->get_var($wpdb->prepare(
                'SELECT id FROM '.self::messages_table().' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',
                (int)$ticket->id,'hcfile-'.substr($token,0,24)
            ));
            if(!empty($wpdb->last_error))wp_send_json_error(array('message'=>'The staged upload could not be verified safely. Please retry.'),503);
            delete_transient($key);
            self::staged_index_remove((int)$ticket->id,$owner,$token);
            wp_send_json_success(array('message'=>$committed?'This attachment was already sent.':'This staged upload was already removed or expired.'));
        }
        if(!is_array($record)) {
            // Cancel is idempotent: a retry after a lost response must not turn a
            // completed deletion into an error or make the composer restore a dead token.
            wp_send_json_success(array('message'=>'This staged upload was already removed or expired.'));
        }
        if((int)($record['ticket_id']??0)!==(int)$ticket->id||($record['owner']??'')!==$owner) {
            wp_send_json_error(array('message'=>'This staged file belongs to another conversation.'),404);
        }
        if($registry) {
            if($registry->status!=='ready'||!self::staged_registry_claim_delete($registry)) {
                wp_send_json_error(array('message'=>'This file is currently being sent. Wait for the message to finish before removing it.'),409);
            }
        }
        if(!empty($record['path'])&&strpos((string)$record['path'],'r2://')===0){
            $removed=function_exists('hck_r2_delete_staged_object')
                ? hck_r2_delete_staged_object(substr($record['path'],5))
                : hck_r2_delete_object(substr($record['path'],5));
            if(is_wp_error($removed)) {
                if($registry)self::staged_registry_release_delete($token);
                wp_send_json_error(array('message'=>'R2 could not remove this staged file. It remains queued for safe cleanup; please retry.'),503);
            }
        } elseif(!empty($record['path'])&&is_file($record['path'])&&!@unlink($record['path'])) {
            if($registry)self::staged_registry_release_delete($token);
            wp_send_json_error(array('message'=>'The staged file could not be removed. Please retry.'),503);
        }
        delete_transient($key);
        if($registry)self::staged_registry_delete($token,(int)$ticket->id,$owner);
        self::staged_index_remove((int)$ticket->id,$owner,$token);
        wp_send_json_success(array('message'=>'Staged file removed.'));
    }

    public static function send_staged_message() {
        $send_started_at = microtime(true);
        list($ticket,$sender,$owner,$session) = self::staged_upload_context(false);
        if ($sender === 'agent' && class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::is_queue_excluded(get_current_user_id(), 'helpcenter')) {
            wp_send_json_error(array('message'=>'Your HelpCenter queue access is read-only. Existing records remain available for viewing and download.'),403);
        }
        global $wpdb;
        $text=trim(sanitize_textarea_field(wp_unslash($_POST['message']??'')));
        if(mb_strlen($text)>5000)wp_send_json_error(array('message'=>'Message text must be 5,000 characters or fewer.'),400);
        $raw=wp_unslash($_POST['staged_ids']??array());$tokens=is_array($raw)?$raw:array($raw);$tokens=array_values(array_unique(array_filter(array_map('sanitize_text_field',$tokens))));
        if(count($tokens)>3)wp_send_json_error(array('message'=>'You can send up to 3 files in one message.'),400);
        if($text===''&&!$tokens)wp_send_json_error(array('message'=>'Write a message or attach at least one file.'),400);
        if(!$sender||(!$ticket->assigned_agent_id&&$ticket->status!=='queued'))wp_send_json_error(array('message'=>'File and message delivery is not available for this conversation state.'),403);
        if($sender==='visitor'&&in_array($ticket->status,array('pending_email','converted'),true))wp_send_json_error(array('message'=>$ticket->status==='converted'?'This conversation is read-only. Please continue in the ticket portal.':'This conversation has moved to email follow-up.'),403);
$staged=array();$has_prior_finalized_attachment=false;
        $claimed_registry_tokens=array();$stage_send_finished=false;
        register_shutdown_function(static function() use (&$claimed_registry_tokens,&$stage_send_finished) {
            if (!$stage_send_finished && $claimed_registry_tokens) self::staged_registry_release_send($claimed_registry_tokens);
        });
        if(!self::staged_registry_adopt_legacy((int)$ticket->id,$sender,$owner))wp_send_json_error(array('message'=>'Staged uploads could not be reconciled safely. Please refresh and retry.'),503);

        // Claim every staged token while holding the same conversation row lock
        // as conversion. The sender wins the race only if its claims commit first;
        // otherwise the converted/read-only state is observed before any bytes
        // are moved or the staged registry is changed.
        $wpdb->last_error='';
        if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(array('message'=>'A safe attachment send could not be started. Please retry.'),503);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT * FROM ".self::table()." WHERE id=%d FOR UPDATE",
            (int)$ticket->id
        ));
        if(!empty($wpdb->last_error)||!$locked_ticket
            ||in_array((string)($locked_ticket->status??''),array('closed','archived','converted','pending_email'),true)
            ||($sender==='agent'&&(int)$locked_ticket->assigned_agent_id!==get_current_user_id())
            ||($sender==='visitor'&&!(int)$locked_ticket->assigned_agent_id&&(string)$locked_ticket->status!=='queued')
            ||($sender==='visitor'&&!hash_equals((string)$locked_ticket->session_hash,HC_AI_Platform::session_hash($session)))) {
            $wpdb->query('ROLLBACK');
            $message=($locked_ticket&&(string)$locked_ticket->status==='converted')
                ?'This conversation is read-only. Please continue in the HCK ticket portal.'
                :'The support conversation changed before the attachment send could be claimed. Refresh and retry.';
            wp_send_json_error(array('message'=>$message),409);
        }
        $ticket=$locked_ticket;
        $claim_error=null;
        foreach($tokens as $token){
            if(!preg_match('/^[a-f0-9]{36}$/',$token)){
                $claim_error=array('message'=>'One of the staged file tokens is invalid.','status'=>400);break;
            }
            $record=get_transient('hc_ai_stage_'.$token);
            $registry=self::staged_registry_get($token,(int)$ticket->id,$owner);
            if(is_wp_error($registry)){
                $claim_error=array('message'=>$registry->get_error_message(),'status'=>503);break;
            }
            // The database registry is authoritative; use it even when a stale
            // transient still exists, and rebuild missing transient metadata.
            if($registry)$record=self::staged_registry_record($registry,$owner);
            $attachment_client='hcfile-'.substr($token,0,24);
            $wpdb->last_error='';
            $already_finalized=(int)$wpdb->get_var($wpdb->prepare(
                'SELECT id FROM '.self::messages_table().' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',
                (int)$ticket->id,$attachment_client
            ));
            if(!empty($wpdb->last_error)){
                $claim_error=array('message'=>'The previous attachment send could not be verified safely. Please retry.','status'=>503);break;
            }
            if($already_finalized)$has_prior_finalized_attachment=true;
            if(!is_array($record)||(int)($record['ticket_id']??0)!==(int)$ticket->id||($record['owner']??'')!==$owner) {
                if(!$already_finalized){
                    $claim_error=array('message'=>'A staged file has expired. Please upload it again.','status'=>409);break;
                }
                $record=array('ticket_id'=>(int)$ticket->id,'owner'=>$owner,'path'=>'','stored'=>'','name'=>'','mime'=>'application/octet-stream','size'=>0,'kind'=>'file','registry_version'=>1);
            }
            if(!empty($record['registry_version'])&&!$already_finalized) {
                if(!$registry){
                    $claim_error=array('message'=>'This staged upload expired. Please upload the file again.','status'=>409);break;
                }
                if($registry->status==='uploading'||$registry->status==='deleting'){
                    $claim_error=array('message'=>'This file upload is still being prepared. Please retry in a moment.','status'=>409);break;
                }
                if(!in_array((string)$registry->status,array('ready','sending'),true)){
                    $claim_error=array('message'=>'This staged upload is no longer available. Please upload it again.','status'=>409);break;
                }
                if(!self::staged_registry_claim_send($registry)){
                    $claim_error=array('message'=>'This file is already being sent. Please wait and retry if it does not appear.','status'=>409);break;
                }
                $claimed_registry_tokens[]=$token;
            }
            if(!$already_finalized) {
                if(empty($record['path'])){
                    $claim_error=array('message'=>'A staged file has expired. Please upload it again.','status'=>409);break;
                }
                if(strpos((string)$record['path'],'r2://')!==0&&!is_file($record['path'])){
                    $claim_error=array('message'=>'A staged file has expired. Please upload it again.','status'=>409);break;
                }
            }
            $staged[]=array($token,$record);
        }
        if($claim_error){
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>$claim_error['message']),(int)$claim_error['status']);
        }
        if($wpdb->query('COMMIT')===false){
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The staged attachment send reservation could not be committed. Please retry.'),503);
        }
        // Extend storage leases/touch local files only after the durable send
        // claim commits. Conversion now sees a live sending lease and must wait.
        foreach($staged as $entry){
            list($token,$record)=$entry;
            $attachment_client='hcfile-'.substr($token,0,24);
            $already_finalized=(int)$wpdb->get_var($wpdb->prepare(
                'SELECT id FROM '.self::messages_table().' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',
                (int)$ticket->id,$attachment_client
            ));
            if(!$already_finalized){
                if(strpos((string)$record['path'],'r2://')===0){
                    $stage_key=substr((string)$record['path'],5);
                    if(!function_exists('hck_r2_refresh_staged_lease')||!hck_r2_refresh_staged_lease($stage_key,2*HOUR_IN_SECONDS)){
                        wp_send_json_error(array('message'=>'The staged R2 file is being cleaned or could not be protected for delivery. Please upload it again.'),409);
                    }
                } elseif(!@touch($record['path'])){
                    wp_send_json_error(array('message'=>'The staged file could not be protected for delivery. Please upload it again.'),503);
                }
            }
        }
        $prejoin_visitor=$sender==='visitor'&&in_array($ticket->status,array('queued','active','waiting_agent'),true)&&empty($ticket->agent_connected_at);
        $reserved_wait_slot=false;
        if($prejoin_visitor&&!$has_prior_finalized_attachment){
            $reserved=$wpdb->query($wpdb->prepare("UPDATE ".self::table()." SET queued_extra_messages=queued_extra_messages+1 WHERE id=%d AND status IN ('queued','active','waiting_agent') AND agent_connected_at IS NULL AND queued_extra_messages<3",(int)$ticket->id));
            if(!$reserved)wp_send_json_error(array('message'=>'Please wait for a support specialist to respond.'),429);
            $reserved_wait_slot=true;
        }
        $release_wait_slot=function() use (&$reserved_wait_slot,$wpdb,$ticket){if($reserved_wait_slot){$wpdb->query($wpdb->prepare('UPDATE '.self::table().' SET queued_extra_messages=GREATEST(queued_extra_messages-1,0) WHERE id=%d',(int)$ticket->id));$reserved_wait_slot=false;}};
        $restore_staged_file=static function($stored_path,$final,$record){
            if(strpos((string)$stored_path,'r2://')===0){
                if(function_exists('hck_r2_delete_staged_object')) {
                    $removed=hck_r2_delete_staged_object(substr($stored_path,5));
                    if(is_wp_error($removed)) error_log('[HelpCenter staged upload] Final R2 object retained for cleanup: '.$removed->get_error_message());
                } elseif(function_exists('hck_r2_delete_object')) {
                    $removed=hck_r2_delete_object(substr($stored_path,5));
                    if(!is_wp_error($removed)&&function_exists('hck_r2_untrack_staged')) hck_r2_untrack_staged(substr($stored_path,5));
                }
            } elseif($final&&is_file($final)) {
                @rename($final,(string)$record['path']);
            }
        };
        $u=$sender==='agent'?wp_get_current_user():null;$sender_id=$sender==='agent'?(int)$u->ID:(int)$ticket->user_id;$sender_name=$sender==='agent'?($u->display_name?:$u->user_login):(string)$ticket->visitor_name;$now=current_time('mysql');$created=array();
        // R2-backed staged files never need a local final directory. Require
        // wp_upload_dir only for a local staged file that will remain local.
        $needs_local_storage=false;
        foreach($staged as $staged_entry){$staged_record=$staged_entry[1]??array();$is_r2_path=strpos((string)($staged_record['path']??''),'r2://')===0;$current_r2=function_exists('hck_r2_storage_mode')&&hck_r2_storage_mode()==='r2';if(!$is_r2_path&&!$current_r2)$needs_local_storage=true;}
        $private_base=$needs_local_storage?self::attachment_storage_dir():'';
        if($needs_local_storage&&!$private_base){if($text==='')$release_wait_slot();wp_send_json_error(array('message'=>'Private HelpCenter attachment storage is unavailable. Check WordPress uploads permissions or enable R2 storage.'),500);}
        if($text!==''){
            $duplicate=false; $ownership_conflict=false;
            $expected_agent_id=$sender==='agent'?$sender_id:null;
            $mid=self::insert_message(
                (int)$ticket->id,(int)$ticket->conversation_id,$sender,$sender_id,$sender_name,$text,
                sanitize_text_field(wp_unslash($_POST['client_message_id']??'')),$duplicate,'not_required',true,true,array(),
                $expected_agent_id,$ownership_conflict
            );
            if(!$mid){
                $release_wait_slot();
                if($ownership_conflict) wp_send_json_error(array('message'=>'This conversation was transferred before your message could be saved. Refresh the Agent Desk and try again.'),409);
                wp_send_json_error(array('message'=>'Message text could not be saved.'),500);
            }
            $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::messages_table().' WHERE id=%d',$mid));
            if($row)$created[]=self::format_message($row,$sender==='visitor'?$session:'');
            if($duplicate)$release_wait_slot();
        }
        foreach($staged as $entry){list($token,$record)=$entry;$client='hcfile-'.substr($token,0,24);
            $existing_attachment=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::messages_table().' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',(int)$ticket->id,$client));
            if($existing_attachment){
                // A retry can reuse an already-finalized staged token, but an
                // agent must still own the ticket at the moment that prior
                // attachment is returned. Do not let an old assignee use the
                // idempotency shortcut after a transfer.
                if($sender==='agent') {
                    if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'The attachment retry could not be verified safely. Please refresh and retry.'),500);
                    $retry_owner=$wpdb->get_row($wpdb->prepare(
                        "SELECT assigned_agent_id,status FROM ".self::table()." WHERE id=%d FOR UPDATE",
                        (int)$ticket->id
                    ));
                    if(!$retry_owner||(int)$retry_owner->assigned_agent_id!==$sender_id||in_array((string)$retry_owner->status,array('closed','archived','converted'),true)) {
                        $wpdb->query('ROLLBACK');
                        wp_send_json_error(array('message'=>'This conversation was transferred before the attachment retry could be confirmed. Refresh the Agent Desk.'),409);
                    }
                    if($wpdb->query('COMMIT')===false) {
                        $wpdb->query('ROLLBACK');
                        wp_send_json_error(array('message'=>'The attachment retry could not be confirmed. Please retry.'),500);
                    }
                }
                $created[]=self::format_message($existing_attachment,$sender==='visitor'?$session:'');
                if(strpos((string)$record['path'],'r2://')===0){if(function_exists('hck_r2_delete_staged_object'))hck_r2_delete_staged_object(substr($record['path'],5));}
                elseif(is_file($record['path']))@unlink($record['path']);
                delete_transient('hc_ai_stage_'.$token);
                self::staged_registry_delete($token,(int)$ticket->id,$owner);
                self::staged_index_remove((int)$ticket->id,$owner,$token);continue;
            }
            $final=$private_base?trailingslashit($private_base).'sent-'.$record['stored']:'';$stored_path='sent-'.$record['stored'];
            if (strpos((string)$record['path'],'r2://')===0) {
                $stage_key=substr((string)$record['path'],5);
                $bytes=hck_r2_get_object($stage_key);
                if(is_wp_error($bytes)){if($text==='')$release_wait_slot();wp_send_json_error(array('message'=>'The staged R2 file could not be read. Please upload it again.'),503);}
                $r2key='helpcenter/'.$stored_path;
                // Track the final key before PUT. A crash before MySQL commit
                // leaves an expiring tracker instead of an invisible orphan.
                if(!function_exists('hck_r2_track_staged')||!hck_r2_track_staged($r2key,2*HOUR_IN_SECONDS)){
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'The final R2 object could not be registered safely. Please retry.'),503);
                }
                $put=hck_r2_request('PUT',$r2key,$bytes,$record['mime']);
                if(is_wp_error($put)||wp_remote_retrieve_response_code($put)<200||wp_remote_retrieve_response_code($put)>=300){
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'The file could not be finalized in R2. It remains registered for safe cleanup; please retry.'),503);
                }
                $verify=hck_r2_get_object($r2key);
                if(is_wp_error($verify)||strlen((string)$verify)!==strlen((string)$bytes)||!hash_equals(hash('sha256',(string)$bytes),hash('sha256',(string)$verify))){
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'The finalized R2 file failed read-back verification. Please retry.'),503);
                }
                $stored_path='r2://'.$r2key;
            } elseif (function_exists('hck_r2_storage_mode') && hck_r2_storage_mode()==='r2') {
                $r2key='helpcenter/'.$stored_path;
                if(!function_exists('hck_r2_track_staged')||!hck_r2_track_staged($r2key,2*HOUR_IN_SECONDS)){
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'The final R2 object could not be registered safely. Please retry.'),503);
                }
                $put=hck_r2_put_file($r2key,$record['path'],$record['mime']);
                if(is_wp_error($put)){if($text==='')$release_wait_slot();wp_send_json_error(array('message'=>'The file could not be saved to R2: '.$put->get_error_message()),503);}
                $verify=hck_r2_get_object($r2key);
                $source_size=@filesize($record['path']);
                $source_hash=@hash_file('sha256',$record['path']);
                if(is_wp_error($verify)||$source_size===false||!is_string($source_hash)||strlen((string)$verify)!==(int)$source_size||!hash_equals($source_hash,hash('sha256',(string)$verify))){
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'The uploaded R2 file failed read-back verification. Please retry.'),503);
                }
                $stored_path='r2://'.$r2key;
            }
            else { if(!@rename($record['path'],$final)){if($text==='')$release_wait_slot();wp_send_json_error(array('message'=>'Could not move a staged file into the ticket. The staged file remains available to retry.'),500);} }
            if($wpdb->query('START TRANSACTION')===false){
                $restore_staged_file($stored_path,$final,$record);
                if($text==='')$release_wait_slot();
                wp_send_json_error(array('message'=>'The attachment could not be saved safely because its transaction did not start. The staged file is ready to retry.'),500);
            }
            $attachment_duplicate=false; $ownership_conflict=false;
            $mid=self::insert_message(
                (int)$ticket->id,(int)$ticket->conversation_id,$sender,$sender_id,$sender_name,'',$client,
                $attachment_duplicate,'not_required',false,false,
                array('attachment_path'=>$stored_path,'attachment_name'=>$record['name'],'attachment_mime'=>$record['mime'],'attachment_size'=>(int)$record['size'],'attachment_kind'=>$record['kind']),
                $sender==='agent'?$sender_id:null,$ownership_conflict
            );
            if(!$mid || $attachment_duplicate){$wpdb->query('ROLLBACK');
                // Ownership rejection must take precedence over duplicate recovery.
                // Otherwise an old assignee could still retrieve an earlier
                // attachment by retrying its staged token after a transfer.
                if($ownership_conflict) {
                    $referenced=self::staged_attachment_reference_state($stored_path);
                    if($referenced===false) $restore_staged_file($stored_path,$final,$record);
                    elseif($referenced===null) error_log('[HelpCenter staged upload] Could not verify attachment reference after a failed send; storage object retained.');
                    if($text==='')$release_wait_slot();
                    $message=$text!==''?'The text reply was sent, but the ticket was transferred before the attachment could be committed. The staged file remains available; refresh the Agent Desk.':'This ticket was transferred before the attachment could be committed. The staged file remains available; refresh the Agent Desk.';
                    wp_send_json_error(array('message'=>$message),409);
                }
                $committed=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::messages_table().' WHERE ticket_id=%d AND client_message_id=%s LIMIT 1',(int)$ticket->id,$client));
                if($committed){
                    $created[]=self::format_message($committed,$sender==='visitor'?$session:'');
                    if(strpos((string)$record['path'],'r2://')===0){if(function_exists('hck_r2_delete_staged_object'))hck_r2_delete_staged_object(substr($record['path'],5));}
                    elseif(is_file($record['path']))@unlink($record['path']);
                    delete_transient('hc_ai_stage_'.$token);
                self::staged_registry_delete($token,(int)$ticket->id,$owner);
                self::staged_index_remove((int)$ticket->id,$owner,$token);continue;
                } else {
                    // Never remove a storage object while any committed row
                    // references it. Restore staged input only when safe.
                    $referenced=self::staged_attachment_reference_state($stored_path);
                    if($referenced===false) $restore_staged_file($stored_path,$final,$record);
                    elseif($referenced===null) error_log('[HelpCenter staged upload] Could not verify attachment reference after a failed send; storage object retained.');
                    if($text==='')$release_wait_slot();
                    wp_send_json_error(array('message'=>'A file could not be attached to the ticket. The staged upload remains available for a safe retry.'),500);
                }
            }
            if($sender==='agent') {
                $ticket_update=$wpdb->query($wpdb->prepare(
                    "UPDATE ".self::table()." SET last_message_id=%d,last_activity=%s WHERE id=%d AND assigned_agent_id=%d AND status NOT IN ('closed','archived','converted')",
                    $mid,$now,(int)$ticket->id,$sender_id
                ));
            } else {
                $ticket_update=$wpdb->update(self::table(),array('last_message_id'=>$mid,'last_activity'=>$now),array('id'=>(int)$ticket->id),array('%d','%s'),array('%d'));
            }
            if($ticket_update!==false && function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation', (int)$ticket->id);
            if($ticket_update===false||!class_exists('HC_Realtime')||!HC_Realtime::enqueue_ticket_event((int)$ticket->id,'message.attachment',$mid)){
                $wpdb->query('ROLLBACK');
                $referenced=self::staged_attachment_reference_state($stored_path);
                if($referenced===false) $restore_staged_file($stored_path,$final,$record);
                elseif($referenced===null) error_log('[HelpCenter staged upload] Could not verify the stored path after realtime failure; object retained.');
                if($text==='')$release_wait_slot();
                wp_send_json_error(array('message'=>'The attachment could not be committed safely. Please retry the staged upload.'),500);
            }
            if(class_exists('HC_Web_Push')) { if($sender==='visitor' && (int)$ticket->assigned_agent_id>0) HC_Web_Push::send('agent',(int)$ticket->assigned_agent_id,'New customer attachment','A customer sent an attachment.',home_url('/support-agent/?tab=assigned&ticket='.(int)$ticket->id),'hc-agent-attachment-'.$ticket->id.'-'.$mid,(int)$ticket->id,$now); elseif($sender==='agent') HC_Web_Push::send('customer',(int)$ticket->id,'New support attachment','Your support specialist sent an attachment.',home_url('/helpcenter/?hc_support_ticket='.(int)$ticket->id),'hc-customer-attachment-'.$ticket->id.'-'.$mid,(int)$ticket->id,$now); }
            if($wpdb->query('COMMIT')===false){
                $wpdb->query('ROLLBACK');
                $referenced=self::staged_attachment_reference_state($stored_path);
                if($referenced===false) $restore_staged_file($stored_path,$final,$record);
                elseif($referenced===null) error_log('[HelpCenter staged upload] Could not verify the stored path after commit failure; object retained.');
                if($text==='')$release_wait_slot();wp_send_json_error(array('message'=>'The attachment could not be committed. Please retry.'),500);
            }
            if(class_exists('HC_Realtime'))HC_Realtime::schedule_outbox_flush();
            $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::messages_table().' WHERE id=%d',$mid));$formatted=self::format_message($row,$sender==='visitor'?$session:'');
            if($sender==='agent'&&!empty($formatted['attachment'])){
                $agent_attachment_url=self::signed_preview_url((int)$ticket->id,$mid,'');
                $formatted['attachment']['url']=$agent_attachment_url;
                // The Agent Desk message renderer consumes the legacy top-level
                // attachment fields; keep both shapes during the UI transition.
                $formatted['attachment_url']=$agent_attachment_url;
                $formatted['attachment_name']=$record['name'];
                $formatted['attachment_mime']=$record['mime'];
                $formatted['attachment_size']=(int)$record['size'];
                $formatted['attachment_kind']=$record['kind'];
            }
            $created[]=$formatted;
            if(strpos((string)$record['path'],'r2://')===0&&function_exists('hck_r2_delete_staged_object')) {
                // A failed source-stage delete remains tracked for the cleaner.
                hck_r2_delete_staged_object(substr($record['path'],5));
            } elseif(is_file($record['path'])) {
                @unlink($record['path']);
            }
            if(strpos((string)$stored_path,'r2://')===0&&function_exists('hck_r2_untrack_staged')) {
                // This transaction committed: the message row now owns the final R2 key.
                hck_r2_untrack_staged(substr($stored_path,5));
            }
            delete_transient('hc_ai_stage_'.$token);
            self::staged_registry_delete($token,(int)$ticket->id,$owner);
            self::staged_index_remove((int)$ticket->id,$owner,$token);
        }
        $next_status=$ticket->status==='queued'?'queued':($sender==='agent'?'waiting_customer':'waiting_agent');
        $ticket_update=array('last_activity'=>$now,'status'=>$next_status,'visitor_typing_at'=>$sender==='visitor'?null:$ticket->visitor_typing_at,'agent_typing_at'=>$sender==='agent'?null:$ticket->agent_typing_at);
        if($sender==='agent') {
            // Do not let a late finishing request restore an old waiting state
            // after the conversation has been transferred or closed.
            $finalized=$wpdb->update(
                self::table(),$ticket_update,
                array('id'=>(int)$ticket->id,'assigned_agent_id'=>$sender_id,'status'=>(string)$ticket->status),
                null,array('%d','%d','%s')
            );
            if($finalized===false) error_log('[HelpCenter attachment] Could not refresh agent ticket state after committed attachment for ticket '.(int)$ticket->id.'.');
        } else {
            $wpdb->update(self::table(),$ticket_update,array('id'=>(int)$ticket->id));
        }
        $stage_send_finished=true;
        self::send_json_success_fast(array('messages'=>$created,'message'=>'Message delivered.'), $send_started_at);
    }

    /**
     * Remove local staged files only after checking the durable registry.
     * Age is not ownership: live reservations and in-flight leases must win.
     * Database or path-integrity failures fail closed and preserve the files.
     */
    private static function cleanup_local_staged_attachments() {
        global $wpdb;
        $dir = self::attachment_storage_dir('staged');
        if (!$dir || !is_dir($dir)) return 0;
        if (!self::staged_registry_cleanup_expired()) {
            error_log('[HelpCenter staged uploads] Skipped local staged-file cleanup because expired reservations could not be reconciled.');
            return false;
        }

        $table = self::staged_registry_table();
        $now = current_time('mysql');
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT stored_name,stored_path FROM {$table}
             WHERE (status='ready' AND expires_at >= %s)
                OR (status IN ('uploading','sending','deleting') AND lease_until IS NOT NULL AND lease_until >= %s)",
            $now,
            $now
        ), ARRAY_A);
        if (!empty($wpdb->last_error) || !is_array($rows)) {
            error_log('[HelpCenter staged uploads] Skipped local staged-file cleanup because the active reservation query failed: ' . $wpdb->last_error);
            return false;
        }

        $protected = array();
        foreach ($rows as $row) {
            foreach (array('stored_name','stored_path') as $field) {
                $value = (string)($row[$field] ?? '');
                if ($value === '') continue;
                $filename = basename(str_replace('\\', '/', $value));
                if ($filename !== '' && $filename !== '.' && $filename !== '..') $protected[$filename] = true;
            }
        }

        $base_real = realpath($dir);
        if (!$base_real || !is_dir($base_real)) {
            error_log('[HelpCenter staged uploads] Skipped local staged-file cleanup because the private staging directory could not be canonicalized.');
            return false;
        }
        $base_prefix = trailingslashit(wp_normalize_path($base_real));
        $cutoff = time() - (2 * HOUR_IN_SECONDS);
        $deleted = 0;
        foreach (glob(trailingslashit($base_real) . '*') ?: array() as $file) {
            $name = basename($file);
            if (in_array($name, array('index.php','.htaccess','web.config'), true) || isset($protected[$name])) continue;
            clearstatcache(true, $file);
            if (is_link($file) || !is_file($file)) continue;
            $real_file = realpath($file);
            if (!$real_file || strpos(wp_normalize_path($real_file), $base_prefix) !== 0) continue;
            clearstatcache(true, $real_file);
            $modified = @filemtime($real_file);
            if (!is_numeric($modified) || $modified >= $cutoff) continue;
            if (@unlink($real_file)) $deleted++;
        }
        return $deleted;
    }

    public static function cleanup_staged_attachments() {
        update_option('hc_ai_support_stage_cleanup_last_run', current_time('mysql'), false);
        if (function_exists('hck_r2_cleanup_staged')) hck_r2_cleanup_staged();
        self::cleanup_local_staged_attachments();
    }

    public static function upload_attachment() {
        $legacy_user = is_user_logged_in() ? wp_get_current_user() : false;
        $is_agent = is_user_logged_in()
            && $legacy_user
            && class_exists('HC_Agent_Portal')
            && HC_Agent_Portal::user_has_helpcenter_access((int)$legacy_user->ID,false);
        if ($is_agent && HC_Agent_Portal::agent_is_forced_logged_out((int)$legacy_user->ID)) {
            wp_send_json_error(array('message'=>'Your support access was ended by a supervisor. Sign in again to restore access.'),403);
        }
        if ($is_agent && class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::is_queue_excluded((int) $legacy_user->ID, 'helpcenter')) {
            wp_send_json_error(array('message'=>'Your HelpCenter queue access is read-only. Existing records remain available for viewing and download.'),403);
        }
        // Preserve the legacy wp-admin upload flow only when its own admin nonce is
        // actually supplied. A logged-in administrator using the public widget must
        // still be treated as a visitor and validated with hc_ai_public.
        $is_admin_request = is_user_logged_in() && self::can_manage() && wp_verify_nonce($_POST['nonce'] ?? '', 'hc_nonce');
        $is_admin = $is_agent || $is_admin_request;
        if ($is_agent) { if (!wp_verify_nonce($_POST['nonce'] ?? '', 'hc_agent_portal')) wp_send_json_error(array('message'=>'Agent session expired.'),403); }
        elseif ($is_admin_request) self::admin_nonce();
        else self::public_nonce();
        if (HC_Core::get_setting('hc_ai_support_media_enabled', '1') !== '1') wp_send_json_error(array('message'=>'File sharing is disabled.'),403);
        if (empty($_FILES['file']) || !isset($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $upload_error = isset($_FILES['file']['error']) ? (int)$_FILES['file']['error'] : 0;
            $message = $upload_error === UPLOAD_ERR_INI_SIZE || $upload_error === UPLOAD_ERR_FORM_SIZE ? 'The file exceeds the server upload limit. Increase upload_max_filesize and post_max_size or choose a smaller file.' : 'Choose a valid file to upload.';
            wp_send_json_error(array('message'=>$message),400);
        }
        global $wpdb;
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", $ticket_id));
        if (!$ticket || in_array($ticket->status,array('closed','converted'),true)) wp_send_json_error(array('message'=>'This conversation is not accepting uploads.'),403);
        $ticket = self::maybe_timeout($ticket);
        if (!$is_admin && in_array($ticket->status,array('pending_email','converted'),true)) wp_send_json_error(array('message'=>$ticket->status==='converted'?'This conversation is read-only. Please continue in the ticket portal.':'This conversation has moved to email follow-up. Please check your email for support replies.'),403);
        $prejoin_visitor_upload = !$is_admin && in_array($ticket->status,array('queued','active','waiting_agent'),true) && empty($ticket->agent_connected_at);
        if ($prejoin_visitor_upload && (int)$ticket->queued_extra_messages >= 3) wp_send_json_error(array('message'=>'You have used all three messages allowed before an agent connects. Please wait for a support specialist.'),429);
        if ($is_admin) {
            if ((int)$ticket->assigned_agent_id !== get_current_user_id()) wp_send_json_error(array('message'=>'Only the assigned agent can upload files.'),403);
        } else {
            if (!(int)$ticket->assigned_agent_id) wp_send_json_error(array('message'=>'File sharing becomes available after a support specialist joins.'),403);
            $session = sanitize_text_field(wp_unslash($_POST['session_id'] ?? ''));
            if (!$session || HC_AI_Platform::session_hash($session) !== $ticket->session_hash) wp_send_json_error(array('message'=>'Conversation not found.'),403);
        }
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        // For Agent Desk retries, defer idempotency lookup to insert_message()
        // so it happens only after the ticket owner is revalidated under lock.
        if ($client_id !== '' && !$is_admin) {
            $existing_id = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::messages_table() . " WHERE ticket_id=%d AND client_message_id=%s LIMIT 1", $ticket_id, $client_id));
            if ($existing_id) {
                $existing_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::messages_table() . " WHERE id=%d", $existing_id));
                $email_state = ($is_admin && $ticket->status === 'pending_email') ? (string)$wpdb->get_var($wpdb->prepare("SELECT email_status FROM " . self::messages_table() . " WHERE id=%d", $existing_id)) : '';
                if (in_array($email_state, array('pending','failed','sending'), true)) wp_schedule_single_event(time(), 'hc_ai_support_retry_message_email', array((int)$existing_id));
                $email_sent = $email_state === 'sent' ? true : null;
                wp_send_json_success(array('message'=>self::format_message($existing_row, $is_admin ? '' : $session), 'message_id'=>$existing_id, 'duplicate'=>true,'email_mode'=>$is_admin && $ticket->status === 'pending_email','email_sent'=>$email_sent));
            }
        }
        $file = $_FILES['file'];
        if ((int)$file['error'] !== UPLOAD_ERR_OK) wp_send_json_error(array('message'=>'The upload did not complete. Please retry the file.'),400);
        $original = sanitize_file_name(wp_unslash($file['name']));
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $rules = array(
            'jpg'=>array('image/jpeg','image'), 'jpeg'=>array('image/jpeg','image'), 'png'=>array('image/png','image'), 'gif'=>array('image/gif','image'), 'webp'=>array('image/webp','image'),
            'mp4'=>array('video/mp4','video'), 'webm'=>array('video/webm','video'),
            'txt'=>array('text/plain','text'), 'csv'=>array('text/csv','text'), 'pdf'=>array('application/pdf','file'),
            'zip'=>array('application/zip','zip'),
        );
        if (!isset($rules[$ext])) wp_send_json_error(array('message'=>'Allowed formats: JPG, PNG, GIF, WebP, MP4, WebM, TXT, CSV, PDF and ZIP.'));
        $mime = $rules[$ext][0]; $kind = $rules[$ext][1];
        $actual = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : $mime;
        $allowed_actual = array($mime);
        if ($ext === 'csv') $allowed_actual = array('text/csv','text/plain','application/vnd.ms-excel','application/csv');
        if ($ext === 'zip') $allowed_actual = array('application/zip','application/x-zip','application/x-zip-compressed','application/octet-stream');
        if (!in_array($actual, $allowed_actual, true)) wp_send_json_error(array('message'=>'The uploaded file type does not match its extension.'));
        $default_limit = ($kind === 'video' || $kind === 'zip') ? '20' : (($kind === 'file') ? '10' : (($kind === 'text') ? '2' : '5'));
        $limit = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_' . $kind . '_max_mb', $default_limit))));
        if ((int)$file['size'] > $limit * MB_IN_BYTES) wp_send_json_error(array('message'=>'This file exceeds the ' . $limit . ' MB limit for ' . $kind . ' files.'));
        $use_r2 = function_exists('hck_r2_storage_mode') && hck_r2_storage_mode()==='r2';
        $dir = $use_r2 ? '' : self::attachment_storage_dir();
        if (!$use_r2 && !$dir) wp_send_json_error(array('message'=>'The private HelpCenter attachment directory could not be created. Check folder permissions.'),500);
        $stored = wp_generate_password(28, false, false) . '.' . $ext;
        $path = $dir ? trailingslashit($dir) . $stored : '';
        $stored_reference = $stored;
        if ($use_r2) {
            $r2key='helpcenter/'.$stored;
            // Register before remote PUT so a failed request/crash leaves a
            // cleanup record that can be reconciled safely.
            if(!function_exists('hck_r2_track_staged')||!hck_r2_track_staged($r2key,2*HOUR_IN_SECONDS)) {
                wp_send_json_error(array('message'=>'The R2 upload could not be registered safely. Please retry.'),503);
            }
            $put=hck_r2_put_file($r2key,$file['tmp_name'],$mime);
            if(is_wp_error($put)) wp_send_json_error(array('message'=>'The file could not be saved to R2: '.$put->get_error_message()),503);
            $verify=hck_r2_get_object($r2key);
            $source_size=@filesize($file['tmp_name']);
            $source_hash=@hash_file('sha256',$file['tmp_name']);
            if(is_wp_error($verify)||$source_size===false||!is_string($source_hash)||strlen((string)$verify)!==(int)$source_size||!hash_equals($source_hash,hash('sha256',(string)$verify))){
                wp_send_json_error(array('message'=>'The uploaded R2 file failed read-back verification. The object remains registered for safe cleanup.'),503);
            }
            $stored_reference='r2://'.$r2key;
        } elseif (!move_uploaded_file($file['tmp_name'], $path)) {
            wp_send_json_error(array('message'=>'The uploaded file could not be saved.'),500);
        }
        $sender_type = $is_admin ? 'agent' : 'visitor';
        $sender_id = $is_admin ? get_current_user_id() : (int)$ticket->user_id;
        $sender_user = $is_admin ? wp_get_current_user() : null;
        $sender_name = $is_admin ? ($sender_user->display_name ?: $sender_user->user_login) : (string)$ticket->visitor_name;
        $now = current_time('mysql');
        $was_duplicate=false; $ownership_conflict=false;
        $expected_agent_id=$is_admin?get_current_user_id():null;
        $message_id=self::insert_message(
            $ticket_id,(int)$ticket->conversation_id,$sender_type,$sender_id,$sender_name,'',$client_id,$was_duplicate,
            ($is_admin && $ticket->status === 'pending_email') ? 'pending' : 'not_required',
            true,false,
            array('attachment_path'=>$stored_reference,'attachment_name'=>$original,'attachment_mime'=>$mime,'attachment_size'=>(int)$file['size'],'attachment_kind'=>$kind),
            $expected_agent_id,$ownership_conflict
        );
        if (!$message_id || $was_duplicate) {
            if (strpos($stored_reference,'r2://')===0) {
                $reference_state=self::staged_attachment_reference_state($stored_reference);
                if($reference_state===false&&function_exists('hck_r2_delete_staged_object')) {
                    hck_r2_delete_staged_object(substr($stored_reference,5));
                } elseif($reference_state===true&&function_exists('hck_r2_untrack_staged')) {
                    hck_r2_untrack_staged(substr($stored_reference,5));
                } elseif($reference_state===null) {
                    error_log('[HelpCenter upload] Could not verify a failed upload reference; R2 object retained for safe cleanup.');
                }
            } else {
                @unlink($path);
            }
            if($ownership_conflict) wp_send_json_error(array('message'=>'This conversation was transferred before the attachment could be saved. Refresh the Agent Desk and try again.'),409);
            // A simultaneous retry with the same id may have won the insert race.
            $existing_id = $client_id !== '' ? (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::messages_table() . " WHERE ticket_id=%d AND client_message_id=%s LIMIT 1", $ticket_id, $client_id)) : 0;
            if ($existing_id) {
                $existing_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::messages_table() . " WHERE id=%d", $existing_id));
                $email_state = ($is_admin && $ticket->status === 'pending_email') ? (string)$wpdb->get_var($wpdb->prepare("SELECT email_status FROM " . self::messages_table() . " WHERE id=%d", $existing_id)) : '';
                if (in_array($email_state, array('pending','failed','sending'), true)) wp_schedule_single_event(time(), 'hc_ai_support_retry_message_email', array((int)$existing_id));
                $email_sent = $email_state === 'sent' ? true : null;
                wp_send_json_success(array('message'=>self::format_message($existing_row, $is_admin ? '' : $session), 'message_id'=>$existing_id, 'duplicate'=>true,'email_mode'=>$is_admin && $ticket->status === 'pending_email','email_sent'=>$email_sent));
            }
            wp_send_json_error(array('message'=>'The file was uploaded but the message could not be saved. Please retry.'),500);
        }
        $email_mode = $ticket->status === 'pending_email';
        $next_status = $email_mode ? 'pending_email' : ($prejoin_visitor_upload ? $ticket->status : ($is_admin ? 'waiting_customer' : 'waiting_agent'));
        $upload_update=array('last_message_id'=>$message_id,'last_activity'=>$now,'status'=>$next_status,'agent_typing_at'=>$is_admin ? null : $ticket->agent_typing_at,'visitor_typing_at'=>$is_admin ? $ticket->visitor_typing_at : null);
        if ($prejoin_visitor_upload) $upload_update['queued_extra_messages']=(int)$ticket->queued_extra_messages+1;
        if($is_admin) {
            // The message may already be committed if the ticket moved just
            // after insert_message() released its parent-row lock. Only apply
            // the status change when the same agent still owns the same state.
            $upload_updated=$wpdb->update(
                self::table(),$upload_update,
                array('id'=>$ticket_id,'assigned_agent_id'=>$expected_agent_id,'status'=>(string)$ticket->status),
                null,array('%d','%d','%s')
            );
            if($upload_updated===false) error_log('[HelpCenter upload] Could not update agent ticket state after attachment '.$message_id.' for ticket '.$ticket_id.'.');
        } else {
            $upload_updated=$wpdb->update(self::table(),$upload_update,array('id'=>$ticket_id));
        }
        if ($upload_updated !== false && $upload_updated !== 0 && function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation', $ticket_id);
        if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($ticket_id, 'message.attachment', $message_id);
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::messages_table() . " WHERE id=%d", $message_id));
        $formatted = self::format_message($row, $is_admin ? '' : $session);
        $email_sent = null;
        if ($is_admin && $email_mode) {
            $email_state = (string)$wpdb->get_var($wpdb->prepare("SELECT email_status FROM " . self::messages_table() . " WHERE id=%d", $message_id));
            if ($email_state === 'sent') $email_sent = true;
            elseif (in_array($email_state, array('pending','failed','sending'), true)) wp_schedule_single_event(time(), 'hc_ai_support_retry_message_email', array((int)$message_id));
        }
        wp_send_json_success(array('message'=>$formatted,'message_id'=>$message_id,'email_mode'=>$email_mode,'email_sent'=>$email_sent));
    }

    private static function attachment_operation_lock_name($message_id) {
        return 'hc_attachment_' . absint($message_id);
    }

    private static function acquire_attachment_operation_lock($message_id) {
        global $wpdb;
        $name = self::attachment_operation_lock_name($message_id);
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
        return (string) $locked === '1';
    }

    private static function release_attachment_operation_lock($message_id) {
        global $wpdb;
        $name = self::attachment_operation_lock_name($message_id);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    /**
     * Lock the actual storage reference as well as its message row. The orphan
     * sweep may encounter a local file after the message row has disappeared.
     * Keep names below MySQL's 64-character advisory-lock limit.
     */
    private static function attachment_storage_operation_lock_name($path) {
        return 'hc_attachment_file_' . substr(hash('sha256', (string) $path), 0, 40);
    }

    private static function acquire_attachment_storage_operation_lock($path) {
        global $wpdb;
        $path = (string) $path;
        if ($path === '') return false;
        $name = self::attachment_storage_operation_lock_name($path);
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
        return (string) $locked === '1';
    }

    private static function release_attachment_storage_operation_lock($path) {
        global $wpdb;
        $name = self::attachment_storage_operation_lock_name($path);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    public static function download_attachment() {
        global $wpdb;
        $ticket_id = absint($_GET['ticket_id'] ?? 0); $message_id = absint($_GET['message_id'] ?? 0);
        if (!self::verify_preview_signature($ticket_id, $message_id)) wp_die('This preview link is invalid or has expired. Reopen the conversation to generate a fresh preview.', 'Preview expired', array('response'=>403));
        if (!self::acquire_attachment_operation_lock($message_id)) {
            wp_die('This attachment is being updated. Please retry in a moment.', 'Attachment busy', array('response'=>503));
        }
        $attachment_lock_held = true;
        $storage_lock_path = '';
        $storage_lock_held = false;
        register_shutdown_function(static function () use ($message_id, &$attachment_lock_held, &$storage_lock_path, &$storage_lock_held) {
            if ($storage_lock_held) {
                self::release_attachment_storage_operation_lock($storage_lock_path);
                $storage_lock_held = false;
            }
            if ($attachment_lock_held) {
                self::release_attachment_operation_lock($message_id);
                $attachment_lock_held = false;
            }
        });
        $row = $wpdb->get_row($wpdb->prepare("SELECT m.*,t.session_hash,t.status,t.assigned_agent_id,t.closed_by_agent_id FROM " . self::messages_table() . " m INNER JOIN " . self::table() . " t ON t.id=m.ticket_id WHERE m.id=%d AND m.ticket_id=%d", $message_id, $ticket_id));
        if (!$row) wp_die('Attachment record not found.', '', array('response'=>404));
        $viewer = sanitize_text_field(wp_unslash($_GET['viewer'] ?? ''));
        if (strpos($viewer, 'v:') === 0) {
            if (!hash_equals((string)$row->session_hash, substr($viewer, 2))
                || self::attachment_message_is_internal($row)) {
                wp_die('Access denied.', '', array('response'=>403));
            }
        } else {
            $viewer_id = get_current_user_id();
            if (!self::can_view_signed_agent_attachment($viewer_id,$row)) {
                wp_die('Access denied.', '', array('response'=>403));
            }
        }
        if (empty($row->attachment_path)) wp_die('This attachment has expired under the configured retention policy.', 'Attachment expired', array('response'=>410));
        $path = self::attachment_absolute_path($row->attachment_path);
        if (!$path) wp_die('Attachment is unavailable.', '', array('response'=>404));
        $storage_lock_path = (string) $path;
        if (!self::acquire_attachment_storage_operation_lock($storage_lock_path)) {
            $storage_lock_path = '';
            wp_die('This attachment is being updated. Please retry in a moment.', 'Attachment busy', array('response'=>503));
        }
        $storage_lock_held = true;
        $mime = sanitize_mime_type((string)($row->attachment_mime ?: ''));
        if ($mime === '' || $mime === 'application/octet-stream') {
            $detected_type = wp_check_filetype((string)$row->attachment_name);
            if (!empty($detected_type['type'])) $mime = sanitize_mime_type($detected_type['type']);
        }
        if ($mime === '') $mime = 'application/octet-stream';
        $previewable = strpos($mime, 'image/') === 0 || in_array($mime, array('application/pdf','video/mp4','video/webm','text/plain','text/csv'), true);
        // The signed URL already scopes access to this exact ticket/message/viewer.
        // Allow non-previewable types only through an explicit attachment download.
        $download_requested = absint(wp_unslash($_GET['download'] ?? 0)) === 1;
        if (!$previewable && !$download_requested) wp_die('This file type cannot be previewed in chat. Use the download link to save the original file.', 'Preview unavailable', array('response'=>415));
        nocache_headers();
        header('Content-Type: ' . $mime);
        $r2_bytes = null;
        $expected_size = absint($row->attachment_size ?? 0);
        if (strpos((string)$path, 'r2://') === 0) {
            if (!function_exists('hck_r2_get_object')) wp_die('R2 storage is unavailable.', '', array('response'=>503));
            $r2_bytes = hck_r2_get_object(substr($path, 5));
            if (is_wp_error($r2_bytes)) wp_die('Attachment could not be retrieved from storage.', '', array('response'=>404));
            if (!is_string($r2_bytes) || $r2_bytes === '') wp_die('The stored attachment is empty or unavailable.', '', array('response'=>404));
            $content_length = strlen($r2_bytes);
        } else {
            if (!is_file($path) || !is_readable($path)) wp_die('Attachment is unavailable.', '', array('response'=>404));
            $content_length = @filesize($path);
        }
        if (!is_numeric($content_length) || (int)$content_length <= 0 || ($expected_size > 0 && (int)$content_length !== $expected_size)) {
            wp_die('The stored attachment failed its integrity check.', '', array('response'=>404));
        }

        // Recheck the ticket relationship and current agent/session authority
        // after storage I/O. A transfer or closure during a slow R2 read must
        // not leave the previous assignee with a newly-started response.
        $latest = $wpdb->get_row($wpdb->prepare(
            "SELECT m.attachment_path,m.session_hash,m.sender_type,t.status,t.assigned_agent_id,t.closed_by_agent_id
             FROM " . self::messages_table() . " m
             INNER JOIN " . self::table() . " t ON t.id=m.ticket_id
             WHERE m.id=%d AND m.ticket_id=%d",
            $message_id,
            $ticket_id
        ));
        if (!$latest || empty($latest->attachment_path) || (string)$latest->attachment_path !== (string)$row->attachment_path) {
            wp_die('This attachment is no longer available.', '', array('response'=>404));
        }
        if (strpos($viewer, 'v:') === 0) {
            if (!hash_equals((string)$latest->session_hash, substr($viewer, 2))
                || self::attachment_message_is_internal($latest)) {
                wp_die('Access denied.', '', array('response'=>403));
            }
        } else {
            $latest_viewer_id = get_current_user_id();
            if (!self::can_view_signed_agent_attachment($latest_viewer_id,$latest)) {
                wp_die('Access denied.', '', array('response'=>403));
            }
        }

        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('Content-Length: ' . (int)$content_length);
        header('X-Content-Type-Options: nosniff');
        // CSP sandbox is useful for document previews, but should not be sent on image bytes.
        if (strpos($mime, 'image/') !== 0) header('Content-Security-Policy: sandbox; default-src \'none\'; img-src \'self\' data:; style-src \'unsafe-inline\'; media-src \'self\';');
        header('Content-Disposition: ' . ($download_requested ? 'attachment' : 'inline') . '; filename="' . rawurlencode($row->attachment_name ?: 'attachment') . '"');
        if ($r2_bytes !== null) echo $r2_bytes; else readfile($path);
        self::release_attachment_storage_operation_lock($storage_lock_path);
        $storage_lock_held = false;
        self::release_attachment_operation_lock($message_id);
        $attachment_lock_held = false;
        exit;
    }

    /** Remove attachment binaries after the administrator-defined retention period.
     * Message records remain so agents and visitors can see why a preview is unavailable.
     */
    public static function cleanup_attachments() {
        global $wpdb;
        $days = max(1, min(3650, absint(HC_Core::get_setting('hc_ai_support_attachment_retention_days', '30'))));
        $table = self::messages_table();
        $cutoff = wp_date('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));
        $ticket_table = self::table();
        // Keep binaries attached to active/queued/pending-email conversations even
        // when they exceed the normal retention age. Retention begins after closure.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT m.id,m.attachment_path FROM {$table} m LEFT JOIN {$ticket_table} t ON t.id=m.ticket_id WHERE m.attachment_path IS NOT NULL AND m.attachment_path<>'' AND m.created_at<%s AND (t.id IS NULL OR t.status IN ('closed','archived')) ORDER BY m.id ASC LIMIT 1000", $cutoff));
        $deleted = 0;
        foreach ((array)$rows as $row) {
            $message_id = (int) $row->id;
            if (!self::acquire_attachment_operation_lock($message_id)) {
                // A viewer is already opening/streaming this file. Retry it in
                // the next retention run instead of deleting bytes mid-response.
                continue;
            }
            try {
                // Initialize before any early continue so finally never reads
                // an undefined lock flag when the durable row disappears.
                $storage_lock_path = '';
                $storage_lock_held = false;
                $current = $wpdb->get_row($wpdb->prepare(
                    "SELECT m.id,m.attachment_path,m.created_at,t.status
                     FROM {$table} m
                     LEFT JOIN {$ticket_table} t ON t.id=m.ticket_id
                     WHERE m.id=%d AND m.attachment_path IS NOT NULL AND m.attachment_path<>''
                       AND m.created_at<%s
                       AND (t.id IS NULL OR t.status IN ('closed','archived'))",
                    $message_id,
                    $cutoff
                ));
                if (!$current) {
                    if (!empty($wpdb->last_error)) error_log('[HelpCenter Attachments] Could not recheck retention eligibility for message '.$message_id.': '.$wpdb->last_error);
                    continue;
                }
                $stored_reference = (string) $current->attachment_path;
                $path = self::attachment_absolute_path($stored_reference);
                $storage_lock_path = is_string($path) ? $path : '';
                if ($storage_lock_path !== '') {
                    if (!self::acquire_attachment_storage_operation_lock($storage_lock_path)) continue;
                    $storage_lock_held = true;
                }
                $removed = false;
                if (is_string($path) && strpos($path, 'r2://') === 0 && function_exists('hck_r2_delete_object')) {
                    $removed = !is_wp_error(hck_r2_delete_object(substr($path, 5)));
                } elseif ($path && is_file($path)) {
                    $removed = @unlink($path);
                }
                if (!$removed) continue;

                // R2 migration can replace attachment_path while this retention
                // batch is deleting the local original. Clear only the exact
                // reference that was physically removed; never erase a newer R2
                // reference written by a concurrent migration.
                $deleted++;
                $attachment_updated = $wpdb->update(
                    $table,
                    array('attachment_path'=>null, 'attachment_deleted_at'=>current_time('mysql')),
                    array('id'=>(int)$row->id, 'attachment_path'=>$stored_reference),
                    array('%s','%s'),
                    array('%d','%s')
                );
                if ($attachment_updated === 1 && function_exists('hck_cf_live_enqueue_record')) {
                    hck_cf_live_enqueue_record('hc_message', (int)$row->id);
                } elseif ($attachment_updated === false) {
                    error_log('[HelpCenter Attachments] Storage was removed but the retention marker could not be saved for message '.$message_id.': '.$wpdb->last_error);
                }
            } finally {
                if ($storage_lock_held) {
                    self::release_attachment_storage_operation_lock($storage_lock_path);
                }
                self::release_attachment_operation_lock($message_id);
            }
        }
        // Remove orphaned old binaries that no longer have a message record.
        // A failed reference query must never be treated as an empty result:
        // doing so would make the sweep unlink every old private upload.
        $wpdb->last_error = '';
        $referenced_rows = $wpdb->get_col("SELECT attachment_path FROM {$table} WHERE attachment_path IS NOT NULL AND attachment_path<>''");
        if (!empty($wpdb->last_error) || !is_array($referenced_rows)) {
            error_log('[HelpCenter Attachments] Skipped the local orphan sweep because the attachment reference query failed: ' . $wpdb->last_error);
        } else {
            $referenced = array_fill_keys(array_map('basename', $referenced_rows), true);
            $base = self::attachment_storage_dir();
            $base_real = $base ? realpath($base) : false;
            if ($base_real) {
                $base_prefix = trailingslashit(wp_normalize_path($base_real));
                foreach (glob(trailingslashit($base_real) . '*') ?: array() as $file) {
                    $name = basename($file);
                    if (in_array($name, array('index.php','.htaccess','web.config'), true) || isset($referenced[$name])) continue;
                    clearstatcache(true, $file);
                    if (!is_file($file) || is_link($file)) continue;
                    $real_file = realpath($file);
                    if (!$real_file || strpos(wp_normalize_path($real_file), $base_prefix) !== 0) continue;
                    if (!self::acquire_attachment_storage_operation_lock($real_file)) continue;
                    try {
                        clearstatcache(true, $real_file);
                        $mtime = @filemtime($real_file);
                        if (!is_file($real_file) || is_link($file) || isset($referenced[$name]) || !is_numeric($mtime) || $mtime >= time() - ($days * DAY_IN_SECONDS)) continue;
                        if (@unlink($real_file)) $deleted++;
                    } finally {
                        self::release_attachment_storage_operation_lock($real_file);
                    }
                }
            }
        }
        // Share the registry-aware sweeper with the scheduled staged-upload worker.
        $staged_deleted = self::cleanup_local_staged_attachments();
        if (is_numeric($staged_deleted)) $deleted += (int)$staged_deleted;
        update_option('hc_ai_attachment_cleanup_last_run', current_time('mysql'), false);
        update_option('hc_ai_attachment_cleanup_last_count', (int)$deleted, false);
        return (int)$deleted;
    }

    public static function manual_cleanup_attachments() {
        if (!current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        $deleted = self::cleanup_attachments();
        wp_send_json_success(array('message'=>'Cleanup completed. Removed '.$deleted.' expired attachment file(s).','deleted'=>$deleted,'last_run'=>get_option('hc_ai_attachment_cleanup_last_run')));
    }

    public static function timeout_ticket($ticket_id) {
        global $wpdb;
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id=%d", (int) $ticket_id));
        if (!$ticket) return;
        self::maybe_timeout($ticket);
    }
}
