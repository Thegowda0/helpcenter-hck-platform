import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
function extract(signature, nextSignature) {
  const start = source.indexOf(signature);
  const end = source.indexOf(nextSignature,start);
  assert.ok(start >= 0 && end > start, signature + ' exists and is bounded');
  return source.slice(start,end);
}
const mutate = extract('function hck_ajax_mutate_internal_note(', 'function hck_ajax_edit_internal_note()');
const edit = extract('function hck_ajax_edit_internal_note()', 'function hck_ajax_delete_internal_note()');
const del = extract('function hck_ajax_delete_internal_note()', 'function hck_ajax_send_reply()');
const customer = extract('function hck_ajax_add_customer_note()', 'function hck_ajax_save_sla_policy()');

assert.ok(edit.indexOf("check_ajax_referer('hck_nonce'") >= 0
  && edit.indexOf("hck_is_agent()") > edit.indexOf("check_ajax_referer('hck_nonce'"),
  'private-note edit requires the HCK nonce and support-agent role');
assert.ok(del.indexOf("check_ajax_referer('hck_nonce'") >= 0
  && del.indexOf("hck_is_agent()") > del.indexOf("check_ajax_referer('hck_nonce'"),
  'private-note delete requires the HCK nonce and support-agent role');

const begin = mutate.indexOf("$wpdb->query('START TRANSACTION')");
const ticketLock = mutate.indexOf('SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE');
const noteLock = mutate.indexOf('SELECT * FROM {$messages} WHERE id=%d AND ticket_id=%d FOR UPDATE');
const authorize = mutate.indexOf('hck_internal_note_authorized($ticket,$row)');
const update = mutate.indexOf('$wpdb->update($messages');
const audit = mutate.indexOf('$wpdb->insert($logs');
const commit = mutate.indexOf("$wpdb->query('COMMIT')");
assert.ok(begin >= 0 && ticketLock > begin && noteLock > ticketLock && authorize > noteLock
  && update > authorize && audit > update && commit > audit,
  'ticket ownership and private-note identity/author are checked under row locks before note and audit are committed');
assert.ok(mutate.includes("$tickets = $wpdb->prefix.'hck_tickets';")
  && mutate.includes("$messages = $wpdb->prefix.'hck_ticket_messages';")
  && mutate.includes("$logs = $wpdb->prefix.'hck_ticket_logs';")
  && mutate.includes("$realtime_outbox = $wpdb->prefix.'hc_realtime_outbox';")
  && mutate.includes('foreach (array($tickets,$messages,$logs,$realtime_outbox) as $transaction_table)')
  && mutate.includes('SHOW TABLE STATUS WHERE Name = %s')
  && mutate.includes("strtolower((string)($status->Engine ?? '')) !== 'innodb'"),
  'ticket, message, log and realtime outbox tables must be transactional before a private-note mutation');
assert.match(mutate, /if \(!hck_internal_note_authorized\(\$ticket,\$row\)\)[\s\S]*ROLLBACK[\s\S]*403/,
  'the current assignee or supervisor must still have note access at mutation time');
assert.match(mutate, /if \(!\$logged\)[\s\S]*ROLLBACK/,
  'the note edit/delete is rolled back when its audit row cannot be inserted');
assert.match(mutate, /SELECT message,edited_by,edited_at[\s\S]*SELECT is_deleted,deleted_by,deleted_at[\s\S]*SELECT id FROM \{\$logs\}/,
  'ambiguous commits verify note state and audit row');
assert.ok(mutate.indexOf("hck_cf_live_enqueue_record('hck_message'") > commit
  && mutate.indexOf("hck_cf_live_enqueue_record('hck_log'") > commit,
  'Cloudflare mirrors are queued after the private-note transaction commits');
assert.match(mutate, /Private note unchanged/,'saving unchanged note content returns success rather than a false database error');

const customerBegin = customer.indexOf("$wpdb->query('START TRANSACTION')");
const customerLock = customer.indexOf('SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE');
const customerAuthorize = customer.indexOf('hck_get_ticket_agent_id($ticket) !== $uid');
const customerInsert = customer.indexOf('$wpdb->insert($notes');
const customerCommit = customer.indexOf("$wpdb->query('COMMIT')");
assert.ok(customer.includes("$tickets = $wpdb->prefix.'hck_tickets';")
  && customer.includes("$notes = $wpdb->prefix.'hck_customer_notes';")
  && customer.includes('foreach (array($tickets,$notes) as $transaction_table)')
  && customer.includes('SHOW TABLE STATUS WHERE Name = %s')
  && customer.includes("strtolower((string)($status->Engine ?? '')) !== 'innodb'")
  && customerBegin >= 0 && customerLock > customerBegin && customerAuthorize > customerLock
  && customerInsert > customerAuthorize && customerCommit > customerInsert,
  'customer-level notes lock the ticket and recheck the current assignee before inserting the customer note');
assert.match(customer, /if \(!\$is_supervisor && hck_get_ticket_agent_id\(\$ticket\) !== \$uid\)[\s\S]*ROLLBACK[\s\S]*403/,
  'a former assignee cannot add a customer-level note after transfer');
assert.match(customer, /SELECT customer_user_id,customer_email,note,created_by,created_at[\s\S]*created_by/,
  'ambiguous customer-note commits are verified against the saved row');
assert.ok(customer.indexOf("hck_cf_live_enqueue_record('hck_customer_note'") > customerCommit,
  'customer-note Cloudflare mirror is queued only after commit');

console.log('PASS: HCK private-note and customer-note mutations recheck ticket ownership under locks and commit audit history atomically.');
