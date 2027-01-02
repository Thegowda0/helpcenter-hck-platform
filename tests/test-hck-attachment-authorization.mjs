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

const guestSessionStart = core.indexOf('function hck_guest_session_ticket_id(');
const guestSessionEnd = core.indexOf('\n}', guestSessionStart);
assert.ok(guestSessionStart >= 0 && guestSessionEnd > guestSessionStart, 'shared guest-session validator exists');
const guestSession = core.slice(guestSessionStart, guestSessionEnd + 2);
assert.match(guestSession, /SELECT ticket_id,email FROM .*hck_guest_sessions/, 'guest-session authorization loads both the ticket scope and the verified session email');
assert.match(guestSession, /hck_get_ticket\(\$ticket_id\)/, 'guest-session authorization reloads the current parent ticket');
assert.match(guestSession, /hck_get_ticket_user_id\(\$ticket\)\s*>\s*0/, 'an old guest cookie stops authorizing access after the ticket becomes account-owned');
assert.match(guestSession, /hck_revoke_guest_session_credential\(\$session_token_hash\)/,
  'a guest cookie is one-way revoked when the ticket is claimed, deleted or its customer email changes');
assert.match(core, /function hck_revoke_guest_session_credential\(\$token_hash\)[\s\S]*\$wpdb->delete\(\$table,array\('token_hash'=>\$token_hash\)/,
  'stale guest-session revocation deletes only the exact bearer-token row');
assert.match(guestSession, /if \(!empty\(\$wpdb->last_error\)\) return 0;[\s\S]*hck_revoke_guest_session_credential/,
  'temporary ticket read errors deny access without destroying an otherwise valid session');
assert.match(guestSession, /strtolower\(sanitize_email\(\(string\)\(\$row->email \?\? ''\)\)\)[\s\S]*strtolower\(sanitize_email\(\(string\)\(\$ticket->customer_email \?\? ''\)\)\)[\s\S]*hash_equals\(\$ticket_email, \$session_email\)/,
  'guest-session authorization requires the current ticket email to match the email verified for that session');
assert.match(guestSession, /!empty\(\$wpdb->last_error\)[\s\S]*return 0/, 'session lookup and ticket lookup failures both fail closed');
assert.doesNotMatch(guestSession, /if\s*\([^)]*merged_into/, 'guest read access to a merged source ticket remains available as historical context');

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
assert.match(staffRead, /user_can\(\$user_id,'hck_view_tickets'\)/, 'an explicit HCK read-only grant makes the account an HCK staff reader');
assert.doesNotMatch(staffRead, /hc_agent_portal_access/, 'HelpCenter portal membership does not suppress an explicit HCK read-only grant');
assert.match(handler, /hck_user_can_view_staff_ticket\(\$ticket,\$user_id\)/, 'read-only staff can download attachments only on tickets they are allowed to view');
assert.match(handler, /hck_user_can_access_ticket\(\$ticket,\s*\$user_id\)/, 'staff attachment access remains scoped to the current ticket policy');
assert.match(handler, /\$latest_is_staff\s*=\s*\$user_id\s*>\s*0[\s\S]*?hck_user_can_view_staff_ticket\(\$latest_ticket,\$user_id\)/,
  'the ticket-specific staff grant is checked again after storage I/O');
assert.equal(
  (handler.match(/(?:latest_)?message_id === 0[\s\S]{0,180}uploaded_by !== \$user_id/g) || []).length,
  4,
  'uncommitted staged files are restricted to their uploader for staff and customers before and after storage I/O'
);
assert.match(handler, /if \(\$allowed && \$message_id === 0 && \(int\)\$att->uploaded_by !== \$user_id\)/,
  'staff with parent-ticket visibility cannot fetch another user\'s unlinked staged attachment');
assert.match(handler, /if \(\$still_allowed && \$latest_message_id === 0 && \(int\)\$latest_att->uploaded_by !== \$user_id\)/,
  'staff uploader ownership is rechecked after storage I/O');
const accessDeniedPosition = handler.indexOf("hck_file_error(403, 'You do not have access to this file')");
const objectLockPosition = handler.indexOf('hck_acquire_attachment_storage_operation_lock($hck_storage_lock_name)');
assert.ok(accessDeniedPosition >= 0 && objectLockPosition > accessDeniedPosition,
  'shared physical-object lock is acquired only after ticket and uploader authorization succeeds');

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


const customerTemplate = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/customer/ticket-view.php'), 'utf8');
const customerCloseStart = customerTemplate.indexOf("$close_error = '';");
const customerCloseEnd = customerTemplate.indexOf("$messages = hck_get_messages($ticket_id, false);", customerCloseStart);
assert.ok(customerCloseStart >= 0 && customerCloseEnd > customerCloseStart, 'customer close flow exists before transcript rendering');
const customerClose = customerTemplate.slice(customerCloseStart, customerCloseEnd);
assert.match(customerClose, /SELECT \* FROM \{\$tickets_table\} WHERE id=%d FOR UPDATE/,
  'customer close locks and reloads the authoritative ticket row');
assert.match(customerClose, /!empty\(\$locked_ticket->merged_into\)/,
  'customer close rejects merged source tickets even on a direct POST');
assert.match(customerClose, /array\('closed','resolved','converted','archived'\)/,
  'customer close rejects terminal or converted ticket states');
assert.match(customerClose, /\(merged_into IS NULL OR merged_into=0\)/,
  'the customer close compare-and-set excludes a ticket merged during the request');
assert.match(customerClose, /\$wpdb->insert\(\$messages_table/,
  'customer close records its system transcript event in the same transaction');
assert.match(customerClose, /\$wpdb->insert\(\$logs_table/,
  'customer close records its audit event in the same transaction');
assert.match(customerTemplate, /\$can_close = empty\(\$ticket->merged_into\) && !in_array/,
  'customer close controls are hidden for merged, converted and terminal tickets');
assert.match(customerTemplate, /hck_get_messages\(\$ticket_id, false\)/,
  'customer transcript query excludes internal notes at the database layer');

const liveSupport = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-live-support.php'), 'utf8');
const stagedContext = liveSupport.slice(
  liveSupport.indexOf('private static function staged_upload_context($apply_timeout = true)'),
  liveSupport.indexOf('/** Persistent staging registry', liveSupport.indexOf('private static function staged_upload_context($apply_timeout = true)'))
);
const legacyUploadStart = liveSupport.indexOf('public static function upload_attachment()');
assert.ok(legacyUploadStart >= 0, 'legacy HelpCenter attachment endpoint exists');
const legacyUpload = liveSupport.slice(legacyUploadStart, legacyUploadStart + 2400);
assert.match(stagedContext, /user_has_helpcenter_access[\s\S]*?agent_is_forced_logged_out/,
  'HelpCenter staged uploads reject a durable forced-logout marker before accepting the Agent Desk nonce');
assert.match(legacyUpload, /user_has_helpcenter_access[\s\S]*?agent_is_forced_logged_out/,
  'legacy HelpCenter uploads apply the same current eligibility and forced-logout checks');

console.log('PASS: HCK attachment downloads enforce ticket assignment, uploader ownership and read-only staff visibility');
