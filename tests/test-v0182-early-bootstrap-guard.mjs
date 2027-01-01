import assert from 'node:assert/strict';
import fs from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const root = process.cwd();
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const helpcenter = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const testWorkflow = read('.github/workflows/test-plugin.yml');
const releaseWorkflow = read('.github/workflows/release-plugin.yml');

const pluginVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
assert.ok(pluginVersion, 'Plugin header must declare a version');
const platformVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.equal(platformVersion, pluginVersion, 'Plugin header and runtime version must stay aligned');

const shutdownAt = plugin.indexOf("register_shutdown_function('hc_platform_support_operations_fatal_diagnostic')");
const routeHookAt = plugin.indexOf("add_action('template_redirect', 'hc_platform_support_operations_request_fallback', -1000)");
const moduleLoadAt = plugin.indexOf("require_once HC_PLATFORM_DIR . 'helpcenter/helpcenter.php'");
assert.ok(shutdownAt >= 0 && moduleLoadAt > shutdownAt,
  'shutdown diagnostics must be registered before HelpCenter/HCK module loading');
assert.ok(routeHookAt >= 0 && moduleLoadAt > routeHookAt,
  'direct route repair must be registered before product module loading');
assert.ok(plugin.indexOf("$GLOBALS['hc_platform_support_ops_boot_stage'] = 'combined plugin entry'") < shutdownAt,
  'bootstrap stage is recorded before risky module imports');
assert.match(plugin, /ob_start\(\)/,
  'Support Operations output is buffered from the start of plugin bootstrap');
assert.match(plugin, /E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR/,
  'early shutdown handler catches fatal PHP error classes');
assert.match(plugin, /Bootstrap stage:/,
  'admin diagnostics identify which bootstrap stage failed');
assert.match(plugin, /current_user_can\('manage_options'\)/,
  'technical fatal details are administrator-only');
assert.doesNotMatch(helpcenter, /hc_platform_support_operations_(?:request_fallback|fatal_diagnostic)/,
  'late duplicate diagnostics were removed from HelpCenter bootstrap');
assert.match(helpcenter, /function hc_platform_helpcenter_path_conflicts/,
  'pre-existing HelpCenter filesystem constants are checked against this plugin');
assert.match(helpcenter, /HC_PATH[\s\S]*HC_ADMIN_PATH[\s\S]*HC_TEMPLATES/,
  'path guard covers the three filesystem roots that drive template includes');
assert.match(helpcenter, /HelpCenter path conflict/,
  'legacy directory collisions produce a visible failure instead of an include warning and empty response');
assert.ok(helpcenter.includes("include $operations_file"),
  'the workspace is included from the canonical plugin directory after path validation');
assert.ok(helpcenter.includes("Canonical operations-console.php is missing"),
  'a missing package template gets its own explicit error response');

for (const workflow of [testWorkflow, releaseWorkflow]) {
  assert.match(workflow, /node tests\/test-v0182-early-bootstrap-guard\.mjs/,
    'both validation and release workflows execute the bootstrap regression');
}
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
assert.equal((releaseWorkflow.match(/node tests\/test-v0182-early-bootstrap-guard\.mjs/g) || []).length, 1,
  'release workflow runs the new bootstrap regression only once');

const phpBootstrap = `
define('ABSPATH', getcwd() . '/');
define('HC_VERSION', 'legacy-helpcenter-loaded');
$_SERVER['REQUEST_URI'] = '/support-operations/';
$GLOBALS['test_hooks'] = array();
$GLOBALS['test_query_vars'] = array();
function add_action($hook, $callback, $priority = 10) {
    $GLOBALS['test_hooks'][$hook][$priority][] = $callback;
}
function home_url($path = '') { return 'https://example.test' . $path; }
function set_query_var($key, $value) { $GLOBALS['test_query_vars'][$key] = $value; }
function current_user_can($capability) { return $capability === 'manage_options'; }
function status_header($status) { $GLOBALS['test_status'] = $status; }
class HCOperationsTestQuery {
    public $is_404 = true;
    public $vars = array();
    public function set($key, $value) { $this->vars[$key] = $value; }
}
$GLOBALS['wp_query'] = new HCOperationsTestQuery();
require getcwd() . '/helpcenter-hck-platform/helpcenter-hck-platform.php';
$callback = $GLOBALS['test_hooks']['template_redirect'][-1000][0] ?? null;
if (is_callable($callback)) { $callback(); }
$resolved = $GLOBALS['test_query_vars']['hc_page'] ?? 'missing';
trigger_error('simulated bootstrap fatal; hc_page=' . $resolved, E_USER_ERROR);
`;
const fatalRun = spawnSync('php', ['-r', phpBootstrap], { cwd: root, encoding: 'utf8' });
assert.equal(fatalRun.error, undefined, 'PHP runtime test must start successfully');
assert.notEqual(fatalRun.status, 0, 'the test fixture should terminate through its deliberate simulated fatal');
assert.match(fatalRun.stdout, /Support Operations could not load/,
  'fatal shutdown handler must emit the administrator diagnostic page');
