import fs from 'node:fs';
import vm from 'node:vm';

const operationsPhp = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php', 'utf8');
const source = operationsPhp.replace(/<\?php[\s\S]*?\?>/g, 'test');
const scripts = [...source.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
const inlineScripts = scripts.filter(match => {
  const openingEnd = source.indexOf('>', match.index);
  const opening = source.slice(match.index, openingEnd + 1);
  return !/\bsrc\s*=/.test(opening) && match[1].trim().length > 0;
});
if (!inlineScripts.length) throw new Error('No Operations Console inline scripts were found.');

for (let index = 0; index < inlineScripts.length; index++) {
  new vm.Script(inlineScripts[index][1], { filename: 'operations-console-inline-' + (index + 1) + '.js' });
}

console.log('Operations Console inline JavaScript syntax passed (' + inlineScripts.length + ' script blocks).');

const embeddedAdminFiles = [
  'helpcenter-hck-platform/helpcenter/admin/operations/agents-manager.php',
  'helpcenter-hck-platform/helpcenter/admin/operations/config-ai-knowledgebase.php',
  'helpcenter-hck-platform/helpcenter/admin/operations/config-ably.php',
  'helpcenter-hck-platform/helpcenter/admin/web-push.php',
  'helpcenter-hck-platform/helpcenter/admin/operations/email-templates-helpcenter.php',
  'helpcenter-hck-platform/helpcenter/admin/operations/config-helpcenter-general.php',
  'hck-ticket/admin/operations/config-cloudflare.php',
  'hck-ticket/admin/operations/team-workload.php',
  'hck-ticket/admin/sla.php'
].map(file => file.startsWith('hck-ticket/') ? 'helpcenter-hck-platform/' + file : file);

let embeddedScriptCount = 0;
for (const file of embeddedAdminFiles) {
  const embeddedSource = fs.readFileSync(file, 'utf8').replace(/<\?php[\s\S]*?\?>/g, 'test');
  const blocks = [...embeddedSource.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)];
  for (let index = 0; index < blocks.length; index++) {
    if (!blocks[index][1].trim()) continue;
    new vm.Script(blocks[index][1], { filename: file + '-inline-' + (index + 1) + '.js' });
    embeddedScriptCount++;
  }
}
console.log('Embedded Operations editor JavaScript syntax passed (' + embeddedScriptCount + ' script blocks across ' + embeddedAdminFiles.length + ' modules).');

const requiredInteractions = [
  ['function safeOpsRender(label,callback)', 'panel rendering remains isolated'],
  ['var refreshInFlight=false,refreshQueued=false', 'snapshot refreshes are serialized'],
  ['if(refreshInFlight){refreshQueued=true;return;}', 'a second refresh is queued rather than racing the current response'],
  ['showOpsToast(validationMessage,\'warning\')', 'quick reply validation reports a warning toast'],
  ['showOpsToast(successMessage,\'success\')', 'quick reply saves report success'],
  ['showOpsToast(errorMessage,\'error\')', 'quick reply failures report an error'],
  ['Cannot save workload policy because these controls are missing:', 'missing assignment fields are reported'],
  ['rejectPolicy(\'Enter a cooldown between 0 and 240 minutes.\')', 'workload policy validation uses the common toast path'],
  ["showOpsToast(message,'success')", 'successful workload policy saves confirm'],
  ['refresh();', 'successful workload policy saves refresh the snapshot'],
  ['Ticket assignment controls are incomplete.', 'ticket assignment validates its card controls'],
  ['if(save.isConnected){save.disabled=false;', 'ticket actions do not mutate detached buttons'],
  ['setMobileMenu(false,true)', 'mobile navigation restores focus to its trigger when closed'],
  ['item.setAttribute(\'aria-pressed\',item===button?\'true\':\'false\')', 'queue filter buttons expose their selected state'],
];
for (const [needle, description] of requiredInteractions) {
  if (!source.includes(needle)) {
    throw new Error('Missing Operations interaction safeguard: ' + description);
  }
}

if (source.includes('data-capacity-save') || source.includes('hc_ops_save_capacity')) {
  throw new Error('Operations must not duplicate per-agent capacity editing; Agent Directory owns the HelpCenter limit editor.');
}

for (const legacyProfileMarker of [
  'data-ops-panel="agent-details"',
  'id="hcops-agent-details-panel"',
  'function renderAgentDetails()',
  'hcops-agent-detail-select',
  'data-open-agent-details'
]) {
  if (operationsPhp.includes(legacyProfileMarker)) {
    throw new Error('Support Operations must not retain duplicate profile marker: ' + legacyProfileMarker);
  }
}
if (!operationsPhp.includes("wp_safe_redirect(home_url('/control-panel/agent-directory/'));")) {
  throw new Error('The former Support Operations profile URL must redirect to the Control Panel Agent Directory.');
}
if (!source.includes('function agentProfileUrl(agentId)') ||
    !source.includes('View full profile') ||
    !source.includes('agentProfileUrl(a.id)')) {
  throw new Error('Support Operations agent summaries must link directly to the canonical Control Panel Agent Profile.');
}

