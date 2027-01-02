<?php
/**
 * HCK Ticket System - AJAX Handlers
 */

if (!defined('ABSPATH')) exit;

/**
 * Queue exclusion is product-specific. It blocks only agent write operations;
 * staff-view and attachment-download permissions remain on their own routes.
 */
function hck_agent_queue_is_excluded($user_id = 0, $product = 'hck') {
    $user_id = $user_id ? absint($user_id) : absint(get_current_user_id());
    $product = sanitize_key($product);
    if (!$user_id || !in_array($product, array('helpcenter', 'hck'), true)) return false;
    if (!class_exists('HC_Agent_Team_Management')
        || !method_exists('HC_Agent_Team_Management', 'is_queue_excluded')) {
        return true;
    }
    return HC_Agent_Team_Management::is_queue_excluded($user_id, $product);
}

function hck_require_agent_queue_write_access($product = 'hck') {
    if (!function_exists('hck_is_agent') || !hck_is_agent()) return;
    $user = wp_get_current_user();
    $is_supervisor = (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())
        || current_user_can('manage_options')
        || current_user_can('hc_manage_support_team')
        || ($user && in_array('hc_support_manager', (array) $user->roles, true));
    if ($is_supervisor) return;
    if (hck_agent_queue_is_excluded(get_current_user_id(), $product)) {
        $label = sanitize_key($product) === 'helpcenter' ? 'HelpCenter' : 'HCK Ticket';
        wp_send_json_error(array(
            'message' => 'Your ' . $label . ' queue access is read-only because your manager removed you from new work. You can still view and download existing records, but cannot reply, add notes, claim, edit, upload or receive assignments. Ask your manager to restore queue access.',
            'code' => 'agent_queue_read_only',
        ), 403);
    }
}

// Send ticket-reply notifications after the AJAX response. This keeps the agent
// composer responsive and prevents SMTP latency from holding the message request.
add_action('hck_send_reply_notification', 'hck_send_reply_notification_job', 10, 3);
add_action('hck_generate_ticket_ai_summary_background', 'hck_generate_ticket_ai_summary_background', 10, 1);
function hck_send_reply_notification_job($ticket_id, $message_id, $is_admin) {
    global $wpdb;
    $ticket_id = absint($ticket_id); $message_id = absint($message_id);
    if (!$ticket_id || !$message_id) return;
    $table = $wpdb->prefix . 'hck_ticket_messages';
    $message = $wpdb->get_row($wpdb->prepare("SELECT id,is_internal FROM {$table} WHERE id=%d AND ticket_id=%d", $message_id, $ticket_id));
    if (!$message || !empty($message->is_internal)) return;
    $done_key = 'hck_reply_notice_done_' . $message_id;
    if (get_option($done_key, false)) return;
    $lock_key = 'hck_reply_notice_lock_' . $message_id;
    $existing_lock = (int) get_option($lock_key, 0);
    if ($existing_lock && (time() - $existing_lock) > 300) delete_option($lock_key);
    if (!add_option($lock_key, time(), '', false)) return;
    try {
        // Recheck after winning the per-message lease; duplicate cron events must
        // not send a second email after the first worker has completed.
        if (get_option($done_key, false)) return;
        if (!function_exists('hck_emails_enabled') || !hck_emails_enabled()) {
            // Browser push for customer replies is an independent channel from
            // HCK email preferences. Queue it once even when email is disabled.
            if (!(int)$is_admin && function_exists('hck_notify_admin_on_reply')) {
                hck_notify_admin_on_reply($ticket_id, $message_id);
            }
            update_option($done_key, 'email_disabled', false);
            delete_option('hck_reply_notice_attempts_' . $message_id);
            return;
        }
        try {
            $sent = $is_admin ? hck_notify_customer_on_reply($ticket_id) : hck_notify_admin_on_reply($ticket_id, $message_id);
        } catch (Throwable $error) {
            $sent = false;
            error_log('[HCK EMAIL] Reply notification threw for ticket '.$ticket_id.', message '.$message_id.': '.substr(preg_replace('/[\\r\\n\\t]+/',' ',(string)$error->getMessage()),0,300));
        }
        if ($sent) {
            update_option($done_key, 1, false);
            delete_option('hck_reply_notice_attempts_' . $message_id);
            delete_option('hck_reply_notice_failed_' . $message_id);
            return;
        }
        $attempts_key = 'hck_reply_notice_attempts_' . $message_id;
        $attempts = min(12, max(0, (int)get_option($attempts_key, 0)) + 1);
        update_option($attempts_key, $attempts, false);
        if ($attempts < 12) {
            $delay = min(3600, 15 * (2 ** min(8, $attempts - 1)));
            $args = array($ticket_id, $message_id, (int)$is_admin);
            if (function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hck_send_reply_notification', $args);
            $scheduled = function_exists('wp_schedule_single_event')
                ? wp_schedule_single_event(time() + $delay, 'hck_send_reply_notification', $args, true)
                : false;
            if ($scheduled === true) {
                if (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron')) spawn_cron(time());
            } else {
                $schedule_error = is_wp_error($scheduled) ? $scheduled->get_error_message() : 'WordPress did not accept the retry event.';
                error_log('[HCK EMAIL] Could not schedule reply notification retry for message '.$message_id.': '.$schedule_error);
            }
            error_log('[HCK EMAIL] Reply notification attempt '.$attempts.' failed for ticket '.$ticket_id.', message '.$message_id.', direction='.((int)$is_admin ? 'agent-to-customer' : 'customer-to-assigned-agent').'. Retry scheduled after '.$delay.' seconds.');
        } else {
            update_option('hck_reply_notice_failed_' . $message_id, array('attempts'=>$attempts,'failed_at'=>current_time('mysql')), false);
            error_log('[HCK EMAIL] Reply notification reached the retry limit for ticket '.$ticket_id.', message '.$message_id.'. Check SMTP/provider logs and HCK email settings.');
        }
    } finally {
        delete_option($lock_key);
    }
}

function hck_register_ajax() {
    // Customer
    add_action('wp_ajax_hck_create_ticket', 'hck_ajax_create_ticket');
    add_action('wp_ajax_hck_send_reply',    'hck_ajax_send_reply');
    add_action('wp_ajax_nopriv_hck_send_reply', 'hck_ajax_send_reply');
    add_action('wp_ajax_hck_poll_new_messages', 'hck_ajax_poll_new_messages');
    add_action('wp_ajax_nopriv_hck_poll_new_messages', 'hck_ajax_poll_new_messages');
    add_action('wp_ajax_hck_publish_realtime_message', 'hck_ajax_publish_realtime_message');
    add_action('wp_ajax_nopriv_hck_publish_realtime_message', 'hck_ajax_publish_realtime_message');
    add_action('wp_ajax_hck_rate_ticket',   'hck_ajax_rate_ticket');
    add_action('wp_ajax_hck_upload_temp',   'hck_ajax_upload_temp');
    add_action('wp_ajax_nopriv_hck_upload_temp', 'hck_ajax_upload_temp');
    add_action('wp_ajax_hck_preview_email', 'hck_ajax_preview_email');

    // Admin
    add_action('wp_ajax_hck_load_older_messages', 'hck_ajax_load_older_messages');
    add_action('wp_ajax_hck_edit_internal_note', 'hck_ajax_edit_internal_note');
    add_action('wp_ajax_hck_delete_internal_note', 'hck_ajax_delete_internal_note');
    add_action('wp_ajax_hck_admin_reply',         'hck_ajax_admin_reply');
    add_action('wp_ajax_hck_admin_change_status', 'hck_ajax_admin_change_status');
    add_action('wp_ajax_hck_admin_change_agent',  'hck_ajax_admin_change_agent');
    add_action('wp_ajax_hck_admin_change_priority','hck_ajax_admin_change_priority');
    add_action('wp_ajax_hck_add_customer_note', 'hck_ajax_add_customer_note');
    add_action('wp_ajax_hck_generate_ticket_ai_summary', 'hck_ajax_generate_ticket_ai_summary');
    add_action('wp_ajax_hck_cleanup_orphan_attachments', 'hck_ajax_cleanup_orphan_attachments');
    add_action('wp_ajax_hck_save_settings',       'hck_ajax_save_settings');
    add_action('wp_ajax_hck_save_sla_policy', 'hck_ajax_save_sla_policy');
    add_action('wp_ajax_hck_save_agent_capacity', 'hck_ajax_save_agent_capacity');
    add_action('wp_ajax_hck_bulk_assign_tickets', 'hck_ajax_bulk_assign_tickets');
    add_action('wp_ajax_hck_create_ticket_on_behalf', 'hck_ajax_create_ticket_on_behalf');

    // Common
    add_action('wp_ajax_hck_upload_file', 'hck_ajax_upload_file');
}


// =============================================
// CLEAN UP ABANDONED PRE-UPLOADED ATTACHMENTS
// Only removes HCK uploads that were never linked to a ticket/message and are
// at least 24 hours old. Files referenced by any other row are never unlinked.
// =============================================
function hck_ajax_cleanup_orphan_attachments() {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Only a supervisor can clean up abandoned uploads.'),403);
    check_ajax_referer('hck_nonce','nonce');
    global $wpdb;

    $table = $wpdb->prefix . 'hck_ticket_attachments';
    $cutoff = wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
    $lease_cutoff = wp_date('Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS);
    $mode = sanitize_key(wp_unslash($_POST['mode'] ?? 'scan'));

    if ($mode !== 'cleanup') {
        $wpdb->last_error = '';
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE message_id=0 AND created_at < %s
               AND (cleanup_status='ready'
                 OR (cleanup_status='deleting' AND (cleanup_started_at IS NULL OR cleanup_started_at < %s)))",
            $cutoff,
            $lease_cutoff
        ));
        if (!empty($wpdb->last_error)) {
            wp_send_json_error(array('message'=>'Abandoned attachment records could not be scanned.'),503);
        }
        wp_send_json_success(array(
            'count' => $count,
            'message' => $count . ' abandoned upload(s) older than 24 hours are eligible for cleanup.'
        ));
    }

    $result = hck_cleanup_orphan_attachment_batch(500, $cutoff);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message'=>$result->get_error_message()),503);
    }

    if (!empty($result['remaining']) && !wp_next_scheduled('hck_attachment_cleanup_batch')) {
        wp_schedule_single_event(time() + 60, 'hck_attachment_cleanup_batch');
    }

    wp_send_json_success(array(
        'deleted' => (int) $result['deleted'],
        'files_deleted' => (int) $result['files_deleted'],
        'failed' => (int) $result['failed'],
        'remaining' => (int) $result['remaining'],
        'message' => 'Removed ' . (int) $result['deleted'] . ' abandoned upload record(s) and ' . (int) $result['files_deleted'] . ' file(s). ' . (int) $result['remaining'] . ' older record(s) remain for retry.'
    ));
}


// CREATE TICKET (customer)
// =============================================
function hck_ajax_create_ticket() {
    if (!is_user_logged_in()) wp_send_json_error(array('message' => 'Please log in'));
    check_ajax_referer('hck_nonce', 'nonce');

    $user_id  = get_current_user_id();
    $subject  = sanitize_text_field(wp_unslash($_POST['subject'] ?? ''));
    $category = sanitize_title(wp_unslash($_POST['category'] ?? ''));
    $priority = sanitize_key(wp_unslash($_POST['priority'] ?? 'normal'));
    $message  = wp_kses_post(wp_unslash($_POST['message'] ?? ''));

    if (mb_strlen($subject) < 5)   wp_send_json_error(array('message' => 'Subject too short'));
    if (mb_strlen($subject) > 200) wp_send_json_error(array('message' => 'Subject too long (200 characters max)'));
    if (mb_strlen(trim(wp_strip_all_tags($message))) < 10) wp_send_json_error(array('message' => 'Message too short'));

    $allowed_categories = hck_get_ticket_categories();
    if (!isset($allowed_categories[$category])) {
        wp_send_json_error(array('message' => 'Please choose a valid category'));
    }
    if (!in_array($priority, hck_valid_priorities(), true)) $priority = 'normal';

    // Related orders: keep only orders that belong to this customer
    $orders_in = json_decode(wp_unslash($_POST['orders'] ?? '[]'), true);
    $orders    = hck_filter_user_orders(is_array($orders_in) ? $orders_in : array(), $user_id);

    // The client keeps this key stable for one create-ticket intent across
    // retries/reloads. Older cached clients without a key remain compatible,
    // but new clients always send a UUID.
    $client_request_id = isset($_POST['client_request_id'])
        ? strtolower(sanitize_text_field(wp_unslash($_POST['client_request_id'])))
        : '';
    if ($client_request_id === '') $client_request_id = wp_generate_uuid4();
    if (!preg_match('/^[a-f0-9-]{16,80}$/D', $client_request_id)) {
        wp_send_json_error(array('message' => 'The ticket request could not be verified. Refresh the form and try again.'), 400);
    }
    $create_request_key = hash_hmac('sha256', $user_id . ':' . $client_request_id, wp_salt('auth'));
    // Fingerprint the ticket intent fields. File IDs are deliberately omitted:
    // a replay after a lost response may have re-uploaded the same files under
    // new temporary IDs, but it must still resolve to the original ticket.
    $create_request_fingerprint = hash('sha256', wp_json_encode(array(
        'subject' => $subject,
        'category' => $category,
        'priority' => $priority,
        'message' => $message,
        'orders' => $orders,
    )));

    global $wpdb;
    $tickets_table = $wpdb->prefix . 'hck_tickets';
    $messages_table = $wpdb->prefix . 'hck_ticket_messages';
    $attachments_table = $wpdb->prefix . 'hck_ticket_attachments';
    $logs_table = $wpdb->prefix . 'hck_ticket_logs';
    $create_requests_table = $wpdb->prefix . 'hck_ticket_create_requests';

    $row = array(
        'user_id'        => $user_id,
        'subject'        => $subject,
        'category'       => $category,
        'priority'       => $priority,
        'status'         => 'open',
        'related_orders' => wp_json_encode($orders),
        'created_at'     => current_time('mysql'),
        'updated_at'     => current_time('mysql'),
    );
    if (hck_column_exists($tickets_table, 'customer_id')) {
        $row['customer_id'] = $user_id;
    }

    // Ticket, first message, attachment links, mirrors and notification intents
    // must commit together. The notification table check also prevents dbDelta
    // from running inside the ticket transaction.
    $transaction_tables = array($tickets_table,$messages_table,$attachments_table,$logs_table,$create_requests_table);

    // Cloudflare mirroring remains additive to MySQL, but when enabled its
    // durable outbox must participate in this creation transaction too.
    if (function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled()) {
        if (function_exists('hck_cf_live_install')) hck_cf_live_install();
        if (!function_exists('hck_cf_live_outbox_table')) {
            wp_send_json_error(array('message'=>'Ticket creation is temporarily unavailable because Cloudflare mirror storage cannot be verified.'),503);
        }
        $transaction_tables[] = hck_cf_live_outbox_table();
    }

    $ticket_notification_tables = hck_notification_transaction_tables($transaction_tables);
    if ($ticket_notification_tables === false) {
        wp_send_json_error(array('message' => 'Ticket creation is temporarily unavailable because notification storage is not transaction-ready.'), 503);
    }
    foreach ($ticket_notification_tables as $transaction_table) {
        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
        if (!$table_status || strtolower((string)($table_status->Engine ?? '')) !== 'innodb') {
            error_log('[HCK Ticket Create] Transaction blocked because '.$transaction_table.' is missing or not InnoDB.');
            wp_send_json_error(array('message'=>'Ticket creation is temporarily unavailable because ticket, transcript, attachment, audit or outbox storage is not transaction-ready.'),503);
        }
    }
    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message' => 'The ticket could not be started. Please retry.'), 503);
    }

    // Reserve the request key inside the same transaction as the ticket.
    // InnoDB's unique index serializes concurrent replays: a second request
    // waits for the first transaction, then either sees its completed row or
    // proceeds after the first transaction rolls back.
    $request_reserved = $wpdb->insert($create_requests_table, array(
        'user_id' => $user_id,
        'request_key' => $create_request_key,
        'request_fingerprint' => $create_request_fingerprint,
        'ticket_id' => 0,
        'created_at' => current_time('mysql'),
    ), array('%d','%s','%s','%d','%s'));
    if (!$request_reserved) {
        $request_insert_error = (string) $wpdb->last_error;
        $wpdb->query('ROLLBACK');
        if (stripos($request_insert_error, 'duplicate') !== false) {
            $existing_request = $wpdb->get_row($wpdb->prepare(
                "SELECT request_fingerprint,ticket_id FROM {$create_requests_table} WHERE user_id=%d AND request_key=%s LIMIT 1",
                $user_id,
                $create_request_key
            ));
            if ($existing_request) {
                if (!hash_equals((string) $existing_request->request_fingerprint, $create_request_fingerprint)) {
                    wp_send_json_error(array('message' => 'This ticket submission key was already used for different ticket details. Check your ticket list before starting a new request.'), 409);
                }
                $existing_ticket_id = absint($existing_request->ticket_id);
                if ($existing_ticket_id > 0) {
                    wp_send_json_success(array(
                        'message' => 'This ticket was already created.',
                        'ticket_id' => $existing_ticket_id,
                        'redirect' => hck_customer_url('view/' . $existing_ticket_id . '/'),
                        'already_created' => true,
                    ));
                }
                wp_send_json_error(array('message' => 'This ticket submission is still being finalized. Refresh your ticket list before trying again.'), 409);
            }
        }
        error_log('[HCK Ticket Create] Could not reserve idempotency key: ' . $request_insert_error);
        wp_send_json_error(array('message' => 'Ticket creation is temporarily unavailable. Your request was not repeated; please refresh your ticket list before retrying.'), 503);
    }

    // Count only a new request key against the account creation limit. Replays
    // of a completed key are returned above without consuming another slot.
    $create_rate_key = 'hck_ticket_create_rate_' . substr(
        hash_hmac('sha256', (string) $user_id, wp_salt('auth')),
        0,
        40
    );
    $create_rate_count = (int) get_transient($create_rate_key);
    if ($create_rate_count >= 10) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message' => 'You have created several tickets recently. Please wait a few minutes before creating another.'), 429);
    }
    set_transient($create_rate_key, $create_rate_count + 1, 10 * MINUTE_IN_SECONDS);

    // Insert, retrying if two customers grab the same ticket number at once.
    $result = false;
    for ($try = 0; $try < 5 && !$result; $try++) {
        $seq = 0;
        $year = 0;
        $row['ticket_number'] = hck_generate_ticket_number('tc', $seq, $year);
        $row['ticket_type'] = 'tc';
        $row['ticket_sequence'] = $seq;
        $result = $wpdb->insert($tickets_table, $row);
        if (!$result && stripos((string) $wpdb->last_error, 'duplicate') === false) break;
    }
    if (!$result) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message' => 'Could not create the ticket. Please try again.'), 500);
    }

    $ticket_id = (int) $wpdb->insert_id;
    if ($ticket_id <= 0) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message' => 'The ticket number could not be confirmed. Please retry.'), 500);
    }
    $request_linked = $wpdb->update(
        $create_requests_table,
        array('ticket_id' => $ticket_id),
        array('user_id' => $user_id, 'request_key' => $create_request_key, 'ticket_id' => 0),
        array('%d'),
        array('%d','%s','%d')
    );
    if ($request_linked !== 1) {
        $wpdb->query('ROLLBACK');
        error_log('[HCK Ticket Create] Could not link idempotency key to ticket ' . $ticket_id . '.');
        wp_send_json_error(array('message' => 'The ticket request could not be linked safely. Please retry.'), 500);
    }
    if (function_exists('hck_sla_initialize_ticket')) {
        hck_sla_initialize_ticket($ticket_id);
    }

    // First message must exist before any file or outbox row is linked.
    $message_inserted = $wpdb->insert($messages_table, array(
        'ticket_id'  => $ticket_id,
        'user_id'    => $user_id,
        'message'    => $message,
        'is_admin'   => 0,
        'created_at' => current_time('mysql'),
    ));
    $message_id = $message_inserted ? (int) $wpdb->insert_id : 0;
    if (!$message_inserted || $message_id <= 0) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message' => 'The first ticket message could not be saved. Please retry.'), 500);
    }

    // Strict mode prevents invalid, foreign or missing staged/direct files
    // from being silently ignored while the ticket is reported as created.
    $new_upload_paths = array();
    $attachments_saved = hck_attach_uploads($ticket_id, $message_id, $user_id, true, true, $new_upload_paths);
    if (is_wp_error($attachments_saved)) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) {
            hck_cleanup_failed_agent_upload_file($new_upload_path);
        }
        $error_data = $attachments_saved->get_error_data();
        $http_status = is_array($error_data) && !empty($error_data['status']) ? absint($error_data['status']) : 400;
        wp_send_json_error(array('message' => $attachments_saved->get_error_message()), $http_status);
    }

    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket', $ticket_id);
        hck_cf_live_enqueue_record('hck_message', $message_id);
    }

    // Required notification intents are part of the ticket transaction. In
    // deferred mode, eligible outbox failures must abort creation; disabled
    // email or a missing recipient is treated as an intentional skip.
    $customer_notice = function_exists('hck_notify_new_ticket_customer')
        ? hck_notify_new_ticket_customer($ticket_id, true)
        : true;
    $admin_notice = function_exists('hck_notify_new_ticket_admin')
        ? hck_notify_new_ticket_admin($ticket_id, true)
        : true;
    if (is_wp_error($customer_notice) || is_wp_error($admin_notice)) {
        $notification_error = is_wp_error($customer_notice) ? $customer_notice : $admin_notice;
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) {
            hck_cleanup_failed_agent_upload_file($new_upload_path);
        }
        error_log('[HCK Ticket Create] Notification intent failed: ' . $notification_error->get_error_message());
        wp_send_json_error(array('message' => 'Ticket notifications could not be saved. No ticket was created. Please retry.'), 503);
    }

    // Creation audit belongs to the same MySQL transaction as the ticket,
    // opening message, attachments and eligible notification intents.
    $log_saved = $wpdb->insert($logs_table,array(
        'ticket_id'=>$ticket_id,
        'user_id'=>$user_id,
        'action'=>'created',
        'details'=>'Ticket created',
        'created_at'=>current_time('mysql'),
    ),array('%d','%d','%s','%s','%s'));
    $log_id = $log_saved === 1 ? (int)$wpdb->insert_id : 0;
    if (!$log_saved || $log_id <= 0) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) {
            hck_cleanup_failed_agent_upload_file($new_upload_path);
        }
        wp_send_json_error(array('message'=>'The ticket creation audit entry could not be saved. No ticket was created.'),500);
    }

    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error='';
        $verified_ticket=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$tickets_table} WHERE id=%d",$ticket_id));
        $ticket_error=(string)$wpdb->last_error;
        $wpdb->last_error='';
        $verified_message=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$messages_table} WHERE id=%d AND ticket_id=%d",$message_id,$ticket_id));
        $message_error=(string)$wpdb->last_error;
        $wpdb->last_error='';
        $verified_log=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$logs_table} WHERE id=%d AND ticket_id=%d AND action='created'",$log_id,$ticket_id));
        $log_error=(string)$wpdb->last_error;
        $wpdb->last_error='';
        $attachment_probe=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$attachments_table} WHERE ticket_id=%d AND message_id=%d",$ticket_id,$message_id));
        $attachment_error=(string)$wpdb->last_error;
        $verified_request=$wpdb->get_row($wpdb->prepare(
            "SELECT ticket_id,request_fingerprint FROM {$create_requests_table} WHERE user_id=%d AND request_key=%s",
            $user_id,
            $create_request_key
        ));
        $request_error=(string)$wpdb->last_error;

        $all_committed=$ticket_error==='' && $message_error==='' && $log_error==='' && $attachment_error==='' && $request_error===''
            && (int)$verified_ticket===$ticket_id && (int)$verified_message===$message_id && (int)$verified_log===$log_id
            && $verified_request && (int)$verified_request->ticket_id===$ticket_id
            && hash_equals((string)$verified_request->request_fingerprint,$create_request_fingerprint);
        $all_absent=$ticket_error==='' && $message_error==='' && $log_error==='' && $attachment_error==='' && $request_error===''
            && !$verified_ticket && !$verified_message && !$verified_log && (int)$attachment_probe===0 && !$verified_request;
        if (!$all_committed) {
            if ($all_absent) {
                foreach ($new_upload_paths as $new_upload_path) {
                    hck_cleanup_failed_agent_upload_file($new_upload_path);
                }
                wp_send_json_error(array('message'=>'The ticket could not be committed. Please retry.'),500);
            }
            // The COMMIT outcome or a subset of durable markers is ambiguous.
            // Preserve upload objects until a later reconciliation can confirm
            // whether a committed attachment row references each object.
            error_log('[HCK Ticket Create] Ambiguous commit verification for ticket '.$ticket_id.'.');
            wp_send_json_error(array('message'=>'The database could not confirm whether the ticket, opening message and audit entry were committed. Refresh your ticket list before retrying.'),503);
        }
    }

    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_log',$log_id);
    }
    if (function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'new_customer_ticket');

    wp_send_json_success(array(
        'message'   => 'Ticket created',
        'ticket_id' => $ticket_id,
        'redirect'  => hck_customer_url('view/' . $ticket_id . '/'),
    ));
}

