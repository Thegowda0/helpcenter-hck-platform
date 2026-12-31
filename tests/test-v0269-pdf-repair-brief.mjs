import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const plugin = read(root + 'helpcenter-hck-platform.php');
const ai = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const portal = read(root + 'helpcenter/class-hc-agent-portal.php');
const adminJs = read(root + 'helpcenter/assets/js/admin.js');
const searchLog = read(root + 'helpcenter/admin/search-log.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const productionUpgrades = read(root + 'helpcenter/class-hc-production-upgrades.php');
const generalSettings = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const emailTemplates = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const adminFinal = read(root + 'helpcenter/assets/css/admin-final.css');

const releaseVersion = (plugin.match(/^ \* Version: ([0-9.]+)$/m) || [])[1];
assert.ok(releaseVersion, 'Plugin release version must exist.');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + releaseVersion + "')"), 'Runtime and plugin header versions must match.');

// AI conversation controls must operate on the cards actually rendered by this panel.
for (const attr of ['data-conversation-id', 'data-conversation-created', 'data-conversation-updated', 'data-conversation-username', 'data-conversation-messages', 'data-conversation-ticket-id']) {
  assert.ok(ai.includes(attr), 'Missing AI conversation sort metadata: ' + attr);
}
assert.ok(ai.includes('hc-ai-conversation-controls-v0269'));
assert.ok(ai.includes("search.addEventListener('input'"));
assert.ok(ai.includes("sort.addEventListener('change'"));
assert.ok(ai.includes("size.addEventListener('change'"));
assert.ok(ai.includes('hc-ai-indexing-dropdown-polish-v0269'));
assert.ok(ai.includes("grid.appendChild(x)"));
assert.ok(ai.includes('.hc-ai-conversation-card[hidden]{display:none!important}'));

// Table headings map to the keys accepted by the article/category/FAQ server queries.
assert.ok(adminJs.includes('var sortAliases'));
assert.ok(adminJs.includes("'last updated':'last_action'"));
assert.ok(adminJs.includes("'article count':'articles'"));
assert.ok(adminJs.includes(".toLowerCase().replace(/\\s+/g, ' ')"));
assert.ok(searchLog.includes('hc-search-analytics-sort-v1'));
assert.ok(searchLog.includes("root.addEventListener('click'"));
assert.ok(adminJs.includes('if (serverSortable)'));
assert.ok(adminJs.includes('body.appendChild(item.row)'));
assert.ok(adminJs.includes("table.closest('.hc-search-analytics')"));

// Agent sound choice comes only from administrator configuration; agents may mute and adjust volume.
for (const selector of ['hcAgentNewTicketSound', 'hcAgentReplySound', 'hcAgentAnnouncementSound']) {
  assert.ok(!portal.includes(selector), 'Agent-side sound selector must be removed: ' + selector);
}
assert.ok(!portal.includes('hc_agent_alert_event_sounds_'));
assert.ok(portal.includes("playAgentAlert(HCAG.alertSound||'urgent')"));
assert.ok(portal.includes('hc-agent-admin-sound-note'));
assert.ok(portal.includes('hcAgentSoundEnabled'));
assert.ok(portal.includes('hcAgentAlertVolume'));

// Workload and KB Health cards have visible icon slots and responsive action controls.
assert.ok(operations.includes('HelpCenter active work <span class="hcops-kpi-icon">'));
assert.ok(operations.includes('HCK spare slots <span class="hcops-kpi-icon">'));
assert.ok(operations.includes('.hcops-kpi-head>.hcops-kpi-icon{order:-1!important'));
assert.ok(productionUpgrades.includes('hcops-kb-health-card'));
assert.ok(productionUpgrades.includes('fa-circle-check'));
assert.ok(productionUpgrades.includes('hcops-kb-health-actions'));
assert.ok(generalSettings.includes('.hc-support-settings-nav{display:none!important}'));
assert.ok(agents.includes('.hc-agent-directory-filters button{min-width:0!important'));
assert.ok(emailTemplates.includes('data-hc-template="welcome"'));
assert.ok(emailTemplates.includes('data-hc-template="reset"'));
assert.ok(emailTemplates.includes('hcops-hck-email-design-parity'));
assert.ok(emailTemplates.includes('hcops-email-template-editor'));
assert.ok(emailTemplates.includes('hcops-template-actions'));
assert.ok(!emailTemplates.includes('hc-helpcenter-email-template-studio-polish-v0269'));
assert.ok(adminFinal.includes('.hc-search-wrap>.hc-search-icon{position:absolute!important'));

// Existing legacy unassigned KPI markup must receive the reference inbox icon.
assert.ok(operations.includes('hcops-kpi-icon-fallback-v0268'));
assert.ok(operations.includes('data-kpi="unassigned"'));

// Cumulative customer ratings keep the selected star and all previous stars animated.
assert.ok(customerCss.includes('@keyframes hckRatingStarPop'));
assert.ok(customerCss.includes('.hck-stars .hck-star.is-selected-pop{animation:hckRatingStarPop'));
assert.ok(customerCss.includes('.hck-stars .hck-star.is-hovered'));
assert.ok(customerJs.includes('function previewRating(rating)'));
assert.ok(customerJs.includes("addEventListener('mouseenter'"));
assert.ok(customerJs.includes("addEventListener('mouseleave'"));
assert.ok(customerJs.includes("addEventListener('click', function() { setRating"));
assert.ok(customerCss.includes('prefers-reduced-motion:reduce'));

console.log('v0.2.69 PDF-directed repair regressions passed.');
