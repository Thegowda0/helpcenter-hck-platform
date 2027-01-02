import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const files = read('helpcenter-hck-platform/hck-ticket/hck-files.php');
const cron = read('helpcenter-hck-platform/hck-ticket/hck-cron.php');
const r2 = read('helpcenter-hck-platform/hck-ticket/hck-r2-storage.php');
const database = read('helpcenter-hck-platform/hck-ticket/hck-database.php');

const cleanupStart = files.indexOf('function hck_cleanup_orphan_attachment_batch(');
const cleanupEnd = files.indexOf('/** Continue large daily cleanups', cleanupStart);
assert.ok(cleanupStart >= 0 && cleanupEnd > cleanupStart, 'shared HCK orphan cleanup helper exists');
const cleanup = files.slice(cleanupStart, cleanupEnd);

assert.match(database, /cleanup_status VARCHAR\(16\) NOT NULL DEFAULT 'ready'/, 'attachment schema has a cleanup state');
assert.match(database, /cleanup_token VARCHAR\(64\) NOT NULL DEFAULT ''/, 'attachment cleanup uses a per-claim token');
assert.match(cleanup, /SET cleanup_status='deleting',cleanup_token=%s,cleanup_started_at=%s/, 'cleanup atomically claims stale uploads');
assert.match(cleanup, /message_id=0 AND created_at < %s/, 'cleanup only claims aged unlinked attachments');
assert.match(cleanup, /cleanup_started_at IS NULL OR cleanup_started_at < %s/, 'abandoned cleanup leases can be recovered');
const finalizeStart = files.indexOf('function hck_finalize_orphan_attachment_delete(');
const finalizeEnd = files.indexOf('function hck_cleanup_orphan_attachment_batch(', finalizeStart);
assert.ok(finalizeStart >= 0 && finalizeEnd > finalizeStart, 'atomic attachment row/tombstone finalizer exists');
const finalize = files.slice(finalizeStart, finalizeEnd);
assert.match(finalize, /cleanup_status='deleting' AND cleanup_token=%s/, 'final row deletion uses the exact claim token');
assert.match(cleanup, /if \(\$references === 0\)/, 'shared files are retained while another row references them');
assert.match(files, /function hck_attachment_storage_operation_lock_name\(\$att\)/, 'shared physical paths and R2 keys have a deterministic lock identity');
assert.match(files, /hck_object_' \. substr\(hash\('sha256', \$identity\), 0, 48\)/, 'object lock names stay within MySQL named-lock length limits');
assert.match(cleanup, /hck_acquire_attachment_storage_operation_lock\(\$storage_lock_name\)/, 'orphan cleanup serializes different attachment rows that share one object');
assert.match(cleanup, /finally \{[\s\S]*?hck_release_attachment_storage_operation_lock\(\$storage_lock_name\)/, 'the physical-object lock is released on every cleanup branch');
assert.match(cleanup, /SUBSTRING_INDEX\(SUBSTRING_INDEX\(SUBSTRING_INDEX\(file_path,'\?',1\),'#',1\),'\/',-1\)/, 'local reference checks compare resolved filenames rather than only stored URLs');
assert.match(cleanup, /BINARY file_path = BINARY %s/, 'R2 reference checks preserve case-sensitive object-key identity');
assert.match(cleanup, /!empty\(\$wpdb->last_error\) \|\| !is_numeric\(\$references_value\)/, 'orphan cleanup retains rows when a shared-reference count is non-numeric or unavailable');
assert.match(cleanup, /\$r2_key\s*=\s*substr\(\(string\) \$row->file_path, 5\)/, 'the claimed orphan row resolves its R2 object key');
assert.match(cleanup, /\$r2_deleted\s*=\s*hck_r2_delete_object\(\$r2_key\)/, 'R2 objects are removed before orphan rows');
assert.ok(cleanup.indexOf('hck_r2_untrack_staged($r2_key)') > cleanup.indexOf('hck_r2_delete_object($r2_key)'), 'R2 tracker rows are retired only after physical object deletion succeeds');
assert.match(cleanup, /if \(is_wp_error\(\$r2_deleted\)\)[\s\S]*?hck_release_attachment_cleanup_claim/, 'R2 deletion failure releases the claim and preserves the row');
assert.match(cleanup, /Refused unresolved local attachment path/, 'invalid or unresolved local paths are retained for diagnosis');
assert.match(finalize, /hck_cf_live_enqueue_tombstone\('hck_attachment'/, 'removed MySQL rows create D1 tombstones');
assert.match(finalize, /hck_attachment[^\n]*hck_cf_live_outbox_table|hck_cf_live_outbox_table\(\)/, 'Cloudflare outbox is included in attachment deletion readiness checks');
assert.match(finalize, /SHOW TABLE STATUS WHERE Name = %s[\s\S]*!== 'innodb'/, 'attachment and outbox tables must both be InnoDB for atomic deletion');
const transactionalDelete = finalize.lastIndexOf('$wpdb->query($delete_sql)');
assert.ok(finalize.indexOf("START TRANSACTION") < finalize.indexOf("hck_cf_live_enqueue_tombstone('hck_attachment'") && finalize.indexOf("hck_cf_live_enqueue_tombstone('hck_attachment'") < transactionalDelete && transactionalDelete < finalize.indexOf("$wpdb->query('COMMIT')"), 'tombstone is inserted before row deletion inside the same transaction');
assert.match(finalize, /if \(!\$live_enabled\)[\s\S]*\$wpdb->query\(\$delete_sql\)/, 'MySQL-only cleanup keeps the existing direct-delete path');
assert.match(finalize, /SELECT id FROM \{\$table\} WHERE id=%d LIMIT 1[\s\S]*SELECT record_type,record_id,payload_json FROM \{\$outbox\} WHERE id=%d LIMIT 1/, 'ambiguous commits verify both source-row removal and the exact durable tombstone outbox row');
assert.match(cleanup, /hck_finalize_orphan_attachment_delete\(\$table, \$row, \$id, \$token\)/, 'cleanup finalizes each row through the atomic mirror helper');
assert.match(cleanup, /if \(!hck_finalize_orphan_attachment_delete\([\s\S]*?hck_release_attachment_cleanup_claim\(\$table, \$id, \$token\)/, 'failed finalization releases the lease so the missing physical object can be retried promptly');
assert.match(finalize, /wp_schedule_single_event\(time\(\) \+ 15, 'hck_cf_live_flush_outbox'\)/, 'a committed tombstone explicitly schedules the durable outbox flusher');
assert.doesNotMatch(cleanup, /hck_cf_live_enqueue_tombstone/, 'cleanup no longer queues tombstones after the source row has already been deleted');

const failedUploadStart = ajax.indexOf('function hck_cleanup_failed_agent_upload_file(');
const failedUploadEnd = ajax.indexOf('\n    }\n}', failedUploadStart) + 6;
assert.ok(failedUploadStart >= 0 && failedUploadEnd > failedUploadStart, 'failed-upload cleanup helper exists');
const failedUploadCleanup = ajax.slice(failedUploadStart, failedUploadEnd);
assert.match(failedUploadCleanup, /!empty\(\$wpdb->last_error\)[\s\S]*storage object retained/, 'attachment-table lookup errors fail closed');
assert.match(failedUploadCleanup, /!empty\(\$wpdb->last_error\) \|\| !is_numeric\(\$references\)[\s\S]*storage object retained/, 'attachment-reference query errors and non-numeric counts fail closed');
assert.match(failedUploadCleanup, /!function_exists\('hck_r2_delete_staged_object'\)[\s\S]*object retained/, 'R2 cleanup never falls back to an unguarded physical delete');
assert.match(failedUploadCleanup, /hck_r2_delete_staged_object\(substr\(\$stored_path, 5\)\)/, 'R2 rollback cleanup uses the committed-reference-aware staged helper');

const ajaxStart = ajax.indexOf('function hck_ajax_cleanup_orphan_attachments()');
const ajaxEnd = ajax.indexOf('// CREATE TICKET (customer)', ajaxStart);
assert.ok(ajaxStart >= 0 && ajaxEnd > ajaxStart, 'administrator cleanup handler exists');
const ajaxCleanup = ajax.slice(ajaxStart, ajaxEnd);
assert.match(ajaxCleanup, /hck_cleanup_orphan_attachment_batch\(500, \$cutoff\)/, 'administrator cleanup uses the shared lease-safe batch');
assert.match(cron, /hck_cleanup_orphan_attachment_batch\(500\)/, 'daily cleanup uses the same safe batch');
assert.doesNotMatch(cron, /\$wpdb->delete\(\$wpdb->prefix \. 'hck_ticket_attachments'/, 'daily cleanup must not bypass cleanup leases');
assert.doesNotMatch(cron, /@unlink\(\$path\)/, 'daily cleanup must not unlink files through the old unsafe path');

const linkStart = ajax.indexOf('function hck_attach_uploads(');
const linkEnd = ajax.indexOf('// =============================================', linkStart);
assert.ok(linkStart >= 0 && linkEnd > linkStart, 'attachment linking helper exists');
const linker = ajax.slice(linkStart, linkEnd);
assert.equal((linker.match(/AND cleanup_status = 'ready'/g) || []).length, 2, 'both staged attachment claims reject cleanup-locked rows');

const uploadStart = ajax.indexOf('function hck_ajax_upload_temp()');
const uploadEnd = ajax.indexOf('// PREVIEW EMAIL TEMPLATE', uploadStart);
assert.ok(uploadStart >= 0 && uploadEnd > uploadStart, 'HCK temporary upload handler exists');
const upload = ajax.slice(uploadStart, uploadEnd);
assert.match(upload, /This ticket was merged and is read-only/, 'merged tickets reject staged uploads');
assert.match(upload, /!\$is_staff_upload && in_array\(\(string\)\$ticket->status, array\('closed', 'resolved'\), true\)/, 'customers cannot stage uploads for closed or resolved tickets');

assert.match(files, /cleanup_status.*!== 'ready'/, 'downloads are blocked while cleanup is in progress');
assert.match(r2, /function hck_r2_normalize_object_key\(\$key\)/, 'R2 object keys are centrally validated');
assert.match(r2, /strlen\(\$key\) > 1024/, 'R2 object keys respect the S3 key-size limit');
assert.match(r2, /\$segment === '\.\.'/, 'R2 object keys reject traversal segments');
assert.match(r2, /\$key = hck_r2_normalize_object_key\(\$key\)/, 'all signed R2 requests validate their object key');
assert.match(r2, /hck_attachment_path\(\$row\)/, 'HCK migration uses the canonical protected local path resolver');
assert.match(r2, /cleanup_status='ready' ORDER BY id ASC LIMIT %d/, 'R2 migration skips attachments under cleanup');
assert.match(r2, /'cleanup_status'=>'ready'/, 'R2 migration rechecks cleanup state when switching the row');
assert.match(r2, /\$key='hck-tickets\/'\.basename\(\$local\)/, 'HCK R2 migration derives the object key from its verified local file');
assert.doesNotMatch(r2.slice(r2.indexOf('function hck_r2_migrate_batch(')), /\$key='hck-tickets\/'\.\$base/, 'HCK R2 migration does not use the removed, untrusted basename variable');
assert.match(r2, /is_file\(\$candidate\)\s*&&\s*is_readable\(\$candidate\)/, 'HelpCenter migration only uploads regular files');

console.log('PASS: HCK attachment authorization, lease cleanup, scheduled cleanup and R2 integrity guards');
