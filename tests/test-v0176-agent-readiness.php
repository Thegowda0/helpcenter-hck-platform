<?php
/**
 * Agent discovery and MCP protocol regression tests.
 * Run from repository root: php tests/test-v0176-agent-readiness.php
 */
define('ABSPATH', true);
define('HC_PATH', __DIR__ . '/../helpcenter-hck-platform/helpcenter/');

$GLOBALS['hc_test_hooks'] = array();
$GLOBALS['hc_test_routes'] = array();

class HC_Core {
    public static function get_setting($key, $default = '') {
        return $default;
    }
}
class WP_REST_Response {
    public $data;
    public $status;
    public $headers = array();
    public function __construct($data = null, $status = 200) { $this->data = $data; $this->status = $status; }
    public function header($name, $value) { $this->headers[$name] = $value; }
}
class WP_Error {
    public $code;
    public $message;
    public function __construct($code, $message) { $this->code = $code; $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['hc_test_hooks'][] = array($hook, $callback, $priority, $accepted_args); }
function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['hc_test_hooks'][] = array($hook, $callback, $priority, $accepted_args); }
function register_rest_route($namespace, $route, $args) { $GLOBALS['hc_test_routes'][$namespace . $route] = $args; return true; }
function home_url($path = '') { return 'https://hckimg.site' . ($path === '' ? '/' : '/' . ltrim($path, '/')); }
function rest_url($path = '') { return home_url('/wp-json/' . ltrim($path, '/')); }
function untrailingslashit($value) { return rtrim((string)$value, '/'); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function get_bloginfo($show = '') { return 'HCK HelpCenter'; }
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function sanitize_title($value) { return strtolower(trim(preg_replace('/[^a-z0-9-]+/i', '-', (string)$value), '-')); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string)$value)); }
function absint($value) { return abs((int)$value); }
function wp_strip_all_tags($value) { return strip_tags((string)$value); }
function wp_trim_words($value, $count = 55, $more = '…') {
    $words = preg_split('/\\s+/', trim((string)$value));
    if (count($words) <= $count) return trim((string)$value);
    return implode(' ', array_slice($words, 0, $count)) . $more;
}
function wp_kses_post($value) { return (string)$value; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function is_admin() { return false; }
function is_front_page() { return false; }
function get_query_var($key) { return ''; }

function hc_agent_ready_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $label . "\n");
        exit(1);
    }
    echo "PASS: " . $label . "\n";
}

require_once HC_PATH . 'class-hc-agent-discovery.php';

HC_Agent_Discovery::register();
hc_agent_ready_check(count($GLOBALS['hc_test_hooks']) >= 4, 'discovery hooks register for REST, routing, headers and WebMCP');
HC_Agent_Discovery::register_rest_routes();
foreach (array('/status', '/articles', '/articles/(?P<slug>[a-zA-Z0-9-]+)', '/categories') as $route) {
    hc_agent_ready_check(isset($GLOBALS['hc_test_routes']['hc/v1' . $route]), 'public REST route registered: ' . $route);
}
foreach ($GLOBALS['hc_test_routes'] as $route => $definition) {
    hc_agent_ready_check(($definition['permission_callback'] ?? '') === '__return_true', 'route is public/read-only: ' . $route);
}

$discovery_source = file_get_contents(HC_PATH . 'class-hc-agent-discovery.php');
$rewrite_source = file_get_contents(HC_PATH . 'class-hc-rewrite.php');
foreach (array(
    '^\\\\.well-known/api-catalog/?
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true) && in_array(HC_Agent_Discovery::MCP_LEGACY_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true) && in_array(HC_Agent_Discovery::MCP_LEGACY_COMPAT_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card lists every MCP protocol revision the runtime accepts');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^\\\\.well-known/ai-catalog\\\\.json
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^\\\\.well-known/agent-skills/index\\\\.json
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^\\\\.well-known/mcp/server-card\\\\.json
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^openapi\\\\.json
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^mcp/server-card/?
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
    '^mcp/?
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
,
) as $route_pattern) {
    hc_agent_ready_check(strpos($rewrite_source, $route_pattern) !== false, 'WordPress rewrite route is registered: ' . $route_pattern);
}
hc_agent_ready_check(strpos($discovery_source, "header('Link: ' . implode(', ', $links), false)") !== false, 'homepage Link response headers are emitted after the main query is ready');
hc_agent_ready_check(strpos($discovery_source, "header('Vary: Accept', false)") !== false, 'discovery JSON endpoints preserve Accept variation');
hc_agent_ready_check(strpos($discovery_source, "Access-Control-Allow-Origin:") !== false, 'public Server Card exposes cross-origin discovery headers');
hc_agent_ready_check(strpos($discovery_source, "HTTP_ORIGIN") !== false && strpos($discovery_source, 'hash_equals($site_origin, $incoming_origin)') !== false, 'MCP transport validates browser Origin before returning data');

$headers = HC_Agent_Discovery::response_headers(array('Cache-Control' => 'public, max-age=60'));
hc_agent_ready_check(stripos($headers['Vary'] ?? '', 'Accept') !== false, 'public HTML response varies on Accept for edge Markdown negotiation');

