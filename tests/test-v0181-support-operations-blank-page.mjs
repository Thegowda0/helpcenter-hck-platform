import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const helpcenter = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const operationsView = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');

assert.match(plugin, /\* Version: 0\.1\.81/);
assert.match(plugin, /define\('HC_PLATFORM_VERSION', '0\.1\.81'\)/);
assert.match(plugin, /if\s*\(defined\('HC_VERSION'\)\)\s*\{/,
  'only a duplicate HelpCenter loader blocks the combined plugin');
assert.doesNotMatch(plugin, /defined\('HC_VERSION'\)\s*\|\|\s*defined\('HCK_VERSION'\)/,
  'a separately loaded HCK module must not prevent HelpCenter from booting');
assert.match(plugin, /A separately loaded HCK module is supported/,
  'duplicate-loader warning explains the supported HCK coexistence');
assert.match(plugin, /Support Operations is blocked by a duplicate HelpCenter loader/,
  'a duplicate HelpCenter source produces a direct page diagnostic instead of a blank response');
console.log('PASS: a separately loaded HCK module no longer suppresses the HelpCenter bootstrap');

const fallbackAt = helpcenter.indexOf("add_action('template_redirect', 'hc_platform_support_operations_request_fallback', 0);");
const routerAt = helpcenter.indexOf("add_action('template_redirect', 'hc_router', 1);");
assert.ok(fallbackAt >= 0 && routerAt > fallbackAt,
  'direct request fallback runs before the HelpCenter router');
assert.match(helpcenter, /home_url\('\/support-operations\/'\)/,
  'fallback compares against the actual configured site path');
assert.match(helpcenter, /set_query_var\('hc_page', 'support-operations-console'\)/,
  'fallback restores the route query variable even with stale rewrite rules');
assert.match(helpcenter, /\$GLOBALS\['wp_query'\]->set\('hc_page', 'support-operations-console'\)/,
  'fallback also repairs the active WP_Query object');
console.log('PASS: /support-operations/ is resolved even when rewrite entries are stale');

assert.match(helpcenter, /ob_start\(\)/,
  'Support Operations response is buffered before route handlers run');
assert.match(helpcenter, /register_shutdown_function\('hc_platform_support_operations_fatal_diagnostic'\)/,
  'fatal error diagnostic is registered before the page renderer runs');
assert.match(helpcenter, /E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR/,
  'diagnostic handles unrecoverable PHP error types');
assert.match(helpcenter, /\[HelpCenter Support Operations\] Fatal PHP error/,
  'full fatal details are written to the PHP error log');
assert.match(helpcenter, /current_user_can\('manage_options'\)/,
  'technical details are reserved for site administrators');
assert.match(helpcenter, /Support Operations could not load/,
  'a fatal renderer error produces a human-readable error page');
assert.match(helpcenter, /array\('response' => 403\)/,
  'insufficient permissions produce an explicit HTTP 403 response');
assert.match(helpcenter, /Support Operations access required/,
  'insufficient permissions no longer look like a blank screen');
console.log('PASS: fatal renderer errors and access-denied cases are visible rather than blank');

assert.match(operationsView, /wp_die\([\s\S]*?Support Operations access required/,
  'the standalone operations template also reports access denial explicitly');
assert.match(operationsView, /id="hcops-global-toast"/,
  'the prior global operations diagnostic toast remains in place');
console.log('PASS: v0.1.80 workspace diagnostics and permission safety remain intact');

console.log('All v0.1.81 Support Operations blank-page recovery checks passed.');
