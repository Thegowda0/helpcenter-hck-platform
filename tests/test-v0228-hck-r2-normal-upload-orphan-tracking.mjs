import assert from 'node:assert/strict';
import fs from 'node:fs';

const r2 = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-r2-storage.php', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const integration = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-integration.php', 'utf8');
const loader = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-loader.php', 'utf8');
const files = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-files.php', 'utf8');

const storeStart = r2.indexOf('function hck_r2_store_upload(');
const storeEnd = r2.indexOf('/** Return the durable staged-object tracking table name.', storeStart);
assert.ok(storeStart >= 0 && storeEnd > storeStart, 'normal HCK R2 upload wrapper exists');
const store = r2.slice(storeStart, storeEnd);
assert.ok(store.indexOf('hck_r2_track_staged(') >= 0 && store.indexOf('hck_r2_track_staged(') < store.indexOf('hck_r2_put_file('),
  'normal R2 uploads are registered before remote PUT');
assert.match(store, /if\s*\(is_wp_error\(\$ok\)\)\s*return\s*\$ok/,
  'failed R2 PUT leaves the tracker record available for bounded orphan cleanup');

const testStart = r2.indexOf('function hck_r2_test_connection()');
const testEnd = r2.indexOf('function hck_r2_storage_mode()', testStart);
assert.ok(testStart >= 0 && testEnd > testStart, 'R2 connection test helper exists');
const test = r2.slice(testStart, testEnd);
assert.ok(test.indexOf('hck_r2_track_staged(') >= 0 && test.indexOf('hck_r2_track_staged(') < test.indexOf("hck_r2_request('PUT'"),
  'R2 connection-test object is registered before upload');
assert.match(test, /hck_r2_untrack_staged\(\$key\)/,
  'successful connection test removes its tracker only after remote deletion succeeds');

const trackStart = r2.indexOf('function hck_r2_track_staged(');
const trackEnd = r2.indexOf('function hck_r2_untrack_staged(', trackStart);
assert.ok(trackStart >= 0 && trackEnd > trackStart, 'staged tracker registration helper exists');
const track = r2.slice(trackStart, trackEnd);
assert.match(track, /array_key_exists\('hck_r2_staged_table_ready', \$GLOBALS\)/,
  'normal requests use the init-time schema readiness result');
assert.match(track, /if \(!\$GLOBALS\['hck_r2_staged_table_ready'\]\) return false/,
  'a failed init-time table check fails closed instead of attempting DDL in a transaction');
assert.match(track, /Never run dbDelta lazily inside an[\s\S]*?open ticket transaction/,
  'the tracker explicitly avoids a late schema install that could implicitly commit ticket work');

const initPos = r2.indexOf("$GLOBALS['hck_r2_staged_table_ready'] = hck_r2_staged_table_install()");
assert.ok(initPos >= 0 && initPos < r2.indexOf("add_action('wp_ajax_hck_r2_migrate'"),
  'the R2 tracker is installed at init before the migration AJAX handler can run');

const uploadTempStart = ajax.indexOf('function hck_ajax_upload_temp()');
const uploadTempEnd = ajax.indexOf('// =============================================\n// PREVIEW EMAIL TEMPLATE', uploadTempStart);
assert.ok(uploadTempStart >= 0 && uploadTempEnd > uploadTempStart, 'temporary upload endpoint exists');
const temp = ajax.slice(uploadTempStart, uploadTempEnd);
assert.ok(temp.indexOf('$wpdb->insert(') >= 0 && temp.indexOf('hck_r2_untrack_staged(') > temp.indexOf('$wpdb->insert('),
  'temp-upload tracker is retired only after attachment metadata is saved');
assert.match(temp, /hck_r2_untrack_staged\(substr\(\(string\)\$up\['file_path'\], 5\)\)/,
  'the saved R2 key is untracked after the attachment row becomes its durable owner');
assert.match(temp, /if \(!\$inserted\)[\s\S]*?hck_cleanup_failed_agent_upload_file\(\(string\) \$up\['file_path'\]\)/,
  'an ambiguous customer attachment INSERT uses shared reference-checked cleanup for R2 and canonical private-path cleanup for local storage');
assert.doesNotMatch(temp, /hck_r2_delete_object\(substr\(\(string\)\$up\['file_path'\], 5\)\)/,
  'customer upload rollback never bypasses the committed-reference guard with a direct R2 delete');
assert.match(temp, /if \(!\$inserted\)[\s\S]*?hck_cleanup_failed_agent_upload_file\(\(string\) \$up\['file_path'\]\)/,
  'all customer upload rollback paths use the ownership-checking helper for both local and R2 storage');
