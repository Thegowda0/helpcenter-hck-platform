import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const panel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');

assert.match(shell, /<meta name="viewport" content="width=device-width, initial-scale=1">/,
  'Control Panel must use the device viewport at native width');

const responsiveMatch = shell.match(/<style id="hcp-control-panel-responsive-phase6">([\s\S]*?)<\/style>/);
assert.ok(responsiveMatch, 'Control Panel must load the dedicated responsive override layer');
const responsive = responsiveMatch[1];

assert.match(shell, /@media\(max-width:900px\)[\s\S]*?\.hcp-app\{grid-template-columns:1fr\}[\s\S]*?\.hcp-sidebar\{display:none\}[\s\S]*?\.hcp-mobile-nav\{display:block\}/,
  'tablet and compact layouts must replace the desktop sidebar with the mobile navigation');
assert.match(responsive, /@media\(max-width:900px\)\{[\s\S]*?\.hcp-topbar\{flex-wrap:wrap/,
  'tablet top-bar content must wrap instead of forcing the page wider than the viewport');
assert.match(responsive, /@media\(max-width:620px\)\{[\s\S]*?\.hcp-topbar\{display:grid;grid-template-columns:minmax\(0,1fr\)/,
  'phone top-bar must use a deliberate single-column layout');
assert.match(responsive, /\.hcp-topbar-actions\{width:100%;display:grid;grid-template-columns:minmax\(0,1fr\) auto/,
  'phone search and account controls must occupy predictable grid cells');
assert.match(responsive, /\.hcp-search\{grid-column:1\/-1;grid-row:2;width:100%/,
  'phone staff search must use the full available width');
assert.match(responsive, /@media\(max-width:420px\)\{[\s\S]*?\.hcp-directory-filters\{grid-template-columns:minmax\(0,1fr\)\}/,
  'very narrow phones must stack every Agent Directory filter');

assert.match(responsive, /\.hcp-main,[\s\S]*?\.hcp-agent-queue-history\{min-width:0\}/,
  'primary content and card containers must be allowed to shrink inside CSS grids and flex rows');
assert.match(shell, /\.hcp-table-wrap\{width:100%;overflow:auto\}/,
  'team tables must retain their horizontal scroll boundary');
assert.match(responsive, /\.hcp-role-table-wrap,.hcp-agent-history-table-wrap/,
  'role and agent audit-history tables must retain contained horizontal scrolling');
assert.match(responsive, /\.hcp-cp-pagination[\s\S]*?flex-wrap:wrap/,
  'pagination and its action controls must wrap on narrow layouts');
assert.match(responsive, /\.hcp-form-grid,\.hcp-settings-grid,\.hcp-settings-two-col,[\s\S]*?grid-template-columns:minmax\(0,1fr\)/,
  'forms and settings cards must stack on phones without fixed-width columns');
assert.match(responsive, /\.hcp-cp-bug-update\{grid-template-columns:minmax\(0,1fr\)\}/,
  'bug-report update controls must stack on phones');
assert.match(responsive, /\.hcp-team-table,\.hcp-role-table,\.hcp-agent-history-table\{max-width:none\}/,
  'wide data tables may keep their readable minimum width inside their own scroll containers');

assert.match(panel, /hcp-directory-filters/,
  'the responsive stylesheet must apply to the live Agent Directory filters');
assert.match(panel, /hcp-agent-history-table/,
  'the responsive stylesheet must apply to the per-agent queue audit history');
assert.match(responsive, /\.hcp-agent-performance-grid[\s\S]*?\.hcp-agent-performance-detail-grid/,
  'the Agent Profile operational metrics layout must remain in the responsive QA suite');
assert.match(responsive, /\.hcp-profile-assigned-grid/,
  'the migrated assigned-work list must be checked for responsive card layout');
assert.match(shell, /\.hcp-agent-performance-grid/,
  'the Control Panel includes responsive presentation rules for migrated Agent Profile metrics');
assert.match(shell, /\.hcp-profile-assigned-ticket/,
  'assigned ticket cards retain contained, wrap-safe text styles on small screens');

console.log('PASS: Control Panel desktop/tablet/mobile layout and contained-overflow regressions');
