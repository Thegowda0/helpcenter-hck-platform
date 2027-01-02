import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const resetStart = portal.indexOf('function resetTicketDetailsForLoading(id)');
const openStart = portal.indexOf('async function openTicket(id,incremental=false)', resetStart);
const openEnd = portal.indexOf('async function openLiveTicket(id)', openStart);
assert.ok(resetStart >= 0 && openStart > resetStart && openEnd > openStart, 'agent ticket loading functions exist');
const reset = portal.slice(resetStart, openStart);
const open = portal.slice(openStart, openEnd);

assert.match(reset, /composer\.classList\.add\('hidden'\)/,
  'switching tickets hides the prior composer while the new ticket is loading');
assert.match(open, /if\(!r\.success\)\{if\(incremental\)return;/,
  'failed incremental refresh returns without replacing the existing thread');
assert.match(open, /if\(incremental\)return;\$\('#replyText'\)\.disabled=true;\$\('#composer'\)\.classList\.add\('hidden'\)/,
  'a failed initial fetch keeps the reply input disabled and composer hidden');
assert.match(open, /catch\(e\)\{if\(!incremental\)\{\$\('#replyText'\)\.disabled=true;\$\('#composer'\)\.classList\.add\('hidden'\)/,
  'an initial load exception also fails closed instead of enabling blind replies');
assert.match(open, /id="retryTicketLoad">Retry loading[\s\S]*openTicket\(id,false\)/,
  'the retry action remains available after a failed initial load');
assert.match(open, /const queueReadOnly=isAgentQueueReadOnly\('helpcenter'\);\$\('#replyText'\)\.disabled=!d\.can_handle\|\|queueReadOnly;\$\('#composer'\)\.classList\.toggle\('hidden',!d\.can_handle\|\|queueReadOnly\)/,
  'a successful response requires both server can_handle permission and an included HelpCenter queue before showing the composer');
assert.doesNotMatch(open, /if\(!r\.success\)\{\$\('#replyText'\)\.disabled=false/,
  'the failed response path no longer enables the composer');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: agent ticket load failures preserve existing transcripts and fail closed for new loads.');
