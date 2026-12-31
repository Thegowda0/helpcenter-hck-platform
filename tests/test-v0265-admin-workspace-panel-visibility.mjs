import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const operations = read(root + 'helpcenter/admin/operations-console.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

const pluginVersionForAudit = (plugin.match(/^\s*\* Version:\s*([0-9.]+)/m) || [])[1] || '';
assert.ok(pluginVersionForAudit, 'plugin header version is present');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + pluginVersionForAudit + "')"), 'runtime version matches the header');

// A non-hidden but inactive workspace must not be force-displayed.
assert.ok(!operations.includes('.hcops-panel:not([hidden]){display:block!important}'));
assert.ok(operations.includes('.hcops-panel.is-active:not([hidden]){display:block!important}'));

// Detached AI workspaces must respect a nested panel's hidden state.
assert.ok(operations.includes('.hcops-ai-workspace .hc-ai-tab-panel[hidden]{display:none!important}'));
assert.ok(!operations.includes('.hcops-ai-workspace .hc-ai-tab-panel[hidden]{display:block!important}'));

// Preserve the top-level tab state, selected-panel display and configuration tabs.
assert.ok(operations.includes('panel.hidden=!active;'));
assert.ok(operations.includes("panel.classList.toggle('is-active',active)"));
assert.ok(operations.includes("panel.style.setProperty('display',active?'block':'none','important')"));
assert.ok(operations.includes('function chooseConfigEditor(button,writeHash)'));
assert.ok(operations.includes('data-config-editor'));
assert.ok(operations.includes('data-config-panel'));

console.log('PASS: Support Operations shows only the selected top-level workspace and respects hidden nested AI panels.');
