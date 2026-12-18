import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-live-support.php','utf8');
function extract(signature,nextSignature){
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const reply=extract('public static function admin_send() {','public static function set_ticket_priority()');
const note=extract('public static function admin_send_note() {','public static function generate_ticket_summary()');

assert.ok(reply.includes('self::admin_nonce()'),'supervisor reply remains protected by the admin nonce');
assert.ok(reply.includes("$ticket = self::maybe_timeout($ticket);"),'existing timeout handling is preserved');
assert.ok(reply.includes("foreach (array($ticket_table,$message_table) as $transaction_table)")
  && reply.includes('SHOW TABLE STATUS WHERE Name = %s')
  && reply.includes("strtolower((string)($table_status->Engine ?? '')) !== 'innodb'"),
  'reply transaction requires InnoDB ticket and transcript storage');
assert.ok(reply.includes('HC_Realtime::outbox_storage_ready()'),'reply requires a transaction-ready outbox');
const rb=reply.indexOf("$wpdb->query('START TRANSACTION')");
const rl=reply.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE');
const ra=reply.indexOf('(int)$locked_ticket->assigned_agent_id !== get_current_user_id()');
const ri=reply.indexOf('self::insert_message(');
const ru=reply.indexOf('UPDATE {$ticket_table} SET admin_reply=',ri);
const re=reply.indexOf("HC_Realtime::enqueue_ticket_event($id,'message.created'");
const rc=reply.indexOf("$wpdb->query('COMMIT')");
const rf=reply.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(rb>=0&&rl>rb&&ra>rl&&ri>ra&&ru>ri&&re>ru&&rc>re&&rf>rc,
  'reply locks/rechecks ticket, inserts message, updates status, queues message event and only then commits/flushes');
assert.ok(reply.includes("'pending'")&&reply.includes("'waiting_customer'"),
  'pending-email and live reply status behavior remains intact');
assert.match(reply,/if \(\$duplicate\)[\s\S]*ROLLBACK[\s\S]*publish_ticket_event/,
  'idempotent duplicate reply retries are rolled back before a committed row is re-emitted');
assert.match(reply,/if \(\$ticket_update === false \|\| \$ticket_update === 0\)[\s\S]*ROLLBACK/,
  'ticket update failure rolls back the inserted reply');

assert.ok(note.includes('self::admin_nonce()'),'supervisor internal note remains protected by the admin nonce');
assert.ok(note.includes("foreach (array($ticket_table,$message_table) as $transaction_table)")
  && note.includes('HC_Realtime::outbox_storage_ready()'),
  'internal note requires transactional DB and realtime storage');
const nb=note.indexOf("$wpdb->query('START TRANSACTION')");
const nl=note.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE');
const na=note.indexOf('(int)$ticket->assigned_agent_id !== get_current_user_id()');
const ni=note.indexOf('self::insert_message(');
const nu=note.indexOf('SET last_message_id=GREATEST(last_message_id,%d)',ni);
const ne=note.indexOf("HC_Realtime::enqueue_ticket_event($id,'ticket.updated',0)");
const nc=note.indexOf("$wpdb->query('COMMIT')");
const nf=note.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(nb>=0&&nl>nb&&na>nl&&ni>na&&nu>ni&&ne>nu&&nc>ne&&nf>nc,
  'internal note and ticket cursor commit with metadata-only invalidation before post-commit flush');
assert.ok(note.includes("'internal_note'")&&note.includes("'not_required',false,false"),
  'internal note insert explicitly disables the message-level public event');
assert.doesNotMatch(note,/enqueue_ticket_event\(\$id,'message\.created'/,
  'internal note never enters the customer-facing message.created event path');
assert.match(note,/ticket\.updated contains invalidation metadata only/,'privacy intent is documented next to the outbox event');

console.log('PASS: supervisor HelpCenter public replies and private notes are transactional and keep internal notes out of public message events.');
