import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(path, 'utf8');
const wrapper = read('helpcenter-hck-platform/helpcenter/templates/wrapper.php');
const frontendCss = read('helpcenter-hck-platform/helpcenter/assets/css/frontend.css');
const frontendJs = read('helpcenter-hck-platform/helpcenter/assets/js/frontend.js');
const helpcenterAdminCss = read('helpcenter-hck-platform/helpcenter/assets/css/admin.css');
const hckAdminCss = read('helpcenter-hck-platform/hck-ticket/assets/admin/admin.css');
const hckCustomerCss = read('helpcenter-hck-platform/hck-ticket/assets/customer/customer.css');
const agentDashboardCss = read('helpcenter-hck-platform/helpcenter/assets/css/hc-agent-dashboard-polish.css');
const hckAdminWrapper = read('helpcenter-hck-platform/hck-ticket/admin/wrapper.php');
const hckCustomerWrapper = read('helpcenter-hck-platform/hck-ticket/customer/wrapper.php');
const hcAssetLoader = read('helpcenter-hck-platform/helpcenter/class-hc-assets.php');
const hcAdminAssetLoader = read('helpcenter-hck-platform/helpcenter/class-hc-admin-assets.php');

// Header search is centered by equal-width left/right grid tracks, not by
// distributing the unequal logo and navigation widths around a flexible field.
assert.match(wrapper,
  /\.hc-header-inner\{grid-template-columns:minmax\(0,1fr\) minmax\(180px,min\(38vw,420px\)\) minmax\(0,1fr\)!important\}/,
  'desktop header search occupies the center track between equal side tracks');
assert.match(wrapper, /\.hc-header-search\{grid-column:2!important;justify-self:center!important/,
  'header search is explicitly centered in its own grid column');
assert.match(wrapper, /@media\(max-width:850px\)[\s\S]*?\.hc-header-search\{grid-column:1\/-1!important;grid-row:2!important/,
  'mobile header keeps search on its own second row');
assert.match(wrapper, /body\.hc-home-page \.hc-header-inner\{grid-template-columns:minmax\(0,1fr\) auto!important\}/,
  'the home header remains a logo/navigation layout when its header search is absent');

// The active backdrop must be below the active header and its result panel.
// Most importantly, no filter blur or pointer blocking may be applied to the header.
assert.match(wrapper, /body\.hc-search-active:before\{[^}]*z-index:1200!important;pointer-events:auto!important\}/,
  'the page backdrop sits below the active search UI');
assert.match(wrapper, /body\.hc-search-active \.hc-header\{[^}]*z-index:1300!important;filter:none!important[^}]*pointer-events:auto!important\}/,
  'the active header remains sharp and interactive above the backdrop');
assert.match(wrapper, /body\.hc-search-active \.hc-search-dropdown\{[^}]*z-index:1303!important[^}]*background:#fff!important[^}]*backdrop-filter:none!important/,
  'search suggestions remain opaque and above the backdrop');
assert.doesNotMatch(wrapper, /body\.hc-search-active\s+\.hc-header\s*\{[^}]*filter\s*:\s*blur/i,
  'the header is never blurred while it contains the active search field');
assert.doesNotMatch(wrapper, /body\.hc-search-active\s+\.hc-header\s*\{[^}]*pointer-events\s*:\s*none/i,
  'the active header remains clickable');

// The hero search is moved to the document body. Its form and fixed results
// therefore use the same ordering as the header search.
assert.match(frontendJs, /form\.style\.setProperty\('z-index', '1301', 'important'\)/,
  'the portaled hero search form is above the backdrop');
assert.match(frontendJs, /dropdown\.style\.setProperty\('z-index', '1302', 'important'\)/,
  'the portaled hero search results are above their search form and backdrop');
const lastBackdropRule = frontendCss.lastIndexOf('body.hc-search-active:before');
assert.ok(lastBackdropRule >= 0, 'frontend stylesheet contains the final overlay layer');
assert.ok(frontendCss.slice(lastBackdropRule).includes('z-index:1200!important'),
  'the final stylesheet backdrop layer sits below the active search controls');

// Font Awesome is loaded consistently across the HelpCenter and HCK shells.
// Keep the same major/minor version on both admin and customer surfaces.
for (const [name, source] of [
  ['HCK admin wrapper', hckAdminWrapper],
  ['HCK customer wrapper', hckCustomerWrapper],
  ['HelpCenter frontend loader', hcAssetLoader],
  ['HelpCenter admin loader', hcAdminAssetLoader],
]) {
  assert.match(source, /font-awesome\/7\.3\.1\/css\/all\.min\.css/,
    name + ' loads the shared Font Awesome 7.3.1 stylesheet');
}

// Icon wrappers and action buttons should center their glyphs and allow longer
// button labels to wrap instead of overlapping adjacent controls.
assert.match(frontendCss, /\.hc-body :is\([^}]*\.hc-result-card-icon[^}]*\)\{display:grid;place-items:center/,
  'HelpCenter customer icon tiles center their glyphs');
assert.match(helpcenterAdminCss, /\.hc-admin-body \.hc-admin-btn\{[^}]*justify-content:center[^}]*white-space:normal/,
  'HelpCenter admin action buttons center icons/text and allow wrapping');
assert.match(hckAdminCss, /\.hck-admin-body \.hck-admin-btn\{[^}]*justify-content:center[^}]*white-space:normal/,
  'HCK admin action buttons center icons/text and allow wrapping');
assert.match(hckCustomerCss, /\.hck-body \.hck-btn\{[^}]*justify-content:center[^}]*white-space:normal/,
  'HCK customer action buttons center icons/text and allow wrapping');
assert.match(frontendCss, /\.hc-body :is\(button,a\) > svg\{display:block/,
  'HelpCenter customer inline SVG icons align to a stable box');
assert.match(hckAdminCss, /\.hck-admin-body button > svg,.hck-admin-body a > svg\{display:inline-flex/,
  'HCK admin inline SVG icons use centered flex alignment');
assert.match(hckCustomerCss, /\.hck-body button > svg,.hck-body a > svg\{display:inline-flex/,
  'HCK customer inline SVG icons use centered flex alignment');

console.log('PASS: HelpCenter live-search layering, desktop/mobile header alignment, Font Awesome versions, icon centering and button wrapping are covered.');
