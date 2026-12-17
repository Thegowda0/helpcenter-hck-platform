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
const mergeHandler = fn(phase, 'hck_ajax_phase2_merge_ticket');
assert.ok(mergeHandler.indexOf('hck_phase2_merge_tickets($source,$target') < mergeHandler.indexOf('hck_phase2_notify_merge('), 'merge notification runs only after merge transaction verification');

const requestNotify = fn(phase, 'hck_phase2_notify_reopen_request');
assert.ok(requestNotify.includes("HC_Web_Push::send('agent'") && requestNotify.includes("'hck-agent-reopen-request-'"), 'assigned agent receives an event-keyed reopen-request push');
const requestHandler = fn(phase, 'hck_ajax_phase2_request_reopen');
assert.ok(requestHandler.indexOf("$wpdb->query('COMMIT')") < requestHandler.indexOf('hck_phase2_notify_reopen_request($ticket,$request_id)'), 'reopen-request push/email runs after commit confirmation and uses durable request ID');

const decisionNotify = fn(phase, 'hck_phase2_notify_reopen_decision');
assert.ok(decisionNotify.includes("HC_Web_Push::send('customer'") && decisionNotify.includes("'hck-customer-reopen-'"), 'customer receives approved/rejected reopen push with request-specific dedupe key');
assert.ok(decisionNotify.includes('create_guest_access_link'), 'reopen-decision email supports guest access');
const reviewHandler = fn(phase, 'hck_ajax_phase2_review_reopen');
assert.ok(reviewHandler.indexOf("$wpdb->query('COMMIT')") < reviewHandler.indexOf("hck_phase2_notify_reopen_decision($ticket,$decision==='approve',$note,$id)"), 'decision notification runs only after verified commit');

const statusHandler = fn(ajax, 'hck_ajax_admin_change_status');
const statusCommit = statusHandler.indexOf("$wpdb->query('COMMIT')");
assert.ok(statusCommit >= 0 && statusCommit < statusHandler.indexOf('hck_notify_ticket_resolved($ticket_id)'), 'resolved notification is post-commit');
assert.ok(statusCommit < statusHandler.indexOf('hck_notify_ticket_closed($ticket_id)'), 'closed notification is post-commit');

const assignment = fn(ajax, 'hck_commit_agent_assignment');
assert.ok(assignment.indexOf("$wpdb->query('COMMIT')") < assignment.indexOf('hck_notify_agent_ticket_assigned($ticket_id, $agent_id)'), 'HCK assignment push/email is post-commit');
const claim = fn(live, 'claim_queued_ticket', 'static');
assert.ok(claim.indexOf("$wpdb->query('COMMIT')") < claim.indexOf("HC_Web_Push::send('agent'"), 'HelpCenter claim push is post-commit');
const transfer = fn(live, 'transfer_ticket', 'static');
assert.ok(transfer.indexOf('persist_ticket_lifecycle_transition(') < transfer.indexOf("HC_Web_Push::send('agent'"), 'HelpCenter transfer push follows the committed lifecycle transition');

assert.match(plugin, /\* Version: 0\.1\.141/);
assert.match(plugin, /define\('HC_PLATFORM_VERSION',\s*'0\.1\.141'\)/);
console.log('PASS: HCK lifecycle notification routing, guest access, event deduplication and cross-product post-commit ordering');
