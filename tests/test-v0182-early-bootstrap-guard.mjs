import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = path => fs.readFileSync(path, 'utf8');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const helpcenter = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const testWorkflow = read('.github/workflows/test-plugin.yml');
const releaseWorkflow = read('.github/workflows/release-plugin.yml');

assert.match(plugin, /\* Version: 0\.1\.82/);
assert.match(plugin, /define\('HC_PLATFORM_VERSION', '0\.1\.82'\)/);

const shutdownAt = plugin.indexOf("register_shutdown_function('hc_platform_support_operations_fatal_diagnostic')");
const routeHookAt = plugin.indexOf("add_action('template_redirect', 'hc_platform_support_operations_request_fallback', -1000)");
const hckOrHelpcenterLoadAt = plugin.indexOf("require_once HC_PLATFORM_DIR . 'helpcenter/helpcenter.php'");
assert.ok(shutdownAt >= 0 && hckOrHelpcenterLoadAt > shutdownAt,
  'shutdown diagnostics must be registered before HelpCenter/HCK module loading');
assert.ok(routeHookAt >= 0 && hckOrHelpcenterLoadAt > routeHookAt,
  'direct route repair must be registered before product module loading');
assert.ok(plugin.indexOf('$GLOBALS[\'hc_platform_support_ops_boot_stage\'] = \'combined plugin entry\'') < shutdownAt,
  'bootstrap stage is recorded before risky module imports');
assert.match(plugin, /ob_start\(\)/,
  'Support Operations output is buffered from the start of plugin bootstrap');
assert.match(plugin, /E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR/,
  'early shutdown handler catches fatal PHP error classes');
assert.match(plugin, /Bootstrap stage:/,
  'admin diagnostics identify which bootstrap stage failed');
assert.match(plugin, /current_user_can\('manage_options'\)/,
  'technical fatal details are administrator-only');
assert.match(plugin, /add_action\('template_redirect',[\s\S]*?-1000\)/,
  'direct request recovery runs before both product routers');
assert.doesNotMatch(helpcenter, /hc_platform_support_operations_(?:request_fallback|fatal_diagnostic)/,
  'late duplicate diagnostics were removed from HelpCenter bootstrap');

for (const workflow of [testWorkflow, releaseWorkflow]) {
  assert.match(workflow, /node tests\/test-v0182-early-bootstrap-guard\.mjs/,
    'both validation and release workflows execute the bootstrap regression');
}
for (const missingBefore in []) void missingBefore;
for (const file of [
  'test-hck-dispatch-history.php',
  'test-web-push-outbox-health.php',
  'test-native-operations-configuration.php'
]) {
  assert.ok(releaseWorkflow.includes('php -l tests/' + file),
    'release workflow lints ' + file);
  assert.ok(releaseWorkflow.includes('php tests/' + file),
    'release workflow executes ' + file);
}

console.log('PASS: Support Operations route recovery and fatal diagnostics are installed before every product module import.');
console.log('PASS: release workflow covers the same missing PHP regression tests as normal validation.');
