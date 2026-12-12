<?php
/**
 * Regression checks for independent HelpCenter/HCK automatic-assignment policies.
 * Run from the repository root with: php tests/test-product-assignment-policy.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$paths = array(
    'live' => $root . 'helpcenter/class-hc-live-support.php',
    'hc_ajax' => $root . 'helpcenter/class-hc-ajax.php',
    'hc_settings' => $root . 'helpcenter/admin/human-support.php',
    'hck_integration' => $root . 'hck-ticket/hck-integration.php',
    'hck_ajax' => $root . 'hck-ticket/hck-ajax.php',
    'hck_settings' => $root . 'hck-ticket/admin/settings.php',
    'hck_admin_js' => $root . 'hck-ticket/assets/admin/admin.js',
    'ops' => $root . 'helpcenter/class-hc-operations-console.php',
    'ops_ui' => $root . 'helpcenter/admin/operations-console.php',
    'bootstrap' => $root . 'helpcenter-hck-platform.php',
);
$src = array();
foreach ($paths as $key => $path) {
    $src[$key] = file_get_contents($path);
    if ($src[$key] === false) {
        fwrite(STDERR, "FAIL: Could not read {$key} source.\n");
        exit(1);
    }
}
function assignment_policy_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$hc_support_allowlist_start = strpos($src['hc_ajax'], '$support_settings_keys = array(');
$hc_support_allowlist_end = $hc_support_allowlist_start === false ? false : strpos($src['hc_ajax'], ');', $hc_support_allowlist_start);
$hc_support_allowlist = ($hc_support_allowlist_start !== false && $hc_support_allowlist_end !== false)
    ? substr($src['hc_ajax'], $hc_support_allowlist_start, $hc_support_allowlist_end - $hc_support_allowlist_start)
    : '';
$hc_checkbox_start = strpos($src['hc_ajax'], '$checkbox_by_scope = array(');
$hc_checkbox_end = $hc_checkbox_start === false ? false : strpos($src['hc_ajax'], ');', $hc_checkbox_start);
$hc_checkbox_map = ($hc_checkbox_start !== false && $hc_checkbox_end !== false)
    ? substr($src['hc_ajax'], $hc_checkbox_start, $hc_checkbox_end - $hc_checkbox_start)
    : '';

assignment_policy_check(
    strpos($src['live'], "HC_Core::get_setting('hc_ai_support_auto_assignment_enabled', '1') !== '1'") !== false
    && strpos($src['live'], "'status'=>'manual_assignment_enabled'") !== false,
    'HelpCenter dispatcher honours its own switch and leaves new escalations in the manual queue when disabled'
);
assignment_policy_check(
    strpos($src['hck_integration'], "function hck_is_auto_assignment_enabled()") !== false
    && strpos($src['hck_integration'], "hck_get_setting('hck_auto_assignment_enabled', '1') === '1'") !== false
    && strpos($src['hck_integration'], "if (function_exists('hck_is_auto_assignment_enabled') && !hck_is_auto_assignment_enabled()) return 0;") !== false,
    'HCK dispatcher honours its own switch while a missing legacy setting retains previous auto-assignment'
);
assignment_policy_check(
    strpos($src['hc_ajax'], "'hc_ai_support_auto_assignment_enabled'") !== false
    && strpos($hc_support_allowlist, "'hc_ai_support_auto_assignment_enabled'") !== false
    && strpos($hc_checkbox_map, "'support' => array(") !== false
    && strpos($hc_checkbox_map, "'hc_ai_support_auto_assignment_enabled'") !== false,
    'HelpCenter switch is saved only in the support scope and unchecked values reset to off'
);
assignment_policy_check(
    strpos($src['hc_settings'], 'settings[hc_ai_support_auto_assignment_enabled]') !== false
    && strpos($src['hc_settings'], 'When disabled, new human escalations stay in the unassigned HelpCenter queue') !== false,
    'original HelpCenter Support Settings exposes its own automatic-assignment switch'
);
assignment_policy_check(
    strpos($src['hck_ajax'], "'hck_auto_assignment_enabled'") !== false
    && strpos($src['hck_ajax'], "array('hck_email_notifications','hck_auto_close_enabled','hck_auto_assignment_enabled')") !== false
    && strpos($src['hck_settings'], 'name="hck_auto_assignment_enabled"') !== false
    && strpos($src['hck_admin_js'], "if (!cb.checked) payload[cb.name] = '0';") !== false,
    'HCK Automation saves its own boolean switch including the unchecked state'
);
assignment_policy_check(
    strpos($src['ops'], "'auto_assign_helpcenter'=>class_exists('HC_Core')") !== false
    && strpos($src['ops'], "'auto_assign_hck'=>function_exists('hck_is_auto_assignment_enabled')") !== false
    && strpos($src['ops'], "array_key_exists('auto_assign_helpcenter', $_POST)") !== false
    && strpos($src['ops'], "array_key_exists('auto_assign_hck', $_POST)") !== false
    && strpos($src['ops'], "if (!current_user_can('manage_options')) wp_send_json_error") !== false,
    'central Operations API reads and writes the two assignment policies independently'
);
assignment_policy_check(
    strpos($src['ops_ui'], 'id="hcops-auto-assign-helpcenter"') !== false
    && strpos($src['ops_ui'], 'id="hcops-auto-assign-hck"') !== false
    && strpos($src['ops_ui'], "auto_assign_helpcenter:document.getElementById('hcops-auto-assign-helpcenter').checked?'1':'0'") !== false
    && strpos($src['ops_ui'], "auto_assign_hck:document.getElementById('hcops-auto-assign-hck').checked?'1':'0'") !== false,
    'central Workload & Assignment UI exposes both separate toggles'
);
assignment_policy_check(
    strpos($src['bootstrap'], "hc_platform_auto_assignment_default_seed") !== false
    && strpos($src['bootstrap'], 'hc_platform_table_exists($wpdb->prefix . \'hc_ai_escalations\')') !== false
    && strpos($src['bootstrap'], 'hc_platform_table_exists($wpdb->prefix . \'hck_tickets\')') !== false
    && strpos($src['bootstrap'], "if (!$exists)") !== false
    && strpos($src['bootstrap'], "delete_option('hc_platform_auto_assignment_default_seed')") !== false
    && strpos($src['bootstrap'], '!empty($seed[\'helpcenter\']) ? \'1\' : \'0\'') !== false
    && strpos($src['bootstrap'], '!empty($seed[\'hck\']) ? \'1\' : \'0\'') !== false,
    'new-install defaults are seeded only for missing settings based on pre-existing system tables'
);
assignment_policy_check(
    strpos($src['hck_integration'], "'agent_id'=>$default_agent_id,'assigned_to'=>$default_agent_id") !== false
    && strpos($src['hck_integration'], "WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)") !== false,
    'agent-created HelpCenter follow-ups keep their originating owner and are not picked up by the unassigned dispatcher'
);
assignment_policy_check(
    strpos($src['live'], 'public static function claim_queued_ticket($ticket_id, $agent_id)') !== false
    && strpos($src['hck_ajax'], 'function hck_ajax_bulk_assign_tickets()') !== false
    && strpos($src['ops_ui'], "req('hck_bulk_assign_tickets'") !== false,
    'manual claim and explicit supervisor assignment handlers remain available'
);
assignment_policy_check(
    strpos($src['ops_ui'], 'Existing installations retain their current behavior until an administrator changes these switches') !== false
    && strpos($src['ops_ui'], 'New installations start in manual-assignment mode') !== false,
    'policy UX explains safe legacy defaults and manual-first new installations'
);

echo "All product-specific assignment policy regression checks passed.\n";
