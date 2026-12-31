import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const plugin = read(root + 'helpcenter-hck-platform.php');
const ops = read(root + 'helpcenter/admin/operations-console.php');
const agents = read(root + 'helpcenter/admin/operations/agents-manager.php');
const helpEmail = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const supportSettings = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const aiSettings = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const helpSettings = read(root + 'helpcenter/admin/settings.php');
const helpAdminWrapper = read(root + 'helpcenter/admin/wrapper.php');
const adminFinal = read(root + 'helpcenter/assets/css/admin-final.css');
const analytics = read(root + 'helpcenter/admin/search-log.php');
const ticketView = read(root + 'hck-ticket/customer/ticket-view.php');
const myTickets = read(root + 'hck-ticket/customer/my-tickets.php');
const mergeView = read(root + 'hck-ticket/admin/ticket-view.php');
const customerCss = read(root + 'hck-ticket/assets/customer/customer.css');
const customerJs = read(root + 'hck-ticket/assets/customer/customer.js');
const login = read(root + 'hck-ticket/customer/login.php');
const emails = read(root + 'hck-ticket/hck-emails.php');
const hckSettings = read(root + 'hck-ticket/admin/settings.php');
const hckEmailInclude = read(root + 'hck-ticket/admin/operations/email-templates-hck.php');
const hckAdminCss = read(root + 'hck-ticket/assets/admin/admin.css');
const hckAdminWrapper = read(root + 'hck-ticket/admin/wrapper.php');
const customerWrapper = read(root + 'hck-ticket/customer/wrapper.php');

const pluginVersionForAudit = (plugin.match(/^\s*\* Version:\s*([0-9.]+)/m) || [])[1] || '';
assert.ok(pluginVersionForAudit, 'plugin header version is present');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + pluginVersionForAudit + "')"), 'runtime version matches the header');

// Unassigned KPI must always have the reference inbox icon, including older key markup.
assert.ok(ops.includes('data-kpi="unassigned_actionable"'));
assert.ok(ops.includes('fa-solid fa-inbox'));
assert.ok(ops.includes('hcops-kpi-icon-fallback-v0268'));
assert.ok(ops.includes('data-kpi="unassigned"'));

// Agent workspace navigation and directory controls use the real rendered wrappers.
assert.ok(agents.includes('<nav class="hc-agents-workspace-nav"'));
assert.ok(agents.includes('fa-solid fa-user-plus') && agents.includes('fa-solid fa-users'));
assert.ok(agents.includes('grid-template-columns:repeat(5,minmax(0,1fr))!important'));
assert.ok(agents.includes('@media(max-width:680px)'));
assert.ok(agents.includes('#hc-agents-admin .hc-agent-directory-tools{'));
assert.ok(agents.includes('#hc-agents-admin .hc-agent-table-wrap table{'));
assert.ok(agents.includes('.hc-agent-menu-portal{'));
assert.ok(agents.includes('.hc-agent-menu-portal button i{'));

// One editable per-agent HelpCenter limit remains in Agent Directory only.
assert.ok(agents.includes('data-agent-capacity='));
assert.ok(agents.includes("task:'capacity'"));
assert.ok(agents.includes('Number.isInteger(capacity)||capacity<1||capacity>500'));
assert.ok(!ops.includes('data-capacity-save'));
assert.ok(!ops.includes('hc_ops_save_capacity'));
assert.ok(ops.includes('Manage this agent’s HelpCenter limit in Support Agents'));

// Quick replies remain compact previews. Actions appear only on hover/focus, but on touch too.
assert.ok(ops.includes('data-qr-preview'));
assert.ok(ops.includes('data-qr-edit'));
assert.ok(ops.includes('data-qr-remove'));
assert.ok(ops.includes('.hcops-quick-reply-row-actions{opacity:0'));
assert.ok(ops.includes('.hcops-quick-reply-row:hover .hcops-quick-reply-row-actions'));
assert.ok(ops.includes('@media(hover:none){.hcops-quick-reply-row-actions{opacity:1}}'));

// HelpCenter welcome/reset emails are entries in the unified HCK-style list;
// operational follow-up rows retain their icon markup and responsive summary layout.
assert.ok(helpEmail.includes('data-hc-template="welcome"'));
assert.ok(helpEmail.includes('data-hc-template="reset"'));
assert.ok(helpEmail.includes('<strong>Agent welcome</strong>'));
assert.ok(helpEmail.includes('<strong>Password reset</strong>'));
assert.ok(helpEmail.includes('hcops-template-summary-icon'));
assert.ok(helpEmail.includes('fa-solid fa-reply'));
assert.ok(ops.includes('hcops-email-template-summary-icons-final-v0268'));
assert.ok(ops.includes('.hcops-email-template-editor>summary:after{content:none!important;display:none!important}'));
assert.ok(ops.includes('.hcops-email-template-editor>summary .hcops-template-summary-copy{display:grid!important'));

// HelpCenter support navigation has icons; the final style overrides its former sticky strip.
// The attachment master toggle and helper text are aligned against their actual adjacent markup.
assert.ok(supportSettings.includes('fa-solid fa-paperclip'));
assert.ok(supportSettings.includes('fa-solid fa-comments'));
assert.ok(supportSettings.includes('fa-solid fa-clock'));
assert.ok(supportSettings.includes('fa-solid fa-bell'));
assert.ok(supportSettings.includes('fa-solid fa-sliders'));
assert.ok(supportSettings.includes('hcops-helpcenter-general-navigation-and-master-toggle-final'));
assert.ok(supportSettings.includes('position:relative!important;top:auto!important'));
assert.ok(supportSettings.includes('.hc-support-media-master-toggle + .hc-field-guide'));

