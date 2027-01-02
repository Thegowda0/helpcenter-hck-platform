import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const helpcenter = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const operationsView = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');

const pluginVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
assert.ok(pluginVersion, 'Plugin header must declare a version');
const platformVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.equal(platformVersion, pluginVersion, 'Plugin header and runtime version must stay aligned');
assert.match(plugin, /if\s*\(defined\('HC_VERSION'\)\)\s*\{/,
  'only a duplicate HelpCenter loader blocks the combined plugin');
assert.doesNotMatch(plugin, /defined\('HC_VERSION'\)\s*\|\|\s*defined\('HCK_VERSION'\)/,
  'a separately loaded HCK module must not prevent HelpCenter from booting');
assert.match(plugin, /A separately loaded HCK module is supported/,
  'duplicate-loader warning explains the supported HCK coexistence');
assert.match(plugin, /Administrative workspace is blocked by a duplicate HelpCenter loader/,
  'a duplicate HelpCenter source produces a direct page diagnostic instead of a blank response');
console.log('PASS: a separately loaded HCK module no longer suppresses the HelpCenter bootstrap');

const fallbackAt = plugin.indexOf("add_action('template_redirect', 'hc_platform_support_operations_request_fallback', -1000)");
const moduleLoadAt = plugin.indexOf("require_once HC_PLATFORM_DIR . 'helpcenter/helpcenter.php'");
assert.ok(fallbackAt >= 0 && moduleLoadAt > fallbackAt,
  'direct request fallback is registered before HelpCenter/HCK module loading');
assert.match(plugin, /home_url\('\/support-operations\/'\)/,
  'fallback compares against the configured site path');
assert.match(plugin, /set_query_var\('hc_page', 'support-operations-console'\)/,
  'fallback restores the route query variable even with stale rewrite rules');
assert.match(plugin, /\$query->set\('hc_page', 'support-operations-console'\)/,
  'fallback also repairs the active WP_Query object');
console.log('PASS: /support-operations/ is recovered before the product routers load');

assert.match(plugin, /ob_start\(\)/,
  'Support Operations response is buffered from plugin bootstrap');
assert.match(plugin, /register_shutdown_function\('hc_platform_support_operations_fatal_diagnostic'\)/,
  'fatal diagnostic is registered before module imports');
assert.match(plugin, /E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR/,
  'diagnostic handles unrecoverable PHP error types');
assert.match(plugin, /\[HelpCenter %s\] Fatal PHP error/,
  'full fatal details are written to the PHP error log');
assert.match(plugin, /hc_platform_control_panel_is_request\(\) \? 'Control Panel' : 'Support Operations'/,
  'bootstrap diagnostics retain the correct label for both standalone workspaces');
assert.match(plugin, /current_user_can\('manage_options'\)/,
  'technical details are reserved for site administrators');
assert.match(plugin, /\$escaped_workspace \. ' could not load<\/title>/,
  'a fatal bootstrap or renderer error produces a human-readable error page');
assert.match(helpcenter, /array\('response' => 403\)/,
  'insufficient permissions produce an explicit HTTP 403 response');
assert.match(helpcenter, /Support Operations access required/,
  'insufficient permissions no longer look like a blank screen');
assert.match(helpcenter, /function hc_platform_helpcenter_path_conflicts/ ,
  'legacy global HelpCenter path constants are validated against the plugin location');
assert.match(helpcenter, /HelpCenter path conflict/,
  'a legacy path collision produces a visible HTTP 503 diagnostic');
assert.ok(helpcenter.includes('Canonical operations-console.php is missing'),
  'a missing packaged Operations template produces an explicit diagnostic');
assert.ok(helpcenter.includes('include $operations_file'),
  'the Operations renderer is loaded from the canonical plugin path after validation');
assert.doesNotMatch(helpcenter, /hc_platform_support_operations_(?:request_fallback|fatal_diagnostic)/,
  'late duplicate diagnostics were removed from HelpCenter bootstrap');
console.log('PASS: early fatal errors and access-denied cases are visible rather than blank');

assert.match(operationsView, /wp_die\([\s\S]*?Support Operations access required/,
  'the standalone operations template also reports access denial explicitly');
assert.match(operationsView, /id="hcops-global-toast"/,
  'the prior global operations diagnostic toast remains in place');
console.log('PASS: Support Operations workspace diagnostics and permission safety remain intact');

console.log('Support Operations blank-page recovery regression checks passed.');
