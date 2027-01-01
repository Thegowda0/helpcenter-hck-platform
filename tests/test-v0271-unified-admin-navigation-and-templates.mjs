import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';

const plugin = read(root + 'helpcenter-hck-platform.php');
const rewrite = read(root + 'helpcenter/class-hc-rewrite.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const helpcenterWrapper = read(root + 'helpcenter/admin/wrapper.php');
const hckRewrite = read(root + 'hck-ticket/hck-rewrite.php');
const hckLoader = read(root + 'hck-ticket/hck-loader.php');
const hckWrapper = read(root + 'hck-ticket/admin/wrapper.php');
const hckSettings = read(root + 'hck-ticket/admin/settings.php');
const hckEmailPage = read(root + 'hck-ticket/admin/operations/email-templates-hck.php');
const helpcenterTemplate = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const templateData = read(root + 'helpcenter/admin/operations/email-template-data.php');
const agentsManager = read(root + 'helpcenter/admin/operations/agents-manager.php');
const articleList = read(root + 'helpcenter/admin/articles-list.php');
const adminCss = read(root + 'helpcenter/assets/css/admin-final.css');
const aiKnowledge = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const helpcenterGeneral = read(root + 'helpcenter/admin/operations/config-helpcenter-general.php');
const webPush = read(root + 'helpcenter/admin/web-push.php');
const changelog = read(root + 'CHANGELOG.md');

const version = (plugin.match(/^ \* Version: ([0-9.]+)$/m) || [])[1];
assert.equal(version, '0.2.74');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '" + version + "')"));

