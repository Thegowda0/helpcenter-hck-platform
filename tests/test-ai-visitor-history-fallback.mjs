import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const platform = read('helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php');

const start = ai.indexOf('public static function history()');
const end = ai.indexOf('public static function conversation_sync()', start);
assert.ok(start >= 0 && end > start, 'public AI history handler exists');
const handler = ai.slice(start, end);
assert.match(handler, /\$visitor_hash\s*=\s*class_exists\('HC_AI_Platform'\)\s*\?\s*HC_AI_Platform::session_hash\(\$visitor_raw\)\s*:\s*''/, 'history handler derives the visitor fallback hash');
assert.ok(handler.includes("$isolated_chat=absint(wp_unslash($_POST['isolated_chat']??0))===1;"), 'history endpoint reads the isolated-chat flag');
assert.ok(handler.includes("HC_AI_Platform::client_history($hash,20,$isolated_chat?'':$visitor_hash)"), 'isolated sessions suppress visitor fallback while ordinary sessions retain it');

const lookupStart = platform.indexOf('public static function client_history(');
const lookupEnd = platform.indexOf('\n    public static function save_message(', lookupStart);
assert.ok(lookupStart >= 0 && lookupEnd > lookupStart, 'client history lookup exists');
const lookup = platform.slice(lookupStart, lookupEnd);
assert.match(lookup, /if\s*\(!\$conversation_id\s*&&\s*\$visitor_hash\)/, 'lookup uses visitor hash only when session lookup has no conversation');
console.log('PASS: AI history passes the visitor fallback hash to the guarded history lookup');
