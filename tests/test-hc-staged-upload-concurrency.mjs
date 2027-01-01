import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const support = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const widget = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const agent = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const customerSend = widget.slice(widget.indexOf('function saveSupportMessage(entry)'), widget.indexOf('function retrySupportMessage('));
const agentSend = agent.slice(agent.indexOf('function saveAgentMessage(entry)'), agent.indexOf('function retryAgentSave('));

function method(source, name) {
  const start = source.indexOf('function ' + name + '(');
  assert.ok(start >= 0, name + ' exists');
  const boundaries = [
    source.indexOf('\n    public static function ', start + 10),
    source.indexOf('\n    private static function ', start + 10),
    source.indexOf('\n    protected static function ', start + 10),
  ].filter(index => index >= 0);
  return source.slice(start, boundaries.length ? Math.min(...boundaries) : source.length);
}

const reserve = method(support, 'staged_registry_reserve');
const adopt = method(support, 'staged_registry_adopt_legacy');
const cleanup = method(support, 'staged_registry_cleanup_expired');
const cleanupLocal = method(support, 'cleanup_local_staged_attachments');
const cleanupStaged = method(support, 'cleanup_staged_attachments');
const attachmentCleanup = method(support, 'cleanup_attachments');
const stage = method(support, 'stage_attachment');
const cancel = method(support, 'cancel_staged_attachment');
const send = method(support, 'send_staged_message');

const widgetStart = widget.indexOf('function uploadSupportFiles(files)');
assert.ok(widgetStart >= 0, 'customer support upload function exists');
const widgetEnd = widget.indexOf('\n if(attachBtn&&fileInput)', widgetStart + 20);
const widgetUpload = widget.slice(widgetStart, widgetEnd > widgetStart ? widgetEnd : undefined);

const agentStart = agent.indexOf('const uploadIds=files.map', agent.indexOf('var stagedAgentFiles'));
assert.ok(agentStart >= 0, 'Agent Desk upload flow generates stable per-file request IDs');
const agentEnd = agent.indexOf('\n   next();', agentStart);
const agentUpload = agent.slice(agentStart, agentEnd > agentStart ? agentEnd : undefined);

// The registry is the durable source of truth; transients are a reconstructable UI cache.
assert.match(support, /CREATE TABLE \{\$table\}[\s\S]*UNIQUE KEY scope_slot \(scope_hash,scope_slot\)/, 'there is one atomic slot per upload within the ticket/owner scope');
assert.match(support, /UNIQUE KEY scope_client \(scope_hash,client_upload_hash\)/, 'each retry key maps to at most one reservation');
assert.match(support, /KEY status_expiry \(status,expires_at,lease_until\)/, 'stale reservation cleanup has an expiry index');

// Reservation checks and insertion are serialized across PHP workers and tabs.
assert.match(reserve, /GET_LOCK\(%s, 5\)/, 'slot reservation acquires a short per-owner database lock');
assert.match(reserve, /SELECT COUNT\(\*\) FROM \{\$table\} WHERE scope_hash=%s AND expires_at >= %s/, 'slot reservation counts all non-expired states');
assert.match(reserve, /\(int\)\$active_count >= \$maximum/, 'configured maximum is enforced against the durable row count');
assert.match(reserve, /finally[\s\S]*RELEASE_LOCK\(%s\)/, 'database lock is always released, including early returns');
assert.match(reserve, /SELECT \* FROM \{\$table\} WHERE scope_hash=%s AND client_upload_hash=%s/, 'same client upload ID returns the existing reservation');
assert.match(reserve, /\$existing->status === 'ready'[\s\S]*'kind'=>'existing'/, 'only completed ready reservations are returned as reusable upload results');
assert.match(reserve, /hc_stage_idempotency_conflict[\s\S]*file_size[\s\S]*original_name[\s\S]*mime_type[\s\S]*file_kind/, 'same client request ID cannot silently map to a different file');

// Upgrade-time transient adoption must use the same lock and preserve prior uploads.
assert.match(adopt, /GET_LOCK\(%s, 5\)/, 'legacy transient adoption shares the reservation lock');
assert.match(adopt, /RELEASE_LOCK\(%s\)/, 'legacy adoption releases its lock in finally');
assert.match(adopt, /!empty\(\$record\['registry_version'\]\)/, 'expired v0.1.100 transients cannot be re-adopted');
assert.match(adopt, /client_message_id=%s LIMIT 1/, 'already-committed legacy attachment retries are not counted again');
assert.match(adopt, /for \(\$slot=0; \$slot<3; \$slot\+\+\)/, 'legacy staged files are preserved within the historical three-file hard cap');
assert.match(adopt, /WHERE token=%s AND ticket_id=%d AND owner_hash=%s/, 'adoption verifies token ownership, not token alone');

