import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const operations = read(root + 'helpcenter/admin/operations-console.php');
const ai = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const ably = read(root + 'helpcenter/admin/operations/config-ably.php');
const push = read(root + 'helpcenter/admin/web-push.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

assert.ok(plugin.includes('* Version: 0.2.66'));
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.2.66')"));

// Only the dashboard is visible in the server-rendered initial state.
// Every other top-level workspace starts hidden before any JavaScript executes.
const topPanels = [...operations.matchAll(/<section class="hcops-panel[^"]*"[^>]*data-ops-panel="([^"]+)"[^>]*>/g)];
assert.ok(topPanels.length >= 16, 'all Support Operations workspaces are present');
for (const match of topPanels) {
  const key = match[1];
  const hasHidden = /\shidden(?:\s|>)/i.test(match[0]);
  assert.equal(hasHidden, key !== 'overview', key + ' has the correct server-rendered visibility');
}
assert.match(operations, /\.hcops-panel\\[hidden\\]\\{display:none!important\\}/);
assert.match(operations, /\.hcops-panel\\.is-active:not\\(\\[hidden\\]\\)\\{display:block!important\\}/);
assert.ok(!operations.includes('.hcops-panel.is-active{display:block!important}'),
  'mobile rules cannot override the hidden attribute on an active workspace');
assert.ok(operations.includes('panel.style.setProperty(\'display\',active?\'block\':\'none\',\'important\')'),
  'top-level tab changes enforce visibility inline');

// Configuration sub-panels start hidden and JavaScript enforces the selected one.
for (const key of ['cloudflare', 'ai', 'ably', 'push']) {
  const panel = operations.match(new RegExp('<section class="hcops-config-content"[^>]*data-config-panel="' + key + '"[^>]*>'));
  assert.ok(panel && /\shidden(?:\s|>)/i.test(panel[0]), key + ' configuration panel starts hidden');
}
assert.ok(operations.includes("panel.setAttribute('aria-hidden',active?'false':'true')"));
assert.ok(operations.includes('function chooseConfigEditor(button,writeHash)'));
assert.ok(operations.includes("panel.style.setProperty('display',active?'block':'none','important')"),
  'Configuration editor selection enforces exactly one visible panel');

// The duplicated second analytics/history output was leaving stale copies behind
// after the first copies were moved into their dedicated Support Operations workspaces.
assert.equal((ai.match(/<form\b/gi) || []).length, 1);
assert.equal((ai.match(/<\/form\s*>/gi) || []).length, 1, 'the AI settings form has one matching close tag');
assert.equal((ai.match(/id="hc-ai-feedback-review"/g) || []).length, 1);
assert.equal((ai.match(/id="hc-ai-conversations-card"/g) || []).length, 1);
for (const id of [
  'hc-ai-customizer-layout-final',
  'hc-ai-customizer-sticky-preview-fix',
  'hc-ai-customizer-premium-refinement',
  'hc-ai-customizer-accordion-enhancement',
  'hc-ai-customizer-gradient-layout-repair',
  'hc-ai-bot-customizer-v028',
  'hc-ai-bot-customizer-v029',
  'hc-ai-bot-preview-parity-v029'
]) assert.equal((ai.match(new RegExp('id="' + id + '"', 'g')) || []).length, 1, id + ' stylesheet/script is emitted once');

const count = (source, re) => (source.match(re) || []).length;
assert.equal(count(ai, /<style\b/gi), count(ai, /<\/style\s*>/gi), 'AI settings style tags are balanced');
assert.equal(count(ai, /<script\b/gi), count(ai, /<\/script\s*>/gi), 'AI settings script tags are balanced');
assert.equal(count(ably, /<script\b/gi), count(ably, /<\/script\s*>/gi));
assert.equal(count(ably, /<form\b/gi), count(ably, /<\/form\s*>/gi));
assert.equal(count(push, /<script\b/gi), count(push, /<\/script\s*>/gi));
assert.ok(ably.includes('id="hcRealtimeTest"') && push.includes('id="hc-webpush-setup"'),
  'Ably and Web Push configuration controls remain present');

console.log('PASS: inactive Support Operations workspaces/configuration panels render hidden; AI analytics/history are emitted once with balanced markup.');
