import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const phase2 = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');
const core = read('helpcenter-hck-platform/hck-ticket/hck-core.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');
const emails = read('helpcenter-hck-platform/hck-ticket/hck-emails.php');

function body(source, name) {
  const start = source.indexOf(`function ${name}(`);
  assert.ok(start >= 0, `${name} exists`);
  const next = source.indexOf('\nfunction ', start + 10);
  return source.slice(start, next < 0 ? source.length : next);
}

const status = body(ajax, 'hck_ajax_admin_change_status');
assert.ok(
  status.indexOf("!empty($ticket->merged_into)") >= 0
    && status.indexOf("!empty($ticket->merged_into)") < status.indexOf('hck_user_can_handle_ticket($ticket)')
    && status.indexOf("!empty($ticket->merged_into)") < status.indexOf("$wpdb->update("),
  'status mutations reject merged tickets before authorization or writes'
);
assert.match(status, /hck_user_can_handle_ticket\(\$ticket\)/, 'generic status changes remain limited to the assigned handler');
assert.ok(core.includes("if (!$user_id || in_array((string)($ticket->status??''),array('resolved','closed'),true)) return false;"),
  'generic ticket handling still rejects terminal tickets so reopen approval cannot be bypassed');

const internalNoteAuth = body(ajax, 'hck_internal_note_authorized');
assert.match(internalNoteAuth, /!empty\(\$ticket->merged_into\)/, 'internal-note edit/delete authorization rejects merged tickets');

const customerNote = body(ajax, 'hck_ajax_add_customer_note');
assert.match(customerNote, /!empty\(\$ticket->merged_into\)/, 'customer-level note writes reject merged tickets');
assert.match(customerNote, /hck_is_supervisor_user\(\$uid\)/, 'customer-level note authorization uses the canonical supervisor policy');

const priority = body(ajax, 'hck_ajax_admin_change_priority');
assert.match(priority, /if \(\$updated !== 1\)[\s\S]*wp_send_json_error/, 'priority database failures are returned as errors');
assert.ok(
  priority.indexOf("$wpdb->update(") < priority.indexOf("$wpdb->insert($logs_table")
    && priority.indexOf("$wpdb->insert($logs_table") < priority.indexOf("$wpdb->query('COMMIT')"),
  'priority changes and their audit rows are committed together'
);

const reopen = body(phase2, 'hck_ajax_phase2_review_reopen');
assert.match(reopen, /hck_get_agent_ticket_workload_count\(\$reopen_agent_id,\s*\(int\)\$ticket->id\)/,
  'approved HCK reopen excludes the current ticket from HCK-only workload');
assert.match(reopen, /hck_get_agent_ticket_capacity\(\$reopen_agent_id\)/, 'approved HCK reopen uses the HCK ticket capacity');
assert.doesNotMatch(reopen, /hck_get_agent_combined_workload_count|shared HelpCenter \+ HCK workload/,
  'approved HCK reopen does not consume HelpCenter capacity');
assert.match(reopen, /!hck_phase2_is_supervisor\(\)\s*&&\s*!\$is_assigned_agent/,
  'reopen decisions remain restricted to supervisors or the assigned agent');
assert.match(reopen, /array\('id'=>\$id,'status'=>'pending'\)/,
  'reopen decisions retain the pending-state compare-and-set guard');

const transfer = body(ajax, 'hck_ajax_admin_change_agent');
const assignmentWriter = body(ajax, 'hck_commit_agent_assignment');
assert.match(transfer, /!\$is_supervisor/, 'single-ticket reassignment marks non-supervisor requests for handler authorization');
assert.match(assignmentWriter, /\$require_current_handler\s*&&\s*!hck_user_can_handle_ticket\(\$locked_ticket\)/,
  'ordinary agents can transfer only tickets they currently handle, rechecked under the ticket row lock');
assert.match(assignmentWriter, /!empty\(\$locked_ticket->merged_into\)/, 'ticket transfer rejects merged records under the row lock');

const bulk = body(ajax, 'hck_ajax_bulk_assign_tickets');
assert.match(bulk, /hck_is_supervisor_user\(\)/, 'bulk assignment remains supervisor-only');
assert.match(assignmentWriter, /!empty\(\$locked_ticket->merged_into\)/, 'single and bulk assignment skip merged records under the row lock');


