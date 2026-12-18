import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');

const uploadStart = source.indexOf('function renderAgentStaged(){');
const uploadEnd = source.indexOf("const preview=$('#attachmentPreview')", uploadStart);
assert.ok(uploadStart >= 0 && uploadEnd > uploadStart,
  'Agent Desk staged attachment controls are present and bounded');
const upload = source.slice(uploadStart, uploadEnd);

assert.doesNotMatch(upload, /(?:window\.)?alert\s*\(/,
  'staged attachment validation and failures do not use blocking browser alerts');
assert.match(upload, /showAgentSystemToast\('warning','Attachment limit reached'/,
  'attachment count limits use a warning toast');
assert.match(upload, /showAgentSystemToast\('warning','No conversation selected'/,
  'missing conversation context uses a warning toast');
assert.match(upload, /showAgentSystemToast\('error','Attachment upload failed'/,
  'XHR upload failures use an error toast because they bypass the shared post helper');
assert.match(upload, /client_upload_id/ ,
  'each upload still carries its stable idempotency key');
assert.match(upload, /retrySameUpload\(/,
  'ambiguous upload responses retain the safe same-upload retry path');
assert.match(upload, /cancelAgentUpload\.onclick/,
  'agents can still cancel an in-flight upload');
assert.match(upload, /stagedAgentFiles\.splice\(Math\.min\(index,stagedAgentFiles\.length\),0,f\)/,
  'failed staged-file removal restores the file chip in its original position');
assert.match(upload, /post\('hc_ai_escalation_cancel_staged'/,
  'staged-file removal continues using the existing cancellation endpoint');

const availabilityStart = source.indexOf("$('#availability').onclick=async()=>");
const availabilityEnd = source.indexOf('function syncAgentViewport()', availabilityStart);
assert.ok(availabilityStart >= 0 && availabilityEnd > availabilityStart,
  'availability toggle handler is present and bounded');
const availability = source.slice(availabilityStart, availabilityEnd);
assert.doesNotMatch(availability, /(?:window\.)?alert\s*\(/,
  'availability failures do not duplicate the shared request toast with a browser alert');
assert.match(availability, /post\('hc_agent_presence'/,
  'availability continues using the existing presence endpoint');
assert.match(availability, /finally\{b\.disabled=false\}/,
  'availability control is restored after success or failure');

assert.match(source, /reportAgentRequestFailure\(action,requestError\)/,
  'shared request failures still route through the Agent Desk toast host');

console.log('PASS: Agent Desk attachment and availability outcomes use colored toasts while retaining retry, cancellation and UI recovery.');
