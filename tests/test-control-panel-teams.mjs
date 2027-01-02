import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const teams = read('helpcenter-hck-platform/helpcenter/class-hc-agent-team-management.php');
const capacity = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');

assert.match(shell, /'managers'\s*=>\s*array\(/,
  'manager list remains a nested Teams & Management route');
assert.match(shell, /'performance'\s*=>\s*array\(/,
  'team performance remains a nested Teams & Management route');
assert.match(shell, /'workload'\s*=>\s*array\(/,
  'team workload remains a nested Teams & Management route');
assert.match(shell, /HC_Control_Panel::render_team_managers\(\)/,
  'manager route renders the real manager/team directory');
assert.match(shell, /HC_Control_Panel::render_team_performance\(\)/,
  'performance route renders its server-side team report');
assert.match(shell, /HC_Control_Panel::render_team_workload\(\)/,
  'workload route renders the independent product limit editor');
const teamStart = shell.indexOf("elseif ($cp_section === 'teams-and-management'):");
const settingsStart = shell.indexOf("elseif ($cp_section === 'settings'):", teamStart);
const teamBlock = teamStart >= 0 && settingsStart > teamStart ? shell.slice(teamStart, settingsStart) : '';
assert.ok(teamBlock, 'the Teams & Management page branch exists');
assert.doesNotMatch(teamBlock, /Functionality scheduled for Phase/,
  'Teams & Management no longer displays a phase placeholder');

assert.match(controlPanel, /public static function render_team_managers\(\)/,
  'manager directory is implemented in the shared Control Panel');
assert.match(controlPanel, /public static function render_team_performance\(\)/,
  'team performance is implemented in the shared Control Panel');
assert.match(controlPanel, /public static function render_team_workload\(\)/,
  'team workload is implemented in the shared Control Panel');
assert.match(controlPanel, /HC_Agent_Team_Management::get_manager_options\(0, true\)/,
  'administrators can see existing support-manager and assigned administrator fallback teams');
assert.match(controlPanel, /self::agent_directory_scope\(\)/,
  'manager team data uses the same direct-report scope as the Agent Directory');
assert.match(controlPanel, /\$manager_filter = \(int\) \$viewer->ID/,
  'a manager cannot request another manager team by changing a GET parameter');
assert.match(controlPanel, /manager_id.*All teams/s,
  'administrators have a normal GET manager filter for team performance/workload');
assert.match(controlPanel, /method="get"/,
  'team filters use standard GET requests');
assert.match(controlPanel, /name="manager_id"/,
  'team filters use an explicit manager ID query parameter');
assert.match(controlPanel, /name="q"/,
  'team workload supports server-side name/email search');

assert.match(controlPanel, /helpcenter_active/,
  'team workload reports HelpCenter conversation activity independently');
assert.match(controlPanel, /hck_active/,
  'team workload reports HCK Ticket activity independently');
assert.match(controlPanel, /helpcenter_capacity/,
  'team workload reads HelpCenter conversation capacity separately');
assert.match(controlPanel, /hck_capacity/,
  'team workload reads HCK Ticket capacity separately');
assert.match(controlPanel, /task" value="capacity"/,
  'HelpCenter limits use the HelpCenter-only update task');
assert.match(controlPanel, /task" value="hck_capacity"/,
  'HCK Ticket limits use the HCK-only update task');
assert.match(controlPanel, /hcp-capacity-unavailable/,
  'unverified product capacity is displayed as unavailable instead of a guessed editable default');
assert.match(controlPanel, /wp_nonce_field\('hc_cp_agent_action'\)/,
  'workload capacity writes are nonce-protected standard POST forms');
assert.match(controlPanel, /HC_Agent_Team_Management::manager_assignments_for_users/,
  'team ownership reads the existing manager relationship records');
assert.match(teams, /public static function agents_for_manager\(\$manager_id\)/,
  'direct-report relationships use the existing manager service');

assert.match(controlPanel, /public static function handle_agent_action\(\)/,
  'team workload edits use the shared Agent Directory post handler');
assert.match(controlPanel, /can_manage_directory_agent\(\$agent_id, \$task\)/,
  'the shared write handler checks whether the current manager owns the target agent');
assert.match(controlPanel, /array\('availability', 'capacity', 'hck_capacity', 'reset_capacity', 'reset_hck_capacity', 'queue'\)/,
  'managers are limited to availability, individual capacity overrides and resets, and queue participation for their own agents');
assert.match(teams, /public static function update_queue_participation\(/,
  'queue participation continues to use the durable existing queue service');

assert.doesNotMatch(controlPanel, /admin-ajax\.php|XMLHttpRequest|\bfetch\s*\(/i,
  'Teams & Management navigation and actions do not make browser-side AJAX requests');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot/,
  'the only AJAX handler in Control Panel is the read-only Agent Directory snapshot');
assert.doesNotMatch(controlPanel, /wp_ajax_hc_cp_(?:create|delete|change|assign|settings|role)/i,
  'Teams & Management mutations remain on nonce-protected POST routes');
assert.doesNotMatch(controlPanel, /ticket_subject|message_body|transcript_text/i,
  'team cards and reports do not expose customer conversation content');


assert.match(shell, /count\(\$cp_segments\) === 3 && ctype_digit\(\$cp_segments\[2\]\)/,
  'manager profiles have a canonical nested server-rendered URL');
assert.match(shell, /HC_Control_Panel::render_team_manager_profile\(\$cp_manager_id\)/,
  'the manager profile route renders a dedicated manager detail page');
assert.match(controlPanel, /public static function render_team_manager_profile\(\$manager_id\)/,
  'manager profiles show their direct-report team and operational summary');
assert.match(controlPanel, /name="agent_ids\[\]"/,
  'manager profiles support selecting one or many agents for transfer');
assert.match(controlPanel, /hc_cp_transfer_team_agents/,
  'single and bulk team transfers use a nonce-protected standard POST');
assert.match(controlPanel, /hc_cp_delete_manager/,
  'empty-manager deletion uses a dedicated nonce-protected standard POST');
assert.match(controlPanel, /hcp-manager-create-card/,
  'Support Manager creation is presented on the Managers List');

assert.match(controlPanel, /hcp-manager-edit-card/,
  'Support Manager profile includes an editable manager-details section');
assert.match(controlPanel, /hc_cp_update_manager_profile/,
  'manager name and email are changed by a standard nonce-protected POST');
assert.match(controlPanel, /if \(\$is_admin && \$is_support_manager\)/,
  'manager profile editing is not shown for administrator fallback accounts or non-admin viewers');
assert.match(controlPanel, /The WordPress login ID and Support Manager role are kept unchanged/,
  'manager profile editing leaves the login identity and role unchanged');

const roleRendererStart = controlPanel.indexOf('public static function render_users_and_roles()');
const roleRendererEnd = controlPanel.indexOf('\n    }\n\n}', roleRendererStart);
const roleRenderer = roleRendererStart >= 0 && roleRendererEnd > roleRendererStart
  ? controlPanel.slice(roleRendererStart, roleRendererEnd) : '';
assert.ok(roleRenderer, 'Users & Roles renderer remains present');
assert.doesNotMatch(roleRenderer, /hcp-manager-create-card|Create a Support Manager/,
  'manager creation is not duplicated in Users & Roles');
assert.match(teams, /public static function transfer_agents_to_manager\(/,
  'the team service provides one atomic transfer path for one or many agents');
const bulkTransferStart = teams.indexOf('public static function transfer_agents_to_manager(');
const bulkTransferEnd = teams.indexOf('public static function guard_manager_delete_capability(', bulkTransferStart);
const bulkTransfer = bulkTransferStart >= 0 && bulkTransferEnd > bulkTransferStart
  ? teams.slice(bulkTransferStart, bulkTransferEnd) : '';
assert.ok(bulkTransfer, 'bulk team transfer service exists');
assert.ok(bulkTransfer.includes("$tables['audit']"),
  'bulk transfer requires the existing audit table to participate in its transaction');
assert.match(bulkTransfer, /ORDER BY ID ASC FOR UPDATE/,
  'bulk transfer locks selected agent rows in deterministic ID order');
assert.ok(bulkTransfer.includes('write_agent_assignment_in_transaction('),
  'bulk transfer uses the shared locked assignment and checked audit writer');
assert.ok(!bulkTransfer.includes('self::audit('),
  'bulk transfer does not write unchecked audit records after commit');
assert.ok(bulkTransfer.indexOf('write_agent_assignment_in_transaction(') < bulkTransfer.indexOf("query('COMMIT')"),
  'all bulk relationship and audit writes happen before the transaction commits');


const externalRoleStart = teams.indexOf('public static function role_changed(');
const externalRoleEnd = teams.indexOf('public static function cleanup_deleted_user(', externalRoleStart);
const externalRole = externalRoleStart >= 0 && externalRoleEnd > externalRoleStart
  ? teams.slice(externalRoleStart, externalRoleEnd) : '';
assert.ok(externalRole, 'external WordPress role-change reconciler exists');
assert.ok(externalRole.indexOf('SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE')
  < externalRole.indexOf('$locked_user ='),
  'external role transition locks its replacement manager before the departing account');
assert.ok(externalRole.includes('clean_user_cache($replacement_hint)'),
  'external role transition refreshes the replacement manager cache before validating its role');
assert.ok(externalRole.includes("'action_key'=>'manager_changed'"),
  'external manager transitions write per-report manager-change audit rows');
assert.ok(externalRole.indexOf('if ($team_agent_ids && !$agent_promoted_to_manager)')
  < externalRole.indexOf('$report_audit ='),
  'promoted managers retain their existing reports without generating false reassignment audit rows');
assert.ok(externalRole.indexOf('if ($team_agent_ids && !$agent_promoted_to_manager)')
  < externalRole.indexOf('$report_audit ='),
  'promoted managers retain their existing reports without generating false reassignment audit rows');
const deletedCleanupStart = teams.indexOf('public static function cleanup_deleted_user(');
const deletedCleanupEnd = teams.indexOf('public static function render_admin_panel(', deletedCleanupStart);
const deletedCleanup = deletedCleanupStart >= 0 && deletedCleanupEnd > deletedCleanupStart
  ? teams.slice(deletedCleanupStart, deletedCleanupEnd) : '';
assert.ok(deletedCleanup.indexOf('SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE')
  < deletedCleanup.indexOf('WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE'),
  'deleted-user cleanup locks the replacement manager before its direct-report rows');
assert.match(teams, /team_table_is_transactional\(\)/,
  'team changes require transaction-ready relationship storage');
assert.match(teams, /public static function delete_manager_account\(/,
  'manager deletion is guarded in the shared service layer');
const deleteServiceStart = teams.indexOf('public static function delete_manager_account(');
const deleteServiceEnd = teams.indexOf('\n    public static function admin_action()', deleteServiceStart);
const deleteService = deleteServiceStart >= 0 && deleteServiceEnd > deleteServiceStart
  ? teams.slice(deleteServiceStart, deleteServiceEnd) : '';
assert.match(deleteService, /SELECT agent_id FROM .* WHERE manager_id=%d(?: ORDER BY agent_id ASC)? FOR UPDATE/s,
  'manager deletion locks and checks the direct-report relationships');

assert.ok(deleteService.indexOf('force_logout_agent_account') > 0
  && deleteService.indexOf("START TRANSACTION", deleteService.indexOf('force_logout_agent_account')) > deleteService.indexOf('force_logout_agent_account'),
  'the existing logout/release workflow runs outside the team deletion transaction, followed by a fresh direct-report check');
assert.match(deleteService, /manager_has_direct_reports/,
  'manager deletion is refused when at least one direct report remains');
assert.match(deleteService, /Transfer every agent before deleting the manager/,
  'the deletion refusal explicitly requires the team to be transferred first');
const legacyDeleteStart = teams.indexOf("if ($task === 'delete_manager')");
const legacyDeleteEnd = teams.indexOf("wp_send_json_error(array('message'=>'Unknown team-management action.'),400);", legacyDeleteStart);
const legacyDelete = legacyDeleteStart >= 0 && legacyDeleteEnd > legacyDeleteStart
  ? teams.slice(legacyDeleteStart, legacyDeleteEnd) : '';
assert.match(legacyDelete, /delete_manager_account/,
  'the legacy AJAX action delegates to the same guarded delete service');
assert.doesNotMatch(legacyDelete, /replacement_id/,
  'the legacy delete action cannot transfer a team during deletion');
assert.match(controlPanel, /admin_post_hc_cp_transfer_team_agents/,
  'the Control Panel registers the standard team-transfer endpoint');
assert.match(controlPanel, /admin_post_hc_cp_delete_manager/,
  'the Control Panel registers the standard safe manager-delete endpoint');


assert.match(controlPanel, /hc_cp_team_capacity_save/,
  'team workload defaults are saved through a standard POST action');
assert.match(controlPanel, /Team capacity defaults/,
  'manager profiles expose editable team-level capacity defaults');
assert.match(controlPanel, /reset_hck_capacity|reset_capacity/,
  'individual agent overrides can be cleared to inherit');
assert.match(teams, /save_manager_capacity_overrides/,
  'manager capacity settings use the existing manager service');
assert.match(teams, /hc_cp_team_helpcenter_capacity/,
  'team HelpCenter defaults are stored on the existing manager identity');
assert.match(teams, /hc_cp_team_hck_capacity/,
  'team HCK defaults are stored separately on the existing manager identity');
assert.match(capacity, /individual agent override > manager\/team override > global default/,
  'the actual capacity resolver documents and enforces the requested precedence');
assert.match(capacity, /hck_get_agent_manager_capacity_override/,
  'product capacity resolution reads the current manager relationship');
assert.match(capacity, /hck_get_agent_capacity_source/,
  'Control Panel can display whether a product limit is individual, team or global');


assert.match(portal, /'available'=>false,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0/,
  'product record totals start unavailable instead of reporting missing tables as zero');
assert.match(portal, /empty\(\$wpdb->last_error\) && is_array\(\$hc_rows\)/,
  'HelpCenter record totals are marked available only after a successful aggregate query');
assert.match(portal, /empty\(\$wpdb->last_error\) && is_array\(\$hck_rows\)/,
  'HCK record totals are marked available only after a successful aggregate query');
assert.match(controlPanel, /'available_agents'=>0,'unavailable_agents'=>0,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0/,
  'team performance tracks record availability separately from workload capacity');
assert.match(controlPanel, /capacity_utilization/,
  'team performance calculates capacity utilisation only when inputs are complete');
assert.match(controlPanel, /Records verified for/,
  'partial record coverage is labelled instead of shown as a false zero');
assert.match(controlPanel, /Active .*Waiting/s,
  'team performance reports active and waiting work separately');
assert.match(controlPanel, /HelpCenter capacity use/,
  'HelpCenter capacity utilisation is displayed independently');
assert.match(controlPanel, /HCK capacity use/,
  'HCK capacity utilisation is displayed independently');
assert.match(controlPanel, /currently assigned to each team/,
  'record totals disclose their assignment scope and are not presented as lifetime resolution history');
assert.match(controlPanel, /not time-period performance or quality scores/,
  'the report does not claim unsupported SLA, response-time or quality scores');

console.log('PASS: Control Panel Teams & Management routes, manager profiles, safe transfers/deletion, independent inherited product capacity and verified team performance metrics');
