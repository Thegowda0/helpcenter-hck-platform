import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = path => fs.readFileSync(path, 'utf8');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const realtime = read('helpcenter-hck-platform/helpcenter/class-hc-realtime.php');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const customerTemplate = read('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php');
const customerJs = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

function extract(source, startMarker, endMarker, label) {
  const start = source.indexOf(startMarker);
  const end = source.indexOf(endMarker, start + startMarker.length);
  assert.ok(start >= 0 && end > start, label + ' exists with a bounded body');
  return source.slice(start, end);
}

// Previous-ticket reads are customer-linked but still need a separate staff transcript grant.
const history = extract(portal, 'public static function hck_previous_ticket_detail() {', '\n    /** Atomically claim an unassigned prior HCK ticket', 'previous-ticket detail endpoint');
assert.ok(history.includes("hck_user_can_view_staff_ticket($ticket,get_current_user_id())"), 'internal transcript visibility is verified against the exact previous HCK ticket');
assert.ok(history.includes('hck_get_messages($hck_id,$can_view_staff_transcript)'), 'the database query excludes internal notes for owner/claim preview viewers');
assert.ok(history.indexOf('$can_view_staff_transcript=') < history.indexOf('hck_get_messages($hck_id,$can_view_staff_transcript)'), 'staff visibility is established before transcript retrieval');
assert.ok(history.indexOf('hck_get_messages($hck_id,$can_view_staff_transcript)') < history.indexOf('$attachments_by_message='), 'private-note attachments are not fetched for customer-only transcript viewers');
assert.ok(history.includes('if(!$can_view_staff_transcript) $messages=array_values(array_filter'), 'a second serialization-boundary filter drops internal rows for non-staff viewers');
assert.ok(history.includes('$can_edit_note=$can_view_staff_transcript && !empty($m->is_internal)'), 'private-note edit actions are never emitted without staff transcript access');
assert.ok(history.includes('$ai_summary=$can_view_staff_transcript&&is_array($saved_summary)'), 'staff-only AI summaries are hidden on owner/claim preview reads');
assert.ok(history.includes("array('internal_note','internal_note_edited','internal_note_deleted')"), 'private-note audit activity is also hidden from owner/claim preview reads');
assert.ok(history.includes("if (!empty($m->is_internal) && (string)($m->sender_name??'')==='HelpCenter Handoff Brief')"), 'handoff brief extraction happens only after the staff-visibility filter');
assert.match(customerTemplate, /hck_get_messages\(\$ticket_id, false\)/, 'the customer ticket template continues excluding internal notes in its initial transcript');

// The private-note event has its own staff-only channel and contains metadata, never note text.
const noteKey = extract(realtime, 'public static function hck_note_event_key(', 'public static function publish_hck_message(', 'private-note realtime methods');
assert.ok(noteKey.includes("'hck-staff-' . $ticket_id"), 'private-note event key is scoped to a separate staff channel');
assert.ok(noteKey.includes('hck.note.updated') && noteKey.includes('$audit_id'), 'the audit row ID gives each add/edit/delete event a stable idempotency key');
assert.ok(noteKey.includes("'event_name' => 'hck.note.updated'"), 'the durable outbox event is a note invalidation, not a message event');
assert.ok(noteKey.includes("'note_id' => $note_id") && noteKey.includes("'operation' => $operation") && noteKey.includes("'actor_id' => $actor_id"), 'the event contains only the note identity and operation metadata');
assert.doesNotMatch(noteKey, /'content'\s*=>|'message'\s*=>|\$note_text|\$row->message/, 'private-note text is never serialized into realtime');
assert.ok(noteKey.includes('if ($schedule_flush) self::schedule_outbox_flush()'), 'outbox publishing can be queued inside a transaction and flushed after commit');

// Only staff viewers with ticket-specific transcript access receive the private channel.
const token = extract(realtime, "if ($channel_type === 'hck_ticket')", '$admin_nonce_ok =', 'HCK realtime token handler');
assert.ok(token.includes("$staff_channel = 'hck-staff-' . $hck_ticket_id"), 'a ticket-specific staff note channel is constructed');
assert.ok(token.includes('hck_user_can_view_staff_ticket($hck_ticket, $uid)'), 'staff channel grant requires staff-side visibility rather than customer ownership alone');
assert.ok(token.includes('if ($can_view_staff_transcript) $channels[] = $staff_channel'), 'staff note channel is returned only to authorized staff viewers');
assert.ok(token.includes('if ($can_view_staff_transcript) $capability[$staff_channel] = array(\'subscribe\')'), 'staff note channel is subscribe-only to authorized staff');
const customerBranchStart = token.indexOf('$customer_can_publish =');
const customerBranchEnd = token.indexOf('$token = self::request_token($capability, $client_id, 3600000)', customerBranchStart);
assert.ok(customerBranchStart >= 0 && customerBranchEnd > customerBranchStart, 'customer capability block is bounded');
const customerBranch = token.slice(customerBranchStart, customerBranchEnd);
assert.ok(customerBranch.includes('$customer_channel') && customerBranch.includes('$agent_channel'), 'customer tokens retain only the existing public chat channels');
assert.ok(!customerBranch.includes('$staff_channel'), 'customer tokens are never granted the private-note staff channel');

