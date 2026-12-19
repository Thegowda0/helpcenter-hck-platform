import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const php = fs.readFileSync(
  path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ai.php'),
  'utf8'
);

const styleEnd = php.indexOf('</style>', php.indexOf('public static function widget()'));
const marker = '<script data-cfasync="false">';
const scriptStart = php.indexOf(marker, styleEnd);
const scriptEnd = php.indexOf('</script>', scriptStart);
assert.ok(styleEnd >= 0 && scriptStart > styleEnd && scriptEnd > scriptStart, 'active widget script exists');
const inlineJs = php.slice(scriptStart + marker.length, scriptEnd);
const sendStart = inlineJs.indexOf('function sendSupportMessage(){');
const sendEnd = inlineJs.indexOf('\n\n function recoverAiSend', sendStart);
assert.ok(sendStart >= 0 && sendEnd > sendStart, 'support message send function is present');
const send = inlineJs.slice(sendStart, sendEnd);

const snapshot = send.indexOf('stagedFiles=stagedSupportFiles.slice()');
const tokenCapture = send.indexOf('tokens=stagedFiles.map(function(x){return x.token;})');
const clearStaging = send.indexOf('stagedSupportFiles=[]');
const pendingRecord = send.indexOf('stagedFiles:stagedFiles');
assert.ok(snapshot >= 0, 'staged file metadata is snapshotted before clearing the composer');
assert.ok(tokenCapture > snapshot, 'idempotency tokens are derived from the exact saved staged-file snapshot');
assert.ok(clearStaging > tokenCapture, 'staged files are only cleared after the snapshot and token list exist');
assert.ok(pendingRecord > clearStaging, 'pending send record keeps the pre-clear snapshot rather than the now-empty composer list');
console.log('PASS: customer attachment send captures file metadata before clearing staged chips.');

const saveStart = inlineJs.indexOf('function saveSupportMessage(entry){');
const saveEnd = inlineJs.indexOf('\n  window.addEventListener(\'beforeunload\'', saveStart);
assert.ok(saveStart >= 0 && saveEnd > saveStart, 'support message save/recovery handler is present');
const save = inlineJs.slice(saveStart, saveEnd);
assert.match(save, /if\(!entry\.message&&entry\.stagedFiles&&entry\.stagedFiles\.length\)/,
  'attachment-only send failures restore the original staged files into the composer');
assert.match(save, /entry\.stagedFiles\.forEach\(function\(file\)\{if\(!known\[file\.token\]\)\{stagedSupportFiles\.push\(file\);known\[file\.token\]=true;\}\}\)/,
  'attachment restore deduplicates already-staged tokens');
assert.match(save, /Attachment send was not confirmed\. Your files are back in the composer/,
  'attachment-only failure gives an actionable recovery message');
console.log('PASS: attachment-only failures can restore the staged files for a safe resend.');

const stateStart = inlineJs.indexOf('function setSupportMessageState(clientId,label,failed){');
const stateEnd = inlineJs.indexOf('\n  function enqueueSupportPersistence', stateStart);
assert.ok(stateStart >= 0 && stateEnd > stateStart, 'pending message delivery state handler exists');
const deliveryState = inlineJs.slice(stateStart, stateEnd);
assert.match(deliveryState, /Retry saving this message/,
  'text-plus-attachment failures retain a retry control on their pending message');
assert.match(deliveryState, /retrySupportMessage\(clientId\)/,
  'retry control reuses the original pending message record');
const retryStart = inlineJs.indexOf('function retrySupportMessage(clientId){');
const retryEnd = inlineJs.indexOf('\n  function relayCustomerMessageRealtime', retryStart);
assert.ok(retryStart >= 0 && retryEnd > retryStart, 'same-message retry handler exists');
const retry = inlineJs.slice(retryStart, retryEnd);
assert.match(retry, /supportPendingSends\[String\(clientId\)\]/, 'retry resolves the original pending record');
assert.match(retry, /saveSupportMessage\(entry\)/, 'retry resubmits the original attachment token set and client id');
console.log('PASS: text-plus-attachment failures retain a same-ID retry path without duplicating staged files.');

assert.match(inlineJs, /function uploadSupportFiles\(files\)/, 'customer upload staging remains available');
assert.match(inlineJs, /client_upload_id',item\.uploadId/, 'upload retries retain the original client upload id');
console.log('All v0.1.189 bot attachment-send recovery checks passed.');
