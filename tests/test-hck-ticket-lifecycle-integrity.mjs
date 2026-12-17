import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const customerClose = read('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');
const phase2 = read('helpcenter-hck-platform/hck-ticket/hck-phase2.php');

function fn(source, name, prefix = 'function ') {
  const start = source.indexOf(prefix + name + '(');
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf('\\n' + prefix + name, start + 1);
  return source.slice(start, next < 0 ? source.length : next);
}

const closeStart = customerClose.indexOf('$close_error =');
const closeEnd = customerClose.indexOf('$messages = hck_get_messages', closeStart);
const close = customerClose.slice(closeStart, closeEnd);
assert.ok(close.includes('hck_phase2_tables_are_transactional') && close.indexOf('hck_phase2_tables_are_transactional') < close.indexOf("START TRANSACTION"), 'customer close verifies InnoDB for ticket, message and audit tables before beginning a transaction');
assert.ok(close.includes('hck_cf_live_outbox_table') && close.includes('hck_cf_live_is_enabled'), 'customer close includes the enabled Cloudflare outbox in its transactional preflight');
assert.ok(close.includes('$ticket_lock_error') && close.includes('could not be locked safely'), 'customer close distinguishes a database lock failure from a missing or ineligible ticket');
assert.ok(close.includes('hck_cf_live_enqueue_record($mirror_record[0],$mirror_record[1]) === false'), 'enabled Cloudflare close mirrors must be durably queued before commit');
assert.ok(close.includes('$ticket_verify_error') && close.includes('$message_verify_error') && close.includes('$log_verify_error'), 'customer close fails closed when any ambiguous-commit verification read errors');

const mergeStart = phase2.indexOf('function hck_phase2_merge_tickets(');
const mergeEnd = phase2.indexOf('\\nfunction ', mergeStart + 20);
const merge = phase2.slice(mergeStart, mergeEnd < 0 ? phase2.length : mergeEnd);
assert.ok(merge.includes('hck_phase2_tables_are_transactional') && merge.includes('hck_ticket_attachments') && merge.includes('hck_ticket_reopen_requests'), 'merge preflights every transaction participant including attachments and pending reopen requests');
assert.ok(merge.includes('$source_log_id') && merge.includes('$target_log_id') && merge.includes('$verify_source_log_error') && merge.includes('$verify_target_log_error'), 'merge requires and verifies both audit log records');

const conversionStart = integration.indexOf('private static function convert_conversation(');
assert.ok(conversionStart >= 0, 'HelpCenter follow-up conversion exists');
const conversionEnd = integration.indexOf('\\n    private static function ', conversionStart + 30);
const conversion = integration.slice(conversionStart, conversionEnd < 0 ? integration.length : conversionEnd);
assert.ok(conversion.includes('hck_phase2_tables_are_transactional') && conversion.includes('hc_ai_escalations') && conversion.includes('hc_ai_escalation_messages') && conversion.includes('hck_hc_links'), 'conversion verifies InnoDB for both product transcripts and the cross-product link');
assert.ok(conversion.includes('$conversion_link_id') && conversion.includes('$conversion_source_message_id') && conversion.includes('$conversion_log_id'), 'conversion checks link, HelpCenter notice and HCK audit insert IDs');
assert.ok(conversion.includes("if ($wpdb->query('COMMIT') === false)") && conversion.includes('conversion_commit_unconfirmed') && conversion.includes('$persisted_ticket'), 'conversion verifies all durable markers after an ambiguous COMMIT response');
assert.ok(conversion.includes('$preserve_copied_files') && conversion.includes('if (!$preserve_copied_files)'), 'conversion never deletes copied attachment files when commit outcome cannot be verified');
assert.ok(conversion.includes('hck_cf_live_enqueue_record(\\'hck_log\\', $conversion_log_id)'), 'conversion mirrors its checked HCK audit row after commit');

console.log('PASS: HCK customer close, merge and HelpCenter follow-up conversion transaction guards');
