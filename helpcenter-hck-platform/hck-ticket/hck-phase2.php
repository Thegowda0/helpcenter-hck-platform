<?php

/** Phase 2 Milestone 4: safe ticket merge, controlled reopen requests and CSAT reporting. */
if (!defined('ABSPATH')) exit;

if (!function_exists('hck_notification_enqueue_error')) {
    function hck_notification_enqueue_error($channel, $event) {
        $channel = sanitize_key($channel ?: 'notification');
        $event = sanitize_key($event ?: 'lifecycle');
        error_log('[HCK Notification Outbox] Could not persist ' . $channel . ' intent for ' . $event . '.');
        return new WP_Error('hck_notification_enqueue_failed', 'The required ticket notification could not be saved. No ticket change was committed.', array('channel'=>$channel,'event'=>$event));
    }
}

function hck_phase2_install() {
    if (get_option('hck_phase2_m4_db_version') === '1') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $p = $wpdb->prefix; $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$p}hck_ticket_reopen_requests (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ticket_id BIGINT(20) UNSIGNED NOT NULL,
        user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        customer_email VARCHAR(190) NOT NULL DEFAULT '',
        reason TEXT DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        reviewed_by BIGINT(20) UNSIGNED DEFAULT NULL,
        review_note TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL,
        reviewed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id), KEY ticket_id (ticket_id), KEY status (status), KEY created_at (created_at)
    ) $charset;";
    dbDelta($sql);
    $cols = $wpdb->get_col("DESCRIBE {$p}hck_tickets", 0);
    if (!in_array('merged_into', $cols, true)) $wpdb->query("ALTER TABLE {$p}hck_tickets ADD merged_into BIGINT(20) UNSIGNED DEFAULT NULL");
    if (!in_array('merged_at', $cols, true)) $wpdb->query("ALTER TABLE {$p}hck_tickets ADD merged_at DATETIME DEFAULT NULL");
    $rating_cols=$wpdb->get_col("DESCRIBE {$p}hck_ticket_ratings",0);
    if (!in_array('agent_id',$rating_cols,true)) $wpdb->query("ALTER TABLE {$p}hck_ticket_ratings ADD agent_id BIGINT(20) UNSIGNED DEFAULT NULL");
    if (!get_option('hck_reopen_window_days')) add_option('hck_reopen_window_days', 14);
    update_option('hck_phase2_m4_db_version', '1');
}
add_action('init', 'hck_phase2_install', 6);

function hck_phase2_is_supervisor() {
    return function_exists('hck_is_supervisor_user') && hck_is_supervisor_user();
}
function hck_phase2_customer_matches($a, $b) {
    $au = (int) hck_get_ticket_user_id($a); $bu = (int) hck_get_ticket_user_id($b);
    if ($au > 0 || $bu > 0) return $au > 0 && $au === $bu;
    $ae = strtolower(trim((string)($a->customer_email ?? '')));
    $be = strtolower(trim((string)($b->customer_email ?? '')));
    return $ae !== '' && $ae === $be;
}

