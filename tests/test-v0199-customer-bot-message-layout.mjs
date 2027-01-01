import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');
const settings = read('helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php');

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
function parsePluginVersion(value) {
  const match = String(value).match(/^(\d+)\.(\d+)\.(\d+)$/);
  assert.ok(match, 'plugin version uses three numeric components');
  return match.slice(1).map(Number);
}
function comparePluginVersions(leftValue, rightValue) {
  const left = parsePluginVersion(leftValue);
  const right = parsePluginVersion(rightValue);
  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index];
  }
  return 0;
}
assert.ok(comparePluginVersions(headerVersion, '0.2.26') >= 0, 'plugin version is at least v0.2.26');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleStart = ai.indexOf('<style>', widgetStart);
const styleEnd = ai.indexOf('</style>', styleStart);
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(scriptMarker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleStart > widgetStart && styleEnd > styleStart, 'customer widget contains its active stylesheet');
assert.ok(scriptStart > styleEnd && scriptEnd > scriptStart, 'customer widget contains its active renderer script');

const widget = ai.slice(widgetStart, styleStart);
const css = ai.slice(styleStart, styleEnd);
const script = ai.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(script, { filename: 'HC_AI customer widget inline script' });

assert.ok(widget.includes('data-bot-name="<?php echo esc_attr($bot_name); ?>"'),
  'root exposes Bot Customization display name');
assert.ok(widget.includes('data-bot-icon="<?php echo esc_attr($bot_icon); ?>"'),
  'root exposes Bot Customization icon');
assert.ok(widget.includes('data-customer-name="<?php echo esc_attr($hc_customer_name); ?>"'),
  'root exposes the signed-in customer display name');
assert.match(widget, /wp_get_current_user\(\)/,
  'customer name is sourced from the current WordPress user when available');

assert.match(script, /root\.dataset\.botName/,
  'AI sender labels and transcript messages use the saved bot name');
assert.match(script, /root\.dataset\.botIcon/,
  'AI sender label uses the saved Bot Customization icon');
assert.match(script, /item\.type==='agent'\?'fa-headset'/,
  'human agent sender label has a headset icon');
assert.match(script, /m\.sender_name\|\|'Support specialist'/,
  'human agent name comes from the actual sender payload');
assert.match(script, /root\.dataset\.customerName/,
  'customer sender label uses the resolved customer display name');
assert.match(script, /bubbleNode\.insertBefore\(senderLabel,bubbleNode\.firstChild\)/,
  'sender labels are rendered inside the message bubble before its message content');
assert.doesNotMatch(script, /node\.insertBefore\(senderLabel,bubbleNode\)/,
  'sender labels are no longer rendered above the message bubble');
assert.match(script, /if\(item\.type==='bot'\|\|item\.type==='agent'\)\{\s*senderLabel\.classList\.add\('is-uncopyable'\)/,
  'only bot and agent sender labels are marked as non-copyable');
assert.match(script, /fragment\.querySelectorAll\('\.hc-ai-sender-label\.is-uncopyable'\)/,
  'the clipboard handler strips protected bot and agent sender labels from copied selections');
assert.match(script, /msgs\.addEventListener\('copy',hcCopyChatWithoutProtectedSenderLabels\)/,
  'copy filtering is delegated to the customer chat message region');
assert.match(script, /if\(!grouped\)\s*\{/,
  'sender labels appear once at the beginning of a grouped sender sequence');
assert.doesNotMatch(script, /node\.insertBefore\(avatarNode/,
  'renderer no longer creates per-message avatars');
assert.doesNotMatch(script, /node\.insertBefore\(spacer,node\.firstChild\)/,
  'renderer no longer reserves an avatar spacer');
assert.match(script, /oldAvatar\)\{oldAvatar\.remove\(\);\}/,
  'legacy avatar nodes are removed during normalization');

assert.match(css, /width:fit-content!important/,
  'message bubbles size to their rendered content');
assert.match(css, /max-width:min\(82%,560px\)!important/,
  'desktop message bubbles have a readable maximum width');
assert.match(css, /max-width:min\(90%,560px\)!important/,
  'mobile message bubbles remain constrained to the viewport');
assert.match(css, /\.hc-ai-sender-label\{/,
  'sender labels have a compact visual style');
assert.match(css, /\.msg-row\.user \.msg-bubble\{align-self:flex-end/,
  'customer message bubbles align to the right without avatar gutters');
assert.match(css, /\.msg-row\.other \.msg-bubble\{align-self:flex-start/,
  'AI and agent message bubbles align to the left without avatar gutters');
assert.match(css, /#hc-ai-input\{min-height:44px/,
  'composer input has a consistent desktop control size');
assert.match(css, /#hc-ai-form button:not\(\[hidden\]\)\{width:42px/,
  'desktop send and attach controls share normalized dimensions');
assert.match(css, /#hc-ai-form button:not\(\[hidden\]\)\{width:44px/,
  'mobile send and attach controls have touch-friendly dimensions');

for (const setting of ['hc_ai_bot_name', 'hc_ai_bot_icon']) {
  assert.ok(settings.includes('name="settings[' + setting + ']"'),
    'Bot Customization continues to expose ' + setting);
}
assert.match(css, /\.hc-ai-sender-label\.is-uncopyable,\s*#hc-ai-root#hc-ai-root#hc-ai-panel #hc-ai-messages \.hc-ai-sender-label\.is-uncopyable \*\{[\s\S]*?user-select:none!important/,
  'bot and agent sender labels are not selectable while message text remains selectable');

assert.match(script, /function showEscalationForm\(anchorMessage\)/,
  'handoff form creation receives the triggering assistant message as its anchor');
assert.match(script, /showEscalationFormReady\(anchorMessage,requestSession,requestGeneration\)/,
  'asynchronous follow-up check preserves the handoff message anchor and conversation generation');
assert.match(script, /if\(anchorMessage&&anchorMessage\.parentNode===msgs\)\{box\.__hcAnchorMessage=anchorMessage;msgs\.insertBefore\(box,anchorMessage\.nextSibling\);\}else\{msgs\.appendChild\(box\);\}/,
  'connection form is inserted immediately after the connecting assistant message, with a safe fallback');
assert.match(script, /if\(r\.data&&r\.data\.human_handoff_intent\)\{showEscalationForm\(botMsg\);\}/,
  'explicit handoff intent anchors the popup after its confirmation message');
assert.match(script, /cta\.addEventListener\('click',function\(\)\{showEscalationForm\(botMsg\);\}\)/,
  'manual connect CTA anchors the popup after the assistant message that offered it');


assert.match(script, /var anchoredForm=msgs\.querySelector\('\.hc-ai-escalation-form'\)/,
  'AI history/realtime reconciliation finds the currently anchored handoff form');
assert.match(script, /anchoredForm&&anchoredForm\.__hcAnchorMessage===node/,
  'the handoff form remains attached to the exact confirmation message');
assert.match(script, /if\(keepFormAfterNode\)msgs\.insertBefore\(anchoredForm,node\.nextSibling\)/,
  'message sequence reordering moves the handoff form with its confirmation instead of separating them');
assert.match(script, /box\.__hcAnchorMessage=anchorMessage/,
  'the form stores the message that triggered the connection prompt');

console.log('PASS: v0.2.27 in-bubble sender identity, non-copyable agent/Bot labels, five-minute grouping and anchored human handoff.');
