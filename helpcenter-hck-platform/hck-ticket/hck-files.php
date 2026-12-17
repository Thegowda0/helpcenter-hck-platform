<?php
/**
 * HCK Ticket System - Protected attachment downloads
 *
 * Files live in wp-content/uploads/hck-tickets/ and are NEVER linked directly.
 * Every download goes through /ticket/file/{id}/ which checks who is asking:
 *   - administrators can open any attachment
 *   - a customer can open attachments of their OWN tickets (not those on internal notes)
 *   - an unattached upload can only be opened by the person who uploaded it
 */

if (!defined('ABSPATH')) exit;

function hck_file_error($code, $message) {
    status_header($code);
    nocache_headers();
    wp_die(esc_html($message), esc_html($message), array('response' => $code));
}

/**
 * Serialize attachment reads with the orphan cleaner. MySQL releases a named
 * lock automatically when the request connection closes; the download also
 * registers an explicit shutdown release so error paths cannot leave a lock
 * behind on persistent connections.
 */
function hck_attachment_operation_lock_name($att_id) {
    return 'hck_attachment_' . absint($att_id);
}

function hck_acquire_attachment_operation_lock($att_id) {
    global $wpdb;
    $name = hck_attachment_operation_lock_name($att_id);
    $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
    return (string) $locked === '1';
}

function hck_release_attachment_operation_lock($att_id) {
    global $wpdb;
    $name = hck_attachment_operation_lock_name($att_id);
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
}

