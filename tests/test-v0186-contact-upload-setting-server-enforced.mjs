import assert from 'node:assert/strict';
import fs from 'node:fs';

const ajax = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-ajax.php', 'utf8');
const contact = fs.readFileSync('helpcenter-hck-platform/helpcenter/templates/contact.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

const handlerStart = ajax.indexOf('public static function contact_submit()');
assert.ok(handlerStart >= 0, 'public contact form handler exists');
const handlerEnd = ajax.indexOf('\n    }', handlerStart);
const handler = ajax.slice(handlerStart, handlerEnd > handlerStart ? handlerEnd : undefined);
const uploadStart = handler.indexOf("if (!empty($_FILES['attachment']['name']))");
assert.ok(uploadStart >= 0, 'contact handler has an attachment branch');
const uploadBlock = handler.slice(uploadStart);
const settingCheck = uploadBlock.indexOf("HC_Core::get_setting('hc_contact_upload', '1')");
const uploadValidation = uploadBlock.indexOf("$upload_error =");
assert.ok(settingCheck >= 0 && settingCheck < uploadValidation,
  'server checks the saved attachment setting before processing the uploaded file');
assert.match(uploadBlock, /wp_send_json_error\(array\(\s*'message'\s*=>\s*'Contact attachments are disabled[^']*'\s*\),\s*403\)/,
  'disabled contact attachments return an explicit forbidden response');
assert.match(uploadBlock, /wp_check_filetype_and_ext/,
  'existing file-type validation remains in place');
assert.match(uploadBlock, /getimagesize|%PDF-/,
  'existing file-content signature validation remains in place');
assert.match(uploadBlock, /max_size/,
  'existing configured size limit remains in place');
assert.match(contact, /\$can_upload\s*=\s*HC_Core::get_setting\('hc_contact_upload',\s*'1'\)\s*===\s*'1'/,
  'customer UI remains controlled by the same saved setting');
assert.match(contact, /if \(\$can_upload\):[\s\S]*?type="file"/,
  'customer file input is hidden when contact attachments are disabled');
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: Contact attachment disabling is enforced by both the customer UI and the server endpoint.');
