import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const customer = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js');
const agent = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');

const start = ajax.indexOf('function hck_ajax_upload_file()');
const end = ajax.indexOf('\n}', start);
assert.ok(start >= 0 && end > start, 'legacy HCK upload endpoint exists for backwards-compatible diagnostics');
const handler = ajax.slice(start, end + 2);
assert.match(handler, /check_ajax_referer\('hck_nonce',\s*'nonce'\)/, 'legacy action still requires a valid HCK nonce');
assert.match(handler, /wp_send_json_error\([\s\S]*?,\s*410\)/, 'legacy unbound upload route explicitly returns Gone');
assert.doesNotMatch(handler, /hck_handle_upload\(/, 'legacy route cannot create untracked local/R2 objects');
assert.match(customer, /action',\s*'hck_upload_temp'/, 'customer UI uses ticket-bound temporary uploads');
assert.match(agent, /hc_ai_escalation_stage_upload/, 'Agent Desk uses the separate ticket-bound HelpCenter staging endpoint');
assert.match(agent, /hc_ai_escalation_send_staged/, 'Agent Desk commits staged files through its guarded ticket message endpoint');
console.log('PASS: unbound legacy HCK uploader is retired; customer and Agent Desk upload flows remain in place');
