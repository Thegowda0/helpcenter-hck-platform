import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-live-support.php','utf8');
const start = source.indexOf('public static function set_ticket_priority() {');
const end = source.indexOf('public static function admin_send_note()',start);
assert.ok(start >= 0 && end > start,'legacy HelpCenter supervisor priority endpoint exists');
const fn = source.slice(start,end);

assert.match(fn,/self::admin_nonce\(\)/,'legacy endpoint remains protected by the HelpCenter supervisor nonce');
assert.match(fn,/array\('low','normal','high','urgent'\)/,'only supported priority values are accepted');
assert.match(fn,/SHOW TABLE STATUS WHERE Name = %s[\s\S]*Engine[\s\S]*innodb/i,
  'ticket and transcript storage must be InnoDB');
assert.ok(fn.includes('HC_Realtime::outbox_storage_ready()'),'transactional realtime outbox must be ready before the update');
const begin=fn.indexOf("$wpdb->query('START TRANSACTION')");
const lock=fn.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE');
const auth=fn.indexOf('(int)$ticket->assigned_agent_id !== get_current_user_id()');
const update=fn.indexOf('$wpdb->update($ticket_table');
const msg=fn.indexOf('self::insert_message(');
const cursor=fn.indexOf('SET last_message_id=GREATEST(last_message_id,%d)',msg);
const msgEvent=fn.indexOf("HC_Realtime::enqueue_ticket_event($id,'message.created'");
const priorityEvent=fn.indexOf("HC_Realtime::enqueue_ticket_event($id,'ticket.priority'");
const commit=fn.indexOf("$wpdb->query('COMMIT')");
const flush=fn.indexOf('HC_Realtime::schedule_outbox_flush()');
assert.ok(begin>=0&&lock>begin&&auth>lock&&update>auth&&msg>update&&cursor>msg
  &&msgEvent>cursor&&priorityEvent>msgEvent&&commit>priorityEvent&&flush>commit,
  'locked permission check, priority update, transcript audit, cursor and both realtime events commit together');
assert.match(fn,/if \(\$updated !== 1\)[\s\S]*ROLLBACK/,'a failed priority update rolls back');
assert.match(fn,/if \(!\$message_id \|\| \$duplicate\)[\s\S]*ROLLBACK/,'a missing audit message rolls back the priority update');
assert.match(fn,/if \(\$cursor_updated === false \|\| \$cursor_updated === 0\)[\s\S]*ROLLBACK/,'cursor failure rolls back both the message and priority update');
assert.match(fn,/if \(!HC_Realtime::enqueue_ticket_event[\s\S]*ROLLBACK[\s\S]*503/,'realtime persistence failure rolls back the whole change');
assert.match(fn,/if \(\(string\)\$ticket->priority === \$priority\)[\s\S]*Priority unchanged/,'an unchanged priority does not create a duplicate system message');
assert.match(fn,/if \(\$wpdb->query\('COMMIT'\) === false\)[\s\S]*503/,'an ambiguous commit is not reported as success');
assert.doesNotMatch(fn,/publish_ticket_event\(/,'the endpoint does not bypass durable outbox persistence with a direct publish');

console.log('PASS: legacy HelpCenter priority changes are locked, audited and realtime-transactional.');
