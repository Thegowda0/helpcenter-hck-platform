import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');

assert.match(shell, /HC_Control_Panel::render_overview\(\)/,
  'the canonical Overview route delegates to the complete server-rendered dashboard');
assert.match(controlPanel, /public static function render_overview\(\)/,
  'the shared Control Panel contains the Overview renderer');
assert.match(controlPanel, /HC_Agent_Portal::get_agent_directory_data\(\$scope\)/,
  'overview workload and presence use the existing staff directory aggregation');
assert.match(portal, /public static function get_agent_directory_data\(\$allowed_agent_ids = null\)/,
  'overview reuses the established agent directory data service');
assert.match(controlPanel, /helpcenter_active/,
  'HelpCenter active conversation workload is represented independently');
assert.match(controlPanel, /hck_active/,
  'HCK active ticket workload is represented independently');
assert.match(controlPanel, /helpcenter_workload_available/,
  'unknown HelpCenter workload is not silently converted into a real zero');
assert.match(controlPanel, /hck_workload_available/,
  'unknown HCK workload is not silently converted into a real zero');
assert.match(controlPanel, /excluded_hc|excluded_helpcenter/,
  'the dashboard reports HelpCenter queue exclusion separately');
assert.match(controlPanel, /excluded_hck/,
  'the dashboard reports HCK queue exclusion separately');
assert.match(controlPanel, /hc_agent_bug_reports/,
  'overview reads its open-report metric from the existing report table');
assert.match(controlPanel, /hc_agent_announcements/,
  'overview reads announcements from the existing announcement feed');
assert.match(controlPanel, /hc_agent_announcement_reads/,
  'overview computes unread state from existing read receipts');
assert.match(controlPanel, /self::agent_directory_scope\(\)/,
  'manager dashboards are scoped using the same direct-report access rule');
assert.match(controlPanel, /\$team_ids\[\] = get_current_user_id\(\)/,
  'manager dashboard report counts include their own reports and their direct-report agents');

assert.match(controlPanel, /\/control-panel\/agent-directory\//,
  'overview quick links use canonical Agent Directory paths');
assert.match(controlPanel, /\/control-panel\/teams-and-management\/managers\//,
  'overview quick links use canonical team management paths');
assert.match(controlPanel, /\/control-panel\/settings\/general\//,
  'administrator settings quick links use a standard nested URL');
assert.doesNotMatch(shell, /Build sequence|Connected in the directory phase|Workspace shell ready/,
  'the old shell-only Overview cards and phase messaging are removed');
assert.doesNotMatch(shell, /Functionality scheduled for Phase 9/,
  'Overview does not display a placeholder phase notice');
assert.match(shell, /\.hcp-cp-overview-workload[\s\S]*?@media\(max-width:640px\)/,
  'the operational dashboard has responsive mobile layout rules');

assert.match(controlPanel, /FIND_IN_SET\(%d, REPLACE\(REPLACE\(REPLACE\(REPLACE\(REPLACE\(a\.recipient_ids/,
  'overview announcement audience matching uses complete IDs from the existing recipient list');
assert.match(controlPanel, /\$announcement_visibility = array\("a\.audience='all'", 'a\.created_by=%d'\)/,
  'Overview announcement visibility begins with all-staff notices and notices authored by this user');
assert.match(controlPanel, /\$announcement_recipient_scope = array_values\(array_unique\(array_filter\(array_merge\(/,
  'Overview announcement visibility uses the current manager team and current user');
assert.match(controlPanel, /NOT EXISTS \(SELECT 1 FROM \{\$reads_table\} r WHERE r\.announcement_id=a\.id AND r\.user_id=%d\)/,
  'Overview unread announcement count includes all visible unread records, not only the recent sample');
assert.match(controlPanel, /ORDER BY a\.published_at DESC,a\.id DESC LIMIT 5/,
  'Overview fetches only the five most recent visible announcements');
assert.doesNotMatch(controlPanel, /ORDER BY a\.published_at DESC LIMIT 60/,
  'Overview no longer fetches a global 60-row announcement sample before manager filtering');
assert.match(controlPanel, /Announcement information is currently unavailable/,
  'Overview distinguishes unavailable announcement data from an empty feed');
assert.match(controlPanel, /\$wpdb->prepare\(\$unread_sql, \$unread_args\)/,
  'Overview unread metrics use prepared audience-scope arguments');

assert.match(controlPanel, /\$unread_error = \(string\) \$wpdb->last_error/,
  'Overview retains unread-count query errors before running the recent-announcements query');
assert.match(controlPanel, /\$recent_error = \(string\) \$wpdb->last_error/,
  'Overview retains recent-announcement query errors independently');
assert.match(controlPanel, /\$unread_error === '' && \$recent_error === ''/,
  'Overview marks announcement data available only when both queries succeeded');

console.log('PASS: Control Panel Overview live metrics, manager scope, separate products and responsive dashboard');
