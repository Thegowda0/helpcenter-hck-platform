import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php', 'utf8');
const hckEmailTemplates = fs.readFileSync('helpcenter-hck-platform/hck-ticket/admin/operations/email-templates-hck.php', 'utf8');
const hckAdminWrapper = fs.readFileSync('helpcenter-hck-platform/hck-ticket/admin/wrapper.php', 'utf8');
const namesStart = source.indexOf(' var names={');
const definitionsEnd = source.indexOf(' // Recover the complete workspace before binding navigation', namesStart);
assert.ok(namesStart >= 0 && definitionsEnd > namesStart, 'Support Operations tab definitions and controller exist.');

const definitions = source.slice(namesStart, definitionsEnd);
const toastMessages = [];
const context = {
  root: null,
  document: null,
  window: {},
  history: { lastHash: '', replaceState(_state, _title, hash) { this.lastHash = hash; } },
  toastMessages,
  showOpsToast(message, type) { toastMessages.push({ message, type }); }
};

class FakeClassList {
  constructor(initial = []) { this.values = new Set(initial); }
  add(name) { this.values.add(name); }
  remove(name) { this.values.delete(name); }
  contains(name) { return this.values.has(name); }
  toggle(name, force) {
    const next = force === undefined ? !this.values.has(name) : !!force;
    if (next) this.values.add(name); else this.values.delete(name);
    return next;
  }
}

class FakePanel {
  constructor(key, id) {
    this.id = id;
    this.dataset = { opsPanel: key };
    this.attributes = { 'data-ops-panel': key };
    this.classList = new FakeClassList(['hcops-panel']);
    this.hidden = false;
    this.parentElement = null;
    this.styleValues = {};
    this.stylePriorities = {};
    this.style = {
      setProperty: (name, value, priority) => {
        this.styleValues[name] = value;
        this.stylePriorities[name] = priority;
      }
    };
  }
  getAttribute(name) { return this.attributes[name] ?? null; }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
    if (name === 'data-ops-panel') this.dataset.opsPanel = String(value);
  }
}

