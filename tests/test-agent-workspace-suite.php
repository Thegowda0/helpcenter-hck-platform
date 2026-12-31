<?php
/**
 * Regression checks for the connected agent-workspace upgrade set.
 * Run from the repository root with: php tests/test-agent-workspace-suite.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$files = array(
    'bootstrap' => $root . 'helpcenter/helpcenter.php',
    'portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'announcements' => $root . 'helpcenter/class-hc-agent-announcements.php',
    'notifications' => $root . 'helpcenter/class-hc-agent-notifications.php',
    'bug_reports' => $root . 'helpcenter/class-hc-agent-bug-reports.php',
    'realtime' => $root . 'helpcenter/class-hc-realtime.php',
    'portal_js' => $root . 'helpcenter/assets/js/hc-realtime-client.js',
    'agents_ui' => $root . 'helpcenter/admin/operations/agents-manager.php',
    'general_ui' => $root . 'helpcenter/admin/operations/config-helpcenter-general.php',
    'support_ui' => $root . 'helpcenter/admin/human-support.php',
    'live' => $root . 'helpcenter/class-hc-live-support.php',
    'ai' => $root . 'helpcenter/class-hc-ai.php',
    'ajax' => $root . 'helpcenter/class-hc-ajax.php',
    'email_hc' => $root . 'helpcenter/admin/operations/email-templates-helpcenter.php',
    'email_hck' => $root . 'hck-ticket/admin/settings.php',
    'customizer' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
);
$source = array();
foreach ($files as $key => $file) {
    $source[$key] = file_get_contents($file);
    if ($source[$key] === false) {
        fwrite(STDERR, "FAIL: Missing {$key} source.\n");
        exit(1);
    }
}
function hc_suite_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

hc_suite_check(
    strpos($source['bootstrap'], "'class-hc-agent-announcements.php'") !== false
    && strpos($source['bootstrap'], "'class-hc-agent-notifications.php'") !== false
    && strpos($source['bootstrap'], 'HC_Agent_Announcements::register()') !== false
    && strpos($source['bootstrap'], 'HC_Agent_Notifications::register()') !== false,
    'new agent announcement and notification modules are loaded and registered'
);

hc_suite_check(
    strpos($source['announcements'], 'CREATE TABLE {$tables[\'announcements\']}') !== false
    && strpos($source['announcements'], 'CREATE TABLE {$tables[\'reads\']}') !== false
    && strpos($source['announcements'], 'wp_ajax_hc_agent_announcement_admin') !== false
    && strpos($source['announcements'], 'wp_ajax_hc_agent_announcement_feed') !== false
    && strpos($source['announcements'], 'wp_ajax_hc_agent_announcement_read') !== false,
    'announcements and per-agent read state are persisted and exposed through separate admin and agent endpoints'
);

hc_suite_check(
    strpos($source['announcements'], "array('info', 'important', 'urgent')") !== false
    && strpos($source['announcements'], "array('all', 'selected')") !== false
    && strpos($source['announcements'], 'expires_at') !== false
    && strpos($source['announcements'], "'status' => 'archived'") !== false
    && strpos($source['announcements'], 'read_count') !== false
    && strpos($source['announcements'], 'is_read') !== false,
    'announcement publishing supports priority, audience targeting, expiry, archive and read/unread tracking'
);

hc_suite_check(
    strpos($source['announcements'], 'publish_staff_event') !== false
    && strpos($source['realtime'], "self::publish_channel('hc-support-staff', \$event, \$payload, true)") !== false
    && strpos($source['portal'], "dispatchEvent(new CustomEvent('hc-agent-announcement-event'") !== false
    && strpos($source['announcements'], "addEventListener('hc-agent-announcement-event'") !== false,
    'announcement publish events use the real shared staff realtime channel with durable polling fallback'
);

hc_suite_check(
    strpos($source['portal'], "add_role('hc_support_manager'") !== false
    && strpos($source['portal'], "'hc_agent_portal_access'") !== false
    && strpos($source['portal'], "'hck_reply_tickets'") !== false
    && strpos($source['portal'], "'hc_manage_support_team'") !== false
    && strpos($source['portal'], "'hck_view_tickets'") !== false,
    'manager role is a restricted support role and does not receive global HCK ticket browsing'
);

hc_suite_check(
    strpos($source['portal'], "\$account_type==='manager'?'hc_support_manager':'hc_support_agent'") !== false
    && strpos($source['portal'], "'role__in'=>array('hc_support_agent','hc_support_manager')") !== false
    && strpos($source['agents_ui'], 'Manager agents') !== false
    && strpos($source['agents_ui'], 'value="manager">Support manager') !== false,
    'manager accounts can be created and appear in the manager-only agent directory filter'
);

hc_suite_check(
    strpos($source['agents_ui'], 'id="hc-agent-access"') !== false
    && strpos($source['agents_ui'], "action','hc_agent_access_save") !== false
    && strpos($source['portal'], "add_action('wp_ajax_hc_agent_access_save'") !== false
    && strpos($source['portal'], 'public static function save_helpcenter_access()') !== false
    && strpos($source['general_ui'], 'id="support-agents"') === false
    && strpos($source['general_ui'], 'hc_ai_support_agent_ids') === false
    && strpos($source['support_ui'], 'id="support-agents"') === false,
    'HelpCenter agent eligibility is managed and saved from Support Agents instead of duplicate General/Human Support panels'
);

hc_suite_check(
    strpos($source['portal'], 'Preserve the legacy default') !== false
    && strpos($source['portal'], 'HC_Core::update_setting(\'hc_ai_support_agent_ids\'') !== false,
    'empty additional-access selection preserves the established administrator default'
);

hc_suite_check(
    strpos($source['live'], 'private static function handoff_waits_for_assignment()') !== false
    && strpos($source['live'], "get_setting('hc_ai_support_handoff_policy', 'timeout') === 'wait_assignment'") !== false
    && strpos($source['live'], 'if (!$wait_for_assignment) wp_schedule_single_event') !== false
    && strpos($source['live'], "'wait_for_assignment' => \$wait_for_assignment") !== false
    && strpos($source['ai'], 'data.wait_for_assignment') !== false,
    'wait-until-assigned disables timed conversion and is returned consistently to the customer countdown UI'
);

hc_suite_check(
    strpos($source['support_ui'], 'settings[hc_ai_support_handoff_policy]') !== false
    && strpos($source['support_ui'], "value=\"wait_assignment\"") !== false
    && strpos($source['support_ui'], 'settings[hc_ai_support_handoff_timeout_minutes]') !== false
    && strpos($source['ajax'], "'hc_ai_support_handoff_policy'") !== false,
    'both handoff policies and the bounded timeout are saved through the Support settings scope'
);

hc_suite_check(
    strpos($source['notifications'], 'current_user_can(\'manage_options\')') !== false
    && strpos($source['notifications'], '5 * MB_IN_BYTES') !== false
    && strpos($source['notifications'], "array('mp3', 'wav', 'ogg', 'm4a')") !== false
    && strpos($source['notifications'], 'wp_handle_upload') !== false
    && strpos($source['notifications'], 'hc_agent_remove_notification_sound') !== false,
    'custom notification audio upload is administrator-only, size/type checked and removable'
);

hc_suite_check(
    strpos($source['support_ui'], 'hcAdminUploadNotificationSound') !== false
    && strpos($source['support_ui'], 'hcAdminRemoveNotificationSound') !== false
    && strpos($source['support_ui'], '<audio controls') !== false
    && strpos($source['portal'], 'Sound selected by admin') !== false
    && strpos($source['portal'], "HCAG.alertSound||'urgent'") !== false
    && strpos($source['portal'], 'new Audio(HCAG.alertSoundUrl)') !== false
    && strpos($source['portal'], 'hc_agent_alert_muted_') !== false
    && strpos($source['portal'], 'hc_agent_alert_volume_') !== false
    && strpos($source['portal'], 'hcAgentNewTicketSound') === false
    && strpos($source['portal'], 'hcAgentReplySound') === false
    && strpos($source['portal'], 'agentAlertEventPrefs') === false,
    'admins choose and preview the single global sound while agents only mute it or adjust local volume'
);

hc_suite_check(
    strpos($source['email_hc'], 'hcops-hck-email-design-parity') !== false
    && strpos($source['email_hc'], 'hcops-email-template-editor') !== false
    && strpos($source['email_hck'], 'sandbox=""') !== false
    && strpos($source['email_hck'], 'frame.srcdoc = String(body || \'\')') !== false,
    'HelpCenter email editor styling aligns with HCK and HCK previews are sandboxed'
);

hc_suite_check(
    strpos($source['customizer'], '<h4>Identity & launcher</h4>') !== false
    && strpos($source['customizer'], "hc_ai_bot_color_field('hc_ai_header_bg_color'") !== false
    && strpos($source['customizer'], "hc_ai_bot_color_field('hc_ai_customer_bubble_bg_color'") !== false
    && strpos($source['customizer'], '.hc-bot-gradient-controls') !== false
    && strpos($source['customizer'], '@media(max-width:650px)') !== false,
    'Bot Customization uses the unified identity group, canonical customer palette and mobile gradient controls'
);

hc_suite_check(
    strpos($source['bootstrap'], "'class-hc-agent-bug-reports.php'") !== false
    && strpos($source['bootstrap'], 'HC_Agent_Bug_Reports::register()') !== false
    && strpos($source['bug_reports'], 'CREATE TABLE {$table}') !== false
    && strpos($source['bug_reports'], 'wp_ajax_hc_agent_bug_report_submit') !== false
    && strpos($source['bug_reports'], 'wp_ajax_hc_agent_bug_report_admin') !== false
    && strpos($source['bug_reports'], '$rate >= 5') !== false,
    'agent bug reports are stored durably, rate-limited and exposed through authenticated agent and administrator endpoints'
);

hc_suite_check(
    strpos($source['portal'], 'HC_Agent_Bug_Reports::render_agent_button') !== false
    && strpos($source['portal'], 'HC_Agent_Bug_Reports::print_agent_script') !== false
    && strpos($source['bug_reports'], 'hcAgentBugReportForm') !== false
    && strpos($source['agents_ui'], 'hc-agent-bug-reports') !== false
    && strpos($source['agents_ui'], 'HC_Agent_Bug_Reports::render_admin_panel()') !== false,
    'agents can submit structured bug reports and administrators can triage them in Support Agents'
);

hc_suite_check(
    strpos($source['portal'], "window.addEventListener('hc-agent-announcement-received',function(){playAgentAlert(HCAG.alertSound||'urgent');});") !== false
    && strpos($source['portal'], 'hcAgentAnnouncementSound') === false
    && strpos($source['announcements'], "hc-agent-announcement-received") !== false,
    'new team announcements use the same administrator-selected sound as all other agent alerts'
);

$crm_composer_decl = strpos($source['portal'], "let crmComposerMode='reply'");
$crm_composer_first_ref = strpos($source['portal'], 'crmComposerMode');
hc_suite_check(
    $crm_composer_decl !== false
    && $crm_composer_first_ref === $crm_composer_decl + strlen('let ')
    && substr_count($source['portal'], "let crmComposerMode='reply'") === 1,
    'CRM composer state is initialized before any composer handler reads it, preventing temporal-dead-zone errors'
);

hc_suite_check(
    strpos($source['portal'], "add_action('wp_ajax_hc_agent_profile_data'") !== false
    && strpos($source['portal'], 'hcAgentProfileModal') !== false
    && strpos($source['portal'], "add_action('wp_ajax_hc_agent_global_search'") !== false
    && strpos($source['portal'], "add_action('wp_ajax_hc_agent_reply'") !== false
    && strpos($source['portal'], "add_action('wp_ajax_hc_agent_transfer'") !== false,
    'existing personal dashboard, ticket search, reply and transfer functionality remains registered'
);

echo "All connected agent workspace upgrade checks passed.\n";
