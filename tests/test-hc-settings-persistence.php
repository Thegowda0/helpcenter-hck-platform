<?php
/**
 * Regression checks for HelpCenter settings persistence reporting.
 * Run from the repository root with: php tests/test-hc-settings-persistence.php
 */
$source_path = __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ajax.php';
$source = file_get_contents($source_path);
if ($source === false) {
    fwrite(STDERR, "FAIL: could not read HelpCenter AJAX source.\n");
    exit(1);
}
$start = strpos($source, 'public static function save_settings()');
$end = strpos($source, '// ADMIN: DELETE SEARCH LOG ROW', $start);
if ($start === false || $end === false) {
    fwrite(STDERR, "FAIL: could not locate HelpCenter save_settings handler.\n");
    exit(1);
}
$handler = substr($source, $start, $end - $start);
$check = function($ok, $label) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
};
$tableGuard = strpos($handler, "SHOW TABLES LIKE %s");
$checkboxReset = strpos($handler, 'HC_Core::update_setting($checkbox_key, \'0\')');
$mainWrite = strpos($handler, 'HC_Core::update_setting($key, $value)');
$errorBlock = strpos($handler, 'if (!empty($settings_write_errors))');
$errorResponse = $errorBlock === false ? false : strpos($handler, 'wp_send_json_error', $errorBlock);
$successResponse = strpos($handler, 'wp_send_json_success');
$check(
    $errorBlock !== false
    && $errorResponse !== false
    && $successResponse !== false
    && $errorResponse < $successResponse
    && strpos($handler, 'Some HelpCenter settings could not be saved and verified:') !== false
    && strpos($handler, 'Settings saved and verified.') !== false,
    'failed persistence verification returns an actionable error before the success response'
);
echo "All HelpCenter settings persistence regression checks passed.\n";
