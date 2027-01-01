import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const start = portal.indexOf('public static function workspace_update() {');
const end = portal.indexOf('\n\n}', start);
assert.ok(start >= 0 && end > start, 'Agent Desk workspace update handler exists');
const update = portal.slice(start, end);
const tableStart = portal.indexOf('private static function workspace_table_names()');
const schemaStart = portal.indexOf('CREATE TABLE {$t[\'meta\']}', tableStart);
const schemaEnd = portal.indexOf('{$charset};', schemaStart);
const schema = portal.slice(schemaStart, schemaEnd);

assert.match(schema, /ticket_id bigint\(20\) unsigned NOT NULL[\s\S]*PRIMARY KEY\s+\(ticket_id\)/,
  'ticket metadata has one unique row per ticket');
const read = update.indexOf('$existing=$wpdb->get_row(');
const errorReset = update.indexOf("$wpdb->last_error = '';", read - 100);
const guard = update.indexOf('if ($existing === false || !empty($wpdb->last_error))', read);
const decode = update.indexOf("$old_tags=json_decode($existing['tags']??'[]',true)", read);
const replace = update.indexOf("$wpdb->replace($t['meta']", decode);
assert.ok(read >= 0 && errorReset >= 0 && errorReset < read && guard > read && decode > guard && replace > decode,
  'workspace metadata read errors are checked before existing tags can be decoded or overwritten');
assert.match(update, /if \(\$existing === false \|\| !empty\(\$wpdb->last_error\)\)[\s\S]*ROLLBACK[\s\S]*503/,
  'failed metadata reads roll back the customer/detail update and return a service error');
assert.match(update, /Existing ticket metadata could not be read safely\. No customer details or tags were changed\./,
  'the failure message makes clear that no customer detail or tag change was committed');

console.log('PASS: workspace customer-detail saves fail closed on metadata read errors and cannot silently erase tags.');
