import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const hckFiles = read('helpcenter-hck-platform/hck-ticket/hck-files.php');
const hckCore = read('helpcenter-hck-platform/hck-ticket/hck-core.php');
const hckR2 = read('helpcenter-hck-platform/hck-ticket/hck-r2-storage.php');
const hcLive = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const hcPortal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');

function section(source, startText, endText) {
  const start = source.indexOf(startText);
  const end = start < 0 ? -1 : source.indexOf(endText, start + startText.length);
  assert.ok(start >= 0 && end > start, 'source section exists: ' + startText);
  return source.slice(start, end);
}

const hckDownload = section(hckFiles, 'function hck_serve_attachment(', '\n}\n\n\n/**');
const hckMirror = section(hckCore, 'function hck_attachment_local_mirror_path(', '\n}');
const hckPath = section(hckCore, 'function hck_attachment_path(', '\n}');
const hckMigration = section(hckR2, 'function hck_r2_migrate_batch(', '\nadd_action(');
const hcDownload = section(hcLive, 'public static function download_attachment()', '\n    public static function cleanup_attachments()');
const hcCleanup = section(hcLive, 'public static function cleanup_attachments()', '\n    public static function manual_cleanup_attachments()');
const hcVerify = section(hcLive, 'private static function verify_preview_signature(', '\n    private static function staged_upload_context($apply_timeout = true)');

