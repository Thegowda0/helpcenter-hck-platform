import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = 'helpcenter-hck-platform/hck-ticket';
const clients = [
  fs.readFileSync(path.join(root, 'assets/admin/admin.js'), 'utf8'),
  fs.readFileSync(path.join(root, 'assets/customer/customer.js'), 'utf8')
].join('\n');

const clientActions = new Set();
for (const match of clients.matchAll(/(?:\bajax|\bpost|\bhckAdminPostForm)\s*\(\s*['"]([a-z][a-z0-9_]+)['"]/gi)) {
  if (match[1].startsWith('hck_')) clientActions.add(match[1]);
}
for (const match of clients.matchAll(/\.append\(\s*['"]action['"]\s*,\s*['"]([a-z][a-z0-9_]+)['"]/gi)) {
  if (match[1].startsWith('hck_')) clientActions.add(match[1]);
}
assert.ok(clientActions.size > 0, 'HCK browser clients expose AJAX action names');

function collectPhpFiles(directory) {
  const out = [];
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) out.push(...collectPhpFiles(full));
    else if (entry.isFile() && entry.name.endsWith('.php')) out.push(full);
  }
  return out;
}

const hooks = new Set();
const phpFiles = collectPhpFiles(root);
for (const file of phpFiles) {
  const source = fs.readFileSync(file, 'utf8');
  for (const match of source.matchAll(/add_action\s*\(\s*['"]wp_ajax_(?:nopriv_)?([a-z0-9_]+)['"]/gi)) {
    hooks.add(match[1]);
  }
}

const missing = [...clientActions].filter(action => !hooks.has(action)).sort();
assert.deepEqual(missing, [],
  'every HCK AJAX action used by admin/customer JavaScript must be registered in an HCK PHP module');

for (const expected of [
  'hck_bulk_assign_tickets',
  'hck_rate_ticket',
  'hck_r2_test',
  'hck_r2_migrate',
  'hck_resend_guest_access'
]) {
  assert.ok(hooks.has(expected), 'module registration must include ' + expected);
}

console.log('PASS: all ' + clientActions.size + ' HCK browser AJAX actions map to PHP wp_ajax handlers across the full HCK module tree.');