assert.match(core, /function hck_user_is_agent\(\$user_id = 0\)/, 'HCK authorization can evaluate a specific account ID');
assert.match(core, /if \(!hck_user_is_agent\(\$user_id\)\) return false;/,
  'a former assignee must retain a current HCK support capability before handling a ticket');
assert.match(core, /return hck_get_ticket_agent_id\(\$ticket\)===\$user_id;/,
  'a former assignee cannot handle a ticket using a stale assignment ID after HCK support access is revoked');
const ticketAccess = body(core, 'hck_user_can_access_ticket');
const ticketHandler = body(core, 'hck_user_can_handle_ticket');
assert.match(ticketAccess, /if \(hck_is_supervisor_user\(\$user_id\)\) return true;/,
  'support managers and custom supervisors retain team-wide HCK read access');
assert.doesNotMatch(ticketHandler, /hck_is_supervisor_user/,
  'supervisor visibility alone does not grant arbitrary HCK handling permission');
assert.match(ticketHandler, /hck_user_is_agent\(\$user_id\)/,
  'non-admin HCK handling still requires a current support capability');
assert.match(ticketHandler, /hck_get_ticket_agent_id\(\$ticket\)===\$user_id/,
  'non-admin HCK handling still requires current ticket assignment');
assert.match(ticketAccess, /if \(hck_get_ticket_user_id\(\$ticket\)===\$user_id\) return true;/,
  'a user who is the customer owner retains customer access independently of staff permissions');


const staffRead = body(core, 'hck_user_can_view_staff_tickets');
assert.match(staffRead, /hck_is_supervisor_user\(\$user_id\)/, 'staff read helper includes supervisors');
assert.match(staffRead, /user_can\(\$user_id,'hck_view_tickets'\)/, 'staff read helper includes the explicit HCK browse-only grant');
assert.doesNotMatch(staffRead, /hc_agent_portal_access/, 'HelpCenter portal membership does not suppress explicit HCK read-only access');
assert.match(body(core, 'hck_user_can_view_staff_ticket'), /hck_user_can_view_staff_tickets\(\$user_id\)/, 'ticket-specific staff visibility starts with the global staff reader grant');
assert.doesNotMatch(body(core, 'hck_user_can_handle_ticket'), /hck_user_can_view_staff_tickets/,
  'browse-only ticket visibility cannot grant reply/handling permission');

const staffTicketRead = body(core, 'hck_user_can_view_staff_ticket');
assert.match(staffTicketRead, /hck_user_can_view_staff_tickets\(\$user_id\)/, 'ticket-specific internal visibility requires a staff-read grant');
assert.match(staffTicketRead, /hck_get_ticket_agent_id\(\$ticket\)===\$user_id/, 'ordinary agents need the current ticket assignment to read the staff transcript');
assert.doesNotMatch(staffTicketRead, /hck_get_ticket_user_id/, 'customer ownership alone is not a staff-view grant');

const internalNoteAuthorization = body(ajax, 'hck_internal_note_authorized');
assert.match(internalNoteAuthorization, /hck_user_can_view_staff_ticket\(\$ticket,\$uid\)/,
  'private-note edit/delete requires ticket-specific staff visibility, not customer ownership');
assert.doesNotMatch(internalNoteAuthorization, /hck_user_can_access_ticket\(\$ticket\)/,
  'customer ownership alone cannot reopen private-note edit/delete controls');


const customerTickets = read('helpcenter-hck-platform/hck-ticket/customer/my-tickets.php');
const customerDashboard = read('helpcenter-hck-platform/hck-ticket/customer/dashboard.php');
const customerOwnerQuery = body(core, 'hck_get_ticket_customer_owner_where_sql');
assert.match(customerOwnerQuery, /hck_column_exists\(\$tickets_table, 'user_id'\)/,
  'customer owner query detects the canonical user_id column');
assert.match(customerOwnerQuery, /hck_column_exists\(\$tickets_table, 'customer_id'\)/,
  'customer owner query supports the legacy customer_id column');
assert.match(customerOwnerQuery, /user_id=%d OR \(\(user_id IS NULL OR user_id=0\) AND customer_id=%d\)/,
  'legacy customer_id is used only when the canonical user_id is empty');
