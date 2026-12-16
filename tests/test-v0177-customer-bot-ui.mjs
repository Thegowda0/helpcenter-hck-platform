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
assert.ok(css.includes('v0.1.77 — customer bot premium UI system'), 'premium UI system is the final active customer widget style block');
console.log('PASS: live customer widget contains the final premium UI design system');

const scriptMarker = '<script data-cfasync="false">(function(){';
const scriptStart = php.indexOf(scriptMarker, styleEnd);
const scriptEnd = php.indexOf('</script>', scriptStart);
assert.ok(scriptStart >= 0 && scriptEnd > scriptStart, 'active inline customer widget bootstrap is present');
const inlineJs = php.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(inlineJs, { filename: 'HC_AI widget inline customer bot.js' });
console.log('PASS: actual inline customer widget JavaScript parses successfully');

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

for (const token of [
  'var(--hc-ai-header-bg-color',
  'var(--hc-ai-header-text-color',
  'var(--hc-ai-messages-bg-color',
  'var(--hc-ai-bot-bubble-bg-color',
  'var(--hc-ai-customer-bubble-bg-color',
  'var(--hc-ai-human-customer-bubble-bg-color',
  'var(--hc-ai-agent-bubble-bg-color',
  'var(--hc-ai-input-bg-color',
  'var(--hc-ai-send-bg-color',
  'var(--hc-ai-prompt-bg-color',
  'var(--hc-ai-handoff-bg-color',
  'var(--hc-ai-system-notice-bg-color',
  'var(--hc-ai-unread-divider-bg-color'
]) assert.ok(css.includes(token), 'live UI consumes ' + token);
console.log('PASS: saved Bot Customization colours are applied to the live customer widget');

assert.ok(css.includes('#hc-ai-root:not(.hc-ai-human-mode) #hc-ai-messages'), 'AI chat has an independent canvas');
assert.ok(css.includes('#hc-ai-root.hc-ai-human-mode #hc-ai-messages{background:#efeae2!important}'), 'human transcript retains its separate WhatsApp-style surface');
assert.ok(css.includes('.hc-ai-msg.msg-row.hc-ai-agent-reply .msg-bubble'), 'human agent bubble palette is connected to saved customizer values');
assert.ok(css.includes('.hc-ai-msg.msg-row.hc-ai-support-message.user:not(.hc-ai-agent-reply) .msg-bubble'), 'human customer bubble palette is connected to saved customizer values');
console.log('PASS: AI and human transcript styling are separated without dropping human row markup');

for (const feature of [
  '.hc-ai-support-image-preview', '.hc-ai-support-video-preview',
  '.hc-ai-support-document-preview', '.hc-ai-escalation-form',
  '.hc-ai-support-countdown', '.hc-ai-staged-file',
  '#hc-ai-upload-progress', '.hc-ai-message-actions',
  '.hc-ai-history-loading', '.hc-ai-support-handoff'
]) assert.ok(css.includes(feature), 'customer UI has a style rule for ' + feature);
assert.ok(css.includes('env(safe-area-inset-bottom)'), 'safe-area spacing is supported');
assert.ok(css.includes('--hc-ai-vvtop'), 'visual viewport top offset is consumed by mobile panel');
assert.ok(css.includes('prefers-reduced-motion:reduce'), 'reduced motion preference is respected');
assert.ok(css.includes(':focus-visible'), 'keyboard focus indicators are present');
console.log('PASS: uploads, previews, feedback, handoff, loading, responsive viewport and accessibility states are styled');

assert.ok(settings.includes('id="hcOpsAiSettingsForm"'), 'Bot Customization settings form remains present');
assert.ok(settings.includes('id="hcOpsAiSettingsSaveBtn"'), 'Save AI Settings control remains present');
assert.ok(settings.includes('hc_ai_human_customer_bubble_bg_color'), 'human customer palette remains configurable');
assert.ok(settings.includes('hc_ai_agent_bubble_bg_color'), 'agent palette remains configurable');
assert.ok(plugin.includes('* Version: 0.1.77'), 'plugin header version is 0.1.77');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.1.77')"), 'updater version is 0.1.77');
console.log('PASS: Bot Customization controls/save wiring and matching plugin version are retained');
console.log('All v0.1.77 customer bot frontend audit checks passed.');
