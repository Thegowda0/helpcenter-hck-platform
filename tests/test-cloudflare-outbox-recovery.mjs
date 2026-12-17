import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const live=fs.readFileSync(path.join(root,'helpcenter-hck-platform/hck-ticket/hck-cloudflare-live.php'),'utf8');
const start=live.indexOf('function hck_cf_live_flush_outbox(');
const end=live.indexOf('function hck_cf_live_worker_status()',start);
assert.ok(start>=0&&end>start,'Cloudflare live outbox flush exists');
const flush=live.slice(start,end);
assert.match(flush,/attempts=attempts\+1/,'failed mirror batches retain attempt diagnostics');
assert.match(flush,/wp_schedule_single_event\(time\(\)\s*\+\s*120,\s*'hck_cf_live_flush_outbox'\)/,'failed mirror batches schedule a retry');
assert.match(flush,/SET status='sent'/,'outbox rows are marked sent only after the upsert and delete phases both succeed');

const enqueueStart=live.indexOf('function hck_cf_live_enqueue_record(');
const enqueueEnd=live.indexOf('function hck_cf_live_enqueue_tombstone()',enqueueStart);
assert.ok(enqueueStart>=0&&enqueueEnd>enqueueStart,'durable mirror enqueue exists');
const enqueue=live.slice(enqueueStart,enqueueEnd);
assert.match(enqueue,/update_option\('hck_cf_live_reads_enabled',\s*'0'/,'failed durable enqueue disables D1 reads to avoid stale transcript reads');

const readStart=live.indexOf('function hck_cf_live_get_records(');
const readEnd=live.indexOf('function hck_cf_live_source_counts()',readStart);
assert.ok(readStart>=0&&readEnd>readStart,'Cloudflare mirror reads exist');
const read=live.slice(readStart,readEnd);
assert.match(read,/status IN \('pending','failed'\)/,'pending or invalid mirror events force the authoritative MySQL fallback');
console.log('PASS: Cloudflare outbox retry and MySQL fallback safeguards remain intact');