/**
 * Link files to a message: pre-uploaded temp files (only the user's own, still unattached)
 * and files sent directly with the form.
 */
if (!function_exists('hck_cleanup_failed_agent_upload_file')) {
    /**
     * Remove a just-uploaded object when its agent reply cannot be committed.
     * hck_handle_upload() returns either an R2 URI or a public uploads URL;
     * resolve local URLs only inside the protected HCK ticket directory.
     */
    function hck_cleanup_failed_agent_upload_file($stored_path) {
        $stored_path = (string) $stored_path;
        if ($stored_path === '') return;

        // A failed COMMIT response can be ambiguous. Never delete unless the
        // database successfully proves that no durable attachment row owns it.
        global $wpdb;
        $attachments_table = $wpdb->prefix . 'hck_ticket_attachments';
        $wpdb->last_error = '';
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($attachments_table)));
        if (!empty($wpdb->last_error) || $table_exists !== $attachments_table) {
            error_log('[HCK Attachments] Could not verify attachment table before failed-upload cleanup; storage object retained.');
            return;
        }

        $wpdb->last_error = '';
        $references = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$attachments_table} WHERE file_path=%s",
            $stored_path
        ));
        if (!empty($wpdb->last_error) || !is_numeric($references)) {
            error_log('[HCK Attachments] Could not verify attachment references before failed-upload cleanup; storage object retained.');
            return;
        }
        if ((int) $references > 0) return;

        if (strpos($stored_path, 'r2://') === 0) {
            if (!function_exists('hck_r2_delete_staged_object')) {
                error_log('[HCK Attachments] Safe R2 staged-delete helper is unavailable; object retained.');
                return;
            }
            $deleted = hck_r2_delete_staged_object(substr($stored_path, 5));
            if (is_wp_error($deleted)) {
                error_log('[HCK Attachments] Could not safely remove rolled-back R2 upload: ' . $deleted->get_error_message());
            }
            return;
        }

        $candidate = $stored_path;
        if (!is_file($candidate)) {
            $url_path = wp_parse_url($stored_path, PHP_URL_PATH);
            $filename = sanitize_file_name(basename((string) ($url_path ?: $stored_path)));
            if ($filename === '') return;
            $uploads = wp_upload_dir();
            if (!empty($uploads['error']) || empty($uploads['basedir'])) return;
            $candidate = trailingslashit($uploads['basedir']) . 'hck-tickets/' . $filename;
        }
        $upload_dir = wp_upload_dir();
        if (!empty($upload_dir['error']) || empty($upload_dir['basedir'])) return;
        $base = realpath(trailingslashit($upload_dir['basedir']) . 'hck-tickets');
        // A symlink could resolve to another attachment inside the same
        // private directory; never follow it during rollback deletion.
        if (!$base || is_link($candidate)) return;
        $real = realpath($candidate);
        if ($real && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real) && !@unlink($real)) {
            error_log('[HCK Attachments] Could not remove rolled-back local upload: ' . basename($real));
        }
    }
}

function hck_attach_uploads($ticket_id, $message_id, $user_id, $is_new_ticket = false, $strict = false, &$rollback_paths = null) {
    global $wpdb;
    if (!is_array($rollback_paths)) $rollback_paths = array();
    $upload_failure = function($message, $status = 400) use ($strict) {
        // The caller owns the surrounding ticket/reply transaction. Do not
        // delete rows or physical files here: the caller must roll back first,
        // then run reference-aware storage cleanup against the final DB state.
        return $strict ? new WP_Error('hck_agent_attachment_upload_failed',(string)$message,array('status'=>(int)$status)) : false;
    };

    $ticket_id = (int) $ticket_id;
    $message_id = (int) $message_id;
    $user_id = (int) $user_id;
    $att_table = $wpdb->prefix . 'hck_ticket_attachments';

    // When live mirroring is enabled, attachment rows and their durable D1
    // outbox snapshots must commit together. A failed enqueue aborts the
    // caller's ticket/reply transaction; MySQL-only installs remain unchanged.
    $enqueue_attachment = function($attachment_id) {
        if (!function_exists('hck_cf_live_is_enabled') || !hck_cf_live_is_enabled()) return true;
        if (!function_exists('hck_cf_live_enqueue_record')) {
            if (function_exists('hck_cf_live_disable_reads_after_enqueue_failure')) {
                hck_cf_live_disable_reads_after_enqueue_failure('hck_attachment',(int)$attachment_id,'Attachment mirror enqueue helper is unavailable');
            }
            return false;
        }
        return hck_cf_live_enqueue_record('hck_attachment',(int)$attachment_id) !== false;
    };

    // Link only uploads belonging to this uploader and the correct
    // upload context. In strict mode every submitted attachment ID must be
    // claimed successfully; silently skipping an invalid ID would create a
    // message that appears to have sent without its selected file.
    $uploaded_ids_value = isset($_POST['uploaded_file_ids']) ? wp_unslash($_POST['uploaded_file_ids']) : '';
    if (!is_string($uploaded_ids_value)) {
        if ($strict) return $upload_failure('The selected attachments could not be verified. Please select the files again.');
        $uploaded_ids_raw = '';
    } else {
        $uploaded_ids_raw = trim($uploaded_ids_value);
    }
    if ($uploaded_ids_raw !== '') {
        $ids = json_decode($uploaded_ids_raw, true);
        if (!is_array($ids) || !array_is_list($ids)) {
            if ($strict) return $upload_failure('The selected attachments could not be verified. Please select the files again.');
        } else {
            $normalized_ids = array();
            foreach ($ids as $raw_id) {
                if (!is_scalar($raw_id) || absint($raw_id) <= 0) {
                    if ($strict) return $upload_failure('One or more selected attachments are invalid. Please select the files again.');
                    continue;
                }
                $normalized_ids[] = absint($raw_id);
            }
            foreach (array_values(array_unique($normalized_ids)) as $att_id) {
                $attached = false;
                if ($is_new_ticket && $user_id > 0) {
                    // New ticket: claim only this user's unattached upload.
                    $attached = $wpdb->query($wpdb->prepare(
                        "UPDATE {$att_table}
                         SET ticket_id = %d, message_id = %d
                         WHERE id = %d
                           AND uploaded_by = %d
                           AND ticket_id = 0
                           AND message_id = 0
                           AND cleanup_status = 'ready'",
                        $ticket_id, $message_id, $att_id, $user_id
                    ));
                } elseif (!$is_new_ticket && $ticket_id > 0) {
                    // Existing ticket: upload was already bound to this ticket.
                    $attached = $wpdb->query($wpdb->prepare(
                        "UPDATE {$att_table}
                         SET message_id = %d
                         WHERE id = %d
                           AND uploaded_by = %d
                           AND ticket_id = %d
                           AND message_id = 0
                           AND cleanup_status = 'ready'",
                        $message_id, $att_id, $user_id, $ticket_id
                    ));
                }

                if ($attached === 1) {
                    if (!$enqueue_attachment($att_id)) {
                        return $upload_failure('The attachment could not be queued for ticket synchronisation. Please retry.',503);
                    }
                } elseif ($strict) {
                    return $upload_failure('One or more selected attachments could not be linked to this ticket. Please select the files again.');
                }
            }
        }
    }

    // Direct uploads are stored against the already-created ticket/message.
    if (!empty($_FILES['attachments']['name'][0])) {
        $files = $_FILES['attachments'];
        $file_count = is_array($files['name'] ?? null) ? count($files['name']) : 0;

        for ($i = 0; $i < $file_count; $i++) {
            $error_code = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error_code === UPLOAD_ERR_NO_FILE) continue;
            if ($error_code !== UPLOAD_ERR_OK) {
                $labels = array(
                    UPLOAD_ERR_INI_SIZE => 'The image or file exceeds the server upload_max_filesize limit.',
                    UPLOAD_ERR_FORM_SIZE => 'The image or file exceeds the form upload limit.',
                    UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please select the file again.',
                    UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary folder is missing.',
                    UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file. Check free disk space and folder permissions.',
                    UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.'
                );
                $failure = $labels[$error_code] ?? 'The attachment upload failed. Please retry.';
                if ($strict) return $upload_failure($failure);
                continue;
            }

            $up = hck_handle_upload(array(
                'name'     => $files['name'][$i],
                'type'     => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            ));

            if (is_wp_error($up) || !is_array($up) || isset($up['error'])) {
                $failure = is_wp_error($up) ? $up->get_error_message() : (string)($up['error'] ?? 'The file type or size is not permitted.');
                $failure_status = is_array($up) && !empty($up['status']) ? absint($up['status']) : 400;
                if ($strict) return $upload_failure($failure, $failure_status);
                continue;
            }
            if (!empty($up['file_path'])) {
                $rollback_paths[] = (string)$up['file_path'];
            }
            $inserted = $wpdb->insert($att_table, array(
                    'ticket_id'   => $ticket_id,
                    'message_id'  => $message_id,
                    'filename'    => $up['filename'],
                    'file_path'   => $up['file_path'],
                    'file_size'   => $up['file_size'],
                    'file_type'   => $up['file_type'],
                    'uploaded_by' => $user_id,
                    'created_at'  => current_time('mysql'),
                ));
            if ($inserted) {
                if (!$enqueue_attachment((int)$wpdb->insert_id)) {
                    return $upload_failure('The attachment could not be queued for ticket synchronisation. Please retry.',503);
                }
            } else {
                $failure = 'The uploaded file could not be linked to this ticket. Please retry.';
                if ($strict) return $upload_failure($failure);
                if (!empty($up['file_path'])) hck_cleanup_failed_agent_upload_file($up['file_path']);
            }
        }
    }
    return true;
}


// =============================================
/**
 * Bounded incremental recovery for open HCK ticket transcripts. Realtime Ably is
 * the primary transport; this endpoint only returns rows newer than after_id.
 */
function hck_ajax_poll_new_messages() {
    global $wpdb;
    check_ajax_referer('hck_nonce', 'nonce');
    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $after_id = absint($_POST['after_id'] ?? 0);
    $client_message_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
    if ($client_message_id !== '' && !preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_message_id)) wp_send_json_error(array('message'=>'Invalid message reference.'),400);
    if (!$ticket_id) wp_send_json_error(array('message'=>'Invalid ticket.'),400);
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket || !empty($ticket->merged_into)) wp_send_json_error(array('message'=>'Ticket not found.'),404);
    $uid = (int)get_current_user_id();
    $is_staff = $uid > 0 && function_exists('hck_user_can_view_staff_ticket') && hck_user_can_view_staff_ticket($ticket,$uid);
    if ($is_staff) {
        if (!function_exists('hck_user_can_access_ticket') || !hck_user_can_access_ticket($ticket,$uid)) wp_send_json_error(array('message'=>'You cannot view this ticket.'),403);
        $source_hc_ticket_id = absint($_POST['source_hc_ticket_id'] ?? 0);
        if ($source_hc_ticket_id) {
            $source_table = $wpdb->prefix . 'hc_ai_escalations';
            $source = $wpdb->get_row($wpdb->prepare("SELECT id,user_id,visitor_email,assigned_agent_id,closed_by_agent_id,status FROM {$source_table} WHERE id=%d",$source_hc_ticket_id));
            if (!$source) wp_send_json_error(array('message'=>'The linked HelpCenter conversation is unavailable.'),404);
            $source_access = ((int)$source->assigned_agent_id === $uid)
                || ((string)$source->status === 'closed' && (int)$source->closed_by_agent_id === $uid)
                || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user($uid))
                || (current_user_can('hck_view_tickets') && !current_user_can('hc_agent_portal_access'))
                || current_user_can('manage_options') || current_user_can('manage_woocommerce');
            $links_table = $wpdb->prefix . 'hck_hc_links';
            $verified_link = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$links_table} WHERE hc_ticket_id=%d AND hck_ticket_id=%d LIMIT 1",
                $source_hc_ticket_id, $ticket_id
            ));
            if (!$source_access || !$verified_link) wp_send_json_error(array('message'=>'You cannot access this linked customer ticket.'),403);
        }
    } else {
        $owner_id = (int)hck_get_ticket_user_id($ticket);
        $guest_ticket_id = (!$uid && function_exists('hck_guest_session_ticket_id')) ? (int)hck_guest_session_ticket_id($ticket_id) : 0;
        if (!(($uid > 0 && $owner_id === $uid) || (!$uid && $guest_ticket_id === $ticket_id))) wp_send_json_error(array('message'=>'Please verify your ticket access.'),403);
    }
    // Bound transcript polling by the verified viewer and ticket. The public
    // customer UI polls every 1.8s only while realtime is disconnected; 120/min
    // leaves room for several tabs while limiting a single session's DB load.
    if ($uid > 0) {
        $poll_identity = 'user:' . $uid;
    } else {
        $guest_cookie_name = 'hck_guest_ticket_' . $ticket_id;
        $guest_token = !empty($_COOKIE[$guest_cookie_name])
            ? sanitize_text_field(wp_unslash($_COOKIE[$guest_cookie_name]))
            : (!empty($_COOKIE['hck_guest_ticket']) ? sanitize_text_field(wp_unslash($_COOKIE['hck_guest_ticket'])) : '');
        // The guest-session validator above has already verified this token
        // against the requested ticket. Hash it again before making a rate key.
        $poll_identity = 'guest:' . hash('sha256', $guest_token);
    }
    $poll_rate_key = 'hck_poll_rate_' . substr(
        hash_hmac('sha256', $ticket_id . '|' . $poll_identity, wp_salt('auth')),
        0,
        40
    );
    $poll_rate_count = (int) get_transient($poll_rate_key);
    if ($poll_rate_count >= 120) {
        wp_send_json_error(array('message'=>'Ticket refresh is temporarily rate-limited. Please wait a moment.'),429);
    }
    set_transient($poll_rate_key, $poll_rate_count + 1, MINUTE_IN_SECONDS);

    $table = $wpdb->prefix . 'hck_ticket_messages';
    $rows = null;
    if ($client_message_id !== '') {
        // Exact optimistic-echo reconciliation must not rely on after_id: a
        // concurrent participant's later event can already have advanced it.
        // Use MySQL as the authority for this targeted client identity.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,user_id,message,is_admin,is_internal,is_system,sender_name,sender_type,client_message_id,created_at
             FROM {$table} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
            $ticket_id,$client_message_id
        ));
        if (!empty($wpdb->last_error)) wp_send_json_error(array('message'=>'The saved message could not be checked safely.'),503);
    } else {
        if (function_exists('hck_cf_live_get_records') && get_option('hck_cf_live_reads_enabled', '0') === '1') {
            $cloudflare_rows = hck_cf_live_get_records('hck_message', (string)$ticket_id, array(
                'after_sort'=>$after_id,
                'limit'=>100,
                'exclude_internal'=>!$is_staff,
            ));
            if (!is_wp_error($cloudflare_rows)) $rows = $cloudflare_rows;
        }
        if (!is_array($rows)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id,user_id,message,is_admin,is_internal,is_system,sender_name,sender_type,client_message_id,created_at
                 FROM {$table} WHERE ticket_id=%d AND id>%d ORDER BY id ASC LIMIT 100",
                $ticket_id,$after_id
            ));
        }
    }
    $last_id = $after_id;
    foreach ((array)$rows as $row) $last_id = max($last_id,(int)$row->id);
    $attachments_by_message = function_exists('hck_get_attachments_for_messages') ? hck_get_attachments_for_messages(wp_list_pluck((array)$rows,'id')) : array();
    $messages = array();
    foreach ((array)$rows as $row) {
        if (!$is_staff && !empty($row->is_internal)) continue;
        $id = (int)$row->id;
        $sender_type = (string)($row->sender_type ?? '');
        $sender = $sender_type !== '' ? (in_array($sender_type,array('agent','staff','ai'),true) ? 'agent' : 'customer') : (!empty($row->is_admin) ? 'agent' : 'customer');
        $attachments = array();
        foreach ((array)($attachments_by_message[$id] ?? array()) as $att) {
            $url = function_exists('hck_attachment_url') ? hck_attachment_url($att) : '';
            if (!$url) continue;
            $attachments[] = array('url'=>esc_url_raw($url),'name'=>sanitize_text_field((string)($att->filename ?? 'Attachment')),'mime'=>sanitize_text_field(function_exists('hck_attachment_mime_type') ? hck_attachment_mime_type($att) : (string)($att->mime_type ?? $att->file_type ?? '')));
        }
        $messages[] = array('id'=>$id,'client_message_id'=>(string)($row->client_message_id ?? ''),'sender_type'=>$sender,'sender_name'=>sanitize_text_field((string)$row->sender_name),'content'=>wp_strip_all_tags((string)$row->message),'created_at'=>(string)$row->created_at,'is_internal'=>!empty($row->is_internal),'is_system'=>!empty($row->is_system),'attachments'=>$attachments);
    }
    wp_send_json_success(array('messages'=>$messages,'last_id'=>$last_id));
}


