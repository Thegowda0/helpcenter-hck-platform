import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php'), 'utf8');
const start = source.indexOf('public static function conversation($session_hash, $visitor_hash = \'\')');
const end = source.indexOf('public static function history(', start);
assert.ok(start >= 0 && end > start, 'conversation lookup/creation method exists');
const method = source.slice(start, end);
assert.match(method, /SELECT GET_LOCK\(%s,3\)/, 'new conversation creation is serialized by session');
assert.match(method, /SELECT id FROM \{\$table\} WHERE session_hash=%s/, 'locked code rechecks the session before inserting');
assert.match(method, /if \(\$lock_acquired !== 1\)[\s\S]*?return \(int\) \$wpdb->get_var/, 'a lock timeout never creates a duplicate conversation');
assert.match(method, /finally\s*\{[\s\S]*?SELECT RELEASE_LOCK\(%s\)/, 'the session lock is always released');
assert.match(method, /\$wpdb->insert\(\$table/, 'the serialized path still creates missing conversations');
console.log('PASS: concurrent first AI messages reuse one session conversation');
