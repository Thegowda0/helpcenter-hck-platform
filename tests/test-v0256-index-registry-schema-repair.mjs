import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (p) => fs.readFileSync(new URL('../' + p, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const manager = read(root + 'helpcenter/class-hc-ai-index-manager.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

assert.match(manager, /const DB_VERSION='1\.3\.3'/, 'the additive registry schema migration has a new DB version');

const columnsStart = manager.indexOf('private static function schema_columns()');
const columnsEnd = manager.indexOf('/** Return true only when all manager tables', columnsStart);
assert.ok(columnsStart >= 0 && columnsEnd > columnsStart, 'registry and job snapshot columns are centrally declared');
const columns = manager.slice(columnsStart, columnsEnd);
for (const column of [
  'expected_vector_count', 'actual_vector_count', 'missing_vector_count',
  'unexpected_vector_count', 'metadata_mismatch_count', 'vector_health_status',
  'vector_audit_at', 'vector_health_error', 'quality_score', 'checked_at',
  'index_dimension', 'index_total_vector_count', 'namespace_vector_count',
  'audit_namespace', 'index_fullness', 'stats_captured_at', 'last_cursor'
]) {
  assert.ok(columns.includes("'" + column + "'"), 'schema migration declares ' + column);
}

const completeStart = manager.indexOf('private static function schema_is_complete()');
const ensureStart = manager.indexOf('private static function ensure_schema_columns($table,$required)');
const installStart = manager.indexOf('public static function install()');
const datetimeStart = manager.indexOf('private static function datetime($v)');
assert.ok(completeStart >= 0 && ensureStart > completeStart && installStart > ensureStart && datetimeStart > installStart,
  'schema inspection and repair helpers are placed before install');

const complete = manager.slice(completeStart, ensureStart);
assert.ok(complete.includes('self::required_columns()'), 'the fast path verifies the required columns for all manager tables');
assert.ok(complete.includes('self::required_indexes()'), 'the fast path verifies every required index');
assert.ok(complete.includes("SHOW TABLES LIKE "), 'the fast path verifies that each manager table exists');
assert.ok(complete.includes("SHOW COLUMNS FROM "), 'the fast path inspects real table columns');
assert.ok(complete.includes('SHOW INDEX FROM '), 'the fast path inspects real table indexes');

const ensure = manager.slice(ensureStart, installStart);
assert.ok(ensure.includes('ALTER TABLE '), 'missing fields are added with a non-destructive ALTER TABLE');
assert.ok(ensure.includes('SHOW COLUMNS FROM '), 'each migration result is independently re-read');
assert.ok(ensure.includes("in_array($column,$columns,true)"), 'a concurrent migration that already added the column is safely recognized');
assert.ok(ensure.includes('return false'), 'unverified migration failures prevent a successful schema result');
assert.doesNotMatch(ensure, /\b(?:DROP|TRUNCATE)\s+TABLE\b/i, 'schema repair never drops or truncates registry tables');

const install = manager.slice(installStart, datetimeStart);
assert.ok(install.includes("version_compare((string)get_option('hc_ai_index_manager_db_version','0'),self::DB_VERSION,'>=')&&self::schema_is_complete()"),
  'the current-version early return is allowed only after real schema verification');
assert.ok(install.includes('dbDelta('), 'the normal WordPress dbDelta migration remains in place');
assert.ok(install.includes('self::ensure_schema_columns(self::table($name),$columns)'), 'additive repair runs after table creation/verification');
assert.ok(install.indexOf('self::ensure_schema_columns') < install.indexOf("update_option('hc_ai_index_manager_db_version',self::DB_VERSION,false)"),
  'the schema version is advanced only after every required column is confirmed');
assert.ok(install.includes("if(!self::ensure_schema_columns"), 'any unconfirmed column migration stops before version advancement');

const listStart = manager.indexOf('public static function ajax_list_sources()');
const listEnd = manager.indexOf('private static function allowed_extended_source_type', listStart);
const articleList = manager.slice(listStart, listEnd);
assert.ok(articleList.includes('s.vector_health_status'), 'the article registry continues exposing vector-health state after migration');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: Index Manager repairs missing registry columns without deleting source rows or vectors.');
