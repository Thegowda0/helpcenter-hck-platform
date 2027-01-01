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

assert.match(rag, /retrieve_with_crag\(\$query, \$initial_vector = null, \$deadline = 0, \$retain_benchmark_candidates = false\)/);
assert.match(rag, /_hc_benchmark_ranked_candidates/);
assert.match(rag, /\$first\['_hc_benchmark_ranked_candidates'\] = array_values\(\$merged\)/);
assert.match(rag, /'candidate_scores' => \$candidate_scores/);
assert.match(rag, /if \(\$retain_benchmark_candidates\)/);
assert.match(rag, /public static function calculate_threshold_sweep\(\$results, \$current_threshold, \$top_k = 4/);
assert.match(rag, /\$score < \$threshold/);
assert.match(rag, /\$selected >= \$top_k/);
for (const key of ['gate_top_score','expected_score','expected_candidate_found','accepted_count','false_positive_count','coverage','precision','recall','f1','recommendation_available']) {
  assert.ok(rag.includes("'" + key + "'"), 'threshold sweep exposes ' + key);
}
assert.match(rag, /best_f1_exploratory/);
assert.match(rag, /minimum_recommendation_cases/);
assert.match(rag, /CRAG[\s\S]*not replayed separately at each threshold/);

const benchmarkStart = rag.indexOf('public static function golden_benchmark()');
const benchmarkEnd = rag.indexOf('public static function weekly_improve()', benchmarkStart);
const benchmark = rag.slice(benchmarkStart, benchmarkEnd);
assert.match(benchmark, /retrieve_with_crag\(\$case\['question'\], null, 0, true\)/);
assert.match(benchmark, /calculate_threshold_sweep\(\$results, \$threshold, \$top_k\)/);

const handlerStart = settings.indexOf("var goldenButton=document.getElementById('hcAiRunGoldenDataset')");
const handlerEnd = settings.indexOf('var keywordIndexStatus', handlerStart);
assert.ok(handlerStart >= 0 && handlerEnd > handlerStart, 'Golden Dataset handler remains bounded');
const handler = settings.slice(handlerStart, handlerEnd);
new vm.Script(handler, { filename: 'Golden Dataset threshold sweep handler' });
for (const term of ['d.threshold_sweep','recommendation','accepted_count','target_eligible_count','Production','expected_score','gate_top_score']) {
  assert.ok(handler.includes(term), 'UI renders threshold detail ' + term);
}
assert.match(handler, /Exploratory best-F1 candidate/);
assert.match(handler, /does not re-run retrieval or simulate a different CRAG retry trigger/);
assert.match(settings, /expected article score/);
assert.match(settings, /Current production threshold/);

console.log('PASS: v0.2.39 threshold sweep uses raw observed top-K scores, safe candidate capture, minimum-sample recommendation and explicit CRAG caveat.');
