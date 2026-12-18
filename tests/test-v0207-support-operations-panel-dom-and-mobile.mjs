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
  '.hcops-nav{display:flex!important',
  'overflow-x:auto!important',
  '.hcops-main{display:block!important',
  '.hcops-panel.is-active{display:block!important',
  '.hcops-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important',
  '.hcops-ticket-grid,.hcops-agent-performance,.hcops-settings-grid'
]){
  assert.ok(mobile.includes(rule),'mobile layout includes '+rule);
}
const tabControllerStart=source.indexOf('function setTab(key,write)');
const tabControllerEnd=source.indexOf("root.querySelectorAll('[data-ops-go]')",tabControllerStart);
const tabController=source.slice(tabControllerStart,tabControllerEnd);
assert.ok(tabController.indexOf("root.querySelector('[data-ops-panel=\"'+key+'\"]')")>=0
  && tabController.indexOf('if(!target)')>0
  && tabController.indexOf('showOpsToast(')>tabController.indexOf('if(!target)')
  && tabController.indexOf("panel.classList.toggle('is-active',panel===target)")>tabController.indexOf('if(!target)'),
  'missing tab content shows a visible diagnostic before changing active panels');
assert.match(tabController,/button\.setAttribute\('aria-current','page'\)/,
  'the active navigation tab is exposed to assistive technology');
assert.match(tabController,/scrollIntoView\(\{block:'nearest',inline:'nearest',behavior:'smooth'\}\)/,
  'the active navigation tab scrolls into view on narrow screens');

console.log('PASS: Support Operations panels stay inside the root, the dashboard HTML is balanced, and mobile tab layout rules are present.');
