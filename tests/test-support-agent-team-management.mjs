import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const phpPath = new URL('../helpcenter-hck-platform/helpcenter/admin/operations/agents-manager.php', import.meta.url);
const php = fs.readFileSync(phpPath, 'utf8');
const teamPath = new URL('../helpcenter-hck-platform/helpcenter/class-hc-agent-team-management.php', import.meta.url);
const teamPhp = fs.readFileSync(teamPath, 'utf8');
const scripts = [...php.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
const teamScripts = [...teamPhp.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
assert.ok(scripts.length >= 3, 'Support Agent admin page should include its existing scripts');
assert.ok(teamScripts.length >= 1, 'Integrated team renderer should include manager and queue control scripts');
[...scripts, ...teamScripts].forEach((match, index) => {
  const js = match[1].replace(/<\?php[\s\S]*?\?>/g, 'null').trim();
  assert.ok(js.length > 0, 'Inline script ' + (index + 1) + ' should not be empty');
  new vm.Script(js, { filename: 'support-agent-admin-' + (index + 1) + '.js' });
});
assert.ok(php.includes('name="manager_id" required'), 'Agent creation must require a manager selection');
assert.ok(php.includes('hc-agent-manager-field[hidden]'), 'Manager selector must hide cleanly when creating a manager account');
assert.ok(php.includes('syncManagerField()'), 'Account type changes must synchronise manager selector requirements');
assert.ok(php.includes('HC_Agent_Team_Management::render_admin_panel()'), 'Team controls must render inside Support Agent');
assert.ok(teamPhp.includes('enabled!==original'), 'Unchanged queue settings must not reset existing expiry/reason metadata');
assert.ok(php.includes('data-team-save') === false, 'Team management markup is rendered by the integrated backend renderer, not duplicated in this admin template');
console.log('Support Agent team management inline JavaScript regressions passed.');
