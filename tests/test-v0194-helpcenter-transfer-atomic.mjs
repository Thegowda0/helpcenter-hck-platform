import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const start = portal.indexOf('public static function transfer() {');
const end = portal.indexOf('public static function generate_ticket_title_job(', start);
assert.ok(start >= 0 && end > start, 'Agent Desk transfer handler exists');
const transfer = portal.slice(start, end);

const lockCheck = transfer.indexOf("!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')");
const lockAcquire = transfer.indexOf('hck_acquire_agent_capacity_lock($target_id,3)');
const transaction = transfer.indexOf("START TRANSACTION");
assert.ok(lockCheck >= 0 && lockAcquire > lockCheck && transaction > lockAcquire,
  'actionable transfer fails closed without the shared lock and acquires it before starting the transaction');

const rowLock = transfer.indexOf('SELECT * FROM {$t} WHERE id=%d FOR UPDATE');
const availabilityRecheck = transfer.indexOf('$locked_presence=', rowLock);
const capacityCheck = transfer.indexOf('hck_get_agent_helpcenter_workload_count($target_id,$id)', availabilityRecheck);
const assignmentUpdate = transfer.indexOf('UPDATE {$t} SET assigned_agent_id=', capacityCheck);
assert.ok(rowLock >= 0 && availabilityRecheck > rowLock && capacityCheck > availabilityRecheck && assignmentUpdate > capacityCheck,
  'ticket ownership, target availability and HelpCenter-only capacity are rechecked while the ticket and agent capacity are protected');

assert.match(transfer, /accepted_at=IF\(%d=1,%s,NULL\)/,
  'unassigning a ticket clears the previous agent acceptance timestamp');
const messageInsert = transfer.indexOf('HC_Live_Support::insert_message(');
const cursorUpdate = transfer.indexOf('UPDATE {$t} SET last_message_id=GREATEST(last_message_id,%d)', messageInsert);
const messageEvent = transfer.indexOf("enqueue_ticket_event($id,'message.created'", cursorUpdate);
const transferEvent = transfer.indexOf("enqueue_ticket_event($id,'ticket.transferred'", messageEvent);
const commit = transfer.indexOf("$wpdb->query('COMMIT')", transferEvent);
assert.ok(assignmentUpdate >= 0 && messageInsert > assignmentUpdate && cursorUpdate > messageInsert
  && messageEvent > cursorUpdate && transferEvent > messageEvent && commit > transferEvent,
  'ownership, the system audit message, message cursor and both realtime events commit as one transaction');
assert.match(transfer.slice(messageInsert, cursorUpdate), /'not_required',false,false\s*\)/,
  'audit message insertion joins the caller transaction instead of starting a second one');
assert.match(transfer, /if\(!\$transfer_message_id\)[\s\S]*ROLLBACK[\s\S]*No reassignment was committed/,
  'audit insertion failure rolls back the ownership change');
assert.match(transfer, /if\(\$cursor_updated===false \|\| \$cursor_updated===0\)[\s\S]*ROLLBACK/,
  'ticket cursor failure rolls back the transfer');
assert.match(transfer, /if\(!HC_Realtime::enqueue_ticket_event\(\$id,'message\.created'[\s\S]*\|\| !HC_Realtime::enqueue_ticket_event\(\$id,'ticket\.transferred'[\s\S]*ROLLBACK/,
  'realtime outbox failure rolls back the transfer');
assert.ok(transfer.indexOf('HC_Realtime::outbox_storage_ready()') < transfer.indexOf("START TRANSACTION"),
  'transfer requires a ready transactional realtime outbox before changing ownership');
assert.ok(transfer.indexOf('HC_Realtime::schedule_outbox_flush()', commit) > commit,
  'realtime delivery is scheduled only after commit');
assert.doesNotMatch(transfer, /HC_Live_Support::insert_message\([^;]*\);\s*\n\s*if\(class_exists\('HC_Web_Push'\)/,
  'the transcript audit message is not inserted in a separate post-commit transaction');
assert.doesNotMatch(transfer, /publish_ticket_event\(\$id,'ticket\.transferred',\(int\)\$wpdb->insert_id\)/,
  'the transfer event uses the committed audit message ID, not a mutable global insert ID');

console.log('PASS: HelpCenter Agent Desk transfers commit assignment, transcript audit and realtime outbox atomically.');