// HCK attachment IDs are not public file paths: every fetch rechecks the ticket,
// uploader ownership, message/ticket relationship and internal-note visibility.
assert.match(hckDownload, /hck_acquire_attachment_operation_lock\(\$att_id\)/, 'downloads take the same per-attachment named lock as cleanup');
assert.match(hckDownload, /hck_attachment_storage_operation_lock_name\(\$att\)/, 'downloads also lock the underlying shared file or R2 object');
assert.match(hckDownload, /hck_acquire_attachment_storage_operation_lock\(\$hck_storage_lock_name\)/, 'downloads serialize against cleanup of another row sharing the same object');
assert.match(hckDownload, /hck_release_attachment_storage_operation_lock\(\$hck_storage_lock_name\)/, 'download storage locks are released on normal and shutdown paths');
assert.match(hckDownload, /register_shutdown_function/, 'HCK download locks are released on fatal/wp_die shutdown paths');
assert.match(hckDownload, /hck_release_attachment_operation_lock\(\$att_id\)/, 'HCK download releases its lock after the response stream');
assert.match(hckDownload, /cleanup_status[^\n]*!== 'ready'/, 'attachments under cleanup cannot be downloaded');
assert.match(hckDownload, /\$latest_att = \$wpdb->get_row/, 'HCK rechecks the attachment row immediately before responding');
assert.match(hckDownload, /hck_user_can_access_ticket\(\$latest_ticket, \$user_id\)/, 'HCK revalidates current ticket assignment after storage I/O');
assert.match(hckDownload, /hck_user_can_access_ticket\(\$ticket, \$user_id\)/, 'agents must satisfy current ticket access policy');
assert.match(hckDownload, /hck_guest_session_ticket_id\(\$ticket_id\)/, 'guest downloads require a valid ticket-scoped guest session');
assert.match(hckDownload, /uploaded_by\s*===\s*\$user_id/, 'unattached files are restricted to uploader or supervisor');
assert.match(hckDownload, /\$message &&[\s\S]*?\(\$is_staff \|\| \(int\) \$message->is_internal === 0\)/, 'customers cannot download internal-note attachments');
assert.match(hckDownload, /\(int\) \$message->ticket_id === \$ticket_id/, 'attachment message must belong to the same ticket');
assert.match(hckDownload, /hck_attachment_local_mirror_path\(\$r2_key, \$expected_size\)/, 'failed R2 reads attempt the retained local mirror with the expected size');
assert.match(hckDownload, /if \(is_wp_error\(\$file_bytes\)\)[\s\S]*?hck_file_error\(404/, 'R2 failures fail closed when no safe local mirror exists');
assert.match(hckDownload, /!is_string\(\$file_bytes\) \|\| \$file_bytes === ''/, 'empty R2 objects are not served as successful downloads');
assert.match(hckDownload, /strlen\(\$file_bytes\) !== \$expected_size/, 'R2 downloads must match the stored HCK attachment size');
assert.match(hckDownload, /is_numeric\(\$content_length\)[\s\S]*?\(int\)\$content_length <= 0/, 'zero or invalid file lengths are rejected');
assert.match(hckDownload, /header\('Referrer-Policy: no-referrer'\)/, 'HCK file URLs are not exposed as referrers');
assert.match(hckDownload, /header\('X-Content-Type-Options: nosniff'\)/, 'HCK downloads prevent MIME sniffing');
assert.match(section(hckFiles, 'function hck_cleanup_orphan_attachment_batch(', '/** Continue large daily cleanups'), /hck_acquire_attachment_operation_lock\(\$id\)/, 'HCK orphan cleanup cannot delete an object while a download owns its lock');
assert.match(section(hckFiles, 'function hck_cleanup_orphan_attachment_batch(', '/** Continue large daily cleanups'), /finally[\s\S]*?hck_release_attachment_operation_lock\(\$id\)/, 'HCK cleanup releases its named lock on all branches');
assert.match(hckDownload, /nocache_headers\(\)/, 'HCK downloads are not cached by browsers or intermediaries');

// The fallback can only map a simple object under hck-tickets/ to a private
// regular file, with canonical root-boundary and symlink checks.
assert.match(hckMirror, /hck-tickets\//, 'only HCK migration/upload keys are eligible for a local mirror');
assert.match(hckMirror, /basename\(\$filename\) !== \$filename/, 'nested/traversal R2 key segments are rejected');
assert.match(hckMirror, /sanitize_file_name\(\$filename\) !== \$filename/, 'unsafe local filenames are rejected');
assert.match(hckMirror, /realpath\(\$dir\)/, 'fallback canonicalizes the private HCK directory');
assert.match(hckMirror, /is_link\(\$candidate\)/, 'fallback refuses symlink candidates');
assert.match(hckMirror, /realpath\(\$candidate\)/, 'fallback canonicalizes the local candidate');
assert.match(hckMirror, /!is_file\(\$real\) \|\| !is_readable\(\$real\)/, 'fallback requires a readable regular file');
assert.match(hckMirror, /\(int\)\$expected_size > 0 && \(int\)\$actual_size !== \(int\)\$expected_size/, 'fallback local bytes must match the recorded attachment size');
assert.match(hckMirror, /strpos\(wp_normalize_path\(\$real\), \$prefix\) !== 0/, 'fallback refuses files outside the private directory');
assert.match(hckPath, /rtrim\(\$real_dir, DIRECTORY_SEPARATOR\) \. DIRECTORY_SEPARATOR/, 'normal HCK local paths retain separator-aware containment');
assert.match(hckMigration, /\$key='hck-tickets\/'\.basename\(\$local\)/, 'migration creates the exact key shape accepted by fallback');
assert.doesNotMatch(hckMigration, /unlink\(\$local\)|@unlink\(\$local\)/, 'migration retains its verified local copy for recovery');

// HelpCenter signed URLs remain scoped to the ticket/message/viewer and the
// download response is private, non-cacheable and fails closed for empty files.
assert.match(hcVerify, /\$expires < time\(\)/, 'HelpCenter signed URLs expire');
assert.match(hcVerify, /hash_hmac\('sha256',[\s\S]*?wp_salt\('auth'\)/, 'HelpCenter signatures use the site auth salt');
assert.match(hcDownload, /verify_preview_signature\(\$ticket_id, \$message_id\)/, 'HelpCenter verifies signature before looking up the attachment');
assert.match(hcDownload, /self::acquire_attachment_operation_lock\(\$message_id\)/, 'HelpCenter downloads share a per-message named lock with retention');
assert.match(hcDownload, /self::acquire_attachment_storage_operation_lock\(\$storage_lock_path\)/, 'HelpCenter downloads also lock the canonical storage object');
assert.match(hcDownload, /self::release_attachment_storage_operation_lock\(\$storage_lock_path\)/, 'HelpCenter download releases the storage lock after output and on shutdown');
assert.match(hcCleanup, /self::acquire_attachment_storage_operation_lock\(\$storage_lock_path\)/, 'retention shares the same storage-object lock with downloads');
assert.match(hcCleanup, /finally[\s\S]*?self::release_attachment_storage_operation_lock\(\$storage_lock_path\)/, 'retention releases the storage-object lock on every branch');
const storageLockInit = hcCleanup.indexOf("$storage_lock_path = '';\n                $storage_lock_held = false;");
const retentionRowRecheck = hcCleanup.indexOf("$current = $wpdb->get_row");
assert.ok(storageLockInit >= 0 && storageLockInit < retentionRowRecheck, 'retention initializes lock state before any early continue can enter finally');
assert.match(hcCleanup, /realpath\(\$file\)[\s\S]*?self::acquire_attachment_storage_operation_lock\(\$real_file\)/, 'orphan sweep locks the canonical file even when its message row is gone');
assert.match(hcCleanup, /self::release_attachment_storage_operation_lock\(\$real_file\)/, 'orphan sweep releases its file lock');
assert.match(hcCleanup, /is_link\(\$file\)/, 'orphan sweep refuses symlink entries outside its canonical storage root');
assert.match(hcDownload, /register_shutdown_function/, 'HelpCenter locks are released on shutdown/error paths');
assert.match(hcDownload, /SELECT m\.attachment_path,m\.session_hash,m\.sender_type,t\.status,t\.assigned_agent_id,t\.closed_by_agent_id/, 'HelpCenter re-reads attachment visibility and current ticket authority immediately before response');
assert.match(hcDownload, /self::release_attachment_operation_lock\(\$message_id\)/, 'HelpCenter holds the lock until response output completes');
assert.match(hcDownload, /hash_equals\(\(string\)\$row->session_hash, substr\(\$viewer, 2\)\)/, 'visitor URL is bound to the stored ticket session');
assert.match(hcDownload, /!is_string\(\$r2_bytes\) \|\| \$r2_bytes === ''/, 'empty HelpCenter R2 objects are not served');
assert.match(hcDownload, /is_numeric\(\$content_length\)[\s\S]*?\(int\)\$content_length <= 0[\s\S]*?\$expected_size > 0[\s\S]*?\(int\)\$content_length !== \$expected_size/, 'HelpCenter rejects empty and size-mismatched local or R2 files');
assert.match(hcDownload, /Cache-Control: private, no-store, no-cache/, 'HelpCenter attachment responses are private and not cached');
assert.match(hcDownload, /header\('Referrer-Policy: no-referrer'\)/, 'HelpCenter signed URLs are not exposed as referrers');
assert.match(hcDownload, /header\('X-Content-Type-Options: nosniff'\)/, 'HelpCenter downloads prevent MIME sniffing');
assert.match(section(hcLive, 'public static function cleanup_attachments()', 'public static function manual_cleanup_attachments()'), /self::acquire_attachment_operation_lock\(\$message_id\)/, 'HelpCenter retention skips messages with active downloads');
assert.match(section(hcLive, 'public static function cleanup_attachments()', 'public static function manual_cleanup_attachments()'), /t\.status IN \('closed','archived'\)[\s\S]*?finally[\s\S]*?self::release_attachment_operation_lock/, 'HelpCenter retention rechecks eligibility under the shared lock and always releases it');


const hcAgentAccess = section(hcLive, 'private static function can_view_signed_agent_attachment(', 'private static function verify_preview_signature(');
assert.match(hcAgentAccess, /assigned_agent_id\?\?0/, 'agent download requires current ticket assignment unless an administrator or supervisor read override applies');
assert.match(hcAgentAccess, /closed_by_agent_id\?\?0/, 'closed-ticket access is restricted to the closing agent or supervisor');

const hcInternalMessage = section(hcLive, 'private static function attachment_message_is_internal(', 'private static function can_view_signed_agent_attachment(');
assert.match(hcAgentAccess, /HC_Agent_Portal::user_has_helpcenter_access\(\$viewer_id,false\)/,
  'signed agent URLs require current HelpCenter staff eligibility, not a stale assignee ID alone');
assert.match(hcAgentAccess, /HC_Agent_Portal::agent_is_forced_logged_out\(\$viewer_id\)/,
  'signed agent URLs reject a durable forced-logout marker even for an in-flight request');
assert.match(hcAgentAccess, /hck_is_supervisor_user\(\$viewer_id\)/,
  'current supervisors retain read-only access to HelpCenter attachment previews');
assert.match(hcInternalMessage, /internal_note/,
  'signed visitor URLs cannot be used to download internal-note attachments');
assert.match(hcDownload, /self::attachment_message_is_internal\(\$row\)/,
  'HelpCenter visitor authorization rejects internal notes before storage is read');
assert.match(hcDownload, /self::attachment_message_is_internal\(\$latest\)/,
  'HelpCenter visitor authorization rechecks internal-note state immediately before response');
assert.match(hcDownload, /m\.sender_type,t\.status,t\.assigned_agent_id,t\.closed_by_agent_id/,
  'HelpCenter latest authorization read includes the message visibility classification');
assert.match(hcDownload, /self::can_view_signed_agent_attachment\(\$viewer_id,\$row\)/,
  'HelpCenter initial agent preview uses the current product-specific access policy');
assert.match(hcDownload, /self::can_view_signed_agent_attachment\(\$latest_viewer_id,\$latest\)/,
  'HelpCenter rechecks current role, assignment and forced logout after storage I/O');
assert.match(hcPortal, /public static function agent_is_forced_logged_out\(\$user_id\)/,
  'the shared Agent Portal exposes fail-closed forced-logout state to signed-download endpoints');

console.log('PASS: HCK/HelpCenter attachment authorization, R2 local recovery, byte integrity and download headers');
