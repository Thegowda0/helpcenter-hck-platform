import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const live = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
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
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches plugin header');

assert.ok(live.includes("add_action('wp_ajax_hc_ai_escalation_restore_staged', array(__CLASS__, 'restore_staged_attachments'))"),
  'authenticated staged-attachment restoration action is registered');
assert.ok(live.includes("add_action('wp_ajax_nopriv_hc_ai_escalation_restore_staged', array(__CLASS__, 'restore_staged_attachments'))"),
  'guest staged-attachment restoration action is registered');

const restoreStart = live.indexOf('public static function restore_staged_attachments()');
const restoreEnd = live.indexOf('private static function staged_registry_mark_ready(', restoreStart);
assert.ok(restoreStart >= 0 && restoreEnd > restoreStart, 'server-side staged restore endpoint exists');
const restore = live.slice(restoreStart, restoreEnd);
assert.ok(restore.includes('self::staged_upload_context()'),
  'restore endpoint uses the same exact ticket/session or agent-owner validation as stage/send/cancel');
assert.ok(restore.includes("if ((string)$ticket->status === 'converted')"),
  'converted tickets do not rehydrate files into the read-only HelpCenter composer');
assert.ok(restore.includes('self::staged_registry_adopt_legacy((int)$ticket->id,$sender,$owner)'),
  'legacy staged transient rows are adopted before the durable listing is returned');
assert.match(restore, /ticket_id=%d AND owner_hash=%s AND sender=%s\s+AND status='ready' AND expires_at >= %s AND stored_path<>''/,
  'only ready, unexpired staged files for the current ticket, exact owner and sender are listed');
assert.match(restore, /ORDER BY created_at ASC,id ASC LIMIT 3/,
  'restoration returns at most the supported three staged files in original order');
assert.match(restore, /is_file\(\$stored_path\) \|\| !is_readable\(\$stored_path\)/,
  'missing or unreadable local staged files are not offered for resend');
assert.match(restore, /status IN \('uploading','sending','deleting'\)/,
  'the endpoint reports in-flight reservations separately from ready files');
assert.match(restore, /'token'=>\$token[\s\S]*?'name'=>sanitize_file_name[\s\S]*?'size'=>max[\s\S]*?'kind'=>sanitize_key/,
  'the response returns only an opaque token and safe display metadata');
const responseStart = restore.indexOf('self::send_json_success_fast(');
const response = restore.slice(responseStart);
assert.ok(responseStart >= 0 && response.includes("'files'=>$files") && !response.includes("'stored_path'"),
  'raw local paths and R2 object keys are never sent to the browser');
assert.ok(restore.includes('self::staged_index_rebuild((int)$ticket->id,$owner)'),
  'the legacy transient index is rebuilt from the durable registry after restoration');

const widgetStart = ai.indexOf('public static function widget()');
const styleEnd = ai.indexOf('</style>', widgetStart);
const marker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(marker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleEnd > widgetStart && scriptStart > styleEnd && scriptEnd > scriptStart,
  'active customer widget script exists');
const script = ai.slice(scriptStart + marker.length, scriptEnd);
new vm.Script(script, { filename: 'HC staged attachment rehydration.js' });

const clearStart = script.indexOf('function clearStagedSupportView()');
const helperEnd = script.indexOf('function cancelStagedSupport(token,node)', clearStart);
assert.ok(clearStart >= 0 && helperEnd > clearStart, 'ticket-scoped staged restore and view-reset helpers exist');
const helpers = script.slice(clearStart, helperEnd);
assert.ok(helpers.includes("postSupportStaged('hc_ai_escalation_restore_staged',{})"),
  'customer widget calls the owner-scoped server restore endpoint');
assert.ok(helpers.includes('/^[a-f0-9]{36}$/'),
  'restored tokens are validated before entering the composer');
assert.ok(helpers.includes('known[token]'),
  'realtime/local duplicates are deduplicated by staged token');
assert.ok(helpers.includes('supportStageRestoreGeneration'),
  'late results from a previous ticket are prevented from overwriting the newly selected ticket');
assert.ok(helpers.includes('supportStagePendingCount'),
  'in-flight uploads are shown as pending and prevent starting another upload');
assert.ok(helpers.includes('restoreStagedSupportFiles(attempt+1)'),
  'a refreshed page briefly retries while a prior upload/send request is still finishing');
assert.ok(!helpers.slice(0, helpers.indexOf('function restoreStagedSupportFiles')).includes('hc_ai_escalation_cancel_staged'),
  'clearing the old ticket chip view does not delete the server-side staged file');

const restoreFlowStart = script.indexOf('function restoreSupportTicketInternal()');
const restoreFlowEnd = script.indexOf('\n form.addEventListener', restoreFlowStart);
const restoreFlow = script.slice(restoreFlowStart, restoreFlowEnd);
assert.ok(restoreFlow.includes('restoreStagedSupportFiles();'),
  'initial active human-ticket restoration rehydrates staged files after transcript hydration');

