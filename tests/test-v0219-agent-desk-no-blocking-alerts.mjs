import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');

assert.doesNotMatch(source, /(?:window\.)?alert\s*\(/,
  'Agent Desk validation and action failures must use non-blocking colored toasts rather than browser alerts');
assert.match(source, /showAgentSystemToast\('warning','Open a conversation first'/,
  'AI-assist conversation validation uses a warning toast');
assert.match(source, /showAgentSystemToast\('warning','Draft required'/,
  'AI-assist draft validation uses a warning toast');
assert.match(source, /showAgentSystemToast\('info','Attachments restored to composer'/,
  'failed attachment-send recovery confirms that the staged files were restored');
assert.match(source, /showAgentSystemToast\('warning','Attachment limit reached'/,
  'file-count validation uses a warning toast');
assert.match(source, /showAgentSystemToast\('error','Attachment upload failed'/,
  'XHR-based upload failures use an error toast');
assert.match(source, /post\('hc_agent_transfer'/,
  'reassignment continues using the existing transfer endpoint');
assert.match(source, /post\('hc_agent_text_assist'/,
  'AI text assistance continues using the existing endpoint');
assert.match(source, /window\.confirm\(/,
  'destructive and consequential actions retain their explicit confirmation prompts');
assert.match(source, /window\.prompt\(/,
  'editing existing private notes retains its text-entry prompt');

console.log('PASS: Agent Desk uses non-blocking toast notifications for validation and errors while preserving confirmations and edit prompts.');
