import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const start = portal.indexOf('async function openHckPreviousTicket(ticketId,incremental=false)');
const end = portal.indexOf("$('#customerHistory')?.addEventListener('click'", start);
assert.ok(start >= 0 && end > start, 'HCK Agent Desk previous-ticket loader exists');
const fn = portal.slice(start, end);

assert.match(fn, /activeHck=requestedTicketId;[\s\S]{0,420}composer'\)\.classList\.add\('hidden'\);[\s\S]{0,180}replyText'\)\.disabled=true;[\s\S]{0,120}send'\)\.disabled=true;[\s\S]{0,120}attach'\)\.disabled=true;/,
  'the shared composer and message/file controls are disabled before an HCK ticket fetch starts');
assert.match(fn, /const canHandle=!!d\.can_handle;[\s\S]{0,100}\$\('#replyText'\)\.disabled=!canHandle;[\s\S]{0,100}\$\('#send'\)\.disabled=!canHandle;/,
  'the loaded ticket server permission controls both message input and send button');
assert.match(fn, /\$\('#composer'\)\.classList\.toggle\('hidden',!canHandle\);\$\('#attach'\)\.disabled=!canHandle;/,
  'the composer and attachment control follow the same server permission');
assert.match(fn, /if\(incremental\)return false;\$\('#claim'\)\.hidden=true/,
  'incremental refresh errors return before changing the existing Take ticket action');
assert.match(fn, /if\(incremental\)return false;[\s\S]{0,250}replyText'\)\.disabled=true;[\s\S]{0,180}composer'\)\.classList\.add\('hidden'\)/,
  'initial HCK load errors keep the composer hidden and controls disabled');
assert.match(fn, /if\(!incremental\)box\.innerHTML='<div class="empty">/,
  'an initial load failure still displays a recoverable error in the conversation area');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK Agent Desk loading errors preserve Take ticket state and fail closed for messages.');
