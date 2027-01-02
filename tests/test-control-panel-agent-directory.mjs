import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const teams = read('helpcenter-hck-platform/helpcenter/class-hc-agent-team-management.php');
const realtime = read('helpcenter-hck-platform/helpcenter/class-hc-realtime.php');
const liveDirectory = read('helpcenter-hck-platform/helpcenter/assets/js/hc-control-panel-live-directory.js');
const controlPanelShell = shell;
const hckAjax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const liveSupport = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const agentChatCss = read('helpcenter-hck-platform/helpcenter/assets/css/hc-agent-chat-standard.css');

assert.match(shell, /ctype_digit\(\$cp_subsection\)/,
  'individual agents must have a direct numeric profile URL');
assert.match(shell, /HC_Control_Panel::render_agent_directory\(\$cp_agent_id\)/,
  'the Agent Directory route must render the server-side directory or profile');

assert.match(portal, /public static function get_agent_directory_data\(\$allowed_agent_ids = null\)/,
  'the existing directory aggregation must be reusable without an AJAX response');
assert.match(portal, /array_intersect\(\$agent_ids, \$allowed_agent_ids\)/,
  'directory data service must support an explicit manager-team scope');
assert.match(portal, /\$capacity_map=json_decode\(\(string\)HC_Core::get_setting\('hc_ai_support_agent_capacity_json'/,
  'directory HelpCenter capacity fallback must load its own saved capacity map before reading per-agent limits');
assert.match(portal, /wp_send_json_success\(self::get_agent_directory_data\(\$allowed_ids\)\)/,
  'the legacy endpoint must also apply manager-team scope');
assert.match(portal, /public static function manage_agent_account\(/,
  'availability, workload and account actions must use a shared management service');
assert.match(portal, /hck_sync_agent_helpcenter_capacity/,
  'HelpCenter conversation capacity must use its own capacity writer');
assert.match(portal, /hck_sync_agent_ticket_capacity/,
  'HCK Ticket capacity must use its separate capacity writer');

assert.match(controlPanel, /public static function render_agent_directory\(\$agent_id = 0\)/,
  'Control Panel must render a server-side agent list and individual profile');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot[\s\S]*?ajax_agent_directory_snapshot/,
  'live directory snapshots use an authenticated AJAX endpoint');
assert.match(controlPanel, /get_agent_directory_data\(self::agent_directory_scope\(\)\)/,
  'live snapshots retain server-side manager-team scoping');
assert.match(controlPanel, /data-hcp-agent-profile/,
  'individual agent profiles expose a stable live refresh target');
assert.match(controlPanel, /data-hcp-live-presence/,
  'individual agent profiles expose a live presence target');
assert.match(realtime, /agent\.queue[\s\S]*agent\.assignment[\s\S]*agent\.workload/,
  'staff-wide realtime accepts queue, manager assignment and workload invalidations');
assert.match(liveDirectory, /HCRealtimeClient\.connect[\s\S]*?channelType: 'support'/,
  'Control Panel subscribes to the existing authorized staff realtime channel');
assert.match(liveDirectory, /realtimeConnected \? 20000 : 5000/,
  'live directory uses bounded polling as a recovery fallback');
assert.match(realtime, /agent\.profile/,
  'staff realtime supports safe roster/profile invalidations');
assert.match(liveDirectory, /agent\\\.\(presence\|queue\|assignment\|workload\|profile\)/,
  'the live directory refreshes after roster/profile, capacity and availability changes');
assert.match(portal, /agent\.profile'[\s\S]*?agent\.workload'[\s\S]*?Support account identity details updated/,
  'agent creation, capacity changes and rename operations publish profile/workload invalidations');
assert.match(portal, /publish_agent_event\(\$id, 'agent\.presence'[\s\S]*forced_logout/,
  'force logout updates the live presence status');
assert.match(portal, /wp_delete_user\(\$agent_id\)[\s\S]*?publish_staff_event\('agent\.profile'/,
  'agent deletion publishes a roster invalidation after the account is removed');
assert.match(teams, /\$capacity_changed = \(\$before !== \$normal\)[\s\S]*?publish_staff_event\('agent\.workload'[\s\S]*?manager_id/,
  'manager team-default capacity changes invalidate workload data for the team');
assert.match(controlPanelShell, /hc-control-panel-live-directory\.js/,
  'the live directory client is attached only to the Agent Directory route');
assert.match(hckAjax, /function hck_commit_agent_assignment[\s\S]*?publish_staff_event\('agent\.workload'/,
  'HCK manual, bulk and self-claim assignment writes publish a post-commit workload invalidation');
assert.match(hckAjax, /if \(\$agent_id && class_exists\('HC_Realtime'\)\) HC_Realtime::publish_staff_event/,
  'HCK agent-created tickets publish workload invalidations when initially assigned');
assert.match(liveSupport, /publish_staff_event\('agent\.workload'[\s\S]*?wp_clear_scheduled_hook\('hc_ai_escalation_timeout'/,
  'HelpCenter claims publish workload invalidations after the claim transaction commits');
assert.match(liveSupport, /RELEASE_LOCK\(%s\)[\s\S]*?if \(!empty\(\$result\['assigned_this_run'\]\) && class_exists\('HC_Realtime'\)\)/,
  'HelpCenter automatic assignment invalidations are published after releasing the dispatcher lock');
assert.match(liveSupport, /publish_staff_event\('agent\.workload'[\s\S]*?hck_request_support_assignment_recovery/,
  'HelpCenter supervisor transfers publish workload invalidations after lifecycle commit');
assert.match(teams, /Automatic queue exclusion expiry reached[\s\S]*?publish_staff_event\('agent\.queue'/,
  'automatic queue expiry publishes the updated queue state to the live directory');
assert.match(controlPanel, /method="get" action="[^"]*control-panel\/agent-directory\//,
  'directory filters must use a normal GET request');
assert.match(controlPanel, /name="availability"/,
  'directory must filter online and offline agents');
assert.match(controlPanel, /name="manager_id"/,
  'administrators must be able to filter by manager');
assert.match(controlPanel, /get_manager_options\(0, true\)/,
  'agent manager editing must retain administrators who already own agents as fallback managers');
assert.match(controlPanel, /name="queue"/,
  'directory must filter per-product queue participation');
assert.match(controlPanel, /name="workload"/,
  'directory must filter workload state');
assert.match(controlPanel, /\/control-panel\/agent-directory\/' \. \$id \. '\//,
  'agent profile cards must use direct profile URLs');

assert.match(controlPanel, /admin_post_hc_cp_agent_action/,
  'agent actions must use a normal WordPress admin-post request');
assert.match(controlPanel, /admin_post_hc_cp_assign_agent_manager/,
  'manager reassignment must use a standard POST request');
assert.match(controlPanel, /check_admin_referer\('hc_cp_agent_action'\)/,
  'agent action forms must be nonce protected');
assert.match(controlPanel, /HC_Agent_Portal::manage_agent_account/,
  'agent actions must call the shared management service');
assert.match(controlPanel, /HC_Agent_Team_Management::update_queue_participation/,
  'queue exclusion must use the existing team/queue persistence service');
assert.match(controlPanel, /HC_Agent_Team_Management::assign_agent/,
  'manager changes must use the existing manager relationship service');
assert.match(controlPanel, /agents_for_manager\(\(int\) \$viewer->ID\)/,
  'managers must be restricted to their own direct reports');
assert.match(controlPanel, /\<\?php if \(\$is_admin\): \?\>[\s\S]*?render_directory_action_form\(\$id, 'delete'/,
  'agent deletion controls must be rendered for administrators only');
assert.match(controlPanel, /HC_Agent_Portal::delete_support_agent_account/,
  'agent deletion must reuse the safe logout and assignment-release service');

assert.match(portal, /HelpCenter individual capacity override saved/,
  'HelpCenter individual capacity override remains a separate action and has an explicit reset-to-inherit path');
assert.match(portal, /HCK Ticket individual capacity override saved/,
  'HCK individual capacity override remains separate from HelpCenter and has its own reset-to-inherit path');
assert.match(controlPanel, /Existing assignments were not removed/,
  'queue exclusion must preserve existing ticket and conversation ownership');
assert.match(controlPanel, /task, array\('availability', 'capacity', 'hck_capacity', 'reset_capacity', 'reset_hck_capacity', 'queue'\)/,
  'team managers can manage only availability, individual capacity overrides/resets and queue inclusion for their own agents');

assert.doesNotMatch(controlPanel, /XMLHttpRequest|\bfetch\s*\(/i,
  'the Control Panel renderer must not make browser-side AJAX requests');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot/,
  'the only AJAX endpoint is the read-only agent status snapshot');
const snapshotStart = controlPanel.indexOf('public static function ajax_agent_directory_snapshot()');
const snapshotEnd = controlPanel.indexOf('public static function render_agent_directory(', snapshotStart);
const snapshotHandler = controlPanel.slice(snapshotStart, snapshotEnd);
assert.ok(snapshotStart >= 0 && snapshotEnd > snapshotStart,
  'the live snapshot handler must be separately identifiable for read-only review');
assert.doesNotMatch(snapshotHandler, /\$wpdb->(?:update|insert|delete|replace)|wp_(?:insert|update|delete)_user|set_queue_state|admin_post_/i,
  'the live AJAX snapshot must not mutate users, tickets, queue state or account settings');
assert.doesNotMatch(controlPanel, /ticket_subject|message_body|transcript_text/i,
  'agent list/profile summaries must not expose customer transcript content');

assert.match(teams, /public static function update_queue_participation\(/,
  'the existing queue state writer must be exposed as a reusable service');
assert.match(teams, /self::set_queue_state\(/,
  'queue participation updates must go through the existing durable queue state writer');
assert.match(teams, /const DB_VERSION = '1\.2\.0'/,
  'queue audit and deleted-account history schema migration is versioned and runs through the existing installer');
assert.ok(teams.includes("hc_agent_account_history"),
  'deleted support account history is installed as a separate table from the live queue and audit tables');
assert.match(teams, /actor_name varchar\(191\)[\s\S]*actor_email varchar\(191\)[\s\S]*comment text/,
  'audit rows retain acting manager name, email and comment independently of the live account');
assert.match(teams, /reason varchar\(2000\) NOT NULL DEFAULT ''/,
  'the existing queue reason column can retain the full mandatory manager comment without truncation');
assert.match(teams, /queue_comment_required/,
  'the shared queue writer rejects changes without a manager comment');
assert.match(teams, /START TRANSACTION[\s\S]*?queue_audit_failed[\s\S]*?COMMIT/,
  'queue state and its audit record are committed atomically');
assert.match(teams, /'actor_name'=>sanitize_text_field\(\$actor_name\)[\s\S]*'actor_email'=>sanitize_email\(\$actor_email\)[\s\S]*'comment'=>sanitize_textarea_field/,
  'audit rows preserve manager identity snapshots and a durable comment');
assert.match(controlPanel, /name="comment"[^>]*required/,
  'the Control Panel requires a manager comment for exclusion and restoration');
assert.match(controlPanel, /Queue Participation History/,
  'individual agent profiles show queue participation history and comments');
assert.match(controlPanel, /queue_history_page[\s\S]*?queue_history_per_page[\s\S]*?LIMIT %d OFFSET %d/,
  'the complete queue audit history is available through ordinary GET pagination');
assert.match(teams, /comment:reason\?reason\.value:''/,
  'legacy manager queue actions include the required comment payload');
assert.match(teams, /Automatic queue exclusion expiry reached[\s\S]*publish_staff_event\('agent\.queue'/,
  'automatic queue expiry invalidates the live directory after updating the durable queue state');
assert.match(portal, /publish_staff_event\('agent\.workload'/,
  'HelpCenter ticket ownership and closure changes publish workload invalidations');
assert.match(liveDirectory, /visibilitychange[\s\S]*?refresh\(\)/,
  'the live directory reconciles immediately when a backgrounded tab becomes visible');

const legacyBulkDeleteStart = portal.indexOf('public static function bulk_delete_agents()');
const legacyBulkDeleteEnd = portal.indexOf('public static function search_agents()', legacyBulkDeleteStart);
const legacyBulkDelete = legacyBulkDeleteStart >= 0 && legacyBulkDeleteEnd > legacyBulkDeleteStart
  ? portal.slice(legacyBulkDeleteStart, legacyBulkDeleteEnd) : '';
assert.match(legacyBulkDelete, /HC_Agent_Team_Management::delete_manager_account/,
  'legacy bulk deletion routes manager accounts through the empty-team-only deletion service');
assert.match(teams, /guard_manager_delete_capability/,
  'WordPress capability-checked user deletion is guarded for Support Managers with direct reports');
const deletedManagerCleanupStart = teams.indexOf('public static function cleanup_deleted_user(');
const deletedManagerCleanupEnd = teams.indexOf('public static function render_admin_panel()', deletedManagerCleanupStart);
const deletedManagerCleanup = deletedManagerCleanupStart >= 0 && deletedManagerCleanupEnd > deletedManagerCleanupStart
  ? teams.slice(deletedManagerCleanupStart, deletedManagerCleanupEnd) : '';
assert.match(deletedManagerCleanup, /FOR UPDATE/,
  'ordinary WordPress manager deletion locks direct-report rows before recovery');
assert.match(deletedManagerCleanup, /valid_manager_id\(\$replacement_id\)/,
  'deleted-manager recovery requires a verified active replacement');
assert.match(deletedManagerCleanup, /deleted_manager_team_reassigned/,
  'deleted-manager recovery records the reassignment in the team audit log');
assert.match(deletedManagerCleanup, /Team records were preserved for administrator repair/,
  'deleted-manager recovery preserves team membership when no valid replacement exists');

const roleChangedStart = teams.indexOf('public static function role_changed(');
const roleChangedEnd = teams.indexOf('public static function cleanup_deleted_user(', roleChangedStart);
const roleChanged = roleChangedStart >= 0 && roleChangedEnd > roleChangedStart
  ? teams.slice(roleChangedStart, roleChangedEnd) : '';
assert.match(roleChanged, /if \(self::\$managed_role_change\) return;/,
  'Control Panel role changes must not run the external role-change reconciler twice');
assert.match(roleChanged, /START TRANSACTION[\s\S]*?FOR UPDATE[\s\S]*?external_role_changed/,
  'external WordPress role changes must lock and audit the team relationship transfer');
assert.match(roleChanged, /restore_original_roles\([\s\S]*?no active replacement manager exists/,
  'external manager demotion must restore the original role when no valid replacement exists');
assert.match(roleChanged, /if \(\$leaving_support\)[\s\S]*?queues_deleted/,
  'agents and managers leaving support must have their product queue controls removed');


assert.match(controlPanel, /Queue Participation &amp; Read-only Access/,
  'the individual Agent Profile explains product-specific read-only access after queue removal');
assert.match(controlPanel, /Workload could not be verified\. Queue removal is blocked/,
  'the manager cannot remove an agent when the workload aggregate is unavailable');
assert.match(controlPanel, /No unresolved assigned work\. This agent is eligible for queue removal/,
  'the manager profile shows when the product workload is empty');
assert.match(controlPanel, /disabled\(!\$excluded && !\$can_remove\)/,
  'queue removal is disabled while unresolved work exists or workload cannot be verified');
assert.match(controlPanel, /'resolved' => max\(0, \(int\) \(\$hc\['resolved'\] \?\? 0\)\)/,
  'the read-only gate receives HelpCenter resolved counts separately');
assert.match(controlPanel, /'resolved' => max\(0, \(int\) \(\$hck\['resolved'\] \?\? 0\)\)/,
  'the read-only gate receives HCK resolved counts separately');
assert.match(portal, /private static function assert_queue_write_access\(\$product\)/,
  'the Agent Portal has one server-side product-specific write guard');
assert.match(portal, /public static function reply\(\)[\s\S]*?assert_queue_write_access\('helpcenter'\)/,
  'excluded HelpCenter agents cannot reply');
assert.match(portal, /public static function claim\(\)[\s\S]*?assert_queue_write_access\('helpcenter'\)/,
  'excluded HelpCenter agents cannot claim new HelpCenter work');
assert.match(portal, /public static function workspace_note\(\)[\s\S]*?assert_queue_write_access\('helpcenter'\)/,
  'excluded HelpCenter agents cannot create internal notes');
assert.match(portal, /public static function hck_previous_ticket_claim\(\)[\s\S]*?assert_queue_write_access\('hck'\)/,
  'excluded agents cannot claim previous HCK tickets through the Agent Desk');
assert.match(portal, /readOnlyQueues:[\s\S]*?function syncAgentQueueReadOnly\([\s\S]*?eventName==='agent\.queue'/,
  'the Agent Desk displays the product-specific read-only banner and reacts to live queue changes');
assert.match(portal, /const canTakeTicket=agentCanTakeHckTicket\(d\)&&!queueReadOnly/,
  'the Agent Desk hides the HCK claim action while HCK queue access is read-only');
assert.match(agentChatCss, /\.hc-agent-readonly-banner[\s\S]*?\.is-queue-read-only/,
  'the Agent Desk provides a readable responsive read-only state banner');
assert.match(liveSupport, /public static function insert_message\([\s\S]*?HC_Agent_Team_Management::is_queue_excluded\(absint\(\$sender_user_id\), 'helpcenter'\)/,
  'the shared HelpCenter message writer rejects excluded agents as a final guard');
assert.match(liveSupport, /public static function stage_attachment\(\)[\s\S]*?Your HelpCenter queue access is read-only/,
  'excluded agents cannot stage new HelpCenter attachments');
assert.match(liveSupport, /public static function send_staged_message\(\)[\s\S]*?Your HelpCenter queue access is read-only/,
  'excluded agents cannot send staged HelpCenter messages or attachments');
assert.match(liveSupport, /public static function upload_attachment\(\)[\s\S]*?Your HelpCenter queue access is read-only/,
  'excluded agents cannot use the direct HelpCenter upload endpoint');
assert.match(liveSupport, /public static function claim_queued_ticket\([\s\S]*?hc_queue_claim_excluded/,
  'the shared HelpCenter claim writer rejects excluded agents while holding the workload lock');
assert.match(liveSupport, /HC_Agent_Team_Management::is_queue_excluded\(\$target_id,'helpcenter'\)/,
  'HelpCenter transfer and restore paths cannot reassign work to excluded target agents');


assert.match(controlPanel, /render_agent_performance_dashboard\(\$id, home_url\('\/control-panel\/agent-directory\//,
  'manager/admin agent profiles render the shared date-filtered performance dashboard');
assert.match(portal, /render_agent_performance_dashboard\(\(int\) \$u->ID, home_url\('\/support-agent\/'\)\)/,
  'the Agent Desk home renders the same personal performance dashboard for the signed-in agent');

console.log('PASS: Control Panel Agent Directory direct routes, manager scoping, separate workloads, standard POST actions and legacy manager deletion safeguards');
