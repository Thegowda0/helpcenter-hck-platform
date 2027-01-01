<?php
/**
 * Regression test for Cloudflare AJAX and Worker health diagnostics.
 */
$settings_file = __DIR__ . '/../helpcenter-hck-platform/hck-ticket/admin/operations/config-cloudflare.php';
$cloudflare_file = __DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-cloudflare.php';
$setup_file = __DIR__ . '/../helpcenter-hck-platform/hck-ticket/hck-cloudflare-setup.php';

$settings = file_get_contents($settings_file);
$cloudflare = file_get_contents($cloudflare_file);
$setup = file_get_contents($setup_file);
if ($settings === false || $cloudflare === false || $setup === false) {
    fwrite(STDERR, "Could not read Cloudflare diagnostic source files.\n");
    exit(1);
}

$script_start = strpos($settings, '<script id="hck-cloudflare-infrastructure-ui">');
$script_end = $script_start === false ? false : strpos($settings, '</script>', $script_start);
if ($script_start === false || $script_end === false) {
    fwrite(STDERR, "Cloudflare infrastructure UI script was not found.\n");
    exit(1);
}
$script = substr($settings, $script_start, $script_end - $script_start);

$checks = array(
    'reads the response body before parsing JSON' => strpos($script, 'response.text()') !== false,
    'checks HTTP success status' => strpos($script, 'response.ok') !== false,
    'identifies the failing AJAX action' => strpos($script, 'WordPress AJAX action "') !== false,
    'recognizes WordPress invalid nonce responses before attempting recovery' => strpos($script, "body==='-1'") !== false,
    'recognizes a rejected nonce and requests a replacement nonce' => strpos($script, "refreshNonce().then") !== false && strpos($script, "'hck_cf_refresh_nonce'") !== false,
    'updates the shared page nonce after refresh' => strpos($script, 'window.hckData.nonce=nonce') !== false,
    'retries the original request only once and reports a second rejection' => strpos($script, 'after a fresh nonce was issued') !== false,
    'sends AJAX requests with same-origin credentials and no-store caching' => strpos($script, "credentials:'same-origin',cache:'no-store'") !== false,
    'distinguishes a missing AJAX handler' => strpos($script, 'did not find the AJAX handler') !== false,
    'renders the live D1 record count in its own persistent display' => strpos($settings, 'id="hckCfLiveRecordCount"') !== false && strpos($script, "$('hckCfLiveRecordCount')") !== false,
    'keeps verification results in a separate parity display' => strpos($settings, 'id="hckCfLiveParity"') !== false && strpos($script, "if($('hckCfLiveParity'))$('hckCfLiveParity').textContent=out.join") !== false,
    'does not route live count refreshes through the parity result display' => strpos($script, "$('hckCfLiveParity')&&worker.total_records") === false,
    'reports non-JSON PHP/server responses without echoing raw response bodies' => strpos($script, 'returned a non-JSON response') !== false && strpos($script, 'response.text()') !== false,
    'does not retain the generic Cloudflare request error' => strpos($script, 'Cloudflare request failed.') === false,
    'registers a logged-in nonce-refresh AJAX action' => strpos($cloudflare, "add_action('wp_ajax_hck_cf_refresh_nonce'") !== false && strpos($cloudflare, "wp_ajax_nopriv_hck_cf_refresh_nonce") === false,
    'nonce refresh requires administrator capability' => strpos($cloudflare, 'You are not allowed to refresh this security nonce.') !== false,
    'nonce refresh disables caching and returns the expected nonce' => strpos($cloudflare, "wp_create_nonce('hck_nonce')") !== false && strpos($cloudflare, 'nocache_headers();') !== false,
    'health check identifies Worker HTTP failures' => strpos($cloudflare, 'health endpoint returned HTTP ') !== false,
    'health check identifies the exact missing Cloudflare binding' => strpos($cloudflare, 'these bindings failed verification:') !== false,
    'health AJAX response includes a safe error code' => strpos($cloudflare, "'code' => sanitize_key(") !== false,
    'provision AJAX response includes a safe error code' => strpos($setup, "'code' => sanitize_key(") !== false,
);

$failed = false;
foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failed = true;
    }
}
if ($failed) exit(1);

echo "Cloudflare AJAX diagnostics distinguish nonce, missing-handler, HTTP, PHP/server and Worker binding failures.\n";
