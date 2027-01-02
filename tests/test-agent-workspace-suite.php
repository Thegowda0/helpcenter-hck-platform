<?php
/**
 * Regression checks for the connected agent-workspace upgrade set.
 * Run from the repository root with: php tests/test-agent-workspace-suite.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$files = array(
    'bootstrap' => $root . 'helpcenter/helpcenter.php',
    'portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'control_panel' => $root . 'helpcenter/class-hc-control-panel.php',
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
    strpos($source['announcements'], "const VERSION = '1.0.1'") !== false
    && strpos($source['announcements'], 'request_key varchar(64) NULL DEFAULT NULL') !== false
    && strpos($source['announcements'], 'UNIQUE KEY request_key (request_key)') !== false
    && strpos($source['announcements'], "SHOW COLUMNS FROM {\$tables['announcements']} LIKE %s") !== false
    && strpos($source['announcements'], "SHOW INDEX FROM {\$tables['announcements']} WHERE Key_name = %s") !== false,
    'announcement idempotency schema is upgraded and its unique request-key column/index are verified before version advancement'
);

$admin_action_start = strpos($source['announcements'], 'public static function admin_action()');
$admin_action_end = $admin_action_start === false ? false : strpos($source['announcements'], 'public static function agent_feed()', $admin_action_start);
$admin_action_source = ($admin_action_start !== false && $admin_action_end !== false)
    ? substr($source['announcements'], $admin_action_start, $admin_action_end - $admin_action_start)
    : '';
hc_suite_check(
    $admin_action_source !== ''
    && strpos($admin_action_source, "preg_match('/^[a-f0-9]{32}$/D', \$request_key)") !== false
    && strpos($admin_action_source, "'request_key' => \$request_key") !== false
    && strpos($admin_action_source, 'WHERE request_key=%s LIMIT 1') !== false
    && strpos($admin_action_source, '(int) $existing->created_by === $creator_id') !== false
    && strpos($admin_action_source, "'duplicate' => true") !== false,
    'announcement create retries return the original matching announcement and reject a reused key with different content'
);
hc_suite_check(
    strpos($admin_action_source, "array('id' => \$id, 'status' => 'published')") !== false
    && strpos($admin_action_source, 'already_archived') !== false
    && strpos($admin_action_source, 'Announcement not found.') !== false
    && strpos($admin_action_source, "'audience' => 'archived'") !== false,
    'announcement archives are conditional, idempotent under concurrent retries and distinguish missing IDs'
);
hc_suite_check(
    strpos($admin_action_source, 'Admin announcement list query failed') !== false
    && strpos($admin_action_source, 'Announcements could not be loaded. Please refresh and try again.') !== false,
    'admin announcement history reports database failures instead of a successful empty result'
);
hc_suite_check(
    strpos($source['announcements'], 'ON DUPLICATE KEY UPDATE read_at=read_at') !== false
    && strpos($source['announcements'], '$wpdb->replace($tables[\'reads\']') === false
    && strpos($source['announcements'], 'Read receipt could not be saved') !== false,
    'read receipts are inserted once, preserve the first read timestamp and surface persistence failures'
);
hc_suite_check(
    strpos($source['announcements'], 'function newRequestKey()') !== false
    && strpos($source['announcements'], 'form.dataset.requestKey||(form.dataset.requestKey=newRequestKey())') !== false
    && strpos($source['announcements'], 'request_key:requestKey') !== false
    && strpos($source['announcements'], 'delete form.dataset.requestKey;form.reset()') !== false
    && strpos($source['announcements'], 'if(submit.disabled)return') !== false,
    'admin announcement form reuses one request key across retries and creates a fresh key only after success'
);

$cleanup_start = strpos($source['announcements'], 'public static function cleanup_deleted_agent_account(');
$cleanup_end = $cleanup_start === false ? false : strpos($source['announcements'], 'public static function install()', $cleanup_start);
$cleanup_source = ($cleanup_start !== false && $cleanup_end !== false)
    ? substr($source['announcements'], $cleanup_start, $cleanup_end - $cleanup_start)
    : '';
hc_suite_check(
    $cleanup_source !== ''
    && strpos($cleanup_source, 'FIND_IN_SET(') !== false
    && strpos($cleanup_source, "COALESCE(recipient_ids, '')") !== false
    && strpos($cleanup_source, "REPLACE(recipient_ids, ';', ',')") === false
    && strpos($cleanup_source, "CHAR(9), ','") !== false
    && strpos($cleanup_source, "CHAR(10), ','") !== false
    && strpos($cleanup_source, "CHAR(11), ','") !== false
    && strpos($cleanup_source, "CHAR(12), ','") !== false
    && strpos($cleanup_source, "CHAR(13), ','") !== false
    && strpos($cleanup_source, "recipient_ids LIKE") === false
    && strpos($cleanup_source, "'%'.\$user_id.'%'") === false,
    'deleted-agent cleanup finds exact recipient IDs in SQL across legacy delimiters, without substring LIKE matches'
);
hc_suite_check(
    strpos($cleanup_source, 'if (!in_array($user_id,$ids,true)) continue;') !== false
    && strpos($cleanup_source, '$clean=implode(\',\',$remaining)') !== false
    && strpos($cleanup_source, 'if (!empty($wpdb->last_error) || (string)$verified!==$clean)') !== false,
    'deleted-agent cleanup retains exact PHP verification, removes only the deleted ID and verifies persisted recipients'
);

$feed_start = strpos($source['announcements'], 'public static function agent_feed()');
$feed_end = $feed_start === false ? false : strpos($source['announcements'], 'public static function mark_read()', $feed_start);
$feed_source = ($feed_start !== false && $feed_end !== false)
    ? substr($source['announcements'], $feed_start, $feed_end - $feed_start)
    : '';
hc_suite_check(
    $feed_source !== ''
    && strpos($feed_source, "a.audience = 'all'") !== false
    && strpos($feed_source, 'FIND_IN_SET(') !== false
    && strpos($feed_source, "COALESCE(a.recipient_ids, '')") !== false
    && strpos($feed_source, '$uid, $now, $uid') !== false
    && strpos($feed_source, 'ORDER BY a.published_at DESC, a.id DESC LIMIT 40') !== false
    && strpos($feed_source, 'self::visible_to($row, $uid)') === false,
    'agent feed applies complete recipient visibility in SQL before the newest-40 limit'
);
hc_suite_check(
    strpos($feed_source, '$rows === null || !empty($wpdb->last_error)') !== false
    && strpos($feed_source, 'wp_send_json_error(array(\'message\' => \'Announcements could not be loaded.') !== false,
    'agent announcement feed reports database query failures instead of returning a false empty feed'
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
    strpos($source['control_panel'], "'role' => 'hc_support_manager'") !== false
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
    && strpos($source['portal'], 'hcAgentNewTicketSound') === false
    && strpos($source['portal'], 'hcAgentReplySound') === false
    && strpos($source['portal'], 'hcAgentAnnouncementSound') === false
    && strpos($source['portal'], "playAgentAlert(HCAG.alertSound||'urgent')") !== false
    && strpos($source['portal'], 'new Audio(HCAG.alertSoundUrl)') !== false,
    'admins select the single sound while agents can mute, set volume and preview without choosing event-specific sounds'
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
    strpos($source['portal'], 'hcAgentAnnouncementSound') === false
    && strpos($source['portal'], "playAgentAlert(HCAG.alertSound||'urgent')") !== false
    && strpos($source['announcements'], "hc-agent-announcement-received") !== false,
    'team announcements use the administrator-selected alert sound'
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
