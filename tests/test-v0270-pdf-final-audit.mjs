import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const plugin = read(root + 'helpcenter-hck-platform.php');
const seo = read(root + 'helpcenter/admin/seo-audit.php');
const adminFinal = read(root + 'helpcenter/assets/css/admin-final.css');
const supportSettings = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const email = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const emailPage = read(root + 'hck-ticket/admin/operations/email-templates-hck.php');
const ai = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const controlPanel = read(root + 'helpcenter/admin/control-panel.php');
const agentPortal = read(root + 'helpcenter/class-hc-agent-portal.php');
const aiFrontend = read(root + 'helpcenter/class-hc-ai.php');
const productionUpgrades = read(root + 'helpcenter/class-hc-production-upgrades.php');
const adminJs = read(root + 'helpcenter/assets/js/admin.js');
const searchLog = read(root + 'helpcenter/admin/search-log.php');
const hckAdminCss = read(root + 'hck-ticket/assets/admin/admin.css');
const hckAdminView = read(root + 'hck-ticket/admin/ticket-view.php');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const myTickets = read(root + 'hck-ticket/customer/my-tickets.php');
const customerLogin = read(root + 'hck-ticket/customer/login.php');
const hckSettings = read(root + 'hck-ticket/admin/settings.php');
const portalCss = read(root + 'hck-ticket/assets/customer/customer.css');

const version = (plugin.match(/^ \* Version: ([0-9.]+)$/m) || [])[1];
assert.match(version || '', /^\d+\.\d+\.\d+$/, 'plugin header must contain a stable semantic version');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + version + "')"));

// The duplicate-loader warning remains available on Plugins, but no longer repeats on every admin page.
const noticeAt = plugin.indexOf("add_action('admin_notices'");
assert.ok(noticeAt >= 0);
const noticeBlock = plugin.slice(noticeAt, plugin.indexOf("    });", noticeAt) + 7);
assert.ok(noticeBlock.includes('get_current_screen()'));
assert.ok(noticeBlock.includes("$screen->id !== 'plugins'"));
assert.ok(noticeBlock.includes('is-dismissible'));

// SEO Audit cards now have actual icon markup, not just an unused CSS icon hook.
for (const icon of ['fa-file-lines','fa-folder-tree','fa-triangle-exclamation','fa-code']) {
  assert.ok(seo.includes(icon), 'Missing SEO Audit card icon: ' + icon);
}
assert.ok(adminFinal.includes('.hc-admin-stats .hc-admin-stat-icon'));
assert.ok(adminFinal.includes('v0.2.70: non-sticky settings navigator'));
assert.ok(adminFinal.includes('position:relative!important;top:auto!important'));
assert.ok(adminFinal.includes('.hc-settings-workspace-intro'));
assert.ok(adminFinal.includes('.hc-search-wrap>.hc-search-icon'));
assert.ok(adminFinal.includes('padding:9px 38px 9px 39px!important'));

// Support Settings jump links duplicated the parent Support Operations navigation.
// The nav is a sibling of the settings form, so this selector must target it directly.
assert.ok(supportSettings.includes('.hcops-app .hc-support-settings-nav{display:none!important}'));
assert.ok(supportSettings.includes('hcops-support-settings-compact-v0270'));
assert.ok(supportSettings.includes('hc-support-media-master-toggle'));
assert.ok(supportSettings.includes('hc-support-size-fields'));
assert.ok(supportSettings.includes('hc-support-notification-grid'));
assert.ok(supportSettings.includes('max-width:1160px!important'));
assert.ok(supportSettings.includes('@media(max-width:720px)'));

