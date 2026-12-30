import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const operations = read(root + 'helpcenter/admin/operations-console.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

const header = (plugin.match(/^\\s*\\* Version:\\s*([^\\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/) || [])[1] || '';
assert.equal(header, '0.2.65');
assert.equal(runtime, header, 'plugin header and runtime version agree');

// A non-hidden but inactive workspace must not be force-displayed.
// This is the failure mode that made all Support Operations sections appear together
// when the tab state had not yet been applied.
assert.doesNotMatch(operations, /\\.hcops-panel:not\\(\\[hidden\\]\\)\\s*\\{\\s*display:\\s*block\\s*!important/);
assert.match(operations, /\\.hcops-panel\\.is-active:not\\(\\[hidden\\]\\)\\{display:block!important\\}/);

// Detached AI workspaces are separate screens. If a nested panel is marked hidden,
// the workspace CSS must not override that state.
assert.match(operations, /\\.hcops-ai-workspace \\.hc-ai-tab-panel\\[hidden\\]\\{display:none!important\\}/);
assert.doesNotMatch(operations, /\\.hcops-ai-workspace \\.hc-ai-tab-panel\\[hidden\\]\\{display:block!important\\}/);

// Preserve the existing JavaScript panel state and tab-selection wiring.
assert.match(operations, /panel\\.hidden=!active/);
assert.match(operations, /panel\\.classList\\.toggle\\('is-active',active\\)/);
assert.match(operations, /panel\\.style\\.setProperty\\('display',active\\?'block':'none','important'\\)/);
assert.match(operations, /panel\\.hidden=!active;\\s*panel\\.classList\\.toggle\\('is-active',active\\)/);
assert.match(operations, /data-config-editor/);
assert.match(operations, /function chooseConfigEditor\\(button,writeHash\\)/);
assert.match(operations, /data-config-panel/);

console.log('PASS: Support Operations shows only the selected top-level workspace and respects hidden nested AI panels.');
