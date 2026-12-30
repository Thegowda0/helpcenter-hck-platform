import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';

const plugin = read(root + 'helpcenter-hck-platform.php');
const frontendWrapper = read(root + 'helpcenter/templates/wrapper.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const aiConfig = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const ablyConfig = read(root + 'helpcenter/admin/operations/config-ably.php');
const pushConfig = read(root + 'helpcenter/admin/web-push.php');
const webPush = read(root + 'helpcenter/class-hc-web-push.php');

const header = (plugin.match(/^\\s*\\* Version:\\s*([^\\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/) || [])[1] || '';
assert.equal(header, '0.2.64');
assert.equal(runtime, header, 'plugin header and runtime version agree');

// Restore the exact frontend CSS set that was loaded before the accidental CSS expansion.
assert.match(frontendWrapper, /\\$css_v = file_exists\\(HC_PATH \\. 'assets\\/css\\/frontend\\.css'\\)/);
for (const file of ['frontend.css', 'frontend-cards.css', 'frontend-article.css']) {
  assert.ok(frontendWrapper.includes("css/" + file + "?v=' . $css_v"),
    'the original frontend stylesheet remains loaded: ' + file);
}
assert.ok(!frontendWrapper.includes('frontend-refresh.css'));
assert.ok(!frontendWrapper.includes('frontend-final.css'));
assert.ok(!frontendWrapper.includes('$hc_frontend_css_layers'),
  'the temporary five-file CSS loader has been removed');

// Restore Support Operations' original CSS source. No admin-wide stylesheet was changed.
assert.ok(operations.includes(String.raw`@media(max-width:1050px){.hcops-shortcut-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}\\n@media(max-width:780px)`),
  'the Support Operations CSS source is restored to its pre-v0.2.63 form');

// Most importantly, AI settings are included before Ably and Push in one HTML document.
// Every style/script tag must be balanced or the browser can consume later panel markup as CSS.
const count = (source, regex) => (source.match(regex) || []).length;
assert.equal(count(aiConfig, /<style\\b/gi), count(aiConfig, /<\\/style\\s*>/gi),
  'AI configuration style tags are balanced before the following platform panels render');
assert.equal(count(aiConfig, /<script\\b/gi), count(aiConfig, /<\\/script\\s*>/gi),
  'AI configuration script tags are balanced');
assert.ok(!aiConfig.includes('+Number(d.estimated_embedding_cost_usd).toFixed(4);'),
  'the orphaned AI analytics script tail is not emitted outside its missing script wrapper');
assert.ok(aiConfig.trimEnd().endsWith('</style>'),
  'the final AI customization style block closes before the Ably and Push panels');

const aiInclude = operations.indexOf("include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'");
const ablyInclude = operations.indexOf("include HC_PATH . 'admin/operations/config-ably.php'");
const pushInclude = operations.indexOf("include HC_PATH . 'admin/web-push.php'");
assert.ok(aiInclude >= 0 && ablyInclude > aiInclude && pushInclude > ablyInclude,
  'AI, Ably and Push modules remain in the intended Platform Configuration order');
assert.ok(operations.includes('data-config-panel="ably"') && operations.includes('data-config-panel="push"'),
  'the Ably and Push tab panels remain registered');
assert.ok(ablyConfig.includes('id="hcOpsAblyForm"') && ablyConfig.includes('id="hcRealtimeTest"'),
  'Ably credentials and connection diagnostics render into their panel');
assert.ok(pushConfig.includes('class="hc-webpush-page"') && pushConfig.includes('id="hc-webpush-setup"'),
  'Push setup and diagnostics render into their panel');
assert.equal(count(ablyConfig, /<script\\b/gi), count(ablyConfig, /<\\/script\\s*>/gi),
  'Ably form script remains balanced');
assert.equal(count(pushConfig, /<script\\b/gi), count(pushConfig, /<\\/script\\s*>/gi),
  'Push page script remains balanced');
assert.ok(webPush.includes('HCWebPushConfig=') && webPush.includes('hc-web-push.js'),
  'the existing Web Push browser bootstrap remains wired');

console.log('PASS: v0.2.64 restores the original frontend CSS, preserves the prior Operations CSS and balances the AI config markup so Ably and Push panels can render.');
