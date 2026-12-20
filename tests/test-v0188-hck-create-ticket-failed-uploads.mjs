import assert from 'node:assert/strict';
import fs from 'node:fs';

const customerJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const createStart = customerJs.indexOf("createForm.addEventListener('submit'");
assert.ok(createStart >= 0, 'New Ticket form has a submit handler');
const createEnd = customerJs.indexOf('\n        });', createStart);
const submit = customerJs.slice(createStart, createEnd > createStart ? createEnd : undefined);
const uploadingCheck = submit.indexOf("f.status === 'uploading'");
const failedCheck = submit.indexOf("f.status === 'error'");
const buttonDisable = submit.indexOf('btn.disabled = true');
const completedIds = submit.indexOf("f.status === 'done' && f.id");
const request = submit.indexOf("ajax('hck_create_ticket'");
assert.ok(uploadingCheck >= 0 && failedCheck > uploadingCheck && buttonDisable > failedCheck && completedIds > buttonDisable && request > completedIds,
  'submission waits for uploads, blocks failed uploads before disabling the button, and sends only validated completed IDs');
assert.match(submit, /Remove failed attachments or upload them again\./,
  'the customer receives a clear action when a selected upload failed');

const createHandlerStart = ajax.indexOf('function hck_ajax_create_ticket()');
assert.ok(createHandlerStart >= 0, 'server-side New Ticket endpoint exists');
const createHandler = ajax.slice(createHandlerStart, ajax.indexOf('\nfunction ', createHandlerStart + 10) > 0 ? ajax.indexOf('\nfunction ', createHandlerStart + 10) : undefined);
assert.match(createHandler, /hck_attach_uploads\(\$ticket_id,\s*\$message_id,\s*\$user_id,\s*true,\s*true/,
  'server retains strict staged attachment ownership and validity checks');
assert.match(createHandler, /is_wp_error\(\$attachments_saved\)[\s\S]*?ROLLBACK/,
  'invalid or missing staged uploads abort ticket creation instead of committing a partial ticket');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK New Ticket submission cannot silently discard failed staged attachments.');
