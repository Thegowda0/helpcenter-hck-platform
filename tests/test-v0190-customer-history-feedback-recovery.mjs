import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const widgetOffset = aiPhp.indexOf('public static function widget()');
const styleEnd = aiPhp.indexOf('</style>', widgetOffset);
const marker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(marker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(widgetOffset >= 0 && styleEnd > widgetOffset && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget inline script exists');
const inlineJs = aiPhp.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC_AI customer history recovery.js' });
console.log('PASS: customer widget JavaScript parses');

const historyStart = inlineJs.indexOf('var humanHistoryCursor=null,');
const historyEnd = inlineJs.indexOf('function returnToAiConversation()', historyStart);
assert.ok(historyStart >= 0 && historyEnd > historyStart, 'human history state and loader exist');
const historyBlock = inlineJs.slice(historyStart, historyEnd);
assert.match(historyBlock, /humanHistoryReloadQueued=false/,
  'history loader has a deferred-refresh guard');
assert.match(historyBlock, /humanHistoryRequestSession!==requestedSession/,
  'a request for a different active session queues a fresh first-page load');
assert.match(historyBlock, /requestedSession!==String\(sessionId\|\|''\)\|\|humanHistoryReloadQueued\)return humanHistoryItems/,
  'stale history responses are discarded before mutating the visible list');
assert.match(historyBlock, /if\(humanHistoryReloadQueued\)[\s\S]*?loadHumanHistory\(false\)/,
  'a queued first-page refresh runs after the previous request settles');
assert.match(historyBlock, /humanHistoryRequestIsOlder/,
  'an in-flight older-page request cannot replace a newly requested first page');
console.log('PASS: stale human-history pagination cannot overwrite the refreshed conversation list');

const pickerStart = inlineJs.indexOf("historySelect.addEventListener('change'");
const pickerEnd = inlineJs.indexOf("if(aiReturnBtn)", pickerStart);
assert.ok(pickerStart >= 0 && pickerEnd > pickerStart, 'history picker change handler exists');
const picker = inlineJs.slice(pickerStart, pickerEnd);
assert.ok(picker.includes('supportSending||supportPendingCount>0||Object.keys(supportPendingSends).length'),
  'history switching is blocked while support sends remain pending');
assert.match(picker, /Your support reply is still being saved/,
  'blocked navigation explains that the pending reply is being saved');
assert.match(picker, /historySelect\.value=supportMode&&currentTicket/,
  'blocked navigation restores the active transcript selection');
console.log('PASS: conversation switching preserves unconfirmed human-support messages');

const copyStart = inlineJs.indexOf('function fallbackCopy(value,done)');
const copyEnd = inlineJs.indexOf('function sendFeedback(', copyStart);
assert.ok(copyStart >= 0 && copyEnd > copyStart, 'clipboard fallback exists');
const fallback = inlineJs.slice(copyStart, copyEnd).trim();
assert.match(fallback, /document\.execCommand\('copy'\)===true/,
  'fallback copy checks the browser copy result instead of assuming success');
assert.match(fallback, /if\(copied\)[\s\S]*?done\(\)[\s\S]*?else showBotToast\('Could not copy answer'\)/,
  'failed fallback copy reports failure and does not show a success state');

function runCopyFallback(execResult) {
  const toasts = [];
  const context = {
    done: 0,
    document: {
      createElement() {
        return { style: {}, value: '', focus() {}, select() {}, remove() {} };
      },
      body: { appendChild() {} },
      execCommand() { return execResult; }
    },
    showBotToast(message) { toasts.push(message); }
  };
  vm.runInNewContext(fallback + "; fallbackCopy('answer', function(){done += 1;});", context);
  return { done: context.done, toasts };
}
const failedCopy = runCopyFallback(false);
assert.equal(failedCopy.done, 0, 'a rejected browser copy command does not call the success callback');
assert.deepEqual(failedCopy.toasts, ['Could not copy answer'], 'a rejected copy command reports failure');
const successfulCopy = runCopyFallback(true);
assert.equal(successfulCopy.done, 1, 'a successful browser copy command calls the success callback');
assert.deepEqual(successfulCopy.toasts, [], 'a successful copy does not show an error');
console.log('PASS: clipboard fallback distinguishes successful and rejected browser copy commands');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
function parseVersion(value) {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses a three-part numeric version');
  return match.slice(1).map(Number);
}
function compareVersions(leftValue, rightValue) {
  const left = parseVersion(leftValue);
  const right = parseVersion(rightValue);
  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index];
  }
  return 0;
}
assert.ok(compareVersions(headerVersion, '0.1.190') >= 0,
  'plugin version is at least v0.1.190, including newer minor releases');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.190+ customer history recovery checks passed.');
