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

console.log('PASS: v0.1.211 AI sync commits cursors only after successful message reconciliation and safely retries partial batches.');