$linkset = HC_Agent_Discovery::api_catalog();
hc_agent_ready_check(isset($linkset['linkset'][0]['anchor']), 'RFC 9727 linkset has an anchor for the public HelpCenter API');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-desc'][0]['href']), 'API catalog links to OpenAPI service description');
hc_agent_ready_check(isset($linkset['linkset'][0]['service-doc'][0]['href']), 'API catalog links to service documentation');
hc_agent_ready_check(isset($linkset['linkset'][0]['status'][0]['href']), 'API catalog links to public API status');

$openapi = HC_Agent_Discovery::openapi_document();
hc_agent_ready_check(($openapi['openapi'] ?? '') === '3.1.0', 'OpenAPI discovery document is version 3.1.0');
hc_agent_ready_check(isset($openapi['paths']['/articles'], $openapi['paths']['/articles/{slug}'], $openapi['paths']['/categories'], $openapi['paths']['/status']), 'OpenAPI covers the four public read-only API routes');
hc_agent_ready_check(!isset($openapi['paths']['/tickets'], $openapi['paths']['/conversations'], $openapi['paths']['/agents']), 'OpenAPI does not advertise private support APIs or account operations');
hc_agent_ready_check(!isset($openapi['paths']['/payments']), 'OpenAPI does not advertise payment operations that do not exist');

$ard = HC_Agent_Discovery::ard_manifest();
hc_agent_ready_check(($ard['specVersion'] ?? '') === '0.9', 'AI Catalog reports current v0.9 release-candidate spec');
hc_agent_ready_check(!isset($ard['host']['identifier']), 'AI Catalog does not claim an unverified DID or cryptographic host identity');
hc_agent_ready_check(count($ard['entries'] ?? array()) >= 3, 'AI Catalog publishes MCP, public API and skills entries');
foreach ($ard['entries'] as $entry) {
    hc_agent_ready_check(isset($entry['identifier'], $entry['displayName'], $entry['type']), 'AI Catalog entry has identifier, displayName and type');
    hc_agent_ready_check((isset($entry['url']) xor isset($entry['data'])), 'AI Catalog entry has exactly one of url or data');
    hc_agent_ready_check(count($entry['representativeQueries'] ?? array()) >= 2 && count($entry['representativeQueries'] ?? array()) <= 5, 'AI Catalog entry has 2–5 representative queries');
}
hc_agent_ready_check(($ard['entries'][0]['type'] ?? '') === 'application/mcp-server-card+json', 'MCP entry uses the SEP-2127 media type');
hc_agent_ready_check(($ard['entries'][1]['type'] ?? '') === 'application/linkset+json', 'API catalog entry identifies the RFC 9727 Linkset media type');
hc_agent_ready_check(($ard['entries'][2]['type'] ?? '') === 'application/agent-skills+json', 'Agent Skills index uses the AI Catalog known JSON media type');

$card = HC_Agent_Discovery::mcp_server_card();
$server_info = array(
    'name' => $card['name'] ?? '',
    'version' => $card['version'] ?? '',
);
hc_agent_ready_check(($card['$schema'] ?? '') === 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json', 'Server Card uses the final SEP-2127 v1 schema URI');
hc_agent_ready_check(preg_match('~^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$~', (string)($card['name'] ?? '')) === 1, 'Server Card name follows reverse-DNS namespace/name format');
hc_agent_ready_check(isset($card['version'], $card['description'], $card['remotes'][0]['type'], $card['remotes'][0]['url']), 'Server Card includes identity and HTTP remote transport fields');
hc_agent_ready_check(strlen((string)$card['description']) <= 100, 'Server Card description is within schema maximum length');
hc_agent_ready_check(($card['remotes'][0]['type'] ?? '') === 'streamable-http', 'Server Card advertises Streamable HTTP transport');
hc_agent_ready_check(($card['remotes'][0]['url'] ?? '') === home_url('/mcp'), 'Server Card remote points to actual MCP endpoint');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $card['remotes'][0]['supportedProtocolVersions'] ?? array(), true), 'Server Card includes the protocol revision served at runtime');
hc_agent_ready_check(($card['name'] ?? '') === $server_info['name'], 'Server Card and runtime serverInfo identity are consistent');

$skills = HC_Agent_Discovery::agent_skills_index();
$skill_path = HC_PATH . HC_Agent_Discovery::SKILL_FILE;
$skill_bytes = file_get_contents($skill_path);
hc_agent_ready_check(($skills['$schema'] ?? '') === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'Agent Skills index declares v0.2.0 schema');
hc_agent_ready_check(count($skills['skills'] ?? array()) === 1, 'Agent Skills index publishes the documented public knowledge skill');
$skill = $skills['skills'][0];
hc_agent_ready_check(($skill['name'] ?? '') === 'helpcenter-public-knowledge', 'Agent Skills skill name follows lowercase hyphenated naming rules');
hc_agent_ready_check(($skill['type'] ?? '') === 'skill-md', 'Single-file skill is declared with skill-md type');
hc_agent_ready_check(($skill['digest'] ?? '') === 'sha256:' . hash('sha256', $skill_bytes), 'Agent Skills digest matches exact SKILL.md bytes');
hc_agent_ready_check(($skill['url'] ?? '') === home_url('/.well-known/agent-skills/helpcenter-public-knowledge/SKILL.md'), 'Agent Skills index URL resolves to the registered discovery route');

