import assert from 'node:assert/strict';
import fs from 'node:fs';

const core = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-core.php', 'utf8');
const wrapper = fs.readFileSync('helpcenter-hck-platform/hck-ticket/customer/wrapper.php', 'utf8');
const create = fs.readFileSync('helpcenter-hck-platform/hck-ticket/customer/create-ticket.php', 'utf8');
const view = fs.readFileSync('helpcenter-hck-platform/hck-ticket/customer/ticket-view.php', 'utf8');
const customerJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');

const configStart = core.indexOf('function hck_get_upload_config()');
const configEnd = core.indexOf('function hck_upload_dir()', configStart);
assert.ok(configStart >= 0 && configEnd > configStart,
  'HCK server exposes a single shared upload configuration helper');
const config = core.slice(configStart, configEnd);
assert.match(config, /hck_max_attachment_size/,
  'upload size comes from the existing administrator setting');
assert.match(config, /hck_allowed_file_types/,
  'allowed extensions come from the existing administrator setting');
assert.match(config, /array_diff\(\$allowed, hck_blocked_extensions\(\)\)/,
  'blocked extensions are excluded from the shared customer-facing allowlist');
assert.match(config, /'max_bytes'\s*=>\s*\$max_mb\s*\*\s*1024\s*\*\s*1024/,
  'the configured MB value is converted to the same server byte limit');
assert.match(core, /function hck_handle_upload\(\$file\)\s*\{\s*\$upload_config\s*=\s*hck_get_upload_config\(\)/,
  'the actual upload validator consumes the shared configuration rather than duplicating settings logic');
assert.match(core, /wp_check_filetype_and_ext\(/,
  'server validation still checks file content/MIME, not only the extension');
assert.match(core, /is_uploaded_file\(/,
  'server upload handler still verifies the PHP uploaded-file provenance');

assert.match(wrapper, /maxAttachmentSizeMb:\s*<\?php echo \(int\) \$hck_upload_config\['max_mb'\]; \?>/,
  'customer JS receives the configured upload size');
assert.match(wrapper, /allowedAttachmentTypes:\s*<\?php echo wp_json_encode\(array_values\(\$hck_upload_config\['allowed_extensions'\]\)\); \?>/,
  'customer JS receives the server-filtered extension allowlist');
assert.match(wrapper, /\$hck_upload_accept\s*=\s*implode\(/,
  'the same allowlist is converted into a file-picker accept string');

assert.match(create, /max \<\?php echo \(int\) \$hck_upload_config\['max_mb'\]; \?>MB each/,
  'new-ticket UI displays the configured maximum file size');
assert.match(create, /\$hck_upload_types_label/,
  'new-ticket UI displays the actual allowed extension list');
assert.match(create, /accept="\<\?php echo esc_attr\(\$hck_upload_accept\); \?>"/,
  'new-ticket file picker uses the configured allowlist');
assert.doesNotMatch(create, /max 10MB|\.gif/,
  'new-ticket UI no longer advertises a hard-coded size or a default type the server does not allow');

assert.match(view, /id="hckReplyInput" multiple accept="\<\?php echo esc_attr\(\$hck_upload_accept\); \?>"/,
  'reply file picker uses the same configured allowlist');

assert.match(customerJs, /Number\(data\.maxAttachmentSizeMb\) \|\| 10/,
  'customer JavaScript uses the configured MB size with a legacy-data fallback');
assert.match(customerJs, /maxAttachmentSizeBytes = maxAttachmentSizeMb \* 1024 \* 1024/,
  'customer JavaScript derives the client-side byte limit from the configured setting');
assert.match(customerJs, /Array\.isArray\(data\.allowedAttachmentTypes\)/,
  'customer JavaScript uses the configured extension array');
assert.match(customerJs, /function hckCustomerCanStageFile\(file\)/,
  'both customer workflows share one validation function for size, empty files and extensions');
assert.equal((customerJs.match(/hckCustomerCanStageFile\(f\)/g) || []).length, 2,
  'reply and new-ticket staging both enforce the shared client validation');
assert.doesNotMatch(customerJs, /10485760|exceeds 10MB/,
  'customer JavaScript no longer hard-codes a 10 MB file limit');

console.log('PASS: HCK customer upload size and allowed types are consistent across server validation, page hints, file pickers and client staging.');
