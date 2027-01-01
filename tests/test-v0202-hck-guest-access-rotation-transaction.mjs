import assert from 'node:assert/strict';
import fs from 'node:fs';

const integration = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-integration.php','utf8');
const adminJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/admin/admin.js','utf8');
const email = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-emails.php','utf8');

function method(source,signature,nextSignature) {
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const register=method(integration,'public static function register() {','public static function install() {');
const create=method(integration,'public static function create_guest_access_link(','private static function create_guest_claim(');
const resend=method(integration,'public static function ajax_resend_guest_access() {','private static function linked(');

assert.ok(register.includes("add_action('wp_ajax_hck_resend_guest_access', array(__CLASS__, 'ajax_resend_guest_access'))"),
  'the HCK guest-access resend action is registered');
assert.match(resend,/hck_is_agent\(\)[\s\S]*check_ajax_referer\('hck_nonce','nonce'\)/,
  'resend requires an authenticated HCK support agent and the HCK nonce');
assert.ok(resend.indexOf('START TRANSACTION')<resend.indexOf('SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE')
  && resend.indexOf('hck_user_can_handle_ticket($locked)')>resend.indexOf('FOR UPDATE'),
  'current ticket ownership is rechecked only after the ticket row is locked');
assert.match(resend,/hck_get_ticket_user_id\(\$locked\)>0\s*\|\|\s*!empty\(\$locked->merged_into\)/,
  'resend is restricted to genuinely unclaimed, unmerged tickets, including legacy customer_id ownership');
assert.match(resend,/hck_notification_transaction_tables\(array\(\$tickets,\$tokens,\$logs\),true\)/,
  'ticket, token, audit and notification/outbox storage readiness are checked before transaction');
assert.match(create,/bin2hex\(random_bytes\(32\)\)[\s\S]*hash\('sha256',\$token\)/,
  'the replacement claim URL uses a cryptographically random token whose hash alone is stored');

const createToken=resend.indexOf('self::create_guest_access_link(');
const revoke=resend.indexOf('UPDATE {$tokens} SET used_at=%s',createToken);
const queue=resend.indexOf("hck_queue_template_mail(",revoke);
const audit=resend.indexOf("$wpdb->insert($logs",queue);
const commit=resend.indexOf("$wpdb->query('COMMIT')",audit);
assert.ok(createToken>=0&&revoke>createToken&&queue>revoke&&audit>queue&&commit>audit,
  'the new token, revocation of previous active tokens, durable email intent and audit entry commit together');
assert.match(resend,/token_hash<>%s\s+AND used_at IS NULL AND expires_at>%s/,
  'only older unused and unexpired links for the same ticket and email are invalidated');
assert.match(resend,/hck_queue_template_mail\([\s\S]*'email_guest_access_link'[\s\S]*'guest_access_resent',true/,
  'the replacement email is stored in the durable outbox and delivery is deferred until after commit');
assert.match(resend,/if \(\$queued!==true\)[\s\S]*ROLLBACK[\s\S]*No older link was disabled/,
  'email queue failure rolls back both replacement-token creation and revocation');
assert.match(resend,/\$wpdb->insert\(\$logs[\s\S]*guest_access_resent/,
  'the token rotation is audited in the same transaction');
assert.match(resend,/SELECT id FROM \{\$tokens\}[\s\S]*SELECT id FROM \{\$logs\}[\s\S]*SELECT id FROM "\.hck_email_outbox_table\(\)/,
  'ambiguous commits verify the replacement token, audit row and durable email-outbox row');
assert.ok(resend.includes('"SELECT COUNT(*) FROM {$tokens}') 
  && resend.includes('AND used_at IS NULL AND expires_at>%s')
  && resend.includes('(int)$still_valid!==0'),
  'ambiguous commit verification confirms no previous live guest link remains');
assert.doesNotMatch(resend,/hck_send_template_mail\(|hck_send_mail\(/,
  'resend does not send mail outside the transaction-backed durable email outbox');
assert.match(resend,/hck_cf_live_enqueue_record\('hck_log',\$log_id\)/,
  'the committed audit row is mirrored only after commit');
assert.match(resend,/A new secure access email was queued[\s\S]*previously unused guest-access links[\s\S]*disabled/,
  'the success response describes a queued email and confirmed link invalidation');

assert.match(adminJs,/Send a new secure ticket access link[\s\S]*previous link will stop working/,
  'the confirmation explains the link-rotation consequence');
assert.match(adminJs,/Access email queued/,
  'the UI does not claim the email has already reached the customer inbox');
assert.match(email,/function hck_email_outbox_enqueue\([\s\S]*if \(\$defer_dispatch\)[\s\S]*register_shutdown_function\('hck_email_outbox_dispatch_after_commit'\)/,
  'deferred email-outbox delivery is only scheduled by the post-request shutdown callback, after the handler commits');

console.log('PASS: HCK guest access resends atomically replace old unused links and queue the new email safely.');
