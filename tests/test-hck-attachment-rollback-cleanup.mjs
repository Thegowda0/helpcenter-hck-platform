import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const ajax=fs.readFileSync(path.join(root,'helpcenter-hck-platform/hck-ticket/hck-ajax.php'),'utf8');
const helperStart=ajax.indexOf('function hck_attach_uploads(');
const helperEnd=ajax.indexOf('function hck_ajax_poll_new_messages()',helperStart);
const helper=ajax.slice(helperStart,helperEnd);
assert.match(helper,/&\$rollback_paths\s*=\s*null/,'attachment helper exposes a by-reference rollback-path collector');
assert.match(helper,/\$rollback_paths\[\]\s*=\s*\(string\)\$up\['file_path'\]/,'newly stored local/R2 files are returned to the transaction owner');
assert.match(helper,/\$upload_failure\s*=\s*function\(\$message,\s*\$status\s*=\s*400\)/,'helper handles failures before transaction commit itself');

const cleanup=ajax.slice(ajax.indexOf('function hck_cleanup_failed_agent_upload_file('),helperStart);
assert.match(cleanup,/SELECT COUNT\(\*\) FROM \{\$attachments_table\} WHERE file_path=%s/,'cleanup checks that no attachment database row still references the file before deleting it');
assert.match(cleanup,/!empty\(\$wpdb->last_error\) \|\| !is_numeric\(\$references\)/,'ambiguous or non-numeric reference results retain the physical file for retry');
assert.match(cleanup,/if \(\(int\) \$references > 0\) return/,'ambiguous commit outcomes preserve physical files that still have a database reference');
assert.match(cleanup,/hck_r2_delete_staged_object/,'R2 rollback objects are deleted only through the cross-product reference-checked helper');
assert.doesNotMatch(cleanup,/hck_r2_delete_object\(/,'R2 rollback never uses an unguarded object deletion');
assert.match(cleanup,/Could not safely remove rolled-back R2 upload/,'failed R2 cleanup is written to the server log');
assert.match(cleanup,/Could not remove rolled-back local upload/,'failed local cleanup is written to the server log');

const createStart=ajax.indexOf('function hck_ajax_create_ticket()');
const createEnd=ajax.indexOf('function hck_cleanup_failed_agent_upload_file(',createStart);
const create=ajax.slice(createStart,createEnd);
assert.match(create,/hck_attach_uploads\(\$ticket_id,\s*\$message_id,\s*\$user_id,\s*true,\s*true,\s*\$new_upload_paths\)/,'ticket creation collects new physical objects');
const createCommitFailure=create.slice(create.indexOf("if ($wpdb->query('COMMIT') === false)"));
assert.match(createCommitFailure, /\$all_absent[\s\S]*if \(!\$all_committed\)[\s\S]*foreach \(\$new_upload_paths as \$new_upload_path\)/,
  'customer ticket creation cleans physical uploads only after a confirmed rollback');
assert.match(createCommitFailure, /if \(!\$all_committed\)[\s\S]*The database could not confirm[\s\S]*503/,
  'ambiguous or partially verifiable commits preserve uploads and return a service error');

const replyStart=ajax.indexOf('function hck_ajax_send_reply()');
const replyEnd=ajax.indexOf('function hck_ajax_rate_ticket()',replyStart);
const reply=ajax.slice(replyStart,replyEnd);
assert.match(reply,/hck_attach_uploads\(\$ticket_id,\s*\$msg_id,\s*\$user_id,\s*false,\s*true,\s*\$new_upload_paths\)/,'reply creation collects new physical objects');
assert.match(reply,/ticket_updated === false[\s\S]{0,500}foreach \(\$new_upload_paths as \$new_upload_path\)/,'ticket status rollback removes new objects');
const replyCommitFailure = reply.indexOf("if ($wpdb->query('COMMIT') === false)");
const replyVerifyError = reply.indexOf("$message_verify_error !== ''", replyCommitFailure);
const replyConfirmedRollback = reply.indexOf('elseif (!(int)$persisted_message && !(int)$persisted_log)', replyVerifyError);
const replyUnknownOutcomeGuard = reply.indexOf('Do not delete physical files while the database outcome is unknown.', replyVerifyError);
const replyCleanup = reply.indexOf('foreach ($new_upload_paths as $new_upload_path)', replyConfirmedRollback);
assert.ok(replyCommitFailure >= 0 && replyVerifyError > replyCommitFailure
  && replyUnknownOutcomeGuard > replyVerifyError
  && replyConfirmedRollback > replyUnknownOutcomeGuard
  && replyCleanup > replyConfirmedRollback,
  'reply preserves new objects when COMMIT outcome is unknown and cleans them only when both message and audit rows confirm rollback');

const uploadFailureStart = helper.indexOf('$upload_failure = function(');
const uploadFailureEnd = helper.indexOf('\n    };', uploadFailureStart);
assert.ok(uploadFailureStart >= 0 && uploadFailureEnd > uploadFailureStart, 'strict upload failure handler exists');
const uploadFailure = helper.slice(uploadFailureStart, uploadFailureEnd);
assert.doesNotMatch(uploadFailure, /\$wpdb->delete\(/, 'helper must not delete attachment rows before the caller rolls back');
assert.doesNotMatch(uploadFailure, /hck_cleanup_failed_agent_upload_file\(/, 'helper must not delete physical objects while its transaction is still open');

const createAttachmentFailure = create.slice(
  create.indexOf('if (is_wp_error($attachments_saved))'),
  create.indexOf("if (function_exists('hck_cf_live_enqueue_record'))", create.indexOf('if (is_wp_error($attachments_saved))'))
);
assert.ok(createAttachmentFailure.indexOf("$wpdb->query('ROLLBACK')") >= 0
  && createAttachmentFailure.indexOf('hck_cleanup_failed_agent_upload_file($new_upload_path)') > createAttachmentFailure.indexOf("$wpdb->query('ROLLBACK')"),
  'new-ticket upload failures clean physical files only after the outer transaction rolls back');

const replyAttachmentFailure = reply.slice(
  reply.indexOf('if (is_wp_error($attachments_saved))'),
  reply.indexOf('// 3. Ticket status', reply.indexOf('if (is_wp_error($attachments_saved))'))
);
assert.ok(replyAttachmentFailure.indexOf("$wpdb->query('ROLLBACK')") >= 0
  && replyAttachmentFailure.indexOf('hck_cleanup_failed_agent_upload_file($new_upload_path)') > replyAttachmentFailure.indexOf("$wpdb->query('ROLLBACK')"),
  'reply upload failures clean physical files only after the outer transaction rolls back');

console.log('PASS: confirmed ticket/reply rollbacks clean new uploads while uncertain reply commits preserve them');