// AI settings controls/models are compact and reflow without overflowing; inactive providers stay hidden.
assert.ok(aiSettings.includes('hc-ai-knowledge-layout-final-v0268'));
assert.ok(aiSettings.includes('body.hc-admin-body .hc-ai-model-card[hidden]{display:none!important}'));
assert.ok(aiSettings.includes('body.hc-admin-body .hc-ai-model-picker-menu[hidden]{display:none!important}'));
assert.ok(aiSettings.includes('#hcAiScheduleFrequency'));
assert.ok(aiSettings.includes('#hcAiCostPerMillion'));
assert.ok(aiSettings.includes('#hcAiArticleFilter'));
assert.ok(aiSettings.includes('#hcAiExtendedSourceSearch'));
assert.ok(aiSettings.includes('#hcAiGoldenDataset'));
assert.ok(aiSettings.includes('#hcKbHealthRunNow'));
assert.ok(aiSettings.includes('.hc-ai-model-picker-option'));

// Appearance section navigation cannot overlay the intro block.
assert.ok(helpSettings.includes('hc-settings-workspace-layout-final-v0268'));
assert.ok(helpSettings.includes('body.hc-admin-body .hc-settings-workspace-intro'));
assert.ok(helpSettings.includes('clear:both!important'));
assert.ok(adminFinal.includes('.hc-admin-toolbar.hc-articles-search .hc-admin-filters'));
assert.ok(adminFinal.includes('.hc-admin-toolbar.hc-cats-search .hc-search-wrap'));
assert.ok(adminFinal.includes('.hc-admin-toolbar.hc-faqs-search .hc-search-wrap'));

// Search Analytics: all six tables live under the delegated sort root and use sortable controls.
assert.ok(analytics.includes('class="hc-search-analytics"'));
assert.ok((analytics.match(/<table\b/gi) || []).length >= 6);
assert.ok((analytics.match(/data-hc-search-sort/g) || []).length >= 14);
assert.ok(analytics.includes('function sort(button)'));
assert.ok(analytics.includes("setAttribute('aria-sort'"));

// HCK customer tickets: long no-space subjects wrap in both dashboard and My Tickets views.
assert.ok(customerCss.includes('.hck-page-dashboard .hck-ticket-subject,.hck-page-my-tickets .hck-ticket-subject'));
assert.ok(customerCss.includes('overflow-wrap:anywhere!important'));
assert.ok(customerCss.includes('white-space:normal!important'));
assert.ok(myTickets.includes('class="hck-ticket-subject"'));

// Reopen request pending state wins over the generic closed card if its window has expired.
assert.ok(ticketView.includes("!($reopen_request && $reopen_request->status==='pending')"));
assert.equal((ticketView.match(/class="[^"]*hck-reopen-card[^"]*"/g) || []).length, 1);

// Rating interaction selects all stars up to the chosen value and gives them a visible active color.
assert.ok(customerJs.includes("var stars = document.querySelectorAll('.hck-stars .hck-star')"));
assert.ok(customerJs.includes("<= rating && rating > 0"));
assert.ok(customerJs.includes("st.classList.toggle('active', selected)"));
assert.ok(customerCss.includes('.hck-stars .hck-star.active,.hck-stars .hck-star.active i{color:#f59e0b!important'));

// Customer login toggles the two forms and honors hidden even with display:grid styles.
assert.ok(login.includes('.hck-auth-form[hidden],#hckEmailOtpLogin[hidden]{display:none!important}'));
assert.ok(login.includes("password.hidden=mode!=='password';otp.hidden=mode!=='otp'"));
assert.equal((login.match(/wp_nonce_field\('hck_customer_login'/g) || []).length, 4);
assert.ok(login.includes("str_replace(' id=\"hck_customer_login_nonce\"'"));

// Customer sign-in OTP is an editable template in the active HCK Email Templates route,
// and remains essential when optional mail notifications are disabled.
assert.ok(hckEmailInclude.includes("HCK_ADMIN . 'settings.php'"));
assert.ok(hckSettings.includes("'email_customer_login_otp' => array('Customer Sign-in Code (OTP)'"));
assert.ok(emails.includes("'email_customer_login_otp' => $wrap("));
const senderStart = emails.indexOf('function hck_send_template_mail');
const senderEnd = emails.indexOf('\n}', senderStart);
assert.ok(senderStart >= 0 && senderEnd > senderStart);
assert.ok(emails.slice(senderStart, senderEnd).includes("'email_customer_login_otp'"));

// HCK admin merge selector truncates long no-space titles while retaining the original title attribute.
assert.ok(mergeView.includes('$merge_subject_short'));
assert.ok(mergeView.includes('wp_html_excerpt($merge_subject, 72'));
assert.ok(mergeView.includes('title="<?php echo esc_attr($merge_subject); ?>"'));
assert.ok(hckAdminCss.includes('#hckMergeTarget{display:block;width:100%'));
assert.ok(hckAdminCss.includes('.hck-c360-note>div{display:flex'));
assert.ok(hckAdminCss.includes('.hck-admin-card-body.hck-admin-empty{display:flex'));

// Font Awesome is loaded by the actual HelpCenter admin and HCK customer/admin wrappers.
assert.ok(helpAdminWrapper.includes('font-awesome/7.3.1/css/all.min.css'));
assert.ok(hckAdminWrapper.includes('font-awesome/7.3.1/css/all.min.css'));
assert.ok(customerWrapper.includes('font-awesome/7.3.1/css/all.min.css'));

console.log('PASS: v0.2.69 complete UI audit, responsive layouts, Font Awesome markup, capacity ownership, search sorting and HCK ticket/customer interactions.');
