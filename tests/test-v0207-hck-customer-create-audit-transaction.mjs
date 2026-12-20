import assert from 'node:assert/strict';
import fs from 'node:fs';

const ajax=fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const start=ajax.indexOf('function hck_ajax_create_ticket() {');
const end=ajax.indexOf('function hck_cleanup_failed_agent_upload_file(',start);
assert.ok(start>=0&&end>start,'HCK customer ticket creation handler exists');
const fn=ajax.slice(start,end);

assert.match(fn,/\$messages_table = \$wpdb->prefix \. 'hck_ticket_messages';/,
  'customer creation resolves the transcript table');
assert.match(fn,/\$attachments_table = \$wpdb->prefix \. 'hck_ticket_attachments';/,
  'customer creation resolves the attachment table');
assert.match(fn,/\$logs_table = \$wpdb->prefix \. 'hck_ticket_logs';/,
  'customer creation resolves the audit table');
assert.match(fn,/\$transaction_tables = array\(\$tickets_table,\$messages_table,\$attachments_table,\$logs_table,\$create_requests_table\)/,
  'ticket, transcript, attachment, audit and idempotency tables share one storage preflight');
assert.ok(fn.indexOf('hck_cf_live_install()')<fn.indexOf("START TRANSACTION")
  && fn.indexOf('hck_cf_live_outbox_table()')<fn.indexOf("START TRANSACTION"),
  'Cloudflare mirror outbox is installed/resolved before ticket transaction start when live sync is enabled');
const preflight=fn.indexOf('hck_notification_transaction_tables($transaction_tables)');
const engineLoop=fn.indexOf('foreach ($ticket_notification_tables as $transaction_table)');
const begin=fn.indexOf("$wpdb->query('START TRANSACTION')");
assert.ok(preflight>=0&&engineLoop>preflight&&engineLoop<begin&&begin>engineLoop,
  'notification, guest, Cloudflare and source tables are checked for transaction support before START TRANSACTION');
assert.match(fn,/strtolower\(\(string\)\(\$table_status->Engine \?\? ''\)\) !== 'innodb'/,
  'all participating tables must be InnoDB');

const ticketInsert=fn.indexOf('$wpdb->insert($tickets_table');
const messageInsert=fn.indexOf('$wpdb->insert($messages_table');
const attachments=fn.indexOf('hck_attach_uploads($ticket_id, $message_id, $user_id, true, true, $new_upload_paths)');
const customerNotice=fn.indexOf('hck_notify_new_ticket_customer($ticket_id, true)');
const adminNotice=fn.indexOf('hck_notify_new_ticket_admin($ticket_id, true)');
const audit=fn.indexOf('$wpdb->insert($logs_table');
const commit=fn.indexOf("$wpdb->query('COMMIT')");
assert.ok(ticketInsert>begin&&messageInsert>ticketInsert&&attachments>messageInsert
  &&customerNotice>attachments&&adminNotice>customerNotice&&audit>adminNotice&&commit>audit,
  'ticket, opening message, strict attachment linking, notifications and created audit commit in order');
assert.match(fn,/if \(!\$log_saved \|\| \$log_id <= 0\)[\s\S]*ROLLBACK[\s\S]*No ticket was created/,
  'creation audit failure aborts the transaction');
assert.match(fn,/if \(\$wpdb->query\('COMMIT'\) === false\)[\s\S]*\$verified_ticket[\s\S]*\$verified_message[\s\S]*\$verified_log[\s\S]*\$attachment_probe/,
  'ambiguous COMMIT checks ticket, opening message, audit and attachment storage');
assert.match(fn,/\$all_committed[\s\S]*\$all_absent[\s\S]*if \(!\$all_committed\)/,
  'the handler distinguishes a confirmed commit, confirmed rollback and ambiguous partial/read state');
assert.ok(fn.indexOf("hck_cf_live_enqueue_record('hck_ticket'")<commit
  && fn.indexOf("hck_cf_live_enqueue_record('hck_message'")<commit,
  'ticket and message mirrors are queued inside the verified InnoDB transaction');
assert.ok(fn.indexOf("hck_cf_live_enqueue_record('hck_log',$log_id)")>commit,
  'creation audit is mirrored only after the transaction is confirmed');
assert.doesNotMatch(fn,/hck_add_log\(/,
  'no post-commit helper writes an unverified duplicate creation audit');
console.log('PASS: HCK customer creation stores its ticket, message, attachments, notifications and audit atomically.');
