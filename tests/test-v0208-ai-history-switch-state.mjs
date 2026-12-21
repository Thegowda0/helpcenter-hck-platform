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
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(marker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget script exists');
const script = ai.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(script, { filename: 'HC AI history-switch state.js' });

assert.ok(script.includes("isolatedAiSessionsKey=historyKey+'_isolated_ai_sessions'"),
  'isolated conversation metadata is keyed separately from the current isolation flag');

const helperStart = script.indexOf('function readIsolatedAiSessionMap()');
const helperEnd = script.indexOf('function persistSession(id)', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'per-session isolation helpers exist');
const helpers = script.slice(helperStart, helperEnd);
assert.ok(helpers.includes('hcTabGet(isolatedAiSessionsKey)') &&
  helpers.includes('hcTabSet(isolatedAiSessionsKey,JSON.stringify(map))'),
  'isolated conversation map is stored in tab-scoped session storage');
assert.ok(helpers.includes('function isIsolatedAiSession(id)') &&
  helpers.includes('function setCurrentAiIsolation(id,isolated)'),
  'per-session lookup and active-session setter are both available');

function createTabContext(seed) {
  const values = new Map(seed || []);
  const context = {
    isolatedAiSessionsKey: 'test_isolated_sessions',
    isolatedChatKey: 'test_isolated_chat',
    isolatedAiChat: false,
    hcTabGet(key) { return values.has(key) ? values.get(key) : null; },
    hcTabSet(key, value) { values.set(key, String(value)); return true; },
    hcTabRemove(key) { values.delete(key); },
    values
  };
  vm.runInNewContext(helpers + ';globalThis.isIsolatedAiSession=isIsolatedAiSession;globalThis.setCurrentAiIsolation=setCurrentAiIsolation;', context);
  return context;
}

const tab = createTabContext();
tab.setCurrentAiIsolation('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', true);
assert.equal(tab.isolatedAiChat, true, 'new independent conversation is isolated');
assert.equal(tab.isIsolatedAiSession('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'), true, 'new conversation isolation is persisted by ID');

tab.setCurrentAiIsolation('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', false);
assert.equal(tab.isolatedAiChat, false, 'ordinary conversation remains non-isolated');
assert.equal(tab.isIsolatedAiSession('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'), true,
  'switching to another conversation does not erase the independent conversation marker');
assert.equal(tab.isIsolatedAiSession('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'), false,
  'ordinary conversation does not inherit the independent marker');

tab.setCurrentAiIsolation('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', tab.isIsolatedAiSession('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'));
assert.equal(tab.isolatedAiChat, true, 'switching back restores the independent conversation isolation');
assert.equal(tab.hcTabGet('test_isolated_chat'), '1', 'active tab flag is restored with the selected conversation');

const restoredTab = createTabContext(tab.values);
assert.equal(restoredTab.isIsolatedAiSession('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'), true,
  'per-conversation isolation survives a same-tab page reload');
assert.equal(restoredTab.isIsolatedAiSession('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'), false,
  'reload does not make ordinary conversations isolated');

const independentStart = script.indexOf('function startIndependentAiChat()');
const independentEnd = script.indexOf('function returnToSupportTicket()', independentStart);
assert.ok(independentStart >= 0 && independentEnd > independentStart, 'New conversation action exists');
const independent = script.slice(independentStart, independentEnd);
assert.ok(independent.includes('setCurrentAiIsolation(newSessionId,true)'),
  'New conversation action persists the newly generated session as isolated');

const switchStart = script.indexOf("historySelect.addEventListener('change'");
const switchEnd = script.indexOf('if(aiReturnBtn)', switchStart);
assert.ok(switchStart >= 0 && switchEnd > switchStart, 'history picker change handler exists');
const picker = script.slice(switchStart, switchEnd);
assert.ok(picker.includes('setCurrentAiIsolation(target,isIsolatedAiSession(target))'),
  'switching AI conversations restores isolation from the selected conversation ID');
assert.ok(!picker.includes('isolatedAiChat=false;') && !picker.includes('hcTabRemove(isolatedChatKey)'),
  'history switching no longer unconditionally clears isolation');
assert.ok(picker.includes('if(busy||supportUploadBusy){') &&
  picker.includes('refreshConversationPicker();') &&
  picker.includes('Your AI response is still being generated.') &&
  picker.includes('Your attachment is still uploading.'),
  'busy history switching restores the picker selection and explains why switching is blocked');

const returnStart = script.indexOf('function returnToAiConversation()');
const returnEnd = script.indexOf('function openHumanTicket(', returnStart);
assert.ok(returnStart >= 0 && returnEnd > returnStart, 'return-to-AI flow exists');
assert.ok(script.slice(returnStart, returnEnd).includes('setCurrentAiIsolation(target,restoreIsolated)'),
  'returning from human support restores the original AI session isolation');

const forkStart = script.indexOf('function hcEnsureWidgetTabContext()');
const forkEnd = script.indexOf('hcEnsureWidgetTabContext();', forkStart);
assert.ok(forkStart >= 0 && forkEnd > forkStart, 'duplicated-tab fork handler exists');
assert.ok(script.slice(forkStart, forkEnd).includes('setCurrentAiIsolation(freshAiSession,true)'),
  'fresh AI session created by tab-fork recovery is registered as isolated');
assert.ok(script.includes("sessionId=getSession();if(isolatedAiChat)setIsolatedAiSession(sessionId,true)"),
  'initial hydration seeds the active legacy isolated session into the per-session map');

console.log('PASS: v0.1.211 per-conversation isolation survives history switching and reload; busy picker stays truthful.');
