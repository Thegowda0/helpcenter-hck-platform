import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/customer/ticket-view.php',
  'utf8'
);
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

console.log('PASS: failed HCK reopen requests restore the exact original button label and usable control state.');
