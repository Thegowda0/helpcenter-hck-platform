import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';

const aiConfig = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const frontendWrapper = read(root + 'helpcenter/templates/wrapper.php');
const ablyConfig = read(root + 'helpcenter/admin/operations/config-ably.php');
const pushConfig = read(root + 'helpcenter/admin/web-push.php');
const webPush = read(root + 'helpcenter/class-hc-web-push.php');
const adminJs = read(root + 'helpcenter/assets/js/admin.js');

assert.equal(
  (aiConfig.match(/\\\\n<style id="hc-ai-bot-customizer-v028">/g) || []).length,
  0,
  'AI configuration markup must not print literal backslash-n text before its inline style blocks'
);
assert.equal(
  (operations.match(/\\\\n@media\(max-width:780px\)/g) || []).length,
  0,
  'Support Operations responsive CSS must not contain a literal backslash-n between media rules'
);
assert.match(
  operations,
  /@media\(max-width:1050px\)\{\.hcops-shortcut-grid\{grid-template-columns:repeat\(2,minmax\(0,1fr\)\)\}\}\s+@media\(max-width:780px\)/,
  'the tablet and mobile Support Operations media queries must be separate CSS rules'
);

const cssLayers = [
  'frontend.css',
  'frontend-cards.css',
  'frontend-article.css',
  'frontend-refresh.css',
  'frontend-final.css'
];
const positions = cssLayers.map((file) => frontendWrapper.indexOf("'" + file + "'"));
assert.ok(positions.every((position) => position >= 0), 'all five HelpCenter frontend stylesheets are registered by the manual wrapper');
assert.ok(positions.every((position, index) => index === 0 || position > positions[index - 1]),
  'responsive refresh and final CSS layers follow the legacy base/component styles in order');
assert.match(frontendWrapper, /filemtime\(\$hc_frontend_css_path\)/,
  'each frontend stylesheet uses its own file modification time for cache busting');
assert.ok(!frontendWrapper.includes("'frontend-v3.css'"),
  'the alternate v3 visual theme is not loaded over the current approved responsive design');

const configLabels = ['R2 file storage', 'Cloudflare infrastructure', 'AI providers & retrieval', 'Ably realtime', 'Push notifications'];
for (const label of configLabels) {
  assert.ok(operations.includes(label), 'Platform Configuration retains the ' + label + ' workspace');
}
assert.ok(operations.includes('HC_Web_Push::print_client_bootstrap(false)'),
  'the standalone Support Operations page explicitly prints the Web Push client bootstrap');
assert.ok(ablyConfig.includes('id="hcRealtimeTest"') && adminJs.includes("fd.append('action','hc_realtime_test')"),
  'the Ably test button remains wired to the authenticated server-side connection test');
assert.ok(pushConfig.includes('data-hc-enable-push') && webPush.includes('hc-web-push.js'),
  'the browser push controls and shared push client remain connected');

const plugin = read(root + 'helpcenter-hck-platform.php');
assert.match(plugin, /^ \* Version: 0\.2\.63$/m, 'plugin header version is synchronized for the repair release');
assert.match(plugin, /define\('HC_PLATFORM_VERSION', '0\.2\.63'\)/, 'runtime update version matches the plugin header');

console.log('PASS: v0.2.63 removes escaped configuration text, repairs Operations breakpoints, loads the complete frontend CSS layers and preserves Ably/Web Push hooks.');
