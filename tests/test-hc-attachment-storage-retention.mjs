import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const support = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const r2 = read('helpcenter-hck-platform/hck-ticket/hck-r2-storage.php');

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

const cleanup = method(support, 'cleanup_attachments');
const signedVerify = method(support, 'verify_preview_signature');
const download = method(support, 'download_attachment');
const stageContext = method(support, 'staged_upload_context');
const migration = method(r2, 'hck_r2_migrate_batch');

assert.match(signedVerify, /\$expires < time\(\)/, 'signed attachment links expire');
assert.match(signedVerify, /hash_hmac\('sha256',[\s\S]*?wp_salt\('auth'\)/, 'signed links use an HMAC tied to the site auth salt');
assert.match(signedVerify, /\^v:\[a-f0-9\]\{32,64\}\$/, 'visitor links require a valid session-hash format');
assert.match(download, /hash_equals\(\(string\)\$row->session_hash, substr\(\$viewer, 2\)\)/, 'visitor downloads are bound to the ticket session');
const agentAttachmentAccess = method(support, 'can_view_signed_agent_attachment');
assert.match(agentAttachmentAccess, /assigned_agent_id\?\?0\)===\$viewer_id/,
  'agent downloads require current ticket assignment through the shared attachment-access policy');
assert.match(agentAttachmentAccess, /closed_by_agent_id\?\?0\)===\$viewer_id/,
  'closed-ticket downloads require the closing agent or a current supervisor');
assert.match(stageContext, /HC_AI_Platform::session_hash\(\$session\) !== \$ticket->session_hash/, 'staged customer uploads require the correct ticket session');
assert.match(stageContext, /\(int\)\$ticket->assigned_agent_id !== get_current_user_id\(\)/, 'staged agent uploads require current assignment');

assert.match(cleanup, /array\('id'=>\(int\)\$row->id, 'attachment_path'=>\$stored_reference\)/, 'retention clears only the exact attachment path it physically deleted');
assert.match(cleanup, /\$attachment_updated === 1[\s\S]*?hck_cf_live_enqueue_record\('hc_message'/, 'retention mirrors a successful compare-and-set path update');
assert.match(cleanup, /if \(!empty\(\$wpdb->last_error\) \|\| !is_array\(\$referenced_rows\)\)/, 'orphan sweep checks the reference query result');
assert.match(cleanup, /Skipped the local orphan sweep because the attachment reference query failed/, 'database errors skip filesystem orphan deletion');
assert.match(cleanup, /else \{[\s\S]*?\$base_real = \$base \? realpath\(\$base\) : false;[\s\S]*?foreach \(glob\(trailingslashit\(\$base_real\)/, 'local orphan deletion runs only after a successful reference query and canonicalizes the private storage root');
assert.match(cleanup, /self::acquire_attachment_storage_operation_lock\(\$real_file\)/, 'orphan deletion shares the storage-object lock with downloads');
assert.match(cleanup, /finally[\s\S]*?self::release_attachment_storage_operation_lock\(\$real_file\)/, 'orphan deletion releases the shared lock even when a candidate is skipped');
assert.match(cleanup, /is_link\(\$file\)/, 'orphan deletion skips symlink candidates');

assert.match(migration, /\$key='helpcenter\/messages\/'\.\(int\)\$row->id\.'\/attachment'/, 'HelpCenter migration uses a unique per-message R2 object key');
assert.match(migration, /array\('id'=>\(int\)\$row->id,'attachment_path'=>\$source_path\)/, 'HelpCenter migration compares the exact source path before updating');
assert.match(migration, /if\(\$changed===1\)[\s\S]*?hck_cf_live_enqueue_record\('hc_message'/, 'HelpCenter R2 migration refreshes the hc_message Cloudflare mirror');
assert.match(migration, /SELECT COUNT\(\*\) FROM \{\$hc_table\} WHERE attachment_path=%s/, 'failed compare-and-set checks whether the new R2 object is referenced');
assert.match(migration, /\$references===0[\s\S]*?hck_r2_delete_staged_object\(\$key\)/, 'unreferenced R2 objects are removed only after the shared staged-reference guard rechecks both products following a concurrent retention change');
assert.doesNotMatch(migration, /hck_r2_delete_object\(\$key\)/, 'migration cleanup never bypasses the cross-product reference guard');
const referenceState = method(r2, 'hck_r2_staged_reference_state');
assert.match(referenceState, /hc_ai_escalation_messages[\s\S]*hck_ticket_attachments/, 'migration cleanup checks both HelpCenter and HCK attachment references');
assert.match(migration, /if\(\$changed===1\)[\s\S]*?hck_cf_live_enqueue_record\('hck_attachment'/, 'HCK R2 migration refreshes the hck_attachment Cloudflare mirror');

console.log('PASS: HelpCenter attachment authorization, retention races, fail-closed cleanup and R2 mirror parity');