function hck_phase2_merge_tickets($source_id, $target_id, $actor_id) {
    global $wpdb;
    $wpdb->last_error = ''; $source = hck_get_ticket($source_id);
    if (!empty($wpdb->last_error)) return new WP_Error('database_read_failed', 'Ticket details could not be read. Please retry.');
    $wpdb->last_error = ''; $target = hck_get_ticket($target_id);
    if (!empty($wpdb->last_error)) return new WP_Error('database_read_failed', 'Ticket details could not be read. Please retry.');
    if (!$source || !$target) return new WP_Error('not_found', 'One or both tickets could not be found.');
    if ($source_id === $target_id) return new WP_Error('same_ticket', 'Choose two different tickets.');
    if (!empty($source->merged_into) || !empty($target->merged_into)) return new WP_Error('already_merged', 'A merged ticket cannot be used in another merge.');
    if (!hck_phase2_customer_matches($source, $target)) return new WP_Error('customer_mismatch', 'Tickets can only be merged when they belong to the same customer.');
    if (hck_get_ticket_user_id($source) <= 0 && empty($source->customer_email)) return new WP_Error('unverified_guest', 'Guest tickets need a matching customer email before they can be merged.');
    $t = $wpdb->prefix;
    $hc_links=$t.'hck_hc_links';
    $wpdb->last_error = '';
    $hc_links_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hc_links));
    if (!empty($wpdb->last_error)) return new WP_Error('database_read_failed', 'HelpCenter ticket links could not be checked. Please retry.');
    if ($hc_links_exists===$hc_links) {
        $linked=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hc_links} WHERE hck_ticket_id IN (%d,%d)",$source_id,$target_id));
        if ($linked) return new WP_Error('helpcenter_linked', 'At least one ticket is directly linked to a HelpCenter conversation. Merge is blocked to protect the existing HelpCenter-to-ticket mapping.');
    }
    $guest_tokens_table=$t.'hck_guest_access_tokens';
    $wpdb->last_error = '';
    $guest_tokens_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($guest_tokens_table)));
    if (!empty($wpdb->last_error)) return new WP_Error('guest_access_token_storage_check_failed','Guest access tokens could not be checked. No merge was started.');
    $has_guest_tokens_table=($guest_tokens_exists===$guest_tokens_table);
    $pending_reopen=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t}hck_ticket_reopen_requests WHERE ticket_id IN (%d,%d) AND status='pending'",$source_id,$target_id));
    if ($pending_reopen) return new WP_Error('pending_reopen','A ticket with a pending reopen request cannot be merged. Review the reopen request first.');
    $merge_transaction_tables = array($t.'hck_tickets',$t.'hck_ticket_messages',$t.'hck_ticket_attachments',$t.'hck_ticket_logs',$t.'hck_ticket_reopen_requests');
    if ($has_guest_tokens_table) $merge_transaction_tables[]=$guest_tokens_table;
    $merge_transaction_tables = hck_notification_transaction_tables($merge_transaction_tables, hck_get_ticket_user_id($target) <= 0);
    if ($merge_transaction_tables === false || !function_exists('hck_phase2_tables_are_transactional') || !hck_phase2_tables_are_transactional($merge_transaction_tables)) {
        return new WP_Error('transaction_storage_unavailable','Ticket merge is unavailable because ticket, transcript, attachment, guest-token, reopen or audit storage is not transaction-ready. No changes were made.');
    }
    $wpdb->last_error = '';
    if ($wpdb->query('START TRANSACTION') === false) return new WP_Error('transaction_start_failed', 'The database could not start a safe merge transaction. No ticket changes were made. Please retry.');
    // Guest-link claims lock token first and ticket second. Use the same lock
    // order here so a merge and a claim cannot leave a source token usable.
    $source_guest_token_ids=array();
    if ($has_guest_tokens_table) {
        $wpdb->last_error = '';
        $source_guest_token_ids=$wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$guest_tokens_table} WHERE ticket_id=%d AND used_at IS NULL ORDER BY id FOR UPDATE",
            $source_id
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_access_token_lock_failed','Guest access links could not be locked safely. No merge was committed.');
        }
        $source_guest_token_ids=array_values(array_unique(array_filter(array_map('absint',(array)$source_guest_token_ids))));
    }
    $locked = $wpdb->get_results($wpdb->prepare("SELECT id,merged_into,user_id,customer_id,customer_email FROM {$t}hck_tickets WHERE id IN (%d,%d) ORDER BY id FOR UPDATE", $source_id, $target_id));
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); return new WP_Error('ticket_lock_failed', 'The tickets could not be locked for a safe merge. No changes were committed.'); }
    if (count((array)$locked) !== 2) { $wpdb->query('ROLLBACK'); return new WP_Error('lock_failed', 'Could not lock both tickets for a safe merge.'); }
    $locked_map=array(); foreach($locked as $locked_ticket) $locked_map[(int)$locked_ticket->id]=$locked_ticket;
    if (!empty($locked_map[$source_id]->merged_into) || !empty($locked_map[$target_id]->merged_into)) { $wpdb->query('ROLLBACK'); return new WP_Error('already_merged', 'One of these tickets was merged by another user. Refresh and try again.'); }
    if ((int)$locked_map[$source_id]->user_id !== (int)$source->user_id || (int)$locked_map[$target_id]->user_id !== (int)$target->user_id || (int)$locked_map[$source_id]->customer_id !== (int)$source->customer_id || (int)$locked_map[$target_id]->customer_id !== (int)$target->customer_id || strtolower(trim((string)$locked_map[$source_id]->customer_email)) !== strtolower(trim((string)$source->customer_email)) || strtolower(trim((string)$locked_map[$target_id]->customer_email)) !== strtolower(trim((string)$target->customer_email))) { $wpdb->query('ROLLBACK'); return new WP_Error('ticket_changed', 'Ticket ownership changed while the merge was being prepared. Refresh both tickets and try again.'); }
    $wpdb->last_error = '';
    $locked_pending=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t}hck_ticket_reopen_requests WHERE ticket_id IN (%d,%d) AND status='pending'",$source_id,$target_id));
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); return new WP_Error('database_read_failed', 'Pending reopen requests could not be rechecked. No changes were committed.'); }
    if ($locked_pending) { $wpdb->query('ROLLBACK'); return new WP_Error('pending_reopen','A ticket with a pending reopen request cannot be merged. Review the reopen request first.'); }
    $wpdb->last_error = '';
    $messages = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t}hck_ticket_messages WHERE ticket_id=%d ORDER BY created_at ASC,id ASC", $source_id), ARRAY_A);
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); return new WP_Error('message_read_failed', 'Source ticket messages could not be read. No changes were committed.'); }
    $map = array();
    foreach ((array)$messages as $message) {
        $old_id = (int)$message['id']; unset($message['id']); $message['ticket_id'] = $target_id;
        if ($wpdb->insert($t.'hck_ticket_messages', $message) === false) { $wpdb->query('ROLLBACK'); return new WP_Error('copy_message', 'Could not safely copy every message. No merge was applied.'); }
        $map[$old_id] = (int)$wpdb->insert_id;
    }
    $wpdb->last_error = '';
    $attachments = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t}hck_ticket_attachments WHERE ticket_id=%d ORDER BY id ASC", $source_id), ARRAY_A);
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); return new WP_Error('attachment_read_failed', 'Source ticket attachments could not be read. No changes were committed.'); }
    foreach ((array)$attachments as $attachment) {
        unset($attachment['id']); $old_message = (int)$attachment['message_id'];
        $attachment['ticket_id'] = $target_id;
        if (!isset($map[$old_message])) { $wpdb->query('ROLLBACK'); return new WP_Error('orphan_attachment', 'An attachment is not linked to a source message. No merge was applied.'); }
        $attachment['message_id'] = $map[$old_message];
        if ($wpdb->insert($t.'hck_ticket_attachments', $attachment) === false) { $wpdb->query('ROLLBACK'); return new WP_Error('copy_attachment', 'Could not safely copy every attachment. No merge was applied.'); }
    }
    $wpdb->last_error = '';
    $logs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t}hck_ticket_logs WHERE ticket_id=%d ORDER BY id ASC", $source_id), ARRAY_A);
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); return new WP_Error('log_read_failed', 'Source ticket audit history could not be read. No changes were committed.'); }
    foreach ((array)$logs as $log) {
        unset($log['id']); $log['ticket_id'] = $target_id;
        if ($wpdb->insert($t.'hck_ticket_logs', $log) === false) { $wpdb->query('ROLLBACK'); return new WP_Error('copy_log', 'Could not preserve ticket history. No merge was applied.'); }
    }
    $now = current_time('mysql');
    if ($source_guest_token_ids) {
        $revoked_tokens=$wpdb->query($wpdb->prepare(
            "UPDATE {$guest_tokens_table} SET used_at=%s WHERE ticket_id=%d AND used_at IS NULL",
            $now,$source_id
        ));
        if ($revoked_tokens!==count($source_guest_token_ids)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('guest_access_token_revoke_failed','Unused guest links for the source ticket could not be revoked. No merge was committed.');
        }
    }
    $system_insert=$wpdb->insert($t.'hck_ticket_messages', array('ticket_id'=>$target_id,'user_id'=>$actor_id,'message'=>'Ticket history merged from '.hck_get_ticket_number($source).'. Original ticket remains available as a read-only record.','is_admin'=>1,'is_system'=>1,'created_at'=>$now));
    if (!$system_insert) { $wpdb->query('ROLLBACK'); return new WP_Error('system_message', 'Could not add the merge audit message. No merge was committed.'); }
    $merge_system_message_id = (int) $wpdb->insert_id;
    $source_update=$wpdb->update($t.'hck_tickets', array('merged_into'=>$target_id,'merged_at'=>$now,'status'=>'closed','closed_at'=>$now,'updated_at'=>$now), array('id'=>$source_id));
    $target_update=$wpdb->update($t.'hck_tickets', array('updated_at'=>$now), array('id'=>$target_id));
    if ($source_update===false || $target_update===false) { $wpdb->query('ROLLBACK'); return new WP_Error('merge_failed', 'Ticket records could not be updated. No merge was committed.'); }
    $source_log=$wpdb->insert($t.'hck_ticket_logs', array('ticket_id'=>$source_id,'user_id'=>$actor_id,'action'=>'merged_into','details'=>'Merged into '.hck_get_ticket_number($target).'. Messages, attachments and audit history copied to destination.','created_at'=>$now));
    $source_log_id=$source_log===1?(int)$wpdb->insert_id:0;
    $target_log=$wpdb->insert($t.'hck_ticket_logs', array('ticket_id'=>$target_id,'user_id'=>$actor_id,'action'=>'ticket_merge_received','details'=>'Received history from '.hck_get_ticket_number($source).'.','created_at'=>$now));
    $target_log_id=$target_log===1?(int)$wpdb->insert_id:0;
    if (!$source_log_id || !$target_log_id) { $wpdb->query('ROLLBACK'); return new WP_Error('merge_failed', 'Merge audit history could not be saved. No merge was committed.'); }
    // Persist customer email and browser-push intent in the same transaction as both merge audit rows.
    $notification_result = hck_phase2_notify_merge($source,$target,$target_log_id,true);
    if (is_wp_error($notification_result)) {
        $wpdb->query('ROLLBACK');
        return new WP_Error('notification_enqueue_failed','The merge notification could not be saved. No merge was committed. Please retry.');
    }
    $wpdb->last_error = '';
    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        // Resolve a lost COMMIT response before claiming the merge succeeded.
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted_source = $wpdb->get_row($wpdb->prepare("SELECT merged_into,status FROM {$t}hck_tickets WHERE id=%d", $source_id));
        $verify_target_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $persisted_message = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t}hck_ticket_messages WHERE id=%d AND ticket_id=%d", $merge_system_message_id, $target_id));
        $verify_message_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $persisted_source_log = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s", $source_log_id, $source_id, 'merged_into'));
        $verify_source_log_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $persisted_target_log = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s", $target_log_id, $target_id, 'ticket_merge_received'));
        $verify_target_log_error = (string)$wpdb->last_error;
        $verify_guest_token_error = '';
        $persisted_guest_token_count = count($source_guest_token_ids);
        if ($source_guest_token_ids) {
            $token_marks=implode(',',array_fill(0,count($source_guest_token_ids),'%d'));
            $wpdb->last_error = '';
            $persisted_guest_token_count=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$guest_tokens_table} WHERE ticket_id=%d AND id IN ({$token_marks}) AND used_at IS NOT NULL",
                array_merge(array($source_id),$source_guest_token_ids)
            ));
            $verify_guest_token_error=(string)$wpdb->last_error;
        }
        if ($verify_target_error !== '' || $verify_message_error !== '' || $verify_source_log_error !== '' || $verify_target_log_error !== '' || $verify_guest_token_error !== ''
            || $persisted_guest_token_count !== count($source_guest_token_ids)
            || !$persisted_source || (int)$persisted_source->merged_into !== $target_id || (string)$persisted_source->status !== 'closed'
            || $persisted_message !== $merge_system_message_id || $persisted_source_log !== $source_log_id || $persisted_target_log !== $target_log_id) {
            return new WP_Error('merge_commit_unconfirmed', 'The database could not confirm whether the merge and both audit records completed. Refresh both tickets before retrying; do not repeat the merge until their status is checked.');
        }
    }
    if (function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_ticket', (int)$source_id);
        hck_cf_live_enqueue_record('hck_ticket', (int)$target_id);
        hck_cf_live_enqueue_record('hck_message', $merge_system_message_id);
        foreach ($map as $new_message_id) hck_cf_live_enqueue_record('hck_message', (int)$new_message_id);
        $attachment_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$t}hck_ticket_attachments WHERE ticket_id IN (%d,%d)",$source_id,$target_id));
        foreach ((array)$attachment_ids as $attachment_id) hck_cf_live_enqueue_record('hck_attachment', (int)$attachment_id);
        $log_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$t}hck_ticket_logs WHERE ticket_id IN (%d,%d)",$source_id,$target_id));
        foreach ((array)$log_ids as $log_id) hck_cf_live_enqueue_record('hck_log', (int)$log_id);
    }
    return true;
}

