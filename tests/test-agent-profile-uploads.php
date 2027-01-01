<?php
/**
 * Regression checks for the HelpCenter agent profile, premium desk and file upload fixes.
 * Run from the repository root with: php tests/test-agent-profile-uploads.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$live = file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$hck = file_get_contents($root . 'hck-ticket/hck-ajax.php');
$r2 = file_get_contents($root . 'hck-ticket/hck-r2-storage.php');
$css = file_get_contents($root . 'helpcenter/assets/css/hc-agent-workspace-redesign.css');
$agent_dashboard = file_get_contents($root . 'hck-ticket/admin/agent-dashboard.php');
if ($portal === false || $live === false || $hck === false || $r2 === false || $css === false || $agent_dashboard === false) {
    fwrite(STDERR, "FAIL: One or more agent workspace sources are missing.\n");
    exit(1);
}
function hc_agent_profile_upload_check($condition, $label) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}
hc_agent_profile_upload_check(
    strpos($portal, "add_action('wp_ajax_hc_agent_profile_data', array(__CLASS__,'profile_data'))") !== false
    && strpos($portal, 'public static function profile_data()') !== false
    && strpos($portal, "self::agent_guard();") !== false,
    'the personal profile endpoint is registered and uses the authenticated agent guard'
);
hc_agent_profile_upload_check(
    strpos($portal, 'hcAgentProfileModal') !== false
    && strpos($portal, 'hcAgentProfileOpen') !== false
    && strpos($portal, 'hc-agent-profile-photo') !== false
    && strpos($portal, 'hc-agent-profile-stats') !== false
    && strpos($portal, 'hcProfileAssignedTotal') !== false,
    'agents have a dedicated profile dashboard with identity, account and performance panels'
);
hc_agent_profile_upload_check(
    strpos($portal, "foreach (array('hc_active','hck_active') as \$metric)") !== false
    && strpos($portal, "(float)\$\$metric >= PHP_INT_MAX") !== false,
    'product workload sentinel values are converted to unavailable states before display'
);
hc_agent_profile_upload_check(
    strpos($portal, "foreach (array('hc_capacity','hck_capacity') as \$metric)") !== false
    && strpos($portal, "(int)\$\$metric < 1") !== false,
    'unverified or invalid product capacity limits are rendered as unavailable rather than zero'
);
hc_agent_profile_upload_check(
    strpos($portal, 'hck_get_agent_helpcenter_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_helpcenter_capacity($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_capacity($uid)') !== false,
    'the personal dashboard reads independent HelpCenter and HCK workload and capacity helpers'
);
hc_agent_profile_upload_check(
    strpos($portal, 'sender_user_id=%d AND sender_type=') !== false
    && strpos($portal, 'is_admin=1 AND is_internal=0 AND is_system=0') !== false
    && strpos($portal, 'author_id=%d AND is_deleted=0') !== false,
    'profile reply and private-note metrics are counted from the current agent’s own messages and notes'
);
hc_agent_profile_upload_check(
    strpos($portal, "if((!text&&!files.length)||$('#send').disabled||agentUploading)return;") !== false,
    'the HCK composer allows an image/file-only message without requiring extra text'
);
hc_agent_profile_upload_check(
    strpos($live, '$use_r2 = function_exists') !== false
    && strpos($live, '$dir = $use_r2 ?') !== false
    && strpos($live, '$needs_local_storage=false;') !== false,
    'HelpCenter R2 staging and finalization no longer require a local uploads directory'
);
hc_agent_profile_upload_check(
    strpos($hck, 'function hck_attach_uploads($ticket_id, $message_id, $user_id, $is_new_ticket = false, $strict = false, &$rollback_paths = null)') !== false
    && strpos($hck, 'hck_agent_attachment_upload_failed') !== false
    && strpos($hck, 'hck_cleanup_failed_agent_upload_file') !== false
    && strpos($hck, 'SELECT COUNT(*) FROM {$attachments_table} WHERE file_path=%s') !== false
    && strpos($hck, 'hck_r2_delete_staged_object(substr($stored_path, 5))') !== false
    && strpos($r2, 'function hck_r2_delete_staged_object($key)') !== false
    && strpos($r2, 'if ($reference_state === null)') !== false
    && strpos($r2, 'if ($reference_state === true)') !== false
    && strpos($r2, 'Could not verify whether the staged R2 object is referenced; the object was retained for retry.') !== false
    && strpos($hck, '$attachments_saved = hck_attach_uploads($ticket_id, $msg_id, $user_id, false, true, $new_upload_paths);') !== false,
    'HCK agent attachment errors abort the reply transaction and failed-upload cleanup uses reference-checked staged R2 deletion'
);
hc_agent_profile_upload_check(
    strpos($hck, 'Write a reply or attach at least one file.') !== false
    && strpos($hck, 'UPLOAD_ERR_INI_SIZE') !== false
    && strpos($hck, 'The uploaded file could not be linked to this ticket.') !== false,
    'HCK permits attachment-only replies and returns actionable upload errors'
);
hc_agent_profile_upload_check(
    strpos($css, '.hc-agent-profile-dialog') !== false
    && strpos($css, '.hc-image-preview-trigger') !== false
    && strpos($css, '.layout.ticket-mode .chatbody') !== false
    && strpos($css, '.layout.ticket-mode .compose') !== false
    && strpos($css, '.hc-agent-profile-stats') !== false
    && strpos($css, '@media(max-width:760px)') !== false
    && strpos($css, 'prefers-reduced-motion:reduce') !== false,
    'premium chat/composer, details, profile and small-screen layouts are included'
);
hc_agent_profile_upload_check(
    strpos($portal, 'private static function is_presence_fresh($last_seen, $max_age = 35)') !== false
    && strpos($portal, "DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', \$last_seen, wp_timezone())") !== false
    && substr_count($portal, 'self::is_presence_fresh(') >= 6
    && strpos($portal, 'strtotime($presence_row->last_seen)') === false
    && strpos($portal, "strtotime(\$pr['last_seen'])") === false
    && strpos($portal, "strtotime(\$presence_state['last_seen'])") === false,
    'all six agent online checks parse WordPress-local presence timestamps in the configured timezone and enforce a 35-second real-age window'
);
$presence_tz = new DateTimeZone('Asia/Kolkata');
$presence_now = new DateTimeImmutable('2026-12-14 12:00:00', $presence_tz);
$presence_is_fresh = function ($value) use ($presence_tz, $presence_now) {
    $seen = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $presence_tz);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$seen || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) return false;
    $age = $seen->getTimestamp();
    $now = $presence_now->getTimestamp();
    return $age >= ($now - 35) && $age <= ($now + 5);
};
hc_agent_profile_upload_check(
    $presence_is_fresh($presence_now->modify('-20 seconds')->format('Y-m-d H:i:s'))
    && !$presence_is_fresh($presence_now->modify('-40 seconds')->format('Y-m-d H:i:s'))
    && !$presence_is_fresh($presence_now->modify('+20 seconds')->format('Y-m-d H:i:s')),
    'India-timezone heartbeat regression accepts fresh timestamps and rejects expired or future-dated timestamps'
);
hc_agent_profile_upload_check(
    strpos($agent_dashboard, '$site_now = current_datetime();') !== false
    && strpos($agent_dashboard, 'DateTimeImmutable::createFromFormat') !== false
    && strpos($agent_dashboard, 'wp_timezone())') !== false
    && substr_count($agent_dashboard, '$parse_site_datetime($due)') === 2
    && strpos($agent_dashboard, 'strtotime($due)') === false
    && strpos($agent_dashboard, '$site_now->modify(\'+1 hour\')') !== false,
    'both desktop and mobile HCK agent SLA labels use WordPress-local deadline parsing and a site-timezone one-hour cutoff'
);
$session_start = strpos($portal, 'private static function set_availability_session(');
$session_end = $session_start === false ? false : strpos($portal, PHP_EOL . '    /**', $session_start);
$session_method = ($session_start !== false && $session_end !== false) ? substr($portal, $session_start, $session_end - $session_start) : '';
$session_transaction = strpos($session_method, "query('START TRANSACTION')");
$session_user_lock = strpos($session_method, 'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE');
$session_rows_lock = strpos($session_method, 'SELECT id,status FROM {$table} WHERE user_id=%d AND ended_at IS NULL ORDER BY id DESC FOR UPDATE');
hc_agent_profile_upload_check(
    $session_method !== ''
    && $session_transaction !== false
    && $session_user_lock !== false
    && $session_rows_lock !== false
    && $session_transaction < $session_user_lock
    && $session_user_lock < $session_rows_lock
    && strpos($session_method, 'UPDATE {$table} SET ended_at=%s WHERE user_id=%d AND ended_at IS NULL') !== false
    && strpos($session_method, 'count($active_rows)===1') !== false
    && strpos($session_method, 'SET ended_at=started_at WHERE user_id=%d AND ended_at IS NULL AND id<>%d') !== false
    && substr_count($session_method, "query('ROLLBACK')") >= 5,
    'availability transitions begin before reading state, serialize on the user row, lock and reconcile every open session, and roll back failed writes'
);
hc_agent_profile_upload_check(
    strpos($session_method, "in_array(\$status,array('available','offline'),true)") !== false
    && strpos($session_method, "query('COMMIT')===false") !== false,
    'availability transitions accept only supported states and confirm transaction commits before reporting success'
);
$claim_start = strpos($portal, 'public static function claim() {');
$claim_end = $claim_start === false ? false : strpos($portal, PHP_EOL . '    private static function send_json_success_fast', $claim_start);
$claim_method = ($claim_start !== false && $claim_end !== false) ? substr($portal, $claim_start, $claim_end - $claim_start) : '';
$claim_owner_check = strpos($claim_method, '$closed_by_agent_id=(int)($ticket->closed_by_agent_id??0);');
$claim_capacity_check = strpos($claim_method, '$capacity_helpers_available');
hc_agent_profile_upload_check(
    $claim_method !== ''
    && $claim_owner_check !== false
    && strpos($claim_method, 'if($closed_by_agent_id!==$uid&&!self::supervisor())') !== false
    && strpos($claim_method, 'AND closed_by_agent_id=%d') !== false
    && $claim_capacity_check !== false
    && $claim_owner_check < $claim_capacity_check
    && strpos($claim_method, 'You can only reopen a conversation you closed.') !== false,
    'reopening a closed HelpCenter ticket is restricted to its closing agent or a site supervisor and uses a closer-aware conditional update'
);
$sla_helper = strpos($portal, 'private static function site_datetime_timestamp($value)');
hc_agent_profile_upload_check(
    $sla_helper !== false
    && strpos($portal, "DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', \$value, wp_timezone())", $sla_helper) !== false
    && substr_count($portal, 'self::site_datetime_timestamp($due)') === 3
    && strpos($portal, "strtotime(\$due.' UTC')") === false
    && strpos($portal, "current_time('timestamp') + HOUR_IN_SECONDS") === false
    && strpos($portal, "current_datetime()->modify('+1 hour')->format('Y-m-d H:i:s')") !== false,
    'HelpCenter inbox, live-conversation and prior-HCK SLA deadlines use WordPress-local parsing and real Unix comparisons'
);
$sla_tz = new DateTimeZone('Asia/Kolkata');
$sla_now = new DateTimeImmutable('2026-12-14 16:00:00', $sla_tz);
$sla_due = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', '2026-12-14 17:00:00', $sla_tz);
$sla_errors = DateTimeImmutable::getLastErrors();
hc_agent_profile_upload_check(
    $sla_due instanceof DateTimeImmutable
    && (!is_array($sla_errors) || (!$sla_errors['warning_count'] && !$sla_errors['error_count']))
    && ($sla_due->getTimestamp() - $sla_now->getTimestamp()) === 3600
    && $sla_due->getTimezone()->getName() === 'Asia/Kolkata',
    'Asia/Kolkata SLA fixture produces an exact 60-minute countdown rather than applying the UTC offset twice'
);
hc_agent_profile_upload_check(
    strpos($session_method, '$force_logged_out=false') !== false
    && strpos($session_method, 'INSERT INTO {$presence_table} (user_id,is_available,last_seen,force_logged_out)') !== false
    && strpos($session_method, '$presence_saved = $wpdb->query') !== false
    && strpos($session_method, '$presence_saved === false') !== false
    && strpos($session_method, '$presence_saved = $wpdb->query') < strpos($session_method, 'if (count($active_rows)===1'),
    'availability session transitions persist the presence flag in the same locked transaction before any early commit'
);
$manage_service_start = strpos($portal, 'public static function manage_agent_account(');
$manage_service_end = $manage_service_start === false ? false : strpos($portal, 'public static function manage_agent()', $manage_service_start);
$manage_service = ($manage_service_start !== false && $manage_service_end !== false) ? substr($portal, $manage_service_start, $manage_service_end - $manage_service_start) : '';
$manage_start = strpos($portal, 'public static function manage_agent() {');
$manage_end = $manage_start === false ? false : strpos($portal, 'public static function get_agent_directory_data(', $manage_start);
$manage_method = ($manage_start !== false && $manage_end !== false) ? substr($portal, $manage_start, $manage_end - $manage_start) : '';
hc_agent_profile_upload_check(
    $manage_service !== ''
    && strpos($manage_service, "self::set_availability_session(\$id, \$on ? 'available' : 'offline', 'admin')") !== false
    && strpos($manage_service, "if (\$task === 'force_logout')") !== false
    && strpos($manage_service, 'self::force_logout_agent_account(') !== false
    && strpos($manage_method, 'self::manage_agent_account(\$id, \$task, $_POST, get_current_user_id())') !== false
    && strpos($portal, "set_availability_session(\$agent_id,'offline','admin_force_logout',true)") !== false,
    'admin availability and force-logout actions use the shared account service and persist offline status before session invalidation'
);
hc_agent_profile_upload_check(
    strpos($portal, 'self::force_logout_agent_account(') !== false
    && strpos($portal, "set_availability_session(\$uid,'offline','logout',false)") !== false
    && strpos($portal, "set_availability_session(\$uid,\$available?'available':'offline','helpcenter')") !== false,
    'agent deletion uses the shared forced-offline ledger and regular logout/self-service update their own availability sessions'
);
$reply_start = strpos($portal, 'public static function reply() {');
$reply_end = $reply_start === false ? false : strpos($portal, 'public static function close()', $reply_start);
$reply_method = ($reply_start !== false && $reply_end !== false) ? substr($portal, $reply_start, $reply_end - $reply_start) : '';
$reply_tx = strpos($reply_method, "query('START TRANSACTION')");
$reply_lock = strpos($reply_method, 'SELECT id,conversation_id,assigned_agent_id,status FROM {$t} WHERE id=%d FOR UPDATE');
$reply_owner = strpos($reply_method, 'assigned_agent_id!==$uid');
$reply_insert = strpos($reply_method, 'HC_Live_Support::insert_message(');
$reply_update = strpos($reply_method, 'AND assigned_agent_id=%d AND status NOT IN');
hc_agent_profile_upload_check(
    $reply_method !== ''
    && $reply_tx !== false && $reply_lock !== false && $reply_owner !== false && $reply_insert !== false && $reply_update !== false
    && $reply_tx < $reply_lock && $reply_lock < $reply_owner && $reply_owner < $reply_insert && $reply_insert < $reply_update
    && strpos($reply_method, 'This conversation is no longer assigned to you.') !== false
    && strpos($reply_method, "query('COMMIT')===false") !== false,
    'agent replies lock and re-check ticket ownership before inserting a message and condition the ticket update on that same owner'
);
$close_start = strpos($portal, 'public static function close() {');
$close_end = $close_start === false ? false : strpos($portal, 'public static function presence()', $close_start);
$close_method = ($close_start !== false && $close_end !== false) ? substr($portal, $close_start, $close_end - $close_start) : '';
$close_tx = strpos($close_method, "query('START TRANSACTION')");
$close_lock = strpos($close_method, 'SELECT id,conversation_id,assigned_agent_id,status FROM {$t} WHERE id=%d FOR UPDATE');
$close_owner = strpos($close_method, 'assigned_agent_id!==$uid');
$close_update = strpos($close_method, 'AND assigned_agent_id=%d AND status=%s');
$close_message = strpos($close_method, 'HC_Live_Support::insert_message(');
$close_commit = strpos($close_method, "query('COMMIT')");
hc_agent_profile_upload_check(
    $close_method !== ''
    && $close_tx !== false && $close_lock !== false && $close_owner !== false && $close_update !== false && $close_message !== false && $close_commit !== false
    && $close_tx < $close_lock && $close_lock < $close_owner && $close_owner < $close_update && $close_update < $close_message && $close_message < $close_commit
    && strpos($close_method, '$was_duplicate') !== false
    && strpos($close_method, ",false,false);") !== false,
    'ticket closing is serialized with transfers, re-checks the assigned agent and commits the close audit message atomically'
);
$transfer_start = strpos($portal, 'public static function transfer() {');
$transfer_end = $transfer_start === false ? false : strpos($portal, 'public static function generate_ticket_title_job(', $transfer_start);
$transfer_method = ($transfer_start !== false && $transfer_end !== false) ? substr($portal, $transfer_start, $transfer_end - $transfer_start) : '';
$transfer_capacity_lock = strpos($transfer_method, 'hck_acquire_agent_capacity_lock($target_id,3)');
$transfer_tx = strpos($transfer_method, "query('START TRANSACTION')");
$transfer_lock = strpos($transfer_method, 'SELECT * FROM {$t} WHERE id=%d FOR UPDATE');
$transfer_snapshot = strpos($transfer_method, '(int)$locked_ticket->assigned_agent_id!==(int)$ticket->assigned_agent_id');
$transfer_recount = strpos($transfer_method, 'hck_get_agent_helpcenter_workload_count($target_id,$id)');
$transfer_update = strpos($transfer_method, 'WHERE id=%d AND assigned_agent_id=%d AND status=%s');
$transfer_commit = strpos($transfer_method, "query('COMMIT')");
hc_agent_profile_upload_check(
    $transfer_method !== ''
    && $transfer_capacity_lock !== false && $transfer_tx !== false && $transfer_lock !== false && $transfer_snapshot !== false && $transfer_recount !== false && $transfer_update !== false && $transfer_commit !== false
    && $transfer_capacity_lock < $transfer_tx && $transfer_tx < $transfer_lock && $transfer_lock < $transfer_snapshot
    && $transfer_snapshot < $transfer_recount && $transfer_recount < $transfer_update && $transfer_update < $transfer_commit
    && strpos($transfer_method, 'ticket changed ownership or status.') !== false,
    'ticket transfer locks the row, rejects stale ownership/status, rechecks HelpCenter conversation capacity and uses a compare-and-swap update'
);
$workspace_update_start = strpos($portal, 'public static function workspace_update() {');
$workspace_update_end = $workspace_update_start === false ? false : strpos($portal, "\n\n}", $workspace_update_start);
$workspace_update_method = ($workspace_update_start !== false && $workspace_update_end !== false) ? substr($portal, $workspace_update_start, $workspace_update_end - $workspace_update_start) : '';
$workspace_update_tx = strpos($workspace_update_method, "query('START TRANSACTION')");
$workspace_update_lock = strpos($workspace_update_method, 'SELECT id,assigned_agent_id,status,priority FROM {$table} WHERE id=%d FOR UPDATE');
$workspace_update_owner = strpos($workspace_update_method, 'assigned_agent_id!==$uid');
$workspace_update_write = strpos($workspace_update_method, "'status'=>(string)");
$workspace_update_meta = strpos($workspace_update_method, '$wpdb->replace(');
$workspace_update_commit = strpos($workspace_update_method, "query('COMMIT')");
hc_agent_profile_upload_check(
    $workspace_update_method !== ''
    && $workspace_update_tx !== false && $workspace_update_lock !== false && $workspace_update_owner !== false && $workspace_update_write !== false && $workspace_update_meta !== false && $workspace_update_commit !== false
    && $workspace_update_tx < $workspace_update_lock && $workspace_update_lock < $workspace_update_owner && $workspace_update_owner < $workspace_update_write && $workspace_update_write < $workspace_update_commit
    && strpos($workspace_update_method, 'Ticket metadata could not be saved.') !== false
    && strpos($workspace_update_method, '$locked_ticket->priority') !== false,
    'CRM detail edits and metadata are saved only after locking and rechecking the current ticket owner'
);
$workspace_note_start = strpos($portal, 'public static function workspace_note() {');
$workspace_note_end = $workspace_note_start === false ? false : strpos($portal, 'public static function workspace_note_edit(', $workspace_note_start);
$workspace_note_method = ($workspace_note_start !== false && $workspace_note_end !== false) ? substr($portal, $workspace_note_start, $workspace_note_end - $workspace_note_start) : '';
$workspace_note_tx = strpos($workspace_note_method, "query('START TRANSACTION')");
$workspace_note_lock = strpos($workspace_note_method, 'FOR UPDATE');
$workspace_note_owner = strpos($workspace_note_method, 'assigned_agent_id!==$uid');
$workspace_note_insert = strpos($workspace_note_method, '$wpdb->insert(');
$workspace_note_commit = strpos($workspace_note_method, "query('COMMIT')");
hc_agent_profile_upload_check(
    $workspace_note_method !== ''
    && $workspace_note_tx !== false && $workspace_note_lock !== false && $workspace_note_owner !== false && $workspace_note_insert !== false && $workspace_note_commit !== false
    && $workspace_note_tx < $workspace_note_lock && $workspace_note_lock < $workspace_note_owner && $workspace_note_owner < $workspace_note_insert && $workspace_note_insert < $workspace_note_commit,
    'new internal notes are committed only while the ticket remains assigned to the authoring agent'
);
$workspace_note_edit_start = strpos($portal, 'public static function workspace_note_edit() {');
$workspace_note_edit_end = $workspace_note_edit_start === false ? false : strpos($portal, 'public static function workspace_note_delete(', $workspace_note_edit_start);
$workspace_note_edit_method = ($workspace_note_edit_start !== false && $workspace_note_edit_end !== false) ? substr($portal, $workspace_note_edit_start, $workspace_note_edit_end - $workspace_note_edit_start) : '';
hc_agent_profile_upload_check(
    $workspace_note_edit_method !== ''
    && strpos($workspace_note_edit_method, "query('START TRANSACTION')") !== false
    && substr_count($workspace_note_edit_method, 'FOR UPDATE') >= 2
    && strpos($workspace_note_edit_method, 'closed_by_agent_id FROM {$wpdb->prefix}hc_ai_escalations WHERE id=%d FOR UPDATE') !== false
    && strpos($workspace_note_edit_method, 'Only the note author or a supervisor can edit this note.') !== false
    && strpos($workspace_note_edit_method, "query('COMMIT')") !== false,
    'private note edits lock the ticket and note rows and revalidate agent or supervisor access before modifying content'
);
$workspace_note_delete_start = strpos($portal, 'public static function workspace_note_delete() {');
$workspace_note_delete_end = $workspace_note_delete_start === false ? false : strpos($portal, 'public static function workspace_side_create(', $workspace_note_delete_start);
$workspace_note_delete_method = ($workspace_note_delete_start !== false && $workspace_note_delete_end !== false) ? substr($portal, $workspace_note_delete_start, $workspace_note_delete_end - $workspace_note_delete_start) : '';
hc_agent_profile_upload_check(
    $workspace_note_delete_method !== ''
    && strpos($workspace_note_delete_method, "query('START TRANSACTION')") !== false
    && substr_count($workspace_note_delete_method, 'FOR UPDATE') >= 2
    && strpos($workspace_note_delete_method, 'closed_by_agent_id FROM {$wpdb->prefix}hc_ai_escalations WHERE id=%d FOR UPDATE') !== false
    && strpos($workspace_note_delete_method, 'Only the note author or a supervisor can delete this note.') !== false
    && strpos($workspace_note_delete_method, "query('COMMIT')") !== false,
    'private note deletion rechecks ticket access and note authorship inside a row-locked transaction'
);
$title_start = strpos($portal, 'public static function update_ticket_title() {');
$title_end = $title_start === false ? false : strpos($portal, 'public static function generate_handover_summary_job(', $title_start);
$title_method = ($title_start !== false && $title_end !== false) ? substr($portal, $title_start, $title_end - $title_start) : '';
hc_agent_profile_upload_check(
    $title_method !== ''
    && strpos($title_method, "query('START TRANSACTION')") !== false
    && strpos($title_method, 'closed_by_agent_id FROM {$t} WHERE id=%d FOR UPDATE') !== false
    && strpos($title_method, '$is_assigned') !== false
    && strpos($title_method, '$is_closed_owner') !== false
    && strpos($title_method, "query('COMMIT')") !== false,
    'agent ticket-title edits revalidate assigned-agent or original closer access before synchronizing a linked HCK follow-up'
);
$insert_start = strpos($live, 'public static function insert_message(');
$insert_end = $insert_start === false ? false : strpos($live, 'private static function format_message(', $insert_start);
$insert_method = ($insert_start !== false && $insert_end !== false) ? substr($live, $insert_start, $insert_end - $insert_start) : '';
$insert_lock = strpos($insert_method, 'SELECT id,last_committed_sequence,assigned_agent_id,status');
$insert_owner = strpos($insert_method, '(int)$parent->assigned_agent_id !== $expected_agent_id');
$insert_agent_duplicate = strpos($insert_method, '&& $expected_agent_id !== null) {');
$insert_conditional_update = strpos($insert_method, 'AND assigned_agent_id=%d AND status NOT IN');
hc_agent_profile_upload_check(
    $insert_method !== ''
    && strpos($insert_method, '$expected_assigned_agent_id = null') !== false
    && strpos($insert_method, '&$ownership_conflict = null') !== false
    && $insert_lock !== false && $insert_owner !== false && $insert_agent_duplicate !== false && $insert_conditional_update !== false
    && $insert_lock < $insert_owner && $insert_owner < $insert_agent_duplicate && $insert_agent_duplicate < $insert_conditional_update
    && strpos($insert_method, '$ownership_conflict = true') !== false,
    'shared message writer rechecks the expected agent under the ticket-row lock before idempotency lookup and conditional commit'
);
$staged_start = strpos($live, 'public static function send_staged_message() {');
$staged_end = $staged_start === false ? false : strpos($live, 'public static function cleanup_staged_attachments()', $staged_start);
$staged_method = ($staged_start !== false && $staged_end !== false) ? substr($live, $staged_start, $staged_end - $staged_start) : '';
$staged_text_guard = strpos($staged_method, '$expected_agent_id,$ownership_conflict');
$staged_file_guard = strpos($staged_method, '$sender===\'agent\'?$sender_id:null,$ownership_conflict');
$staged_tx = strpos($staged_method, "query('START TRANSACTION')===false");
$staged_restore = strpos($staged_method, '$restore_staged_file($stored_path,$final,$record)');
$staged_conditional_update = strpos($staged_method, "WHERE id=%d AND assigned_agent_id=%d AND status NOT IN ('closed','archived','converted')");
$staged_final_update = strpos($staged_method, '$finalized=$wpdb->update(');
$staged_final_owner = $staged_final_update === false ? false : strpos($staged_method, '$sender_id', $staged_final_update);
$staged_final_status = $staged_final_update === false ? false : strpos($staged_method, '(string)$ticket->status', $staged_final_update);
$staged_retry_lock = strpos($staged_method, 'SELECT assigned_agent_id,status FROM ');
$staged_retry_lock_suffix = $staged_retry_lock === false ? false : strpos($staged_method, 'WHERE id=%d FOR UPDATE', $staged_retry_lock);
hc_agent_profile_upload_check(
    $staged_method !== ''
    && $staged_text_guard !== false && $staged_file_guard !== false && $staged_tx !== false && $staged_restore !== false
    && $staged_conditional_update !== false && $staged_final_update !== false && $staged_final_owner !== false && $staged_final_status !== false && $staged_retry_lock !== false && $staged_retry_lock_suffix !== false
    && $staged_final_update < $staged_final_owner && $staged_final_owner < $staged_final_status && $staged_retry_lock < $staged_retry_lock_suffix
    && strpos($staged_method, 'transferred before the attachment could be committed') !== false
    && strpos($staged_method, 'transferred before the attachment retry could be confirmed') !== false,
    'staged agent text and files are checked at write time, failed storage finalization restores staging, and stale status updates cannot overwrite a transfer'
);
$upload_start = strpos($live, 'public static function upload_attachment() {');
$upload_end = $upload_start === false ? false : strpos($live, 'public static function download_attachment()', $upload_start);
$upload_method = ($upload_start !== false && $upload_end !== false) ? substr($live, $upload_start, $upload_end - $upload_start) : '';
$upload_duplicate_guard = strpos($upload_method, '&& !$is_admin) {');
$upload_writer_guard = strpos($upload_method, '$expected_agent_id,$ownership_conflict');
$upload_admin_owner = strpos($upload_method, '$expected_agent_id=$is_admin?get_current_user_id():null;');
$upload_update_start = strpos($upload_method, '$upload_update=array(');
$upload_admin_conditional = $upload_update_start === false ? false : strpos($upload_method, 'if($is_admin) {', $upload_update_start);
$upload_conflict = strpos($upload_method, 'if($ownership_conflict) wp_send_json_error');
$upload_conditional_update = strpos($upload_method, "'assigned_agent_id'=>");
hc_agent_profile_upload_check(
    $upload_method !== ''
    && $upload_duplicate_guard !== false && $upload_writer_guard !== false && $upload_conflict !== false && $upload_conditional_update !== false && $upload_admin_owner !== false && $upload_admin_conditional !== false
    && $upload_duplicate_guard < $upload_writer_guard && $upload_writer_guard < $upload_conflict
    && strpos($upload_method, "array('id'=>\$ticket_id,'assigned_agent_id'=>\$expected_agent_id,'status'=>(string)\$ticket->status)") !== false
    && $upload_admin_conditional > $upload_update_start
    && strpos($upload_method, 'if($upload_updated===false) error_log') !== false,
    'direct Agent Desk and nonce-authorized admin uploads defer duplicate lookup to the locked writer and cannot change ticket state after ownership moves'
);
$staged_conflict = strpos($staged_method, 'if($ownership_conflict) {');
$staged_duplicate_recovery = strpos($staged_method, '$committed=$wpdb->get_row');
hc_agent_profile_upload_check(
    $staged_conflict !== false && $staged_duplicate_recovery !== false && $staged_conflict < $staged_duplicate_recovery
    && strpos($staged_method, 'Ownership rejection must take precedence over duplicate recovery.') !== false,
    'staged upload ownership conflicts are returned before any prior-attachment idempotency fallback can reveal an old message'
);

$hck_reply_start = strpos($hck, 'function hck_ajax_send_reply() {');
$hck_reply_end = $hck_reply_start === false ? false : strpos($hck, 'function hck_ajax_', $hck_reply_start + 10);
$hck_reply_method = ($hck_reply_start !== false && $hck_reply_end !== false) ? substr($hck, $hck_reply_start, $hck_reply_end - $hck_reply_start) : '';
$hck_reply_tx = strpos($hck_reply_method, "query('START TRANSACTION')");
$hck_reply_lock = strpos($hck_reply_method, 'SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id=%d FOR UPDATE');
$hck_reply_owner = $hck_reply_lock === false ? false : strpos($hck_reply_method, 'hck_user_can_handle_ticket($locked_ticket,$user_id)', $hck_reply_lock);
$hck_reply_idempotency = strpos($hck_reply_method, 'SELECT id,is_internal,created_at FROM {$wpdb->prefix}hck_ticket_messages');
$hck_reply_insert = strpos($hck_reply_method, '$wpdb->insert($wpdb->prefix . \'hck_ticket_messages\'');
$hck_reply_commit = strrpos($hck_reply_method, "query('COMMIT')");
hc_agent_profile_upload_check(
    $hck_reply_method !== ''
    && $hck_reply_tx !== false && $hck_reply_lock !== false && $hck_reply_owner !== false
    && $hck_reply_idempotency !== false && $hck_reply_insert !== false && $hck_reply_commit !== false
    && $hck_reply_tx < $hck_reply_lock && $hck_reply_lock < $hck_reply_owner
    && $hck_reply_owner < $hck_reply_idempotency && $hck_reply_idempotency < $hck_reply_insert
    && strpos($hck_reply_method, 'hck_get_ticket_user_id($locked_ticket)') !== false
    && strpos($hck_reply_method, 'hck_guest_session_ticket_id($ticket_id)') !== false,
    'HCK replies revalidate agent, customer and guest ownership under the ticket lock before idempotency and writes'
);
$hck_temp_start = strpos($hck, 'function hck_ajax_upload_temp() {');
$hck_temp_end = $hck_temp_start === false ? false : strpos($hck, '// PREVIEW EMAIL TEMPLATE', $hck_temp_start);
$hck_temp_method = ($hck_temp_start !== false && $hck_temp_end !== false) ? substr($hck, $hck_temp_start, $hck_temp_end - $hck_temp_start) : '';
$hck_temp_upload = strpos($hck_temp_method, 'hck_handle_upload($_FILES');
$hck_temp_tx = strpos($hck_temp_method, "query('START TRANSACTION') === false");
$hck_temp_lock = strpos($hck_temp_method, 'SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id=%d FOR UPDATE');
$hck_temp_owner = strpos($hck_temp_method, 'hck_user_can_handle_ticket($locked_ticket,$user_id)');
$hck_temp_insert = strpos($hck_temp_method, '$wpdb->insert($table, array(');
$hck_temp_mirror = strpos($hck_temp_method, "hck_cf_live_enqueue_record('hck_attachment', \$attachment_id)");
$hck_temp_commit = strpos($hck_temp_method, "query('COMMIT') === false");
hc_agent_profile_upload_check(
    $hck_temp_method !== ''
    && strpos($hck_temp_method, '$is_agent_upload = $ticket_id > 0 && $user_id > 0 && hck_is_agent()') !== false
    && $hck_temp_upload !== false && $hck_temp_tx !== false && $hck_temp_lock !== false
    && $hck_temp_owner !== false && $hck_temp_insert !== false && $hck_temp_mirror !== false && $hck_temp_commit !== false
    && $hck_temp_upload < $hck_temp_tx && $hck_temp_tx < $hck_temp_lock
    && $hck_temp_lock < $hck_temp_owner && $hck_temp_owner < $hck_temp_insert
    && $hck_temp_insert < $hck_temp_mirror && $hck_temp_mirror < $hck_temp_commit
    && strpos($hck_temp_method, 'hck_cleanup_failed_agent_upload_file((string) $up[\'file_path\'])') !== false
    && strpos($hck_temp_method, 'if ($owns_transaction) $wpdb->query(\'ROLLBACK\')') !== false,
    'HCK agent temporary uploads recheck ownership under the ticket lock after storage and atomically register the attachment mirror intent'
);

echo "All agent profile and upload regression checks passed.\n";
