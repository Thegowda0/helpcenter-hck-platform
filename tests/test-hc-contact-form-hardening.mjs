import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ajax.php'), 'utf8');
const start = source.indexOf('public static function contact_submit()');
const end = source.indexOf('public static function save_category()', start);
assert.ok(start >= 0 && end > start, 'public HelpCenter contact handler exists');
const handler = source.slice(start, end);

assert.match(handler, /SELECT GET_LOCK\(%s, 3\)/,'identical contact submissions are serialized');
assert.match(handler, /register_shutdown_function\(static function\(\) use \(\$wpdb, \$contact_lock\)/,'contact lock is released even when the request exits early');
assert.match(handler, /SELECT RELEASE_LOCK\(%s\)/,'contact submission lock has a release path');
assert.match(handler, /hc_contact_rate_/,'contact submission has an IP-scoped rate key');
assert.match(handler, /hash_hmac\('sha256',\s*\$contact_rate_identity,\s*wp_salt\('auth'\)\)/,'the raw visitor IP is not stored in the rate key');
assert.match(handler, /\$contact_rate_count\s*>=\s*120/,'shared-network limit is tolerant of Cloudflare/NAT visitor aggregation');
assert.match(handler, /\$contact_email_count\s*>=\s*6/,'per-email limit protects the contact destination');
assert.match(handler, /hc_contact_email_rate_/,'per-email rate keys are keyed and do not store raw email addresses');
assert.match(handler, /10\s*\*\s*MINUTE_IN_SECONDS/,'contact request rate limit expires after ten minutes');
assert.match(handler, /wp_check_filetype_and_ext\(\$file\['tmp_name'\],\s*\$file\['name'\],\s*\$allowed_mimes\)/,'attachment MIME is checked server-side');
assert.match(handler, /getimagesize\(\$file\['tmp_name'\]\)/,'image bytes are verified');
assert.match(handler, /\$signature\s*!==\s*'%PDF-'/,'PDF signature is verified');
assert.match(handler, /'mimes'\s*=>\s*\$allowed_mimes/,'WordPress upload handler receives the restricted extension allowlist');
console.log('PASS: public HelpCenter contact form throttles submissions and validates attachment content');