/**
 * Publish a public HCK message to Ably before its permanent database save.
 * This is a narrowly scoped fallback for browsers whose realtime client is
 * still connecting. It never writes a transcript row and never accepts notes.
 */
function hck_ajax_publish_realtime_message() {
    check_ajax_referer('hck_nonce', 'nonce');
    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $client_message_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
    $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
    if (!$ticket_id || !$message || trim($message) === '') wp_send_json_error(array('message'=>'Missing message data.'),400);
    if (!preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_message_id)) wp_send_json_error(array('message'=>'Invalid message reference.'),400);

    global $wpdb;
    if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
        || !method_exists('HC_Realtime','schedule_outbox_flush')
        || !function_exists('hck_publish_saved_message_realtime')) {
        wp_send_json_error(array('message'=>'The realtime delivery service is unavailable. Ticket polling will recover the saved reply.'),503);
    }
    $ticket_table=$wpdb->prefix.'hck_tickets';
    $message_table=$wpdb->prefix.'hck_ticket_messages';
    foreach (array($ticket_table,$message_table) as $table) {
        $wpdb->last_error='';
        $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table));
        if (!empty($wpdb->last_error)||!$status||strtolower((string)($status->Engine??''))!=='innodb') {
            wp_send_json_error(array('message'=>'The ticket and message tables are not transaction-ready. Ticket polling will recover the saved reply.'),503);
        }
    }
    if (!HC_Realtime::outbox_storage_ready()) {
        wp_send_json_error(array('message'=>'The realtime outbox is not transaction-ready. Ticket polling will recover the saved reply.'),503);
    }

    $uid=(int)get_current_user_id();
    $is_staff=$uid>0&&function_exists('hck_is_agent')&&hck_is_agent();
    if ($is_staff) hck_require_agent_queue_write_access('hck');
    if ($wpdb->query('START TRANSACTION')===false) {
        wp_send_json_error(array('message'=>'The realtime relay could not start safely. Ticket polling will recover the saved reply.'),503);
    }

    $wpdb->last_error='';
    $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The ticket could not be locked safely. Please retry.'),503);
    }
    if (!$ticket||!empty($ticket->merged_into)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Ticket not found.'),404);
    }

    if ($is_staff) {
        if (!function_exists('hck_user_can_handle_ticket')||!hck_user_can_handle_ticket($ticket,$uid)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the currently assigned agent can relay this saved reply.'),403);
        }
        $expected_sender='agent';
    } else {
        $owner_id=(int)hck_get_ticket_user_id($ticket);
        $guest_ticket_id=(!$uid&&function_exists('hck_guest_session_ticket_id'))?(int)hck_guest_session_ticket_id($ticket_id):0;
        $is_owner=($uid>0&&$owner_id===$uid)||(!$uid&&$guest_ticket_id===$ticket_id);
        if (!$is_owner) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Please verify your ticket access.'),403);
        }
        if (in_array((string)($ticket->status??''),array('closed','resolved'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is closed or resolved.'),409);
        }
        $expected_sender='customer';
    }

    $wpdb->last_error='';
    $stored=$wpdb->get_row($wpdb->prepare(
        "SELECT id,user_id,is_admin,is_internal,message,sender_type,client_message_id
         FROM {$message_table}
         WHERE ticket_id=%d AND client_message_id=%s
         LIMIT 1 FOR UPDATE",
        $ticket_id,$client_message_id
    ));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The saved message could not be checked safely. Please retry.'),503);
    }
    if (!$stored||!empty($stored->is_internal)
        ||trim(wp_strip_all_tags((string)$stored->message))!==trim(wp_strip_all_tags((string)$message))) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The message must be saved to this ticket before realtime delivery.'),409);
    }

    $stored_sender=strtolower(trim((string)($stored->sender_type??'')));
    $stored_sender=$stored_sender!==''?(in_array($stored_sender,array('agent','staff','ai'),true)?'agent':'customer'):(!empty($stored->is_admin)?'agent':'customer');
    if ($stored_sender!==$expected_sender
        || ($is_staff && (int)$stored->user_id!==$uid)
        || (!$is_staff && $uid>0 && (int)$stored->user_id!==$uid)
        || (!$is_staff && !$uid && (int)$stored->user_id!==0)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The saved reply does not belong to this ticket viewer.'),403);
    }

    // The row lock serializes the current ticket permission check against
    // reassignment/closure. Persist the delivery intent inside this same
    // transaction and launch the worker only after the commit.
    if (!hck_publish_saved_message_realtime($ticket_id,(int)$stored->id,false)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The saved message could not be queued for realtime delivery. Ticket polling will recover it.'),502);
    }

    $commit=$wpdb->query('COMMIT');
    if ($commit===false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error='';
        $channel='hck-'.$expected_sender.'-'.$ticket_id;
        $event_key=hash('sha256',$channel.'|hck.message|'.$ticket_id.'|'.(int)$stored->id);
        $queued_id=$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}hc_realtime_outbox WHERE event_key=%s",
            $event_key
        ));
        if (!empty($wpdb->last_error)||!$queued_id) {
            wp_send_json_error(array('message'=>'The realtime delivery intent could not be confirmed. Ticket polling will recover the saved reply.'),503);
        }
    }
    HC_Realtime::schedule_outbox_flush();
    wp_send_json_success(array('published'=>true,'message_id'=>(int)$stored->id,'client_message_id'=>$client_message_id));
}

// LOAD OLDER HCK TICKET MESSAGES (agent view)
// =============================================
/**
 * Recover legacy placeholder/empty transcript bodies from the original linked
 * HelpCenter row. HCK keeps source_message_id when converting a conversation,
 * so this is a read-only lookup against the exact linked source, never a
 * cross-customer search. It only runs for empty or known loading placeholders.
 */
function hck_resolve_imported_helpcenter_message_content($msg) {
    $stored = (string)($msg->message ?? '');
    $plain = trim(wp_strip_all_tags($stored));
    $is_placeholder = $plain === '' || preg_match('/^(?:loading message|loading\\.{1,3}|message loading(?:\\.{1,3})?)$/i', $plain);
    if (!$is_placeholder) return $stored;

    $hck_ticket_id = absint($msg->ticket_id ?? 0);
    $source = trim((string)($msg->source_message_id ?? ''));
    if (!$hck_ticket_id || $source === '') return $stored;

    global $wpdb;
    $links = $wpdb->prefix . 'hck_hc_links';
    $hc_id = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id=%d LIMIT 1",
        $hck_ticket_id
    ));
    if (!$hc_id) return $stored;

    $candidate = '';
    if (preg_match('/^ai:(\\d+)$/', $source, $match)) {
        $ai_table = $wpdb->prefix . 'hc_ai_messages';
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $candidate = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT ai_message.content
             FROM {$ai_table} ai_message
             INNER JOIN {$hc_table} hc_ticket ON hc_ticket.conversation_id=ai_message.conversation_id
             WHERE hc_ticket.id=%d AND ai_message.id=%d
             LIMIT 1",
            $hc_id, (int)$match[1]
        ));
    } elseif (preg_match('/^hcmsg:(\\d+)$/', $source, $match)) {
        $source_table = $wpdb->prefix . 'hc_ai_escalation_messages';
        $candidate = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT content FROM {$source_table} WHERE ticket_id=%d AND id=%d LIMIT 1",
            $hc_id, (int)$match[1]
        ));
    } elseif (preg_match('/^hcissue:(\\d+)$/', $source, $match) && (int)$match[1] === $hc_id) {
        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $candidate = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT issue FROM {$hc_table} WHERE id=%d LIMIT 1",
            $hc_id
        ));
    }

    $candidate_plain = trim(wp_strip_all_tags($candidate));
    if ($candidate_plain !== '' && !preg_match('/^(?:loading message|loading\\.{1,3}|message loading(?:\\.{1,3})?)$/i', $candidate_plain)) {
        return $candidate;
    }
    if ($plain === '') return '';
    return 'The original HelpCenter message could not be recovered from its linked source.';
}

/** Render one staff-side HCK transcript row in the shared WhatsApp-style layout. */
function hck_render_admin_message_markup($msg, $attachments = array()) {
    $id = (int)($msg->id ?? 0);
    $name = trim((string)($msg->sender_name ?? '')) ?: (function_exists('hck_get_user_display') ? hck_get_user_display((int)($msg->user_id ?? 0)) : 'Support');
    $is_system = !empty($msg->is_system); $is_internal = !empty($msg->is_internal); $is_admin = !empty($msg->is_admin);
    if ($is_system) return '<div class="hck-admin-system-msg"><span>'.esc_html((string)$msg->message).'</span></div>';
    if ($is_internal && $name === 'HelpCenter Handoff Brief') {
        return '<article class="hck-handoff-brief-card" data-hck-handoff-brief><div class="hck-handoff-brief-raw" hidden>'.esc_html((string)$msg->message).'</div><div class="hck-handoff-brief-rendered"><p>'.esc_html((string)$msg->message).'</p></div></article>';
    }
    $sender_type = strtolower(trim((string)($msg->sender_type ?? '')));
    $is_agent_message = $sender_type !== '' ? in_array($sender_type, array('agent','staff','ai'), true) : $is_admin;
    $is_deleted = !empty($msg->is_deleted);
    $class = $is_internal ? 'hck-admin-msg-internal' : ($is_agent_message ? 'hck-admin-msg-admin' : 'hck-admin-msg-customer');
    $uid = (int)($msg->user_id ?? 0); $current = get_current_user_id();
    $supervisor = function_exists('hck_is_supervisor_user') ? hck_is_supervisor_user($current) : current_user_can('manage_options');
    $can_edit = $is_internal && !$is_deleted && !$is_system && ($uid === $current || $supervisor)
        && !in_array($name,array('HelpCenter Handoff Brief','AI Ticket Summary'),true);
    $sender_key = strtolower(($is_internal?'internal':($is_agent_message?'agent':'customer')).':'.($uid ?: $name));
    $created = (string)($msg->created_at ?? '');
    $html = '<div class="hck-admin-msg '.$class.($is_deleted?' is-deleted':'').'" id="msg-'.$id.'" data-message-id="'.$id.'" data-client-message-id="'.esc_attr((string)($msg->client_message_id ?? '')).'" data-user-id="'.$uid.'" data-is-internal="'.($is_internal?'1':'0').'" data-sender-type="'.esc_attr($is_agent_message?'agent':($is_internal?'internal':'customer')).'" data-sender-key="'.esc_attr($sender_key).'" data-created-at="'.esc_attr($created).'" data-sender-name="'.esc_attr($name).'">';
    if ($is_deleted) {
        $actor = !empty($msg->deleted_by) ? get_userdata((int)$msg->deleted_by) : false;
        $actor_name = $actor ? ($actor->display_name ?: $actor->user_login) : 'support agent';
        $when = (string)($msg->deleted_at ?: $created);
        $html .= '<div class="hck-note-action-marker"><i class="fas fa-trash"></i><span>Private note deleted by '.esc_html($actor_name).' · '.esc_html($when).'</span></div></div>';
        return $html;
    }
    $first = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name,0,1)) : strtoupper(substr($name,0,1));
    $role = $is_internal ? 'Private note' : ($is_agent_message ? 'Agent' : 'Customer');
    $role_class = $is_internal ? 'hck-role-internal' : ($is_agent_message ? 'hck-role-admin' : 'hck-role-customer');
    $avatar_html = $is_agent_message ? '<i class="fas fa-headset"></i>' : esc_html($first ?: '?');
    $html .= '<div class="hck-admin-msg-avatar">'.$avatar_html.'</div><div class="hck-admin-msg-content">';
    $created_timestamp = $created !== '' ? strtotime($created) : false;
    $display_time = $created_timestamp !== false && function_exists('wp_date')
        ? wp_date('M j · g:i:s a', $created_timestamp)
        : ($created !== '' ? $created : 'Time unavailable');
    $html .= '<div class="hck-admin-msg-head"><strong>'.esc_html($name).'</strong><span class="hck-role '.$role_class.'">'.esc_html($role).'</span></div>';
    $message_body = hck_resolve_imported_helpcenter_message_content($msg);
    $html .= '<div class="hck-admin-msg-body"><div class="hck-msg-text">'.wp_kses_post($message_body).'</div>';
    if (!empty($attachments)) {
        if (function_exists('hck_render_message_attachments_markup')) {
            $html .= hck_render_message_attachments_markup($attachments);
        } else {
            $html .= '<div class="hck-admin-msg-files">';
            foreach ($attachments as $att) {
                $url = hck_attachment_url($att);
                $filename = (string)($att->filename ?? 'Attachment');
                $html .= '<a href="'.esc_url($url).'" target="_blank" rel="noopener" class="hck-file-link" download="'.esc_attr($filename).'"><i class="fas fa-paperclip"></i> <span>'.esc_html($filename).'</span></a>';
            }
            $html .= '</div>';
        }
    }
    $html .= '<span class="hck-msg-time" data-time="'.esc_attr($created).'" title="'.esc_attr($created).'" aria-label="'.esc_attr('Sent '.$display_time).'">'.esc_html($display_time).'</span></div>';
    if ($is_internal && !empty($msg->edited_at)) {
        $editor = !empty($msg->edited_by) ? get_userdata((int)$msg->edited_by) : false;
        $editor_name = $editor ? ($editor->display_name ?: $editor->user_login) : 'support agent';
        $html .= '<div class="hck-note-edited"><i class="fas fa-pen"></i> Edited by '.esc_html($editor_name).' · '.esc_html((string)$msg->edited_at).'</div>';
    }
    if ($can_edit) $html .= '<div class="hck-note-actions"><button type="button" data-hck-edit-note="'.$id.'" title="Edit private note"><i class="fas fa-pen"></i> Edit</button><button type="button" data-hck-delete-note="'.$id.'" title="Delete private note"><i class="fas fa-trash"></i> Delete</button></div>';
    $html .= '</div></div>';
    return $html;
}

function hck_ajax_load_older_messages() {
    $viewer_id=(int)get_current_user_id();
    check_ajax_referer('hck_nonce', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $before_id = absint($_POST['before_id'] ?? 0);
    if (!$ticket_id || !$before_id) wp_send_json_error(array('message' => 'Invalid conversation cursor.'), 400);

    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket || !function_exists('hck_user_can_view_staff_ticket') || !hck_user_can_view_staff_ticket($ticket,$viewer_id)) {
        wp_send_json_error(array('message' => 'You cannot view this staff transcript.'), 403);
    }

    $page = hck_get_messages_page($ticket_id, true, $before_id, 50);
    $messages = $page['messages'];
    $attachments = function_exists('hck_get_attachments_for_messages')
        ? hck_get_attachments_for_messages(wp_list_pluck($messages, 'id')) : array();

    $html = '';
    foreach ($messages as $msg) {
        $atts = $attachments[(int) $msg->id] ?? array();
        $html .= hck_render_admin_message_markup($msg, $atts);
    }
    wp_send_json_success(array(
        'html' => $html,
        'has_more' => !empty($page['has_more']),
        'next_before_id' => (int) $page['next_before_id'],
        'loaded' => count($messages),
    ));
}

// =============================================
// SEND REPLY (customer + admin)
// =============================================
/**
 * Publish a saved, public HCK message only when the browser's direct Ably publish
 * was not acknowledged. Internal notes are never eligible for this channel.
 */
function hck_publish_saved_message_realtime($ticket_id, $message_id, $schedule_flush = true) {
    if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime', 'publish_hck_message')) return false;
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT id,ticket_id,user_id,is_admin,message,is_internal,sender_name,sender_type,client_message_id,created_at FROM {$wpdb->prefix}hck_ticket_messages WHERE id=%d AND ticket_id=%d",
        absint($message_id), absint($ticket_id)
    ));
    if (!$row || !empty($row->is_internal)) return false;
    $attachments = array();
    if (function_exists('hck_get_attachments') && function_exists('hck_attachment_url')) {
        foreach ((array) hck_get_attachments((int)$row->id) as $att) {
            $url = hck_attachment_url($att);
            if (!$url) continue;
            $attachments[] = array(
                'url' => esc_url_raw($url),
                'name' => sanitize_text_field((string)($att->filename ?? 'Attachment')),
                'mime' => sanitize_text_field(function_exists('hck_attachment_mime_type') ? hck_attachment_mime_type($att) : (string)($att->mime_type ?? $att->file_type ?? '')),
            );
        }
    }
    $stored_sender = strtolower(trim((string)($row->sender_type ?? '')));
    $sender_type = $stored_sender !== '' ? (in_array($stored_sender, array('agent','staff','ai'), true) ? 'agent' : 'customer') : (!empty($row->is_admin) ? 'agent' : 'customer');
    $payload = array(
        'ticket_id' => (int)$row->ticket_id,
        'message' => array(
            'id' => (int)$row->id,
            'client_message_id' => (string)($row->client_message_id ?? ''),
            'sender_type' => $sender_type,
            'user_id' => (int)($row->user_id ?? 0),
            'sender_name' => sanitize_text_field((string)$row->sender_name),
            'content' => wp_strip_all_tags((string)$row->message),
            'created_at' => (string)$row->created_at,
            'attachments' => $attachments,
        ),
    );
    return HC_Realtime::publish_hck_message((int)$row->ticket_id, $sender_type, $payload, (bool)$schedule_flush);
}

function hck_internal_note_authorized($ticket, $message) {
    $uid = get_current_user_id();
    if (!$uid || !$ticket || !empty($ticket->merged_into) || !$message || empty($message->is_internal) || !empty($message->is_system) || !empty($message->is_deleted)) return false;
    // General access includes customer ownership. Private-note controls need
    // a current ticket-specific staff grant, not merely ownership of the ticket.
    if (!function_exists('hck_user_can_view_staff_ticket')
        || !hck_user_can_view_staff_ticket($ticket,$uid)) return false;
    $name = (string)($message->sender_name ?? '');
    if (in_array($name,array('HelpCenter Handoff Brief','AI Ticket Summary'),true)) return false;
    $supervisor = function_exists('hck_is_supervisor_user') ? hck_is_supervisor_user($uid) : current_user_can('manage_options');
    return ((int)$message->user_id === $uid) || $supervisor;
}

