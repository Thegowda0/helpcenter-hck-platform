import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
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
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleStart = ai.indexOf('<style>', widgetStart);
const styleEnd = ai.indexOf('</style>', styleStart);
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(scriptMarker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleStart > widgetStart && styleEnd > styleStart, 'customer widget has its active stylesheet');
assert.ok(scriptStart > styleEnd && scriptEnd > scriptStart, 'customer widget has its active renderer script');

const css = ai.slice(styleStart, styleEnd);
const script = ai.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(script, { filename: 'HC_AI customer widget inline script' });

const groupingStart = script.indexOf('function hcApplyChatGrouping()');
const groupingEnd = script.indexOf('function add(text,who,sources', groupingStart);
assert.ok(groupingStart >= 0 && groupingEnd > groupingStart, 'chat grouping function is present');
const grouping = script.slice(groupingStart, groupingEnd);

assert.ok(grouping.includes("node.querySelectorAll(':scope > .hc-ai-sender-label,:scope > .msg-bubble > .hc-ai-sender-label"),
  'each render removes sender-label siblings as well as legacy nested labels');
const labelCleanupIndex = grouping.indexOf("node.querySelectorAll(':scope > .hc-ai-sender-label");
const labelInsertIndex = grouping.indexOf('bubbleNode.insertBefore(senderLabel,bubbleNode.firstChild)');
assert.ok(labelCleanupIndex >= 0 && labelCleanupIndex < labelInsertIndex,
  'stale labels are removed before a new sender label is inserted inside the bubble');
assert.ok(grouping.includes('bubbleNode.insertBefore(senderLabel,bubbleNode.firstChild)'),
  'sender label is inserted inside the message bubble before message content');
assert.ok(!grouping.includes('node.insertBefore(senderLabel,bubbleNode)'),
  'sender label is no longer rendered as a heading above the message bubble');
assert.ok(grouping.includes('previous.senderId===item.senderId'),
  'grouping compares stable sender identity, not display name alone');
assert.ok(grouping.includes('!hasComparableTime||(delta>=0&&delta<=300000)'),
  'legacy timestamps do not force duplicate sender headings; valid timestamps retain the five-minute boundary');
assert.ok(grouping.includes('node.remove();'),
  'empty legacy transcript rows are removed from the visible DOM');

assert.ok(script.includes('function hcHasRenderablePayload(content,sources)'));
assert.ok(script.includes('if(shouldRender!==false&&!hasRenderableContent)return null;'),
  'empty assistant/user records are skipped but intentionally empty typing placeholders remain');
assert.ok(script.includes('function hcHasRenderableMessage(node)'));
assert.ok(script.includes('if(hcHasRenderableMessage(node))count++;'),
  'New conversation threshold counts only renderable message rows');
assert.ok(script.includes('var canStartNew=!supportMode&&count>=12'),
  'existing twelve-message threshold and human-mode restriction remain unchanged');

const formatterStart = script.indexOf('function hcFormatBubbleTime(value)');
const formatterEnd = script.indexOf('function hcHasRenderablePayload', formatterStart);
const formatter = script.slice(formatterStart, formatterEnd);
assert.ok(formatter.includes("if(!stamp)return '';"),
  'invalid timestamps stay blank instead of being displayed as the current time');

assert.ok(css.includes('header.hc-ai-header > #hc-ai-header-tools:not([hidden])'),
  'history/New row is an in-flow header child');
assert.ok(css.includes('#hc-ai-header-tools[hidden]') && css.includes('display:none!important'),
  'hidden header tools cannot float into the transcript');
assert.ok(script.includes('root.dataset.botName'));
assert.ok(script.includes('root.dataset.botIcon'));
assert.ok(script.includes('function showEscalationForm(anchorMessage)'));
assert.ok(script.includes('box.__hcAnchorMessage=anchorMessage'));
assert.ok(script.includes('applyAiRealtimeMessage'));
assert.ok(script.includes('function sendFeedback'));

console.log('PASS: v0.1.211 transcript label idempotency, empty-message filtering, safe timestamps, New threshold and preserved chat features.');