// HelpCenter welcome/reset and operational emails are entries in the shared HCK-style template list.
assert.ok(email.includes('id="hc-agent-template-form"'));
assert.ok(email.includes('data-hc-template="welcome"'));
assert.ok(email.includes('data-hc-template="reset"'));
assert.ok(email.includes('<strong>Agent welcome</strong>'));
assert.ok(email.includes('<strong>Password reset</strong>'));
assert.ok(email.includes('Pending email follow-up · reply'));
assert.ok(email.includes('Pending email follow-up · attachment'));
assert.ok(email.includes('hcops-template-summary-icon'));
assert.ok(email.includes('hcops-template-summary-copy'));
assert.ok(email.includes('hcops-template-chevron'));
assert.ok(emailPage.includes('hck-email-templates-stream'));
assert.ok(emailPage.includes('.hcops-email-template-editor>summary'));
assert.ok(emailPage.includes('min-height:60px'));
assert.ok(emailPage.includes('@media(max-width:680px)'));

// AI model and index controls have bounded desktop grids and stacked mobile controls.
assert.ok(ai.includes('hc-ai-controls-compact-v0270'));
assert.ok(ai.includes('grid-template-columns:repeat(3,minmax(0,1fr))!important'));
for (const id of [
 'hcAiScheduleFrequency','hcAiCostPerMillion','hcAiArticleFilter','hcAiIndexStatusFilter',
 'hcAiArticleCategory','hcAiIndexRefresh','hcAiExtendedSourceType','hcAiExtendedSourceSearch',
 'hcAiExtendedSourceStatus','hcAiFeedbackCalibrationDays','hcAiRagReviewDays','hcAiGoldenDataset'
]) assert.ok(ai.includes(id), 'Expected AI control missing: ' + id);
assert.ok(ai.includes(':has(#hcAiArticleFilter)'));
assert.ok(ai.includes(':has(#hcAiExtendedSourceType)'));
assert.ok(ai.includes(':has(#hcAiRagReviewDays)'));
assert.ok(ai.includes('grid-template-columns:minmax(0,1fr)!important'));
assert.ok(ai.includes('@media(max-width:680px)'));

// Agent navigation is responsive, directory search/filter/menu are styled, and the capacity editor is single-source.
assert.ok(agents.includes('hc-agents-workspace-nav'));
assert.ok(agents.includes('hc-agent-directory-tools'));
assert.ok(agents.includes('id="hc-agent-directory-search"'));
assert.ok(agents.includes('hc-agent-directory-filters'));
assert.ok(agents.includes('hc-agent-menu-portal'));
assert.ok(agents.includes('data-agent-capacity='));
assert.ok(!operations.includes('hcops-agent-profile-avatar'),
  'Support Operations no longer includes the duplicate Agent Details profile style');
assert.ok(controlPanel.includes('.hcp-agent-avatar') && controlPanel.includes('border-radius:50%'),
  'the canonical Control Panel directory retains the rounded profile avatar');
assert.ok(!operations.includes('data-agent-capacity='));
assert.ok(!operations.includes('data-capacity-save'));

// Quick replies stay compact and reveal actions on hover/focus; touch has visible actions.
assert.ok(operations.includes('.hcops-quick-reply-row-actions{opacity:0'));
assert.ok(operations.includes('.hcops-quick-reply-row:hover .hcops-quick-reply-row-actions'));
assert.ok(operations.includes('@media(hover:none){.hcops-quick-reply-row-actions{opacity:1}}'));

// Workload and KB Health cards retain their icons; no-findings is not a blank card.
assert.ok(operations.includes('hcops-kpi-icon-fallback-v0268'));
assert.ok(operations.includes('data-kpi="unassigned"'));
assert.ok(operations.includes('fa-inbox'));
assert.ok(productionUpgrades.includes('fa-circle-check'));
assert.ok(productionUpgrades.includes('hcops-kb-health-actions'));

// Agents cannot override the administrator's configured alert sound.
assert.ok(agentPortal.includes('HCAG.alertSound'));
assert.ok(agentPortal.includes('hcAgentSoundEnabled'));
assert.ok(agentPortal.includes('hcAgentAlertVolume'));
assert.ok(agentPortal.includes('hcAgentTestAlert'));
assert.ok(!agentPortal.includes('agentAlertEventPrefs'));
assert.ok(!agentPortal.includes('hcAgentNewTicketSound'));
assert.ok(!agentPortal.includes('hcAgentReplySound'));
assert.ok(!agentPortal.includes('hcAgentAnnouncementSound'));

