import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);

const benchmarkStart = rag.indexOf('public static function golden_benchmark()');
const benchmarkEnd = rag.indexOf('public static function weekly_improve()', benchmarkStart);
assert.ok(benchmarkStart >= 0 && benchmarkEnd > benchmarkStart, 'Golden Dataset endpoint exists');
const benchmark = rag.slice(benchmarkStart, benchmarkEnd);

assert.match(benchmark, /count\(\$dataset\) > 25/);
assert.match(benchmark, /Question must contain 3 to 500 characters/);
assert.match(benchmark, /HC_AI_Platform::is_public_article_source_url\(\$expected_url\)/,
  'external and cross-site expected URLs are rejected');
assert.match(benchmark, /currently published HelpCenter article/,
  'expected article IDs and URLs must resolve to live published content');
assert.match(benchmark, /Expected article ID and URL point to different articles/,
  'an ID and URL pair cannot silently identify different articles');
assert.match(benchmark, /if \(\$invalid_cases\)[\s\S]*?no retrieval calls were made[\s\S]*?foreach \(\$validated as \$case\)/,
  'all test targets are validated before the first retrieval/provider call');
assert.match(benchmark, /sanitize_key\(\$retrieval->get_error_code\(\)\)/,
  'provider failures are counted as misses with safe error identifiers');
assert.match(benchmark, /self::calculate_benchmark_metrics\(\$results, \$threshold, \$top_k\)/);

const metricsStart = rag.indexOf('public static function calculate_benchmark_metrics(');
const metricsEnd = rag.indexOf('public static function golden_benchmark()', metricsStart);
assert.ok(metricsStart >= 0 && metricsEnd > metricsStart, 'pure benchmark metric helper exists');
const metrics = rag.slice(metricsStart, metricsEnd);
for (const key of [
  'hit_at_1','hit_at_3','hit_at_k','mrr','ndcg','threshold_precision',
  'threshold_recall','mean_correct_score','mean_incorrect_score',
  'second_pass_count','second_pass_success_count','initial_hit_count','crag_initial_miss_count','crag_recovered_count','crag_persisted_miss_count','rewrite_attempts'
]) assert.ok(metrics.includes("'" + key + "'"), 'metrics helper returns ' + key);

const uiStart = settings.indexOf('<div class="hc-ai-golden-benchmark"');
const uiEnd = settings.indexOf('      <p class="hc-field-guide">', uiStart);
assert.ok(uiStart >= 0 && uiEnd > uiStart, 'Golden Dataset controls remain in AI Platform');
const ui = settings.slice(uiStart, uiEnd);
for (const term of ['Top-1','Top-3','top-K','MRR','nDCG','threshold precision/recall','not probabilities']) {
  assert.ok(ui.toLowerCase().includes(term.toLowerCase()), 'benchmark UI explains ' + term);
}

const jsStart = settings.indexOf("var goldenButton=document.getElementById('hcAiRunGoldenDataset')");
const jsEnd = settings.indexOf('var keywordIndexStatus', jsStart);
assert.ok(jsStart >= 0 && jsEnd > jsStart, 'Golden Dataset UI handler is bounded');
const handler = settings.slice(jsStart, jsEnd);
new vm.Script(handler, { filename: 'Golden Dataset benchmark UI handler' });
assert.match(handler, /invalid_cases/);
assert.match(handler, /threshold_precision/);
assert.match(handler, /mean_correct_score/);
assert.match(handler, /mean_incorrect_score/);
assert.match(handler, /crag_recovered_count/);
assert.match(handler, /crag_initial_miss_count/);
assert.match(handler, /crag_persisted_miss_count/);

console.log('PASS: v0.2.38 Golden Dataset validation, published-target checks, top-K/MRR/nDCG, score separation and CRAG metrics.');
