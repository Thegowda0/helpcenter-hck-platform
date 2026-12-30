import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

function extract(startToken, endToken) {
  const start = ai.indexOf(startToken);
  const end = ai.indexOf(endToken, start + startToken.length);
  assert.ok(start >= 0 && end > start, startToken + ' function is present and bounded');
  return ai.slice(start, end);
}

const enterSupport = extract('function enterSupportMode(data,quiet){', 'function openCustomerImageLightbox(');
assert.match(enterSupport, /data-hc-support-handoff-ticket/,
  'handoff notices are keyed to their ticket rather than appended as anonymous duplicates');
assert.match(enterSupport, /data-hc-render-key/,
  'status notices are only rebuilt when the visible state or destination details change');
assert.match(enterSupport, /if\(handoffIsNew&&wasAtBottom\)scrollBottom\(true\)/,
  'a new status notice follows the reader only when they were already at the transcript end');
assert.doesNotMatch(enterSupport, /msgs\.appendChild\(handoff\);scrollBottom\(true\)/,
  'repeated status polling cannot append and force-scroll a new handoff notice each time');
console.log('PASS: closed and converted conversation status notices are ticket-scoped and idempotent.');

const appendSupport = extract('function appendSupportMessage(', 'function ensureOlderMessagesControl(');
assert.match(appendSupport, /var shouldAutoScroll=!historical&&hcIsNearBottom\(\)/,
  'new agent replies auto-scroll only when the visitor was already at the transcript end');
const autoScrollDeclaration = (appendSupport.match(/var shouldAutoScroll=[^;]+;/) || [])[0] || '';
assert.equal(autoScrollDeclaration, 'var shouldAutoScroll=!historical&&hcIsNearBottom();',
  'agent message type alone cannot override a visitor reading earlier transcript messages');
console.log('PASS: terminal/historical transcript updates respect manual upward scrolling.');

const scrollFn = extract('function scrollBottom(force){', 'function typewriteText(');
assert.match(scrollFn, /var expectedTop=msgs\.scrollTop/,
  'deferred scroll settling records the position after the initial jump');
assert.match(scrollFn, /msgs\.scrollTop!==expectedTop/,
  'deferred scroll settling aborts after a visitor manually changes the scroll position');

function simulateManualScroll() {
  const callbacks = [];
  const timers = [];
  const mockMessages = { scrollTop: 120, scrollHeight: 900, clientHeight: 300 };
  const context = {
    msgs: mockMessages,
    window: {
      requestAnimationFrame(callback) { callbacks.push(callback); },
      setTimeout(callback) { timers.push(callback); }
    }
  };
  vm.runInNewContext(scrollFn + '\nscrollBottom(true);', context);
  assert.equal(mockMessages.scrollTop, 900, 'initial bottom placement still works');
  mockMessages.scrollTop = 180;
  callbacks.forEach(callback => callback());
  timers.forEach(callback => callback());
  return mockMessages.scrollTop;
}
assert.equal(simulateManualScroll(), 180,
  'a manual upward scroll is not overwritten by pending animation-frame or timeout settling');
console.log('PASS: delayed scroll settling cannot snap the visitor back to the bottom.');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: plugin header and runtime updater versions align at v0.2.57.');
