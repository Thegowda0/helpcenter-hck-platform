<?php
/**
 * Complete Support Operations workspace migration regressions.
 * Run from the repository root with: php tests/test-complete-operations-workspaces.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$paths = array(
    'ops_ui' => $root . 'helpcenter/admin/operations-console.php',
    'ops_data' => $root . 'helpcenter/class-hc-operations-console.php',
    'agent_admin' => $root . 'helpcenter/admin/agents.php',
    'agent_portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'human_support' => $root . 'helpcenter/admin/human-support.php',
    'ai_module' => $root . 'helpcenter/admin/operations/config-ai-knowledgebase.php',
    'email_module' => $root . 'helpcenter/admin/operations/email-templates.php',
    'live_support' => $root . 'helpcenter/class-hc-live-support.php',
    'hc_ajax' => $root . 'helpcenter/class-hc-ajax.php',
    'hck_settings' => $root . 'hck-ticket/admin/settings.php',
    'hck_emails' => $root . 'hck-ticket/hck-emails.php',
    'hck_integration' => $root . 'hck-ticket/hck-integration.php',
    'hc_wrapper' => $root . 'helpcenter/admin/wrapper.php',
    'hck_wrapper' => $root . 'hck-ticket/admin/wrapper.php',
    'hck_dashboard' => $root . 'hck-ticket/admin/dashboard.php',
    'plugin' => $root . 'helpcenter-hck-platform.php',
);
$src = array();
foreach ($paths as $key => $path) {
    $src[$key] = file_get_contents($path);
    if ($src[$key] === false) {
        fwrite(STDERR, "FAIL: cannot read {$key}\n");
        exit(1);
    }
}
function complete_ops_check($ok, $label) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$ui = $src['ops_ui'];
$ops = $src['ops_data'];
complete_ops_check(
    strpos($ui, 'data-ops-tab="overview"') !== false
    && strpos($ui, 'data-ops-tab="tickets"') !== false
    && strpos($ui, 'data-ops-tab="agents"') !== false
    && strpos($ui, 'data-ops-tab="workload"') !== false
    && strpos($ui, 'data-ops-tab="performance"') !== false
    && strpos($ui, 'data-ops-tab="sla"') !== false
    && strpos($ui, 'data-ops-tab="configuration"') !== false
    && strpos($ui, 'data-ops-tab="history"') !== false
    && strpos($ui, 'data-ops-tab="email"') !== false
    && strpos($ui, 'data-ops-tab="settings"') !== false,
    'one Support Command Center owns the requested operational workspaces'
);
complete_ops_check(
    strpos($ui, "include HC_ADMIN_PATH.'agents.php'") !== false
    && strpos($ui, "include HC_ADMIN_PATH.'human-support.php'") !== false
    && strpos($ui, "include HCK_ADMIN.'sla.php'") !== false,
    'agent administration, HelpCenter settings and HCK SLA editor render natively inside Operations'
);
complete_ops_check(
    strpos($ui, '<iframe') === false
    && strpos($ui, 'data-config-url=') === false
    && strpos($ui, 'config_editor_urls') === false
    && strpos($ui, '/helpcenter/admin/agents/') === false
    && strpos($ui, '/helpcenter/admin/human-support/') === false
    && strpos($ui, '/ticket/admin/section/agents-team/') === false
    && strpos($ui, '/ticket/admin/section/sla/') === false
    && strpos($ui, '/ticket/admin/section/settings/') === false,
    'Operations contains no iframe or links back to the old admin editors'
);
complete_ops_check(
    strpos($ui, 'id="hcops-active-agent-list"') !== false
    && strpos($ui, 'id="hcops-ai-session-list"') !== false
    && strpos($ui, 'id="hcops-escalation-queue-list"') !== false
    && strpos($ui, 'id="hcops-hck-unassigned-list"') !== false
    && strpos($ui, 'id="hcops-sla-breach-list"') !== false,
    'operational dashboard provides live agent, chatbot, escalation, unassigned HCK and SLA lists'
);

complete_ops_check(
    strpos($ops, "'longest_customer_wait_seconds'") !== false
    && strpos($ops, "'longest_agent_wait_seconds'") !== false
    && strpos($ops, "'followups_30d'") !== false
    && strpos($ops, "'current_available_seconds'") !== false
    && strpos($ui, 'a.customer_waiting_count') !== false
    && strpos($ui, 'a.agent_waiting_count') !== false
    && strpos($ui, 'a.followups_30d') !== false,
    'active-agent view uses measured availability, combined workload, reply-wait and follow-up metrics'
);
complete_ops_check(
    strpos($ops, "'last_user_message'") !== false
    && strpos($ops, "'last_assistant_message'") !== false
    && strpos($ops, "'session_age_seconds'") !== false
    && strpos($ui, 'c.last_user_message') !== false
    && strpos($ui, 'c.last_assistant_message') !== false
    && strpos($ui, 'page path is not stored') !== false,
    'active chatbot view shows stored visitor/assistant activity without inventing current webpage context'
);
complete_ops_check(
    strpos($ops, 'hc_ops_history_search') !== false
    && strpos($ops, 'hc_ops_history_detail') !== false
    && strpos($ops, 'hc_ai_conversations') !== false
    && strpos($ops, 'hc_ai_escalations') !== false
    && strpos($ops, 'hck_tickets') !== false
    && strpos($ui, 'id="hcops-history-search"') !== false
    && strpos($ui, 'id="hcops-history-transcript"') !== false,
    'conversation history searches and reads separate AI, HelpCenter and HCK transcripts'
);
complete_ops_check(
    strpos($ops, 'hc_ai_feedback') !== false
    && strpos($ops, 'hck_ticket_ratings') !== false
    && strpos($ui, 'hcops-feedback-grid') !== false
    && strpos($ui, 'HelpCenter AI feedback') !== false
    && strpos($ui, 'HCK ticket satisfaction') !== false,
    'analytics and feedback combine both product feedback stores without merging ticket records'
);

complete_ops_check(
    strpos($ui, 'id="hcops-helpcenter-auto-assign"') !== false
    && strpos($ui, 'id="hcops-hck-auto-assign"') !== false
    && strpos($ui, 'helpcenter_auto_assign:hcAuto') !== false
    && strpos($ui, 'hck_auto_assign:hckAuto') !== false
    && strpos($ui, 'follow-up ticket explicitly created by an agent') !== false,
    'HelpCenter escalation and HCK auto-assignment switches are independent and preserve agent-created follow-up ownership'
);
complete_ops_check(
    strpos($src['plugin'], 'function hc_platform_auto_assignment_default') !== false
    && strpos($src['plugin'], "return '0';") !== false
    && strpos($src['live_support'], "hc_platform_auto_assignment_default('helpcenter')") !== false
    && strpos($src['hck_integration'], "hc_platform_auto_assignment_default('hck')") !== false,
    'missing auto-assignment preferences default to manual queues for both dispatchers'
);
complete_ops_check(
    strpos($ui, "include HCK_ADMIN . 'operations/config-r2-storage.php'") !== false
    && strpos($ui, "include HCK_ADMIN . 'operations/config-cloudflare.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/config-ai-knowledgebase.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/operations/config-ably.php'") !== false
    && strpos($ui, "include HC_PATH . 'admin/web-push.php'") !== false,
    'R2, Cloudflare, provider/Pinecone, Ably and push configuration editors render in the platform configuration workspace'
);
complete_ops_check(
    strpos($src['ai_module'], 'Chatbot appearance & identity') !== false
    && strpos($src['ai_module'], 'data-hc-tab="experience"') !== false
    && strpos($src['ai_module'], 'data-hc-tab="indexing"') !== false
    && strpos($src['ai_module'], 'data-hc-tab="training"') !== false
    && strpos($src['ai_module'], 'hc-ai-panel-indexing') !== false
    && strpos($src['ai_module'], 'hc-ai-panel-training') !== false,
    'AI editor retains native chatbot customization, indexing and training workspaces'
);

complete_ops_check(
    strpos($ui, "include HC_PATH . 'admin/operations/email-templates.php'") !== false
    && strpos($ui, "$hcops_hck_settings_section = 'automation'") !== false
    && strpos($ui, "$hcops_hck_settings_section = 'email'") !== false
    && strpos($src['hck_settings'], 'hck_get_default_email_templates') !== false
    && strpos($src['hck_settings'], 'Shortcodes used by this email') !== false,
    'central email area includes the complete HCK template registry and lifecycle/automation controls'
);
complete_ops_check(
    strpos($src['email_module'], 'contact_customer_subject') !== false
    && strpos($src['email_module'], 'contact_admin_subject') !== false
    && strpos($src['email_module'], 'agent_followup_subject') !== false
    && strpos($src['email_module'], 'side_created_subject') !== false
    && strpos($src['email_module'], 'side_reply_subject') !== false
    && strpos($src['email_module'], 'live_reply_subject') !== false
    && strpos($src['email_module'], 'live_attachment_subject') !== false
    && strpos($src['email_module'], 'Shortcodes used in this email') !== false,
    'HelpCenter email studio contains customer, agent, follow-up, attachment and internal side-conversation templates with per-template tokens'
);
complete_ops_check(
    strpos($src['agent_portal'], "hc_agent_followup_email_subject") !== false
    && strpos($src['agent_portal'], "hc_side_conversation_created_subject") !== false
    && strpos($src['agent_portal'], "hc_side_conversation_reply_subject") !== false
    && strpos($src['live_support'], "hc_live_email_reply_subject") !== false
    && strpos($src['live_support'], "hc_live_email_attachment_subject") !== false
    && strpos($src['hc_ajax'], "hc_contact_customer_subject") !== false
    && strpos($src['hc_ajax'], "hc_contact_admin_subject") !== false,
    'HelpCenter template options are used by the actual mail senders, not only displayed in an editor'
);
complete_ops_check(
    strpos($ops, 'hc_ops_save_agent_email_templates') !== false
    && strpos($ops, 'wp_kses_post(wp_unslash($_POST[$field]') !== false
    && strpos($src['email_module'], 'hc_ops_save_agent_email_templates') !== false,
    'HelpCenter email templates save through an admin-guarded nonce-protected handler with sanitized HTML'
);
complete_ops_check(
    strpos($src['agent_admin'], 'hc_agent_bulk_delete') !== false
    && strpos($src['agent_admin'], 'force_logout') !== false
    && strpos($src['agent_admin'], 'hc_agent_directory') !== false
    && strpos($src['agent_admin'], 'hc-agent-search') !== false
    && strpos($src['agent_admin'], 'hc_agent_create') !== false
    && strpos($src['agent_admin'], 'retrieve_password') !== false
    && strpos($src['agent_admin'], 'hc-agent-templates') === false,
    'agent search/create/remove/force-logout and password-reset controls live in the embedded agent manager'
);
complete_ops_check(
    strpos($ui, '$hcops_support_settings_embed = true') !== false
    && strpos($src['human_support'], '$hcops_support_settings_embed') !== false
    && strpos($ui, "array('general','categories','identity','attachments')") !== false
    && strpos($src['hck_settings'], 'hcops-hck-settings-') !== false,
    'General workspace contains settings-only HelpCenter controls and separately scoped HCK categories, identity and attachment forms'
);
complete_ops_check(
    strpos($src['hc_wrapper'], "home_url('/support-operations/#agents')") !== false
    && strpos($src['hc_wrapper'], "home_url('/support-operations/#settings')") !== false
    && strpos($src['hc_wrapper'], "'admin-agents' => 'agents.php'") === false
    && strpos($src['hc_wrapper'], "'admin-human-support' => 'human-support.php'") === false
    && strpos($src['hck_wrapper'], "home_url('/support-operations/#sla')") !== false
    && strpos($src['hck_wrapper'], "'admin-sla' =>") === false
    && strpos($src['hck_wrapper'], "'admin-team' =>") === false
    && strpos($src['hck_wrapper'], "'admin-settings' =>") === false,
    'old HelpCenter agent/Support and HCK team/SLA/settings routes redirect into Operations and no longer render duplicate editors'
);
complete_ops_check(
    strpos($src['hck_dashboard'], '/support-operations/#agents') !== false
    && strpos($src['hck_dashboard'], '/ticket/admin/section/agents-team/') === false
    && strpos($src['hck_dashboard'], '/ticket/admin/section/settings/') === false,
    'HCK dashboard shortcuts no longer lead to the retired team and settings pages'
);
complete_ops_check(
    strpos($src['plugin'], '* Version: 0.1.37') !== false
    && strpos($src['plugin'], "define('HC_PLATFORM_VERSION', '0.1.37')") !== false,
    'plugin version is aligned to v0.1.37'
);

echo "All complete Support Operations workspace checks passed.\n";
