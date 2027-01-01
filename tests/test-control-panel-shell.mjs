import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const rewrite = read('helpcenter-hck-platform/helpcenter/class-hc-rewrite.php');
const router = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const entry = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const admin = read('helpcenter-hck-platform/helpcenter/class-hc-admin.php');
const operations = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');
const agentPortal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');

for (const label of [
  'Overview',
  'Create Account',
  'Agent Directory',
  'Teams & Management',
  'Announcements',
  'Bug Reports',
  'Users & Roles',
  'Control Panel Settings'
]) {
  assert.ok(shell.includes(label), 'Control Panel must include the ' + label + ' workspace');
}

assert.ok(rewrite.includes("^control-panel/?$"), 'Control Panel overview must have a canonical path route');
assert.match(rewrite, /hc_control_panel_route=\$matches\[1\]/,
  'Nested Control Panel workspaces must be represented by a path query variable');
assert.match(rewrite, /\$vars\[\]\s*=\s*'hc_control_panel_route'/,
  'Control Panel route query variable must be registered');
assert.match(router, /if\s*\(\$page\s*===\s*'control-panel'\)/,
  'The page router must dispatch the Control Panel template');
assert.match(router, /admin-agents[\s\S]{0,240}\/control-panel\/agent-directory\//,
  'The former HelpCenter Support Agents route must redirect to Agent Directory');
assert.match(router, /array\('agents',\s*'agent-details'\)[\s\S]{0,260}\/control-panel\/agent-directory\//,
  'Former Support Operations agent pages must redirect to Agent Directory');
assert.match(entry, /function\s+hc_platform_control_panel_is_request/,
  'Early route recovery must recognise Control Panel URLs');
assert.match(entry, /set_query_var\('hc_page',\s*'control-panel'\)/,
  'Early route recovery must dispatch the Control Panel even before rewrite refresh');

assert.match(admin, /'label'\s*=>\s*'Control Panel'/,
  'HelpCenter admin navigation must display Control Panel');
assert.match(admin, /home_url\('\/control-panel\/'\)/,
  'HelpCenter admin navigation must open the canonical Control Panel path');
assert.match(operations, /data-control-panel-link/,
  'Support Operations must link to the new Control Panel');
assert.doesNotMatch(operations, /<a[^>]*data-ops-tab="agents"[^>]*>/,
  'Support Operations must not keep the old Support Agents navigation item');
assert.match(operations, /home_url\('\/control-panel\/agent-directory\/'\)/,
  'Agent overview actions must lead to the new Agent Directory');

assert.match(shell, /method="get"/,
  'Search must use a standard GET request');
assert.doesNotMatch(shell, /href\s*=\s*["']#/i,
  'Control Panel navigation must not use fragment-only links');
assert.doesNotMatch(shell, /\bfetch\s*\(|XMLHttpRequest|admin-ajax\.php|wp_ajax_/i,
  'Control Panel shell must not use AJAX navigation or AJAX data actions');
assert.match(shell, /home_url\('\/control-panel\/'/,
  'All workspace routes must be based on the canonical Control Panel path');
assert.ok(shell.includes("'performance' => array") && shell.includes("'workload' => array") && shell.includes("$cp_url('teams-and-management/' . $key)"),
  'Team performance and workload must be generated as separate standard paths');
assert.ok(shell.includes("'assignment' => array") && shell.includes("$cp_url('settings/' . $key)"),
  'Assignment settings must be generated as a standard path');

assert.match(agentPortal, /window\.location\.hash\.toLowerCase\(\)==='#hc-ai-tab-knowledge'/,
  'Support Agent must remove the legacy AI Knowledge fragment from its address');
assert.match(agentPortal, /window\.history\.replaceState\(window\.history\.state,document\.title,window\.location\.pathname\+window\.location\.search\)/,
  'Legacy fragment cleanup must not trigger another page request');

console.log('PASS: Control Panel server routes, navigation, no-AJAX shell and legacy Support Agent fragment cleanup');
"),
  'Control Panel overview must have a canonical path route');
assert.match(rewrite, /hc_control_panel_route=\$matches\[1\]/,
  'Nested Control Panel workspaces must be represented by a path query variable');
assert.match(rewrite, /\$vars\[\]\s*=\s*'hc_control_panel_route'/,
  'Control Panel route query variable must be registered');
assert.match(router, /if\s*\(\$page\s*===\s*'control-panel'\)/,
  'The page router must dispatch the Control Panel template');
assert.match(router, /admin-agents[\s\S]{0,240}\/control-panel\/agent-directory\//,
  'The former HelpCenter Support Agents route must redirect to Agent Directory');
assert.match(router, /array\('agents',\s*'agent-details'\)[\s\S]{0,260}\/control-panel\/agent-directory\//,
  'Former Support Operations agent pages must redirect to Agent Directory');
assert.match(entry, /function\s+hc_platform_control_panel_is_request/,
  'Early route recovery must recognise Control Panel URLs');
assert.match(entry, /set_query_var\('hc_page',\s*'control-panel'\)/,
  'Early route recovery must dispatch the Control Panel even before rewrite refresh');

assert.match(admin, /'label'\s*=>\s*'Control Panel'/,
  'HelpCenter admin navigation must display Control Panel');
assert.match(admin, /home_url\('\/control-panel\/'\)/,
  'HelpCenter admin navigation must open the canonical Control Panel path');
assert.match(operations, /data-control-panel-link/,
  'Support Operations must link to the new Control Panel');
assert.doesNotMatch(operations, /home_url\('\/support-operations\/agents\/'\)/,
  'Support Operations must not keep a second Support Agents navigation destination');

assert.match(shell, /method="get"/,
  'Search must use a standard GET request');
assert.doesNotMatch(shell, /href\s*=\s*["']#/i,
  'Control Panel navigation must not use fragment-only links');
assert.doesNotMatch(shell, /\bfetch\s*\(|XMLHttpRequest|admin-ajax\.php|wp_ajax_/i,
  'Control Panel shell must not use AJAX navigation or AJAX data actions');
assert.match(shell, /home_url\('\/control-panel\/'/,
  'All workspace routes must be based on the canonical Control Panel path');
assert.match(shell, /teams-and-management\/performance/,
  'Team performance must have its own standard path');
assert.match(shell, /teams-and-management\/workload/,
  'Team workload must have its own standard path');
assert.match(shell, /settings\/assignment/,
  'Assignment settings must have their own standard path');

assert.match(agentPortal, /window\.location\.hash\.toLowerCase\(\)==='#hc-ai-tab-knowledge'/,
  'Support Agent must remove the legacy AI Knowledge fragment from its address');
assert.match(agentPortal, /window\.history\.replaceState\(window\.history\.state,document\.title,window\.location\.pathname\+window\.location\.search\)/,
  'Legacy fragment cleanup must not trigger another page request');

console.log('PASS: Control Panel server routes, navigation, no-AJAX shell and legacy Support Agent fragment cleanup');
