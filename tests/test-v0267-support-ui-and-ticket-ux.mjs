import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const plugin = read(root + 'helpcenter-hck-platform.php');
const ops = read(root + 'helpcenter/admin/operations-console.php');
const controlPanel = read(root + 'helpcenter/admin/control-panel.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const emailHelp = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const emailPage = read(root + 'hck-ticket/admin/operations/email-templates-hck.php');
const adminFinal = read(root + 'helpcenter/assets/css/admin-final.css');
const aiWidget = read(root + 'helpcenter/class-hc-ai.php');
const searchLog = read(root + 'helpcenter/admin/search-log.php');
const login = read(root + 'hck-ticket/customer/login.php');
const hckEmails = read(root + 'hck-ticket/hck-emails.php');
const hckSettings = read(root + 'hck-ticket/admin/settings.php');
const ticketView = read(root + 'hck-ticket/customer/ticket-view.php');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const hckAdminCss = read(root + 'hck-ticket/assets/admin/admin.css');

const pluginVersionForAudit = (plugin.match(/^\s*\* Version:\s*([0-9.]+)/m) || [])[1] || '';
assert.ok(pluginVersionForAudit, 'plugin header version is present');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + pluginVersionForAudit + "')"), 'runtime version matches the header');

// Support Operations: KPI icon, compact edit-in-place quick replies,
// and only one individual HelpCenter capacity editor.
assert.ok(ops.includes('Unassigned actionable work'));
assert.ok(ops.includes('data-kpi="unassigned"'));
assert.ok(ops.includes('fa-solid fa-inbox'));
assert.ok(!ops.includes('.hcops-agent-profile-avatar{'),
  'Support Operations no longer owns duplicate Agent Details profile styling');
assert.ok(controlPanel.includes('.hcp-agent-avatar{') && controlPanel.includes('border-radius:50%'),
  'the canonical Control Panel Agent Directory owns the rounded agent profile/avatar styling');
assert.ok(!ops.includes('data-capacity-input') && !ops.includes('data-capacity-save'));
assert.ok(ops.includes('Manage this agent’s HelpCenter limit in Support Agents'));
assert.ok(ops.includes('data-qr-preview') && ops.includes('data-qr-edit') && ops.includes('data-qr-remove'));
assert.ok(ops.includes("quickReplyRows?.addEventListener('input'"));
assert.ok(ops.includes('.hcops-quick-reply-row-actions{opacity:0'));
assert.ok(ops.includes('@media(hover:none){.hcops-quick-reply-row-actions{opacity:1}}'));

// Agent workspace navigation, directory controls, row layout and floating action menu.
assert.ok(agents.includes('#hc-agents-admin .hc-agents-workspace-nav{position:relative!important'));
assert.ok(agents.includes('#hc-agents-admin .hc-agent-directory-tools{display:grid!important'));
assert.ok(agents.includes('#hc-agents-admin .hc-agent-menu-panel{position:absolute!important'));
assert.ok(agents.includes('#hc-agents-admin .hc-agent-menu[open] .hc-agent-menu-panel{display:grid!important'));
assert.ok(agents.includes("data-agent-capacity=\"'+id+'\""));
assert.ok(agents.includes("task:'capacity'"));
assert.ok(agents.includes('Number.isInteger(capacity)||capacity<1||capacity>500'));
assert.ok(agents.includes("request('hc_agent_manage'"));
assert.ok(agents.includes('@media(max-width:600px)'));

// HelpCenter templates are in the one unified email list and use the HCK accordion row design.
assert.ok(emailHelp.includes('data-hc-template="welcome"'));
assert.ok(emailHelp.includes('data-hc-template="reset"'));
assert.ok(emailHelp.includes('<strong>Agent welcome</strong>'));
assert.ok(emailHelp.includes('<strong>Password reset</strong>'));
assert.ok(emailHelp.includes('hcops-template-summary-icon'));
assert.ok(emailHelp.includes('hcops-template-chevron'));
assert.ok(emailPage.includes('hck-email-templates-stream'));
assert.ok(emailPage.includes('.hcops-email-template-editor>summary{display:flex'));

