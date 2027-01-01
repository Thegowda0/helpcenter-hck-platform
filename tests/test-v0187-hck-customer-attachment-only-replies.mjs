import assert from 'node:assert/strict';
import fs from 'node:fs';

const view = fs.readFileSync('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php', 'utf8');
const customerJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

assert.match(view, /<textarea name="message" rows="5" placeholder="Type your reply here\.\.\." class="hck-input" id="hckReplyText"><\/textarea>/,
  'customer reply textarea no longer blocks attachment-only submissions in native form validation');
assert.doesNotMatch(view, /<textarea name="message" required rows="5" placeholder="Type your reply here\.\.\."/,
  'the reply message field is not required when an attachment can provide the reply content');

const submitStart = customerJs.indexOf("replyForm.addEventListener('submit'");
assert.ok(submitStart >= 0, 'customer reply form has a submit handler');
const submitEnd = customerJs.indexOf('\n        });', submitStart);
const submit = customerJs.slice(submitStart, submitEnd > submitStart ? submitEnd : undefined);
const uploadCheck = submit.indexOf("f.status === 'uploading'");
const failedCheck = submit.indexOf("f.status === 'error'");
const fileIds = submit.indexOf("var fileIds = completedFiles.map");
const emptyCheck = submit.indexOf("if (!message && !fileIds.length)");
const send = submit.indexOf('sendHckReply(entry)');
assert.ok(uploadCheck >= 0 && failedCheck > uploadCheck && fileIds > failedCheck && emptyCheck > fileIds && send > emptyCheck,
  'submit waits for uploads, rejects failed uploads, permits completed files without text, and sends only after validation');
assert.match(submit, /Write a reply or attach at least one file\./,
  'an empty text-only reply is still rejected with a clear message');
assert.match(submit, /fileNames:\s*completedFiles\.map\(function \(f\) \{ return f\.name; \}\)/,
  'pending reply state captures names of its uploaded files');

const pendingStart = customerJs.indexOf('function addPendingReply(entry)');
const pendingEnd = customerJs.indexOf('function setReplyState', pendingStart);
const pending = customerJs.slice(pendingStart, pendingEnd);
assert.match(pending, /Array\.isArray\(entry\.fileNames\)/,
  'optimistic reply renders attachment labels when present');
assert.match(pending, /file\.textContent = fileName/,
  'attachment labels use textContent rather than injecting filenames as HTML');
assert.match(ajax, /trim\(wp_strip_all_tags\(\$message\)\) === '' && !\$has_direct_files && !\$has_existing_uploads/,
  'server continues to accept file-only replies and rejects empty content with no uploaded file');
assert.match(ajax, /hck_attach_uploads\(\$ticket_id,\s*\$message_id/,
  'server retains its existing transactional attachment linking path');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK customer attachment-only replies are available without allowing empty replies.');
