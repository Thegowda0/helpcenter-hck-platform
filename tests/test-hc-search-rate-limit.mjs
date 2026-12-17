import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ajax.php'), 'utf8');

const searchStart = source.indexOf('public static function search()');
const searchEnd = source.indexOf('public static function track_search_click()', searchStart);
assert.ok(searchStart >= 0 && searchEnd > searchStart, 'public HelpCenter search handler exists');
const search = source.slice(searchStart, searchEnd);
assert.match(search, /hc_search_visitor/, 'search assigns a private visitor cookie');
assert.match(search, /random_bytes\(32\)/, 'visitor token is generated with cryptographic randomness');
assert.match(search, /'httponly'\s*=>\s*true/, 'visitor token is protected from browser JavaScript');
assert.match(search, /'samesite'\s*=>\s*'Lax'/, 'visitor cookie uses SameSite=Lax');
assert.match(search, /hc_search_visitor_rate_/, 'per-browser search limit is enforced');
assert.match(search, /\$visitor_rate_count\s*>=\s*60/, 'per-browser limit allows normal typing/search use');
assert.match(search, /hc_search_network_rate_/, 'shared-network protection is retained as a second layer');
assert.match(search, /\$network_rate_count\s*>=\s*1200/, 'network ceiling is tolerant of Cloudflare/NAT aggregation');
assert.match(search, /wp_send_json_error\([\s\S]{0,160},\s*429\)/, 'throttled searches return HTTP 429');
assert.match(search, /hash_hmac\('sha256',[\s\S]{0,120}wp_salt\('auth'\)/, 'transient keys do not expose the browser token or source IP');

const contactStart = source.indexOf('public static function contact_submit()');
const contactEnd = source.indexOf('public static function save_category()', contactStart);
assert.ok(contactStart >= 0 && contactEnd > contactStart, 'public contact handler exists');
const contact = source.slice(contactStart, contactEnd);
assert.match(contact, /realpath\(sys_get_temp_dir\(\)\)/, 'contact uploads use a system temporary directory');
assert.match(contact, /strpos\(\$temp_root,\s*\$document_root_prefix\)\s*===\s*0/, 'temporary storage is rejected when it falls inside the web root');
assert.match(contact, /@chmod\(\$private_dir,\s*0700\)/, 'private folder permissions are restricted');
assert.match(contact, /@chmod\(\$attachment_path,\s*0600\)/, 'private attachment permissions are restricted');
assert.match(contact, /move_uploaded_file\(\$file\['tmp_name'\],\s*\$attachment_path\)/, 'validated upload is moved to private storage');
assert.match(contact, /register_shutdown_function\(static function\(\) use \(\$attachment_path\)/, 'private attachment is removed even after an early exit');
assert.match(contact, /wp_mail\(\$admin_to,[\s\S]{0,220}\$admin_attachments\)/, 'admin email receives the file as a real attachment');
assert.match(contact, /@unlink\(\$attachment_path\)/, 'private file is deleted after mail delivery attempts');
assert.doesNotMatch(contact, /wp_handle_upload\(/, 'contact attachment is never written to public WordPress uploads');
assert.doesNotMatch(contact, /\$attachment_url/, 'no public attachment URL is generated or emailed');
assert.match(contact, /Your attachment was received securely/, 'customer receives a non-public attachment confirmation');
assert.match(contact, /Included as an email attachment/, 'admin sees that the attachment is attached to the email');

const templateUi = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/admin/operations/email-templates-helpcenter.php'), 'utf8');
assert.match(templateUi, /standalone item in the email body/, 'email-template UI explains the safe attachment placeholder placement');
assert.match(templateUi, /not a public download URL/, 'email-template UI explains that no public attachment URL is generated');
assert.match(templateUi, /Attachment received securely\. No public download link is generated\./, 'template preview no longer displays a public sample file URL');
assert.doesNotMatch(templateUi, /attachment_link:'https:\/\//, 'preview does not encourage public attachment links');

console.log('PASS: HelpCenter public search throttling and private contact attachment handling');
