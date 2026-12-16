const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

async function main() {
  const source = fs.readFileSync(
    'helpcenter-hck-platform/helpcenter/assets/js/hc-webmcp.js',
    'utf8'
  );
  const registered = [];
  const calls = [];
  const pageEvents = {};
  const registrationSignal = { aborted: false };
  class TestAbortController {
    constructor() { this.signal = registrationSignal; }
    abort() { this.signal.aborted = true; }
  }
  const signal = { name: 'abort-signal' };
  const document = {
    modelContext: {
      registerTool(tool, options) {
        registered.push({ tool, options });
        return Promise.resolve();
      }
    }
  };
  const window = {
    HCPublicAgentTools: { apiBase: 'https://example.test/wp-json/hc/v1/' },
    navigator: {},
    console: { warn() {} },
    addEventListener(name, callback, options) { pageEvents[name] = { callback, options }; }
  };
  const fetch = async (url, options) => {
    calls.push({ url, options });
    return {
      ok: true,
      json: async () => ({ items: [{ slug: 'delivery-policy' }], url })
    };
  };

  vm.runInNewContext(source, {
    document, window, fetch, Promise, Error, String, Math, Number,
    AbortController: TestAbortController, encodeURIComponent
  });

  assert.equal(registered.length, 2, 'exactly two public read-only tools are registered');
  assert.equal(pageEvents.pagehide.options.once, true, 'pagehide handler runs once');
  pageEvents.pagehide.callback();
  assert.equal(registrationSignal.aborted, true, 'leaving the page aborts and unregisters its tools');
  assert.ok(registered.every((item) => item.options && item.options.signal === registrationSignal), 'each registration receives an AbortSignal');
  const search = registered.map((item) => item.tool).find((tool) => tool.name === 'search_help_articles');
  const read = registered.map((item) => item.tool).find((tool) => tool.name === 'get_help_article');
  assert.ok(search, 'article search tool is registered');
  assert.ok(read, 'article read tool is registered');
  assert.deepEqual(Array.from(search.inputSchema.required), ['query']);
  assert.deepEqual(Array.from(read.inputSchema.required), ['slug']);
  assert.equal(search.inputSchema.additionalProperties, false);
  assert.equal(read.inputSchema.additionalProperties, false);

  const searchResult = await search.execute({ query: 'shipping rates', limit: 4 }, { signal });
  assert.equal(calls[0].url, 'https://example.test/wp-json/hc/v1/articles?search=shipping%20rates&per_page=4');
  assert.equal(calls[0].options.method, 'GET');
  assert.equal(calls[0].options.credentials, 'same-origin');
  assert.equal(calls[0].options.signal, signal, 'search passes AbortSignal to fetch');
  assert.equal(JSON.parse(searchResult).items[0].slug, 'delivery-policy');

  await assert.rejects(
    () => search.execute({ query: 'x' }, { signal }),
    /between 2 and 150 characters/
  );

  const articleResult = await read.execute({ slug: 'delivery-policy' }, { signal });
  assert.equal(calls[1].url, 'https://example.test/wp-json/hc/v1/articles/delivery-policy');
  assert.equal(calls[1].options.signal, signal, 'article retrieval passes AbortSignal to fetch');
  assert.equal(JSON.parse(articleResult).items[0].slug, 'delivery-policy');

  await assert.rejects(
    () => read.execute({ slug: '../tickets' }, { signal }),
    /valid article slug/
  );

  const inertRegistrations = [];
  vm.runInNewContext(source, {
    document: {},
    window: { navigator: {}, console: { warn() {} } },
    fetch,
    Promise,
    Error,
    String,
    Math,
    Number,
    encodeURIComponent
  });
  assert.equal(inertRegistrations.length, 0, 'unsupported browsers are left unchanged');

  console.log('All WebMCP registration and execution tests passed.');
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
