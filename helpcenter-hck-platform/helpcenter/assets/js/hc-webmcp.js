(function () {
  'use strict';

  // WebMCP is an experimental browser API. Feature-detect it and leave the
  // page unchanged in browsers that do not expose a model context.
  var modelContext = document.modelContext;
  if (!modelContext || typeof modelContext.registerTool !== 'function') return;

  var config = window.HCPublicAgentTools || {};
  var apiBase = String(config.apiBase || '/wp-json/hc/v1/').replace(/\/?$/, '/');

  async function getJson(path, signal) {
    var response = await fetch(apiBase + path, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: signal
    });

    var data;
    try {
      data = await response.json();
    } catch (error) {
      throw new Error('The public HelpCenter API returned an invalid JSON response.');
    }

    if (!response.ok) {
      var message = data && data.message ? data.message : 'The public HelpCenter request failed.';
      throw new Error(String(message));
    }
    return data;
  }

  var registrationController = typeof AbortController === 'function' ? new AbortController() : null;
  if (registrationController && typeof window.addEventListener === 'function') {
    window.addEventListener('pagehide', function () {
      registrationController.abort();
    }, { once: true });
  }

  var tools = [
    {
      name: 'search_help_articles',
      description: 'Search published public HelpCenter articles. Returns short excerpts, category names and canonical article URLs. This tool cannot access tickets, private conversations or agent accounts.',
      inputSchema: {
        type: 'object',
        properties: {
          query: {
            type: 'string',
            minLength: 2,
            maxLength: 150,
            description: 'A short phrase describing the information you need.'
          },
          limit: {
            type: 'integer',
            minimum: 1,
            maximum: 10,
            default: 5,
            description: 'Maximum number of results to return.'
          }
        },
        required: ['query'],
        additionalProperties: false
      },
      execute: async function (args, context) {
        var query = String(args && args.query || '').trim();
        if (query.length < 2 || query.length > 150) {
          throw new Error('Enter a search phrase between 2 and 150 characters.');
        }
        var limit = Math.max(1, Math.min(10, Number(args && args.limit) || 5));
        var signal = context && context.signal;
        var data = await getJson('articles?search=' + encodeURIComponent(query) + '&per_page=' + limit, signal);
        return JSON.stringify(data);
      }
    },
    {
      name: 'get_help_article',
      description: 'Retrieve the full content of one published public HelpCenter article by its slug. Unpublished and deleted articles are never returned.',
      inputSchema: {
        type: 'object',
        properties: {
          slug: {
            type: 'string',
            minLength: 1,
            maxLength: 180,
            description: 'The article slug returned by search_help_articles.'
          }
        },
        required: ['slug'],
        additionalProperties: false
      },
      execute: async function (args, context) {
        var slug = String(args && args.slug || '').trim();
        if (!/^[a-zA-Z0-9-]{1,180}$/.test(slug)) {
          throw new Error('Provide a valid article slug.');
        }
        var signal = context && context.signal;
        var data = await getJson('articles/' + encodeURIComponent(slug), signal);
        return JSON.stringify(data);
      }
    }
  ];

  // registerTool() is asynchronous. A registration signal removes the tools
  // when this page is leaving; execute() receives a separate signal per call.
  tools.forEach(function (tool) {
    try {
      var options = registrationController ? { signal: registrationController.signal } : undefined;
      Promise.resolve(modelContext.registerTool(tool, options)).catch(function (error) {
        if (window.console && typeof window.console.warn === 'function') {
          window.console.warn('[HelpCenter WebMCP] Tool registration failed:', error);
        }
      });
    } catch (error) {
      if (window.console && typeof window.console.warn === 'function') {
        window.console.warn('[HelpCenter WebMCP] Tool registration failed:', error);
      }
    }
  });
})();
