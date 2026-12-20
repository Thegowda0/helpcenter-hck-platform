import assert from 'node:assert/strict';
import fs from 'node:fs';

const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const realtime = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-realtime.php','utf8');

function method(source,signature,nextSignature) {
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const relay=method(ajax,'function hck_ajax_publish_realtime_message()', '// LOAD OLDER HCK TICKET MESSAGES');
const reply=method(ajax,'function hck_ajax_send_reply()', 'function hck_ajax_rate_ticket()');
const publisher=method(realtime,'public static function publish_hck_message(', 'public static function publish_agent_reply(');

assert.ok(relay.includes("check_ajax_referer('hck_nonce', 'nonce')"),
  'the compatibility relay endpoint retains the HCK nonce');
assert.ok(relay.indexOf("$wpdb->query('START TRANSACTION')")>=0
  && relay.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE') >
     relay.indexOf("$wpdb->query('START TRANSACTION')"),
  'relay locks the authoritative ticket row before evaluating permission');
const staffCheck=relay.indexOf('hck_user_can_handle_ticket($ticket,$uid)');
const customerCheck=relay.indexOf('$is_owner=($uid>0&&$owner_id===$uid)');
const messageLock=relay.indexOf('LIMIT 1 FOR UPDATE');
assert.ok(staffCheck>relay.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE')
  && customerCheck>relay.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE')
  && messageLock>Math.max(staffCheck,customerCheck),
  'current agent assignment or customer/guest ownership is checked under the ticket lock before locking the saved message');
assert.match(relay,/hck_guest_session_ticket_id\(\$ticket_id\)/,
  'anonymous customers must present the verified session for this exact ticket');
assert.match(relay,/array\('closed','resolved'\)/,
  'closed/resolved customer tickets cannot use the compatibility relay');
assert.match(relay,/SELECT id,user_id,is_admin,is_internal,message,sender_type,client_message_id[\s\S]*LIMIT 1 FOR UPDATE/,
  'the exact saved client message is locked before it can be relayed');
assert.match(relay,/!empty\(\$stored->is_internal\)/,
  'internal notes cannot enter the public relay channel');
assert.match(relay,/trim\(wp_strip_all_tags\(\(string\)\$stored->message\)\)!==trim\(wp_strip_all_tags\(\(string\)\$message\)\)/,
  'the browser-provided text must match the authoritative saved message');
assert.match(relay,/\$stored_sender!==\$expected_sender[\s\S]*\$stored->user_id!==\$uid/,
  'a caller cannot relay a message authored by another participant');
const queue=relay.indexOf('hck_publish_saved_message_realtime($ticket_id,(int)$stored->id,false)');
const commit=relay.indexOf("$wpdb->query('COMMIT')",queue);
const flush=relay.indexOf('HC_Realtime::schedule_outbox_flush()',commit);
assert.ok(queue>messageLock&&commit>queue&&flush>commit,
  'the durable message event is inserted while the ticket is locked, committed, and only then scheduled for delivery');
assert.match(relay,/if \(!hck_publish_saved_message_realtime\([\s\S]*ROLLBACK/,
  'failure to queue the event aborts the relay transaction');
assert.match(relay,/event_key=\%s|event_key=%s/,
  'ambiguous commits are checked through the deterministic realtime outbox event key');
assert.match(relay,/hash\('sha256',\$channel\.'\|hck\.message\|'/,
  'ambiguous commit verification uses the same event-key derivation as the realtime publisher');
assert.match(publisher,/\$schedule_flush = true[\s\S]*if\(\$schedule_flush\)self::schedule_outbox_flush\(\)/,
  'the HCK publisher can defer worker launch while keeping event insertion idempotent');

assert.doesNotMatch(reply,/hck_publish_saved_message_realtime\(\$ticket_id, \(int\)\$existing_row->id\)/,
  'idempotent reply retries do not relay an existing message after releasing the ticket lock');
assert.match(reply,/hck_publish_saved_message_realtime\(\$ticket_id, \$msg_id, false\)/,
  'new public replies still enqueue their event inside the original message transaction');
assert.ok(reply.indexOf("HC_Realtime::schedule_outbox_flush()") >
  reply.indexOf("$wpdb->query('COMMIT')"),
  'normal HCK reply delivery remains post-commit');

console.log('PASS: HCK realtime compatibility relays recheck ticket ownership under lock and persist delivery intent before commit.');
