import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(path, 'utf8');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const aiPhp = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const liveSupport = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const hckCustomer = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.js');
const hckCustomerCss = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.css');
const agentCss = read('helpcenter-hck-platform/helpcenter/assets/css/hc-agent-chat-standard.css');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

// Validate the customer ticket script and active HelpCenter widget script syntax.
new vm.Script(hckCustomer, { filename: 'HCK customer.js' });
const widgetStart = aiPhp.indexOf('public static function widget()');
const styleEnd = aiPhp.indexOf('</style>', widgetStart);
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = aiPhp.indexOf(scriptMarker, styleEnd);
const scriptEnd = aiPhp.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart, 'HelpCenter customer widget script is extractable');
new vm.Script(aiPhp.slice(scriptStart + scriptMarker.length, scriptEnd), { filename: 'HelpCenter customer widget.js' });

// Existing HelpCenter visitor typing is authenticated to the exact support session.
const visitorTyping = liveSupport.slice(liveSupport.indexOf('public static function visitor_typing()'), liveSupport.indexOf('public static function admin_typing()'));
assert.ok(visitorTyping.includes('HC_AI_Platform::session_hash($session)'), 'customer typing verifies the support session hash');
assert.ok(visitorTyping.includes("publish_ticket_event($ticket_id, 'typing.visitor'"), 'customer typing is delivered as a realtime event to the assigned agent');
const adminTyping = liveSupport.slice(liveSupport.indexOf('public static function admin_typing()'), liveSupport.indexOf('public static function admin_conversations_live()'));
assert.ok(adminTyping.includes("(int) $ticket->assigned_agent_id !== get_current_user_id()"), 'only the assigned agent can publish HelpCenter typing state');
assert.ok(adminTyping.includes("publish_ticket_event($ticket_id, 'typing.agent'"), 'agent typing is sent to the customer through the existing ticket event fan-out');

// HelpCenter Agent Desk receives customer typing and publishes its own state.
assert.ok(portal.includes("if(eventName==='typing.visitor'){setHelpCenterCustomerTypingIndicator(!!ev.typing,id);return;}"), 'HelpCenter Agent Desk handles visitor typing events');
assert.ok(portal.includes("post('hc_ai_escalation_admin_typing',{ticket_id:ticketId,typing:typing?1:0})"), 'HelpCenter agent typing uses the assigned-agent-checked endpoint');
assert.ok(portal.includes("agentTypingBubble(box,'hc-agent-typing-indicator','Customer is typing')"), 'HelpCenter Agent Desk shows an incoming customer typing bubble');
assert.ok(portal.includes('pingHelpCenterAgentTyping(!!this.value.trim())'), 'HelpCenter agent typing is sent from the active reply composer');
assert.ok(portal.includes('setTimeout(()=>setHelpCenterCustomerTypingIndicator(false,ticketId),4800)'), 'HelpCenter agent bubble has a receiver-side expiry');

// HCK uses role-separated ticket channels; typing does not share the message event.
assert.ok(hckCustomer.includes("publishTo('hck-customer-' + ticketId, 'hck.typing'"), 'HCK customer publishes typing only to its customer channel');
assert.ok(hckCustomer.includes("eventName === 'hck.typing'"), 'HCK customer listens for the agent typing event');
assert.ok(hckCustomer.includes("'hck-agent-' + Number(data.ticketId || 0)"), 'HCK customer only accepts typing from its ticket agent channel');
assert.ok(hckCustomer.includes("replyTextarea.addEventListener('input', function() { hckCustomerPingTyping"), 'HCK customer input triggers throttled typing state');
assert.ok(hckCustomer.includes('hckCustomerStopTyping();') && hckCustomer.includes('window.addEventListener(\'pagehide\', hckCustomerStopTyping)'), 'HCK customer sends stop state on submit, blur/idle and page exit');
assert.ok(portal.includes("publishTo('hck-agent-'+ticketId,'hck.typing'"), 'HCK agent publishes typing only to its agent channel');
assert.ok(portal.includes("eventName==='hck.typing'&&channelName==='hck-customer-'+ticketId"), 'HCK Agent Desk listens only to customer typing on its assigned ticket channel');
assert.ok(portal.includes("agentTypingBubble(box,'hc-hck-typing-indicator','Customer is typing')"), 'HCK Agent Desk shows a customer typing bubble');
assert.ok(portal.includes('pingHckAgentTyping(!!this.value.trim())'), 'HCK agent typing is sent from the active reply composer');
assert.ok(portal.includes('setTimeout(()=>setHckCustomerTypingIndicator(false,ticketId),4800)'), 'HCK Agent Desk typing bubbles expire if a stop event is missed');

