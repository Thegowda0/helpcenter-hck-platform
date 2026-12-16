import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const realtimeClient = read('helpcenter-hck-platform/helpcenter/assets/js/hc-realtime-client.js');
const realtimePhp = read('helpcenter-hck-platform/helpcenter/class-hc-realtime.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const widgetOffset = aiPhp.indexOf('public static function widget()');
assert.notEqual(widgetOffset, -1, 'customer widget renderer exists');
const styleEnd = aiPhp.indexOf('</style>', widgetOffset);
assert.ok(styleEnd > widgetOffset, 'widget stylesheet closes before runtime script');
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(scriptMarker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(scriptStart >= 0 && scriptEnd > scriptStart, 'active customer widget IIFE is present');
const inlineJs = aiPhp.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC_AI customer widget realtime lifecycle.js' });
console.log('PASS: active inline customer widget JavaScript parses');

assert.match(inlineJs, /var aiRealtimeRestartTimer=null,aiRealtimeRetryAttempt=0/, 'AI realtime reconnect state is initialized');
assert.match(inlineJs, /function scheduleAiRealtimeRestart\(delay,reason\)/, 'AI reconnect scheduler exists');
assert.match(inlineJs, /Math\.min\(30000,1000\*Math\.pow\(2,Math\.min\(aiRealtimeRetryAttempt,5\)\)\)/, 'AI reconnect uses bounded exponential backoff');
assert.match(inlineJs, /retryDelay=Math\.max\(250,Math\.min\(30000,retryDelay\)\)/, 'AI reconnect delay is clamped');
assert.match(inlineJs, /if\(!window\.HCRealtimeClient\|\|!window\.Ably\)\s*\{\s*scheduleAiRealtimeRestart/, 'missing SDK/client is retried instead of silently disabling realtime');
console.log('PASS: AI bot retries when its initial realtime dependencies are not ready');

assert.match(inlineJs, /else if\(state==='failed'\|\|state==='closed'\)/, 'terminal Ably state is distinguished from transient reconnect states');
assert.match(inlineJs, /realtimeAISession='';/, 'terminal failure clears the stale session connection guard');
assert.match(inlineJs, /scheduleAiRealtimeRestart\(null,reason\|\|new Error\('Ably entered '\+state\+' state\.'\)\)/, 'failed/closed state schedules a fresh connection');
assert.match(inlineJs, /realtimeAISession!==requestedSession/, 'late connection completions cannot replace a newer/failed session');
assert.match(inlineJs, /scheduleAiRealtimeRestart\(null,error\|\|new Error\('Ably customer connection failed\.'\)\)/, 'initial token/socket/channel failures are retried');
assert.match(inlineJs, /function stopAiRealtime\(\)[\s\S]*?clearTimeout\(aiRealtimeRestartTimer\)[\s\S]*?aiRealtimeRetryAttempt=0/, 'switching away from AI cancels reconnect timers and resets retry state');
console.log('PASS: failed/closed, initial-connect and stale-completion paths recover safely');

assert.match(inlineJs, /setInterval\(pollAiConversation,realtimeAIConnected\?2000:2500\)/, 'AI HTTP synchronization remains active as a fallback');
assert.match(inlineJs, /function supportFallbackMs\(\)/, 'human support keeps its independent polling cadence');
assert.match(inlineJs, /function scheduleSupportRealtimeRestart\(delay\)/, 'human support keeps its independent reconnect loop');
assert.match(inlineJs, /channelType:'support'/, 'human support remains on its own authorized channel flow');
console.log('PASS: AI HTTP fallback and existing human-support reconnect/polling are preserved');

assert.match(realtimeClient, /authCallback:\s*function/, 'browser connection refreshes auth through WordPress');
assert.match(realtimeClient, /firstTokenData[\s\S]*postToken\(config\)/, 'Ably obtains fresh WordPress tokens after the initial token');
assert.match(realtimeClient, /function allChannelsAttached\(\)/, 'client verifies channel attachment, not only socket connection');
assert.match(realtimeClient, /channel\.subscribe\(messageHandler\)/, 'client subscribes to every authorized channel');
assert.match(realtimeClient, /target\.state !== 'attached'/, 'publishing requires an attached target channel');
console.log('PASS: token refresh, authorized subscriptions and ready-channel publishing remain enforced');

const aiChannelBranch = realtimePhp.slice(realtimePhp.indexOf("if ($channel_type === 'ai')"), realtimePhp.indexOf("$capability = array();"));
assert.match(aiChannelBranch, /\$channel = 'hc-ai-visitor-'/, 'AI token is scoped to the private visitor channel');
assert.match(aiChannelBranch, /\$channels = array\(\$channel\)/, 'AI token only receives its own visitor channel');
const capabilityBlock = realtimePhp.slice(realtimePhp.indexOf("$capability = array();"), realtimePhp.indexOf("$token_ttl"));
assert.match(capabilityBlock, /else \{\s*foreach \(\$channels as \$name\) \$capability\[\$name\] = array\('subscribe'\);/, 'public AI visitor capability is subscribe-only');
assert.match(realtimePhp, /'support','agent_ticket'[\s\S]*?300000/, 'support and agent realtime tokens remain short-lived');
assert.match(realtimePhp, /function publish_ai_message_event/, 'AI message event publisher remains present');
assert.match(realtimePhp, /self::publish_channel\(\(string\)\$channel, 'ai\.message\.created', \$payload, true\)/, 'failed AI publish enters the durable outbox path');
assert.match(realtimePhp, /function flush_outbox\(\)/, 'durable realtime outbox worker remains present');
assert.match(realtimePhp, /function enqueue_ticket_event\(/, 'committed support events remain persisted before outbox delivery');
const releaseHeaderVersion = (plugin.match(/^\\s*\\* Version:\\s*([^\\s]+)/m) || [])[1] || '';
const releaseRuntimeVersion = (plugin.match(/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/) || [])[1] || '';
assert.ok(releaseHeaderVersion && releaseHeaderVersion === releaseRuntimeVersion, 'plugin header and runtime updater versions match');
console.log('PASS: least-privilege token, short TTL, durable MySQL delivery and plugin version are retained');

console.log('All current release customer realtime recovery audit checks passed.');
