import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-phase2.php'), 'utf8');

function body(name) {
  const marker = 'function ' + name + '(';
  const start = source.indexOf(marker);
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf('\nfunction ', start + marker.length);
  return source.slice(start, next < 0 ? source.length : next);
}

function transactionChecks(fn, label) {
  assert.ok(fn.includes("$wpdb->query('START TRANSACTION') === false"), label + ' checks transaction-start failure');
  assert.ok(fn.includes("$wpdb->query('COMMIT')"), label + ' uses an explicit commit');
  assert.ok(fn.includes('$commit_result === false'), label + ' handles ambiguous commit failure');
  assert.ok(fn.includes("$wpdb->query('ROLLBACK')"), label + ' rolls back an unconfirmed transaction');
}

const merge = body('hck_phase2_merge_tickets');
transactionChecks(merge, 'Ticket merge');
assert.ok(merge.includes('FOR UPDATE'), 'merge locks both ticket rows');
assert.ok(merge.includes('hck_phase2_tables_are_transactional') && merge.includes('hck_ticket_attachments') && merge.includes('hck_ticket_reopen_requests') && merge.includes('hck_guest_access_tokens'), 'merge checks InnoDB on ticket, transcript, attachment, guest-token, reopen and audit tables before starting the transaction');
const guestTokenLock = merge.indexOf('SELECT id FROM {$guest_tokens_table} WHERE ticket_id=%d AND used_at IS NULL ORDER BY id FOR UPDATE');
const ticketRowLock = merge.indexOf('SELECT id,merged_into,user_id,customer_id,customer_email FROM {$t}hck_tickets WHERE id IN (%d,%d) ORDER BY id FOR UPDATE');
assert.ok(guestTokenLock >= 0 && ticketRowLock > guestTokenLock, 'merge locks unused guest tokens before ticket rows, matching the guest-claim lock order');
assert.ok(merge.includes('UPDATE {$guest_tokens_table} SET used_at=%s WHERE ticket_id=%d AND used_at IS NULL'), 'merge revokes unused one-time links for the source ticket');
assert.ok(merge.includes('$verify_guest_token_error') && merge.includes('$persisted_guest_token_count !== count($source_guest_token_ids)'), 'ambiguous merge commits verify that every source guest token was revoked');
assert.ok(!merge.includes('hck_guest_sessions'), 'merge deliberately preserves existing guest sessions so the original ticket remains available as read-only history');
assert.ok(merge.includes('$source_log_id') && merge.includes('$target_log_id') && merge.includes('$persisted_source_log') && merge.includes('$persisted_target_log'), 'ambiguous merge commits verify both source and destination audit rows');
assert.ok(merge.includes('ticket_changed'), 'merge rechecks ticket ownership while locked');
assert.match(merge, /hck_get_ticket_user_id\(\$source\)\s*<=\s*0/,
  'merge treats legacy customer_id ownership as an account owner rather than an unverified guest');

assert.ok(
  merge.includes('message_read_failed') &&
  merge.includes('attachment_read_failed') &&
  merge.includes('log_read_failed'),
  'merge distinguishes read errors from empty history'
);
assert.ok(
  merge.includes('merge_commit_unconfirmed') &&
  merge.includes('$verify_target_error') &&
  merge.includes('$verify_message_error'),
  'merge verifies durable markers after an ambiguous commit'
);
assert.ok(
  merge.indexOf("$wpdb->query('COMMIT')") < merge.indexOf("hck_cf_live_enqueue_record('hck_ticket'"),
  'merge mirrors only after commit confirmation'
);

const request = body('hck_ajax_phase2_request_reopen');
transactionChecks(request, 'Customer reopen request');
assert.ok(request.includes('FOR UPDATE'), 'customer request locks its ticket row');
assert.ok(request.includes('LIMIT 1 FOR UPDATE'), 'customer request serializes pending-request checks');
assert.ok(request.includes('Ticket access denied.'), 'customer or guest ownership is rechecked after locking');
assert.ok(
  request.includes('$request_id') && request.includes('reopen request was saved'),
  'customer request verifies persistence after an ambiguous commit'
);
assert.ok(
  request.indexOf("$wpdb->insert($logs_table") < request.indexOf("$wpdb->query('COMMIT')"),
  'customer request audit is committed in the same transaction as the pending request'
);
assert.ok(
  request.indexOf('hck_phase2_notify_reopen_request($ticket,$request_id,true)') < request.indexOf("$wpdb->query('COMMIT')"),
  'customer request notification intent commits atomically with the request and audit row'
);
assert.ok(
  request.indexOf("$wpdb->query('COMMIT')") < request.indexOf("hck_cf_live_enqueue_record('hck_log'"),
  'customer request audit mirror is queued after commit confirmation'
);
assert.ok(request.includes('mb_strlen($reason)>3000'), 'customer request reason has a size limit');

const review = body('hck_ajax_phase2_review_reopen');
transactionChecks(review, 'Agent reopen review');
assert.ok(review.includes('FOR UPDATE'), 'agent review locks the ticket and pending request');
assert.ok(
  review.includes('$current_assigned_agent !== $reopen_agent_id'),
  'agent review blocks assignment changes during capacity reservation'
);
assert.ok(
  review.includes('hck_get_agent_ticket_workload_count') &&
  review.includes('hck_get_agent_ticket_capacity'),
  'agent review checks HCK-only capacity under lock'
);
assert.ok(
  review.includes('$request_confirmed') && review.includes('$ticket_confirmed'),
  'agent review verifies durable request, ticket and message state after ambiguous commit'
);
assert.ok(
  review.indexOf("$wpdb->query('COMMIT')") < review.indexOf("hck_cf_live_enqueue_record('hck_ticket'"),
  'agent review queues mirrors after commit confirmation'
);
assert.ok(
  review.includes('$log_insert') &&
  review.includes('$reopen_log_id') &&
  !review.includes('hck_add_log('),
  'agent audit log is written transactionally and mirrored after commit'
);


assert.ok(request.includes('hck_get_ticket_user_id($ticket)!==$requester_id'),
  'reopen request ownership uses the canonical account owner helper, including legacy customer_id rows');
assert.ok(request.includes('hck_guest_session_ticket_id($ticket_id)===$ticket_id'),
  'guest reopen requests require the live ticket-scoped guest session');
assert.ok(request.indexOf('FOR UPDATE') < request.lastIndexOf('hck_get_ticket_user_id($ticket)'),
  'reopen requests revalidate customer ownership after locking the ticket row');

console.log('PASS: HCK merge and reopen workflows fail closed on transaction/query errors and verify ambiguous commits');
