<?php
/**
 * Regression tests for agent capacity, Web Push, AI preview and isolated settings saves.
 * Run from the repository root with: php tests/test-notification-settings-preview.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$paths = array(
    'agents' => $root . 'helpcenter/admin/agents.php',
    'control_panel' => $root . 'helpcenter/class-hc-control-panel.php',
    'portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'push' => $root . 'helpcenter/class-hc-web-push.php',
    'push_admin' => $root . 'helpcenter/admin/web-push.php',
    'push_admin_wrapper' => $root . 'helpcenter/admin/wrapper.php',
    'push_js' => $root . 'helpcenter/assets/js/hc-web-push.js',
    'ai_admin' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
    'ai_frontend' => $root . 'helpcenter/class-hc-ai.php',
    'settings' => $root . 'helpcenter/class-hc-ajax.php',
    'support_admin' => $root . 'helpcenter/admin/human-support.php',
    'ai_settings_admin' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
    'hck_emails' => $root . 'hck-ticket/hck-emails.php',
    'hck_ajax' => $root . 'hck-ticket/hck-ajax.php',
    'hck_admin_settings' => $root . 'hck-ticket/admin/settings.php',
    'hck_admin_js' => $root . 'hck-ticket/assets/admin/admin.js',
    'operations_console' => $root . 'helpcenter/admin/operations-console.php',
    'ably_config' => $root . 'helpcenter/admin/operations/config-ably.php',
    'admin_js' => $root . 'helpcenter/assets/js/admin.js',
    'operations_class' => $root . 'helpcenter/class-hc-operations-console.php',
    'rewrite' => $root . 'helpcenter/class-hc-rewrite.php',
    'router' => $root . 'helpcenter/helpcenter.php',
    'hck_router' => $root . 'hck-ticket/hck-loader.php',
    'hc_wrapper' => $root . 'helpcenter/admin/wrapper.php',
    'hck_wrapper' => $root . 'hck-ticket/admin/wrapper.php',
    'ai_editor' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
    'admin_final_css' => $root . 'helpcenter/assets/css/admin-final.css',
    'hck_admin_css' => $root . 'hck-ticket/assets/admin/admin.css',
    'live_support' => $root . 'helpcenter/class-hc-live-support.php',
);
$src = array();
foreach ($paths as $key => $file) {
    $src[$key] = file_get_contents($file);
    if ($src[$key] === false) {
        fwrite(STDERR, "FAIL: Could not read {$key} source.\n");
        exit(1);
    }
}
function hc_notice_check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}
function hc_notice_method($source, $start, $end) {
    $a = strpos($source, $start);
    if ($a === false) return '';
    $b = strpos($source, $end, $a + strlen($start));
    return $b === false ? substr($source, $a) : substr($source, $a, $b - $a);
}

hc_notice_check(
    strpos($src['control_panel'], 'name="manager_id" required') !== false
    && strpos($src['control_panel'], 'name="name"') !== false
    && strpos($src['control_panel'], 'name="email"') !== false
    && strpos($src['control_panel'], 'admin-post.php') !== false
    && strpos($src['control_panel'], 'wp_nonce_field(\'hc_cp_create_agent\')') !== false,
    'Control Panel agent creation uses a normal nonce-protected POST form with name, work email and mandatory manager'
);
hc_notice_check(
    strpos($src['control_panel'], 'name="account_type"') === false
    && strpos($src['control_panel'], 'name="live_capacity"') === false
    && strpos($src['control_panel'], 'name="department"') === false
    && strpos($src['control_panel'], 'name="team_id"') === false,
    'agent creation does not ask for account type, workload override, department or extra team hierarchy'
);
hc_notice_check(
    strpos($src['portal'], 'wp_generate_password(24, true, true)') !== false
    && strpos($src['control_panel'], 'The login ID and secure temporary password are generated automatically.') !== false
    && strpos($src['portal'], 'wp_mail($email, $subject, $body)') !== false,
    'agent login and secure temporary password are generated and delivered through the existing invitation email'
);
hc_notice_check(
    strpos($src['control_panel'], 'public static function render_create_agent()') !== false
    && strpos($src['control_panel'], 'HC_Agent_Team_Management::get_manager_options()') !== false
    && strpos($src['control_panel'], 'Administrator fallback') !== false,
    'agent creation lists existing managers and the administrator fallback without a duplicate manager system'
);

hc_notice_check(strpos($src['agents'], '<th>Product workload</th><th>Ticket overview</th><th>Actions</th>') !== false && strpos($src['agents'], 'colspan="6"') !== false, 'agent directory presents a six-column responsive card workspace with ticket overview');
hc_notice_check(strpos($src['agents'], 'class="hc-agent-menu"') !== false && strpos($src['agents'], 'class="hc-agent-menu-panel"') !== false && strpos($src['agents'], 'data-agent-action="edit"') !== false && strpos($src['agents'], 'data-agent-action="force_logout"') !== false, 'agent account operations are grouped under one accessible row action menu');
hc_notice_check(strpos($src['agents'], 'data-agent-action="availability"') !== false && strpos($src['agents'], 'data-agent-action="reset_password"') !== false && strpos($src['agents'], 'data-agent-action="force_logout"') !== false, 'availability, password reset and force logout actions remain available');
hc_notice_check(strpos($src['agents'], 'class="hc-agent-workload-meter"') !== false && strpos($src['agents'], 'data-agent-active') !== false && strpos($src['agents'], 'refreshWorkloadCell(input)') !== false, 'agent directory shows separate product workloads and refreshes the HelpCenter meter after capacity edits');
hc_notice_check(strpos($src['agents'], 'visible.filter(function(a){return !!a.online}).length') !== false && strpos($src['agents'], 'available · ') !== false, 'directory summary reports available and offline agent counts');
hc_notice_check(strpos($src['agents'], 'e.target.closest(\'[data-agent-action]\')') !== false && strpos($src['agents'], 'await load()') !== false, 'directory retains delegated event handling and refreshes after account actions');
hc_notice_check(strpos($src['agents'], 'data-label="Agent"') !== false && strpos($src['agents'], 'data-label="Product workload"') !== false && strpos($src['agents'], 'data-label="Ticket overview"') !== false && strpos($src['agents'], '@media(max-width:600px)') !== false && strpos($src['agents'], '.hc-agent-menu-portal') !== false, 'agent directory remains responsive with labelled mobile rows and a compact action menu');
hc_notice_check(strpos($src['agents'], 'data-open-agent-overview') !== false && strpos($src['agents'], 'hc-agent-overview-modal') !== false && strpos($src['agents'], 'HelpCenter') !== false && strpos($src['agents'], 'HCK Tickets') !== false && strpos($src['portal'], 'ticket_overviews') !== false && strpos($src['portal'], 'COUNT(*) AS total') !== false, 'agent overview displays privacy-safe cross-product ticket counts without opening individual tickets');


hc_notice_check(
    strpos($src['agents'], 'name="live_capacity"') === false
    && strpos($src['agents'], "inherit the assigned manager's product capacity defaults") !== false,
    'legacy agent creation leaves individual capacity unset so team and global defaults are inherited'
);
hc_notice_check(strpos($src['agents'], 'class="hc-agents-guide"') === false, 'redundant Agent Desk information card is removed from the create layout');
hc_notice_check(strpos($src['agents'], 'hc-agent-storage') === false && strpos($src['agents'], '<details class="hc-agents-disclosure"') !== false, 'agent workspace removes unrelated storage card and keeps email templates collapsible');
$agent_create_service = hc_notice_method($src['portal'], 'public static function create_support_agent_account(', 'public static function create_agent()');
hc_notice_check(
    $agent_create_service !== ''
    && strpos($agent_create_service, 'isset($input[\'live_capacity\'])') !== false
    && strpos($agent_create_service, 'hck_sync_agent_helpcenter_capacity') !== false
    && strpos($agent_create_service, 'hck_get_agent_ticket_capacity') === false
    && strpos($agent_create_service, '$default_live_capacity') === false,
    'shared new-agent creation saves an individual HelpCenter limit only when explicitly supplied; ordinary accounts inherit team then global defaults'
);

hc_notice_check(strpos($src['push'], 'private static function is_agent_user') !== false && strpos($src['push'], "'hck_reply_tickets'") !== false && strpos($src['push'], 'self::is_agent_user(get_current_user_id())') !== false, 'HCK-only support agents can register, maintain and receive push subscriptions');
hc_notice_check(strpos($src['push'], '$agent=is_user_logged_in() && self::is_agent_user(get_current_user_id());') !== false, 'push client bootstrap also recognises HCK-only agent accounts');

$push_schema = hc_notice_method($src['push'], 'public static function maybe_create_table()', 'public static function query_vars');
$push_schema_version_check = strpos($push_schema, "get_option('hc_web_push_db_version') === self::VERSION");
$push_retry_schedule = strpos($push_schema, "wp_next_scheduled('hc_web_push_flush_outbox')");
$push_cleanup_schedule = strpos($push_schema, "wp_next_scheduled('hc_web_push_cleanup_outbox')");
$push_schema_early_return = strpos($push_schema, 'return;');
hc_notice_check($push_schema_version_check !== false && $push_retry_schedule !== false && $push_cleanup_schedule !== false && $push_schema_early_return !== false && $push_retry_schedule < $push_schema_early_return && $push_cleanup_schedule < $push_schema_early_return, 'missing background push retry and cleanup schedules are repaired even when the subscription schema is already current');

$install = hc_notice_method($src['push'], 'public static function install_dependency_ajax()', 'private static function find_cli_php');
hc_notice_check($install !== '' && strpos($install, 'Composer is deliberately not run') !== false, 'push setup explains missing bundled dependencies without running Composer');
hc_notice_check(strpos($install, 'proc_open(') === false && strpos($install, 'exec(') === false && strpos($install, 'shell_exec(') === false, 'push setup AJAX performs no shell or process execution');
hc_notice_check(strpos($src['push'], "add_action('wp_ajax_hc_web_push_test_notification'") !== false && strpos($src['push'], 'public static function test_notification_ajax()') !== false, 'administrator test-notification endpoint is registered');
hc_notice_check(strpos($src['push_admin'], 'data-hc-enable-push') !== false && strpos($src['push_admin'], "action:'hc_web_push_test_notification'") !== false, 'push setup page has device opt-in and a test action');
hc_notice_check(strpos($src['push_admin'], 'id="hc-webpush-test-agent"') !== false && strpos($src['push_admin'], "body.set('agent_id',target.value)") !== false, 'administrators can target a selected agent device for push testing');
hc_notice_check(strpos($src['push'], "\$_POST['agent_id']") !== false && strpos($src['push'], 'self::send_now(\'agent\', $user_id') !== false && strpos($src['push'], 'Choose a valid support-agent account') !== false, 'push test endpoint validates an agent and sends to that agent’s saved subscriptions');
hc_notice_check(strpos($src['push_js'], 'Notification.requestPermission()') !== false && strpos($src['push_js'], "navigator.serviceWorker.register(c.serviceWorker,{scope:'/'}") !== false, 'browser permission is requested through explicit opt-in and the service worker has root scope');
hc_notice_check(strpos($src['operations_console'], "include HC_PATH . 'admin/web-push.php'") !== false && strpos($src['operations_console'], 'HC_Web_Push::print_client_bootstrap(false)') !== false, 'Operations owns the Web Push editor and explicitly loads the shared browser client in its custom page shell');
hc_notice_check(strpos($src['push'], 'public static function print_client_bootstrap($show_agent_prompt = false)') !== false && strpos($src['push'], 'if ($agent && $show_agent_prompt)') !== false, 'the Web Push setup page can load the shared browser client without showing a duplicate floating opt-in prompt');
hc_notice_check(substr_count($src['push_js'], "navigator.serviceWorker.addEventListener('message'") === 1 && strpos($src['push_js'], "consumeRenewedSubscription();") !== false, 'renewed service-worker subscriptions use one IndexedDB-backed message handler without competing duplicate saves');
hc_notice_check(strpos($src['hck_wrapper'], "HC_Web_Push::print_client_bootstrap(false)") !== false && strpos($src['hck_wrapper'], 'data-hc-enable-push') !== false, 'standalone HCK agent workspace loads the shared Web Push client and uses its opt-in control');
$agent_push_test = hc_notice_method($src['push'], 'public static function agent_test_notification_ajax()', 'private static function verify_request');
hc_notice_check(strpos($src['push'], "add_action('wp_ajax_hc_web_push_agent_test'") !== false && strpos($agent_push_test, '!self::is_agent_user(get_current_user_id())') !== false && strpos($agent_push_test, '!self::verify_request()') !== false, 'signed-in support agents use a nonce-protected server-side push self-test endpoint');
hc_notice_check(strpos($agent_push_test, "WHERE endpoint_hash=%s AND audience_type='agent' AND user_id=%d") !== false && strpos($agent_push_test, 'array($endpoint_hash)') !== false, 'agent self-test is restricted to the current user’s exact saved browser endpoint');
hc_notice_check(strpos($src['push_js'], "action:'hc_web_push_agent_test'") !== false && strpos($src['push_js'], "test:function(){if(!verifiedSubscription)") !== false, 'browser push client exposes a server-originated current-device test only after subscription is verified');
hc_notice_check(strpos($src['hck_admin_js'], 'Notification.requestPermission()') === false && strpos($src['hck_admin_js'], "window.HCWebPush.test()") !== false && strpos($src['hck_admin_js'], "hc-web-push-state") !== false, 'HCK agent controls use the shared push enrollment and report current-device push-test results instead of a competing local permission prompt');
hc_notice_check(strpos($src['hck_admin_js'], "window.HCWebPush.isEnabled()") !== false, 'HCK avoids a duplicate direct-tab notification when the subscribed service worker handles the same reply');
hc_notice_check(strpos($src['hck_emails'], "hck_admin_url('view/' . (int)\$ticket_id . '/')") !== false && strpos($src['hck_emails'], "home_url('/support-agent/?tab=assigned&ticket='") === false, 'HCK assignment and reply notifications open the HCK ticket workspace, including for HCK-only agents');
hc_notice_check(strpos($src['hck_wrapper'], 'browserNotificationsEnabled:') !== false && strpos($src['hck_wrapper'], 'window.HCAgentPushGetActiveTicket') !== false, 'HCK workspace passes the independent browser-notification setting and active ticket into shared push presence tracking');
hc_notice_check(strpos($src['hck_wrapper'], 'pushConfigured:') !== false && strpos($src['hck_admin_js'], 'data.pushConfigured!==true') !== false, 'HCK agent UI clearly disables enrollment and push testing until server-side VAPID setup is complete');
hc_notice_check(strpos($src['push'], "clientPath.indexOf('/ticket/')===0") !== false, 'service-worker notification clicks recognise and focus an existing HCK ticket workspace tab');


$assigned = hc_notice_method($src['hck_emails'], 'function hck_notify_agent_ticket_assigned(', '// =============================================\n// NOTIFICATION: ADMIN REPLY');
$customer_reply = hc_notice_method($src['hck_emails'], 'function hck_notify_admin_on_reply(', '// =============================================\n// NOTIFICATION: TICKET RESOLVED');
hc_notice_check(strpos($assigned, 'HC_Web_Push::send(') !== false && strpos($assigned, 'if (!hck_emails_enabled()') > strpos($assigned, 'HC_Web_Push::send('), 'HCK assignment push is independent of email preferences');
hc_notice_check(strpos($customer_reply, 'HC_Web_Push::send(') !== false && strpos($customer_reply, '$message_id') !== false && strpos($customer_reply, 'if (!hck_emails_enabled()') > strpos($customer_reply, 'HC_Web_Push::send('), 'HCK public customer-reply push is independent of email and includes message identity');
hc_notice_check(strpos($src['hck_ajax'], 'hck_notify_admin_on_reply($ticket_id, $message_id)') !== false, 'HCK reply job passes its message ID for durable push deduplication');
hc_notice_check(strpos($src['push'], "clientPath.indexOf('/support-agent')===0") !== false, 'service-worker push clicks can focus the HCK agent portal');


hc_notice_check(strpos($src['support_admin'], 'id="support-inbox"') !== false && strpos($src['support_admin'], 'data-support-page-tab="inbox"') !== false && strpos($src['support_admin'], 'data-support-page-tab="settings"') !== false && strpos($src['support_admin'], 'id="hcSettingsForm"') !== false && strpos($src['support_admin'], 'hc_ai_support_agent_capacity_json') === false, 'original Human Support inbox and complete settings form are restored without the obsolete separate capacity field');
hc_notice_check(strpos($src['ai_admin'], 'border:1px solid var(--pv-divider-line,#c8d4e2)!important') !== false, 'preview system notice border maps to the divider-line colour');
hc_notice_check(strpos($src['ai_admin'], 'color:var(--pv-divider-text,#3b5d83)!important') !== false && strpos($src['ai_admin'], 'background:var(--pv-divider-line,#c8d4e2)!important') !== false, 'handoff separator preview consumes its configured text and line colours');
hc_notice_check(strpos($src['ai_admin'], 'background:var(--pv-unread-bg,#f0efff)!important') !== false && strpos($src['ai_admin'], 'color:var(--pv-unread-text,#5547b8)!important') !== false, 'unread separator preview consumes its configured background and text colours');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-handoff-divider-text-color,#3b5d83)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-handoff-divider-line-color,#c8d4e2)') !== false, 'live widget handoff separator uses the corresponding text and line colours');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-unread-divider-bg-color,#f0efff)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-unread-divider-text-color,#5547b8)') !== false, 'live widget unread separator uses the corresponding background and text colours');
hc_notice_check(strpos($src['ai_admin'], 'minmax(270px,320px)!important') !== false, 'AI preview remains beside controls at medium desktop widths');
hc_notice_check(strpos($src['ai_frontend'], '<?php echo esc_attr($bot_icon); ?>') !== false, 'frontend avatar fallback uses the selected bot icon');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-system-notice-bg-color,#eff8f4)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-system-notice-text-color,#366d59)') !== false, 'frontend connected-status colours use the matching system-notice settings');

hc_notice_check(strpos($src['settings'], "'ai_platform' => \$ai_platform_keys") !== false && strpos($src['settings'], "'support' => \$support_settings_keys") !== false, 'AI Platform and Human Support use different settings allowlists');
hc_notice_check(strpos($src['settings'], "'hc_ai_support_notifications_enabled','hc_ai_support_browser_notifications'") !== false, 'sound alerts and browser notifications remain separate checkbox keys');
hc_notice_check(strpos($src['settings'], "if (!in_array(\$key, \$scope_allowed[\$scope], true)) continue;") !== false, 'settings save handler filters submitted keys by the selected section');
hc_notice_check(strpos($src['hck_admin_js'], "if (!cb.checked) payload[cb.name] = '0'") !== false, 'HCK settings form explicitly submits unchecked checkboxes as off');
hc_notice_check(strpos($src['hck_admin_settings'], "fd.set('hck_email_notifications', '0')") !== false, 'HCK email settings form explicitly submits the unchecked email toggle as off');
hc_notice_check(strpos($src['hck_ajax'], "\$identity_suffixes_submitted = isset(\$_POST['hck_ticket_suffix_tc']) || isset(\$_POST['hck_ticket_suffix_hc']);") !== false, 'ticket suffix validation runs only when Identity fields are submitted');
hc_notice_check(strpos($src['hck_ajax'], "\$automation_submitted = isset(\$_POST['hck_auto_close_enabled']) || isset(\$_POST['hck_auto_close_days']) || isset(\$_POST['hck_reminder_days']);") !== false, 'auto-close/reminder validation runs only when Automation fields are submitted');
hc_notice_check(strpos($src['hck_admin_js'], "if (!cb.checked) payload[cb.name] = '0'") !== false, 'HCK generic settings submit unchecked toggles explicitly');
hc_notice_check(strpos($src['hck_admin_settings'], 'hckSettingsForm') !== false && strpos($src['hck_admin_settings'], 'id="hckEmailSettingsForm"') !== false, 'HCK general/automation and email settings use distinct forms');
hc_notice_check(strpos($src['support_admin'], 'name="hc_settings_scope" value="support"') !== false && strpos($src['ai_settings_admin'], 'name="hc_settings_scope" value="ai_platform"') !== false, 'Human Support and AI Platform forms submit distinct save scopes');
hc_notice_check(
    strpos($src['support_admin'], '<form id="hcSettingsForm"') !== false
    && strpos($src['ai_settings_admin'], '<form id="hcOpsAiSettingsForm"') !== false
    && strpos($src['admin_js'], 'form#hcSettingsForm,form#hcOpsAiSettingsForm') !== false
    && strpos($src['ai_settings_admin'], 'id="hcOpsAiSettingsSaveBtn"') !== false
    && strpos($src['admin_js'], '#hcOpsAiSettingsSaveBtn') !== false,
    'the relocated AI and existing Human Support forms have independent IDs and both are bound by the shared settings saver'
);
hc_notice_check(strpos($src['settings'], 'array_diff($ai_keys') !== false && strpos($src['settings'], '$support_settings_keys') !== false, 'AI allowlist explicitly excludes Human Support-only setting keys');
hc_notice_check(strpos($src['settings'], "'support' => array('hc_ai_escalation_offline_email','hc_ai_support_media_enabled','hc_ai_support_show_ai_history','hc_ai_support_notifications_enabled','hc_ai_support_browser_notifications')") !== false, 'only the current Human Support checkbox group is reset when that section is saved');


hc_notice_check(
    strpos($src['ably_config'], 'hc_settings_scope" value="operations_ably"') !== false
    && strpos($src['settings'], "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($src['settings'], "'hc_ai_support_max_files_per_message','hc_realtime_ably_key'") === false,
    'Ably has an Operations-only save scope and is excluded from the Human Support option allowlist'
);
hc_notice_check(
    strpos($src['operations_console'], "include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'") !== false
    && strpos($src['operations_console'], "include HC_PATH . 'admin/operations/config-ably.php'") !== false
    && strpos($src['operations_console'], "include HC_PATH . 'admin/web-push.php'") !== false
    && strpos($src['operations_console'], 'data-config-panel="ai"') !== false
    && strpos($src['operations_console'], 'data-config-panel="ably"') !== false
    && strpos($src['operations_console'], 'data-config-panel="push"') !== false,
    'AI/Pinecone, Ably and Web Push editors are native Support Operations configuration panels'
);
hc_notice_check(
    strpos($src['ably_config'], 'hc_settings_scope" value="operations_ably"') !== false
    && strpos($src['ably_config'], 'hc_realtime_ably_key') !== false
    && strpos($src['settings'], "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($src['settings'], "'operations_ably' => array(),") !== false,
    'Ably uses a dedicated save scope that cannot reset Human Support notification checkbox options'
);
hc_notice_check(
    strpos($src['support_admin'], 'id="support-realtime"') === false
    && strpos($src['support_admin'], 'hcRealtimeAblyKey') === false
    && strpos($src['hc_wrapper'], "wp_safe_redirect(home_url('/support-operations/configuration/ai/'))") !== false
    && strpos($src['hc_wrapper'], "wp_safe_redirect(home_url('/support-operations/configuration/push/'))") !== false,
    'old Human Support Ably section is removed and legacy AI/Web Push pages redirect into Operations'
);
hc_notice_check(strpos($src['operations_console'], 'Support Command Center') !== false && strpos($src['operations_console'], 'data-ops-tab="overview"') !== false && strpos($src['operations_console'], 'data-ops-tab="tickets"') !== false && strpos($src['operations_console'], 'data-control-panel-link') !== false
    && strpos($src['operations_console'], "home_url('/control-panel/')") !== false && strpos($src['operations_console'], 'data-ops-tab="performance"') !== false && strpos($src['operations_console'], 'data-ops-tab="general"') !== false && strpos($src['operations_console'], 'data-ops-tab="bot"') !== false && strpos($src['operations_console'], 'data-ops-tab="indexing"') !== false && strpos($src['operations_console'], 'data-ops-tab="training"') !== false && strpos($src['operations_console'], 'data-ops-tab="ai-analytics"') !== false, 'Command Center keeps its operational, AI and analytics navigation and opens staff management through Control Panel');
hc_notice_check(strpos($src['operations_console'], "product='all'") !== false && strpos($src['operations_console'], "product==='all'") !== false && strpos($src['operations_console'], 'data-product="all"') !== false && strpos($src['operations_console'], "source==='helpcenter'") !== false
    && strpos($src['operations_console'], "req('hc_ai_escalation_transfer'") !== false
    && strpos($src['operations_console'], "req('hck_bulk_assign_tickets'") !== false, 'unified queue defaults to all tickets and routes assignments through the original product endpoint');
hc_notice_check(strpos($src['operations_class'], "'source'=>'helpcenter'") !== false && strpos($src['operations_class'], "'source'=>'hck'") !== false, 'unified queue tags each ticket with its original product source');
hc_notice_check(strpos($src['operations_class'], "'hc_eligible' => (bool) \$hc_eligible") !== false && strpos($src['operations_class'], "'hck_eligible' => (bool) \$hck_eligible") !== false && strpos($src['operations_class'], "'hc_can_receive' => (bool) \$hc_readiness['can_receive']") !== false && strpos($src['operations_class'], "'hck_can_receive' => (bool) \$hck_readiness['can_receive']") !== false, 'Command Center snapshots retain independent HelpCenter and HCK eligibility and readiness diagnostics');
hc_notice_check(strpos($src['operations_console'], "isHc?a.hc_eligible:a.hck_eligible") !== false, 'unified assignment dropdown never offers an ineligible agent for the ticket product');
hc_notice_check(strpos($src['operations_console'], "admin/operations/agents-manager.php") !== false && strpos($src['operations_console'], "admin/operations/config-helpcenter-general.php") !== false && strpos($src['operations_console'], "HCK_ADMIN . 'sla.php'") !== false, 'Operations embeds the existing agent manager, general settings and HCK SLA editor');
hc_notice_check(strpos($src['operations_console'], 'window.hcAdmin') !== false && strpos($src['operations_console'], "includes_url('js/jquery/jquery.min.js')") !== false && strpos($src['operations_console'], "HC_ASSETS.'js/admin.js") !== false, 'Command Center boots WordPress settings-save scripts with the required globals');
hc_notice_check(strpos($src['operations_class'], 'hc_ai_escalations') !== false && strpos($src['operations_class'], 'hck_tickets') !== false && strpos($src['operations_class'], 'hck_get_agent_helpcenter_workload_count') !== false && strpos($src['operations_class'], 'hck_get_agent_ticket_workload_count') !== false && strpos($src['operations_class'], 'hck_get_agent_helpcenter_capacity') !== false && strpos($src['operations_class'], 'hck_get_agent_ticket_capacity') !== false, 'Command Center reads independent product tables and independent product workload/capacity APIs');
hc_notice_check(strpos($src['operations_class'], 'avg_response_minutes') !== false && strpos($src['operations_class'], 'avg_resolution_minutes') !== false && strpos($src['operations_class'], 'resolved_30d') !== false, 'agent performance includes first response, resolution and completed ticket metrics');
hc_notice_check(strpos($src['operations_class'], "'queue_total'=>\$hc_queue_total+\$hck_queue_total") !== false && strpos($src['operations_class'], "'hc_queue_total'=>\$hc_queue_total") !== false && strpos($src['operations_class'], "'hck_queue_total'=>\$hck_queue_total") !== false, 'overview returns exact combined and per-product open queue counts from their separate tables');
hc_notice_check(strpos($src['operations_console'], 'data-kpi="queue_total"') !== false && strpos($src['operations_console'], 'data-kpi="hc_queue_total"') !== false && strpos($src['operations_console'], 'data-kpi="hck_queue_total"') !== false, 'ticket queue and both source queues display live numeric badges');
hc_notice_check(strpos($src['operations_console'], '/helpcenter/admin/human-support/#support-inbox') === false && strpos($src['operations_console'], '/helpcenter/admin/agents/') === false && strpos($src['operations_console'], '/ticket/admin/section/tickets/') === false && strpos($src['operations_console'], '/ticket/admin/section/agents-team/') === false && strpos($src['operations_console'], '/ticket/admin/section/sla/') === false && strpos($src['operations_console'], '/ticket/admin/section/settings/') === false && strpos($src['operations_console'], "history-helpcenter.php") !== false && strpos($src['operations_console'], "history-hck.php") !== false, 'Operations renders both product history sources in-page and has no former-workspace shortcuts');
hc_notice_check(strpos($src['support_admin'], 'id="support-inbox"') !== false && strpos($src['support_admin'], 'data-support-page-tab="inbox"') !== false && strpos($src['support_admin'], 'data-support-page-tab="settings"') !== false && strpos($src['support_admin'], 'id="hcSettingsForm"') !== false && strpos($src['support_admin'], 'hc_ai_support_agent_capacity_json') === false, 'original Human Support inbox and complete settings form are restored without the obsolete separate capacity field');
hc_notice_check(strpos($src['rewrite'], "add_rewrite_rule('^support-operations") !== false && strpos($src['rewrite'], 'hc_support_command_rewrite_version') !== false && strpos($src['rewrite'], 'flush_rewrite_rules(false)') !== false, 'Command Center rewrite route is registered and rewrite rules refresh after upgrade');
hc_notice_check(strpos($src['router'], 'operations-console.php') !== false && strpos($src['hc_wrapper'], "wp_safe_redirect(home_url('/support-operations/history/helpcenter/'))") !== false && strpos($src['hc_wrapper'], "wp_safe_redirect(home_url('/support-operations/agents/'))") !== false && strpos($src['hc_wrapper'], "array('id'=>'agents-team'") === false, 'legacy HelpCenter inbox and agents routes redirect to Operations and old navigation cards are removed');
hc_notice_check(strpos($src['hck_wrapper'], "home_url('/support-operations/history/hck/')") === false && strpos($src['hck_wrapper'], "home_url('/support-operations/agents/')") !== false && strpos($src['hck_wrapper'], "home_url('/support-operations/sla/')") !== false && strpos($src['hck_wrapper'], 'Agents & Team</span>') === false && strpos($src['hck_wrapper'], 'SLA Management</span>') === false, 'HCK keeps its Ticket Management route local while team and SLA entry points retain their Operations migration');
hc_notice_check(strpos($src['hc_wrapper'], 'Support Overview') !== false && strpos($src['hc_wrapper'], 'Agents & Team') === false && strpos($src['hc_wrapper'], "home_url('/support-operations/')") !== false, 'HelpCenter has a single Support Overview entry instead of duplicate Support and Agents workspaces');
hc_notice_check(strpos($src['hck_wrapper'], 'Support Operations</span>') !== false && strpos($src['hck_wrapper'], 'Ticket Management</span>') !== false && strpos($src['hck_wrapper'], "hck_admin_url('tickets/')") !== false && strpos($src['hck_wrapper'], "target=\"_blank\" rel=\"noopener noreferrer\"") !== false && strpos($src['hck_wrapper'], 'Agents & Team</span>') === false && strpos($src['hck_wrapper'], 'SLA Management</span>') === false && strpos($src['hck_wrapper'], '/support-operations/history/hck/') === false, 'HCK Ticket Management opens its native page and Support Operations opens in a separate tab');
hc_notice_check(strpos($src['ai_editor'], 'hc-ai-customizer-layout-final') !== false && strpos($src['ai_editor'], 'grid-column:1!important;grid-row:1!important') !== false && strpos($src['ai_editor'], 'grid-column:2!important;grid-row:1!important') !== false && strpos($src['ai_editor'], 'body>.hc-ai-live-preview') === false, 'AI editor uses side-by-side controls and preview without a fixed preview portal');
hc_notice_check(strpos($src['admin_final_css'], 'v0.1.18 premium responsive admin foundation') !== false && strpos($src['admin_final_css'], '@media(max-width:782px)') !== false && strpos($src['admin_final_css'], '.hc-admin-body .hc-admin-main{width:100%;min-width:0}') !== false && strpos($src['agents'], 'tbody tr[data-agent-row]') !== false && strpos($src['agents'], 'td[data-label]:before') !== false && strpos($src['agents'], 'td[data-label="Workload & capacity"]') !== false, 'HelpCenter admin and Support Agents directory retain responsive layouts with page-scoped mobile agent cards');
hc_notice_check(strpos($src['hck_admin_css'], 'v0.1.18 premium responsive HCK admin foundation') !== false && strpos($src['hck_admin_css'], '@media(max-width:782px)') !== false, 'HCK admin receives its own responsive layout and mobile sidebar layer');
hc_notice_check(strpos($src['live_support'], '$supervisor=current_user_can(\'manage_options\')') !== false && strpos($src['live_support'], 'hck_is_supervisor_user') !== false && strpos($src['live_support'], 'hc_manage_ai_escalations') !== false && strpos($src['live_support'], 'hc_agent_portal_access') !== false, 'HelpCenter ticket transfer retains Command Center supervisor capability checks');

hc_notice_check(strpos($src['ai_admin'], 'var(--pv-launcher-icon,var(--pv-launcher-text,#fff))') !== false, 'launcher preview uses its own icon colour instead of avatar icon colour');
hc_notice_check(strpos($src['ai_admin'], 'border:1px solid var(--pv-divider-line,#c8d4e2)!important') !== false, 'preview system notice border maps to the divider-line colour');
hc_notice_check(strpos($src['ai_admin'], 'color:var(--pv-divider-text,#3b5d83)!important') !== false && strpos($src['ai_admin'], 'background:var(--pv-divider-line,#c8d4e2)!important') !== false, 'handoff separator preview consumes its configured text and line colours');
hc_notice_check(strpos($src['ai_admin'], 'background:var(--pv-unread-bg,#f0efff)!important') !== false && strpos($src['ai_admin'], 'color:var(--pv-unread-text,#5547b8)!important') !== false, 'unread separator preview consumes its configured background and text colours');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-handoff-divider-text-color,#3b5d83)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-handoff-divider-line-color,#c8d4e2)') !== false, 'live widget handoff separator uses the corresponding text and line colours');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-unread-divider-bg-color,#f0efff)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-unread-divider-text-color,#5547b8)') !== false, 'live widget unread separator uses the corresponding background and text colours');
hc_notice_check(strpos($src['ai_admin'], 'minmax(270px,320px)!important') !== false, 'AI preview remains beside controls at medium desktop widths');
hc_notice_check(strpos($src['ai_frontend'], '<?php echo esc_attr($bot_icon); ?>') !== false, 'frontend avatar fallback uses the selected bot icon');
hc_notice_check(strpos($src['ai_frontend'], 'var(--hc-ai-system-notice-bg-color,#eff8f4)') !== false && strpos($src['ai_frontend'], 'var(--hc-ai-system-notice-text-color,#366d59)') !== false, 'frontend connected-status colours use the matching system-notice settings');

hc_notice_check(strpos($src['settings'], "'ai_platform' => \$ai_platform_keys") !== false && strpos($src['settings'], "'support' => \$support_settings_keys") !== false, 'AI Platform and Human Support use different settings allowlists');
hc_notice_check(strpos($src['settings'], "'hc_ai_support_notifications_enabled','hc_ai_support_browser_notifications'") !== false, 'sound alerts and browser notifications remain separate checkbox keys');
hc_notice_check(strpos($src['settings'], "if (!in_array(\$key, \$scope_allowed[\$scope], true)) continue;") !== false, 'settings save handler filters submitted keys by the selected section');
hc_notice_check(strpos($src['hck_admin_js'], "if (!cb.checked) payload[cb.name] = '0'") !== false, 'HCK settings form explicitly submits unchecked checkboxes as off');
hc_notice_check(strpos($src['hck_admin_settings'], "fd.set('hck_email_notifications', '0')") !== false, 'HCK email settings form explicitly submits the unchecked email toggle as off');
hc_notice_check(strpos($src['hck_ajax'], "\$identity_suffixes_submitted = isset(\$_POST['hck_ticket_suffix_tc']) || isset(\$_POST['hck_ticket_suffix_hc']);") !== false, 'ticket suffix validation runs only when Identity fields are submitted');
hc_notice_check(strpos($src['hck_ajax'], "\$automation_submitted = isset(\$_POST['hck_auto_close_enabled']) || isset(\$_POST['hck_auto_close_days']) || isset(\$_POST['hck_reminder_days']);") !== false, 'auto-close/reminder validation runs only when Automation fields are submitted');
hc_notice_check(strpos($src['hck_admin_js'], "if (!cb.checked) payload[cb.name] = '0'") !== false, 'HCK generic settings submit unchecked toggles explicitly');
hc_notice_check(strpos($src['hck_admin_settings'], 'hckSettingsForm') !== false && strpos($src['hck_admin_settings'], 'id="hckEmailSettingsForm"') !== false, 'HCK general/automation and email settings use distinct forms');
hc_notice_check(strpos($src['support_admin'], 'name="hc_settings_scope" value="support"') !== false && strpos($src['ai_settings_admin'], 'name="hc_settings_scope" value="ai_platform"') !== false, 'Human Support and AI Platform forms submit distinct save scopes');
hc_notice_check(strpos($src['settings'], 'array_diff($ai_keys') !== false && strpos($src['settings'], '$support_settings_keys') !== false, 'AI allowlist explicitly excludes Human Support-only setting keys');
hc_notice_check(strpos($src['settings'], "'support' => array('hc_ai_escalation_offline_email','hc_ai_support_media_enabled','hc_ai_support_show_ai_history','hc_ai_support_notifications_enabled','hc_ai_support_browser_notifications')") !== false, 'only the current Human Support checkbox group is reset when that section is saved');

echo "All capacity, notification, preview and settings regression tests passed.\n";
