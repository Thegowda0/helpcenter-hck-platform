import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const plugin = read(root + 'helpcenter-hck-platform.php');
const ajax = read(root + 'helpcenter/class-hc-ajax.php');
const adminJs = read(root + 'helpcenter/assets/js/admin.js');
const articles = read(root + 'helpcenter/admin/articles-list.php');
const categories = read(root + 'helpcenter/admin/categories-list.php');
const faqs = read(root + 'helpcenter/admin/faqs-list.php');
const searchLog = read(root + 'helpcenter/admin/search-log.php');
const adminCss = read(root + 'helpcenter/assets/css/admin-final.css');
const ops = read(root + 'helpcenter/admin/operations-console.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const agentPortal = read(root + 'helpcenter/class-hc-agent-portal.php');
const supportSettings = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const aiSettings = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const emailTemplates = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const productionUpgrades = read(root + 'helpcenter/class-hc-production-upgrades.php');
const seoAudit = read(root + 'helpcenter/admin/seo-audit.php');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const myTickets = read(root + 'hck-ticket/customer/my-tickets.php');
const ticketView = read(root + 'hck-ticket/customer/ticket-view.php');

assert.ok(plugin.includes('* Version: 0.2.69'));
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.2.69')"));

// The duplicate-loader warning must not be injected on every admin screen.
assert.ok(plugin.includes("add_action('admin_notices'"));
assert.ok(plugin.includes("get_current_screen()"));
assert.ok(plugin.includes("$screen->id !== 'plugins'"));
assert.ok(plugin.includes('is-dismissible'));

// Knowledge Base sorting uses explicit column keys, identical initial/AJAX allowlists,
// and a table-scoped handler. The former global header rewrite broke unrelated tables.
for (const key of ['title','category','status','views','last_action']) {
  assert.ok(articles.includes('data-hc-kb-sort="' + key + '"'), 'Articles table missing sort key: ' + key);
}
for (const key of ['name','slug','articles','status','last_action']) {
  assert.ok(categories.includes('data-hc-kb-sort="' + key + '"'), 'Categories table missing sort key: ' + key);
}
for (const key of ['question','destination','order','status','last_action']) {
  assert.ok(faqs.includes('data-hc-kb-sort="' + key + '"'), 'FAQs table missing sort key: ' + key);
}
assert.ok(articles.includes("'title' => 'a.title'") && articles.includes('$art_order_sql'));
assert.ok(categories.includes("'slug' => 'slug'") && categories.includes('$cat_order_sql'));
assert.ok(faqs.includes("'destination' => 'destination_type'") && faqs.includes('$faq_order_sql'));
assert.ok(ajax.includes("'title' => 'a.title'"));
assert.ok(ajax.includes("'category' => 'category_name'"));
assert.ok(ajax.includes("'slug' => 'slug'"));
assert.ok(ajax.includes("'destination' => 'destination_type'"));
assert.ok(ajax.includes("isset($_POST['orderby'])"));
assert.ok(ajax.includes('{$article_order_sql}'));
assert.ok(ajax.includes('$cat_order_sql'));
assert.ok(ajax.includes('$faq_order_sql'));
assert.ok(adminJs.includes("table.querySelectorAll('thead [data-hc-kb-sort]')"));
assert.ok(adminJs.includes("url.searchParams.set('orderby', key)"));
assert.ok(adminJs.includes("url.searchParams.set('sort', direction)"));
assert.ok(!adminJs.includes("document.querySelectorAll('.hc-admin-table thead th')"));

// Search Log keeps its own six-table sorter and is not rewritten by Knowledge Base sorting.
assert.ok(searchLog.includes('hc-search-analytics-sort-v1'));
assert.ok(searchLog.includes('data-hc-search-sort'));
assert.ok(searchLog.includes('data-sort-value='));
assert.ok(searchLog.includes('function valueOf(cell)'));
assert.ok(adminJs.includes('Search Log and other pages own their sort controls'));

// Search icon is in the field, not displaced into the toolbar; controls must wrap at mobile widths.
assert.ok(adminCss.includes('.hc-search-wrap>.hc-search-icon'));
assert.ok(adminCss.includes('left:13px!important'));
assert.ok(adminCss.includes('padding:9px 40px 9px 39px!important'));
assert.ok(adminCss.includes('.hc-admin-toolbar.hc-articles-search .hc-admin-filters'));
assert.ok(adminCss.includes('.hc-admin-toolbar.hc-cats-search .hc-admin-filters'));
assert.ok(adminCss.includes('.hc-admin-toolbar.hc-faqs-search .hc-admin-filters'));
assert.ok(adminCss.includes('@media(max-width:640px)'));

// Real KPI markup contains icons, including KB Health's no-findings state.
for (const icon of ['fa-file-lines','fa-folder-tree','fa-triangle-exclamation','fa-code']) {
  assert.ok(seoAudit.includes(icon), 'SEO Audit card icon missing: ' + icon);
}
assert.ok(seoAudit.includes('hc-admin-stat-icon'));
assert.ok(productionUpgrades.includes('hcops-kb-health-panel'));
assert.ok(productionUpgrades.includes('hcops-kb-health-kpis'));
assert.ok(productionUpgrades.includes('fa-shield-check'));
assert.ok(productionUpgrades.includes('hcKbHealthRunNow'));
assert.ok(productionUpgrades.includes('fa-arrows-rotate'));
assert.ok(ops.includes('hcops-agent-detail-metric-icon'));
assert.ok(ops.includes('fa-headset') && ops.includes('fa-ticket'));
assert.ok(ops.includes('hcops-kpi-metric-icons-final-v0269'));
assert.ok(ops.includes('hcops-kpi-icon-fallback-v0268'));

// Agent workspace navigation, directory tools, workload columns, and detached action menu.
assert.ok(agents.includes('<nav class="hc-agents-workspace-nav"'));
assert.ok(agents.includes('hc-agent-directory-tools'));
assert.ok(agents.includes('id="hc-agent-directory-search"'));
assert.ok(agents.includes('data-agent-filter="available"'));
assert.ok(agents.includes('id="hc-agent-directory-body"'));
assert.ok(agents.includes('hc-agent-capacity-field'));
assert.ok(agents.includes('data-agent-capacity='));
assert.ok(agents.includes('hc-agent-menu-portal'));
assert.ok(agents.includes('hc-agent-directory-layout-final-v0269'));
assert.ok(agents.includes('grid-template-columns:repeat(5,minmax(0,1fr))!important'));
assert.ok(agents.includes('@media(max-width:680px)'));
assert.ok(ops.includes('hcops-agent-profile-avatar'));
assert.ok(ops.includes('border-radius:50%'));

// Per-agent HelpCenter capacity is not duplicated in Operations panels.
assert.ok(!ops.includes('data-capacity-save'));
assert.ok(!ops.includes('hc_ops_save_capacity'));
assert.ok(agents.includes('data-agent-capacity='));
assert.ok(agents.includes("task:'capacity'"));

// Admin-managed notification sound is the single source of truth for agent events.
assert.ok(agentPortal.includes('HCAG.alertSound'));
assert.ok(agentPortal.includes('Admin managed'));
assert.ok(agentPortal.includes('Agents cannot change it'));
assert.ok(agentPortal.includes('hcAgentSoundEnabled'));
assert.ok(agentPortal.includes('hcAgentAlertVolume'));
assert.ok(agentPortal.includes('hcAgentTestAlert'));
assert.ok(!agentPortal.includes('hcAgentNewTicketSound'));
assert.ok(!agentPortal.includes('hcAgentReplySound'));
assert.ok(!agentPortal.includes('hcAgentAnnouncementSound'));
assert.ok(!agentPortal.includes('agentAlertEventPrefs'));
assert.ok(!agentPortal.includes('hc_agent_alert_event_sounds_'));

// Support Settings uses its actual form markup; the large top navigator is removed.
assert.ok(!/<nav[^>]*class="hc-support-settings-nav"/.test(supportSettings));
assert.ok(supportSettings.includes('hc-support-media-master-toggle'));
assert.ok(supportSettings.includes('hc-support-settings-compact-final-v0269'));
assert.ok(supportSettings.includes('.hc-support-media-master-toggle+.hc-field-guide'));
assert.ok(supportSettings.includes('.hc-admin-field-row'));
assert.ok(supportSettings.includes('.hc-support-notification-grid'));
assert.ok(supportSettings.includes('.hc-support-size-fields'));

// AI models, indexing controls and training inputs have constrained grid/width rules.
assert.ok(aiSettings.includes('hc-ai-controls-compact-final-v0269'));
for (const id of ['hcAiScheduleFrequency','hcAiCostPerMillion','hcAiArticleFilter','hcAiIndexStatusFilter','hcAiArticleCategory','hcAiIndexRefresh','hcAiExtendedSourceType','hcAiExtendedSourceSearch','hcAiExtendedSourceStatus','hcAiFeedbackCalibrationDays','hcAiRagReviewDays','hcAiGoldenDataset']) {
  assert.ok(aiSettings.includes(id), 'AI control missing: ' + id);
}
assert.ok(aiSettings.includes('@media(max-width:640px)'));
assert.ok(aiSettings.includes('.hc-ai-model-grid'));
assert.ok(aiSettings.includes('.hc-ai-model-picker-menu'));

// HelpCenter email studio is expanded initially; its rows have icon, summary, description and chevron.
assert.ok(emailTemplates.includes('id="hc-agent-templates" open'));
assert.ok(emailTemplates.includes('id="hc-agent-templates-panel"'));
assert.ok(emailTemplates.includes('hcops-template-summary-icon'));
assert.ok(emailTemplates.includes('hcops-template-summary-copy'));
assert.ok(emailTemplates.includes('hcops-template-chevron'));
assert.ok(ops.includes('hcops-email-template-design-final-v0269'));
assert.ok(ops.includes('#hc-agent-templates-panel .hcops-email-template-editor>summary'));
assert.ok(ops.includes('#hc-agent-templates-panel .hcops-email-template-editor[open]>summary .hcops-template-chevron'));

// HCK My Tickets empty state is centered; ticket rows are inset and retain borders.
assert.ok(myTickets.includes('hck-empty'));
assert.ok(myTickets.includes('fa-inbox'));
assert.ok(myTickets.includes('hck-ticket-list'));
assert.ok(myTickets.includes('hck-ticket-row'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-empty{display:flex!important'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-empty>i{display:grid!important'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-ticket-row{'));
assert.ok(customerCss.includes('border-radius:11px!important'));
assert.ok(customerCss.includes('padding:12px 15px 16px!important'));

// Star hover previews the chosen star and all previous ones; selection animates cumulatively.
assert.ok(customerJs.includes('function applyStarPreview(rating)'));
assert.ok(customerJs.includes("addEventListener('pointerenter'"));
assert.ok(customerJs.includes('value > 0 && value <= rating'));
assert.ok(customerJs.includes("st.classList.add('is-rating-pop')"));
assert.ok(customerJs.includes("addEventListener('animationend'"));
assert.ok(customerCss.includes('.hck-stars.is-previewing .hck-star.is-preview'));
assert.ok(customerCss.includes('.hck-stars.is-previewing .hck-star.is-preview i'));
assert.ok(customerCss.includes('@keyframes hck-star-rating-pop'));
assert.ok(customerCss.includes('@media(prefers-reduced-motion:reduce)'));

// HelpCenter-to-HCK handoff modal and its responsive presentation.
const portalStart = agentPortal.indexOf('<style id="hc-followup-modal-v151">');
const portalEnd = agentPortal.indexOf('</style>', portalStart);
assert.ok(portalStart >= 0 && portalEnd > portalStart);
const followupCss = agentPortal.slice(portalStart, portalEnd);
assert.ok(followupCss.includes('body>#hcFollowupConfirm .hc-followup-dialog'));
assert.ok(followupCss.includes('hc-followup-transfer-list'));
assert.ok(followupCss.includes('hc-followup-warning'));
assert.ok(followupCss.includes('@media(max-width:600px)'));

// New styles and inline markup must stay balanced; this catches accidental raw text insertion.
for (const [name, source] of Object.entries({ops, agents, agentPortal, supportSettings, aiSettings})) {
  assert.equal((source.match(/<style\b/gi) || []).length, (source.match(/<\/style>/gi) || []).length, name + ' style tags must be balanced');
  assert.equal((source.match(/<script\b/gi) || []).length, (source.match(/<\/script>/gi) || []).length, name + ' script tags must be balanced');
}

console.log('PASS: v0.2.69 PDF-driven sorting, responsive UI, icons, admin sound policy, ticket cards and star interaction audit.');