// Typing payloads contain state metadata only, never the draft or key contents.
const customerPublishStart = hckCustomer.indexOf('function hckCustomerPublishTyping(typing)');
const customerPublishEnd = hckCustomer.indexOf('function hckCustomerStopTyping()', customerPublishStart);
assert.ok(customerPublishStart >= 0 && customerPublishEnd > customerPublishStart, 'HCK customer typing publisher is bounded');
const customerPublish = hckCustomer.slice(customerPublishStart, customerPublishEnd);
assert.ok(customerPublish.includes('ticket_id: ticketId') && customerPublish.includes('typing: !!typing'), 'HCK customer typing sends ticket identity and a boolean only');
assert.ok(!customerPublish.includes('content:') && !customerPublish.includes('replyTextarea.value'), 'HCK customer typing never publishes draft text');
const agentPublishStart = portal.indexOf('function publishHckAgentTyping(ticketId,typing)');
const agentPublishEnd = portal.indexOf('function stopHckAgentTyping()', agentPublishStart);
assert.ok(agentPublishStart >= 0 && agentPublishEnd > agentPublishStart, 'HCK agent typing publisher is bounded');
const agentPublish = portal.slice(agentPublishStart, agentPublishEnd);
assert.ok(agentPublish.includes('ticket_id:ticketId') && agentPublish.includes('typing:!!typing'), 'HCK agent typing sends ticket identity and a boolean only');
assert.ok(!agentPublish.includes('content:') && !agentPublish.includes('replyText.value'), 'HCK agent typing never publishes draft text');

// Indicators are separate from transcript messages and respect reduced motion.
assert.ok(hckCustomer.includes("node.className = 'hck-typing-indicator hck-typing-agent'"), 'HCK customer indicator is a standalone status node');
assert.ok(hckCustomerCss.includes('.hck-typing-indicator') && hckCustomerCss.includes('@media(prefers-reduced-motion:reduce)'), 'HCK customer dots are styled and honor reduced-motion preferences');
assert.ok(agentCss.includes('.hc-agent-typing-indicator') && agentCss.includes('.hc-hck-typing-indicator'), 'Agent Desk typing bubbles are styled for both products');
assert.ok(agentCss.includes('@media(prefers-reduced-motion:reduce)'), 'Agent Desk typing animation honors reduced-motion preferences');
assert.ok(aiPhp.includes('msgs.appendChild(supportTypingNode)'), 'HelpCenter customer agent-typing bubble appears after the latest message');
assert.ok(aiPhp.includes('supportAgentTypingExpiry=setTimeout'), 'HelpCenter customer typing state has a timeout fallback');

// A transport stop cancels the receiver expiry, so it must also remove the visible node.
// This path is used when a ticket becomes terminal and when the visitor changes conversations.
const stopTransportStart = aiPhp.indexOf('function stopSupportTransport()');
const stopTransportEnd = aiPhp.indexOf('function startIndependentAiChat()', stopTransportStart);
assert.ok(stopTransportStart >= 0 && stopTransportEnd > stopTransportStart, 'support transport teardown is bounded');
const stopTransport = aiPhp.slice(stopTransportStart, stopTransportEnd);
assert.ok(stopTransport.includes('if(supportTypingNode){supportTypingNode.remove();supportTypingNode=null;}'),
  'stopping support transport removes and clears the customer-side presence node');
const syncSupportStart = aiPhp.indexOf('function syncSupportData(');
const syncSupportEnd = aiPhp.indexOf('function pollSupport()', syncSupportStart);
const syncSupport = aiPhp.slice(syncSupportStart, syncSupportEnd);
assert.ok(syncSupport.includes("['closed','converted','pending_email','archived'].indexOf(status)!==-1") &&
  syncSupport.includes('stopSupportTransport()'),
  'closed, converted, email-follow-up and archived conversations tear down their typing presence');

