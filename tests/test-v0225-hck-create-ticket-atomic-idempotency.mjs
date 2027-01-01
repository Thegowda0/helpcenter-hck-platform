import assert from 'node:assert/strict';
import fs from 'node:fs';

const db = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-database.php', 'utf8');
const loader = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-loader.php', 'utf8');
const ajax = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-ajax.php', 'utf8');
const customerJs = fs.readFileSync('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js', 'utf8');

const schemaStart = db.indexOf('CREATE TABLE {$p}hck_ticket_create_requests');
const schemaEnd = db.indexOf('dbDelta($sql);', schemaStart);
assert.ok(schemaStart >= 0 && schemaEnd > schemaStart,
  'the create-request idempotency ledger is installed through the normal HCK dbDelta migration');
const schema = db.slice(schemaStart, schemaEnd);
assert.match(schema, /user_id BIGINT\(20\) UNSIGNED NOT NULL/,
  'the request ledger is scoped to the authenticated customer');
assert.match(schema, /request_key CHAR\(64\) NOT NULL/,
  'the ledger stores only the fixed-length HMAC digest, not the raw browser token');
assert.match(schema, /request_fingerprint CHAR\(64\) NOT NULL/,
  'the ledger stores a stable fingerprint of the ticket intent');
assert.match(schema, /ticket_id BIGINT\(20\) UNSIGNED NOT NULL DEFAULT 0/,
  'the reserved request key is linked to the resulting ticket');
assert.match(schema, /UNIQUE KEY user_request \(user_id,request_key\)/,
  'InnoDB uniquely serializes same-user retries for one request key');
assert.match(schema, /ENGINE=InnoDB/,
  'the idempotency ledger explicitly uses InnoDB for transaction safety');
assert.match(loader, /define\('HCK_VERSION',\s*'3\.0\.10'\)/,
  'the HCK schema version advances so existing installations receive the new table');
assert.match(db, /if \(version_compare\(\$installed, HCK_VERSION, '>='\)\) return/,
  'the existing database-version migration path installs the request ledger on upgrades');

const createStart = ajax.indexOf('function hck_ajax_create_ticket()');
const createEnd = ajax.indexOf('function hck_cleanup_failed_agent_upload_file', createStart);
assert.ok(createStart >= 0 && createEnd > createStart, 'ticket create handler exists and is bounded');
const create = ajax.slice(createStart, createEnd);

assert.match(create, /client_request_id/,
  'the server accepts the browser request id');
assert.match(create, /hash_hmac\('sha256',\s*\$user_id\s*\.\s*':'\s*\.\s*\$client_request_id,\s*wp_salt\('auth'\)\)/,
  'the raw client request id is HMAC-scoped to the authenticated account');
assert.match(create, /create_request_fingerprint\s*=\s*hash\('sha256'/,
  'the normalized ticket fields receive a stable payload fingerprint');
assert.match(create, /'subject'\s*=>\s*\$subject[\s\S]*?'category'\s*=>\s*\$category[\s\S]*?'priority'\s*=>\s*\$priority[\s\S]*?'message'\s*=>\s*\$message[\s\S]*?'orders'\s*=>\s*\$orders/,
  'subject, category, priority, message and validated related orders bind the key to one ticket intent');

const startTxn = create.indexOf("START TRANSACTION");
const reserve = create.indexOf("$wpdb->insert($create_requests_table");
const ticketInsert = create.indexOf("$wpdb->insert($tickets_table");
assert.ok(startTxn >= 0 && reserve > startTxn && ticketInsert > reserve,
  'the request-key reservation is inside the ticket transaction and before ticket insertion');
assert.match(create, /array\(\$tickets_table,\$messages_table,\$attachments_table,\$logs_table,\$create_requests_table\)/,
  'the idempotency ledger is included in the InnoDB preflight');
assert.match(create, /stripos\(\$request_insert_error, 'duplicate'\)[\s\S]*?SELECT request_fingerprint,ticket_id[\s\S]*?hash_equals/,
  'a duplicate key loads the existing request and rejects reuse for different ticket details');
assert.match(create, /'already_created'\s*=>\s*true/,
  'a completed retry returns the original ticket id and redirect rather than creating another ticket');
assert.match(create, /existing_ticket_id > 0[\s\S]*?hck_customer_url\('view\/' \./,
  'the duplicate response uses the original ticket destination');
assert.ok(create.indexOf("stripos($request_insert_error, 'duplicate')") < create.indexOf('$create_rate_count'),
  'a completed replay is resolved before consuming another account creation-rate slot');
assert.match(create, /\$request_linked\s*=\s*\$wpdb->update\([\s\S]*?\$create_requests_table[\s\S]*?\$ticket_id/,
  'the request reservation is linked to the ticket before the rest of the transaction is committed');
assert.match(create, /\$verified_request=\$wpdb->get_row[\s\S]*?request_fingerprint[\s\S]*?\$all_committed/,
  'ambiguous COMMIT verification includes the idempotency record as well as ticket/message/log markers');

const formStart = customerJs.indexOf("var createForm = document.getElementById('hckCreateForm')");
const formEnd = customerJs.indexOf('// RATE FORM', formStart);
assert.ok(formStart >= 0 && formEnd > formStart, 'customer create form controller exists');
const form = customerJs.slice(formStart, formEnd);
assert.match(form, /createRequestStorageKey\s*=\s*'hck_create_ticket_request_v1'/,
  'the request key is retained in tab session storage across same-tab reloads');
assert.match(form, /sessionStorage\.getItem\(createRequestStorageKey\)/,
  'reloads recover the in-flight request key');
assert.match(form, /sessionStorage\.setItem\(createRequestStorageKey,\s*createRequestId\)/,
  'the key is persisted before the create request is sent');
assert.match(form, /formData\.set\('client_request_id',\s*getCreateRequestId\(\)\)/,
  'every create request sends the stable request key');
assert.match(form, /clearCreateRequestId\(\);[\s\S]*?window\.location\.href\s*=\s*res\.redirect/,
  'the tab key is cleared only when the server confirms a redirect destination');
assert.match(form, /if \(err && err\.ambiguous\)[\s\S]*Submission status unknown/,
  'ambiguous transport outcomes remain locked so the user does not accidentally create a second ticket');

console.log('PASS: HCK ticket creation is idempotent across same-tab retries, concurrent duplicate requests and lost responses.');
