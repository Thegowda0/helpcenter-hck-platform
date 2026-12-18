import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/assets/customer/customer.js',
  'utf8'
);
const start = source.indexOf('function sendHckReply(entry)');
const end = source.indexOf("replyForm.addEventListener('submit'", start);
assert.ok(start >= 0 && end > start, 'customer reply save state machine exists and is bounded');
const send = source.slice(start, end);

assert.match(send, /xhr\.timeout\s*=\s*60000/,
  'customer reply saves have a bounded timeout');
assert.match(send, /xhr\.onerror\s*=\s*function\s*\(\)\s*\{[\s\S]*?entry\.saving\s*=\s*false;[\s\S]*?setReplyState\(entry,[\s\S]*?true\)/,
  'network errors release the pending state and expose the retry row');
assert.match(send, /xhr\.ontimeout\s*=\s*function\s*\(\)\s*\{[\s\S]*?entry\.saving\s*=\s*false;[\s\S]*?setReplyState\(entry,[\s\S]*?true\)/,
  'request timeouts release the pending state and expose the retry row');
assert.match(send, /xhr\.onabort\s*=\s*function\s*\(\)\s*\{[\s\S]*?entry\.saving\s*=\s*false;[\s\S]*?setReplyState\(entry,\s*'Cancelled · retry',\s*true\)/,
  'aborted requests release the pending state and expose the retry row');
assert.match(send, /client_message_id', entry\.clientId/,
  'the same idempotency key is retained for each retry');
assert.match(send, /entry\.saving\s*=\s*false;[\s\S]*?setReplyState\(entry, 'Could not send · retry', true\)/,
  'synchronous send failures also release the pending state');

console.log('PASS: HCK customer reply saves leave no stuck pending state after timeout, network error, abort or send failure.');
