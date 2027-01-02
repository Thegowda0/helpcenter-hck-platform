import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php','utf8');
const structuralMarkup=source
  .replace(/<\?php[\s\S]*?\?>/g,'')
  .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'')
  .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi,'')
  .replace(/<!--[\s\S]*?-->/g,'');
const rootStart=structuralMarkup.indexOf('<div class="hcops-app" id="hc-support-command-center"');
const mainStart=structuralMarkup.indexOf('<main class="hcops-main">',rootStart);
const mainEnd=structuralMarkup.indexOf('</main>',mainStart);
assert.ok(rootStart>=0&&mainStart>rootStart&&mainEnd>mainStart,
  'the standalone Support Operations root contains its main workspace');

const nav=[...structuralMarkup.matchAll(/data-ops-tab="([^"]+)"/g)].map(m=>({key:m[1],index:m.index}));
const panels=[...structuralMarkup.matchAll(/data-ops-panel="([^"]+)"/g)].map(m=>({key:m[1],index:m.index}));
assert.ok(nav.length>=10&&panels.length>=10,'all expected Operations navigation buttons and panels exist');
const panelKeys=new Set(panels.map(p=>p.key));
for(const item of nav){
  assert.ok(panelKeys.has(item.key),'navigation tab '+item.key+' has a matching content panel');
}
for(const item of panels){
  assert.ok(item.index>mainStart&&item.index<mainEnd,
    'panel '+item.key+' remains inside the main workspace and Support Operations root');
}
assert.ok(panels.every(p=>p.index<mainEnd),
  'every top-level workspace panel stays before the main element closes');

const htmlIds=[...source.matchAll(/\bid="([^"]+)"/g)].map(match=>match[1]);
assert.equal(new Set(htmlIds).size,htmlIds.length,
  'the Operations document must not reuse element IDs across its CSS, scripts and workspace panels');

assert.ok(!source.includes('</i title='),
  'navigation icon title attributes must belong to their opening icon elements');
assert.ok((source.match(/aria-hidden="true"><\/i>/g)||[]).length>=16,
  'navigation icons are decorative and must be hidden from assistive technology');

for(const id of ['hcops-bot-content','hcops-indexing-content','hcops-training-content','hcops-ai-analytics-content']){
  const line=source.split('\n').find(x=>x.includes('id="'+id+'"'));
  assert.ok(line,'AI workspace container '+id+' exists');
  assert.ok(line.endsWith('</div>')&&!line.endsWith('</div></div>'),
    id+' closes only its own workspace container and cannot close the dashboard parent');
}

const afterMain=structuralMarkup.slice(mainEnd+'</main>'.length).trimStart();
assert.ok(afterMain.startsWith('</div>'),
  'the outer Operations app container closes after the main workspace, not inside an earlier panel');

// Strip PHP, inline scripts/styles and comments before checking the div stack.
// This catches HTML nesting mistakes that can move panels outside the root at parse time.
const markup=structuralMarkup;
const stack=[];
for(const match of markup.matchAll(/<\/?div\b[^>]*>/gi)){
  const token=match[0];
  if(/^<\s*div\b/i.test(token)) stack.push(match.index);
  else assert.ok(stack.pop()!==undefined,'a closing div must have a matching opening div at offset '+match.index);
}
assert.equal(stack.length,0,'all rendered div containers are balanced after PHP branches and scripts are removed');

const mobileStyleStart=source.indexOf('<style id="hcops-mobile-layout-final">');
const mobileStyleEnd=source.indexOf('</style>',mobileStyleStart);
assert.ok(mobileStyleStart>=0&&mobileStyleEnd>mobileStyleStart,
  'the final responsive layout layer exists inside the Operations template');
