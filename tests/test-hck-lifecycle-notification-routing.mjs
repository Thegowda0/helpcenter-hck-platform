import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const emails = read('helpcenter-hck-platform/hck-ticket/hck-emails.php');
const phase = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const live = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

function fn(source, name, kind = 'global') {
  const marker = kind === 'static' ? 'public static function ' + name + '(' : 'function ' + name + '(';
  const start = source.indexOf(marker);
  assert.ok(start >= 0, name + ' exists');
  const next = kind === 'static'
    ? source.indexOf('\n    public static function ', start + marker.length)
    : source.indexOf('\nfunction ', start + marker.length);
  return source.slice(start, next < 0 ? source.length : next);
}

for (const name of ['hck_notify_ticket_resolved', 'hck_notify_ticket_closed']) {
  const body = fn(emails, name);
  assert.ok(body.includes('hck_ticket_notification_email($ticket, $user)'), name + ' uses the stored guest email when no WP user exists');
  assert.ok(body.includes('create_guest_access_link') && body.includes("$tags['{ticket_url}']"), name + ' supplies a secure guest ticket URL');
  assert.ok(body.includes("HC_Web_Push::send('customer'") && body.includes('hck-customer-status-'), name + ' queues an event-keyed customer push');
  assert.ok(body.indexOf("HC_Web_Push::send('customer'") < body.indexOf('if (!hck_emails_enabled())'), name + ' browser push is independent of email preferences');
  assert.doesNotMatch(body, /if\s*\(!\$user\)\s*return false/, name + ' does not drop guest recipients');
}

const mergeNotify = fn(phase, 'hck_phase2_notify_merge');
assert.ok(mergeNotify.includes("HC_Web_Push::send('customer'") && mergeNotify.includes("'hck-customer-merge-'"), 'merge alerts the consolidated-ticket customer with a source/target-specific key');
assert.ok(mergeNotify.includes('create_guest_access_link'), 'merge email supports guest ticket access');
const mergeTransaction = fn(phase, 'hck_phase2_merge_tickets');
assert.ok(mergeTransaction.indexOf('hck_phase2_notify_merge($source,$target,$target_log_id,true)') < mergeTransaction.indexOf("$wpdb->query('COMMIT')"), 'merge email and push intents are inserted in the same transaction using the durable merge audit ID');
assert.ok(!fn(phase, 'hck_ajax_phase2_merge_ticket').includes('hck_phase2_notify_merge('), 'merge notification is not repeated after commit');

const requestNotify = fn(phase, 'hck_phase2_notify_reopen_request');
assert.ok(requestNotify.includes("HC_Web_Push::send('agent'") && requestNotify.includes("'hck-agent-reopen-request-'"), 'assigned agent receives an event-keyed reopen-request push');
const requestHandler = fn(phase, 'hck_ajax_phase2_request_reopen');
assert.ok(requestHandler.indexOf('hck_phase2_notify_reopen_request($ticket,$request_id,true)') < requestHandler.indexOf("$wpdb->query('COMMIT')"), 'reopen-request email and push intents share the transaction and durable request ID');

const decisionNotify = fn(phase, 'hck_phase2_notify_reopen_decision');
assert.ok(decisionNotify.includes("HC_Web_Push::send('customer'") && decisionNotify.includes("'hck-customer-reopen-'"), 'customer receives approved/rejected reopen push with request-specific dedupe key');
assert.ok(decisionNotify.includes('create_guest_access_link'), 'reopen-decision email supports guest access');
const reviewHandler = fn(phase, 'hck_ajax_phase2_review_reopen');
assert.ok(reviewHandler.indexOf("hck_phase2_notify_reopen_decision($ticket,$decision==='approve',$note,$id,true)") < reviewHandler.indexOf("$wpdb->query('COMMIT')"), 'reopen decision intents share the ticket/request transaction');

const statusHandler = fn(ajax, 'hck_ajax_admin_change_status');
const statusCommit = statusHandler.indexOf("$wpdb->query('COMMIT')");
assert.ok(statusHandler.indexOf('hck_notify_ticket_resolved($ticket_id, $status_log_id, true)') < statusCommit, 'resolved notification intent is part of the status transaction');
assert.ok(statusHandler.indexOf('hck_notify_ticket_closed($ticket_id, $status_log_id, true)') < statusCommit, 'closed notification intent is part of the status transaction');

const assignment = fn(ajax, 'hck_commit_agent_assignment');
assert.ok(assignment.indexOf('hck_notify_agent_ticket_assigned($ticket_id, $agent_id, $log_id, true)') < assignment.indexOf("$wpdb->query('COMMIT')"), 'HCK assignment push/email intent is part of the assignment transaction');
const claim = fn(live, 'claim_queued_ticket', 'static');
assert.ok(claim.indexOf("$wpdb->query('COMMIT')") < claim.indexOf("HC_Web_Push::send('agent'"), 'HelpCenter claim push is post-commit');
const transfer = fn(live, 'transfer_ticket', 'static');
assert.ok(transfer.indexOf('persist_ticket_lifecycle_transition(') < transfer.indexOf("HC_Web_Push::send('agent'"), 'HelpCenter transfer push follows the committed lifecycle transition');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(headerVersion && /^\d+\.\d+\.\d+$/.test(headerVersion), 'plugin header declares a semantic version');
assert.equal(runtimeVersion, headerVersion, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK lifecycle notification routing, guest access, event deduplication and cross-product post-commit ordering');
