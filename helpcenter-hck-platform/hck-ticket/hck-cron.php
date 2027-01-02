<?php
/**
 * HCK Ticket System - Scheduled maintenance
 *
 * Makes the Settings page real:
 *   - "Send reminder after (days)": emails the customer when staff replied and nothing came back.
 *   - "Auto-close inactive tickets" / "Auto-close after (days)": closes tickets waiting on the
 *     customer, and resolved tickets nobody rated or reopened.
 * Also removes expired guest access credentials and uploads that were never attached to a message.
 */

if (!defined('ABSPATH')) exit;

add_action('hck_daily_maintenance', 'hck_run_maintenance');

/**
 * Delete expired anonymous ticket credentials in bounded batches.
 *
 * This never removes ticket, message or audit history. Merged-ticket guest
 * sessions remain available for read-only history until their own expiry.
 */
function hck_cleanup_expired_guest_credentials_batch($limit = 500) {
    global $wpdb;
    $limit = max(1, min(1000, absint($limit)));
    $now = current_time('mysql');
    $tables = array(
        'guest sessions' => $wpdb->prefix . 'hck_guest_sessions',
        'guest access tokens' => $wpdb->prefix . 'hck_guest_access_tokens',
    );
    $result = array('deleted' => 0, 'remaining' => false, 'failed' => false);

    foreach ($tables as $label => $table) {
        $wpdb->last_error = '';
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE expires_at <= %s ORDER BY expires_at ASC LIMIT %d",
            $now,
            $limit
        ));
        if ($deleted === false || !empty($wpdb->last_error)) {
            error_log('[HCK Maintenance] Expired ' . $label . ' cleanup failed: ' . $wpdb->last_error);
            $result['failed'] = true;
            continue;
        }

        $result['deleted'] += (int) $deleted;
        if ((int) $deleted >= $limit) $result['remaining'] = true;
    }

    return $result;
}

function hck_run_expired_guest_credential_cleanup_batch() {
    $result = hck_cleanup_expired_guest_credentials_batch(500);
    if (!empty($result['failed'])) return;

    // Continue large backlogs without making the daily maintenance request heavy.
    if (!empty($result['remaining']) && !wp_next_scheduled('hck_expired_guest_credential_cleanup_batch')) {
        wp_schedule_single_event(time() + 60, 'hck_expired_guest_credential_cleanup_batch');
    }
}
add_action('hck_expired_guest_credential_cleanup_batch', 'hck_run_expired_guest_credential_cleanup_batch');

function hck_dispatch_unassigned_tickets_cron() {
    if (function_exists('hck_dispatch_unassigned_tickets')) {
        hck_dispatch_unassigned_tickets(20, 'minute_cron');
    }
}
add_action('hck_auto_assign_unassigned_tickets', 'hck_dispatch_unassigned_tickets_cron');

function hck_add_cron_schedules($schedules) {
    if (!isset($schedules['hck_every_minute'])) {
        $schedules['hck_every_minute'] = array('interval' => 60, 'display' => 'Once every minute');
    }
    return $schedules;
}
add_filter('cron_schedules', 'hck_add_cron_schedules');

function hck_schedule_cron() {
    if (!wp_next_scheduled('hck_daily_maintenance')) {
        wp_schedule_event(time() + 300, 'daily', 'hck_daily_maintenance');
    }
    // Recovery pass for unassigned tickets: event-driven dispatch handles new
    // tickets and agent availability immediately; this catches missed events.
    if (!wp_next_scheduled('hck_auto_assign_unassigned_tickets')) {
        wp_schedule_event(time() + 60, 'hck_every_minute', 'hck_auto_assign_unassigned_tickets');
    }
}

function hck_unschedule_cron() {
    wp_clear_scheduled_hook('hck_daily_maintenance');
    wp_clear_scheduled_hook('hck_auto_assign_unassigned_tickets');
    wp_clear_scheduled_hook('hck_expired_guest_credential_cleanup_batch');
}
// Scheduled jobs are cleared only when the support plugin itself is deactivated.

