import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const live=fs.readFileSync(path.join(root,'helpcenter-hck-platform/hck-ticket/hck-cloudflare-live.php'),'utf8');
function body(name,nextName) {
  const start=live.indexOf('function '+name+'(');
  assert.ok(start>=0,name+' exists');
  const end=live.indexOf('function '+nextName+'(',start+10);
  assert.ok(end>start,'next function boundary for '+name);
  return live.slice(start,end);
}
const flush=body('hck_cf_live_flush_outbox','hck_cf_live_worker_status');
assert.match(flush,/attempts=attempts\+1/,'failed mirror batches retain attempt diagnostics');
assert.match(flush,/wp_schedule_single_event\(time\(\)\s*\+\s*max\(15,\s*\(int\)\$delay\)/,'failed outbox reads/writes schedule a retry');
assert.match(flush,/SET status='sent'/,'outbox rows are marked sent only after both Worker phases succeed');
assert.match(flush,/hck_cf_live_outbox_read_failed/,'failed outbox SELECTs return an error rather than a false empty result');
assert.match(flush,/hck_cf_live_outbox_mark_failed/,'failed local status updates schedule idempotent replay');

const enqueue=body('hck_cf_live_enqueue_record','hck_cf_live_enqueue_tombstone');
assert.match(enqueue,/hck_cf_live_disable_reads_after_enqueue_failure/,'source snapshot and outbox failures disable D1 reads');
assert.match(enqueue,/Source row could not be read/,'database read errors are distinguished from missing rows');
assert.match(enqueue,/hck_cf_live_enqueue_tombstone\(\$type,\s*\$record_id/,'missing source rows become mirror tombstones');

const tombstone=body('hck_cf_live_enqueue_tombstone','hck_cf_live_bookmark_transient_key');
assert.match(tombstone,/hck_cf_live_disable_reads_after_enqueue_failure/,'tombstone insert failures disable D1 reads');
assert.match(tombstone,/Durable outbox table is missing/,'a missing outbox table disables D1 reads');

const readStart=live.indexOf('function hck_cf_live_get_records(');
const readEnd=live.indexOf('function hck_cf_live_source_counts(',readStart);
assert.ok(readStart>=0&&readEnd>readStart,'Cloudflare mirror reads exist');
const read=live.slice(readStart,readEnd);
assert.match(read,/status IN \('pending','failed'\)/,'pending or failed events force the MySQL read path');
assert.match(read,/hck_cf_live_outbox_read_failed/,'failed outbox-state queries force MySQL fallback');
assert.match(live,/unset\(\$payload\['cleanup_status'\], \$payload\['cleanup_token'\], \$payload\['cleanup_started_at'\]\)/,'attachment cleanup tokens are excluded from D1 payloads');

console.log('PASS: Cloudflare outbox failures fail closed and remain retryable');
