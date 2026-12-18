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
const operationsConsole = read('helpcenter-hck-platform/helpcenter/admin/operations-console.php');

const has = (source, expected, label) => {
  assert.ok(source.includes(expected), label);
};

// Desktop header search uses symmetric side tracks; mobile keeps it between
// the logo and Contact control on one row, with no forced second-row search.
has(wrapper,
  '.hc-header-inner{grid-template-columns:minmax(0,1fr) minmax(180px,min(38vw,420px)) minmax(0,1fr)!important;gap:24px!important}',
  'desktop header search uses equal-width side tracks');
has(wrapper,
  '.hc-header-search{grid-column:2!important;justify-self:center!important;',
  'desktop header search is explicitly centered in its middle grid column');
has(wrapper,
  'grid-template-columns:40px minmax(0,1fr) auto!important;',
  'mobile header allocates a flexible middle search column between logo and Contact');
has(wrapper,
  'body.hc-has-header-search .hc-header-search{display:block!important;grid-column:2!important;grid-row:1!important;',
  'mobile header search remains on the single row between logo and navigation');
has(wrapper,
  'body.hc-has-header-search .hc-header-nav .hc-nav-link:first-child{display:none!important}',
  'the logo replaces the redundant Home navigation item on search-enabled mobile pages');
has(wrapper,
  'body:not(.hc-has-header-search) .hc-header-inner{grid-template-columns:minmax(0,1fr) auto!important;',
  'pages without a header search retain a compact two-column mobile header');

// Backdrop stays below the header and suggestions. The active header must
// remain sharp and clickable, while results render on a solid surface.
has(wrapper,
  "body.hc-search-active:before{content:'';position:fixed;inset:0;background:rgba(15,23,42,.28);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px);z-index:1200!important;pointer-events:auto!important}",
  'search backdrop uses the lower stacking layer');
has(wrapper,
  'body.hc-search-active .hc-header{position:sticky!important;z-index:1300!important;filter:none!important;-webkit-filter:none!important;opacity:1!important;pointer-events:auto!important}',
  'active header is above the backdrop without filter blur or pointer blocking');
assert.match(wrapper, /body\.hc-search-active \.hc-header\s*\{[^}]*backdrop-filter:none!important/s,
  'active header glass effect is disabled while search suggestions are open');
has(wrapper,
  'body.hc-search-active .hc-search-dropdown{z-index:1303!important;background:#fff!important;color:#172033!important;opacity:1!important;filter:none!important;-webkit-filter:none!important;backdrop-filter:none!important;',
  'search suggestions stay opaque and above the backdrop');
assert.ok(!/body\.hc-search-active\s+\.hc-header\s*\{[^}]*filter\s*:\s*blur/i.test(wrapper),
  'the active header must never be blurred');
assert.ok(!/body\.hc-search-active\s+\.hc-header\s*\{[^}]*pointer-events\s*:\s*none/i.test(wrapper),
  'the active header must never be pointer-disabled');

// The hero search form is portaled directly under body, so its z-order is set
// by JS and kept higher than the backdrop; the result list is one layer higher.
has(frontendJs,
  "form.style.setProperty('z-index', '1301', 'important')",
  'the portaled hero search form is above the backdrop');
has(frontendJs,
  "dropdown.style.setProperty('z-index', '1302', 'important')",
  'the portaled hero search results are above their form and backdrop');
const lastBackdropRule = frontendCss.lastIndexOf('body.hc-search-active:before');
assert.ok(lastBackdropRule >= 0, 'frontend CSS contains the final overlay rule');
has(frontendCss.slice(lastBackdropRule), 'z-index:1200!important',
  'the final stylesheet backdrop remains below active search controls');

// Product shells use the same currently configured Font Awesome release.
for (const [name, source] of [
  ['HCK admin wrapper', hckAdminWrapper],
  ['HCK customer wrapper', hckCustomerWrapper],
  ['HelpCenter frontend loader', hcAssetLoader],
  ['HelpCenter admin loader', hcAdminAssetLoader],
]) {
  has(source, 'font-awesome/7.3.1/css/all.min.css',
    name + ' loads the shared Font Awesome 7.3.1 stylesheet');
}

// Normalize known icon boxes, SVGs and primary buttons across all dashboards.
has(frontendCss,
  '.hc-body :is(.hc-cat-card-icon,.hc-article-row-icon,.hc-contact-opt-icon,.hc-faq-icon,.hc-result-card-icon,.hc-search-empty-icon,.hc-search-cat-icon){display:grid;place-items:center;',
  'HelpCenter customer icon tiles use centered grid alignment');
has(helpcenterAdminCss,
  '.hc-admin-body .hc-admin-btn{display:inline-flex;align-items:center;justify-content:center;',
  'HelpCenter admin buttons center icon/text content');
has(helpcenterAdminCss, 'white-space:normal;text-align:center;line-height:1.25',
  'HelpCenter admin buttons wrap long labels');
has(hckAdminCss,
  '.hck-admin-body .hck-admin-btn{display:inline-flex;align-items:center;justify-content:center;',
  'HCK admin buttons center icon/text content');
has(hckAdminCss, 'white-space:normal;text-align:center;line-height:1.25',
  'HCK admin buttons wrap long labels');
has(hckCustomerCss,
  '.hck-body .hck-btn{display:inline-flex;align-items:center;justify-content:center;',
  'HCK customer buttons center icon/text content');
has(hckCustomerCss, 'white-space:normal;text-align:center;line-height:1.25',
  'HCK customer buttons wrap long labels');
has(agentDashboardCss,
  'body .layout .btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;',
  'Agent Desk buttons center their content');
has(agentDashboardCss,
  'white-space:normal!important;text-align:center!important;line-height:1.25!important',
  'Agent Desk buttons wrap long labels');
has(agentDashboardCss,
  'body .layout .side .icon-btn,body .details .hc-context-icon',
  'Agent Desk square controls are covered by the icon alignment baseline');
has(operationsConsole,
  '.hcops-nav button>i{display:grid;place-items:center;flex:0 0 18px;',
  'Support Operations navigation icons use centered grid alignment');
has(operationsConsole,
  '.hcops-config-tab>i{display:grid;place-items:center;',
  'Support Operations configuration tab icons use centered grid alignment');
has(frontendCss, '.hc-body :is(button,a) > svg{display:block;flex:0 0 auto;',
  'HelpCenter customer inline SVG icons align to a stable box');
has(hckAdminCss, '.hck-admin-body button > svg,.hck-admin-body a > svg{display:inline-flex;',
  'HCK admin inline SVG icons use centered flex alignment');
has(hckCustomerCss, '.hck-body button > svg,.hck-body a > svg{display:inline-flex;',
  'HCK customer inline SVG icons use centered flex alignment');

console.log('PASS: search stacking, desktop/mobile header alignment, Font Awesome consistency, and cross-dashboard icon/button alignment.');