// New upload requests reserve a DB slot before bytes are written and can return
// the same token after a response-loss retry.
assert.match(stage, /client_upload_id/ , 'stage endpoint accepts a stable browser request ID');
assert.ok(stage.indexOf('staged_registry_reserve(') < stage.indexOf('hck_r2_put_file($stage_key'), 'reservation exists before an R2 file write');
assert.ok(stage.indexOf('staged_registry_reserve(') < stage.indexOf('move_uploaded_file($file'), 'reservation exists before a local file move');
assert.match(stage, /staged_registry_mark_ready\(\$reservation,\$path\)/, 'only complete file writes transition an upload to ready');
assert.match(stage, /staged_registry_release_uploading\(\$token\)/, 'failed or interrupted uploads release only their uploading reservation');
assert.match(stage, /\$reservation\['kind'\] \?\? ''\) === 'existing'/, 'a retry reuses the existing database reservation and token');

// Send and cancel are exclusive state transitions. A lost transient can be
// rebuilt from SQL, and a failed/aborted send leaves its token ready to retry.
assert.match(send, /staged_registry_get\(\$token,\(int\)\$ticket->id,\$owner\)/, 'send resolves the scoped durable registry row');
assert.match(send, /if\(\$registry\)\$record=self::staged_registry_record\(\$registry,\$owner\)/, 'database metadata overrides a stale transient');
assert.match(send, /staged_registry_claim_send\(\$registry\)/, 'only one request can claim a staged file for sending');
assert.match(send, /if\(count\(\$tokens\)>3\)/, 'previously staged files can still be sent after the configured upload cap is reduced');
assert.match(send, /register_shutdown_function[\s\S]*staged_registry_release_send/, 'an interrupted send releases unfinished claims');
assert.match(send, /if\(\$already_finalized\)/, 'lost-response retries detect their already committed attachment');
assert.match(send, /\$stage_send_finished=true[\s\S]*send_json_success_fast/, 'successful sends do not have shutdown release their completed state');
assert.match(cancel, /staged_registry_claim_delete\(\$registry\)/, 'cancel and send cannot delete the same staged object concurrently');
assert.match(cancel, /staged_registry_release_delete\(\$token\)/, 'failed deletion releases its cancel claim for retry');
assert.match(cancel, /staged_registry_delete\(\$token,\(int\)\$ticket->id,\$owner\)/, 'successful cancel removes only the scoped registry record');
assert.match(cancel, /Cancel is idempotent[\s\S]*already removed or expired/, 'a lost cancel response can be safely retried without resurrecting the chip');
assert.match(cleanup, /status='ready' AND expires_at < %s/, 'ready reservations expire and release their DB slot');
assert.match(cleanup, /status IN \('uploading','sending','deleting'\)[\s\S]*lease_until < %s/, 'abandoned in-flight reservations are reclaimed only after their lease');

