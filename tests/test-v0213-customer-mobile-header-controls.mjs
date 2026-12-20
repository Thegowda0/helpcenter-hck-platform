import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

assert.ok(plugin.includes('* Version: 0.1.213'), 'plugin header is v0.1.213');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.1.213')"), 'runtime updater version matches the plugin header');

const markupStart = ai.indexOf('<div id="hc-ai-header-tools"');
const markupEnd = ai.indexOf('</div>', markupStart);
assert.ok(markupStart >= 0 && markupEnd > markupStart, 'customer header toolbar markup exists');
const markup = ai.slice(markupStart, markupEnd + 6);
for (const id of [
  'hc-ai-history-toggle', 'hc-ai-new', 'hc-ai-ai-return',
  'hc-ai-ticket-return', 'hc-ai-mute-toggle', 'hc-ai-alert-settings-toggle'
]) {
  assert.ok(markup.includes('id="' + id + '"'), 'toolbar contains ' + id);
}

assert.match(markup, /id="hc-ai-alert-settings-toggle"[^>]*aria-controls="hc-ai-alert-settings"[^>]*aria-expanded="false"/,
  'Alerts is associated with its panel and starts collapsed');

const finalCssStart = ai.indexOf('/* v0.1.213: final toolbar cascade; use the configured theme and keep disabled actions discoverable. */');
const styleEnd = ai.indexOf('</style>', finalCssStart);
assert.ok(finalCssStart >= 0 && styleEnd > finalCssStart, 'final v0.1.213 toolbar cascade exists');
const css = ai.slice(finalCssStart, styleEnd);

assert.match(css, /#hc-ai-root#hc-ai-root #hc-ai-panel #hc-ai-header-tools:not\(\[hidden\]\)/,
  'toolbar surface selector has enough specificity to win over earlier legacy rules');
for (const token of [
  '--hc-ai-messages-bg-color',
  '--hc-ai-prompt-bg-color',
  '--hc-ai-prompt-text-color',
  '--hc-ai-prompt-border-color',
  '--hc-ai-handoff-bg-color',
  '--hc-ai-primary-color',
  '--hc-ai-accent-color'
]) {
  assert.ok(css.includes('var(' + token), 'final toolbar colors use the saved theme token ' + token);
}
assert.match(css, /button:disabled:not\(\[hidden\]\)\s*\{\s*display:inline-flex!important/,
  'disabled but applicable header controls remain visible');
assert.match(css, /button\[hidden\]\s*\{\s*display:none!important/,
  'controls that are truly unavailable remain hidden');
assert.match(css, /@media\(max-width:350px\)[\s\S]*flex-wrap:wrap!important/,
  'header controls wrap at very narrow viewport widths');
assert.match(css, /button:focus-visible\s*\{\s*outline:3px solid var\(--hc-ai-accent-color/,
  'header controls retain a visible theme-colored keyboard focus indicator');

const muteStart = ai.indexOf('function paintMuteToggle()');
const muteEnd = ai.indexOf('paintMuteToggle();', muteStart);
assert.ok(muteStart >= 0 && muteEnd > muteStart, 'mute icon painter exists');
const mutePainter = ai.slice(muteStart, muteEnd);
assert.match(mutePainter, /fa-volume-xmark/);
assert.match(mutePainter, /fa-volume-high/);
assert.match(mutePainter, /setAttribute\('aria-pressed',String\(hcMuted\)\)/,
  'Mute exposes its actual toggle state to assistive technology');
assert.match(mutePainter, /setAttribute\('aria-label',muteToggle\.title\)/,
  'Mute label tracks the current mute/unmute action');

assert.match(ai, /alertSettingsToggle&&alertSettingsToggle\.addEventListener\('click',[\s\S]*?alertSettingsToggle\.setAttribute\('aria-expanded',String\(!alertSettings\.hidden\)\)/,
  'Alerts updates aria-expanded whenever its panel opens or closes');
assert.match(ai, /if\(!enabled\)\{if\(alertSettings\)alertSettings\.hidden=true;alertSettingsToggle\.setAttribute\('aria-expanded','false'\);\}/,
  'Alerts collapses and resets its expanded state when agent connectivity is lost');
assert.match(ai, /function updateHeaderActions\(\)[\s\S]*newBtn\.disabled=!!\(busy\|\|supportSending\|\|supportUploadBusy\)/,
  'New keeps the native disabled state during work instead of being removed from the toolbar');
assert.match(ai, /function updateSupportNotificationControls\(\)[\s\S]*alertSettingsToggle\.hidden=!enabled;alertSettingsToggle\.disabled=!enabled/,
  'Mute and Alerts availability is tied to an active, connected support agent');

console.log('PASS: v0.1.213 customer mobile toolbar uses saved theme colors, retains visible disabled actions and exposes accessible Mute/Alerts state.');
