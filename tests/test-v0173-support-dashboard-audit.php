<?php
/**
 * Comprehensive regression checks for the unified HelpCenter + HCK support dashboard.
 * Run from the repository root with: php tests/test-v0173-support-dashboard-audit.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$control_panel = (string) file_get_contents($root . 'helpcenter/class-hc-control-panel.php');
$live = (string) file_get_contents($root . 'helpcenter/class-hc-live-support.php');
$integration = (string) file_get_contents($root . 'hck-ticket/hck-integration.php');
$hck_core = (string) file_get_contents($root . 'hck-ticket/hck-core.php');
$hck_dashboard = (string) file_get_contents($root . 'hck-ticket/admin/agent-dashboard.php');
$agents_admin = (string) file_get_contents($root . 'helpcenter/admin/agents.php');
$chat_css = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-chat-standard.css');
$polish_css = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-polish.css');
$workspace_css = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-workspace-redesign.css');
$hck_admin_css = (string) file_get_contents($root . 'hck-ticket/assets/admin/admin.css');
$r2_storage = (string) file_get_contents($root . 'hck-ticket/hck-r2-storage.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0173_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$required_sources = array(
    'Agent Desk portal' => $portal, 'Control Panel staff roles' => $control_panel, 'HelpCenter live support' => $live,
    'HCK integration' => $integration, 'HCK core access helpers' => $hck_core,
    'HCK agent dashboard' => $hck_dashboard, 'Support Agents directory' => $agents_admin,
    'Agent chat stylesheet' => $chat_css, 'Agent dashboard stylesheet' => $polish_css,
    'Workspace stylesheet' => $workspace_css, 'HCK admin stylesheet' => $hck_admin_css,
    'HCK R2 storage actions' => $r2_storage, 'Plugin metadata' => $plugin
);
foreach ($required_sources as $label => $source) {
    hc_v0173_check($source !== '', $label . ' source is readable');
}

// Every registered Agent Desk AJAX action must resolve to an actual class method.
preg_match_all('/add_action\(\s*[\'"]wp_ajax_(hc_agent_[^\'"]+)[\'"]\s*,\s*array\(\s*__CLASS__\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)\s*\)/', $portal, $registered, PREG_SET_ORDER);
$registered_actions = array();
$missing_methods = array();
foreach ($registered as $hook) {
    $registered_actions[] = $hook[1];
    if (!preg_match('/(?:public|private|protected)\\s+static\\s+function\\s+' . preg_quote($hook[2], '/') . '\\s*\\(/', $portal)) $missing_methods[] = $hook[1] . ' => ' . $hook[2];
}
hc_v0173_check(count($registered_actions) >= 30 && !$missing_methods, 'all registered Agent Desk AJAX actions resolve to real server methods');
preg_match_all('/(?:post|request)\(\s*[\'"](hc_agent_[^\'"]+)[\'"]/', $portal, $called);
$unregistered = array_values(array_diff(array_unique($called[1]), array_unique($registered_actions)));
hc_v0173_check(!$unregistered, 'every hc_agent_* request used by the dashboard has a registered AJAX handler');

// Assignment, workload, queue and permission invariants.
hc_v0173_check(
    strpos($portal, 'private static function eligible_support_agent_ids()') !== false
    && substr_count($portal, 'self::eligible_support_agent_ids()') >= 4,
    'ticket picker, directory, search and reassignment use one support-agent eligibility set'
);
hc_v0173_check(
    strpos($portal, "current_user_can('manage_options') || current_user_can('hc_manage_support_team')") !== false
    && strpos($portal, "in_array('hc_support_manager', (array) \$user->roles, true)") !== false,
    'explicit support-manager role/capability is recognized without treating every live-chat agent as a supervisor'
);
hc_v0173_check(
    strpos($portal, '$can_assign=($is_assigned || $is_supervisor)') !== false
    && strpos($portal, '((int)$locked_ticket->assigned_agent_id!==$uid && !$is_supervisor)') !== false
    && strpos($portal, '$supervisor = self::workspace_note_supervisor();') !== false,
    'assignment and global search enforce the same supervisor boundary on the server'
);
hc_v0173_check(
    strpos($portal, "counts.assigned??tickets.length") !== false
    && strpos($portal, "counts.closed??tickets.length") !== false,
    'Assigned and Closed badges use full server totals rather than the 250-row display page'
);
$workspace_update_start = strpos($portal, 'public static function workspace_update()');
$workspace_update = $workspace_update_start !== false ? substr($portal, $workspace_update_start, 9000) : '';
hc_v0173_check(
    $workspace_update !== ''
    && substr_count($workspace_update, "array('closed','archived','converted')") >= 2,
    'workspace edit rejects converted conversations both before and after its row lock'
);
hc_v0173_check(
    strpos($portal, "in_array((string)\$locked_ticket->status,array('closed','archived','converted'),true)") !== false
    && strpos($portal, "This conversation has been converted. Edit its linked HCK ticket instead.") !== false,
    'converted HelpCenter conversations cannot be reopened through the metadata/customer-edit endpoint'
);
hc_v0173_check(
    strpos($portal, '$ticket=self::access_ticket_for_note($id);') !== false
    && strpos($portal, 'A summary contains customer data and transcript-derived details.') !== false,
    'AI summaries are restricted to assigned, own-closed or supervisor-visible tickets'
);

// Dual-store private notes must remain transactionally synchronized and realtime-safe.
hc_v0173_check(
    strpos($portal, 'hc_agent_workspace_schema_v3') !== false
    && strpos($portal, 'message_id bigint(20) unsigned NOT NULL DEFAULT 0') !== false
    && strpos($portal, "'message_id'=>(int)\$message_row->id") !== false,
    'private-note schema links each Notes-panel record to its transcript message'
);
hc_v0173_check(
    strpos($portal, "array('content'=>\$note)") !== false
    && strpos($portal, "array('content'=>'This private note was deleted.')") !== false
    && substr_count($portal, "enqueue_ticket_event(\$ticket_id,'ticket.updated',0)") >= 2
    && strpos($portal, "publish_ticket_event(\$ticket_id,'message.updated',\$message_id)") === false,
    'editing/deleting a private note updates both stores and queues a content-free ticket.updated invalidation'
);
hc_v0173_check(
    strpos($portal, "eventName==='ticket.updated'||eventName==='message.updated'||eventName==='message.deleted'") !== false
    && strpos($portal, 'ticketRefreshForceFull') !== false
    && strpos($portal, 'liveConversationForceFullQueued') !== false,
    'metadata-only ticket.updated and public message changes trigger full transcript reconciliation across busy polling and hidden tabs'
);

// Side-conversation parent/message writes cannot partially commit.
$side_create_start = strpos($portal, 'public static function workspace_side_create()');
$side_create_end = strpos($portal, 'public static function workspace_side_get()', $side_create_start);
$side_create = $side_create_start !== false && $side_create_end !== false ? substr($portal, $side_create_start, $side_create_end - $side_create_start) : '';
$side_reply_start = strpos($portal, 'public static function workspace_side_reply()');
$side_reply_end = strpos($portal, 'public static function workspace_update()', $side_reply_start);
$side_reply = $side_reply_start !== false && $side_reply_end !== false ? substr($portal, $side_reply_start, $side_reply_end - $side_reply_start) : '';
hc_v0173_check(
    $side_create !== '' && strpos($side_create, 'START TRANSACTION') !== false
    && strpos($side_create, 'FOR UPDATE') !== false && strpos($side_create, 'COMMIT') !== false
    && strpos($side_create, 'first_message_ok') !== false,
    'side conversation creation locks the parent and commits the first message atomically'
);
hc_v0173_check(
    $side_reply !== '' && strpos($side_reply, 'START TRANSACTION') !== false
    && strpos($side_reply, 'FOR UPDATE') !== false && strpos($side_reply, 'COMMIT') !== false
    && strpos($side_reply, "workspace_can_access_side") !== false,
    'side replies serialize against close/participant changes and verify participant access'
);

// Agent lifecycle must never strand HCK or HelpCenter tickets.
hc_v0173_check(
    strpos($portal, 'private static function release_agent_work_to_queue(') !== false
    && strpos($portal, 'public static function force_logout_agent_account(') !== false
    && strpos($portal, "status IN ('queued','active','waiting_agent','waiting_customer','pending_email')") !== false
    && strpos($portal, "SET agent_id=0,assigned_to=0") !== false
    && substr_count($portal, 'self::force_logout_agent_account(') >= 2
    && strpos($portal, 'self::release_agent_work_to_queue(') !== false,
    'forced logout and account deletion share the session-first operation that releases actionable HelpCenter and HCK assignments'
);
hc_v0173_check(
    strpos($portal, "if(\$id===\$actor_id)") !== false
    && strpos($portal, 'Only a site administrator can delete a support-manager account.') !== false
    && strpos($control_panel, "add_action('admin_post_hc_cp_create_manager'") !== false
    && strpos($control_panel, "self::require_admin('hc_cp_create_manager')") !== false
    && strpos($control_panel, "current_user_can('manage_options')") !== false,
    'support managers cannot delete themselves or manage other manager accounts; manager creation is now administrator-only through Control Panel'
);

hc_v0173_check(
    strpos($portal, '$message_duplicate=false;') !== false
    && strpos($portal, "'not_required',false,false") !== false
    && strpos($portal, 'Do not let insert_message() start/commit a nested transaction') !== false,
    'cross-product agent release owns one transaction; transcript inserts cannot implicitly commit its parent ticket updates'
);

// Email action must not use an undefined by-reference variable or retry an ambiguous send.
hc_v0173_check(
    strpos($portal, '$note_duplicate=false;') !== false
    && strpos($portal, '$audit_message_id=HC_Live_Support::insert_message(') !== false
    && strpos($portal, 'retrying wp_mail after a false result can deliver a duplicate') !== false
    && strpos($portal, "'audit_saved'=>(bool)\$audit_message_id") !== false,
    'follow-up email uses one transport attempt, initializes duplicate tracking and reports missing audit records'
);

// Cross-product supervisor visibility is read-only unless the normal ticket owner/handler rule also permits handling.
hc_v0173_check(
    strpos($hck_core, "in_array('hc_support_manager', (array) \$user->roles, true)") !== false
    && strpos($hck_core, "if (hck_is_supervisor_user(\$user_id)) return true;") !== false
    && strpos($hck_core, 'function hck_user_can_handle_ticket') !== false,
    'HCK recognizes support managers for ticket read access while keeping handling permission separate'
);
hc_v0173_check(
    strpos($hck_dashboard, "'Workload unavailable'") !== false
    && strpos($hck_dashboard, "'The HCK workload could not be verified. Refresh to retry.'") !== false
    && strpos($hck_dashboard, '$hck_active_workload = null') !== false,
    'HCK Agent Dashboard renders failed HCK-workload reads as unavailable rather than huge counts or 100% load'
);

// The directory search and load meters must not crash or invent workload data.
hc_v0173_check(
    strpos($agents_admin, 'data-agent-row data-search=') !== false
    && strpos($agents_admin, "row.dataset.search.indexOf(q)") !== false,
    'Support Agents directory rows provide the search attribute consumed by the filter'
);
hc_v0173_check(
    strpos($portal, "'workload_available'=>\$workload_available") !== false
    && strpos($portal, "'helpcenter_capacity_available'=>\$hc_capacity_available") !== false
    && strpos($portal, "'hck_capacity_available'=>\$hck_capacity_available") !== false
    && strpos($agents_admin, 'a.helpcenter_workload_available===false||a.workload_available===false?null') !== false
    && strpos($agents_admin, 'a.helpcenter_capacity_available===false?null:') !== false
    && strpos($agents_admin, 'active===null||capacity===null?0:') !== false,
    'Support Agents directory shows unknown product workload and capacity as unavailable rather than zero or full capacity'
);

// Responsive layout guardrails for desktop, tablet and mobile.
hc_v0173_check(
    strpos($polish_css, 'body .layout.ticket-mode #workspace:not(.hidden){width:100%!important;max-width:none!important;max-height:none!important;height:100%!important;') !== false
    && strpos($chat_css, 'body .layout.ticket-mode #workspace:not(.hidden)') !== false
    && strpos($portal, 'id="hc-agent-dashboard-polish-css"') !== false,
    'the full-width Agent Desk workspace override loads after the chat reference stylesheet'
);
hc_v0173_check(
    strpos($workspace_css, '@media(max-width:900px)') !== false
    && strpos($workspace_css, '@media(max-width:760px)') !== false
    && strpos($polish_css, '@media(max-width:760px)') !== false
    && strpos($hck_admin_css, '@media(max-width:700px)') !== false,
    'HelpCenter and HCK support dashboards retain tablet/mobile breakpoints'
);

hc_v0173_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and updater version remain aligned for current release'
);

echo "All v0.1.75 support-dashboard audit checks passed.\n";
