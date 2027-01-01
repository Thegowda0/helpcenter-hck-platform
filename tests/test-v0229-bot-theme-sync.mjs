import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const config = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const ajax = read('helpcenter-hck-platform/helpcenter/class-hc-ajax.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const sectionStart = config.indexOf('<!-- BOT CUSTOMIZATION -->');
const sectionEnd = config.indexOf('<!-- AI KNOWLEDGE BASE -->', sectionStart);
assert.ok(sectionStart >= 0 && sectionEnd > sectionStart, 'new Bot Customization section is present');
const section = config.slice(sectionStart, sectionEnd);
const previewStart = config.indexOf('/* v0.2.29: all customizer controls, presets and preview screens share one canonical field map. */');
const previewEnd = config.indexOf('if(exp)panels.experience.appendChild(exp);', previewStart);
assert.ok(previewStart >= 0 && previewEnd > previewStart, 'canonical preview script is present');
const previewScript = config.slice(previewStart, previewEnd);
new vm.Script(previewScript, { filename: 'Bot Customizer preview and presets' });

const themeObjectStart = previewScript.indexOf('var themes={') + 'var themes='.length;
const themeObjectEnd = previewScript.indexOf(';\n function updateThemeButtons', themeObjectStart);
assert.ok(themeObjectStart >= 'var themes='.length && themeObjectEnd > themeObjectStart, 'preset map can be extracted');
const themes = vm.runInNewContext('(' + previewScript.slice(themeObjectStart, themeObjectEnd) + ')');
const expectedThemes = ['ocean','indigo','forest','sunset','rose','midnight','slate','lavender','emerald','coral','sand','mono'];
assert.deepEqual(Object.keys(themes), expectedThemes, 'all 12 themes are present in the picker and script');

const presetKeys = [
  'hc_ai_primary_color','hc_ai_header_bg_color','hc_ai_header_text_color','hc_ai_panel_color','hc_ai_messages_bg_color',
  'hc_ai_bot_bubble_bg_color','hc_ai_bot_bubble_text_color','hc_ai_bot_bubble_border_color',
  'hc_ai_customer_bubble_bg_color','hc_ai_customer_bubble_text_color',
  'hc_ai_agent_bubble_bg_color','hc_ai_agent_bubble_text_color','hc_ai_agent_bubble_border_color',
  'hc_ai_input_bg_color','hc_ai_input_text_color','hc_ai_input_border_color',
  'hc_ai_prompt_bg_color','hc_ai_prompt_text_color','hc_ai_prompt_border_color',
  'hc_ai_message_meta_color','hc_ai_message_link_color','hc_ai_typing_dot_color',
  'hc_ai_system_notice_bg_color','hc_ai_system_notice_text_color','hc_ai_handoff_divider_line_color'
];
for (const [id, theme] of Object.entries(themes)) {
  for (const key of presetKeys) {
    assert.equal(typeof theme[key], 'string', id + ' supplies ' + key);
    assert.ok(theme[key].length > 0, id + ' supplies a non-empty ' + key);
  }
  assert.ok(theme.hc_ai_customer_bubble_text_color.toLowerCase() === '#ffffff',
    id + ' keeps customer sender/time text legible on its saturated customer bubble');
}

const htmlThemeIds = Array.from(section.matchAll(/data-bot-theme="([^"]+)"/g), match => match[1]);
assert.deepEqual(htmlThemeIds, expectedThemes, 'all preset cards are visible in the customizer');
assert.equal((section.match(/name="settings\[hc_ai_color_palette\]"/g) || []).length, 1,
  'selected preset ID is saved through the existing settings form');
assert.ok(section.includes('data-bot-preview-mode="welcome"') &&
          section.includes('data-bot-preview-mode="ai"') &&
          section.includes('data-bot-preview-mode="human"'),
  'preview can switch between Welcome, AI and Human modes');
for (const key of ['welcome-title','welcome-text','quick-prompts','launcher-icon','theme-name'])
  assert.ok(section.includes('data-preview="' + key + '"'), 'preview is wired to ' + key);
assert.ok(section.includes('data-preview-message="typing"') &&
          section.includes('data-preview-message="divider"') &&
          section.includes('data-preview-message="system"'),
  'preview includes typing, divider and system states');

assert.ok(config.includes('.hc-bot-theme-grid') && config.includes('@media(max-width:650px)'),
  'theme cards have responsive mobile layout');
assert.ok(config.includes('.hc-bot-preview-welcome-mark') && config.includes('border-radius:50%!important'),
  'preview avatar and welcome icon use true circular geometry');

const savePalettes = ajax.match(/\$allowed_palettes\s*=\s*array\(([^;]+)\);/);
assert.ok(savePalettes, 'server-side palette allowlist exists');
for (const id of [...expectedThemes,'custom']) assert.ok(savePalettes[1].includes("'" + id + "'"),
  'save endpoint allows selected palette ID ' + id);
assert.ok(ajax.includes("if (!in_array($value, $allowed_icons, true)) $value = 'fa-robot';"),
  'save endpoint uses the same Bot icon default');

const canonicalStart = ai.indexOf('/* v0.2.29: canonical Bot Customization contract');
const canonicalEnd = ai.indexOf('</style>', canonicalStart);
assert.ok(canonicalStart >= 0 && canonicalEnd > canonicalStart, 'final canonical live-widget style layer exists');
const finalCss = ai.slice(canonicalStart, canonicalEnd);
assert.ok(finalCss.includes('#hc-ai-root#hc-ai-root#hc-ai-root #hc-ai-panel header.hc-ai-header'),
  'header selector is correctly scoped to the live widget root');
assert.ok(finalCss.includes('grid-template-columns:repeat(auto-fit,minmax(62px,1fr))!important'),
  'toolbar actions use a responsive centered grid');
assert.ok(finalCss.includes('justify-content:center!important') && finalCss.includes('align-items:center!important'),
  'toolbar controls center their icons and labels');
assert.ok(finalCss.includes('aspect-ratio:1/1!important;border-radius:50%!important'),
  'launcher/avatar/welcome icon containers are circular');
assert.ok(finalCss.includes('background:var(--hc-ai-customer-bubble-bg-color,#294b70)!important'),
  'human and AI customer messages use the canonical customer background');
assert.ok(finalCss.includes('var(--hc-ai-customer-bubble-text-color,#ffffff)!important'),
  'customer sender and timestamp contrast uses the customer bubble foreground');
assert.ok(finalCss.includes('color:inherit!important;-webkit-text-fill-color:currentColor!important'),
  'sender labels inherit bubble text colour rather than neutral metadata colour');
assert.ok(finalCss.includes('var(--hc-ai-agent-bubble-text-color,#263d59)!important'),
  'agent message text is wired to the agent foreground');
assert.ok(finalCss.includes('var(--hc-ai-bot-bubble-text-color,#26384e)!important'),
  'Bot message text is wired to the Bot foreground');
for (const variable of [
  '--hc-ai-header-bg-color','--hc-ai-header-text-color','--hc-ai-panel-color',
  '--hc-ai-messages-bg-color','--hc-ai-input-bg-color','--hc-ai-input-text-color',
  '--hc-ai-input-border-color','--hc-ai-prompt-bg-color','--hc-ai-prompt-text-color',
  '--hc-ai-prompt-border-color','--hc-ai-message-link-color','--hc-ai-typing-dot-color',
  '--hc-ai-system-notice-bg-color','--hc-ai-system-notice-text-color','--hc-ai-handoff-divider-line-color'
]) assert.ok(finalCss.includes('var(' + variable), 'live widget wires ' + variable);

assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_human_customer_bubble_bg_color']=$hc_ai_color_defaults['hc_ai_customer_bubble_bg_color'];"),
  'legacy human-customer background stays aliased to the single visible customer palette');
assert.ok(ai.includes("$hc_ai_color_defaults['hc_ai_human_customer_bubble_text_color']=$hc_ai_color_defaults['hc_ai_customer_bubble_text_color'];"),
  'legacy human-customer foreground stays aliased to the single visible customer palette');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: v0.2.37 12 themes, mobile toolbar, circular icons, role-aware metadata and preview/frontend settings wiring.');