function hck_ajax_mutate_internal_note($operation, $message = '') {
    global $wpdb;
    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $message_id = absint($_POST['message_id'] ?? 0);
    $uid = get_current_user_id();
    if (function_exists('hck_is_agent') && hck_is_agent()) hck_require_agent_queue_write_access('hck');
    if (!$ticket_id || !$message_id || !in_array($operation,array('edit','delete'),true)) {
        wp_send_json_error(array('message'=>'Invalid private note request.'),400);
    }
    if ($operation === 'edit' && ($message === '' || mb_strlen(wp_strip_all_tags($message)) > 5000)) {
        wp_send_json_error(array('message'=>'Enter a private note up to 5,000 characters.'),400);
    }

    $tickets = $wpdb->prefix.'hck_tickets';
    $messages = $wpdb->prefix.'hck_ticket_messages';
    $logs = $wpdb->prefix.'hck_ticket_logs';
    $realtime_outbox = $wpdb->prefix.'hc_realtime_outbox';
    if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
        || !method_exists('HC_Realtime','publish_hck_note_event')
        || !method_exists('HC_Realtime','hck_note_event_key')
        || !HC_Realtime::outbox_storage_ready()) {
        wp_send_json_error(array('message'=>'Private-note changes are unavailable because staff realtime delivery is not transaction-ready. No change was made.'),503);
    }
    foreach (array($tickets,$messages,$logs,$realtime_outbox) as $transaction_table) {
        $wpdb->last_error = '';
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
        if (!empty($wpdb->last_error) || !$status || strtolower((string)($status->Engine ?? '')) !== 'innodb') {
            wp_send_json_error(array('message'=>'Private note changes are unavailable because ticket/audit storage is not transaction-ready. No change was made.'),503);
        }
    }

    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message'=>'A safe private note update could not be started. Please retry.'),503);
    }
    $wpdb->last_error = '';
    $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The ticket could not be locked safely. No private note was changed.'),503);
    }
    if (!$ticket) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Ticket not found.'),404);
    }
    if (!empty($ticket->merged_into)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Merged tickets are read-only.'),409);
    }
    $wpdb->last_error = '';
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$messages} WHERE id=%d AND ticket_id=%d FOR UPDATE",$message_id,$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The private note could not be locked safely.'),503);
    }
    if (!hck_internal_note_authorized($ticket,$row)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Only the note author or a supervisor with current ticket access can change this private note.'),403);
    }
    if ($operation === 'edit' && (string)$row->message === $message) {
        $wpdb->query('ROLLBACK');
        $user = wp_get_current_user();
        wp_send_json_success(array('message'=>'Private note unchanged.','message_id'=>$message_id,
            'message_text'=>$message,'edited_at'=>(string)($row->edited_at ?? ''),
            'edited_by_name'=>$user->display_name?:$user->user_login));
    }

    $now = current_time('mysql');
    if ($operation === 'edit') {
        $updated = $wpdb->update($messages,array('message'=>$message,'edited_at'=>$now,'edited_by'=>$uid),array('id'=>$message_id,'ticket_id'=>$ticket_id),array('%s','%s','%d'),array('%d','%d'));
        $action = 'internal_note_edited';
        $details = 'Private note #'.$message_id.' edited.';
    } else {
        $updated = $wpdb->update($messages,array('message'=>'','is_deleted'=>1,'deleted_at'=>$now,'deleted_by'=>$uid),array('id'=>$message_id,'ticket_id'=>$ticket_id),array('%s','%d','%s','%d'),array('%d','%d'));
        $action = 'internal_note_deleted';
        $details = 'Private note #'.$message_id.' deleted.';
    }
    if ($updated === false || $updated === 0) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The private note could not be changed. Please refresh and retry.'),500);
    }
    $logged = $wpdb->insert($logs,array(
        'ticket_id'=>$ticket_id,'user_id'=>$uid,'action'=>$action,'details'=>$details,'created_at'=>$now
    ),array('%d','%d','%s','%s','%s'));
    if (!$logged) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The private note audit entry could not be saved. No change was committed.'),500);
    }
    $log_id = (int)$wpdb->insert_id;
    $note_operation = $operation === 'edit' ? 'edited' : 'deleted';
    if (!HC_Realtime::publish_hck_note_event($ticket_id,$message_id,$note_operation,$log_id,$uid,false)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The private-note change could not be queued for staff synchronization. No change was committed.'),503);
    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        if ($operation === 'edit') {
            $persisted = $wpdb->get_row($wpdb->prepare("SELECT message,edited_by,edited_at FROM {$messages} WHERE id=%d AND ticket_id=%d",$message_id,$ticket_id));
            $confirmed = $persisted && (string)$persisted->message === $message
                && (int)$persisted->edited_by === $uid && (string)$persisted->edited_at === $now;
        } else {
            $persisted = $wpdb->get_row($wpdb->prepare("SELECT is_deleted,deleted_by,deleted_at FROM {$messages} WHERE id=%d AND ticket_id=%d",$message_id,$ticket_id));
            $confirmed = $persisted && (int)$persisted->is_deleted === 1
                && (int)$persisted->deleted_by === $uid && (string)$persisted->deleted_at === $now;
        }
        $ticket_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $audit_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$logs} WHERE id=%d AND ticket_id=%d AND action=%s",$log_id,$ticket_id,$action));
        $audit_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $event_key = HC_Realtime::hck_note_event_key($ticket_id,$log_id);
        $event_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$realtime_outbox} WHERE event_key=%s",$event_key));
        $event_error = (string)$wpdb->last_error;
        if ($ticket_error !== '' || $audit_error !== '' || $event_error !== '' || !$confirmed
            || (int)$audit_id !== $log_id || (int)$event_id <= 0) {
            wp_send_json_error(array('message'=>'The database could not confirm whether the private note change and staff sync event completed. Refresh before retrying.'),503);
        }
    }

    HC_Realtime::schedule_outbox_flush();
    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_message',$message_id);
        if ($log_id) hck_cf_live_enqueue_record('hck_log',$log_id);
    }
    $user = wp_get_current_user();
    if ($operation === 'edit') {
        wp_send_json_success(array('message'=>'Private note updated.','message_id'=>$message_id,'message_text'=>$message,'edited_at'=>$now,'edited_by_name'=>$user->display_name?:$user->user_login));
    }
    wp_send_json_success(array('message'=>'Private note deleted.','message_id'=>$message_id,'deleted_at'=>$now,'deleted_by_name'=>$user->display_name?:$user->user_login));
}

function hck_ajax_edit_internal_note() {
    check_ajax_referer('hck_nonce','nonce');
    if (!function_exists('hck_is_agent') || !hck_is_agent()) wp_send_json_error(array('message'=>'Agent permission required.'),403);
    $message = trim(wp_kses_post(wp_unslash($_POST['message'] ?? '')));
    hck_ajax_mutate_internal_note('edit',$message);
}

function hck_ajax_delete_internal_note() {
    check_ajax_referer('hck_nonce','nonce');
    if (!function_exists('hck_is_agent') || !hck_is_agent()) wp_send_json_error(array('message'=>'Agent permission required.'),403);
    hck_ajax_mutate_internal_note('delete','');
}


function hck_ajax_send_reply() {
    check_ajax_referer('hck_nonce', 'nonce');

    $user_id   = (int) get_current_user_id();
    $ticket_id = intval($_POST['ticket_id'] ?? 0);
    $message   = wp_kses_post(wp_unslash($_POST['message'] ?? ''));
    $internal  = !empty($_POST['internal']) ? 1 : 0;
    $client_message_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
    $realtime_delivered = !empty($_POST['realtime_delivered']);
    $realtime_attempted = !empty($_POST['realtime_attempted']);
    if ($client_message_id !== '' && !preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_message_id)) wp_send_json_error(array('message'=>'Invalid message reference.'), 400);

    $has_direct_files = !empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])
        && count(array_filter($_FILES['attachments']['name'],function($name){return trim((string)$name)!=='';})) > 0;
    $has_existing_uploads = !empty($_POST['uploaded_file_ids']);
    if (!$ticket_id || (trim(wp_strip_all_tags($message)) === '' && !$has_direct_files && !$has_existing_uploads)) {
        wp_send_json_error(array('message' => 'Write a reply or attach at least one file.'),400);
    }

    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) wp_send_json_error(array('message' => 'Ticket not found'));

    // A guest can reply only to the exact ticket bound to their verified OTP session.
    $guest_ticket_id = $user_id ? 0 : hck_guest_session_ticket_id($ticket_id);
    $is_guest = !$user_id && $guest_ticket_id === $ticket_id;
    if (!$user_id && !$is_guest) wp_send_json_error(array('message' => 'Please verify your ticket email access first.'));
    $is_admin = hck_is_agent() ? 1 : 0;
    if ($is_admin) hck_require_agent_queue_write_access('hck');
    if ($is_admin && !hck_user_can_handle_ticket($ticket, $user_id)) wp_send_json_error(array('message'=>'This ticket is assigned to another agent. You can view it, but only the assigned agent can reply.'),403);
    $owner_id = (int) hck_get_ticket_user_id($ticket);
    if (!$is_admin && !$is_guest && $owner_id !== $user_id) {
        wp_send_json_error(array('message' => 'Access denied'));
    }

    // Only staff can post internal notes
    if ($internal && !$is_admin) $internal = 0;

    // Closed/resolved tickets require the controlled reopen approval workflow.
    if (!$is_admin && in_array((string)$ticket->status, array('closed','resolved'), true)) {
        wp_send_json_error(array('message' => 'This ticket is closed or resolved. Please request reopening from the ticket page.'));
    }
    if (!empty($ticket->merged_into)) wp_send_json_error(array('message'=>'This ticket was merged and is read-only. Please use the consolidated ticket.'));

    global $wpdb;

    // Idempotency is checked only after ticket ownership is revalidated under the row lock.

    // Private-note changes use a separate staff-only realtime channel. The
    // durable outbox is part of the same transaction as the note and audit row.
    if ($internal && (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','outbox_storage_ready')
        || !method_exists('HC_Realtime','publish_hck_note_event')
        || !method_exists('HC_Realtime','hck_note_event_key')
        || !HC_Realtime::outbox_storage_ready())) {
        wp_send_json_error(array('message'=>'Private-note synchronization is unavailable. No note was saved.'),503);
    }

    // Message, attachment rows, ticket state and durable outboxes must share
    // transactional storage. Install the optional Cloudflare outbox before
    // opening the transaction because its schema upgrade may issue DDL.
    $reply_transaction_tables = array(
        $wpdb->prefix.'hck_tickets',
        $wpdb->prefix.'hck_ticket_messages',
        $wpdb->prefix.'hck_ticket_attachments',
        $wpdb->prefix.'hck_ticket_logs'
    );
    if (function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled() && function_exists('hck_cf_live_install')) {
        hck_cf_live_install();
        if (function_exists('hck_cf_live_outbox_table')) $reply_transaction_tables[] = hck_cf_live_outbox_table();
    }
    if (class_exists('HC_Realtime') && method_exists('HC_Realtime','publish_hck_message')) $reply_transaction_tables[] = $wpdb->prefix.'hc_realtime_outbox';
    if (!function_exists('hck_phase2_tables_are_transactional') || !hck_phase2_tables_are_transactional($reply_transaction_tables)) {
        wp_send_json_error(array('message'=>'Ticket, message, attachment and delivery storage is not transaction-ready. No reply was saved.'),503);
    }
    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message'=>'The reply could not be started. Please retry.'),503);
    }
    // Serialize replies against merge, close, reassignment and status changes.
    $wpdb->last_error = '';
    $locked_ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The ticket could not be locked safely. Please retry.'),503);
    }
    if (!$locked_ticket) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Ticket not found.'),404);
    }
    $locked_is_admin = hck_is_agent() ? 1 : 0;
    $locked_guest_ticket_id = $user_id ? 0 : hck_guest_session_ticket_id($ticket_id);
    $locked_is_guest = !$user_id && $locked_guest_ticket_id === $ticket_id;
    $locked_owner_id = (int)hck_get_ticket_user_id($locked_ticket);
    if (!empty($locked_ticket->merged_into)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'This ticket was merged and is read-only. Please use the consolidated ticket.'),409);
    }
    if ($locked_is_admin) {
        if (!hck_user_can_handle_ticket($locked_ticket,$user_id)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you or your HCK handling access changed.'),403);
        }
    } elseif (!$locked_is_guest && $locked_owner_id !== $user_id) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Access denied.'),403);
    } elseif (!$user_id && !$locked_is_guest) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Please verify your ticket email access first.'),403);
    }
    if (!$locked_is_admin && in_array((string)$locked_ticket->status,array('closed','resolved'),true)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'This ticket is closed or resolved. Please request reopening from the ticket page.'),409);
    }
    $ticket = $locked_ticket;
    $is_admin = $locked_is_admin;
    $is_guest = $locked_is_guest;
    if ($internal && !$is_admin) $internal = 0;

    // Recheck idempotency under the same ticket lock so parallel retries cannot
    // insert the same client message twice.
    if ($client_message_id !== '') {
        $wpdb->last_error = '';
        $existing_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id,is_internal,created_at FROM {$wpdb->prefix}hck_ticket_messages WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
            $ticket_id, $client_message_id
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The existing reply could not be checked safely. Please retry.'),503);
        }
        if ($existing_row) {
            $wpdb->query('ROLLBACK');
            wp_send_json_success(array('message'=>'Reply was already saved.','message_id'=>(int)$existing_row->id,'created_at'=>(string)($existing_row->created_at ?? ''),'duplicate'=>true));
        }
    }

    // 1. The message
    $reply_user = $user_id ? get_userdata($user_id) : false;
    $reply_name = $is_admin ? ($reply_user ? ($reply_user->display_name ?: $reply_user->user_login) : 'Support') : ($is_guest ? ($ticket->customer_name ?: 'Customer') : ($reply_user ? hck_get_user_display($user_id) : 'Customer'));
    $message_created_at = current_time('mysql');
    $message_inserted = $wpdb->insert($wpdb->prefix . 'hck_ticket_messages', array(
        'ticket_id'   => $ticket_id,
        'user_id'     => $user_id,
        'message'     => $message,
        'is_admin'    => $is_admin,
        'is_internal' => $internal,
        'sender_name' => $reply_name,
        'sender_type' => $is_admin ? 'agent' : 'customer',
        'is_system'   => 0,
        'client_message_id' => ($client_message_id !== '' ? $client_message_id : null),
        'created_at'  => $message_created_at,
    ));
    if (!$message_inserted) {
        $wpdb->query('ROLLBACK');
        if ($client_message_id !== '') {
            $existing_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id,is_internal,created_at FROM {$wpdb->prefix}hck_ticket_messages WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                $ticket_id, $client_message_id
            ));
            if ($existing_row) {
                $wpdb->query('ROLLBACK');
                wp_send_json_success(array('message'=>'Reply was already saved.','message_id'=>(int)$existing_row->id,'created_at'=>(string)($existing_row->created_at ?? ''),'duplicate'=>true));
            }
        }
        wp_send_json_error(array('message' => 'The reply could not be saved. Please retry.'));
    }
    $msg_id = (int) $wpdb->insert_id;

    // 2. Attachments (own, unattached uploads only). In the agent desk a
    // rejected or incomplete upload must not silently commit a text-only reply.
    $new_upload_paths = array();
    $attachments_saved = hck_attach_uploads($ticket_id, $msg_id, $user_id, false, true, $new_upload_paths);
    if (is_wp_error($attachments_saved)) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) {
            hck_cleanup_failed_agent_upload_file($new_upload_path);
        }
        $error_data = $attachments_saved->get_error_data();
        $http_status = is_array($error_data) && !empty($error_data['status']) ? absint($error_data['status']) : 400;
        wp_send_json_error(array('message'=>$attachments_saved->get_error_message()),$http_status);
    }

    // 3. Ticket status
    $update = array('updated_at' => current_time('mysql'));
    if (!$internal) {
        if ($is_admin) {
            $update['status'] = 'awaiting_reply';
            $update['last_reply_by_admin'] = 1;
            // A fresh staff reply restarts the reminder / auto-close clock
            $update['reminder_sent_at'] = null;
        } else {
            $update['status'] = 'in_progress';
            $update['last_reply_by_admin'] = 0;
            $update['reminder_sent_at'] = null;
            if ($ticket->status === 'resolved') {
                // Customer replied to a resolved ticket: it is open again
                $update['resolved_at'] = null;
                $update['closed_at']   = null;
            }
        }
    }
    $ticket_updated = $wpdb->update($wpdb->prefix . 'hck_tickets', $update, array('id' => $ticket_id));
    if ($ticket_updated === false) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) {
            hck_cleanup_failed_agent_upload_file($new_upload_path);
        }
        error_log('[HCK] Reply transaction rolled back because ticket status update failed for ticket ' . $ticket_id . ': ' . $wpdb->last_error);
        wp_send_json_error(array('message'=>'The reply could not be committed. Please retry.'),500);
    }
    // The Cloudflare mirror intent is part of the same MySQL transaction as
    // the message and status update. No network request runs in this request.
    if (function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled() && function_exists('hck_cf_live_enqueue_record')) {
        if (hck_cf_live_enqueue_record('hck_message', $msg_id) === false || hck_cf_live_enqueue_record('hck_ticket', $ticket_id) === false) {
            $wpdb->query('ROLLBACK');
            foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
            wp_send_json_error(array('message'=>'The reply could not be queued for ticket synchronisation. No reply was committed.'),503);
        }
    }
    // Queue the committed-message event while the ticket transaction is still
    // open. The outbox row commits or rolls back with the message and status.
    if (!$internal) {
        if (!function_exists('hck_publish_saved_message_realtime')
            || !class_exists('HC_Realtime')
            || !method_exists('HC_Realtime', 'publish_hck_message')) {
            $wpdb->query('ROLLBACK');
            foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
            wp_send_json_error(array('message'=>'The realtime delivery service is unavailable. No public reply was committed; please retry shortly.'),503);
        }
        // Queue the durable outbox row inside this transaction, but defer
        // launching its worker until after COMMIT to prevent a loopback race.
        if (!hck_publish_saved_message_realtime($ticket_id, $msg_id, false)) {
            $wpdb->query('ROLLBACK');
            foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
            wp_send_json_error(array('message'=>'The reply could not be queued for realtime delivery. No public reply was committed; please retry.'),503);
        }
    }
    // Store the audit entry in the same transaction as the reply, status,
    // attachment links and durable realtime/mirror intents.
    $reply_log_action = $internal ? 'internal_note' : 'replied';
    $reply_log_details = $internal ? 'Internal note added' : 'Reply posted';
    $reply_log_saved = $wpdb->insert($wpdb->prefix.'hck_ticket_logs',array(
        'ticket_id'=>$ticket_id,
        'user_id'=>$user_id,
        'action'=>$reply_log_action,
        'details'=>$reply_log_details,
        'created_at'=>$message_created_at
    ),array('%d','%d','%s','%s','%s'));
    $reply_log_id = $reply_log_saved === 1 ? (int)$wpdb->insert_id : 0;
    if (!$reply_log_saved || $reply_log_id <= 0) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
        wp_send_json_error(array('message'=>'The reply audit entry could not be saved. No reply was committed; please retry.'),500);
    }
    if ($internal && !HC_Realtime::publish_hck_note_event($ticket_id,$msg_id,'created',$reply_log_id,$user_id,false)) {
        $wpdb->query('ROLLBACK');
        foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
        wp_send_json_error(array('message'=>'The private note could not be queued for staff synchronization. No note was committed.'),503);
    }

    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted_message = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}hck_ticket_messages WHERE id=%d AND ticket_id=%d",
            $msg_id,$ticket_id
        ));
        $message_verify_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $persisted_log = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s",
            $reply_log_id,$ticket_id,$reply_log_action
        ));
        $log_verify_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $note_event_id = 0;
        $note_event_error = '';
        if ($internal) {
            $note_event_key = HC_Realtime::hck_note_event_key($ticket_id,$reply_log_id);
            $note_event_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}hc_realtime_outbox WHERE event_key=%s",
                $note_event_key
            ));
            $note_event_error = (string)$wpdb->last_error;
            $wpdb->last_error = '';
        }
        $persisted_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT status FROM {$wpdb->prefix}hck_tickets WHERE id=%d",
            $ticket_id
        ));
        $ticket_verify_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $attachment_probe = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}hck_ticket_attachments WHERE ticket_id=%d AND message_id=%d",
            $ticket_id,$msg_id
        ));
        $attachment_verify_error = (string)$wpdb->last_error;
        $expected_status = (string)($update['status'] ?? $ticket->status);
        if ($message_verify_error !== '' || $log_verify_error !== '' || $note_event_error !== ''
            || $ticket_verify_error !== '' || $attachment_verify_error !== '') {
            // Do not delete physical files while the database outcome is unknown.
            wp_send_json_error(array('message'=>'The database could not confirm whether the reply, audit and staff sync event were committed. Refresh before retrying.'),503);
        }
        if ((int)$persisted_message === $msg_id && (int)$persisted_log === $reply_log_id
            && (!$internal || (int)$note_event_id > 0)
            && $persisted_ticket && (string)$persisted_ticket->status === $expected_status) {
            // The COMMIT acknowledgement was lost, but all durable markers exist.
        } elseif (!(int)$persisted_message && !(int)$persisted_log) {
            foreach ($new_upload_paths as $new_upload_path) hck_cleanup_failed_agent_upload_file($new_upload_path);
            wp_send_json_error(array('message'=>'The reply could not be committed. Please retry.'),500);
        } else {
            // A partial marker set is not treated as rollback; preserve physical
            // files until reconciliation can establish which rows committed.
            wp_send_json_error(array('message'=>'The reply commit outcome is inconsistent and needs verification. Refresh before retrying.'),503);
        }
    }
    if (class_exists('HC_Realtime') && method_exists('HC_Realtime', 'schedule_outbox_flush')) {
        // Public messages and staff-only note invalidations are now committed.
        HC_Realtime::schedule_outbox_flush();
    }
    if (!$internal && (string)$ticket->status==='resolved') {
        // Customer reply reopens a resolved ticket; remove the previous resolution summary immediately.
        delete_option('hck_ticket_ai_summary_'.$ticket_id);
        $links_table=$wpdb->prefix.'hck_hc_links';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links_table))===$links_table) {
            $linked_hc_id=(int)$wpdb->get_var($wpdb->prepare("SELECT hc_ticket_id FROM {$links_table} WHERE hck_ticket_id=%d LIMIT 1",$ticket_id));
            if ($linked_hc_id) { $hc_table=$wpdb->prefix.'hc_ai_escalations'; if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hc_table))===$hc_table) $wpdb->update($hc_table,array('ai_summary'=>'','ai_summary_at'=>null),array('id'=>$linked_hc_id),array('%s','%s'),array('%d')); }
        }
    }

    // Record the first public staff response; internal notes never satisfy first-response SLA.
    if ($is_admin && !$internal && function_exists('hck_sla_mark_first_response')) hck_sla_mark_first_response($ticket_id);

    // 4. Emails (never for internal notes)
    if (!$internal) {
        $notification_args = array((int)$ticket_id, (int)$msg_id, (int)$is_admin);
        $scheduled = function_exists('wp_schedule_single_event') ? wp_schedule_single_event(time(), 'hck_send_reply_notification', $notification_args, true) : false;
        // Spawn WP-Cron immediately so replies do not depend on a later site visit.
        // If cron is disabled/unavailable, send in this request as a safe fallback.
        $spawned = false;
        if ($scheduled !== false && function_exists('spawn_cron') && !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)) {
            $spawned = (bool) spawn_cron(time());
        }
        if (!$spawned) hck_send_reply_notification_job((int)$ticket_id, (int)$msg_id, (int)$is_admin);
    }

    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_log',$reply_log_id);
    }
    // A public staff response moves the ticket to awaiting_reply and frees a
    // shared actionable-work slot after the message transaction has committed.
    if ($is_admin && !$internal && function_exists('hck_request_support_assignment_recovery')) {
        hck_request_support_assignment_recovery(2);
    }

    // A customer reply can make an unassigned ticket actionable again. Re-route
    // only genuinely unowned tickets; never disturb an existing ticket owner.
    $existing_owner = max((int)($ticket->agent_id ?? 0), (int)($ticket->assigned_to ?? 0));
    if (!$is_admin && !$internal && !$existing_owner && function_exists('hck_dispatch_unassigned_tickets')) {
        hck_dispatch_unassigned_tickets(20, 'customer_reply');
    }

    // Public realtime delivery was durably queued in the message transaction.

    wp_send_json_success(array(
        'message'    => 'Reply sent',
        'message_id' => $msg_id,
        'created_at' => $message_created_at,
    ));
}


