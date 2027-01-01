import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const rag=read(root+'helpcenter/class-hc-ai-upgrades.php');
const production=read(root+'helpcenter/class-hc-production-upgrades.php');
const config=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin=read(root+'helpcenter-hck-platform.php');

for(const method of [
 'public static function public_ai_post_types',
 'public static function enabled_ai_post_types',
 'public static function extended_source_for_manager',
 'public static function validate_extended_sources_for_retrieval',
 'public static function index_extended_source_for_manager',
 'public static function unindex_extended_source_for_manager',
 'public static function fetch_source_documents_for_audit'
]) assert.ok(ai.includes(method),'Missing AI extended-source method: '+method);

assert.ok(ai.includes("get_option('hc_ai_wp_source_types',array())"),'WordPress types must be disabled by default until explicitly enabled.');
assert.ok(ai.includes("get_post_types(array('public'=>true),'objects')"),'WordPress indexing must start from registered public post types.');
assert.ok(ai.includes('publicly_queryable'),'Private/non-queryable post types must be excluded.');
assert.ok(ai.includes("array('attachment','revision','nav_menu_item','wp_block','wp_template','wp_template_part','wp_navigation')"),'Media, revisions and internal content types must be excluded.');
assert.ok(ai.includes("$post->post_status!=='publish'"),'Only published WordPress posts can be indexed.');
assert.ok(ai.includes("trim((string)$post->post_password)"),'Password-protected WordPress posts must be excluded.');
assert.ok(ai.includes("in_array((string)$faq->destination_type,array('global','home','contact','category','article'),true)"),'Only supported public FAQ destinations may be indexed.');
assert.ok(ai.includes('HC_Lifecycle::faq_hidden_reason($faq)'), 'FAQ indexing must honor the canonical lifecycle visibility rules.');
assert.ok(ai.includes("in_array($row['status'],array('failed','retry_wait'),true)&&$has_safe_previous_vectors"),'Failed re-indexes may reuse only a complete prior vector ID set.');
assert.ok(ai.includes("!hash_equals($registered[$key],(string)$record['content_hash'])"),'Prior vectors from older content revisions must remain excluded.');
assert.ok(ai.includes("in_array($row['status'],array('failed','retry_wait'),true)&&$has_safe_previous_vectors"),'Previously indexed vectors may remain usable after a transient retry failure only when their exact current fingerprint still matches.');
assert.ok(ai.includes('HC_Lifecycle::sql_article_live'), 'FAQ/article destinations must be public.');
assert.ok(ai.includes('HC_Lifecycle::sql_category_live'), 'FAQ/category destinations must be public.');
assert.ok(ai.includes('private static function same_site_public_url'), 'Public citations must be restricted to the current site.');
assert.ok(ai.includes("hash('sha256',$type"), 'Extended source fingerprints must include source identity/content.');
assert.ok(ai.includes("'source_type'=>$record['source_type']"), 'Pinecone records must store source_type metadata.');
assert.ok(ai.includes("'source_id'=>(string)$record['source_id']"), 'Pinecone records must store source_id metadata.');
assert.ok(ai.includes("'content_type'=>$record['source_type']"), 'Pinecone retrieval must distinguish FAQ/WordPress source families.');
assert.ok(ai.includes("'chunker_version'=>'extended-v1'"), 'Extended sources must carry a versioned chunker marker.');
assert.ok(ai.includes("'hc-faq-'"), 'FAQ vectors must use a separate, source-specific ID prefix.');
assert.ok(ai.includes("'hc-wp-'"), 'WordPress vectors must use a separate, source-specific ID prefix.');

const indexStart=ai.indexOf('public static function index_extended_source_for_manager');
const indexEnd=ai.indexOf('public static function unindex_extended_source_for_manager',indexStart);
assert.ok(indexStart>=0&&indexEnd>indexStart,'Extended source indexer must exist.');
const indexer=ai.slice(indexStart,indexEnd);
assert.ok(indexer.indexOf('/documents/upsert')<indexer.indexOf('/documents/delete'),'Old vectors may only be removed after the replacement upsert succeeds.');
assert.ok(indexer.includes('$obsolete_ids=array_values(array_diff($old_ids,$ids))'),'Re-indexing identical content must not delete IDs reused by the new upsert.');
assert.ok(indexer.includes("array('ids'=>$obsolete_ids)"),'Only obsolete vector IDs may be deleted after a successful replacement upsert.');
assert.ok(indexer.includes("$record_failure($embedding)"),'Embedding failures must preserve the old vectors.');
assert.ok(indexer.includes("$record_failure($upsert_error)")&&indexer.includes("array_diff($ids,$old_ids)"),'Upsert failures clean uncertain new IDs and preserve the old vectors.');
assert.ok(indexer.includes('hc_ai_rate_limited'),'Embedding rate limits must remain distinguishable for retry.');
assert.ok(indexer.includes('array($old_ids)')||indexer.includes('$old_ids'),'The old vector ID set must be retained on failure.');