// Add/edit/delete note and its audit row share the realtime outbox transaction.
const mutate = extract(ajax, 'function hck_ajax_mutate_internal_note(', 'function hck_ajax_edit_internal_note()', 'private-note edit/delete mutation');
assert.ok(mutate.includes("method_exists('HC_Realtime','publish_hck_note_event')") && mutate.includes('HC_Realtime::outbox_storage_ready()'), 'private-note edit/delete fails closed when staff sync storage is unavailable');
assert.ok(mutate.includes('foreach (array($tickets,$messages,$logs,$realtime_outbox) as $transaction_table)'), 'the HCK realtime outbox must be InnoDB before a note mutation starts');
const mutateQueue = mutate.indexOf('HC_Realtime::publish_hck_note_event($ticket_id,$message_id,$note_operation,$log_id,$uid,false)');
const mutateCommit = mutate.indexOf("$wpdb->query('COMMIT')");
assert.ok(mutateQueue > mutate.indexOf('$log_id = (int)$wpdb->insert_id') && mutateCommit > mutateQueue, 'edit/delete note invalidation is queued after its audit row but before COMMIT');
assert.ok(mutate.includes('HC_Realtime::hck_note_event_key($ticket_id,$log_id)') && mutate.includes('$event_id'), 'ambiguous note mutation commits verify the outbox event as well as note and audit state');
assert.ok(mutate.indexOf('HC_Realtime::schedule_outbox_flush()') > mutateCommit, 'edit/delete note delivery is scheduled only after commit confirmation');

const reply = extract(ajax, 'function hck_ajax_send_reply()', 'function hck_ajax_rate_ticket()', 'HCK reply/private-note handler');
assert.ok(reply.includes("method_exists('HC_Realtime','publish_hck_note_event')") && reply.includes('HC_Realtime::outbox_storage_ready()'), 'new private notes require ready realtime outbox storage');
const addQueue = reply.indexOf("HC_Realtime::publish_hck_note_event($ticket_id,$msg_id,'created',$reply_log_id,$user_id,false)");
const addCommit = reply.indexOf("$wpdb->query('COMMIT')");
assert.ok(addQueue > reply.indexOf('$reply_log_id = $reply_log_saved') && addCommit > addQueue, 'private note creation queues its content-free invalidation with the message and audit transaction');
assert.ok(reply.includes('HC_Realtime::hck_note_event_key($ticket_id,$reply_log_id)'), 'ambiguous private-note creation commits verify the invalidation outbox row');
assert.ok(reply.indexOf('HC_Realtime::schedule_outbox_flush()') > addCommit, 'private-note add event is dispatched only after the transaction commits');
assert.match(reply, /if \(!\$internal\)[\s\S]*hck_publish_saved_message_realtime/, 'public message events remain excluded for internal notes');

// Agent Desk consumes only the staff channel, then re-fetches the authorized detail snapshot.
const receive = extract(portal, 'function hckAgentReceive(', 'function connectHckAgentRealtime(', 'HCK Agent Desk realtime receive handler');
assert.ok(receive.includes("eventName==='hck.note.updated'&&channelName==='hck-staff-'+ticketId"), 'Agent Desk accepts note invalidation only from the ticket staff channel');
assert.ok(receive.includes('openHckPreviousTicket(ticketId,true)'), 'Agent Desk reloads the current HCK note/transcript detail after invalidation');
assert.ok(receive.includes('hckPrivateNoteSyncTimer'), 'bursts of note edits are briefly coalesced before reloading');
assert.ok(portal.includes('if(hckPrivateNoteSyncTimer){clearTimeout(hckPrivateNoteSyncTimer);hckPrivateNoteSyncTimer=null;}'), 'ticket channel teardown clears pending note refresh timers');

// A recovered visitor message must still notify from the normalized row, not an undefined local.
const poll = extract(portal, "async function pollHckAgentMessages(clientMessageId='')", 'function configureHckPreviousFallback()', 'HCK polling recovery');
assert.ok(poll.includes("String(row.content||'New message received')"), 'poll-based customer notifications use the normalized message content');
assert.doesNotMatch(poll, /String\(content\|\|/, 'polling no longer references the removed content local');

// Existing public delivery and customer polling continue to exclude private note content.
const publicRelay = extract(ajax, 'function hck_publish_saved_message_realtime(', 'function hck_internal_note_authorized(', 'saved public message realtime relay');
assert.ok(publicRelay.includes('if (!$row || !empty($row->is_internal)) return false'), 'saved-message relay refuses internal notes');
const pollEndpoint = extract(ajax, 'function hck_ajax_poll_new_messages()', '/**\n * Publish a public HCK message', 'HCK customer polling endpoint');
assert.ok(pollEndpoint.includes('if (!$is_staff && !empty($row->is_internal)) continue;'), 'customer polling filters private notes before response serialization');
assert.ok(customerJs.includes("if (eventName !== 'hck.message') return;") && !customerJs.includes('hck.note.updated'), 'customer realtime accepts only public message events and has no private-note invalidation handler');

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
assert.ok(comparePluginVersions(headerVersion, '0.1.198') >= 0, 'plugin version is at least v0.1.198');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.1.198 HCK private-note privacy and synchronization checks passed.');
