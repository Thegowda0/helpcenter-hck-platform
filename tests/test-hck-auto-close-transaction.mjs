import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const cron = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-cron.php'), 'utf8');
const start = cron.indexOf('// ---- 2. Auto-close ----');
const end = cron.indexOf('// ---- 3. Orphan uploads', start);
assert.ok(start >= 0 && end > start, 'auto-close maintenance block exists');
const block = cron.slice(start, end);

assert.ok(block.includes("status IN ('awaiting_reply', 'resolved') AND updated_at <= %s"),
  'initial auto-close query remains limited to eligible inactive ticket states');
assert.ok(block.includes('hck_notification_transaction_tables(array($t, $message_table, $logs_table), true)')
  && block.includes('SHOW TABLE STATUS WHERE Name = %s') && block.includes("!== 'innodb'"),
  'auto-close fails closed unless ticket, message, audit, email/push outbox and guest-token tables use InnoDB');
assert.ok(block.includes("$wpdb->query('START TRANSACTION') === false"),
  'auto-close checks transaction start failures');
assert.ok(block.includes('LIMIT 1 FOR UPDATE'),
  'auto-close locks and rechecks each selected ticket');
assert.ok(block.includes("AND status IN ('awaiting_reply', 'resolved')") && block.includes('AND updated_at <= %s'),
  'locked ticket must still be eligible and past the inactivity cutoff');

const txStart = block.indexOf("$wpdb->query('START TRANSACTION')");
const rowLock = block.indexOf('LIMIT 1 FOR UPDATE');
const update = block.indexOf('$wpdb->update(');
const messageInsert = block.indexOf('$wpdb->insert($message_table');
const logInsert = block.indexOf('$wpdb->insert($logs_table');
const commit = block.indexOf("$wpdb->query('COMMIT')");
assert.ok(txStart < rowLock && rowLock < update && update < messageInsert && messageInsert < logInsert && logInsert < commit,
  'ticket status, system message and audit row are written in one locked transaction');
assert.ok(block.includes("'updated_at' => $locked_ticket->updated_at"),
  'status write uses the locked activity timestamp as a compare-and-set condition');
assert.ok(block.includes('$ticket_updated !== 1'), 'failed or lost status compare-and-set rolls back');
assert.ok(block.includes('$message_saved !== 1'), 'failed system message insert rolls back');
assert.ok(block.includes('$log_saved !== 1'), 'failed audit insert rolls back');
assert.ok(block.includes("$wpdb->query('ROLLBACK')"), 'failed auto-close work rolls back');
assert.ok(block.includes('$verify_message') && block.includes('$verify_log'),
  'ambiguous commit response verifies durable message and audit markers');

const notificationIntent = block.indexOf('hck_notify_ticket_closed($tid, $log_id, true)');
assert.ok(logInsert < notificationIntent && notificationIntent < commit,
  'customer email and browser-push intents are inserted with the closure audit row before commit');

for (const sideEffect of [
  "hck_cf_live_enqueue_record('hck_ticket'",
  "hck_cf_live_enqueue_record('hck_message'",
  "hck_cf_live_enqueue_record('hck_log'",
  "HCK_HelpCenter_Integration::sync_helpcenter_status($tid, 'closed')",
  'hck_request_support_assignment_recovery(2)',
]) {
  assert.ok(block.indexOf(sideEffect) > commit, sideEffect + ' runs only after commit');
}

console.log('PASS: HCK scheduled auto-close row-lock revalidation, atomic closure records and post-commit side effects');
