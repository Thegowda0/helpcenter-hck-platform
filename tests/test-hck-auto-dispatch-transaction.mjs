import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');

function body(source, name, endMarker = '\nfunction ') {
  const start = source.indexOf(name + '(');
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf(endMarker, start + name.length + 1);
  return source.slice(start, next < 0 ? source.length : next);
}

const compare = body(integration, 'function hck_compare_support_routing_candidates');
const dispatch = body(integration, 'function hck_dispatch_unassigned_tickets', '\n/**\n * Product-specific counts and capacities');

assert.ok(compare.indexOf('fairness_rank') >= 0, 'equal routing candidates include a fairness rank');
assert.ok(compare.indexOf('fairness_a !== $fairness_b') < compare.indexOf("return ((int) ($a['id']"),
  'fairness rank is considered before the final agent-ID tie-break');

assert.match(dispatch, /SHOW TABLE STATUS WHERE Name = %s/,
  'dispatcher checks transaction engines before committing ownership and audit');
assert.match(dispatch, /!== 'innodb'/,
  'dispatcher fails closed unless ticket and audit storage is InnoDB');
assert.ok(dispatch.indexOf("hck_acquire_agent_capacity_lock($agent_id, 2)") < dispatch.indexOf("$wpdb->query('START TRANSACTION')"),
  'per-agent capacity lock is acquired before the assignment transaction');
assert.match(dispatch, /SELECT \* FROM \{\$table\} WHERE id = %d FOR UPDATE/,
  'queue ticket row is locked before assignment eligibility is decided');
assert.match(dispatch, /!\$locked_ticket[\s\S]{0,260}agent_id[\s\S]{0,160}assigned_to/,
  'locked ticket is rechecked for existence, actionable status, merged state and both unassigned columns');
assert.ok(dispatch.indexOf('hck_get_online_support_agents()') < dispatch.indexOf('hck_get_agent_ticket_workload_count($agent_id)'),
  'agent availability is rechecked before HCK workload admission');
assert.match(dispatch, /hck_get_agent_ticket_workload_count\(\$agent_id\)/,
  'dispatcher measures HCK-only workload');
assert.match(dispatch, /hck_get_agent_ticket_capacity\(\$agent_id\)/,
  'dispatcher uses the HCK-only ticket capacity');

const update = dispatch.indexOf('"UPDATE {$table} SET agent_id=%d,assigned_to=%d');
const log = dispatch.indexOf("$wpdb->insert($wpdb->prefix . 'hck_ticket_logs'");
const commit = dispatch.indexOf("$wpdb->query('COMMIT')");
assert.ok(update >= 0 && log > update && commit > log,
  'ticket ownership and auto_assigned history are written in the same transaction');
assert.match(dispatch, /action' => 'auto_assigned'/,
  'transaction preserves the established auto_assigned audit action');
assert.match(dispatch, /if \(!\$log_id\)[\s\S]{0,220}\$stop_dispatch = true;[\s\S]{0,120}continue;/,
  'audit failure stops the run and enters the guaranteed cleanup path');
assert.match(dispatch, /finally \{\s*if \(\$transaction_started\) \$wpdb->query\('ROLLBACK'\);[\s\S]{0,100}hck_release_agent_capacity_lock\(\$agent_id\);/,
  'all unsuccessful transaction paths roll back before releasing the capacity lock');
assert.ok(dispatch.indexOf('hck_release_agent_capacity_lock($agent_id)') > commit,
  'per-agent capacity lock is released only after transaction/commit handling');
assert.match(dispatch, /SELECT agent_id,assigned_to FROM \{\$table\} WHERE id=%d/,
  'ambiguous commit verifies durable ticket ownership');
assert.match(dispatch, /SELECT id FROM \{\$wpdb->prefix\}hck_ticket_logs WHERE id=%d AND ticket_id=%d AND action=%s/,
  'ambiguous commit verifies the matching durable audit event');
assert.ok(dispatch.indexOf("hck_cf_live_enqueue_record('hck_ticket'") > dispatch.lastIndexOf('hck_release_agent_capacity_lock($agent_id)'),
  'Cloudflare ticket mirror is queued only after commit and lock release');
assert.ok(dispatch.indexOf("hck_cf_live_enqueue_record('hck_log'") > dispatch.lastIndexOf('hck_release_agent_capacity_lock($agent_id)'),
  'Cloudflare audit mirror is queued only after commit and lock release');
assert.ok(dispatch.indexOf('hck_notify_agent_ticket_assigned') > dispatch.lastIndexOf('hck_release_agent_capacity_lock($agent_id)'),
  'agent notification is sent only after the assignment is confirmed');

assert.match(dispatch, /\$rotation_offset\s*=\s*\(absint\(\$ticket_id\)\s*-\s*1\)\s*%\s*\$online_count/,
  'fairness rotation is stable and based on queue ticket identity');
assert.match(dispatch, /'fairness_rank'\s*=>\s*\$fairness_ranks\[\$agent_id\]/,
  'each candidate receives the ticket-specific fairness rank');
assert.match(dispatch, /\$stats\['conditional_write_conflicts'\]\+\+/,
  'stale/competing queue selection is recorded as a conditional conflict');
assert.match(dispatch, /\$stats\['database_write_errors'\]\+\+/,
  'transaction, assignment and audit failures are visible in dispatch telemetry');
assert.match(dispatch, /\$stop_dispatch\s*=\s*true/,
  'uncertain database writes stop the run rather than proceeding with a partial state');
assert.doesNotMatch(dispatch, /hck_add_log\(\$ticket_id,\s*0,\s*'auto_assigned'/,
  'the dispatcher no longer writes assignment history after releasing its lock');

console.log('PASS: HCK automatic dispatch capacity lock, queue row transaction, atomic audit, ambiguity verification and fair tie-break');
