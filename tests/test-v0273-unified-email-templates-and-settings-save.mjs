import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';

const plugin = read(root + 'helpcenter-hck-platform.php');
const rewrite = read(root + 'helpcenter/class-hc-rewrite.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');
const helpcenterEmail = read(root + 'helpcenter/admin/operations/email-templates-helpcenter.php');
const helpcenterEmailData = read(root + 'helpcenter/admin/operations/email-template-data.php');
const hckEmailPage = read(root + 'hck-ticket/admin/operations/email-templates-hck.php');
const hckSettings = read(root + 'hck-ticket/admin/settings.php');
const hcAdminJs = read(root + 'helpcenter/assets/js/admin.js');
const hckAdminJs = read(root + 'hck-ticket/assets/admin/admin.js');
const changelog = read(root + 'CHANGELOG.md');

const version = (plugin.match(/^ \* Version: ([0-9.]+)$/m) || [])[1];
assert.match(version || '', /^\d+\.\d+\.\d+$/, 'plugin header must contain a stable semantic version');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.2.74')"));
assert.ok(rewrite.includes("get_option('hc_support_command_rewrite_version') !== '0.2.73'"));
assert.ok(rewrite.includes("update_option('hc_support_command_rewrite_version', '0.2.73', false)"));

// Unified email-template page: one heading and one continuous stream, not product-specific sections.
assert.equal((hckEmailPage.match(/<h1>Email Templates<\/h1>/g) || []).length, 1);
assert.ok(hckEmailPage.includes('hck-email-templates-stream'));
assert.ok(!hckEmailPage.includes('hck-email-templates-group'));
assert.ok(!hckEmailPage.includes('hck-helpcenter-email-templates'));
assert.ok(!hckEmailPage.includes('HCK Ticket email settings'));
assert.ok(!hckEmailPage.includes('HelpCenter email settings'));
assert.equal((hckEmailPage.match(/include HCK_ADMIN \. 'settings\.php'/g) || []).length, 1);
assert.equal((hckEmailPage.match(/include HC_PATH \. 'admin\/operations\/email-templates-helpcenter\.php'/g) || []).length, 1);
assert.ok(hckEmailPage.includes("require_once HC_PATH . 'admin/operations/email-template-data.php'"));

// Existing HCK delivery and template forms remain intact; HCK template definitions and OTP are retained.
assert.ok(hckSettings.includes('id="hckEmailSettingsForm"'));
assert.ok(hckSettings.includes('hck_email_notifications'));
assert.ok(hckSettings.includes('Email Templates'));
assert.ok(hckSettings.includes('email_new_ticket_customer'));
assert.ok(hckSettings.includes('email_reopen_request_admin'));
assert.ok(hckSettings.includes('email_customer_login_otp'));
assert.ok(hckSettings.includes('hck_get_default_email_templates'));
assert.ok(hckSettings.includes('hck-preview-btn'));
assert.ok(hckSettings.includes('hck-reset-btn'));

// HelpCenter welcome, reset, follow-up, side-conversation and contact-form emails now share
// the same accordion component and HCK-inspired subject/body/placeholder/action presentation.
assert.ok(helpcenterEmail.includes('id="hc-agent-template-form"'));
assert.ok(helpcenterEmail.includes("wp_nonce_field('hc_agent_email_templates')"));
assert.ok(helpcenterEmail.includes('data-hc-template="welcome"'));
assert.ok(helpcenterEmail.includes('data-hc-template="reset"'));
assert.ok(helpcenterEmail.includes('<strong>Agent welcome</strong>'));
assert.ok(helpcenterEmail.includes('<strong>Password reset</strong>'));
assert.ok(helpcenterEmail.includes('Pending email follow-up'));
assert.ok(helpcenterEmail.includes('Agent side conversation'));
assert.ok(helpcenterEmail.includes('Contact form'));
assert.ok(!helpcenterEmail.includes('Email template studio'));
assert.ok(!helpcenterEmail.includes('HelpCenter support email templates'));
assert.ok(!helpcenterEmail.includes('hc-agent-templates-panel'));
assert.ok(helpcenterEmail.includes("document.querySelector('.hcops-native-settings')"));
assert.ok(helpcenterEmail.includes('hcops-template-actions'));
assert.ok(helpcenterEmail.includes('hcops-email-reset-trigger'));
assert.ok(helpcenterEmail.includes('var defaults=<?php echo wp_json_encode($defaults); ?> || {};'));
assert.ok(helpcenterEmail.includes("name$=\"_subject\""));
assert.ok(helpcenterEmail.includes("name$=\"_body\""));

