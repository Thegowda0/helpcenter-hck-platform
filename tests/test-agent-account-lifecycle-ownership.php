<?php
/**
 * Source-contract regression checks for native WordPress agent deletion and data ownership.
 * Run from repository root: php tests/test-agent-account-lifecycle-ownership.php
 */
$root=__DIR__.'/../helpcenter-hck-platform/';
$portal=(string)file_get_contents($root.'helpcenter/class-hc-agent-portal.php');
$push=(string)file_get_contents($root.'helpcenter/class-hc-web-push.php');
$announcements=(string)file_get_contents($root.'helpcenter/class-hc-agent-announcements.php');
$plugin=(string)file_get_contents($root.'helpcenter-hck-platform.php');

function hc_account_lifecycle_check($condition,$label) {
    if (!$condition) {
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
function hc_account_lifecycle_method($source,$start,$end) {
    $a=strpos($source,$start);
    $b=$a===false?false:strpos($source,$end,$a+strlen($start));
    return ($a!==false&&$b!==false)?substr($source,$a,$b-$a):'';
}

$register=hc_account_lifecycle_method($portal,'public static function register() {','/**');
foreach (array('delete_user','wpmu_delete_user','remove_user_from_blog','deleted_user','hc_agent_cleanup_deleted_accounts') as $hook) {
    hc_account_lifecycle_check(strpos($register,"add_action('{$hook}'")!==false,"native {$hook} lifecycle hook is registered");
}

$create=hc_account_lifecycle_method($portal,'public static function create_support_agent_account(','public static function create_agent()');
hc_account_lifecycle_check(
    strpos($create,'has_action(\'delete_user\', $pre_delete_callback)')!==false
    && strpos($create,'remove_action(\'delete_user\', $pre_delete_callback')!==false
    && strpos($create,'finally')!==false
    && strpos($create,'add_action(\'delete_user\', $pre_delete_callback')!==false
    && strpos($create,'get_userdata($id)')!==false
    && strpos($create,'agent_manager_assignment_cleanup_incomplete')!==false,
    'failed agent creation suppresses only the unpublished account force-logout hook, restores it in finally and verifies deletion'
);

$pendingQueue=hc_account_lifecycle_method($portal,'private static function mutate_pending_account_queue(','private static function queue_agent_access_reconcile(');
hc_account_lifecycle_check(
    strpos($pendingQueue,'support_tables_are_transactional(array($wpdb->options))')!==false
    && strpos($pendingQueue,'START TRANSACTION')!==false
    && strpos($pendingQueue,'SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE')!==false
    && strpos($pendingQueue,'maybe_unserialize($raw)')!==false
    && strpos($pendingQueue,'$wpdb->update(')!==false
    && strpos($pendingQueue,"query('COMMIT')")!==false,
    'account retry queues use one InnoDB-locked option row and checked transactional read/modify/write'
);
hc_account_lifecycle_check(
    strpos($pendingQueue,'wp_generate_uuid4()')!==false
    && strpos($pendingQueue,'$expected_token')!==false
    && strpos($pendingQueue,'$expected_token === null || (string) ($pending[$key] ?? \'\') === (string) $expected_token')!==false,
    'retry completion removes only the exact queue generation it processed, preserving newer concurrent account events'
);
hc_account_lifecycle_check(
    strpos($pendingQueue,'wp_cache_delete($option_name, \'options\')')!==false
    && strpos($pendingQueue,'wp_cache_delete(\'alloptions\', \'options\')')!==false
    && strpos($pendingQueue,'wp_cache_delete(\'notoptions\', \'options\')')!==false,
    'transactional queue updates invalidate WordPress option caches after commit'
);
$deletedQueue=hc_account_lifecycle_method($portal,'private static function queue_deleted_agent_cleanup(','public static function schedule_deleted_agent_cleanup_retry(');
hc_account_lifecycle_check(
    strpos($deletedQueue,'mutate_pending_account_queue(')!==false
    && strpos($deletedQueue,'update_option(')===false,
    'deleted-account cleanup enqueue uses the serialized queue writer rather than a stale option snapshot'
);
$deletedRetry=hc_account_lifecycle_method($portal,'public static function retry_deleted_agent_cleanup(','public static function manage_agent_account(');
$accessRetry=hc_account_lifecycle_method($portal,'public static function retry_agent_access_reconcile(','public static function reconcile_user_support_access(');
hc_account_lifecycle_check(
    strpos($accessRetry,'mutate_pending_account_queue($option_name,$user_id,false,$queued_at)')!==false
    && strpos($accessRetry,'update_option(')===false
    && strpos($accessRetry,'$remaining=get_option($option_name,array())')!==false,
    'permission-revocation retry workers remove only the queue generation they processed'
);
hc_account_lifecycle_check(
    strpos($deletedRetry,'mutate_pending_account_queue($option_name,$user_id,false,$queued_at)')!==false
    && strpos($deletedRetry,'update_option(')===false
    && strpos($deletedRetry,'$remaining=get_option($option_name,array())')!==false,
    'cleanup retry workers remove successful IDs individually and cannot overwrite concurrently queued IDs'
);
$prepare=hc_account_lifecycle_method($portal,'private static function prepare_agent_account_departure(','public static function handle_pre_delete_user(');
hc_account_lifecycle_check(
    strpos($prepare,'is_support_account_for_deletion')!==false
    && strpos($prepare,'force_logout_agent_account')!==false
    && strpos($prepare,'is_wp_error')!==false,
    'native pre-delete paths verify staff identity and use the shared session-first cross-product release'
);

$remove=hc_account_lifecycle_method($portal,'public static function handle_remove_user_from_blog(','public static function handle_deleted_user(');
hc_account_lifecycle_check(
    strpos($remove,'is_multisite()')!==false
    && strpos($remove,'set_availability_session')!==false
    && strpos($remove,'release_agent_work_to_queue')!==false
    && strpos($remove,'wp_destroy_all_sessions')===false
    && strpos($remove,'cleanup_deleted_agent_account')!==false,
    'multisite membership removal is site-scoped and does not destroy sessions on other network sites'
);
hc_account_lifecycle_check(
    strpos($remove,'abort_agent_account_removal')!==false,
    'site removal is stopped when presence, ticket release or operational cleanup fails'
);

$cleanup=hc_account_lifecycle_method($portal,'public static function cleanup_deleted_agent_account(','private static function queue_deleted_agent_cleanup(');
foreach (array('hc_ai_support_agent_ids','hc_ai_support_agent_capacity_json','recipient_id','created_by','HC_Agent_Announcements','HC_Web_Push') as $fragment) {
    hc_account_lifecycle_check(strpos($cleanup,$fragment)!==false,"post-delete cleanup covers {$fragment}");
}
hc_account_lifecycle_check(
    strpos($cleanup,"status='closed'")!==false
    && strpos($cleanup,'assigned_agent_id')===false
    && strpos($cleanup,'closed_by_agent_id')===false
    && strpos($cleanup,'hck_ticket_logs')===false,
    'cleanup closes active side conversations but retains historical ticket and audit ownership'
);
$team_management=(string)file_get_contents($root.'helpcenter/class-hc-agent-team-management.php');
$deleted_team=hc_account_lifecycle_method($team_management,'public static function cleanup_deleted_user(','public static function render_admin_panel(');
hc_account_lifecycle_check(
    strpos($deleted_team,'SHOW TABLE STATUS WHERE Name = %s')!==false
    && strpos($deleted_team,'SHOW TABLE STATUS WHERE Name = %s')!==false
    && strpos($deleted_team,'START TRANSACTION')!==false
    && strpos($deleted_team,'FOR UPDATE')!==false
    && strpos($deleted_team,'valid_manager_id($replacement_id)')!==false,
    'ordinary WordPress manager deletion locks team rows and requires a verified active replacement'
);
hc_account_lifecycle_check(
    strpos($deleted_team,"'deleted_manager_team_reassigned'")!==false
    && strpos($deleted_team,'$updated === false')!==false
    && strpos($deleted_team,'$audit_saved !== 1')!==false
    && strpos($deleted_team,"query('COMMIT')")!==false,
    'external manager deletion reassignments are audited and committed only after checked writes'
);
hc_account_lifecycle_check(
    strpos($deleted_team,'update_user_meta($agent_id, \'hc_support_manager_id\', $replacement_id)')!==false
    && strpos($deleted_team,'Team records were preserved for administrator repair')!==false,
    'agent manager metadata is synchronized after commit and no-fallback cases preserve relationships'
);

$retry=hc_account_lifecycle_method($portal,'private static function queue_deleted_agent_cleanup(','public static function manage_agent(');
hc_account_lifecycle_check(
    strpos($retry,'mutate_pending_account_queue(')!==false
    && strpos($retry,'wp_schedule_single_event')!==false
    && strpos($retry,'retry_deleted_agent_cleanup')!==false,
    'post-delete cleanup failures are durably queued through the locked queue service and scheduled for retry'
);

$pushCleanup=hc_account_lifecycle_method($push,'public static function cleanup_deleted_agent_account(','private static function record_delivery(');
hc_account_lifecycle_check(
    strpos($pushCleanup,"audience_type='agent'")!==false
    && strpos($pushCleanup,"status IN ('pending','failed')")!==false
    && strpos($pushCleanup,"payload['audience']")!==false,
    'deleted-agent push cleanup is scoped to agent endpoints and unfinished agent notifications'
);
$announcementCleanup=hc_account_lifecycle_method($announcements,'public static function cleanup_deleted_agent_account(','public static function install(');
hc_account_lifecycle_check(
    strpos($announcementCleanup,'recipient_ids')!==false
    && strpos($announcementCleanup,'user_id')!==false
    && strpos($announcementCleanup,'read receipts')!==false
    && strpos($announcementCleanup,"'created_by'")===false,
    'announcement recipients/read receipts are cleaned while creator attribution remains untouched'
);

$force=hc_account_lifecycle_method($portal,'public static function force_logout_agent_account(','/** Fail-closed verification');
hc_account_lifecycle_check(
    strpos($force,'hck_reply_tickets')!==false,
    'shared logout accepts HCK-only support accounts as well as HelpCenter agents'
);

$header=(preg_match('/^\s*\* Version:\s*([^\s]+)/m',$plugin,$m)?$m[1]:'');
$runtime=(preg_match("/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/",$plugin,$m)?$m[1]:'');
hc_account_lifecycle_check($header!==''&&$runtime===$header,'plugin header and runtime updater version match the lifecycle audit release');

echo "All agent account lifecycle and ownership checks passed.\n";
