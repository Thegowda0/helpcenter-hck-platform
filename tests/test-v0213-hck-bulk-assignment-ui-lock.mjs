import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/assets/admin/admin.js',
  'utf8'
);
const start = source.indexOf('var bulkAssignBusy=false;');
const end = source.indexOf("var createOnBehalf=document.getElementById('hckCreateOnBehalfForm')", start);
assert.ok(start >= 0 && end > start, 'HCK bulk assignment controller exists');
const handler = source.slice(start, end);

for (const [needle, label] of [
  ['if(bulkAssignBusy)return;', 'bulk assignment blocks a second in-flight submission'],
  ['var controls=[bulkAssignBtn,bulkRemoveBtn].filter(Boolean);', 'both assign and remove controls are locked together'],
  ['button.setAttribute(\'aria-busy\',\'true\');', 'locked controls expose aria-busy'],
  ["fd.append('action','hck_bulk_assign_tickets');", 'the existing guarded HCK bulk endpoint remains in use'],
  ["fd.append('nonce',data.nonce||'');", 'the HCK nonce remains attached'],
  ["ids.forEach(function(id){fd.append('ticket_ids[]',id);});", 'all selected IDs are included'],
  ['response.text().then(function(raw)', 'the response body is checked before parsing'],
  ['if(!response.ok||!payload||!payload.success)throw new Error', 'HTTP and API failures enter the failure path'],
  ["var resultData=payload.data||{},hasPartialFailure=Number(resultData.capacity_skipped||0)>0||Number(resultData.failed||0)>0;", 'capacity and concurrent-write skips are distinguished from full success'],
  ["toast(resultData.message||'Bulk assignment completed.',hasPartialFailure?'warning':'success');", 'partial assignment failures use a warning toast rather than a success state'],
  [".catch(function(error)", 'network and JSON errors are caught'],
  ["toast(error&&error.message||'Bulk assignment failed.','error');", 'bulk-assignment failures are visible'],
  ['.finally(function(){', 'the controls always leave their in-flight state'],
  ['if(!reloadQueued)originals.forEach(function(item)', 'controls restore after failure but remain locked for successful navigation'],
  ['item.button.disabled=item.disabled;', 'prior disabled states are preserved'],
  ['item.button.innerHTML=item.html;', 'original button labels are restored'],
  ["item.button.removeAttribute('aria-busy');", 'aria-busy is cleared after failure'],
  ['if(!item.button.isConnected)return;', 'detached buttons are not mutated'],
]) {
  assert.ok(handler.includes(needle), label);
}

const server = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/hck-ajax.php',
  'utf8'
);
const endpoint = server.slice(server.indexOf('function hck_ajax_bulk_assign_tickets()'));
assert.ok(endpoint.includes("hck_is_supervisor_user()"),
  'bulk assignment remains supervisor-only on the server');
assert.ok(endpoint.includes("check_ajax_referer('hck_nonce', 'nonce')"),
  'bulk assignment remains nonce-protected on the server');
assert.ok(endpoint.includes('count($ids) > 200'),
  'bulk assignment retains its 200-ticket request limit');
assert.ok(endpoint.includes('hck_commit_agent_assignment($id, $agent_id, $actor_id, false, true)'),
  'each ticket continues through the existing atomic guarded assignment helper');

console.log('PASS: HCK bulk assign/remove actions block duplicate requests, recover errors and retain server safeguards.');
