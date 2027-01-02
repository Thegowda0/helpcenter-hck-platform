import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const customerClose = read('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');
const phase2 = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');
const hckAjax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');

const closeStart = customerClose.indexOf('$close_error =');
const closeEnd = customerClose.indexOf('$messages = hck_get_messages', closeStart);
const close = customerClose.slice(closeStart, closeEnd);
assert.ok(close.includes('hck_phase2_tables_are_transactional') && close.indexOf('hck_phase2_tables_are_transactional') < close.indexOf("START TRANSACTION"), 'customer close verifies InnoDB for ticket, message and audit tables before beginning a transaction');
assert.ok(close.includes('hck_cf_live_outbox_table') && close.includes('hck_cf_live_is_enabled'), 'customer close includes the enabled Cloudflare outbox in its transactional preflight');
assert.ok(close.includes('$ticket_lock_error') && close.includes('could not be locked safely'), 'customer close distinguishes a database lock failure from a missing or ineligible ticket');
assert.ok(close.includes('hck_cf_live_enqueue_record($mirror_record[0],$mirror_record[1]) === false'), 'enabled Cloudflare close mirrors must be durably queued before commit');
assert.ok(close.includes('$ticket_verify_error') && close.includes('$message_verify_error') && close.includes('$log_verify_error'), 'customer close fails closed when any ambiguous-commit verification read errors');

const mergeStart = phase2.indexOf('function hck_phase2_merge_tickets(');
const mergeEnd = phase2.indexOf('\nfunction ', mergeStart + 20);
const merge = phase2.slice(mergeStart, mergeEnd < 0 ? phase2.length : mergeEnd);
assert.ok(merge.includes('hck_phase2_tables_are_transactional') && merge.includes('hck_ticket_attachments') && merge.includes('hck_ticket_reopen_requests'), 'merge preflights every transaction participant including attachments and pending reopen requests');
assert.ok(merge.includes('$source_log_id') && merge.includes('$target_log_id') && merge.includes('$verify_source_log_error') && merge.includes('$verify_target_log_error'), 'merge requires and verifies both audit log records');

assert.match(merge, /hck_get_ticket_user_id\(\$source\)\s*<=\s*0\s*&&\s*empty\(\$source->customer_email\)/,
  'a legacy customer_id-owned ticket is not misclassified as an unverified guest during merge');
assert.doesNotMatch(merge, /\(int\)\$source->user_id\s*===\s*0\s*&&\s*empty\(\$source->customer_email\)/,
  'merge guest classification does not ignore the legacy customer_id owner');


const conversionStart = integration.indexOf('private static function convert_conversation(');
assert.ok(conversionStart >= 0, 'HelpCenter follow-up conversion exists');
const conversionEnd = integration.indexOf('\n    private static function ', conversionStart + 30);
const conversion = integration.slice(conversionStart, conversionEnd < 0 ? integration.length : conversionEnd);
assert.ok(conversion.includes('hck_phase2_tables_are_transactional') && conversion.includes('hc_ai_escalations') && conversion.includes('hc_ai_escalation_messages') && conversion.includes('hck_hc_links'), 'conversion verifies InnoDB for both product transcripts and the cross-product link');
assert.ok(conversion.includes('$conversion_link_id') && conversion.includes('$conversion_source_message_id') && conversion.includes('$conversion_log_id'), 'conversion checks link, HelpCenter notice and HCK audit insert IDs');
assert.ok(conversion.includes("if ($wpdb->query('COMMIT') === false)") && conversion.includes('conversion_commit_unconfirmed') && conversion.includes('$persisted_ticket'), 'conversion verifies all durable markers after an ambiguous COMMIT response');
assert.ok(conversion.includes('$preserve_copied_files') && conversion.includes('if (!$preserve_copied_files)'), 'conversion never deletes copied attachment files when commit outcome cannot be verified');
assert.ok(conversion.includes("array('hck_log',(int)$conversion_log_id)"), 'conversion includes its HCK audit row in its in-transaction mirror event set');

const replyStart = hckAjax.indexOf('function hck_ajax_send_reply(');
const replyEnd = hckAjax.indexOf('\nfunction ', replyStart + 20);
const reply = hckAjax.slice(replyStart, replyEnd < 0 ? hckAjax.length : replyEnd);
const replyTxn = reply.indexOf("if ($wpdb->query('START TRANSACTION') === false)");
const replyLock = reply.indexOf('FOR UPDATE', replyTxn);
const replyDuplicateCheck = reply.indexOf('Recheck idempotency under the same ticket lock', replyLock);
const replyInsert = reply.indexOf('$message_inserted = $wpdb->insert', replyLock);
assert.ok(reply.includes('hck_phase2_tables_are_transactional') && reply.includes('hck_ticket_attachments') && reply.includes('hc_realtime_outbox'), 'HCK reply preflights ticket, message, attachment, Cloudflare and realtime delivery storage');
assert.ok(replyTxn >= 0 && replyLock > replyTxn && replyDuplicateCheck > replyLock && replyInsert > replyDuplicateCheck, 'reply locks the ticket and rechecks idempotency before inserting a message');
assert.ok(reply.includes('hck_user_can_handle_ticket($locked_ticket,$user_id)') && reply.includes('hck_get_ticket_user_id($locked_ticket)') && reply.includes('merged_into'), 'reply revalidates staff assignment, customer ownership and merged status inside the transaction');
assert.ok(reply.includes('$message_verify_error') && reply.includes('$persisted_message'), 'ambiguous reply commits verify the durable message before deciding whether uploaded files can be removed');

console.log('PASS: HCK customer close, merge, follow-up conversion and reply transaction guards');
