import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-files.php'), 'utf8');
const start = source.indexOf('function hck_serve_attachment(');
const end = source.indexOf('\n}', start);
assert.ok(start >= 0 && end > start, 'protected attachment download handler exists');
const handler = source.slice(start, end + 2);

assert.match(handler, /\$is_staff\s*=\s*\$user_id\s*>\s*0\s*&&\s*hck_is_agent\(\)/, 'staff access is handled explicitly');
assert.match(handler, /hck_user_can_access_ticket\(\$ticket,\s*\$user_id\)/, 'staff access is scoped through the ticket access policy');
assert.doesNotMatch(handler, /if\s*\(\$user_id\s*>\s*0\s*&&\s*hck_is_agent\(\)\)\s*\{\s*\$allowed\s*=\s*true/, 'agent role alone never grants access to every attachment');
assert.match(handler, /\(int\)\s*\$att->uploaded_by\s*===\s*\$user_id/, 'unattached uploads are restricted to their uploader');
assert.match(handler, /\$message &&[\s\S]*?\(\$is_staff \|\| \(int\) \$message->is_internal === 0\)/, 'linked file must belong to the ticket and customers cannot read internal-note files');
console.log('PASS: HCK attachment downloads enforce ticket assignment and uploader ownership');
