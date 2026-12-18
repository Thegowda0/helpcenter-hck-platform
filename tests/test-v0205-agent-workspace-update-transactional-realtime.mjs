import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal=fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php','utf8');
const start=portal.indexOf('public static function workspace_update() {');
const end=portal.indexOf('\n\n}',start);
assert.ok(start>=0&&end>start,'Agent Desk customer-detail update handler exists');
const fn=portal.slice(start,end);

assert.match(fn,/\$workspace_transaction_tables = array\(\$table\)/,
  'ticket storage is part of the transaction readiness preflight');
assert.match(fn,/if \(\$sub !== null \|\| \$tags !== null\) \$workspace_transaction_tables\[\] = \$t\['meta'\]/,
  'workspace metadata table is included whenever tags or sub-status are changed');
const preflight=fn.indexOf('workspace_transaction_storage_ready($workspace_transaction_tables,true)');
const begin=fn.indexOf("$wpdb->query('START TRANSACTION')");
assert.ok(preflight>=0&&begin>preflight,
  'ticket, optional metadata and durable realtime outbox are verified before opening the transaction');
const lock=fn.indexOf('SELECT id,assigned_agent_id,status,priority FROM {$table} WHERE id=%d FOR UPDATE');
const owner=fn.indexOf('(int)$locked_ticket->assigned_agent_id!==$uid');
const ticketWrite=fn.indexOf('$wpdb->update($table');
const metaRead=fn.indexOf('SELECT * FROM {$t[\'meta\']} WHERE ticket_id=%d FOR UPDATE');
const metaWrite=fn.indexOf('$wpdb->replace($t[\'meta\']');
const queue=fn.indexOf("HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)");
const commit=fn.indexOf("$wpdb->query('COMMIT')");
const flush=fn.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(lock>begin&&owner>lock&&ticketWrite>owner&&metaRead>ticketWrite&&metaWrite>metaRead
  &&queue>metaWrite&&commit>queue&&flush>commit,
  'the current assignee is rechecked under lock, detail/tag changes and content-free invalidation commit together, delivery starts afterwards');
assert.match(fn,/if \(!HC_Realtime::enqueue_ticket_event\(\$ticket_id,'ticket\.updated',0\)\)[\s\S]*ROLLBACK[\s\S]*No changes were committed/,
  'outbox insertion failure rolls back all customer-detail changes');
assert.match(fn,/if \(\$existing === false \|\| !empty\(\$wpdb->last_error\)\)[\s\S]*ROLLBACK[\s\S]*No customer details or tags were changed/,
  'metadata read failures still preserve existing tags and customer fields');
assert.ok(portal.includes("eventName==='ticket.updated'||eventName==='message.updated'||eventName==='message.deleted'"),
  'Agent Desk refreshes the active ticket when metadata-only ticket.updated invalidations arrive');
assert.doesNotMatch(fn,/publish_ticket_event\(/,
  'customer detail values are not sent as a realtime message payload');
console.log('PASS: Agent Desk customer-detail and metadata saves verify transactional storage and queue a content-free invalidation atomically.');
