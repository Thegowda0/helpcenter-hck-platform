import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';

const plugin = read(root + 'helpcenter-hck-platform.php');
const sortJs = read(root + 'helpcenter/assets/js/admin.js');
const articles = read(root + 'helpcenter/admin/articles-list.php');
const categories = read(root + 'helpcenter/admin/categories-list.php');
const faqs = read(root + 'helpcenter/admin/faqs-list.php');
const searchLog = read(root + 'helpcenter/admin/search-log.php');
const searchCss = read(root + 'helpcenter/assets/css/admin-final.css');
const ai = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const supportSettings = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const ops = read(root + 'helpcenter/admin/operations-console.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const agentPortal = read(root + 'helpcenter/class-hc-agent-portal.php');
const emailTemplates = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const dashboard = read(root + 'hck-ticket/customer/dashboard.php');
const myTickets = read(root + 'hck-ticket/customer/my-tickets.php');
const customerWrapper = read(root + 'hck-ticket/customer/wrapper.php');
const ticketView = read(root + 'hck-ticket/customer/ticket-view.php');
const hckAdminCss = read(root + 'hck-ticket/assets/admin/admin.css');

assert.ok(plugin.includes('* Version: 0.2.69'));
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.2.69')"));

// Knowledge Base sort controls must send the same allow-listed keys as the PHP queries.
assert.ok(sortJs.includes("var currentSort = (urlParams.get('sort') || 'desc').toLowerCase()"));
assert.ok(sortJs.includes("var labelKeys = {"));
assert.ok(sortJs.includes("'last action': 'last_action'"));
assert.ok(sortJs.includes("url.searchParams.set('orderby', colKey)"));
assert.ok(sortJs.includes("url.searchParams.set('sort', nextDirection)"));
assert.ok(sortJs.includes("url.searchParams.set('paged', '1')"));
assert.ok(sortJs.includes("while (th.firstChild) trigger.appendChild(th.firstChild)"));
assert.ok(articles.includes('data-orderby="title"') && articles.includes('data-orderby="last_action"'));
assert.ok(categories.includes('data-orderby="name"') && categories.includes('data-orderby="articles"'));
assert.ok(categories.includes("hc_render_cat_rows($cats, $view, 0, ($q !== ''), $sort)"));
assert.ok(faqs.includes('data-orderby="question"') && faqs.includes('data-orderby="destination"'));
assert.equal((faqs.match(/\$allowed_faq\s*=/g) || []).length, 1);
assert.ok(faqs.includes("'last_action' => 'updated_at'"));

// Search Log keeps its dedicated table sorter, and phrase sorting excludes the trailing date.
assert.ok(searchLog.includes('data-hc-search-sort'));
assert.ok(searchLog.includes('function sort(button)'));
assert.ok((searchLog.match(/class="hc-search-query" data-sort-value=/g) || []).length >= 3);
assert.ok(searchLog.includes("valueOf(cell)"));

// Search input icon is explicitly anchored inside the field for Articles/Categories/FAQs.
assert.ok(searchCss.includes('v0.2.69: keep the magnifying-glass icon inside'));
assert.ok(searchCss.includes('.hc-admin-toolbar.hc-articles-search .hc-search-wrap>.hc-search-icon'));
assert.ok(searchCss.includes('padding-left:37px!important'));

// The version notice is an HTML comment, never text printed into the hidden AI settings module.
// The AI panel's CSS applies to the actual Support Operations body wrapper too.
assert.ok(ai.includes('<!-- v0.2.68: compact AI indexing controls'));
assert.ok(ai.includes('body:is(.hc-admin-body,.hcops-body)'));
assert.ok(ai.includes('#hcAiScheduleFrequency'));
assert.ok(ai.includes('#hcAiCostPerMillion'));
assert.ok(ai.includes('#hcAiExtendedSourceSearch'));
assert.ok(ai.includes('#hcAiGoldenDataset'));
assert.ok(ai.includes('#hcKbHealthRunNow'));

// Support Settings navigation wraps; the attachment master toggle is aligned under the real body class.
assert.ok(supportSettings.includes('hcops-helpcenter-general-nav-wrap-v0269'));
assert.ok(supportSettings.includes('body:is(.hc-admin-body,.hcops-body)'));
assert.ok(supportSettings.includes('display:flex!important;flex-wrap:wrap!important'));
assert.ok(supportSettings.includes('.hc-support-media-master-toggle>input[type=checkbox]'));

// Support Operations cards and email-template list use the real markup/parent wrapper.
assert.ok(ops.includes('fa-headset') && ops.includes('fa-ticket') && ops.includes('fa-user-check'));
assert.ok(ops.includes('fa-comments') && ops.includes('fa-layer-group'));
assert.ok(ops.includes('hcops-kpi-icons-and-agent-profile-v0269'));
assert.ok(ops.includes('#hcops-agent-details-panel .hcops-agent-detail-kpis'));
assert.ok(ops.includes('grid-template-columns:repeat(4,minmax(0,1fr))!important'));
assert.ok(ops.includes('.hcops-app .hcops-kpis .hcops-kpi-icon{position:absolute!important;left:14px!important'));
assert.ok(ops.includes('hcops-email-template-list-layout-v0269'));
assert.ok(ops.includes('.hcops-workspace-content[data-email-content="helpcenter"] .hcops-email-template-editor>summary'));
assert.ok(emailTemplates.includes('hcops-template-summary-icon'));
assert.ok(emailTemplates.includes('id="hc-agent-templates-panel"'));
assert.ok(ops.includes('.hcops-agent-profile-avatar'));
assert.ok(ops.includes('border-radius:50%'));

// Agent navigation and list controls are responsive; capacity editing is only in Agent Directory.
assert.ok(agents.includes('hc-agent-directory-layout-final-v0269'));
assert.ok(agents.includes('.hc-agent-directory-tools{'));
assert.ok(agents.includes('.hc-agent-table-wrap tbody tr[data-agent-row]'));
assert.ok(agents.includes('grid-template-columns:112px minmax(0,1fr)'));
assert.ok(agents.includes('.hc-agent-menu-portal'));
assert.ok(agents.includes('data-agent-capacity='));
assert.ok(!ops.includes('data-capacity-save'));
assert.ok(!ops.includes('hcops-agent-capacity-edit'));

// Agent sound source is immutable from the agent UI; only mute, volume, test and browser alerts remain.
assert.ok(agentPortal.includes('Sound selected by admin'));
assert.ok(agentPortal.includes('hcFollowupConfirm'));
assert.ok(agentPortal.includes('.hc-followup-dialog'));
assert.ok(agentPortal.includes('@media(max-width:520px)'));
assert.ok(agentPortal.includes("HCAG.alertSound||'urgent'"));
assert.ok(agentPortal.includes('hc_agent_alert_muted_'));
assert.ok(agentPortal.includes('hc_agent_alert_volume_'));
assert.ok(!agentPortal.includes('agentAlertEventPrefs'));
assert.ok(!agentPortal.includes('hc_agent_alert_event_sounds_'));
assert.ok(!agentPortal.includes('hcAgentNewTicketSound'));
assert.ok(!agentPortal.includes('hcAgentReplySound'));
assert.ok(!agentPortal.includes('hcAgentAnnouncementSound'));

// Dashboard recent-ticket cards and My Tickets empty state remain inside their actual body classes.
assert.ok(customerWrapper.includes('hck-page-<?php echo esc_attr(sanitize_html_class($hck_page)); ?>'));
assert.ok(dashboard.includes('Recent Tickets'));
assert.ok(customerCss.includes('.hck-page-dashboard .hck-ticket-list'));
assert.ok(customerCss.includes('.hck-page-dashboard .hck-ticket-row'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-empty>i'));
assert.ok(customerCss.includes('float:none!important'));
assert.ok(customerCss.includes('padding:12px 13px!important'));
assert.ok(myTickets.includes('class="hck-empty"'));

// Star rating previews cumulative stars, commits/animates the choice, is keyboard operable and respects reduced motion.
assert.ok(customerJs.includes("var stars = document.querySelectorAll('.hck-stars .hck-star')"));
assert.ok(customerJs.includes("st.classList.toggle('active', active)"));
assert.ok(customerJs.includes("addEventListener('pointerenter'"));
assert.ok(customerJs.includes("addEventListener('keydown'"));
assert.ok(customerJs.includes("st.classList.add('is-rating-pop')"));
assert.ok(customerCss.includes('@keyframes hck-customer-star-pop'));
assert.ok(customerCss.includes('prefers-reduced-motion:reduce'));

// A pending reopen request is displayed instead of the generic closed-card state.
assert.ok(ticketView.includes("!($reopen_request && $reopen_request->status==='pending')"));
assert.ok(hckAdminCss.includes('.hck-c360-note>div{display:flex'));
assert.ok(hckAdminCss.includes('.hck-admin-card-body.hck-admin-empty{display:flex'));

console.log('PASS: v0.2.69 PDF-directed sorting, responsive settings, admin-controlled sound, email layout and customer interactions.');
