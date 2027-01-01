import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');

function body(source, name) {
  const start = source.indexOf('function ' + name + '(');
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf('\nfunction ', start + 10);
  return source.slice(start, next < 0 ? source.length : next);
}

const writer = body(ajax, 'hck_commit_agent_assignment');
const single = body(ajax, 'hck_ajax_admin_change_agent');
const bulk = body(ajax, 'hck_ajax_bulk_assign_tickets');
assert.match(writer, /SHOW TABLE STATUS WHERE Name = %s/, 'ticket and log tables are checked before assignment');
assert.match(writer, /static \$transaction_tables_verified = null/, 'bulk assignment caches the two table-engine checks for the request');
assert.match(writer, /strtolower\(\(string\) \(\$table_status->Engine \?\? ''\)\) !== 'innodb'/, 'assignment fails closed unless both transactional tables are InnoDB');
assert.ok(writer.indexOf('hck_acquire_agent_capacity_lock($agent_id, 3)') < writer.indexOf("START TRANSACTION"),
  'target agent capacity lock is acquired before the write transaction');
assert.match(writer, /SELECT \* FROM \{\$ticket_table\} WHERE id = %d FOR UPDATE/, 'ticket is row-locked before the assignment is decided');
assert.match(writer, /hck_get_ticket_agent_id\(\$locked_ticket\)[\s\S]{0,180}initial_agent_id/, 'locked ticket ownership is compared with the initial snapshot to reject stale transfer requests');
assert.match(writer, /hck_user_can_handle_ticket\(\$locked_ticket\)/, 'non-supervisors are reauthorized against the locked ticket');
assert.match(writer, /hck_get_agent_ticket_workload_count\(\$agent_id, \$ticket_id\)/, 'capacity uses the HCK-only workload and excludes the current ticket');
assert.match(writer, /hck_get_agent_ticket_capacity\(\$agent_id\)/, 'capacity uses the independent HCK ticket limit');
assert.ok(writer.indexOf('$wpdb->update(') < writer.indexOf('$wpdb->insert($logs_table'),
  'ticket ownership is written before the audit row inside the same transaction');
assert.ok(writer.indexOf('$wpdb->insert($logs_table') < writer.indexOf("$wpdb->query('COMMIT')"),
  'the transfer audit row must exist before COMMIT');
assert.match(writer, /\$log_id = \$log_saved === 1 \? \(int\) \$wpdb->insert_id : 0;[\s\S]{0,80}if \(!\$log_id\)/, 'an audit insert failure aborts the reassignment');
const commit = writer.indexOf("$wpdb->query('COMMIT')");
const releaseAfterCommit = writer.indexOf('$release_capacity_lock();', commit);
assert.ok(commit >= 0 && releaseAfterCommit > commit, 'the target capacity lock remains held through commit');
assert.match(writer, /SELECT agent_id, assigned_to FROM \{\$ticket_table\} WHERE id = %d/, 'ambiguous commits verify durable ticket assignment');
assert.match(writer, /action = %s[\s\S]{0,150}agent_transferred/, 'ambiguous commits verify the durable transfer log');
assert.ok(writer.indexOf('hck_cf_live_enqueue_record', releaseAfterCommit) > releaseAfterCommit,
  'Cloudflare mirroring occurs only after commit and capacity-lock release');
const notificationIntent = writer.indexOf('hck_notify_agent_ticket_assigned($ticket_id, $agent_id, $log_id, true)');
assert.ok(notificationIntent >= 0 && notificationIntent < commit,
  'agent email and browser-push intents are inserted in the assignment transaction using the durable audit ID');
assert.ok(writer.includes('hck_notification_transaction_tables(array($ticket_table, $logs_table)'),
  'assignment transaction preflights the relevant notification outbox tables before writing');
assert.doesNotMatch(writer, /hck_add_log\(/, 'the audit row is not written in a second autocommit operation');

assert.match(single, /hck_commit_agent_assignment\(/, 'single-ticket reassignment uses the common atomic writer');
assert.match(single, /\$result\['status'\] === 'capacity'/, 'single-ticket capacity rejection is returned as an error, never as a successful transfer');
assert.match(single, /!\$is_supervisor/, 'single-ticket reassignment retains the current-agent authorization rule');
assert.match(bulk, /hck_is_supervisor_user\(\)/, 'bulk reassignment remains supervisor-only');
assert.match(bulk, /hck_commit_agent_assignment\(\$id, \$agent_id, \$actor_id, false, true\)/,
  'bulk reassignment uses the same transaction per ticket');
assert.match(bulk, /capacity_skipped/, 'bulk reports HCK capacity rejections separately');
assert.match(bulk, /failed/, 'bulk reports concurrent/database failures separately');
assert.match(integration, /status IN \('open','in_progress'\)/,
  'HCK workload remains independent and only open/in-progress tickets consume HCK capacity');

console.log('PASS: HCK single and bulk reassignment are capacity-serialized, stale-safe and audit-atomic');
