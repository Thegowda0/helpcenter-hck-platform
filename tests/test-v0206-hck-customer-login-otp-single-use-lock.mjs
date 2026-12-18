import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/hck-ticket/customer/login.php','utf8');
const sendStart=source.indexOf("$mode === 'send_otp' || $mode === 'resend_otp'");
const verifyStart=source.indexOf("$mode === 'verify_otp'",sendStart);
const invalidMode=source.indexOf("$notice = 'Choose a sign-in method and try again.'",verifyStart);
assert.ok(sendStart>=0&&verifyStart>sendStart&&invalidMode>verifyStart,
  'customer login OTP send and verify paths exist');

const lockStart=source.indexOf('function hck_customer_login_otp_acquire_lock(');
const releaseStart=source.indexOf('function hck_customer_login_otp_release_lock(');
const helperEnd=source.indexOf('// This page is intentionally standalone',releaseStart);
assert.ok(lockStart>=0&&releaseStart>lockStart&&helperEnd>releaseStart,
  'both shared OTP lock helpers are defined before the login workflow');
const lockHelper=source.slice(lockStart,releaseStart);
const releaseHelper=source.slice(releaseStart,helperEnd);
assert.match(lockHelper,/hash\('sha256',\$normalized\)/,
  'the named lock uses a one-way digest of the normalized email rather than the raw address');
assert.match(lockHelper,/GET_LOCK\(%s,%d\)/,
  'lock acquisition has a bounded wait and uses a database-level named lock');
assert.match(releaseHelper,/RELEASE_LOCK\(%s\)/,
  'the named lock is explicitly released on the same database connection');

const send=source.slice(sendStart-22,verifyStart);
const sendAcquire=send.indexOf('hck_customer_login_otp_acquire_lock($normalized_email,3)');
const sendRate=send.indexOf('get_transient($rate_key)');
const sendOtpWrite=send.indexOf("set_transient('hck_customer_login_otp_'");
const sendMail=send.indexOf('wp_mail($account->user_email');
const sendRelease=send.indexOf('hck_customer_login_otp_release_lock($otp_lock_name)');
assert.ok(sendAcquire>=0&&sendRate>sendAcquire&&sendOtpWrite>sendRate&&sendMail>sendOtpWrite
  &&sendRelease>sendMail,
  'send rate checks, OTP replacement and email dispatch stay inside the per-email lock');
assert.match(send,/if \(\$email_rate_count >= 6\)/,
  'the existing six-per-ten-minute email send limit remains active under the lock');
assert.match(send,/hash_hmac\('sha256', \$normalized_email \./,
  'the per-IP/email cooldown remains keyed by a protected digest');
assert.match(send,/finally\s*\{\s*hck_customer_login_otp_release_lock\(\$otp_lock_name\);\s*\}/,
  'the send lock is released in a finally block even when email delivery fails');
assert.match(send,/If an account uses that email address, a one-time sign-in code has been sent/,
  'send responses remain neutral for existing and unknown email addresses');

const verify=source.slice(verifyStart-22,invalidMode);
const verifyAcquire=verify.indexOf('hck_customer_login_otp_acquire_lock($email,3)');
const read=verify.indexOf('get_transient($key)');
const password=verify.indexOf('wp_check_password($code');
const attempts=verify.indexOf("set_transient($key, $record");
const consume=verify.indexOf('delete_transient($key)',password);
const verifyRelease=verify.indexOf('hck_customer_login_otp_release_lock($otp_lock_name)');
const redirect=verify.indexOf('wp_safe_redirect($otp_redirect)');
assert.ok(verifyAcquire>=0&&read>verifyAcquire&&password>read&&attempts>password
  &&consume>password&&verifyRelease>consume&&redirect>verifyRelease,
  'OTP read, attempt update and one-time transient deletion are serialized, and the lock is released before redirect');
assert.match(verify,/delete_transient\(\$key\);\s*wp_set_current_user/,
  'a valid code is consumed before the authenticated session is created');
assert.match(verify,/finally\s*\{\s*hck_customer_login_otp_release_lock\(\$otp_lock_name\);\s*\}/,
  'verification releases the lock for valid and invalid codes');
assert.doesNotMatch(verify,/if \(!is_email\(\$email\)\)\s*\{\s*delete_transient\(\$key\)/,
  'invalid email input cannot delete a different or malformed OTP transient');
assert.match(verify,/Another sign-in verification is being processed/,
  'a concurrent verification receives a retry message when the email lock is held');
assert.ok(verify.indexOf("if ($otp_redirect !== '')")>verifyRelease,
  'success redirect occurs only after the lock is released');

console.log('PASS: HCK customer sign-in OTP send and verification are serialized and single-use across concurrent requests.');
