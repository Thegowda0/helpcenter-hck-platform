import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (p) => fs.readFileSync(new URL('../' + p, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const manager = read(root + 'helpcenter/class-hc-ai-index-manager.php');
const plugin = read(root + 'helpcenter-hck-platform.php');
const humanSupport = read(root + 'helpcenter/admin/human-support.php');

assert.match(manager, /const DB_VERSION='1\.3\.3'/, 'Index Manager schema version advances for the corrected table migration');
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.ok(header, 'plugin header version is present');
assert.equal(runtime, header);

const createStatements = [...manager.matchAll(/dbDelta\("CREATE TABLE \{\$([sji])\} \(\n([\s\S]*?)\n  \) \{\$c\};"\);/g)];
assert.equal(createStatements.length, 3, 'all three Index Manager tables retain explicit dbDelta schemas');
const byTable = Object.fromEntries(createStatements.map(m => [m[1], m[2]]));
assert.ok(byTable.s && byTable.j && byTable.i, 'sources, jobs and job-items definitions are present');

for (const [tableName, sqlBody] of Object.entries(byTable)) {
  const lines = sqlBody.split(/\r?\n/).map(x => x.trim()).filter(Boolean);
  assert.ok(lines.length > 5, tableName + ' schema is formatted as separate SQL definitions');
  for (const line of lines) {
    if (/^(?:PRIMARY KEY|UNIQUE KEY|KEY)\b/.test(line)) continue;
    assert.doesNotMatch(line, /,\s*[a-z_]+\s+(?:tinyint|smallint|mediumint|int|bigint|varchar|char|text|longtext|datetime|decimal)\b/i,
      tableName + ' must not combine multiple column definitions on one line: ' + line);
  }
  const indexLines = lines.filter(x => /^(?:PRIMARY KEY|UNIQUE KEY|KEY)\b/.test(x));
  assert.ok(indexLines.length >= 2, tableName + ' declares its indexes separately');
  for (const line of indexLines) {
    assert.doesNotMatch(line, /,\s*(?:UNIQUE KEY|KEY)\b/i, tableName + ' must place each index on its own line');
  }
}
assert.match(byTable.s, /PRIMARY KEY  \(id\)/);
assert.match(byTable.s, /UNIQUE KEY source_lookup \(source_type,source_id\)/);
assert.match(byTable.s, /vector_health_status varchar\(24\) NOT NULL DEFAULT 'unknown'/);
assert.match(byTable.j, /last_cursor bigint\(20\) unsigned NOT NULL DEFAULT 0/);
assert.doesNotMatch(byTable.j, /\bcursor\s+bigint/i, 'new jobs schema does not use MariaDB reserved word cursor');
assert.match(byTable.j, /PRIMARY KEY  \(id\)/);
assert.match(byTable.i, /UNIQUE KEY job_source \(job_id,source_type,source_id\)/);

assert.match(manager, /private static function required_columns\(\)/);
assert.match(manager, /private static function required_indexes\(\)/);
assert.match(manager, /SHOW COLUMNS FROM /);
assert.match(manager, /SHOW INDEX FROM /);
assert.match(manager, /private static function migrate_legacy_job_cursor\(\)/);
assert.match(manager, /SET last_cursor = `cursor` WHERE last_cursor = 0 AND `cursor` <> 0/,
  'previously saved cursors are copied forward without dropping the legacy column');
assert.ok(manager.includes("'last_cursor'=>'bigint(20) unsigned NOT NULL DEFAULT 0'"));
assert.ok(manager.includes("'last_cursor'=>$cursor"), 'database updates use the non-reserved cursor field');
assert.ok(manager.includes("'last_cursor'=>$last"), 'retry progress updates use the non-reserved cursor field');
assert.ok(manager.includes("$resume['last_cursor']??0"), 'resumed retry jobs read the migrated cursor');
assert.ok(manager.includes("$job['last_cursor']??0"), 'active job synchronization reads the migrated cursor');
assert.match(manager, /\$job\['cursor'\]=absint\(\$job\['last_cursor'\]\?\?0\);unset\(\$job\['last_cursor'\]\);/,
  'Job History keeps its existing public cursor property for frontend compatibility');
assert.ok(manager.includes("'cursor'=>$cursor,'total'=>$total"), 'the full-index control response retains its established cursor property');
assert.doesNotMatch(manager.split(/\r?\n/).filter(x => /SELECT/.test(x)).join('\n'), /(?<![$\w])cursor(?![\w])/i,
  'database SELECT statements no longer query the reserved cursor identifier');
assert.doesNotMatch(manager, /\b(?:DROP|TRUNCATE)\s+TABLE\b/i,
  'schema repair must not remove tables or truncate records');
assert.ok(manager.includes('schema verification failed after dbDelta and additive repair'));
assert.ok(manager.indexOf('self::migrate_legacy_job_cursor()') < manager.indexOf("update_option('hc_ai_index_manager_db_version',self::DB_VERSION,false)"),
  'the schema version advances only after schema and cursor migrations succeed');

assert.match(humanSupport, /^\$hc_handoff_policy_setting = \$s\['hc_ai_support_handoff_policy'\] \?\? 'timeout';$/m,
  'Human Support reads the optional handoff policy once with a safe default');
assert.match(humanSupport, /^\$hc_handoff_policy = in_array\(\$hc_handoff_policy_setting, array\('timeout','wait_assignment'\), true\) \? \$hc_handoff_policy_setting : 'timeout';$/m,
  'Only the validated local value is reused; no second settings-array read occurs');
assert.equal((humanSupport.match(/\$s\['hc_ai_support_handoff_policy'\]/g) || []).length, 1,
  'the missing setting is accessed exactly once');
console.log('PASS: v0.2.61 safely defaults the handoff policy and retains the v0.2.60 Index Manager schema protections.');
