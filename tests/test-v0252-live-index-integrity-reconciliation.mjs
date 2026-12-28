import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read=(p)=>fs.readFileSync(new URL('../'+p,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const config=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin=read(root+'helpcenter-hck-platform.php');

assert.ok(manager.includes("const DB_VERSION='1.3.0'"),'Index Manager schema advances non-destructively for audit snapshots.');
for(const field of ['index_dimension','index_total_vector_count','namespace_vector_count','audit_namespace','index_fullness','stats_captured_at'])
 assert.ok(manager.includes(field),'Audit job snapshot is missing '+field+'.');
assert.ok(ai.includes('public static function index_audit_snapshot_for_manager()'),'Audit captures a live Pinecone index/namespace snapshot.');
assert.ok(ai.includes('live_source_fingerprint_for_audit($source_type,$source_id)'),'Audit can re-read the current live source fingerprint.');
assert.ok(ai.includes("'/describe_index_stats'"),'Audit snapshot must read actual Pinecone namespace statistics.');
assert.ok(ai.includes("does not match Pinecone index dimension"),'Audit must stop on a configured/index dimension mismatch.');
assert.ok(manager.includes('HC_AI::index_audit_snapshot_for_manager()'),'Audit start persists a Pinecone stats snapshot.');
assert.ok(manager.includes('HC_AI::live_source_fingerprint_for_audit($type,$source_id)'),'Every indexed source is compared with the current public source record.');
assert.ok(manager.includes("$audit_status='stale'"),'Changed live content must be reported distinctly from vector metadata mismatch.');
assert.ok(manager.includes("$audit_status='source_hidden'"),'Deleted, unpublished or hidden indexed sources must be surfaced for review.');
assert.ok(manager.includes("$audit_status='source_unavailable'"),'A source-read error must not be misreported as missing vectors.');
assert.ok(manager.includes("status IN ('missing','mismatch','stale','source_hidden','source_unavailable','error')"),'Audit history counts the new source-health discrepancy states.');
const workerStart=manager.indexOf('private static function run_vector_audit_batch');
const workerEnd=manager.indexOf('private static function vector_audit_job_result',workerStart);
assert.ok(workerStart>=0&&workerEnd>workerStart,'Read-only worker exists.');
assert.doesNotMatch(manager.slice(workerStart,workerEnd),/documents\/(upsert|delete)/,'Read-only audit must never mutate Pinecone documents.');
assert.ok(config.includes('Changed / hidden / unreadable'),'Audit status UI exposes live source drift and hidden-source findings.');
assert.ok(config.includes('Pinecone namespace vectors'),'Audit status UI shows the captured namespace vector count.');
assert.ok(config.includes('Total index vectors'),'Audit status UI shows the captured index-wide vector count.');
const marker='<script id="hc-ai-index-manager-admin">',at=config.indexOf(marker),start=config.indexOf('>',at)+1,end=config.indexOf('</script>',start);
assert.ok(at>=0&&end>start,'Index Manager admin script exists.');
new vm.Script(config.slice(start,end).replace(/<\?php[\s\S]*?\?>/g,'""'),{filename:'AI Index Manager admin.js'});
const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.equal(header,'0.2.53');
assert.equal(runtime,header);
console.log('PASS: v0.2.53 checks live source fingerprints, captures Pinecone namespace health and keeps vector audits read-only.');
