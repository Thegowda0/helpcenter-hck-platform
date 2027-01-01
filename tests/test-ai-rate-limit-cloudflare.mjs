import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ai.php'), 'utf8');
const start = source.indexOf('public static function chat(');
const end = source.indexOf('public static function search_summary(', start);
assert.ok(start >= 0 && end > start, 'public AI chat handler exists');
const handler = source.slice(start, end);
assert.match(handler, /\$n\s*>=\s*300/, 'network-wide ceiling tolerates shared Cloudflare/NAT egress');
assert.match(handler, /\$rate_identity\s*=\s*\$visitor_hash\s*\?:\s*\$session_hash/, 'strict rate limit uses visitor identity with session fallback');
assert.match(handler, /\$session_count\s*>=\s*10/, 'per-visitor limit remains strict');
assert.match(handler, /hc_ai_srate_/, 'per-visitor rate key is separate from the network ceiling');
console.log('PASS: AI chat limits apply per visitor and do not over-throttle shared network egress');
