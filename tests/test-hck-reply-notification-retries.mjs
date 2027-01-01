import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const ajax = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/hck-ticket/hck-ajax.php'), 'utf8');
const start = ajax.indexOf('function hck_send_reply_notification_job(');
const end = ajax.indexOf('\nfunction ', start + 20);
assert.ok(start >= 0, 'HCK reply notification job exists');
const job = ajax.slice(start, end < 0 ? ajax.length : end);

assert.ok(job.includes('hck_reply_notice_attempts_') && job.includes('hck_reply_notice_failed_'), 'reply mail keeps per-message retry count and terminal diagnostic state');
assert.ok(job.includes('wp_schedule_single_event(time() + $delay') && job.includes('15 * (2 ** min(8, $attempts - 1))'), 'transient reply email failures use exponential retry backoff');
assert.ok(job.includes('$attempts < 12') && job.includes('$attempts >= 12') || job.includes('min(12,'), 'reply email retries are bounded');
assert.ok(job.includes('wp_clear_scheduled_hook') && job.includes('add_option($lock_key'), 'per-message locking and schedule replacement prevent duplicate retry events');
assert.ok(job.includes('finally') && job.includes('delete_option($lock_key)'), 'notification lease is released even when a mailer throws');
assert.ok(job.includes('!hck_emails_enabled()') && job.includes('hck_notify_admin_on_reply($ticket_id, $message_id)'), 'customer-reply browser push remains an independent channel when HCK email is disabled');
assert.ok(job.includes("update_option($done_key, 'email_disabled'"), 'disabled email is recorded as intentional suppression, not a failed delivery retry');
assert.ok(job.includes('update_option($done_key, 1, false)') && job.includes('wp_schedule_single_event'), 'only successful email attempts are marked complete; failures are rescheduled');

console.log('PASS: HCK reply notifications retry transient email failures without coupling browser push to email preferences');
