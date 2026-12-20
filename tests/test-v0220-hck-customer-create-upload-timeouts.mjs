import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/assets/customer/customer.js',
  'utf8'
);

function sliceBetween(startNeedle, endNeedle, label) {
  const start = source.indexOf(startNeedle);
  const end = source.indexOf(endNeedle, start);
  assert.ok(start >= 0 && end > start, label + ' exists and has a stable boundary');
  return source.slice(start, end);
}

const ajax = sliceBetween(
  'function ajax(action, formData, onSuccess, onError)',
  '// REPLY FORM — pre-upload files',
  'shared customer AJAX helper'
);
assert.match(ajax, /xhr\.timeout\s*=\s*60000/,
  'customer AJAX requests have a bounded timeout');
assert.match(ajax, /xhr\.status\s*<\s*200\s*\|\|\s*xhr\.status\s*>=\s*300/,
  'non-success HTTP responses are rejected even if the body resembles success');
assert.match(ajax, /Invalid response|invalid response/i,
  'invalid JSON produces an actionable failure');
assert.match(ajax, /xhr\.ontimeout\s*=/,
  'stalled customer requests reach the visible timeout failure path');
assert.match(ajax, /xhr\.onabort\s*=/,
  'aborted requests restore through the same error callback');
assert.match(ajax, /if\s*\(ambiguous\)\s*error\.ambiguous\s*=\s*true/,
  'uncertain network outcomes are distinguished from confirmed server errors');
assert.match(ajax, /xhr\.ontimeout\s*=\s*function\(\)[\s\S]*?true\);/,
  'a timeout is marked ambiguous because the server may have committed the ticket');
assert.match(ajax, /xhr\.onabort\s*=\s*function\(\)[\s\S]*?true\);/,
  'an abort is marked ambiguous because the server may have received the request');
assert.match(ajax, /try\s*\{\s*xhr\.send\(formData\)/,
  'synchronous send exceptions are caught rather than leaving the button locked');

const upload = sliceBetween(
  'function startUpload(item, context)',
  'function renderFiles(context)',
  'shared reply/create attachment upload handler'
);
assert.match(upload, /xhr\.timeout\s*=\s*60000/,
  'attachment uploads have a bounded timeout');
assert.match(upload, /function failUpload\(message\)/,
  'all upload failure paths share one idempotent failure transition');
assert.match(upload, /if\s*\(uploadSettled\)\s*return/,
  'late or duplicate XHR callbacks cannot overwrite a settled upload');
assert.match(upload, /xhr\.status\s*<\s*200\s*\|\|\s*xhr\.status\s*>=\s*300/,
  'non-success HTTP upload responses become failed file chips');
assert.match(upload, /xhr\.ontimeout\s*=/,
  'upload timeouts turn the file into a visible failed chip');
assert.match(upload, /xhr\.onabort\s*=/,
  'cancelled uploads do not remain spinning forever');
assert.match(upload, /toast\('Could not upload "/,
  'upload failures are also surfaced as customer error toasts');
assert.match(upload, /item\.status\s*=\s*'error'/,
  'failed uploads remain blocked from submission until resolved');

const create = sliceBetween(
  "var createForm = document.getElementById('hckCreateForm')",
  '// RATE FORM',
  'create ticket form controller'
);
assert.match(create, /var createSubmitting\s*=\s*false/,
  'create ticket form has a request-level duplicate-submit latch');
assert.match(create, /if\s*\(createSubmitting\)[\s\S]*already being submitted/,
  'repeated submits are rejected while the first request remains pending');
assert.match(create, /createSubmitting\s*=\s*true;[\s\S]*btn\.disabled\s*=\s*true;/,
  'the latch and disabled state are set together before the request');
assert.match(create, /if\s*\(err\s*&&\s*err\.ambiguous\)[\s\S]*Submission status unknown[\s\S]*return;/,
  'ambiguous network outcomes keep a clear status and do not unlock a possibly-created ticket for duplicate submission');
assert.match(create, /createSubmitting\s*=\s*false;[\s\S]*btn\.innerHTML\s*=\s*orig;[\s\S]*btn\.disabled\s*=\s*false;/,
  'confirmed server failures restore the original button and permit a safe retry');
assert.match(create, /typeof res\.redirect === 'string' && res\.redirect/,
  'successful ticket creation validates the redirect before navigating');
assert.match(create, /Ticket created, but the server did not provide a destination/,
  'a success response without a redirect does not falsely start another ticket submission');

console.log('PASS: HCK customer uploads and ticket creation recover from timeout, HTTP, abort and duplicate-submit paths.');
