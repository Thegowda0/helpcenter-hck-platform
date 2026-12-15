import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const portalPath = new URL('../helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', import.meta.url);
const phpSource = fs.readFileSync(portalPath, 'utf8');

// Compile the main browser script embedded in the PHP agent portal. This
// catches JavaScript syntax regressions that "node --check *.js" cannot see.
const scriptMarker = '<script data-cfasync="false">\n        (()=>{';
const markerAt = phpSource.indexOf(scriptMarker);
assert.notEqual(markerAt, -1, 'Main agent portal script marker must exist');

const scriptStart = phpSource.indexOf('>', markerAt) + 1;
const scriptEnd = phpSource.indexOf('</script>', scriptStart);
assert.notEqual(scriptEnd, -1, 'Main agent portal script must have a closing tag');

const inlineScript = phpSource.slice(scriptStart, scriptEnd);
assert.ok(inlineScript.trim().startsWith('(()=>{'), 'Expected the portal script IIFE');
assert.ok(inlineScript.trimEnd().endsWith('})();'), 'Expected the portal script IIFE to close');

new vm.Script(inlineScript, { filename: 'helpcenter-agent-portal.inline.js' });

// A lexical let declared below an earlier reference can remain in the
// temporal dead zone if initialization code dispatches an event synchronously.
// Require composer state to be initialized before any handler can read it.
const declaration = inlineScript.indexOf("let crmComposerMode='reply'");
const firstReference = inlineScript.indexOf('crmComposerMode');
assert.notEqual(declaration, -1, 'CRM composer state declaration must exist');
assert.equal(firstReference, declaration + 'let '.length, 'CRM composer identifier must first appear in its declaration');
assert.equal(
  inlineScript.split("let crmComposerMode='reply'").length - 1,
  1,
  'CRM composer state must have exactly one lexical declaration'
);


// Restore the v0.1.50 direct event wiring for controls that are static in this workspace.
assert.ok(inlineScript.includes("document.querySelectorAll('.tabs .tab[data-tab]').forEach(button=>button.addEventListener('click'"), 'queue tabs must have direct button listeners');
assert.ok(inlineScript.includes("document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(button=>button.addEventListener('click'"), 'customer context buttons must have direct button listeners');
assert.ok(inlineScript.includes("document.querySelectorAll('#composer [data-compose-mode]').forEach(button=>button.addEventListener('click'"), 'Reply / Private Note buttons must have direct button listeners');
assert.ok(!inlineScript.includes('One capture-phase dispatcher owns workspace switching controls'), 'static workspace controls must not depend on the shared capture dispatcher');
assert.ok(inlineScript.includes('await refreshPortalNonces();return post(action,data,false);'), 'HelpCenter requests must retry once after nonce refresh');
assert.ok(inlineScript.includes('await refreshPortalNonces();return postHck(action,data,false);'), 'HCK requests must retry once after nonce refresh');

// Private Note selection must survive incremental transcript polling.
assert.ok(inlineScript.includes("if(!incremental)setComposerMode('reply')"), 'incremental ticket refresh must not reset the composer mode');

// Exercise the real claim predicate with assigned, unassigned and closed HCK ticket data.
const claimHelper = inlineScript.match(/function agentCanTakeHckTicket\(data\)\{[\s\S]*?\n\}/);
assert.ok(claimHelper, 'HCK claim visibility must use a testable server-data predicate');
const claimContext = vm.createContext({});
new vm.Script(claimHelper[0] + `
globalThis.claimChecks = [
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'open',agent_id:0,assigned_to:0,assigned_agent_id:0,agent_name:'Unassigned'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'open',agent_id:42,assigned_to:42,agent_name:'Assigned Agent'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'open',agent_id:0,assigned_to:42,agent_name:'Unassigned'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'open',agent_id:0,assigned_to:0,assigned_agent_id:42,agent_name:'Assigned Agent'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'open',agent_id:0,assigned_to:0,agent_name:'Agent Name'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:true,ticket:{status:'open',agent_id:0,assigned_to:0,agent_name:'Unassigned'}}),
  agentCanTakeHckTicket({can_claim:true,can_handle:false,ticket:{status:'closed',agent_id:0,assigned_to:0,agent_name:'Unassigned'}})
];
`).runInContext(claimContext);
assert.deepEqual(Array.from(claimContext.claimChecks), [true,false,false,false,false,false,false]);

assert.ok(inlineScript.includes('hckPreviousRequestSeq=0'), 'HCK ticket request generation state must exist');
assert.ok(inlineScript.includes('const requestGeneration=++hckPreviousRequestSeq;'), 'every HCK details load must carry a request generation');
assert.ok(inlineScript.includes("post('hc_agent_hck_ticket',{ticket_id:requestedTicketId,current_hc_ticket_id:currentHcId})"), 'HCK details must request the ticket ID passed to the loader, not mutable global state');
assert.ok(inlineScript.includes('if(requestGeneration!==hckPreviousRequestSeq||Number(activeHck)!==requestedTicketId)return false;'), 'late HCK responses must not overwrite the currently selected ticket');
assert.ok(inlineScript.includes("$('#claim').hidden=true;$('#claim').disabled=true;$('#claim').dataset.canClaim='0';"), 'Claim must be hidden and disabled while a different HCK ticket is loading');
assert.ok(inlineScript.includes("b.dataset.canClaim!=='1'||Number(b.dataset.ticketId)!==ticketId"), 'the Take ticket click must re-check the selected ticket and server-derived claim state');

console.log('PASS: main agent portal inline JavaScript parses');
console.log('PASS: CRM composer state initializes before any composer reference');