assert.match(fatalRun.stdout, /simulated bootstrap fatal/,
  'the diagnostic page must include the actual simulated fatal message');
assert.match(fatalRun.stdout, /hc_page=support-operations-console/,
  'the early request fallback must set the Support Operations route before module import');
assert.match(fatalRun.stdout, /Bootstrap stage: combined plugin entry/,
  'the diagnostic must identify the exact early bootstrap stage');
assert.match(fatalRun.stderr, /simulated bootstrap fatal/,
  'the original PHP fatal must remain visible in the server error stream');
console.log('PASS: a real PHP E_USER_ERROR during plugin bootstrap is replaced with an admin diagnostic page.');
console.log('PASS: direct route recovery sets hc_page before HelpCenter/HCK modules load.');

const normalBootstrap = phpBootstrap
  .replace("$_SERVER['REQUEST_URI'] = '/support-operations/';", "$_SERVER['REQUEST_URI'] = '/helpcenter/';")
  .replace("if (is_callable($callback)) { $callback(); }\n$resolved = $GLOBALS['test_query_vars']['hc_page'] ?? 'missing';\ntrigger_error('simulated bootstrap fatal; hc_page=' . $resolved, E_USER_ERROR);", "echo 'buffer-level=' . ob_get_level();");
const normalRun = spawnSync('php', ['-r', normalBootstrap], { cwd: root, encoding: 'utf8' });
assert.equal(normalRun.status, 0, 'a normal non-Operations request should exit successfully');
assert.match(normalRun.stdout, /buffer-level=0/,
  'ordinary customer and agent requests must not be wrapped in the Support Operations output buffer');
console.log('PASS: output buffering remains scoped to the Support Operations route.');

const pathCollisionBootstrap = `
define('ABSPATH', getcwd() . '/');
define('HC_PLATFORM_DIR', getcwd() . '/helpcenter-hck-platform/');
define('HC_PLATFORM_URL', 'https://example.test/wp-content/plugins/helpcenter-hck-platform/');
define('HC_PATH', '/legacy-theme/helpcenter/');
define('HC_ADMIN_PATH', '/legacy-theme/helpcenter/admin/');
define('HC_TEMPLATES', '/legacy-theme/helpcenter/templates/');
define('HCK_VERSION', 'legacy-hck-loaded');
function trailingslashit($value) { return rtrim($value, '/') . '/'; }
function plugin_dir_url($file) { return 'https://example.test/wp-content/plugins/helpcenter-hck-platform/helpcenter/'; }
function add_action($hook, $callback, $priority = 10) {}
function get_query_var($key) { return $key === 'hc_page' ? 'support-operations-console' : ''; }
function status_header($status) {}
function current_user_can($capability) { return $capability === 'manage_options'; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function wp_die($message, $title = '', $args = array()) {
    echo 'STATUS=' . (int) ($args['response'] ?? 0) . ' TITLE=' . $title . ' ' . strip_tags($message);
    exit(0);
}
$GLOBALS['wp_query'] = (object) array('is_404' => true);
require getcwd() . '/helpcenter-hck-platform/helpcenter/helpcenter.php';
hc_router();
`;
const collisionRun = spawnSync('php', ['-r', pathCollisionBootstrap], { cwd: root, encoding: 'utf8' });
assert.equal(collisionRun.error, undefined, 'legacy-path runtime test must start successfully');
assert.equal(collisionRun.status, 0, 'the simulated wp_die path diagnostic should terminate cleanly');
assert.match(collisionRun.stdout, /STATUS=503 TITLE=HelpCenter path conflict/,
  'legacy theme path constants must stop the router with HTTP 503');
assert.match(collisionRun.stdout, /HC_PATH/,
  'the diagnostic must identify the conflicting constant');
assert.ok(collisionRun.stdout.includes('/legacy-theme/helpcenter/'),
  'the administrator diagnostic must show the current conflicting path');
assert.match(collisionRun.stdout, /Expected:/,
  'the administrator diagnostic must show the canonical plugin path');
console.log('PASS: a real HelpCenter router request with legacy path constants returns an explicit HTTP 503 diagnostic.');


console.log('PASS: release workflow covers the PHP regressions previously run only by validation.');
