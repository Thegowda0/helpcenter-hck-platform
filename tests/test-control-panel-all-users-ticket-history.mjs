import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const operationsShell = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');
const rewrite = read('helpcenter-hck-platform/helpcenter/class-hc-rewrite.php');
const panel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const operations = read('helpcenter-hck-platform/helpcenter/class-hc-operations-console.php');

assert.match(rewrite, /control-panel-shell-2/,
  'existing installations must refresh the Control Panel rewrite map after the route repair');
assert.match(shell, /get_query_var\('hc_control_panel_route'\)[\s\S]*REQUEST_URI[\s\S]*control-panel\//,
  'nested routes must recover from the request path if WordPress drops the custom query variable');
assert.match(shell, /HC_Control_Panel::render_overview\(\)[\s\S]*?The Control Panel service did not load/,
  'the Overview must show a clear fail-state instead of silently rendering an empty content area');
assert.match(shell, /hcp-control-panel-typography-icons-final[\s\S]*?Font Awesome 7 Free/,
  'Control Panel typography and Font Awesome glyph fonts must be isolated from theme CSS');
assert.match(operationsShell, /hcops-typography-icons-final[\s\S]*?Font Awesome 7 Free/,
  'Support Operations must apply the same robust font and icon rendering rules');

const usersStart = panel.indexOf('public static function render_users_and_roles()');
const usersEnd = panel.indexOf('\n    }\n', usersStart);
assert.ok(usersStart >= 0 && usersEnd > usersStart, 'WordPress user directory renderer exists');
const users = panel.slice(usersStart, usersEnd);
assert.match(users, /new WP_User_Query\(\$query_args\)/,
  'the user directory must query WordPress accounts, not just the support-agent roster');
assert.match(users, /'number'\s*=>\s*\$per_page[\s\S]*?'paged'\s*=>\s*\$current_page/,
  'the complete account list must use standard server-side pagination');
assert.match(users, /\$query_args\['role__in'\]\s*=\s*array\(\$role_filter\)/,
  'all WordPress roles must be available as user filters');
assert.match(users, /\$query_args\['search_columns'\]\s*=\s*array\('user_login', 'user_nicename', 'user_email', 'display_name'\)/,
  'staff search must cover username, name and email');
assert.match(users, /'user_login'[\s\S]*'display_name'[\s\S]*'user_email'[\s\S]*'user_registered'[\s\S]*'id'/,
  'the users page must offer sort options for username, name, email, registration date and ID');
assert.match(users, /'orderby' => \$sort_by === 'id' \? 'ID' : \$sort_by/,
  'the numeric user-ID sort option must map to WordPress user-query syntax');
assert.match(users, /get_edit_user_link\(\$user_id\)/,
  'user names must open the standard WordPress user profile editor');
assert.match(users, /'hc_support_agent'[\s\S]*'hc_support_manager'[\s\S]*'total_users'/,
  'the user summary must count all WordPress accounts as well as support agents and managers');
assert.match(users, /!\$is_protected_user && \(\$is_agent xor \$is_manager\)/,
  'support role transitions must remain limited to support accounts and not affect administrators');
assert.match(users, /replacement_manager_id/,
  'converting a manager must still require a safe team transfer target');
assert.match(users, /name="s"[\s\S]*name="role"[\s\S]*name="orderby"[\s\S]*name="order"/,
  'user search, role filtering and sort direction must use ordinary GET form controls');

const profileStart = panel.indexOf('private static function render_agent_directory_profile(');
const profileEnd = panel.indexOf('public static function render_overview()', profileStart);
const profile = panel.slice(profileStart, profileEnd);
assert.match(profile, /Currently assigned work/,
  'the existing currently assigned work section must remain intact');
assert.match(profile, /View all tickets/,
  'agent profiles must add a separate complete ticket-history section');
assert.match(profile, /hcp-profile-history-table[\s\S]*history_ticket\['url'\][\s\S]*\$history_url[\s\S]*View ticket/,
  'each history item must link directly to its HelpCenter or HCK ticket');
assert.match(profile, /ticket_page[\s\S]*Previous[\s\S]*Next/,
  'ticket history must use normal paginated GET links');
assert.match(profile, /resolved and closed records/,
  'the history section must explicitly include completed records');

const historyStart = operations.indexOf('public static function agent_all_tickets(');
const historyEnd = operations.indexOf('private static function tickets($days)', historyStart);
assert.ok(historyStart >= 0 && historyEnd > historyStart, 'agent all-ticket history service exists');
const history = operations.slice(historyStart, historyEnd);
assert.match(history, /hc_support_manager[\s\S]*agents_for_manager[\s\S]*agent_history_scope/,
  'managers must be blocked from querying another manager team history');
assert.match(history, /assigned_agent_id=%d[\s\S]*closed_by_agent_id=%d[\s\S]*sender_user_id=%d/,
  'HelpCenter history must include current assignment, agent closure and retained agent-authored messages');
assert.match(history, /COALESCE\(NULLIF\(t\.agent_id,0\),NULLIF\(t\.assigned_to,0\)\)=%d/,
  'HCK history must include tickets assigned to the agent');
assert.ok(history.includes("'hck_ticket_messages'") && /hm\.user_id=%d/.test(history) && history.includes("'hck_ticket_logs'") && /hl\.user_id=%d/.test(history),
  'HCK history must include retained agent messages and actions');
assert.doesNotMatch(history, /status IN \('open','in_progress','awaiting_reply'\)/,
  'complete ticket history must not be limited to active statuses');
assert.match(history, /LIMIT %d OFFSET %d[\s\S]*'total' => \$total[\s\S]*'pages' => \$pages/,
  'complete agent ticket history must be counted and paginated');
assert.match(history, /The complete ticket history could not be loaded/,
  'history query errors must be shown instead of displaying incomplete results');

console.log('PASS: Control Panel route recovery, WordPress all-user directory, typography/icons and complete agent ticket history');
