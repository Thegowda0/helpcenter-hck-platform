import assert from 'node:assert/strict';
import fs from 'node:fs';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const plugin=read(root+'helpcenter-hck-platform.php');

const syncStart=ai.indexOf('public static function sync_article($article_id)');
const syncEnd=ai.indexOf('public static function list_models()',syncStart);
assert.ok(syncStart>=0&&syncEnd>syncStart,'Automatic article synchronisation exists.');
const sync=ai.slice(syncStart,syncEnd);
const pending=sync.indexOf("set_article_registry_state($id,'unindex_pending'");
const deletion=sync.indexOf("self::pinecone('/namespaces/'.$ns.'/documents/delete'");
const cleared=sync.indexOf("set_article_registry_state($id,'not_indexed'");
assert.ok(sync.includes("HC_AI_Index_Manager::get_source_record('helpcenter_article',(string)$id)"),
  'Deleted and unpublished articles reconcile from the durable source registry.');
assert.ok(sync.includes("$entry['vector_ids']=$registry['vector_ids']"),
  'Exact vector IDs are recovered from the registry when the compatibility manifest is missing.');
assert.ok(pending>=0&&pending<deletion,
  'A deleted article is marked unindex-pending in the registry before Pinecone is mutated.');
assert.ok(cleared>deletion,
  'The registry is cleared only after Pinecone accepts source-scoped deletion.');
assert.ok(sync.includes("unset($manifest[(string)$id])"),
  'Successful cleanup also removes the deleted article from the compatibility manifest.');
assert.ok(manager.includes("array('indexed','failed','retry_wait','not_indexed','unindex_pending')"),
  'The durable source registry preserves unindex_pending instead of weakening it to failed.');
assert.ok(!sync.includes('$previous_entry=$old_entry'),
  'Automatic deletion does not reference an undefined legacy variable.');

const articleStart=ai.indexOf('private static function index_one_article($a)');
const articleEnd=ai.indexOf('public static function unindex_article()',articleStart);
assert.ok(articleStart>=0&&articleEnd>articleStart,'Native article indexer exists.');
const article=ai.slice(articleStart,articleEnd);
assert.ok(article.includes("array_diff($vector_ids,$previous_ids)"),
  'Native partial-upsert recovery excludes IDs already owned by the last complete version.');
assert.ok(article.includes("array('ids'=>$uncertain_ids)"),
  'Native partial-upsert recovery deletes only newly introduced candidate IDs.');
assert.ok(article.includes("$failure_status='unindex_pending'"),
  'Native indexing hides a source when cleanup of uncertain replacement vectors cannot be confirmed.');
assert.ok(article.includes("array_merge($previous_ids,$uncertain_ids)"),
  'Native pending cleanup persists every possible vector ID for a later repair.');

const extendedStart=ai.indexOf('public static function index_extended_source_for_manager($source_type,$source_id)');
const extendedEnd=ai.indexOf('/** Remove only vectors recorded for the selected public source. */',extendedStart);
assert.ok(extendedStart>=0&&extendedEnd>extendedStart,'FAQ/WordPress source indexer exists.');
const extended=ai.slice(extendedStart,extendedEnd);
assert.ok(extended.includes('array_diff($ids,$old_ids)'),
  'FAQ/WordPress partial-upsert recovery protects IDs reused by the previous complete version.');
assert.ok(extended.includes("array('ids'=>$uncertain_ids)"),
  'FAQ/WordPress partial-upsert recovery removes only newly introduced candidate IDs.');
assert.ok(extended.includes("record_extended_source($record,'unindex_pending'"),
  'FAQ/WordPress source remains excluded from retrieval when partial cleanup cannot be confirmed.');
assert.ok(extended.includes("hc_ai_extended_partial_cleanup_pending"),
  'The extended indexer reports the precise partial-cleanup recovery condition.');

const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);
console.log('PASS: v0.2.53 deleted-source registry reconciliation and safe partial-upsert cleanup for article, FAQ and WordPress vectors.');
