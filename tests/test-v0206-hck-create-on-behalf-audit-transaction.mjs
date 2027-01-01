import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const start=source.indexOf('function hck_ajax_create_ticket_on_behalf() {');
const end=source.indexOf('function hck_ajax_admin_change_priority()',start);
assert.ok(start>=0&&end>start,'HCK create-on-behalf handler exists and is bounded');
const fn=source.slice(start,end);

assert.match(fn,/\$logs_table=\$wpdb->prefix.'hck_ticket_logs'/,
  'HCK creation resolves the audit table');
assert.match(fn,/array\(\$tickets_table,\$messages_table,\$logs_table\)/,
  'ticket, opening-message and audit tables are part of the shared storage readiness check');
const preflight=fn.indexOf("SHOW TABLE STATUS WHERE Name = %s");
const begin=fn.indexOf("$wpdb->query('START TRANSACTION')");
const ticketInsert=fn.indexOf('$wpdb->insert($tickets_table');
const messageInsert=fn.indexOf('$wpdb->insert($messages_table');
const customerNotice=fn.indexOf('hck_notify_new_ticket_customer(');
const agentNotice=fn.indexOf('hck_notify_agent_ticket_assigned(');
const auditInsert=fn.indexOf('$wpdb->insert($logs_table');
const commit=fn.indexOf("$wpdb->query('COMMIT')");
assert.ok(preflight>=0&&begin>preflight&&ticketInsert>begin&&messageInsert>ticketInsert
  &&customerNotice>messageInsert&&agentNotice>customerNotice&&auditInsert>agentNotice&&commit>auditInsert,
  'transaction readiness, ticket, opening message, eligible notifications and created_on_behalf audit all precede COMMIT');

assert.match(fn,/if\(!\$log_saved \|\| !\$log_id\)[\s\S]*ROLLBACK[\s\S]*hck_release_agent_capacity_lock/,
  'audit insertion failure rolls back ticket creation and releases the reserved HCK capacity lock');
assert.match(fn,/if \(is_wp_error\(\$customer_notice\) \|\| is_wp_error\(\$admin_notice\) \|\| is_wp_error\(\$agent_notice\)\)[\s\S]*ROLLBACK/,
  'notification-intent failure still aborts the whole creation transaction');
assert.ok(fn.indexOf('$verified_log=')>commit && fn.indexOf('$log_error=')>fn.indexOf('$verified_log=')
  && fn.indexOf('(int)$verified_log!==$log_id')>fn.indexOf('$log_error='),
  'ambiguous commit handling verifies the exact created_on_behalf audit row and its read error');
assert.ok(fn.indexOf("hck_cf_live_enqueue_record('hck_log',$log_id)")>commit,
  'Cloudflare log mirroring happens only after the creation transaction is confirmed');
assert.doesNotMatch(fn,/hck_add_log\(/,
  'the creation audit is not written through a post-commit helper');
assert.match(fn,/created_on_behalf/,
  'the transaction preserves the existing audit action name');
console.log('PASS: HCK create-on-behalf commits the ticket, opening message, notification intents and audit row atomically.');