// Visitor stop timers are bound to the ticket/session where typing began.
// A ticket switch must never send the old ticket's stop event to the new ticket.
const visitorTypingStart = aiPhp.indexOf('function stopVisitorTyping()');
const visitorTypingEnd = aiPhp.indexOf('function syncSupportData(', visitorTypingStart);
assert.ok(visitorTypingStart >= 0 && visitorTypingEnd > visitorTypingStart,
  'visitor typing lifecycle helpers are present and bounded');
const visitorTypingCode = aiPhp.slice(visitorTypingStart, visitorTypingEnd);
assert.ok(visitorTypingCode.includes("var ticketId=Number(supportTypingTicket)||0,typingSession=String(supportTypingSession||'')"),
  'visitor typing teardown captures the last active ticket and session');
assert.ok(visitorTypingCode.includes('session_id:typingSession,ticket_id:ticketId,typing:0'),
  'visitor typing stop events use the captured ticket/session');
const pingVisitorFn = visitorTypingCode.slice(visitorTypingCode.indexOf('function pingVisitorTyping('));
assert.ok(pingVisitorFn.includes("var ticketId=Number(currentTicket.id)||0,typingSession=String(sessionId||'')"),
  'visitor typing captures the active ticket/session before scheduling its idle timer');
assert.ok(pingVisitorFn.includes('session_id:typingSession,ticket_id:ticketId,typing:0'),
  'visitor typing idle timeout does not read a later currentTicket/sessionId');
assert.ok(pingVisitorFn.includes('supportTypingTicket!==ticketId||supportTypingSession!==typingSession') &&
  pingVisitorFn.includes('supportTypingSentAt=0'),
  'switching ticket/session resets the heartbeat throttle so first input is delivered');
assert.ok(stopTransport.includes('stopVisitorTyping();'),
  'support transport teardown sends a stop event for the ticket that was actually typing');

function makeVisitorTypingContext(ticketId, session) {
  const requests = [];
  const timers = new Map();
  const cleared = [];
  let nextTimer = 0;
  return {
    requests,
    timers,
    cleared,
    currentTicket: { id: ticketId },
    supportMode: true,
    sessionId: session,
    supportTypingTimer: null,
    supportTypingSentAt: 0,
    supportTypingTicket: 0,
    supportTypingSession: '',
    Date: { now: () => 5000 },
    post(action, payload) {
      requests.push({ action, payload: { ...payload } });
      return Promise.resolve({ success: true });
    },
    setTimeout(callback, delay) {
      const id = ++nextTimer;
      timers.set(id, { callback, delay });
      return id;
    },
    clearTimeout(id) {
      cleared.push(id);
      timers.delete(id);
    }
  };
}
const timerContext = makeVisitorTypingContext(101, 'session-A');
vm.runInNewContext(visitorTypingCode + '\npingVisitorTyping(true);', timerContext);
assert.equal(timerContext.requests[0].payload.ticket_id, 101);
assert.equal(timerContext.requests[0].payload.session_id, 'session-A');
assert.equal(timerContext.requests[0].payload.typing, 1);
const idleTimer = Array.from(timerContext.timers.values())[0];
timerContext.currentTicket.id = 202;
timerContext.sessionId = 'session-B';
idleTimer.callback();
assert.equal(timerContext.requests[1].payload.ticket_id, 101,
  'a delayed stop event remains bound to the ticket where typing began');
assert.equal(timerContext.requests[1].payload.session_id, 'session-A',
  'a delayed stop event remains bound to the original support session');
assert.equal(timerContext.requests[1].payload.typing, 0);

const teardownContext = makeVisitorTypingContext(303, 'session-C');
teardownContext.supportTypingTicket = 303;
teardownContext.supportTypingSession = 'session-C';
teardownContext.supportTypingTimer = 77;
vm.runInNewContext(visitorTypingCode + '\nstopVisitorTyping();', teardownContext);
assert.deepEqual(teardownContext.cleared, [77], 'support teardown cancels its pending visitor typing timer');
assert.equal(teardownContext.requests[0].payload.ticket_id, 303);
assert.equal(teardownContext.requests[0].payload.session_id, 'session-C');
assert.equal(teardownContext.requests[0].payload.typing, 0,
  'support teardown sends a stop state for the original ticket');
