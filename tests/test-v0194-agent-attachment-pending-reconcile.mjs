import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const liveSupport = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const idStart = portal.indexOf('function agentAttachmentClientMessageId(');
const idEnd = portal.indexOf('\n', idStart);
assert.ok(idStart >= 0 && idEnd > idStart, 'Agent Desk attachment identity helper exists');
const idSource = portal.slice(idStart, idEnd);
const idContext = {};
vm.runInNewContext(idSource, idContext);
const token = '0123456789abcdef0123456789abcdef0123';
assert.equal(idContext.agentAttachmentClientMessageId(token), 'hcfile-0123456789abcdef01234567', 'browser derives the same compact attachment identity as the server');
assert.equal(idContext.agentAttachmentClientMessageId('not-a-staged-token'), '', 'invalid staged tokens cannot create optimistic message identities');

assert.ok(liveSupport.includes("$client='hcfile-'.substr($token,0,24)"), 'server persists staged attachment rows using the same hcfile token-derived identity');

const pendingStart = portal.indexOf('function appendPendingAgentAttachments(');
const pendingEnd = portal.indexOf('function markAgentAttachmentsUnconfirmed(', pendingStart);
assert.ok(pendingStart >= 0 && pendingEnd > pendingStart, 'pending Agent Desk attachment renderer exists');
const pendingSource = portal.slice(pendingStart, pendingEnd);
assert.ok(pendingSource.includes('agentAttachmentClientMessageId(file.token)'), 'each staged file uses its stable per-file client ID');
assert.ok(pendingSource.includes('sender_type:\'agent\''), 'pending files render as agent messages');
assert.ok(pendingSource.includes('content:\'Sending attachment: \'+String(file.name||\'Attachment\')'), 'pending bubbles identify the file being sent');
assert.ok(pendingSource.includes('_hc_pending:true'), 'pending file bubbles are held after committed messages during ordering');

const sendStart = portal.indexOf("let entry={ticketId:ticketId,clientId:clientId,text:text,ids:ids.slice(),stagedFiles:");
const sendEnd = portal.indexOf('saveAgentMessage(entry)', sendStart);
assert.ok(sendStart >= 0 && sendEnd > sendStart, 'HelpCenter Agent Desk send path exists');
const sendFlow = portal.slice(sendStart, sendEnd);
assert.ok(sendFlow.indexOf('appendPendingAgentAttachments(entry)') >= 0, 'attachment bubbles are inserted before staged chips are cleared and persistence starts');
assert.ok(sendFlow.indexOf('appendPendingAgentAttachments(entry)') < sendFlow.indexOf('stagedAgentFiles=[]'), 'pending message rows are created before staged files leave the composer');

const appendStart = portal.indexOf('function appendUnique(rows,initial)');
const appendEnd = portal.indexOf('function renderCustomerHistory(', appendStart);
assert.ok(appendStart >= 0 && appendEnd > appendStart, 'shared Agent Desk message reconciliation function exists');
const append = portal.slice(appendStart, appendEnd);
assert.ok(append.includes("box.querySelector('[data-client-message-id=\"'+CSS.escape(String(m.client_message_id))+'\"]')"), 'committed messages are matched to optimistic file bubbles by client ID');
assert.ok(append.includes('node.replaceWith(replacement)'), 'committed attachment echo replaces the original pending bubble instead of duplicating it');

const failedStart = portal.indexOf('function markAgentAttachmentsUnconfirmed(');
const restoreStart = portal.indexOf('function restoreUnconfirmedAgentAttachments(', failedStart);
const restoreEnd = portal.indexOf('function setAgentMessageState(', restoreStart);
assert.ok(failedStart >= 0 && restoreStart > failedStart && restoreEnd > restoreStart, 'attachment failure and selective restore helpers exist');
const failedSource = portal.slice(failedStart, restoreStart);
const restoreSource = portal.slice(restoreStart, restoreEnd);
assert.ok(failedSource.includes("node.dataset.orderPending!=='1'"), 'only still-pending attachment bubbles receive a failed-save status');
assert.ok(failedSource.includes('retryAgentSave(entry.clientId)'), 'attachment retry reuses the original send and idempotency keys');
assert.ok(restoreSource.includes('Number(node.dataset.messageId)>0&&node.dataset.orderPending!==\'1\''), 'already-confirmed attachment rows are retained in the transcript');
assert.ok(restoreSource.includes("known.delete('client:'+clientId)"), 'removed unconfirmed bubbles release their provisional dedupe key');
assert.ok(restoreSource.includes('restored.push(file)'), 'only unconfirmed staged files are restored to the composer');
assert.ok(restoreSource.includes('requestTicketRefresh()'), 'failure recovery refreshes the committed transcript');

const recoveryStart = portal.indexOf('entry.error=error;setAgentMessageState(entry.clientId', portal.indexOf('function saveAgentMessage(entry)'));
const recoveryEnd = portal.indexOf("console.error('[HelpCenter] Agent reply could not be saved.", recoveryStart);
assert.ok(recoveryStart >= 0 && recoveryEnd > recoveryStart, 'Agent Desk failed-save recovery branch exists');
const recovery = portal.slice(recoveryStart, recoveryEnd);
assert.ok(recovery.includes('markAgentAttachmentsUnconfirmed(entry)'), 'mixed text/file retries expose failed attachment rows');
assert.ok(recovery.includes('restoreUnconfirmedAgentAttachments(entry)'), 'attachment-only recovery preserves committed file rows');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
function parsePluginVersion(value) {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses three numeric components');
  return match.slice(1).map(Number);
}
function comparePluginVersions(leftValue, rightValue) {
  const left = parsePluginVersion(leftValue);
  const right = parsePluginVersion(rightValue);
  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index];
  }
  return 0;
}
assert.ok(comparePluginVersions(headerVersion, '0.1.194') >= 0, 'plugin version is at least v0.1.194');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.1.194 Agent Desk attachment pending/reconciliation checks passed.');
