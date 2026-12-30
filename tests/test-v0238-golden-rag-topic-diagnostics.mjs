import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const header = (plugin.match(/^\s*\*\s*Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);

assert.match(rag, /_hc_initial_article_ids/);
const initialCaptureStart = rag.indexOf("$first['_hc_initial_article_ids'] = array();");
const initialCaptureEnd = rag.indexOf("$first['retrieval_diagnostics']", initialCaptureStart);
assert.ok(initialCaptureStart >= 0 && initialCaptureEnd > initialCaptureStart, 'initial-pass article capture is bounded');
const initialCapture = rag.slice(initialCaptureStart, initialCaptureEnd);
assert.ok(initialCapture.includes("if ((float) ($initial_hit['_hc_rerank_score'] ?? 0) < self::confidence_threshold()) continue;"),
  'below-threshold candidates are not misreported as usable first-pass hits');
assert.match(rag, /'initial_rank' => \$initial_rank/);
assert.match(rag, /initial_rank === 0/);
assert.ok(rag.includes('$crag_retried = $pass >= 2 && $rewrites > 0;'), 'skipped retry passes are not counted as executed CRAG rewrites');
assert.match(rag, /'crag_recovered_count'/);
assert.match(rag, /'crag_persisted_miss_count'/);
assert.match(rag, /public static function calculate_benchmark_segments\(/);
assert.match(rag, /'article_gaps' => \$segments\['article_gaps'\]/);
assert.match(rag, /Optional topic must be 48 characters or fewer/);
assert.match(rag, /'topic' => \$topic/);

const helperStart = rag.indexOf('public static function calculate_benchmark_segments(');
const benchmarkStart = rag.indexOf('public static function golden_benchmark()', helperStart);
assert.ok(helperStart >= 0 && benchmarkStart > helperStart, 'pure topic/article grouping helper exists');
const helper = rag.slice(helperStart, benchmarkStart);
assert.match(helper, /mb_strtolower/);
assert.match(helper, /hit_rate/);
assert.match(helper, /crag_recovered/);
assert.match(helper, /Weakest|weakest/i);

const uiStart = settings.indexOf('<div class="hc-ai-golden-benchmark"');
const uiEnd = settings.indexOf('      <p class="hc-field-guide">', uiStart);
assert.ok(uiStart >= 0 && uiEnd > uiStart, 'Golden Dataset panel remains in AI Platform');
const ui = settings.slice(uiStart, uiEnd);
assert.match(ui, /"topic":"Account access"/);
assert.match(settings, /optional topic label/);

const jsStart = settings.indexOf("var goldenButton=document.getElementById('hcAiRunGoldenDataset')");
const jsEnd = settings.indexOf('var keywordIndexStatus', jsStart);
assert.ok(jsStart >= 0 && jsEnd > jsStart, 'Golden Dataset UI handler remains bounded');
const handler = settings.slice(jsStart, jsEnd);
new vm.Script(handler, { filename: 'Golden Dataset segmented benchmark handler' });
for (const term of ['d.topics','d.article_gaps','crag_recovered_count','initial_rank','Recovered by CRAG rewrite','Weakest expected articles']) {
  assert.ok(handler.includes(term), 'benchmark UI renders ' + term);
}
assert.match(handler, /escapeHtml\(t\.topic/);
assert.match(handler, /escapeHtml\(a\.article/);

console.log('PASS: v0.2.38 Golden Dataset groups verified cases by topic and expected article and distinguishes exact CRAG recoveries.');
