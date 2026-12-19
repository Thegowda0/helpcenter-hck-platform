import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const realtimeClient = read('helpcenter-hck-platform/helpcenter/assets/js/hc-realtime-client.js');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const widgetOffset = aiPhp.indexOf('public static function widget()');
const styleEnd = aiPhp.indexOf('</style>', widgetOffset);
const marker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(marker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(widgetOffset >= 0 && styleEnd > widgetOffset && scriptStart > styleEnd && scriptEnd > scriptStart,
  'customer widget and inline runtime exist');
const inlineJs = aiPhp.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC_AI tab/resume recovery.js' });
new vm.Script(realtimeClient, { filename: 'HC realtime client tab lease.js' });
console.log('PASS: widget and realtime-client JavaScript parse');

assert.match(realtimeClient, /function getTabContextInfo\(\)/,
  'realtime client exposes the current tab identity and fork state');
assert.match(realtimeClient, /forked:\s*forked/,
  'realtime client records a copied-tab lease fork');
assert.match(realtimeClient, /getTabContextId:\s*function\s*\(\)\s*\{\s*return getTabContextInfo\(\)\.id;/,
  'realtime client exposes a stable tab identity to widget bootstrap');
assert.match(realtimeClient, /sessionStorage\.setItem\(RECOVERY_TAB_SESSION_KEY, tabId\)/,
  'non-recovering tab identity survives normal reload when sessionStorage is still available');

function memoryStorage(seed) {
  const values = seed || new Map();
  return {
    values,
    getItem(key) { return values.has(String(key)) ? values.get(String(key)) : null; },
    setItem(key, value) { values.set(String(key), String(value)); },
    removeItem(key) { values.delete(String(key)); }
  };
}
function createRealtimeWindow(sessionSeed, sharedLocal, randomState) {
  const session = memoryStorage(new Map(sessionSeed || []));
  const local = memoryStorage(sharedLocal || new Map());
  const events = Object.create(null);
  let intervalId = 1;
  const window = {
    sessionStorage: session,
    localStorage: local,
    crypto: {
      getRandomValues(bytes) {
        for (let i = 0; i < bytes.length; i++) bytes[i] = (randomState.value + i * 7) & 255;
        randomState.value += 23;
        return bytes;
      }
    },
    addEventListener(name, callback) {
      (events[name] || (events[name] = [])).push(callback);
    },
    setInterval() { return intervalId++; },
    clearInterval() {},
    setTimeout,
    clearTimeout,
    console
  };
  const document = { addEventListener() {} };
  vm.runInNewContext(realtimeClient, { window, document, Uint8Array, Math, Date, Promise, console });
  return { window, session, local, events };
}

const sharedLocal = new Map();
const randomState = { value: 1 };
const firstTab = createRealtimeWindow(new Map(), sharedLocal, randomState);
const firstInfo = firstTab.window.HCRealtimeClient.getTabContextInfo();
assert.ok(firstInfo.id, 'first tab receives a stable identity');
assert.equal(firstInfo.forked, false, 'first tab does not report a fork');

const duplicatedTab = createRealtimeWindow(firstTab.session.values, sharedLocal, randomState);
const duplicateInfo = duplicatedTab.window.HCRealtimeClient.getTabContextInfo();
assert.notEqual(duplicateInfo.id, firstInfo.id, 'duplicated tab receives a distinct tab identity');
assert.equal(duplicateInfo.forked, true, 'copied sessionStorage is detected through the live localStorage lease');

const firstAfterDuplicate = firstTab.window.HCRealtimeClient.getTabContextInfo();
assert.equal(firstAfterDuplicate.id, firstInfo.id, 'the original tab keeps its own still-valid lease');
assert.equal(firstAfterDuplicate.forked, false, 'the original tab is not incorrectly marked as duplicated');

(firstTab.events.pagehide || []).forEach((handler) => handler({ persisted: false }));
const reloadTab = createRealtimeWindow(firstTab.session.values, sharedLocal, randomState);
const reloadInfo = reloadTab.window.HCRealtimeClient.getTabContextInfo();
assert.equal(reloadInfo.id, firstInfo.id, 'a regular reload retains the current tab identity after releasing its lease');
console.log('PASS: duplicate tabs receive separate leases while a regular reload retains its identity');

assert.match(inlineJs, /widgetTabContextKey=historyKey\+'_tab_context'/,
  'widget stores a tab identity separately from the shared conversation catalogue');
assert.match(inlineJs, /function hcEnsureWidgetTabContext\(\)/,
  'widget checks tab-identity forks during bootstrap and resume');
assert.match(inlineJs, /context\.forked\|\|!!\(previousTabContextId&&previousTabContextId!==contextId\)/,
  'widget detects both a new copied-tab fork and a changed tab identity');
assert.match(inlineJs, /activeView==='human'&&savedTicketId>0&&!!savedSessionId&&savedSessionId===savedSupportSession/,
  'widget preserves the exact selected human ticket/session across a duplicate tab');
assert.match(inlineJs, /if\(!existingHumanTranscript&&savedSessionId[\s\S]*?var freshAiSession=newId\(\)/,
  'widget rotates duplicated AI sessions without changing human ticket ownership');
assert.match(inlineJs, /function hcHandleWidgetTabContextFork\(\)[\s\S]*?loadHistory\(sessionId,true,true\)/,
  'widget reloads the newly isolated AI transcript when a fork is detected');
assert.match(inlineJs, /visibilitychange',function\(\)\{if\(!document\.hidden\)\{var tabContextForked=hcHandleWidgetTabContextFork\(\)/,
  'widget revalidates tab identity when a background tab becomes visible');
assert.match(inlineJs, /window\.addEventListener\('pageshow',function\(event\)\{\s*if\(!event\.persisted\)return;\s*var tabContextForked=hcHandleWidgetTabContextFork\(\)/,
  'BFCache restoration revalidates tab identity before resuming the transport');
console.log('PASS: widget isolates copied AI session state and preserves an already-open human ticket');

assert.match(inlineJs, /function hcRealtimeConnectionIsTerminal\(connection\)/,
  'shared terminal realtime-client health check exists');
assert.match(inlineJs, /clientState==='failed'\|\|clientState==='closed'/,
  'terminal socket states are detected');
assert.ok(inlineJs.includes("String(channel.state||'')==='failed'"),
  'terminal channel failure is detected');
assert.match(inlineJs, /if\(!hcRealtimeConnectionIsTerminal\(realtimeAI\)\)return/,
  'AI realtime startup reuses healthy or internally reconnecting connections');
assert.match(inlineJs, /if\(realtimeSupport&&hcRealtimeConnectionIsTerminal\(realtimeSupport\)\)/,
  'human-support startup discards terminal connection objects on resume');
console.log('PASS: terminal AI and human-support realtime connections can be recreated safely');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.equal(headerVersion, '0.1.191', 'plugin header is bumped to v0.1.191');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.191 customer tab/resume recovery checks passed.');