const openStart = script.indexOf('function openHumanTicket(');
const openEnd = script.indexOf('\n // Explicit human-ticket query links', openStart);
const open = script.slice(openStart, openEnd);
assert.ok(open.includes('if(Number(previousTicket&&previousTicket.id)!==ticketId)clearStagedSupportView()'),
  'switching tickets clears only the previous ticket chips before opening the new ticket');
assert.ok(open.includes('refreshConversationPicker();restoreStagedSupportFiles();'),
  'opening a human-history ticket rehydrates only that ticket’s staged files');

const returnStart = script.indexOf('function returnToAiConversation()');
const returnEnd = script.indexOf('var hcHumanOpenGeneration=0;', returnStart);
assert.ok(returnStart >= 0 && returnEnd > returnStart, 'return-to-AI handler exists');
assert.ok(script.slice(returnStart, returnEnd).includes('clearStagedSupportView()'),
  'returning to AI clears the human-only chip view without cancelling the server-side files');

const pageShowStart = script.indexOf("window.addEventListener('pageshow'");
const pageShow = script.slice(pageShowStart, script.indexOf('hcInitialPageRestore();', pageShowStart));
assert.ok(pageShow.includes('restoreStagedSupportFiles()'),
  'back-forward-cache restoration also refreshes the staged chip view');
assert.ok(script.includes('supportStagePendingCount>0||currentTicket.status===\'pending_email\''),
  'new file selection is blocked while a previous upload is still being reconciled');

const validA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const validB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const makeContext = (post) => {
  const counters = { stagedSupportRenderCount: 0, refreshCount: 0 };
  const timers = [];
  return {
    supportMode: true,
    currentTicket: { id: 77, status: 'active' },
    sessionId: 'support-session-77',
    supportStageRestoreBusy: false,
    supportStageRestorePromise: null,
    supportStageRestoreGeneration: 0,
    supportStagePendingCount: 0,
    stagedSupportFiles: [],
    postSupportStaged: post,
    counters,
    toastMessages: [],
    stagedSupportRender() { counters.stagedSupportRenderCount += 1; },
    refreshSupportComposerControls() { counters.refreshCount += 1; },
    showBotToast(message) { this.toastMessages.push(message); },
    console: { warn() {} },
    window: { setTimeout(callback) { timers.push(callback); return timers.length; }, timers }
  };
};

const fileA = { token: validA, name: 'receipt.pdf', size: 1234, kind: 'file' };
const fileB = { token: validB, name: 'photo.jpg', size: 5678, kind: 'image' };
let calls = 0;
const context = makeContext((action) => {
  calls += 1;
  assert.equal(action, 'hc_ai_escalation_restore_staged');
  return Promise.resolve({ success: true, data: { files: [fileA, fileA, { token: 'not-a-token', name: 'bad.exe' }], pending_count: 0 } });
});
vm.runInNewContext(helpers, context);
await context.restoreStagedSupportFiles();
assert.equal(context.stagedSupportFiles.length, 1, 'one ready file is restored once, while duplicate and invalid tokens are ignored');
assert.equal(context.stagedSupportFiles[0].token, validA, 'the owner-scoped ready file is represented in the current composer');
await context.restoreStagedSupportFiles();
assert.equal(context.stagedSupportFiles.length, 1, 'repeated restore and polling calls do not duplicate a staged chip');

const generationBeforeClear = context.supportStageRestoreGeneration;
const callsBeforeClear = calls;
context.clearStagedSupportView();
assert.equal(context.stagedSupportFiles.length, 0, 'switching away clears the local staged-chip view');
assert.ok(context.supportStageRestoreGeneration > generationBeforeClear, 'clearing invalidates any late restore response');
assert.equal(calls, callsBeforeClear, 'clearing the view does not cancel or delete the server-side upload');

const pendingResolvers = [];
const race = makeContext(() => new Promise(resolve => pendingResolvers.push(resolve)));
vm.runInNewContext(helpers, race);
const oldTicketRestore = race.restoreStagedSupportFiles();
race.currentTicket = { id: 88, status: 'active' };
race.sessionId = 'support-session-88';
// This is the exact production ticket-switch sequence in openHumanTicket():
// invalidate the old request and clear only the local chip view before restore.
race.clearStagedSupportView();
const newTicketRestore = race.restoreStagedSupportFiles();
pendingResolvers[0]({ success: true, data: { files: [fileA], pending_count: 0 } });
pendingResolvers[1]({ success: true, data: { files: [fileB], pending_count: 0 } });
await Promise.all([oldTicketRestore, newTicketRestore]);
assert.deepEqual(Array.from(race.stagedSupportFiles, item => item.token), [validB],
  'a late response from ticket A cannot leak attachment chips into ticket B');

console.log('PASS: v0.1.211 staged customer attachments recover after refresh and remain scoped to the selected human-support ticket.');
