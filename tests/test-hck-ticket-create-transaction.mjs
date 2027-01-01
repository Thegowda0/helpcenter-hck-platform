import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const source=fs.readFileSync(path.join(root,'helpcenter-hck-platform/hck-ticket/hck-ajax.php'),'utf8');
const createStart=source.indexOf('function hck_ajax_create_ticket()');
const helperStart=source.indexOf('function hck_cleanup_failed_agent_upload_file(',createStart);
assert.ok(createStart>=0&&helperStart>createStart,'HCK ticket create handler exists');
const create=source.slice(createStart,helperStart);
assert.ok(create.indexOf("START TRANSACTION")<create.indexOf("$wpdb->insert($tickets_table"),'ticket creation starts a transaction before inserting the ticket');
assert.match(create,/if\s*\(!\$message_inserted\s*\|\|\s*\$message_id\s*<=\s*0\)/,'first-message insert failure aborts the create flow');
assert.match(create,/hck_attach_uploads\(\$ticket_id,\s*\$message_id,\s*\$user_id,\s*true,\s*true,\s*\$new_upload_paths\)/,'ticket creation uses strict attachment linking and tracks newly-created physical files for rollback');
assert.ok(create.indexOf("COMMIT")>create.indexOf("hck_attach_uploads("),'ticket/message/attachments commit only after successful attachment linking');
assert.ok(create.indexOf('hck_notify_new_ticket_customer($ticket_id, true)')>=0
  && create.indexOf('hck_notify_new_ticket_customer($ticket_id, true)')<create.indexOf("COMMIT"),
  'customer email intent is stored inside the ticket transaction and deferred for post-commit delivery');
assert.match(create,/\$create_rate_count\s*>=\s*10/,'ticket creation is rate-limited per signed-in account');

const attachStart=source.indexOf('function hck_attach_uploads(');
const attachEnd=source.indexOf('function hck_ajax_poll_new_messages()',attachStart);
assert.ok(attachStart>=0&&attachEnd>attachStart,'shared HCK attachment linker exists');
const attach=source.slice(attachStart,attachEnd);
assert.match(attach,/json_decode\(\$uploaded_ids_raw,\s*true\)/,'staged attachment IDs are parsed');
assert.match(attach,/array_is_list\(\$ids\)/,'staged attachment input must be a JSON list');
assert.match(attach,/\$attached\s*===\s*1/,'each selected staged attachment must be claimed successfully');
assert.match(attach,/if\s*\(\$strict\)\s*return\s*\$upload_failure/,'strict attachment failures abort the enclosing transaction');
assert.match(attach,/&\$rollback_paths\s*=\s*null/,'helper exposes newly-created physical files to its transaction caller for rollback cleanup');
const createRollback= create.slice(0,create.indexOf("if ($wpdb->query('COMMIT') === false)"));
assert.match(createRollback,/\$new_upload_paths\s*=\s*array\(\)/,'new ticket tracks files created in the current transaction');
assert.match(create, /foreach \(\$new_upload_paths as \$new_upload_path\)/, 'new-ticket COMMIT failure removes newly created local/R2 objects');
const replyStart=source.indexOf('function hck_ajax_send_reply()');
const replyEnd=source.indexOf('function hck_ajax_rate_ticket()',replyStart);
const reply=source.slice(replyStart,replyEnd);
assert.match(reply,/\$new_upload_paths\s*=\s*array\(\)/,'reply transaction tracks newly created file objects');
assert.match(reply,/ticket_updated === false[\s\S]{0,500}foreach \(\$new_upload_paths as \$new_upload_path\)/,'status-update rollback cleans newly created file objects');
const replyCommitFailure = reply.indexOf("if ($wpdb->query('COMMIT') === false)");
const replyVerifyError = reply.indexOf("$message_verify_error !== ''", replyCommitFailure);
const replyConfirmedRollback = reply.indexOf('elseif (!(int)$persisted_message && !(int)$persisted_log)', replyVerifyError);
const replyCleanup = reply.indexOf('foreach ($new_upload_paths as $new_upload_path)', replyConfirmedRollback);
const replyUnknownOutcomeGuard = reply.indexOf('Do not delete physical files while the database outcome is unknown.', replyVerifyError);
assert.ok(replyCommitFailure >= 0 && replyVerifyError > replyCommitFailure
  && replyUnknownOutcomeGuard > replyVerifyError
  && replyConfirmedRollback > replyUnknownOutcomeGuard
  && replyCleanup > replyConfirmedRollback,
  'reply preserves newly-created file objects while commit outcome is unknown and cleans them only after both message and audit rows confirm rollback');
console.log('PASS: HCK ticket creation is atomic and all selected attachments must link successfully');