$modern_meta = array(
    'io.modelcontextprotocol/protocolVersion' => HC_Agent_Discovery::MCP_VERSION,
    'io.modelcontextprotocol/clientCapabilities' => array(),
);
$modern_request = array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'server/discover', 'params' => array('_meta' => $modern_meta));
$discover = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, HC_Agent_Discovery::MCP_VERSION);
$discover_result = $discover['body']['result'] ?? array();
hc_agent_ready_check(($discover['http_status'] ?? 0) === 200, 'modern server/discover accepts a valid current request');
hc_agent_ready_check(($discover_result['resultType'] ?? '') === 'complete', 'modern server/discover returns complete resultType');
hc_agent_ready_check(in_array(HC_Agent_Discovery::MCP_VERSION, $discover_result['supportedVersions'] ?? array(), true), 'modern server/discover lists the current protocol version');
hc_agent_ready_check(($discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === ($card['name'] ?? ''), 'modern serverInfo is returned inside result _meta and matches Server Card');

$bad_header = HC_Agent_Discovery::mcp_dispatch_payload($modern_request, '2025-11-25');
hc_agent_ready_check(($bad_header['http_status'] ?? 0) === 400 && ($bad_header['body']['error']['code'] ?? 0) === -32020, 'modern protocol/header mismatch returns HTTP 400 and -32020');

$missing_caps = $modern_request;
unset($missing_caps['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
$bad_caps = HC_Agent_Discovery::mcp_dispatch_payload($missing_caps, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_caps['body']['error']['code'] ?? 0) === -32602, 'modern requests reject missing clientCapabilities');

$bad_client_info = $modern_request;
$bad_client_info['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array('name' => 'test-client');
$bad_info = HC_Agent_Discovery::mcp_dispatch_payload($bad_client_info, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($bad_info['body']['error']['code'] ?? 0) === -32602, 'modern requests reject malformed optional clientInfo');

$tools_request = array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => array('_meta' => $modern_meta));
$tools_response = HC_Agent_Discovery::mcp_dispatch_payload($tools_request, HC_Agent_Discovery::MCP_VERSION);
$tools = $tools_response['body']['result']['tools'] ?? array();
hc_agent_ready_check(($tools_response['body']['result']['resultType'] ?? '') === 'complete', 'modern tools/list returns complete resultType');
hc_agent_ready_check(count($tools) === 2, 'MCP exposes only two bounded public knowledge tools');
$tool_names = array_column($tools, 'name');
hc_agent_ready_check(in_array('search_help_articles', $tool_names, true) && in_array('get_help_article', $tool_names, true), 'MCP tools are article search and public article retrieval');
hc_agent_ready_check(!in_array('create_ticket', $tool_names, true) && !in_array('read_ticket', $tool_names, true), 'MCP does not expose ticket creation or ticket reading');

$unknown_tool = array('jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array(
    'name' => 'delete_ticket',
    'arguments' => array(),
    '_meta' => $modern_meta,
));
$unknown_tool_response = HC_Agent_Discovery::mcp_dispatch_payload($unknown_tool, HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(!empty($unknown_tool_response['body']['result']['isError']), 'unknown or private MCP tools fail safely');

$legacy_initialize = array('jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => array('protocolVersion' => '2025-11-25'));
$legacy_response = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-11-25');
hc_agent_ready_check(($legacy_response['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'legacy MCP initialize remains backward-compatible');

$legacy_mismatch = HC_Agent_Discovery::mcp_dispatch_payload($legacy_initialize, '2025-06-18');
hc_agent_ready_check(($legacy_mismatch['body']['error']['code'] ?? 0) === -32020, 'legacy initialize rejects a protocol header that differs from its request');

$notification = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized'), '2025-11-25');
hc_agent_ready_check(($notification['http_status'] ?? 0) === 202, 'legacy notifications/initialized is acknowledged without a JSON-RPC response body');

$modern_initialize = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => array()), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($modern_initialize['body']['error']['code'] ?? 0) === -32601, 'modern MCP does not accept the removed initialize handshake');

$unknown_method = HC_Agent_Discovery::mcp_dispatch_payload(array('jsonrpc' => '2.0', 'id' => 6, 'method' => 'nonexistent', 'params' => array('_meta' => $modern_meta)), HC_Agent_Discovery::MCP_VERSION);
hc_agent_ready_check(($unknown_method['http_status'] ?? 0) === 404 && ($unknown_method['body']['error']['code'] ?? 0) === -32601, 'unknown MCP methods return method-not-found');

echo "All v0.1.76 agent discovery regression checks passed.\n";
