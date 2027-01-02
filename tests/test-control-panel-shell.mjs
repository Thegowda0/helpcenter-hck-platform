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

assert.ok(rewrite.includes("add_rewrite_rule('^control-panel/?$'"),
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
assert.doesNotMatch(operations, /<a[^>]*data-ops-tab="agents"[^>]*>/,
  'Support Operations must not keep the old Support Agents navigation item');
assert.match(operations, /home_url\('\/control-panel\/agent-directory\/'\)/,
  'Agent overview actions must lead to the new Agent Directory');

assert.match(shell, /method="get"/,
  'Search must use a standard GET request');
assert.doesNotMatch(shell, /href\s*=\s*["']#/i,
  'Control Panel navigation must not use fragment-only links');
assert.doesNotMatch(shell, /\bfetch\s*\(|XMLHttpRequest|wp_ajax_/i,
  'Control Panel shell must not implement AJAX navigation or mutation actions');
assert.equal((shell.match(/admin-ajax\.php/g) || []).length, 1,
  'the only AJAX URL in the shell is the read-only live agent snapshot transport');
assert.match(shell, /nonce' => wp_create_nonce\('hc_cp_agent_snapshot'\)/,
  'the live agent snapshot transport must be nonce-protected');
assert.match(shell, /home_url\('\/control-panel\/'/,
  'All workspace routes must be based on the canonical Control Panel path');
assert.ok(shell.includes("'performance' => array")
  && shell.includes("'workload' => array")
  && shell.includes("$cp_url('teams-and-management/' . $key)"),
  'Team performance and workload must be generated as separate standard paths');
assert.ok(shell.includes("'assignment' => array")
  && shell.includes("$cp_url('settings/' . $key)"),
  'Assignment settings must be generated as a standard path');
assert.match(shell, /wp_safe_redirect\(\$cp_url\('teams-and-management\/managers'\), 301\)/,
  'Teams & Management root must canonicalise to the Managers List route');
assert.match(shell, /wp_safe_redirect\(\$cp_url\('settings\/general'\), 301\)/,
  'Settings root must canonicalise to the General Settings route');

assert.match(agentPortal, /window\.location\.hash\.toLowerCase\(\)==='#hc-ai-tab-knowledge'/,
  'Support Agent must remove the legacy AI Knowledge fragment from its address');
assert.match(agentPortal, /window\.history\.replaceState\(window\.history\.state,document\.title,window\.location\.pathname\+window\.location\.search\)/,
  'Legacy fragment cleanup must not trigger another page request');

console.log('PASS: Control Panel server routes, navigation, no-AJAX shell and legacy Support Agent fragment cleanup');
