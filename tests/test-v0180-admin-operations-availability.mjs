import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const boot = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const rewrite = read('helpcenter-hck-platform/helpcenter/class-hc-rewrite.php');
const operationsClass = read('helpcenter-hck-platform/helpcenter/class-hc-operations-console.php');
const operationsView = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const aiSettings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const emailTemplatesPage = read('helpcenter-hck-platform/hck-ticket/admin/operations/email-templates-hck.php');
const hckAdminWrapper = read('helpcenter-hck-platform/hck-ticket/admin/wrapper.php');

const earlyRegistration = boot.indexOf('HC_Operations_Console::register();');
const normalBoot = boot.indexOf("add_action('init', 'hc_boot', 5);");
assert.ok(earlyRegistration >= 0 && normalBoot > earlyRegistration,
  'Support Operation AJAX endpoints register before the general init boot callback');

assert.match(operationsClass, /private\s+static\s+\$registered\s*=\s*false/,
  'Support Operation registration is idempotent');
assert.match(operationsClass, /if\s*\(self::\$registered\)\s*return/,
  'repeat registration does not add duplicate AJAX callbacks');
for (const action of [
  'hc_ops_snapshot', 'hc_ops_save_capacity',
  'hc_ops_save_assignment', 'hc_ops_save_quick_replies'
]) {
  assert.ok(operationsClass.includes("wp_ajax_" + action),
    'Support Operation AJAX endpoint is still registered: ' + action);
}
console.log('PASS: Support Operation AJAX endpoints register early and safely');

assert.ok(rewrite.includes("add_rewrite_rule('^support-operations/?$'"),
  'Support Operation route remains registered');
assert.match(rewrite, /get_option\('hc_support_command_rewrite_version'\)\s*!==\s*'control-panel-shell-[0-9]+'/ ,
  'existing installations trigger the new one-time rewrite refresh');
assert.match(rewrite, /update_option\('hc_support_command_rewrite_version', 'control-panel-shell-[0-9]+', false\)/,
  'rewrite refresh marker advances only after the rules are registered');
console.log('PASS: /support-operations/ route receives a one-time rewrite refresh');

const configurationStart = operationsView.indexOf('id="hcops-configuration-panel"');
const configurationGuardStart = operationsView.lastIndexOf("if (current_user_can('manage_options') && defined('HC_PATH')):", configurationStart);
assert.ok(configurationStart >= 0 && configurationGuardStart >= 0,
  'Configuration retains its own HelpCenter-only administrator guard');
const configurationGuard = operationsView.slice(configurationGuardStart, configurationStart);
assert.match(configurationGuard, /current_user_can\('manage_options'\) && defined\('HC_PATH'\)/,
  'HelpCenter-owned Configuration remains available without requiring the optional HCK bridge');
assert.doesNotMatch(configurationGuard, /HCK_ADMIN/,
  'missing HCK constants cannot hide the entire Configuration section');
assert.match(operationsView, /id="hcops-email-templates-panel"[\s\S]*current_user_can\('manage_options'\) && defined\('HCK_ADMIN'\) && defined\('HC_PATH'\)/,
  'the combined Email Templates panel independently checks that both product modules are available');
for (const hckPath of [
  'operations/config-r2-storage.php',
  'operations/config-cloudflare.php',
  'operations/team-workload.php',
  'operations/config-hck-general.php',
  'operations/history-hck.php'
]) {
  assert.ok(operationsView.includes("defined('HCK_ADMIN') && is_file(HCK_ADMIN . '" + hckPath + "')"),
    'HCK-only admin include is safely guarded: ' + hckPath);
}
assert.ok(operationsView.includes("include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") === false,
  'HelpCenter email templates no longer render in Support Operations');
assert.ok(emailTemplatesPage.includes('<h1>Email Templates</h1>'),
  'HCK admin has one overall Email Templates page');
assert.ok(emailTemplatesPage.includes("include HC_PATH . 'admin/operations/email-templates-helpcenter.php'"),
  'the HCK Email Templates page includes all HelpCenter templates');
assert.ok(hckAdminWrapper.includes("case 'admin-email-templates': include HCK_ADMIN . 'operations/email-templates-hck.php'; break;"),
  'Email Templates is routed from the HCK Ticket admin only');
console.log('PASS: HelpCenter settings no longer disappear with an unavailable HCK settings bridge');

for (const [host, label] of [
  ['hcops-bot-content', 'Bot Customization'],
  ['hcops-indexing-content', 'Knowledge indexing'],
  ['hcops-training-content', 'AI training'],
  ['hcops-ai-analytics-content', 'AI analytics and feedback']
]) {
  assert.ok(operationsView.includes('id="' + host + '"'), 'workspace host remains present: ' + host);
  assert.ok(operationsView.includes((label === 'AI analytics and feedback' ? 'AI analytics and feedback require a site administrator account' : label + ' requires a site administrator account')),
    'workspace explains its administrator-only access: ' + label);
}
assert.ok(aiSettings.includes('id="hcOpsAiSettingsForm"'),
  'existing Bot Customization/AI settings form is still rendered');
assert.ok(aiSettings.includes('id="hcOpsAiSettingsSaveBtn"'),
  'existing Bot Customization save button is preserved');
assert.ok(operationsView.includes('Bot Customization could not load: the AI settings form is missing'),
  'missing AI settings form produces a visible diagnostic');
assert.ok(operationsView.includes('Support Operation workspace panel is missing'),
  'missing panel produces a visible diagnostic');
console.log('PASS: Bot Customization mounts its existing settings form or reports the exact loading failure');

assert.ok(operationsView.includes('id="hcops-global-toast"'),
  'Support Operation page includes a visible status toast');
assert.match(operationsView, /function showOpsToast\(/,
  'Support Operation exposes a visible diagnostic toast helper');
assert.ok(operationsView.includes('Support Operation returned an invalid response'),
  'invalid HTML/non-JSON AJAX responses are reported with HTTP status');
assert.ok(operationsView.includes("showOpsToast('Support Operation data could not load: '+message,'error')"),
  'snapshot failures are surfaced in the visible toast');
console.log('PASS: Support Operation AJAX and workspace load errors are visible');

const releaseHeaderVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const releaseRuntimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.ok(releaseHeaderVersion && releaseHeaderVersion === releaseRuntimeVersion, 'plugin header and runtime updater versions match');
console.log('PASS: plugin header and updater versions match current release');
console.log('All current release Admin and Support Operation availability checks passed.');
