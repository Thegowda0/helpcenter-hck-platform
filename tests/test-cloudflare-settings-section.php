<?php
/**
 * Regression checks for moving R2 and Cloudflare infrastructure editors into
 * Support Operations > Configuration (not an iframe/shortcut).
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$settings = file_get_contents($root . 'hck-ticket/admin/settings.php');
$r2_module = file_get_contents($root . 'hck-ticket/admin/operations/config-r2-storage.php');
$cloudflare_module = file_get_contents($root . 'hck-ticket/admin/operations/config-cloudflare.php');
$operations = file_get_contents($root . 'helpcenter/admin/operations-console.php');
$r2_handlers = file_get_contents($root . 'hck-ticket/hck-r2-storage.php');
$cloudflare_handlers = file_get_contents($root . 'hck-ticket/hck-cloudflare-setup.php');
if (in_array(false, array($settings,$r2_module,$cloudflare_module,$operations,$r2_handlers,$cloudflare_handlers), true)) {
    fwrite(STDERR, "Could not read the relocated R2/Cloudflare source files.\n");
    exit(1);
}
function hc_cf_move_check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}
hc_cf_move_check(
    strpos($settings, "hck_settings_section === 'r2-storage'") === false
    && strpos($settings, "hck_settings_section === 'cloudflare'") === false
    && strpos($settings, "'r2-storage'=>'R2 File Storage'") === false
    && strpos($settings, "'cloudflare'=>'Cloudflare Infrastructure'") === false,
    'R2 and Cloudflare editors have been removed from the original HCK Settings page'
);
hc_cf_move_check(
    strpos($r2_module, "hck_settings_section === 'r2-storage'") !== false
    && strpos($r2_module, 'value="hck_r2_save"') !== false
    && strpos($r2_module, 'id="hckR2Test"') !== false
    && strpos($r2_module, 'hck_r2_set_mode') !== false
    && strpos($r2_module, 'hck_r2_migrate_event') !== false,
    'native R2 module retains credentials, connection test, storage destination and migration controls'
);
hc_cf_move_check(
    strpos($cloudflare_module, "hck_settings_section === 'cloudflare'") !== false
    && strpos($cloudflare_module, 'value="hck_cf_save_cloudflare_account"') !== false
    && strpos($cloudflare_module, 'name="account_id"') !== false
    && strpos($cloudflare_module, 'name="cloudflare_token"') !== false
    && strpos($cloudflare_module, 'id="hckCfProvision"') !== false
    && strpos($cloudflare_module, 'id="hckCfLiveVerify"') !== false,
    'native Cloudflare module retains account credentials, resource setup, provisioning and live verification controls'
);
hc_cf_move_check(
    strpos($operations, "include HCK_ADMIN . 'operations/config-r2-storage.php'") !== false
    && strpos($operations, "include HCK_ADMIN . 'operations/config-cloudflare.php'") !== false
    && strpos($operations, 'data-config-panel="r2"') !== false
    && strpos($operations, 'data-config-panel="cloudflare"') !== false
    && strpos($operations, 'id="hcops-config-frame"') === false
    && strpos($operations, 'data-config-url=') === false,
    'Support Operations renders both editors directly in native configuration panels without iframe or old-page links'
);
hc_cf_move_check(
    strpos($r2_handlers, "add_action('admin_post_hck_r2_save'") !== false
    && strpos($r2_handlers, "add_action('admin_post_hck_r2_set_mode'") !== false
    && strpos($cloudflare_handlers, "add_action('admin_post_hck_cf_save_cloudflare_account'") !== false,
    'existing R2 and Cloudflare authenticated save handlers and option stores remain authoritative'
);
hc_cf_move_check(
    strpos($r2_handlers, "home_url('/support-operations/configuration/r2/')") !== false
    && strpos($cloudflare_handlers, "home_url('/support-operations/configuration/cloudflare/')") !== false,
    'R2 and Cloudflare saves return into Support Operations instead of the retired Settings routes'
);
echo "Native R2 and Cloudflare relocation regression checks passed.\n";
