import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const header = (plugin.match(/^\s*\*\s*Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);

assert.match(rag, /wp_ajax_hc_ai_rag_feedback_calibration/);
assert.ok(rag.includes('KEY created_at_lookup (created_at)'), 'RAG log time window has a dedicated index');
assert.ok(rag.includes("update_option('hc_rag_logs_db_version', '1.0.3', false)"), 'the index is installed through a versioned non-destructive schema update');
const helperStart = rag.indexOf('public static function calculate_feedback_calibration(');
const endpointStart = rag.indexOf('public static function feedback_calibration()', helperStart);
const weeklyStart = rag.indexOf('public static function weekly_improve()', endpointStart);
assert.ok(helperStart >= 0 && endpointStart > helperStart && weeklyStart > endpointStart,
  'pure aggregate helper and administrator endpoint are present');
const helper = rag.slice(helperStart, endpointStart);
const endpoint = rag.slice(endpointStart, weeklyStart);

for (const key of ['under_020','020_034','035_049','050_069','070_plus']) {
  assert.ok(helper.includes("'" + key + "'"), 'report defines score band ' + key);
}
assert.match(helper, /\$count >= 5/);
assert.match(helper, /\$rated_count >= 5/);
assert.match(helper, /sample_suppressed/);
assert.match(helper, /feedback_suppressed/);
assert.match(helper, /Complementary suppression/);
assert.match(helper, /count\(\$hidden_query_bands\) === 1/);
assert.match(helper, /count\(\$hidden_feedback_bands\) === 1/);
assert.match(endpoint, /current_user_can\('manage_options'\)/, 'report requires administrator capability');
assert.match(endpoint, /check_ajax_referer\('hc_nonce', 'nonce', false\)/, 'report requires the existing admin nonce');
assert.match(endpoint, /in_array\(\$days, array\(7, 30, 90\), true\)/, 'report period is allow-listed');
assert.match(endpoint, /GROUP BY score_band/);
assert.match(endpoint, /AVG\(top_score\)/);
assert.doesNotMatch(endpoint, /SELECT\s+query\s*,/i, 'raw customer questions are never selected');
assert.doesNotMatch(endpoint, /session_hash|feedback_token|matched_post_ids/i,
  'session identifiers, feedback tokens and article IDs are never selected or returned');

const uiStart = settings.indexOf('<div class="hc-ai-feedback-calibration"');
const uiEnd = settings.indexOf('<div class="hc-ai-golden-benchmark"', uiStart);
assert.ok(uiStart >= 0 && uiEnd > uiStart, 'live feedback panel appears beside the Golden Dataset controls');
const ui = settings.slice(uiStart, uiEnd);
for (const term of ['Aggregate-only','Small samples are hidden','not verified relevance labels','7 days','30 days','90 days']) {
  assert.ok(ui.toLowerCase().includes(term.toLowerCase()), 'panel explains ' + term);
}

const jsStart = settings.indexOf("var feedbackCalibrationButton=document.getElementById('hcAiRefreshFeedbackCalibration')");
const jsEnd = settings.indexOf("var goldenButton=document.getElementById('hcAiRunGoldenDataset')", jsStart);
assert.ok(jsStart >= 0 && jsEnd > jsStart, 'feedback refresh handler is bounded before Golden Dataset handler');
const handler = settings.slice(jsStart, jsEnd);
new vm.Script(handler, { filename: 'RAG feedback calibration UI handler' });
assert.match(handler, /hc_ai_rag_feedback_calibration/);
assert.match(handler, /feedback_count/);
assert.match(handler, /negative_share/);
assert.match(handler, /mean raw score/i);
assert.match(handler, /Fewer than five/);
assert.match(handler, /notify\(/);

console.log('PASS: v0.2.37 RAG feedback report is admin-only, aggregate-only, sample-suppressed and wired into AI Operations.');
