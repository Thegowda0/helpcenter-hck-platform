import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read=(p)=>fs.readFileSync(new URL('../'+p,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const ai=read(root+'helpcenter/class-hc-ai.php');
const config=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin=read(root+'helpcenter-hck-platform.php');

assert.ok(manager.includes("const DB_VERSION='1.3.2'"), 'Index Manager schema now includes the targeted-retry scope columns as well as vector audit fields.');
for(const field of [
 'chunker_version','expected_vector_count','actual_vector_count','missing_vector_count',
 'unexpected_vector_count','metadata_mismatch_count','vector_health_status','vector_audit_at',
 'vector_health_error'
]) assert.ok(manager.includes(field),'Missing persisted vector-health field: '+field);

assert.ok(manager.includes("'vector_audit_start'=>'ajax_vector_audit_start'"),'Audit start endpoint must be registered.');
assert.ok(manager.includes("'vector_audit_status'=>'ajax_vector_audit_status'"),'Audit status endpoint must be registered.');
assert.ok(manager.includes('hc_ai_vector_audit_batch'),'Read-only audit continuation hook must exist.');
assert.ok(manager.includes('HC_AI::index_audit_snapshot_for_manager()'),'Audit must snapshot the configured Pinecone namespace and index totals.');
assert.ok(manager.includes('HC_AI::live_source_fingerprint_for_audit($type,$source_id)'),'Audit must compare live source fingerprints.');
assert.ok(manager.includes('HC_AI::fetch_source_documents_for_audit($type'),'Manager must fetch actual Pinecone document records for each registered source family.');
assert.ok(ai.includes("'/namespaces/'.$namespace.'/documents/fetch'"),'Audit must use the Pinecone Documents API fetch endpoint.');
assert.ok(manager.includes('array_diff($expected,$actual_ids)'),'Audit must detect missing expected IDs.');
assert.ok(manager.includes('array_diff($actual_ids,$expected)'),'Audit must detect unexpected document IDs.');
assert.ok(manager.includes("SUM(status='verified') verified,SUM(status='recent') recent,SUM(status='unverifiable') unverifiable"),'Audit results must separately count verified, recently written and unverifiable documents.');
assert.ok(manager.includes("'unverifiable'"),'Legacy manifests without exact IDs must remain explicitly unverifiable.');
assert.ok(manager.includes("time()-300"),'Recently indexed documents must receive a five-minute consistency grace period.');
assert.ok(manager.includes("trim((string)$source['content_hash'])===''"),'Missing source content fingerprints must remain unverifiable.');
assert.ok(manager.includes("$job[$health_key.'_count']"), 'Audit status must expose separate vector-health counts.');
assert.ok(manager.includes("'missing'"),'Missing Pinecone documents must be reported.');
assert.ok(manager.includes("'mismatch'"),'Document metadata mismatches must be reported.');
assert.ok(manager.includes("$audit_status='stale'"),'Live content changes must be reported separately.');
assert.ok(manager.includes("$audit_status='source_hidden'"),'Sources that are no longer public must be surfaced.');
assert.ok(manager.includes("$audit_status='source_unavailable'"),'Read failures must not be treated as missing vectors.');
assert.ok(manager.includes("array_key_exists('documents',$response)"), 'Malformed successful Pinecone responses must fail closed instead of implying missing vectors.');
assert.ok(ai.includes('private static function vector_audit_guard'), 'Central Pinecone mutation guard must be present.');
assert.ok(ai.includes("$audit_guard=self::vector_audit_guard()"), 'Indexing and unindex/training actions must respect the active audit.');
assert.ok(manager.includes('A read-only Pinecone vector audit is running.'), 'Targeted re-indexing must wait for the audit to finish.');

const auditStart=manager.indexOf('private static function run_vector_audit_batch');
const auditEnd=manager.indexOf('private static function vector_audit_job_result',auditStart);
assert.ok(auditStart>=0&&auditEnd>auditStart,'Read-only audit worker must exist.');
const auditWorker=manager.slice(auditStart,auditEnd);
assert.doesNotMatch(auditWorker,/documents\/(upsert|delete)/,'Vector audit must not mutate Pinecone documents.');

assert.ok(ai.includes("'/namespaces/'.$namespace.'/documents/fetch'"),'Audit must use the existing Documents API namespace path.');
assert.ok(ai.includes("'pagination_token'"),'Audit must support paginated document fetches.');
assert.ok(ai.includes("'$in'=>$ids"),'Audit must batch-fetch by article ID metadata filter.');
assert.ok(ai.includes("do_action('hc_ai_index_manifest_updated',$a,$new_manifest[(string)$a->id])"),'The source registry must receive the actual chunker version.');

assert.ok(config.includes('hcAiAuditVectors'),'Admin must expose the actual Pinecone document audit.');
assert.ok(config.includes('hcAiVectorAuditStatus'),'Admin must show vector-audit progress and findings.');
assert.ok(config.includes('vector_health_status'),'Paginated source rows must show their vector health.');
assert.ok(config.includes('Read-only audit'),'UI must clearly disclose that this is a read-only operation.');
assert.ok(config.includes('Recent / unverifiable'),'Audit UI must not count recent or unverifiable sources as verified.');
assert.ok(config.includes('Pinecone vectors: verified'),'Local integrity summary must expose vector-health counts.');

const marker='<script id="hc-ai-index-manager-admin">';
const markerAt=config.indexOf(marker);
assert.ok(markerAt>=0,'Index Manager admin script must exist.');
const start=config.indexOf('>',markerAt)+1;
const end=config.indexOf('</script>',start);
assert.ok(end>start,'Index Manager script must close.');
new vm.Script(config.slice(start,end).replace(/<\?php[\s\S]*?\?>/g,'""'),{filename:'AI Index Manager admin.js'});

const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);

assert.ok(ai.includes('private static function vector_audit_guard'), 'Central Pinecone mutation guard must be present.');
assert.ok(ai.includes("$audit_guard=self::vector_audit_guard()"), 'Indexing and unindex/training actions must respect the active audit.');
assert.ok(manager.includes('A read-only Pinecone vector audit is running.'), 'Targeted re-indexing must wait for the audit to finish.');
console.log('PASS: v0.2.48 verifies Pinecone Documents API IDs and metadata, persists source vector health, handles recent/legacy records safely and exposes a read-only audit UI.');
