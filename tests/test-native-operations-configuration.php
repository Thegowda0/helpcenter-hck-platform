<?php
/**
 * Regression checks that configuration editors live inside Support Operations
 * rather than being linked/embedded from their former Settings pages.
 *
 * Run from the repository root with:
 * php tests/test-native-operations-configuration.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$files = array(
    'operations' => $root . 'helpcenter/admin/operations-console.php',
    'section_hub' => $root . 'helpcenter/admin/section-hub.php',
    'admin_js' => $root . 'helpcenter/assets/js/admin.js',
    'ai_module' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
    'ably_module' => $root . 'helpcenter/admin/operations/config-ably.php',
    'push_module' => $root . 'helpcenter/admin/web-push.php',
    'helpcenter_wrapper' => $root . 'helpcenter/admin/wrapper.php',
    'hck_wrapper' => $root . 'hck-ticket/admin/wrapper.php',
    'human_support' => $root . 'helpcenter/admin/human-support.php',
    'hck_settings' => $root . 'hck-ticket/admin/settings.php',
    'hc_ajax' => $root . 'helpcenter/class-hc-ajax.php',
    'r2_module' => $root . 'hck-ticket/admin/operations/config-r2-storage.php',
    'cloudflare_module' => $root . 'hck-ticket/admin/operations/config-cloudflare.php',
    'r2_handlers' => $root . 'hck-ticket/hck-r2-storage.php',
    'cloudflare_handlers' => $root . 'hck-ticket/hck-cloudflare-setup.php',
    'plugin' => $root . 'helpcenter-hck-platform.php',
);
$src = array();
foreach ($files as $key => $file) {
    $src[$key] = file_get_contents($file);
    if ($src[$key] === false) {
        fwrite(STDERR, "FAIL: Could not read {$key} source.\n");
        exit(1);
    }
}
function hc_native_ops_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$ops = $src['operations'];
hc_native_ops_check(
    strpos($ops, 'data-ops-tab="configuration"') !== false
    && strpos($ops, 'data-config-editor="r2"') !== false
    && strpos($ops, 'data-config-editor="cloudflare"') !== false
    && strpos($ops, 'data-config-editor="ai"') !== false
    && strpos($ops, 'data-config-editor="ably"') !== false
    && strpos($ops, 'data-config-editor="push"') !== false,
    'Support Operations exposes native tabs for all five platform configuration modules'
);
hc_native_ops_check(
    strpos($ops, "include HCK_ADMIN . 'operations/config-r2-storage.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/config-cloudflare.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/config-ably.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/web-push.php'") !== false,
    'Operations renders the actual editor partials in its own native page'
);
hc_native_ops_check(
    strpos($ops, '<iframe') === false
    && strpos($ops, 'hcops-config-frame') === false
    && strpos($ops, 'data-config-url=') === false
    && strpos($ops, 'config_editor_urls') === false
    && strpos($ops, 'Open separately') === false,
    'the configuration workspace contains no editor iframe or shortcut to another settings page'
);
hc_native_ops_check(
    strpos($ops, 'configuration-(r2|cloudflare|ai|ably|push)') !== false
    && strpos($ops, 'chooseConfigEditor') !== false
    && strpos($ops, 'panel.hidden=!active') !== false,
    'module selection keeps the user inside Support Operations and supports direct module anchors'
);
hc_native_ops_check(
    strpos($ops, 'HC_Web_Push::print_client_bootstrap(false)') !== false,
    'the native push module bootstraps the shared browser enrollment client in the Operations shell'
);

hc_native_ops_check(
    strpos($src['r2_module'], 'hck_r2_save') !== false
    && strpos($src['r2_module'], 'hck_r2_set_mode') !== false
    && strpos($src['r2_module'], 'hckR2Test') !== false
    && strpos($src['cloudflare_module'], 'hck_cf_save_cloudflare_account') !== false
    && strpos($src['cloudflare_module'], 'hckCfProvision') !== false
    && strpos($src['cloudflare_module'], 'hckCfLiveVerify') !== false,
    'R2 and Cloudflare modules keep their original protected credential, verification and provisioning controls'
);
hc_native_ops_check(
    strpos($src['ai_module'], 'hc_settings_scope') !== false
    && strpos($src['ai_module'], 'hc_ai_pinecone_key') !== false
    && strpos($src['ai_module'], 'hc_ai_openai_key') !== false
    && strpos($src['ai_module'], 'hc_ai_gemini_key') !== false
    && strpos($src['ai_module'], 'hc_ai_deepseek_key') !== false
    && strpos($src['ai_module'], 'hc_ai_daily_token_limit') !== false
    && strpos($src['ai_module'], 'hc_ai_monthly_token_limit') !== false,
    'AI module retains provider credentials, Pinecone, model settings and usage limits'
);
hc_native_ops_check(
    strpos($src['ably_module'], 'hc_settings_scope" value="operations_ably"') !== false
    && strpos($src['ably_module'], 'hc_realtime_ably_key') !== false
    && strpos($src['ably_module'], 'HC_Realtime::is_configured()') !== false
    && strpos($src['ably_module'], 'hcRealtimeTest') !== false,
    'Ably module retains encrypted API-key save status and server-side connection testing'
);
hc_native_ops_check(
    strpos($src['push_module'], 'Delivery queue health') !== false
    && strpos($src['push_module'], 'hc-webpush-retry-failed') !== false
    && strpos($ops, "include HC_PATH . 'admin/web-push.php'") !== false,
    'Web Push enrollment, delivery health and failed-notification recovery are rendered inside Operations'
);
hc_native_ops_check(
    strpos($ops, "home_url('/helpcenter/admin/web-push/')") === false
    && strpos($src['helpcenter_wrapper'], "'admin-web-push'      => 'web-push.php'") === false
    && strpos($src['helpcenter_wrapper'], "'pages'=>array('admin-settings','admin-web-push')") === false,
    'Web Push is no longer linked from or listed under the old Admin Settings workspace'
);
hc_native_ops_check(
    strpos($src['section_hub'], "'ai-platform'=>array(") === false
    && strpos($src['section_hub'], "url'=>\$u('web-push/')") === false
    && strpos($src['section_hub'], 'Notifications & Web Push') === false,
    'the former HelpCenter AI Platform and Web Push settings cards are removed from the old section hub'
);

hc_native_ops_check(
    strpos($src['hck_settings'], "hck_settings_section === 'r2-storage'") === false
    && strpos($src['hck_settings'], "hck_settings_section === 'cloudflare'") === false
    && strpos($src['human_support'], 'id="support-realtime"') === false
    && strpos($src['human_support'], 'hcRealtimeAblyKey') === false,
    'old HCK Settings and Human Support pages no longer contain the relocated editors'
);
hc_native_ops_check(
    !is_file($root . 'helpcenter/admin/ai-platform.php')
    && strpos($src['helpcenter_wrapper'], "'id'=>'ai-platform'") === false
    && strpos($src['helpcenter_wrapper'], "'admin-ai-platform'   => 'ai-platform.php'") === false,
    'standalone AI Platform source page and Admin navigation entry are removed'
);
hc_native_ops_check(
    strpos($src['hc_ajax'], "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($src['hc_ajax'], "'operations_ably' => array(),") !== false
    && strpos($src['hc_ajax'], 'HC_Realtime::save_api_key($value)') !== false
    && strpos($src['ably_module'], 'hc_settings_scope" value="operations_ably"') !== false,
    'the Ably credential can only be saved from its isolated Operations scope and continues using the encrypted save handler'
);
hc_native_ops_check(
    strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/#configuration-ai'))") !== false
    && strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/#configuration-push'))") !== false
    && strpos($src['hck_wrapper'], "'r2-storage','cloudflare'") !== false
    && strpos($src['hck_wrapper'], "home_url('/support-operations/#configuration-' . \$target)") !== false,
    'legacy AI, Web Push, R2 and Cloudflare URLs redirect to the matching Operations module'
);
hc_native_ops_check(
    strpos($src['hc_ajax'], "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($src['hc_ajax'], "'operations_ably' => array(),") !== false
    && strpos($src['hc_ajax'], 'HC_Realtime::save_api_key($value)') !== false,
    'Ably uses a scoped allowlist and retains the existing encryption handler without unrelated checkbox resets'
);
hc_native_ops_check(
    strpos($src['r2_handlers'], "home_url('/support-operations/')") !== false
    && strpos($src['cloudflare_handlers'], "home_url('/support-operations/')") !== false,
    'R2 and Cloudflare form submissions return to their Operations module after saving'
);
hc_native_ops_check(
    strpos($src['plugin'], '* Version: 0.1.36') !== false
    && strpos($src['plugin'], "define('HC_PLATFORM_VERSION', '0.1.36')") !== false,
    'plugin header and runtime updater version are aligned at v0.1.36'
);

hc_native_ops_check(
    strpos($src['ai_module'], 'id="hcOpsAiSettingsForm"') !== false
    && strpos($src['admin_js'], 'form#hcSettingsForm,form#hcOpsAiSettingsForm') !== false
    && strpos($src['admin_js'], "form.querySelector('#hcSettingsSaveBtn, #hcOpsAiSettingsSaveBtn')") !== false,
    'the moved AI form has a unique identity and the shared settings saver binds Human Support and AI forms independently'
);
$support_start = strpos($src['hc_ajax'], '$support_settings_keys = array(');
$support_end = $support_start !== false ? strpos($src['hc_ajax'], '$ai_platform_keys = array_values(array_diff', $support_start) : false;
$support_scope = ($support_start !== false && $support_end !== false)
    ? substr($src['hc_ajax'], $support_start, $support_end - $support_start)
    : '';
hc_native_ops_check(
    $support_scope !== '' && strpos($support_scope, 'hc_realtime_ably_key') === false,
    'Ably no longer belongs to the old Human Support settings allowlist'
);
echo "All native Support Operations configuration relocation checks passed.\n";