// =============================================
// RATE TICKET
// =============================================
function hck_ajax_rate_ticket() {
    if (!is_user_logged_in()) wp_send_json_error(array('message' => 'Please log in'));
    check_ajax_referer('hck_nonce', 'nonce');

    $user_id   = (int) get_current_user_id();
    $ticket_id = intval($_POST['ticket_id'] ?? 0);
    $rating    = intval($_POST['rating'] ?? 0);
    $resolved  = sanitize_key(wp_unslash($_POST['resolved'] ?? 'yes'));
    $comment   = sanitize_textarea_field(wp_unslash($_POST['comment'] ?? ''));

    if ($rating < 1 || $rating > 5) wp_send_json_error(array('message' => 'Please choose a rating from 1 to 5 stars'));
    if (!in_array($resolved, array('yes', 'no'), true)) $resolved = 'yes';

    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket || hck_get_ticket_user_id($ticket) !== $user_id || !empty($ticket->merged_into)) {
        wp_send_json_error(array('message' => 'Access denied'), 403);
    }
    if (!in_array((string) $ticket->status, array('resolved', 'closed'), true)) {
        wp_send_json_error(array('message' => 'You can rate a ticket once it has been resolved.'));
    }
    if (!empty($ticket->rated_at)) {
        wp_send_json_error(array('message' => 'You have already rated this ticket.'));
    }

    $window_days = max(1, min(90, (int) get_option('hck_reopen_window_days', 14)));
    if ($resolved === 'no') {
        $closed_at = !empty($ticket->closed_at)
            ? $ticket->closed_at
            : (!empty($ticket->resolved_at) ? $ticket->resolved_at : $ticket->updated_at);
        $closed_ts = $closed_at ? strtotime($closed_at) : 0;
        if (!$closed_ts || $closed_ts < current_time('timestamp') - $window_days * DAY_IN_SECONDS) {
            wp_send_json_error(array('message' => 'The reopen request period has expired. Please create a new ticket.'));
        }
    }

    global $wpdb;
    $ticket_table = $wpdb->prefix . 'hck_tickets';
    $ratings_table = $wpdb->prefix . 'hck_ticket_ratings';
    $logs_table = $wpdb->prefix . 'hck_ticket_logs';
    $reopen_table = $wpdb->prefix . 'hck_ticket_reopen_requests';

    $transaction_tables = array($ticket_table, $ratings_table, $logs_table);
    if ($resolved === 'no') $transaction_tables[] = $reopen_table;
    foreach ($transaction_tables as $transaction_table) {
        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $transaction_table));
        if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
            wp_send_json_error(array('message' => 'Feedback is temporarily unavailable because ticket rating storage is not transaction-ready. Please contact support.'), 503);
        }
    }

    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message' => 'Your feedback could not start a safe database transaction. Please retry.'), 503);
    }
    $transaction_started = true;
    $abort_rating_submission = function ($message, $status_code = 500) use (&$transaction_started, $wpdb) {
        if ($transaction_started) {
            $wpdb->query('ROLLBACK');
            $transaction_started = false;
        }
        wp_send_json_error(array('message' => $message), $status_code);
    };

    // Lock the ticket first. Rating and standalone reopen-request submissions use this
    // same serialization point so duplicate feedback and pending requests cannot race.
    $wpdb->last_error = '';
    $locked_ticket = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ticket_table} WHERE id = %d FOR UPDATE",
        $ticket_id
    ));
    if (!$locked_ticket) {
        $read_error = (string) $wpdb->last_error;
        $abort_rating_submission(
            $read_error !== '' ? 'The ticket could not be locked for feedback. Please retry.' : 'Ticket not found.',
            $read_error !== '' ? 503 : 404
        );
    }
    if (!empty($locked_ticket->merged_into) || hck_get_ticket_user_id($locked_ticket) !== $user_id) {
        $abort_rating_submission('Access denied.', 403);
    }
    if (!in_array((string) $locked_ticket->status, array('resolved', 'closed'), true)) {
        $abort_rating_submission('You can rate a ticket once it has been resolved.', 409);
    }
    if (!empty($locked_ticket->rated_at)) {
        $abort_rating_submission('You have already rated this ticket.', 409);
    }

    $now = current_time('mysql');
    $pending_request_id = 0;
    $created_reopen_request = false;
    if ($resolved === 'no') {
        $closed_at = !empty($locked_ticket->closed_at)
            ? $locked_ticket->closed_at
            : (!empty($locked_ticket->resolved_at) ? $locked_ticket->resolved_at : $locked_ticket->updated_at);
        $closed_ts = $closed_at ? strtotime($closed_at) : 0;
        if (!$closed_ts || $closed_ts < current_time('timestamp') - $window_days * DAY_IN_SECONDS) {
            $abort_rating_submission('The reopen request period has expired. Please create a new ticket.', 409);
        }

        $wpdb->last_error = '';
        $pending_request_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$reopen_table} WHERE ticket_id = %d AND status = 'pending' LIMIT 1 FOR UPDATE",
            $ticket_id
        ));
        if (!empty($wpdb->last_error)) {
            $abort_rating_submission('Pending reopen requests could not be checked. Please retry.', 503);
        }
    }

    $rating_saved = $wpdb->insert($ratings_table, array(
        'ticket_id' => $ticket_id,
        'user_id' => $user_id,
        'rating' => $rating,
        'resolved' => $resolved,
        'comment' => $comment,
        'agent_id' => hck_get_ticket_agent_id($locked_ticket) ?: null,
        'created_at' => $now,
    ));
    if ($rating_saved !== 1 || (int) $wpdb->insert_id <= 0) {
        $abort_rating_submission('Your feedback could not be saved. Please try again.', 500);
    }
    $rating_id = (int) $wpdb->insert_id;

    if ($resolved === 'no' && !$pending_request_id) {
        $request_saved = $wpdb->insert($reopen_table, array(
            'ticket_id' => $ticket_id,
            'user_id' => $user_id,
            'customer_email' => $locked_ticket->customer_email ?? '',
            'reason' => $comment,
            'status' => 'pending',
            'created_at' => $now,
        ));
        if ($request_saved !== 1 || (int) $wpdb->insert_id <= 0) {
            $abort_rating_submission('Your feedback and reopen request could not be saved together. Please try again.', 500);
        }
        $pending_request_id = (int) $wpdb->insert_id;
        $created_reopen_request = true;
    }

    $ticket_data = array(
        'rating' => $rating,
        'rating_comment' => $comment,
        'rated_at' => $now,
        'updated_at' => $now,
    );
    if ($resolved === 'yes') {
        $ticket_data['status'] = 'closed';
        $ticket_data['closed_at'] = $now;
    }
    $ticket_rating_update = $wpdb->update(
        $ticket_table,
        $ticket_data,
        array(
            'id' => $ticket_id,
            'status' => (string) $locked_ticket->status,
            'rated_at' => $locked_ticket->rated_at,
        )
    );
    if ($ticket_rating_update !== 1) {
        $abort_rating_submission('Your feedback could not be attached to the ticket. No rating was submitted.', 500);
    }

    $audit_action = $resolved === 'no' ? 'reopen_requested' : 'rated';
    $audit_details = $resolved === 'no'
        ? "Customer rated {$rating}/5 and reported the issue is not resolved."
        : "Rated {$rating}/5";
    $log_saved = $wpdb->insert($logs_table, array(
        'ticket_id' => $ticket_id,
        'user_id' => $user_id,
        'action' => $audit_action,
        'details' => $audit_details,
        'created_at' => $now,
    ));
    if ($log_saved !== 1 || (int) $wpdb->insert_id <= 0) {
        $abort_rating_submission('Your feedback audit entry could not be saved. No rating was submitted.', 500);
    }
    $log_id = (int) $wpdb->insert_id;

    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        // A lost COMMIT response is ambiguous. Verify all durable records before reporting success.
        $wpdb->query('ROLLBACK');
        $verified_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT status, rating, rated_at FROM {$ticket_table} WHERE id = %d",
            $ticket_id
        ));
        $verified_rating = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$ratings_table} WHERE id = %d AND ticket_id = %d AND user_id = %d",
            $rating_id,
            $ticket_id,
            $user_id
        ));
        $verified_log = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$logs_table} WHERE id = %d AND ticket_id = %d AND action = %s",
            $log_id,
            $ticket_id,
            $audit_action
        ));
        $verified_request = !$created_reopen_request || (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$reopen_table} WHERE id = %d AND ticket_id = %d",
            $pending_request_id,
            $ticket_id
        ));
        $ticket_state_confirmed = $verified_ticket
            && (int) $verified_ticket->rating === $rating
            && !empty($verified_ticket->rated_at)
            && ($resolved === 'no'
                ? (string) $verified_ticket->status === (string) $locked_ticket->status
                : (string) $verified_ticket->status === 'closed');
        if (!$ticket_state_confirmed || !$verified_rating || !$verified_log || !$verified_request) {
            $abort_rating_submission('The database could not confirm whether your feedback was saved. Refresh the ticket before submitting again.', 503);
        }
    }
    $transaction_started = false;

    // All persistence is committed. Realtime mirroring and cross-product effects are safe now.
    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket', $ticket_id);
        hck_cf_live_enqueue_record('hck_rating', $rating_id);
        hck_cf_live_enqueue_record('hck_log', $log_id);
    }

    if ($resolved === 'no') {
        if ($created_reopen_request && function_exists('hck_phase2_notify_reopen_request')) {
            hck_phase2_notify_reopen_request($locked_ticket);
        }
        if (function_exists('hck_notify_admin_on_reply')) hck_notify_admin_on_reply($ticket_id);
        wp_send_json_success(array('message' => 'Thank you for the feedback. Your request to reopen this ticket has been sent to our support team for review.'));
    }

    if (class_exists('HCK_HelpCenter_Integration')) {
        HCK_HelpCenter_Integration::sync_helpcenter_status($ticket_id, 'closed', $user_id);
    }
    if (function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
    wp_send_json_success(array('message' => 'Thank you!'));
}