// Local staged-file cleanup must use durable registry ownership, not file age alone.
assert.match(cleanupLocal, /!self::staged_registry_cleanup_expired\(\)/, 'local cleanup stops when stale reservation reconciliation fails');
assert.match(cleanupLocal, /SELECT stored_name,stored_path FROM \{\$table\}/, 'local cleanup loads stored filenames and paths from durable reservations');
assert.match(cleanupLocal, /status='ready' AND expires_at >= %s/, 'unexpired ready uploads remain protected');
assert.match(cleanupLocal, /status IN \('uploading','sending','deleting'\)[\s\S]*lease_until IS NOT NULL AND lease_until >= %s/, 'active upload, send and delete leases remain protected');
assert.match(cleanupLocal, /!empty\(\$wpdb->last_error\) \|\| !is_array\(\$rows\)[\s\S]*return false;/, 'reservation-query errors fail closed without unlinking');
assert.match(cleanupLocal, /isset\(\$protected\[\$name\]\)/, 'registered local files are excluded from deletion');
assert.match(cleanupLocal, /realpath\(\$dir\)[\s\S]*is_link\(\$file\)[\s\S]*realpath\(\$file\)/, 'cleanup is confined to canonical private files and skips symlinks');
assert.match(cleanupLocal, /@filemtime\(\$real_file\)[\s\S]*@unlink\(\$real_file\)/, 'only unregistered files older than the retention threshold are removed');
assert.match(cleanupStaged, /self::cleanup_local_staged_attachments\(\)/, 'scheduled cleanup uses the registry-aware local sweeper');
assert.match(attachmentCleanup, /self::cleanup_local_staged_attachments\(\)/, 'retention cleanup uses the same registry-aware local sweeper');
assert.doesNotMatch(cleanupStaged, /foreach\(glob\(\$dir.*@unlink/s, 'scheduled cleanup no longer deletes local staged files by age alone');

// Both browser composers reuse one ID across transport retries; they do not
// create a second staged file when the first response was lost.
assert.match(widgetUpload, /uploadId:newId\(\)/, 'customer widget creates one ID per selected file');
assert.match(widgetUpload, /append\('client_upload_id',item\.uploadId\)/, 'customer widget sends the stable ID');
assert.match(widgetUpload, /retrySameUpload/, 'customer widget retries the same ID after a transport/409 error');
assert.match(widgetUpload, /uploadOne\(item,attempt\+1\)/, 'customer retry reuses the same file and request ID');
assert.match(agentUpload, /uploadIds=files\.map/, 'Agent Desk creates one ID per selected file');
assert.match(agentUpload, /append\('client_upload_id',uploadId\)/, 'Agent Desk sends the stable ID');
assert.match(agentUpload, /retrySameUpload/, 'Agent Desk retries the same ID after a transport/409 error');
assert.match(agentUpload, /uploadOne\(file,true,uploadId,attempt\)/, 'Agent Desk nonce refresh keeps the same request ID');
assert.match(agentUpload, /uploadOne\(file,nonceRetried,uploadId,attempt\+1\)/, 'Agent Desk transport retry keeps the same request ID');
assert.match(widgetUpload, /attempt<8/, 'customer upload retries through a longer bounded completion window');
assert.match(widget, /stagedSupportFiles\.splice\(Math\.min\(idx,stagedSupportFiles\.length\),0,item\)[\s\S]*Could not confirm file removal/, 'customer composer restores a chip when cancellation is rejected or uncertain');
assert.match(agent, /stagedAgentFiles\.splice\(Math\.min\(index,stagedAgentFiles\.length\),0,f\)[\s\S]*post\(\) already reports the removal failure through the toast host/, 'Agent Desk restores a chip and reports uncertain cancellation through the shared toast system');
assert.match(agentUpload, /attempt<8/, 'Agent Desk upload retries through a longer bounded completion window');
assert.match(widget, /var ticketId=Number\(currentTicket\.id\),stagedFiles=stagedSupportFiles\.slice\(\),tokens=stagedFiles\.map/, 'customer send snapshots attachment chips before clearing the composer');
assert.match(widget, /var entry=\{ticketId:ticketId,clientId:clientId,message:message,tokens:tokens,stagedFiles:stagedFiles/, 'customer pending send keeps the original attachment snapshot for retries');
assert.match(customerSend, /!entry\.message&&entry\.stagedFiles[\s\S]*stagedSupportFiles\.push\(file\)[\s\S]*stagedSupportRender\(\)/, 'attachment-only customer failures restore chips and allow a new safe retry');
assert.match(agent, /let entry=\{ticketId:ticketId,clientId:clientId,text:text,ids:ids\.slice\(\),stagedFiles:stagedAgentFiles\.slice\(\)/, 'Agent Desk send captures attachment chips before leaving the composer');
assert.match(agentSend, /!entry\.text&&entry\.stagedFiles[\s\S]*restoreUnconfirmedAgentAttachments\(entry\)/, 'attachment-only Agent Desk failures use selective idempotent recovery');
assert.match(agent, /function restoreUnconfirmedAgentAttachments\(entry\)[\s\S]*Number\(node\.dataset\.messageId\)>0&&node\.dataset\.orderPending!==\'1\'[\s\S]*restored\.push\(file\)[\s\S]*renderAgentStaged\(\)/, 'already-confirmed files remain in the transcript while unconfirmed chips return to the composer');

console.log('PASS: HelpCenter staged upload atomic limits, upgrade adoption, retry idempotency, send/cancel exclusivity and lost-transient recovery');
