import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const operations = read(root + 'helpcenter/admin/operations-console.php');
const ai = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const ably = read(root + 'helpcenter/admin/operations/config-ably.php');
const push = read(root + 'helpcenter/admin/web-push.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

const pluginVersionForAudit = (plugin.match(/^\s*\* Version:\s*([0-9.]+)/m) || [])[1] || '';
assert.ok(pluginVersionForAudit, 'plugin header version is present');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + pluginVersionForAudit + "')"), 'runtime version matches the header');

// Only the dashboard is visible in the server-rendered initial state.
const topPanels = [...operations.matchAll(/<section class="hcops-panel[^"]*"[^>]*data-ops-panel="([^"]+)"[^>]*>/g)];
assert.ok(topPanels.length >= 16, 'all Support Operations workspaces are present');
for (const match of topPanels) {
  const key = match[1];
  const hasHidden = /\shidden(?:\s|>)/i.test(match[0]);
  assert.equal(hasHidden, key !== 'overview', key + ' has the correct server-rendered visibility');
}
assert.ok(operations.includes('.hcops-panel[hidden]{display:none!important}'));
assert.ok(operations.includes('.hcops-panel.is-active:not([hidden]){display:block!important}'));
assert.ok(!operations.includes('.hcops-panel.is-active{display:block!important}'),
  'mobile rules cannot override the hidden state on an active workspace');
assert.ok(operations.includes("panel.style.setProperty('display',active?'block':'none','important')"),
  'top-level tabs enforce visibility inline');

// Configuration panels also start hidden and JavaScript enforces the selected one.
for (const key of ['cloudflare', 'ai', 'ably', 'push']) {
  const panel = operations.match(new RegExp('<section class="hcops-config-content"[^>]*data-config-panel="' + key + '"[^>]*>'));
  assert.ok(panel && /\shidden(?:\s|>)/i.test(panel[0]), key + ' configuration panel starts hidden');
}
assert.ok(operations.includes("panel.setAttribute('aria-hidden',active?'false':'true')"));
assert.ok(operations.includes("panel.style.setProperty('display',active?'block':'none','important')"),
  'Configuration tab changes enforce one visible panel');

// Remove the repeated tail which previously left duplicate chatbot analytics/history
// sections behind after the intended copies were moved to their dedicated workspaces.
assert.equal((ai.match(/<form\b/gi) || []).length, 1);
assert.equal((ai.match(/<\/form\s*>/gi) || []).length, 1);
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
]) assert.equal((ai.match(new RegExp('id="' + id + '"', 'g')) || []).length, 1, id + ' is emitted once');

const count = (source, re) => (source.match(re) || []).length;
assert.equal(count(ai, /<style\b/gi), count(ai, /<\/style\s*>/gi), 'AI styles are balanced');
assert.equal(count(ai, /<script\b/gi), count(ai, /<\/script\s*>/gi), 'AI scripts are balanced');
assert.equal(count(ably, /<script\b/gi), count(ably, /<\/script\s*>/gi));
assert.equal(count(ably, /<form\b/gi), count(ably, /<\/form\s*>/gi));
assert.equal(count(push, /<script\b/gi), count(push, /<\/script\s*>/gi));
assert.ok(ably.includes('id="hcRealtimeTest"') && push.includes('id="hc-webpush-setup"'));

console.log('PASS: inactive Support Operations/configuration tabs start hidden; AI analytics/history render once with balanced markup.');
