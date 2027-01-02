import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const live = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const integration = read('helpcenter-hck-platform/hck-ticket/hck-integration.php');
const r2 = read('helpcenter-hck-platform/hck-ticket/hck-r2-storage.php');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(headerVersion, /^\d+\.\d+\.\d+$/, 'plugin header uses a semantic version');
assert.match(runtimeVersion, /^\d+\.\d+\.\d+$/, 'runtime updater uses a semantic version');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the current plugin header');
const [major, minor, patch] = headerVersion.split('.').map(Number);
assert.ok(major > 0 || minor > 2 || (minor === 2 && patch >= 14), 'plugin remains at or above the v0.2.14 baseline');

function method(source, signature, nextSignature) {
  const start = source.indexOf(signature);
  assert.ok(start >= 0, signature + ' exists');
  const end = nextSignature ? source.indexOf(nextSignature, start + signature.length) : -1;
  assert.ok(!nextSignature || end > start, signature + ' is bounded');
  return source.slice(start, end > start ? end : undefined);
}

const context = method(live, 'private static function staged_upload_context($apply_timeout = true)', 'private static function staged_registry_table()');
assert.match(context, /!\(int\)\$ticket->assigned_agent_id && !in_array\(\(string\)\$ticket->status,array\('queued','converted'\),true\)/,
  'the original visitor session may access staged cleanup/metadata for an unassigned timeout-converted ticket');
assert.match(context, /if \(\$apply_timeout\) \$ticket = self::maybe_timeout\(\$ticket\)/,
  'the default stage/cancel context retains timeout evaluation while send can claim files before automatic conversion');
assert.match(context, /HC_AI_Platform::session_hash\(\$session\) !== \$ticket->session_hash/,
  'converted visitor recovery still requires the original session hash');

const prepareConversion = method(live, 'public static function prepare_staged_conversion_guard()', 'public static function staged_conversion_inflight($ticket_id)');
assert.match(prepareConversion, /self::staged_registry_install\(\) && self::staged_registry_cleanup_expired\(\)/,
  'staged registry schema/expiry preparation runs before the conversion transaction');
const conversionState = method(live, 'public static function staged_conversion_inflight($ticket_id)', 'private static function staged_registry_mark_ready($reservation, $path)');
assert.match(conversionState, /SHOW TABLES LIKE/,
  'the in-transaction conversion check verifies the already-prepared physical registry table without running schema DDL');
assert.doesNotMatch(conversionState, /self::staged_registry_install\(\)|self::staged_registry_cleanup_expired\(\)/,
  'the in-transaction conversion check performs no schema installation or cleanup DDL');
assert.match(conversionState, /status IN \('uploading','sending','deleting'\)/,
  'upload, send and cancel/delete operations all defer conversion while their leases are active');
assert.match(conversionState, /lease_until IS NOT NULL AND lease_until >= %s/,
  'only current in-flight leases block conversion; expired leases can be reconciled');
