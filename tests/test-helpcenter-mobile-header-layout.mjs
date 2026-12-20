import assert from 'node:assert/strict';
import fs from 'node:fs';

const wrapper = fs.readFileSync('helpcenter-hck-platform/helpcenter/templates/wrapper.php', 'utf8');
const frontendJs = fs.readFileSync('helpcenter-hck-platform/helpcenter/assets/js/frontend.js', 'utf8');
const marker = '/* HC_MOBILE_HEADER_COMPACT_SEARCH_V1: logo, search and Contact share one row. */';
const compactHeaderStart = wrapper.indexOf(marker);
assert.ok(compactHeaderStart >= 0, 'HelpCenter shell contains the authoritative compact mobile header rules');
assert.doesNotMatch(wrapper.slice(compactHeaderStart, wrapper.indexOf('</style>', compactHeaderStart)), /\\n/,
  'mobile header CSS contains real line breaks rather than literal escaped newline text');
const compactHeader = wrapper.slice(compactHeaderStart, wrapper.indexOf('</style>', compactHeaderStart));

assert.match(wrapper, /hc-has-header-search/,
  'the body identifies pages where the header search is actually rendered');
assert.match(compactHeader, /grid-template-columns:\s*40px\s+minmax\(0,1fr\)\s+auto\s*!important/,
  'mobile header reserves left logo, flexible middle search and right Contact columns');
assert.match(compactHeader, /body\.hc-has-header-search \.hc-header-search\{display:block!important;grid-column:2!important;grid-row:1!important;[^}]*min-width:0!important/s,
  'mobile header search stays in the middle column without forcing overflow');
assert.match(compactHeader, /body\.hc-has-header-search \.hc-header-search\{display:block!important;grid-column:2!important;grid-row:1!important;/,
  'mobile header explicitly overrides the legacy <=400px rule that hid the search entirely');
assert.match(compactHeader, /\.hc-header-nav \.hc-nav-link:last-child span\{display:inline!important\}/,
  'the Contact label remains visible beside its icon on small screens');
assert.match(compactHeader, /\.hc-header-nav \.hc-nav-link:last-child\{[^}]*width:auto!important;min-width:max-content!important/s,
  'the Contact item overrides the legacy 38px icon-only width so its label cannot overflow');
assert.match(compactHeader, /\.hc-header-nav \.hc-nav-link:first-child\{display:none!important\}/,
  'the redundant Home navigation link is hidden because the logo already links home');
assert.match(compactHeader, /\.hc-header-nav \.hc-nav-link:last-child\{display:inline-flex!important/,
  'the Contact control remains visible at the right of the mobile header');
assert.match(compactHeader, /\.hc-search-input-wrap input\{width:100%!important;min-width:0!important;max-width:100%!important/s,
  'the search field can shrink to the available mobile column width');
assert.match(compactHeader, /@media\(max-width:360px\)\s*\{[^}]*grid-template-columns:40px minmax\(0,1fr\) auto!important/s,
  'very narrow phones keep the full logo icon track and shrink only the middle search column');
assert.doesNotMatch(compactHeader, /grid-template-columns:36px minmax\(0,1fr\) auto!important/,
  'the mobile logo track never becomes narrower than its 40px icon box');
assert.match(frontendJs, /function isHelpCenterSearchSurface\(target\)/,
  'header and hero live search share one search-surface hit test');
const touchWheelGuardStart = frontendJs.indexOf("document.addEventListener('touchmove'");
const touchWheelGuardEnd = frontendJs.indexOf("document.addEventListener('click'", touchWheelGuardStart);
assert.ok(touchWheelGuardStart >= 0 && touchWheelGuardEnd > touchWheelGuardStart,
  'mobile scroll guards have a stable source section');
const touchWheelGuards = frontendJs.slice(touchWheelGuardStart, touchWheelGuardEnd);
assert.equal((touchWheelGuards.match(/if \(isHelpCenterSearchSurface\(e\.target\)\) return;/g) || []).length, 2,
  'both mobile touch and wheel guards allow interaction inside header search and results');
assert.match(frontendJs, /if \(isHelpCenterSearchSurface\(e\.target\)\) return;[\s\S]*?dropdown\.classList\.remove\('open'\)/,
  'clicking either search surface does not trigger the other search instance click-away handler');
assert.match(compactHeader, /body\.hc-search-active \.hc-header\{[\s\S]*?backdrop-filter:none!important/,
  'active header removes its own glass blur so the query and suggestions remain crisp');
assert.match(wrapper, /aria-label="Help Center home"/,
  'the logo retains a clear accessible Home name');
assert.match(wrapper, /aria-label="Contact support"/,
  'the Contact button retains a clear accessible name');
console.log('PASS: HelpCenter mobile header keeps logo, search and Contact on one row and preserves crisp search content.');