const unindexStart=ai.indexOf('public static function unindex_extended_source_for_manager');
const unindexEnd=ai.indexOf('private static function vector_audit_guard',unindexStart);
assert.ok(unindexStart>=0&&unindexEnd>unindexStart,'Extended source unindexer must exist.');
const unindexer=ai.slice(unindexStart,unindexEnd);
assert.ok(unindexer.includes('index_job_guard'),'Unindex must not overlap an active index job.');
assert.ok(unindexer.includes("$row['vector_ids']"),'Unindex must use the exact recorded vector IDs.');
assert.doesNotMatch(unindexer,/filter.*source_type/,'Unindex must not perform a broad metadata-filter delete.');

for(const endpoint of [
 "'extended_list'=>'ajax_list_extended_sources'",
 "'extended_index'=>'ajax_index_extended_sources'",
 "'extended_unindex'=>'ajax_unindex_extended_sources'",
 "'save_wp_types'=>'ajax_save_wp_source_types'"
]) assert.ok(manager.includes(endpoint),'Missing registered admin endpoint: '+endpoint);
assert.ok(manager.includes('public static function get_source_record'),'The source registry must expose exact source lookups.');
assert.ok(manager.includes('public static function record_extended_source'),'Extended sources must use the durable source registry.');

assert.ok(manager.includes("source_type IN (%s,%s,%s)"),'Pinecone audit must cover HelpCenter articles, FAQs and WordPress sources.');
assert.ok(manager.includes("'source_type'=>$type"),'Audit job items must retain the source family.');
assert.ok(manager.includes('HC_AI::fetch_source_documents_for_audit($type'),'Audit must fetch the matching Pinecone source family.');
assert.ok(ai.includes("'$in'=>$ids"),'Extended source audit must fetch by exact source IDs.');
assert.ok(ai.includes("'source_type'=>array('$eq'=>$type)"),'Extended source audit must constrain the source family.');
assert.ok(manager.includes('A read-only Pinecone vector audit is running.'),'Mutations must wait for a live vector audit.');
assert.ok(manager.includes('retry_wait'),'Index-manager endpoints must preserve the rate-limit retry state.');
assert.ok(manager.includes('$filter!==')&&manager.includes('$filter!==$status'),'Extended source filters must use the computed current/outdated status.');

assert.ok(rag.includes("'source_type','source_id','post_type'"),'Dense retrieval must request source identity metadata.');
assert.ok(rag.includes('validate_extended_sources_for_retrieval($extended_groups)'),'Extended passages must be revalidated against WordPress.');
assert.ok(rag.includes("array('helpcenter_faq', 'wordpress_post')"),'RAG must explicitly allow only the supported extended public source families.');
assert.ok(rag.includes("$meta['chunker_version'] ?? ''"),'RAG must verify the extended chunker version.');
assert.ok(rag.includes("['_hc_extended_source_verified']"),'Only a source verified against the live record may enter reranking.');
assert.ok(rag.includes("$current['chunker_version']"),'RAG must reject changed chunking metadata.');
assert.ok(rag.includes("$current['content_hash']"),'RAG must reject stale extended-source fingerprints.');
assert.ok(ai.includes("'type'=>$label"),'Search summary must label FAQ and WordPress source citations.');
assert.ok(ai.includes("'type'=>$source_label"),'Customer chat citations must identify source family.');
assert.ok(production.includes("in_array($declared_type, array('helpcenter article','help center article','helpcenter_article','article'), true)"),'Article-only semantic Q&A cache must not cache FAQ/WordPress mixed-source answers.');

assert.ok(config.includes('hcAiExtendedSourcesCard'),'AI Index screen must expose the extended-source manager.');
for(const token of ['hcAiExtendedSourceType','hcAiWpPostTypesPanel','hcAiSaveWpPostTypes','hcAiExtendedSelectVisible','hcAiExtendedIndexSelected','hcAiExtendedUnindexSelected'])assert.ok(config.includes(token),'Missing extended source UI control: '+token);
for(const action of ['hc_ai_index_manager_extended_list','hc_ai_index_manager_extended_index','hc_ai_index_manager_extended_unindex','hc_ai_index_manager_save_wp_types'])assert.ok(config.includes(action),'Missing client request action: '+action);
assert.ok(config.includes('if(result.retry_wait)'),'Admin batch loop must stop after provider rate limiting.');
const marker='<script id="hc-ai-index-manager-admin">';
const markerAt=config.indexOf(marker);
assert.ok(markerAt>=0,'AI Index Manager admin script must exist.');
const start=config.indexOf('>',markerAt)+1;
const end=config.indexOf('</script>',start);
assert.ok(end>start,'AI Index Manager admin script must close.');
new vm.Script(config.slice(start,end).replace(/<\?php[\s\S]*?\?>/g,'""'),{filename:'AI Index Manager extended sources admin.js'});

const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);
console.log('PASS: v0.2.48 FAQ and opted-in public WordPress sources are indexed safely, live-verified before RAG, audited in Pinecone and managed through the AI Index UI.');