assert.doesNotMatch(temp.slice(temp.indexOf('if (!$inserted)'), temp.indexOf('// The attachment row is now a durable owner')),
  /@unlink\(/,
  'an ambiguous attachment INSERT never directly removes a local file that may already have a committed DB row');

const cleanupStart = ajax.indexOf('function hck_cleanup_failed_agent_upload_file(');
const cleanupEnd = ajax.indexOf('\n}', cleanupStart);
assert.ok(cleanupStart >= 0 && cleanupEnd > cleanupStart, 'shared rollback cleanup helper exists');
const cleanup = ajax.slice(cleanupStart, cleanupEnd);
assert.match(cleanup, /hck_r2_delete_staged_object\(substr\(\$stored_path, 5\)\)/,
  'rollback cleanup deletes an unreferenced R2 object and retires its tracker record');
assert.match(cleanup, /!empty\(\$wpdb->last_error\) \|\| !is_numeric\(\$references\)/, 'failed-upload cleanup fails closed when its HCK reference count is invalid');
const orphanStart = files.indexOf('function hck_cleanup_orphan_attachment_batch(');
const orphanEnd = files.indexOf('\nfunction ', orphanStart + 20);
assert.ok(orphanStart >= 0 && orphanEnd > orphanStart, '24-hour abandoned-upload cleanup is present');
const orphan = files.slice(orphanStart, orphanEnd);
assert.match(orphan, /\$r2_key\s*=\s*substr\(\(string\)\s*\$row->file_path,\s*5\)/,
  'the 24-hour cleanup extracts the normalized R2 key from the claimed attachment row');
assert.match(orphan, /\$r2_deleted\s*=\s*hck_r2_delete_object\(\$r2_key\)/,
  'the 24-hour cleanup uses its own already-verified no-other-references decision to delete the object');
assert.ok(orphan.indexOf('hck_r2_untrack_staged($r2_key)') > orphan.indexOf('hck_r2_delete_object($r2_key)'),
  'the 24-hour cleanup retires the staging record only after the physical object delete succeeds');
assert.match(orphan, /reference_sql[\s\S]*?references === 0/,
  'the normal attachment expiry path still verifies there are no shared references before deleting the R2 object');

const integrationCatchStart = integration.indexOf('} catch (Throwable $e) {', integration.indexOf('$copied_files = array()'));
const integrationCatchEnd = integration.indexOf("error_log('[HCK integration] Conversion failed", integrationCatchStart);
assert.ok(integrationCatchStart >= 0 && integrationCatchEnd > integrationCatchStart,
  'conversion rollback handler has a stable boundary after its cleanup loop');
const integrationCatch = integration.slice(integrationCatchStart, integrationCatchEnd);
assert.match(integrationCatch, /hck_cleanup_failed_agent_upload_file\(\$file\)/,
  'confirmed conversion rollbacks clean R2 and private upload URL paths using the shared reference-aware helper');
assert.match(integrationCatch, /elseif \(strpos\(\$file, 'r2:\/\/'\) === 0 && function_exists\('hck_r2_delete_staged_object'\)\)/,
  'conversion fallback still uses staged reference-checked deletion when the shared helper is unavailable');
assert.doesNotMatch(integrationCatch, /hck_r2_delete_object\(/,
  'conversion rollback never falls back to an unguarded R2 delete');
assert.doesNotMatch(integrationCatch, /is_file\(\$file\)\)\s*@unlink/,
  'conversion cleanup no longer assumes every stored path is a local filesystem path');
assert.match(integrationCatch, /if \(!\$preserve_copied_files\)/,
  'attachments remain preserved when the conversion commit outcome cannot be verified');

const copyStart = integration.indexOf('private static function copy_attachment');
const copy = integration.slice(copyStart);
assert.ok(copy.indexOf('hck_r2_track_staged(') >= 0 && copy.indexOf('hck_r2_track_staged(') < copy.indexOf('hck_r2_put_file('),
  'HelpCenter-to-HCK R2 attachment copies are registered before PUT');
assert.match(copy, /hck_r2_delete_staged_object\(substr\(\$stored_path,5\)\)/,
  'a failed attachment-row insert cleans the staged R2 object safely');
assert.doesNotMatch(copy, /hck_r2_delete_object\(/,
  'failed HelpCenter-to-HCK attachment inserts retain tracked objects rather than bypassing the reference guard');
assert.ok(loader.indexOf("'hck-ajax.php'") < loader.indexOf("'hck-integration.php'"),
  'the shared attachment cleanup helper is loaded before the integration rollback handler uses it');

console.log('PASS: R2 upload objects are tracked before PUT and removed safely on confirmed rollback without risking committed attachment files.');
