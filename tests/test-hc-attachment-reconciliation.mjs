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

const roots = method(support, 'attachment_storage_roots');
const resolve = method(support, 'attachment_absolute_path');
const publicResolver = method(support, 'resolve_attachment_storage_reference');
const email = method(support, 'deliver_email_message');
const migration = method(r2, 'hck_r2_migrate_batch');

assert.match(roots, /wp_upload_dir\(\)[\s\S]*helpcenter-private/, 'current private upload root is included');
assert.match(roots, /HC_PATH[\s\S]*storage\/attachments/, 'plugin legacy attachment root is included');
assert.match(roots, /get_stylesheet_directory\(\)[\s\S]*helpcenter\/storage\/attachments/, 'theme legacy attachment root is included');
assert.match(roots, /realpath\(\$candidate\)[\s\S]*is_dir\(\$real\)/, 'storage roots are canonical real directories');

assert.match(resolve, /hck_r2_normalize_object_key\(\$key\)/, 'R2 references are validated before use');
assert.match(resolve, /\$direct = realpath\(\$raw_path\)/, 'full legacy filesystem paths are resolved first');
assert.match(resolve, /strpos\(\$normalized_direct, \$prefix\) === 0/, 'direct paths must remain inside a private root');
assert.match(resolve, /realpath\(trailingslashit\(\$root\) \. \$filename\)/, 'filename-only records are searched only within known private roots');
assert.match(resolve, /count\(\$matches\) !== 1/, 'duplicate basenames fail closed instead of selecting the first match');
assert.match(resolve, /if \(\$is_explicit_path\) return false/, 'missing or out-of-root absolute paths cannot fall back to another same-named file');
assert.match(resolve, /is_file\(\$candidate\) && is_readable\(\$candidate\)/, 'unreadable or non-file candidates are rejected');
assert.match(publicResolver, /return self::attachment_absolute_path\(\$stored\)/, 'migration can use the same resolver as downloads and retention');

assert.match(migration, /HC_Live_Support::resolve_attachment_storage_reference\(\$source_path\)/, 'R2 migration reuses HelpCenter canonical path resolution');
assert.match(migration, /is_file\(\$candidate\) && is_readable\(\$candidate\)/, 'R2 migration independently verifies the resolved file');
assert.doesNotMatch(migration, /\$bases\s*=\s*array\(/, 'R2 migration no longer maintains a conflicting legacy-root order');
assert.match(migration, /\$abort = function\(\$context\)[\s\S]*?remaining'=>-1[\s\S]*?delete_transient\('hck_r2_migration_lock'\)/, 'migration SQL failure aborts, records an error and releases its lock');
assert.match(migration, /!empty\(\$wpdb->last_error\)\s*\|\|\s*!is_array\(\$hck_rows\)/, 'failed HCK batch reads cannot look like empty results');
assert.match(migration, /!empty\(\$wpdb->last_error\)\s*\|\|\s*!is_array\(\$hc_rows\)/, 'failed HelpCenter batch reads cannot look like empty results');
assert.match(migration, /remaining attachment count/, 'failed remaining-count queries are reported');
assert.match(migration, /if\(!empty\(\$wpdb->last_error\)\|\|!is_numeric\(\$remaining_hc_value\)\) return \$abort/, 'HelpCenter count failures block completion');
assert.match(migration, /if\(!empty\(\$wpdb->last_error\)\|\|!is_numeric\(\$remaining_hck_value\)\) return \$abort/, 'HCK count failures block completion');

assert.match(email, /if \(\$tmp && file_put_contents\(\$tmp, \$bytes\) !== false\)/, 'R2 email temp file is tracked only after a successful write');
assert.match(email, /if \(\$tmp && is_file\(\$tmp\)\) @unlink\(\$tmp\)/, 'partial email temp files are removed after failed writes');
assert.match(email, /catch \(Throwable \$exception\)/, 'mail-hook exceptions are handled');
assert.match(email, /finally \{[\s\S]*?foreach \(\$temporary_attachments as \$temporary_file\)[\s\S]*?@unlink\(\$temporary_file\)/, 'R2 email temp files are always removed in finally');

console.log('PASS: HelpCenter legacy path ambiguity, root containment, canonical R2 migration, SQL fail-closed behaviour and email temp cleanup');
