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
assert.match(cleanup,/if \(\$references > 0\) return/,'ambiguous commit outcomes preserve physical files that still have a database reference');
assert.match(cleanup,/hck_r2_delete_object/,'R2 rollback objects are deleted');
assert.match(cleanup,/Could not remove rolled-back R2 upload/,'failed R2 cleanup is written to the server log');
assert.match(cleanup,/Could not remove rolled-back local upload/,'failed local cleanup is written to the server log');

const createStart=ajax.indexOf('function hck_ajax_create_ticket()');
const createEnd=ajax.indexOf('function hck_cleanup_failed_agent_upload_file(',createStart);
const create=ajax.slice(createStart,createEnd);
assert.match(create,/hck_attach_uploads\(\$ticket_id,\s*\$message_id,\s*\$user_id,\s*true,\s*true,\s*\$new_upload_paths\)/,'ticket creation collects new physical objects');
assert.match(create,/COMMIT'\) === false[\s\S]{0,350}foreach \(\$new_upload_paths as \$new_upload_path\)/,'ticket COMMIT failure cleans new physical objects');

const replyStart=ajax.indexOf('function hck_ajax_send_reply()');
const replyEnd=ajax.indexOf('function hck_ajax_rate_ticket()',replyStart);
const reply=ajax.slice(replyStart,replyEnd);
assert.match(reply,/hck_attach_uploads\(\$ticket_id,\s*\$msg_id,\s*\$user_id,\s*false,\s*true,\s*\$new_upload_paths\)/,'reply creation collects new physical objects');
assert.match(reply,/ticket_updated === false[\s\S]{0,500}foreach \(\$new_upload_paths as \$new_upload_path\)/,'ticket status rollback removes new objects');
assert.match(reply,/COMMIT'\) === false[\s\S]{0,350}foreach \(\$new_upload_paths as \$new_upload_path\)/,'reply COMMIT failure removes new objects');
console.log('PASS: ticket and reply transaction rollbacks remove newly-created local/R2 uploads');