// =============================================
// ADMIN - CHANGE STATUS
// =============================================
function hck_ajax_admin_change_status() {
    if (!hck_is_agent()) wp_send_json_error(array('message' => 'Unauthorized'));
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce', 'nonce');

    $ticket_id = intval($_POST['ticket_id'] ?? 0);
    $status    = sanitize_text_field(wp_unslash($_POST['status'] ?? ''));
    $valid     = array('open', 'in_progress', 'awaiting_reply', 'resolved', 'closed');

    if (!$ticket_id || !in_array($status, $valid, true)) wp_send_json_error(array('message' => 'Invalid'));

    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) wp_send_json_error(array('message' => 'Ticket not found'));
    if (!empty($ticket->merged_into)) wp_send_json_error(array('message' => 'Merged tickets are read-only.'), 409);
    if (!hck_user_can_handle_ticket($ticket)) wp_send_json_error(array('message' => 'Only the assigned agent can change this ticket.'), 403);
    if ((string) $ticket->status === $status) wp_send_json_success(array('message' => 'Status unchanged'));

    global $wpdb;
    $ticket_table = $wpdb->prefix . 'hck_tickets';
    $logs_table   = $wpdb->prefix . 'hck_ticket_logs';

    // Ticket changes, audit history and durable notification intents commit together.
    $status_transaction_tables = hck_notification_transaction_tables(array($ticket_table, $logs_table), hck_get_ticket_user_id($ticket) <= 0);
    if ($status_transaction_tables === false) {
        wp_send_json_error(array('message' => 'Status changes are temporarily unavailable because notification storage is not transaction-ready.'), 503);
    }
    foreach ($status_transaction_tables as $transaction_table) {
        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $transaction_table));
        if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
            wp_send_json_error(array('message' => 'Status changes are temporarily unavailable because ticket audit storage is not transaction-ready. Please contact an administrator.'), 503);
        }
    }

    $initial_status = (string) $ticket->status;
    $initial_agent_id = (int) hck_get_ticket_agent_id($ticket);
    $initial_requires_capacity = in_array($initial_status, array('open', 'in_progress'), true);
    $target_requires_capacity = in_array($status, array('open', 'in_progress'), true);
    $hck_reopening = in_array($initial_status, array('resolved', 'closed'), true)
        && in_array($status, array('open', 'in_progress', 'awaiting_reply'), true);

    // The generic status endpoint remains subject to hck_user_can_handle_ticket().
    // Dedicated reopen approval continues to own terminal-ticket reopen decisions.
    // Awaiting-reply tickets do not consume an HCK slot; returning one to an
    // actionable status must reserve a slot exactly like an approved reopen.
    $hck_reopening_requires_capacity = $target_requires_capacity && !$initial_requires_capacity;
    // Reopening to awaiting_reply still creates new work for the former owner,
    // even though that status does not consume a capacity slot.
    $reopen_agent_id = $hck_reopening ? $initial_agent_id : 0;
    $capacity_lock_acquired = false;
    if ($reopen_agent_id) {
        if (!function_exists('hck_acquire_agent_capacity_lock')
            || !function_exists('hck_release_agent_capacity_lock')
            || !function_exists('hck_get_agent_ticket_workload_count')
            || !function_exists('hck_get_agent_ticket_capacity')) {
            wp_send_json_error(array('message' => 'HCK ticket capacity could not be verified. This status change was not made.'), 503);
        }
        if (!hck_acquire_agent_capacity_lock($reopen_agent_id, 3)) {
            wp_send_json_error(array('message' => 'The assigned agent HCK workload is being updated. Please retry shortly.'), 409);
        }
        $capacity_lock_acquired = true;
        if (hck_agent_queue_is_excluded($reopen_agent_id, 'hck')) {
            hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message' => 'This ticket is assigned to an agent who has been removed from the HCK Ticket queue. Restore their queue access or transfer the ticket to an eligible agent before reopening.'), 409);
        }
        if ($target_requires_capacity) {
            $ticket_load = (int) hck_get_agent_ticket_workload_count($reopen_agent_id, $ticket_id);
            $ticket_capacity = max(1, (int) hck_get_agent_ticket_capacity($reopen_agent_id));
            if ($ticket_load >= PHP_INT_MAX) {
                hck_release_agent_capacity_lock($reopen_agent_id);
                wp_send_json_error(array('message' => 'The assigned agent HCK workload could not be verified. This status change was not made.'), 503);
            }
            if ($ticket_load >= $ticket_capacity) {
                hck_release_agent_capacity_lock($reopen_agent_id);
                wp_send_json_error(array('message' => 'This status change would exceed the assigned agent HCK ticket capacity (' . $ticket_capacity . '). Transfer the ticket or adjust the agent capacity first.'), 409);
            }
        }
    }

    $transaction_started = false;
    $release_capacity_lock = function () use (&$capacity_lock_acquired, $reopen_agent_id) {
        if ($capacity_lock_acquired) {
            hck_release_agent_capacity_lock($reopen_agent_id);
            $capacity_lock_acquired = false;
        }
    };
    $abort_status_change = function ($message, $status_code = 500) use (&$transaction_started, $wpdb, $release_capacity_lock) {
        if ($transaction_started) {
            $wpdb->query('ROLLBACK');
            $transaction_started = false;
        }
        $release_capacity_lock();
        wp_send_json_error(array('message' => $message), $status_code);
    };

    if ($wpdb->query('START TRANSACTION') === false) {
        $release_capacity_lock();
        wp_send_json_error(array('message' => 'Could not start a safe status update. Please retry.'), 500);
    }
    $transaction_started = true;

    $locked_ticket = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ticket_table} WHERE id = %d FOR UPDATE",
        $ticket_id
    ));
    if (!$locked_ticket) {
        $abort_status_change('Ticket could not be locked for a safe status update. Please refresh and retry.', 409);
    }
    if (!empty($locked_ticket->merged_into)) {
        $abort_status_change('Merged tickets are read-only.', 409);
    }
    if ((string) $locked_ticket->status !== $initial_status
        || (int) hck_get_ticket_agent_id($locked_ticket) !== $initial_agent_id) {
        $abort_status_change('This ticket changed while the status update was being submitted. Refresh and try again.', 409);
    }
    if (!hck_user_can_handle_ticket($locked_ticket)) {
        $abort_status_change('Only the currently assigned agent can change this ticket.', 403);
    }

    $now = current_time('mysql');
    $actor_id = get_current_user_id();
    $data = array(
        'status' => $status,
        'updated_at' => $now,
        'reminder_sent_at' => null,
    );
    $sla_breach = null;
    if ($status === 'resolved') {
        $data['resolved_at'] = $now;
        $due_at = (string) ($locked_ticket->sla_resolution_due_at ?? '');
        $sla_breach = (!empty($due_at) && strtotime($now . ' UTC') > strtotime($due_at . ' UTC')) ? 1 : 0;
        $data['sla_resolution_breached'] = $sla_breach;
    }
    if ($status === 'closed') $data['closed_at'] = $now;
    if (in_array($status, array('open', 'in_progress', 'awaiting_reply'), true)) {
        $data['closed_at'] = null;
        $data['resolved_at'] = null;
    }

    $status_updated = $wpdb->update(
        $ticket_table,
        $data,
        array('id' => $ticket_id, 'status' => $initial_status)
    );
    if ($status_updated !== 1) {
        $abort_status_change('Ticket status could not be updated. Please refresh and retry.', 500);
    }

    $insert_audit_row = function ($action, $details) use ($wpdb, $logs_table, $ticket_id, $actor_id, $now) {
        $inserted = $wpdb->insert($logs_table, array(
            'ticket_id' => $ticket_id,
            'user_id' => $actor_id,
            'action' => $action,
            'details' => $details,
            'created_at' => $now,
        ));
        return $inserted === 1 ? (int) $wpdb->insert_id : 0;
    };

    $status_log_id = $insert_audit_row('status_changed', 'Status: ' . $initial_status . ' -> ' . $status);
    if (!$status_log_id) {
        $abort_status_change('The status audit entry could not be saved. No status change was committed.', 500);
    }

    $sla_log_id = 0;
    if ($status === 'resolved') {
        $sla_details = $sla_breach ? 'Resolved after SLA target' : 'Resolved within SLA target';
        $sla_log_id = $insert_audit_row('sla_resolved', $sla_details);
        if (!$sla_log_id) {
            $abort_status_change('The SLA audit entry could not be saved. No status change was committed.', 500);
        }
    }

    // Persist status email/push intents before COMMIT. An eligible channel
    // failure aborts the status transition; disabled email/no recipient skips.
    $notification_result = true;
    if ($status === 'resolved' && function_exists('hck_notify_ticket_resolved')) {
        $notification_result = hck_notify_ticket_resolved($ticket_id, $status_log_id, true);
    } elseif ($status === 'closed' && function_exists('hck_notify_ticket_closed')) {
        $notification_result = hck_notify_ticket_closed($ticket_id, $status_log_id, true);
    }
    if (is_wp_error($notification_result)) {
        $abort_status_change('The required status notification could not be saved. No status change was committed. Please retry.', 503);
    }

    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        // A failed COMMIT response can be ambiguous; verify the ticket and audit markers.
        $verify_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT status, sla_resolution_breached FROM {$ticket_table} WHERE id = %d",
            $ticket_id
        ));
        $status_log_confirmed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$logs_table} WHERE id = %d AND ticket_id = %d AND action = %s",
            $status_log_id,
            $ticket_id,
            'status_changed'
        ));
        $sla_log_confirmed = !$sla_log_id || (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$logs_table} WHERE id = %d AND ticket_id = %d AND action = %s",
            $sla_log_id,
            $ticket_id,
            'sla_resolved'
        ));
        $ticket_confirmed = $verify_ticket && (string) $verify_ticket->status === $status;
        if ($status === 'resolved') {
            $ticket_confirmed = $ticket_confirmed
                && (int) $verify_ticket->sla_resolution_breached === (int) $sla_breach;
        }
        if (!$ticket_confirmed || !$status_log_confirmed || !$sla_log_confirmed) {
            $abort_status_change('The status update could not be confirmed as committed. Refresh the ticket before retrying.', 500);
        }
    }
    $transaction_started = false;
    $release_capacity_lock();

    // Realtime mirrors and cross-product synchronization are post-commit side effects.
    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket', $ticket_id);
        hck_cf_live_enqueue_record('hck_log', $status_log_id);
        if ($sla_log_id) hck_cf_live_enqueue_record('hck_log', $sla_log_id);
    }

    $links = $wpdb->prefix . 'hck_hc_links';
    $linked_hc = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links)) === $links)
        ? (int) $wpdb->get_var($wpdb->prepare("SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id = %d LIMIT 1", $ticket_id))
        : 0;

    if ($hck_reopening) {
        // Reopen approval is handled elsewhere; retain cleanup if this policy is extended later.
        delete_option('hck_ticket_ai_summary_' . $ticket_id);
        if ($linked_hc) {
            $hc_table = $wpdb->prefix . 'hc_ai_escalations';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hc_table)) === $hc_table) {
                $wpdb->update($hc_table, array('ai_summary' => '', 'ai_summary_at' => null), array('id' => $linked_hc), array('%s', '%s'), array('%d'));
            }
            if (function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hc_agent_generate_handover_summary', array($linked_hc));
        }
    }

    if (in_array($status, array('resolved', 'closed'), true) && class_exists('HCK_HelpCenter_Integration')) {
        HCK_HelpCenter_Integration::sync_helpcenter_status($ticket_id, $status, $actor_id);
    }
    if (function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);

    if (in_array($status, array('resolved', 'closed'), true)) {
        // Always replace a pending summary job; a previous resolution must never win this race.
        if ($linked_hc && class_exists('HC_Agent_Portal')) {
            if (function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hc_agent_generate_handover_summary', array($linked_hc));
            wp_schedule_single_event(time() + 2, 'hc_agent_generate_handover_summary', array($linked_hc));
        } elseif (!$linked_hc) {
            if (function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hck_generate_ticket_ai_summary_background', array($ticket_id));
            wp_schedule_single_event(time() + 2, 'hck_generate_ticket_ai_summary_background', array($ticket_id));
        }
    }

    wp_send_json_success(array('message' => 'Status updated'));
}

// =============================================
// ATOMIC HCK AGENT ASSIGNMENT WRITER
// =============================================
/**
 * Persist one HCK ticket reassignment and its audit row as one transaction.
 *
 * Capacity locks are per HCK agent and remain held until the ownership change
 * and audit row have committed. The ticket row is then re-read under FOR UPDATE
 * so stale browser selections cannot overwrite a newer assignment.
 */
function hck_commit_agent_assignment($ticket_id, $agent_id, $actor_id, $require_current_handler = false, $bulk_assignment = false, $require_unassigned = false, $notify_assignee = true) {
    global $wpdb;

    $ticket_id = absint($ticket_id);
    $agent_id = absint($agent_id);
    $actor_id = absint($actor_id);
    if (!$ticket_id) {
        return array('status' => 'error', 'message' => 'Invalid ticket.', 'http_status' => 400);
    }

    $ticket_table = $wpdb->prefix . 'hck_tickets';
    $logs_table = $wpdb->prefix . 'hck_ticket_logs';

    $wpdb->last_error = '';
    $initial_ticket = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ticket_table} WHERE id = %d",
        $ticket_id
    ));
    if (!$initial_ticket) {
        if (!empty($wpdb->last_error)) {
            error_log('[HCK assignment] Initial ticket read failed: ' . $wpdb->last_error);
            return array('status' => 'error', 'message' => 'The ticket could not be read safely. Please retry.', 'http_status' => 503);
        }
        return array('status' => 'skipped', 'message' => 'Ticket no longer exists.');
    }
    if (!empty($initial_ticket->merged_into)) {
        return array('status' => 'skipped', 'message' => 'Merged tickets are read-only.');
    }
    $initial_agent_id = (int) hck_get_ticket_agent_id($initial_ticket);

    // Serialize all writes targeting this agent. The locked ticket status is
    // checked again below, so a status change during lock acquisition cannot
    // bypass the HCK-only capacity check.
    $capacity_lock_acquired = false;
    if ($agent_id) {
        if (!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')) {
            return array('status' => 'error', 'message' => 'HCK agent capacity locking is unavailable. No assignment was made.', 'http_status' => 503);
        }
        if (!hck_acquire_agent_capacity_lock($agent_id, 3)) {
            return array('status' => 'error', 'message' => 'The selected agent HCK workload is being updated. Please retry shortly.', 'http_status' => 409);
        }
        $capacity_lock_acquired = true;
    }

    $transaction_started = false;
    $release_capacity_lock = function () use (&$capacity_lock_acquired, $agent_id) {
        if ($capacity_lock_acquired) {
            hck_release_agent_capacity_lock($agent_id);
            $capacity_lock_acquired = false;
        }
    };
    $abort_assignment = function ($message, $status_code = 500, $result_status = 'error') use (&$transaction_started, $wpdb, $release_capacity_lock) {
        if ($transaction_started) {
            $wpdb->query('ROLLBACK');
            $transaction_started = false;
        }
        $release_capacity_lock();
        return array('status' => $result_status, 'message' => $message, 'http_status' => (int) $status_code);
    };

    // Ticket, audit and notification outboxes must all be transactional. Cache
    // the verified list for bulk assignment batches on this request.
    $notification_transaction_tables = hck_notification_transaction_tables(array($ticket_table, $logs_table));
    if ($notification_transaction_tables === false) {
        return $abort_assignment('Ticket reassignment is temporarily unavailable because notification storage is not transaction-ready. Please contact an administrator.', 503);
    }
    static $transaction_tables_verified = null;
    if ($transaction_tables_verified === false) {
        return $abort_assignment('Ticket reassignment is temporarily unavailable because ticket/audit storage is not transaction-ready. Please contact an administrator.', 503);
    }
    if ($transaction_tables_verified !== true) {
        $transaction_tables_verified = true;
        foreach ($notification_transaction_tables as $transaction_table) {
            $table_status = $wpdb->get_row($wpdb->prepare(
                'SHOW TABLE STATUS WHERE Name = %s',
                $transaction_table
            ));
            if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
                $transaction_tables_verified = false;
                error_log('[HCK assignment] Transaction storage is unavailable for table ' . $transaction_table . '.');
                return $abort_assignment('Ticket reassignment is temporarily unavailable because ticket/audit storage is not transaction-ready. Please contact an administrator.', 503);
            }
        }
    }

    if ($wpdb->query('START TRANSACTION') === false) {
        return $abort_assignment('Could not start a safe ticket reassignment. Please retry.', 503);
    }
    $transaction_started = true;

    $locked_ticket = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ticket_table} WHERE id = %d FOR UPDATE",
        $ticket_id
    ));
    if (!$locked_ticket) {
        return $abort_assignment('The ticket changed or could not be locked. Refresh and retry.', 409, 'conflict');
    }
    if (!empty($locked_ticket->merged_into)) {
        return $abort_assignment('Merged tickets are read-only.', 409, 'skipped');
    }

    $old_agent_id = (int) hck_get_ticket_agent_id($locked_ticket);
    if ($old_agent_id !== $initial_agent_id) {
        return $abort_assignment('This ticket was reassigned by another request. Refresh it before making another transfer.', 409, 'conflict');
    }
    if ($require_unassigned && $old_agent_id !== 0) {
        return $abort_assignment('Another agent took this ticket before the claim completed. Refresh and try again.', 409, 'conflict');
    }
    if ($require_current_handler && !hck_user_can_handle_ticket($locked_ticket)) {
        return $abort_assignment('Only the currently assigned agent or a supervisor can transfer this ticket.', 403);
    }

    // Revalidate the target against current WordPress roles/capabilities.
    $new_agent = false;
    if ($agent_id) {
        $new_agent = get_userdata($agent_id);
        $target_eligible = $new_agent
            && function_exists('hck_user_is_agent')
            && hck_user_is_agent($agent_id);
        if (!$target_eligible) {
            return $abort_assignment('That user cannot be assigned as an agent.', 400);
        }
        if (hck_agent_queue_is_excluded($agent_id, 'hck')) {
            return $abort_assignment('That agent has been removed from the HCK Ticket queue and cannot receive new work until a manager restores queue access.', 409);
        }
    }

    if ($old_agent_id === $agent_id) {
        $wpdb->query('ROLLBACK');
        $transaction_started = false;
        $release_capacity_lock();
        return array('status' => 'unchanged', 'message' => 'Ticket is already assigned to that agent.');
    }

    $ticket_status = (string) ($locked_ticket->status ?? '');
    $ticket_requires_capacity = in_array($ticket_status, array('open', 'in_progress'), true);
    $ticket_is_active = in_array($ticket_status, array('open', 'in_progress', 'awaiting_reply'), true);

    if ($agent_id && $ticket_requires_capacity) {
        if (!function_exists('hck_get_agent_ticket_workload_count') || !function_exists('hck_get_agent_ticket_capacity')) {
            return $abort_assignment('HCK ticket capacity could not be verified. No assignment was made.', 503);
        }
        $ticket_load = (int) hck_get_agent_ticket_workload_count($agent_id, $ticket_id);
        $ticket_capacity = max(1, (int) hck_get_agent_ticket_capacity($agent_id));
        if ($ticket_load >= PHP_INT_MAX) {
            return $abort_assignment('The selected agent HCK workload could not be verified. Please retry.', 503);
        }
        if ($ticket_load >= $ticket_capacity) {
            return $abort_assignment(
                'That agent has reached their HCK ticket capacity (' . $ticket_capacity . '). Choose another agent.',
                409,
                'capacity'
            );
        }
    }

    $old_user = $old_agent_id ? get_userdata($old_agent_id) : false;
    $actor_user = $actor_id ? get_userdata($actor_id) : false;
    $old_name = $old_user ? ($old_user->display_name ?: $old_user->user_login) : 'Unassigned';
    $new_name = $new_agent ? ($new_agent->display_name ?: $new_agent->user_login) : 'Unassigned';
    $actor_name = $actor_user ? ($actor_user->display_name ?: $actor_user->user_login) : 'Support staff';
    $now = current_time('mysql');

    $updated = $wpdb->update(
        $ticket_table,
        array(
            'agent_id' => $agent_id ? $agent_id : null,
            'assigned_to' => $agent_id ? $agent_id : null,
            'updated_at' => $now,
        ),
        array('id' => $ticket_id)
    );
    if ($updated !== 1) {
        return $abort_assignment('Ticket reassignment failed. No assignment was committed.', 500);
    }

    $details = $bulk_assignment
        ? sprintf('Bulk assignment changed from %s to %s by %s.', $old_name, $new_name, $actor_name)
        : sprintf('Ticket transferred from %s to %s by %s.', $old_name, $new_name, $actor_name);
    $log_saved = $wpdb->insert($logs_table, array(
        'ticket_id' => $ticket_id,
        'user_id' => $actor_id,
        'action' => 'agent_transferred',
        'details' => $details,
        'created_at' => $now,
    ));
    $log_id = $log_saved === 1 ? (int) $wpdb->insert_id : 0;
    if (!$log_id) {
        return $abort_assignment('The transfer audit entry could not be saved. No reassignment was committed.', 500);
    }

    // Store this assignment event's push/email intent beside the durable audit ID.
    if ($notify_assignee && $new_agent && function_exists('hck_notify_agent_ticket_assigned')) {
        $notification_result = hck_notify_agent_ticket_assigned($ticket_id, $agent_id, $log_id, true);
        if (is_wp_error($notification_result)) {
            return $abort_assignment('The assignment notification could not be saved. No reassignment was committed. Please retry.', 503);
        }
    }

    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        // COMMIT can be ambiguous after a dropped connection; verify both durable markers.
        $wpdb->query('ROLLBACK');
        $transaction_started = false;
        $verified_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT agent_id, assigned_to FROM {$ticket_table} WHERE id = %d",
            $ticket_id
        ));
        $verified_log = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$logs_table} WHERE id = %d AND ticket_id = %d AND action = %s",
            $log_id,
            $ticket_id,
            'agent_transferred'
        ));
        if (!$verified_ticket || (int) hck_get_ticket_agent_id($verified_ticket) !== $agent_id || !$verified_log) {
            return $abort_assignment('The reassignment could not be confirmed as committed. Refresh the ticket before retrying.', 503);
        }
    }
    $transaction_started = false;
    $release_capacity_lock();

    // One content-free staff invalidation covers manual, bulk and self-claim
    // assignment flows that use this common transactional writer.
    if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $agent_id));

    // Realtime mirroring, notifications, linked HelpCenter summary invalidation
    // and dispatcher recovery are all post-commit side effects.
    if ($ticket_is_active && function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket', $ticket_id);
    }
    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_log', $log_id);
    }
    delete_option('hck_ticket_ai_summary_' . $ticket_id);

    $links_table = $wpdb->prefix . 'hck_hc_links';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links_table)) === $links_table) {
        $linked_hc_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT hc_ticket_id FROM {$links_table} WHERE hck_ticket_id = %d LIMIT 1",
            $ticket_id
        ));
        if ($linked_hc_id) {
            $hc_table = $wpdb->prefix . 'hc_ai_escalations';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hc_table)) === $hc_table) {
                $wpdb->update(
                    $hc_table,
                    array('ai_summary' => '', 'ai_summary_at' => null),
                    array('id' => $linked_hc_id),
                    array('%s', '%s'),
                    array('%d')
                );
            }
        }
    }

    return array(
        'status' => 'updated',
        'message' => 'Ticket transferred to ' . $new_name . '.',
        'ticket_id' => $ticket_id,
        'agent_id' => $agent_id,
        'log_id' => $log_id,
        'old_agent_id' => $old_agent_id,
        'ticket_status' => $ticket_status,
        'ticket_is_active' => $ticket_is_active,
    );
}


// =============================================
// ADMIN - CHANGE AGENT
// =============================================
function hck_ajax_admin_change_agent() {
    if (!hck_is_agent()) wp_send_json_error(array('message' => 'Unauthorized'));
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $agent_id = absint($_POST['agent_id'] ?? 0);
    $is_supervisor = hck_is_supervisor_user();

    $result = hck_commit_agent_assignment(
        $ticket_id,
        $agent_id,
        get_current_user_id(),
        !$is_supervisor,
        false
    );

    if ($result['status'] === 'error' || $result['status'] === 'conflict' || $result['status'] === 'skipped' || $result['status'] === 'capacity') {
        wp_send_json_error(array('message' => $result['message']), (int) ($result['http_status'] ?? 409));
    }
    if ($result['status'] === 'unchanged') {
        wp_send_json_success(array('message' => $result['message']));
    }

    if (function_exists('hck_request_support_assignment_recovery')) {
        hck_request_support_assignment_recovery(2);
    }
    wp_send_json_success(array(
        'message' => $result['message'] . ' The previous AI summary was cleared and will be regenerated after the next resolution.'
    ));
}


// =============================================
// SUPERVISOR - BULK ASSIGN / UNASSIGN TICKETS
// =============================================
function hck_ajax_bulk_assign_tickets() {
    if (!function_exists('hck_is_supervisor_user') || !hck_is_supervisor_user()) {
        wp_send_json_error(array('message' => 'Supervisor access required.'), 403);
    }
    check_ajax_referer('hck_nonce', 'nonce');

    $ids = isset($_POST['ticket_ids']) ? (array) wp_unslash($_POST['ticket_ids']) : array();
    $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
    if (!$ids || count($ids) > 200) {
        wp_send_json_error(array('message' => 'Select between 1 and 200 tickets.'), 400);
    }

    $agent_id = absint($_POST['agent_id'] ?? 0);
    if ($agent_id) {
        $agent = get_userdata($agent_id);
        $eligible = $agent
            && function_exists('hck_user_is_agent')
            && hck_user_is_agent($agent_id);
        if (!$eligible) {
            wp_send_json_error(array('message' => 'Choose a valid support agent.'), 400);
        }
    }

    $updated = 0;
    $skipped = 0;
    $capacity_skipped = 0;
    $failed = 0;
    $actor_id = get_current_user_id();

    // Bulk operations intentionally retain per-ticket commit semantics: one
    // bad/locked ticket does not roll back earlier successful transfers.
    foreach ($ids as $id) {
        $result = hck_commit_agent_assignment($id, $agent_id, $actor_id, false, true);
        if ($result['status'] === 'updated') {
            $updated++;
        } elseif ($result['status'] === 'capacity') {
            $capacity_skipped++;
            $skipped++;
        } elseif ($result['status'] === 'unchanged' || $result['status'] === 'skipped') {
            $skipped++;
        } else {
            $failed++;
            $skipped++;
        }
    }

    if ($updated > 0 && function_exists('hck_request_support_assignment_recovery')) {
        hck_request_support_assignment_recovery(2);
    }

    $message = sprintf('%d ticket(s) updated. %d skipped.', $updated, $skipped);
    if ($capacity_skipped) {
        $message .= ' ' . $capacity_skipped . ' skipped because the selected agent reached their HCK ticket capacity.';
    }
    if ($failed) {
        $message .= ' ' . $failed . ' could not be saved because of a concurrent change or database error.';
    }

    wp_send_json_success(array(
        'message' => $message,
        'updated' => $updated,
        'skipped' => $skipped,
        'capacity_skipped' => $capacity_skipped,
        'failed' => $failed,
    ));
}