assert.match(conversionState, /return new WP_Error\('hc_stage_registry'/,
  'registry/query failures fail closed instead of assuming no active upload');

const stage = method(live, 'public static function stage_attachment()', 'public static function cancel_staged_attachment()');
const stageTransaction = stage.indexOf("START TRANSACTION");
const stageRowLock = stage.indexOf('FOR UPDATE', stageTransaction);
const reservation = stage.indexOf('staged_registry_reserve(', stageRowLock);
const stageCommit = stage.indexOf("COMMIT", reservation);
const writeR2 = stage.indexOf('hck_r2_put_file($stage_key', stageCommit);
const writeLocal = stage.indexOf('move_uploaded_file(', stageCommit);
assert.ok(stageTransaction >= 0 && stageRowLock > stageTransaction && reservation > stageRowLock && stageCommit > reservation,
  'staged reservation is committed under a lock on the exact HelpCenter conversation row');
assert.match(stage,/\$sender === 'visitor' && !\(int\)\$locked_ticket->assigned_agent_id && \(string\)\$locked_ticket->status !== 'queued'/,
  'the locked stage reservation repeats the existing queued/assigned visitor file-sharing rule');
assert.ok(writeR2 > stageCommit || writeLocal > stageCommit,
  'file bytes are written only after the ticket-locked reservation commits');
assert.match(stage, /in_array\(\(string\)\$locked_ticket->status,array\('closed','archived','converted','pending_email'\),true\)/,
  'the row is rechecked under lock so a stage request queued behind conversion cannot create a new reservation');
assert.match(stage, /hash_equals\(\(string\)\$locked_ticket->session_hash,HC_AI_Platform::session_hash\(\$session\)\)/,
  'the visitor session is revalidated while the conversation lock is held');

const convertStart = integration.indexOf('private static function convert_conversation(');
const convertEnd = integration.indexOf('/** Keep the original HelpCenter conversation closed', convertStart);
assert.ok(convertStart >= 0 && convertEnd > convertStart, 'transactional conversation conversion exists');
const convert = integration.slice(convertStart, convertEnd);
const prepareGuard = convert.indexOf('HC_Live_Support::prepare_staged_conversion_guard()');
const transactionStart = convert.indexOf("START TRANSACTION");
const convertRowLock = convert.indexOf('SELECT * FROM {$hc_table} WHERE id=%d FOR UPDATE');
const inflightCheck = convert.indexOf('HC_Live_Support::staged_conversion_inflight(');
const ticketInsert = convert.indexOf("$wpdb->insert($wpdb->prefix.'hck_tickets'");
assert.ok(prepareGuard >= 0 && prepareGuard < transactionStart,
  'staged registry schema/cleanup is prepared before the conversion transaction starts');
assert.ok(convertRowLock >= 0 && inflightCheck > convertRowLock && ticketInsert > inflightCheck,
  'conversion holds the HelpCenter row lock, checks staged operations, then creates the HCK ticket');
assert.match(convert, /if \(\$staged_inflight\)[\s\S]*staged_uploads_in_progress[\s\S]*Your conversation has not been converted/,
  'active staged operations return a retryable response and leave the original conversation untouched');
assert.match(convert, /self::linked\(\$hc_id, true\)/,
  'duplicate conversions recheck the durable ticket link under the same source-row lock');
assert.match(convert, /if \(\$existing\) \{[\s\S]*return self::response_for_link\(\$existing\)/,
  'a duplicate conversion returns the existing HCK ticket rather than creating another one');
assert.match(convert, /if \(\$conversion_commit_unconfirmed\) return new WP_Error\('conversion_commit_unconfirmed'/,
  'an unknown COMMIT outcome preserves copied files and requires a refresh before retry');
assert.match(convert, /if \(!\$preserve_copied_files\)[\s\S]*hck_cleanup_failed_agent_upload_file\(\$file\)/,
  'confirmed rollback cleans copied files through the reference-aware HCK cleanup helper');


const mirrorPreflight = convert.indexOf('$conversion_mirror_enabled =');
const mirrorTransactionTable = convert.indexOf('$conversion_transaction_tables[] = hck_cf_live_outbox_table()');
assert.ok(mirrorPreflight >= 0 && mirrorPreflight < transactionStart && mirrorTransactionTable > mirrorPreflight && mirrorTransactionTable < transactionStart,
  'enabled Cloudflare outbox storage is installed and included in the InnoDB conversion preflight before START TRANSACTION');
assert.match(convert, /if \(\$conversion_mirror_enabled\)[\s\S]*hck_cf_live_enqueue_record\('hck_attachment'/,
  'conversion snapshots are required only when Cloudflare live sync is enabled');
const noticeInsert = convert.indexOf("$system_saved=$wpdb->insert($wpdb->prefix.'hck_ticket_messages'");
const conversionCommit = convert.indexOf("if ($wpdb->query('COMMIT') === false)");
const mirrorQueue = convert.indexOf('$conversion_mirror_outbox_ids[]=(int)$queued;');
assert.ok(noticeInsert >= 0 && noticeInsert < conversionCommit,
  'the customer-facing HCK conversion notice is inserted inside the conversion transaction');
assert.ok(mirrorQueue > noticeInsert && mirrorQueue < conversionCommit,
  'all conversion mirror events are durably enqueued before COMMIT');
assert.match(convert, /SELECT id FROM \{\$wpdb->prefix\}hck_ticket_messages WHERE ticket_id=%d ORDER BY id ASC/,
  'the transaction snapshots every copied and conversion notice HCK message');
assert.match(convert, /SELECT id FROM \{\$wpdb->prefix\}hck_ticket_attachments WHERE ticket_id=%d ORDER BY id ASC/,
  'the transaction snapshots every copied HCK attachment');
assert.match(convert, /persisted_mirror_outbox_count[\s\S]*count\(\$conversion_mirror_outbox_ids\)/,
  'ambiguous COMMIT verification checks that every conversion outbox row persisted');
assert.match(convert, /persisted_system_message[\s\S]*\$system_message_id/,
  'ambiguous COMMIT verification includes the HCK customer-facing system notice');
assert.doesNotMatch(convert.slice(conversionCommit), /hck_cf_live_enqueue_record\(/,
  'conversion no longer relies on post-commit, best-effort Cloudflare snapshot enqueue');

const attachmentSource = method(integration, 'private static function attachment_source_available(', 'private static function attachment_source(');
assert.match(attachmentSource, /hck_r2_request\('HEAD'/,
  'R2 attachment availability uses a signed metadata-only HEAD request');
assert.match(attachmentSource, /wp_remote_retrieve_response_code\(\$response\)===200/,
  'only a confirmed R2 object is included as a transferable attachment');
const source = method(integration, 'private static function attachment_source(', 'private static function copy_attachment(');
assert.match(source, /file_put_contents\(\$tmp,\$bytes,LOCK_EX\)/,
  'R2 source is materialized once with a locked temp-file write');
assert.match(source, /\$written===false \|\| \$written!==strlen\(\$bytes\)/,
  'short or failed R2 temp writes are rejected');
assert.match(source, /@unlink\(\$tmp\)[\s\S]*return false/,
  'partial R2 temp files are removed immediately');
const copyStart = integration.indexOf('private static function copy_attachment(');
const copyEnd = integration.indexOf('\n\n}', copyStart);
assert.ok(copyStart >= 0 && copyEnd > copyStart, 'copy_attachment is bounded by the integration class end');
const copy = integration.slice(copyStart, copyEnd);
assert.match(copy, /\$size=filesize\(\$src\); if\(\$size===false\|\|\$size<0\)[\s\S]*@unlink\(\$src\)/,
  'unreadable/invalid source sizes clean up the conversion temp file');
assert.match(copy, /if \(!copy\(\$src,\$dest\)\) \{ if\(strpos\(\$src,get_temp_dir\(\)\)===0\)@unlink\(\$src\); return false; \}/,
  'local HCK copy failures remove their temporary source');
const timeline = method(integration, 'private static function build_timeline(', 'private static function copy_attachment(');
assert.match(timeline, /attachment_source_available\(\$m\)/,
  'timeline preflight no longer downloads R2 bytes into an abandoned temp file');
assert.doesNotMatch(timeline, /if \(self::attachment_source\(\$m\)\)/,
  'timeline preflight does not materialize an R2 source that copy_attachment will download again');

const send = method(live, 'public static function send_staged_message()', 'private static function cleanup_local_staged_attachments()');
assert.ok(send.includes('self::staged_upload_context(false)'),
  'staged send does not run the timeout conversion before it claims the selected files');
const sendTransaction = send.indexOf("START TRANSACTION");
const sendRowLock = send.indexOf('SELECT * FROM ".self::table()." WHERE id=%d FOR UPDATE',sendTransaction);
const sendClaim = send.indexOf('staged_registry_claim_send($registry)',sendRowLock);
const sendClaimCommit = send.indexOf("COMMIT",sendClaim);
assert.ok(sendTransaction >= 0 && sendRowLock > sendTransaction && sendClaim > sendRowLock && sendClaimCommit > sendClaim,
  'send claims all staged file tokens under the same ticket row lock as HCK conversion before writing bytes');
const restoreStart = live.indexOf('public static function restore_staged_attachments()');
const restoreEnd = live.indexOf('private static function staged_registry_mark_ready()', restoreStart);
const restore = live.slice(restoreStart, restoreEnd);
assert.match(restore, /'unsent_files'=>\$unsent/,
  'converted conversations return a separate read-only summary of ready files that were not sent');
assert.match(restore, /'files'=>array\(\),'unsent_files'=>\$unsent/,
  'converted staged files are not returned as sendable composer chips');
assert.match(restore, /sanitize_file_name[\s\S]*'size'=>max[\s\S]*'kind'=>sanitize_key/,
  'the converted summary exposes only safe filename/size/kind metadata');
const convertedResponseStart = restore.indexOf("self::send_json_success_fast(", restore.indexOf("if ((string)$ticket->status === 'converted')"));
const convertedResponseEnd = restore.indexOf("));", convertedResponseStart);
assert.ok(convertedResponseStart >= 0 && convertedResponseEnd > convertedResponseStart,
  'converted restore response payload exists');
const convertedResponse = restore.slice(convertedResponseStart, convertedResponseEnd + 3);
assert.doesNotMatch(convertedResponse, /'stored_path'\\s*=>|'path'\\s*=>/,
  'the converted JSON response never reveals filesystem paths or R2 keys');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(marker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget exists');
const script = ai.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(script, { filename: 'HC HCK conversion recovery widget.js' });
assert.match(script, /if\(status==='converted'\)restoreStagedSupportFiles\(\)/,
  'same-session timeout/agent conversion retrieves the unsent-file summary after showing the read-only banner');
assert.match(script, /if\(isConverted\|\|r\.data\.converted\)[\s\S]*stagedSupportFiles=\[\][\s\S]*renderConvertedUnsentAttachmentNotice/,
  'converted files are removed from the sendable composer and presented as an unsent notice');
assert.match(script, /note\.textContent='Not sent to your ticket: '/,
  'unsent filenames are rendered with textContent rather than interpreted as HTML');
assert.match(script, /Please attach them again in your HCK ticket portal/,
  'customer recovery copy explicitly directs the customer to reattach the unsent files in HCK');

const noticeStart = script.indexOf('function renderConvertedUnsentAttachmentNotice(files)');
const noticeEnd = script.indexOf('function supportUploadProgress(', noticeStart);
assert.ok(noticeStart >= 0 && noticeEnd > noticeStart, 'converted unsent-file notice renderer exists');
const noticeSource = script.slice(noticeStart, noticeEnd);
class FakeElement {
  constructor() { this.children = []; this.className = ''; this.textContent = ''; }
  querySelector() { return null; }
  appendChild(child) { this.children.push(child); return child; }
}
const banner = new FakeElement();
const fakeDocument = {
  getElementById(id) { return id === 'hc-ai-converted-banner' ? banner : null; },
  createElement() { return new FakeElement(); }
};
const noticeContext = { document: fakeDocument };
vm.runInNewContext(noticeSource, noticeContext);
noticeContext.renderConvertedUnsentAttachmentNotice([{ name: '<img src=x onerror=alert(1)>.pdf' }]);
assert.equal(banner.children.length, 1, 'a customer-visible notice is created for an unsent attachment');
assert.match(banner.children[0].textContent, /<img src=x onerror=alert\(1\)>\.pdf/,
  'untrusted attachment filenames remain literal text and cannot execute as markup');
assert.equal(banner.children[0].innerHTML, undefined, 'the notice never assigns HTML from an untrusted filename');

console.log('PASS: v0.1.211 conversion waits for active staging, preserves rollback/idempotency, avoids R2 temp leaks and clearly reports unsent customer attachments.');
