import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');

function block(startNeedle, endNeedle, label) {
  const start = source.indexOf(startNeedle);
  const end = source.indexOf(endNeedle, start);
  assert.ok(start >= 0 && end > start, label + ' is present and bounded');
  return source.slice(start, end);
}

const notes = block(
  "$('#privateNotesList')?.addEventListener('click',async e=>",
  "$('#privateNotesList')?.addEventListener('click',()=>{});",
  'private-note edit/delete handlers'
);
assert.doesNotMatch(notes, /(?:window\.)?alert\s*\(/,
  'private-note request failures do not produce a second browser alert');
assert.match(notes, /window\.prompt\(/, 'private-note editing still lets the agent edit existing note text');
assert.match(notes, /window\.confirm\(/, 'private-note deletion still requires confirmation');

const composer = block(
  "let privateNoteInFlight=false;$('#send').addEventListener('click',async e=>",
  'const hcEmailTemplates=',
  'composer and internal-note modal handlers'
);
assert.doesNotMatch(composer, /(?:window\.)?alert\s*\(/,
  'private-note save failures rely on the shared request toast');
assert.match(composer, /showAgentSystemToast\('warning'/,
  'internal-note local validation uses a warning toast');

const email = block(
  "$('#composeEmail')?.addEventListener",
  'function openSideComposer()',
  'follow-up email handlers'
);
assert.doesNotMatch(email, /(?:window\.)?alert\s*\(/,
  'follow-up email results do not use blocking alerts');
assert.match(email, /showAgentSystemToast\('success','Follow-up email sent'/,
  'successful follow-up email is confirmed with a success toast');
assert.match(email, /showAgentSystemToast\('warning'/,
  'missing email context or required content uses a warning toast');

const side = block(
  'function openSideComposer()',
  'function openCustomerEdit()',
  'side-conversation handlers'
);
assert.doesNotMatch(side, /(?:window\.)?alert\s*\(/,
  'side-conversation request failures use the shared toast and do not duplicate it');
assert.match(side, /showAgentSystemToast\('warning'/,
  'side-conversation validation and empty-agent states use warning toasts');
assert.match(side, /post\('hc_agent_workspace_side_create'/,
  'side-conversation creation continues using its original AJAX action');
assert.match(side, /post\('hc_agent_workspace_side_reply'/,
  'side-conversation replies continue using their original AJAX action');

const customer = block(
  "$('#saveCustomerDetails')?.addEventListener",
  "['prioritySelect','ticketStatusSelect','subStatusSelect','ticketTagsInput']",
  'customer details save handler'
);
assert.doesNotMatch(customer, /(?:window\.)?alert\s*\(/,
  'customer details failures rely on the shared request toast');
assert.match(customer, /showAgentSystemToast\('warning'/,
  'customer details validation uses a warning toast');
assert.match(customer, /post\('hc_agent_workspace_update'/,
  'customer details continue using the original workspace update action');

const metadata = block(
  "$('#saveTicketMeta')?.addEventListener",
  "$('#quickReplySelect')?.addEventListener",
  'HelpCenter/HCK ticket metadata save handlers'
);
assert.doesNotMatch(metadata, /(?:window\.)?alert\s*\(/,
  'ticket metadata failures do not show blocking duplicate alerts');
assert.match(metadata, /showAgentSystemToast\('success','Ticket details saved'/,
  'successful HelpCenter metadata save is confirmed through a success toast');
assert.match(metadata, /postHck\('hck_admin_change_priority'/,
  'HCK priority save continues to use the existing HCK action');

assert.match(source, /if\(json\.success===false\)reportAgentApiFailure\(action,json\)/,
  'shared requests report API failures through the colored toast system');
assert.match(source, /reportAgentRequestFailure\(action,requestError\)/,
  'shared requests report transport and HTTP failures through the colored toast system');

console.log('PASS: Agent Desk private notes, email, side conversations, customer details and ticket metadata use consistent colored toast outcomes.');
