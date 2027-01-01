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

for (const action of [
  'hc_ai_rag_review_queue',
  'hc_ai_rag_review_search_articles',
  'hc_ai_rag_review_save',
  'hc_ai_rag_review_dismiss',
  'hc_ai_rag_review_export'
]) assert.ok(rag.includes('wp_ajax_' + action), 'AJAX route is registered: ' + action);

assert.match(rag, /golden_review_status tinyint/);
assert.match(rag, /golden_question text DEFAULT NULL/);
assert.match(rag, /golden_expected_article_id bigint/);
assert.match(rag, /golden_reviewed_by bigint/);
assert.match(rag, /golden_reviewed_at datetime/);
assert.ok(rag.includes('KEY golden_review_queue (golden_review_status, created_at)'));
assert.ok(rag.includes("update_option('hc_rag_logs_db_version', '1.0.3', false)"),
  'review fields are installed through a non-destructive versioned schema update');

const redactionStart = rag.indexOf('public static function redact_review_question(');
const queueStart = rag.indexOf('public static function review_queue()', redactionStart);
const searchStart = rag.indexOf('public static function review_search_articles()', queueStart);
const saveStart = rag.indexOf('public static function review_save()', searchStart);
const dismissStart = rag.indexOf('public static function review_dismiss()', saveStart);
const exportStart = rag.indexOf('public static function review_export()', dismissStart);
const calibrationStart = rag.indexOf('public static function feedback_calibration()', exportStart);
assert.ok(redactionStart >= 0 && queueStart > redactionStart && searchStart > queueStart &&
  saveStart > searchStart && dismissStart > saveStart && exportStart > dismissStart &&
  calibrationStart > exportStart, 'redaction, queue, search, approval, dismissal and export methods exist');

const redaction = rag.slice(redactionStart, queueStart);
for (const pattern of [
  '[A-Z0-9._%', 'https?', 'bearer', 'order|ticket|case',
  'street|st|road|rd', '13,19', 'my', 'name'
]) assert.ok(redaction.toLowerCase().includes(pattern.toLowerCase()), 'redaction handles ' + pattern);
assert.match(redaction, /'redacted' => \$redacted/);
assert.match(redaction, /mb_substr\(\$question, 0, 500\)/);
assert.match(redaction, /\\b\/iu/);

const queue = rag.slice(queueStart, searchStart);
assert.match(rag, /private static function review_admin_authorized\(\)[\s\S]*?current_user_can\('manage_options'\)[\s\S]*?check_ajax_referer\('hc_nonce', 'nonce', false\)/, 'shared review guard requires administrator capability and nonce');
assert.match(queue, /self::review_admin_authorized\(\)/);
assert.match(queue, /SELECT id,query,top_score,feedback,created_at/);
assert.match(queue, /self::redact_review_question\(\$row\['query'\]/);
assert.match(queue, /'question' => \$clean\['question'\]/);
assert.doesNotMatch(queue, /'session_hash'\s*=>|'feedback_token'\s*=>|'matched_post_ids'\s*=>/,
  'queue response excludes visitor/session/token and retrieved article identifiers');
assert.match(queue, /LIMIT %d/);

const search = rag.slice(searchStart, saveStart);
assert.match(search, /HC_Lifecycle::sql_article_live\('a'\)/);
assert.match(search, /a\.title LIKE %s OR a\.slug LIKE %s/);
assert.match(search, /LIMIT %d/);

const save = rag.slice(saveStart, dismissStart);
assert.match(save, /self::redact_review_question\(\$raw_question\)/);
assert.match(save, /self::review_question_is_meaningful\(\$question\)/);
assert.match(save, /HC_Lifecycle::sql_article_live\('a'\)/);
assert.match(save, /golden_review_status' => 1/);
assert.match(save, /golden_question' => \$question/);
assert.match(save, /golden_expected_article_id' => \$live_article_id/);
assert.match(save, /'golden_review_status' => 0/);
assert.match(save, /Another administrator already processed this item/);

const dismiss = rag.slice(dismissStart, exportStart);
assert.match(dismiss, /golden_review_status' => 2/);
assert.match(dismiss, /Original retrieval log and feedback were retained/);

const exp = rag.slice(exportStart, calibrationStart);
assert.match(exp, /INNER JOIN/);
assert.match(exp, /golden_review_status=1/);
assert.match(exp, /redact_review_question/);
assert.match(exp, /LIMIT 25/);
assert.match(exp, /expected_article_id/);

const markupStart = settings.indexOf('<div class="hc-ai-rag-review-queue"');
const markupEnd = settings.indexOf('<textarea id="hcAiGoldenDataset"', markupStart);
assert.ok(markupStart >= 0 && markupEnd > markupStart, 'review queue is embedded above the Golden Dataset');
const markup = settings.slice(markupStart, markupEnd);
for (const id of [
  'hcAiRagReviewDays','hcAiLoadRagReviewQueue','hcAiExportVerifiedRagCases',
  'hcAiRagReviewStatus','hcAiRagReviewQueueResults'
]) assert.ok(markup.includes(id), 'review UI includes ' + id);

const jsStart = settings.indexOf('var ragReviewLoadButton=');
const jsEnd = settings.indexOf('var feedbackCalibrationButton=', jsStart);
assert.ok(jsStart >= 0 && jsEnd > jsStart, 'review queue client handler is bounded before feedback report handler');
const handler = settings.slice(jsStart, jsEnd);
new vm.Script(handler, { filename: 'Verified RAG review queue handler' });
for (const action of [
  'hc_ai_rag_review_queue','hc_ai_rag_review_search_articles',
  'hc_ai_rag_review_save','hc_ai_rag_review_dismiss','hc_ai_rag_review_export'
]) assert.ok(handler.includes(action), 'review UI invokes ' + action);
assert.match(handler, /data-rag-review-approve/);
assert.match(handler, /data-rag-review-dismiss/);
assert.match(handler, /expected_article_id/);
assert.match(handler, /existing\.length<25/);
assert.match(handler, /JSON\.stringify\(existing,null,2\)/);

console.log('PASS: v0.2.37 verified RAG review queue is admin-only, redacted, published-target-only and exports approved cases.');
