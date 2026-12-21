<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

function home_url(string $path = '/'): string {
    return 'https://support.example.test/' . ltrim($path, '/');
}
function wp_parse_url(string $url, int $component = -1) {
    return parse_url($url, $component);
}
function esc_url_raw(string $url): string {
    return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
}
function wp_http_validate_url(string $url): bool {
    $parts = parse_url($url);
    return is_array($parts)
        && in_array(strtolower((string) ($parts['scheme'] ?? '')), array('http', 'https'), true)
        && !empty($parts['host'])
        && filter_var((string) $parts['host'], FILTER_VALIDATE_IP) !== false
            ? true
            : (is_array($parts)
                && in_array(strtolower((string) ($parts['scheme'] ?? '')), array('http', 'https'), true)
                && !empty($parts['host'])
                && preg_match('/^[a-z0-9.-]+$/i', (string) $parts['host']) === 1);
}
function untrailingslashit(string $value): string {
    return rtrim($value, '/');
}

require __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ai-platform.php';
require __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ai.php';

$allowed = 'https://support.example.test/helpcenter/article/shipping-policy/';
$checks = array(
    'same-site canonical article URL' => array($allowed, true),
    'same-site article URL without trailing slash' => array('https://support.example.test/helpcenter/article/shipping-policy', true),
    'external host' => array('https://evil.example/helpcenter/article/shipping-policy/', false),
    'scheme downgrade' => array('http://support.example.test/helpcenter/article/shipping-policy/', false),
    'wrong local route' => array('https://support.example.test/wp-admin/', false),
    'article prefix lookalike' => array('https://support.example.test/helpcenter/article-evil/item/', false),
    'empty article slug' => array('https://support.example.test/helpcenter/article/', false),
    'wrong port' => array('https://support.example.test:8443/helpcenter/article/shipping-policy/', false),
    'non-http scheme' => array('javascript://support.example.test/helpcenter/article/shipping-policy/', false),
    'malformed URL' => array('not-a-url', false),
);
foreach ($checks as $label => [$url, $expected]) {
    $actual = HC_AI_Platform::is_public_article_source_url($url);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: {$label}; expected " . ($expected ? 'true' : 'false') . ", got " . ($actual ? 'true' : 'false') . "\n");
        exit(1);
    }
}
$filter = new ReflectionMethod('HC_AI', 'filter_answer_citations');
$filter->setAccessible(true);
$answer = 'Read [shipping policy](' . $allowed . ') and [an outside page](https://evil.example/phishing). '
    . 'Do not open https://attacker.example/collect. The valid source is ' . $allowed . '.';
$clean = $filter->invoke(null, $answer, array(array('title' => 'Shipping policy', 'url' => $allowed)));
if (strpos($clean, '[shipping policy](' . $allowed . ')') === false
    || strpos($clean, 'an outside page') === false
    || strpos($clean, 'https://evil.example/') !== false
    || strpos($clean, 'https://attacker.example/') !== false) {
    fwrite(STDERR, "FAIL: answer citation allow-list did not preserve only the verified source URL.\n");
    fwrite(STDERR, $clean . "\n");
    exit(1);
}
echo "PASS: source URLs must be same-origin HelpCenter article routes.\n";
echo "PASS: answer Markdown and bare URLs are restricted to the exact verified source list.\n";
