import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(path, 'utf8');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const customerJs = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js');
const customerTicket = read('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php');
const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const core = read('helpcenter-hck-platform/hck-ticket/hck-core.php');
const files = read('helpcenter-hck-platform/hck-ticket/hck-files.php');
const customerCss = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.css');
const agentCss = read('helpcenter-hck-platform/helpcenter/assets/css/hc-agent-chat-standard.css');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const rendererStart = portal.indexOf('function attachmentItemHTML(attachment)');
const rendererEnd = portal.indexOf('function conversationLoadingMarkup(', rendererStart);
assert.ok(rendererStart >= 0 && rendererEnd > rendererStart, 'Agent Desk attachment renderer exists');
const rendererSource = portal.slice(rendererStart, rendererEnd);
const agentContext = { esc(value) { const map = { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }; return String(value == null ? '' : value).replace(/[&<>\"']/g, ch => map[ch]); } };
vm.runInNewContext(rendererSource + '\nthis.renderAttachments = attachmentHTML;', agentContext);
const mixed = [
  { name: 'front.jpg', mime: 'image/jpeg', url: '/file/11/' },
  { name: 'invoice.pdf', mime: 'application/pdf', url: '/file/12/' },
  { name: 'clip.mp4', mime: 'video/mp4', url: '/file/13/' },
  { name: 'archive.zip', mime: 'application/zip', url: '/file/14/' }
];
const agentHtml = agentContext.renderAttachments({ content: 'Files attached', attachments: mixed });
for (const file of mixed) assert.ok(agentHtml.includes(file.name), 'Agent Desk renders ' + file.name);
assert.ok(agentHtml.includes('hc-image-preview-trigger') && agentHtml.includes('<img '), 'Agent Desk renders image previews');
assert.ok(agentHtml.includes('<iframe') && agentHtml.includes('invoice.pdf'), 'Agent Desk renders PDF previews');
assert.ok(agentHtml.includes('<video') && agentHtml.includes('clip.mp4'), 'Agent Desk renders video previews');
assert.equal((agentHtml.match(/class=\"hc-attachment-download\"/g) || []).length, 4, 'Agent Desk provides one download link per attachment');
const legacyHtml = agentContext.renderAttachments({ attachment_url: '/file/21/', attachment_name: 'legacy.png', attachment_mime: 'image/png', attachment_kind: 'image' });
assert.ok(legacyHtml.includes('legacy.png') && legacyHtml.includes('hc-image-preview-trigger'), 'legacy single-attachment HelpCenter messages retain their existing image-preview path');

const realtimeStart = portal.indexOf('function hckAgentMessageRow(message)');
const realtimeEnd = portal.indexOf('function hckAgentReceive(', realtimeStart);
const realtimeRow = portal.slice(realtimeStart, realtimeEnd);
assert.ok(realtimeRow.includes('attachments:attachments'), 'HCK realtime message rows preserve all attachments');
const pollStart = portal.indexOf("async function pollHckAgentMessages(clientMessageId='')");
const pollEnd = portal.indexOf('function configureHckPreviousFallback()', pollStart);
const poll = portal.slice(pollStart, pollEnd);
assert.ok(poll.includes('attachments:attachments'), 'HCK incremental polling preserves all attachments');
assert.ok(!poll.includes("Attachment: '+String(a.name"), 'polling no longer duplicates file names as message text');
const historyStart = portal.indexOf('async function openHckPreviousTicket(ticketId,incremental=false)');
const historyEnd = portal.indexOf("$('#customerHistory')?.addEventListener", historyStart);
const history = portal.slice(historyStart, historyEnd);
assert.ok(history.includes('attachments:historyAttachments'), 'previous-ticket history preserves every attachment in each row');
assert.ok(history.includes("el.download=a.filename||'Attachment'"), 'HCK attachment detail links have explicit download attributes');

new vm.Script(customerJs, { filename: 'HCK customer.js' });
const customerStart = customerJs.indexOf('function hckCustomerRenderAttachments(body, attachments)');
const customerEnd = customerJs.indexOf('function hckCustomerRenderIncoming(message)', customerStart);
assert.ok(customerStart >= 0 && customerEnd > customerStart, 'customer attachment renderer exists and is bounded');
const customerRenderer = customerJs.slice(customerStart, customerEnd);
class FakeNode {
  constructor(tag) { this.tagName = tag; this.children = []; this.className = ''; this.attributes = Object.create(null); this.parentNode = null; this.textContent = ''; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  appendChild(node) { node.parentNode = this; this.children.push(node); return node; }
  replaceChildren() { this.children.forEach(node => { node.parentNode = null; }); this.children = []; }
  remove() { if (this.parentNode) { const siblings = this.parentNode.children; const i = siblings.indexOf(this); if (i >= 0) siblings.splice(i, 1); this.parentNode = null; } }
  querySelector(selector) { if (selector === '.hck-admin-msg-files') return this.children.find(node => String(node.className).split(/\s+/).includes('hck-admin-msg-files')) || null; return null; }
}
const customerContext = { document: { createElement: tag => new FakeNode(tag) } };
vm.runInNewContext(customerRenderer + '\nthis.renderAttachments = hckCustomerRenderAttachments;', customerContext);
const body = new FakeNode('div');
customerContext.renderAttachments(body, mixed.concat([{ name: 'unsafe.txt', mime: 'text/plain', url: 'javascript:alert(1)' }]));
const grid = body.querySelector('.hck-admin-msg-files');
assert.ok(grid, 'customer realtime creates an attachment preview grid');
assert.equal(grid.children.length, 4, 'unsafe URLs are skipped and all four valid files render');
assert.ok(grid.children.some(card => card.children.some(node => node.tagName === 'a' && node.className === 'hck-attachment-image-preview')), 'customer realtime renders an image preview');
assert.ok(grid.children.some(card => card.children.some(node => node.tagName === 'iframe')), 'customer realtime renders a PDF preview');
assert.ok(grid.children.some(card => card.children.some(node => node.tagName === 'video')), 'customer realtime renders a video preview');
assert.ok(grid.children.every(card => card.children.some(node => node.className === 'hck-attachment-preview-meta')), 'each customer attachment gets a download action');
customerContext.renderAttachments(body, mixed.slice(0, 1));
assert.equal(grid.children.length, 1, 'a later echo replaces cards instead of duplicating them');
const incomingStart = customerJs.indexOf('function hckCustomerRenderIncoming(message)');
const incomingEnd = customerJs.indexOf('if (hckCustomerThread) hckCustomerReflowGroups();', incomingStart);
const incoming = customerJs.slice(incomingStart, incomingEnd);
assert.ok(incoming.includes("hckCustomerRenderAttachments(existing.querySelector('.hck-admin-msg-body'),message.attachments)"), 'late attachment metadata upgrades an existing bubble');
assert.ok(incoming.includes('hckCustomerRenderAttachments(body,message.attachments)'), 'new realtime messages render all attachments');

assert.ok(core.includes('function hck_attachment_mime_type($att)'), 'server attachment MIME is normalized');
assert.ok(core.includes('function hck_render_attachment_preview_markup($att)'), 'shared access-checked preview helper exists');
assert.ok(core.includes('hck_attachment_url($att)'), 'preview and download URLs use the protected route');
assert.ok(core.includes('function hck_render_message_attachments_markup($attachments)'), 'shared server helper renders all attachments');
assert.ok(customerTicket.includes('hck_render_message_attachments_markup($atts)'), 'initial customer ticket history uses the shared renderer');
assert.ok(ajax.includes('hck_render_message_attachments_markup($attachments)'), 'older staff history uses the same renderer');
assert.ok(ajax.includes('hck_attachment_mime_type($att)'), 'poll and realtime payloads normalize MIME metadata');
assert.ok(files.includes("'mp4' => 'video/mp4'") && files.includes("'m4v' => 'video/mp4'") && files.includes("'webm' => 'video/webm'") && files.includes("'ogv' => 'video/ogg'"), 'only known video extensions are served inline');
assert.ok(customerCss.includes('.hck-attachment-preview-grid') && customerCss.includes('.hck-file-download'), 'customer attachment preview cards and download links are styled');
assert.ok(agentCss.includes('.hc-message-attachments') && agentCss.includes('.hc-attachment-download'), 'Agent Desk multi-attachment cards and download links are styled');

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
assert.ok(comparePluginVersions(headerVersion, '0.1.197') >= 0, 'plugin version is at least v0.1.197');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.1.197 HCK multi-attachment preview and download checks passed.');
