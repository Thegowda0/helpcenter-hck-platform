import assert from 'node:assert/strict';
import fs from 'node:fs';

const core = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-core.php', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const integration = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-integration.php', 'utf8');

const dirStart = core.indexOf('function hck_upload_dir()');
const dirEnd = core.indexOf('/**', dirStart);
assert.ok(dirStart >= 0 && dirEnd > dirStart, 'HCK private upload directory helper exists');
const dir = core.slice(dirStart, dirEnd);

assert.match(dir, /wp_upload_dir\(\)[\s\S]*?\$upload\['error'\]/,
  'an uploads directory configuration error prevents private storage use');
assert.match(dir, /if \(!is_dir\(\$dir\) && !wp_mkdir_p\(\$dir\)\)/,
  'failure to create the private directory is handled explicitly');
assert.match(dir, /'\.htaccess'\s*=>\s*"[\s\S]*?Require all denied[\s\S]*?Deny from all/,
  'the Apache guard content denies direct access on both modern and legacy Apache');
assert.match(dir, /'index\.php'\s*=>\s*"\<\?php \/\/ silence/,
  'the private folder keeps its index-file fallback');
assert.match(dir, /file_get_contents\(\$path\)/,
  'existing protection file contents are checked rather than only testing existence');
assert.match(dir, /if \(\$current !== \$contents\)/,
  'outdated or modified guard files are rewritten');
assert.match(dir, /!is_link\(\$path\)/,
  'a pre-existing symlink is not trusted as a private protection file');
assert.match(dir, /file_put_contents\(\$path, \$contents, LOCK_EX\)/,
  'guard-file repair uses an exclusive file lock');
assert.match(dir, /is_wp_error\('hck_upload_protection'|new WP_Error\('hck_upload_protection'/,
  'failed protection writes return a fail-closed error');

const uploadStart = core.indexOf('function hck_handle_upload($file)');
const uploadEnd = core.indexOf('/** Link customers/agents use to download', uploadStart);
const upload = core.slice(uploadStart, uploadEnd);
assert.ok(uploadStart >= 0 && uploadEnd > uploadStart, 'common upload handler exists');
assert.ok(upload.indexOf('hck_r2_store_upload') < upload.indexOf('hck_upload_dir()'),
  'R2 storage is attempted before local folder protection is required');
assert.match(upload, /if \(is_wp_error\(\$dir\)\) return array\('error' => \$dir->get_error_message\(\)\)/,
  'local storage is rejected when the folder protection cannot be verified');

const rollbackStart = ajax.indexOf('function hck_cleanup_failed_agent_upload_file(');
const rollbackEnd = ajax.indexOf('\nfunction ', rollbackStart + 20);
assert.ok(rollbackStart >= 0 && rollbackEnd > rollbackStart, 'shared upload rollback helper exists');
const rollback = ajax.slice(rollbackStart, rollbackEnd);
assert.match(rollback, /wp_upload_dir\(\)[\s\S]*?hck-tickets/,
  'local rollback resolves the private HCK upload directory');
assert.match(rollback, /realpath\(trailingslashit\(\$upload_dir\['basedir'\]\) \. 'hck-tickets'\)/,
  'local rollback canonicalizes the private HCK storage root');
assert.match(rollback, /realpath\(\$candidate\)/,
  'local rollback canonicalizes the candidate before deletion');
assert.match(rollback, /if \(!\$base \|\| is_link\(\$candidate\)\) return/,
  'local rollback refuses symlink candidates even when they resolve inside the private directory');
assert.match(rollback, /strpos\(\$real, \$base \. DIRECTORY_SEPARATOR\) === 0/,
  'local rollback refuses candidates outside the canonical private directory');
assert.match(rollback, /is_file\(\$real\) && !@unlink\(\$real\)/,
  'local rollback deletes only a confirmed regular file inside the private root');

const copyStart = integration.indexOf('private static function copy_attachment');
const copy = integration.slice(copyStart);
const r2At = copy.indexOf("hck_r2_storage_mode()==='r2'");
const localAt = copy.indexOf('$dir=hck_upload_dir()');
assert.ok(r2At >= 0 && localAt > r2At,
  'legacy attachment copies do not require local folder permissions when R2 storage is active');
assert.match(copy, /if \(is_wp_error\(\$dir\)\)/,
  'legacy local attachment copies fail closed when private folder guards cannot be repaired');

console.log('PASS: HCK repairs existing private-folder guard files, blocks unsafe local writes and leaves R2 uploads independent.');
