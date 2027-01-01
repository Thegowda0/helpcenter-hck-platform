import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const platform = read('helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php');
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
new vm.Script(script, { filename: 'HC AI isolated tab history guard.js' });

const forkStart = script.indexOf('function hcEnsureWidgetTabContext()');
const forkEnd = script.indexOf('hcEnsureWidgetTabContext();', forkStart);
assert.ok(forkStart >= 0 && forkEnd > forkStart, 'tab context fork handler exists');
const fork = script.slice(forkStart, forkEnd);
assert.ok(fork.includes("if(!existingHumanTranscript){") &&
  fork.includes("isolatedAiChat=true;") &&
  fork.includes("hcTabSet(isolatedChatKey,'1');"),
  'new non-human forked tabs become isolated before history is loaded');
assert.ok(fork.includes("existingHumanTranscript=activeView==='human'"),
  'an existing human ticket is distinguished from a forked AI session');
assert.ok(script.includes("isolated_chat:isolatedAiChat?1:0"),
  'history requests transmit the isolated state');

const historyStart = ai.indexOf('public static function history()');
const historyEnd = ai.indexOf('public static function conversation_sync()', historyStart);
assert.ok(historyStart >= 0 && historyEnd > historyStart, 'server AI history endpoint exists');
const handler = ai.slice(historyStart, historyEnd);
assert.ok(handler.includes("$isolated_chat=absint(wp_unslash($_POST['isolated_chat']??0))===1;"),
  'server endpoint parses the isolated-chat flag');
assert.ok(handler.includes("HC_AI_Platform::client_history($hash,20,$isolated_chat?'':$visitor_hash)"),
  'isolated tabs cannot use browser-wide visitor history fallback');

const lookupStart = platform.indexOf('public static function client_history(');
const lookupEnd = platform.indexOf('public static function save_message(', lookupStart);
assert.ok(lookupStart >= 0 && lookupEnd > lookupStart, 'client-history lookup remains available');
const lookup = platform.slice(lookupStart, lookupEnd);
assert.ok(lookup.includes('if (!$conversation_id && $visitor_hash)'),
  'visitor fallback remains available to non-isolated legacy sessions');

const syncStart = ai.indexOf('public static function conversation_sync()');
const syncEnd = ai.indexOf('private static function is_human_handoff_request', syncStart);
const sync = ai.slice(syncStart, syncEnd);
assert.ok(sync.includes('WHERE c.session_hash=%s'),
  'incremental sync remains bound to the exact selected session');
assert.ok(sync.includes('Never substitute another conversation belonging to the same browser.'),
  'realtime sync does not merge neighbouring tabs');

console.log('PASS: v0.1.211 isolated AI tabs cannot inherit another tab transcript; normal visitor recovery remains available.');
