import assert from 'node:assert/strict';
import fs from 'node:fs';

const wrapper = fs.readFileSync('helpcenter-hck-platform/hck-ticket/admin/wrapper.php', 'utf8');
const view = fs.readFileSync('helpcenter-hck-platform/hck-ticket/admin/ticket-view.php', 'utf8');
const adminJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/admin/admin.js', 'utf8');
const core = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-core.php', 'utf8');

assert.match(wrapper, /hck_get_upload_config\(\)/,
  'admin pages consume the same server-side upload settings helper as customer pages');
assert.match(wrapper, /maxAttachmentSizeMb:\s*<\?php echo \(int\) \$hck_upload_config\['max_mb'\]; \?>/,
  'admin and agent JavaScript receive the configured attachment size');
assert.match(wrapper, /allowedAttachmentTypes:\s*<\?php echo wp_json_encode\(array_values\(\$hck_upload_config\['allowed_extensions'\]\)\); \?>/,
  'admin and agent JavaScript receive the configured safe extension list');
assert.match(wrapper, /\$hck_upload_accept\s*=\s*implode\(/,
  'admin template uses the shared accept string');
assert.match(view, /id="hckAdminReplyInput" multiple accept="\<\?php echo esc_attr\(\$hck_upload_accept\); \?>"/,
  'agent reply file picker advertises only server-allowed extensions');

assert.match(adminJs, /Number\(data\.maxAttachmentSizeMb\) \|\| 10/,
  'admin JavaScript uses the configured size with legacy fallback');
assert.match(adminJs, /hckAdminMaxAttachmentBytes = hckAdminMaxAttachmentMb \* 1024 \* 1024/,
  'admin JavaScript derives the byte limit from configured MB');
assert.match(adminJs, /Array\.isArray\(data\.allowedAttachmentTypes\)/,
  'admin JavaScript consumes the configured extension array');
assert.match(adminJs, /function hckAdminCanStageFile\(file\)/,
  'agent file staging validates size and extension through one function');
assert.match(adminJs, /if\s*\(!hckAdminCanStageFile\(f\)\)\s*continue;/,
  'agent reply rejects invalid files before adding them to the form');
assert.doesNotMatch(adminJs, /10485760|exceeds 10MB/,
  'the HCK admin/agent frontend no longer hard-codes a 10 MB limit');

assert.match(core, /function hck_get_upload_config\(\)/,
  'the admin and customer views share one backend config source');
assert.match(core, /function hck_handle_upload\(\$file\)[\s\S]*?hck_get_upload_config\(\)/,
  'server file validation remains authoritative for the same configured limits');

console.log('PASS: HCK agent/admin attachments use the same configured maximum size and extension allowlist as the customer upload form and server validator.');
