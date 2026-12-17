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
foreach (array($emails,$phase,$ajax,$cron,$settings,$plugin) as $source) {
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

$status = hck_email_outbox_method($ajax, 'hck_ajax_admin_change_status');
$assign = hck_email_outbox_method($ajax, 'hck_commit_agent_assignment');
$request_handler = hck_email_outbox_method($phase, 'hck_ajax_phase2_request_reopen');
$review_handler = hck_email_outbox_method($phase, 'hck_ajax_phase2_review_reopen');
$merge_handler = hck_email_outbox_method($phase, 'hck_ajax_phase2_merge_ticket');
hck_email_outbox_assert(
    strpos($status, '$wpdb->query(\'COMMIT\')') < strpos($status, 'hck_notify_ticket_resolved($ticket_id)')
    && strpos($status, '$wpdb->query(\'COMMIT\')') < strpos($status, 'hck_notify_ticket_closed($ticket_id)')
    && strpos($assign, '$wpdb->query(\'COMMIT\')') < strpos($assign, 'hck_notify_agent_ticket_assigned($ticket_id, $agent_id)')
    && strpos($request_handler, '$wpdb->query(\'COMMIT\')') < strpos($request_handler, 'hck_phase2_notify_reopen_request($ticket,$request_id)')
    && strpos($review_handler, '$wpdb->query(\'COMMIT\')') < strpos($review_handler, 'hck_phase2_notify_reopen_decision(')
    && strpos($merge_handler, 'hck_phase2_merge_tickets($source,$target') < strpos($merge_handler, 'hck_phase2_notify_merge('),
    'status, assignment, reopen and merge emails are enqueued only after their data changes are committed'
);
hck_email_outbox_assert(
    strpos($settings, 'hck-email-outbox-health') !== false
    && strpos($settings, 'pending_count') !== false
    && strpos($settings, 'failed_count') !== false
    && strpos($settings, 'hck_email_outbox_retry_failed') !== false
    && strpos($settings, 'failed[\'recipient\']') !== false,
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
    strpos($plugin, '* Version: 0.1.141') !== false
    && strpos($plugin, "define('HC_PLATFORM_VERSION', '0.1.141')") !== false,
    'plugin header and runtime updater versions remain aligned'
);
echo "All HCK lifecycle email outbox regression checks passed.\n";