// Verify the assignment picker state transition with a minimal DOM double.
assert.ok(inlineScript.includes("function setAssignmentControlsEnabled(enabled)"), 'assignment state helper must exist');
assert.ok(inlineScript.includes("setAssignmentControlsEnabled(false)"), 'assignment controls must be locked during ticket loading');
assert.ok(inlineScript.includes("setAssignmentControlsEnabled(canAssign)"), 'assignment controls must follow server permission after ticket load');
assert.ok(phpSource.includes("$can_assign=($is_assigned || self::supervisor())"), 'server must derive assignment permission from current ownership/supervisor state');
assert.ok(phpSource.includes("'can_assign'=>$can_assign"), 'ticket responses must include can_assign');

const assignmentHelper = inlineScript.match(/function setAssignmentControlsEnabled\(enabled\)\{[\s\S]*?\n \}/);
assert.ok(assignmentHelper, 'assignment state helper must be extractable for behavior testing');
const assignmentIds = ['assignAgent', 'assignAgentSearch', 'hcAssignmentPickerToggle', 'assignTicket'];
const mockElements = Object.fromEntries(assignmentIds.map(id => [id, {
  disabled: true,
  hidden: false,
  attributes: {},
  setAttribute(name, value) { this.attributes[name] = value; }
}]));
mockElements.hcAssignmentPickerPanel = { hidden: false };
const assignmentContext = vm.createContext({
  document: { getElementById(id) { return mockElements[id] || null; } }
});
new vm.Script(assignmentHelper[0] + '\nsetAssignmentControlsEnabled(true);').runInContext(assignmentContext);
for (const id of assignmentIds) assert.equal(mockElements[id].disabled, false, id + ' should enable when reassignment is permitted');
mockElements.hcAssignmentPickerPanel.hidden = false;
mockElements.hcAssignmentPickerToggle.attributes['aria-expanded'] = 'true';
vm.runInContext('setAssignmentControlsEnabled(false);', assignmentContext);
for (const id of assignmentIds) assert.equal(mockElements[id].disabled, true, id + ' should disable when reassignment is forbidden');
assert.equal(mockElements.hcAssignmentPickerPanel.hidden, true, 'permission loss should close the assignment picker');
assert.equal(mockElements.hcAssignmentPickerToggle.attributes['aria-expanded'], 'false', 'closed picker must expose aria-expanded=false');

// Verify every request action used by the inline dashboard has a registered AJAX hook.
const liveSupportSource = fs.readFileSync(new URL('../helpcenter-hck-platform/helpcenter/class-hc-live-support.php', import.meta.url), 'utf8');
const hckAjaxSource = fs.readFileSync(new URL('../helpcenter-hck-platform/hck-ticket/hck-ajax.php', import.meta.url), 'utf8');
const ajaxSources = phpSource + liveSupportSource + hckAjaxSource;
const wrappedActions = [...new Set([...inlineScript.matchAll(/\bpost(?:Hck)?\(\s*['"]([^'"]+)['"]/g)].map(match => match[1]))];
const formActions = [...new Set([...inlineScript.matchAll(/\.append\('action','([^']+)'\)/g)].map(match => match[1]))];
const missingActions = [...new Set([...wrappedActions, ...formActions])]
  .filter(action => !ajaxSources.includes('wp_ajax_' + action));
assert.deepEqual(missingActions, [], 'all Agent Desk AJAX actions must map to registered wp_ajax handlers');

// Multipart reply requests and XHR uploads must recover from stale tokens once.
assert.ok(inlineScript.includes("const postFormData=async(form,nonceKind='agent'"), 'multipart requests must use the nonce-aware FormData helper');
assert.ok(inlineScript.includes("postFormData(entry.formData,'hck'"), 'HCK replies must use the nonce-aware helper');
assert.ok(inlineScript.includes("postFormData(fd,'agent'"), 'HelpCenter staged replies must use the nonce-aware helper');
assert.ok(inlineScript.includes('await refreshPortalNonces();if(run!==agentUploadSequence||!agentUploading)return;uploadOne(file,true);'), 'uploads must retry once after nonce refresh without reviving a cancelled upload');
assert.ok(inlineScript.includes('cancelAgentUpload.onclick=()=>{agentUploadSequence++;'), 'cancelling an upload must invalidate delayed nonce retries');
assert.ok(!inlineScript.includes('hc_agent_realtime_relay'), 'the unregistered pre-save relay action must not remain');
assert.ok(!inlineScript.includes('publishAgentLiveMessage'), 'public HelpCenter replies must not depend on pre-save realtime delivery');



// Notification settings are optional UI. Their DOM insertion must never throw
// and abort registration of the dashboard's remaining event handlers.
assert.ok(inlineScript.includes("while(alertAnchor&&alertAnchor.parentNode!==header)alertAnchor=alertAnchor.parentNode;"), 'alert settings resolve a direct-child insertion anchor before insertBefore');
assert.ok(inlineScript.includes("if(alertAnchor)header.insertBefore(host,alertAnchor);else header.appendChild(host);"), 'alert settings fall back to appendChild when no direct anchor exists');
assert.ok(inlineScript.includes("let alertTarget=host.parentNode;if(alertTarget&&alertTarget.isConnected&&!el.contains(host)&&!host.contains(el))alertTarget.insertBefore(el,host);"), 'floating alert relocation inserts relative to the actual parent and avoids ancestor cycles');
assert.ok(!inlineScript.includes("header.insertBefore(host,header.querySelector("), 'unsafe descendant reference is not passed directly to insertBefore');
assert.ok(inlineScript.includes("Notification settings initialization failed; dashboard controls remain available."), 'notification initialization errors are contained instead of aborting Agent Desk setup');

console.log('PASS: assignment state transitions and registered AJAX endpoint coverage');
console.log('PASS: multipart message saves and uploads recover from stale nonce state');
