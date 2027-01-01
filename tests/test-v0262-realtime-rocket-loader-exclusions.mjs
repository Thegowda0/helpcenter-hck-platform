import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (p) => fs.readFileSync(new URL('../' + p, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const humanSupport = read(root + 'helpcenter/admin/human-support.php');
const webPush = read(root + 'helpcenter/class-hc-web-push.php');
const agentPortal = read(root + 'helpcenter/class-hc-agent-portal.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.ok(header, 'plugin header version is present');
assert.equal(runtime, header);

const ablyTag = humanSupport.indexOf('<script data-cfasync="false" src="https://cdn.ably.com/lib/ably.min-2.js">');
const realtimeTag = humanSupport.indexOf('<script data-cfasync="false" src="<?php echo esc_url(HC_ASSETS . \'js/hc-realtime-client.js?v=\'');
const liveSupportTag = humanSupport.indexOf('<script data-cfasync="false" src="<?php echo esc_url(HC_ASSETS . \'js/live-support-admin.js?v=\'');
assert.ok(ablyTag >= 0, 'Human Support excludes the Ably SDK from Cloudflare Rocket Loader');
assert.ok(realtimeTag > ablyTag, 'the realtime client loads after the Ably SDK');
assert.ok(liveSupportTag > realtimeTag, 'the live support client loads after the realtime client');
for (const [label, index] of [['Ably SDK', ablyTag], ['realtime client', realtimeTag], ['live support client', liveSupportTag]]) {
  assert.match(humanSupport.slice(index, index + 65), /^<script data-cfasync="false" src=/, label + ' has the Rocket Loader exclusion before src');
}

const pushMethod = webPush.slice(webPush.indexOf('public static function print_client_bootstrap'));
assert.match(pushMethod, /echo '<script data-cfasync="false">window\.HCWebPushConfig=/,
  'the Web Push configuration executes before its dependent client without Rocket Loader rewriting');
assert.match(pushMethod, /echo '<script data-cfasync="false" src="'.*hc-web-push\.js/s,
  'the site-wide Web Push client is excluded from Rocket Loader');
assert.ok(pushMethod.indexOf('HCWebPushConfig=') < pushMethod.indexOf('hc-web-push.js'),
  'Web Push config is emitted before the client script');

const agentAbly = agentPortal.indexOf('<script data-cfasync="false" src="https://cdn.ably.com/lib/ably.min-2.js">');
assert.ok(agentAbly >= 0, 'Agent Desk retains its existing Rocket Loader exclusion for Ably');
console.log('PASS: Ably and Web Push dependency scripts are excluded from Cloudflare Rocket Loader and retain execution order.');
