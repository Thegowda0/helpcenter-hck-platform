import assert from 'node:assert/strict';
import fs from 'node:fs';

const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php','utf8');
const customer = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js','utf8');
const start = ajax.indexOf('function hck_ajax_upload_temp()');
const end = ajax.indexOf('// =============================================\n// PREVIEW EMAIL TEMPLATE',start);
assert.ok(start >= 0 && end > start,'HCK temporary upload endpoint exists');
const upload = ajax.slice(start,end);

assert.ok(upload.includes("check_ajax_referer('hck_nonce', 'nonce')"),
  'upload remains protected by the HCK nonce');
assert.ok(upload.includes('hck_user_can_handle_ticket($ticket, $user_id)'),
  'staff uploads remain limited to agents able to handle the ticket');
assert.ok(upload.includes('hck_guest_session_ticket_id($ticket_id)'),
  'guest uploads remain tied to an OTP-verified ticket session');
assert.ok(upload.includes("if (!empty($ticket->merged_into))"),
  'uploads to merged tickets remain blocked');
assert.ok(upload.includes("'file_path'   => $up['file_path']"),
  'the real storage path is still persisted in the database');
const responseStart = upload.indexOf('wp_send_json_success(array(');
const responseEnd = upload.indexOf('));',responseStart);
assert.ok(responseStart >= 0 && responseEnd > responseStart,'successful upload response exists');
const response = upload.slice(responseStart,responseEnd);
assert.ok(response.includes("'attachment_id'") && response.includes("'filename'")
  && response.includes("'file_size'") && response.includes("'file_type'"),
  'upload response retains all metadata required by the customer composer');
assert.ok(!response.includes("'file_path'") && !response.includes('$up[\'file_path\']'),
  'local storage paths and private R2 object keys are not returned to the browser');
assert.ok(customer.includes('res.data.attachment_id'),
  'the customer composer continues to consume the returned attachment ID');
assert.ok(!customer.includes('res.data.file_path'),
  'no customer upload client depends on the removed storage-path response field');

console.log('PASS: HCK upload responses expose only required attachment metadata, never internal storage paths.');
