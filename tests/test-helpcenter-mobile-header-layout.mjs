import assert from 'node:assert/strict';
import fs from 'node:fs';

const wrapper = fs.readFileSync('helpcenter-hck-platform/helpcenter/templates/wrapper.php', 'utf8');
const mobileBlock = wrapper.match(/@media \(max-width: 768px\) \{([\s\S]*?)\n\}/);

assert.ok(mobileBlock, 'HelpCenter shell contains its mobile header layout block');
assert.match(mobileBlock[1], /\.hc-header-inner\s*\{[\s\S]*?display:\s*grid\s*!important/,
  'mobile HelpCenter header uses grid so the following row/column assignments work');
assert.match(mobileBlock[1], /grid-template-columns:\s*minmax\(0,1fr\) auto\s*!important/,
  'mobile header reserves a compact first row for the logo and navigation');
assert.match(mobileBlock[1], /\.hc-header-search\s*\{[^}]*grid-column:\s*1\s*\/\s*-1[^}]*grid-row:\s*2/s,
  'header search spans the second row instead of competing with navigation');
assert.match(mobileBlock[1], /\.hc-header-nav\s*\{[^}]*grid-column:\s*2[^}]*grid-row:\s*1/s,
  'header navigation remains on the first row at mobile widths');
assert.doesNotMatch(mobileBlock[1], /\.hc-header-inner\s*\{[^}]*display:\s*flex\s*!important/,
  'mobile header does not override the grid with a flex layout');
assert.match(wrapper, /aria-label="Help Center home"/,
  'icon-forward Home link retains a clear accessible name');
assert.match(wrapper, /aria-label="Contact support"/,
  'icon-forward Contact link retains a clear accessible name');
console.log('PASS: HelpCenter customer header keeps its search, navigation and logo in the intended responsive rows.');
