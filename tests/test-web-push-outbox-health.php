<?php
/**
 * Regression checks for Web Push delivery queue visibility and recovery.
 * Run from the repository root with: php tests/test-web-push-outbox-health.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$push_file = $root . 'helpcenter/class-hc-web-push.php';
$admin_file = $root . 'helpcenter/admin/web-push.php';
$push = file_get_contents($push_file);
$admin = file_get_contents($admin_file);
if ($push === false || $admin === false) {
    fwrite(STDERR, "FAIL: Could not read Web Push source files.\n");
    exit(1);
}
function hc_push_health_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
function hc_push_health_method($source, $start, $end) {
    $a = strpos($source, $start);
    if ($a === false) return '';
    $b = strpos($source, $end, $a + strlen($start));
    return $b === false ? substr($source, $a) : substr($source, $a, $b - $a);
}

hc_push_health_check(
    strpos($push, "const VERSION = '1.8.1'") !== false
    && strpos($push, 'last_attempt_at datetime NULL') !== false
    && strpos($push, 'last_successful_at datetime NULL') !== false
    && strpos($push, "last_error_code varchar(80) NOT NULL DEFAULT ''") !== false
    && strpos($push, 'last_expired int(10) unsigned') !== false,
    'outbox schema version adds delivery timestamps, a safe error code and endpoint outcome counters'
);

$record = hc_push_health_method($push, 'private static function record_delivery($data)', ' /** Persist notification intent');
hc_push_health_check(
    strpos($record, 'self::$last_delivery_data = $data') !== false
    && strpos($record, "update_option('hc_web_push_delivery_history'") !== false,
    'last delivery snapshot remains available to the outbox worker and existing history remains intact'
);

$flush = hc_push_health_method($push, 'public static function flush_outbox()', 'public static function cleanup_outbox()');
hc_push_health_check(
    strpos($flush, 'self::$last_delivery_data = array()') !== false
    && strpos($flush, 'last_attempt_at') !== false
    && strpos($flush, 'last_error_code') !== false
    && strpos($flush, 'last_successful_at') !== false,
    'worker resets per-item delivery state and persists last attempt, last error and last accepted attempt'
);
hc_push_health_check(
    strpos($flush, 'claim_token') !== false
    && strpos($flush, "WHERE id=%d AND status='pending'") !== false
    && strpos($flush, 'failed_endpoint_hashes') !== false
    && strpos($flush, "'status' => 'failed'") !== false,
    'claim fencing and partial-failure endpoint targeting are retained through normal retries'
);
hc_push_health_check(
    strpos($flush, "'last_attempted' => max(0, (int) (\$delivery_stats['attempted']") !== false
    && strpos($flush, "'last_expired' => max(0, (int) (\$delivery_stats['expired']") !== false,
    'failed outbox attempts store delivery counters without storing endpoint URLs or notification bodies'
);

$diagnostics = hc_push_health_method($push, 'public static function outbox_diagnostics()', 'public static function retry_failed_ajax()');
hc_push_health_check(
    $diagnostics !== ''
    && strpos($diagnostics, "status='pending'") !== false
    && strpos($diagnostics, "status='failed'") !== false
    && strpos($diagnostics, "status='sent'") !== false
    && strpos($diagnostics, 'last_error_code') !== false
    && strpos($diagnostics, 'failed_items') !== false
    && strpos($diagnostics, 'payload') === false
    && strpos($diagnostics, 'endpoint_hash') === false
    && strpos($diagnostics, 'SELECT *') === false,
    'read-only outbox diagnostics aggregate health and return only safe failure metadata'
);

$retry = hc_push_health_method($push, 'public static function retry_failed_ajax()', ' /** Remove only terminal outbox rows');
hc_push_health_check(
    strpos($push, "add_action('wp_ajax_hc_web_push_retry_failed'") !== false
    && strpos($retry, "current_user_can('manage_options')") !== false
    && strpos($retry, "check_ajax_referer('hc_web_push_admin','nonce')") !== false
    && strpos($retry, "status='failed'") !== false
    && strpos($retry, 'LIMIT 50') !== false
    && strpos($retry, "'status' => 'pending'") !== false
    && strpos($retry, 'wp_schedule_single_event') !== false,
    'only an authenticated administrator can requeue at most 50 failed outbox records'
);
hc_push_health_check(
    strpos($retry, "'payload'") === false
    && strpos($retry, "'notification_key'") === false
    && strpos($retry, "'retry_endpoint_hashes'") === false,
    'manual retry preserves original notification identity and the failed-endpoint subset'
);

$send = hc_push_health_method($push, 'private static function send_now(', 'public static function print_client_bootstrap');
hc_push_health_check(
    strpos($send, '$expired=0') !== false
    && strpos($send, '$expired++') !== false
    && strpos($send, "'subscriptions_expired'") !== false
    && strpos($send, "'accepted_with_expired_subscriptions'") !== false
    && strpos($send, "'expired'=>\$expired") !== false,
    'expired browser endpoints are reported separately and removed instead of being labelled as accepted deliveries'
);

hc_push_health_check(
    strpos($admin, 'HC_Web_Push::outbox_diagnostics()') !== false
    && strpos($admin, 'Delivery queue health') !== false
    && strpos($admin, 'pending_count') !== false
    && strpos($admin, 'ready_count') !== false
    && strpos($admin, 'leased_count') !== false
    && strpos($admin, 'failed_count') !== false,
    'administrator page shows pending, ready, leased and failed delivery counts'
);
hc_push_health_check(
    strpos($admin, 'hc-webpush-retry-failed') !== false
    && strpos($admin, "action:'hc_web_push_retry_failed'") !== false
    && strpos($admin, 'up to 50 failed notifications') !== false,
    'administrator page provides a confirmed retry control for terminal failures'
);
hc_push_health_check(
    strpos($admin, "outbox_health['failed_items']") !== false
    && strpos($admin, 'last_error_code') !== false
    && strpos($admin, 'failed_item[\'id\']') !== false
    && strpos($admin, 'failed_item[\'expired\']') !== false
    && strpos($admin, 'failed_item[\'suppressed\']') !== false
    && strpos($admin, 'payload') === false
    && strpos($admin, 'endpoint_hash') === false
    && strpos($admin, 'public_key') === false
    && strpos($admin, 'auth_token') === false,
    'recent failed records show safe diagnostic metadata without exposing subscription credentials or notification payloads'
);

echo "All Web Push outbox health regression checks passed.\n";
