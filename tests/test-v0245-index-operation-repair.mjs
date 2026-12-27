import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const platform=read(root+'helpcenter/class-hc-ai-platform.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const config=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const rag=read(root+'helpcenter/class-hc-ai-upgrades.php');
const plugin=read(root+'helpcenter-hck-platform.php');

const indexStart=ai.indexOf('private static function index_one_article($a)');
const indexEnd=ai.indexOf('public static function unindex_article(',indexStart);
assert.ok(indexStart>=0&&indexEnd>indexStart,'Native article indexing function is present.');
const indexer=ai.slice(indexStart,indexEnd);
const upsert=indexer.indexOf("$res=self::pinecone('/namespaces/'.$ns.'/documents/upsert'");
const exactCleanup=indexer.indexOf("$obsolete_ids=array_values(array_diff($previous_ids,$vector_ids))");
const filterCleanup=indexer.indexOf("$cleanup=self::pinecone('/namespaces/'.$ns.'/documents/delete'");
assert.ok(upsert>0,'Article vectors are upserted.');
assert.ok(exactCleanup>upsert,'Old article IDs are deleted only after the replacement upsert.');
assert.ok(filterCleanup>upsert,'Old article content hashes are deleted only after the replacement upsert.');
assert.ok(indexer.indexOf("self::vector($chunk)")<upsert,'All replacement embeddings are generated before the upsert.');
assert.ok(indexer.includes("$previous_ids=array_values(array_filter(array_map('sanitize_text_field',$old_entry['vector_ids'])))"),'Recorded previous IDs are preserved for exact cleanup.');
assert.ok(indexer.includes("preg_match('/^[a-f0-9]{64}$/',$previous_hash)"),'Current-chunker fallback IDs are derived only from a valid saved fingerprint.');
assert.ok(indexer.includes("array_diff($previous_ids,$vector_ids)"),'IDs reused by an unchanged-content re-index are excluded from cleanup.');
assert.ok(indexer.includes("$previous_entry['vector_ids']=$previous_ids"),'Derived legacy IDs are retained when an interrupted re-index needs safe recovery.');
const batchStart=ai.indexOf('public static function index_batch(');
const batchEnd=ai.indexOf('static function chat_model(',batchStart);
assert.ok(batchStart>=0&&batchEnd>batchStart,'Full-index batch processor exists.');
const batch=ai.slice(batchStart,batchEnd);
assert.ok(batch.includes("$lock_key='hc_ai_index_batch_lock'"),'Full index batch uses a shared single-flight lock.');
assert.ok(batch.includes('add_option($lock_key,$lock_value'),'The batch lock is acquired atomically through the options table.');
assert.ok(batch.includes('UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s'),'Stale locks are reclaimed with compare-and-swap, not unconditional deletion.');
assert.ok(batch.includes('} finally {'),'Full index batch releases its lock on every return/error path.');
assert.ok(batch.includes('maybe_serialize($lock_value)'),'A request only releases its own lock value.');
const setterStart=ai.indexOf('static function set_article_manifest(');
const setterEnd=ai.indexOf('private static function article_quality_score',setterStart);
const setter=ai.slice(setterStart,setterEnd);
assert.ok(setter.includes("$preserve_success_hash=in_array((string)$status,array('failed','retry_wait'),true)&&!empty($previous['vector_ids'])&&!empty($previous['content_hash'])"),'Failed/retry-wait article states retain the last successful content fingerprint only when old IDs exist.');


for(const method of ['index_selected','unindex_article','unindex_articles','train_text','delete_manual_training']){
  const start=ai.indexOf('public static function '+method+'(');
  assert.ok(start>=0,'Missing vector mutation method '+method);
  const excerpt=ai.slice(start,start+850);
  assert.ok(excerpt.includes('$job_guard=self::index_job_guard()'),method+' must refuse conflicts with full/targeted index jobs and live Pinecone audits.');
}
assert.ok(ai.includes('public static function is_current_public_extended_source_url($url)'),'AI has a live extended-source URL validator.');
const urlValidator=ai.slice(ai.indexOf('public static function is_current_public_extended_source_url($url)'),ai.indexOf('public static function validate_extended_sources_for_retrieval',ai.indexOf('public static function is_current_public_extended_source_url($url)')));
assert.ok(urlValidator.includes("extended_source_for_manager('helpcenter_faq'"),'FAQ citations are checked against live visible FAQ records.');
assert.ok(urlValidator.includes('url_to_postid($url)'),'WordPress citations resolve to a current post ID.');
assert.ok(urlValidator.includes("extended_source_for_manager('wordpress_post'"),'WordPress citations re-check publication and administrator opt-in.');
assert.ok(ai.includes("$url_scheme!==$site_scheme"),'Extended citations must match the current site scheme.');
assert.ok(ai.includes("($parts['port']??0)!==(int)($site['port']??0)"),'Extended citations must match the current site port.');

assert.ok(platform.includes('public static function is_public_knowledge_source_url($url)'),'Platform has a unified public knowledge citation validator.');
assert.ok(platform.includes('HC_AI::is_current_public_extended_source_url($url)'),'Unified citation validator delegates FAQ/WordPress checks to live source validation.');
assert.ok(platform.includes("!self::is_public_knowledge_source_url($source['url'])"),'Stored conversation sources use the unified validator.');
assert.ok(ai.includes('HC_AI_Platform::is_public_knowledge_source_url($url)'),'Generated assistant citations use the unified validator.');
assert.ok(platform.includes("is_public_knowledge_source_url($source['url'])"),'Conversation history and message storage keep supported extended citations.');

const conditionsStart=manager.indexOf('private static function conditions(');
const conditionsEnd=manager.indexOf('public static function ajax_list_sources(',conditionsStart);
const conditions=manager.slice(conditionsStart,conditionsEnd);
assert.ok(conditions.includes("case 'failed':$s=\"s.status='failed'\""),'Failed filter must not also consume retry-wait rows.');
assert.ok(conditions.includes("case 'retry_wait':$s=\"s.status='retry_wait'\""),'Retry-wait filter must remain separate.');
const extendedListStart=manager.indexOf('public static function ajax_list_extended_sources(');
const extendedListEnd=manager.indexOf('public static function ajax_index_extended_sources(',extendedListStart);
const extendedList=manager.slice(extendedListStart,extendedListEnd);
assert.ok(extendedList.includes('s.vector_ids'),'FAQ listing reads exact vector IDs to decide whether unindex is available.');
assert.ok(extendedList.includes("'can_unindex'=>is_array(json_decode"),'FAQ list returns a safe unindex eligibility flag.');
assert.ok(extendedList.includes("'can_unindex'=>!empty($registry_row['vector_ids'])"),'WordPress list returns a safe unindex eligibility flag.');
assert.ok(extendedList.includes("in_array($filter,array('failed','retry_wait','unindex_pending'),true)"),'WordPress unindex-pending filtering must happen in SQL before pagination.');
const extUnindexStart=ai.indexOf('public static function unindex_extended_source_for_manager(');
const extUnindexEnd=ai.indexOf('private static function vector_audit_guard',extUnindexStart);
const extUnindex=ai.slice(extUnindexStart,extUnindexEnd);
assert.ok(extUnindex.includes("array('ids'=>array_values($row['vector_ids']))"),'Extended unindex deletes exact recorded vectors first.');
assert.ok(extUnindex.includes("'source_type'=>array('$eq'=>$type),'source_id'=>array('$eq'=>$id)"),'Extended unindex removes remaining partial/orphaned vectors using a filter scoped to the selected source only.');
assert.ok(extUnindex.indexOf('$source_cleanup=')<extUnindex.indexOf("record_extended_source($record,'not_indexed'"),'Extended source registry status changes only after both exact and source-scoped deletes succeed.');


assert.ok(config.includes('function extendedUnindexSelected()'),'Bulk extended unindex has a distinct selection filter.');
assert.ok(config.includes('[data-hc-extended-can-unindex="1"]'),'Only sources with exact recorded vector IDs can be bulk-unindexed.');
assert.ok(config.includes("Number(x.can_unindex)===1?"),'Per-source Unindex button appears only when exact vector IDs exist.');
assert.ok(config.includes('Run a read-only Pinecone audit of indexed HelpCenter articles, FAQs and enabled public WordPress sources?'),'Audit confirmation copy covers every audited source family.');
const marker='<script id="hc-ai-index-manager-admin">';
const markerAt=config.indexOf(marker);
assert.ok(markerAt>=0,'Index Manager admin script is present.');
const scriptStart=config.indexOf('>',markerAt)+1;
const scriptEnd=config.indexOf('</script>',scriptStart);
assert.ok(scriptEnd>scriptStart,'Index Manager admin script closes.');
new vm.Script(config.slice(scriptStart,scriptEnd).replace(/<\?php[\s\S]*?\?>/g,'""'),{filename:'AI Index Manager admin.js'});


const articleLiveStart=rag.indexOf('private static function live_article_hits(');
const articleLiveEnd=rag.indexOf('private static function keyword_article_hits(',articleLiveStart);
const articleLive=rag.slice(articleLiveStart,articleLiveEnd);
assert.ok(articleLive.includes('SELECT source_id,status,content_hash,chunker_version,vector_ids'),'RAG reads durable article-source status and prior vector IDs.');
assert.ok(ai.includes("$preserve_success_hash=in_array((string)$status,array('failed','retry_wait'),true)&&!empty($previous['vector_ids'])&&!empty($previous['content_hash'])"),'Failed article writes retain the prior successful hash only when previous vector IDs exist.');
assert.ok(articleLive.includes("in_array($registry_status, array('failed','retry_wait'), true) && empty($registry['vector_ids'])"),'A failed first-time article upsert cannot be served from partial new vectors.');

assert.ok(articleLive.includes("array('indexed','failed','retry_wait')"),'RAG rejects unindexed, unknown and interrupted source states.');
assert.ok(articleLive.includes("in_array($registry_status, array('failed','retry_wait'), true) && empty($registry['vector_ids'])"),'A failed first-time partial upsert is never eligible for customer retrieval.');
assert.ok(articleLive.includes("!hash_equals((string) ($registry['content_hash'] ?? ''), (string) $current_articles[$article_id]['hash'])"),'Failed article sources are usable only when their prior successful fingerprint still matches live content.');
assert.ok(manager.includes("CASE WHEN s.id IS NULL OR s.chunks>0 OR s.status IN ('indexed','unindex_pending') THEN 1 ELSE 0 END can_unindex"),'Legacy articles and failed-unindex rows retain a scoped cleanup action.');
assert.ok(manager.includes("if(!$ids&&$remaining>0)$error='The retry query returned no rows"),'A zero-row retry batch with remaining work closes visibly instead of leaving an active job.');
const controlStart=manager.indexOf('public static function ajax_control()');
const controlEnd=manager.indexOf('public static function ajax_retry_batch()',controlStart);
const control=manager.slice(controlStart,controlEnd);
assert.ok(control.includes("$op==='continue'"),'The full-index manager has an explicit continue operation.');
assert.ok(control.includes('HC_AI::index_batch(5)'),'Manual next-batch control advances the persisted article cursor in a safe batch.');
assert.ok(config.includes('id="hcAiIndexContinue"'),'The full-index UI exposes Run next batch.');
assert.ok(config.includes("['hcAiIndexContinue','continue']"),'Run next batch is wired to the control AJAX endpoint.');
assert.ok(config.includes('var retryRunning=false'),'Targeted retries are single-flight.');
assert.ok(config.includes('var extendedState={page:1,pages:1},extendedBusy=false;'),'FAQ/WordPress batch actions share a single-flight lock.');
assert.ok(config.includes('finally{extendedBusy=false;if(button)button.disabled=false}'),'Extended-source controls release their lock on success or failure.');
assert.ok(config.includes('bulkUnindex.disabled=false;return'),'Bulk article Unindex releases its disabled state on request failure.');
assert.ok(config.includes('button.disabled=false;return'),'Bulk article Index releases its disabled state when a request fails.');

assert.ok(ai.includes("HC_AI_Index_Manager::get_source_record('helpcenter_article',(string)$id)"),'Single and bulk article unindex can fall back to the scalable source registry.');
assert.ok(ai.includes("if($a)self::set_article_manifest($a,'not_indexed',0,'',0,array());"),'Successful bulk unindex clears article compatibility-manifest state.');
assert.ok(ai.includes("array('status'=>'not_indexed','chunks'=>0,'stale_chunks'=>0"),'Bulk unindex clears source-registry state for deleted articles.');
const singleUnindexStart=ai.indexOf('public static function unindex_article()');
const singleUnindexEnd=ai.indexOf('public static function unindex_articles()',singleUnindexStart);
const singleUnindex=ai.slice(singleUnindexStart,singleUnindexEnd);
assert.ok(singleUnindex.indexOf("set_article_manifest($a,'unindex_pending'")<singleUnindex.indexOf("self::pinecone('/namespaces/'.$ns.'/documents/delete'"),'Single article unindex hides the source from RAG before deleting Pinecone vectors.');
assert.ok(singleUnindex.includes("'unindex_pending'"),'A failed or timed-out single delete remains explicitly retryable.');
const bulkUnindexStart=ai.indexOf('public static function unindex_articles()');
const bulkUnindexEnd=ai.indexOf('public static function train_text()',bulkUnindexStart);
const bulkUnindex=ai.slice(bulkUnindexStart,bulkUnindexEnd);
assert.ok(bulkUnindex.indexOf("set_article_manifest($a,'unindex_pending'")<bulkUnindex.indexOf("self::pinecone('/namespaces/'.$ns.'/documents/delete'"),'Bulk article unindex marks each row non-retrievable before network deletion.');
assert.ok(bulkUnindex.includes("$row['status']==='not_indexed'&&empty($row['vector_ids'])"),'Bulk unindex still retries a prior pending cleanup even when chunk count is zero.');
const pendingExtUnindex=ai.slice(extUnindexStart,extUnindexEnd);
assert.ok(pendingExtUnindex.indexOf("record_extended_source($record,'unindex_pending'")<pendingExtUnindex.indexOf("self::pinecone('/namespaces/'.$ns.'/documents/delete'"),'FAQ/WordPress unindex marks a source pending before its first Pinecone delete.');
assert.ok(pendingExtUnindex.includes("'hc_ai_extended_unindex_pending'"),'A failed extended-source delete remains visible and retryable.');
assert.ok(manager.includes(`case 'unindex_pending':$s="s.status='unindex_pending'"`),'Native article registry can filter unindex-pending rows.');
assert.ok(manager.includes("'unindex_pending'"),'Integrity/source status logic includes pending unindex cleanup.');
assert.ok(config.includes('<option value="unindex_pending">Unindex pending</option>'),'Native and extended source managers expose the unindex-pending status filter.');
const citationValidatorStart=ai.indexOf('public static function is_current_public_extended_source_url($url)');
const citationValidatorEnd=ai.indexOf('public static function validate_extended_sources_for_retrieval',citationValidatorStart);
const citationValidator=ai.slice(citationValidatorStart,citationValidatorEnd);
assert.ok(citationValidator.includes("destination_type='contact' ORDER BY id DESC"),'Contact FAQ citations consider every matching published FAQ.');
assert.doesNotMatch(citationValidator,/LIMIT\s+100/,'FAQ citation validation must not reject older FAQ records because of a fixed 100-row cap.');
assert.ok(rag.includes("array('helpcenter_faq', 'wordpress_post')"),'FAQ and WordPress records remain explicitly gated through RAG verification.');

const recorderStart=manager.indexOf('public static function record_extended_source(');
const recorderEnd=manager.indexOf('public static function manifest_updated(',recorderStart);
const recorder=manager.slice(recorderStart,recorderEnd);
assert.ok(recorder.includes("in_array($status,array('failed','retry_wait'),true)?($old['content_hash']??''):($record['content_hash']??'')"),'Failed FAQ/WordPress re-indexes preserve the last successful fingerprint to keep partial upserts out of RAG.');
const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.equal(header,'0.2.45');
assert.equal(runtime,header);
console.log('PASS: v0.2.45 fixes article/extended-source indexing, failed-state retrieval safety, registry-aware Unindex, retry recovery and index controls.');