function hck_phase2_notify_merge($source, $target, $event_id=0, $defer_dispatch=false, $strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    if (!$source || !$target) return $strict_enqueue ? hck_notification_enqueue_error('ticket','ticket_merge_customer') : null;
    $source_id=(int)$source->id; $target_id=(int)$target->id;
    $target_owner_id = (int)hck_get_ticket_user_id($target);
    $user = $target_owner_id > 0 ? get_userdata($target_owner_id) : false;
    $email=sanitize_email($target->customer_email ?? '');
    if (!$email && $user) $email=sanitize_email($user->user_email);
    if ($target_id && class_exists('HC_Web_Push')) {
        $push_queued = HC_Web_Push::send('customer',$target_id,'Your support tickets were combined',
            'Ticket #'.hck_get_ticket_number($source).' was combined with ticket #'.hck_get_ticket_number($target).'. Continue in the consolidated ticket.',
            hck_customer_url('view/'.$target_id.'/'),
            'hck-customer-merge-'.$source_id.'-'.$target_id.'-'.(absint($event_id) ?: 'legacy'),$target_id,
            (string)($target->updated_at ?? ''),$defer_dispatch);
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','ticket_merge_customer');
    }
    if (!hck_emails_enabled() || !$email || !is_email($email)) return $strict_enqueue ? true : null;
    $notification_key='hck:merge:'.$source_id.':'.$target_id.':'.(absint($event_id) ?: 'legacy');
    if (hck_email_outbox_has_key($notification_key)) return true;
    $tags = hck_email_build_tags($target, $user);
    $tags['{customer_name}'] = $target->customer_name ?: ($user ? hck_get_user_display($user->ID) : 'Customer');
    $tags['{source_ticket_number}'] = hck_get_ticket_number($source);
    $tags['{target_ticket_number}'] = hck_get_ticket_number($target);
    $tags['{ticket_url}'] = ($target_owner_id > 0 && !$user) ? '' : hck_customer_url('view/'.$target_id.'/');
    if ($target_owner_id <= 0 && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url=HCK_HelpCenter_Integration::create_guest_access_link($target_id,$email,$target->customer_name ?: 'Customer');
        if (!$guest_url) return $strict_enqueue ? hck_notification_enqueue_error('guest_access','ticket_merge_customer') : false;
        $tags['{ticket_url}']=$guest_url;
    }
    $queued=hck_queue_template_mail($email, 'email_ticket_merge_customer', $tags, 'Your support tickets have been consolidated', $notification_key, 'ticket_merge_customer',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','ticket_merge_customer');
    return $queued;
}
function hck_phase2_notify_reopen_request($ticket, $request_id=0, $defer_dispatch=false, $strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('ticket','reopen_request') : null;
    $agent_id=hck_get_ticket_agent_id($ticket); $agent=$agent_id?get_userdata($agent_id):false;
    // Do not route a customer reopen request to an agent removed from HCK.
    if ($agent_id && function_exists('hck_agent_queue_is_excluded') && hck_agent_queue_is_excluded($agent_id, 'hck')) {
        $agent_id = 0;
        $agent = false;
    }
    if ($agent_id && $agent && class_exists('HC_Web_Push')) {
        $request_key=absint($request_id) ?: substr(hash('sha256',(int)$ticket->id.'|'.(string)($ticket->updated_at ?? '').'|reopen-request'),0,12);
        $push_queued = HC_Web_Push::send('agent',$agent_id,'Customer requested ticket reopening',
            'A customer requested that HCK ticket #'.(int)$ticket->id.' be reopened. Review the request.',
            hck_admin_url('view/'.(int)$ticket->id.'/'),
            'hck-agent-reopen-request-'.(int)$ticket->id.'-'.$request_key,(int)$ticket->id,
            (string)($ticket->updated_at ?? ''),$defer_dispatch);
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','reopen_request');
    }
    if (!hck_emails_enabled()) return $strict_enqueue ? true : null;
    $email=$agent?$agent->user_email:get_option('admin_email');
    if (!$email || !is_email($email)) return $strict_enqueue ? true : null;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $notification_key='hck:reopen-request:'.(int)$ticket->id.':'.absint($request_id);
    if (hck_email_outbox_has_key($notification_key)) return true;
    $tags = hck_email_build_tags($ticket, $user);
    $tags['{reason}'] = 'The customer requested that this ticket be reopened.';
    $queued=hck_queue_template_mail($email, 'email_reopen_request_admin', $tags, 'Customer reopen request: '.hck_get_ticket_number($ticket), $notification_key, 'reopen_request',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','reopen_request');
    return $queued;
}
function hck_ajax_phase2_merge_ticket() {
    if (!hck_phase2_is_supervisor()) wp_send_json_error(array('message'=>'Only supervisors can merge tickets.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $source = absint($_POST['source_ticket_id'] ?? 0); $target = absint($_POST['target_ticket_id'] ?? 0);
    $result = hck_phase2_merge_tickets($source,$target,get_current_user_id());
    if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()));
    wp_send_json_success(array('message'=>'Ticket history merged successfully. The original ticket remains read-only.','redirect'=>hck_admin_url('view/'.$target.'/')));
}
add_action('wp_ajax_hck_phase2_merge_ticket','hck_ajax_phase2_merge_ticket');

function hck_phase2_tables_are_transactional($table_names) {
    global $wpdb;
    foreach (array_values(array_unique(array_filter((array) $table_names))) as $table_name) {
        $wpdb->last_error = '';
        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table_name));
        if (!$table_status || strtolower((string) ($table_status->Engine ?? '')) !== 'innodb') {
            error_log('[HCK Phase 2] Required transaction table is missing or not InnoDB: ' . $table_name);
            return false;
        }
    }
    return true;
}

