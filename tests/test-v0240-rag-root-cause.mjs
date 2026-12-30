import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);

assert.match(rag, /live_article_hits\(\$hits, &\$filter_diagnostics = null\)/);
assert.match(rag, /stale_content_fingerprint_ids/);
assert.match(rag, /missing_content_fingerprint_ids/);
assert.match(rag, /query_once\(\$query, \$vector, \$deadline = 0, \$retain_benchmark_diagnostics = false\)/);
assert.match(rag, /\$diagnostics\['dense_article_ids'\] = self::article_ids_from_hits\(\$raw_dense_hits\)/);
assert.match(rag, /\$diagnostics\['compatible_article_ids'\] = self::article_ids_from_hits\(\$compatible\)/);
assert.match(rag, /'reranked_article_scores'/);
assert.match(rag, /if \(\$retain_benchmark_diagnostics\) \{\s*\$context_limit = max\(1, count\(\$compatible\)\);/);
assert.match(rag, /'top_n' => \$context_limit/);
assert.match(rag, /retrieve_with_crag\(\$case\['question'\], null, 0, true\)/);
assert.match(rag, /array_slice\(array_values\(\(array\) \(\$retrieval\['hits'\] \?\? array\(\)\)\), 0, \$benchmark_top_k\)/);
assert.match(rag, /public static function classify_benchmark_root_cause/);
assert.match(rag, /public static function summarize_benchmark_root_causes/);
for (const code of ['confidence_gate','context_top_k','stale_vector_fingerprint','legacy_vector_metadata','embedding_model_mismatch','reranker_failure','dense_retrieval_gap','keyword_retrieval_gap','candidate_recall_gap','source_unavailable','embedding_unavailable','crag_recovered']) {
  assert.ok(rag.includes("'" + code + "'"), 'root cause classification includes ' + code);
}
assert.match(rag, /cannot prove whether the article is unindexed or its content is insufficient/);
assert.match(rag, /current_user_can\('manage_options'\)/);

const handlerStart = settings.indexOf("var goldenButton=document.getElementById('hcAiRunGoldenDataset')");
const handlerEnd = settings.indexOf('var keywordIndexStatus', handlerStart);
assert.ok(handlerStart >= 0 && handlerEnd > handlerStart, 'Golden Dataset handler remains bounded');
const handler = settings.slice(handlerStart, handlerEnd);
new vm.Script(handler, { filename: 'Golden Dataset root-cause diagnostics handler' });
for (const term of ['d.root_cause_summary','cause.explanation','cause.next_step','x.root_cause','root.next_step','does not prove the published article is missing or insufficient']) {
  assert.ok(handler.includes(term), 'UI renders ' + term);
}
assert.match(handler, /escapeHtml\(cause\.label/);
assert.match(handler, /escapeHtml\(root\.explanation/);

console.log('PASS: v0.2.48 retains benchmark-only RAG stage evidence, classifies expected-target misses and renders escaped aggregate/per-case guidance.');
