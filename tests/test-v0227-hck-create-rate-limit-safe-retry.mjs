import assert from 'node:assert/strict';
import fs from 'node:fs';

const js = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');
const ajaxStart = js.indexOf('function ajax(action, formData, onSuccess, onError)');
const ajaxEnd = js.indexOf('// REPLY FORM — pre-upload files', ajaxStart);
assert.ok(ajaxStart >= 0 && ajaxEnd > ajaxStart, 'shared customer AJAX helper is present');
const ajax = js.slice(ajaxStart, ajaxEnd);

assert.match(ajax, /xhr\.status !== 429/,
  'HTTP 429 is explicitly separated from other non-2xx statuses');
assert.match(ajax, /fail\(\{ message:[\s\S]*?xhr\.status !== 429\)/,
  'a rate-limit response is reported without setting the ambiguous flag');
assert.match(ajax, /xhr\.status === 429|xhr\.status !== 429/,
  'the helper retains the response status when deciding retry safety');

const formStart = js.indexOf("var createForm = document.getElementById('hckCreateForm')");
const formEnd = js.indexOf('// RATE FORM', formStart);
assert.ok(formStart >= 0 && formEnd > formStart, 'create ticket handler is present');
const form = js.slice(formStart, formEnd);
assert.match(form, /if \(err && err\.ambiguous\)[\s\S]*?return;[\s\S]*?createSubmitting = false;[\s\S]*?btn\.disabled = false;/,
  'only ambiguous responses keep the submit control locked, while confirmed failures restore retry');
assert.match(form, /You have created several tickets recently|The ticket could not be created/,
  'a confirmed HTTP 429 flows through the normal recoverable error toast path');

const server = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const start = server.indexOf('function hck_ajax_create_ticket()');
const end = server.indexOf('function hck_cleanup_failed_agent_upload_file', start);
const create = server.slice(start, end);
assert.match(create, /if \(\$create_rate_count >= 10\) \{\s*\$wpdb->query\('ROLLBACK'\);\s*wp_send_json_error[\s\S]*?, 429\)/,
  'the server explicitly rolls back the request reservation before returning the account rate limit response');

console.log('PASS: HCK create-ticket rate-limit responses are treated as confirmed safe retries, not ambiguous submissions.');
