import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const rag = read('helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const visitorStart = ai.indexOf('public static function chat(){');
const visitorEnd = ai.indexOf('public static function search_summary()', visitorStart);
assert.ok(visitorStart >= 0 && visitorEnd > visitorStart, 'visitor AI chat handler is present');
const visitorChat = ai.slice(visitorStart, visitorEnd);
assert.match(visitorChat, /\$rag_deadline = microtime\(true\) \+ 95\.0/);
assert.match(visitorChat, /retrieve_with_crag\(\$retrieval_query,\$v,\$rag_deadline\)/);
assert.doesNotMatch(visitorChat, /if\(is_wp_error\(\$v\)\) self::chat_failure/,
  'a failed initial embedding is delegated to CRAG rather than immediately offering handoff');
assert.match(visitorChat, /class_exists\('HC_Production_Upgrades'\)&&!is_wp_error\(\$v\)/,
  'semantic cache is skipped when the initial embedding is unavailable');
assert.ok(visitorChat.indexOf('retrieve_with_crag($retrieval_query,$v,$rag_deadline)') <
          visitorChat.indexOf('if(!$context)'),
  'the empty-context handoff is evaluated only after corrective retrieval has run');
assert.match(visitorChat, /\$minimum_score=max\(0\.10,min\(0\.90,\(float\)self::opt\('rerank_threshold','0\.35'\)\)\)/, 'visitor chat uses the saved reranker threshold');
assert.match(visitorChat, /For factual Help Center questions, prioritize supplied HelpCenter article and manual passages[\s\S]*External web passages, if present, may only supplement missing general information/);

const embeddingStart = ai.indexOf('static function embedding(');
const embeddingEnd = ai.indexOf('static function vector(', embeddingStart);
assert.ok(embeddingStart >= 0 && embeddingEnd > embeddingStart);
const embedding = ai.slice(embeddingStart, embeddingEnd);
assert.match(embedding, /'timeout'=>8,'_hc_attempts'=>1,'_hc_max_retry_delay'=>0/,
  'fast embeddings stay bounded so the visitor CRAG budget can fund a rewrite');

const searchStart = ai.indexOf('static function cached_vector_search(');
const searchEnd = ai.indexOf('static function pinecone(', searchStart);
assert.ok(searchStart >= 0 && searchEnd > searchStart);
const vectorSearch = ai.slice(searchStart, searchEnd);
assert.match(vectorSearch, /'timeout'=>7,'_hc_attempts'=>2,'_hc_max_retry_delay'=>1/,
  'fast Pinecone candidate retrieval retains one bounded retry');

const rerankStart = rag.indexOf('private static function query_once(');
const rewriteStart = rag.indexOf('private static function rewrite_queries(', rerankStart);
const retrievalStart = rag.indexOf('public static function retrieve_with_crag(');
const retrievalEnd = rag.indexOf('public static function golden_benchmark(', retrievalStart);
assert.ok(rerankStart >= 0 && rewriteStart > rerankStart && retrievalStart > rewriteStart && retrievalEnd > retrievalStart);
const queryOnce = rag.slice(rerankStart, rewriteStart);
const rewrite = rag.slice(rewriteStart, retrievalStart);
const crag = rag.slice(retrievalStart, retrievalEnd);
assert.match(queryOnce, /'timeout' => \$deadline > 0 \? 8 : 35/);
assert.match(queryOnce, /'_hc_attempts' => \$deadline > 0 \? 1 : 4/);
assert.match(queryOnce, /array\('legacy', 'h2h3-v1', 'keyword-v1', 'extended-v1'\)/,
  'legacy chunks can be ranked while a live index migrates to the current chunker');
assert.match(rag, /if \(\$stored_hash === '' \|\| !hash_equals\(\$current_articles\[\$article_id\]\['hash'\], \$stored_hash\)\) \{/,
  'legacy chunks are still rejected unless their content hash matches the live article');
assert.match(rag, /missing_content_fingerprint_ids/);
assert.match(rag, /stale_content_fingerprint_ids/);
assert.match(rag, /HC_Lifecycle::sql_article_live\('a'\)/,
  'unpublished, hidden, deleted or otherwise non-live articles never enter retrieval');

assert.match(rewrite, /if \(count\(\$queries\) < \$max_queries\)/,
  'the rewrite helper fills the configured corrective-search count with safe local variants');
assert.match(rewrite, /max\(1, min\(4, \(int\) \$max_queries\)\)/,
  'query rewrites are capped at the supported administrator-configured limit');
assert.match(rewrite, /Help Center article instructions/,
  'a deterministic query expansion is used when the rewrite model returns incomplete or invalid output');
assert.match(rewrite, /!is_wp_error\(\$response\)/,
  'rewrite-provider errors fall back to local query variants rather than aborting the retry');

assert.match(crag, /\$initial_embedding_error/,
  'the original query embedding failure is retained as a diagnostic');
assert.match(crag, /initial_embedding_failed/,
  'a failed original embedding creates an empty first pass and continues to rewritten queries');
assert.match(crag, /if \(\$vector\) \{/,
  'Pinecone is queried only when an actual embedding vector exists');
assert.match(crag, /initial_retrieval_error/,
  'a first-pass Pinecone/reranker error is recorded so a rewrite can still be tried');
assert.doesNotMatch(crag, /if \(is_wp_error\(\$first\)\) return \$first;/,
  'an initial retrieval error does not short-circuit the corrective pass');
assert.match(crag, /\(\$deadline - microtime\(true\)\) < 40/,
  'the retry stage is no longer skipped just because the first search consumed 11 seconds');
assert.match(crag, /\(\$deadline - microtime\(true\)\) < 32/,
  'each rewritten query starts only when its bounded embedding/search/rerank budget fits');
assert.match(crag, /'crag_attempted'\] = true/);
assert.match(crag, /'crag_attempt_count'\] = count\(\$executed_rewrites\)/);
assert.match(crag, /max\(\(float\) \(\$first\['initial_max_score'\] \?\? 0\), \$second_max\)/,
  'retrieval diagnostics preserve the best score across the original and rewritten queries');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(scriptMarker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'customer widget script is extractable');
const widget = ai.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(widget, { filename: 'HelpCenter customer widget JavaScript' });

const addStart = widget.indexOf('function add(text,who,');
const addEnd = widget.indexOf('function showBotToast(', addStart);
assert.ok(addStart >= 0 && addEnd > addStart, 'message renderer is bounded');
const add = widget.slice(addStart, addEnd);
const markTyping = add.indexOf("if(shouldRender===false&&who==='bot')el.classList.add('hc-ai-typing');");
const appendMessage = add.indexOf('msgs.appendChild(el);');
const grouping = add.indexOf('hcApplyChatGrouping();');
assert.ok(markTyping >= 0 && markTyping < appendMessage && appendMessage < grouping,
  'empty pending Bot bubbles receive the typing class before transcript grouping can remove empty messages');
assert.match(widget, /var wait=add\('','bot',\[\],false\);/);
assert.match(widget, /wait\.setAttribute\('role','status'\);wait\.setAttribute\('aria-live','polite'\)/,
  'the animated thinking bubble is announced accessibly');

const typingCssStart = ai.indexOf('/* v0.2.30: the pending assistant bubble');
const typingCssEnd = ai.indexOf('</style>', typingCssStart);
assert.ok(typingCssStart >= 0 && typingCssEnd > typingCssStart, 'final typing CSS layer exists');
const typingCss = ai.slice(typingCssStart, typingCssEnd);
assert.match(typingCss, /\.hc-ai-msg\.hc-ai-typing \.hc-ai-dot[\s\S]*?animation:hc-ai-chat-typing-wave/);
assert.match(typingCss, /@keyframes hc-ai-chat-typing-wave/);
assert.match(typingCss, /@media\(prefers-reduced-motion:reduce\)/,
  'typing animation respects device reduced-motion preferences');
assert.match(ai, /function typewriteText\(target,text,done\)/,
  'the answer text reveal animation remains available after the thinking dots');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: v0.2.37 retries weak RAG matches, permits fingerprint-verified legacy chunks and renders the assistant typing animation.');