class FakeButton {
  constructor(key) {
    this.dataset = { opsTab: key };
    this.attributes = { 'data-ops-tab': key };
    this.classList = new FakeClassList();
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  removeAttribute(name) { delete this.attributes[name]; }
}

vm.runInNewContext(definitions + '\nglobalThis.__tabApi = { names: names, panelIds: panelIds, ensurePanelsInRoot: ensurePanelsInRoot, setTab: setTab };', context);

const api = context.__tabApi;
const expectedKeys = [
  'overview', 'tickets', 'workload', 'performance',
  'sla', 'configuration', 'bot', 'indexing', 'training', 'ai-analytics',
  'kb-health', 'history', 'quick-replies', 'general'
];
for (const key of expectedKeys) {
  assert.ok(api.names[key], 'section name is registered: ' + key);
  assert.ok(api.panelIds[key], 'stable fallback panel ID is registered: ' + key);
  assert.ok(source.includes('id="' + api.panelIds[key] + '" data-ops-panel="' + key + '"'),
    'rendered panel exists in the template: ' + key);
  assert.ok(source.includes('data-ops-tab="' + key + '"'),
    'navigation control exists in the template: ' + key);
}


assert.ok(!source.includes('data-ops-tab="agents"') && !source.includes('data-ops-tab="agent-details"'), 'agent management navigation is owned by the separate Control Panel');

const allPanels = new Map();
const panels = expectedKeys.map(key => {
  const panel = new FakePanel(key, api.panelIds[key]);
  allPanels.set(panel.id, panel);
  return panel;
});
const buttons = expectedKeys.map(key => new FakeButton(key));
const footer = { className: 'hcops-footer-note', parentElement: null };
const main = {
  children: [],
  contains(node) { return this.children.includes(node); },
  querySelector(selector) { return selector === '.hcops-footer-note' ? footer : null; },
  insertBefore(node, before) {
    if (node.parentElement && Array.isArray(node.parentElement.children)) {
      const oldIndex = node.parentElement.children.indexOf(node);
      if (oldIndex >= 0) node.parentElement.children.splice(oldIndex, 1);
    }
    const index = this.children.indexOf(before);
    this.children.splice(index < 0 ? this.children.length : index, 0, node);
    node.parentElement = this;
  },
  appendChild(node) {
    if (node.parentElement && Array.isArray(node.parentElement.children)) {
      const oldIndex = node.parentElement.children.indexOf(node);
      if (oldIndex >= 0) node.parentElement.children.splice(oldIndex, 1);
    }
    if (!this.children.includes(node)) this.children.push(node);
    node.parentElement = this;
  }
};
footer.parentElement = main;
panels.filter(panel => panel.dataset.opsPanel !== 'indexing').forEach(panel => { main.children.push(panel); panel.parentElement = main; });
main.children.push(footer);

// Reproduce the reported state: the panel exists but is detached from the dashboard.
const detachedWrapper = { children: [] };
const detachedIndexing = panels.find(panel => panel.dataset.opsPanel === 'indexing');
detachedWrapper.children.push(detachedIndexing);
detachedIndexing.parentElement = detachedWrapper;

const title = { textContent: 'Support Command Center' };
const root = {
  querySelector(selector) {
    if (selector === '.hcops-main') return main;
    if (selector === '.hcops-topbar-title h1') return title;
    const match = selector.match(/^\[data-ops-panel="([^"]+)"\]$/);
    return match ? main.children.find(item => item.dataset && item.dataset.opsPanel === match[1]) || null : null;
  },
  querySelectorAll(selector) {
    if (selector === '[data-ops-panel]') return main.children.filter(item => item.dataset && item.dataset.opsPanel);
    if (selector === '[data-ops-tab]') return buttons;
    return [];
  }
};
context.root = root;
context.document = {
  getElementById(id) { return allPanels.get(id) || null; },
  querySelector(selector) {
    const match = selector.match(/^\[data-ops-panel="([^"]+)"\]$/);
    return match ? [...allPanels.values()].find(item => item.dataset.opsPanel === match[1]) || null : null;
  }
};

api.ensurePanelsInRoot();
assert.equal(detachedIndexing.parentElement, main, 'detached Knowledge indexing panel is reattached to the main workspace');
assert.ok(main.children.includes(detachedIndexing), 'recovered panel is part of the workspace DOM');
assert.equal(main.children.filter(item => item.dataset && item.dataset.opsPanel).length, expectedKeys.length,
  'panel recovery neither duplicates nor drops workspace sections');

for (const key of expectedKeys) {
  api.setTab(key, false);
  const target = panels.find(panel => panel.dataset.opsPanel === key);
  for (const panel of panels) {
    const active = panel === target;
    assert.equal(panel.hidden, !active, key + ' synchronizes the hidden state for ' + panel.dataset.opsPanel);
    assert.equal(panel.classList.contains('is-active'), active, key + ' leaves exactly one active panel');
    assert.equal(panel.styleValues.display, active ? 'block' : 'none', key + ' explicitly controls display for ' + panel.dataset.opsPanel);
    assert.equal(panel.stylePriorities.display, 'important', key + ' protects visibility from stale stylesheets');
    assert.equal(panel.getAttribute('aria-hidden'), active ? 'false' : 'true', key + ' synchronizes accessibility state');
  }
  const selectedButtons = buttons.filter(button => button.classList.contains('is-active'));
  assert.equal(selectedButtons.length, 1, key + ' leaves one active navigation control');
  assert.equal(selectedButtons[0].dataset.opsTab, key, key + ' selects the matching navigation control');
  assert.equal(selectedButtons[0].attributes['aria-current'], 'page', key + ' marks the active tab for assistive technology');
  assert.equal(context.history.lastHash, '', key + ' keeps direct-route navigation free of hash fragments');
  assert.equal(title.textContent, 'Support Command Center · ' + api.names[key], key + ' updates the workspace title');
}

// A truly absent panel must not hide the currently open workspace.
const activeOverview = panels.find(panel => panel.dataset.opsPanel === 'overview');
api.setTab('overview', true);
const missing = panels.find(panel => panel.dataset.opsPanel === 'kb-health');
main.children.splice(main.children.indexOf(missing), 1);
missing.parentElement = null;
allPanels.delete(missing.id);
api.setTab('kb-health', true);
assert.ok(toastMessages.some(item => item.type === 'error' && item.message.includes('KB Health')),
  'a genuinely missing panel still produces a clear error');
assert.equal(activeOverview.hidden, false, 'a missing destination preserves the current visible panel');
assert.equal(activeOverview.classList.contains('is-active'), true, 'a missing destination preserves the current active panel');

assert.ok(!source.includes('data-ops-tab="email"'), 'Email Templates is no longer a Support Operations tab');
assert.ok(!source.includes('location.hash =') && !source.includes('href="#hc-ai-tab-'), 'Support Operations navigation does not create hash-based tab links or assign hashes');
assert.ok(source.includes('window.history.replaceState(null,document.title,window.location.pathname+window.location.search)'), 'the one known legacy AI-tab fragment is removed from an old bookmarked URL without changing current route navigation');
assert.ok(source.includes('window.location.hash ||') && source.includes('hcops-legacy-fragment-cleanup-head'), 'legacy AI-tab fragments are removed immediately during page head parsing, including older bookmarks');
assert.ok(hckEmailTemplates.includes('<h1>Email Templates</h1>'), 'the single Email Templates page exists in HCK admin');
assert.ok(source.includes('data-ops-tab="email-templates"') && source.includes("home_url('/support-operations/email-templates/')"), 'Email Templates is linked from the Support Operations workspace');
assert.ok(hckAdminWrapper.includes("wp_safe_redirect(home_url('/support-operations/email-templates/'))") && !hckAdminWrapper.includes("home_url('/ticket/admin/email-templates/')"), 'the legacy HCK Email Templates route redirects to Support Operations');
assert.ok(source.includes('.hcops-panel[hidden]{display:none!important}'), 'hidden panels are forcibly hidden');
assert.ok(source.includes('.hcops-panel.is-active:not([hidden]){display:block!important}'), 'only the selected visible panel is protected from conflicting stylesheet rules');
console.log('PASS: Support Operations direct sections, panel recovery, accessibility state and unified Email Templates routing.');
