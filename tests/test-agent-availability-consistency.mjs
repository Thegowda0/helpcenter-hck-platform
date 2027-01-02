import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const live = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const hckIntegration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');

function method(source, signature, nextSignature) {
  const start = source.indexOf(signature);
  assert.ok(start >= 0, signature + ' exists');
  const end = source.indexOf(nextSignature, start + signature.length);
  return source.slice(start, end >= 0 ? end : source.length);
}

const online = method(live, 'private static function agent_is_online(', 'private static function online_agent_ids(');
assert.match(online, /is_available=1 AND force_logged_out=0 AND last_seen >= %s/,
  'HelpCenter online checks exclude supervisor-forced logout even if the availability bit is inconsistent');
assert.match(online, /\$online === null && !empty\(\$wpdb->last_error\)/,
  'online-state query failures are treated as unavailable');

const onlineIds = method(live, 'private static function online_agent_ids(', 'private static function assignment_snapshot(');
assert.match(onlineIds, /is_available=1 AND force_logged_out=0 AND last_seen >= %s/,
  'HelpCenter automatic candidates use the same forced-logout predicate as HCK');
assert.match(onlineIds, /if \(\$online_ids === null && !empty\(\$wpdb->last_error\)\)/,
  'online-list database failures return an empty candidate set');

const cooldown = method(live, 'private static function agent_cooldown_status(', 'private static function agent_in_cooldown(');
assert.match(cooldown, /\$until === null && !empty\(\$wpdb->last_error\)/,
  'cooldown read failures are distinguished from a legitimately empty cooldown');
assert.match(cooldown, /return 'unavailable'/,
  'unreadable or malformed cooldown state fails closed');
assert.match(cooldown, /self::mysql_timestamp\(\$until\)/,
  'site-local cooldown timestamps use the timezone-aware parser');
const boolCooldown = method(live, 'private static function agent_in_cooldown(', 'private static function agent_active_count(');
assert.match(boolCooldown, /agent_cooldown_status\(\$agent_id\) !== 'clear'/,
  'legacy cooldown callers also block when the state cannot be verified');

const snapshot = method(live, 'private static function assignment_snapshot(', 'private static function assign_available_agent(');
assert.match(snapshot, /\$cooldown_status === 'unavailable'/,
  'supervisor readiness distinguishes unreadable cooldown from an active cooldown');
assert.match(snapshot, /'workload_unavailable'/,
  'unverified cooldown state is surfaced as unavailable readiness');

const claim = method(live, 'public static function claim_queued_ticket(', 'private static function auto_assign_waiting_tickets(');
assert.match(claim, /!function_exists\('hck_acquire_agent_capacity_lock'\) \|\| !function_exists\('hck_release_agent_capacity_lock'\)/,
  'HelpCenter manual claims fail closed when the shared cross-product lock is unavailable');
assert.match(claim, /hck_acquire_agent_capacity_lock\(\$agent_id, 3\)/,
  'manual claims reserve the shared per-agent lock');
assert.match(claim, /START TRANSACTION/,
  'manual claims still commit ownership and system audit message transactionally');
assert.match(claim, /self::agent_cooldown_status\(\$agent_id\)/,
  'cooldown is rechecked after obtaining the lock and locking the ticket row');
assert.match(claim, /self::agent_is_online\(\$agent_id\)/,
  'presence is rechecked after ticket row lock before assignment');

const legacyClaim = method(live, 'public static function claim_ticket()', 'public static function transfer_ticket(');
assert.match(legacyClaim, /self::claim_queued_ticket\(\$id,\s*\(int\) \$user->ID,\s*true\)/,
  'legacy Accept endpoint uses the common transactional claim path');
assert.doesNotMatch(legacyClaim, /UPDATE \{\$table\} SET assigned_agent_id=/,
  'legacy Accept endpoint no longer writes ownership outside the claim transaction');
assert.match(legacyClaim, /is_wp_error\(\$claimed\)/,
  'legacy endpoint returns claim failures rather than bypassing capacity/presence checks');

