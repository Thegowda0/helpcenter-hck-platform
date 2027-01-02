import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const start = portal.indexOf('async function openHckPreviousTicket(ticketId,incremental=false)');
const end = portal.indexOf("$('#customerHistory')?.addEventListener('click'", start);
assert.ok(start >= 0 && end > start, 'HCK Agent Desk previous-ticket loader exists');
const fn = portal.slice(start, end);

const loadStart = fn.indexOf('activeHck=requestedTicketId;');
const hideComposer = fn.indexOf("$('#composer').classList.add('hidden');", loadStart);
const disableReply = fn.indexOf("$('#replyText').disabled=true;", hideComposer);
const disableSend = fn.indexOf("$('#send').disabled=true;", disableReply);
const disableAttach = fn.indexOf("$('#attach').disabled=true;", disableSend);
const fetchStart = fn.indexOf("post('hc_agent_hck_ticket'");
assert.ok(loadStart >= 0 && hideComposer > loadStart && disableReply > hideComposer
  && disableSend > disableReply && disableAttach > disableSend && fetchStart > disableAttach,
  'the shared composer and message/file controls are disabled before an HCK ticket fetch starts');
assert.doesNotMatch(fn, /if\(incremental\)\{\$\('#claim'\)\.disabled=true;\$\('#claim'\)\.dataset\.canClaim='0';\}/,
  'background refresh does not prematurely disable or clear the existing Take ticket permission');

const queueReadOnlyAt = fn.indexOf("const queueReadOnly=isAgentQueueReadOnly('hck');");
const canHandleAt = fn.indexOf('const canHandle=!!d.can_handle&&!queueReadOnly;', queueReadOnlyAt);
const enableReplyAt = fn.indexOf("$('#replyText').disabled=!canHandle;", canHandleAt);
const enableSendAt = fn.indexOf("$('#send').disabled=!canHandle;", canHandleAt);
const showComposerAt = fn.indexOf("$('#composer').classList.toggle('hidden',!canHandle);", canHandleAt);
const enableAttachAt = fn.indexOf("$('#attach').disabled=!canHandle;", canHandleAt);
assert.ok(queueReadOnlyAt >= 0 && canHandleAt > queueReadOnlyAt
  && enableReplyAt > canHandleAt && enableSendAt > enableReplyAt,
  'the loaded ticket requires both server can_handle permission and included HCK queue access before enabling message input/send');
assert.ok(showComposerAt > canHandleAt && enableAttachAt > showComposerAt,
  'the composer and attachment control follow the same server permission');

const catchStart = fn.indexOf('}catch(e){');
assert.ok(catchStart >= 0, 'HCK ticket loader has a recoverable error path');
const catchBlock = fn.slice(catchStart);
const preserveIncremental = catchBlock.indexOf('if(incremental)return false;');
const hideClaim = catchBlock.indexOf("$('#claim').hidden=true;");
const failReply = catchBlock.indexOf("$('#replyText').disabled=true;");
const failSend = catchBlock.indexOf("$('#send').disabled=true;");
const failAttach = catchBlock.indexOf("$('#attach').disabled=true;");
const failComposer = catchBlock.indexOf("$('#composer').classList.add('hidden');");
const showError = catchBlock.indexOf("box.innerHTML='<div class=\"empty\">");
assert.ok(preserveIncremental >= 0 && hideClaim > preserveIncremental,
  'incremental refresh errors return before changing the existing Take ticket action');
assert.ok(failReply > hideClaim && failSend > failReply && failAttach > failSend
  && failComposer > failAttach && showError > failComposer,
  'initial HCK load errors keep the composer hidden and controls disabled before showing the error');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK Agent Desk loading errors preserve Take ticket state and fail closed for messages.');