function hck_ajax_phase2_request_reopen() {
    check_ajax_referer('hck_nonce','nonce');
    global $wpdb; $requester_id=(int)get_current_user_id(); $ticket_id=absint($_POST['ticket_id'] ?? 0); $reason=trim(sanitize_textarea_field(wp_unslash($_POST['reason'] ?? '')));
    if (mb_strlen($reason)>3000) wp_send_json_error(array('message'=>'The reopen reason cannot exceed 3,000 characters.'),400);
    $ticket=hck_get_ticket($ticket_id);
    $guest_ok=!is_user_logged_in() && hck_guest_session_ticket_id($ticket_id)===$ticket_id;
    if (!$ticket || (is_user_logged_in() ? hck_get_ticket_user_id($ticket)!==$requester_id : !$guest_ok)) wp_send_json_error(array('message'=>'Ticket access denied.'),403);
    if (!in_array($ticket->status,array('closed','resolved'),true) || !empty($ticket->merged_into)) wp_send_json_error(array('message'=>'Only closed or resolved tickets can be reopened by request.'));
    $days=max(1,min(90,(int)get_option('hck_reopen_window_days',14)));
    $closed_ts=!empty($ticket->closed_at)?strtotime($ticket->closed_at):(!empty($ticket->resolved_at)?strtotime($ticket->resolved_at):strtotime($ticket->updated_at));
    if (!$closed_ts || $closed_ts < current_time('timestamp')-$days*DAY_IN_SECONDS) wp_send_json_error(array('message'=>'The reopen request period has expired. Please create a new ticket.'));
    $table=$wpdb->prefix.'hck_ticket_reopen_requests';
    $ticket_table=$wpdb->prefix.'hck_tickets';
    $logs_table=$wpdb->prefix.'hck_ticket_logs';
    $reopen_transaction_tables = hck_notification_transaction_tables(array($ticket_table,$table,$logs_table));
    if ($reopen_transaction_tables === false || !hck_phase2_tables_are_transactional($reopen_transaction_tables)) {
        wp_send_json_error(array('message'=>'Reopen requests are temporarily unavailable because ticket audit storage is not transaction-ready. Please contact support.'),503);
    }
    $wpdb->last_error = '';
    if ($wpdb->query('START TRANSACTION') === false) wp_send_json_error(array('message'=>'The database could not start a safe reopen request. No changes were made. Please retry.'),503);
    $wpdb->last_error = '';
    $locked_ticket=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$ticket_table} WHERE id=%d FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Ticket could not be locked for reopen request. Please retry.'),503); }
    if (!$locked_ticket) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Ticket no longer exists.')); }
    $wpdb->last_error = '';
    $ticket=hck_get_ticket($ticket_id);
    $guest_ok=!is_user_logged_in() && hck_guest_session_ticket_id($ticket_id)===$ticket_id;
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Ticket eligibility could not be rechecked. Please retry.'),503); }
    if (!$ticket || (is_user_logged_in() ? hck_get_ticket_user_id($ticket)!==$requester_id : !$guest_ok)) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Ticket access denied.'),403); }
    if (!in_array($ticket->status,array('closed','resolved'),true) || !empty($ticket->merged_into)) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'This ticket is no longer eligible for reopening.')); }
    $closed_ts=!empty($ticket->closed_at)?strtotime($ticket->closed_at):(!empty($ticket->resolved_at)?strtotime($ticket->resolved_at):strtotime($ticket->updated_at));
    if (!$closed_ts || $closed_ts < current_time('timestamp')-$days*DAY_IN_SECONDS) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'The reopen request period has expired. Please create a new ticket.')); }
    $wpdb->last_error = '';
    $pending=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE ticket_id=%d AND status='pending' LIMIT 1 FOR UPDATE",$ticket_id));
    if (!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Pending reopen requests could not be checked. Please retry.'),503); }
    if ($pending) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'A reopen request is already waiting for review.')); }
    $ok=$wpdb->insert($table,array('ticket_id'=>$ticket_id,'user_id'=>$requester_id,'customer_email'=>$ticket->customer_email ?? '', 'reason'=>$reason,'status'=>'pending','created_at'=>current_time('mysql')));
    if (!$ok || (int)$wpdb->insert_id <= 0) { $wpdb->query('ROLLBACK'); wp_send_json_error(array('message'=>'Could not submit your request. Please try again.'),500); }
    $request_id = (int)$wpdb->insert_id;
    $request_log = $wpdb->insert($logs_table,array(
        'ticket_id'=>$ticket_id,
        'user_id'=>$requester_id,
        'action'=>'reopen_requested',
        'details'=>'Customer requested ticket reopening.',
        'created_at'=>current_time('mysql')
    ));
    $request_log_id = $request_log === 1 ? (int)$wpdb->insert_id : 0;
    if (!$request_log_id) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The reopen request audit entry could not be saved. No request was submitted.'),500);
    }
    // Reopen request and eligible agent notification intent commit atomically.
    $notification_result = hck_phase2_notify_reopen_request($ticket,$request_id,true);
    if (is_wp_error($notification_result)) {
        $wpdb->query('ROLLBACK');
        wp_send_json_error(array('message'=>'The reopen request notification could not be saved. No request was submitted. Please retry.'),503);
    }
    $wpdb->last_error = '';
    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted = $wpdb->get_row($wpdb->prepare("SELECT id,ticket_id,status FROM {$table} WHERE id=%d",$request_id));
        $request_read_error = (string)$wpdb->last_error;
        $wpdb->last_error = '';
        $persisted_log = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$logs_table} WHERE id=%d AND ticket_id=%d AND action=%s",$request_log_id,$ticket_id,'reopen_requested'));
        $log_read_error = (string)$wpdb->last_error;
        if ($request_read_error !== '' || !$persisted || (int)$persisted->ticket_id !== $ticket_id || (string)$persisted->status !== 'pending'
            || $log_read_error !== '' || (int)$persisted_log !== $request_log_id) {
            wp_send_json_error(array('message'=>'The database could not confirm whether your reopen request was saved. Refresh the ticket before submitting again.'),503);
        }
    }
    if (function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hck_log',$request_log_id);
    wp_send_json_success(array('message'=>'Your reopen request has been sent to our support team.'));
}
add_action('wp_ajax_hck_phase2_request_reopen','hck_ajax_phase2_request_reopen');
add_action('wp_ajax_nopriv_hck_phase2_request_reopen','hck_ajax_phase2_request_reopen');

