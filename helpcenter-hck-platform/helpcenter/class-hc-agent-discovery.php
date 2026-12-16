<?php
/**
 * Public, read-only agent discovery surfaces for HelpCenter.
 *
 * Exposes only published knowledge-base articles and categories. Agent Desk,
 * HCK tickets, customer conversations, accounts and administrative actions are
 * deliberately excluded from every public agent-facing interface.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HC_Agent_Discovery {
    const MCP_VERSION = '2026-07-28';
    const MCP_LEGACY_VERSION = '2025-11-25';
    const SKILL_FILE = 'agent-skills/public-knowledge/SKILL.md';

    public static function register() {
        add_action('rest_api_init', array(__CLASS__, 'register_rest_routes'));
        add_action('template_redirect', array(__CLASS__, 'dispatch'), -10);
        add_action('template_redirect', array(__CLASS__, 'homepage_link_headers'), -9);
        add_filter('wp_headers', array(__CLASS__, 'response_headers'), 20, 1);
        add_filter('robots_txt', array(__CLASS__, 'robots_txt'), 25, 2);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_webmcp'), 1100);
    }

    public static function register_rest_routes() {
        register_rest_route('hc/v1', '/status', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_status'),
            'permission_callback' => '__return_true',
        ));
        register_rest_route('hc/v1', '/articles', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_articles'),
            'permission_callback' => '__return_true',
            'args' => array(
                'search' => array(
                    'type' => 'string',
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function($value) { return is_string($value) && strlen($value) <= 150; },
                ),
                'page' => array(
                    'type' => 'integer',
                    'default' => 1,
                    'sanitize_callback' => 'absint',
                    'validate_callback' => function($value) { return is_numeric($value) && (int)$value >= 1 && (int)$value <= 1000; },
                ),
                'per_page' => array(
                    'type' => 'integer',
                    'default' => 10,
                    'sanitize_callback' => 'absint',
                    'validate_callback' => function($value) { return is_numeric($value) && (int)$value >= 1 && (int)$value <= 20; },
                ),
            ),
        ));
        register_rest_route('hc/v1', '/articles/(?P<slug>[a-zA-Z0-9-]+)', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_article'),
            'permission_callback' => '__return_true',
            'args' => array(
                'slug' => array('required' => true, 'sanitize_callback' => 'sanitize_title'),
            ),
        ));
        register_rest_route('hc/v1', '/categories', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'rest_categories'),
            'permission_callback' => '__return_true',
        ));
    }

    public static function response_headers($headers) {
        if (!is_array($headers) || is_admin()) return $headers;

        // Cloudflare Markdown for Agents varies the representation by Accept.
        // The edge converter owns the HTML-to-Markdown transform; the origin
        // must not claim text/markdown unless it actually returned Markdown.
        $vary = isset($headers['Vary']) ? (string)$headers['Vary'] : '';
        if (!preg_match('/(?:^|,)\\s*accept\\s*(?:,|$)/i', $vary)) {
            $headers['Vary'] = $vary === '' ? 'Accept' : $vary . ', Accept';
        }

        return $headers;
    }

    public static function homepage_link_headers() {
        if (is_admin() || !function_exists('is_front_page') || !is_front_page()) return;
        $links = array(
            '<' . home_url('/.well-known/api-catalog') . '>; rel="api-catalog"',
            '<' . home_url('/openapi.json') . '>; rel="service-desc"',
            '<' . home_url('/helpcenter/') . '>; rel="service-doc"',
            '<' . home_url('/.well-known/ai-catalog.json') . '>; rel="describedby"',
        );
        // Emit after the main query is available; wp_headers runs before
        // is_front_page() can be reliably evaluated.
        header('Link: ' . implode(', ', $links), false);
    }

    public static function robots_txt($output, $public) {
        $url = home_url('/.well-known/ai-catalog.json');
        $rules = "\n# Public, read-only agent discovery metadata.\nAgentmap: " . $url . "\n";
        return rtrim((string)$output) . "\n" . $rules;
    }

    public static function enqueue_webmcp() {
        if (is_admin() || !defined('HC_URL')) return;

        // Never load browser tools into agent/admin workspaces or HCK ticket
        // views. The tools are public knowledge-base search/read operations only.
        $hc_page = (string)get_query_var('hc_page');
        $hck_page = (string)get_query_var('hck_page');
        $private_pages = array(
            'agent-portal', 'agent-login', 'agent-forgot', 'agent-reset',
            'support-operations-console', 'admin-dashboard', 'admin-hub',
            'admin-articles', 'admin-article-edit', 'admin-categories',
            'admin-category-edit', 'admin-settings', 'admin-human-support',
            'admin-agents', 'admin-web-push',
        );
        if ($hck_page !== '' || in_array($hc_page, $private_pages, true) || strpos($hc_page, 'admin-') === 0) return;

        $relative = 'assets/js/hc-webmcp.js';
        $file = HC_PATH . $relative;
        if (!is_file($file)) return;

        wp_enqueue_script(
            'hc-public-webmcp',
            HC_ASSETS . $relative,
            array(),
            (string)filemtime($file),
            true
        );
        wp_add_inline_script(
            'hc-public-webmcp',
            'window.HCPublicAgentTools = ' . wp_json_encode(array(
                'apiBase' => rest_url('hc/v1/'),
                'helpCenterUrl' => home_url('/helpcenter/'),
            )) . ';',
            'before'
        );
    }

    public static function dispatch() {
        $route = (string)get_query_var('hc_discovery');
        if ($route === '') return;

        switch ($route) {
            case 'api-catalog':
                self::send_json(self::api_catalog(), 200, 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"');
                break;
            case 'openapi':
                self::send_json(self::openapi_document(), 200, 'application/json');
                break;
            case 'ai-catalog':
                self::send_json(self::ard_manifest(), 200, 'application/ai-catalog+json', array('Access-Control-Allow-Origin' => '*'));
                break;
            case 'agent-skills':
                self::send_json(self::agent_skills_index(), 200, 'application/agent-skills+json');
                break;
            case 'agent-skill':
                self::send_skill();
                break;
            case 'mcp-card':
                self::send_server_card();
                break;
            case 'mcp':
                self::handle_mcp_http();
                break;
            default:
                status_header(404);
                exit;
        }
    }

    private static function send_json($data, $status = 200, $content_type = 'application/json', $extra_headers = array()) {
        status_header((int)$status);
        header('Content-Type: ' . $content_type . '; charset=UTF-8', true);
        header('X-Content-Type-Options: nosniff', true);
        header('Cache-Control: public, max-age=300, stale-while-revalidate=600', true);
        header('Vary: Accept', false);
        foreach ((array)$extra_headers as $name => $value) {
            header($name . ': ' . $value, true);
        }
        echo wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function site_name() {
        $configured = class_exists('HC_Core') ? HC_Core::get_setting('hc_site_title', '') : '';
        return sanitize_text_field($configured ?: get_bloginfo('name') ?: 'Help Center');
    }

    public static function api_catalog() {
        $api = home_url('/wp-json/hc/v1');
        return array(
            'linkset' => array(
                array(
                    'anchor' => $api,
                    'service-desc' => array(array(
                        'href' => home_url('/openapi.json'),
                        'type' => 'application/json',
                    )),
                    'service-doc' => array(array(
                        'href' => home_url('/helpcenter/'),
                        'type' => 'text/html',
                    )),
                    'status' => array(array(
                        'href' => rest_url('hc/v1/status'),
                        'type' => 'application/json',
                    )),
                ),
            ),
        );
    }

    public static function openapi_document() {
        $base = rest_url('hc/v1');
        return array(
            'openapi' => '3.1.0',
            'info' => array(
                'title' => self::site_name() . ' Public Knowledge API',
                'version' => defined('HC_PLATFORM_VERSION') ? HC_PLATFORM_VERSION : '1.0.0',
                'description' => 'Read-only access to published HelpCenter knowledge articles and categories. No tickets, conversations, accounts or agent operations are exposed.',
            ),
            'servers' => array(array('url' => untrailingslashit($base))),
            'paths' => array(
                '/status' => array('get' => array(
                    'operationId' => 'getPublicApiStatus',
                    'summary' => 'Check public knowledge API availability',
                    'responses' => array('200' => array('description' => 'Public API is available')),
                )),
                '/articles' => array('get' => array(
                    'operationId' => 'searchPublicArticles',
                    'summary' => 'Search or list published HelpCenter articles',
                    'parameters' => array(
                        array('name' => 'search', 'in' => 'query', 'required' => false, 'schema' => array('type' => 'string', 'maxLength' => 150)),
                        array('name' => 'page', 'in' => 'query', 'required' => false, 'schema' => array('type' => 'integer', 'minimum' => 1, 'default' => 1)),
                        array('name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 10)),
                    ),
                    'responses' => array('200' => array('description' => 'Published article summaries')),
                )),
                '/articles/{slug}' => array('get' => array(
                    'operationId' => 'getPublicArticle',
                    'summary' => 'Read one published HelpCenter article',
                    'parameters' => array(array('name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string'))),
                    'responses' => array(
                        '200' => array('description' => 'Published article content'),
                        '404' => array('description' => 'Article not found or not published'),
                    ),
                )),
                '/categories' => array('get' => array(
                    'operationId' => 'listPublicCategories',
                    'summary' => 'List published HelpCenter categories',
                    'responses' => array('200' => array('description' => 'Published categories')),
                )),
            ),
        );
    }

    public static function ard_manifest() {
        $host = strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST));
        $host = preg_replace('/[^a-z0-9.-]/', '', $host);
        $name = self::site_name();
        return array(
            'specVersion' => '0.9',
            'host' => array(
                'displayName' => $name,
                // This catalog does not claim a DID or cryptographic host identity.
            ),
            'entries' => array(
                array(
                    'identifier' => 'urn:air:' . $host . ':mcp:public-knowledge',
                    'displayName' => $name . ' Public Knowledge MCP Server',
                    'type' => 'application/mcp-server-card+json',
                    'url' => home_url('/mcp/server-card'),
                    'representativeQueries' => array(
                        'search the public help center for a topic',
                        'retrieve a published help article by its slug',
                        'find official support documentation for a product question',
                    ),
                ),
                array(
                    'identifier' => 'urn:air:' . $host . ':api:public-knowledge',
                    'displayName' => $name . ' Public Knowledge API',
                    'type' => 'application/linkset+json',
                    'url' => home_url('/.well-known/api-catalog'),
                    'representativeQueries' => array(
                        'discover the public article search API',
                        'find the OpenAPI description for the HelpCenter API',
                        'check the availability of the public knowledge API',
                    ),
                ),
                array(
                    'identifier' => 'urn:air:' . $host . ':skills:public-knowledge',
                    'displayName' => 'Public HelpCenter Knowledge Skill',
                    'type' => 'application/agent-skills+json',
                    'url' => home_url('/.well-known/agent-skills/index.json'),
                    'representativeQueries' => array(
                        'learn how to search published help articles',
                        'find the canonical link for a public knowledge article',
                    ),
                ),
            ),
        );
    }

    public static function agent_skills_index() {
        $path = HC_PATH . self::SKILL_FILE;
        $contents = is_file($path) ? file_get_contents($path) : false;
        $skills = array();
        if (is_string($contents)) {
            $skills[] = array(
                'name' => 'site.hckimg/public-knowledge',
                'type' => 'skill-md',
                'description' => 'Search and retrieve published public HelpCenter documentation.',
                'url' => home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'),
                'digest' => 'sha256:' . hash('sha256', $contents),
            );
        }
        return array(
            '$schema' => 'https://schemas.agentskills.io/discovery/0.2.0/schema.json',
            'skills' => $skills,
        );
    }

    private static function send_skill() {
        $path = HC_PATH . self::SKILL_FILE;
        if (!is_file($path) || !is_readable($path)) {
            status_header(404);
            exit;
        }
        status_header(200);
        header('Content-Type: text/markdown; charset=UTF-8', true);
        header('X-Content-Type-Options: nosniff', true);
        header('Cache-Control: public, max-age=3600', true);
        readfile($path);
        exit;
    }

    public static function mcp_server_card() {
        // SEP-2127 final Server Card shape: identity plus remote transports.
        // Tools and runtime capabilities remain discoverable via live MCP RPCs.
        return array(
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            'name' => 'site.hckimg/public-knowledge',
            'websiteUrl' => home_url('/helpcenter/'),
            'title' => self::site_name() . ' Public Knowledge',
            'description' => 'Read-only tools for published HelpCenter articles and categories.',
            'version' => defined('HC_PLATFORM_VERSION') ? HC_PLATFORM_VERSION : '1.0.0',
            'remotes' => array(
                array(
                    'type' => 'streamable-http',
                    'url' => home_url('/mcp'),
                    'supportedProtocolVersions' => array(self::MCP_VERSION, self::MCP_LEGACY_VERSION),
                ),
            ),
        );
    }

    private static function send_server_card() {
        $body = wp_json_encode(self::mcp_server_card(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $etag = '"' . hash('sha256', (string)$body) . '"';
        header('Access-Control-Allow-Origin: *', true);
        header('Access-Control-Allow-Methods: GET', true);
        header('Access-Control-Allow-Headers: Content-Type, If-None-Match', true);
        header('Access-Control-Expose-Headers: ETag', true);
        header('Content-Type: application/mcp-server-card+json; charset=UTF-8', true);
        header('Cache-Control: public, max-age=3600', true);
        header('ETag: ' . $etag, true);
        header('X-Content-Type-Options: nosniff', true);
        $if_none_match = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($if_none_match === $etag || $if_none_match === '*') {
            status_header(304);
            exit;
        }
        status_header(200);
        echo $body;
        exit;
    }

    public static function rest_status($request) {
        return new WP_REST_Response(array(
            'status' => 'ok',
            'service' => 'helpcenter-public-knowledge',
            'version' => defined('HC_PLATFORM_VERSION') ? HC_PLATFORM_VERSION : '1.0.0',
        ), 200);
    }

    private static function article_summary($article) {
        if (!$article) return null;
        return array(
            'id' => (int)$article->id,
            'slug' => (string)$article->slug,
            'title' => wp_strip_all_tags((string)$article->title),
            'excerpt' => wp_trim_words(wp_strip_all_tags((string)($article->excerpt ?? '')), 60, '…'),
            'url' => home_url('/helpcenter/article/' . rawurlencode((string)$article->slug) . '/'),
            'updated_at' => (string)($article->updated_at ?? ''),
            'category' => sanitize_text_field((string)($article->category_name ?? '')),
        );
    }

    private static function live_article_by_slug($slug) {
        global $wpdb;
        $slug = sanitize_title((string)$slug);
        if ($slug === '') return null;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT a.* FROM {$wpdb->prefix}hc_articles a
             WHERE a.slug=%s AND " . HC_Lifecycle::sql_article_live('a') . " LIMIT 1",
            $slug
        ));
        if (!$row) return null;
        $categories = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id,c.name,c.slug FROM {$wpdb->prefix}hc_categories c
             JOIN {$wpdb->prefix}hc_article_categories ac ON ac.category_id=c.id
             WHERE ac.article_id=%d AND " . HC_Lifecycle::sql_category_live('c') . "
             ORDER BY c.sort_order ASC,c.id ASC",
            (int)$row->id
        ));
        $row->categories = is_array($categories) ? $categories : array();
        $row->category_name = !empty($row->categories[0]->name) ? $row->categories[0]->name : '';
        return $row;
    }

    private static function article_detail($article) {
        $summary = self::article_summary($article);
        if (!$summary) return null;
        $summary['content_html'] = wp_kses_post((string)($article->content ?? ''));
        $summary['categories'] = array_map(function($category) {
            return array(
                'name' => sanitize_text_field((string)$category->name),
                'slug' => sanitize_title((string)$category->slug),
                'url' => home_url('/helpcenter/category/' . rawurlencode((string)$category->slug) . '/'),
            );
        }, (array)($article->categories ?? array()));
        return $summary;
    }

    public static function rest_articles($request) {
        $query = trim((string)$request->get_param('search'));
        $page = max(1, min(1000, absint($request->get_param('page')) ?: 1));
        $per_page = max(1, min(20, absint($request->get_param('per_page')) ?: 10));
        $offset = ($page - 1) * $per_page;
        if ($query !== '') {
            $rows = HC_Core::search_articles($query, $per_page, $offset);
            $total = HC_Core::count_search_articles($query);
        } else {
            global $wpdb;
            $rows = HC_Core::get_latest_articles($per_page, $offset);
            $total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}hc_articles a WHERE " . HC_Lifecycle::sql_article_live('a'));
        }
        $items = array();
        foreach ((array)$rows as $row) $items[] = self::article_summary($row);
        $response = new WP_REST_Response(array(
            'items' => $items,
            'search' => $query,
            'page' => $page,
            'per_page' => $per_page,
            'total' => (int)$total,
            'total_pages' => (int)ceil(max(0, (int)$total) / $per_page),
        ), 200);
        $response->header('X-WP-Total', (string)(int)$total);
        $response->header('X-WP-TotalPages', (string)(int)ceil(max(0, (int)$total) / $per_page));
        return $response;
    }

    public static function rest_article($request) {
        $article = self::live_article_by_slug($request->get_param('slug'));
        if (!$article) return new WP_Error('hc_article_not_found', 'Published article not found.', array('status' => 404));
        return new WP_REST_Response(self::article_detail($article), 200);
    }

    public static function rest_categories($request) {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT c.id,c.name,c.slug,c.description,c.parent_id,c.updated_at
             FROM {$wpdb->prefix}hc_categories c
             WHERE " . HC_Lifecycle::sql_category_live('c') . "
             ORDER BY c.parent_id ASC,c.sort_order ASC,c.name ASC"
        );
        $items = array();
        foreach ((array)$rows as $row) {
            $items[] = array(
                'id' => (int)$row->id,
                'name' => sanitize_text_field((string)$row->name),
                'slug' => sanitize_title((string)$row->slug),
                'description' => wp_strip_all_tags((string)$row->description),
                'parent_id' => (int)$row->parent_id,
                'url' => home_url('/helpcenter/category/' . rawurlencode((string)$row->slug) . '/'),
                'updated_at' => (string)$row->updated_at,
            );
        }
        return new WP_REST_Response(array('items' => $items, 'total' => count($items)), 200);
    }

    private static function mcp_tools() {
        return array(
            array(
                'name' => 'search_help_articles',
                'title' => 'Search public HelpCenter articles',
                'description' => 'Search only published public help articles. Returns titles, short excerpts, canonical URLs and category names. Does not access support tickets or private conversations.',
                'inputSchema' => array(
                    'type' => 'object',
                    'properties' => array(
                        'query' => array('type' => 'string', 'minLength' => 2, 'maxLength' => 150, 'description' => 'A short phrase describing the answer you need.'),
                        'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 5),
                    ),
                    'required' => array('query'),
                    'additionalProperties' => false,
                ),
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
            ),
            array(
                'name' => 'get_help_article',
                'title' => 'Read a public HelpCenter article',
                'description' => 'Retrieve the full content of one published public HelpCenter article using its slug. Unpublished and deleted articles are never returned.',
                'inputSchema' => array(
                    'type' => 'object',
                    'properties' => array(
                        'slug' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 180, 'description' => 'The article slug returned by search_help_articles.'),
                    ),
                    'required' => array('slug'),
                    'additionalProperties' => false,
                ),
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
            ),
        );
    }

    public static function mcp_dispatch_payload($payload, $header_version = '') {
        if (!is_array($payload) || ($payload['jsonrpc'] ?? '') !== '2.0' || !isset($payload['method']) || !is_string($payload['method'])) {
            return array('http_status' => 400, 'body' => array(
                'jsonrpc' => '2.0',
                'id' => is_array($payload) && array_key_exists('id', $payload) ? $payload['id'] : null,
                'error' => array('code' => -32600, 'message' => 'Invalid JSON-RPC request.'),
            ));
        }

        $method = $payload['method'];
        if (!array_key_exists('id', $payload)) {
            if ($method === 'notifications/initialized'
                && in_array($header_version, array(self::MCP_LEGACY_VERSION, '2025-06-18'), true)) {
                return array('http_status' => 202, 'body' => null);
            }
            return self::mcp_error(null, -32600, 'Notifications are not supported for this request.', 400);
        }
        $id = $payload['id'];
        if ($id === null || (!is_string($id) && !is_int($id) && !is_float($id))) {
            return self::mcp_error(null, -32600, 'JSON-RPC request id must be a string or number.', 400);
        }
        $params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : array();
        $meta = isset($params['_meta']) && is_array($params['_meta']) ? $params['_meta'] : array();
        $modern_version = $meta['io.modelcontextprotocol/protocolVersion'] ?? '';
        $is_modern = $modern_version === self::MCP_VERSION || $header_version === self::MCP_VERSION;

        if ($method === 'server/discover') {
            if ($modern_version !== $header_version) {
                return self::mcp_error($id, -32020, 'MCP-Protocol-Version header must match params._meta protocolVersion.', 400);
            }
            if ($modern_version !== self::MCP_VERSION) {
                return self::mcp_error($id, -32022, 'Unsupported protocol version.', 400, array(
                    'supported' => array(self::MCP_VERSION, self::MCP_LEGACY_VERSION),
                    'requested' => (string)$modern_version,
                ));
            }
            if (!self::mcp_has_modern_meta($meta, $header_version)) {
                return self::mcp_error($id, -32602, 'Invalid params: clientCapabilities is required in params._meta.', 400);
            }
            return self::mcp_result($id, array(
                'resultType' => 'complete',
                'supportedVersions' => array(self::MCP_VERSION, self::MCP_LEGACY_VERSION),
                'capabilities' => array('tools' => array('listChanged' => false)),
                'instructions' => 'This server exposes read-only tools for published HelpCenter knowledge articles only. Never assume access to HCK tickets, customer conversations or agent accounts.',
                'ttlMs' => 300000,
                'cacheScope' => 'public',
            ), array('io.modelcontextprotocol/serverInfo' => self::mcp_server_info()));
        }

        if ($method === 'initialize') {
            if ($header_version === self::MCP_VERSION) {
                return self::mcp_error($id, -32601, 'The modern MCP protocol has no initialize handshake. Use server/discover.', 400);
            }
            $requested = (string)($params['protocolVersion'] ?? '');
            if ($requested !== $header_version) {
                return self::mcp_error($id, -32020, 'MCP-Protocol-Version header must match params.protocolVersion on initialize.', 400);
            }
            if (!in_array($requested, array(self::MCP_LEGACY_VERSION, '2025-06-18'), true)) {
                return self::mcp_error($id, -32022, 'Unsupported protocol version.', 400, array(
                    'supported' => array(self::MCP_LEGACY_VERSION, '2025-06-18'),
                    'requested' => $requested,
                ));
            }
            $version = $requested;
            return self::mcp_result($id, array(
                'protocolVersion' => $version,
                'capabilities' => array('tools' => array('listChanged' => false)),
                'serverInfo' => self::mcp_server_info(),
                'instructions' => 'Read-only access to public published HelpCenter knowledge articles. No ticket or private agent data is exposed.',
            ));
        }


        if ($method === 'ping') {
            if ($is_modern && !self::mcp_has_modern_meta($meta, $header_version)) {
                return self::mcp_error($id, -32602, 'Invalid params: modern MCP requests must include protocolVersion and clientCapabilities in params._meta.', 400);
            }
            return self::mcp_result($id, $is_modern ? array('resultType' => 'complete') : array(), $is_modern ? array('io.modelcontextprotocol/serverInfo' => self::mcp_server_info()) : array());
        }

        if ($is_modern) {
            if ($modern_version !== $header_version) {
                return self::mcp_error($id, -32020, 'MCP-Protocol-Version header must match params._meta protocolVersion.', 400);
            }
            if ($modern_version !== self::MCP_VERSION) {
                return self::mcp_error($id, -32022, 'Unsupported protocol version.', 400, array(
                    'supported' => array(self::MCP_VERSION, self::MCP_LEGACY_VERSION),
                    'requested' => (string)$modern_version,
                ));
            }
            if (!isset($meta['io.modelcontextprotocol/clientCapabilities'])
                || !is_array($meta['io.modelcontextprotocol/clientCapabilities'])) {
                return self::mcp_error($id, -32602, 'Invalid params: clientCapabilities is required in params._meta.', 400);
            }
        } elseif ($header_version !== self::MCP_LEGACY_VERSION && $header_version !== '2025-06-18') {
            return self::mcp_error($id, -32022, 'Unsupported protocol version.', 400, array(
                'supported' => array(self::MCP_VERSION, self::MCP_LEGACY_VERSION),
                'requested' => (string)$header_version,
            ));
        }

        if ($method === 'tools/list') {
            $result = array(
                'tools' => self::mcp_tools(),
                'ttlMs' => 300000,
                'cacheScope' => 'public',
            );
            if ($is_modern) $result['resultType'] = 'complete';
            return self::mcp_result($id, $result, $is_modern ? array('io.modelcontextprotocol/serverInfo' => self::mcp_server_info()) : array());
        }

        if ($method === 'tools/call') {
            $name = sanitize_key((string)($params['name'] ?? ''));
            $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();
            $result = self::mcp_call_tool($name, $arguments);
            if (is_wp_error($result)) {
                $tool_result = array(
                    'content' => array(array('type' => 'text', 'text' => $result->get_error_message())),
                    'isError' => true,
                );
                if ($is_modern) $tool_result['resultType'] = 'complete';
                return self::mcp_result($id, $tool_result, $is_modern ? array('io.modelcontextprotocol/serverInfo' => self::mcp_server_info()) : array());
            }
            $tool_result = array(
                'content' => array(array('type' => 'text', 'text' => wp_json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))),
                'isError' => false,
                'structuredContent' => $result,
            );
            if ($is_modern) $tool_result['resultType'] = 'complete';
            return self::mcp_result($id, $tool_result, $is_modern ? array('io.modelcontextprotocol/serverInfo' => self::mcp_server_info()) : array());
        }

        return self::mcp_error($id, -32601, 'Method not found.', 404);
    }

    private static function mcp_server_info() {
        return array(
            'name' => 'site.hckimg/public-knowledge',
            'title' => self::site_name() . ' Public Knowledge',
            'version' => defined('HC_PLATFORM_VERSION') ? HC_PLATFORM_VERSION : '1.0.0',
        );
    }

    private static function mcp_has_modern_meta($meta, $header_version) {
        $client_info = $meta['io.modelcontextprotocol/clientInfo'] ?? null;
        $client_info_valid = $client_info === null || (
            is_array($client_info)
            && isset($client_info['name'], $client_info['version'])
            && is_string($client_info['name'])
            && is_string($client_info['version'])
        );
        return ($meta['io.modelcontextprotocol/protocolVersion'] ?? '') === self::MCP_VERSION
            && $header_version === self::MCP_VERSION
            && isset($meta['io.modelcontextprotocol/clientCapabilities'])
            && is_array($meta['io.modelcontextprotocol/clientCapabilities'])
            && $client_info_valid;
    }

    private static function mcp_result($id, $result, $meta = array()) {
        if (!empty($meta)) $result['_meta'] = $meta;
        $body = array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result);
        return array('http_status' => 200, 'body' => $body);
    }

    private static function mcp_error($id, $code, $message, $status = 200, $data = null) {
        $error = array('code' => (int)$code, 'message' => (string)$message);
        if (is_array($data)) $error['data'] = $data;
        return array('http_status' => (int)$status, 'body' => array(
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => $error,
        ));
    }

    private static function mcp_call_tool($name, $arguments) {
        if ($name === 'search_help_articles') {
            $query = sanitize_text_field((string)($arguments['query'] ?? ''));
            $query_length = function_exists('mb_strlen') ? mb_strlen($query) : strlen($query);
            if ($query_length < 2 || $query_length > 150) {
                return new WP_Error('hc_mcp_invalid_query', 'Provide a search phrase between 2 and 150 characters.');
            }
            $limit = max(1, min(10, absint($arguments['limit'] ?? 5) ?: 5));
            $rows = HC_Core::search_articles($query, $limit, 0);
            $items = array();
            foreach ((array)$rows as $row) $items[] = self::article_summary($row);
            return array('query' => $query, 'count' => count($items), 'items' => $items);
        }
        if ($name === 'get_help_article') {
            $slug = sanitize_title((string)($arguments['slug'] ?? ''));
            if ($slug === '') return new WP_Error('hc_mcp_invalid_slug', 'Provide a valid published article slug.');
            $article = self::live_article_by_slug($slug);
            if (!$article) return new WP_Error('hc_mcp_not_found', 'Published article not found.');
            return self::article_detail($article);
        }
        return new WP_Error('hc_mcp_unknown_tool', 'Unknown public knowledge tool.');
    }

    private static function handle_mcp_http() {
        $http_method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        $site = wp_parse_url(home_url('/'));
        $site_origin = strtolower((string)($site['scheme'] ?? 'https')) . '://' . strtolower((string)($site['host'] ?? ''));
        if (!empty($site['port'])) $site_origin .= ':' . (int)$site['port'];

        // MCP Streamable HTTP must reject a foreign browser Origin rather than
        // reflecting arbitrary origins. Server-to-server clients normally omit Origin.
        if ($origin !== '') {
            $parsed_origin = wp_parse_url($origin);
            $incoming_origin = is_array($parsed_origin)
                ? strtolower((string)($parsed_origin['scheme'] ?? '')) . '://' . strtolower((string)($parsed_origin['host'] ?? ''))
                : '';
            if (is_array($parsed_origin) && !empty($parsed_origin['port'])) $incoming_origin .= ':' . (int)$parsed_origin['port'];
            if ($incoming_origin === '' || !hash_equals($site_origin, $incoming_origin)) {
                status_header(403);
                exit;
            }
            header('Access-Control-Allow-Origin: ' . $origin, true);
            header('Access-Control-Expose-Headers: MCP-Protocol-Version', true);
        }
        header('Access-Control-Allow-Methods: POST, OPTIONS', true);
        header('Access-Control-Allow-Headers: Content-Type, Accept, MCP-Protocol-Version, Mcp-Method, Mcp-Name', true);
        header('Vary: Origin, Accept', true);
        header('X-Content-Type-Options: nosniff', true);

        if ($http_method === 'OPTIONS') {
            status_header(204);
            exit;
        }
        if ($http_method !== 'POST') {
            header('Allow: POST, OPTIONS', true);
            status_header(405);
            exit;
        }

        $content_type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($content_type !== 'application/json') {
            status_header(415);
            exit;
        }
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if (stripos($accept, 'application/json') === false || stripos($accept, 'text/event-stream') === false) {
            status_header(406);
            exit;
        }

        $raw = file_get_contents('php://input');
        if (!is_string($raw) || strlen($raw) > 65536) {
            status_header(413);
            exit;
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            status_header(400);
            header('Content-Type: application/json; charset=UTF-8', true);
            echo wp_json_encode(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32700, 'message' => 'Invalid JSON.')));
            exit;
        }

        $version = sanitize_text_field((string)($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? ''));
        $rpc_method = (string)($payload['method'] ?? '');
        $params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : array();
        $body_name = (string)($params['name'] ?? '');
        $method_header = sanitize_text_field((string)($_SERVER['HTTP_MCP_METHOD'] ?? ''));
        $name_header = sanitize_text_field((string)($_SERVER['HTTP_MCP_NAME'] ?? ''));
        if ($version === '') {
            status_header(400);
            header('Content-Type: application/json; charset=UTF-8', true);
            echo wp_json_encode(array(
                'jsonrpc' => '2.0',
                'id' => $payload['id'] ?? null,
                'error' => array('code' => -32020, 'message' => 'MCP-Protocol-Version header is required.'),
            ));
            exit;
        }

        if ($version === self::MCP_VERSION) {
            if ($method_header === '' || $method_header !== $rpc_method
                || ($rpc_method === 'tools/call' && ($name_header === '' || $name_header !== $body_name))) {
                status_header(400);
                header('Content-Type: application/json; charset=UTF-8', true);
                echo wp_json_encode(array(
                    'jsonrpc' => '2.0',
                    'id' => $payload['id'] ?? null,
                    'error' => array('code' => -32020, 'message' => 'MCP method/name headers must match the JSON-RPC request body.'),
                ));
                exit;
            }
        }

        $response = self::mcp_dispatch_payload($payload, $version);
        $status = (int)($response['http_status'] ?? 200);
        status_header($status);
        if ($status === 202 || ($response['body'] ?? null) === null) exit;
        header('Content-Type: application/json; charset=UTF-8', true);
        if ($version !== '') header('MCP-Protocol-Version: ' . $version, true);
        header('Cache-Control: no-store', true);
        echo wp_json_encode($response['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
