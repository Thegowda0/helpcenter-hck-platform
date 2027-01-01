import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const sourcePath = new URL('../helpcenter-hck-platform/helpcenter/admin/agents.php', import.meta.url);
const phpSource = fs.readFileSync(sourcePath, 'utf8');
const scripts = [...phpSource.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
assert.ok(scripts.length >= 3, 'Support Agents page should contain its directory, account form and floating-action scripts');

// Replace PHP-only echo expressions with harmless values before compiling the
// browser code. This checks the actual inline JavaScript without executing it.
scripts.forEach((match, index) => {
  const js = match[1].replace(/<\?php[\s\S]*?\?>/g, 'null').trim();
  assert.ok(js.length > 0, 'Inline script ' + (index + 1) + ' should not be empty');
  new vm.Script(js, { filename: 'support-agents-inline-' + (index + 1) + '.js' });
});

assert.ok(
  phpSource.includes('data-agent-row data-search=') &&
  phpSource.includes('row.dataset.search.indexOf(q)'),
  'Agent directory rows must expose the data-search property consumed by the search filter'
);
assert.ok(
  phpSource.includes('a.helpcenter_workload_available===false||a.workload_available===false?null') &&
  phpSource.includes("active===null?'— / '+(capacity===null?'—':capacity):active+' / '+(capacity===null?'—':capacity)"),
  'Failed workload reads must stay unavailable in the directory instead of rendering as zero'
);
assert.ok(
  phpSource.includes("active===null||capacity===null?'Unavailable':active+' / '+capacity"),
  'Agent overview modal must display unavailable workload state'
);

console.log('Support Agents inline JavaScript and directory regressions passed.');
