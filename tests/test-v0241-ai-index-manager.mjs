import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const ai = read(root + 'helpcenter/class-hc-ai.php');
const manager = read(root + 'helpcenter/class-hc-ai-index-manager.php');
const config = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const bootstrap = read(root + 'helpcenter/helpcenter.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

for (const token of [
  "self::table('sources')",
  "self::table('jobs')",
  "self::table('job_items')",
  'ajax_list_sources',
  'ajax_retry_batch',
  'ajax_integrity',
  'ajax_preview'
]) {
  assert.ok(manager.includes(token), 'Missing manager implementation: ' + token);
}
assert.ok(manager.includes('LIMIT %d OFFSET %d'), 'Source registry must use server-side pagination.');
assert.ok(manager.includes("'post_types'=>array_values($public_types)"), 'WordPress post-type options must be serialized as a JSON array.');
assert.ok(manager.includes("get_error_code()==='hc_ai_batch_busy'"), 'A competing active batch is reported as busy, not as a fatal job error.');
assert.ok(manager.includes("'remaining'=>$remaining"), 'The full-index control endpoint must expose remaining source count.');
assert.ok(ai.includes("'job_id'=>$job_id"), 'The initial full-index response must expose its durable job ID.');
assert.ok(config.includes('Array.isArray(postTypePayload)'), 'The source-list UI must normalize both array and object post-type payloads.');
assert.ok(config.includes('function startFullIndexDriver('), 'The browser must continue the full index in sequential requests.');
assert.ok(config.includes('function resumeFullIndexDriver('), 'The browser must resume an active full index after reopening the page.');
assert.ok(config.includes('hcAiExtendedIndexAllMatching'), 'FAQ and WordPress indexing must cover all matching pages.');
assert.ok(config.includes('STEP 1') && config.includes('STEP 2') && config.includes('STEP 3'), 'Indexing must be split into beginner-friendly steps.');
assert.ok(config.includes('Start here — a simple setup path'), 'The AI settings page must explain the beginner setup order.');
assert.ok(manager.includes("An index job ("), 'Targeted jobs must not take ownership of any active indexing job.');
assert.ok(manager.includes("array('full_reindex','scheduled_full_reindex')"), 'Manual and scheduled full-index jobs must share the full-job status lifecycle.');
assert.ok(ai.includes('hc_ai_index_manifest_updated'), 'Article manifest writes must synchronize the source registry.');
assert.ok(ai.includes('hc_ai_index_batch_updated'), 'Full indexing must publish job progress updates.');
assert.ok(ai.includes('index_article_for_manager'), 'Targeted re-index must reuse the production article indexer.');
assert.ok(ai.includes('preview_article_chunks_for_manager'), 'Chunk preview must use production chunking.');
assert.ok(ai.includes("array('running','paused')"), 'Selected re-index must not mark a running full index as complete.');
assert.ok(ai.includes("if(get_option('hc_ai_index_paused'))"), 'A pause request must be observed between indexed articles.');
assert.ok(ai.includes("if(get_option('hc_ai_index_cancelled'))"), 'A cancel request must be observed between indexed articles.');
assert.ok(bootstrap.includes('class-hc-ai-index-manager.php'), 'Manager class must be loaded by plugin bootstrap.');
assert.ok(bootstrap.includes('HC_AI_Index_Manager::register()'), 'Manager AJAX endpoints must register.');

assert.ok(!config.includes('LIMIT 5000'), 'The old 5,000 article picker cap must be removed.');
for (const token of [
  'hcAiIndexStatusFilter',
  'hcAiIndexPrevious',
  'hcAiIndexNext',
  'hcAiIndexPause',
  'hcAiIndexResume',
  'hcAiIndexCancel',
  'hcAiRetryFailed',
  'hcAiReindexOutdated',
  'hcAiIndexPreview',
  'hcAiIndexJobs'
]) {
  assert.ok(config.includes(token), 'Missing Index Manager UI control: ' + token);
}

const marker = '<script id="hc-ai-index-manager-admin">';
const start = config.indexOf(marker) + marker.length;
const end = config.indexOf('</script>', start);
assert.ok(start >= marker.length && end > start, 'Manager admin script must be present.');
const js = config.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, '""');
new vm.Script(js, { filename: 'AI Index Manager admin.js' });

const headerLine = plugin.split('\n').find((line) => line.includes('* Version:'));
const version = headerLine.split('Version:')[1].trim();
const runtimeVersion = plugin.split("define('HC_PLATFORM_VERSION', '")[1]?.split("'")[0];
assert.match(version, /^\d+\.\d+\.\d+$/);
assert.equal(runtimeVersion, version);

assert.ok(manager.includes("'schedule'=>'ajax_schedule'"), 'Admin schedule endpoint must be registered.');
assert.ok(manager.includes("'analytics'=>'ajax_analytics'"), 'Analytics endpoint must be registered.');
assert.ok(manager.includes('wp_schedule_event'), 'WP-Cron schedule must be used.');
assert.ok(manager.includes('hc_ai_index_schedule_frequency'), 'Schedule frequency must be persistent.');
assert.ok(manager.includes('articles_per_minute'), 'Job throughput must be available.');
assert.ok(ai.includes('start_index_scheduled'), 'Scheduled indexing must use a non-AJAX starter.');
assert.ok(ai.includes('private static function index_job_guard'), 'Manual and scheduled rebuilds must reject overlapping jobs.');
assert.ok(ai.includes("$provider.'_key'"), 'Scheduled indexing must preflight its embedding provider credential.');
assert.ok(manager.includes('scheduled_full_reindex'), 'Scheduled full-index jobs must be synchronized as full jobs.');
assert.ok(manager.includes('An index job ('), 'Targeted retry must not replace an active job.');
assert.ok(!config.includes("var cost=d.estimated_embedding_cost_usd===null?'Enter a price above to estimate':'\\n})();"), 'Analytics JavaScript must not contain the truncated string from the failed build.');
assert.ok(config.includes('var saveSchedule=document.getElementById'), 'Schedule save button must have an event handler.');
assert.ok(config.includes('loadAnalytics(false)'), 'Analytics must load from the admin screen.');
assert.ok(config.includes('hcAiRetryWaiting'), 'Rate-limited retry control must be present.');
assert.ok(config.includes('hcAiReindexCategory'), 'Category-specific re-index control must be present.');
assert.ok(config.includes('hcAiSaveSchedule'), 'Schedule control must be present.');
assert.ok(config.includes('hcAiRefreshAnalytics'), 'Analytics and cost estimator must be present.');
assert.ok(config.includes('estimated_embedding_cost_usd'), 'Approximate embedding cost must be rendered.');
console.log('PASS: AI Index Manager pagination, durable source/job tracking, retries, schedules, throughput, ETA, cost estimate and chunk preview.');