assert.match(customerOwnerQuery, /if \(\$has_user_id\) return \$wpdb->prepare\('user_id=%d'/,
  'schemas without customer_id continue to use user_id');
assert.match(customerOwnerQuery, /if \(\$has_customer_id\) return \$wpdb->prepare\('customer_id=%d'/,
  'schemas without user_id continue to use customer_id');
assert.match(customerOwnerQuery, /return '1=0'/,
  'unknown ticket ownership schema fails closed instead of widening customer visibility');
assert.match(body(core, 'hck_get_user_stats'), /hck_get_ticket_customer_owner_where_sql\(\$user_id\)/,
  'customer status counts use the same canonical/fallback ownership predicate');
assert.doesNotMatch(body(core, 'hck_get_user_stats'), /\$col\s*=\s*hck_column_exists/,
  'customer status counts do not ignore legacy customer_id rows when user_id exists');
assert.match(customerTickets, /hck_get_ticket_customer_owner_where_sql\(\$user_id\)/,
  'My Tickets list includes legacy rows owned through customer_id when user_id is empty');
assert.doesNotMatch(customerTickets, /\$col\s*=\s*hck_column_exists/,
  'My Tickets does not choose only one available ownership column');
assert.match(customerDashboard, /hck_get_ticket_customer_owner_where_sql\(\$user_id\)/,
  'customer dashboard recent tickets use the same owner predicate');
assert.doesNotMatch(customerDashboard, /\$col\s*=\s*hck_column_exists/,
  'customer dashboard does not silently omit legacy customer_id-owned tickets');
assert.doesNotMatch(customerDashboard, /\$wpdb->prepare\s*\(/,
  'customer dashboard does not call prepare without placeholders after using the prepared owner predicate');


const adminTicketView = read('helpcenter-hck-platform/hck-ticket/admin/ticket-view.php');
const adminCustomerView = read('helpcenter-hck-platform/hck-ticket/admin/customer-view.php');
const historyOwner = body(core, 'hck_get_ticket_customer_history_where_sql');
assert.match(historyOwner, /hck_get_ticket_customer_owner_where_sql\(\$user_id\)/,
  'staff customer history starts from the canonical user/legacy customer owner predicate');
assert.match(historyOwner, /COALESCE\(user_id,0\)=0 AND COALESCE\(customer_id,0\)=0/,
  'email fallback is restricted to HCK tickets with neither account ID linked');
assert.match(historyOwner, /LOWER\(customer_email\)=LOWER\(%s\)/,
  'unlinked guest HCK history is matched by case-insensitive exact email');
assert.match(adminTicketView, /hck_get_ticket_customer_history_where_sql\(\$history_user_id,\$history_email\)/,
  'ticket detail uses the shared canonical owner rule for its customer history panel');
assert.doesNotMatch(adminTicketView, /user_id=%d OR customer_id=%d OR customer_email=%s/,
  'ticket detail cannot mix a different linked account through an email OR clause');
assert.match(adminTicketView, /COALESCE\(user_id,0\)=0 AND LOWER\(visitor_email\)=LOWER\(%s\)/,
  'HelpCenter chat history uses email only for conversations with no linked account');
assert.match(adminCustomerView, /hck_get_ticket_customer_history_where_sql\(\$uid,\$email\)/,
  'Customer 360 uses the same owner precedence as ticket detail');
assert.doesNotMatch(adminCustomerView, /user_id=%d OR customer_id=%d OR \(\(\s*COALESCE/,
  'Customer 360 does not treat a conflicting customer_id as an alternative owner');
assert.match(adminCustomerView, /\$tickets = \$wpdb->get_results\(\$ticket_query\)/,
  'Customer 360 executes the shared already-prepared identity predicate without re-preparing it');


const notesStart = adminCustomerView.indexOf("$notes_table =");
const notesEnd = adminCustomerView.indexOf("$proxy_audit =", notesStart);
const customerNotesSection = adminCustomerView.slice(notesStart, notesEnd);
assert.ok(!adminCustomerView.includes('$identity_args'),
  'Customer 360 summary queries do not reference the removed identity_args variable');
assert.ok(adminCustomerView.includes('$wpdb->get_var("SELECT COUNT(*) FROM {$tickets_table} WHERE {$identity_sql}")'),
  'Customer 360 count uses the already-prepared identity predicate directly');
assert.ok(adminCustomerView.includes('$wpdb->get_results("SELECT status,COUNT(*) AS cnt FROM {$tickets_table} WHERE {$identity_sql} GROUP BY status")'),
  'Customer 360 status counts use the same already-prepared identity predicate');
assert.ok(adminCustomerView.includes('hck_get_ticket_customer_history_where_sql($uid,$email)'),
  'Customer 360 uses the central account-first ownership predicate');
assert.ok(customerNotesSection.includes('WHERE customer_user_id=%d OR (customer_user_id=0 AND LOWER(customer_email)=LOWER(%s))'),
  'registered-customer notes include their own notes plus only unlinked guest notes with the same email');
assert.ok(customerNotesSection.includes('WHERE customer_user_id=0 AND LOWER(customer_email)=LOWER(%s)'),
  'email fallback for guest notes remains limited to notes without a linked customer account');
const customerNoteWriter = body(ajax, 'hck_ajax_add_customer_note');
assert.ok(customerNoteWriter.includes('$customer_uid = hck_get_ticket_user_id($ticket);'),
  'customer notes bind to canonical ticket ownership, including legacy customer_id ownership');
assert.ok(customerNoteWriter.includes("'customer_user_id'=>$customer_uid,'customer_email'=>$email"),
  'new customer notes persist the canonical customer ID with the ticket email');

const createGuestLinkStart = integration.indexOf('public static function create_guest_access_link(');
const createGuestLinkEnd = integration.indexOf('\n    private static function create_guest_claim(', createGuestLinkStart);
const createGuestLink = integration.slice(createGuestLinkStart, createGuestLinkEnd);
assert.ok(createGuestLinkStart >= 0 && createGuestLinkEnd > createGuestLinkStart, 'guest link creation method exists');
assert.match(createGuestLink, /hck_get_ticket_user_id\(\$ticket\)>0/, 'guest OTP links are never created for registered or deleted-account ticket owners, including legacy customer_id rows');
assert.match(createGuestLink, /!empty\(\$ticket->merged_into\)/, 'guest OTP links are never created for merged source tickets');
assert.match(createGuestLink, /strtolower\(sanitize_email\(\(string\)\(\$ticket->customer_email\?\?''\)\)\)!==strtolower\(\$email\)/, 'guest OTP links must target the ticket’s exact stored email address');
assert.match(integration, /if \(!\$locked \|\| hck_get_ticket_user_id\(\$locked\)>0 \|\| !empty\(\$locked->merged_into\)\)/, 'resend access uses canonical user_id/customer_id ownership rather than user_id alone');
assert.match(adminTicketView, /if \(\$can_handle && hck_get_ticket_user_id\(\$ticket\) <= 0 && !empty\(\$ticket->customer_email\)\)/, 'staff resend access control also hides the action for legacy-linked and deleted-account owners');

const emailTagsStart = emails.indexOf('function hck_email_build_tags(');
const emailTagsEnd = emails.indexOf('\n}', emailTagsStart) + 2;
const emailTags = emails.slice(emailTagsStart, emailTagsEnd);
assert.match(emailTags, /\$ticket_url = \(\$ticket_owner_id > 0 && !\$user\) \? '' : hck_customer_url/, 'emails do not expose a customer portal URL when the historical account owner no longer exists');
assert.equal((emails.match(/\$is_guest = hck_get_ticket_user_id\(\$ticket\) <= 0;/g) || []).length, 4, 'new-ticket, reply, resolved and closed notifications classify guests from canonical ticket ownership');
assert.doesNotMatch(emails, /if \(!\$user && class_exists\('HCK_HelpCenter_Integration'\)\)/, 'a missing WordPress account is not mistaken for an unclaimed guest ticket');
assert.match(phase2, /\$target_owner_id <= 0 && class_exists\('HCK_HelpCenter_Integration'\)/, 'merge notification creates a new guest link only for genuinely guest-owned destination tickets');
assert.match(phase2, /\$ticket_owner_id <= 0 && class_exists\('HCK_HelpCenter_Integration'\)/, 'reopen notification creates a guest link only for genuinely guest-owned tickets');

console.log('PASS: HCK ownership, guest-token lifecycle, merged-ticket immutability, read-only access and independent reopen capacity');
