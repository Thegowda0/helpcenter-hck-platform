import assert from 'node:assert/strict';
import fs from 'node:fs';

const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const realtime = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-realtime.php', 'utf8');

function extract(source, signature, endMarker) {
  const start = source.indexOf(signature);
  const end = source.indexOf(endMarker, start);
  assert.ok(start >= 0 && end > start, signature + ' has a bounded implementation');
  return source.slice(start, end);
}
const helper = extract(ajax, 'function hck_publish_saved_message_realtime(', '\nfunction hck_internal_note_authorized(');
const send = extract(ajax, 'function hck_ajax_send_reply()', '\n// =============================================\n// RATE TICKET');
const publisher = extract(realtime, 'public static function publish_hck_message(', '\n    /** Publish a public HelpCenter agent reply');

assert.match(publisher, /\$schedule_flush = true/,
  'HCK realtime publisher supports deferring worker launch until after commit');
assert.match(publisher, /if\(\$duplicate\)\{if\(\$schedule_flush\)self::schedule_outbox_flush\(\);return true;\}/,
  'duplicate outbox keys remain idempotent without launching a worker inside the transaction');
assert.match(publisher, /if\(\$schedule_flush\)self::schedule_outbox_flush\(\);return true;/,
  'new durable outbox rows only schedule immediate delivery when explicitly requested');

assert.match(helper, /\$schedule_flush = true/,
  'saved-message helper exposes the scheduling control to the reply transaction');
assert.match(helper, /publish_hck_message\(\(int\)\$row->ticket_id, \$sender_type, \$payload, \(bool\)\$schedule_flush\)/,
  'saved-message helper passes the scheduling policy through to the outbox publisher');

const queueStart = send.indexOf('if (!$internal) {');
const queueEnd = send.indexOf('\n    // Public realtime delivery was durably queued', queueStart);
const queueBlock = send.slice(queueStart, queueEnd);
assert.ok(queueStart >= 0 && queueEnd > queueStart, 'public message delivery block exists');
assert.match(queueBlock, /class_exists\('HC_Realtime'\)[\s\S]*method_exists\('HC_Realtime', 'publish_hck_message'\)/,
  'public HCK replies require the realtime durable-outbox service');
assert.match(queueBlock, /if \(!hck_publish_saved_message_realtime\(\$ticket_id, \$msg_id, false\)\)[\s\S]*ROLLBACK[\s\S]*hck_cleanup_failed_agent_upload_file[\s\S]*503/,
  'failure to persist the HCK outbox event rolls back the new message and cleans staged uploads');
assert.ok(queueBlock.indexOf('hck_publish_saved_message_realtime($ticket_id, $msg_id, false)') <
  queueBlock.indexOf('$wpdb->query(\'COMMIT\')'),
  'the durable HCK event is inserted before the message transaction commits');
assert.ok(send.indexOf("$wpdb->query('COMMIT')") < send.indexOf('HC_Realtime::schedule_outbox_flush()'),
  'the HCK outbox worker is only launched after commit');
assert.match(send, /if \(\$internal && !HC_Realtime::publish_hck_note_event\(\$ticket_id,\$msg_id,'created',\$reply_log_id,\$user_id,false\)\)/,
  'internal notes queue only a separate content-free staff event and never enter public message delivery');
assert.match(send, /if \(class_exists\('HC_Realtime'\) && method_exists\('HC_Realtime', 'schedule_outbox_flush'\)\)[\s\S]*schedule_outbox_flush\(\)/,
  'public messages and staff-only note invalidations schedule their committed outbox after commit');

console.log('PASS: HCK public replies atomically persist their durable realtime event and launch delivery only after commit.');
