import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-core.php'), 'utf8');
const start = source.indexOf('function hck_attachment_path(');
const end = source.indexOf('\n}', start);
assert.ok(start >= 0 && end > start, 'HCK attachment path resolver exists');
const method = source.slice(start, end + 2);
assert.match(method, /realpath\(\$path\)/, 'file path is canonicalized');
assert.match(method, /realpath\(\$dir\)/, 'storage root is canonicalized');
assert.match(method, /rtrim\(\$real_dir,\s*DIRECTORY_SEPARATOR\)\s*\.\s*DIRECTORY_SEPARATOR/, 'path boundary includes a separator');
assert.match(method, /strpos\(\$real,\s*\$real_dir_prefix\)\s*!==\s*0/, 'sibling-prefix and symlink escapes are rejected');
console.log('PASS: HCK local attachment paths cannot escape via a sibling-prefix symlink');