// =============================================
// AGENT / ADMIN - CREATE A TICKET ON BEHALF OF A CUSTOMER
// =============================================
function hck_ajax_create_ticket_on_behalf() {
    if (!function_exists('hck_is_agent') || !hck_is_agent()) wp_send_json_error(array('message'=>'Support staff access required.'),403);
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce','nonce');
    global $wpdb;
    $email=sanitize_email(wp_unslash($_POST['customer_email']??''));
    $name=sanitize_text_field(wp_unslash($_POST['customer_name']??''));
    $subject=sanitize_text_field(wp_unslash($_POST['subject']??''));
    $category=sanitize_title(wp_unslash($_POST['category']??''));
    $priority=sanitize_key(wp_unslash($_POST['priority']??'normal'));
    $message=wp_kses_post(wp_unslash($_POST['message']??''));
    $subject_len=function_exists('mb_strlen')?mb_strlen($subject):strlen($subject);
    $message_len=function_exists('mb_strlen')?mb_strlen(trim(wp_strip_all_tags($message))):strlen(trim(wp_strip_all_tags($message)));
    if (!is_email($email) || $name==='' || $subject_len<5 || $subject_len>200 || $message_len<10) wp_send_json_error(array('message'=>'Enter a valid customer email, name, subject and issue description.'),400);
    $categories=hck_get_ticket_categories();
    if (!isset($categories[$category])) wp_send_json_error(array('message'=>'Choose a valid ticket category.'),400);
    if (!in_array($priority,hck_valid_priorities(),true)) $priority='normal';

    $actor=get_current_user_id();
    $supervisor=hck_is_supervisor_user();
    $requested_agent=absint($_POST['agent_id']??0);
    $agent_id=$supervisor?$requested_agent:$actor;
    if ($agent_id) {
        $candidate=get_userdata($agent_id);
        $eligible=$candidate
            && function_exists('hck_user_is_agent')
            && hck_user_is_agent($agent_id);
        if (!$eligible) wp_send_json_error(array('message'=>'The selected assignee is not an eligible support agent.'),400);
    }

    $has_capacity_lock=false;
    if ($agent_id) {
        if (!function_exists('hck_acquire_agent_capacity_lock')
            || !function_exists('hck_release_agent_capacity_lock')
            || !function_exists('hck_get_agent_ticket_workload_count')
            || !function_exists('hck_get_agent_ticket_capacity')) {
            wp_send_json_error(array('message'=>'HCK ticket capacity could not be verified. The ticket was not created.'),503);
        }
        if (!hck_acquire_agent_capacity_lock($agent_id,3)) {
            wp_send_json_error(array('message'=>'The selected agent HCK workload is being updated. Please retry shortly.'),409);
        }
        $has_capacity_lock=true;
        if (hck_agent_queue_is_excluded($agent_id, 'hck')) {
            hck_release_agent_capacity_lock($agent_id);
            wp_send_json_error(array('message'=>'The selected agent has been removed from the HCK Ticket queue and cannot receive new work.'),409);
        }
        $ticket_load=(int)hck_get_agent_ticket_workload_count($agent_id);
        $ticket_capacity=max(1,(int)hck_get_agent_ticket_capacity($agent_id));
        if ($ticket_load>=PHP_INT_MAX) {
            hck_release_agent_capacity_lock($agent_id);
            wp_send_json_error(array('message'=>'The selected agent HCK workload could not be verified. Please retry.'),503);
        }
        if ($ticket_load >= $ticket_capacity) {
            hck_release_agent_capacity_lock($agent_id);
            wp_send_json_error(array('message'=>'The selected agent has reached their HCK ticket capacity ('.$ticket_capacity.').'),409);
        }
    }

    $customer=get_user_by('email',$email);
    $customer_id=$customer?(int)$customer->ID:0;
    if ($customer_id && $name==='') $name=$customer->display_name?:$customer->user_login;
    $tickets_table=$wpdb->prefix.'hck_tickets';
    $messages_table=$wpdb->prefix.'hck_ticket_messages';
    $logs_table=$wpdb->prefix.'hck_ticket_logs';
    $notification_tables=hck_notification_transaction_tables(
        array($tickets_table,$messages_table,$logs_table),
        $customer_id<=0
    );
    if ($notification_tables===false) {
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        wp_send_json_error(array('message'=>'Ticket creation is temporarily unavailable because notification or guest-access storage is not transaction-ready.'),503);
    }
    foreach (array_unique(array_merge(array($tickets_table,$messages_table,$logs_table),$notification_tables)) as $transaction_table) {
        $table_status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
        if (!$table_status || strtolower((string)($table_status->Engine??''))!=='innodb') {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            error_log('[HCK] Create-on-behalf transaction blocked because '.$transaction_table.' is missing or not InnoDB.');
            wp_send_json_error(array('message'=>'Ticket creation is temporarily unavailable because ticket, audit or notification storage is not transaction-ready.'),503);
        }
    }

    $year=0; $sequence=0;
    $number=hck_generate_ticket_number('tc',$sequence,$year);
    $now=current_time('mysql');
    $row=array(
        'ticket_number'=>$number,'ticket_type'=>'tc','ticket_sequence'=>$sequence,
        'user_id'=>$customer_id,'customer_id'=>$customer_id?:null,
        'subject'=>$subject,'category'=>$category,'priority'=>$priority,'status'=>'open',
        'agent_id'=>$agent_id?:null,'assigned_to'=>$agent_id?:null,
        'customer_email'=>$email,'customer_name'=>$name,'source'=>'agent_created',
        'created_at'=>$now,'updated_at'=>$now
    );
    if ($wpdb->query('START TRANSACTION')===false) {
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        wp_send_json_error(array('message'=>'The database could not start a safe ticket creation. Please retry.'),503);
    }
    $inserted=$wpdb->insert($tickets_table,$row);
    if ($inserted!==1 || (int)$wpdb->insert_id<=0) {
        $error=(string)$wpdb->last_error;
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        error_log('[HCK] Create-on-behalf ticket insert failed: '.$error);
        wp_send_json_error(array('message'=>'Ticket could not be created. Please try again or contact an administrator.'),500);
    }
    $ticket_id=(int)$wpdb->insert_id;
    $message_saved=$wpdb->insert($messages_table,array(
        'ticket_id'=>$ticket_id,'user_id'=>$customer_id,'message'=>$message,
        'is_admin'=>0,'is_internal'=>0,'is_system'=>0,'sender_name'=>$name,
        'sender_type'=>'customer','created_at'=>$now
    ));
    $message_id=$message_saved===1?(int)$wpdb->insert_id:0;
    if (!$message_saved || !$message_id) {
        $error=(string)$wpdb->last_error;
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        error_log('[HCK] Create-on-behalf opening message failed: '.$error);
        wp_send_json_error(array('message'=>'Ticket was not created because its opening message could not be saved.'),500);
    }
    if (function_exists('hck_sla_initialize_ticket')) hck_sla_initialize_ticket($ticket_id);

    // Ticket, first transcript row and every eligible notification intent
    // commit as one unit. An outbox persistence failure rolls back the ticket.
    $customer_notice = function_exists('hck_notify_new_ticket_customer')
        ? hck_notify_new_ticket_customer($ticket_id,true)
        : true;
    $admin_notice = function_exists('hck_notify_new_ticket_admin')
        ? hck_notify_new_ticket_admin($ticket_id,true)
        : true;
    $agent_notice = ($agent_id && function_exists('hck_notify_agent_ticket_assigned'))
        ? hck_notify_agent_ticket_assigned($ticket_id,$agent_id,0,true)
        : true;
    if (is_wp_error($customer_notice) || is_wp_error($admin_notice) || is_wp_error($agent_notice)) {
        $notification_error = is_wp_error($customer_notice) ? $customer_notice : (is_wp_error($admin_notice) ? $admin_notice : $agent_notice);
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        error_log('[HCK Create On Behalf] Notification intent failed: ' . $notification_error->get_error_message());
        wp_send_json_error(array('message'=>'Ticket notifications could not be saved. No ticket was created. Please retry.'),503);
    }

    // The creation audit belongs to the same transaction as the ticket,
    // opening message and durable notification intents.
    $log_saved=$wpdb->insert($logs_table,array(
        'ticket_id'=>$ticket_id,
        'user_id'=>$actor,
        'action'=>'created_on_behalf',
        'details'=>'Ticket created on behalf of '.$name.' ('.$email.') by '.wp_get_current_user()->display_name.'.',
        'created_at'=>$now
    ),array('%d','%d','%s','%s','%s'));
    $log_id=$log_saved===1?(int)$wpdb->insert_id:0;
    if(!$log_saved || !$log_id) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
        error_log('[HCK Create On Behalf] Audit insert failed: '.$wpdb->last_error);
        wp_send_json_error(array('message'=>'Ticket creation audit could not be saved. No ticket was created.'),500);
    }

    $commit_result=$wpdb->query('COMMIT');
    if ($commit_result===false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error='';
        $verified_ticket=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$tickets_table} WHERE id=%d",$ticket_id));
        $ticket_error=(string)$wpdb->last_error;
        $wpdb->last_error='';
        $verified_message=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$messages_table} WHERE id=%d AND ticket_id=%d",$message_id,$ticket_id));
        $message_error=(string)$wpdb->last_error;
        $wpdb->last_error='';
        $verified_log=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$logs_table} WHERE id=%d AND ticket_id=%d AND action='created_on_behalf'",$log_id,$ticket_id));
        $log_error=(string)$wpdb->last_error;
        if ($ticket_error!=='' || $message_error!=='' || $log_error!=='' || (int)$verified_ticket!==$ticket_id || (int)$verified_message!==$message_id || (int)$verified_log!==$log_id) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
            wp_send_json_error(array('message'=>'The database could not confirm whether the ticket, opening message and audit entry were created. Refresh the ticket list before retrying.'),503);
        }
    }
    if ($has_capacity_lock) hck_release_agent_capacity_lock($agent_id);
    if ($agent_id && class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $agent_id));

    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket',$ticket_id);
        hck_cf_live_enqueue_record('hck_message',$message_id);
        hck_cf_live_enqueue_record('hck_log',$log_id);
    }
    if (!$agent_id && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'agent_created_ticket');

    wp_send_json_success(array(
        'message'=>'Ticket created successfully.',
        'ticket_id'=>$ticket_id,
        'ticket_number'=>$number,
        'redirect'=>hck_admin_url('view/'.$ticket_id.'/')
    ));
}
function hck_ajax_admin_change_priority() {
    if (!hck_is_agent()) wp_send_json_error(array('message' => 'Unauthorized'),403);
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $priority = sanitize_key(wp_unslash($_POST['priority'] ?? ''));
    if (!$ticket_id || !in_array($priority, hck_valid_priorities(), true)) {
        wp_send_json_error(array('message' => 'Choose a valid ticket and priority.'),400);
    }

    global $wpdb;
    $ticket_table = $wpdb->prefix . 'hck_tickets';
    $logs_table = $wpdb->prefix . 'hck_ticket_logs';
    foreach (array($ticket_table,$logs_table) as $transaction_table) {
        $wpdb->last_error = '';
        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
        if (!empty($wpdb->last_error) || !$table_status || strtolower((string)($table_status->Engine ?? '')) !== 'innodb') {
            wp_send_json_error(array('message'=>'Ticket priority changes are unavailable because ticket/audit storage is not transaction-ready. No change was made.'),503);
        }
    }

    $wpdb->last_error = '';
    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message'=>'A safe priority update could not be started. Please retry.'),503);
    }

    $locked_ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The ticket could not be locked safely. No priority change was made.'),503);
    }
    if (!$locked_ticket) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Ticket not found.'),404);
    }
    if (!empty($locked_ticket->merged_into)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Merged tickets are read-only.'),409);
    }
    // Re-evaluate ticket handling permission after acquiring the row lock so a
    // previous assignee cannot mutate priority after a concurrent transfer.
    if (!hck_user_can_handle_ticket($locked_ticket)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Only the current assigned agent can change this ticket priority.'),403);
    }

    $old_priority = (string)($locked_ticket->priority ?? '');
    if ($old_priority === $priority) {
        $wpdb->query('ROLLBACK');
        wp_send_json_success(array('message'=>'Priority unchanged'));
    }

    $now = current_time('mysql');
    $updated = $wpdb->update(
        $ticket_table,
        array('priority'=>$priority,'updated_at'=>$now),
        array('id'=>$ticket_id),
        array('%s','%s'),
        array('%d')
    );
    if ($updated !== 1) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Ticket priority could not be updated. Please retry.'),500);
    }

    $logged = $wpdb->insert($logs_table,array(
        'ticket_id'=>$ticket_id,
        'user_id'=>get_current_user_id(),
        'action'=>'priority_changed',
        'details'=>'Priority: '.$priority,
        'created_at'=>$now
    ),array('%d','%d','%s','%s','%s'));
    if (!$logged) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The priority audit entry could not be saved. No change was committed.'),500);
    }
    $log_id = (int)$wpdb->insert_id;

    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted = $wpdb->get_var($wpdb->prepare("SELECT priority FROM {$ticket_table} WHERE id=%d",$ticket_id));
        $ticket_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $audit_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$logs_table} WHERE id=%d AND ticket_id=%d AND action='priority_changed'",
            $log_id,$ticket_id
        ));
        if ($ticket_error !== '' || (string)$persisted !== $priority || (int)$audit_id !== $log_id) {
            wp_send_json_error(array('message'=>'The database could not confirm whether the priority change completed. Refresh the ticket before retrying.'),503);
        }
    }

    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket',$ticket_id);
        if ($log_id) hck_cf_live_enqueue_record('hck_log',$log_id);
    }
    wp_send_json_success(array('message'=>'Priority updated'));
}



// =============================================
// PHASE 2 - SAVE AGENT WORKLOAD CAPACITY
// =============================================
function hck_ajax_save_agent_capacity() {
    if (!hck_is_supervisor_user()) {
        wp_send_json_error(array('message' => 'Supervisor access required.'), 403);
    }
    check_ajax_referer('hck_nonce', 'nonce');
    $agent_id = absint($_POST['agent_id'] ?? 0);
    $capacity = absint($_POST['capacity'] ?? 0);
    $agent = $agent_id ? get_userdata($agent_id) : false;
    if (!$agent || $capacity < 1 || $capacity > 500) {
        wp_send_json_error(array('message' => 'Choose a valid agent and a capacity between 1 and 500.'), 400);
    }
    $staff_roles = array('administrator', 'shop_manager', 'hc_support_agent');
    $eligible = (bool)array_intersect($staff_roles, (array)$agent->roles) || user_can($agent_id, 'hc_manage_ai_escalations') || user_can($agent_id, 'hck_reply_tickets');
    if (!$eligible) wp_send_json_error(array('message' => 'This user is not an eligible support agent.'), 400);
    $saved = function_exists('hck_sync_agent_ticket_capacity')
        ? hck_sync_agent_ticket_capacity($agent_id, $capacity)
        : update_user_meta($agent_id, 'hck_agent_capacity', $capacity);
    if (!$saved && (int)get_user_meta($agent_id, 'hck_agent_capacity', true) !== $capacity) wp_send_json_error(array('message' => 'HCK ticket capacity could not be saved.'), 500);
    wp_send_json_success(array('message' => 'HCK ticket capacity updated.', 'capacity' => $capacity));
}

// =============================================
// PHASE 2 - ADD CUSTOMER-LEVEL INTERNAL NOTE
// =============================================
function hck_ajax_add_customer_note() {
    if (!hck_is_agent()) wp_send_json_error(array('message'=>'Unauthorized'),403);
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce','nonce');
    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $note = trim(sanitize_textarea_field(wp_unslash($_POST['note'] ?? '')));
    if (!$ticket_id || mb_strlen($note) < 3) wp_send_json_error(array('message'=>'Please enter a note with at least 3 characters.'),400);
    if (mb_strlen($note) > 5000) wp_send_json_error(array('message'=>'Customer notes cannot exceed 5,000 characters.'),400);

    global $wpdb;
    $tickets = $wpdb->prefix.'hck_tickets';
    $notes = $wpdb->prefix.'hck_customer_notes';
    foreach (array($tickets,$notes) as $transaction_table) {
        $wpdb->last_error = '';
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$transaction_table));
        if (!empty($wpdb->last_error) || !$status || strtolower((string)($status->Engine ?? '')) !== 'innodb') {
            wp_send_json_error(array('message'=>'Customer notes are unavailable because ticket/note storage is not transaction-ready. No note was saved.'),503);
        }
    }
    if ($wpdb->query('START TRANSACTION') === false) {
        wp_send_json_error(array('message'=>'A safe customer note save could not be started. Please retry.'),503);
    }
    $wpdb->last_error = '';
    $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The ticket could not be locked safely. No customer note was saved.'),503);
    }
    if (!$ticket) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Customer reference not found.'),404);
    }
    if (!empty($ticket->merged_into)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Merged tickets are read-only. Add customer notes from the consolidated ticket.'),409);
    }
    $uid = get_current_user_id();
    $is_supervisor = function_exists('hck_is_supervisor_user')
        ? hck_is_supervisor_user($uid)
        : (current_user_can('manage_options') || current_user_can('manage_woocommerce'));
    if (!$is_supervisor && hck_get_ticket_agent_id($ticket) !== $uid) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Only the current assigned agent or a supervisor can add customer notes.'),403);
    }
    $customer_uid = hck_get_ticket_user_id($ticket);
    $email = sanitize_email((string)($ticket->customer_email ?? ''));
    if (!$email && $customer_uid) $email = sanitize_email((string)hck_get_user_email($customer_uid));
    if (!$customer_uid && !is_email($email)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'This guest customer has no verified email. A customer-level note cannot be safely linked.'),400);
    }
    $now = current_time('mysql');
    $inserted = $wpdb->insert($notes,array(
        'customer_user_id'=>$customer_uid,'customer_email'=>$email,'note'=>$note,'created_by'=>$uid,'created_at'=>$now
    ),array('%d','%s','%s','%d','%s'));
    if (!$inserted) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'Could not save the customer note.'),500);
    }
    $note_id = (int)$wpdb->insert_id;
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted = $wpdb->get_row($wpdb->prepare("SELECT customer_user_id,customer_email,note,created_by,created_at FROM {$notes} WHERE id=%d",$note_id));
        if (!empty($wpdb->last_error) || !$persisted || (int)$persisted->customer_user_id !== $customer_uid
            || (string)$persisted->customer_email !== $email || (string)$persisted->note !== $note
            || (int)$persisted->created_by !== $uid || (string)$persisted->created_at !== $now) {
            wp_send_json_error(array('message'=>'The database could not confirm whether the customer note was saved. Refresh before retrying.'),503);
        }
    }

    if ($note_id && function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hck_customer_note',$note_id);
    $actor = wp_get_current_user();
    wp_send_json_success(array('message'=>'Internal customer note saved.','note'=>array(
        'id'=>$note_id,'note'=>$note,'created_by'=>$actor->display_name,'created_at'=>$now
    )));
}



function hck_ajax_save_sla_policy(){
    if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'Only administrators can change SLA policy.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $policy=array(); foreach(array('urgent','high','normal','low') as $p){foreach(array('first','resolve') as $k){$name=$p.'_'.$k;$v=isset($_POST[$name])?absint($_POST[$name]):0;if($v<5||$v>43200)wp_send_json_error(array('message'=>'All SLA targets must be between 5 and 43,200 minutes.'));$policy[$p][$k]=$v;} if($policy[$p]['resolve']<$policy[$p]['first'])wp_send_json_error(array('message'=>ucfirst($p).' resolution target must be equal to or greater than its first-response target.'));}
    update_option('hck_sla_policy',$policy,false); wp_send_json_success(array('message'=>'SLA policy saved.'));
}

// =============================================
// ADMIN - SAVE SETTINGS
// =============================================
function hck_ajax_save_settings() {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'Unauthorized'));
    check_ajax_referer('hck_nonce', 'nonce');

    global $wpdb;
    $table = $wpdb->prefix . 'hck_ticket_settings';
    $found_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found_table !== $table) {
        error_log('[HCK Settings] Settings table is unavailable: ' . $table . '. ' . $wpdb->last_error);
        wp_send_json_error(array('message' => 'HCK settings could not be saved because the settings table is unavailable. No settings were changed.'), 503);
    }

    $allowed = array(
        'hck_site_title', 'hck_support_email', 'hck_email_notifications',
        'hck_auto_close_enabled', 'hck_auto_close_days', 'hck_reminder_days', 'hck_reopen_window_days',
        'hck_max_attachment_size', 'hck_allowed_file_types', 'hck_primary_color', 'hck_ticket_categories',
        'hck_ticket_prefix','hck_ticket_suffix_tc','hck_ticket_suffix_hc','hck_helpcenter_category',
        // email templates
        'email_new_ticket_customer', 'email_new_ticket_customer_subject',
        'email_new_ticket_admin',    'email_new_ticket_admin_subject',
        'email_admin_reply',         'email_admin_reply_subject',
        'email_customer_reply',      'email_customer_reply_subject',
        'email_ticket_resolved',     'email_ticket_resolved_subject',
        'email_ticket_closed',       'email_ticket_closed_subject',
        'email_reminder',            'email_reminder_subject',
    );

    if (function_exists('hck_get_default_email_templates')) {
        foreach (array_keys(hck_get_default_email_templates()) as $template_key) {
            $allowed[] = $template_key;
            $allowed[] = $template_key . '_subject';
        }
        $allowed = array_values(array_unique($allowed));
    }

    $errors = array();
    // Validate ticket-number suffixes only when the Identity section submits them.
    // An unrelated General, Category, or Attachment save must not be blocked by
    // an older suffix configuration that the current form cannot edit.
    $identity_suffixes_submitted = isset($_POST['hck_ticket_suffix_tc']) || isset($_POST['hck_ticket_suffix_hc']);
    if ($identity_suffixes_submitted) {
        $tc_suffix = strtoupper(preg_replace('/[^A-Z0-9-]/i','',sanitize_text_field(wp_unslash($_POST['hck_ticket_suffix_tc'] ?? hck_get_setting('hck_ticket_suffix_tc','TC')))));
        $hc_suffix = strtoupper(preg_replace('/[^A-Z0-9-]/i','',sanitize_text_field(wp_unslash($_POST['hck_ticket_suffix_hc'] ?? hck_get_setting('hck_ticket_suffix_hc','HC')))));
        if ($tc_suffix === '' || $hc_suffix === '' || $tc_suffix === $hc_suffix) {
            wp_send_json_error(array('message'=>'Ticket Center and HelpCenter suffixes must both be filled in and must be different.'));
        }
    }

    // Validate the effective Automation values before writing any setting.
    // This endpoint previously checked reminder/auto-close ordering after the
    // writes, which returned an error while leaving the invalid combination saved.
    $automation_submitted = isset($_POST['hck_auto_close_enabled']) || isset($_POST['hck_auto_close_days']) || isset($_POST['hck_reminder_days']);
    if ($automation_submitted) {
        $current_auto_close = (string) hck_get_setting('hck_auto_close_enabled', '1') === '1';
        $auto_close_enabled = isset($_POST['hck_auto_close_enabled'])
            ? ((string) wp_unslash($_POST['hck_auto_close_enabled']) === '1')
            : $current_auto_close;
        $close_days = isset($_POST['hck_auto_close_days'])
            ? max(1, min(90, absint(wp_unslash($_POST['hck_auto_close_days']))))
            : max(1, min(90, absint(hck_get_setting('hck_auto_close_days', '7'))));
        $reminder_days = isset($_POST['hck_reminder_days'])
            ? max(1, min(30, absint(wp_unslash($_POST['hck_reminder_days']))))
            : max(1, min(30, absint(hck_get_setting('hck_reminder_days', '3'))));
        if ($auto_close_enabled && $reminder_days >= $close_days) {
            wp_send_json_error(array('message' => 'The reminder should be sent before the auto-close day (reminder: ' . $reminder_days . ', auto-close: ' . $close_days . '). No settings were changed.'));
        }
    }

    foreach ($allowed as $key) {
        if (!isset($_POST[$key])) continue;
        $raw = wp_unslash($_POST[$key]);

        if (strpos($key, '_subject') !== false) {
            $value = sanitize_text_field($raw);
        } elseif (strpos($key, 'email_') === 0) {
            $value = wp_kses_post($raw);
        } elseif ($key === 'hck_support_email') {
            $value = sanitize_email($raw);
            if (!is_email($value)) { $errors[] = 'Support email is not a valid address'; continue; }
        } elseif ($key === 'hck_primary_color') {
            $value = sanitize_hex_color($raw);
            if (!$value) { $errors[] = 'Primary colour must be a hex value like #6366F1'; continue; }
        } elseif ($key === 'hck_auto_close_days') {
            $value = (string) max(1, min(90, absint($raw)));
        } elseif ($key === 'hck_reminder_days') {
            $value = (string) max(1, min(30, absint($raw)));
        } elseif ($key === 'hck_reopen_window_days') {
            $reopen_days = max(1, min(90, absint($raw)));
            update_option('hck_reopen_window_days', $reopen_days);
            $saved_reopen_days = get_option('hck_reopen_window_days', null);
            if ($saved_reopen_days === null || (int) $saved_reopen_days !== $reopen_days) {
                error_log('[HCK Settings] Could not verify hck_reopen_window_days after saving: ' . $wpdb->last_error);
                $errors[] = 'The reopen window could not be verified after saving.';
            }
            continue;
        } elseif ($key === 'hck_max_attachment_size') {
            $value = (string) max(1, min(100, absint($raw)));
        } elseif ($key === 'hck_email_notifications' || $key === 'hck_auto_close_enabled') {
            $value = ($raw === '1' || $raw === 1) ? '1' : '0';
        } elseif ($key === 'hck_allowed_file_types') {
            $types = array_filter(array_map(function ($t) {
                return preg_replace('/[^a-z0-9]/', '', strtolower(trim($t)));
            }, explode(',', $raw)));
            $types = array_diff($types, hck_blocked_extensions());
            $value = implode(',', array_unique($types));
            if ($value === '') { $errors[] = 'Allowed file types cannot be empty (executable types are always blocked)'; continue; }
        } elseif (in_array($key,array('hck_ticket_prefix','hck_ticket_suffix_tc','hck_ticket_suffix_hc'),true)) {
            $value = strtoupper(preg_replace('/[^A-Z0-9-]/i','',sanitize_text_field($raw)));
            if ($key==='hck_ticket_prefix' && $value==='') { $errors[]='Ticket prefix cannot be empty'; continue; }
        } elseif ($key === 'hck_helpcenter_category') {
            $value = sanitize_title($raw);
        } elseif ($key === 'hck_ticket_categories') {
            $value = sanitize_text_field($raw);
            if (empty(array_filter(array_map('trim', explode(',', $value))))) {
                $errors[] = 'Add at least one ticket category'; continue;
            }
        } else {
            $value = sanitize_text_field($raw);
        }

        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE setting_key = %s", $key));
        if ($wpdb->last_error !== '') {
            error_log('[HCK Settings] Could not check whether setting ' . sanitize_key($key) . ' exists: ' . $wpdb->last_error);
            $errors[] = 'Could not verify the existing value for ' . sanitize_key($key) . '.';
            continue;
        }
        if ($exists) {
            $write_result = $wpdb->update($table, array('setting_value' => $value), array('setting_key' => $key));
        } else {
            $write_result = $wpdb->insert($table, array('setting_key' => $key, 'setting_value' => $value));
        }
        wp_cache_delete('hck_setting_' . sanitize_key($key), 'hck');
        if ($write_result === false) {
            error_log('[HCK Settings] Could not write setting ' . sanitize_key($key) . ': ' . $wpdb->last_error);
            $errors[] = 'Could not save ' . sanitize_key($key) . '.';
            continue;
        }
        $saved_value = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM $table WHERE setting_key = %s LIMIT 1", $key));
        if ($wpdb->last_error !== '' || $saved_value === null || (string) $saved_value !== (string) $value) {
            error_log('[HCK Settings] Could not verify setting ' . sanitize_key($key) . ' after saving: ' . $wpdb->last_error);
            $errors[] = 'The saved value for ' . sanitize_key($key) . ' could not be verified.';
            continue;
        }
    }

    // Apply configured HelpCenter category and regenerate all historical numbers when format changes.
    $number_keys=array('hck_ticket_prefix','hck_ticket_suffix_tc','hck_ticket_suffix_hc');
    $number_changed=false; foreach($number_keys as $nk) if(isset($_POST[$nk])) $number_changed=true;
    if($number_changed && function_exists('hck_regenerate_all_ticket_numbers')) {
        if(!hck_regenerate_all_ticket_numbers()) $errors[]='Ticket numbering settings were saved, but existing ticket numbers could not all be updated. Please retry and check the database log.';
    }



    if (!empty($errors)) {
        wp_send_json_error(array('message' => 'Saved with warnings: ' . implode('; ', $errors)));
    }
    wp_send_json_success(array('message' => 'Settings saved'));
}