// Chat launcher, unread badge and responsive position are already implemented and preserved.
assert.ok(aiFrontend.includes('id="hc-ai-launch"'));
assert.ok(aiFrontend.includes('#hc-ai-root #hc-ai-launch:hover'));
assert.ok(aiFrontend.includes('.hc-ai-unread-badge'));
assert.ok(aiFrontend.includes('@media(max-width:700px)'));

// Sorting keeps supported server aliases and does not steal Search Log's independent sorter.
assert.ok(adminJs.includes('var sortAliases'));
assert.ok(adminJs.includes('if (table.closest(\'.hc-search-analytics\')) return;'));
assert.ok(searchLog.includes('hc-search-analytics-sort-v1'));
assert.ok(searchLog.includes('data-hc-search-sort'));

// HCK customer login switches between password and email-code panels; OTP template is editable.
assert.ok(customerLogin.includes('data-auth-mode="password"'));
assert.ok(customerLogin.includes('data-auth-mode="otp"'));
assert.ok(customerLogin.includes('password.hidden=mode!==\'password\''));
assert.ok(customerLogin.includes('otp.hidden=mode!==\'otp\''));
assert.ok(customerLogin.includes('.hck-auth-form[hidden]'));
assert.ok(hckSettings.includes('email_customer_login_otp'));
assert.ok(hckSettings.includes('Email Templates'));

// HCK admin read-only, merge selector and C360 note layouts are responsive.
assert.ok(hckAdminView.includes('hck-admin-card-body hck-admin-empty'));
assert.ok(hckAdminView.includes('hckMergeTarget'));
assert.ok(hckAdminCss.includes('.hck-admin-card-body.hck-admin-empty'));
assert.ok(hckAdminCss.includes('#hckMergeTarget'));
assert.ok(hckAdminCss.includes('.hck-c360-note'));
assert.ok(hckAdminCss.includes('overflow-wrap:anywhere'));

// Customer My Tickets empty state and cards are centered and padded; closed/reopen branches are present.
assert.ok(myTickets.includes('hck-empty'));
assert.ok(myTickets.includes('hck-ticket-row'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-empty'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-ticket-row'));
assert.ok(customerCss.includes('.hck-page-my-tickets .hck-ticket-list'));
assert.ok(hckAdminView.includes('hck-admin-card-body hck-admin-empty'));

// Star rating previews cumulative prior stars, animates selected stars and respects reduced motion.
assert.ok(customerJs.includes('function previewRating(rating)'));
assert.ok(customerJs.includes("addEventListener('mouseenter'"));
assert.ok(customerJs.includes('is-hovered'));
assert.ok(customerJs.includes('is-selected-pop'));
assert.ok(customerCss.includes('@keyframes hckRatingStarPop'));
assert.ok(customerCss.includes('prefers-reduced-motion:reduce'));

// Follow-up modal is the existing structured workflow, with its desktop/mobile style.
assert.ok(agentPortal.includes('hc-followup-modal-v151'));
assert.ok(agentPortal.includes('hc-followup-transfer-list'));
assert.ok(agentPortal.includes('hc-followup-warning'));
assert.ok(agentPortal.includes('@media(max-width:600px)'));

// Style/script wrappers introduced by this patch must remain balanced.
for (const [name, source] of Object.entries({adminFinal, supportSettings, email, ai, agents, operations})) {
  assert.equal((source.match(/<style\b/gi) || []).length, (source.match(/<\/style>/gi) || []).length, name + ' style tags must be balanced');
  assert.equal((source.match(/<script\b/gi) || []).length, (source.match(/<\/script>/gi) || []).length, name + ' script tags must be balanced');
}

console.log('PASS: v0.2.70 final PDF/pasted-brief completion audit.');
