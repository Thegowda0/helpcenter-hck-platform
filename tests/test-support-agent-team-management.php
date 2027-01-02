<?php
/**
 * Source-contract regression checks for Support Agent teams and queue participation.
 * Run from repository root: php tests/test-support-agent-team-management.php
 */
$root=__DIR__.'/../helpcenter-hck-platform/';
$team=(string)file_get_contents($root.'helpcenter/class-hc-agent-team-management.php');
$portal=(string)file_get_contents($root.'helpcenter/class-hc-agent-portal.php');
$hcLive=(string)file_get_contents($root.'helpcenter/class-hc-live-support.php');
$hck=(string)file_get_contents($root.'hck-ticket/hck-integration.php');
$admin=(string)file_get_contents($root.'helpcenter/admin/operations/agents-manager.php');
$loader=(string)file_get_contents($root.'helpcenter/helpcenter.php');
$hckAjax=(string)file_get_contents($root.'hck-ticket/hck-ajax.php');
$hckPhase2=(string)file_get_contents($root.'hck-ticket/hck-phase2.php');

function hc_team_check($condition,$label) {
    if (!$condition) { fwrite(STDERR,"FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}
function hc_team_method($source,$start,$end) {
    $a=strpos($source,$start);
    $b=$a===false?false:strpos($source,$end,$a+strlen($start));
    return ($a!==false&&$b!==false)?substr($source,$a,$b-$a):'';
}
hc_team_check(strpos($team,"'hc_agent_team_members'")!==false && strpos($team,"'hc_agent_queue_controls'")!==false && strpos($team,"'hc_agent_team_audit'")!==false,'team, queue-control and audit storage are defined separately');
hc_team_check(strpos($team,"public static function get_manager_options")!==false && strpos($team,"get_users(array('role' => 'administrator'")!==false,'administrator fallback is available when no support manager exists');
hc_team_check(strpos($team,'public static function migrate_existing_agents()')===false && strpos($team,'private static function migrate_existing_agents()')!==false,'existing support agents are backfilled by the migration');
hc_team_check(strpos($team,"public static function assign_agent")!==false && strpos($team,'update_user_meta($agent_id, \'hc_support_manager_id\', $manager_id)')!==false,'manager relationship is persisted and mirrored for profile compatibility');
$assignment=hc_team_method($team,'public static function assign_agent(','private static function migrate_existing_agents(');
$assignment_writer=hc_team_method($team,'private static function write_agent_assignment_in_transaction(','public static function assign_agent(');
hc_team_check(
    strpos($assignment,'START TRANSACTION')!==false
    && strpos($assignment,'$wpdb->users')!==false
    && strpos($assignment,'write_agent_assignment_in_transaction(')!==false
    && strpos($assignment,"query('COMMIT')")!==false
    && strpos($assignment,'$tables[\'audit\']')!==false,
    'single-agent assignment is committed transactionally through the shared locked writer'
);
hc_team_check(
    strpos($assignment_writer,'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE')!==false
    && strpos($assignment_writer,'clean_user_cache($manager_id)')!==false
    && strpos($assignment_writer,'clean_user_cache($agent_id)')!==false
    && strpos($assignment_writer,'SELECT manager_id FROM {$tables[\'teams\']} WHERE agent_id=%d FOR UPDATE')!==false
    && strpos($assignment_writer,"'manager_changed'")!==false
    && strpos($assignment_writer,'$audit_saved !== 1')!==false,
    'assignment locks and revalidates the destination manager and agent before writing its relationship and audit'
);
$bulk_transfer=hc_team_method($team,'public static function transfer_agents_to_manager(','public static function guard_manager_delete_capability(');
hc_team_check(
    strpos($bulk_transfer, "\$tables['audit']")!==false
    && strpos($bulk_transfer,'ORDER BY ID ASC FOR UPDATE')!==false
    && strpos($bulk_transfer,'write_agent_assignment_in_transaction(')!==false
    && strpos($bulk_transfer, "\$wpdb->query('COMMIT')")!==false
    && strpos($bulk_transfer,'self::audit(')===false,
    'bulk transfer locks agents deterministically and writes checked audit records through the shared transaction before commit'
);
hc_team_check(
    strpos($bulk_transfer,'clean_user_cache($manager_id)')!==false
    && strpos($bulk_transfer,'clean_user_cache($agent_id)')!==false
    && strpos($bulk_transfer,'$locked_agent_ids !== $agent_ids')!==false
    && strpos($bulk_transfer,'$wpdb->last_error')!==false,
    'bulk transfer revalidates cached manager and agent roles and fails closed on locked-row read errors'
);
$manager_demote=hc_team_method($team,'public static function change_support_role(','public static function transfer_agents_to_manager(');
hc_team_check(
    strpos($manager_demote,'write_agent_assignment_in_transaction(')!==false
    && strpos($manager_demote,'self::assign_agent(')===false
    && strpos($manager_demote,'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE')!==false,
    'manager demotion uses the locked writer inside its existing transaction without nesting a second transaction'
);
$manager_delete=hc_team_method($team,'public static function delete_manager_account(','public static function admin_action(');
hc_team_check(
    strpos($manager_delete,'$tables = self::tables();')!==false
    && strpos($manager_delete,'$tables = self::tables();') < strpos($manager_delete,'$required_delete_tables')
    && strpos($manager_delete,'!is_array($direct_reports)')!==false,
    'manager deletion initializes its table map before validation and fails closed when report reads fail'
);
hc_team_check(strpos($team,"public static function is_queue_excluded")!==false && strpos($team,'$product = sanitize_key($product)')!==false,'queue exclusion is independently addressable by product');
hc_team_check(strpos($team,"wp_schedule_single_event")!==false && strpos($team,"public static function expire_queue_exclusion")!==false && strpos($team,"queue_exclusion_expired")!==false,'timed queue exclusions automatically restore participation and redispatch waiting work');
hc_team_check(strpos($team,"expires_at")!==false && strpos($team,"Queue exclusion expiry must be a future date and time")!==false,'temporary queue exclusions validate a future expiry');
hc_team_check(strpos($team,"public static function agents_for_manager")!==false && strpos($team,"public static function render_agent_profile_panel")!==false,'manager and agent profiles can retrieve their team relationship');
hc_team_check(strpos($team,"public static function render_admin_panel")!==false && strpos($team,"data-team-manager")!==false && strpos($team,"data-team-queue")!==false,'Support Agent workspace renders manager assignment and queue controls');
hc_team_check(strpos($team,"task === 'delete_manager'")!==false && strpos($team,'public static function delete_manager_account(')!==false && strpos($team,'manager_has_direct_reports')!==false && strpos($team,'Transfer every agent before deleting the manager.')!==false,'manager deletion is blocked until every direct report has already been transferred');
$role_service=hc_team_method($team,'public static function change_support_role(','public static function transfer_agents_to_manager(');
hc_team_check(
    strpos($role_service,"'action_key'=>'manager_changed'")!==false
    && strpos($role_service,'$report_audit !== 1')!==false
    && strpos($role_service,'Manager metadata mirror could not be verified')!==false,
    'Control Panel manager demotion audits every reassigned report transactionally and verifies profile metadata mirrors'
);
hc_team_check(
    strpos($role_service,"if (\$target_role === 'manager')")!==false
    && strpos($role_service,"\$user->remove_role('hc_support_agent')")!==false
    && strpos($role_service,"\$user->add_role('hc_support_manager')")!==false
    && strpos($role_service,"\$user->remove_role('hc_support_manager')")!==false
    && strpos($role_service,"\$user->add_role('hc_support_agent')")!==false
    && strpos($role_service,'write_agent_assignment_in_transaction(')!==false,
    'manager promotion and demotion switch only the support role while retaining unrelated roles and direct grants'
);
$capture=hc_team_method($team,'public static function capture_role_transition_access(','private static function restore_original_roles(');
$restore=hc_team_method($team,'private static function restore_original_roles(','public static function role_changed(');
hc_team_check(
    strpos($team,"add_action('remove_user_role', array(__CLASS__, 'capture_role_transition_access'), 1, 3)")!==false
    && strpos($capture,"\$user->caps")!==false
    && strpos($capture,"\$caps[\$removed_role] = true")!==false,
    'external set_role transitions snapshot the complete capability map before WordPress clears it'
);
hc_team_check(
    strpos($restore,'$user->add_cap((string)$cap, (bool)$grant)')!==false
    && strpos($restore,'$verified_caps')!==false
    && strpos($restore,'role/capability restoration was incomplete')!==false
    && strpos($restore,'self::$managed_role_change = true;') < strpos($restore,'$user->set_role($primary)')
    && strpos($restore,'finally {') > strpos($restore,'$user->set_role($primary)'),
    'failed external role transitions restore and verify prior roles/direct grants without recursively re-running team reassignment'
);
hc_team_check(
    strpos($role_service,'clean_user_cache($agent_id)')!==false
    && strpos($role_service,'clean_user_cache($replacement)')!==false,
    'role transitions refresh cached roles after row locks and after rollback'
);
$role_changed=hc_team_method($team,'public static function role_changed(','public static function cleanup_deleted_user(');
hc_team_check(
    strpos($role_changed,'$replacement_hint')!==false
    && strpos($role_changed,'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE') < strpos($role_changed,'$locked_user =')
    && strpos($role_changed,'$locked_user =') < strpos($role_changed,'WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE'),
    'external role transitions lock the replacement manager before the departing account and direct-report rows'
);
hc_team_check(
    strpos($role_changed,"'action_key'=>'manager_changed'")!==false
    && strpos($role_changed,'$report_audit !== 1')!==false
    && strpos($role_changed,'clean_user_cache($replacement_hint)')!==false
    && strpos($role_changed,'if ($team_agent_ids && !$agent_promoted_to_manager)') < strpos($role_changed,'$report_audit ='),
    'external manager transitions audit each moved report and revalidate the locked replacement role'
);
hc_team_check(
    strpos($team,'private static $managed_role_change')!==false
    && substr_count($team,'self::$managed_role_change = true;')===3
    && strpos($role_changed,'if (self::$managed_role_change) return;')!==false
    && strpos($restore,'self::$managed_role_change = true;')!==false
    && strpos($restore,'finally {')!==false,
    'managed Control Panel and rollback role writes suppress duplicate external-role reconciliation'
);
hc_team_check(
    strpos($role_changed,'START TRANSACTION')!==false
    && strpos($role_changed,'FOR UPDATE')!==false
    && strpos($role_changed,'$wpdb->update(')!==false
    && strpos($role_changed,"'external_role_changed'")!==false,
    'external WordPress role changes lock, reassign and audit team relationships transactionally'
);
hc_team_check(
    strpos($role_changed,'restore_original_roles(')!==false
    && strpos($role_changed,'no active replacement manager exists')!==false
    && strpos($role_changed,'$queues_deleted === false')!==false
    && strpos($role_changed,'$leaving_support')!==false
    && strpos($role_changed,'!in_array($new_role, array(\'hc_support_agent\',\'hc_support_manager\'), true)')!==false,
    'failed external role changes restore the prior role and preserve product access consistency'
);

$create=hc_team_method($portal,'public static function create_support_agent_account(','public static function create_agent()');
hc_team_check(strpos($create,'$manager_id = absint($input[\'manager_id\'] ?? 0)')!==false && strpos($create,'Select an active manager before creating this agent.')!==false && strpos($create,'HC_Agent_Team_Management::assign_agent')!==false,'shared server-side agent creation service requires and stores a manager assignment');
hc_team_check(strpos($portal,'self::create_support_agent_account($_POST, get_current_user_id())')!==false,'legacy agent creation endpoint delegates to the same validated account service');
$directory_data=hc_team_method($portal,'public static function get_agent_directory_data(', 'public static function agent_directory()');
$directory=hc_team_method($portal,'public static function agent_directory() {','public static function bulk_delete_agents()');
hc_team_check(
    strpos($directory_data, "'manager_id'=>\$manager_id")!==false
    && strpos($directory_data, "'queue'=>array(")!==false
    && strpos($directory, 'self::get_agent_directory_data(')!==false,
    'shared agent directory data service includes manager and queue status and the legacy endpoint delegates to it'
);
$claim=hc_team_method($portal,'public static function claim() {','public static function presence()');
hc_team_check(strpos($claim,'is_queue_excluded($uid,\'helpcenter\')')!==false,'excluded HelpCenter agents cannot self-claim unassigned conversations');
$hcEligible=hc_team_method($hcLive,'private static function eligible_agent_ids() {','private static function agent_capacity(');
hc_team_check(strpos($hcEligible,'is_queue_excluded($id,\'helpcenter\')')!==false,'HelpCenter automatic assignment filters excluded agents');
$hckOnline=hc_team_method($hck,'function hck_get_online_support_agents() {','/**');
hc_team_check(strpos($hckOnline,'is_queue_excluded($uid,\'hck\')')!==false,'HCK automatic assignment filters excluded agents separately');
hc_team_check(strpos($admin,'name="manager_id" required')!==false && strpos($admin,"id=\"hc-agent-manager-field\"")!==false,'agent creation form includes one mandatory conditional manager field');
hc_team_check(strpos($admin,'HC_Agent_Team_Management::render_admin_panel()')!==false && strpos($admin,'href="#hc-agent-teams"')!==false,'team controls remain inside the existing Support Agent section');
hc_team_check(strpos($loader,"'class-hc-agent-team-management.php'")!==false && strpos($loader,"HC_Agent_Team_Management::register()")!==false,'team management class is loaded and registered');
hc_team_check(strpos($team,"add_filter('map_meta_cap', array(__CLASS__, 'guard_manager_delete_capability')")!==false && strpos($team,'public static function guard_manager_delete_capability(')!==false,'WordPress capability-checked deletion is blocked for managers with direct reports');
$delete_cap=hc_team_method($team,'public static function guard_manager_delete_capability(','public static function delete_manager_account(');
hc_team_check(strpos($delete_cap,'SELECT COUNT(*)')!==false && strpos($delete_cap,"return array('do_not_allow')")!==false,'native user deletion fails closed when direct reports cannot be counted or remain');
$cleanup=hc_team_method($team,'public static function cleanup_deleted_user(','public static function render_admin_panel()');
hc_team_check(
    strpos($cleanup,'$wpdb->users')!==false
    && strpos($cleanup,'SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE') < strpos($cleanup,'WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE')
    && strpos($cleanup,'$replacement_available')!==false,
    'deleted-user cleanup locks and revalidates the fallback manager before locking and reassigning direct reports'
);
hc_team_check(
    strpos($cleanup,'FOR UPDATE')!==false
    && strpos($cleanup,'valid_manager_id($replacement_id)')!==false
    && strpos($cleanup,"'deleted_manager_team_reassigned'")!==false
    && strpos($cleanup,'Team records were preserved for administrator repair')!==false,
    'deleted-user cleanup safely reassigns direct reports to a verified manager and preserves them when no replacement exists'
);
$bulk_delete=hc_team_method($portal,'public static function bulk_delete_agents() {','public static function search_agents()');
hc_team_check(strpos($bulk_delete,'HC_Agent_Team_Management::delete_manager_account')!==false && strpos($bulk_delete,'HC_Agent_Team_Management::delete_manager_account') < strpos($bulk_delete,'$released=self::force_logout_agent_account('),'legacy bulk manager deletion checks direct reports before running the logout/delete path');
hc_team_check(strpos($team,'Delete empty manager')!==false && strpos($team,'disabled(count($members)>0)')!==false,'legacy manager controls disable deletion until the team is empty');
$manager_delete=hc_team_method($team,'public static function delete_manager_account(','public static function admin_action(');
hc_team_check(
    strpos($manager_delete,'$wpdb->usermeta')!==false
    && strpos($manager_delete,'$tables[\'queues\']')!==false
    && strpos($manager_delete,'$tables[\'audit\']')!==false,
    'guarded manager deletion requires transactional WordPress user, team, queue and audit tables'
);
hc_team_check(
    strpos($manager_delete,'remove_action(\'delete_user\', $portal_pre_callback')!==false
    && strpos($manager_delete,'remove_action(\'deleted_user\', $portal_post_callback')!==false
    && strpos($manager_delete,'remove_action(\'deleted_user\', $team_post_callback')!==false,
    'manager deletion suppresses this plugin’s duplicate hooks while the guarded transaction is open'
);
hc_team_check(
    strpos($manager_delete,'add_action(\'deleted_user\', $portal_post_callback')!==false
    && strpos($manager_delete,'query(\'COMMIT\')') < strpos($manager_delete,'HC_Agent_Portal::handle_deleted_user(')
    && strpos($manager_delete,'self::cleanup_deleted_user(')!==false,
    'manager operational and team cleanup runs after commit without nesting transactions'
);

$queue_workload=hc_team_method($team,'private static function unresolved_assigned_work_count(','private static function set_queue_state(');
$queue_writer=hc_team_method($team,'private static function set_queue_state(','public static function update_queue_participation(');
$queue_expiry=hc_team_method($team,'public static function expire_queue_exclusion(','private static function audit(');
$queue_reader=hc_team_method($team,'public static function is_queue_excluded(','public static function queue_state(');
hc_team_check(
    strpos($queue_workload,'hc_ai_escalations')!==false
    && strpos($queue_workload,'hck_tickets')!==false
    && strpos($queue_workload,"status NOT IN ('closed','resolved','archived','converted')")!==false
    && strpos($queue_workload,'queue_workload_unverified')!==false,
    'queue removal counts unresolved HelpCenter and HCK work independently and fails closed when the aggregate cannot be verified'
);
$queue_lock_at=strpos($queue_writer,'hck_acquire_agent_capacity_lock($user_id, 3)');
$queue_check_at=strpos($queue_writer,'unresolved_assigned_work_count($user_id, $product)');
$queue_start_at=strpos($queue_writer, '$wpdb->query(\'START TRANSACTION\')');
$queue_commit_at=strpos($queue_writer, '$wpdb->query(\'COMMIT\')');
$queue_release_at=strpos($queue_writer,'hck_release_agent_capacity_lock($user_id)', $queue_commit_at===false?0:$queue_commit_at);
hc_team_check(
    $queue_lock_at!==false && $queue_check_at>$queue_lock_at && $queue_start_at>$queue_check_at
    && strpos($queue_writer,'queue_work_not_complete')!==false,
    'queue exclusion acquires the shared per-agent assignment lock before checking unresolved work'
);
hc_team_check(
    $queue_commit_at!==false && $queue_release_at>$queue_commit_at
    && strpos($queue_writer,'finally')!==false,
    'queue exclusion holds the shared assignment lock through the queue/audit commit and releases it on every exit path'
);
hc_team_check(
    strpos($queue_reader,'$wpdb->update(')===false
    && strpos($queue_reader,'hc_agent_team_expire_queue_exclusion')!==false,
    'the queue read helper never clears expired state without an audited expiry transaction'
);
hc_team_check(
    strpos($queue_expiry,"START TRANSACTION")!==false
    && strpos($queue_expiry,'FOR UPDATE')!==false
    && strpos($queue_expiry,"'Automatic queue exclusion expiry reached.'")!==false
    && strpos($queue_expiry,'hck_acquire_agent_capacity_lock($user_id, 3)')!==false
    && strpos($queue_expiry,'finally')!==false,
    'automatic queue expiry restores state and writes its system audit under the same workload lock and transaction'
);
hc_team_check(
    strpos($queue_expiry,'publish_staff_event')>strpos($queue_expiry,'hck_release_agent_capacity_lock($user_id)')
    && strpos($queue_expiry,'dispatch_queue')>strpos($queue_expiry,'hck_release_agent_capacity_lock($user_id)'),
    'queue expiry only publishes realtime and resumes dispatch after releasing the workload lock'
);

$archive_capture = hc_team_method($team,'public static function capture_deleted_user_snapshot(','private static function save_deleted_account_snapshot(');
$archive_history = hc_team_method($team,'public static function get_deleted_account_history(','public static function cleanup_deleted_user(');
$archive_cleanup = hc_team_method($team,'public static function cleanup_deleted_user(','public static function render_admin_panel(');
hc_team_check(
    strpos($team,"const DB_VERSION = '1.2.0'")!==false
    && strpos($team,"'accounts' => \$wpdb->prefix . 'hc_agent_account_history'")!==false
    && strpos($team,'UNIQUE KEY user_deleted_at')!==false,
    'deleted support account history has a versioned dedicated table with an idempotent user/deletion key'
);
hc_team_check(
    strpos($team,"add_action('delete_user', array(__CLASS__, 'capture_deleted_user_snapshot'), 1, 3)")!==false
    && strpos($team,"add_action('deleted_user', array(__CLASS__, 'cleanup_deleted_user'), 100, 3)")!==false,
    'support identity is captured before WordPress removes the user and persisted after deletion'
);
hc_team_check(
    strpos($archive_capture,'hc_support_agent')!==false
    && strpos($archive_capture,'hc_support_manager')!==false
    && strpos($archive_capture,'display_name')!==false
    && strpos($archive_capture,'user_email')!==false
    && strpos($archive_capture,'manager_name')!==false
    && strpos($archive_capture,'availability_status')!==false
    && strpos($archive_capture,'heartbeat_status')!==false
    && strpos($archive_capture,'helpcenter_queue_status')!==false
    && strpos($archive_capture,'hck_queue_status')!==false
    && strpos($archive_capture,'actor_email')!==false
    && strpos($archive_capture,"'status'=>'deleted'")!==false,
    'the pre-delete snapshot retains account identity, role, manager, last presence, queue states and deleting actor'
);
hc_team_check(
    strpos($archive_history,'current_user_can(\'manage_options\')')!==false
    && strpos($archive_history,'hc_support_manager')!==false
    && strpos($archive_history,'manager_id=%d AND status=%s')!==false
    && strpos($archive_history,'ORDER BY deleted_at DESC')!==false,
    'administrators see all previous accounts while managers see only deleted users captured under their own team'
);
hc_team_check(
    strpos($team,'retry_deleted_account_history')!==false
    && strpos($team,'hc_agent_deleted_account_history_pending')!==false
    && strpos($team,'wpdb->replace')!==false,
    'failed archive inserts are retained and retried idempotently'
);
hc_team_check(
    strpos($archive_cleanup,'save_deleted_account_snapshot($snapshot)')!==false
    && strpos($archive_cleanup,"publish_staff_event('agent.profile'")!==false,
    'saving a previous-account record emits a realtime roster invalidation'
);
$archive_capture = hc_team_method($team,'public static function capture_deleted_user_snapshot(','private static function save_deleted_account_snapshot(');
$archive_history = hc_team_method($team,'public static function get_deleted_account_history(','public static function cleanup_deleted_user(');
$archive_cleanup = hc_team_method($team,'public static function cleanup_deleted_user(','public static function render_admin_panel(');
hc_team_check(
    strpos($team,"const DB_VERSION = '1.2.0'")!==false
    && strpos($team,"'accounts' => \$wpdb->prefix . 'hc_agent_account_history'")!==false
    && strpos($team,'UNIQUE KEY user_deleted_at')!==false,
    'deleted support account history has a versioned dedicated table with an idempotent user/deletion key'
);
hc_team_check(
    strpos($team,"add_action('delete_user', array(__CLASS__, 'capture_deleted_user_snapshot'), 1, 3)")!==false
    && strpos($team,"add_action('deleted_user', array(__CLASS__, 'cleanup_deleted_user'), 100, 3)")!==false,
    'support identity is captured before WordPress removes the user and persisted after deletion'
);
hc_team_check(
    strpos($archive_capture,'hc_support_agent')!==false
    && strpos($archive_capture,'hc_support_manager')!==false
    && strpos($archive_capture,'display_name')!==false
    && strpos($archive_capture,'user_email')!==false
    && strpos($archive_capture,'manager_name')!==false
    && strpos($archive_capture,'availability_status')!==false
    && strpos($archive_capture,'heartbeat_status')!==false
    && strpos($archive_capture,'helpcenter_queue_status')!==false
    && strpos($archive_capture,'hck_queue_status')!==false
    && strpos($archive_capture,'actor_email')!==false
    && strpos($archive_capture,"'status'=>'deleted'")!==false,
    'the pre-delete snapshot retains account identity, role, manager, last presence, queue states and deleting actor'
);
hc_team_check(
    strpos($archive_history,"current_user_can('manage_options')")!==false
    && strpos($archive_history,'hc_support_manager')!==false
    && strpos($archive_history,'manager_id=%d AND status=%s')!==false
    && strpos($archive_history,'ORDER BY deleted_at DESC')!==false
    && strpos($archive_history,'$page = min($page, $pages)')!==false,
    'administrators see all previous accounts while managers see only deleted users captured under their own team, with page bounds validated'
);
hc_team_check(
    strpos($team,'retry_deleted_account_history')!==false
    && strpos($team,'hc_agent_deleted_account_history_pending')!==false
    && strpos($team,'wpdb->replace')!==false,
    'failed archive inserts are retained and retried idempotently'
);
hc_team_check(
    strpos($archive_cleanup,'save_deleted_account_snapshot($snapshot)')!==false
    && strpos($archive_cleanup,"publish_staff_event('agent.profile'")!==false,
    'saving a previous-account record emits a realtime roster invalidation'
);
echo "Support Agent team management regression checks passed.\n";