// =============================================
// ADMIN REPLY (wrapper — for admin-side reply form)
// =============================================
function hck_ajax_admin_reply() {
    if (!hck_is_agent()) wp_send_json_error(array('message' => 'Unauthorized'));
    hck_ajax_send_reply();
}

// =============================================
// AI HANDOVER SUMMARY — INDIVIDUAL TICKET VIEW
// =============================================
function hck_generate_ticket_ai_summary_background($ticket_id) {
    $ticket_id=absint($ticket_id); if(!$ticket_id || !class_exists('HC_AI') || !method_exists('HC_AI','chat_model')) return;
    $ticket=hck_get_ticket($ticket_id); if(!$ticket || !in_array((string)$ticket->status,array('resolved','closed'),true)) return;
    $summary_basis_updated=(string)($ticket->updated_at??'');
    $messages=function_exists('hck_get_messages')?hck_get_messages($ticket_id,true):array(); $lines=array();
    foreach((array)$messages as $m){$body=trim(wp_strip_all_tags((string)($m->message??'')));if($body==='')continue;$internal=!empty($m->is_internal)?'Internal note':'Public message';$sender=!empty($m->sender_name)?(string)$m->sender_name:(!empty($m->is_admin)?'Support agent':'Customer');$lines[]='['.(string)($m->created_at??'').'] '.$internal.' — '.$sender.': '.$body;}
    $transcript=implode("\n",array_slice($lines,-180));
    $prompt="Create a complete, concise internal case summary in Markdown with exactly these sections: ## Customer's original issue, ## Investigation and agent actions, ## Final resolution and outcome, ## Outstanding items. Begin with what the customer contacted support about. Describe what the agent actually investigated, verified, explained, requested or changed. State exactly what finally happened and distinguish completed actions from promises. If the transcript does not confirm a final outcome, write **No final resolution was recorded** and state what remains pending. Never assume the customer is satisfied or the issue is fixed. Include exact ticket/order references, product names, amounts and dates only when present. Internal notes are staff-only evidence; do not describe them as customer-facing statements. Use only verified facts and never invent an action or resolution.\n\nTicket: ".(function_exists('hck_get_ticket_number')?hck_get_ticket_number($ticket):'#'.$ticket_id)."\nSubject: ".(string)$ticket->subject."\nCustomer: ".(string)($ticket->customer_name??'Not recorded')."\nStatus: ".(string)$ticket->status."\n\nChronological conversation:\n".$transcript;
    try{$summary=HC_AI::chat_model(array(array('role'=>'system','content'=>'You are a precise internal support case analyst. Produce a factual Markdown summary only. Do not write to the customer. Do not invent missing information.'),array('role'=>'user','content'=>$prompt)));}
    catch(Throwable $e){error_log('[HCK] Background AI summary failed for ticket '.$ticket_id.': '.$e->getMessage());return;}
    if(is_wp_error($summary)||!is_string($summary)||trim($summary)===''){error_log('[HCK] Background AI summary returned no content for ticket '.$ticket_id);return;}
    $fresh_ticket=hck_get_ticket($ticket_id);
    if(!$fresh_ticket || !in_array((string)$fresh_ticket->status,array('resolved','closed'),true) || (string)($fresh_ticket->updated_at??'')!==$summary_basis_updated){error_log('[HCK] Discarded stale AI summary for ticket '.$ticket_id.' because the ticket changed during generation.');return;}
    update_option('hck_ticket_ai_summary_'.$ticket_id,array('summary'=>mb_substr(trim($summary),0,10000),'generated_at'=>current_time('mysql'),'source'=>'closed_ticket_background'),false);
}

function hck_ajax_generate_ticket_ai_summary() {
    if (!hck_is_agent() || current_user_can('manage_options') || current_user_can('manage_woocommerce')) wp_send_json_error(array('message'=>'Only support agents can generate ticket summaries.'),403);
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce','nonce');
    $ticket_id=absint($_POST['ticket_id']??0);
    if(!$ticket_id) wp_send_json_error(array('message'=>'Invalid ticket ID.'),400);
    $ticket=hck_get_ticket($ticket_id);
    if(!$ticket) wp_send_json_error(array('message'=>'Ticket not found.'),404);
    if(!hck_user_can_handle_ticket($ticket)) wp_send_json_error(array('message'=>'Only the assigned support agent can generate this summary.'),403);
    // AI summaries are available to authorized support staff whenever the AI provider is configured.
    if(!class_exists('HC_AI') || !method_exists('HC_AI','chat_model')) wp_send_json_error(array('message'=>'The HelpCenter AI provider is not available. Check that AI is configured and enabled.'),503);
    $messages=function_exists('hck_get_messages')?hck_get_messages($ticket_id,true):array();
    $lines=array();
    foreach((array)$messages as $m){
        $body=trim(wp_strip_all_tags((string)($m->message??'')));
        if($body==='') continue;
        $internal=!empty($m->is_internal)?'Internal note':'Public message';
        $sender=!empty($m->sender_name)?(string)$m->sender_name:(!empty($m->is_admin)?'Support agent':'Customer');
        $lines[]='['.(string)($m->created_at??'').'] '.$internal.' — '.$sender.': '.$body;
    }
    if(!$lines && trim((string)$ticket->subject)==='') wp_send_json_error(array('message'=>'There is not enough ticket information to summarize.'),400);
    $transcript=implode("\n",array_slice($lines,-180));
    $customer=trim((string)($ticket->customer_name??''));
    $prompt="Create a complete, concise internal case summary in Markdown with exactly these sections: ## Customer's original issue, ## Investigation and agent actions, ## Final resolution and outcome, ## Outstanding items. Start by stating what the customer contacted support about. Explain what the agent actually checked, verified, explained, requested or changed. State what finally happened and distinguish completed actions from promises. If no final outcome is confirmed, write **No final resolution was recorded** and identify what remains pending. Never claim the issue is fixed or the customer is satisfied without transcript evidence. Include exact ticket/order IDs, products, amounts, dates and reference numbers only when present. Treat internal notes as staff-only evidence, not customer-facing statements. Use only verified transcript facts and never invent details.\n\nTicket number: ".(function_exists('hck_get_ticket_number')?hck_get_ticket_number($ticket):'#'.$ticket_id)."\nSubject: ".(string)$ticket->subject."\nCustomer: ".($customer!==''?$customer:'Not recorded')."\nCategory: ".(string)($ticket->category??'')."\nPriority: ".(string)($ticket->priority??'')."\nStatus: ".(string)($ticket->status??'')."\nSource: ".(string)($ticket->source??'')."\n\nChronological ticket conversation:\n".$transcript;
    try {
        $summary=HC_AI::chat_model(array(
            array('role'=>'system','content'=>'You are a precise internal customer-support case analyst. Produce a factual Markdown handover summary only. Do not write a customer reply. Do not invent missing details.'),
            array('role'=>'user','content'=>$prompt)
        ));
    } catch(Throwable $e) {
        error_log('[HCK] AI ticket summary exception for ticket '.$ticket_id.': '.$e->getMessage());
        wp_send_json_error(array('message'=>'The AI provider failed while generating the summary. Check the HelpCenter PHP error log.'),502);
    }
    if(is_wp_error($summary)||!is_string($summary)||trim($summary)==='') {
        $reason=is_wp_error($summary)?$summary->get_error_message():'The AI provider returned an empty summary.';
        error_log('[HCK] AI ticket summary provider error for ticket '.$ticket_id.': '.$reason);
        wp_send_json_error(array('message'=>$reason),502);
    }
    $summary=mb_substr(trim($summary),0,10000);
    $generated=current_time('mysql');
    update_option('hck_ticket_ai_summary_'.$ticket_id,array('summary'=>$summary,'generated_at'=>$generated),false);
    wp_send_json_success(array('summary'=>$summary,'generated_at'=>$generated));
}

// =============================================
// UPLOAD FILE (shared / legacy)
// =============================================
function hck_ajax_upload_file() {
    // This old generic uploader does not bind a file to a ticket or attachment
    // row, so it can leave untracked local/R2 objects behind. The active
    // customer and Agent Desk flows use hck_upload_temp, which verifies ticket
    // ownership and records the attachment before returning its identifier.
    check_ajax_referer('hck_nonce', 'nonce');
    wp_send_json_error(array(
        'message' => 'This legacy uploader is disabled. Upload the file from the ticket conversation so it can be securely linked to the correct ticket.'
    ), 410);
}

// =============================================
// TEMP UPLOAD — pre-upload files before message send
// =============================================
function hck_ajax_upload_temp() {
    check_ajax_referer('hck_nonce', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $user_id = (int) get_current_user_id();
    $is_agent_upload = $ticket_id > 0 && $user_id > 0 && hck_is_agent();
    if ($is_agent_upload) hck_require_agent_queue_write_access('hck');

    if ($ticket_id > 0) {
        $ticket = hck_get_ticket($ticket_id);

        if (!$ticket) {
            wp_send_json_error(array('message' => 'Ticket not found.'), 404);
        }
        if (!empty($ticket->merged_into)) {
            wp_send_json_error(array('message' => 'This ticket was merged and is read-only. Please use the consolidated ticket.'), 409);
        }
        $is_staff_upload = $is_agent_upload;
        if (!$is_staff_upload && in_array((string)$ticket->status, array('closed', 'resolved'), true)) {
            wp_send_json_error(array('message' => 'This ticket is closed or resolved. Please request reopening before uploading a reply attachment.'), 409);
        }

        if ($user_id > 0) {
            if ($is_agent_upload) {
                if (!hck_user_can_handle_ticket($ticket, $user_id)) {
                    wp_send_json_error(array('message' => 'You cannot upload files to this ticket.'), 403);
                }
            } elseif ((int) hck_get_ticket_user_id($ticket) !== $user_id) {
                wp_send_json_error(array('message' => 'Access denied.'), 403);
            }
        } else {
            if ((int) hck_guest_session_ticket_id($ticket_id) !== $ticket_id) {
                wp_send_json_error(array('message' => 'Please verify your ticket email access first.'), 403);
            }
        }
    } else {
        // Creating a new ticket is a logged-in customer workflow.
        // Anonymous uploads must always be associated with an existing,
        // OTP-verified ticket.
        if ($user_id <= 0 || hck_is_agent()) {
            wp_send_json_error(array('message' => 'Please sign in or verify your ticket access first.'), 403);
        }
    }

    if (empty($_FILES['file'])) {
        wp_send_json_error(array('message' => 'No file'));
    }

    $up = hck_handle_upload($_FILES['file']);
    if (is_wp_error($up)) {
        wp_send_json_error(array('message' => $up->get_error_message()), 400);
    }
    if (!is_array($up)) {
        wp_send_json_error(array('message' => 'The file could not be uploaded.'), 400);
    }
    if (isset($up['error'])) {
        $http_status = !empty($up['status']) ? absint($up['status']) : 400;
        wp_send_json_error(array('message' => (string)$up['error']), $http_status);
    }

    global $wpdb;
    $table = $wpdb->prefix . 'hck_ticket_attachments';
    $owns_transaction = false;

    // Storage can take long enough for a supervisor to transfer the ticket.
    // Recheck the current assignment at the attachment write boundary.
    if ($is_agent_upload) {
        if ($wpdb->query('START TRANSACTION') === false) {
            hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
            wp_send_json_error(array('message'=>'The upload could not be registered safely. Please retry.'),500);
        }
        $owns_transaction = true;
        $wpdb->last_error = '';
        $locked_ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
            wp_send_json_error(array('message'=>'The ticket assignment could not be checked safely. Please retry.'),503);
        }
        if (!$locked_ticket || !hck_user_can_handle_ticket($locked_ticket,$user_id)) {
            $wpdb->query('ROLLBACK');
            hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
            wp_send_json_error(array('message'=>'This ticket was transferred or closed before the file could be attached. Refresh the Agent Desk.'),403);
        }
    }

    // New-ticket uploads remain unattached. Existing-ticket uploads
    // are bound to their authorized ticket immediately.
    $inserted = $wpdb->insert($table, array(
        'ticket_id'   => $ticket_id,
        'message_id'  => 0,
        'filename'    => $up['filename'],
        'file_path'   => $up['file_path'],
        'file_size'   => $up['file_size'],
        'file_type'   => $up['file_type'],
        'uploaded_by' => $user_id,
        'created_at'  => current_time('mysql'),
    ));

    if (!$inserted) {
        if ($owns_transaction) $wpdb->query('ROLLBACK');
        // A failed INSERT result can be ambiguous for either storage backend.
        // The shared cleanup helper first confirms no committed row owns the
        // stored path, then deletes only the canonical private local file or
        // a reference-checked staged R2 object.
        hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
        wp_send_json_error(array('message' => 'The file was uploaded but could not be registered. Please retry.'));
    }

    $attachment_id = (int) $wpdb->insert_id;
    // Keep the Cloudflare mirror intent atomic with agent attachment registration.
    if ($owns_transaction && function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled()
        && function_exists('hck_cf_live_enqueue_record')
        && hck_cf_live_enqueue_record('hck_attachment', $attachment_id) === false) {
        $wpdb->query('ROLLBACK');
        hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
        wp_send_json_error(array('message'=>'The attachment could not be queued for ticket synchronisation. Please retry.'),503);
    }

    if ($owns_transaction && $wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted_attachment = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE id=%d",
            $attachment_id
        ));
        if (!(int) $persisted_attachment) {
            hck_cleanup_failed_agent_upload_file((string) $up['file_path']);
        }
        wp_send_json_error(array('message'=>'The attachment registration could not be confirmed. Refresh the ticket before retrying.'),503);
    }

    // The attachment row is now a durable owner of the R2 object. Retire
    // its temporary-orphan record; if this fails, the cleanup job will observe
    // the committed attachment reference and remove only the tracker row.
    if (strpos((string)$up['file_path'], 'r2://') === 0 && function_exists('hck_r2_untrack_staged')) {
        hck_r2_untrack_staged(substr((string)$up['file_path'], 5));
    }

    // Return only the upload metadata required by the customer composer.
    // The storage path (local path or private R2 key) stays server-side.
    wp_send_json_success(array(
        'attachment_id' => $attachment_id,
        'filename'      => $up['filename'],
        'file_size'     => $up['file_size'],
        'file_type'     => $up['file_type'],
    ));
}

// =============================================
// PREVIEW EMAIL TEMPLATE
// =============================================
function hck_ajax_preview_email() {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'Unauthorized'));
    check_ajax_referer('hck_nonce', 'nonce');

    $key     = sanitize_text_field(wp_unslash($_POST['template'] ?? ''));
    $body    = wp_kses_post(wp_unslash($_POST['body'] ?? ''));
    $subject = sanitize_text_field(wp_unslash($_POST['subject'] ?? ''));

    $tags = array(
        '{ticket_number}'  => 'TKT-2026-000042',
        '{ticket_subject}' => 'Product arrived damaged',
        '{ticket_id}'      => '42',
        '{customer_name}'  => 'John Smith',
        '{customer_email}' => 'john@example.com',
        '{site_name}'      => hck_get_setting('hck_site_title', get_bloginfo('name')),
        '{status}'         => 'Open',
        '{priority}'       => 'Normal',
        '{category}'       => 'Order',
        '{admin_name}'     => 'Support Team',
        '{agent_name}'     => 'Assigned Agent',
        '{reply}'          => 'Thanks for reaching out. We will look into this.',
        '{ticket_url}'     => hck_customer_url('view/42/'),
        '{admin_url}'      => hck_admin_url('view/42/'),
        '{create_url}'     => hck_customer_url('create/'),
        '{order_id}'       => '#3812',
        '{order_details}'  => '',
        '{rating}'         => '5',
        '{current_date}'   => date('F j, Y'),
        '{current_time}'   => date('g:i A'),
        '{days_inactive}'  => '3',
        '{days_remaining}' => '4',
        '{verification_code}' => '482913',
        '{reset_url}' => add_query_arg(array('key'=>'SAMPLE-RESET-KEY','login'=>'john'), hck_customer_url('reset-password/')),
        '{reason}' => 'The customer has requested assistance with this ticket.',
        '{followup_reason}' => 'Our support team has moved your conversation to a follow-up ticket.',
        '{source_ticket_number}' => 'HCK-2026-000041',
        '{target_ticket_number}' => 'HCK-2026-000042',
        '{sla_label}' => 'First-response SLA breached',
    );

    $rendered_body    = hck_replace_email_tags($body, $tags);
    $rendered_subject = hck_replace_email_tags($subject, $tags);

    wp_send_json_success(array(
        'subject' => $rendered_subject,
        'body'    => $rendered_body,
    ));
}