function hck_phase2_notify_reopen_decision($ticket, $approved, $note='', $request_id=0, $defer_dispatch=false, $strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('ticket','reopen_decision') : null;
    $ticket_id=(int)$ticket->id;
    $event_key=absint($request_id) ?: substr(hash('sha256',$ticket_id.'|'.(string)($ticket->updated_at ?? '').'|reopen-decision|'.($approved?'approved':'rejected')),0,12);
    $title=$approved?'Your support ticket was reopened':'Your reopen request was reviewed';
    $body=$approved
        ? 'Support approved your request to reopen HCK ticket #'.$ticket_id.'. You can continue the conversation.'
        : 'Support did not approve the request to reopen HCK ticket #'.$ticket_id.'. Open the ticket for details.';
    if (class_exists('HC_Web_Push')) {
        $push_queued = HC_Web_Push::send('customer',$ticket_id,$title,$body,
            hck_customer_url('view/'.$ticket_id.'/'),
            'hck-customer-reopen-'.$ticket_id.'-'.$event_key.'-'.($approved?'approved':'rejected'),
            $ticket_id,(string)($ticket->updated_at ?? ''),$defer_dispatch);
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','reopen_decision');
    }
    if (!hck_emails_enabled()) return $strict_enqueue ? true : null;
    $email = sanitize_email($ticket->customer_email ?? '');
    $ticket_owner_id = (int)hck_get_ticket_user_id($ticket);
    $user = $ticket_owner_id > 0 ? get_userdata($ticket_owner_id) : false;
    if (!$email && $user) $email=sanitize_email($user->user_email);
    if (!$email || !is_email($email)) return $strict_enqueue ? true : null;
    $notification_key='hck:reopen-decision:'.$ticket_id.':'.absint($request_id).':'.($approved?'approved':'rejected');
    if (hck_email_outbox_has_key($notification_key)) return true;
    $tags = hck_email_build_tags($ticket, $user);
    $tags['{reason}'] = $note ?: 'If you still need assistance, please create a new support ticket.';
    if ($ticket_owner_id <= 0 && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url=HCK_HelpCenter_Integration::create_guest_access_link($ticket_id,$email,$ticket->customer_name ?: 'Customer');
        if (!$guest_url) return $strict_enqueue ? hck_notification_enqueue_error('guest_access','reopen_decision') : false;
        $tags['{ticket_url}']=$guest_url;
    }
    if ($approved) $queued=hck_queue_template_mail($email, 'email_reopen_approved_customer', $tags, '', $notification_key, 'reopen_approved',$defer_dispatch);
    else $queued=hck_queue_template_mail($email, 'email_reopen_rejected_customer', $tags, '', $notification_key, 'reopen_rejected',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','reopen_decision');
    return $queued;
}
function hck_ajax_phase2_review_reopen() {
    if (!hck_is_agent()) wp_send_json_error(array('message'=>'Unauthorized'),403);
    hck_require_agent_queue_write_access('hck');
    check_ajax_referer('hck_nonce','nonce');
    $id=absint($_POST['request_id'] ?? 0); $decision=sanitize_key($_POST['decision'] ?? ''); $note=sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));
    if (!$id || !in_array($decision,array('approve','reject'),true)) wp_send_json_error(array('message'=>'Invalid request.'));
    global $wpdb; $table=$wpdb->prefix.'hck_ticket_reopen_requests'; $request=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND status='pending'",$id));
    if (!$request) wp_send_json_error(array('message'=>'This request has already been reviewed.'));
    $ticket=hck_get_ticket((int)$request->ticket_id); if (!$ticket || !empty($ticket->merged_into)) wp_send_json_error(array('message'=>'Ticket is no longer eligible for reopening.'));
    $reviewer_id=(int)get_current_user_id();
    $is_assigned_agent=(hck_get_ticket_agent_id($ticket)===$reviewer_id) || ((int)($ticket->assigned_to ?? 0)===$reviewer_id);
    if (!hck_phase2_is_supervisor() && !$is_assigned_agent) wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can review this request.'),403);
    $reopen_agent_id = $decision === 'approve' ? hck_get_ticket_agent_id($ticket) : 0;
    $transaction_tables = array($wpdb->prefix.'hck_tickets',$table,$wpdb->prefix.'hck_ticket_logs');
    if ($decision === 'approve') $transaction_tables[] = $wpdb->prefix.'hck_ticket_messages';
    $transaction_tables = hck_notification_transaction_tables($transaction_tables, hck_get_ticket_user_id($ticket) <= 0);
    if ($transaction_tables === false || !hck_phase2_tables_are_transactional($transaction_tables)) {
        wp_send_json_error(array('message'=>'Reopen review is temporarily unavailable because ticket, message or audit storage is not transaction-ready.'),503);
    }

    $has_capacity_lock = false;
    if ($reopen_agent_id) {
        // HCK reopen approvals consume HCK ticket capacity only. HelpCenter
        // conversations have their own independent capacity policy.
        if (!function_exists('hck_acquire_agent_capacity_lock')
            || !function_exists('hck_release_agent_capacity_lock')
            || !function_exists('hck_get_agent_ticket_workload_count')
            || !function_exists('hck_get_agent_ticket_capacity')) {
            wp_send_json_error(array('message'=>'HCK ticket capacity could not be verified. Please retry or contact a supervisor.'),503);
        }
        if (!hck_acquire_agent_capacity_lock($reopen_agent_id, 3)) {
            wp_send_json_error(array('message'=>'The assigned agent HCK workload is being updated. Please retry the reopen review shortly.'),409);
        }
        $has_capacity_lock = true;
        if (function_exists('hck_agent_queue_is_excluded') && hck_agent_queue_is_excluded($reopen_agent_id, 'hck')) {
            hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'This ticket is assigned to an agent who has been removed from the HCK Ticket queue. Restore their queue access or transfer the ticket to an eligible agent before approving the reopen request.'),409);
        }
        $hck_load = (int) hck_get_agent_ticket_workload_count($reopen_agent_id, (int)$ticket->id);
        $hck_capacity = max(1, (int) hck_get_agent_ticket_capacity($reopen_agent_id));
        if ($hck_load >= PHP_INT_MAX) {
            hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'The assigned agent HCK workload could not be verified. Please retry.'),503);
        }
        if ($hck_load >= $hck_capacity) {
            hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'This ticket cannot be reopened because its assigned agent has reached their HCK ticket capacity (' . $hck_capacity . '). Transfer it to another agent or unassign it first.'),409);
        }
    }

    $now=current_time('mysql');
    $wpdb->last_error = '';
    if ($wpdb->query('START TRANSACTION') === false) {
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The database could not start a safe reopen review. No changes were made. Please retry.'),503);
    }
    $locked_ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id=%d FOR UPDATE",(int)$ticket->id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The ticket could not be locked for reopen review. Please retry.'),503);
    }
    if (!$locked_ticket || !empty($locked_ticket->merged_into) || !in_array((string)$locked_ticket->status,array('closed','resolved'),true)) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'Ticket is no longer eligible for reopening.'),409);
    }
    $wpdb->last_error = '';
    $locked_request = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND ticket_id=%d AND status='pending' FOR UPDATE",$id,(int)$locked_ticket->id));
    if (!empty($wpdb->last_error)) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The reopen request could not be locked. Please retry.'),503);
    }
    if (!$locked_request) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'This request is no longer pending. Refresh and try again.'),409);
    }
    $ticket = $locked_ticket;
    $current_assigned_agent = hck_get_ticket_agent_id($ticket);
    $is_assigned_agent = $current_assigned_agent === $reviewer_id || (int)($ticket->assigned_to ?? 0) === $reviewer_id;
    if (!hck_phase2_is_supervisor() && !$is_assigned_agent) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can review this request.'),403);
    }
    if ($decision === 'approve' && $current_assigned_agent !== $reopen_agent_id) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The ticket assignment changed while this reopen request was being reviewed. Refresh and try again.'),409);
    }
    if ($decision === 'approve' && $reopen_agent_id) {
        $locked_load = (int) hck_get_agent_ticket_workload_count($reopen_agent_id,(int)$ticket->id);
        $locked_capacity = max(1, (int) hck_get_agent_ticket_capacity($reopen_agent_id));
        if ($locked_load >= PHP_INT_MAX) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'HCK ticket capacity could not be verified under lock. No reopen was committed.'),503);
        }
        if ($locked_load >= $locked_capacity) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'HCK ticket capacity is full. Transfer the ticket or adjust the agent capacity before reopening.'),409);
        }
    }
    $updated=$wpdb->update($table,array('status'=>$decision==='approve'?'approved':'rejected','reviewed_by'=>get_current_user_id(),'review_note'=>$note,'reviewed_at'=>$now),array('id'=>$id,'status'=>'pending'));
    if ($updated!==1) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'Request changed while you were reviewing it. Refresh and try again.'));
    }
    if ($decision==='approve') {
        $ticket_update=$wpdb->update($wpdb->prefix.'hck_tickets',array('status'=>'in_progress','resolved_at'=>null,'closed_at'=>null,'reminder_sent_at'=>null,'last_reply_by_admin'=>0,'rating'=>null,'rating_comment'=>null,'rated_at'=>null,'updated_at'=>$now),array('id'=>$ticket->id));
        if ($ticket_update!==1) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'Ticket could not be reopened. The request remains pending.'));
        }
        $system_message=$wpdb->insert($wpdb->prefix.'hck_ticket_messages',array('ticket_id'=>$ticket->id,'user_id'=>get_current_user_id(),'message'=>'Support approved the customer’s request to reopen this ticket.','is_admin'=>1,'is_system'=>1,'created_at'=>$now));
        $system_message_id = (int)$wpdb->insert_id;
        if (!$system_message || $system_message_id <= 0) {
            $wpdb->query('ROLLBACK');
            if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'The reopen event could not be recorded. No changes were committed.'));
        }
    }
    $log_table = $wpdb->prefix . 'hck_ticket_logs';
    $log_insert = $wpdb->insert($log_table,array('ticket_id'=>(int)$ticket->id,'user_id'=>$reviewer_id,'action'=>$decision==='approve'?'reopen_approved':'reopen_rejected','details'=>$note ?: ('Reopen request '.$decision.'.'),'created_at'=>$now));
    $reopen_log_id = (int)$wpdb->insert_id;
    if (!$log_insert || $reopen_log_id <= 0) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The reopen decision audit record could not be saved. No changes were committed.'),500);
    }
    $new_request_status = $decision==='approve' ? 'approved' : 'rejected';
    // Customer email and browser-push intent share the decision transaction.
    $notification_result = hck_phase2_notify_reopen_decision($ticket,$decision==='approve',$note,$id,true);
    if (is_wp_error($notification_result)) {
        $wpdb->query('ROLLBACK');
        if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
        wp_send_json_error(array('message'=>'The reopen decision notification could not be saved. No decision was committed. Please retry.'),503);
    }
    $wpdb->last_error = '';
    $commit_result = $wpdb->query('COMMIT');
    if ($commit_result === false) {
        $wpdb->query('ROLLBACK');
        $wpdb->last_error = '';
        $persisted_request = $wpdb->get_row($wpdb->prepare("SELECT status,reviewed_by FROM {$table} WHERE id=%d AND ticket_id=%d",$id,(int)$ticket->id));
        $request_error = (string)$wpdb->last_error;
        $request_confirmed = $request_error === '' && $persisted_request && (string)$persisted_request->status === $new_request_status && (int)$persisted_request->reviewed_by === $reviewer_id;
        $ticket_confirmed = true;
        if ($decision === 'approve') {
            $wpdb->last_error = '';
            $persisted_ticket = $wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}hck_tickets WHERE id=%d",(int)$ticket->id));
            $ticket_error = (string)$wpdb->last_error;
            $wpdb->last_error = '';
            $persisted_message = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}hck_ticket_messages WHERE id=%d AND ticket_id=%d",$system_message_id,(int)$ticket->id));
            $message_error = (string)$wpdb->last_error;
            $ticket_confirmed = $ticket_error === '' && $message_error === '' && $persisted_ticket && (string)$persisted_ticket->status === 'in_progress' && (int)$persisted_message === $system_message_id;
        }
        $wpdb->last_error = '';
        $persisted_log = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$log_table} WHERE id=%d AND ticket_id=%d AND action=%s",$reopen_log_id,(int)$ticket->id,$decision==='approve'?'reopen_approved':'reopen_rejected'));
        $log_error = (string)$wpdb->last_error;
        $log_confirmed = $log_error === '' && (int)$persisted_log === $reopen_log_id;
        if (!$request_confirmed || !$ticket_confirmed || !$log_confirmed) {
            if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
            wp_send_json_error(array('message'=>'The database could not confirm whether the reopen decision completed. Refresh the ticket and request before retrying.'),503);
        }
    }
    if ($has_capacity_lock) hck_release_agent_capacity_lock($reopen_agent_id);
    if (function_exists('hck_cf_live_enqueue_record')) {
        if ($decision === 'approve') {
            hck_cf_live_enqueue_record('hck_ticket',(int)$ticket->id);
            hck_cf_live_enqueue_record('hck_message',$system_message_id);
        }
        hck_cf_live_enqueue_record('hck_log',$reopen_log_id);
    }
    if ($decision==='approve') {
        // Approved reopen starts a new resolution cycle; never leave the old summary visible.
        delete_option('hck_ticket_ai_summary_'.(int)$ticket->id);
        $links_table=$wpdb->prefix.'hck_hc_links';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links_table))===$links_table) {
            $linked_hc_id=(int)$wpdb->get_var($wpdb->prepare("SELECT hc_ticket_id FROM {$links_table} WHERE hck_ticket_id=%d LIMIT 1",(int)$ticket->id));
            if ($linked_hc_id) { $hc_table=$wpdb->prefix.'hc_ai_escalations'; if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hc_table))===$hc_table) $wpdb->update($hc_table,array('ai_summary'=>'','ai_summary_at'=>null),array('id'=>$linked_hc_id),array('%s','%s'),array('%d')); }
        }
        if (class_exists('HCK_HelpCenter_Integration')) HCK_HelpCenter_Integration::sync_helpcenter_status((int)$ticket->id,'in_progress',get_current_user_id());
    }
    wp_send_json_success(array('message'=>$decision==='approve'?'Ticket reopened.':'Reopen request rejected.'));
}
add_action('wp_ajax_hck_phase2_review_reopen','hck_ajax_phase2_review_reopen');

