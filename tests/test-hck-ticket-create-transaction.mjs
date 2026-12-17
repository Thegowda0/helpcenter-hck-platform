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
assert.match(create,/hck_attach_uploads\(\$ticket_id,\s*\$message_id,\s*\$user_id,\s*true,\s*true\)/,'ticket creation uses strict attachment linking');
assert.ok(create.indexOf("COMMIT")>create.indexOf("hck_attach_uploads("),'ticket/message/attachments commit only after successful attachment linking');
assert.ok(create.indexOf("COMMIT")<create.indexOf("hck_notify_new_ticket_customer"),'customer notification follows commit');
assert.match(create,/\$create_rate_count\s*>=\s*10/,'ticket creation is rate-limited per signed-in account');

const attachStart=source.indexOf('function hck_attach_uploads(');
const attachEnd=source.indexOf('function hck_ajax_poll_new_messages()',attachStart);
assert.ok(attachStart>=0&&attachEnd>attachStart,'shared HCK attachment linker exists');
const attach=source.slice(attachStart,attachEnd);
assert.match(attach,/json_decode\(\$uploaded_ids_raw,\s*true\)/,'staged attachment IDs are parsed');
assert.match(attach,/array_is_list\(\$ids\)/,'staged attachment input must be a JSON list');
assert.match(attach,/\$attached\s*===\s*1/,'each selected staged attachment must be claimed successfully');
assert.match(attach,/if\s*\(\$strict\)\s*return\s*\$upload_failure/,'strict attachment failures abort the enclosing transaction');
console.log('PASS: HCK ticket creation is atomic and all selected attachments must link successfully');
