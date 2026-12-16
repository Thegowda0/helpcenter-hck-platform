import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');

const cleanupStart = ajax.indexOf('function hck_ajax_cleanup_orphan_attachments()');
const createStart = ajax.indexOf('// CREATE TICKET (customer)', cleanupStart);
assert.ok(cleanupStart >= 0 && createStart > cleanupStart, 'HCK orphan cleanup handler exists');
const cleanup = ajax.slice(cleanupStart, createStart);
assert.match(cleanup, /WHERE message_id=0 AND created_at < %s/, 'cleanup includes unlinked uploads bound to an existing ticket');
assert.match(cleanup, /strpos\(\(string\)\$row->file_path, 'r2:\/\/'\)/, 'cleanup distinguishes R2-backed objects');
assert.match(cleanup, /hck_r2_delete_object\(substr\(\(string\)\$row->file_path, 5\)\)/, 'R2 objects are deleted before orphan database rows');
assert.match(cleanup, /if \(is_wp_error\(\$r2_deleted\)\)[\s\S]*?continue;/, 'failed R2 deletes preserve the database row for retry');
assert.match(cleanup, /if \(\$references === 0\)/, 'shared files are retained while another attachment row references them');

const uploadStart = ajax.indexOf('function hck_ajax_upload_temp()');
const uploadEnd = ajax.indexOf('// PREVIEW EMAIL TEMPLATE', uploadStart);
assert.ok(uploadStart >= 0 && uploadEnd > uploadStart, 'HCK temporary upload handler exists');
const upload = ajax.slice(uploadStart, uploadEnd);
assert.match(upload, /This ticket was merged and is read-only/, 'merged tickets reject staged uploads');
assert.match(upload, /!\$is_staff_upload && in_array\(\(string\)\$ticket->status, array\('closed', 'resolved'\), true\)/, 'customers cannot stage uploads for closed or resolved tickets');
assert.match(upload, /hck_r2_delete_object\(substr\(\(string\)\$up\['file_path'\], 5\)\)/, 'failed registration rolls back uploaded R2 objects');
console.log('PASS: HCK orphan cleanup covers ticket-bound local/R2 uploads and rejects invalid ticket upload states');
