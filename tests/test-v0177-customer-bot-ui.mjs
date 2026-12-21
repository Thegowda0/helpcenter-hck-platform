import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const phpPath = path.join(root, 'helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const settingsPath = path.join(root, 'helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const pluginPath = path.join(root, 'helpcenter-hck-platform/helpcenter-hck-platform.php');
const php = fs.readFileSync(phpPath, 'utf8');
const settings = fs.readFileSync(settingsPath, 'utf8');
const plugin = fs.readFileSync(pluginPath, 'utf8');

const widgetOffset = php.indexOf('public static function widget()');
assert.notEqual(widgetOffset, -1, 'HC_AI::widget() exists');
const styleStart = php.indexOf('<style>', widgetOffset);
const styleEnd = php.indexOf('</style>', styleStart);
assert.ok(styleStart >= 0 && styleEnd > styleStart, 'customer widget style block is present');
const css = php.slice(styleStart + '<style>'.length, styleEnd);
assert.ok(!css.includes('v0.1.77 — customer bot premium UI system'), 'the v0.1.77 redesign is removed from the active customer widget');
console.log('PASS: established customer widget styles are restored (no v0.1.77 redesign block)');

const scriptMarker = '<script data-cfasync="false">';
const scriptStart = php.indexOf(scriptMarker, styleEnd);
const scriptEnd = php.indexOf('</script>', scriptStart);
assert.ok(scriptStart >= 0 && scriptEnd > scriptStart, 'active inline customer widget bootstrap is present');
const inlineJs = php.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC_AI widget inline customer bot.js' });
console.log('PASS: complete active inline customer widget JavaScript parses successfully');

for (const id of [
  'hc-ai-root', 'hc-ai-launch', 'hc-ai-panel', 'hc-ai-close',
  'hc-ai-messages', 'hc-ai-form', 'hc-ai-input', 'hc-ai-send',
  'hc-ai-history-toggle', 'hc-ai-history', 'hc-ai-attach', 'hc-ai-file',
  'hc-ai-staged-files', 'hc-ai-upload-progress', 'hc-ai-alert-settings'
]) {
  assert.ok(php.includes('id="' + id + '"'), 'widget markup keeps ' + id);
}
console.log('PASS: launcher, conversation, form, history, alerts and attachment controls remain in rendered markup');

assert.match(inlineJs, /launch\.addEventListener\('click'/, 'launcher opens and restores a customer conversation');
assert.match(inlineJs, /close\.addEventListener\('click'/, 'close control dismisses the widget');
assert.match(inlineJs, /form\.addEventListener\('submit'/, 'customer message form retains its submit handler');
assert.match(inlineJs, /historyToggle\.addEventListener\('click'/, 'history control remains interactive');
assert.match(inlineJs, /historySelect\.addEventListener\('change'/, 'history selection remains interactive');
assert.match(inlineJs, /function sendQuestion\(/, 'AI send workflow remains present');
assert.match(inlineJs, /function openHumanTicket\(/, 'human-ticket handoff/return workflow remains present');
assert.match(inlineJs, /function showHistoryLoadFailure\(/, 'conversation restore has a retry UI');
assert.match(inlineJs, /function hcAiSetViewport\(/, 'mobile visual viewport tracking remains present');
console.log('PASS: customer open/close, send, history, handoff, recovery and mobile viewport handlers are present');

console.log('PASS: established widget markup and interaction handlers remain intact');

assert.ok(settings.includes('id="hcOpsAiSettingsForm"'), 'Bot Customization settings form remains present');
assert.ok(settings.includes('id="hcOpsAiSettingsSaveBtn"'), 'Save AI Settings control remains present');
assert.ok(settings.includes("$hc_ai_bot_color_field('hc_ai_customer_bubble_bg_color'"), 'one customer bubble palette is shared across AI and human support');
assert.ok(settings.includes("$hc_ai_bot_color_field('hc_ai_agent_bubble_bg_color'"), 'agent palette remains independently configurable');
assert.ok(settings.includes('data-bot-icon='), 'one accessible icon picker drives the customer-facing Bot identity');
assert.ok(!settings.includes('name="settings[hc_ai_launcher_icon]"'), 'separate launcher icon setting is removed from the editor');
assert.ok(settings.includes('Leave blank to use the selected Font Awesome icon.'), 'Bot Customization explicitly defines the blank-logo fallback');
assert.ok(php.includes("$bot_logo=HC_Core::get_setting('hc_ai_bot_logo','');"), 'live widget reads the saved custom logo URL');
assert.ok(!php.includes("get_theme_mod('custom_logo')"), 'live widget does not silently substitute the WordPress site logo when the custom logo field is blank');
assert.match(php, /if\(\$bot_logo && wp_http_validate_url\(\$bot_logo\)\): \?>[\s\S]*?<\?php else: \?>[\s\S]*?fa-solid <\?php echo esc_attr\(\$bot_icon\);/, 'a blank or invalid custom logo uses the configured Font Awesome icon');

const releaseHeaderVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const releaseRuntimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.ok(releaseHeaderVersion && releaseHeaderVersion === releaseRuntimeVersion, 'plugin header and runtime updater versions match');
console.log('PASS: Bot Customization controls/save wiring and matching plugin version are retained');
console.log('All v0.1.77 customer bot frontend audit checks passed.');
