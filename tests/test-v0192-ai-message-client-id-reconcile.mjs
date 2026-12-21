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
assert.ok(comparePluginVersions(headerVersion, '0.1.192') >= 0, 'plugin version is at least v0.1.192');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.192 AI message identity reconciliation checks passed.');
