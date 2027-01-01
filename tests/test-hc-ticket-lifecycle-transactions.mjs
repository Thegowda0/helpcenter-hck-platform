import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const live = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-live-support.php'), 'utf8');

function method(source, name) {
  const prefixes = ['public static function ', 'private static function ', 'protected static function '];
  const starts = prefixes.map(prefix => source.indexOf(prefix + name + '(')).filter(index => index >= 0);
  assert.ok(starts.length, name + ' exists');
  const start = starts[0];
  const ends = ['\n    public static function ', '\n    private static function ', '\n    protected static function ']
    .map(marker => source.indexOf(marker, start + 20)).filter(index => index > 0);
  return source.slice(start, ends.length ? Math.min(...ends) : source.length);
}

const transition = method(live, 'persist_ticket_lifecycle_transition');
assert.ok(transition.includes('SHOW TABLE STATUS WHERE Name = %s') && transition.includes('->Engine') && transition.includes('innodb'), 'ticket and transcript tables must support transactions');
assert.match(transition, /START TRANSACTION/);
assert.match(transition, /SELECT \* FROM \{\$ticket_table\} WHERE id=%d FOR UPDATE/);
const order = ['START TRANSACTION', 'FOR UPDATE', '$wpdb->update(', 'self::insert_message(', "$wpdb->query('COMMIT')"].map(token => transition.indexOf(token));
assert.ok(order.every((value, index) => value >= 0 && (index === 0 || value > order[index - 1])), 'state, system transcript and cursor commit in one ordered transaction');
assert.match(transition, /persisted_ticket[\s\S]*?persisted_message[\s\S]*?hc_lifecycle_commit_unconfirmed/, 'ambiguous commits verify ticket and transcript markers');

const close = method(live, 'close_ticket');
const archive = method(live, 'archive_ticket');
const restore = method(live, 'restore_ticket');
const transfer = method(live, 'transfer_ticket');
for (const [name, body] of [['close', close], ['archive', archive], ['restore', restore], ['transfer', transfer]]) {
  assert.match(body, /persist_ticket_lifecycle_transition/, name + ' uses atomic lifecycle writer');
}
assert.match(archive, /'closed'/, 'only closed tickets can be archived');
assert.match(transfer, /array\('closed','converted','archived'\)/, 'archived tickets cannot bypass restore');

const capacity = method(live, 'acquire_helpcenter_admission_lock');
assert.match(capacity, /hck_acquire_agent_capacity_lock[\s\S]*?hck_get_agent_helpcenter_workload_count[\s\S]*?hck_get_agent_helpcenter_capacity/);
assert.ok(capacity.includes('$load>=PHP_INT_MAX') && capacity.includes('$capacity<1') && capacity.includes('$capacity>500'), 'unknown or invalid HelpCenter capacity fails closed');
assert.doesNotMatch(capacity, /hck_get_agent_ticket_workload_count|hck_get_agent_ticket_capacity/, 'HCK capacity is not used for HelpCenter admission');

for (const [name, body] of [['restore', restore], ['transfer', transfer]]) {
  assert.match(body, /acquire_helpcenter_admission_lock\(\$target_id\)/, name + ' reserves HelpCenter capacity');
  assert.match(body, /'agent_connected_at'=>null/, name + ' clears stale connected state');
  assert.ok(body.includes("'accepted_at'=>$target?$now:null"), name + ' sets accepted time only when restoring directly to an assigned agent');
  assert.ok(body.indexOf('persist_ticket_lifecycle_transition') < body.lastIndexOf('hck_release_agent_capacity_lock($target_id)'), name + ' holds capacity lock through commit');
}

const visitor = method(live, 'visitor_send');
const start = visitor.indexOf("if ($wpdb->query('START TRANSACTION') === false)");
const lock = visitor.indexOf('FOR UPDATE', start);
const guard = visitor.indexOf("array('queued','active','waiting_agent','waiting_customer')", lock);
const insert = visitor.indexOf('self::insert_message(', lock);
assert.ok(start >= 0 && lock > start && guard > lock && insert > guard, 'visitor send checks transaction start, locks ticket, revalidates writable state, then inserts');
assert.match(visitor, /WHERE id=%d AND session_hash=%s FOR UPDATE/, 'visitor send remains session-hash bound under lock');
assert.match(visitor, /message_read_error[\s\S]*?ticket_read_error[\s\S]*?ticket_cursor_confirmed/, 'ambiguous visitor commits verify durable message and cursor');
const uncertain = visitor.indexOf("if($message_read_error!==''||$ticket_read_error!=='')");
const absent = visitor.indexOf('if(!$persisted_message)', uncertain);
assert.ok(uncertain >= 0 && absent > uncertain, 'ambiguous commit reads and confirmed message absence are handled separately');
assert.doesNotMatch(visitor.slice(uncertain, absent), /release_wait_slot\(\)/, 'database read errors preserve possibly committed quota');
assert.match(visitor.slice(absent), /if\(!\$persisted_message\)[\s\S]*?\$release_wait_slot\(\)/, 'quota releases only when durable read confirms absent message');
assert.doesNotMatch(visitor, /if\s*\(\$reserved_wait_slot\)\s*\$wpdb->query/, 'rollback paths use one quota-release helper');

console.log('PASS: HelpCenter lifecycle transactions, independent capacity, queue state and visitor-send concurrency');
