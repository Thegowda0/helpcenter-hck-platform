import assert from 'node:assert/strict';
import fs from 'node:fs';

const realtime = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-realtime.php', 'utf8');
const live = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-live-support.php', 'utf8');
const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');

function method(source, signature, nextSignature) {
  const start = source.indexOf(signature);
  const end = source.indexOf(nextSignature, start);
  assert.ok(start >= 0 && end > start, signature + ' is present and bounded');
  return source.slice(start, end);
}

const readiness = method(realtime, 'public static function outbox_storage_ready()', 'public static function encrypt_key(');
assert.match(readiness, /self::install_outbox\(\)/, 'realtime table installation is attempted before readiness checks');
assert.match(readiness, /SHOW TABLES LIKE %s[\s\S]*SHOW TABLE STATUS WHERE Name = %s[\s\S]*Engine[\s\S]*innodb/i,
  'transactional realtime requires a present InnoDB outbox table');

const claim = method(live, 'public static function claim_queued_ticket(', 'private static function auto_assign_waiting_tickets(');
const claimQueue = claim.indexOf("HC_Realtime::enqueue_ticket_event($ticket_id, 'ticket.assigned'");
const claimedQueue = claim.indexOf("HC_Realtime::enqueue_ticket_event($ticket_id, 'ticket.claimed', 0)");
const claimCommit = claim.indexOf("$wpdb->query('COMMIT')");
const claimSchedule = claim.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(claim.indexOf('HC_Realtime::outbox_storage_ready()') < claim.indexOf("START TRANSACTION"),
  'manual and automatic queue claims verify the outbox before starting their transaction');
assert.ok(claimQueue > claim.indexOf('$cursor_updated') && claimedQueue > claimQueue && claimCommit > claimedQueue,
  'ticket.assigned and the manual-claim compatibility event are persisted after the audit message and before commit');
assert.ok(claimSchedule > claimCommit, 'claim realtime delivery starts only after the assignment transaction commits');
assert.doesNotMatch(claim, /publish_ticket_event\(\$ticket_id, 'ticket\.assigned'/,
  'queue claim does not create a separate post-commit assignment event');

const lifecycle = method(live, 'private static function persist_ticket_lifecycle_transition(', 'private static function acquire_helpcenter_admission_lock(');
assert.match(lifecycle, /\$realtime_event = ''/, 'lifecycle helper accepts an optional event name without changing unrelated callers');
assert.ok(lifecycle.indexOf('HC_Realtime::outbox_storage_ready()') < lifecycle.indexOf("START TRANSACTION"),
  'lifecycle transitions verify transactional outbox readiness before starting');
const lifecycleQueue = lifecycle.indexOf('HC_Realtime::enqueue_ticket_event($ticket_id,$realtime_event,(int)$message_id)');
const lifecycleCommit = lifecycle.indexOf("$wpdb->query('COMMIT')");
const lifecycleSchedule = lifecycle.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(lifecycleQueue > lifecycle.indexOf('$cursor_updated') && lifecycleCommit > lifecycleQueue && lifecycleSchedule > lifecycleCommit,
  'lifecycle events are inserted after transcript cursor update and before commit, then delivered after commit');
assert.match(lifecycle, /if\(\$realtime_event!==''&&!HC_Realtime::enqueue_ticket_event[\s\S]*ROLLBACK[\s\S]*hc_lifecycle_realtime_queue_failed/,
  'failure to queue a lifecycle event rolls back the ticket and transcript changes');

for (const [signature, event, next] of [
  ['public static function transfer_ticket()', 'ticket.transferred', 'public static function admin_send()'],
  ['public static function archive_ticket()', 'ticket.archived', 'public static function restore_ticket()'],
  ['public static function restore_ticket()', 'ticket.restored', 'private static function persist_ticket_lifecycle_transition('],
  ['public static function close_ticket()', 'ticket.closed', 'private static function attachment_storage_dir('],
]) {
  const fn = method(live, signature, next);
  assert.ok(fn.includes("'" + event + "'"), signature + ' delegates its event to the transactional lifecycle writer');
  assert.doesNotMatch(fn, /publish_ticket_event\([^;]*'ticket\.(?:transferred|archived|restored|closed)'/,
    signature + ' does not perform an unchecked post-commit event publish');
}

const portalClaim = method(portal, 'public static function claim() {', 'private static function send_json_success_fast(');
const portalClaimQueue = portalClaim.indexOf("HC_Realtime::enqueue_ticket_event($id,'ticket.claimed'");
const portalClaimCommit = portalClaim.indexOf("$wpdb->query('COMMIT')");
const portalClaimSchedule = portalClaim.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(portalClaim.indexOf('HC_Realtime::outbox_storage_ready()') < portalClaim.indexOf("START TRANSACTION"),
  'closed-ticket Agent Desk reopen verifies outbox readiness');
assert.ok(portalClaimQueue > portalClaim.indexOf('$cursor_updated') && portalClaimCommit > portalClaimQueue
  && portalClaimSchedule > portalClaimCommit,
  'Agent Desk reopen queues ticket.claimed before commit and starts delivery after commit');

const portalClose = method(portal, 'public static function close() {', 'public static function presence()');
const portalCloseQueue = portalClose.indexOf("HC_Realtime::enqueue_ticket_event($id,'ticket.closed'");
const portalCloseCommit = portalClose.indexOf("$wpdb->query('COMMIT')");
const portalCloseSchedule = portalClose.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(portalClose.indexOf('HC_Realtime::outbox_storage_ready()') < portalClose.indexOf("START TRANSACTION"),
  'Agent Desk close verifies outbox readiness');
assert.ok(portalCloseQueue > portalClose.indexOf('$message_updated') && portalCloseCommit > portalCloseQueue
  && portalCloseSchedule > portalCloseCommit,
  'Agent Desk close queues ticket.closed before commit and starts delivery after commit');

const portalTransfer = method(portal, 'public static function transfer() {', 'public static function generate_ticket_title_job(');
const portalTransferEvent = portalTransfer.indexOf("HC_Realtime::enqueue_ticket_event($id,'ticket.transferred'");
const portalTransferCommit = portalTransfer.indexOf("$wpdb->query('COMMIT')");
assert.ok(portalTransfer.indexOf('HC_Realtime::outbox_storage_ready()') < portalTransfer.indexOf("START TRANSACTION"),
  'Agent Desk transfer verifies outbox readiness');
assert.ok(portalTransferEvent > portalTransfer.indexOf('$cursor_updated') && portalTransferCommit > portalTransferEvent,
  'Agent Desk transfer persists both message.created and ticket.transferred before commit');

console.log('PASS: HelpCenter queue claim, lifecycle changes and Agent Desk reopen/close/transfer persist realtime intents transactionally.');
