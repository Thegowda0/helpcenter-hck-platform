import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const start = source.indexOf('function hck_ajax_admin_change_priority() {');
const end = source.indexOf('function hck_ajax_save_agent_capacity()',start);
assert.ok(start >= 0 && end > start, 'HCK priority handler exists');
const fn = source.slice(start,end);

assert.ok(fn.indexOf("if (!hck_is_agent())") >= 0 && fn.indexOf("check_ajax_referer('hck_nonce', 'nonce')") > fn.indexOf("if (!hck_is_agent())"),
  'priority mutation requires support-staff access and the HCK nonce');
assert.match(fn, /hck_valid_priorities\(\)/, 'priority is constrained to the approved HCK values');
assert.ok(fn.includes("$ticket_table = $wpdb->prefix . 'hck_tickets';")
  && fn.includes("$logs_table = $wpdb->prefix . 'hck_ticket_logs';"),
  'priority transaction targets the HCK ticket and audit tables');
assert.ok(fn.includes('foreach (array($ticket_table,$logs_table) as $transaction_table)')
  && fn.includes('SHOW TABLE STATUS WHERE Name = %s')
  && fn.includes("strtolower((string) ($table_status->Engine ?? '')) !== 'innodb'"),
  'ticket and audit tables must both support transactions');
const begin = fn.indexOf("$wpdb->query('START TRANSACTION')");
const rowLock = fn.indexOf('SELECT * FROM {$ticket_table} WHERE id=%d FOR UPDATE');
const permission = fn.indexOf('hck_user_can_handle_ticket($locked_ticket)');
const update = fn.indexOf('$wpdb->update(');
const log = fn.indexOf('$wpdb->insert($logs_table');
const commit = fn.indexOf("$wpdb->query('COMMIT')");
assert.ok(begin >= 0 && rowLock > begin && permission > rowLock && update > permission
  && log > update && commit > log,
  'the locked current ticket is re-authorized before its priority and audit log are committed');
assert.match(fn, /if \(!empty\(\$locked_ticket->merged_into\)\)[\s\S]*ROLLBACK[\s\S]*409/,
  'merged tickets remain read-only under the same row lock');
assert.match(fn, /if \(!hck_user_can_handle_ticket\(\$locked_ticket\)\)[\s\S]*ROLLBACK[\s\S]*403/,
  'a former assignee cannot update after ownership changes');
assert.match(fn, /if \(!\$logged\)[\s\S]*ROLLBACK[\s\S]*No change was committed/,
  'audit write failure rolls back the priority update');
assert.match(fn, /SELECT priority FROM \{\$ticket_table\} WHERE id=%d[\s\S]*SELECT id FROM \{\$logs_table\} WHERE id=%d AND ticket_id=%d AND action='priority_changed'/,
  'ambiguous commit handling verifies both the new priority and its audit row');
assert.ok(fn.indexOf("hck_cf_live_enqueue_record('hck_ticket'") > commit
  && fn.indexOf("hck_cf_live_enqueue_record('hck_log'") > commit,
  'Cloudflare mirror intents are created only after the MySQL transaction is confirmed');
assert.doesNotMatch(fn, /hck_add_log\(/,
  'priority audit is not written through a helper that could enqueue an external mirror inside the transaction');

console.log('PASS: HCK priority changes re-check current ownership under lock and commit audit history atomically.');
