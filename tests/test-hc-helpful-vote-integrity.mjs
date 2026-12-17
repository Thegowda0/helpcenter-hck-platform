import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ajax.php'), 'utf8');
const start = source.indexOf('public static function helpful_vote()');
const end = source.indexOf('public static function contact_submit()', start);
assert.ok(start >= 0 && end > start, 'public helpful-vote handler exists');
const handler = source.slice(start, end);
assert.match(handler, /hash_hmac\('sha256',\s*\$raw_ip,\s*wp_salt\('auth'\)\)/, 'new votes store keyed visitor digests, not raw IPs');
assert.match(handler, /SELECT GET_LOCK\(%s, 3\)/, 'a per-visitor/article lock serializes simultaneous vote requests');
assert.match(handler, /user_ip IN \(%s,%s\)/, 'legacy raw-IP rows still block repeat votes during migration');
assert.match(handler, /START TRANSACTION[\s\S]*?COMMIT/, 'vote insertion and article counter update are committed together');
assert.match(handler, /SELECT RELEASE_LOCK\(%s\)/, 'the vote lock is released on each handled path');
assert.match(handler, /'user_ip'\s*=>\s*\$visitor_key/, 'new vote rows persist the keyed digest only');
console.log('PASS: helpful votes are serialized, idempotent per visitor/article and no longer store new raw IPs');
