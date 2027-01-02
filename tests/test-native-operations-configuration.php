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
    'operations_class' => $root . 'helpcenter/class-hc-operations-console.php',
    'control_panel_profile' => $root . 'helpcenter/class-hc-control-panel.php',
    'agents_manager' => $root . 'helpcenter/admin/operations/agents-manager.php',
    'helpcenter_general' => $root . 'helpcenter/admin/operations/config-helpcenter-general.php',
    'helpcenter_emails' => $root . 'helpcenter/admin/operations/email-templates-helpcenter.php',
    'hck_general' => $root . 'hck-ticket/admin/operations/config-hck-general.php',
    'hck_emails' => $root . 'hck-ticket/admin/operations/email-templates-hck.php',
    'unified_email_templates' => $root . 'hck-ticket/admin/operations/email-templates-hck.php',
    'history_helpcenter' => $root . 'helpcenter/admin/operations/history-helpcenter.php',
    'history_hck' => $root . 'hck-ticket/admin/operations/history-hck.php',
    'team_workload' => $root . 'hck-ticket/admin/operations/team-workload.php',
    'live_support' => $root . 'helpcenter/class-hc-live-support.php',
    'agent_portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'hck_sla' => $root . 'hck-ticket/admin/sla.php',
    'hck_hub' => $root . 'hck-ticket/admin/section-hub.php',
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
    'hck_dashboard' => $root . 'hck-ticket/admin/dashboard.php',
    'hck_phase2' => $root . 'hck-ticket/hck-phase2.php',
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
$cp_profile = $src['control_panel_profile'];
$ops_class = $src['operations_class'];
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
    strpos($ops, "home_url('/support-operations/configuration/r2/')") !== false
    && strpos($ops, "home_url('/support-operations/configuration/cloudflare/')") !== false
    && strpos($ops, "home_url('/support-operations/configuration/ai/')") !== false
    && strpos($ops, "home_url('/support-operations/configuration/ably/')") !== false
    && strpos($ops, "home_url('/support-operations/configuration/push/')") !== false
    && strpos($ops, 'data-initial-subsection=') !== false
    && strpos($ops, 'initialSubsection') !== false
    && strpos($ops, 'chooseConfigEditor') !== false
    && strpos($ops, 'panel.hidden=!active') !== false,
    'each Configuration module has its own direct Support Operations route and opens the matching editor'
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
    strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/configuration/ai/'))") !== false
    && strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/configuration/push/'))") !== false
    && strpos($src['hck_wrapper'], "'r2-storage','cloudflare'") !== false
    && strpos($src['hck_wrapper'], "home_url('/support-operations/configuration/' . \$target . '/')") !== false,
    'legacy AI, Web Push, R2 and Cloudflare URLs redirect to the matching Operations module'
);
hc_native_ops_check(
    strpos($src['hc_ajax'], "'operations_ably' => array('hc_realtime_ably_key')") !== false
    && strpos($src['hc_ajax'], "'operations_ably' => array(),") !== false
    && strpos($src['hc_ajax'], 'HC_Realtime::save_api_key($value)') !== false,
    'Ably uses a scoped allowlist and retains the existing encryption handler without unrelated checkbox resets'
);
hc_native_ops_check(
    strpos($src['r2_handlers'], "home_url('/support-operations/configuration/r2/')") !== false
    && strpos($src['cloudflare_handlers'], "home_url('/support-operations/configuration/cloudflare/')") !== false,
    'R2 and Cloudflare form submissions return to their Operations module after saving'
);
hc_native_ops_check(
    preg_match('/^[ \\t]*\\* Version: ([0-9]+\\.[0-9]+\\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?)[ \\t]*$/m', $src['plugin'], $version_match) === 1
    && strpos($src['plugin'], "define('HC_PLATFORM_VERSION', '" . $version_match[1] . "')") !== false,
    'plugin header and runtime updater version are aligned'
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

hc_native_ops_check(
    strpos($ops, "include HC_PATH . 'admin/operations/agents-manager.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/config-helpcenter-general.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/config-hck-general.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") === false
    && strpos($ops, "include HCK_ADMIN . 'operations/email-templates-hck.php'") !== false
    && strpos($src['unified_email_templates'], "settings_section = 'email';") !== false
    && strpos($src['unified_email_templates'], "include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/history-helpcenter.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/history-hck.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/team-workload.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'sla.php'") !== false,
    'account, combined General Settings, history, SLA and the combined Email Templates manager remain in Operations'
);
hc_native_ops_check(
    strpos($src['agents_manager'], "addEventListener('submit',async function(event)") !== false
    && strpos($src['agents_manager'], "action','hc_agent_create'") !== false
    && strpos($src['agents_manager'], "action','hc_agent_generate_password'") !== false
    && strpos($src['agents_manager'], "data-agent-action") !== false,
    'native agent management retains account creation, password generation and guarded directory actions'
);
hc_native_ops_check(
    strpos($src['helpcenter_general'], 'Conversation file sharing') !== false
    && strpos($src['helpcenter_general'], 'Conversation context') !== false
    && strpos($src['helpcenter_general'], 'Follow-up notification & delivery') !== false
    && strpos($src['helpcenter_general'], 'Shared agent notifications & sounds') !== false
    && strpos($src['helpcenter_general'], 'Attachment limits') !== false
    && strpos($src['helpcenter_general'], 'id="support-routing"') === false
    && strpos($src['helpcenter_general'], 'hc-support-force-logout') === false
    && strpos($src['helpcenter_general'], 'data-ops-go="workload"') === false
    && strpos($src['helpcenter_general'], 'settings[hc_ai_support_show_ai_history]') !== false
    && strpos($src['helpcenter_general'], 'settings[hc_ai_support_poll_seconds]') !== false,
    'HelpCenter General retains HelpCenter-specific settings while removing duplicated workload controls and account actions'
);
hc_native_ops_check(
    strpos($src['hck_general'], "\$hcops_hck_settings_section = 'all'") !== false
    && strpos($src['hck_emails'], "settings_section = 'email';") !== false
    && substr_count($src['hck_emails'], "include HCK_ADMIN . 'settings.php';") === 1
    && strpos($src['hck_settings'], "array('automation','all')") !== false
    && strpos($src['hck_settings'], "if (\$hck_settings_section === 'email')") !== false
    && strpos($src['hck_wrapper'], "\$settings_target = (\$legacy_hck_settings === 'email') ? 'email-templates' : 'general';") !== false
    && strpos($src['hck_wrapper'], "home_url('/support-operations/email-templates/')") !== false
    && strpos($src['hck_wrapper'], "home_url('/ticket/admin/email-templates/')") === false,
    'HCK automation stays in General Settings, Email Templates has one HCK settings form, and legacy routes land on the correct combined pages'
);
hc_native_ops_check(
    strpos($src['helpcenter_emails'], 'pending_reply_subject') !== false
    && strpos($src['helpcenter_emails'], 'pending_attachment_subject') !== false
    && strpos($src['helpcenter_emails'], 'side_start_subject') !== false
    && strpos($src['helpcenter_emails'], 'side_reply_subject') !== false
    && strpos($src['helpcenter_emails'], 'contact_customer_subject') !== false
    && strpos($src['helpcenter_emails'], 'contact_admin_subject') !== false
    && strpos($src['helpcenter_emails'], 'data-token-panel="welcome"') !== false
    && strpos($src['helpcenter_emails'], 'data-token-panel="reset"') !== false
    && strpos($src['helpcenter_emails'], 'hcops-helpcenter-template-library-preview') !== false
    && strpos($src['helpcenter_emails'], 'hcops-email-preview-trigger') !== false
    && strpos($src['helpcenter_emails'], 'data-hc-email-token') !== false
    && strpos($src['helpcenter_emails'], 'sandbox=""') !== false,
    'HelpCenter operational email templates include rendered previews and per-template insertable placeholders'
);
hc_native_ops_check(
    strpos($src['live_support'], 'hc_escalation_pending_reply_subject') !== false
    && strpos($src['live_support'], 'hc_escalation_pending_attachment_subject') !== false
    && strpos($src['agent_portal'], 'hc_escalation_side_start_subject') !== false
    && strpos($src['agent_portal'], 'hc_escalation_side_reply_subject') !== false
    && strpos($src['hc_ajax'], 'hc_contact_customer_subject_template') !== false
    && strpos($src['hc_ajax'], 'hc_contact_admin_subject_template') !== false,
    'HelpCenter email editor options are used by their corresponding send paths'
);
hc_native_ops_check(
    strpos($src['hck_settings'], 'Shortcodes for this email') !== false
    && strpos($src['hck_settings'], 'preg_match_all') !== false,
    'HCK email editors calculate the shortcode reference per template rather than showing a global token list'
);
hc_native_ops_check(
    strpos($src['plugin'], 'hc_platform_v037_manual_assignment_migration') !== false
    && strpos($src['plugin'], "HC_Core::update_setting('hc_ai_support_auto_assign_enabled', '0')") !== false
    && strpos($src['plugin'], "hck_update_setting('hck_auto_assign_enabled', '0')") !== false
    && strpos($src['operations'], 'hcops-helpcenter-auto-assign') !== false
    && strpos($src['operations'], 'hcops-hck-auto-assign') !== false,
    'manual assignment is migrated once and HelpCenter and HCK assignment controls remain independent'
);
hc_native_ops_check(
    strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/history/helpcenter/'))") !== false
    && strpos($src['helpcenter_wrapper'], "wp_safe_redirect(home_url('/support-operations/agents/'))") !== false
    && strpos($src['hck_wrapper'], "wp_safe_redirect(home_url('/support-operations/history/hck/'))") === false
    && strpos($src['hck_wrapper'], "hck_admin_url('tickets/')") !== false
    && strpos($src['hck_wrapper'], "target=\"_blank\" rel=\"noopener noreferrer\"") !== false
    && strpos($src['hck_wrapper'], "wp_safe_redirect(home_url('/support-operations/sla/'))") !== false
    && strpos($src['section_hub'], "'support-operations'=>array(") === false
    && strpos($src['section_hub'], "'agents-team'=>array(") === false
    && strpos($src['hck_hub'], "'agents-team'=>array(") === false
    && strpos($src['hck_hub'], "'sla'=>array(") === false
    && strpos($src['hck_hub'], "'settings'=>array(") === false,
    'HCK Ticket Management stays in its own admin workspace while separate SLA/settings routes retain their Operations migration'
);
hc_native_ops_check(
    strpos($ops, 'data-history-view="helpcenter"') !== false
    && strpos($ops, 'data-history-view="hck"') !== false
    && strpos($ops, 'data-history-view="ai"') !== false
    && strpos($ops, 'data-analytics-view="team"') !== false
    && strpos($ops, 'data-analytics-view="hck-csat"') !== false
    && strpos($ops, 'hck_phase2_admin_csat_page()') !== false
    && strpos($src['hck_phase2'], 'hck_phase2_admin_csat_page') !== false,
    'Conversation history and product-specific analytics/feedback are available as native Operations subviews'
);


hc_native_ops_check(
    strpos($ops, 'data-ops-panel="bot"') !== false
    && strpos($ops, 'data-ops-panel="indexing"') !== false
    && strpos($ops, 'data-ops-panel="training"') !== false
    && strpos($ops, 'data-ops-panel="ai-analytics"') !== false
    && strpos($ops, 'data-ops-panel="agent-details"') === false
    && strpos($ops, "var aiMap={bot:") === false
    && strpos($ops, "var aiDeepMap=") === false
    && strpos($ops, "wp_safe_redirect(home_url('/control-panel/agent-directory/'));") !== false
    && strpos($ops, 'Agent Directory &amp; Profiles') !== false,
    'Bot customization, indexing, training and AI analytics remain first-class Operations panels while agent profiles use the canonical Control Panel directory'
);
hc_native_ops_check(
    strpos($ops, 'function relocateAiWorkspaces()') !== false
    && strpos($ops, "['hc-ai-panel-experience','hcops-bot-content']") !== false
    && strpos($ops, "['hc-ai-panel-indexing','hcops-indexing-content']") !== false
    && strpos($ops, "['hc-ai-panel-training','hcops-training-content']") !== false
    && strpos($ops, "['hc-ai-panel-feedback','hcops-ai-analytics-content']") !== false
    && strpos($ops, "['hc-ai-panel-conversations','hcops-ai-history-content']") !== false
    && strpos($ops, "control.setAttribute('form',form.id)") !== false
    && strpos($ops, "document.addEventListener('DOMContentLoaded',relocateAiWorkspaces,{once:true})") !== false
    && strpos($ops, "#hc-ai-panel-knowledge") !== false,
    'AI experience, indexing, training, feedback and conversation controls are physically relocated while keeping the original settings form association'
);
hc_native_ops_check(
    strpos($ops, 'data-open-ai-history') === false
    && strpos($ops, 'id="hcops-ai-history-content"') !== false
    && strpos($ops, 'data-history-view="ai"') !== false,
    'AI conversation history renders in the Conversation History workspace instead of routing through a shortcut button'
);
hc_native_ops_check(
    strpos($ops, 'data-general-view="experience"') !== false
    && strpos($ops, 'data-general-view="ticket-setup"') !== false
    && strpos($ops, 'data-general-view="automation"') !== false
    && strpos($ops, 'data-general-view="files"') !== false
    && strpos($ops, 'data-general-view="notifications"') !== false
    && strpos($ops, 'data-general-content="experience"') !== false
    && strpos($ops, 'id="hcops-general-source"') !== false
    && strpos($ops, "include HC_PATH . 'admin/operations/config-helpcenter-general.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/config-hck-general.php'") !== false
    && strpos($ops, "include HCK_ADMIN . 'operations/email-templates-hck.php'") !== false
    && strpos($ops, 'id="hcops-email-templates-panel"') !== false
     && strpos($ops, 'location.hash =') === false
     && strpos($ops, 'hcops-legacy-fragment-cleanup-head') !== false
     && strpos($ops, 'window.location.hash ||') !== false
     && strpos($ops, "settings_section = 'email';") !== false
    && strpos($src['hck_emails'], "settings_section = 'email';") !== false
    && strpos($src['hck_emails'], "include HC_PATH . 'admin/operations/email-templates-helpcenter.php'") !== false,
    'General Settings is a topic-based shared workspace and combined Email Templates is a Support Operations page'
);
hc_native_ops_check(
    strpos($ops, 'id="hcops-agent-detail-select"') === false
    && strpos($ops, 'id="hcops-agent-detail-view"') === false
    && strpos($ops, 'function renderAgentDetails()') === false
    && strpos($cp_profile, 'HC_Operations_Console::agent_profile_metrics($id)') !== false
    && strpos($cp_profile, 'available_seconds_today') !== false
    && strpos($cp_profile, 'followups_created_30d') !== false
    && strpos($cp_profile, 'avg_response_minutes') !== false
    && strpos($cp_profile, 'hc_oldest_agent_wait_seconds') !== false
    && strpos($cp_profile, 'hc_oldest_customer_wait_seconds') !== false
    && strpos($cp_profile, 'hck_oldest_customer_wait_seconds') !== false
    && strpos($cp_profile, 'HCK does not persist a separate assigned_at timestamp') !== false
    && strpos($cp_profile, 'Currently assigned work') !== false
    && strpos($cp_profile, 'assignment_age_seconds') !== false
    && strpos($cp_profile, 'reply_wait_seconds') !== false
    && strpos($ops_class, 'public static function agent_profile_metrics($agent_id)') !== false
    && strpos($ops_class, "'assigned_tickets'") !== false
    && strpos($ops_class, 'HC_Agent_Team_Management::agents_for_manager((int) $viewer->ID)') !== false
    && strpos($ops_class, "agent_profile_metrics_scope") !== false
    && strpos($ops_class, "self::tickets(30)") !== false
    && strpos($cp_profile, 'hcp-profile-assigned-work') !== false
    && strpos($cp_profile, 'hcp-profile-assigned-ticket') !== false
    && strpos($cp_profile, 'hc_waiting_agent') !== false
    && strpos($cp_profile, 'hck_waiting_agent') !== false
    && strpos($cp_profile, 'resolved_7d') !== false
    && strpos($cp_profile, 'current_available_seconds') !== false,
    'Agent Profile in the Control Panel retains the existing availability, workload, follow-up, response and wait-time measurements without a duplicate Support Operations panel'
);
hc_native_ops_check(
    strpos($src['agents_manager'], 'data-open-agent-overview') !== false
    && strpos($src['agents_manager'], 'hc-agent-overview-modal') !== false
    && strpos($src['agents_manager'], 'hc-agent-menu-portal') !== false
    && strpos($src['agents_manager'], '@media(max-width:1000px)') !== false
    && strpos($src['agents_manager'], '@media(max-width:600px)') !== false
    && strpos($src['agents_manager'], '.button-primary:hover') !== false,
    'Support Agents directory includes a working overview panel, viewport-anchored action menu and responsive premium card styling'
);
hc_native_ops_check(
    strpos($src['ai_module'], 'hc-ai-customizer-premium-refinement') !== false
    && strpos($src['ai_module'], 'hc-ai-customizer-accordion-enhancement') !== false
    && strpos($src['ai_module'], 'data-hc-color-groups="expand"') !== false,
    'AI appearance studio adds compact collapsible color groups and bulk expand/collapse controls without changing saved options'
);
hc_native_ops_check(
    strpos($src['hck_dashboard'], 'id="hck-admin-dashboard"') !== false
    && strpos($src['hck_dashboard'], 'hck-dash-volume') !== false
    && strpos($src['hck_dashboard'], 'hck-dash-donut') !== false
    && strpos($src['hck_dashboard'], 'hck-dash-priority-list') !== false
    && strpos($src['hck_dashboard'], 'hck-dash-category-list') !== false
    && strpos($src['hck_dashboard'], "hck_admin_url('tickets/')") !== false,
    'HCK Ticket Admin has its own advanced ticket dashboard with data-backed trend, lifecycle, priority and category charts'
);
hc_native_ops_check(
    strpos($ops, 'hcops-dashboard-insights-and-icon-alignment') !== false
    && strpos($ops, 'hcops-chart-volume') !== false
    && strpos($ops, 'hcops-chart-status') !== false
    && strpos($ops, 'hcops-chart-priority') !== false
    && strpos($ops, 'data-agent-directory-url=') !== false
    && strpos($ops, 'function agentProfileUrl(agentId)') !== false
    && strpos($ops, 'View full profile') !== false
    && strpos($ops, 'renderDashboardCharts(snapshot.charts||{})') !== false
    && strpos($src['helpcenter_wrapper'], "target=\"_blank\" rel=\"noopener noreferrer\"") !== false,
    'Support Operations adds demand/status/priority analytics, links agent profiles to the Control Panel, aligns workspace icons and preserves separate-tab admin navigation'
);
hc_native_ops_check(
    strpos($ops, '.hcops-nav-label') !== false
    && strpos($ops, 'hcops-navigation-readable-medium-screen') !== false
    && strpos($ops, '@media(min-width:781px) and (max-width:1050px)') !== false
    && strpos($ops, '@media(max-width:780px)') !== false
     && strpos($ops, 'hcops-tablet-and-mobile-layout-final-v0278') !== false
     && strpos($ops, '@media(max-width:1024px)') !== false
     && strpos($ops, "matchMedia('(max-width:1024px)')") !== false
    && strpos($ops, '@media(max-width:430px)') !== false
    && strpos($ops, '.hcops-agent-admin-heading') !== false
    && strpos($ops, '@media(max-width:560px){.hcops-agent-admin-heading') !== false
    && strpos($ops, '.hcops-agent-detail-kpis') === false,
    'Operations navigation, agent-administration profile links and workspace controls have dedicated responsive layout refinements without a duplicate Agent Details panel'
);

echo "All native Support Operations configuration relocation checks passed.\n";