const mobile=source.slice(mobileStyleStart,mobileStyleEnd);
for(const rule of [
  '.hcops-app{display:block!important',
  '.hcops-sidebar{position:fixed!important',
  '.hcops-sidebar.is-open{transform:translateX(0)!important',
  '.hcops-mobile-nav-backdrop:not([hidden]){display:block!important',
  '.hcops-mobile-menu-toggle{display:inline-flex!important',
  '.hcops-nav{display:grid!important',
  '.hcops-main{display:block!important',
  '.hcops-panel.is-active:not([hidden]){display:block!important',
  '.hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important',
  '.hcops-ticket-grid,.hcops-agent-performance,.hcops-settings-grid'
]){
  assert.ok(mobile.includes(rule),'mobile layout includes '+rule);
}
assert.doesNotMatch(mobile,/\.hcops-nav\{display:flex!important;flex-direction:row/,
  'mobile primary navigation must not degrade into a horizontal tab strip');
const tabletMobileStart=source.indexOf('<style id="hcops-tablet-and-mobile-layout-final-v0278">');
const tabletMobileEnd=source.indexOf('</style>',tabletMobileStart);
assert.ok(tabletMobileStart>=0&&tabletMobileEnd>tabletMobileStart,
  'an additional final tablet/mobile override must protect against older desktop layout rules');
const tabletMobile=source.slice(tabletMobileStart,tabletMobileEnd);
for(const rule of [
  '@media(max-width:1024px)',
  'body.hcops-body .hcops-app{display:block!important',
  'body.hcops-body .hcops-sidebar{position:fixed!important',
  'body.hcops-body .hcops-sidebar.is-open',
  'body.hcops-body .hcops-nav a[data-ops-tab]',
  'body.hcops-body .hcops-main{display:block!important'
]) assert.ok(tabletMobile.includes(rule),'tablet/mobile override includes '+rule);
assert.ok(source.includes("matchMedia('(max-width:1024px)')"),
  'drawer controller and CSS use the same tablet breakpoint');
assert.ok(source.includes('<meta name="viewport" content="width=device-width, initial-scale=1">'),
  'the standalone Support Operations page declares a device-width viewport');
assert.match(structuralMarkup,/id="hcops-mobile-menu-toggle"[^>]*aria-expanded="false"/,
  'mobile hamburger trigger exists and exposes its expanded state');
assert.ok(structuralMarkup.includes('id="hcops-mobile-nav-backdrop"')
  && structuralMarkup.includes('id="hcops-mobile-sidebar-close"'),
  'the drawer includes an overlay and an explicit close control');
const drawerStart=source.indexOf("var mobileMenuToggle=document.getElementById('hcops-mobile-menu-toggle')");
const drawerEnd=source.indexOf("var initial=root.dataset.initialSection||'overview'",drawerStart);
const drawerController=source.slice(drawerStart,drawerEnd);
assert.ok(drawerStart>=0&&drawerEnd>drawerStart
  && drawerController.includes("mobileMenuToggle.addEventListener('click'")
  && drawerController.includes("mobileBackdrop.addEventListener('click'")
  && drawerController.includes("event.key==='Escape'")
  && drawerController.includes("setAttribute('aria-expanded'"),
  'hamburger drawer opens, closes from the backdrop and Escape, and updates accessibility state');

assert.ok(drawerController.includes("setMobileMenu(false,true)"),
  'closing the drawer after navigation or via its close controls restores focus to the menu trigger');
assert.match(structuralMarkup,/id="hcops-product-switch"[^>]*aria-label="Filter unified queue by product"/,
  'product queue filters have an accessible group label');
assert.match(structuralMarkup,/data-product="all"[^>]*aria-pressed="true"/,
  'the default All queues filter exposes its selected state');
assert.match(source,/item\.setAttribute\('aria-pressed',item===button\?'true':'false'\)/,
  'product filter interaction keeps the selected state synchronized');
const tabControllerStart=source.indexOf('function setTab(key,write)');
const tabControllerEnd=source.indexOf("root.querySelectorAll('[data-ops-go]')",tabControllerStart);
const tabController=source.slice(tabControllerStart,tabControllerEnd);
assert.ok(tabController.indexOf("root.querySelector('[data-ops-panel=\"'+key+'\"]')")>=0
  && tabController.indexOf('if(!target)')>0
  && tabController.indexOf('showOpsToast(')>tabController.indexOf('if(!target)')
  && tabController.includes('panel.hidden=!active;')
  && tabController.includes("panel.classList.toggle('is-active',active)"),
  'missing tab content shows a visible diagnostic before changing active panels');
assert.match(tabController,/button\.setAttribute\('aria-current','page'\)/,
  'the active navigation tab is exposed to assistive technology');
assert.match(tabController,/scrollIntoView\(\{block:'nearest',inline:'nearest',behavior:'smooth'\}\)/,
  'the active navigation tab scrolls into view on narrow screens');

console.log('PASS: Support Operations panels stay inside the root, the dashboard HTML is balanced, and mobile tab layout rules are present.');
