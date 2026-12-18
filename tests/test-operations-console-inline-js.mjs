import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php', 'utf8')
  .replace(/<\?php[\s\S]*?\?>/g, 'test');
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

const requiredInteractions = [
  ['function safeOpsRender(label,callback)', 'panel rendering remains isolated'],
  ['var refreshInFlight=false,refreshQueued=false', 'snapshot refreshes are serialized'],
  ['if(refreshInFlight){refreshQueued=true;return;}', 'a second refresh is queued rather than racing the current response'],
  ['showOpsToast(validationMessage,\'warning\')', 'quick reply validation reports a warning toast'],
  ['showOpsToast(successMessage,\'success\')', 'quick reply saves report success'],
  ['showOpsToast(errorMessage,\'error\')', 'quick reply failures report an error'],
  ['Cannot save workload policy because these controls are missing:', 'missing assignment fields are reported'],
  ['rejectPolicy(\'Enter a cooldown between 0 and 240 minutes.\')', 'workload policy validation uses the common toast path'],
  ['showOpsToast(message,\\'success\\')', 'successful workload policy saves confirm'],
  ['refresh();', 'successful workload policy saves refresh the snapshot'],
  ['Ticket assignment controls are incomplete.', 'ticket assignment validates its card controls'],
  ['Agent HelpCenter capacity must be a whole number from 1 to 500.', 'agent capacity is validated before sending'],
  ['if(save.isConnected){save.disabled=false;', 'ticket actions do not mutate detached buttons'],
  ['if(button.isConnected){button.disabled=false;', 'capacity actions do not mutate detached buttons'],
  ['setMobileMenu(false,true)', 'mobile navigation restores focus to its trigger when closed'],
  ['button.setAttribute(\'aria-pressed\',item===button?\'true\':\'false\')', 'queue filter buttons expose their selected state'],
];
for (const [needle, description] of requiredInteractions) {
  if (!source.includes(needle.replace('\\\\n', '\\n'))) {
    throw new Error('Missing Operations interaction safeguard: ' + description);
  }
}