const presence = method(portal, 'public static function presence()', 'public static function profile_data(');
assert.match(presence, /SELECT is_available,force_logged_out,last_seen/,
  'agent portal reads heartbeat age and shared presence flags');
assert.match(presence, /self::is_presence_fresh\(\$row->last_seen \?\? '', 35\)/,
  'agent portal only reports Available while the heartbeat remains fresh');
assert.match(presence, /\$heartbeat_saved === false/,
  'failed heartbeat persistence is reported to the client');
assert.match(presence, /hck_dispatch_unassigned_tickets\(20, 'agent_manual_availability'\)/,
  'manual Available transition immediately wakes HCK');
assert.match(presence, /HC_Live_Support::dispatch_queue\(\)/,
  'manual Available transition immediately wakes HelpCenter');
assert.match(presence, /\} elseif\(\$state && class_exists\('HC_Live_Support'\)\) \{[\s\S]{0,450}\$waiting_id=\$wpdb->get_var\([\s\S]{0,350}if\(\$waiting_id\) HC_Live_Support::dispatch_queue\(\);/,
  'ordinary heartbeats only invoke the HelpCenter dispatcher when a non-empty unassigned queue probe finds work');

const manage = method(portal, 'public static function manage_agent_account(', 'public static function manage_agent()');
assert.match(manage, /if \(\$on\) \{[\s\S]{0,500}HC_Live_Support::dispatch_queue\(\)[\s\S]{0,350}hck_dispatch_unassigned_tickets\(20, 'admin_availability_enable'\)/,
  'supervisor enabling an agent through the shared service wakes both independent product queues');
assert.match(manage, /publish_agent_event\(\$id, 'agent\.presence'/,
  'supervisor availability changes publish the shared presence event');
const legacyManage = method(portal, 'public static function manage_agent()', 'public static function get_agent_directory_data(');
assert.match(legacyManage, /self::manage_agent_account\(\$id, \$task, \$_POST, get_current_user_id\(\)\)/,
  'legacy supervisor AJAX endpoint delegates availability changes to the shared management service');

const legacyPresence = method(live, 'public static function support_presence()', 'public static function can_manage(');
assert.match(legacyPresence, /\$manual_toggle && \$available[\s\S]{0,180}hck_dispatch_unassigned_tickets\(20, 'legacy_presence_enable'\)/,
  'legacy explicit Available changes wake HCK without scans on every heartbeat');

const hckReader = method(hckIntegration, 'function hck_get_online_support_agents(', 'function hck_get_support_queue_aging_interval_minutes(');
assert.match(hckReader, /force_logged_out=0/,
  'HCK presence reader retains the force-logout filter as the shared baseline');

const login = method(portal, 'public static function agent_login_offline(', 'public static function agent_logout_offline(');
assert.match(login, /set_availability_session\(\$user_id,'offline','login',false\)/,
  'a fresh agent login uses the transactional Offline transition');
assert.match(login, /is_available=0,last_seen=VALUES\(last_seen\)/,
  'the login fallback fails closed by setting presence offline without clearing an unverified forced-logout marker');
assert.match(login, /publish_agent_event\(\$user_id,'agent\.presence',array\('available'=>false\)\)/,
  'a fresh login publishes the explicit Offline state to connected agent workspaces');

const transition = method(portal, 'private static function set_availability_session(', 'private static function is_presence_fresh(');
assert.match(transition, /\$login_reset = \(\$source==='login' && \$status==='offline'\)/,
  'only the fresh-login Offline transition may clear the forced-logout marker');
assert.match(transition, /count\(\$active_rows\)===1 && \(string\)\$active_rows\[0\]->status===\$status && !\(\$source==='login' && \$status==='offline'\)/,
  'login still closes any stale open availability interval even when its status is already Offline');

const logout = method(portal, 'public static function agent_logout_offline(', 'public static function ensure_availability_session_table(');
assert.match(logout, /set_availability_session\(\$uid,'offline','logout',false\)/,
  'ordinary WordPress logout marks the agent Offline without manufacturing a forced-logout marker');

console.log('PASS: shared HelpCenter/HCK presence, cooldown failure, heartbeat, availability routing and locked claim consistency');
