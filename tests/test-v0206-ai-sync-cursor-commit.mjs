import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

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
assert.ok(comparePluginVersions(headerVersion, '0.1.211') >= 0, 'plugin version is at least v0.1.211');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches the plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(marker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget script exists');
const script = ai.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(script, { filename: 'HC AI incremental sync cursor recovery.js' });

const cursorStart = script.indexOf('function commitAiSyncCursor(');
const applyStart = script.indexOf('function applyAiRealtimeMessage(', cursorStart);
const applyEnd = script.indexOf('var aiRealtimeRestartTimer=null', applyStart);
assert.ok(cursorStart >= 0 && applyStart > cursorStart && applyEnd > applyStart,
  'cursor commit helper and message reconciler exist');
const cursorHelper = script.slice(cursorStart, applyStart);
const apply = script.slice(applyStart, applyEnd);

assert.ok(cursorHelper.includes('if(trackCursor===false)return;'),
  'realtime-only events do not move the HTTP recovery cursor');
assert.ok(cursorHelper.includes('aiSyncCursor=Math.max(aiSyncCursor,Number(messageId)||0)'));
assert.ok(cursorHelper.includes('aiSyncSequence=Math.max(aiSyncSequence,sequence)'));
assert.ok(apply.includes('if(!id)return false;'),
  'rows without a persisted message ID are rejected before cursor commit');
assert.ok(!apply.includes('aiSyncSequence=Math.max'),
  'message reconciler never advances its sequence cursor before completing the row');
assert.equal((apply.match(/commitAiSyncCursor\(id,committedSequence,trackCursor\)/g)||[]).length, 2,
  'existing/optimistic and newly-created message paths both commit cursors after reconciliation');
assert.ok(apply.includes('hcApplyChatGrouping();\n   commitAiSyncCursor(id,committedSequence,trackCursor);'),
  'message cursor is committed after the DOM reconciliation and grouping pass');
assert.ok(apply.includes("add(m.content,who,m.sources||[],true,who==='bot',id,false,committedSequence,m.created_at,senderId)"),
  'new sync bubbles do not mutate the cursor inside the generic add() renderer');

const pollStart = script.indexOf('function pollAiConversation(){');
const pollEnd = script.indexOf('function startAiConversationSync()', pollStart);
assert.ok(pollStart >= 0 && pollEnd > pollStart, 'incremental HTTP polling function exists');
const poll = script.slice(pollStart, pollEnd);
const rowLoop = poll.indexOf('for(var i=0;i<rows.length;i++)');
const invalidGuard = poll.indexOf('if(!applyAiRealtimeMessage(rows[i]))');
const highWater = poll.indexOf('var deliveredSequence=Number(r.data.last_sequence)||0');
const highWaterCommit = poll.indexOf('aiSyncSequence=deliveredSequence');
assert.ok(rowLoop >= 0 && invalidGuard > rowLoop && highWater > invalidGuard && highWaterCommit > highWater,
  'server high-water cursor is committed only after the ordered row loop succeeds');
assert.ok(poll.includes('return false;\n     }'),
  'a malformed row stops the batch without advancing beyond the last committed message');
assert.ok(poll.includes('return post(\'hc_ai_conversation_sync\''),
  'polling remains an awaitable recovery operation');
assert.ok(poll.includes('after_sequence:requestedSequence,after_id:requestedCursor'),
  'HTTP recovery continues from the last successfully committed sequence and ID');
assert.ok(poll.includes('if(aiSyncAgain){aiSyncAgain=false;window.setTimeout(pollAiConversation,0);}'),
  'a poll requested while another is active is still replayed after completion');

function createPollHarness(responses) {
  const calls = [];
  const applied = [];
  const context = {
    aiSyncBusy:false,busy:false,aiSyncAgain:false,aiSyncCursor:0,aiSyncSequence:0,
    aiSync:0,sessionId:'session-a',visitorId:'visitor-a',isolatedAiChat:false,
    hcConversationGeneration:7,activeConversationId:0,
    document:{hidden:false},panel:{hidden:false},supportMode:false,
    window:{setTimeout(fn){Promise.resolve().then(fn);return 1;}},
    console:{warn(){}},
    post(action,fields){
      calls.push({action,fields:Object.assign({},fields)});
      const response=responses.shift();
      if(!response)throw new Error('No mock sync response available');
      return Promise.resolve(response);
    },
    applyAiRealtimeMessage(message){
      const id=Number(message&&message.id)||0;
      if(!id)return false;
      applied.push(id);
      const sequence=Number(message.conversation_sequence)||0;
      context.aiSyncCursor=Math.max(context.aiSyncCursor,id);
      if(sequence>0)context.aiSyncSequence=Math.max(context.aiSyncSequence,sequence);
      return true;
    }
  };
  const wrapper=poll;
  vm.runInNewContext(wrapper+';globalThis.runPoll=pollAiConversation;',context);
  return {context,calls,applied,run:()=>context.runPoll()};
}

const harness=createPollHarness([
 {success:true,data:{conversation_id:55,messages:[
  {id:101,conversation_sequence:1,role:'user',content:'first'},
  {conversation_sequence:2,role:'assistant',content:'row with missing durable id'}
 ],last_sequence:2}},
 {success:true,data:{conversation_id:55,messages:[
  {id:102,conversation_sequence:2,role:'assistant',content:'recovered second row'}
 ],last_sequence:2}}
]);
await harness.run();
assert.equal(harness.context.aiSyncSequence,1,
  'a partially valid batch commits only the last successfully reconciled sequence');
assert.deepEqual(harness.applied,[101],
  'rows after the malformed entry are not applied out of order');
await harness.run();
assert.equal(harness.calls[1].fields.after_sequence,1,
  'the next HTTP poll retries from the last committed sequence');
assert.equal(harness.context.aiSyncSequence,2,
  'the recovered row advances the sequence after successful reconciliation');
assert.deepEqual(harness.applied,[101,102],
  'the previously skipped row is applied on the next poll');


const recoveryStart = script.indexOf('function recoverAiSend(');
const recoveryEnd = script.indexOf('function sendQuestion(', recoveryStart);
assert.ok(recoveryStart >= 0 && recoveryEnd > recoveryStart, 'AI timeout recovery function exists');
const recoverySource = script.slice(recoveryStart, recoveryEnd);
assert.match(recoverySource, /for\(var recoveryIndex=0;recoveryIndex<recoveryRows\.length;recoveryIndex\+\+\)/);
assert.match(recoverySource, /if\(!applyAiRealtimeMessage\(recoveryRows\[recoveryIndex\],true\)\)/);
assert.match(recoverySource, /if\(recoveryRowsReconciled\)[\s\S]*?aiSyncSequence=deliveredSequence/);
assert.doesNotMatch(recoverySource, /aiSyncSequence=Math\.max\(aiSyncSequence,Number\(r\.data\.last_sequence\)/,
  'timeout recovery must not advance the batch cursor before validating its rows');

function createRecoveryHarness(responses) {
  const calls = [];
  const applied = [];
  const botNodes = [];
  const waitBubble = {parentNode:{},removed:false,remove(){this.removed=true;this.parentNode=null;}};
  const userBubble = {dataset:{hcMessageId:'100'}};
  const context = {
    sessionId:'session-a',supportMode:false,visitorId:'visitor-a',isolatedAiChat:false,
    activeConversationId:55,aiSyncSequence:0,aiSyncCursor:0,aiSlowWaitTimer:77,
    aiPendingWaitBubble:waitBubble,console:{warn(){}},
    window:{
      clearTimeout(){},
      setTimeout(fn){Promise.resolve().then(fn);return 1;}
    },
    msgs:{
      querySelectorAll(selector){
        assert.equal(selector,'.hc-ai-msg.bot[data-hc-message-id]');
        return botNodes;
      }
    },
    post(action,fields){
      calls.push({action,fields:Object.assign({},fields)});
      const response=responses.shift();
      if(!response)throw new Error('No mocked timeout-recovery response remains');
      return Promise.resolve(response);
    },
    applyAiRealtimeMessage(message){
      const id=Number(message&&message.id)||0;
      if(!id)return false;
      applied.push(id);
      const sequence=Number(message.conversation_sequence)||0;
      context.aiSyncCursor=Math.max(context.aiSyncCursor,id);
      if(sequence>0)context.aiSyncSequence=Math.max(context.aiSyncSequence,sequence);
      if(message.role==='assistant')botNodes.push({dataset:{hcMessageId:String(id)}});
      return true;
    },
    add(){throw new Error('Recovery test should reconcile the saved answer, not add a timeout fallback');},
    showBotToast(){}
  };
  vm.runInNewContext(recoverySource+';globalThis.runRecovery=recoverAiSend;',context);
  return {context,calls,applied,waitBubble,userBubble,run:()=>context.runRecovery('session-a',userBubble,waitBubble,0)};
}

const recoveryHarness=createRecoveryHarness([
 {success:true,data:{conversation_id:55,messages:[
  {id:100,conversation_sequence:1,role:'user',client_message_id:'send-current',content:'question'},
  {conversation_sequence:2,role:'assistant',content:'malformed assistant row'}
 ],last_sequence:2}},
 {success:true,data:{conversation_id:55,messages:[
  {id:101,conversation_sequence:2,role:'assistant',content:'saved answer'}
 ],last_sequence:2}}
]);
await recoveryHarness.run();
assert.deepEqual(recoveryHarness.calls.map(call=>call.fields.after_sequence),[0,1],
  'timeout recovery retries from the last reconciled row, not the server batch high-water mark');
assert.deepEqual(recoveryHarness.applied,[100,101],
  'timeout recovery applies the malformed-row retry after the valid earlier row');
assert.equal(recoveryHarness.context.aiSyncSequence,2,
  'timeout recovery advances the sequence after the retried row is reconciled');
assert.equal(recoveryHarness.waitBubble.removed,true,
  'the pending loading bubble is cleaned up after the saved answer is recovered');
console.log('PASS: timeout recovery commits its sequence only after every returned row is reconciled');

const applyStartForWait = script.indexOf('function applyAiRealtimeMessage(');
const applyEndForWait = script.indexOf('var aiRealtimeRestartTimer=null',applyStartForWait);
assert.ok(applyStartForWait>=0&&applyEndForWait>applyStartForWait,'live AI message reconciler exists');
const applyForWait = script.slice(applyStartForWait,applyEndForWait);
assert.match(applyForWait,/m\.role==='user'&&aiPendingWaitBubble&&m\.client_message_id[\s\S]*?aiPendingUserSequence=committedSequence/,
  'the pending turn boundary comes from the exact optimistic client-message echo');
assert.match(applyForWait,/m\.role==='assistant'&&aiPendingWaitBubble&&aiPendingUserSequence>0&&committedSequence>aiPendingUserSequence/,
  'an older assistant event cannot clear the current turn loading bubble');
assert.match(applyForWait,/window\.clearTimeout\(aiSlowWaitTimer\);aiSlowWaitTimer=null;/,
  'clearing the current loading bubble also clears its slow-wait timer');

function createTurnWaitHarness() {
  const cleared=[];
  const pending={parentNode:{},removed:false,remove(){this.removed=true;this.parentNode=null;}};
  const optimistic={dataset:{},setAttribute(){},querySelector(){return null;}};
  const context={
    aiPendingWaitBubble:pending,aiPendingClientMessageId:'send-current',aiPendingUserSequence:0,
    aiSlowWaitTimer:77,aiSyncCursor:0,aiSyncSequence:0,lastQuestion:'',
    window:{clearTimeout(id){cleared.push(id);}},
    msgs:{querySelector(){return null;},querySelectorAll(){return [];}},
    findAiOptimisticMessageByClientId(){return optimistic;},
    placeAiMessageBySequence(){},hcApplyChatGrouping(){},commitAiSyncCursor(){},
    add(){return {};},document:{createElement(){throw new Error('No source node expected');}}
  };
  vm.runInNewContext(applyForWait+';globalThis.applyMessage=applyAiRealtimeMessage;',context);
  return {context,pending,cleared,apply:(message)=>context.applyMessage(message,true)};
}
const turnHarness=createTurnWaitHarness();
assert.equal(turnHarness.apply({id:200,conversation_sequence:6,role:'user',client_message_id:'send-current',content:'pending question'}),true);
assert.equal(turnHarness.context.aiPendingUserSequence,6,
  'the pending user turn is linked to its own persisted conversation sequence');
assert.equal(turnHarness.apply({id:201,conversation_sequence:5,role:'assistant',content:'older replayed answer'}),true);
assert.equal(turnHarness.pending.removed,false,
  'an assistant event older than the pending user turn leaves the typing bubble visible');
assert.equal(turnHarness.context.aiPendingWaitBubble,turnHarness.pending);
assert.equal(turnHarness.apply({id:202,conversation_sequence:7,role:'assistant',content:'current answer'}),true);
assert.equal(turnHarness.pending.removed,true,
  'the assistant response after the matching user turn removes the typing bubble');
assert.deepEqual(turnHarness.cleared,[77],
  'the slow-wait timeout is cancelled when the matching assistant response arrives');
console.log('PASS: realtime assistant replay cannot prematurely clear a newer customer turn loading state');

function createExhaustedRecoveryHarness(savedUserId) {
  const calls=[],buttons=[],toasts=[],retryQuestions=[],failureBubbles=[];
  const waitBubble={parentNode:{},removed:false,remove(){this.removed=true;this.parentNode=null;}};
  const context={
    sessionId:'session-a',supportMode:false,currentTicket:null,busy:false,
    visitorId:'visitor-a',isolatedAiChat:false,activeConversationId:55,
    aiSyncSequence:0,aiSyncCursor:0,aiSlowWaitTimer:77,
    aiPendingWaitBubble:waitBubble,aiPendingClientMessageId:'send-original',aiPendingUserSequence:0,
    console:{warn(){}},
    window:{clearTimeout(){},setTimeout(fn,ms){assert.equal(ms,3000);Promise.resolve().then(fn);return 99;}},
    msgs:{querySelectorAll(){return [];}},
    post(action,fields){calls.push({action,fields:Object.assign({},fields)});return Promise.resolve({success:true,data:{conversation_id:55,messages:[],last_sequence:0}});},
    applyAiRealtimeMessage(){return true;},
    add(content){const bubble={content,children:[],appendChild(child){this.children.push(child);}};failureBubbles.push(bubble);return bubble;},
    document:{createElement(tag){const handlers={};const button={tag,handlers,disabled:false,setAttribute(){},addEventListener(name,fn){handlers[name]=fn;}};buttons.push(button);return button;}},
    showBotToast(message){toasts.push(message);},
    sendQuestion(question){retryQuestions.push(question);}
  };
  vm.runInNewContext(recoverySource+';globalThis.runRecovery=recoverAiSend;',context);
  const userBubble={dataset:{hcMessageId:savedUserId?'100':''}};
  return {context,calls,buttons,toasts,retryQuestions,failureBubbles,waitBubble,
    run:()=>context.runRecovery('session-a',userBubble,waitBubble,0,'How do I update my order?')};
}
const unknownRecovery=createExhaustedRecoveryHarness(false);
await unknownRecovery.run();
assert.equal(unknownRecovery.calls.length,45,'bounded recovery makes no more than 45 incremental checks');
assert.match(unknownRecovery.failureBubbles[0].content,/could not confirm whether your question was saved or answered/,
  'a timeout with no persisted user echo is not falsely described as saved');
assert.equal(unknownRecovery.toasts[0],'The send could not be confirmed. Check your conversation before trying again.');
assert.equal(unknownRecovery.buttons[0].textContent,'Send as new message');
unknownRecovery.buttons[0].handlers.click();
assert.deepEqual(unknownRecovery.retryQuestions,['How do I update my order?'],
  'the deliberate retry preserves the original question text');
const savedRecovery=createExhaustedRecoveryHarness(true);
await savedRecovery.run();
assert.match(savedRecovery.failureBubbles[0].content,/Your question was saved, but the assistant did not finish its reply/,
  'a persisted user message is distinguished from an unconfirmed transport failure');
assert.equal(savedRecovery.buttons[0].title,'Creates a new message; it does not resend the uncertain request.');
savedRecovery.buttons[0].handlers.click();
assert.deepEqual(savedRecovery.retryQuestions,['How do I update my order?'],
  'a saved-but-unanswered retry is explicitly sent as a new turn');
assert.equal(savedRecovery.waitBubble.removed,true,'the wait bubble is removed after bounded recovery');
console.log('PASS: AI timeout recovery distinguishes saved from unconfirmed questions and offers an explicit new-message retry');

console.log('PASS: v0.1.211 AI sync commits cursors only after successful message reconciliation and safely retries partial batches.');
