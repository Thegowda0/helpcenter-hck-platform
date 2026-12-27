import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const lifecycle = read('helpcenter-hck-platform/helpcenter/class-hc-lifecycle.php');
const ajax = read('helpcenter-hck-platform/helpcenter/class-hc-ajax.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

function method(source, name) {
  const start = source.indexOf('function ' + name + '(');
  assert.notEqual(start, -1, name + ' exists');
  let end = source.indexOf('\n    public static function ', start + 10);
  if (end < 0) end = source.length;
  return source.slice(start, end);
}

const widgetStart = ai.indexOf('public static function widget()');
const styleStart = ai.indexOf('<style>', widgetStart);
const styleEnd = ai.indexOf('</style>', styleStart);
assert.ok(widgetStart >= 0 && styleStart > widgetStart && styleEnd > styleStart, 'active widget stylesheet is present');
const css = ai.slice(styleStart, styleEnd);
const finalThemeMarker = 'v0.1.188: saved Bot Customization values are authoritative';
const themeOffset = css.lastIndexOf(finalThemeMarker);
assert.ok(themeOffset > css.indexOf('.msg-row .msg-bubble{'), 'final theme layer follows legacy hard-coded chat-bubble rules');
const finalTheme = css.slice(themeOffset);
for (const token of [
  '--hc-ai-panel-bg', '--hc-ai-header-bg-color', '--hc-ai-header-text-color',
  '--hc-ai-header-subtitle-color', '--hc-ai-messages-bg-color',
  '--hc-ai-bot-bubble-bg-color', '--hc-ai-bot-bubble-text-color',
  '--hc-ai-bot-bubble-border-color', '--hc-ai-customer-bubble-bg-color',
  '--hc-ai-customer-bubble-text-color', '--hc-ai-human-customer-bubble-bg-color',
  '--hc-ai-human-customer-bubble-text-color', '--hc-ai-agent-bubble-bg-color',
  '--hc-ai-agent-bubble-text-color', '--hc-ai-agent-bubble-border-color',
  '--hc-ai-input-bg-color', '--hc-ai-input-text-color', '--hc-ai-input-border-color',
  '--hc-ai-send-bg-color', '--hc-ai-send-text-color', '--hc-ai-launcher-bg-color',
  '--hc-ai-launcher-text-color', '--hc-ai-launcher-icon-color', '--hc-ai-avatar-bg-color',
  '--hc-ai-avatar-icon-color', '--hc-ai-message-meta-color', '--hc-ai-message-link-color',
  '--hc-ai-prompt-bg-color', '--hc-ai-prompt-text-color', '--hc-ai-prompt-border-color',
  '--hc-ai-system-notice-bg-color', '--hc-ai-system-notice-text-color',
  '--hc-ai-handoff-divider-text-color', '--hc-ai-handoff-divider-line-color',
  '--hc-ai-unread-divider-bg-color', '--hc-ai-unread-divider-text-color',
  '--hc-ai-typing-dot-color', '--hc-ai-footer-text-color'
]) {
  assert.ok(finalTheme.includes('var(' + token), 'final widget CSS applies ' + token);
}
assert.match(finalTheme, /\.msg-row\.other \.msg-bubble/, 'rendered AI reply bubbles use saved palette');
assert.match(finalTheme, /\.msg-row\.user:not\(\.hc-ai-support-message\) \.msg-bubble/, 'rendered customer bubbles use saved palette');
assert.match(finalTheme, /\.hc-ai-agent-reply \.msg-bubble/, 'human agent bubbles use saved palette');
assert.match(finalTheme, /\.hc-ai-support-message\.user:not\(\.hc-ai-agent-reply\) \.msg-bubble/, 'human customer bubbles use their separate saved palette');
assert.match(finalTheme, /#hc-ai-input::placeholder/, 'composer placeholder has a readable theme colour');
assert.match(finalTheme, /:focus-visible/, 'keyboard focus remains visible');
assert.match(finalTheme, /prefers-reduced-motion:reduce/, 'reduced-motion preference is respected');
assert.match(css, /@media\(max-width:600px\)/, 'mobile layout rules remain present');
assert.match(ai, /window\.visualViewport/, 'mobile keyboard viewport tracking remains present');
assert.match(ai, /aria-controls="hc-ai-panel" aria-expanded="false"/, 'launcher exposes dialog relationship and expanded state');
assert.match(ai, /aria-labelledby="hc-ai-dialog-title"/, 'dialog has an accessible title');
assert.match(ai, /role="log" aria-label="Conversation messages"/, 'conversation history is announced as a message log');
assert.match(ai, /launch\.setAttribute\("aria-expanded","true"\)/, 'launcher state follows chat opening');
assert.match(ai, /launch\.setAttribute\("aria-expanded","false"\)/, 'launcher state follows chat closing');
assert.match(ai, /if\(historyWrap&&!historyWrap\.hidden\)/, 'Escape closes the history picker before the chat');
assert.match(ai, /if\(!panel\.hidden\)\{setChatOpen\(false\);launch\.focus\(\);\}/, 'Escape closes the chat and restores focus to the launcher');
console.log('PASS: final post-layout widget CSS respects saved palette across AI, customer and human-support bubbles.');

assert.match(ai, /const SYNC_CRON='hc_ai_sync_article'/, 'article sync cron exists');
assert.match(ai, /add_action\('hc_ai_article_changed',array\(__CLASS__,'queue_article_sync'\),10,1\)/, 'article lifecycle sync action is registered');
assert.match(ai, /add_action\(self::SYNC_CRON,array\(__CLASS__,'sync_article'\),10,1\)/, 'scheduled article sync callback is registered');
assert.match(ai, /wp_schedule_single_event\(time\(\)\+max\(5,min\(900,absint\(\$delay\)\)\),self::SYNC_CRON,\$args\)/, 'article sync is deferred and deduplicated by event arguments');
assert.match(ai, /public static function sync_article\(\$article_id\)/, 'article sync handler exists');
assert.match(ai, /HC_Lifecycle::article_is_live\(\$id\)/, 'article sync uses canonical public visibility');
assert.match(method(ai, 'sync_article'), /'filter'=>array\('article_id'=>array\('\$eq'/, 'unpublished article vectors are deleted by article_id filter');
assert.match(ai, /self::queue_article_sync\(\$id,60\*\(\$attempt\+1\)\)/, 'failed Pinecone sync receives bounded retries');
assert.match(ai, /HC_Lifecycle::sql_article_live\('a'\)/, 'full and background indexing share public-visibility SQL');
assert.match(ai, /'chunk_index'=>\(int\)\$i/, 'article vectors include deterministic chunk index metadata');
console.log('PASS: article index updates are queued, visibility-aware, retried and removable.');

assert.match(ai, /static function chunks\(\$text,\$max=null,\$overlap=null\)/, 'chunk size and overlap are configurable');
assert.match(ai, /self::opt\('chunk_size','1800'\)/, 'chunk size reads saved setting');
assert.match(ai, /self::opt\('chunk_overlap','180'\)/, 'chunk overlap reads saved setting');
assert.match(ai, /private static function rank_retrieval_hits\(\$query,\$hits\)/, 'shared lexical reranker exists');
assert.match(ai, /_hc_lexical_score/, 'lexical score is available for diagnostics');
assert.match(ai, /_hc_rerank_score/, 'rerank score is available for diagnostics');
assert.match(rag, /HC_AI::opt\('retrieval_candidates', '20'\)/, 'customer chat reads the saved retrieval candidate setting (default 20)');
assert.match(rag, /max\(8, min\(50, absint\(HC_AI::opt\('retrieval_candidates'/, 'configured candidate count is bounded to 8–50 before Pinecone search');
assert.match(rag, /'model' => 'bge-reranker-v2-m3'/, 'customer chat uses Pinecone bge reranker');
assert.match(rag, /\$context_limit = max\(1, min\(8, absint\(HC_AI::opt\('context_passages', '4'\)\) \?: 4\)\)/, 'RAG resolves the configured context-passage count once');
assert.match(rag, /'top_n' => \$context_limit/, 'Pinecone reranker uses the configured context-passage limit');
assert.match(rag, /array_slice\(\$merged, 0, \$context_limit\)/, 'CRAG applies the same configured context limit after rewriting');
assert.match(rag, /HC_AI::opt\('rerank_threshold', '0.35'\)/, 'RAG evidence threshold is controlled by the saved setting (default 0.35)');
assert.match(ai, /HC_RAG_Enhancements::retrieve_with_crag\(\$retrieval_query,\$v,\$rag_deadline\)/, 'customer chat uses deadline-bounded corrective RAG retrieval');
assert.match(ai, /self::chat_model\(\$messages,true,0\)/, 'customer answer generation uses zero temperature');
assert.match(rag, /'temperature' => 0/, 'query rewriting uses zero temperature');
assert.match(ai, /self::opt\('context_passages','4'\)/, 'context passage count is configurable');
assert.match(ai, /if\(\$source_passages\[\$source_key\]>2\)continue/, 'retrieval limits passages per source');
assert.match(ai, /private static function filter_current_article_hits\(\$hits\)/, 'customer retrieval performs batched current-article filtering');
assert.match(rag, /private static function live_article_hits\(\$hits,\s*&\$filter_diagnostics\s*=\s*null\)/, 'customer chat uses the shared live-article filter before reranking');
assert.match(rag, /HC_Lifecycle::sql_article_live\('a'\)/, 'customer CRAG retrieval filters hidden and unpublished articles');
assert.match(ai, /HC_Lifecycle::sql_article_live\('a'\)/, 'freshness filter only loads currently public articles');
assert.match(ai, /hash_equals\(\$current\[\$id\]\['content_hash'\],\$stored_hash\)/, 'stale article chunks are rejected when content fingerprints change');
assert.match(ai, /'content_hash'=>hash\('sha256'/, 'article vectors carry a freshness fingerprint');
assert.match(ai, /old_chunker_version/, 'reindex removes manifest-recorded vectors from the legacy chunk layout');
assert.ok(ai.includes("$obsolete_ids=array_values(array_diff($previous_ids,$vector_ids))"), 'reindex removes every obsolete prior ID when chunk count or chunker layout changes, without deleting IDs reused by the replacement upsert');
assert.ok(ai.includes("if(!$cleanup_ok)self::queue_article_sync((int)$a->id,90);"), 'failed stale-vector cleanup schedules a retry');
assert.match(ai, /'chunker_version'=>\$chunker_version/, 'new article vectors identify the H2/H3 chunker version');
assert.match(rag, /array\('legacy', 'h2h3-v1', 'keyword-v1', 'extended-v1'\)/, 'customer retrieval accepts fingerprint-verified legacy, H2/H3, managed FULLTEXT and approved extended-source chunks');
assert.match(ai, /HC_RAG_Enhancements::retrieve_with_crag\(\$q,\$vector\)/, 'AI search summaries use the same corrective reranking path as chat');
const manualTraining = method(ai, 'train_text');
assert.match(manualTraining, /self::chunks\("Title: \{\$title\}\\nSource: \{\$source\}\\nContent: \{\$text\}"\)/, 'manual training uses the saved chunk-size and overlap controls');
assert.match(manualTraining, /mb_substr\(\$chunk,0,4000\)/, 'manual chunk text is not truncated below the maximum chunk size');
console.log('PASS: overlapping chunks, shared reranking, candidate controls and source-balanced context are wired.');

const notifier = method(lifecycle, 'notify_ai_article_changed');
assert.match(notifier, /do_action\('hc_ai_article_changed'/, 'lifecycle notifier dispatches the shared AI index action');
for (const name of [
  'sync_articles_for_category_visibility', 'set_articles_status', 'trash_articles',
  'restore_articles', 'trash_categories', 'restore_categories',
  'hard_delete_categories', 'hard_delete_articles'
]) {
  assert.match(method(lifecycle, name), /notify_ai_article_changed\(/, name + ' queues AI index reconciliation');
}
assert.match(method(ajax, 'save_article'), /do_action\('hc_ai_article_changed'/, 'article create/edit endpoint queues a fresh index');
console.log('PASS: publish, draft, trash, restore, category visibility and delete lifecycle paths notify the RAG indexer.');

for (const key of ['hc_ai_chunk_size','hc_ai_chunk_overlap','hc_ai_retrieval_candidates','hc_ai_context_passages']) {
  assert.ok(settings.includes('name="settings[' + key + ']"'), 'backend exposes ' + key);
  assert.ok(ajax.includes("'" + key + "'"), 'settings allowlist accepts ' + key);
}
assert.match(ajax, /max\(500, min\(4000, absint\(\$value\) \?: 1800\)\)/, 'chunk size is clamped');
assert.match(ajax, /max\(0, min\(600, absint\(\$value\)\)\)/, 'chunk overlap is clamped');
assert.match(ajax, /max\(10, min\(50, absint\(\$value\) \?: 20\)\)/, 'candidate count is clamped to the supported 10–50 range');
assert.match(ajax, /max\(1, min\(8, absint\(\$value\) \?: 4\)\)/, 'context passage count is clamped to the supported 1–8 range');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
const versionParts = headerVersion.split('.').map(Number);
const minimumVersionParts = [0, 1, 188];
const meetsMinimumVersion = versionParts.length === 3 &&
  versionParts.every(Number.isInteger) &&
  versionParts.some((part, index) => {
    for (let i = 0; i < index; i++) {
      if (versionParts[i] !== minimumVersionParts[i]) return false;
    }
    return part > minimumVersionParts[index];
  }) ||
  (versionParts.length === 3 && versionParts.every(Number.isInteger) &&
    versionParts.every((part, index) => part === minimumVersionParts[index]));
assert.ok(meetsMinimumVersion, 'plugin version is at least 0.1.188');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches plugin header');
console.log('PASS: RAG controls are editable, allowlisted, clamped and versioned.');

const editor = read('helpcenter-hck-platform/helpcenter/admin/article-edit.php');
const upgrades = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const database = read('helpcenter-hck-platform/helpcenter/class-hc-database.php');
const seo = read('helpcenter-hck-platform/helpcenter/class-hc-seo.php');
const schema = read('helpcenter-hck-platform/helpcenter/class-hc-schema.php');
const bootstrap = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
assert.match(bootstrap, /'class-hc-ai-upgrades\.php'/, 'SEO/RAG module is loaded by the HelpCenter bootstrap');
assert.match(bootstrap, /HC_SEO_AI::register\(\)/, 'SEO optimizer AJAX handler is registered at runtime');
assert.match(bootstrap, /HC_RAG_Enhancements::register\(\)/, 'RAG feedback and weekly draft services are registered at runtime');
assert.match(editor, /id="hcOptimizeSeoAi"/, 'article editor exposes Optimize SEO & AI');
assert.match(upgrades, /wp_ajax_hc_ai_optimize_article/, 'optimizer has a dedicated authenticated AJAX action');
assert.match(upgrades, /current_user_can\('manage_options'\)/, 'optimizer requires administrator capability');
assert.match(upgrades, /check_ajax_referer\('hc_nonce', 'nonce', false\)/, 'optimizer verifies the HelpCenter admin nonce');
assert.match(upgrades, /response_format' => array\('type' => 'json_object'\)/, 'SEO generation uses OpenAI JSON mode');
assert.match(upgrades, /count\(\$word_matches\[0\]\) !== 50/, 'direct-answer summary is validated at exactly 50 words');
assert.match(upgrades, /mb_substr\(\$meta_title[^;]*60/, 'SEO title is capped at 60 characters');
assert.match(upgrades, /mb_substr\(\$meta_description[^;]*155/, 'SEO description is capped at 155 characters');
assert.match(upgrades, /'@type' => 'TechArticle'/, 'optimizer builds TechArticle schema');
assert.match(upgrades, /'@type' => 'FAQPage'/, 'optimizer builds FAQPage schema');
assert.match(upgrades, /hc-ai-generated-faq/, 'FAQ schema questions are rendered as visible article content');
assert.match(database, /const DB_VERSION = '2\.7\.0'/, 'SEO article metadata has an explicit database migration');
assert.match(database, /ensure_column\(\$arts, 'meta_title'/, 'meta_title is migrated on existing HelpCenter installs');
assert.match(database, /ensure_column\(\$arts, 'meta_description'/, 'meta_description is migrated on existing HelpCenter installs');
assert.match(database, /ensure_column\(\$arts, 'json_ld'/, 'json_ld is migrated on existing HelpCenter installs');
assert.match(seo, /!empty\(\$a->meta_title\)/, 'public HelpCenter SEO uses saved meta title');
assert.match(seo, /!empty\(\$a->meta_description\)/, 'public HelpCenter SEO uses saved meta description');
assert.match(schema, /!empty\(\$article->json_ld\)/, 'public HelpCenter head outputs saved JSON-LD');
assert.match(upgrades, /hc_rag_weekly_improve/, 'weekly RAG gap job is registered');
assert.match(upgrades, /'status' => 'draft'/, 'weekly suggestions are created as HelpCenter drafts');
assert.match(upgrades, /hc_rag_logs/, 'RAG feedback has a dedicated log table');
assert.match(upgrades, /wp_rest/, 'public RAG feedback requires a REST nonce');
assert.match(settings, /id="hcAiRunGoldenDataset"/, 'admin dashboard includes Golden Dataset benchmark control');
assert.match(settings, /id="hcAiIndex"/, 'admin dashboard includes the full KB re-index action');
console.log('PASS: SEO optimizer, article schema, migration, feedback logs, weekly drafts and admin tools are wired.');
console.log('All v0.1.202 HelpCenter frontend, SEO and RAG regression checks passed.');
