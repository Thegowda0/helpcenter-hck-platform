<?php
/**
 * Contract tests for the durable HCK lifecycle email outbox.
 * Run from the repository root: php tests/test-hck-email-outbox.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$emails = file_get_contents($root . 'hck-ticket/hck-emails.php');
$phase = file_get_contents($root . 'hck-ticket/hck-phase2.php');
$ajax = file_get_contents($root . 'hck-ticket/hck-ajax.php');
$cron = file_get_contents($root . 'hck-ticket/hck-cron.php');
$settings = file_get_contents($root . 'hck-ticket/admin/settings.php');
$plugin = file_get_contents($root . 'helpcenter-hck-platform.php');
$push = file_get_contents($root . 'helpcenter/class-hc-web-push.php');
$integration = file_get_contents($root . 'hck-ticket/hck-integration.php');
foreach (array($emails,$phase,$ajax,$cron,$settings,$plugin,$push,$integration) as $source) {
    if ($source === false) { fwrite(STDERR, "FAIL: Could not read an HCK email outbox source file.\n"); exit(1); }
}
function hck_email_outbox_assert($condition, $label) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}
function hck_email_outbox_method($source, $name) {
    $marker = 'function ' . $name . '(';
    $start = strpos($source, $marker);
    if ($start === false) return '';
    $end = strpos($source, "\nfunction ", $start + strlen($marker));
    return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

$install = hck_email_outbox_method($emails, 'hck_email_outbox_install');
hck_email_outbox_assert(
    strpos($install, 'notification_key char(64)') !== false
    && strpos($install, 'recipient varchar(320)') !== false
    && strpos($install, 'body longtext') !== false
    && strpos($install, 'claim_token varchar(64)') !== false
    && strpos($install, 'KEY due_work') !== false
    && strpos($install, 'ENGINE=InnoDB') !== false
    && strpos($install, "update_option('hck_email_outbox_schema_version'") !== false,
    'outbox schema has a unique notification identity, durable payload, lease fields and InnoDB storage'
);
hck_email_outbox_assert(
    strpos($emails, "add_action('init','hck_email_outbox_install',8)") !== false
    && strpos($emails, "add_action('hck_email_outbox_flush','hck_email_outbox_flush'") !== false
    && strpos($emails, "add_action('hck_email_outbox_flush_now','hck_email_outbox_flush'") !== false
    && strpos($emails, "'hck_email_outbox_minute'") !== false,
    'schema setup and one-minute recovery worker are registered during normal plugin startup'
);

$enqueue = hck_email_outbox_method($emails, 'hck_email_outbox_enqueue');
hck_email_outbox_assert(
    strpos($enqueue, "hash('sha256'") !== false
    && strpos($enqueue, '$wpdb->insert($table') !== false
    && strpos($enqueue, 'SELECT id FROM') !== false
    && strpos($enqueue, 'wp_schedule_single_event') !== false,
    'queueing persists the rendered email before delivery and treats an existing event key as idempotent'
);
$template = hck_email_outbox_method($emails, 'hck_queue_template_mail');
hck_email_outbox_assert(
    strpos($template, 'hck_emails_enabled()') !== false
    && strpos($template, 'hck_get_email_template($key)') !== false
    && strpos($template, 'hck_email_outbox_enqueue(') !== false,
    'template emails are rendered using saved HCK templates before they enter the outbox'
);

$flush = hck_email_outbox_method($emails, 'hck_email_outbox_flush');
hck_email_outbox_assert(
    strpos($flush, "status='sending'") !== false
    && strpos($flush, 'attempts=attempts+1') !== false
    && strpos($flush, 'locked_until') !== false
    && strpos($flush, 'claim_token') !== false
    && strpos($flush, 'wp_mail(') !== false,
    'worker uses an expiring claim lease and token-fenced row ownership before mail delivery'
);
hck_email_outbox_assert(
    strpos($flush, "array('id'=>\$id,'status'=>'sending','claim_token'=>\$token)") !== false
    && strpos($flush, '$attempts >= 12') !== false
    && strpos($flush, 'min(3600,15*') !== false
    && strpos($flush, "status='failed'") !== false,
    'worker fences success/failure writes, retries with exponential backoff and stops after 12 failed attempts'
);
hck_email_outbox_assert(
    strpos($flush, "attempts>=12 AND (locked_until IS NULL OR locked_until<=%s)") !== false
    && strpos($flush, "'worker_retry_limit'") !== false,
    'expired workers that repeatedly crash cannot leave a maximum-attempt row stuck in sending forever'
);
hck_email_outbox_assert(
    strpos($flush, "if (!hck_emails_enabled())") !== false
    && strpos($flush, "'paused'=>true") !== false,
    'already-queued lifecycle emails pause when the global HCK email setting is disabled'
);

$diagnostics = hck_email_outbox_method($emails, 'hck_email_outbox_diagnostics');
hck_email_outbox_assert(
    strpos($diagnostics, 'pending_count') !== false
    && strpos($diagnostics, 'ready_count') !== false
    && strpos($diagnostics, 'leased_count') !== false
    && strpos($diagnostics, 'failed_count') !== false
    && strpos($diagnostics, 'sent_last_24h') !== false
    && strpos($diagnostics, 'last_error_code') !== false
    && strpos($diagnostics, 'SELECT *') === false,
    'diagnostics expose aggregate delivery state and safe failure metadata, not notification contents'
);
hck_email_outbox_assert(
    strpos($diagnostics, 'substr($email,0,1).\'***\'') !== false
    && strpos($diagnostics, "wp_next_scheduled('hck_email_outbox_flush')") !== false,
    'diagnostics mask the recipient and show whether the recurring recovery schedule exists'
);
$retry = hck_email_outbox_method($emails, 'hck_email_outbox_retry_failed_ajax');
hck_email_outbox_assert(
    strpos($retry, "current_user_can('manage_options')") !== false
    && strpos($retry, "check_ajax_referer('hck_nonce','nonce')") !== false
    && strpos($retry, "status='failed'") !== false
    && strpos($retry, 'LIMIT 50') !== false
    && strpos($retry, "'attempts'=>0") !== false
    && strpos($retry, 'wp_schedule_single_event') !== false,
    'manual retry is administrator-only, nonce-protected, bounded to 50 records and resets the retry budget'
);
$cleanup = hck_email_outbox_method($emails, 'hck_email_outbox_cleanup');
hck_email_outbox_assert(
    strpos($cleanup, "status='sent'") !== false
    && strpos($cleanup, "status='failed'") !== false
    && strpos($cleanup, '30*DAY_IN_SECONDS') !== false
    && strpos($cleanup, '90*DAY_IN_SECONDS') !== false
    && strpos($cleanup, "status='pending'") === false,
    'retention removes only old sent/terminal-failed rows and never purges pending lifecycle work'
);

foreach (array(
    'hck_notify_new_ticket_customer'=>'new_ticket_customer',
    'hck_notify_new_ticket_admin'=>'new_ticket_admin',
    'hck_notify_agent_ticket_assigned'=>'agent_assigned',
    'hck_notify_ticket_resolved'=>'ticket_resolved',
    'hck_notify_ticket_closed'=>'ticket_closed',
    'hck_notify_reminder'=>'ticket_reminder',
) as $name=>$type) {
    $body = hck_email_outbox_method($emails, $name);
    hck_email_outbox_assert(
        $body !== '' && strpos($body, 'hck_queue_mail(') !== false
        && strpos($body, "'".$type."'") !== false
        && strpos($body, 'hck_send_mail(') === false,
        $name . ' queues its event-specific message instead of sending SMTP inline'
    );
}
foreach (array(
    'hck_phase2_notify_merge'=>'ticket_merge_customer',
    'hck_phase2_notify_reopen_request'=>'reopen_request',
    'hck_phase2_notify_reopen_decision'=>'reopen_approved',
) as $name=>$type) {
    $body = hck_email_outbox_method($phase, $name);
    hck_email_outbox_assert(
        $body !== '' && strpos($body, 'hck_queue_template_mail(') !== false
        && strpos($body, "'".$type."'") !== false
        && strpos($body, 'hck_send_template_mail(') === false,
        $name . ' uses the durable template-email outbox'
    );
}
$merge = hck_email_outbox_method($phase, 'hck_phase2_notify_merge');
$request = hck_email_outbox_method($phase, 'hck_phase2_notify_reopen_request');
$decision = hck_email_outbox_method($phase, 'hck_phase2_notify_reopen_decision');
hck_email_outbox_assert(
    strpos($merge, 'hck_email_outbox_has_key(') < strpos($merge, 'create_guest_access_link')
    && strpos($decision, 'hck_email_outbox_has_key(') < strpos($decision, 'create_guest_access_link'),
    'retries do not mint new unused guest access tokens when the same lifecycle email is already queued'
);


$strict_helpers = array(
    'hck_notify_new_ticket_customer' => 'new_ticket_customer',
    'hck_notify_new_ticket_admin' => 'new_ticket_admin',
    'hck_notify_agent_ticket_assigned' => 'agent_assigned',
    'hck_notify_ticket_resolved' => 'ticket_resolved',
    'hck_notify_ticket_closed' => 'ticket_closed',
);
foreach ($strict_helpers as $name => $event) {
    $body = hck_email_outbox_method($emails, $name);
    hck_email_outbox_assert(
        strpos($body, '$strict_enqueue=null') !== false
        && strpos($body, '$strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch') !== false
        && strpos($body, 'hck_notification_enqueue_error(') !== false,
        $name . ' has explicit strict/deferred lifecycle persistence handling'
    );
}
$phase_strict_helpers = array(
    'hck_phase2_notify_merge' => 'ticket_merge_customer',
    'hck_phase2_notify_reopen_request' => 'reopen_request',
    'hck_phase2_notify_reopen_decision' => 'reopen_decision',
);
foreach ($phase_strict_helpers as $name => $event) {
    $body = hck_email_outbox_method($phase, $name);
    hck_email_outbox_assert(
        strpos($body, '$strict_enqueue=null') !== false
        && strpos($body, 'hck_notification_enqueue_error(') !== false,
        $name . ' distinguishes notification skips from eligible outbox failures'
    );
}
$resolved_notice = hck_email_outbox_method($emails, 'hck_notify_ticket_resolved');
$assigned_notice = hck_email_outbox_method($emails, 'hck_notify_agent_ticket_assigned');
hck_email_outbox_assert(
    strpos($resolved_notice, '$push_queued = HC_Web_Push::send') !== false
    && strpos($resolved_notice, '$strict_enqueue && $push_queued !== true') !== false
    && strpos($assigned_notice, '$strict_enqueue && $push_queued !== true') !== false,
    'strict status and assignment notifications fail closed when browser-push outbox persistence fails'
);
hck_email_outbox_assert(
    strpos($resolved_notice, 'if (!hck_emails_enabled()) return $strict_enqueue ? true : false;') !== false
    && strpos($resolved_notice, 'if (!$email) return $strict_enqueue ? true : false;') !== false
    && strpos($assigned_notice, 'if (!hck_emails_enabled() || !is_email($agent->user_email)) return $strict_enqueue ? true : false;') !== false,
    'disabled email and absent recipient addresses remain intentional skips instead of blocking ticket actions'
);


$status = hck_email_outbox_method($ajax, 'hck_ajax_admin_change_status');
$assign = hck_email_outbox_method($ajax, 'hck_commit_agent_assignment');
$create = hck_email_outbox_method($ajax, 'hck_ajax_create_ticket');
$create_on_behalf = hck_email_outbox_method($ajax, 'hck_ajax_create_ticket_on_behalf');
$request_handler = hck_email_outbox_method($phase, 'hck_ajax_phase2_request_reopen');
$review_handler = hck_email_outbox_method($phase, 'hck_ajax_phase2_review_reopen');
$merge_transaction = hck_email_outbox_method($phase, 'hck_phase2_merge_tickets');
$auto_close = hck_email_outbox_method($cron, 'hck_run_maintenance');

hck_email_outbox_assert(
    strpos($status, 'hck_notify_ticket_resolved($ticket_id, $status_log_id, true)') < strpos($status, "\$wpdb->query('COMMIT')")
    && strpos($status, 'hck_notify_ticket_closed($ticket_id, $status_log_id, true)') < strpos($status, "\$wpdb->query('COMMIT')")
    && strpos($assign, 'hck_notify_agent_ticket_assigned($ticket_id, $agent_id, $log_id, true)') < strpos($assign, "\$wpdb->query('COMMIT')")
    && strpos($create, 'hck_notify_new_ticket_customer($ticket_id, true)') < strpos($create, "\$wpdb->query('COMMIT')")
    && strpos($create, 'hck_notify_new_ticket_admin($ticket_id, true)') < strpos($create, "\$wpdb->query('COMMIT')"),
    'status, assignment and customer ticket notification rows are inserted before the business COMMIT'
);
hck_email_outbox_assert(
    strpos($create_on_behalf, "START TRANSACTION") !== false
    && strpos($create_on_behalf, 'hck_notification_transaction_tables(') !== false
    && strpos($create_on_behalf, 'hck_notify_new_ticket_customer($ticket_id,true)') < strpos($create_on_behalf, "\$wpdb->query('COMMIT')")
    && strpos($create_on_behalf, 'hck_notify_new_ticket_admin($ticket_id,true)') < strpos($create_on_behalf, "\$wpdb->query('COMMIT')")
    && strpos($create_on_behalf, 'hck_notify_agent_ticket_assigned($ticket_id,$agent_id,0,true)') < strpos($create_on_behalf, "\$wpdb->query('COMMIT')"),
    'agent-created-on-behalf tickets persist the opening message and notification intents in one transaction'
);
hck_email_outbox_assert(
    strpos($merge_transaction, "hck_phase2_notify_merge(\$source,\$target,\$target_log_id,true)") < strpos($merge_transaction, "\$wpdb->query('COMMIT')")
    && strpos($request_handler, 'hck_phase2_notify_reopen_request($ticket,$request_id,true)') < strpos($request_handler, "\$wpdb->query('COMMIT')")
    && strpos($review_handler, "hck_phase2_notify_reopen_decision(\$ticket,\$decision==='approve',\$note,\$id,true)") < strpos($review_handler, "\$wpdb->query('COMMIT')")
    && strpos($auto_close, 'hck_notify_ticket_closed($tid, $log_id, true)') < strpos($auto_close, "\$wpdb->query('COMMIT')"),
    'merge, reopen request/decision and automatic closure persist notifications before their transactions commit'
);

$commit_marker = "\$wpdb->query('COMMIT')";
hck_email_outbox_assert(
    strpos($create, 'is_wp_error($customer_notice)') < strpos($create, $commit_marker)
    && strpos($create, '$wpdb->query(\'ROLLBACK\')') !== false
    && strpos($create_on_behalf, 'is_wp_error($agent_notice)') < strpos($create_on_behalf, $commit_marker),
    'customer and agent-created tickets roll back when any eligible creation/assignment notification intent fails'
);
hck_email_outbox_assert(
    strpos($status, 'is_wp_error($notification_result)') < strpos($status, $commit_marker)
    && strpos($status, '$abort_status_change(') !== false
    && strpos($assign, 'is_wp_error($notification_result)') < strpos($assign, $commit_marker)
    && strpos($assign, '$abort_assignment(') !== false,
    'status and assignment handlers abort their transactions on notification persistence errors'
);
hck_email_outbox_assert(
    strpos($merge_transaction, 'is_wp_error($notification_result)') < strpos($merge_transaction, $commit_marker)
    && strpos($request_handler, 'is_wp_error($notification_result)') < strpos($request_handler, $commit_marker)
    && strpos($review_handler, 'is_wp_error($notification_result)') < strpos($review_handler, $commit_marker)
    && strpos($auto_close, 'is_wp_error($notification_result)') < strpos($auto_close, $commit_marker),
    'merge, reopen request/decision and auto-close roll back if an eligible notification intent cannot be stored'
);


hck_email_outbox_assert(
    strpos($emails, 'hck_email_outbox_dispatch_after_commit') !== false
    && strpos($emails, "register_shutdown_function('hck_email_outbox_dispatch_after_commit')") !== false
    && strpos($emails, "wp_schedule_single_event(time(),'hck_email_outbox_flush_now')") !== false
    && strpos($emails, "register_shutdown_function('hck_email_outbox_flush')") === false,
    'deferred email writes schedule a non-blocking worker only after commit instead of sending SMTP in shutdown'
);
hck_email_outbox_assert(
    strpos($push, 'private static $deferred_shutdown_registered = false') !== false
    && strpos($push, "register_shutdown_function(array(__CLASS__,'dispatch_outbox_after_commit'))") !== false
    && strpos($push, 'public static function dispatch_outbox_after_commit()') !== false
    && strpos($push, "if (\$defer_dispatch)") !== false
    && strpos($push, "} else {") !== false,
    'deferred browser push uses a post-commit dispatch callback; ordinary non-transactional push keeps its existing fast path'
);
hck_email_outbox_assert(
    strpos($push, "SELECT id FROM {\$table} WHERE notification_key=%s") !== false
    && strpos($push, '$duplicate = (int)$wpdb->get_var') !== false,
    'concurrent browser-push inserts tolerate the same unique event key without losing the already queued row'
);
hck_email_outbox_assert(
    strpos($emails, "if (\$require_guest_access)") !== false
    && strpos($emails, "\$wpdb->prefix.'hck_guest_access_tokens'") !== false
    && strpos($emails, "strtolower((string)(\$status->Engine ?? ''))!=='innodb'") !== false
    && strpos($integration, 'CREATE TABLE {$p}hck_guest_access_tokens') !== false,
    'guest-token generation is included in the same InnoDB transaction as guest lifecycle email intents'
);
hck_email_outbox_assert(
    strpos($emails, "'log-' . absint(\$event_id)") !== false
    && strpos($emails, '$assignment_event') !== false
    && strpos($emails, '$event_identity') !== false,
    'status and assignment idempotency keys use committed audit event IDs instead of second-resolution timestamps'
);

hck_email_outbox_assert(
    strpos($settings, 'hck-email-outbox-health') !== false
    && strpos($settings, 'pending_count') !== false
    && strpos($settings, 'failed_count') !== false
    && strpos($settings, 'hck_email_outbox_retry_failed') !== false
    && strpos($settings, "failed['recipient']") !== false,
    'HCK email settings screen displays outbox health, masked failures and an administrator retry action'
);
hck_email_outbox_assert(
    strpos($cron, 'Reminder saved to the durable email outbox') !== false,
    'scheduled reminders are logged as queued, not falsely reported as SMTP-accepted'
);

$reply_job = hck_email_outbox_method($ajax, 'hck_send_reply_notification_job');
hck_email_outbox_assert(
    strpos($reply_job, 'hck_reply_notice_attempts_') !== false
    && strpos($reply_job, 'wp_schedule_single_event') !== false
    && strpos($reply_job, 'hck_notify_customer_on_reply') !== false,
    'the existing HCK reply notification retry path remains separate and is not double-queued'
);

hck_email_outbox_assert(
    preg_match('/^[ \\t]*\\* Version: ([0-9]+\\.[0-9]+\\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?)[ \\t]*$/m', $plugin, $header_version) === 1
    && strpos($plugin, "define('HC_PLATFORM_VERSION', '" . $header_version[1] . "')") !== false,
    'plugin header and runtime updater versions remain aligned'
);
echo "All HCK lifecycle email outbox regression checks passed.\\n";
