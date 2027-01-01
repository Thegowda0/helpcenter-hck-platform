import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/customer/ticket-view.php',
  'utf8'
);
const customerJs = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/assets/customer/customer.js',
  'utf8'
);
assert.match(customerJs, /window\.hckCustomerToast\s*=\s*toast;/,
  'page-local controllers can reuse the established HCK customer toast utility');
assert.match(customerJs, /warning:\s*'#D97706'/,
  'the customer toast utility supports a distinct warning severity');
const marker = "var b=document.getElementById('hckRequestReopen')";
const start = source.indexOf(marker);
assert.ok(start >= 0, 'customer reopen-request controller exists');
const end = source.indexOf('</script>', start);
assert.ok(end > start, 'customer reopen-request script closes');
const handler = source.slice(start, end);

assert.match(handler, /var originalLabel=b\.textContent;/,
  'the button saves the exact original label, including the rejected-request variant');
assert.match(handler, /if\(b\.disabled\|\|b\.dataset\.hckPending==='1'\)return;/,
  'repeated clicks are blocked while submission is in flight');
assert.match(handler, /b\.dataset\.hckPending='1';[\s\S]*?b\.setAttribute\('aria-busy','true'\);[\s\S]*?b\.disabled=true;/,
  'the control exposes disabled and aria-busy state while submitting');
assert.match(handler, /response\.text\(\)\.then\(function\(raw\)/,
  'the response body is validated before parsing');
assert.match(handler, /if\(!response\.ok\|\|!payload\|\|!payload\.success\)throw new Error/,
  'HTTP and application errors follow the visible failure path');
assert.match(handler, /\.catch\(function\(error\)/,
  'transport, invalid JSON and API errors are caught');
assert.match(handler, /b\.textContent=originalLabel;/,
  'failed submission restores the original markup-specific button label');
assert.match(handler, /delete b\.dataset\.hckPending;[\s\S]*?b\.removeAttribute\('aria-busy'\);/,
  'failed submission clears the pending marker and busy state');
assert.ok(handler.includes('if(b.isConnected)'),
  'failure recovery does not mutate a detached control');

assert.doesNotMatch(handler, /(?:window\.)?alert\s*\(/,
  'reopen request outcomes do not block the customer with browser alerts');
assert.match(handler, /announce\(payload\.data&&payload\.data\.message\|\|'Your reopen request was submitted\.'[,]?'success'\)/,
  'successful reopen requests use a non-blocking success toast');
assert.match(handler, /announce\(error&&error\.message\|\|'Could not submit the reopen request\. Please try again\.'[,]?'error'\)/,
  'failed reopen requests use a non-blocking error toast');
assert.match(handler, /window\.setTimeout\(function\(\)\{location\.reload\(\);\},900\)/,
  'success toast remains visible before the page refreshes');

console.log('PASS: failed HCK reopen requests restore the exact original button label and usable control state.');
