import assert from 'node:assert/strict';
import fs from 'node:fs';

const storage = fs.readFileSync(
  'helpcenter-hck-platform/hck-ticket/admin/operations/config-r2-storage.php',
  'utf8'
);
const adminJs = fs.readFileSync(
  'helpcenter-hck-platform/helpcenter/assets/js/admin.js',
  'utf8'
);
const adminCss = fs.readFileSync(
  'helpcenter-hck-platform/helpcenter/assets/css/admin.css',
  'utf8'
);

assert.match(storage, /\$r2mode\s*===\s*'local'\s*&&\s*strpos\(\$hck_server_software,\s*'nginx'\)\s*!==\s*false/,
  'the storage warning only appears for an Nginx-reported server using local storage');
assert.match(storage, /wp_upload_dir\(\)/,
  'the Nginx rule path is derived from the active WordPress uploads configuration');
assert.match(storage, /\$hck_private_upload_url_path\s*=\s*'\/'\s*\.\s*trim\(\$hck_upload_url_path,\s*'\/'\)\s*\.\s*'\/hck-tickets\/'/,
  'the deny rule targets the HCK attachment subdirectory, not all WordPress uploads');
assert.match(storage, /role="alert" aria-live="polite"/,
  'the Nginx protection warning is accessible to assistive technology');
assert.match(storage, /location \^\^\^|location \^\^\s*<\?php echo esc_html\(\$hck_private_upload_url_path\); \?>/,
  'the displayed Nginx rule blocks direct requests to the private attachment directory');
assert.match(storage, /deny all;[\s\S]*return 404;/,
  'the suggested Nginx rule denies and hides direct requests');
assert.match(storage, /window\.hcAdminToast\(message,\s*'warning'\)/,
  'the configuration warning also uses the Support Operations warning toast');
assert.match(storage, /Nginx ignores the \.htaccess protection file/,
  'the warning explains why the existing .htaccess is not sufficient on Nginx');
assert.match(storage, /plugin cannot edit or reload the Nginx configuration/,
  'the UI does not imply it automatically changes hosting-level server configuration');

assert.match(adminJs, /window\.hcAdminToast\s*=\s*toast;/,
  'HelpCenter admin JavaScript exposes its established toast handler to embedded settings panels');
assert.match(adminCss, /\.hc-admin-toast-warning\s*\{\s*background:\s*#D97706\s*;\s*\}/,
  'warning toasts have a distinct amber severity style');

console.log('PASS: HCK local attachment storage warns admins when Nginx needs a direct-access deny rule.');
