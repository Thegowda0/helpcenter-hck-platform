import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const portalPath = new URL('../helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', import.meta.url);
const phpSource = fs.readFileSync(portalPath, 'utf8');

// Compile the main browser script embedded in the PHP agent portal. This
// catches JavaScript syntax regressions that "node --check *.js" cannot see.
const scriptMarker = '<script data-cfasync="false">\n        (()=>{';
const markerAt = phpSource.indexOf(scriptMarker);
assert.notEqual(markerAt, -1, 'Main agent portal script marker must exist');

const scriptStart = phpSource.indexOf('>', markerAt) + 1;
const scriptEnd = phpSource.indexOf('</script>', scriptStart);
assert.notEqual(scriptEnd, -1, 'Main agent portal script must have a closing tag');

const inlineScript = phpSource.slice(scriptStart, scriptEnd);
assert.ok(inlineScript.trim().startsWith('(()=>{'), 'Expected the portal script IIFE');
assert.ok(inlineScript.trimEnd().endsWith('})();'), 'Expected the portal script IIFE to close');

new vm.Script(inlineScript, { filename: 'helpcenter-agent-portal.inline.js' });

// A lexical let declared below an earlier reference can remain in the
// temporal dead zone if initialization code dispatches an event synchronously.
// Require composer state to be initialized before any handler can read it.
const declaration = inlineScript.indexOf("let crmComposerMode='reply'");
const firstReference = inlineScript.indexOf('crmComposerMode');
assert.notEqual(declaration, -1, 'CRM composer state declaration must exist');
assert.equal(firstReference, declaration + 'let '.length, 'CRM composer identifier must first appear in its declaration');
assert.equal(
  inlineScript.split("let crmComposerMode='reply'").length - 1,
  1,
  'CRM composer state must have exactly one lexical declaration'
);

console.log('PASS: main agent portal inline JavaScript parses');
console.log('PASS: CRM composer state initializes before any composer reference');
