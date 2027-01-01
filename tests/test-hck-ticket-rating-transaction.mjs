import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const ajax = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-ajax.php'), 'utf8');
const start = ajax.indexOf('function hck_ajax_rate_ticket()');
const end = ajax.indexOf('\n\n// =============================================\n// ADMIN - CHANGE STATUS', start);
assert.ok(start >= 0 && end > start, 'customer rating handler exists');
const handler = ajax.slice(start, end);

assert.ok(handler.includes('SHOW TABLE STATUS WHERE Name = %s') && handler.includes("!== 'innodb'"),
  'rating, ticket, audit and optional reopen-request tables must use InnoDB');
assert.ok(handler.includes("$wpdb->query('START TRANSACTION') === false"),
  'rating handler checks transaction start');
assert.ok(handler.includes('FOR UPDATE'), 'rating handler serializes submissions on the ticket row');
assert.ok(handler.includes('hck_get_ticket_user_id($locked_ticket) !== $user_id'),
  'customer ownership is rechecked after acquiring the row lock');
assert.ok(handler.includes("!empty($locked_ticket->rated_at)"),
  'duplicate rating state is rechecked while the ticket row is locked');
assert.ok(handler.includes("SELECT id FROM {$reopen_table} WHERE ticket_id = %d AND status = 'pending' LIMIT 1 FOR UPDATE"),
  'pending reopen requests are checked inside the transaction');
assert.ok(handler.includes("'rated_at' => $locked_ticket->rated_at"),
  'ticket rating update uses a compare-and-set guard for the prior rating state');

const txStart = handler.indexOf("$wpdb->query('START TRANSACTION')");
const rowLock = handler.indexOf('FOR UPDATE');
const ratingInsert = handler.indexOf('$wpdb->insert($ratings_table');
const reopenInsert = handler.indexOf('$wpdb->insert($reopen_table');
const ticketUpdate = handler.indexOf('$wpdb->update(');
const auditInsert = handler.indexOf('$wpdb->insert($logs_table');
const commit = handler.indexOf("$wpdb->query('COMMIT')");
assert.ok(txStart < rowLock && rowLock < ratingInsert && ratingInsert < ticketUpdate && ticketUpdate < auditInsert && auditInsert < commit,
  'rating, ticket mutation and audit write are one transaction');
assert.ok(reopenInsert > ratingInsert && reopenInsert < ticketUpdate,
  'optional reopen request is inserted before committing ticket feedback');
assert.ok(handler.includes("$wpdb->query('ROLLBACK')"), 'failed writes roll back all customer feedback changes');
assert.ok(handler.includes('$rating_saved !== 1') && handler.includes('$ticket_rating_update !== 1') && handler.includes('$log_saved !== 1'),
  'rating, ticket and audit insert/update failures all fail closed');
assert.ok(handler.includes('$verified_rating') && handler.includes('$verified_log') && handler.includes('$verified_request'),
  'ambiguous commit response checks durable rating, audit and optional reopen markers');

for (const sideEffect of [
  "hck_cf_live_enqueue_record('hck_ticket'",
  "hck_cf_live_enqueue_record('hck_rating'",
  "hck_cf_live_enqueue_record('hck_log'",
  'hck_phase2_notify_reopen_request($locked_ticket)',
  "HCK_HelpCenter_Integration::sync_helpcenter_status($ticket_id, 'closed', $user_id)",
  'hck_request_support_assignment_recovery(2)',
]) {
  assert.ok(handler.indexOf(sideEffect) > commit, sideEffect + ' only happens after commit');
}
assert.ok(handler.includes("wp_send_json_success(array('message' => 'Thank you for the feedback. Your request to reopen this ticket has been sent to our support team for review.'))"),
  'negative feedback retains the existing controlled reopen-request response');
assert.ok(!handler.includes("'status' => 'open'") && !handler.includes("'status' => 'in_progress'"),
  'customer feedback never reopens a ticket without approval');


assert.ok(handler.includes('hck_get_ticket_user_id($ticket) !== $user_id'),
  'rating preflight honors canonical user_id/customer_id ticket ownership');
assert.ok(handler.includes('hck_get_ticket_user_id($locked_ticket) !== $user_id'),
  'rating rechecks canonical user_id/customer_id ticket ownership under the row lock');
assert.ok(handler.indexOf('FOR UPDATE') < handler.indexOf('hck_get_ticket_user_id($locked_ticket)'),
  'rating owner identity is checked again only after the ticket row has been locked');

console.log('PASS: HCK customer rating/reopen transaction, duplicate prevention and post-commit effects');
