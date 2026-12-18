import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php','utf8');
function extract(signature,nextSignature){
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const storage=extract('private static function workspace_transaction_storage_ready(', 'public static function workspace_data()');
const add=extract('public static function workspace_note() {', 'private static function workspace_note_message_id(');
const resolver=extract('private static function workspace_note_message_id(', 'public static function workspace_note_edit()');
const edit=extract('public static function workspace_note_edit() {', 'public static function workspace_note_delete()');
const del=extract('public static function workspace_note_delete() {', 'public static function workspace_side_create()');

assert.ok(storage.includes('SHOW TABLE STATUS WHERE Name = %s')
  && storage.includes("strtolower((string)($status->Engine ?? '')) !== 'innodb'"),
  'workspace mutators require InnoDB for every participating table');
assert.ok(storage.includes("method_exists('HC_Realtime','outbox_storage_ready')")
  && storage.includes("method_exists('HC_Realtime','enqueue_ticket_event')")
  && storage.includes("method_exists('HC_Realtime','schedule_outbox_flush')")
  && storage.includes('HC_Realtime::outbox_storage_ready()'),
  'realtime outbox readiness is part of the shared workspace transaction preflight');

for (const [name,fn] of [['add',add],['edit',edit],['delete',del]]) {
  assert.ok(fn.includes('workspace_transaction_storage_ready('),
    name+' requires transaction-ready ticket, note and transcript storage plus outbox');
  const enqueue=fn.indexOf("HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)");
  const commit=fn.indexOf("$wpdb->query('COMMIT')");
  const flush=fn.indexOf('HC_Realtime::schedule_outbox_flush()');
  assert.ok(enqueue>=0&&commit>enqueue&&flush>commit,
    name+' queues metadata-only invalidation before commit and schedules delivery afterwards');
  assert.doesNotMatch(fn,/publish_ticket_event\([^;]*'message\.(?:created|updated)'/,
    name+' never publishes private-note content/IDs through visitor message events');
  assert.doesNotMatch(fn,/enqueue_ticket_event\(\$ticket_id,'message\.(?:created|updated)'/,
    name+' does not queue a customer-facing message event');
}
assert.ok(add.includes("'internal_note'")&&add.includes("'not_required',false,false"),
  'new notes remain internal transcript records and bypass nested message realtime publishing');
assert.ok(resolver.includes('LIMIT 1 FOR UPDATE'),
  'legacy note-to-transcript resolution locks the transcript row before edits/deletes');
assert.ok(edit.includes("sender_type='internal_note' FOR UPDATE")
  && del.includes("sender_type='internal_note' FOR UPDATE"),
  'edit and delete lock the note transcript row before updating it');
assert.ok(add.indexOf('HC_Live_Support::insert_message(')<add.indexOf("HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)"),
  'private note content is stored first but only a content-free invalidation is queued');
assert.ok(edit.includes('message.updated')===false && del.includes('message.updated')===false,
  'private note edits/deletes never use message.updated on visitor channels');

console.log('PASS: Agent Desk workspace private-note add/edit/delete use metadata-only transactional realtime invalidations.');