function hck_phase2_admin_csat_page() {
    if (!hck_phase2_is_supervisor()) { echo '<div class="hck-admin-empty">Access denied.</div>'; return; }
    global $wpdb; $table=$wpdb->prefix.'hck_ticket_ratings'; $tickets=$wpdb->prefix.'hck_tickets';
    $days=isset($_GET['days'])?absint($_GET['days']):30; if (!in_array($days,array(7,30,90,365),true)) $days=30;
    $agent_filter=absint($_GET['agent'] ?? 0); $category_filter=sanitize_key(wp_unslash($_GET['category'] ?? ''));
    $since=gmdate('Y-m-d H:i:s',current_time('timestamp')-$days*DAY_IN_SECONDS);
    $where='r.created_at >= %s'; $args=array($since);
    if ($agent_filter) { $where.=' AND COALESCE(r.agent_id,t.agent_id)=%d'; $args[]=$agent_filter; }
    if ($category_filter!=='') { $where.=' AND t.category=%s'; $args[]=$category_filter; }
    $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total,ROUND(AVG(r.rating),2) average_rating,SUM(r.rating=5) five_star,SUM(r.rating=4) four_star,SUM(r.rating=3) three_star,SUM(r.rating=2) two_star,SUM(r.rating=1) one_star,SUM(r.resolved='no') unresolved FROM {$table} r LEFT JOIN {$tickets} t ON t.id=r.ticket_id WHERE {$where}",$args));
    $rows=$wpdb->get_results($wpdb->prepare("SELECT r.id,r.ticket_id,r.user_id,r.rating,r.resolved,r.comment,r.created_at,t.ticket_number,t.subject,COALESCE(r.agent_id,t.agent_id) AS agent_id,t.category FROM {$table} r LEFT JOIN {$tickets} t ON t.id=r.ticket_id WHERE {$where} ORDER BY r.created_at DESC LIMIT 250",$args));
    $agent_rows=$wpdb->get_results($wpdb->prepare("SELECT COALESCE(r.agent_id,t.agent_id) AS agent_id,COUNT(*) responses,ROUND(AVG(r.rating),2) average_rating,SUM(r.rating>=4) positive FROM {$table} r LEFT JOIN {$tickets} t ON t.id=r.ticket_id WHERE {$where} GROUP BY COALESCE(r.agent_id,t.agent_id) ORDER BY average_rating DESC,responses DESC",$args));
    $total=(int)($stats->total ?? 0); $positive=$total?round(((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} r LEFT JOIN {$tickets} t ON t.id=r.ticket_id WHERE {$where} AND r.rating>=4",$args)))/$total*100):0;
    $staff=array_merge((array)get_users(array('role__in'=>array('administrator','shop_manager','hc_support_agent'),'orderby'=>'display_name','number'=>300)),(array)get_users(array('capability'=>'hc_manage_ai_escalations','orderby'=>'display_name','number'=>300)),(array)get_users(array('capability'=>'hck_reply_tickets','orderby'=>'display_name','number'=>300)));
    $staff_map=array(); foreach($staff as $staff_user) $staff_map[(int)$staff_user->ID]=$staff_user; $staff=array_values($staff_map);
    $categories=hck_get_ticket_categories();
    echo '<div class="hck-admin-page-head"><div><h1>Customer Satisfaction</h1><p>Customer ratings, comments and agent-level quality signals.</p></div></div>';
    echo '<form method="get" class="hck-admin-card" style="padding:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:end"><input type="hidden" name="hck_page" value="admin-csat"><label>Period<select name="days">'; foreach(array(7=>'7 days',30=>'30 days',90=>'90 days',365=>'12 months') as $n=>$label) echo '<option value="'.(int)$n.'" '.selected($days,$n,false).'>'.esc_html($label).'</option>'; echo '</select></label><label>Agent<select name="agent"><option value="0">All agents</option>'; foreach($staff as $u) echo '<option value="'.(int)$u->ID.'" '.selected($agent_filter,(int)$u->ID,false).'>'.esc_html($u->display_name).'</option>'; echo '</select></label><label>Category<select name="category"><option value="">All categories</option>'; foreach($categories as $slug=>$label) echo '<option value="'.esc_attr($slug).'" '.selected($category_filter,$slug,false).'>'.esc_html($label).'</option>'; echo '</select></label><button class="hck-admin-btn hck-admin-btn-primary" type="submit">Apply filters</button></form>';
    echo '<div class="hck-admin-stats-grid">'; $cards=array('Responses'=>$total,'Average rating'=>$total?number_format((float)$stats->average_rating,2).'/5':'—','Positive ratings'=>$positive.'%','Needs more help'=>(int)$stats->unresolved); foreach($cards as $label=>$value) echo '<div class="hck-admin-stat-card"><span>'.esc_html($label).'</span><strong>'.esc_html((string)$value).'</strong></div>'; echo '</div>';
    echo '<div class="hck-admin-card"><div class="hck-admin-card-head"><h2>Rating distribution</h2></div><div class="hck-admin-card-body"><div class="hck-csat-distribution">'; foreach(array(5=>'five_star',4=>'four_star',3=>'three_star',2=>'two_star',1=>'one_star') as $star=>$field) { $count=(int)($stats->$field ?? 0); $pct=$total?round($count/$total*100):0; echo '<div class="hck-csat-distribution-row"><strong>'.$star.' ★</strong><div><span style="width:'.$pct.'%"></span></div><small>'.$count.' ('.$pct.'%)</small></div>'; } echo '</div></div></div>';
    echo '<div class="hck-admin-card"><div class="hck-admin-card-head"><h2>Agent satisfaction</h2></div><div class="hck-admin-card-body"><div class="hck-admin-table-wrap"><table class="hck-admin-table"><thead><tr><th>Agent</th><th>Responses</th><th>Average rating</th><th>Positive ratings</th></tr></thead><tbody>';
    if (!$agent_rows) echo '<tr><td colspan="4">No agent ratings in this period.</td></tr>';
    foreach((array)$agent_rows as $ar) { $u=$ar->agent_id?get_userdata((int)$ar->agent_id):false; $pct=(int)$ar->responses?round(((int)$ar->positive/(int)$ar->responses)*100):0; echo '<tr><td>'.esc_html($u?$u->display_name:'Unassigned / historical').'</td><td>'.(int)$ar->responses.'</td><td>'.esc_html($ar->average_rating===null?'—':number_format((float)$ar->average_rating,2).'/5').'</td><td>'.$pct.'%</td></tr>'; }
    echo '</tbody></table></div></div></div>';
    echo '<div class="hck-admin-card"><div class="hck-admin-card-head"><h2>Customer feedback</h2></div><div class="hck-admin-card-body"><div class="hck-admin-table-wrap"><table class="hck-admin-table"><thead><tr><th>Ticket</th><th>Rating</th><th>Outcome</th><th>Customer comment</th><th>Agent</th><th>Category</th><th>Date</th></tr></thead><tbody>';
    if (!$rows) echo '<tr><td colspan="7">No ratings in this period.</td></tr>';
    foreach((array)$rows as $r) { $agent=$r->agent_id?get_userdata((int)$r->agent_id):false; $url=hck_admin_url('view/'.(int)$r->ticket_id.'/'); echo '<tr><td><a href="'.esc_url($url).'">'.esc_html($r->ticket_number ?: '#'.$r->ticket_id).'</a><small>'.esc_html(wp_trim_words($r->subject,9,'…')).'</small></td><td><strong>'.(int)$r->rating.'/5 ★</strong></td><td>'.(!empty($r->resolved) && $r->resolved==='no' ? '<span class="hck-csat-needs-help">Needs more help</span>' : 'Resolved').'</td><td>'.esc_html($r->comment ?: '—').'</td><td>'.esc_html($agent?$agent->display_name:'Unassigned').'</td><td>'.esc_html($categories[$r->category] ?? ($r->category ?: '—')).'</td><td>'.esc_html(hck_format_date($r->created_at)).'</td></tr>'; }
    echo '</tbody></table></div></div></div>';
}
