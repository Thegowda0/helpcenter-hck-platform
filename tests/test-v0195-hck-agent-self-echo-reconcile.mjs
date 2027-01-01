import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

function extract(source, startMarker, endMarker) {
  const start = source.indexOf(startMarker);
  const end = source.indexOf(endMarker, start);
  assert.ok(start >= 0 && end > start, startMarker + ' has a bounded implementation');
  return source.slice(start, end);
}

const poll = extract(portal, "async function pollHckAgentMessages(clientMessageId='')", 'function configureHckPreviousFallback()');
const send = extract(portal, 'function sendHckAgentMessage(entry)', 'function saveAgentMessage(entry)');
const receive = extract(portal, 'function hckAgentReceive(', 'function connectHckAgentRealtime(');
const hckHistory = extract(portal, 'async function openHckPreviousTicket(', "$('#customerHistory')?.addEventListener");
const pollEndpoint = extract(ajax, 'function hck_ajax_poll_new_messages()', 'function hck_ajax_publish_realtime_message()');

assert.ok(send.includes('pollHckAgentMessages(entry.clientId)'), 'successful HCK agent replies and ambiguous saves request exact self-echo reconciliation');
assert.ok(send.includes("String(entry.formData.get('internal')||'0')==='1'"), 'HCK send checks whether the request is a private note');
assert.ok(send.includes("openHckPreviousTicket(entry.ticketId,true)"), 'private-note saves refresh the private workspace separately from public polling');
const catchStart = send.indexOf('}).catch(err=>{');
const catchRefresh = send.indexOf('pollHckAgentMessages(entry.clientId)', catchStart);
assert.ok(catchStart >= 0 && catchRefresh > catchStart, 'ambiguous public save failures query the committed row before waiting for a user retry');

assert.ok(poll.includes('if(clientMessageId)request.client_message_id=clientMessageId'), 'the Agent Desk sends the exact client-message ID with its targeted refresh');
assert.ok(poll.includes('if(hckMessagePollBusy){if(clientMessageId)hckMessagePollQueuedClientIds.add(clientMessageId);else hckMessagePollQueued=true;return;}'), 'a busy poll queues exact message IDs and general refreshes instead of dropping them');
assert.ok(poll.includes('const queuedClientIds=Array.from(hckMessagePollQueuedClientIds);hckMessagePollQueuedClientIds.clear();'), 'queued exact lookups are drained after the active request completes');
assert.ok(poll.includes('queuedClientIds.forEach(id=>window.setTimeout(()=>pollHckAgentMessages(id),0));'), 'each queued optimistic message gets its own authoritative reconciliation request');
assert.ok(poll.includes('if(m.is_internal)return;'), 'private HCK notes are never rendered by the public incremental message poll');

assert.ok(receive.includes("channelName!=='hck-customer-'+ticketId"), 'Agent Desk realtime receive remains scoped to the customer-to-agent HCK channel');
assert.ok(receive.includes("m.is_internal||m.sender_type==='agent'"), 'internal notes and agent self-echoes are not accepted as customer realtime messages');

const exactLookup = pollEndpoint.indexOf("if ($client_message_id !== '') {");
const cloudflareRead = pollEndpoint.indexOf('hck_cf_live_get_records', exactLookup);
assert.ok(exactLookup >= 0 && cloudflareRead > exactLookup, 'exact reconciliation path is separated from cursor-based Cloudflare polling');
assert.ok(pollEndpoint.includes("!preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_message_id)"), 'exact message references are validated before database lookup');
assert.ok(pollEndpoint.includes('WHERE ticket_id=%d AND client_message_id=%s LIMIT 1'), 'exact lookup is constrained to both the authorized ticket and the submitted client message ID');
assert.ok(pollEndpoint.includes('if (!$is_staff && !empty($row->is_internal)) continue;'), 'customer polling filters private notes even when a targeted lookup is requested');
assert.ok(pollEndpoint.includes("hck_get_attachments_for_messages(wp_list_pluck((array)$rows,'id'))"), 'targeted message reconciliation includes committed attachment rows and signed URLs');
assert.ok(pollEndpoint.includes('$last_id = max($last_id,(int)$row->id)'), 'an exact lookup cannot move the incremental cursor backwards');

const historyRowStart = hckHistory.indexOf("let messageKey='hck:'+m.id");
const historyRowEnd = hckHistory.indexOf("box.insertAdjacentHTML('beforeend',messageHTML(row));", historyRowStart);
assert.ok(historyRowStart >= 0 && historyRowEnd > historyRowStart, 'HCK history builds a canonical row for optimistic reconciliation');
const historyRow = hckHistory.slice(historyRowStart, historyRowEnd + "box.insertAdjacentHTML('beforeend',messageHTML(row));".length);
assert.ok(historyRow.includes('existingClient.replaceWith(replacement)'), 'history refresh replaces an optimistic HCK row with the complete committed message instead of only changing its label');
assert.ok(historyRow.includes('data-hck-attachment-key'), 'history refresh deduplicates attachment detail links across repeated reconciliations');
assert.ok(hckHistory.includes('refreshAgentTranscriptGrouping()'), 'HCK history reconciliation rebuilds message grouping after replacing optimistic bubbles');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
function parsePluginVersion(value) {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses three numeric components');
  return match.slice(1).map(Number);
}
function comparePluginVersions(leftValue, rightValue) {
  const left = parsePluginVersion(leftValue);
  const right = parsePluginVersion(rightValue);
  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index];
  }
  return 0;
}
assert.ok(comparePluginVersions(headerVersion, '0.1.195') >= 0, 'plugin version is at least v0.1.195');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.1.195 HCK Agent Desk self-echo and privacy checks passed.');