function hck_run_maintenance() {
    update_option('hck_daily_maintenance_last_run', current_time('mysql'), false);
    global $wpdb;
    $t = $wpdb->prefix . 'hck_tickets';

    $enabled     = (hck_get_setting('hck_auto_close_enabled', '1') === '1');
    $close_days  = max(1, (int) hck_get_setting('hck_auto_close_days', '7'));
    $remind_days = max(1, (int) hck_get_setting('hck_reminder_days', '3'));
    $now_ts      = current_time('timestamp');

    if ($enabled) {
        // ---- 1. Reminders (staff replied, customer silent) ----
        if ($remind_days < $close_days) {
            $cut = date('Y-m-d H:i:s', $now_ts - ($remind_days * DAY_IN_SECONDS));
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM {$t}
                 WHERE status = 'awaiting_reply' AND reminder_sent_at IS NULL AND updated_at <= %s",
                $cut
            ));
            foreach ((array) $ids as $tid) {
                $tid = (int) $tid;
                $sent = function_exists('hck_notify_reminder') ? hck_notify_reminder($tid, $remind_days, $close_days - $remind_days) : false;
                if ($sent === true) {
                    $wpdb->update($t, array('reminder_sent_at' => current_time('mysql')), array('id' => $tid));
                    hck_add_log($tid, 0, 'reminder_sent', 'Reminder saved to the durable email outbox after ' . $remind_days . ' day(s) without a reply; delivery worker will retry transient failures.');
                } else {
                    hck_add_log($tid, 0, 'reminder_failed', 'Reminder was not confirmed by the configured mail transport; it remains eligible for retry.');
                }
            }
        }

        // ---- 2. Auto-close ----
        $cut = date('Y-m-d H:i:s', $now_ts - ($close_days * DAY_IN_SECONDS));
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$t}
             WHERE status IN ('awaiting_reply', 'resolved') AND updated_at <= %s",
            $cut
        ));

        if (!empty($ids)) {
            $message_table = $wpdb->prefix . 'hck_ticket_messages';
            $logs_table = $wpdb->prefix . 'hck_ticket_logs';
            $auto_close_transaction_ready = true;

            // Ticket, system message, audit log and any active notification outboxes
            // must participate in the same transaction.
            $auto_close_tables = hck_notification_transaction_tables(array($t, $message_table, $logs_table), true);
            if ($auto_close_tables === false) {
                error_log('[HCK Maintenance] Auto-close skipped because notification storage is not transaction-ready.');
                $auto_close_transaction_ready = false;
            }
            foreach ((array)$auto_close_tables as $transaction_table) {
                $table_status = $wpdb->get_row($wpdb->prepare(
                    'SHOW TABLE STATUS WHERE Name = %s',
                    $transaction_table
                ));
                if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
                    error_log('[HCK Maintenance] Auto-close skipped: ' . $transaction_table . ' is missing or not using InnoDB.');
                    $auto_close_transaction_ready = false;
                    break;
                }
            }

            if ($auto_close_transaction_ready) {
                foreach ((array) $ids as $tid) {
                    $tid = (int) $tid;
                    if ($tid <= 0) continue;

                    if ($wpdb->query('START TRANSACTION') === false) {
                        error_log('[HCK Maintenance] Auto-close could not start a transaction for ticket #' . $tid . '.');
                        continue;
                    }

                    // The candidate list can become stale while a customer or agent is replying.
                    // Recheck both state and inactivity cutoff after acquiring the ticket row lock.
                    $wpdb->last_error = '';
                    $locked_ticket = $wpdb->get_row($wpdb->prepare(
                        "SELECT id, status, updated_at
                         FROM {$t}
                         WHERE id = %d
                           AND status IN ('awaiting_reply', 'resolved')
                           AND updated_at <= %s
                         LIMIT 1 FOR UPDATE",
                        $tid,
                        $cut
                    ));
                    $lock_error = (string) $wpdb->last_error;
                    if (!$locked_ticket) {
                        $wpdb->query('ROLLBACK');
                        if ($lock_error !== '') {
                            error_log('[HCK Maintenance] Auto-close ticket lock failed for #' . $tid . ': ' . $lock_error);
                        }
                        continue;
                    }

                    $now = current_time('mysql');
                    $ticket_updated = $wpdb->update(
                        $t,
                        array('status' => 'closed', 'closed_at' => $now, 'updated_at' => $now),
                        array('id' => $tid, 'status' => $locked_ticket->status, 'updated_at' => $locked_ticket->updated_at)
                    );
                    if ($ticket_updated !== 1) {
                        $update_error = (string) $wpdb->last_error;
                        $wpdb->query('ROLLBACK');
                        error_log('[HCK Maintenance] Auto-close status write failed for #' . $tid . ': ' . $update_error);
                        continue;
                    }

                    $message_saved = $wpdb->insert($message_table, array(
                        'ticket_id' => $tid,
                        'user_id' => 0,
                        'message' => 'Ticket closed automatically after ' . $close_days . ' days of inactivity.',
                        'is_admin' => 0,
                        'is_system' => 1,
                        'created_at' => $now,
                    ));
                    if ($message_saved !== 1) {
                        $message_error = (string) $wpdb->last_error;
                        $wpdb->query('ROLLBACK');
                        error_log('[HCK Maintenance] Auto-close system message failed for #' . $tid . ': ' . $message_error);
                        continue;
                    }
                    $message_id = (int) $wpdb->insert_id;

                    $log_saved = $wpdb->insert($logs_table, array(
                        'ticket_id' => $tid,
                        'user_id' => 0,
                        'action' => 'auto_closed',
                        'details' => 'Closed after ' . $close_days . ' days of inactivity',
                        'created_at' => $now,
                    ));
                    if ($log_saved !== 1) {
                        $log_error = (string) $wpdb->last_error;
                        $wpdb->query('ROLLBACK');
                        error_log('[HCK Maintenance] Auto-close audit write failed for #' . $tid . ': ' . $log_error);
                        continue;
                    }
                    $log_id = (int) $wpdb->insert_id;

                    // Persist customer email/push intent in the same transaction
                    // as the automatic close and its system/audit records. A
                    // failed eligible enqueue leaves the ticket eligible for
                    // a later maintenance retry instead of closing silently.
                    $notification_result = function_exists('hck_notify_ticket_closed')
                        ? hck_notify_ticket_closed($tid, $log_id, true)
                        : true;
                    if (is_wp_error($notification_result)) {
                        $wpdb->query('ROLLBACK');
                        error_log('[HCK Maintenance] Auto-close notification intent failed for #' . $tid . ': ' . $notification_result->get_error_message());
                        continue;
                    }

                    $commit_result = $wpdb->query('COMMIT');
                    if ($commit_result === false) {
                        // Roll back any still-open transaction, then verify durable markers.
                        $wpdb->query('ROLLBACK');
                        $verify_status = (string) $wpdb->get_var($wpdb->prepare(
                            "SELECT status FROM {$t} WHERE id = %d",
                            $tid
                        ));
                        $verify_message = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT id FROM {$message_table} WHERE id = %d AND ticket_id = %d",
                            $message_id,
                            $tid
                        ));
                        $verify_log = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT id FROM {$logs_table} WHERE id = %d AND ticket_id = %d AND action = %s",
                            $log_id,
                            $tid,
                            'auto_closed'
                        ));
                        if ($verify_status !== 'closed' || !$verify_message || !$verify_log) {
                            error_log('[HCK Maintenance] Auto-close commit could not be confirmed for #' . $tid . '.');
                            continue;
                        }
                    }

                    // Queue mirrors and external side effects only after durable closure.
                    if (function_exists('hck_cf_live_enqueue_record')) {
                        hck_cf_live_enqueue_record('hck_ticket', $tid);
                        hck_cf_live_enqueue_record('hck_message', $message_id);
                        hck_cf_live_enqueue_record('hck_log', $log_id);
                    }
                    if (class_exists('HCK_HelpCenter_Integration')) {
                        HCK_HelpCenter_Integration::sync_helpcenter_status($tid, 'closed');
                    }
                    if (function_exists('hck_request_support_assignment_recovery')) {
                        hck_request_support_assignment_recovery(2);
                    }
                }
            }
        }

    }

    // Expired guest credentials (bounded batch).
    // Sessions and OTP links stop authorizing access at expiry; this removes
    // their dead bearer-credential rows without touching ticket history.
    hck_run_expired_guest_credential_cleanup_batch();

        // ---- 3. Orphan uploads (never attached to a message) ----
    // Use the same lease-protected cleanup path as the administrator action.
    // This covers ticket-bound staged uploads too and never drops a row after
    // an R2/local deletion error.
    $cleanup = hck_cleanup_orphan_attachment_batch(500);
    if (is_wp_error($cleanup)) {
        error_log('[HCK Attachments] Daily cleanup failed: ' . $cleanup->get_error_message());
    } elseif (!empty($cleanup['remaining']) && !wp_next_scheduled('hck_attachment_cleanup_batch')) {
        wp_schedule_single_event(time() + 60, 'hck_attachment_cleanup_batch');
    }
}
