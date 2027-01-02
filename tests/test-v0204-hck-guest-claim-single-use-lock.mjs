import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-integration.php','utf8');

function method(signature,nextSignature) {
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const helper=method('private static function claim_guest_access_token(', 'public static function claim_route()');
const route=method('public static function claim_route()', 'public static function ajax_convert()');

const start=helper.indexOf("$wpdb->query('START TRANSACTION')");
const tokenLock=helper.indexOf('SELECT * FROM {$tokens} WHERE id=%d AND used_at IS NULL AND expires_at>%s FOR UPDATE');
const otpCheck=helper.indexOf("password_verify((string)$otp,(string)$locked_claim->otp_hash)");
const ticketLock=helper.indexOf('SELECT * FROM {$tickets} WHERE id=%d FOR UPDATE');
assert.ok(start>=0&&tokenLock>start&&otpCheck>tokenLock&&ticketLock>otpCheck,
  'the token is locked and its OTP verified before the parent HCK ticket is locked');
assert.match(helper,/if \(\$wpdb->query\('START TRANSACTION'\)===false\)/,
  'claim fails safely when its transaction cannot start');
assert.match(helper,/used_at IS NULL AND expires_at>%s FOR UPDATE/,
  'a concurrent submission cannot read a token already consumed by the winning transaction');
assert.ok(helper.includes('(int)$locked_claim->otp_attempts<5')
  && helper.indexOf('password_verify((string)$otp,(string)$locked_claim->otp_hash)') > helper.indexOf('(int)$locked_claim->otp_attempts<5'),
  'OTP expiry, attempt ceiling and hash verification are checked against the locked token row');

const ticketGuard=helper.indexOf("if (!$ticket || !empty($ticket->merged_into)");
const sessionInsert=helper.indexOf('$wpdb->insert($sessions',ticketGuard);
const consume=helper.indexOf('UPDATE {$tokens} SET used_at=%s WHERE id=%d AND used_at IS NULL AND expires_at>%s');
const audit=helper.indexOf('$wpdb->insert($logs',consume);
const commit=helper.indexOf("$wpdb->query('COMMIT')",audit);
assert.ok(ticketGuard>ticketLock&&sessionInsert>ticketGuard&&consume>ticketGuard
  &&audit>consume&&commit>audit,
  'ticket validation, session/account changes, token consumption and access audit commit together');
assert.match(helper,/if \(\$claim_updated!==1\)[\s\S]*ROLLBACK/,
  'the token must transition from unused to used exactly once or the whole claim is rolled back');
assert.match(helper,/UPDATE \{\$tokens\} SET used_at=%s WHERE id=%d AND used_at IS NULL AND expires_at>%s/,
  'token consumption is a compare-and-set rather than an unconditional update by ID');
assert.match(helper,/hck_guest_sessions.*?token_hash|\$wpdb->insert\(\$sessions/,
  'anonymous guest claims persist a new high-entropy ticket-scoped session');

const optionalHcCheck=helper.indexOf("if ($linked_ids)");
const hcStorageCheck=helper.indexOf("SHOW TABLE STATUS WHERE Name = %s",optionalHcCheck);
const hcRowLock=helper.indexOf('SELECT id,user_id,visitor_email FROM {$hc_tickets} WHERE id=%d FOR UPDATE',hcStorageCheck);
assert.ok(optionalHcCheck>0&&hcStorageCheck>optionalHcCheck&&hcRowLock>hcStorageCheck,
  'HelpCenter tables are required only for account claims that actually have linked HelpCenter conversations');
assert.match(helper,/if \(\$user\) \$required_tables\[\]\=\$links/,
  'guest-session-only claims do not depend on HelpCenter link tables');
assert.match(helper,/catch \(Throwable \$error\)[\s\S]*guest_claim_session_token/,
  'session-token generation failures roll back rather than causing an unhandled exception');

assert.match(helper,/if \(\$wpdb->query\('COMMIT'\)===false\)[\s\S]*SELECT used_at FROM \{\$tokens\}[\s\S]*SELECT id FROM \{\$logs\}/,
  'ambiguous commits verify the used token and the access audit row before reporting success');
assert.match(helper,/SELECT id FROM \{\$sessions\} WHERE ticket_id=%d AND token_hash=%s AND expires_at>%s/,
  'ambiguous guest commits verify the exact newly-created session token');
assert.match(helper,/SELECT user_id,customer_id FROM \{\$tickets\} WHERE id=%d/,
  'ambiguous account claims verify the ticket was linked to the intended account');

const accountBranchStart=helper.indexOf('if ($user) {');
const anonymousBranchStart=helper.indexOf('} else {',accountBranchStart);
const accountBranch=helper.slice(accountBranchStart,anonymousBranchStart);
const ticketLinked=accountBranch.indexOf('$ticket_updated!==1');
const revokeSessions=accountBranch.indexOf('DELETE FROM {$sessions} WHERE ticket_id=%d');
const confirmNoSessions=accountBranch.indexOf('SELECT COUNT(*) FROM {$sessions} WHERE ticket_id=%d');
const linkedHc=accountBranch.indexOf('SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id=%d FOR UPDATE');
assert.ok(ticketLinked>=0 && revokeSessions>ticketLinked && confirmNoSessions>revokeSessions && linkedHc>confirmNoSessions,
  'account claims revoke and confirm the absence of all previous guest sessions after ownership is updated and before linked HelpCenter rows are changed');
assert.match(accountBranch,/guest_claim_session_revoke[\s\S]*ROLLBACK/,
  'a failed guest-session revocation rolls back the entire account claim');
assert.match(helper,/SELECT COUNT\(\*\) FROM \{\$sessions\} WHERE ticket_id=%d[\s\S]*\$session_revoke_error/,
  'ambiguous account-claim commits verify that the ticket has no remaining guest sessions');
assert.match(helper,/UPDATE \{\$tokens\} SET used_at=%s[\s\S]*WHERE ticket_id=%d AND id<>%d AND used_at IS NULL/,
  'an account claim revokes every other unused OTP link for that ticket in the ownership transaction');
assert.match(helper,/SELECT COUNT\(\*\) FROM \{\$tokens\} WHERE ticket_id=%d AND id<>%d AND used_at IS NULL[\s\S]*\$remaining_sibling_tokens!==0/,
  'the claim verifies that no sibling guest OTP links remain unused before continuing');
assert.match(helper,/SELECT COUNT\(\*\) FROM \{\$tokens\} WHERE ticket_id=%d AND used_at IS NULL[\s\S]*\$token_revoke_error/,
  'ambiguous account-claim commits verify that the selected token and every sibling token are consumed');
assert.ok(accountBranch.indexOf('UPDATE {$tokens} SET used_at=%s')>accountBranch.indexOf('DELETE FROM {$sessions} WHERE ticket_id=%d'),
  'account claims revoke stale sessions and sibling OTP links before commit');

const issuerStart=source.indexOf('public static function create_guest_access_link(');
const issuerEnd=source.indexOf('\n    private static function create_guest_claim(',issuerStart);
const issuer=source.slice(issuerStart,issuerEnd);
assert.match(issuer,/INSERT INTO \{\$tokens\} \(ticket_id,email,token_hash,expires_at,created_at\)[\s\S]*SELECT id,%s,%s,%s,%s[\s\S]*AND \(user_id IS NULL OR user_id=0\)[\s\S]*AND \(customer_id IS NULL OR customer_id=0\)[\s\S]*LOWER\(customer_email\)=LOWER\(%s\)/,
  'guest link insertion is atomic with the unowned, unmerged, matching-email ticket predicate');
assert.match(issuer,/\$ok===1 && empty\(\$wpdb->last_error\)/,
  'the issuer returns a URL only when the conditional INSERT SELECT created exactly one token row');
assert.match(helper,/\$session_revoke_error!==''/,
  'a failed session-revocation read prevents an ambiguous claim from being reported as successful');

const claimIdentityCheck=route.indexOf('self::guest_claim_ticket_matches($claim)');
const postHandler=route.indexOf("if ($_SERVER['REQUEST_METHOD']==='POST'");
const claimReload=route.indexOf('"SELECT * FROM {$table} WHERE id=%d AND used_at IS NULL AND expires_at>%s"',postHandler);
const repeatedIdentityCheck=route.indexOf('self::guest_claim_ticket_matches($claim)',claimIdentityCheck+1);
const otpDispatch=route.indexOf("hck_send_template_mail($claim->email, 'email_guest_otp'");
assert.ok(claimIdentityCheck>=0&&claimIdentityCheck<postHandler&&repeatedIdentityCheck>claimReload&&repeatedIdentityCheck<otpDispatch,
  'the claim page rejects a stale ticket/email identity before OTP handling and rechecks it after reloading the token');
const identityMethodStart=source.indexOf('private static function guest_claim_ticket_matches(');
const identityMethodEnd=source.indexOf('private static function create_guest_claim(',identityMethodStart);
const identityMethod=source.slice(identityMethodStart,identityMethodEnd);
assert.match(identityMethod,/hck_get_ticket\(\(int\)\$claim->ticket_id\)/,
  'the claim-page identity guard reloads the authoritative ticket');
assert.match(identityMethod,/!empty\(\$ticket->merged_into\)[\s\S]*hck_get_ticket_user_id\(\$ticket\)>0/,
  'the claim-page identity guard rejects merged and account-owned tickets before sending OTP');
assert.match(identityMethod,/hash_equals\(\$ticket_email,\$claim_email\)/,
  'the claim-page identity guard binds the OTP token email to the current ticket email');
const staleRevokeStart=source.indexOf('private static function revoke_stale_guest_claim_token(');
const staleRevokeEnd=source.indexOf('private static function guest_claim_ticket_matches(',staleRevokeStart);
const staleRevoke=source.slice(staleRevokeStart,staleRevokeEnd);
assert.match(staleRevoke,/UPDATE \{\$table\} SET used_at=%s WHERE id=%d AND token_hash=%s AND used_at IS NULL/,
  'a stale guest OTP link is consumed by an ID and token-hash compare-and-set');
assert.match(staleRevoke,/SELECT id FROM \{\$table\} WHERE id=%d AND token_hash=%s AND used_at IS NOT NULL/,
  'stale OTP invalidation is confirmed by a read-after-write check');
assert.match(identityMethod,/self::revoke_stale_guest_claim_token\(\$claim\)/,
  'a token with a deleted, merged, account-owned or email-changed ticket is revoked at first confirmed detection');
const guestLinkStart=source.indexOf('public static function guest_link_for_chat(');
const guestLinkEnd=source.indexOf('private static function claim_guest_access_token(',guestLinkStart);
const guestLink=source.slice(guestLinkStart,guestLinkEnd);
assert.match(guestLink,/SELECT \* FROM .*hck_guest_access_tokens/,
  'cached guest chat links reload the complete active claim record before reuse');
assert.match(guestLink,/self::guest_claim_ticket_matches\(\$valid\)/,
  'cached guest chat links are reused only while the ticket remains bound to the same current guest email');
assert.match(guestLink,/if \(\$valid && self::guest_claim_ticket_matches\(\$valid\)\) return \$url;/,
  'cached chatbot reuse also consumes a stale OTP link instead of merely rejecting it');

assert.ok(route.includes('self::claim_guest_access_token((int)$fresh->id,$otp,$user)'),
  'the public claim route delegates the final OTP decision to the locked single-use helper');
assert.ok(route.indexOf("SELECT * FROM {$table} WHERE id=%d AND used_at IS NULL AND expires_at>%s")>=0,
  'POST reloads a still-live token before processing the OTP');
assert.match(route,/UPDATE \{\$table\} SET otp_attempts=LEAST\(5,otp_attempts\+1\)[\s\S]*WHERE id=%d AND used_at IS NULL AND expires_at>%s/,
  'invalid OTP attempts are incremented atomically and bounded at five');
const reserve=route.indexOf('UPDATE {$table} SET otp_hash=%s,otp_expires_at=%s,otp_attempts=0,otp_sent_at=%s');
const send=route.indexOf("hck_send_template_mail($claim->email, 'email_guest_otp'",reserve);
const afterSend=route.indexOf('} else {',send);
assert.ok(reserve>=0&&send>reserve&&route.slice(reserve,send).includes('(otp_sent_at IS NULL OR otp_sent_at<%s)')
  &&route.slice(reserve,send).includes('$otp_reserved===1')
  &&afterSend>send,
  'a one-minute atomic reservation ensures concurrent page loads cannot overwrite or send conflicting OTP codes');
assert.match(route,/SELECT \* FROM \{\$table\} WHERE id=%d AND used_at IS NULL AND expires_at>%s[\s\S]*wp_die\('This secure ticket link has expired or has already been used/,
  'consumed or revoked tokens cannot receive another OTP after POST processing');
assert.doesNotMatch(route,/START TRANSACTION[\s\S]*UPDATE \$wpdb->prefix\.'hck_tickets'/,
  'ticket, linked conversation, session, used-token marker and log writes are delegated to the one audited transaction helper');


assert.ok(helper.includes('SELECT id,user_id,visitor_email FROM {$hc_tickets} WHERE id=%d FOR UPDATE'),
  'linked HelpCenter customer identity and visitor email are read under the conversation row lock');
assert.ok(helper.includes("($hc_user_id===0 && ($hc_email==='' || !hash_equals($claim_email,$hc_email)))"),
  'an unlinked HelpCenter conversation must match the verified guest-claim email before account linking');
assert.ok(helper.includes('$hc_user_id>0 && $hc_user_id!==$actor_id'),
  'a HelpCenter conversation already linked to an account cannot be claimed by a different account');
assert.ok(helper.indexOf('SELECT id,user_id,visitor_email FROM {$hc_tickets} WHERE id=%d FOR UPDATE')
  < helper.indexOf('hash_equals($claim_email,$hc_email)'),
  'linked conversation ownership is checked after acquiring its row lock');

console.log('PASS: HCK guest ticket claims are token-locked, single-use, and OTP resend reservations are race-safe.');
