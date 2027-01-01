import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const start=source.indexOf('function hck_ajax_send_reply()');
const end=source.indexOf('function hck_ajax_rate_ticket()',start);
assert.ok(start>=0&&end>start,'HCK send-reply handler exists');
const fn=source.slice(start,end);

assert.match(fn,/\$reply_transaction_tables = array\([\s\S]*hck_ticket_logs/,
  'ticket, messages, attachments and audit storage participate in the transaction preflight');
assert.ok(fn.indexOf('hck_phase2_tables_are_transactional($reply_transaction_tables)')
  < fn.indexOf("$wpdb->query('START TRANSACTION')"),
  'all reply and audit tables plus realtime/mirror outboxes are verified before transaction start');

const begin=fn.indexOf("$wpdb->query('START TRANSACTION')");
const ticketLock=fn.indexOf('FOR UPDATE',begin);
const messageInsert=fn.indexOf('$wpdb->insert($wpdb->prefix . \'hck_ticket_messages\'');
const attachmentLink=fn.indexOf('hck_attach_uploads($ticket_id, $msg_id, $user_id, false, true, $new_upload_paths)');
const ticketUpdate=fn.indexOf('$wpdb->update($wpdb->prefix . \'hck_tickets\'');
const cfMirror=fn.indexOf("hck_cf_live_enqueue_record('hck_message', $msg_id)");
const realtimeQueue=fn.indexOf('hck_publish_saved_message_realtime($ticket_id, $msg_id, false)');
const logInsert=fn.indexOf("$wpdb->insert($wpdb->prefix.'hck_ticket_logs'");
const commit=fn.indexOf("$wpdb->query('COMMIT')");
assert.ok(begin>=0&&ticketLock>begin&&messageInsert>ticketLock&&attachmentLink>messageInsert
  &&ticketUpdate>attachmentLink&&cfMirror>ticketUpdate&&realtimeQueue>cfMirror
  &&logInsert>realtimeQueue&&commit>logInsert,
  'ticket lock, message, strict attachments, status, mirror/realtime intents and audit row commit together');

assert.match(fn,/if \(!\$reply_log_saved \|\| \$reply_log_id <= 0\)[\s\S]*ROLLBACK[\s\S]*foreach \(\$new_upload_paths/,
  'audit insert failure rolls back the reply and cleans newly created physical uploads');
assert.match(fn,/\$reply_log_action = \$internal \? 'internal_note' : 'replied'/,
  'existing public reply and private-note audit action names are retained');
assert.match(fn,/if \(\$message_verify_error !== '' \|\| \$log_verify_error !== '' \|\| \$note_event_error !== ''[\s\S]*\$ticket_verify_error !== '' \|\| \$attachment_verify_error !== ''\)[\s\S]*503/,
  'ambiguous commit read errors preserve uploads and return a service error');
assert.match(fn,/\(int\)\$persisted_message === \$msg_id && \(int\)\$persisted_log === \$reply_log_id[\s\S]*\$expected_status/,
  'a lost COMMIT acknowledgement is accepted only when message, audit and ticket status markers all match');
assert.match(fn,/elseif \(!\(int\)\$persisted_message && !\(int\)\$persisted_log\)[\s\S]*foreach \(\$new_upload_paths/,
  'physical uploads are cleaned only when both message and audit absence confirm rollback');
assert.ok(fn.indexOf("hck_cf_live_enqueue_record('hck_log',$reply_log_id)")>commit,
  'audit record is mirrored to Cloudflare after commit confirmation');
assert.doesNotMatch(fn,/hck_add_log\(/,
  'reply audit does not use a separate post-commit log helper');
assert.match(fn,/if \(!\$internal\)[\s\S]*hck_publish_saved_message_realtime/,
  'internal notes do not enter the public realtime message channel');
console.log('PASS: HCK public replies and internal notes commit their audit rows atomically with messages and attachments.');
