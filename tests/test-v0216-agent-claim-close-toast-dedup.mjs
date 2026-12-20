import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const start = source.indexOf("$('#close').onclick=async()=>");
const end = source.indexOf("document.querySelectorAll('[data-assist]')", start);
assert.ok(start >= 0 && end > start, 'Agent Desk exposes the close and claim action handlers');

const actions = source.slice(start, end);
assert.doesNotMatch(actions, /alert\s*\(/,
  'close and claim failures must not open blocking browser alerts after the toast layer reports them');
assert.match(actions, /post\('hc_agent_close'/,
  'closing a HelpCenter ticket continues using the shared request helper');
assert.match(actions, /post\('hc_agent_hck_claim'/,
  'claiming an HCK ticket continues using the shared request helper');
assert.match(actions, /post\('hc_agent_claim'/,
  'claiming a HelpCenter ticket continues using the shared request helper');
assert.match(actions, /goHome\(\)/,
  'successful close still returns the agent to the inbox');
assert.match(actions, /openHckPreviousTicket\(ticketId,false\)/,
  'failed HCK claim still reloads the ticket to reconcile current claimability');
assert.match(actions, /openTicket\(ticketId,false\)/,
  'failed HelpCenter claim still reloads the ticket to reconcile current claimability');
assert.match(actions, /finally\{\$\('#close'\)\.disabled=false\}/,
  'the close control is restored after either a successful or failed request');
assert.match(actions, /claimButton\.disabled=claimButton\.hidden\|\|claimButton\.dataset\.canClaim!=='1'/,
  'the HelpCenter claim control restores the server-authoritative enabled state');

assert.match(source, /if\(json\.success===false\)reportAgentApiFailure\(action,json\)/,
  'the shared request helper reports API-level failures through the colored system toast');
assert.match(source, /reportAgentRequestFailure\(action,requestError\)/,
  'the shared request helper reports transport/HTTP failures through the colored system toast');

console.log('PASS: Agent Desk claim/close failures use one toast path and retain action recovery.');
