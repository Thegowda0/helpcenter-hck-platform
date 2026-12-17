import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-files.php'), 'utf8');
const core = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-core.php'), 'utf8');
const ajax = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-ajax.php'), 'utf8');
const loader = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-loader.php'), 'utf8');
const start = source.indexOf('function hck_serve_attachment(');
const end = source.indexOf('\n}', start);
assert.ok(start >= 0 && end > start, 'protected attachment download handler exists');
const handler = source.slice(start, end + 2);

assert.match(handler, /hck_user_can_view_staff_ticket\(\$ticket,\$user_id\)/, 'staff access is ticket-specific rather than granted by account role alone');
assert.match(handler, /hck_user_can_access_ticket\(\$ticket,\s*\$user_id\)/, 'staff access is scoped through the ticket access policy');
assert.doesNotMatch(handler, /if\s*\(\$user_id\s*>\s*0\s*&&\s*hck_is_agent\(\)\)\s*\{\s*\$allowed\s*=\s*true/, 'agent role alone never grants access to every attachment');
assert.match(handler, /\(int\)\s*\$att->uploaded_by\s*===\s*\$user_id/, 'unattached uploads are restricted to their uploader');
assert.match(handler, /\$message &&[\s\S]*?\(\$is_staff \|\| \(int\) \$message->is_internal === 0\)/, 'linked file must belong to the ticket and customers cannot read internal-note files');

const staffRead = core.slice(
  core.indexOf('function hck_user_can_view_staff_tickets('),
  core.indexOf('function hck_user_can_access_ticket(', core.indexOf('function hck_user_can_view_staff_tickets('))
);
assert.match(staffRead, /hck_user_is_agent\(\$user_id\)/, 'staff readers include current agents');
assert.match(staffRead, /hck_is_supervisor_user\(\$user_id\)/, 'staff readers include support supervisors');
assert.match(staffRead, /user_can\(\$user_id,'hck_view_tickets'\) && !user_can\(\$user_id,'hc_agent_portal_access'\)/, 'only explicitly browse-only staff, not ordinary HelpCenter agents, are classified as HCK staff readers');
assert.match(handler, /hck_user_can_view_staff_ticket\(\$ticket,\$user_id\)/, 'read-only staff can download attachments only on tickets they are allowed to view');
assert.match(handler, /hck_user_can_access_ticket\(\$ticket,\s*\$user_id\)/, 'staff attachment access remains scoped to the current ticket policy');
assert.match(handler, /\$latest_is_staff\s*=\s*\$user_id\s*>\s*0[\s\S]*?hck_user_can_view_staff_ticket\(\$latest_ticket,\$user_id\)/,
  'the ticket-specific staff grant is checked again after storage I/O');
assert.equal(
  (handler.match(/(?:latest_)?message_id === 0[\s\S]{0,180}uploaded_by !== \$user_id/g) || []).length,
  2,
  'uncommitted staged files are restricted to their uploader both before and after storage I/O'
);

const pollStart = ajax.indexOf('function hck_ajax_poll_new_messages()');
const pollEnd = ajax.indexOf('/**\n * Publish a public HCK message', pollStart);
const poll = ajax.slice(pollStart, pollEnd);
assert.match(poll, /hck_user_can_view_staff_ticket\(\$ticket,\$uid\)/, 'read-only staff can poll only tickets they are allowed to view');
assert.match(poll, /if \(!\$is_staff && !empty\(\$row->is_internal\)\) continue;/, 'customer polling still excludes internal notes');
const olderStart = ajax.indexOf('function hck_ajax_load_older_messages()');
const olderEnd = ajax.indexOf('// =============================================\n// SEND REPLY', olderStart);
const older = ajax.slice(olderStart, olderEnd);
assert.match(older, /hck_user_can_view_staff_ticket\(\$ticket,\$viewer_id\)/, 'read-only staff can load older pages only for tickets they are allowed to view');

const handlerStart = core.indexOf('function hck_user_can_handle_ticket(');
const handlerEnd = core.indexOf('\n}', handlerStart);
const canHandle = core.slice(handlerStart, handlerEnd + 2);
assert.doesNotMatch(canHandle, /hck_user_can_view_staff_tickets/, 'read-only visibility never grants reply or handling permission');
assert.match(loader, /if \(\$page === 'admin-view'\)[\s\S]{0,220}hck_user_can_view_staff_ticket\(/,
  'admin ticket detail requires ticket-specific staff visibility even when a support user also owns the ticket as a customer');
assert.match(loader, /in_array\(\$page, array\('admin-team','admin-csat','admin-hub','admin-tickets','admin-customers'\), true\) && !hck_is_supervisor_user\(\)/,
  'browse-only staff do not gain queue, dashboard, customer, team or supervisor pages');

console.log('PASS: HCK attachment downloads enforce ticket assignment, uploader ownership and read-only staff visibility');
