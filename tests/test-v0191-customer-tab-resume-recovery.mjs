import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const liveSupport = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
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
  const local = sharedLocal && typeof sharedLocal.getItem === 'function' ? sharedLocal : memoryStorage(sharedLocal || new Map());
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

const blockedLocalStorage = {
  getItem() { throw new Error('localStorage disabled'); },
  setItem() { throw new Error('localStorage disabled'); },
  removeItem() {}
};
const storageLimitedTab = createRealtimeWindow(new Map(), blockedLocalStorage, randomState);
const storageLimitedInfo = storageLimitedTab.window.HCRealtimeClient.getTabContextInfo();
assert.equal(storageLimitedInfo.recoverable, false, 'Ably recovery is disabled when localStorage coordination is unavailable');
const storageLimitedReload = createRealtimeWindow(storageLimitedTab.session.values, blockedLocalStorage, randomState);
const storageLimitedReloadInfo = storageLimitedReload.window.HCRealtimeClient.getTabContextInfo();
assert.equal(storageLimitedReloadInfo.id, storageLimitedInfo.id,
  'a storage-limited normal reload retains its tab identity instead of rotating the AI session');
console.log('PASS: storage restrictions disable lease recovery without breaking ordinary session continuity');

assert.match(inlineJs, /widgetTabContextKey=historyKey\+'_tab_context'/,
  'widget stores a tab identity separately from the shared conversation catalogue');
assert.match(inlineJs, /function hcEnsureWidgetTabContext\(\)/,
  'widget checks tab-identity forks during bootstrap and resume');
assert.match(inlineJs, /context\.forked\|\|!!\(previousTabContextId&&previousTabContextId!==contextId\)/,
  'widget detects both a new copied-tab fork and a changed tab identity');
assert.match(inlineJs, /activeView==='human'&&savedTicketId>0&&!!savedSessionId&&savedSessionId===savedSupportSession/,
  'widget preserves the exact selected human ticket/session across a duplicate tab');
assert.match(inlineJs, /var savedActiveView=hcTabGet\(supportActiveViewKey\)\|\|'';if\(!supportTicketId&&savedActiveView==='human'\)/,
  'a new tab without a saved human view cannot inherit another tab’s global active-ticket fallback');
assert.match(inlineJs, /if\(supportTicketId&&supportSessionId&&sessionId===supportSessionId&&hcTabGet\(supportActiveViewKey\)==='human'\)[\s\S]*?restoreSupportTicket\(\)/,
  'a human transcript that was still hydrating is restored as human support after a tab fork');
assert.match(inlineJs, /if\(!existingHumanTranscript&&savedSessionId[\s\S]*?var freshAiSession=newId\(\)/,
  'widget rotates duplicated AI sessions without changing human ticket ownership');
const forkStart = inlineJs.indexOf('function hcEnsureWidgetTabContext()');
const forkEnd = inlineJs.indexOf('hcEnsureWidgetTabContext();', forkStart);
assert.ok(forkStart >= 0 && forkEnd > forkStart, 'tab fork identity handler exists');
const forkHandler = inlineJs.slice(forkStart, forkEnd);
assert.ok(forkHandler.includes("if(!existingHumanTranscript){") &&
  forkHandler.includes("isolatedAiChat=true;") &&
  forkHandler.includes("hcTabSet(isolatedChatKey,'1');"),
  'a newly forked non-human tab is marked isolated before AI history loads');
assert.ok(inlineJs.includes("isolated_chat:isolatedAiChat?1:0"),
  'AI history request carries tab isolation to the server');

assert.match(inlineJs, /function hcHandleWidgetTabContextFork\(\)[\s\S]*?loadHistory\(sessionId,true,true\)/,
  'widget reloads the newly isolated AI transcript when a fork is detected');
assert.match(inlineJs, /visibilitychange',function\(\)\{if\(!document\.hidden\)\{var tabContextForked=hcHandleWidgetTabContextFork\(\)/,
  'widget revalidates tab identity when a background tab becomes visible');
assert.match(inlineJs, /window\.addEventListener\('pageshow',function\(event\)\{\s*if\(!event\.persisted\)return;\s*var tabContextForked=hcHandleWidgetTabContextFork\(\)/,
  'BFCache restoration revalidates tab identity before resuming the transport');
console.log('PASS: widget isolates copied AI session state and preserves an already-open human ticket');

const statusStart = liveSupport.indexOf('public static function visitor_status()');
const statusEnd = liveSupport.indexOf('public static function ', statusStart + 30);
assert.ok(statusStart >= 0 && statusEnd > statusStart, 'exact customer ticket status handler exists');
const statusHandler = liveSupport.slice(statusStart, statusEnd);
assert.match(inlineJs, /hcRequestedTicketId=Math\.max\(0,parseInt\(new URLSearchParams\(window\.location\.search\)\.get\('hc_support_ticket'/,
  'customer widget reads the explicit ticket ID from the deep-link URL');
assert.match(inlineJs, /if\(hcRequestedTicketId>0\)[\s\S]*?hcWasChatOpen=true/,
  'a ticket deep link takes priority over the previously selected AI session and opens the saved ticket');
assert.match(statusHandler, /if\s*\(\$requested_ticket_id\)[\s\S]*?WHERE id=%d AND session_hash=%s[\s\S]*?WHERE id=%d AND visitor_hash=%s/,
  'deep links require the exact ticket ID and a matching session or browser visitor ownership token');
assert.match(statusHandler, /if\s*\(!\$ticket\)\s*\{\s*wp_send_json_error\(array\('message' => 'This support conversation does not belong to the current browser session\.'\), 403\)/,
  'a foreign or stale ticket deep link fails closed instead of falling back to another ticket');
console.log('PASS: human-ticket deep links restore only the exact browser-owned ticket');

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
assert.ok(comparePluginVersions(headerVersion, '0.1.191') >= 0, 'plugin version is at least v0.1.191');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');
console.log('All v0.1.191 customer tab/resume recovery checks passed.');
