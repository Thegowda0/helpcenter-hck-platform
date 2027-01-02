import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (file) => fs.readFileSync(new URL('../' + file, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const team = read(root + 'helpcenter/class-hc-agent-team-management.php');
const portal = read(root + 'helpcenter/class-hc-agent-portal.php');
const controlPanel = read(root + 'helpcenter/class-hc-control-panel.php');
const shell = read(root + 'helpcenter/admin/control-panel.php');
const live = read(root + 'helpcenter/assets/js/hc-control-panel-live-directory.js');

assert.match(team, /const DB_VERSION = '1\.2\.0'/,
  'the deleted account archive has an explicit schema version');
assert.match(team, /CREATE TABLE \{\$tables\['accounts'\]\}/,
  'a dedicated previous-account table is created separately from the live agent tables');
for (const field of [
  'display_name','user_login','user_email','role_snapshot','manager_id','manager_name',
  'availability_status','heartbeat_status','last_seen','helpcenter_queue_status',
  'hck_queue_status','actor_id','actor_name','actor_email','deleted_at'
]) assert.ok(team.includes(field), 'archive snapshot preserves ' + field);

assert.match(team, /add_action\('delete_user',[\s\S]*?capture_deleted_user_snapshot/,'identity is snapshotted before WordPress deletes the user');
assert.match(team, /add_action\('deleted_user',[\s\S]*?cleanup_deleted_user/,'archive persistence runs after the WordPress delete action');
assert.match(team, /self::is_manager\(\$id\)|hc_support_agent[\s\S]*?hc_support_manager/,
  'the archive is limited to support agents and managers');
assert.match(team, /manager_id=%d AND status=%s[\s\S]*?ORDER BY deleted_at DESC/,
  'manager history is scoped by the former manager snapshot and sorted newest first');
assert.match(team, /current_user_can\('manage_options'\)/,
  'administrators can view all previous support accounts');
assert.match(team, /hc_agent_deleted_account_history_pending[\s\S]*?retry_deleted_account_history/,
  'a temporary archive database failure is queued for retry instead of losing the snapshot');
assert.match(team, /publish_staff_event\('agent\.profile'[\s\S]*?deleted/,'saved deletion history publishes a staff roster invalidation');

assert.match(controlPanel, /Previous Support Accounts/,
  'previous users appear in a section separate from active Agent Directory cards');
assert.match(controlPanel, /Account status/,
  'the previous-user table explicitly identifies the deleted account status');
assert.match(controlPanel, /'status' => sanitize_key\(\(string\) \(\$previous\['status'\] \?\? 'deleted'\)\)/,
  'the read-only live snapshot includes the explicit account deletion status');
assert.match(controlPanel, /availability_status/,
  'last availability is kept separate from account deletion status');
assert.match(controlPanel, /heartbeat_status/,
  'the last heartbeat state is shown');
assert.match(controlPanel, /helpcenter_queue_status[\s\S]*?hck_queue_status/,
  'last HelpCenter and HCK queue states are shown independently');
assert.match(controlPanel, /actor_email/,
  'the deleting manager/admin identity is shown with email');
assert.match(controlPanel, /add_query_arg\('previous_page'/,
  'previous account history uses normal GET pagination');
assert.match(controlPanel, /previous_history_available/,
  'a temporary history database problem does not clear a previously rendered list');

assert.match(shell, /previousPage' => max\(1, absint\(\$_GET\['previous_page'\]/,
  'the live snapshot is requested for the currently selected history page');
assert.match(shell, /\.hcp-previous-account-table-wrap\{max-width:100%;overflow-x:auto/,
  'the history table keeps horizontal scrolling inside its own container on small screens');
assert.match(shell, /\.hcp-previous-deleted-status/,
  'deleted account status has a distinct visible label');

assert.match(live, /previous_page/,'live snapshots preserve the selected history page');
assert.match(live, /function renderPreviousAccounts\(\)/,
  'the previous-user section has its own renderer and is not mixed with active agent cards');
assert.match(live, /hcp-previous-deleted-status/,
  'the live history row explicitly labels a deleted account');
assert.match(live, /renderPreviousAccounts\(\)/,
  'the previous-user table refreshes after the agent.profile realtime invalidation');
assert.match(live, /rows\.replaceChildren\(fragment\)/,
  'historical row content is rendered using text nodes, not HTML injection');
assert.doesNotMatch(live, /innerHTML\s*=/,
  'untrusted historical account data is never interpolated as HTML');

assert.match(team, /if \(isset\(self::\$deleted_user_snapshots\[\$id\]\)\) return/,
  'the first pre-delete status snapshot is preserved when WordPress later fires its delete hook');
const managerDelete = team.slice(team.indexOf('public static function delete_manager_account('), team.indexOf('public static function admin_action('));
assert.ok(managerDelete.indexOf('self::capture_deleted_user_snapshot($manager_id, 0, $manager)') >= 0
  && managerDelete.indexOf('self::capture_deleted_user_snapshot($manager_id, 0, $manager)') < managerDelete.indexOf('HC_Agent_Portal::force_logout_agent_account('),
  'manager deletion captures last availability before forced logout');
const singleDelete = portal.slice(portal.indexOf('public static function delete_support_agent_account('), portal.indexOf('public static function bulk_delete_agents('));
assert.ok(singleDelete.indexOf('capture_deleted_user_snapshot($agent_id, 0, $user)') >= 0
  && singleDelete.indexOf('capture_deleted_user_snapshot($agent_id, 0, $user)') < singleDelete.indexOf('self::force_logout_agent_account('),
  'single-agent deletion captures last availability before forced logout');
const bulkDelete = portal.slice(portal.indexOf('public static function bulk_delete_agents('), portal.indexOf('public static function search_agents('));
assert.ok(bulkDelete.indexOf('capture_deleted_user_snapshot($id, 0, $user)') >= 0
  && bulkDelete.indexOf('capture_deleted_user_snapshot($id, 0, $user)') < bulkDelete.indexOf('$released=self::force_logout_agent_account('),
  'bulk-agent deletion captures last availability before forced logout');

console.log('PASS: deleted support account archive, manager scope, live previous-user section and responsive history table');
