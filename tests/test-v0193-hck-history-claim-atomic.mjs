import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');

function classMethod(source, name, followingMarker) {
  const start = source.indexOf('public static function ' + name + '(');
  const end = source.indexOf(followingMarker, start);
  assert.ok(start >= 0 && end > start, name + ' exists and has a clear boundary');
  return source.slice(start, end);
}
function functionBody(source, name) {
  const start = source.indexOf('function ' + name + '(');
  const end = source.indexOf('\nfunction ', start + 10);
  assert.ok(start >= 0, name + ' exists');
  return source.slice(start, end < 0 ? source.length : end);
}

const claim = classMethod(portal, 'hck_previous_ticket_claim', '\n    /** Private CRM workspace tables.');
const writer = functionBody(ajax, 'hck_commit_agent_assignment');

assert.ok(claim.indexOf('self::agent_guard()') >= 0, 'claim remains restricted to authenticated support agents');
assert.ok(claim.indexOf('self::agent_guard()') < claim.indexOf('hck_commit_agent_assignment('),
  'agent authorization occurs before the shared assignment writer');
assert.match(claim, /\$owns_context[\s\S]*\$has_agent_read_access[\s\S]*if \(!\$owns_context && !\$has_agent_read_access\)/,
  'the source HelpCenter conversation must be owned or explicitly readable by the agent');
assert.match(claim, /hck_get_ticket_user_id[\s\S]*hash_equals\(\$current_email, \$old_email\)/,
  'the previous HCK ticket must belong to the same customer by account ID or verified email match');
assert.match(claim, /status, array\('open', 'in_progress', 'awaiting_reply'\)/,
  'only claimable non-terminal HCK statuses are allowed');
assert.match(claim, /hck_get_ticket_agent_id\(\$ticket\)[\s\S]*\$ticket->agent_id[\s\S]*\$ticket->assigned_to/,
  'the customer-history action rejects tickets already assigned in either legacy ownership column');
assert.match(claim, /hck_commit_agent_assignment\(\$hck_id, \$uid, \$uid, false, false, true, false\)/,
  'claim delegates to the central writer with a locked unassigned requirement and no redundant self-notification');
assert.match(claim, /\$result\['status'\][\s\S]*!== 'updated'/,
  'claim reports success only after the central writer confirms an actual assignment');
assert.doesNotMatch(claim, /\$wpdb->query\(['"]START TRANSACTION|\$wpdb->update\(|hck_add_log\(/,
  'the customer-history endpoint does not maintain a second non-atomic assignment path');

assert.match(writer, /\$require_unassigned = false, \$notify_assignee = true/,
  'the central writer exposes safe opt-in controls without changing existing callers');
assert.match(writer, /if \(\$require_unassigned && \$old_agent_id !== 0\)/,
  'the shared writer rechecks unassigned state after locking the ticket row');
assert.ok(writer.indexOf('FOR UPDATE') < writer.indexOf('$require_unassigned && $old_agent_id !== 0'),
  'the expected-unassigned check runs only after the ticket row is locked');
assert.ok(writer.indexOf('$wpdb->update(') < writer.indexOf('$wpdb->insert($logs_table'),
  'ticket ownership and its audit entry are persisted in the same transaction');
assert.match(writer, /\$notify_assignee && \$new_agent/,
  'self-claim can avoid sending a duplicate assignment notification to the acting agent');
assert.match(writer, /hck_notify_agent_ticket_assigned\(\$ticket_id, \$agent_id, \$log_id, true\)/,
  'ordinary assignments keep their transactional email and push notification intents');

console.log('PASS: customer-history HCK claims are locked, customer-scoped and audit-atomic.');