// Direct Support Operations routes are registered and survive the early bootstrap fallback.
assert.ok(rewrite.includes("add_rewrite_rule('^control-panel/?assert.ok(rewrite.includes("add_rewrite_rule('^support-operations/([a-z0-9-]+(?:\\/[a-z0-9-]+)?)/?$'"));
assert.ok(rewrite.includes("'index.php?hc_page=support-operations-console&hc_ops_section=$matches[1]'"));
assert.ok(rewrite.includes("$vars[] = 'hc_ops_section';"));
assert.ok(rewrite.includes("get_option('hc_support_command_rewrite_version') !== 'control-panel-shell-1'"));
assert.ok(rewrite.includes("update_option('hc_support_command_rewrite_version', 'control-panel-shell-1', false)"));
const matcherStart = plugin.indexOf('function hc_platform_support_operations_is_request()');
const matcherEnd = plugin.indexOf("if (!function_exists('hc_platform_support_operations_request_fallback'))", matcherStart);
assert.ok(matcherStart >= 0 && matcherEnd > matcherStart);
assert.ok(plugin.slice(matcherStart, matcherEnd).trimEnd().endsWith("}\n}"), 'route matcher and its function_exists guard must both close');
assert.ok(plugin.includes("set_query_var('hc_ops_section', $section_path)"));
assert.ok(plugin.includes("$query->set('hc_ops_section', $section_path)"));

// Primary, nested, and internal Support Operations navigation use clean paths, not hash tabs.
for (const route of [
  '/support-operations/tickets/','/control-panel/','/control-panel/agent-directory/','/support-operations/workload/',
  '/support-operations/sla/','/support-operations/performance/team/',
  '/support-operations/performance/hck-csat/','/support-operations/configuration/ai/',
  '/support-operations/configuration/ably/','/support-operations/history/helpcenter/',
  '/support-operations/history/hck/','/support-operations/bot/','/support-operations/indexing/',
  '/support-operations/training/','/support-operations/ai-analytics/','/support-operations/kb-health/',
  '/support-operations/quick-replies/','/support-operations/email-templates/','/support-operations/general/'
]) assert.ok(operations.includes(route), 'Missing Support Operations destination: ' + route);
assert.ok(operations.includes('data-initial-section="<?php echo esc_attr($hcops_initial_section); ?>"'));
assert.ok(operations.includes('data-initial-subsection="<?php echo esc_attr($hcops_initial_subsection); ?>"'));
assert.ok(operations.includes("var initial=root.dataset.initialSection||'overview'"));
assert.ok(operations.includes('function setNestedView('));
assert.ok(!operations.includes('var currentHash='));
assert.ok(!operations.includes("history.replaceState(null,'','#"));
assert.ok(operations.includes('#hc-ai-tab-') && operations.includes('window.history.replaceState(null,document.title,window.location.pathname+window.location.search)'), 'known stale AI tab fragments are stripped while clean routes remain canonical');
assert.ok(!operations.includes('data-ops-tab="email"'));
assert.ok(!operations.includes('id="hcops-email-panel"'));
assert.ok(!operations.includes('data-email-view'));
for (const category of ['experience','ticket-setup','automation','files','notifications']) assert.ok(operations.includes('data-general-view="'+category+'"'));
assert.ok(operations.includes('hcops-general-settings-unified-v0273'));
assert.ok(!operations.includes('hcops-eyebrow'));
assert.ok(!operations.includes('SERVICE LEVEL MONITORING'));
assert.ok(!helpcenterGeneral.includes('HELP CENTER GENERAL'));
assert.ok(!webPush.includes('CUSTOMER EXPERIENCE'));
assert.ok(!aiKnowledge.includes('CHAT EXPERIENCE'));
assert.ok(aiKnowledge.includes('LIVE PREVIEW'));
assert.ok(!operations.includes('hcops-nav-external'));
assert.ok(!operations.includes("home_url('/ticket/admin/email-templates/')"));

// Old HelpCenter and HCK links are redirected to real paths, not fragment URLs.
assert.ok(!helpcenterWrapper.includes('support-operations/#'));
assert.ok(!hckWrapper.includes('support-operations/#'));
assert.ok(hckWrapper.includes("home_url('/support-operations/email-templates/')"));
assert.ok(!hckWrapper.includes("home_url('/ticket/admin/email-templates/')"));
assert.ok(hckRewrite.includes("index.php?hck_page=admin-email-templates"));
assert.ok(hckLoader.includes("'admin-email-templates'"));
assert.ok(hckLoader.includes("$legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla'), true)"));
assert.ok(!hckLoader.includes("$legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla','admin-email-templates')"));

// General Settings is rebuilt as one topic-based workspace, not a product stack.
const generalPanelStart = operations.indexOf('id="hcops-general-panel"');
const generalPanelEnd = operations.indexOf('class="hcops-footer-note"', generalPanelStart);
const generalPanel = operations.slice(generalPanelStart, generalPanelEnd);
for (const category of ['experience','ticket-setup','automation','files','notifications']) {
  assert.ok(generalPanel.includes('data-general-view="'+category+'"'), 'Missing category tab: '+category);
  assert.ok(generalPanel.includes('data-general-content="'+category+'"'), 'Missing category panel: '+category);
}
assert.ok(generalPanel.includes('id="hcops-general-source"'));
assert.ok(generalPanel.includes("include HC_PATH . 'admin/operations/config-helpcenter-general.php'"));
assert.ok(generalPanel.includes("include HCK_ADMIN . 'operations/config-hck-general.php'"));
assert.ok(generalPanel.includes('hcops-general-settings-unified-v0273'));
assert.ok(operations.includes('.hcops-general-workspace{'));
assert.ok(operations.includes('.hcops-general-nav button.is-active'));
assert.ok(operations.includes('.hcops-general-setting-card'));

// The requested route and nested routes are active in the initial HTML, before JavaScript executes.
assert.ok(operations.includes("data-ops-panel=\"email-templates\""));
assert.ok(operations.includes("$hcops_initial_section === 'tickets' ? ' is-active' : ''"));
assert.ok(operations.includes("$hcops_initial_section === 'overview' ? '' : ' hidden'"));
assert.ok(operations.includes("$hcops_initial_subsection === 'hck' ? '' : ' hidden'"));

// The combined HCK-designed email studio is mounted inside Support Operations.
assert.ok(operations.includes("include HCK_ADMIN . 'operations/email-templates-hck.php'"));
assert.ok(operations.includes('id="hcops-email-templates-panel"'));
assert.ok(operations.includes("'email-templates':'Email templates'"));
assert.ok(hckEmailPage.includes('<h1>Email Templates</h1>'));
assert.ok(hckEmailPage.includes("$hcops_hck_settings_section = 'email';"));
assert.equal((hckEmailPage.match(/include HCK_ADMIN \. 'settings\.php'/g) || []).length, 1);
assert.ok(hckEmailPage.includes("require_once HC_PATH . 'admin/operations/email-template-data.php'"));
assert.ok(hckEmailPage.includes("include HC_PATH . 'admin/operations/email-templates-helpcenter.php'"));
assert.ok(hckEmailPage.includes('hck-email-templates-stream'));
assert.ok(!hckEmailPage.includes('hck-email-templates-group'));
assert.ok(!hckEmailPage.includes('HCK Ticket email settings'));
assert.ok(!hckEmailPage.includes('HelpCenter email settings'));
assert.ok(helpcenterTemplate.includes('data-hc-template="welcome"'));
assert.ok(helpcenterTemplate.includes('data-hc-template="reset"'));
assert.ok(helpcenterTemplate.includes('class="hcops-email-template-editor"'));
assert.ok(!helpcenterTemplate.includes('Email template studio'));
assert.ok(!helpcenterTemplate.includes('HelpCenter support email templates'));
assert.ok(helpcenterTemplate.includes('hcops-template-actions'));
assert.ok(helpcenterTemplate.includes('Reset to Default'));
assert.ok(operations.includes('id="hcops-general-save-all"'));
assert.equal((operations.match(/id="hcops-general-save-all"/g)||[]).length,1);
assert.ok(operations.includes('hcActions.hidden=true;') && operations.includes('hckActions.hidden=true;'));
assert.ok(operations.includes('hcForm.requestSubmit(hcSubmit);hckForm.requestSubmit(hckSubmit);'));
assert.ok(operations.includes('if(!staticSettingsRoute)'));
assert.ok(operations.includes('.hcops-general-content-grid{display:block;columns:2;'));
assert.ok(operations.includes('@media(max-width:820px)'));
assert.ok(fs.readFileSync(new URL('../helpcenter-hck-platform/helpcenter/assets/js/admin.js', import.meta.url), 'utf8').includes("system: 'helpcenter'"));
assert.ok(fs.readFileSync(new URL('../helpcenter-hck-platform/hck-ticket/assets/admin/admin.js', import.meta.url), 'utf8').includes("system: 'hck'"));
assert.ok(hckEmailPage.includes("current_user_can('manage_options')"));
assert.ok(hckSettings.includes("array('automation','all')"));
assert.ok(hckSettings.includes("$hck_settings_section === 'email'"));
assert.ok(hckSettings.includes('id="hckSettingsForm"'));
assert.ok(hckSettings.includes('id="hckEmailSettingsForm"'));
assert.ok(hckSettings.includes('email_customer_login_otp'));

// Shared HelpCenter template settings retain the existing option keys, form nonce and sanitization.
for (const option of [
  'hc_escalation_agent_welcome_subject','hc_escalation_agent_welcome_body',
  'hc_escalation_reset_subject','hc_escalation_reset_body',
  'hc_escalation_pending_reply_subject','hc_escalation_pending_reply_body',
  'hc_escalation_pending_attachment_subject','hc_escalation_pending_attachment_body',
  'hc_escalation_side_start_subject','hc_escalation_side_start_body',
  'hc_escalation_side_reply_subject','hc_escalation_side_reply_body',
  'hc_contact_templates_enabled','hc_contact_customer_subject_template',
  'hc_contact_customer_body_template','hc_contact_admin_subject_template','hc_contact_admin_body_template'
]) assert.ok(templateData.includes(option), 'Missing legacy HelpCenter template option: ' + option);
assert.ok(templateData.includes("check_admin_referer('hc_agent_email_templates')"));
assert.ok(templateData.includes("current_user_can('manage_options') && isset($_POST['hc_agent_email_templates'])"));
assert.ok(templateData.includes("substr($field,-8)==='_subject'"));
assert.ok(templateData.includes('wp_kses_post(wp_unslash($_POST[$field] ?? \'\'))'));
assert.ok(helpcenterTemplate.includes('id="hc-agent-template-form"'));
assert.ok(helpcenterTemplate.includes("wp_nonce_field('hc_agent_email_templates')"));
assert.ok(agentsManager.includes("require_once HC_PATH . 'admin/operations/email-template-data.php'"));
assert.ok(agentsManager.includes("if (!current_user_can('manage_options')) return;"));

// Knowledge Base contextual links are only revealed when the parent section is active.
assert.ok(helpcenterWrapper.includes('class="hc-admin-nav-submenu"'));
assert.ok(helpcenterWrapper.includes("<?php echo $active ? '' : 'hidden'; ?>"));
for (const label of ["'label'=>'Articles'","'label'=>'Categories'","'label'=>'FAQs'","'label'=>'Popular'"]) {
  assert.ok(helpcenterWrapper.includes(label), 'Missing Knowledge Base child: ' + label);
}
assert.ok(!helpcenterWrapper.includes("'label'=>'Revisions'"));
assert.ok(adminCss.includes('.hc-admin-nav-submenu[hidden]{display:none!important}'));
assert.ok(adminCss.includes('.hc-admin-nav-submenu a.active'));

// The New Article action and the article table have narrow, page-scoped responsive styling.
assert.ok(articleList.includes('hc-admin-btn-sm hc-articles-create-button'));
assert.ok(articleList.includes('hc-admin-card-body hc-flush hc-articles-table-wrap'));
assert.ok(articleList.includes('hc-admin-table hc-articles-table'));
assert.ok(adminCss.includes('.hc-admin-body .hc-articles-create-button'));
assert.ok(adminCss.includes('table.hc-articles-table th'));
assert.ok(adminCss.includes('table.hc-articles-table .hc-kb-sort-button'));
assert.ok(adminCss.includes('@media(max-width:640px)'));
assert.ok(adminCss.includes('min-width:780px'));

// The CSS comment no longer leaks into the rendered AI settings page.
assert.ok(!aiKnowledge.includes('/* v0.2.68: compact AI indexing controls and provider/model selection cards */'));
assert.ok(aiKnowledge.includes('<style id="hc-ai-knowledge-layout-final-v0268">'));
assert.ok(changelog.includes('## 0.2.73 — Unified email library and single General Settings save'));

for (const [name, source] of Object.entries({operations, hckEmailPage, helpcenterTemplate, templateData, adminCss, helpcenterGeneral, webPush})) {
  assert.equal((source.match(/<style\b/gi) || []).length, (source.match(/<\/style>/gi) || []).length, name + ' style tags must be balanced');
  assert.equal((source.match(/<script\b/gi) || []).length, (source.match(/<\/script>/gi) || []).length, name + ' script tags must be balanced');
}

console.log('PASS: v0.2.73 unified email library, single settings save, and direct Support Operations navigation.');
"));
assert.ok(rewrite.includes('hc_control_panel_route=$matches[1]'));
assert.ok(rewrite.includes("$vars[] = 'hc_control_panel_route';"));
assert.ok(rewrite.includes("add_rewrite_rule('^support-operations/([a-z0-9-]+(?:\\/[a-z0-9-]+)?)/?$'"));
assert.ok(rewrite.includes("'index.php?hc_page=support-operations-console&hc_ops_section=$matches[1]'"));
assert.ok(rewrite.includes("$vars[] = 'hc_ops_section';"));
assert.ok(rewrite.includes("get_option('hc_support_command_rewrite_version') !== 'control-panel-shell-1'"));
assert.ok(rewrite.includes("update_option('hc_support_command_rewrite_version', 'control-panel-shell-1', false)"));
const matcherStart = plugin.indexOf('function hc_platform_support_operations_is_request()');
const matcherEnd = plugin.indexOf("if (!function_exists('hc_platform_support_operations_request_fallback'))", matcherStart);
assert.ok(matcherStart >= 0 && matcherEnd > matcherStart);
assert.ok(plugin.slice(matcherStart, matcherEnd).trimEnd().endsWith("}\n}"), 'route matcher and its function_exists guard must both close');
assert.ok(plugin.includes("set_query_var('hc_ops_section', $section_path)"));
assert.ok(plugin.includes("$query->set('hc_ops_section', $section_path)"));

// Primary, nested, and internal Support Operations navigation use clean paths, not hash tabs.
for (const route of [
  '/support-operations/tickets/','/control-panel/','/control-panel/agent-directory/','/support-operations/workload/',
  '/support-operations/sla/','/support-operations/performance/team/',
  '/support-operations/performance/hck-csat/','/support-operations/configuration/ai/',
  '/support-operations/configuration/ably/','/support-operations/history/helpcenter/',
  '/support-operations/history/hck/','/support-operations/bot/','/support-operations/indexing/',
  '/support-operations/training/','/support-operations/ai-analytics/','/support-operations/kb-health/',
  '/support-operations/quick-replies/','/support-operations/email-templates/','/support-operations/general/'
]) assert.ok(operations.includes(route), 'Missing Support Operations destination: ' + route);
assert.ok(operations.includes('data-initial-section="<?php echo esc_attr($hcops_initial_section); ?>"'));
assert.ok(operations.includes('data-initial-subsection="<?php echo esc_attr($hcops_initial_subsection); ?>"'));
assert.ok(operations.includes("var initial=root.dataset.initialSection||'overview'"));
assert.ok(operations.includes('function setNestedView('));
assert.ok(!operations.includes('var currentHash='));
assert.ok(!operations.includes("history.replaceState(null,'','#"));
assert.ok(operations.includes('#hc-ai-tab-') && operations.includes('window.history.replaceState(null,document.title,window.location.pathname+window.location.search)'), 'known stale AI tab fragments are stripped while clean routes remain canonical');
assert.ok(!operations.includes('data-ops-tab="email"'));
assert.ok(!operations.includes('id="hcops-email-panel"'));
assert.ok(!operations.includes('data-email-view'));
for (const category of ['experience','ticket-setup','automation','files','notifications']) assert.ok(operations.includes('data-general-view="'+category+'"'));
assert.ok(operations.includes('hcops-general-settings-unified-v0273'));
assert.ok(!operations.includes('hcops-eyebrow'));
assert.ok(!operations.includes('SERVICE LEVEL MONITORING'));
assert.ok(!helpcenterGeneral.includes('HELP CENTER GENERAL'));
assert.ok(!webPush.includes('CUSTOMER EXPERIENCE'));
assert.ok(!aiKnowledge.includes('CHAT EXPERIENCE'));
assert.ok(aiKnowledge.includes('LIVE PREVIEW'));
assert.ok(!operations.includes('hcops-nav-external'));
assert.ok(!operations.includes("home_url('/ticket/admin/email-templates/')"));

// Old HelpCenter and HCK links are redirected to real paths, not fragment URLs.
assert.ok(!helpcenterWrapper.includes('support-operations/#'));
assert.ok(!hckWrapper.includes('support-operations/#'));
assert.ok(hckWrapper.includes("home_url('/support-operations/email-templates/')"));
assert.ok(!hckWrapper.includes("home_url('/ticket/admin/email-templates/')"));
assert.ok(hckRewrite.includes("index.php?hck_page=admin-email-templates"));
assert.ok(hckLoader.includes("'admin-email-templates'"));
assert.ok(hckLoader.includes("$legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla'), true)"));
assert.ok(!hckLoader.includes("$legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla','admin-email-templates')"));

// General Settings is rebuilt as one topic-based workspace, not a product stack.
const generalPanelStart = operations.indexOf('id="hcops-general-panel"');
const generalPanelEnd = operations.indexOf('class="hcops-footer-note"', generalPanelStart);
const generalPanel = operations.slice(generalPanelStart, generalPanelEnd);
for (const category of ['experience','ticket-setup','automation','files','notifications']) {
  assert.ok(generalPanel.includes('data-general-view="'+category+'"'), 'Missing category tab: '+category);
  assert.ok(generalPanel.includes('data-general-content="'+category+'"'), 'Missing category panel: '+category);
}
assert.ok(generalPanel.includes('id="hcops-general-source"'));
assert.ok(generalPanel.includes("include HC_PATH . 'admin/operations/config-helpcenter-general.php'"));
assert.ok(generalPanel.includes("include HCK_ADMIN . 'operations/config-hck-general.php'"));
assert.ok(generalPanel.includes('hcops-general-settings-unified-v0273'));
assert.ok(operations.includes('.hcops-general-workspace{'));
assert.ok(operations.includes('.hcops-general-nav button.is-active'));
assert.ok(operations.includes('.hcops-general-setting-card'));

// The requested route and nested routes are active in the initial HTML, before JavaScript executes.
assert.ok(operations.includes("data-ops-panel=\"email-templates\""));
assert.ok(operations.includes("$hcops_initial_section === 'tickets' ? ' is-active' : ''"));
assert.ok(operations.includes("$hcops_initial_section === 'overview' ? '' : ' hidden'"));
assert.ok(operations.includes("$hcops_initial_subsection === 'hck' ? '' : ' hidden'"));

// The combined HCK-designed email studio is mounted inside Support Operations.
assert.ok(operations.includes("include HCK_ADMIN . 'operations/email-templates-hck.php'"));
assert.ok(operations.includes('id="hcops-email-templates-panel"'));
assert.ok(operations.includes("'email-templates':'Email templates'"));
assert.ok(hckEmailPage.includes('<h1>Email Templates</h1>'));
assert.ok(hckEmailPage.includes("$hcops_hck_settings_section = 'email';"));
assert.equal((hckEmailPage.match(/include HCK_ADMIN \. 'settings\.php'/g) || []).length, 1);
assert.ok(hckEmailPage.includes("require_once HC_PATH . 'admin/operations/email-template-data.php'"));
assert.ok(hckEmailPage.includes("include HC_PATH . 'admin/operations/email-templates-helpcenter.php'"));
assert.ok(hckEmailPage.includes('hck-email-templates-stream'));
assert.ok(!hckEmailPage.includes('hck-email-templates-group'));
assert.ok(!hckEmailPage.includes('HCK Ticket email settings'));
assert.ok(!hckEmailPage.includes('HelpCenter email settings'));
assert.ok(helpcenterTemplate.includes('data-hc-template="welcome"'));
assert.ok(helpcenterTemplate.includes('data-hc-template="reset"'));
assert.ok(helpcenterTemplate.includes('class="hcops-email-template-editor"'));
assert.ok(!helpcenterTemplate.includes('Email template studio'));
assert.ok(!helpcenterTemplate.includes('HelpCenter support email templates'));
assert.ok(helpcenterTemplate.includes('hcops-template-actions'));
assert.ok(helpcenterTemplate.includes('Reset to Default'));
assert.ok(operations.includes('id="hcops-general-save-all"'));
assert.equal((operations.match(/id="hcops-general-save-all"/g)||[]).length,1);
assert.ok(operations.includes('hcActions.hidden=true;') && operations.includes('hckActions.hidden=true;'));
assert.ok(operations.includes('hcForm.requestSubmit(hcSubmit);hckForm.requestSubmit(hckSubmit);'));
assert.ok(operations.includes('if(!staticSettingsRoute)'));
assert.ok(operations.includes('.hcops-general-content-grid{display:block;columns:2;'));
assert.ok(operations.includes('@media(max-width:820px)'));
assert.ok(fs.readFileSync(new URL('../helpcenter-hck-platform/helpcenter/assets/js/admin.js', import.meta.url), 'utf8').includes("system: 'helpcenter'"));
assert.ok(fs.readFileSync(new URL('../helpcenter-hck-platform/hck-ticket/assets/admin/admin.js', import.meta.url), 'utf8').includes("system: 'hck'"));
assert.ok(hckEmailPage.includes("current_user_can('manage_options')"));
assert.ok(hckSettings.includes("array('automation','all')"));
assert.ok(hckSettings.includes("$hck_settings_section === 'email'"));
assert.ok(hckSettings.includes('id="hckSettingsForm"'));
assert.ok(hckSettings.includes('id="hckEmailSettingsForm"'));
assert.ok(hckSettings.includes('email_customer_login_otp'));

// Shared HelpCenter template settings retain the existing option keys, form nonce and sanitization.
for (const option of [
  'hc_escalation_agent_welcome_subject','hc_escalation_agent_welcome_body',
  'hc_escalation_reset_subject','hc_escalation_reset_body',
  'hc_escalation_pending_reply_subject','hc_escalation_pending_reply_body',
  'hc_escalation_pending_attachment_subject','hc_escalation_pending_attachment_body',
  'hc_escalation_side_start_subject','hc_escalation_side_start_body',
  'hc_escalation_side_reply_subject','hc_escalation_side_reply_body',
  'hc_contact_templates_enabled','hc_contact_customer_subject_template',
  'hc_contact_customer_body_template','hc_contact_admin_subject_template','hc_contact_admin_body_template'
]) assert.ok(templateData.includes(option), 'Missing legacy HelpCenter template option: ' + option);
assert.ok(templateData.includes("check_admin_referer('hc_agent_email_templates')"));
assert.ok(templateData.includes("current_user_can('manage_options') && isset($_POST['hc_agent_email_templates'])"));
assert.ok(templateData.includes("substr($field,-8)==='_subject'"));
assert.ok(templateData.includes('wp_kses_post(wp_unslash($_POST[$field] ?? \'\'))'));
assert.ok(helpcenterTemplate.includes('id="hc-agent-template-form"'));
assert.ok(helpcenterTemplate.includes("wp_nonce_field('hc_agent_email_templates')"));
assert.ok(agentsManager.includes("require_once HC_PATH . 'admin/operations/email-template-data.php'"));
assert.ok(agentsManager.includes("if (!current_user_can('manage_options')) return;"));

// Knowledge Base contextual links are only revealed when the parent section is active.
assert.ok(helpcenterWrapper.includes('class="hc-admin-nav-submenu"'));
assert.ok(helpcenterWrapper.includes("<?php echo $active ? '' : 'hidden'; ?>"));
for (const label of ["'label'=>'Articles'","'label'=>'Categories'","'label'=>'FAQs'","'label'=>'Popular'"]) {
  assert.ok(helpcenterWrapper.includes(label), 'Missing Knowledge Base child: ' + label);
}
assert.ok(!helpcenterWrapper.includes("'label'=>'Revisions'"));
assert.ok(adminCss.includes('.hc-admin-nav-submenu[hidden]{display:none!important}'));
assert.ok(adminCss.includes('.hc-admin-nav-submenu a.active'));

// The New Article action and the article table have narrow, page-scoped responsive styling.
assert.ok(articleList.includes('hc-admin-btn-sm hc-articles-create-button'));
assert.ok(articleList.includes('hc-admin-card-body hc-flush hc-articles-table-wrap'));
assert.ok(articleList.includes('hc-admin-table hc-articles-table'));
assert.ok(adminCss.includes('.hc-admin-body .hc-articles-create-button'));
assert.ok(adminCss.includes('table.hc-articles-table th'));
assert.ok(adminCss.includes('table.hc-articles-table .hc-kb-sort-button'));
assert.ok(adminCss.includes('@media(max-width:640px)'));
assert.ok(adminCss.includes('min-width:780px'));

// The CSS comment no longer leaks into the rendered AI settings page.
assert.ok(!aiKnowledge.includes('/* v0.2.68: compact AI indexing controls and provider/model selection cards */'));
assert.ok(aiKnowledge.includes('<style id="hc-ai-knowledge-layout-final-v0268">'));
assert.ok(changelog.includes('## 0.2.73 — Unified email library and single General Settings save'));

for (const [name, source] of Object.entries({operations, hckEmailPage, helpcenterTemplate, templateData, adminCss, helpcenterGeneral, webPush})) {
  assert.equal((source.match(/<style\b/gi) || []).length, (source.match(/<\/style>/gi) || []).length, name + ' style tags must be balanced');
  assert.equal((source.match(/<script\b/gi) || []).length, (source.match(/<\/script>/gi) || []).length, name + ' script tags must be balanced');
}

console.log('PASS: v0.2.73 unified email library, single settings save, and direct Support Operations navigation.');