function hck_serve_attachment($att_id) {
    global $wpdb;

    $att_id = (int) $att_id;
    if ($att_id <= 0) hck_file_error(404, 'File not found');

    if (!hck_acquire_attachment_operation_lock($att_id)) {
        hck_file_error(503, 'This attachment is being updated. Please retry in a moment.');
    }
    $hck_attachment_lock_held = true;
    register_shutdown_function(static function () use ($att_id, &$hck_attachment_lock_held) {
        if ($hck_attachment_lock_held) {
            hck_release_attachment_operation_lock($att_id);
            $hck_attachment_lock_held = false;
        }
    });

    $att = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_attachments WHERE id = %d",
        $att_id
    ));

    if (!$att || (isset($att->cleanup_status) && (string)$att->cleanup_status !== 'ready')) hck_file_error(404, 'File not found');

    $user_id = (int) get_current_user_id();
    $ticket_id = (int) $att->ticket_id;
    $message_id = (int) $att->message_id;
    $allowed = false;
    $is_staff = $user_id > 0 && hck_is_agent();

    if ($ticket_id === 0) {
        // Unattached/pre-uploaded files belong only to their uploader. A
        // supervisor may inspect abandoned uploads for operational support.
        $allowed = $message_id === 0 && (
            ($user_id > 0 && (int) $att->uploaded_by === $user_id) ||
            ($user_id > 0 && function_exists('hck_is_supervisor_user') && hck_is_supervisor_user($user_id))
        );
    } else {
        $ticket = hck_get_ticket($ticket_id);
        if ($ticket) {
            if ($is_staff) {
                // Do not let a shared agent capability bypass the same ticket
                // ownership/assignment policy enforced by ticket APIs.
                $allowed = function_exists('hck_user_can_access_ticket')
                    && hck_user_can_access_ticket($ticket, $user_id);
            } else {
                $is_owner = (
                    $user_id > 0 &&
                    (int) hck_get_ticket_user_id($ticket) === $user_id
                );

                $is_verified_guest = (
                    $user_id === 0 &&
                    (int) hck_guest_session_ticket_id($ticket_id) === $ticket_id
                );

                $allowed = $is_owner || $is_verified_guest;
            }

            if ($allowed && $message_id > 0) {
                // A linked attachment must point to a message on this exact
                // ticket. Customers may never download internal-note files;
                // staff with ticket access may inspect them.
                $message = $wpdb->get_row($wpdb->prepare(
                    "SELECT ticket_id, is_internal
                     FROM {$wpdb->prefix}hck_ticket_messages
                     WHERE id = %d",
                    $message_id
                ));
                $allowed = (
                    $message &&
                    (int) $message->ticket_id === $ticket_id &&
                    ($is_staff || (int) $message->is_internal === 0)
                );
            }
        }
    }

    if (!$allowed) {
        hck_file_error(403, 'You do not have access to this file');
    }

    $path = hck_attachment_path($att);
    $r2_object = strpos((string)$path, 'r2://') === 0;
    if ($path === '' || (!$r2_object && !is_readable($path))) hck_file_error(404, 'File not found');
    $file_bytes = null;
    $expected_size = absint($att->file_size ?? 0);
    if ($r2_object) {
        $r2_key = substr($path, 5);
        $file_bytes = function_exists('hck_r2_get_object')
            ? hck_r2_get_object($r2_key)
            : new WP_Error('hck_r2_unavailable', 'R2 storage is unavailable.');
        if (is_wp_error($file_bytes)) {
            // R2 migration keeps the original protected local file in place.
            // Fall back only to the exact mirrored key under hck-tickets/.
            $local_mirror = function_exists('hck_attachment_local_mirror_path')
                ? hck_attachment_local_mirror_path($r2_key, $expected_size)
                : '';
            if ($local_mirror !== '') {
                $path = $local_mirror;
                $r2_object = false;
                $file_bytes = null;
            } else {
                hck_file_error(404, 'File not found');
            }
        } elseif (!is_string($file_bytes) || $file_bytes === '') {
            hck_file_error(404, 'File not found');
        } elseif ($expected_size > 0 && strlen($file_bytes) !== $expected_size) {
            hck_file_error(404, 'File integrity check failed');
        }
    }

    // Re-read the durable relationship immediately before sending bytes. This
    // catches a transfer, closure, guest-session expiry, or upload-link change
    // that happened while R2/local storage was being read.
    $latest_att = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_attachments WHERE id=%d",
        $att_id
    ));
    if (!$latest_att || (isset($latest_att->cleanup_status) && (string)$latest_att->cleanup_status !== 'ready')) {
        hck_file_error(404, 'File not found');
    }

    $latest_ticket_id = (int) $latest_att->ticket_id;
    $latest_message_id = (int) $latest_att->message_id;
    $still_allowed = false;
    $latest_is_staff = $user_id > 0 && hck_is_agent();

    if ($latest_ticket_id === 0) {
        $still_allowed = $latest_message_id === 0 && (
            ($user_id > 0 && (int) $latest_att->uploaded_by === $user_id) ||
            ($user_id > 0 && function_exists('hck_is_supervisor_user') && hck_is_supervisor_user($user_id))
        );
    } else {
        $latest_ticket = hck_get_ticket($latest_ticket_id);
        if ($latest_ticket) {
            if ($latest_is_staff) {
                $still_allowed = function_exists('hck_user_can_access_ticket')
                    && hck_user_can_access_ticket($latest_ticket, $user_id);
            } else {
                $still_allowed = (
                    ($user_id > 0 && (int) hck_get_ticket_user_id($latest_ticket) === $user_id) ||
                    ($user_id === 0 && (int) hck_guest_session_ticket_id($latest_ticket_id) === $latest_ticket_id)
                );
            }

            if ($still_allowed && $latest_message_id > 0) {
                $latest_message = $wpdb->get_row($wpdb->prepare(
                    "SELECT ticket_id, is_internal
                     FROM {$wpdb->prefix}hck_ticket_messages
                     WHERE id = %d",
                    $latest_message_id
                ));
                $still_allowed = (
                    $latest_message &&
                    (int) $latest_message->ticket_id === $latest_ticket_id &&
                    ($latest_is_staff || (int) $latest_message->is_internal === 0)
                );
            }
        }
    }

    if (!$still_allowed) hck_file_error(403, 'You do not have access to this file');
    if ((string) $latest_att->file_path !== (string) $att->file_path) {
        hck_file_error(409, 'This attachment changed while it was being opened. Please retry.');
    }

    $ext = strtolower(pathinfo($att->filename ? $att->filename : $path, PATHINFO_EXTENSION));

    $inline_types = array(
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    );

    $is_inline = isset($inline_types[$ext]);
    $type = $is_inline ? $inline_types[$ext] : 'application/octet-stream';

    $download_name = sanitize_file_name(
        $att->filename ? $att->filename : basename($path)
    );

    while (ob_get_level()) ob_end_clean();

    $content_length = $r2_object ? strlen((string)$file_bytes) : @filesize($path);
    if (!is_numeric($content_length) || (int)$content_length <= 0 || ($expected_size > 0 && (int)$content_length !== $expected_size)) {
        hck_file_error(404, 'File integrity check failed');
    }

    nocache_headers();
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $type);
    header('Content-Length: ' . (int)$content_length);
    header(
        'Content-Disposition: ' .
        ($is_inline ? 'inline' : 'attachment') .
        '; filename="' . $download_name .
        '"; filename*=UTF-8\'\'' . rawurlencode($download_name)
    );

    if ($r2_object) echo $file_bytes; else readfile($path);
    hck_release_attachment_operation_lock($att_id);
    $hck_attachment_lock_held = false;
    exit;
}


