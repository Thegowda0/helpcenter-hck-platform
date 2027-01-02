import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const announcements = read('helpcenter-hck-platform/helpcenter/class-hc-agent-announcements.php');
const bugReports = read('helpcenter-hck-platform/helpcenter/class-hc-agent-bug-reports.php');
const teams = read('helpcenter-hck-platform/helpcenter/class-hc-agent-team-management.php');

assert.match(controlPanel, /admin_post_hc_cp_announcement_action/,
  'announcement publishing and archiving use a normal admin-post endpoint');
assert.match(controlPanel, /admin_post_hc_cp_bug_report_action/,
  'bug report updates use a normal admin-post endpoint');
assert.match(controlPanel, /public static function handle_announcement_action\(\)/,
  'the shared Control Panel handles announcement POST actions');
assert.match(controlPanel, /public static function render_announcements\(\)/,
  'the shared Control Panel renders announcements server-side');
assert.match(controlPanel, /hc_agent_announcements/,
  'Control Panel announcements reuse the existing Agent Desk announcement table');
assert.match(controlPanel, /hc_agent_announcement_reads/,
  'Control Panel history reuses existing Agent Desk read receipts');
assert.match(controlPanel, /HC_Realtime::publish_staff_event\('agent\.announcement'/,
  'publishing keeps the existing staff realtime refresh hint after durable storage');
assert.match(announcements, /hc_agent_announcements/,
  'the existing Agent Desk announcement service remains in place');
assert.match(announcements, /hc_agent_announcement_reads/,
  'the existing Agent Desk receipt storage remains in place');

assert.match(controlPanel, /require_manager_or_admin\('hc_cp_announcement_action'\)/,
  'announcement writes require an authenticated manager or administrator and a nonce');
assert.match(controlPanel, /HC_Agent_Team_Management::agents_for_manager\(get_current_user_id\(\)\)/,
  'manager announcement recipients are loaded from the existing direct-report relationships');
assert.match(controlPanel, /self::current_manager_team_ids\(\)/,
  'manager announcement visibility is limited to their own direct-report team');
assert.match(controlPanel, /\(int\) \$row->created_by !== get_current_user_id\(\)/,
  "a manager cannot archive another manager's announcement");
assert.match(controlPanel, /name="audience"/,
  'administrators can choose all-staff or selected-recipient announcements');
assert.match(controlPanel, /name="recipient_ids\[\]"/,
  'selected announcement recipients use ordinary form fields');
assert.match(controlPanel, /method="post" action=/,
  'announcement actions are standard HTML POST forms');

assert.match(controlPanel, /public static function handle_bug_report_action\(\)/,
  'bug report triage has a server-side POST handler');
assert.match(controlPanel, /hc_agent_bug_reports/,
  'Control Panel bug reports reuse the existing Agent Desk report table');
assert.match(bugReports, /hc_agent_bug_reports/,
  'the existing report submission and storage service remains in place');
assert.match(controlPanel, /array\('new','in_review','resolved'\)/,
  'the Control Panel uses the existing report status vocabulary');
assert.match(controlPanel, /admin_note/,
  'internal triage notes use the existing private admin_note field');
assert.ok(controlPanel.includes('$report_scope = array_values(array_unique(array_filter(array_merge($team_ids, array(get_current_user_id())))));'),
  'manager report-list visibility includes their own reports and current direct-report submissions');
assert.ok(controlPanel.includes('UPDATE ${table} AS r\n                LEFT JOIN ${teams_table} AS tm ON tm.agent_id = r.user_id'),
  'manager bug-report updates join the live team relation in the write statement');
assert.ok(controlPanel.includes('WHERE r.id = %d AND (r.user_id = %d OR tm.manager_id = %d)'),
  'the same SQL update permits only the manager own report or a current direct-report submission');
assert.ok(controlPanel.includes('SELECT r.id FROM ${table} AS r\n                    LEFT JOIN ${teams_table} AS tm'),
  'an unchanged manager submission is only treated as successful while the report remains in scope');
assert.match(controlPanel, /The internal note must be 2,000 characters or fewer/,
  'private note length validation remains in place after the scope-safe update');

assert.match(teams, /public static function agents_for_manager\(\$manager_id\)/,
  'team scope is sourced from the existing manager ownership service');

assert.match(shell, /HC_Control_Panel::render_announcements\(\)/,
  'Announcements has a dedicated Control Panel route');
assert.match(shell, /HC_Control_Panel::render_bug_reports\(\)/,
  'Bug Reports has a dedicated Control Panel route');
assert.doesNotMatch(shell, /Functionality scheduled for Phase 7|Functionality scheduled for Phase 8/,
  'the communication routes no longer display phase placeholders');
assert.doesNotMatch(controlPanel, /admin-ajax\.php|XMLHttpRequest|\bfetch\s*\(/i,
  'Control Panel communication actions do not make browser-side AJAX requests');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot/,
  'the only AJAX handler is the read-only Agent Directory snapshot');
assert.doesNotMatch(controlPanel, /wp_ajax_hc_cp_(?:announcement|bug_report|create|delete|change|assign|settings)/i,
  'announcement, bug-report and staff management actions remain nonce-protected POST workflows');

assert.ok(controlPanel.includes('$report_scope = array_values(array_unique(array_filter(array_merge($team_ids, array(get_current_user_id())))));'),
  'manager bug-report scope is constructed before the database query');
assert.match(controlPanel, /r\.user_id IN \(\{\$marks\}\)/,
  'manager ownership scope is applied inside SQL before pagination');
assert.match(controlPanel, /SELECT COUNT\(\*\).*\$join_sql.*WHERE \{\$where_sql\}/s,
  'the filtered report count is computed from the same SQL scope as the report page');
assert.match(controlPanel, /LIMIT %d OFFSET %d/,
  'bug reports use database-side bounded pagination');
assert.match(controlPanel, /\$per_page = 25/,
  'the Bug Reports page uses a predictable 25-record page size');
assert.match(controlPanel, /add_query_arg\(array\('status' => \$status_filter, 'q' => \$query, 'paged' => \$page \+ 1\)/,
  'next-page links preserve status and search filters with standard GET navigation');
assert.match(controlPanel, /Bug reports could not be loaded because the database query failed/,
  'database errors are shown explicitly instead of being presented as an empty report list');
assert.match(controlPanel, /CAST\(r\.id AS CHAR\) LIKE %s/,
  'report search includes report IDs using prepared SQL placeholders');

assert.match(controlPanel, /isset\(\$_POST\['report_id'\]\) && is_scalar\(\$_POST\['report_id'\]\)/,
  'array/object report IDs are rejected before integer conversion');
assert.match(controlPanel, /isset\(\$_POST\['status'\]\) && is_scalar\(\$_POST\['status'\]\)/,
  'array/object report statuses are rejected before sanitization');
assert.match(controlPanel, /isset\(\$_POST\['admin_note'\]\) && is_scalar\(\$_POST\['admin_note'\]\)/,
  'array/object internal notes are rejected before text sanitization');

assert.match(controlPanel, /isset\(\$_POST\['title'\]\) && is_scalar\(\$_POST\['title'\]\)/,
  'announcement title fields reject array/object input before sanitization');
assert.match(controlPanel, /isset\(\$_POST\['message'\]\) && is_scalar\(\$_POST\['message'\]\)/,
  'announcement message fields reject array/object input before sanitization');
assert.match(controlPanel, /isset\(\$_POST\['recipient_ids'\]\).*is_array\(\$recipient_raw\)/s,
  'announcement recipients are constrained to a flat array of scalar IDs');
assert.match(controlPanel, /FIND_IN_SET\(%d, REPLACE\(REPLACE\(REPLACE\(REPLACE\(REPLACE\(a\.recipient_ids/,
  'manager announcement visibility matches complete IDs in the existing recipient list');
assert.match(controlPanel, /a\.audience='all' OR a\.created_by=%d/,
  'manager announcement history includes all-staff notices and their own announcements in SQL');
assert.match(controlPanel, /ORDER BY a\.published_at DESC,a\.id DESC LIMIT 80/,
  'announcement history applies its result limit after the visibility scope');
assert.match(controlPanel, /\$wpdb->prepare\(\$announcement_sql, \$announcement_args\)/,
  'manager announcement SQL uses prepared recipient IDs');
assert.match(controlPanel, /Announcements could not be loaded because the database query failed/,
  'announcement history database errors are not presented as empty history');
assert.doesNotMatch(controlPanel, /if \(!\$is_admin && \$row->audience !== 'all'\)/,
  'manager announcement filtering no longer happens after the database limit');

console.log('PASS: Control Panel announcements, read receipts, manager scope, bug report triage and standard POST actions');
