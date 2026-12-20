import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/helpcenter/assets/js/admin.js',
  'utf8'
);
const start = source.indexOf('function initSearch()');
const end = source.indexOf('function renderRow(type, row)', start);
assert.ok(start >= 0 && end > start, 'HelpCenter Admin live-search handler exists');
const handler = source.slice(start, end);

for (const [needle, label] of [
  ["function restoreInitialList()", 'clearing search restores the server-rendered list'],
  ["if (spinner) spinner.style.display = 'none';", 'restoring the initial list clears the spinner'],
  ["if (requestId !== searchRequestId) return;", 'stale responses cannot replace newer query results'],
  ["response.text().then(function(raw)", 'response text is validated before JSON parsing'],
  ["catch (error) { throw new Error('The search endpoint returned an invalid response", 'invalid JSON becomes a visible request failure'],
  ["if (!response.ok) throw new Error", 'non-2xx HTTP responses become visible errors'],
  ["if (!res || !res.success) throw new Error", 'WordPress API errors are not silently ignored'],
  ["!Array.isArray(res.data.rows)", 'unexpected payload shapes are rejected'],
  [".catch(function(error)", 'transport and payload failures are caught'],
  ["toast(error && error.message ? error.message : 'Could not load search results. Please try again.', 'error')", 'current-query failures show a diagnostic toast'],
  [".finally(function() { if (requestId === searchRequestId && spinner) spinner.style.display = 'none'; });", 'the current request always clears its spinner'],
]) {
  assert.ok(handler.includes(needle), label);
}

assert.ok(!handler.includes('.catch(function() {})'),
  'admin live search must not silently swallow request errors');

console.log('PASS: HelpCenter Admin live search reports transport/API failures and preserves stale-response and spinner guards.');
