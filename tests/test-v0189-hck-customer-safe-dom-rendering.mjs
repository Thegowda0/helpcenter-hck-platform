import assert from 'node:assert/strict';
import fs from 'node:fs';

const js = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const toastStart = js.indexOf('function toast(msg, type)');
const ajaxStart = js.indexOf('function ajax(action, formData, onSuccess, onError)', toastStart);
assert.ok(toastStart >= 0 && ajaxStart > toastStart, 'customer toast helper exists');
const toast = js.slice(toastStart, ajaxStart);
assert.match(toast, /message\.textContent\s*=\s*String\(msg/,
  'toast messages are inserted as text');
assert.doesNotMatch(toast, /el\.innerHTML\s*=/,
  'toast helper does not interpret message text as HTML');
assert.match(toast, /icon\.className\s*=\s*'fas fa-'/,
  'toast icon continues to use a fixed icon allowlist');

const renderStart = js.indexOf('function renderFiles(context)');
const renderEnd = js.indexOf('// Reply form:', renderStart);
assert.ok(renderStart >= 0 && renderEnd > renderStart, 'customer upload-chip renderer exists');
const render = js.slice(renderStart, renderEnd);
assert.match(render, /fileName\.textContent\s*=\s*String\(item\.name/,
  'local attachment filenames are inserted as text');
assert.match(render, /errorIcon\.setAttribute\('title',\s*String\(item\.errorMessage/,
  'upload error labels are assigned as attributes, not HTML');
assert.doesNotMatch(render, /row\.innerHTML\s*=|insertAdjacentHTML/,
  'upload-chip renderer never parses filenames or error strings as markup');
assert.match(render, /remove\.addEventListener\('click'/,
  'the remove control remains functional');
assert.match(render, /hck-chip-progress-fill/,
  'upload progress indicator remains rendered');
assert.match(render, /hck-chip-done|hck-chip-error/,
  'upload completion and failure states remain distinguishable');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK customer toast and attachment preview render untrusted text without HTML parsing.');
