import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const phase = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');

function body(source, name) {
  const start = source.indexOf(name + '(');
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf('\nfunction ', start + name.length + 1);
  return source.slice(start, next < 0 ? source.length : next);
}

const status = body(ajax, 'function hck_ajax_admin_change_status');
assert.match(status, /\$initial_requires_capacity\s*=\s*in_array\(\$initial_status,\s*array\('open', 'in_progress'\)/,
  'status transitions identify existing HCK capacity-consuming states');
assert.match(status, /\$target_requires_capacity\s*=\s*in_array\(\$status,\s*array\('open', 'in_progress'\)/,
  'status transitions identify HCK capacity-consuming target states');
assert.match(status, /\$target_requires_capacity\s*&&\s*!\$initial_requires_capacity/,
  'awaiting_reply -> open/in_progress and other non-actionable -> actionable transitions reserve HCK capacity');
assert.match(status, /!function_exists\('hck_acquire_agent_capacity_lock'\)[\s\S]{0,300}!function_exists\('hck_get_agent_ticket_workload_count'\)/,
  'status transitions fail closed when any required capacity helper is unavailable');
assert.match(status, /hck_get_agent_ticket_workload_count\(\$reopen_agent_id,\s*\$ticket_id\)/,
  'status admission excludes the current ticket from HCK workload');
assert.match(status, /\$ticket_load\s*>=\s*PHP_INT_MAX/,
  'status admission rejects workload-query failures');
assert.ok(status.indexOf('hck_acquire_agent_capacity_lock($reopen_agent_id, 3)') < status.indexOf("START TRANSACTION"),
  'status admission acquires its target agent lock before the transaction');
assert.ok(status.indexOf("$wpdb->query('COMMIT')") < status.lastIndexOf('$release_capacity_lock()'),
  'status admission retains its HCK lock through commit');

const create = body(ajax, 'function hck_ajax_create_ticket_on_behalf');
assert.match(create, /if \(\$agent_id\) \{[\s\S]{0,300}!function_exists\('hck_acquire_agent_capacity_lock'\)/,
  'agent-created tickets fail closed when HCK capacity helpers are unavailable');
assert.match(create, /hck_get_agent_ticket_workload_count\(\$agent_id\)/,
  'agent-created tickets reserve HCK-only workload');
assert.match(create, /\$ticket_load\s*>=\s*PHP_INT_MAX/,
  'agent-created tickets reject workload-query failures');

const transactional = body(phase, 'function hck_phase2_tables_are_transactional');
assert.match(transactional, /SHOW TABLE STATUS WHERE Name = %s/,
  'reopen transactions inspect the storage engine of each changed table');
assert.match(transactional, /!== 'innodb'/,
  'reopen transactions fail closed unless every mutated table is InnoDB');

const request = body(phase, 'function hck_ajax_phase2_request_reopen');
assert.match(request, /\$requester_id\s*=\s*\(int\)get_current_user_id\(\)/,
  'customer reopen requests capture the authenticated requester ID');
assert.match(request, /hck_get_ticket_user_id\(\$ticket\)!==\$requester_id/,
  'customer ownership is rechecked using the captured requester ID after row lock');
assert.doesNotMatch(request, /hck_get_ticket_user_id\(\$ticket\)!==get_current_user_id\(\)/,
  'the authenticated locked recheck does not evaluate a stale/unbound identity expression');
assert.match(request, /hck_notification_transaction_tables\(array\(\$ticket_table,\$table,\$logs_table\)\)[\s\S]{0,180}hck_phase2_tables_are_transactional\(\$reopen_transaction_tables\)/,
  'customer reopen requires transactional ticket/request/audit and active notification outbox tables');
assert.ok(request.indexOf("$wpdb->insert($logs_table") < request.indexOf("$wpdb->query('COMMIT')"),
  'customer request audit is committed atomically with the pending request');
assert.ok(request.indexOf("$wpdb->query('COMMIT')") < request.indexOf("hck_cf_live_enqueue_record('hck_log'"),
  'customer request audit mirror is queued after commit confirmation');
assert.match(request, /\$persisted_log[\s\S]{0,450}\$request_log_id/,
  'ambiguous customer request commit verifies the durable audit record');
assert.doesNotMatch(request, /hck_add_log\(/,
  'customer reopen request does not write its audit row in a second autocommit operation');

const review = body(phase, 'function hck_ajax_phase2_review_reopen');
assert.match(review, /hck_phase2_tables_are_transactional\(\$transaction_tables\)/,
  'agent reopen review requires transactional storage for all tables it mutates');
assert.match(review, /!function_exists\('hck_acquire_agent_capacity_lock'\)[\s\S]{0,300}!function_exists\('hck_get_agent_ticket_workload_count'\)/,
  'approved reopen fails closed if HCK capacity locking or readers are unavailable');
assert.match(review, /hck_get_agent_ticket_workload_count\(\$reopen_agent_id,\s*\(int\)\$ticket->id\)/,
  'reopen approval checks HCK-only workload excluding the same ticket');
assert.match(review, /\$locked_load\s*>=\s*PHP_INT_MAX/,
  'reopen approval fails closed on workload query errors while the ticket is locked');
assert.ok(review.indexOf("$wpdb->query('COMMIT')") < review.lastIndexOf('hck_release_agent_capacity_lock($reopen_agent_id)'),
  'reopen approval keeps the agent capacity lock until commit confirmation');
assert.match(review, /\$log_confirmed[\s\S]{0,220}\$reopen_log_id/,
  'ambiguous reopen decision commit verifies the audit log as well as request/ticket/message');

const convertStart = integration.indexOf('private static function convert_conversation(');
const convertEnd = integration.indexOf('\n    private static function ', convertStart + 30);
assert.ok(convertStart >= 0 && convertEnd > convertStart, 'HelpCenter-to-HCK conversion method exists');
const convert = integration.slice(convertStart, convertEnd);
assert.match(convert, /!function_exists\('hck_acquire_agent_capacity_lock'\)[\s\S]{0,300}!function_exists\('hck_get_agent_ticket_workload_count'\)/,
  'assigned conversions fail closed when HCK capacity helpers are unavailable');
assert.match(convert, /hck_get_agent_ticket_workload_count\(\$default_agent_id\)/,
  'assigned conversions use HCK-only workload');
assert.match(convert, /\$ticket_load\s*>=\s*PHP_INT_MAX/,
  'assigned conversions reject workload-query failures');
assert.match(convert, /START TRANSACTION'\) === false/,
  'conversion aborts before inserting an open ticket if transaction start fails');

const dispatcherStart = integration.indexOf('function hck_dispatch_unassigned_tickets(');
const dispatcherEnd = integration.indexOf('\nfunction ', dispatcherStart + 20);
const dispatcher = integration.slice(dispatcherStart, dispatcherEnd < 0 ? integration.length : dispatcherEnd);
assert.match(dispatcher, /hck_acquire_agent_capacity_lock\(\$agent_id,\s*2\)/,
  'automatic HCK dispatcher serializes each agent admission');
assert.match(dispatcher, /hck_get_agent_ticket_workload_count\(\$agent_id\)/,
  'automatic HCK dispatcher rechecks only HCK ticket workload while locked');
assert.match(dispatcher, /finally\s*\{\s*if\s*\(\$transaction_started\)\s*\$wpdb->query\('ROLLBACK'\);[\s\S]{0,100}hck_release_agent_capacity_lock\(\$agent_id\)/,
  'automatic HCK dispatcher always releases the reservation lock');

console.log('PASS: HCK status re-entry, reopen approval, customer ownership, conversion and automatic capacity admission');