// Responsive AI/admin styles, support settings switch/nav, search controls and non-sticky
// appearance workspace navigation.
for (const token of [
  '.hc-ai-model-grid{display:grid',
  '.hc-admin-body .hc-ai-model-card[hidden],.hc-admin-body .hc-ai-model-card [hidden]',
  '#hcAiGoldenDataset',
  '#hcAiIndexStatusFilter',
  '.hc-support-settings-nav{position:static',
  '.hc-support-media-master-toggle>input[type="checkbox"]',
  '.hc-support-media-master-toggle + .hc-field-guide',
  '.hc-search-wrap{display:flex',
  '.hc-settings-workspace-nav{position:static!important'
]) assert.ok(adminFinal.includes(token), token);
assert.ok(aiWidget.includes('#hc-ai-root #hc-ai-launch{') && aiWidget.includes('max-width:min(280px,calc(100vw - 28px))'));

// Every Search Analytics table header is an actual sorting control; the shared sorter
// sorts both text and numeric values, and updates accessible sort direction.
assert.ok((searchLog.match(/data-hc-search-sort/g) || []).length >= 14);
assert.ok(searchLog.includes('function sort(button)'));
assert.ok(searchLog.includes("button.dataset.sortDirection==='asc'?'desc':'asc'"));
assert.ok(searchLog.includes("aria-sort')") || searchLog.includes("setAttribute('aria-sort'"));

// Customer login: [hidden] wins against grid display, each nonce field has no duplicate ID,
// and OTP delivery routes through its own editable essential template.
assert.ok(login.includes('.hck-auth-form[hidden],#hckEmailOtpLogin[hidden]{display:none!important}'));
assert.equal((login.match(/wp_nonce_field\('hck_customer_login'/g) || []).length, 4);
assert.ok(login.includes("str_replace(' id=\"hck_customer_login_nonce\"'"), 'WordPress nonce helper output drops the repeated ID while preserving the nonce name');
assert.ok(login.includes("hck_send_template_mail("));
assert.ok(login.includes("'email_customer_login_otp'"));
assert.ok(hckEmails.includes("'email_customer_login_otp'"));
assert.ok(hckEmails.includes("'email_customer_login_otp' => '[{site_name}] Your customer sign-in code'"));
const senderStart = hckEmails.indexOf('function hck_send_template_mail');
const senderEnd = hckEmails.indexOf('\n}', senderStart);
assert.ok(senderStart >= 0 && senderEnd > senderStart);
assert.ok(hckEmails.slice(senderStart, senderEnd).includes("'email_customer_login_otp'"));
assert.ok(hckSettings.includes("'email_customer_login_otp' => array('Customer Sign-in Code (OTP)'"));

// One final closed/resolved card is shown only after the reopen window is unavailable.
assert.ok(ticketView.includes("in_array($ticket->status,array('closed','resolved'),true) && empty($ticket->merged_into) && !$reopen_allowed"));
assert.ok(!ticketView.includes('reopen request period has expired'));
assert.ok((ticketView.match(/class="hck-reopen-card"/g) || []).length <= 1);

// HCK customer ticket cards wrap long subjects, and selected ratings light every prior star.
assert.ok(customerCss.includes('.hck-ticket-content{flex:1 1 auto;min-width:0'));
assert.ok(customerCss.includes('.hck-ticket-subject{max-width:100%;min-width:0'));
assert.ok(customerCss.includes('.hck-stars .hck-star.active,.hck-stars .hck-star.active i{color:#F59E0B!important'));
assert.ok(customerJs.includes("var stars = document.querySelectorAll('.hck-stars .hck-star')"));
assert.ok(customerJs.includes("<= rating && rating > 0"));
assert.ok(customerJs.includes("st.setAttribute('aria-pressed', selected ? 'true' : 'false')"));

// HCK admin empty state, merge selector and Customer 360 notes remain within their cards.
assert.ok(hckAdminCss.includes('.hck-admin-card-body.hck-admin-empty{display:flex'));
assert.ok(hckAdminCss.includes('#hckMergeTarget{display:block;width:100%'));
assert.ok(hckAdminCss.includes('.hck-c360-note>div{display:flex'));

console.log('PASS: v0.2.69 admin, agent, AI, search sorting, HCK email/login, rating and ticket-state UI regressions.');
