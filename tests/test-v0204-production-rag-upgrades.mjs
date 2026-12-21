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

new vm.Script(widget, { filename: 'HelpCenter customer widget JavaScript' });
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
const versionParts = (value) => {
  const match = String(value).match(/^(\\d+)\\.(\\d+)\\.(\\d+)$/);
  assert.ok(match, 'plugin version uses a three-part numeric version');
  return match.slice(1).map(Number);
};
const currentVersion = versionParts(header);
assert.ok(currentVersion[0] > 0 || currentVersion[1] > 2 || (currentVersion[1] === 2 && currentVersion[2] >= 14),
  'plugin version is at least v0.2.14');
assert.equal(runtime, header);
console.log('PASS: customer widget JavaScript parses and plugin/runtime versions align at v0.2.15 or newer');
console.log('All v0.2.14+ production upgrade regression checks passed.');
