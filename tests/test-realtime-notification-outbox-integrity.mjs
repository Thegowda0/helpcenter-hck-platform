import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const realtime = read('helpcenter-hck-platform/helpcenter/class-hc-realtime.php');
const webPush = read('helpcenter-hck-platform/helpcenter/class-hc-web-push.php');

function method(source, name, prefixes = ['public static function ', 'private static function ']) {
  const starts = prefixes.map(prefix => source.indexOf(prefix + name + '(')).filter(index => index >= 0);
  assert.ok(starts.length, name + ' exists');
  const start = Math.min(...starts);
  const next = source.slice(start + 20).search(/\n    (?:public|private|protected) static function /);
  return source.slice(start, next < 0 ? source.length : start + 20 + next);
}

const queue = method(realtime, 'queue_outbox_message');
assert.ok(queue.includes('wp_json_encode($payload)') && queue.includes('self::outbox_table()'), 'Ably outbox rows are encoded and stored in MySQL');
assert.ok(queue.includes('payload[\'message_id\']') && queue.includes('payload[\'conversation_id\']') && queue.includes('hash(\'sha256\''), 'AI and ticket message events receive stable event keys');
assert.ok(queue.includes('self::schedule_outbox_flush()'), 'new durable Ably rows schedule immediate delivery and recurring recovery');

const publish = method(realtime, 'publish_channel');
assert.ok(publish.includes('if (!$key_name || !$secret)') && publish.indexOf('self::queue_outbox_message') < publish.indexOf('return false'), 'missing Ably credentials persist events instead of silently dropping them');
assert.ok(publish.includes('if ($queue_on_failure) self::queue_outbox_message'), 'HTTP transport failures share the same durable queue path');
const ticketNow = method(realtime, 'publish_ticket_event_now');
assert.doesNotMatch(ticketNow, /if\s*\(!self::is_configured\(\)\)\s*return false/, 'deferred HelpCenter ticket events remain queueable without Ably credentials');
const agentEvent = method(realtime, 'publish_agent_event');
assert.doesNotMatch(agentEvent, /!self::is_configured\(\)/, 'agent invalidation events are not discarded solely because the Ably key is absent');

const flush = method(realtime, 'flush_outbox');
assert.ok(flush.includes('time() + 90'), 'realtime claim lease exceeds the maximum sequential 15-request batch at a 2.5-second timeout');
assert.ok(flush.includes('$claimed === false') && flush.includes('Could not claim Ably outbox rows'), 'claim failures are detected and logged');
assert.ok(flush.includes('$rows === null') && flush.includes('Could not read claimed Ably outbox rows'), 'claimed-row read failures are detected and logged');
assert.ok(flush.includes('$deleted === false') && flush.includes('$updated === false'), 'delivered-row deletes and failed-row retries check database write results');

const webFlush = method(webPush, 'flush_outbox');
const partial = webFlush.indexOf('failed_endpoint_hashes');
const persisted = webFlush.indexOf('$wpdb->update($table,$failure_update,$where)', partial);
assert.ok(partial >= 0 && persisted > partial, 'partial Web Push retries persist only the failed endpoint subset');
const separatePayloadUpdate = webFlush.indexOf("$wpdb->update($table,array('payload'=>wp_json_encode($item))");
assert.equal(separatePayloadUpdate, -1, 'partial endpoint payload and retry state are not written in separate SQL operations');
assert.ok(webFlush.includes("$failure_update['payload']=$retry_payload") && webFlush.includes("$failure_update['status']='failed'"), 'invalid partial retry payloads fail terminally rather than replaying already-accepted devices');
assert.ok(webFlush.includes('$updated===false') && webFlush.includes('Could not persist failed notification retry state'), 'failed Web Push retry-state writes are logged');
assert.ok(webFlush.includes('$updated===false') && webFlush.includes('Could not mark delivered notification row'), 'failed Web Push success-state writes are logged');

console.log('PASS: durable Ably queueing, safe realtime leases, and atomic partial Web Push retries');
