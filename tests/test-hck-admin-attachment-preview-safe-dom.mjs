import assert from 'node:assert/strict';
import fs from 'node:fs';

const js = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/admin/admin.js', 'utf8');

const toastStart = js.indexOf('function toast(msg, type)');
const ajaxStart = js.indexOf('function ajax(action, payload', toastStart);
assert.ok(toastStart >= 0 && ajaxStart > toastStart, 'HCK admin toast helper exists');
const toast = js.slice(toastStart, ajaxStart);
assert.match(toast, /document\.createTextNode\(/,
  'toast messages are appended as text nodes');
assert.doesNotMatch(toast, /el\.innerHTML\s*=|insertAdjacentHTML/,
  'toast messages cannot be interpreted as markup');
assert.match(toast, /icon\.className\s*=\s*'fas fa-'/,
  'the toast status icon remains present');

const previewStart = js.indexOf('window.hckAdminPreviewFiles = function(input)');
const fileHandlingStart = js.indexOf('// ADMIN FILE HANDLING', previewStart);
assert.ok(previewStart >= 0 && fileHandlingStart > previewStart,
  'legacy HCK admin attachment preview helper exists');
const preview = js.slice(previewStart, fileHandlingStart);
assert.match(preview, /document\.createTextNode\(/,
  'legacy preview inserts filenames as text');
assert.doesNotMatch(preview, /row\.innerHTML\s*=|insertAdjacentHTML/,
  'legacy preview never parses a filename as HTML');

const renderStart = js.indexOf('function renderAdminFiles()');
const renderEnd = js.indexOf('// PAGINATED TICKET TRANSCRIPT', renderStart);
assert.ok(renderStart >= 0 && renderEnd > renderStart,
  'active HCK admin attachment-chip renderer exists');
const render = js.slice(renderStart, renderEnd);
assert.match(render, /name\.textContent\s*=\s*String\(f\.name/,
  'active preview inserts attachment names through textContent');
assert.doesNotMatch(render, /row\.innerHTML\s*=|insertAdjacentHTML/,
  'active preview does not parse filenames as markup');
assert.match(render, /remove\.addEventListener\('click'/,
  'attachment removal remains wired');
assert.match(render, /size\.textContent\s*=/,
  'file size metadata remains visible');
assert.match(js, /hckAdminMaxAttachmentBytes\s*=\s*hckAdminMaxAttachmentMb\s*\*\s*1024\s*\*\s*1024/,
  'the agent attachment limit follows the configured server-side MB setting');
assert.match(js, /hckAdminCanStageFile\(f\)/,
  'the agent validates file size and extension before adding it to the submission');
assert.match(js, /input\.files\s*=\s*adminFileData\.files/,
  'selected files continue to be submitted with the reply form');

console.log('PASS: HCK agent attachment previews and toast messages render untrusted filenames as text.');
