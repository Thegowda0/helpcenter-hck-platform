import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const live = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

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
assert.ok(comparePluginVersions(headerVersion, '0.1.211') >= 0, 'plugin version is at least v0.1.211');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(marker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget script exists');
const script = ai.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(script, { filename: 'HC customer attachment download widget.js' });

const helperStart = script.indexOf('function ensureSupportMessageAttachment(');
const helperEnd = script.indexOf('function appendSupportMessage(', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'shared attachment reconciliation helper exists');
const helper = script.slice(helperStart, helperEnd);

class FakeElement {
  constructor(tagName) {
    this.tagName = tagName;
    this.children = [];
    this.attributes = Object.create(null);
    this.parentNode = null;
    this.className = '';
    this.textContent = '';
    this.href = '';
    this.src = '';
    this.alt = '';
    this.name = '';
    this.loading = '';
    this.controls = false;
    this.preload = '';
    this.title = '';
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  appendChild(child) { child.parentNode = this; this.children.push(child); return child; }
  removeChild(child) {
    const index = this.children.indexOf(child);
    if (index >= 0) this.children.splice(index, 1);
    child.parentNode = null;
    return child;
  }
  querySelector(selector) {
    if (selector === '[data-hc-support-attachment]') {
      return this.children.find((child) => child.attributes['data-hc-support-attachment'] === '1') || null;
    }
    if (selector === '[data-hc-support-attachment-download]') {
      return this.children.find((child) => child.attributes['data-hc-support-attachment-download'] === '1') || null;
    }
    return null;
  }
  addEventListener(name, callback) { this['on' + name] = callback; }
}
const context = { document: { createElement: (tagName) => new FakeElement(tagName) } };
vm.runInNewContext(helper, context);
const renderAttachment = context.ensureSupportMessageAttachment;
assert.equal(typeof renderAttachment, 'function', 'attachment renderer can be exercised independently');

const box = new FakeElement('div');
const docxUrl = 'https://example.test/private/contract.docx?ticket_id=9&message_id=41&sig=abcdef';
renderAttachment(box, {
  attachment: {
    kind: 'document',
    mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    name: 'contract.docx',
    url: docxUrl
  }
});
assert.equal(box.children.length, 2, 'unsupported office documents render a fallback and a download link');
assert.equal(box.children[0].className, 'hc-ai-support-preview-unavailable', 'unsupported preview has an explicit fallback');
assert.equal(box.children[1].className, 'hc-ai-support-download', 'download action uses the chat download style');
assert.equal(box.children[1].href, docxUrl + '&download=1', 'download link preserves the signed URL and requests attachment mode');
assert.equal(box.children[1].attributes.download, 'contract.docx', 'download link keeps the original file name');
assert.match(box.children[1].textContent, /Download contract\.docx/);

const originalLink = box.children[1];
renderAttachment(box, {
  attachment: {
    kind: 'document',
    mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    name: 'contract.docx',
    url: docxUrl
  }
});
assert.equal(box.children.length, 2, 'repeated realtime/poll delivery does not duplicate fallback or download link');
assert.equal(box.children[1], originalLink, 'same signed attachment preserves the original download node');

const renewedUrl = 'https://example.test/private/contract-renewed.docx?ticket_id=9&message_id=41&sig=renewed';
renderAttachment(box, {
  attachment: {
    kind: 'document',
    mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    name: 'contract.docx',
    url: renewedUrl
  }
});
assert.equal(box.children.length, 2, 'renewed signatures replace the existing download action');
assert.equal(box.children[1].href, renewedUrl + '&download=1', 'renewed signed URL is used by the download link');
assert.notEqual(box.children[1], originalLink, 'stale signed download node is removed');

renderAttachment(box, {
  attachment: { kind: 'image', mime: 'image/jpeg', name: 'expired.jpg', expired: true }
});
assert.equal(box.children.length, 1, 'expired attachment removes the prior download control');
assert.equal(box.children[0].className, 'hc-ai-support-expired', 'expired attachment uses the established retention notice');
assert.equal(box.querySelector('[data-hc-support-attachment-download]'), null, 'expired files do not receive download links');

const downloadStart = live.indexOf('public static function download_attachment()');
const downloadEnd = live.indexOf('/** Remove attachment binaries after the administrator-defined retention period.', downloadStart);
assert.ok(downloadStart >= 0 && downloadEnd > downloadStart, 'signed customer attachment endpoint exists');
const download = live.slice(downloadStart, downloadEnd);
const signatureCheck = download.indexOf('self::verify_preview_signature($ticket_id, $message_id)');
const rowLookup = download.indexOf('SELECT m.*,t.session_hash,t.status,t.assigned_agent_id,t.closed_by_agent_id');
const visitorCheck = download.indexOf('self::attachment_message_is_internal($row)');
const firstAgentCheck = download.indexOf('self::can_view_signed_agent_attachment($viewer_id,$row)');
const downloadFlag = download.indexOf("$download_requested = absint(wp_unslash($_GET['download'] ?? 0)) === 1;");
const previewGuard = download.indexOf('if (!$previewable && !$download_requested)');
const integrityCheck = download.indexOf('The stored attachment failed its integrity check');
const secondAgentCheck = download.indexOf('self::can_view_signed_agent_attachment($latest_viewer_id,$latest)');
const disposition = download.indexOf("($download_requested ? 'attachment' : 'inline')");
assert.ok(signatureCheck >= 0 && rowLookup > signatureCheck, 'signed URL is validated before resolving the ticket/message row');
assert.ok(visitorCheck > rowLookup && firstAgentCheck > visitorCheck, 'visitor session/internal-note and current agent permissions remain enforced');
assert.ok(downloadFlag > firstAgentCheck && previewGuard > downloadFlag, 'non-previewable files are allowed only when explicit signed download mode is requested');
assert.ok(integrityCheck > previewGuard, 'stored attachment size/integrity checks remain in the download path');
assert.ok(secondAgentCheck > integrityCheck && disposition > secondAgentCheck, 'authority is rechecked after storage I/O before response headers');
assert.ok(download.includes("header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');"),
  'attachment responses remain private and non-cacheable');
assert.ok(download.includes("header('X-Content-Type-Options: nosniff');"),
  'download response retains MIME sniffing protection');
assert.ok(download.includes('self::attachment_message_is_internal($latest)'),
  'the latest ticket/message relationship continues to exclude internal notes');
assert.ok(download.includes('Content-Disposition:'), 'endpoint sends a content disposition header');

assert.ok(ai.includes('data-hc-support-attachment-download'),
  'the customer attachment renderer marks its download control for idempotent reconciliation');
assert.ok(ai.includes('.hc-ai-support-download{'),
  'download links receive a restrained, usable customer-chat style');

console.log('PASS: v0.1.211 customer attachments expose safe signed downloads, including non-previewable file types.');