assert.equal(teardownContext.supportTypingTicket, 0);
assert.equal(teardownContext.supportTypingSession, '');
assert.equal(teardownContext.supportTypingSentAt, 0);

// Agent Desk grouping must survive realtime rerenders and use stable sender identity.
const groupingStart = portal.indexOf('function messageSenderType(m)');
const groupingEnd = portal.indexOf('function handoffRead(', groupingStart);
assert.ok(groupingStart >= 0 && groupingEnd > groupingStart,
  'Agent Desk sender normalization and five-minute grouping helpers are present');
const groupingCode = portal.slice(groupingStart, groupingEnd);
const groupingRuntime = {};
vm.runInNewContext(groupingCode, groupingRuntime);
const groupedMessage = (senderType, senderId, name, time) => ({
  sender_type: senderType,
  sender_user_id: senderId,
  sender_name: name,
  created_at: time
});
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('agent', 14, 'Alex Smith', '2026-12-21 10:00:00'),
    groupedMessage('staff', 14, 'Alex Smith', '2026-12-21 10:05:00')
  ),
  true,
  'the same agent groups messages at the five-minute boundary'
);
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('agent', 14, 'Alex Smith', '2026-12-21 10:00:00'),
    groupedMessage('agent', 14, 'Alex Smith', '2026-12-21 10:05:01')
  ),
  false,
  'the same sender does not group messages more than five minutes apart'
);
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('agent', 14, 'Alex Smith', '2026-12-21 10:00:00'),
    groupedMessage('agent', 25, 'Alex Smith', '2026-12-21 10:01:00')
  ),
  false,
  'two different agents with identical display names are never grouped when their IDs differ'
);
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('agent', 0, '  Alex   Smith ', '2026-12-21 10:00:00'),
    groupedMessage('agent', 0, 'alex smith', '2026-12-21 10:04:00')
  ),
  true,
  'legacy messages without sender IDs use normalized display names as a fallback'
);
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('agent', 14, 'Alex Smith', '2026-12-21 10:00:00'),
    groupedMessage('customer', 14, 'Alex Smith', '2026-12-21 10:01:00')
  ),
  false,
  'customer and agent rows never collapse into one sender group'
);
assert.equal(
  groupingRuntime.messageWithinGroup(
    groupedMessage('system', 0, 'System', '2026-12-21 10:00:00'),
    groupedMessage('system', 0, 'System', '2026-12-21 10:01:00')
  ),
  false,
  'system notices remain standalone rows'
);
assert.equal(
  groupingRuntime.messageGroupKey({ sender_type: 'agent', sender_id: 42, sender_name: 'Alex Smith' }),
  'agent:id:42',
  'group identity supports the legacy sender_id field'
);
const messageHtmlStart = portal.indexOf('function messageHTML(m,previous)');
const messageHtmlEnd = portal.indexOf('function refreshAgentTranscriptGrouping()', messageHtmlStart);
assert.ok(messageHtmlStart >= 0 && messageHtmlEnd > messageHtmlStart,
  'Agent Desk message HTML renderer is bounded');
assert.ok(
  portal.slice(messageHtmlStart, messageHtmlEnd).includes('let userId=Number(m.sender_user_id||m.user_id||m.sender_id||0)'),
  'Agent Desk DOM retains sender_id so later regrouping does not merge different same-name agents'
);

// The shared Agent Desk renderer is intentionally idempotent: repeated heartbeats
// reuse the existing status node rather than appending another one.
const typingBubbleStart = portal.indexOf('function agentTypingBubble(');
const typingBubbleEnd = portal.indexOf('function setHelpCenterCustomerTypingIndicator', typingBubbleStart);
const typingBubble = portal.slice(typingBubbleStart, typingBubbleEnd);
assert.ok(typingBubble.includes("box.querySelector('.'+className)") && typingBubble.includes('if(!node){'),
  'Agent Desk typing heartbeat reuses one existing bubble per transcript');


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
assert.ok(comparePluginVersions(headerVersion, '0.2.20') >= 0, 'plugin version is at least v0.2.20');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.2.20 bidirectional typing, ticket-switch and teardown checks passed.');