/**
 * Remove old HCK uploads that were never linked to a message.
 *
 * Both the daily maintenance job and the administrator cleanup action use
 * this implementation so they share the same lease, reference and storage
 * safety rules. A failed physical delete keeps the database row for retry.
 */
function hck_release_attachment_cleanup_claim($table, $id, $token) {
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "UPDATE {$table}
         SET cleanup_status='ready',cleanup_token='',cleanup_started_at=NULL
         WHERE id=%d AND cleanup_status='deleting' AND cleanup_token=%s",
        (int) $id,
        (string) $token
    ));
}

function hck_cleanup_orphan_attachment_batch($limit = 500, $cutoff = '') {
    global $wpdb;

    $table = $wpdb->prefix . 'hck_ticket_attachments';
    $limit = max(1, min(500, (int) $limit));
    if ($cutoff === '') $cutoff = wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
    $lease_cutoff = wp_date('Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS);
    $now = current_time('mysql');
    $eligible = "message_id=0 AND created_at < %s
        AND (cleanup_status='ready'
          OR (cleanup_status='deleting' AND (cleanup_started_at IS NULL OR cleanup_started_at < %s)))";

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id FROM {$table} WHERE {$eligible} ORDER BY id ASC LIMIT %d",
        $cutoff,
        $lease_cutoff,
        $limit
    ));
    if (!empty($wpdb->last_error)) {
        return new WP_Error('hck_attachment_cleanup_scan', 'Abandoned attachment records could not be loaded.');
    }

    $deleted = 0;
    $files_deleted = 0;
    $failed = 0;

    foreach ((array) $rows as $candidate_row) {
        $id = (int) $candidate_row->id;
        if (!hck_acquire_attachment_operation_lock($id)) {
            // An active download owns the object. Leave it for the next batch.
            continue;
        }
        try {
            $token = wp_generate_uuid4();

            // This conditional update is the single-writer lease. Linking and
            // downloading both require cleanup_status='ready'.
            $wpdb->last_error = '';
            $claimed = $wpdb->query($wpdb->prepare(
                "UPDATE {$table}
                 SET cleanup_status='deleting',cleanup_token=%s,cleanup_started_at=%s
                 WHERE id=%d AND message_id=0 AND created_at < %s
                   AND (cleanup_status='ready'
                     OR (cleanup_status='deleting' AND (cleanup_started_at IS NULL OR cleanup_started_at < %s)))",
                $token,
                $now,
                $id,
                $cutoff,
                $lease_cutoff
            ));
            if ($claimed !== 1) {
                if ($claimed === false) {
                    $failed++;
                    error_log('[HCK Attachments] Could not claim orphan attachment ' . $id . ': ' . $wpdb->last_error);
                }
                continue;
            }

            $wpdb->last_error = '';
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE id=%d AND cleanup_status='deleting' AND cleanup_token=%s",
                $id,
                $token
            ));
            if (!empty($wpdb->last_error) || !$row) {
                $failed++;
                continue;
            }

            // Do not remove a shared physical object while another row refers to it.
            $wpdb->last_error = '';
            $references = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE file_path=%s AND id<>%d",
                (string) $row->file_path,
                $id
            ));
            if (!empty($wpdb->last_error)) {
                hck_release_attachment_cleanup_claim($table, $id, $token);
                $failed++;
                error_log('[HCK Attachments] Could not check shared-file references for row ' . $id);
                continue;
            }

            if ($references === 0) {
                if (strpos((string) $row->file_path, 'r2://') === 0) {
                    if (!function_exists('hck_r2_delete_object')) {
                        hck_release_attachment_cleanup_claim($table, $id, $token);
                        $failed++;
                        error_log('[HCK Attachments] R2 delete helper is unavailable for orphan attachment ' . $id);
                        continue;
                    }
                    $r2_deleted = hck_r2_delete_object(substr((string) $row->file_path, 5));
                    if (is_wp_error($r2_deleted)) {
                        hck_release_attachment_cleanup_claim($table, $id, $token);
                        $failed++;
                        error_log('[HCK Attachments] Could not delete R2 orphan attachment ' . $id . ': ' . $r2_deleted->get_error_message());
                        continue;
                    }
                    $files_deleted++;
                } else {
                    $uploads = wp_upload_dir();
                    $url_path = wp_parse_url((string) $row->file_path, PHP_URL_PATH);
                    $filename = sanitize_file_name(basename((string) ($url_path ?: $row->file_path)));
                    $candidate = !empty($uploads['basedir']) && $filename !== ''
                        ? trailingslashit($uploads['basedir']) . 'hck-tickets/' . $filename
                        : '';

                    // If the path is invalid, a symlinked, or still exists outside
                    // the canonical resolver, retain the row for safe diagnosis.
                    if (!empty($uploads['error']) || $candidate === '' || is_link($candidate)) {
                        hck_release_attachment_cleanup_claim($table, $id, $token);
                        $failed++;
                        error_log('[HCK Attachments] Refused unsafe local attachment path for row ' . $id);
                        continue;
                    }

                    $path = hck_attachment_path($row);
                    if ($path !== '') {
                        if (is_file($path)) {
                            if (!@unlink($path)) {
                                hck_release_attachment_cleanup_claim($table, $id, $token);
                                $failed++;
                                error_log('[HCK Attachments] Could not remove local orphan attachment ' . $id);
                                continue;
                            }
                            $files_deleted++;
                        } elseif (file_exists($path)) {
                            hck_release_attachment_cleanup_claim($table, $id, $token);
                            $failed++;
                            error_log('[HCK Attachments] Local orphan path is not a regular file: ' . $id);
                            continue;
                        }
                    } elseif (file_exists($candidate)) {
                        // The canonical path resolver rejected an existing file;
                        // never discard its row or try an untrusted fallback path.
                        hck_release_attachment_cleanup_claim($table, $id, $token);
                        $failed++;
                        error_log('[HCK Attachments] Refused unresolved local attachment path for row ' . $id);
                        continue;
                    }
                    // A missing local file is safe to treat as already removed:
                    // this recovers a crash after unlink() but before row deletion.
                }
            }

            // Keep a deleting lease if row deletion fails: after five minutes the
            // retry sees the missing object as already removed and finishes safely.
            $wpdb->last_error = '';
            $row_deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE id=%d AND message_id=0 AND cleanup_status='deleting' AND cleanup_token=%s",
                $id,
                $token
            ));
            if ($row_deleted !== 1) {
                $failed++;
                error_log('[HCK Attachments] Could not delete claimed orphan row ' . $id . ': ' . $wpdb->last_error);
                continue;
            }

            $deleted++;
            if (function_exists('hck_cf_live_enqueue_tombstone')) {
                $tombstone = hck_cf_live_enqueue_tombstone('hck_attachment', $id, (string) $row->ticket_id, $id);
                if (function_exists('hck_cf_live_is_enabled') && hck_cf_live_is_enabled() && !$tombstone) $failed++;
            }
        } finally {
            hck_release_attachment_operation_lock($id);
        }
    }

    $wpdb->last_error = '';
    $remaining = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE {$eligible}",
        $cutoff,
        $lease_cutoff
    ));
    if (!empty($wpdb->last_error)) {
        return new WP_Error('hck_attachment_cleanup_count', 'The remaining abandoned attachment count could not be checked.');
    }

    return array(
        'deleted' => $deleted,
        'files_deleted' => $files_deleted,
        'failed' => $failed,
        'remaining' => $remaining,
    );
}

/** Continue large daily cleanups in bounded batches rather than one huge query. */
function hck_run_attachment_cleanup_batch() {
    $result = hck_cleanup_orphan_attachment_batch(500);
    if (is_wp_error($result)) {
        error_log('[HCK Attachments] Scheduled cleanup failed: ' . $result->get_error_message());
        return;
    }
    if (!empty($result['remaining']) && !wp_next_scheduled('hck_attachment_cleanup_batch')) {
        wp_schedule_single_event(time() + 60, 'hck_attachment_cleanup_batch');
    }
}
add_action('hck_attachment_cleanup_batch', 'hck_run_attachment_cleanup_batch');
