import assert from 'node:assert/strict';
import fs from 'node:fs';

const integration = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-integration.php', 'utf8');
const cron = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-cron.php', 'utf8');
const workflow = fs.readFileSync('.github/workflows/test-plugin.yml', 'utf8');

assert.match(integration, /const VERSION = '1\.6\.2';/,
  'integration schema version advances so existing sites receive the expiry indexes');

const tokenStart = integration.indexOf('dbDelta("CREATE TABLE {$p}hck_guest_access_tokens');
const tokenEnd = integration.indexOf(') {$charset};', tokenStart);
assert.ok(tokenStart >= 0 && tokenEnd > tokenStart, 'guest access token schema exists');
const tokenSchema = integration.slice(tokenStart, tokenEnd);
assert.match(tokenSchema, /KEY expires_at \(expires_at\)/,
  'guest access token expiry cleanup is indexed');

const sessionStart = integration.indexOf('dbDelta("CREATE TABLE {$p}hck_guest_sessions');
const sessionEnd = integration.indexOf(') {$charset};', sessionStart);
assert.ok(sessionStart >= 0 && sessionEnd > sessionStart, 'guest session schema exists');
const sessionSchema = integration.slice(sessionStart, sessionEnd);
assert.match(sessionSchema, /KEY expires_at \(expires_at\)/,
  'guest session expiry cleanup is indexed');

const cleanupStart = cron.indexOf('function hck_cleanup_expired_guest_credentials_batch(');
const cleanupEnd = cron.indexOf('\nfunction hck_run_expired_guest_credential_cleanup_batch(', cleanupStart);
assert.ok(cleanupStart >= 0 && cleanupEnd > cleanupStart, 'bounded expired-credential cleanup helper exists');
const cleanup = cron.slice(cleanupStart, cleanupEnd);
assert.match(cleanup, /max\(1, min\(1000, absint\(\$limit\)\)\)/,
  'cleanup batch size is clamped to a safe upper bound');
assert.match(cleanup, /DELETE FROM \{\$table\} WHERE expires_at <= %s ORDER BY expires_at ASC LIMIT %d/,
  'cleanup deletes only expired rows and uses a SQL LIMIT');
assert.match(cleanup, /hck_guest_sessions/);
assert.match(cleanup, /hck_guest_access_tokens/);
assert.match(cleanup, /if \(\(int\) \$deleted >= \$limit\) \$result\['remaining'\] = true;/,
  'full batches request a continuation pass');
assert.doesNotMatch(cleanup, /hck_guest_claims|hck_tickets|hck_ticket_messages|hck_ticket_logs/,
  'legacy claims, tickets, transcripts and audit history are not deleted');

assert.match(cron, /add_action\('hck_expired_guest_credential_cleanup_batch', 'hck_run_expired_guest_credential_cleanup_batch'\)/,
  'one-shot continuation has a registered handler');
assert.match(cron, /wp_schedule_single_event\(time\(\) \+ 60, 'hck_expired_guest_credential_cleanup_batch'\)/,
  'large backlogs continue in a later bounded request');
assert.match(cron, /wp_clear_scheduled_hook\('hck_expired_guest_credential_cleanup_batch'\)/,
  'deactivation clears any queued continuation');
assert.match(cron, /hck_run_expired_guest_credential_cleanup_batch\(\);/,
  'daily maintenance starts the cleanup even when ticket auto-close is disabled');
assert.match(workflow, /node tests\/test-hck-guest-credential-cleanup\.mjs/,
  'the regression test is part of the required plugin CI suite');

console.log('PASS: expired HCK guest sessions and OTP links are pruned in bounded, indexed batches without deleting ticket history');
