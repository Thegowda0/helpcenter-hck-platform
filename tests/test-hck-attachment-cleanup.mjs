import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const files = read('helpcenter-hck-platform/hck-ticket/hck-files.php');
const database = read('helpcenter-hck-platform/hck-ticket/hck-database.php');

const cleanupStart = ajax.indexOf('function hck_ajax_cleanup_orphan_attachments()');
const createStart = ajax.indexOf('// CREATE TICKET (customer)', cleanupStart);
assert.ok(cleanupStart >= 0 && createStart > cleanupStart, 'HCK orphan cleanup handler exists');
const cleanup = ajax.slice(cleanupStart, createStart);

assert.match(database, /cleanup_status VARCHAR\(16\) NOT NULL DEFAULT 'ready'/, 'attachment schema has a cleanup state');
assert.match(database, /cleanup_token VARCHAR\(64\) NOT NULL DEFAULT ''/, 'attachment cleanup uses a per-claim token');
assert.match(cleanup, /SET cleanup_status='deleting',cleanup_token=%s,cleanup_started_at=%s/, 'cleanup atomically claims stale uploads');
assert.match(cleanup, /AND message_id=0 AND created_at < %s/, 'cleanup only claims aged unlinked attachments');
assert.match(cleanup, /cleanup_started_at IS NULL OR cleanup_started_at < %s/, 'abandoned cleanup leases can be recovered');
assert.match(cleanup, /cleanup_status='deleting' AND cleanup_token=%s/, 'final row deletion uses the exact claim token');
assert.match(cleanup, /hck_cf_live_enqueue_tombstone\('hck_attachment'/, 'removed MySQL rows create D1 tombstones');
assert.match(cleanup, /if \(\$references === 0\)/, 'shared files are retained while another row references them');
assert.match(cleanup, /hck_r2_delete_object\(substr\(\(string\)\$row->file_path, 5\)\)/, 'R2 objects are removed before orphan rows');
assert.match(files, /cleanup_status.*!== 'ready'/, 'downloads are blocked while cleanup is in progress');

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

console.log('PASS: HCK attachment cleanup is race-safe, recoverable, and mirrored with tombstones');
