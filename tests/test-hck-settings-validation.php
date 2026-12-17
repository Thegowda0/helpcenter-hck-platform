<?php
/**
 * Regression checks for HCK automation cross-field validation.
 * Run from the repository root with: php tests/test-hck-settings-validation.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$source = file_get_contents($root . 'hck-ticket/hck-ajax.php');
if ($source === false) {
    fwrite(STDERR, "FAIL: could not read HCK AJAX source.\n");
    exit(1);
}
$start = strpos($source, 'function hck_ajax_save_settings()');
$end = strpos($source, '// ADMIN REPLY (wrapper', $start);
if ($start === false || $end === false) {
    fwrite(STDERR, "FAIL: could not locate HCK settings save handler.\n");
    exit(1);
}
$handler = substr($source, $start, $end - $start);
$validation = strpos($handler, '$automation_submitted =');
$writeLoop = strpos($handler, 'foreach ($allowed as $key)');
$check = function($ok, $label) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
};
$check($validation !== false && $writeLoop !== false && $validation < $writeLoop,
    'automation cross-field validation runs before the settings write loop');
$preWrite = substr($handler, $validation, $writeLoop - $validation);
$check(
    strpos($preWrite, "hck_get_setting('hck_auto_close_enabled', '1')") !== false
    && strpos($preWrite, "hck_get_setting('hck_auto_close_days', '7')") !== false
    && strpos($preWrite, "hck_get_setting('hck_reminder_days', '3')") !== false,
    'validation combines submitted values with the currently saved values for fields not submitted'
);
$check(
    strpos($preWrite, '$reminder_days >= $close_days') !== false
    && strpos($preWrite, 'No settings were changed.') !== false
    && strpos($preWrite, 'wp_send_json_error') !== false,
    'invalid reminder ordering rejects the request before any setting is written'
);
$check(
    strpos($handler, '$automation_submitted =', $writeLoop) === false
    && strpos($handler, 'The reminder should be sent before the auto-close day') === strpos($handler, 'The reminder should be sent before the auto-close day', $validation),
    'the old post-write warning path has been removed'
);
echo "All HCK settings validation regression checks passed.\n";
