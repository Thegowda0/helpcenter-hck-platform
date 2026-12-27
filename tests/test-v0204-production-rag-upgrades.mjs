import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const production = read('helpcenter-hck-platform/helpcenter/class-hc-production-upgrades.php');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const seo = read('helpcenter-hck-platform/helpcenter/class-hc-seo.php');
const rewrite = read('helpcenter-hck-platform/helpcenter/class-hc-rewrite.php');
const bootstrap = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const ops = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');
const widget = read('helpcenter-hck-platform/helpcenter/assets/js/hc-ai-widget-v202-check.js');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const platform = read('helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php');

assert.match(production, /const CACHE_NAMESPACE = 'qa_cache'/);
assert.match(production, /const CACHE_THRESHOLD = 0\.94/);
assert.match(production, /cached_vector_search\(self::CACHE_NAMESPACE/);
assert.match(production, /source_hashes_json/);
assert.match(production, /shipment\|delivery\|tracking\|invoice\|billing\|payment\|subscription\|ticket\|case\|refund\|return/);
assert.match(production, /live_article_rows\(\$ids\)/);
assert.match(production, /hc_ai_article_changed/);
assert.match(production, /add_action\('save_post'/);
assert.match(production, /documents\/delete/);
assert.match(production, /MAX_CONTRADICTION_CHECKS = 250/);
assert.match(production, /hc_kb_health_contradiction_period/);
assert.match(production, /current_time\('Y-m'\)/);
console.log('PASS: semantic cache namespace, similarity gate, article fingerprints, expiry and invalidation');

assert.match(production, /array_slice\(\(array\) \$history, -3\)/);
assert.match(production, /standalone_query/);
assert.match(production, /true, 0/);
assert.match(ai, /array_slice\(\(array\)\$prior,-3\)/);
assert.match(ai, /contextualize_query\(\$q,\$retrieval_history\)/);
assert.match(ai, /lookup_semantic_cache\(\$retrieval_query,\$v\)/);
assert.match(ai, /save_semantic_cache\(\$retrieval_query,\$v,\$answer,\$visible_sources\)/);
console.log('PASS: contextual retrieval uses the last three saved messages and checks the semantic cache before CRAG');

assert.match(production, /hc_kb_health_monthly/);
assert.match(production, /hc_kb_health_batch/);
assert.match(production, /broken_internal_link/);
assert.match(production, /stale_negative_feedback/);
assert.match(production, /possible_contradiction/);
assert.match(production, /180 \* DAY_IN_SECONDS/);
assert.match(production, /render_kb_health_panel/);
assert.match(ops, /data-ops-tab="kb-health"/);
assert.match(ops, /data-ops-panel="kb-health"/);
assert.match(production, /current_user_can\('manage_options'\)/);
console.log('PASS: monthly KB Health checks are batched, capped and shown in administrator Operations');

assert.match(production, /build_handoff_summary/);
assert.match(production, /handoff_for_session/);
assert.match(rag, /handoff_available/);
assert.match(ai, /handoff_summary/);
assert.match(widget, /offerHumanHandoff/);
assert.match(widget, /issueField\.value=preparedSummary/);
assert.match(widget, /showEscalationForm\(r\.data\.handoff_summary/);
assert.match(widget, /post\('hc_ai_escalate'/);
console.log('PASS: low-confidence and negative-feedback handoff uses editable summary and explicit form submission');

// Manual training entries are intentionally URL-less; the RAG filter must not
// discard them before the main chat pipeline can apply its manual-knowledge rules.
const boundedQueryOnceStart = rag.indexOf('private static function query_once($query, $vector, $deadline = 0, $retain_benchmark_diagnostics = false)');
const boundedQueryOnceEnd = rag.indexOf('private static function rewrite_queries(', boundedQueryOnceStart);
assert.ok(boundedQueryOnceStart >= 0 && boundedQueryOnceEnd > boundedQueryOnceStart,
  'Pinecone candidate validation is present and bounded');
const boundedQueryOnce = rag.slice(boundedQueryOnceStart, boundedQueryOnceEnd);
assert.match(boundedQueryOnce, /\$is_manual\s*=\s*\(\$meta\['content_type'\]\s*\?\?\s*'article'\)\s*===\s*'manual'/);
assert.match(boundedQueryOnce, /if\s*\(\$is_manual\)\s*\{[\s\S]*?training_id[\s\S]*?hc-manual-/,
  'manual knowledge is admitted only when it carries a valid admin training ID');
assert.match(boundedQueryOnce, /else\s*\{[\s\S]*?empty\(\$meta\['url'\]\)[\s\S]*?wp_http_validate_url/,
  'non-manual article candidates still require a validated public URL');
assert.ok(boundedQueryOnce.indexOf('$is_manual =') < boundedQueryOnce.indexOf('$compatible[] = $hit'),
  'manual/article source validation runs before candidates reach the reranker');

const manualTrainStart = ai.indexOf('function train_text()');
const manualTrainEnd = ai.indexOf('private static function normalize_approved_source_url(', manualTrainStart);
assert.ok(manualTrainStart >= 0 && manualTrainEnd > manualTrainStart,
  'administrator manual-training upsert path is present and bounded');
const manualTrain = ai.slice(manualTrainStart, manualTrainEnd);
assert.match(manualTrain, /\$id='hc-manual-'\.wp_generate_password\(16,false,false\)/);
assert.match(manualTrain, /'text'=>mb_substr\(\$chunk,0,4000\)/);
assert.match(manualTrain, /'content_type'=>'manual'/);
assert.match(manualTrain, /'training_id'=>\$id/);
assert.match(manualTrain, /'source_label'=>\$source/);
assert.doesNotMatch(manualTrain, /'url'\s*=>/,
  'manual training does not fabricate an article URL');
assert.match(ai, /Manual knowledge passages may not have public URLs[\s\S]*?without inventing a link or citation/,
  'the chat prompt requires article citations but forbids invented URLs for manual-only evidence');
console.log('PASS: URL-less administrator manual knowledge reaches the RAG reranker without weakening article URL validation.');

// Citation URLs must be derived from the current live article row, not trusted
// from Pinecone metadata. Stale or missing fingerprints are rejected.
const liveHitsStart = rag.indexOf('private static function live_article_hits($hits, &$filter_diagnostics = null)');
const liveHitsEnd = rag.indexOf('private static function query_once(', liveHitsStart);
assert.ok(liveHitsStart >= 0 && liveHitsEnd > liveHitsStart,
  'live article provenance validation is present and bounded');
const liveHits = rag.slice(liveHitsStart, liveHitsEnd);
assert.match(liveHits, /'hash'\s*=>\s*hash\('sha256'/);
assert.match(liveHits, /'url'\s*=>\s*home_url\('\/helpcenter\/article\/'\s*\.\s*rawurlencode\(\(string\)\s*\$row->slug\)/,
  'article citation URL is reconstructed from the current published slug');
assert.match(liveHits, /if \(\$stored_hash === '' \|\| !hash_equals\(\$current_articles\[\$article_id\]\['hash'\],\s*\$stored_hash\)\) \{/,
  'article chunks without an exact live content fingerprint are rejected by the shared integrity guard');
assert.match(liveHits, /missing_content_fingerprint_ids/);
assert.match(liveHits, /stale_content_fingerprint_ids/);
assert.match(liveHits, /\$fields\['title'\]\s*=\s*\$current_articles\[\$article_id\]\['title'\]/);
assert.match(liveHits, /\$fields\['slug'\]\s*=\s*\$current_articles\[\$article_id\]\['slug'\]/);
assert.match(liveHits, /\$fields\['url'\]\s*=\s*\$current_articles\[\$article_id\]\['url'\]/,
  'stored Pinecone title, slug and URL are replaced with the checked live article values');
assert.match(boundedQueryOnce, /!absint\(\$meta\['article_id'\]\s*\?\?\s*0\)/,
  'non-manual article candidates without a live article ID are rejected');
console.log('PASS: every article citation is bound to a live article ID, matching content hash and current canonical URL.');

// Customer transcript source metadata is same-site only, even for old persisted
// rows; model-generated URLs are also constrained to exact verified sources.
assert.match(platform, /public static function is_public_article_source_url\(\$url\)/);
const sourceUrlGuardStart = platform.indexOf('public static function is_public_article_source_url(');
const sourceUrlGuardEnd = platform.indexOf('public static function client_history(', sourceUrlGuardStart);
const sourceUrlGuard = platform.slice(sourceUrlGuardStart, sourceUrlGuardEnd);
assert.match(sourceUrlGuard, /wp_http_validate_url/);
assert.match(sourceUrlGuard, /home_url\('\/helpcenter\/article\/'\)/);
assert.match(sourceUrlGuard, /\$home\['host'\].*\$source\['host'\]/);
assert.match(sourceUrlGuard, /\$home\['scheme'\].*\$source\['scheme'\]/);
assert.match(sourceUrlGuard, /\$home\['port'\].*\$source\['port'\]/);
assert.match(sourceUrlGuard, /strpos\(\$path,\s*\$prefix\)\s*===\s*0/);
const clientHistoryStart = platform.indexOf('public static function client_history(');
const saveMessageStart = platform.indexOf('public static function save_message(', clientHistoryStart);
const clientHistory = platform.slice(clientHistoryStart, saveMessageStart);
assert.match(clientHistory, /self::is_public_knowledge_source_url\(\$source\['url'\]\)/);
assert.match(clientHistory, /sanitize_text_field\(\(string\)\s*\$source\['title'\]\)/);
assert.match(clientHistory, /array_slice\(\$decoded,\s*0,\s*8\)/);
const saveMessage = platform.slice(saveMessageStart);
assert.match(saveMessage, /\$safe_sources\s*=\s*array\(\)/);
assert.match(saveMessage, /self::is_public_knowledge_source_url\(\$source\['url'\]\)/);
assert.match(saveMessage, /'sources'\s*=>\s*\$safe_sources\s*\?\s*wp_json_encode\(\$safe_sources\)\s*:\s*null/);

const answerFilterStart = ai.indexOf('private static function filter_answer_citations(');
const answerFilterEnd = ai.indexOf('private static function chat_failure(', answerFilterStart);
assert.ok(answerFilterStart >= 0 && answerFilterEnd > answerFilterStart,
  'final answer citation sanitizer is present and bounded');
const answerFilter = ai.slice(answerFilterStart, answerFilterEnd);
assert.match(answerFilter, /HC_AI_Platform::is_public_knowledge_source_url/);
assert.match(answerFilter, /return isset\(\$allowed\[\$url\]\)\?\$match\[0\]:\$match\[1\]/);
assert.match(answerFilter, /return isset\(\$allowed\[\$key\]\)\?\$raw:\$suffix/);
assert.ok(ai.indexOf('$answer=self::filter_answer_citations($answer,$visible_sources);') <
  ai.indexOf('$has_valid_source_link=false'),
  'unsupported model URLs are removed before source fallback and response persistence');
console.log('PASS: customer history and generated answers expose only exact same-site HelpCenter article citations.');

// AI/RAG service failures are saved assistant transcript rows, not dead-end
// text. They must carry a reusable handoff summary into customer history.
const failureStart = ai.indexOf('private static function chat_failure(');
const failureEnd = ai.indexOf('public static function chat()', failureStart);
assert.ok(failureStart >= 0 && failureEnd > failureStart,
  'server-side AI failure fallback is present and bounded');
const failureHandler = ai.slice(failureStart, failureEnd);
assert.match(failureHandler, /\$question=''/);
assert.match(failureHandler, /sanitize_textarea_field\(\(string\)\$question\)/);
assert.match(failureHandler, /'handoff_available'=>true/);
assert.match(failureHandler, /'handoff_summary'=>\$handoff_summary/);
assert.match(failureHandler, /'failure_type'=>'ai_service_unavailable'/);
assert.match(failureHandler, /Customer question:/);
assert.equal((ai.match(/self::chat_failure\(\$conversation_id,\$session_hash,\$user_message_id,[^;]+,\$q\);/g)||[]).length, 3,
  'missing RAG, exhausted retrieval and model errors preserve the original customer question');

const widgetAddStart = widget.indexOf('function add(text,who,sources');
const widgetAddEnd = widget.indexOf('function showBotToast(', widgetAddStart);
assert.ok(widgetAddStart >= 0 && widgetAddEnd > widgetAddStart,
  'shared customer message renderer is present and bounded');
const widgetAdd = widget.slice(widgetAddStart, widgetAddEnd);
assert.match(widgetAdd, /couldn.t complete that answer right now/);
assert.match(widgetAdd, /assistant did not finish its reply/);
assert.match(widgetAdd, /offerHumanHandoff\([\s\S]*?el\)/,
  'live and restored failure bubbles automatically receive a human-support CTA');
const recoverStart = widget.indexOf('function recoverAiSend(');
const recoverEnd = widget.indexOf('function sendQuestion(', recoverStart);
const recover = widget.slice(recoverStart, recoverEnd);
assert.match(recover, /assistant did not finish its reply/);
assert.match(widget, /function showEscalationFormReady\([\s\S]*?issueField\.value=preparedSummary\.slice\(0,4500\)/,
  'the handoff action opens the editable form with its prepared summary');
console.log('PASS: AI service failures and exhausted recovery responses offer human support with the original customer question.');





assert.match(rewrite, /hc_markdown=1/);
assert.match(rewrite, /hc_markdown/);
assert.match(seo, /serve_markdown_if_requested/);
assert.ok(production.includes('text\\/markdown'), 'Accept header parser recognizes text/markdown');
assert.match(production, /Content-Type: text\/markdown/);
assert.match(production, /canonical_url/);
assert.match(production, /last_updated/);
assert.match(bootstrap, /class-hc-production-upgrades\.php/);
assert.match(bootstrap, /HC_Production_Upgrades::register\(\)/);
console.log('PASS: Markdown Accept negotiation and .md route emit YAML frontmatter from native HelpCenter articles');


const visitorChatStart = ai.indexOf('public static function chat(){');
const visitorChatEnd = ai.indexOf('public static function search_summary()', visitorChatStart);
assert.ok(visitorChatStart >= 0 && visitorChatEnd > visitorChatStart, 'visitor chat handler exists');
const visitorChat = ai.slice(visitorChatStart, visitorChatEnd);
assert.match(visitorChat, /\$rag_deadline = microtime\(true\) \+ 95\.0/);
assert.match(visitorChat, /retrieve_with_crag\(\$retrieval_query,\$v,\$rag_deadline\)/);
assert.doesNotMatch(visitorChat, /if\(is_wp_error\(\$v\)\) self::chat_failure/,
  'an initial embedding error enters CRAG instead of immediately ending the request');
assert.match(visitorChat, /class_exists\('HC_Production_Upgrades'\)&&!is_wp_error\(\$v\)/,
  'semantic-cache lookup is attempted only with a usable query embedding');

const ragStart = rag.indexOf('public static function retrieve_with_crag(');
const ragEnd = rag.indexOf('public static function golden_benchmark(', ragStart);
assert.ok(ragStart >= 0 && ragEnd > ragStart, 'CRAG retrieval function exists');
const ragHandler = rag.slice(ragStart, ragEnd);
assert.match(ragHandler, /\$deadline - microtime\(true\)/);
assert.match(ragHandler, /crag_skipped_deadline/);
assert.match(ragHandler, /< 40/);
assert.match(ragHandler, /< 32/);
assert.match(ai, /'timeout'=>8,'_hc_attempts'=>1/);
assert.match(ai, /'timeout'=>7,'_hc_attempts'=>2/);
const visitorDeadlineQueryOnceStart = rag.indexOf('private static function query_once(');
const visitorDeadlineQueryOnceEnd = rag.indexOf('private static function rewrite_queries(', visitorDeadlineQueryOnceStart);
const visitorDeadlineQueryOnce = rag.slice(visitorDeadlineQueryOnceStart, visitorDeadlineQueryOnceEnd);
assert.match(visitorDeadlineQueryOnce, /'timeout' => \$deadline > 0 \? 8 : 35/);
assert.match(visitorDeadlineQueryOnce, /'_hc_attempts' => \$deadline > 0 \? 1 : 4/);
const boundedRewriteStart = rag.indexOf('private static function rewrite_queries(');
const boundedRewriteEnd = rag.indexOf('public static function retrieve_with_crag(', boundedRewriteStart);
const boundedRewriteHandler = rag.slice(boundedRewriteStart, boundedRewriteEnd);
assert.match(boundedRewriteHandler, /'timeout' => 8/);
assert.match(boundedRewriteHandler, /'_hc_attempts' => 1/);
console.log('PASS: visitor CRAG requests have an end-to-end deadline and bounded reranker/rewrite timeouts; admin retry defaults remain intact');

const handoffStart = widget.indexOf('function showEscalationForm(prefillSummary)');
const handoffEnd = widget.indexOf('function showEscalationFormReady(', handoffStart);
assert.ok(handoffStart >= 0 && handoffEnd > handoffStart, 'handoff check function exists');
const handoffCheck = widget.slice(handoffStart, handoffEnd);
assert.match(handoffCheck, /requestSession/);
assert.match(handoffCheck, /requestGeneration/);
assert.match(handoffCheck, /hcEscalationCheck/);
assert.match(handoffCheck, /!supportMode/);
assert.match(widget, /showEscalationFormReady\(prefillSummary,expectedSession,expectedGeneration\)/);
assert.match(widget, /if\(msgs\.querySelector\('\.hc-ai-support-handoff'\)\)return/);
assert.match(ai, /#hc-ai-root #hc-ai-messages \.hc-ai-sources a\{[^}]*word-break:break-word!important/s);
assert.match(ai, /overflow-wrap:anywhere!important/);
console.log('PASS: handoff checks are session/generation scoped and mobile citation links wrap safely');

new vm.Script(widget, { filename: 'HelpCenter customer widget JavaScript' });
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
const versionParts = (value) => {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses a three-part numeric version');
  return match.slice(1).map(Number);
};
const currentVersion = versionParts(header);
assert.ok(currentVersion[0] > 0 || currentVersion[1] > 2 || (currentVersion[1] === 2 && currentVersion[2] >= 26),
  'plugin version is at least v0.2.26');
assert.equal(runtime, header);
console.log('PASS: customer widget JavaScript parses and plugin/runtime versions align at v0.2.26 or newer');
console.log('All v0.2.26+ production upgrade regression checks passed.');