// No settings data migration: every existing HelpCenter option, nonce and save mapping stays available.
for (const option of [
  'hc_escalation_agent_welcome_subject','hc_escalation_agent_welcome_body',
  'hc_escalation_reset_subject','hc_escalation_reset_body',
  'hc_escalation_pending_reply_subject','hc_escalation_pending_reply_body',
  'hc_escalation_pending_attachment_subject','hc_escalation_pending_attachment_body',
  'hc_escalation_side_start_subject','hc_escalation_side_start_body',
  'hc_escalation_side_reply_subject','hc_escalation_side_reply_body',
  'hc_contact_templates_enabled','hc_contact_customer_subject_template',
  'hc_contact_customer_body_template','hc_contact_admin_subject_template','hc_contact_admin_body_template'
]) assert.ok(helpcenterEmailData.includes(option), 'HelpCenter option key remains supported: ' + option);
assert.ok(helpcenterEmailData.includes("check_admin_referer('hc_agent_email_templates')"));
assert.ok(helpcenterEmailData.includes("current_user_can('manage_options') && isset($_POST['hc_agent_email_templates'])"));

// General Settings exposes one Save Settings button. The hidden original submitters are retained
// and invoked through their existing handlers; the unified button waits for both explicit results.
assert.equal((operations.match(/id="hcops-general-save-all"/g) || []).length, 1);
assert.ok(operations.includes('> Save Settings</button>'));
assert.ok(!operations.includes('Save Support Settings</button>'));
assert.ok(operations.includes('hcops-internal-save-trigger{display:none!important}'));
assert.ok(operations.includes('hcActions.hidden=true;'));
assert.ok(operations.includes('hckActions.hidden=true;'));
assert.ok(operations.includes('hcForm.requestSubmit(hcSubmit);hckForm.requestSubmit(hckSubmit);'));
assert.ok(operations.includes("hcForm.addEventListener('hcops:settings-save-result',onSaveResult)"));
assert.ok(operations.includes("hckForm.addEventListener('hcops:settings-save-result',onSaveResult)"));
assert.ok(hcAdminJs.includes("system: 'helpcenter'"));
assert.ok(hckAdminJs.includes("system: 'hck'"));
assert.ok(hcAdminJs.includes("form.dispatchEvent(new CustomEvent('hcops:settings-save-result'"));
assert.ok(hckAdminJs.includes("settingsForm.dispatchEvent(new CustomEvent('hcops:settings-save-result'"));

// Static settings pages do not trigger the dashboard snapshot or its polling timer.
// The known legacy fragment is normalized without adding fragment-based navigation.
assert.ok(operations.includes("var staticSettingsRoute=initial==='general'||initial==='email-templates'"));
assert.ok(operations.includes('if(!staticSettingsRoute){'));
assert.ok(operations.includes('#hc-ai-tab-'));
assert.ok(operations.includes('window.history.replaceState(null,document.title,window.location.pathname+window.location.search)'));
assert.ok(operations.includes('.hcops-general-content-grid{display:block;columns:2;'));
assert.ok(operations.includes('@media(max-width:820px)'));
assert.ok(operations.includes('.hcops-general-save-button'));
assert.ok(changelog.includes('## 0.2.73 — Unified email library and single General Settings save'));

for (const [name, source] of Object.entries({operations, helpcenterEmail, hckEmailPage, helpcenterEmailData, hcAdminJs, hckAdminJs})) {
  assert.equal((source.match(/<style\b/gi) || []).length, (source.match(/<\/style>/gi) || []).length, name + ' style tags must be balanced');
  assert.equal((source.match(/<script\b/gi) || []).length, (source.match(/<\/script>/gi) || []).length, name + ' script tags must be balanced');
}

console.log('PASS: v0.2.73 unified email templates, unified General Settings save, and responsive settings routes.');
