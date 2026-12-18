import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (path) => fs.readFileSync(path, 'utf8');
const hcWrapper = read('helpcenter-hck-platform/helpcenter/admin/wrapper.php');
const hcAdminJs = read('helpcenter-hck-platform/helpcenter/assets/js/admin.js');
const hcAdminCss = read('helpcenter-hck-platform/helpcenter/assets/css/admin.css');
const hckWrapper = read('helpcenter-hck-platform/hck-ticket/admin/wrapper.php');

assert.match(hcWrapper, /id="hcAdminMenuToggle"[^>]*aria-controls="hcAdminSidebar"[^>]*aria-expanded="false"/,
  'HelpCenter navigation trigger has an accessible label, controlled region and initial collapsed state');
assert.match(hcWrapper, /id="hcAdminSidebar"[^>]*aria-label="Help Center admin navigation"/,
  'HelpCenter sidebar is labelled for assistive technology');
assert.match(hcWrapper, /id="hcAdminOverlay" aria-hidden="true"/,
  'HelpCenter overlay is hidden from assistive technology while closed');
assert.match(hcAdminJs, /body\.classList\.toggle\('hc-sidebar-open', isOpen\)/,
  'HelpCenter drawer toggles the body state expected by the overlay CSS');
assert.match(hcAdminCss, /body\.hc-sidebar-open \.hc-admin-overlay/,
  'HelpCenter overlay is revealed by the body drawer state, not a broken sibling relationship');
assert.match(hcAdminJs, /sidebar\.inert = !!\(mobile\.matches && !isOpen\)/,
  'closed mobile HelpCenter navigation is removed from keyboard navigation');
assert.match(hcAdminJs, /event\.key === 'Escape'/,
  'HelpCenter drawer closes on Escape');
assert.match(hcAdminJs, /event\.shiftKey && \(document\.activeElement === first/,
  'HelpCenter drawer traps keyboard focus at both ends');
assert.match(hcAdminJs, /toggle\.focus\(\)/,
  'HelpCenter drawer returns focus to the menu button after closing');
new vm.Script(hcAdminJs, { filename: 'helpcenter-admin.js' });

assert.match(hckWrapper, /id="hckSidebarToggle"[^>]*aria-controls="hckSidebar"[^>]*aria-expanded="false"/,
  'HCK navigation trigger exposes its expanded state');
assert.match(hckWrapper, /id="hckSidebar" aria-label="HCK ticket administration navigation"/,
  'HCK sidebar is labelled for assistive technology');
assert.match(hckWrapper, /overlay\.classList\.toggle\('active', isOpen\)/,
  'HCK drawer synchronizes its backdrop with its open state');
assert.match(hckWrapper, /sidebar\.inert = !!\(mobile\.matches && !isOpen\)/,
  'closed mobile HCK navigation is removed from keyboard navigation');
assert.match(hckWrapper, /event\.key === 'Escape'/,
  'HCK drawer closes on Escape');
assert.match(hckWrapper, /event\.shiftKey && \(document\.activeElement === first/,
  'HCK drawer traps keyboard focus at both ends');
assert.match(hckWrapper, /toggle\.focus\(\)/,
  'HCK drawer returns focus to the menu button after closing');
assert.doesNotMatch(hckWrapper, /toggle\.addEventListener\('touchend'/,
  'HCK menu toggle uses one activation event and cannot double-toggle after a touch-generated click');

const inlineScripts = [...hckWrapper.matchAll(/<script\\b[^>]*>([\\s\\S]*?)<\\/script>/gi)];
assert.ok(inlineScripts.length > 0, 'HCK admin shell contains its expected inline setup scripts');
for (let index = 0; index < inlineScripts.length; index++) {
  const source = inlineScripts[index][1].replace(/<\\?php[\\s\\S]*?\\?>/g, 'null').trim();
  if (source) new vm.Script(source, { filename: 'hck-admin-wrapper-inline-' + (index + 1) + '.js' });
}
console.log('PASS: HelpCenter and HCK mobile admin drawers are single-activation, keyboard-safe and accessible.');
