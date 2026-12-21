import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const aiPlatform = read('helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php');
const realtimePhp = read('helpcenter-hck-platform/helpcenter/class-hc-realtime.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const widgetStart = aiPhp.indexOf('public static function widget()');
const styleEnd = aiPhp.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(marker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'customer widget inline JavaScript exists');
const inlineJs = aiPhp.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC AI message identity reconciliation.js' });
console.log('PASS: active customer widget JavaScript parses');

const helperStart = inlineJs.indexOf('function findAiOptimisticMessageByClientId(');
const helperEnd = inlineJs.indexOf('function applyAiRealtimeMessage(', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'exact optimistic client-message lookup helper exists');
const helperSource = inlineJs.slice(helperStart, helperEnd);
const firstBubble = { getAttribute(name) { return name === 'data-hc-client-message-id' ? 'send-a' : null; } };
const secondBubble = { getAttribute(name) { return name === 'data-hc-client-message-id' ? 'send-b' : null; } };
const identicalTextNodes = [firstBubble, secondBubble];
const context = {
  msgs: {
    querySelectorAll(selector) {
      assert.equal(selector, '.hc-ai-msg[data-hc-client-message-id]');
      return identicalTextNodes;
    }
  }
};
vm.runInNewContext(helperSource + '; result = findAiOptimisticMessageByClientId("send-b");', context);
assert.equal(context.result, secondBubble,
  'identical-looking optimistic messages are matched by exact send ID rather than visible text');
console.log('PASS: optimistic message lookup distinguishes identical-text sends by client ID');

const applyStart = inlineJs.indexOf('function applyAiRealtimeMessage(');
const applyEnd = inlineJs.indexOf('var aiRealtimeRestartTimer', applyStart);
assert.ok(applyStart >= 0 && applyEnd > applyStart, 'AI message reconciliation function exists');
const apply = inlineJs.slice(applyStart, applyEnd);
const byIdIndex = apply.indexOf("var existing=msgs.querySelector('[data-hc-message-id=");
const byClientIndex = apply.indexOf('if(!existing&&m.client_message_id)existing=findAiOptimisticMessageByClientId(m.client_message_id)');
const fallbackIndex = apply.indexOf('if(!m.client_message_id)for(');
assert.ok(byIdIndex >= 0 && byClientIndex > byIdIndex && fallbackIndex > byClientIndex,
  'reconciliation checks permanent ID, then exact client ID, then the legacy text fallback');
assert.match(apply, /existing\.dataset\.hcMessageId=String\(id\)/,
  'a matched optimistic bubble is upgraded with the permanent server message ID');
assert.match(apply, /existingBody\.textContent=String\(m\.content\|\|''\)/,
  'the matched user bubble is updated with server-sanitized content');
assert.match(inlineJs, /userBubble\.setAttribute\('data-hc-client-message-id',clientMessageId\)/,
  'sendQuestion puts the idempotency key on the optimistic user bubble');
console.log('PASS: server echo upgrades the original optimistic bubble without creating a duplicate');

// Handoff checks must be protected in the PHP-generated live widget, not only
// in the older standalone asset. Delayed responses must not alter a new transcript.
assert.match(inlineJs, /hcEscalationCheck=null/);
const handoffStart = inlineJs.indexOf('function showEscalationForm(anchorMessage)');
const handoffEnd = inlineJs.indexOf('function showEscalationFormReady(', handoffStart);
assert.ok(handoffStart >= 0 && handoffEnd > handoffStart, 'active inline handoff check exists');
const handoffSource = inlineJs.slice(handoffStart, handoffEnd);
assert.match(handoffSource, /requestSession=String\(sessionId\|\|''\)/);
assert.match(handoffSource, /requestGeneration=hcConversationGeneration/);
assert.match(handoffSource, /hcEscalationCheck&&hcEscalationCheck\.session===requestSession&&hcEscalationCheck\.generation===requestGeneration/);
assert.match(handoffSource, /sessionId===requestSession&&hcConversationGeneration===requestGeneration&&!supportMode&&!currentTicket/);
assert.match(handoffSource, /showEscalationFormReady\(anchorMessage,requestSession,requestGeneration\)/);
assert.match(inlineJs, /function showEscalationFormReady\(anchorMessage,expectedSession,expectedGeneration\)/);
assert.match(inlineJs, /if\(expectedSession&&sessionId!==expectedSession\)return/);
assert.match(inlineJs, /if\(typeof expectedGeneration==='number'&&hcConversationGeneration!==expectedGeneration\)return/);

function createHandoffHarness() {
  const pending = [];
  const rendered = [];
  const context = {
    currentTicket: null, supportMode: false, sessionId: 'session-old',
    hcConversationGeneration: 4, hcEscalationCheck: null, visitorId: 'visitor-a',
    msgs: { querySelector(selector) {
      return selector === '.hc-ai-escalation-form' && rendered.length ? {} : null;
    } },
    post(action, fields) {
      return new Promise((resolve, reject) => pending.push({ action, fields, resolve, reject }));
    },
    showExistingFollowup() {},
    showEscalationFormReady(anchor, session, generation) { rendered.push({anchor, session, generation}); },
    showBotToast() {}
  };
  vm.runInNewContext(handoffSource + ';globalThis.openHandoff=showEscalationForm;', context);
  return { context, pending, rendered };
}
const handoffHarness = createHandoffHarness();
const anchorMessage = { id: 'anchor' };
handoffHarness.context.openHandoff(anchorMessage);
handoffHarness.context.openHandoff(anchorMessage);
assert.equal(handoffHarness.pending.length, 1,
  'two clicks in one session/generation share one in-flight follow-up check');
handoffHarness.context.sessionId = 'session-new';
handoffHarness.context.hcConversationGeneration = 5;
handoffHarness.pending[0].resolve({success: true, data: {}});
await Promise.resolve();
assert.equal(handoffHarness.rendered.length, 0,
  'a delayed old-session response cannot open a form in the newly selected conversation');
handoffHarness.context.openHandoff(anchorMessage);
assert.equal(handoffHarness.pending.length, 2,
  'a new conversation can start its own follow-up eligibility check');
handoffHarness.pending[1].resolve({success: true, data: {}});
await Promise.resolve();
assert.equal(handoffHarness.rendered.length, 1);
assert.equal(handoffHarness.rendered[0].session, 'session-new');
assert.equal(handoffHarness.rendered[0].generation, 5);
assert.equal(handoffHarness.rendered[0].anchor, anchorMessage,
  'the current conversation keeps the correct message anchor for its handoff form');
handoffHarness.context.openHandoff(anchorMessage);
assert.equal(handoffHarness.pending.length, 2,
  'a visible form prevents duplicate follow-up checks');

const supportModeHarness = createHandoffHarness();
supportModeHarness.context.openHandoff(anchorMessage);
supportModeHarness.context.supportMode = true;
supportModeHarness.pending[0].resolve({success: true, data: {}});
await Promise.resolve();
assert.equal(supportModeHarness.rendered.length, 0,
  'a response arriving after support mode starts cannot open an AI handoff form');
console.log('PASS: active inline human-handoff checks are deduplicated and scoped to the current conversation generation');

const historyStart = aiPlatform.indexOf('public static function client_history(');
const historyEnd = aiPlatform.indexOf('public static function save_message(', historyStart);
assert.ok(historyStart >= 0 && historyEnd > historyStart, 'AI client history and message persistence methods exist');
const clientHistory = aiPlatform.slice(historyStart, historyEnd);
assert.match(clientHistory, /SELECT id, conversation_sequence, role, content, sources, client_message_id, created_at/,
  'initial AI transcript query returns the persisted client-message ID');
assert.match(clientHistory, /'client_message_id'\s*=>\s*\(string\)\s*\(\$row\['client_message_id'\]\s*\?\?\s*''\)/,
  'initial AI transcript includes the client-message ID in every row');

const syncStart = aiPhp.indexOf('public static function conversation_sync()');
const syncEnd = aiPhp.indexOf('private static function is_human_handoff_request', syncStart);
assert.ok(syncStart >= 0 && syncEnd > syncStart, 'incremental AI conversation sync method exists');
const sync = aiPhp.slice(syncStart, syncEnd);
assert.ok((sync.match(/SELECT id,conversation_sequence,role,content,sources,client_message_id,created_at/g) || []).length >= 2,
  'both sequence and legacy incremental queries return the client-message ID');
assert.match(sync, /'client_message_id'=>\(string\)\(\$row\['client_message_id'\]\?\?''\)/,
  'incremental sync includes the client-message ID in its message payload');

const publishStart = realtimePhp.indexOf('public static function publish_ai_message_event(');
const publishEnd = realtimePhp.indexOf('private static function publish_ticket_event_now', publishStart);
assert.ok(publishStart >= 0 && publishEnd > publishStart, 'AI committed realtime publisher exists');
const publisher = realtimePhp.slice(publishStart, publishEnd);
assert.match(publisher, /SELECT id,conversation_sequence,role,content,sources,client_message_id,created_at/,
  'realtime event reads the persisted client-message ID');
assert.match(publisher, /'client_message_id'=>\(string\)\(\$row\['client_message_id'\]\?\?''\)/,
  'realtime event includes the persisted client-message ID');
console.log('PASS: client-message identity survives history, incremental sync and committed realtime delivery');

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
assert.ok(comparePluginVersions(headerVersion, '0.2.25') >= 0, 'plugin version is at least v0.2.25');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.192 AI message identity reconciliation checks passed.');
