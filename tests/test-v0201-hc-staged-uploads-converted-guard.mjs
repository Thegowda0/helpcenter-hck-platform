import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-live-support.php','utf8');
function method(signature,nextSignature) {
  const start=source.indexOf(signature);
  const end=source.indexOf(nextSignature,start);
  assert.ok(start>=0&&end>start,signature+' exists and is bounded');
  return source.slice(start,end);
}
const context=method('private static function staged_upload_context($apply_timeout = true)', 'private static function staged_registry_table()');
assert.match(context,/if \(\$apply_timeout\) \$ticket = self::maybe_timeout\(\$ticket\)/,
  'normal staging/cancel calls retain timeout evaluation while staged sends can defer it until after their atomic claim');
const stage=method('public static function stage_attachment()', 'public static function cancel_staged_attachment()');
const cancel=method('public static function cancel_staged_attachment()', 'public static function send_staged_message()');
const send=method('public static function send_staged_message()', 'private static function cleanup_local_staged_attachments()');

const convertedGuard=stage.indexOf("if ((string)$ticket->status === 'converted')");
const uploadCheck=stage.indexOf("$_FILES['file']['error']");
const reservation=stage.indexOf('staged_registry_reserve(');
assert.ok(convertedGuard>=0&&uploadCheck>convertedGuard&&reservation>uploadCheck,
  'new staged uploads are rejected for converted tickets before validating or reserving an upload slot');
assert.match(stage,/This conversation has been converted to an HCK ticket\. Add new attachments in the linked HCK ticket instead\./,
  'the response directs the agent to the linked HCK ticket');

assert.match(context,/in_array\(\$ticket->status,array\('closed','archived'\),true\)/,
  'shared staged context continues to enforce closed and archived ticket guards');
assert.match(context,/!\(int\)\$ticket->assigned_agent_id && !in_array\(\(string\)\$ticket->status,array\('queued','converted'\),true\)/,
  'a timeout-converted ticket with no assigned agent remains accessible only through the original visitor session for staged cleanup/recovery');
assert.ok(cancel.includes('staged_registry_claim_delete(')
  && cancel.includes('staged_registry_delete(')
  && cancel.includes('Staged file removed.'),
  'the original owner can still cancel and remove a staged file after conversion');
assert.ok(send.includes("$expected_agent_id=$sender==='agent'?$sender_id:null;")
  && send.includes("$sender==='agent'?$sender_id:null,$ownership_conflict"),
  'agent staged text and attachment sends pass the expected assignee into the locked message writer');

console.log('PASS: converted HelpCenter tickets reject new staged uploads while retaining owner-only staged-file cancellation.');
