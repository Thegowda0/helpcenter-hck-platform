import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/assets/customer/customer.js',
  'utf8'
);
const start = source.indexOf("var rateForm = document.getElementById('hckRateForm');");
assert.ok(start >= 0, 'HCK customer rating form controller exists');
const end = source.indexOf('\n    }\n\n})();', start);
assert.ok(end > start, 'HCK customer rating form controller closes');
const handler = source.slice(start, end);

assert.match(handler, /var originalLabel = btn\.innerHTML;/,
  'rating form saves its original submit-button content before loading state');
assert.match(handler,
  /btn\.innerHTML = originalLabel;\s*btn\.disabled = false;/,
  'a failed rating request restores the original label and enables the submit button');
assert.ok(handler.indexOf('btn.innerHTML = originalLabel;') > handler.indexOf("toast(err.message || 'Error', 'error');"),
  'the original button content is restored in the request failure callback');
assert.ok(handler.includes("ajax('hck_rate_ticket'"),
  'the rating form still submits through the registered HCK rating endpoint');

console.log('PASS: failed HCK rating submissions restore the submit button label and enabled state.');
