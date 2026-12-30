import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const config = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const ajax = read('helpcenter-hck-platform/helpcenter/class-hc-ajax.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const start = config.indexOf('<!-- BOT CUSTOMIZATION -->');
const end = config.indexOf('<!-- AI KNOWLEDGE BASE -->', start);
assert.ok(start >= 0 && end > start, 'rebuilt Bot Customization section is present and bounded');
const editor = config.slice(start, end);
const helperCount = (key) => editor.split("$hc_ai_bot_color_field('" + key + "'").length - 1;
const fieldCount = (key) => editor.split('name="settings[' + key + ']"').length - 1;

for (const key of [
  'hc_ai_bot_name','hc_ai_bot_subtitle','hc_ai_bot_logo','hc_ai_bot_icon','hc_ai_launcher_label',
  'hc_ai_input_placeholder','hc_ai_footer_text','hc_ai_welcome_title','hc_ai_welcome_text','hc_ai_quick_prompts',
  'hc_ai_retention_hours','hc_ai_max_conversations','hc_ai_max_age_days','hc_ai_followup_context_messages','hc_ai_max_output_tokens'
]) assert.equal(fieldCount(key), 1, key + ' appears exactly once in the visible editor');

for (const key of [
  'hc_ai_primary_color','hc_ai_header_bg_color','hc_ai_header_text_color','hc_ai_panel_color','hc_ai_messages_bg_color',
  'hc_ai_bot_bubble_bg_color','hc_ai_bot_bubble_text_color','hc_ai_bot_bubble_border_color',
  'hc_ai_customer_bubble_bg_color','hc_ai_customer_bubble_text_color',
  'hc_ai_agent_bubble_bg_color','hc_ai_agent_bubble_text_color','hc_ai_agent_bubble_border_color',
  'hc_ai_input_bg_color','hc_ai_input_text_color','hc_ai_input_border_color',
  'hc_ai_prompt_bg_color','hc_ai_prompt_text_color','hc_ai_prompt_border_color',
  'hc_ai_message_meta_color','hc_ai_message_link_color','hc_ai_typing_dot_color',
  'hc_ai_system_notice_bg_color','hc_ai_system_notice_text_color','hc_ai_handoff_divider_line_color'
]) assert.equal(helperCount(key), 1, key + ' has exactly one visible colour control');

for (const key of [
  'hc_ai_launcher_icon','hc_ai_accent_color','hc_ai_human_customer_bubble_bg_color',
  'hc_ai_human_customer_bubble_text_color','hc_ai_send_bg_color','hc_ai_send_text_color',
  'hc_ai_launcher_bg_color','hc_ai_launcher_text_color','hc_ai_launcher_icon_color',
  'hc_ai_avatar_bg_color','hc_ai_avatar_icon_color','hc_ai_header_subtitle_color',
  'hc_ai_footer_text_color','hc_ai_handoff_bg_color','hc_ai_handoff_text_color',
  'hc_ai_handoff_divider_text_color','hc_ai_unread_divider_bg_color','hc_ai_unread_divider_text_color'
]) assert.equal(helperCount(key), 0, key + ' is hidden from the simplified editor');

assert.ok(editor.includes('data-bot-preview-mode="ai"') && editor.includes('data-bot-preview-mode="human"'),
  'preview switches between AI chat and human support');
assert.ok(editor.includes('data-bot-icon='), 'one accessible Font Awesome picker is present');
assert.ok(editor.includes('hc-bot-advanced'), 'retention and follow-up controls remain under Advanced');
assert.ok(editor.includes('Leave blank to use the selected Font Awesome icon.'), 'blank logo has explicit icon fallback guidance');
assert.ok(config.includes('@media(max-width:650px)'), 'customizer has a dedicated mobile breakpoint');
assert.ok(config.includes('font-size:16px!important;min-height:44px!important'),
  'mobile controls avoid browser zoom and use touch-friendly height');
assert.ok(config.includes('grid-template-columns:minmax(0,1fr)!important'),
  'mobile colour fields collapse to one column');

const previewStart = config.indexOf('/* v0.2.29: all customizer controls, presets and preview screens share one canonical field map. */');
const previewEnd = config.indexOf('if(exp)panels.experience.appendChild(exp);', previewStart);
assert.ok(previewStart >= 0 && previewEnd > previewStart, 'new live preview script is installed');
new vm.Script(config.slice(previewStart, previewEnd), { filename: 'Bot Customization live preview' });

assert.ok(ai.includes('$launcher_icon=$bot_icon;'), 'launcher uses the selected Bot icon');
assert.ok(ai.includes('class="hc-ai-orb" aria-hidden="true"><?php if($bot_logo): ?><img src="<?php echo esc_url($bot_logo); ?>"'), 'the floating launcher uses the configured logo when available');
assert.ok(ai.includes("if(!in_array($bot_icon,$allowed_bot_icons,true))$bot_icon='fa-robot';"), 'invalid Bot icon settings fall back to the same default icon');
assert.ok(ai.includes("String(root.dataset.botIcon||'fa-robot')"), 'Bot message labels use the same default icon when no data attribute is present');
assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_human_customer_bubble_bg_color']=$hc_ai_color_defaults['hc_ai_customer_bubble_bg_color'];"),
  'legacy human-customer colours map to the shared customer palette');
assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_send_bg_color']=$bot_primary;"),
  'send action uses the brand colour');
assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_header_subtitle_color']=$hc_ai_color_defaults['hc_ai_header_text_color'];"),
  'header title and subtitle share a text colour');
assert.ok(ai.includes('background-color:transparent!important;background-image:none!important'),
  'sender names and timestamps cannot inherit highlight backgrounds');
assert.ok(ai.includes('.hc-ai-msg.msg-row .msg-bubble>.hc-ai-sender-label'),
  'sender identity stays inside the message bubble');
assert.ok(ai.includes('class="hc-ai-welcome-mark" aria-hidden="true"><i class="fa-solid <?php echo esc_attr($bot_icon); ?>"'),
  'welcome screen icon follows the selected Bot icon');
assert.ok(ajax.includes("'hc_ai_customer_bubble_bg_color'") && ajax.includes("'hc_ai_agent_bubble_bg_color'"),
  'existing save handler accepts the canonical customer and agent colour fields');
assert.ok(ajax.includes('HC_Core::update_setting($key, $value)'),
  'the existing settings persistence path remains in use');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: v0.2.37 mobile-first Bot Customization, unified icon/palette, transparent labels, preview and save wiring.');
