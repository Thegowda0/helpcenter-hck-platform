<?php
/**
 * Source-contract regression checks for product-specific agent access revocation.
 * Run from repository root: php tests/test-agent-access-revocation.php
 */
$root=__DIR__.'/../helpcenter-hck-platform/';
$portal=(string)file_get_contents($root.'helpcenter/class-hc-agent-portal.php');
$live=(string)file_get_contents($root.'helpcenter/class-hc-live-support.php');
$hck=(string)file_get_contents($root.'hck-ticket/hck-core.php');
$hckIntegration=(string)file_get_contents($root.'hck-ticket/hck-integration.php');
$announcements=(string)file_get_contents($root.'helpcenter/class-hc-agent-announcements.php');
$bugs=(string)file_get_contents($root.'helpcenter/class-hc-agent-bug-reports.php');
$push=(string)file_get_contents($root.'helpcenter/class-hc-web-push.php');
$plugin=(string)file_get_contents($root.'helpcenter-hck-platform.php');

function hc_access_check($condition,$label) {
    if (!$condition) {
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
function hc_access_method($source,$start,$end) {
    $a=strpos($source,$start);
    $b=$a===false?false:strpos($source,$end,$a+strlen($start));
    return ($a!==false&&$b!==false)?substr($source,$a,$b-$a):'';
}

$register=hc_access_method($portal,'public static function register() {','/**');
foreach (array('set_user_role','add_user_role','remove_user_role','added_user_meta','updated_user_meta','deleted_user_meta') as $hook) {
    hc_access_check(strpos($register,"add_action('{$hook}'")!==false,"WordPress {$hook} changes trigger support-access reconciliation");
}

$portalAccess=hc_access_method($portal,'public static function user_has_helpcenter_access(','private static function agent()');
foreach (array('hc_support_agent','hc_support_manager','hc_agent_portal_access','hc_manage_ai_escalations','administrator','editor','author','shop_manager','hc_ai_support_agent_ids') as $token) {
    hc_access_check(strpos($portalAccess,$token)!==false,"HelpCenter access policy covers {$token}");
}
hc_access_check(strpos($portalAccess,'get_userdata')!==false,'HelpCenter access rejects nonexistent WordPress accounts');

$login=hc_access_method($portal,'private static function login_page()','private static function portal_page()');
hc_access_check(strpos($login,'user_has_helpcenter_access')!==false,'Agent Desk login uses the same allow-list and capability policy as runtime guards');

$roleHooks=hc_access_method($portal,'public static function handle_user_role_changed(','/** Remove an explicit HelpCenter allow-list entry');
hc_access_check(
    strpos($roleHooks,'queue_agent_access_reconcile')!==false
    && strpos($roleHooks,'reconcile_user_support_access')===false,
    'role hooks defer reconciliation until WordPress completes its multi-hook role transition'
);
$allowlistMigration=hc_access_method($portal,'public static function normalize_agent_allowlist_role_grants(','/** Issue fresh agent/HCK nonces');
hc_access_check(
    strpos($allowlistMigration,'hc_support_agent')!==false
    && strpos($allowlistMigration,'hc_support_manager')!==false
    && strpos($allowlistMigration,'hc_agent_allowlist_role_grants_migrated_135')!==false,
    'one-time migration removes redundant role-granted IDs from the extra-staff allow-list'
);
$createAgent=hc_access_method($portal,'public static function create_agent()','public static function force_logout_agent_account(');
hc_access_check(
    strpos($createAgent,'hc_ai_support_agent_ids')===false,
    'new dedicated agent accounts rely on their role grant instead of a persistent allow-list duplicate'
);
$saveAccess=hc_access_method($portal,'public static function save_helpcenter_access()','public static function support_role_admin_notice()');
hc_access_check(
    strpos($saveAccess,'$previous_raw=$wpdb->get_var')!==false
    && strpos($saveAccess,'$verified_value=$wpdb->get_var')!==false
    && strpos($saveAccess,'$removed_ids=array_values(array_diff($previous_ids,$ids))')!==false,
    'HelpCenter allow-list saves read the prior value, verify the new value and identify removed staff accounts'
);
hc_access_check(
    strpos($saveAccess,'self::queue_agent_access_reconcile($removed_user_id)')!==false
    && strpos($saveAccess,'$new_value')!==false
    && strpos($saveAccess,'$queue_failed')!==false,
    'removed HelpCenter allow-list members are queued only after the new eligibility setting is durably verified'
);
$forceLogout=hc_access_method($portal,'public static function force_logout_agent_account(','/** Fail-closed verification');
hc_access_check(
    strpos($forceLogout,'user_has_helpcenter_access($agent_id,false)')!==false,
    'custom allow-listed staff accounts can still be safely force-logged-out or deleted'
);

$reconcile=hc_access_method($portal,'public static function reconcile_user_support_access(','public static function handle_pre_delete_user(');
hc_access_check(
    strpos($reconcile,'hck_user_is_agent')!==false
    && strpos($reconcile,"\$products[]='helpcenter'")!==false
    && strpos($reconcile,"\$products[]='hck'")!==false,
    'reconciliation evaluates HelpCenter and HCK permissions independently'
);
hc_access_check(
    strpos($reconcile,"if (\$has_presence || \$has_hc_work)")!==false
    && strpos($reconcile,"if (!\$has_hck)")!==false
    && strpos($reconcile,"set_availability_session(\$user_id,'offline','permission_revoked',true)")!==false,
    'HelpCenter revocation preserves shared presence when HCK access remains and takes it offline only when both products are revoked'
);
hc_access_check(
    strpos($reconcile,'if (!$has_helpcenter && !$has_hck && function_exists(\'wp_destroy_all_sessions\'))')!==false,
    'WordPress sessions are invalidated only after both product permissions are revoked'
);
$hckOnline=hc_access_method($hckIntegration,'function hck_get_online_support_agents()','function hck_get_support_agent_response_performance(');
hc_access_check(
    strpos($hckOnline,'is_available=1 AND force_logged_out=0')!==false
    && strpos($hckOnline,'hck_user_is_agent($id)')!==false,
    'HCK automatic assignment still uses shared presence but independently requires current HCK permission'
);
hc_access_check(
    strpos($reconcile,'release_agent_work_to_queue(')!==false
    && strpos($reconcile,'$products')!==false
    && strpos($reconcile,'queue_agent_access_reconcile')!==false,
    'product-specific assignment release failures are durably queued for retry'
);

$release=hc_access_method($portal,'private static function release_agent_work_to_queue(','/** Does this account currently own any HelpCenter/HCK support identity');
hc_access_check(
    strpos($release,"\$release_hc=in_array('helpcenter',\$products,true)")!==false
    && strpos($release,"\$release_hck=in_array('hck',\$products,true)")!==false
    && strpos($release,'if ($release_hc)')!==false
    && strpos($release,'if ($release_hck && $has_hck)')!==false,
    'the shared release transaction mutates only the selected product queues'
);

$liveEligibility=hc_access_method($live,'private static function eligible_agent_ids()','private static function agent_capacity(');
hc_access_check(strpos($liveEligibility,'user_has_helpcenter_access')!==false,'automatic HelpCenter dispatch filters stale allow-list and role IDs');
foreach (array($announcements,$bugs) as $module) {
    hc_access_check(strpos($module,'HC_Agent_Portal::user_has_helpcenter_access')!==false,'agent-only workspace module honours configured HelpCenter staff access');
}
hc_access_check(strpos($push,'HC_Agent_Portal::user_has_helpcenter_access')!==false,'push subscriptions honour HelpCenter allow-listed staff while retaining HCK-only staff');

$hckAgent=hc_access_method($hck,'function hck_user_is_agent(','function hck_user_can_access_ticket(');
$hckAccess=hc_access_method($hck,'function hck_user_can_access_ticket(','function hck_valid_priorities(');
$hckHandle=hc_access_method($hck,'function hck_user_can_handle_ticket(','function hck_filter_user_orders(');
$hckView=hc_access_method($hck,'function hck_user_can_view_staff_tickets(','function hck_user_can_view_staff_ticket(');
$hckViewTicket=hc_access_method($hck,'function hck_user_can_view_staff_ticket(','function hck_user_can_access_ticket(');
hc_access_check(
    strpos($hckView,"user_can(\$user_id,'hck_view_tickets')")!==false
    && strpos($hckView,'hc_agent_portal_access')===false
    && strpos($hckViewTicket,"user_can(\$user_id,'hck_view_tickets')")!==false
    && strpos($hckViewTicket,'hc_agent_portal_access')===false
    && strpos($hckAccess,"user_can(\$user_id,'hck_view_tickets')")!==false
    && strpos($hckAccess,'hc_agent_portal_access')===false,
    'explicit HCK read-only permission remains effective regardless of HelpCenter portal membership'
);
hc_access_check(
    strpos($hckAgent,'user_can($user_id')!==false
    && strpos($hckAgent,"user_can(\$user_id,'hc_manage_ai_escalations')")===false
    && strpos($hckAgent,"user_can(\$user_id,'hck_reply_tickets')")!==false,
    'HCK staff authorization requires HCK-specific capabilities and never treats HelpCenter escalation permission as HCK access'
);
$hckSupervisor=hc_access_method($hck,'function hck_is_supervisor_user(','function hck_user_can_view_staff_tickets(');
hc_access_check(
    strpos($hckSupervisor,'hc_manage_ai_escalations')===false
    && strpos($hckSupervisor,'hc_agent_portal_access')===false,
    'HCK supervisor visibility is not inferred from HelpCenter-specific capabilities'
);
hc_access_check(
    strpos($hckAccess,'hck_user_is_agent($user_id)')!==false
    && strpos($hckAccess,'hck_get_ticket_agent_id($ticket)===$user_id')!==false,
    'stale HCK assignee IDs do not grant former support staff ticket access'
);
hc_access_check(
    strpos($hckAccess,'hck_get_ticket_user_id($ticket)===$user_id')!==false,
    'HCK customer ownership remains independent of staff role revocation'
);
hc_access_check(
    strpos($hckAccess,'hck_is_supervisor_user($user_id)')!==false
    && strpos($hckHandle,'hck_is_supervisor_user')===false
    && strpos($hckHandle,'hck_user_is_agent($user_id)')!==false
    && strpos($hckHandle,'hck_get_ticket_agent_id($ticket)===$user_id')!==false,
    'HCK supervisor visibility stays read-only while handlers require admin/manager override or current assignment'
);

$header=(preg_match('/^\s*\* Version:\s*([^\s]+)/m',$plugin,$m)?$m[1]:'');
$runtime=(preg_match("/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/",$plugin,$m)?$m[1]:'');
hc_access_check($header!==''&&$runtime===$header,'plugin header and runtime updater version match the access audit release');

echo "All agent access revocation and ticket authorization checks passed.\n";
