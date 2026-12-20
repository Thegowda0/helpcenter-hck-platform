import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

assert.ok(plugin.includes('* Version: 0.1.213'), 'plugin header is v0.1.213');
assert.ok(plugin.includes("define('HC_PLATFORM_VERSION', '0.1.213')"), 'runtime updater version matches the plugin header');

const themeStart = ai.indexOf('/* v0.1.213: Human Support uses the same saved bot theme tokens as AI chat.');
const styleEnd = ai.indexOf('</style>', themeStart);
assert.ok(themeStart >= 0 && styleEnd > themeStart, 'final Human Support theme layer exists after the older fixed-color rules');
const theme = ai.slice(themeStart, styleEnd);

const themeTokens = [
  '--hc-ai-header-bg-color',
  '--hc-ai-header-text-color',
  '--hc-ai-header-subtitle-color',
  '--hc-ai-avatar-bg-color',
  '--hc-ai-avatar-icon-color',
  '--hc-ai-messages-bg-color',
  '--hc-ai-human-customer-bubble-bg-color',
  '--hc-ai-human-customer-bubble-text-color',
  '--hc-ai-agent-bubble-bg-color',
  '--hc-ai-agent-bubble-text-color',
  '--hc-ai-agent-bubble-border-color',
  '--hc-ai-bot-bubble-bg-color',
  '--hc-ai-bot-bubble-text-color',
  '--hc-ai-system-notice-bg-color',
  '--hc-ai-system-notice-text-color',
  '--hc-ai-handoff-bg-color',
  '--hc-ai-handoff-text-color',
  '--hc-ai-send-bg-color',
  '--hc-ai-send-text-color',
  '--hc-ai-input-bg-color',
  '--hc-ai-input-text-color',
  '--hc-ai-input-border-color',
  '--hc-ai-typing-dot-color',
  '--hc-ai-footer-text-color'
];
for (const token of themeTokens) {
  assert.ok(theme.includes('var(' + token), 'Human Support theme uses saved token ' + token);
}
for (const control of [
  '#hc-ai-new', '#hc-ai-close', '#hc-ai-history-toggle', '#hc-ai-ai-return',
  '#hc-ai-ticket-return', '#hc-ai-mute-toggle', '#hc-ai-alert-settings-toggle',
  '#hc-ai-attach', '#hc-ai-send'
]) {
  assert.ok(theme.includes(control), 'Human Support theme colors the ' + control + ' control');
}
assert.match(theme, /\.hc-ai-alert-settings[\s\S]*var\(--hc-ai-messages-bg-color/,
  'notification settings use the same saved panel palette');
assert.match(theme, /\.hc-ai-human-history-closed[\s\S]*var\(--hc-ai-system-notice-bg-color/,
  'the closed-transcript notice uses the saved system-notice palette');
assert.doesNotMatch(theme, /#16835f|#278365|#16956b/,
  'the final Human Support theme no longer imposes the hard-coded green avatar, sender or agent accent');
assert.match(theme, /scroll-behavior:auto!important/,
  'human transcripts avoid smooth-scroll animation competing with user gestures');

assert.match(ai, /id="hc-ai-ai-return"[^>]*><i class="fa-solid <\?php echo esc_attr\(\$bot_icon\); \?>"/,
  'the AI-return action uses the administrator-selected bot icon');

const appendStart = ai.indexOf('function appendSupportMessage(');
const appendEnd = ai.indexOf('function ensureOlderMessagesControl', appendStart);
assert.ok(appendStart >= 0 && appendEnd > appendStart, 'support message renderer exists');
const append = ai.slice(appendStart, appendEnd);
assert.match(append, /var shouldAutoScroll=!historical&&hcIsNearBottom\(\)&&!hcUserScrollIntent/,
  'agent messages use the same near-bottom auto-scroll policy as every other sender');
const autoScrollExpression = (append.match(/var shouldAutoScroll=[^;]+;/) || [])[0] || '';
assert.doesNotMatch(autoScrollExpression, /type==='agent'/,
  'an incoming agent reply cannot force the viewer to the bottom while they read older messages');

const enterStart = ai.indexOf('function enterSupportMode(data,quiet)');
const enterEnd = ai.indexOf('function openCustomerImageLightbox', enterStart);
const enter = ai.slice(enterStart, enterEnd);
assert.match(enter, /if\(!quiet\)scrollBottom\(true\)/,
  'history hydration can render the converted/closed header without scheduling an early bottom jump');

const openStart = ai.indexOf('function openHumanTicket(ticketId)');
const openEnd = ai.indexOf('// Explicit human-ticket query links', openStart);
const open = ai.slice(openStart, openEnd);
assert.ok(openStart >= 0 && openEnd > openStart, 'human ticket open/recovery flow exists');
assert.match(open, /hcUserScrollIntent=false;hcCancelPendingAutoScroll\(false\)/,
  'opening a different ticket cancels the previous ticket scroll timer and starts a fresh reader context');
assert.ok(open.indexOf('msgs.appendChild(note)') >= 0 && open.indexOf('scrollBottom(true)') > open.indexOf('msgs.appendChild(note)'),
  'closed and converted read-only notices are appended before the one initial positioning');
assert.equal((open.match(/scrollBottom\(true\)/g) || []).length, 1,
  'opening a closed/follow-up ticket schedules only one initial bottom position');

const launchStart = ai.indexOf("launch.addEventListener('click'");
const launchEnd = ai.indexOf("close.addEventListener", launchStart);
const launch = ai.slice(launchStart, launchEnd);
assert.ok(launchStart >= 0 && launchEnd > launchStart, 'launcher click handler exists');
assert.doesNotMatch(launch, /scrollBottom\(true\)/,
  'reopening the already-loaded panel does not reset the reader to the bottom');
assert.doesNotMatch(launch, /hcUserScrollIntent=false/,
  'reopening the panel preserves the prior manual scroll intent');

const restoreStart = ai.indexOf('function restoreSupportTicketInternal()');
const restoreEnd = ai.indexOf('form.addEventListener', restoreStart);
const restore = ai.slice(restoreStart, restoreEnd);
assert.match(restore, /hcUserScrollIntent=false;hcCancelPendingAutoScroll\(false\)/,
  'a fresh page restore cancels stale pre-navigation scroll work');
assert.match(restore, /ensureOlderMessagesControl[\s\S]*?scrollBottom\(true\)/,
  'restored ticket history has a single post-hydration positioning point');

assert.match(ai, /function hcCancelPendingAutoScroll\(markUserIntent\)/,
  'scrolling has an explicit user-intent cancellation path');
assert.match(ai, /msgs\.addEventListener\('wheel',[\s\S]*?hcCancelPendingAutoScroll\(true\)/,
  'mouse/trackpad gestures cancel pending auto-scroll');
assert.match(ai, /msgs\.addEventListener\('touchmove',[\s\S]*?hcCancelPendingAutoScroll\(true\)/,
  'touch scrolling cancels pending auto-scroll when movement occurs');
assert.match(ai, /msgs\.addEventListener\('keydown',[\s\S]*?hcCancelPendingAutoScroll\(true\)/,
  'keyboard scrolling cancels pending auto-scroll');
assert.doesNotMatch(ai, /msgs\.addEventListener\('touchstart'/,
  'a simple tap does not falsely mark the transcript as manually scrolled');
assert.match(ai, /var atEnd=\(msgs\.scrollHeight-msgs\.scrollTop-msgs\.clientHeight\)<90/,
  'the reader-intent reset threshold matches the near-bottom auto-scroll threshold');

const helperStart = ai.indexOf('var hcScrollGeneration=0,hcPendingScrollTimer=null;');
const helperEnd = ai.indexOf('function typewriteText(', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'scroll scheduling helper block exists');
const helper = ai.slice(helperStart, helperEnd);
const timers = new Map();
const animationFrames = [];
let nextTimer = 1;
const fakeWindow = {
  requestAnimationFrame(callback) { animationFrames.push(callback); },
  setTimeout(callback) { const id = nextTimer++; timers.set(id, callback); return id; },
  clearTimeout(id) { timers.delete(id); }
};
const context = {
  msgs: { scrollHeight: 1200, scrollTop: 100, clientHeight: 400 },
  hcUserScrollIntent: false,
  window: fakeWindow
};
vm.runInNewContext(helper, context);

context.scrollBottom(true);
assert.equal(context.msgs.scrollTop, 1200, 'initial positioning moves the fresh ticket to its latest message');
context.msgs.scrollTop = 260;
context.hcCancelPendingAutoScroll(true);
for (const callback of animationFrames.splice(0)) callback();
for (const callback of [...timers.values()]) callback();
assert.equal(context.msgs.scrollTop, 260,
  'a user scroll gesture cancels both animation-frame and delayed jumps and preserves their reading position');
assert.equal(timers.size, 0, 'the delayed jump timer is cleared when the user starts scrolling');

context.msgs.scrollTop = 180;
context.scrollBottom(true);
assert.equal(context.msgs.scrollTop, 180,
  'later incoming messages cannot auto-scroll while the user has intentionally moved away from the bottom');

context.hcUserScrollIntent = false;
context.scrollBottom(true);
assert.equal(context.msgs.scrollTop, 1200,
  'auto-scroll resumes after the reader returns to the latest-message area');

console.log('PASS: v0.1.213 Human Support uses saved bot theme tokens/icons and closed/follow-up transcripts preserve manual scroll position.');
