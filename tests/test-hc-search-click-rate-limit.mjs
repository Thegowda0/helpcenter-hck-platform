import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ajax.php'), 'utf8');
const start = source.indexOf('public static function track_search_click()');
const end = source.indexOf('public static function helpful_vote()', start);
assert.ok(start >= 0 && end > start, 'public search-click analytics handler exists');
const method = source.slice(start, end);
assert.match(method, /hc_click_rate_/, 'search click inserts have an IP-scoped rate key');
assert.match(method, /hash_hmac\('sha256',\s*\$rate_identity,\s*wp_salt\('auth'\)\)/, 'the raw IP is not stored as a transient key');
assert.match(method, /\$rate_count\s*>=\s*60/, 'search-click writes are bounded per minute');
assert.match(method, /MINUTE_IN_SECONDS/, 'the click limit expires after one minute');
assert.match(method, /if \(\$inserted\)\s*\{[\s\S]*?set_transient\(\$rate_key/, 'failed inserts do not consume the successful-write allowance');
console.log('PASS: public HelpCenter search-click analytics are rate-limited');
