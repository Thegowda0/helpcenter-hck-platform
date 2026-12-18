import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const portal = fs.readFileSync(
  'helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php',
  'utf8'
);
const marker = '<script data-cfasync="false">\n        (()=>{';
const markerAt = portal.indexOf(marker);
assert.ok(markerAt >= 0, 'main Agent Desk inline script exists');
const scriptStart = portal.indexOf('>', markerAt) + 1;
const scriptEnd = portal.indexOf('</script>', scriptStart);
assert.ok(scriptEnd > scriptStart, 'main Agent Desk inline script closes');

const inline = portal.slice(scriptStart, scriptEnd);
const handlerStart = inline.indexOf("document.querySelectorAll('[data-assist]')");
const handlerEnd = inline.indexOf('\n const titleEditModal', handlerStart);
assert.ok(handlerStart >= 0 && handlerEnd > handlerStart,
  'text-assist button handler exists');
const handlerSource = inline.slice(handlerStart, handlerEnd);

assert.match(handlerSource, /const ticketId=Number\(activeSupportTicketId\(\)\)\|\|0/,
  'text assist snapshots the selected ticket ID');
assert.match(handlerSource, /const resultText=response&&response\.data&&response\.data\.text/,
  'text assist validates the returned suggestion text');
assert.match(handlerSource,
  /Number\(activeSupportTicketId\(\)\)!==ticketId\|\|!replyBox\|\|String\(replyBox\.value\|\|''\)\.trim\(\)!==draft/,
  'text assist rejects responses for a different ticket or edited draft');
assert.match(handlerSource, /catch\(error\)[\s\S]*?post\(\) already reports/,
  'text assist handles request rejection after the shared helper reports it');
assert.match(handlerSource, /finally\{[\s\S]*?if\(button\.isConnected\)button\.disabled=false/,
  'text-assist button is restored without touching a detached element');

function makeHarness({ ticketId = 51, draft = 'Please check the order status.' } = {}) {
  const state = {
    ticketId,
    replyBox: {
      value: draft,
      inputEvents: 0,
      dispatchEvent() { this.inputEvents++; }
    },
    toasts: [],
    resolve: null,
    reject: null
  };
  const button = {
    dataset: { assist: 'grammar' },
    disabled: false,
    isConnected: true
  };
  const context = {
    document: { querySelectorAll: () => [button] },
    activeSupportTicketId: () => state.ticketId,
    $: () => state.replyBox,
    post: () => new Promise((resolve, reject) => {
      state.resolve = resolve;
      state.reject = reject;
    }),
    showAgentSystemToast: (...args) => state.toasts.push(args),
    Event: function Event(name, options) { this.type = name; this.options = options; },
    alert: message => { throw new Error('Unexpected alert: ' + message); }
  };
  vm.runInNewContext(handlerSource, context);
  return { state, button };
}

async function flushOne(harness) {
  assert.equal(typeof harness.state.resolve, 'function', 'request is started');
  harness.state.resolve({ success: true, data: { text: 'Rewritten support response.' } });
}

{
  const h = makeHarness();
  const pending = h.button.onclick();
  h.state.ticketId = 52;
  h.state.replyBox.value = 'A different conversation draft.';
  await flushOne(h);
  await pending;
  assert.equal(h.state.replyBox.value, 'A different conversation draft.',
    'a response for an old ticket must not overwrite the current composer');
  assert.ok(h.state.toasts.some(t => t[0] === 'info'),
    'stale ticket responses explain why the suggestion was not applied');
  assert.equal(h.button.disabled, false, 'button is re-enabled after a stale response');
}

{
  const h = makeHarness();
  const pending = h.button.onclick();
  h.state.replyBox.value = 'A draft edited while AI was working.';
  await flushOne(h);
  await pending;
  assert.equal(h.state.replyBox.value, 'A draft edited while AI was working.',
    'a response must not overwrite text edited during the request');
  assert.ok(h.state.toasts.some(t => t[0] === 'info'),
    'stale draft responses explain why the suggestion was not applied');
}

{
  const h = makeHarness();
  const pending = h.button.onclick();
  await flushOne(h);
  await pending;
  assert.equal(h.state.replyBox.value, 'Rewritten support response.',
    'a suggestion applies when the same ticket and exact draft remain active');
  assert.equal(h.state.replyBox.inputEvents, 1,
    'applying the suggestion emits input so composer listeners refresh');
  assert.equal(h.button.disabled, false, 'button is re-enabled after a valid response');
}

{
  const h = makeHarness();
  const pending = h.button.onclick();
  h.state.reject(new Error('Temporary transport failure'));
  await assert.doesNotReject(() => pending,
    'request failure is caught locally rather than escaping as an unhandled promise');
  assert.equal(h.button.disabled, false, 'button is re-enabled after request failure');
}

console.log('PASS: Agent Desk text assistance cannot overwrite a changed ticket/draft and handles rejected requests.');
