import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const ajax = read('helpcenter-hck-platform/helpcenter/class-hc-ajax.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const widgetStart = ai.indexOf('public static function widget()');
const styleStart = ai.indexOf('<style>', widgetStart);
const styleEnd = ai.indexOf('</style>', styleStart);
assert.ok(widgetStart >= 0 && styleStart > widgetStart && styleEnd > styleStart,
  'active customer widget stylesheet exists');
const css = ai.slice(styleStart, styleEnd);
const finalPaletteStart = css.indexOf('v0.2.16: saved Bot Customization values win over every legacy reference-chat palette');
assert.ok(finalPaletteStart > 0, 'final Bot Customization palette layer exists after legacy reference styles');
const finalPalette = css.slice(finalPaletteStart);

for (const [setting, variable] of [
  ['hc_ai_messages_bg_color','--hc-ai-messages-bg-color'],
  ['hc_ai_bot_bubble_bg_color','--hc-ai-bot-bubble-bg-color'],
  ['hc_ai_bot_bubble_text_color','--hc-ai-bot-bubble-text-color'],
  ['hc_ai_customer_bubble_bg_color','--hc-ai-customer-bubble-bg-color'],
  ['hc_ai_customer_bubble_text_color','--hc-ai-customer-bubble-text-color'],
  ['hc_ai_human_customer_bubble_bg_color','--hc-ai-human-customer-bubble-bg-color'],
  ['hc_ai_human_customer_bubble_text_color','--hc-ai-human-customer-bubble-text-color'],
  ['hc_ai_agent_bubble_bg_color','--hc-ai-agent-bubble-bg-color'],
  ['hc_ai_agent_bubble_text_color','--hc-ai-agent-bubble-text-color'],
  ['hc_ai_agent_bubble_border_color','--hc-ai-agent-bubble-border-color'],
  ['hc_ai_avatar_bg_color','--hc-ai-avatar-bg-color'],
  ['hc_ai_avatar_icon_color','--hc-ai-avatar-icon-color'],
  ['hc_ai_message_meta_color','--hc-ai-message-meta-color'],
  ['hc_ai_message_link_color','--hc-ai-message-link-color'],
  ['hc_ai_handoff_bg_color','--hc-ai-handoff-bg-color'],
  ['hc_ai_handoff_divider_text_color','--hc-ai-handoff-divider-text-color'],
  ['hc_ai_handoff_divider_line_color','--hc-ai-handoff-divider-line-color'],
  ['hc_ai_typing_dot_color','--hc-ai-typing-dot-color']
]) {
  assert.ok(css.includes(variable), setting + ' is emitted and used by widget styles');
}

assert.match(finalPalette, /\.hc-ai-msg\.msg-row\.hc-ai-support-message\.user:not\(\.hc-ai-agent-reply\) \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-human-customer-bubble-bg-color/,
  'human customer bubbles use the separately configured human-customer background');
assert.match(finalPalette, /\.hc-ai-msg\.msg-row\.hc-ai-agent-reply \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-agent-bubble-bg-color/,
  'human agent bubbles use the configured agent background');
assert.match(finalPalette, /\.hc-ai-msg\.user:not\(\.hc-ai-support-message\) \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-customer-bubble-bg-color/,
  'AI-chat customer bubbles use the configured customer background');
assert.match(finalPalette, /\.hc-ai-msg\.msg-row\.other:not\(\.hc-ai-agent-reply\):not\(\.hc-ai-support-message\) \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-bot-bubble-bg-color/,
  'AI assistant bubbles use the configured assistant background');
assert.match(finalPalette, /\.hc-ai-support-message\.hc-ai-support-ai \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-bot-bubble-bg-color/,
  'AI replies inside human-support mode also use the saved Bot bubble background');
assert.match(finalPalette, /\.hc-ai-msg\.hc-ai-agent-reply \.msg-bubble\{[\s\S]*?background:var\(--hc-ai-agent-bubble-bg-color/,
  'human-agent replies use the saved agent bubble background in the final palette layer');
assert.ok(finalPaletteStart > css.lastIndexOf('background:#d9fdd3'),
  'the final theme binding wins after the legacy fixed customer green');
assert.ok(finalPaletteStart > css.lastIndexOf('background:#efeae2'),
  'the final theme binding wins after the legacy fixed chat background');
assert.match(finalPalette, /\.hc-ai-header-history-row\{[\s\S]*?background:var\(--hc-ai-messages-bg-color/,
  'history controls use the saved message-area palette');
assert.match(finalPalette, /\.hc-ai-staged-file\{[\s\S]*?background:var\(--hc-ai-agent-bubble-bg-color/,
  'staged attachment chips use the saved agent-bubble palette');
assert.match(finalPalette, /#hc-ai-history\{[\s\S]*?background:var\(--hc-ai-input-bg-color/,
  'conversation history selector uses the saved input palette');
assert.match(finalPalette, /\.hc-ai-sender-label[\s\S]*?background:transparent!important;background-color:transparent!important/,
  'sender label and timestamp decorations cannot inherit coloured highlight backgrounds');
assert.match(finalPalette, /\.hc-ai-msg\.msg-row \.msg-bubble&gt;\.hc-ai-sender-label|\.hc-ai-msg\.msg-row \.msg-bubble&gt;\.hc-ai-sender-label/,
  'the final customizer layer keeps sender identity inside the bubble');
assert.ok(ai.includes('$launcher_icon=$bot_icon;'), 'launcher and Bot message identity share one icon setting');
assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_human_customer_bubble_bg_color']=$hc_ai_color_defaults['hc_ai_customer_bubble_bg_color'];"),
  'legacy human-customer colors map to the one visible customer palette');

assert.ok(ajax.includes("preg_match('/^linear-gradient\\(\\s*(\\d{1,3})deg"),
  'settings save validation accepts only the supported two-stop gradient form');
assert.ok(ajax.includes("HC_Core::update_setting($key, $value)"),
  'validated palette values are persisted to the HelpCenter settings table');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.equal(header, '0.2.28');
assert.equal(runtime, header);
console.log('PASS: v0.2.28: all customer widget palette settings remain tied to saved Bot Customization values.');
