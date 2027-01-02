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

// Every top-level workspace is server-rendered from the requested direct route.
// Overview is only visible for the root route; direct pages are visible before JavaScript runs.
const topPanels = [...operations.matchAll(/<section class="hcops-panel[^"]*"[^>]*data-ops-panel="([^"]+)"[^>]*>/g)];
assert.ok(topPanels.length >= 16, 'all remaining Support Operations workspaces, including Email Templates, are present');
assert.ok(!topPanels.some((match) => match[1] === 'agent-details'),
  'duplicate Agent Details is not a top-level Support Operations panel');
assert.ok(operations.includes('function agentProfileUrl(agentId)'),
  'agent profiles are linked from Support Operations to the canonical Control Panel directory');
assert.ok(operations.includes('data-agent-directory-url=') && operations.includes('View full profile'),
  'agent administration retains profile access through the dedicated Control Panel directory');
for (const match of topPanels) {
  const key = match[1];
  assert.ok(match[0].includes("$hcops_initial_section === '" + key + "' ? ' is-active' : ''"),
    key + ' active state is selected by the server-rendered route');
  assert.ok(match[0].includes("$hcops_initial_section === '" + key + "' ? '' : ' hidden'"),
    key + ' has the correct server-rendered visibility');
}
assert.ok(operations.includes('.hcops-panel[hidden]{display:none!important}'));
assert.ok(operations.includes('.hcops-panel.is-active:not([hidden]){display:block!important}'));
assert.ok(!operations.includes('.hcops-panel.is-active{display:block!important}'),
  'mobile rules cannot override the hidden state on an active workspace');
assert.ok(operations.includes("panel.style.setProperty('display',active?'block':'none','important')"),
  'top-level tabs enforce visibility inline');

// Nested Configuration panels use the requested child route in the initial HTML too.
for (const key of ['r2', 'cloudflare', 'ai', 'ably', 'push']) {
  const panel = operations.match(new RegExp('<section class="hcops-config-content[^"]*"[^>]*data-config-panel="' + key + '"[^>]*>'));
  assert.ok(panel && panel[0].includes("$hcops_initial_section === 'configuration' && $hcops_initial_subsection === '" + key + "' ? ' is-active' : ''"),
    key + ' configuration panel receives the server-rendered active state');
  assert.ok(panel[0].includes("$hcops_initial_section === 'configuration' && $hcops_initial_subsection === '" + key + "' ? '' : ' hidden'"),
    key + ' configuration panel starts hidden only when it is not requested');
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

console.log('PASS: Support Operations and nested Configuration routes are server-rendered; AI analytics/history render once with balanced markup.');
