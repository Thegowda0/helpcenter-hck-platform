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
assert.ok(comparePluginVersions(headerVersion, '0.2.17') >= 0, 'plugin version is at least v0.1.196');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

console.log('All v0.2.17 bidirectional typing indicator and teardown checks passed.');
