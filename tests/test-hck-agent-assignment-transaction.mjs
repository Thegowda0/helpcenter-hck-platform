import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');
const phase2 = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');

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


assert.match(ajax, /function hck_agent_queue_is_excluded\([\s\S]*?function hck_require_agent_queue_write_access\(/,
  'HCK exposes a shared product-specific queue-read-only policy');
assert.match(body(ajax, 'hck_ajax_send_reply'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot send public replies or private notes');
assert.match(body(ajax, 'hck_ajax_mutate_internal_note'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot edit or delete private notes');
assert.match(body(ajax, 'hck_ajax_admin_change_status'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot change ticket status');
assert.match(body(ajax, 'hck_ajax_admin_change_priority'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot change priority');
assert.match(body(ajax, 'hck_ajax_add_customer_note'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot add customer notes');
assert.match(body(ajax, 'hck_ajax_upload_temp'), /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot upload new ticket attachments');
assert.match(body(ajax, 'hck_ajax_create_ticket_on_behalf'), /hck_agent_queue_is_excluded\(\$agent_id, 'hck'\)/,
  'staff-created tickets cannot assign new work to an HCK-excluded agent');
assert.match(writer, /hck_agent_queue_is_excluded\(\$agent_id, 'hck'\)/,
  'the common HCK assignment transaction rejects excluded targets for single, bulk and automatic assignment');
assert.match(body(ajax, 'hck_ajax_poll_new_messages'), /hck_user_can_view_staff_ticket/,
  'excluded agents retain ticket-permission-checked HCK transcript reading');
assert.doesNotMatch(body(ajax, 'hck_ajax_poll_new_messages'), /hck_require_agent_queue_write_access/,
  'queue removal does not revoke existing HCK ticket reading');
assert.match(body(ajax, 'hck_ajax_admin_change_status'), /\$reopen_agent_id = \$hck_reopening \? \$initial_agent_id : 0/ ,
  'all HCK terminal reopen transitions lock and revalidate the previous owner');
assert.match(body(ajax, 'hck_ajax_admin_change_status'), /hck_agent_queue_is_excluded\(\$reopen_agent_id, 'hck'\)/,
  'a status transition cannot reopen work onto an HCK-excluded agent');
const reopenNotify=body(phase2,'hck_phase2_notify_reopen_request');
assert.match(reopenNotify, /hck_agent_queue_is_excluded\(\$agent_id, 'hck'\)[\s\S]*?\$agent_id = 0/,
  'customer reopen notifications for excluded HCK owners route to the admin');
const reopenReview=body(phase2,'hck_ajax_phase2_review_reopen');
assert.match(reopenReview, /hck_require_agent_queue_write_access\('hck'\)/,
  'excluded HCK agents cannot approve or reject reopen requests');
assert.ok(reopenReview.indexOf('hck_acquire_agent_capacity_lock($reopen_agent_id, 3)') < reopenReview.indexOf("hck_agent_queue_is_excluded($reopen_agent_id, 'hck')"),
  'reopen approval revalidates excluded ownership while the shared agent lock is held');
assert.match(reopenReview, /hck_agent_queue_is_excluded\(\$reopen_agent_id, 'hck'\)/,
  'supervisors cannot approve a customer reopen onto an excluded former owner');

console.log('PASS: HCK single and bulk reassignment are capacity-serialized, stale-safe and audit-atomic');
