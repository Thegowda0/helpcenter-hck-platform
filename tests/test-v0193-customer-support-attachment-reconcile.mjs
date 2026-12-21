import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const widgetStart = aiPhp.indexOf('public static function widget()');
const styleEnd = aiPhp.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(marker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart, 'customer widget inline JavaScript exists');
const inlineJs = aiPhp.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC customer support attachment reconciliation.js' });
console.log('PASS: customer widget JavaScript parses');

const helperStart = inlineJs.indexOf('function ensureSupportMessageAttachment(');
const helperEnd = inlineJs.indexOf('function appendSupportMessage(', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'shared support attachment reconciliation helper exists');
const helperSource = inlineJs.slice(helperStart, helperEnd);

class FakeElement {
  constructor(tagName) { this.tagName = tagName; this.children = []; this.attributes = Object.create(null); this.parentNode = null; this.className = ''; this.textContent = ''; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  appendChild(child) { child.parentNode = this; this.children.push(child); return child; }
  removeChild(child) { const index = this.children.indexOf(child); if (index >= 0) this.children.splice(index, 1); child.parentNode = null; return child; }
  querySelector(selector) {
    if (selector === '[data-hc-support-attachment]') return this.children.find((child) => child.attributes['data-hc-support-attachment'] === '1') || null;
    if (selector === '[data-hc-support-attachment-download]') return this.children.find((child) => child.attributes['data-hc-support-attachment-download'] === '1') || null;
    return null;
  }
  addEventListener(name, callback) { this['on' + name] = callback; }
}
const context = { document: { createElement: (tagName) => new FakeElement(tagName) } };
vm.runInNewContext(helperSource, context);
const renderAttachment = context.ensureSupportMessageAttachment;
assert.equal(typeof renderAttachment, 'function', 'attachment reconciliation helper can be executed independently');

const box = new FakeElement('div');
const imageMessage = { attachment: { kind: 'image', mime: 'image/jpeg', name: 'receipt.jpg', url: 'https://example.test/receipt-a.jpg' } };
renderAttachment(box, imageMessage);
assert.equal(box.children.length, 2, 'saved image preview and download control are attached to the optimistic bubble');
assert.equal(box.children[0].className, 'hc-ai-support-image-open', 'image uses the existing preview control');
assert.equal(box.children[0].children[0].src, imageMessage.attachment.url, 'image preview uses the committed URL');
assert.equal(box.children[0].children[0].alt, 'receipt.jpg', 'image keeps its accessible filename');
const firstPreview = box.children[0];
const firstDownload = box.children[1];
assert.equal(firstDownload.attributes['data-hc-support-attachment-download'], '1', 'download control is marked for reconciliation');
assert.equal(firstDownload.href, imageMessage.attachment.url + '?download=1', 'download control requests signed attachment mode');
assert.equal(firstDownload.attributes.download, 'receipt.jpg', 'download control retains the original filename');
renderAttachment(box, imageMessage);
assert.equal(box.children.length, 2, 'duplicate Ably/poll delivery does not append a second preview or download link');
assert.equal(box.children[0], firstPreview, 'identical metadata keeps the existing preview node');
assert.equal(box.children[1], firstDownload, 'identical metadata keeps the existing download node');

const updatedImage = { attachment: { kind: 'image', mime: 'image/jpeg', name: 'receipt.jpg', url: 'https://example.test/receipt-b.jpg' } };
renderAttachment(box, updatedImage);
assert.equal(box.children.length, 2, 'changed attachment metadata replaces rather than duplicates the preview/download pair');
assert.equal(box.children[0].children[0].src, updatedImage.attachment.url, 'changed signed URL is applied to the same message');
assert.equal(box.children[1].href, updatedImage.attachment.url + '?download=1', 'renewed signed URL is applied to the download link');

renderAttachment(box, { attachment: { kind: 'document', mime: 'application/pdf', name: 'invoice.pdf', url: 'https://example.test/invoice.pdf' } });
assert.equal(box.children.length, 2, 'switching attachment type keeps one preview/download pair');
assert.equal(box.children[0].tagName, 'iframe', 'PDF uses the existing document preview');
assert.equal(box.children[0].attributes.sandbox, '', 'document preview retains its sandbox');
assert.equal(box.children[1].attributes.download, 'invoice.pdf', 'PDF download retains the original filename');

renderAttachment(box, { attachment: { kind: 'document', mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', name: 'contract.docx', url: 'https://example.test/contract.docx' } });
assert.equal(box.children.length, 2, 'non-previewable documents still expose one safe download control');
assert.equal(box.children[0].className, 'hc-ai-support-preview-unavailable', 'unsupported preview types show a clear fallback');
assert.match(box.children[0].textContent, /Preview is not available/);
assert.equal(box.children[1].href, 'https://example.test/contract.docx?download=1', 'non-previewable documents request signed download mode');
assert.equal(box.children[1].attributes.download, 'contract.docx', 'non-previewable download preserves the filename');

renderAttachment(box, { attachment: { kind: 'image', mime: 'image/jpeg', name: 'old.jpg', expired: true } });
assert.equal(box.children.length, 1, 'expired attachment removes the old download control');
assert.equal(box.children[0].className, 'hc-ai-support-expired', 'expired attachment uses the established retention notice');
assert.equal(box.querySelector('[data-hc-support-attachment-download]'), null, 'expired attachment cannot be downloaded');

const appendStart = inlineJs.indexOf('function appendSupportMessage(');
const appendEnd = inlineJs.indexOf('function ensureOlderMessagesControl(', appendStart);
assert.ok(appendStart >= 0 && appendEnd > appendStart, 'support message append/reconciliation function exists');
const append = inlineJs.slice(appendStart, appendEnd);
assert.ok(append.includes('ensureSupportMessageAttachment(existing,m);'), 'saved echo adds attachment metadata to the matched optimistic bubble');
assert.ok(append.includes('ensureSupportMessageAttachment(box,m);'), 'new and historical messages use the same attachment renderer');
assert.ok(!append.includes('if(m.attachment&&m.attachment.url)'), 'new-message rendering cannot diverge from the reconciliation helper');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
function parsePluginVersion(value) {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses three numeric components');
  return match.slice(1).map(Number);
}
function comparePluginVersions(leftValue, rightValue) {
  const left = parsePluginVersion(leftValue);
  const right = parsePluginVersion(rightValue);
  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index];
  }
  return 0;
}
assert.ok(comparePluginVersions(headerVersion, '0.1.193') >= 0, 'plugin version is at least v0.1.193');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.193 customer support attachment reconciliation checks passed.');
