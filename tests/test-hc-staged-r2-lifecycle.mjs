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

const track = method(r2, 'hck_r2_track_staged');
const refresh = method(r2, 'hck_r2_refresh_staged_lease');
const untrack = method(r2, 'hck_r2_untrack_staged');
const deleteStaged = method(r2, 'hck_r2_delete_staged_object');
const referenceState = method(r2, 'hck_r2_staged_reference_state');
const cleanup = method(r2, 'hck_r2_cleanup_staged');
const installer = method(r2, 'hck_r2_staged_table_install');
const migration = method(r2, 'hck_r2_migrate_batch');
const stage = method(support, 'stage_attachment');
const cancel = method(support, 'cancel_staged_attachment');
const send = method(support, 'send_staged_message');
const legacyUpload = method(support, 'upload_attachment');
const sendReference = method(support, 'staged_attachment_reference_state');

assert.match(r2, /CREATE TABLE \{\$table\}[\s\S]*UNIQUE KEY object_hash \(object_hash\)/, 'staged-object tracker has one durable row per object key');
assert.match(installer, /get_option\('hck_r2_staged_schema_version',[\s\S]*SHOW TABLES LIKE/, 'schema marker is rechecked against the physical tracker table');
assert.match(r2, /KEY status_created \(status,created_at\)/, 'cleanup queue has a bounded status/date index');
assert.match(track, /INSERT INTO \{\$table\}[\s\S]*ON DUPLICATE KEY UPDATE/, 'per-object registration is atomic under concurrent uploads');
assert.match(track, /VALUES \(%s,%s,'staged',%s,NULL,NULL,NULL\)/, 'unleased tracker rows use a literal SQL NULL rather than an empty datetime');
assert.match(track, /SELECT status FROM \{\$table\}/, 'tracking confirms the row was not already claimed for deletion');
assert.match(refresh, /lease_until/ , 'active staged sends extend an explicit cleanup lease');
assert.match(untrack, /\$wpdb->delete\(hck_r2_staged_table\(\)/, 'untracking removes one object row without a shared-array read/modify/write');
assert.match(deleteStaged, /hck_r2_staged_reference_state\(\$key\)/, 'direct staged-object deletion verifies committed references first');
assert.match(deleteStaged, /\$reference_state === null[\s\S]*new WP_Error/, 'uncertain reference checks retain the staged object');
assert.match(deleteStaged, /\$reference_state === true[\s\S]*hck_r2_untrack_staged\(\$key\)[\s\S]*return true/, 'committed objects are untracked but never physically deleted');
assert.match(deleteStaged, /\$reference_state === true[\s\S]*return true[\s\S]*\$result = hck_r2_delete_object\(\$key\)[\s\S]*hck_r2_untrack_staged\(\$key\)/, 'only the non-null, non-referenced state reaches physical deletion before untracking');
assert.match(referenceState, /hc_ai_escalation_messages[\s\S]*hck_ticket_attachments/, 'cleanup checks both HelpCenter and HCK committed references');
assert.match(referenceState, /if \(!empty\(\$wpdb->last_error\)\) return null/, 'reference-query errors fail closed');
assert.match(referenceState, /SELECT COUNT\(\*\) FROM \{\$table\}[\s\S]*!is_numeric\(\$found\)/, 'reference checks distinguish a real zero count from invalid or missing database results');
assert.match(cleanup, /get_option\('hck_r2_staged_objects', null\)/, 'pre-v0.1.99 legacy option entries are imported');
assert.match(cleanup, /if \(!hck_r2_track_staged\(\(string\)\$key, 0, \(int\)\$created\)\)/, 'legacy tracker is retained when any import row fails');
assert.match(cleanup, /delete_option\('hck_r2_staged_objects'\)/, 'legacy shared option is retired only after successful import');
assert.match(cleanup, /status='deleting'/, 'cleanup claims expired objects before checking/deleting them');
assert.match(cleanup, /\$reference_state === null[\s\S]*hck_r2_release_staged_claim/, 'reference-query failures release the claim without deleting an object');
assert.match(cleanup, /\$reference_state === true[\s\S]*\$wpdb->delete\(\$table/, 'committed objects are untracked but never deleted');
assert.match(cleanup, /hck_r2_delete_object\(\(string\)\$row->object_key\)/, 'only confirmed-unreferenced objects are physically deleted');
assert.match(cleanup, /is_wp_error\(\$result\)[\s\S]*hck_r2_release_staged_claim/, 'failed R2 deletes remain retryable');
assert.match(cleanup, /hck_r2_cleanup_staged_event/, 'large staged-object backlogs schedule bounded continuation batches');
assert.match(track, /lease_until=IF\(status='staged' AND lease_until IS NULL,NULL,lease_until\)/, 'an unleased duplicate registration never clears an existing active lease');
assert.ok(migration.indexOf('hck_r2_track_staged($key,2*HOUR_IN_SECONDS)') < migration.indexOf('hck_r2_put_file($key'), 'HCK migration registers an object before PUT');
assert.match(migration, /hck_r2_untrack_staged\(\$key\)/, 'HCK migration releases its tracker only after a successful row update');
assert.match(migration, /\$references===0[\s\S]*hck_r2_delete_staged_object\(\$key\)/,
  'a HelpCenter migration compare-and-set race rechecks both products before deleting the new R2 object');
assert.doesNotMatch(migration, /hck_r2_delete_object\(\$key\)/,
  'migration race cleanup never bypasses the shared committed-reference checker');
assert.match(migration, /hck_r2_track_staged\(\$key,2\*HOUR_IN_SECONDS\)/, 'HelpCenter migration registers an object before PUT');

assert.ok(stage.indexOf('hck_r2_track_staged($stage_key)') >= 0 &&
          stage.indexOf('hck_r2_track_staged($stage_key)') < stage.indexOf('hck_r2_put_file($stage_key'),
          'staged R2 object is registered before PUT');
assert.match(stage, /if\s*\(\s*!function_exists\('hck_r2_track_staged'\)\s*\|\|\s*!hck_r2_track_staged\(\$stage_key\)\s*\)/, 'staging aborts before upload if durable tracking is unavailable');
assert.match(cancel, /hck_r2_delete_staged_object\(substr\(\$record\['path'\],5\)\)/, 'cancel uses delete-then-untrack helper');
assert.match(cancel, /if\(is_wp_error\(\$removed\)\)\s*\{[\s\S]*staged_registry_release_delete\(\$token\)[\s\S]*wp_send_json_error/, 'cancel retains transient and releases its delete claim when R2 deletion fails');

assert.match(send, /hck_r2_refresh_staged_lease\(\$stage_key,2\*HOUR_IN_SECONDS\)/, 'send leases the existing staged object before reading it');
assert.match(send, /hck_r2_track_staged\(\$r2key,2\*HOUR_IN_SECONDS\)/, 'final R2 key is tracked before the final upload');
assert.match(send, /hck_r2_get_object\(\$r2key\)[\s\S]*hash_equals\(hash\('sha256'/, 'final R2 upload receives a read-back hash verification');
assert.match(send, /staged_attachment_reference_state\(\$stored_path\)/, 'rollback/reference decisions use a tri-state safe lookup');
assert.match(send, /\$referenced===null[\s\S]*storage object retained/, 'uncertain reference checks never trigger deletion');
const commitPosition = send.lastIndexOf("$wpdb->query('COMMIT')");
const finalUntrackPosition = send.lastIndexOf("hck_r2_untrack_staged(substr($stored_path,5))");
assert.ok(commitPosition >= 0 && finalUntrackPosition > commitPosition, 'final R2 object is untracked only after the message transaction commits');
assert.match(send, /hck_r2_delete_staged_object\(substr\(\$record\['path'\],5\)\)/, 'failed stage-source deletes stay tracked for retry');
assert.match(sendReference, /if \(!empty\(\$wpdb->last_error\)\) return null/, 'send-side committed-reference checks fail closed');

assert.ok(legacyUpload.indexOf('hck_r2_track_staged($r2key,2*HOUR_IN_SECONDS)') >= 0 &&
          legacyUpload.indexOf('hck_r2_track_staged($r2key,2*HOUR_IN_SECONDS)') < legacyUpload.indexOf('hck_r2_put_file($r2key'),
          'legacy one-step uploads register R2 objects before PUT');
assert.match(legacyUpload, /staged_attachment_reference_state\(\$stored_reference\)/, 'legacy upload failures use committed-reference checks');
assert.match(legacyUpload, /hck_r2_untrack_staged\(substr\(\$stored_reference,5\)\)/, 'legacy upload hands tracker ownership to the committed row');

console.log('PASS: HelpCenter staged upload ownership, R2 upload/commit leases, reference-safe cleanup and orphan retry lifecycle');
