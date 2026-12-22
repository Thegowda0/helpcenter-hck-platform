<?php
/**
 * Pure regression tests for the privacy-screened RAG review queue.
 * Run from repository root: php tests/test-v0237-rag-verified-review-queue.php
 */
define('ABSPATH', __DIR__ . '/../');
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($value) {
        return trim(strip_tags((string) $value));
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr($value, $start, $length = null) {
        return $length === null ? substr((string) $value, $start) : substr((string) $value, $start, $length);
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen($value) {
        return strlen((string) $value);
    }
}
require_once __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php';

$check = function($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$cases = array(
    array(
        'raw' => 'Please email me at customer@example.com or call +91 9876543210 about my order ORD-123456.',
        'contains' => array('customer@example.com', '9876543210', 'ORD-123456')
    ),
    array(
        'raw' => 'My name is Alice Example. My address is 12 MG Road. Ticket #TK-98765 is still open.',
        'contains' => array('Alice Example', '12 MG Road', 'TK-98765')
    ),
    array(
        'raw' => 'The payment card is 4111 1111 1111 1111 and password is supersecret123.',
        'contains' => array('4111 1111 1111 1111', 'supersecret123')
    ),
    array(
        'raw' => 'Use this bearer token: Bearer abcdefghijklmnop123456 and API key: sk-live12345678901234567890.',
        'contains' => array('abcdefghijklmnop123456', 'sk-live12345678901234567890')
    ),
    array(
        'raw' => 'The private portal is https://example.com/account?token=secret.',
        'contains' => array('https://example.com/account?token=secret')
    )
);

foreach ($cases as $index => $case) {
    $clean = HC_RAG_Enhancements::redact_review_question($case['raw']);
    $check($clean['redacted'] === true, 'sensitive identifiers are detected and redacted in case ' . ($index + 1));
    $check(strpos($clean['question'], '[REDACTED]') !== false, 'review-safe placeholder is retained in case ' . ($index + 1));
    foreach ($case['contains'] as $secret) {
        $check(stripos($clean['question'], $secret) === false, 'sensitive value is absent from sanitized case ' . ($index + 1));
    }
    if ($index === 2) {
        $check(stripos($clean['question'], 'payment card') !== false, 'ordinary payment-card wording is retained while the card number is redacted');
    }
    $second = HC_RAG_Enhancements::redact_review_question($clean['question']);
    $check($second['redacted'] === false && $second['question'] === $clean['question'], 'redaction is stable and idempotent in case ' . ($index + 1));
}

$ordinary = HC_RAG_Enhancements::redact_review_question('How can I reset the password for my account?');
$check($ordinary['redacted'] === false, 'ordinary HelpCenter questions are not unnecessarily redacted');
$plain = HC_RAG_Enhancements::redact_review_question('This is how you reset the password and clear your browser cache.');
$check($plain['redacted'] === false, 'ordinary explanatory phrasing is not mistaken for a customer name');

$bounded = HC_RAG_Enhancements::redact_review_question(str_repeat('How do I reset this setting? ', 30));
$check(mb_strlen($bounded['question']) <= 500, 'review question output is capped at 500 characters');

echo "All v0.2.37 verified RAG review queue redaction regressions passed.\n";
