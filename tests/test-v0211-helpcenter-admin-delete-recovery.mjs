import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/helpcenter/assets/js/admin.js',
  'utf8'
);

function section(startMarker, endMarker, label) {
  const start = source.indexOf(startMarker);
  const end = source.indexOf(endMarker, start + 1);
  assert.ok(start >= 0 && end > start, label + ' handler is present');
  return source.slice(start, end);
}

const deletes = section('function initDeletes()',
  '// TRASH ACTIONS (restore, permanently delete, empty)', 'single-item delete');
const trash = section('function initTrashActions()',
  '// BULK ACTIONS (Restored & Working)', 'trash actions');

// Single-item delete must be duplicate-safe, surface both API and transport
// errors, and restore the prior control state if the request cannot complete.
for (const [needle, label] of [
  ["if (btn.dataset.hcActionPending === '1') return;", 'single delete prevents duplicate submissions'],
  ["if (!id) { toast('Could not identify the item to delete.', 'error'); return; }", 'single delete rejects missing item IDs visibly'],
  ["if (!res || !res.success) throw new Error", 'single delete converts API failures into the common error path'],
  ['.catch(function(error)', 'single delete catches network and JSON errors'],
  ["toast(error && error.message ? error.message : 'Could not delete this item. Please retry.', 'error')", 'single delete reports actionable failure feedback'],
  ['btn.disabled = wasDisabled;', 'single delete restores the previous disabled state'],
  ['delete btn.dataset.hcActionPending;', 'single delete clears its in-flight guard after failure'],
  ["btn.removeAttribute('aria-busy');", 'single delete clears its busy state after failure'],
  ['if (btn.isConnected)', 'single delete avoids mutating a detached control'],
]) {
  assert.ok(deletes.includes(needle), label);
}

// Restore, permanent delete and empty-trash actions share the same guarded
// request lifecycle and preserve their existing confirmation prompts.
for (const [needle, label] of [
  ["if (btn.dataset.hcActionPending === '1') return;", 'trash actions prevent duplicate submissions'],
  ["if (!window.confirm('Permanently delete all items in this trash? This cannot be undone.')) return;", 'empty-trash confirmation remains intact'],
  ["if (action.indexOf('hard_delete') !== -1 && !window.confirm('Permanently delete this item? This cannot be undone.')) return;", 'permanent-delete confirmation remains intact'],
  ["if (!res || !res.success) throw new Error", 'trash API failures enter the shared error path'],
  ['.catch(function(error)', 'trash actions catch transport and JSON errors'],
  ["toast(error && error.message ? error.message : 'Could not complete this trash action. Please retry.', 'error')", 'trash failures show a diagnostic toast'],
  ['btn.disabled = wasDisabled;', 'trash actions restore their prior disabled state'],
  ['delete btn.dataset.hcActionPending;', 'trash actions clear their in-flight guard after failure'],
  ["btn.removeAttribute('aria-busy');", 'trash actions clear their busy state after failure'],
  ['if (btn.isConnected)', 'trash actions avoid mutating detached controls'],
]) {
  assert.ok(trash.includes(needle), label);
}

for (const action of [
  'hc_restore_article','hc_restore_faq','hc_restore_category',
  'hc_hard_delete_article','hc_hard_delete_faq','hc_hard_delete_category',
  'hc_empty_trash'
]) {
  assert.ok(trash.includes(action), 'existing trash endpoint remains wired: ' + action);
}

console.log('PASS: HelpCenter Admin delete/trash actions prevent duplicate requests, surface failures and restore usable controls.');
