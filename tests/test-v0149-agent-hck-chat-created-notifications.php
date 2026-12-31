<?php
/**
 * v0.1.49 regression checks for Agent Desk, HCK chat, Created tickets and notifications.
 * Run from the repository root: php tests/test-v0149-agent-hck-chat-created-notifications.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$files = array(
    'plugin' => $root . 'helpcenter-hck-platform.php',
    'portal' => $root . 'helpcenter/class-hc-agent-portal.php',
    'bug_reports' => $root . 'helpcenter/class-hc-agent-bug-reports.php',
    'live_support' => $root . 'helpcenter/class-hc-live-support.php',
    'web_push' => $root . 'helpcenter/class-hc-web-push.php',
    'operations' => $root . 'helpcenter/class-hc-operations-console.php',
    'operations_ui' => $root . 'helpcenter/admin/operations-console.php',
    'hck_admin_view' => $root . 'hck-ticket/admin/ticket-view.php',
    'hck_ajax' => $root . 'hck-ticket/hck-ajax.php',
    'hck_admin_css' => $root . 'hck-ticket/assets/admin/admin.css',
    'hck_customer_view' => $root . 'hck-ticket/customer/ticket-view.php',
    'hck_customer_css' => $root . 'hck-ticket/assets/customer/customer.css',
);
$source = array();
foreach ($files as $key => $file) {
    $source[$key] = file_get_contents($file);
    if ($source[$key] === false) {
        fwrite(STDERR, "FAIL: Missing {$key} source.\n");
        exit(1);
    }
}
function hc_v149_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

preg_match('/^\\s*\\* Version:\\s*([0-9.]+)/m', $source['plugin'], $plugin_header_version);
preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $source['plugin'], $runtime_plugin_version);
hc_v149_check(
    !empty($plugin_header_version[1])
    && !empty($runtime_plugin_version[1])
    && $plugin_header_version[1] === $runtime_plugin_version[1]
    && strpos($source['plugin'], 'hc_platform_v0149_agent_routes_migration') !== false
    && strpos($source['plugin'], "update_option('hc_platform_v0149_agent_routes_flushed', '1', false)") !== false,
    'plugin header and runtime updater versions stay aligned and the v0.1.49 one-time route migration is retained'
);

hc_v149_check(
    strpos($source['portal'], "^support-agent/queue/(assigned|closed|created)/?$") !== false
    && strpos($source['portal'], "preg_match('#/support-agent/ticket/([0-9]+)/?$#") !== false
    && strpos($source['portal'], "pathQueue=(location.pathname.match(/\\/support-agent\\/queue\\/(assigned|closed|created)\\/?/)||[])[1]") !== false,
    'ticket refresh and Created/Assigned/Closed queue routes restore their requested state'
);

hc_v149_check(
    strpos($source['portal'], "if (\$tab === 'created')") !== false
    && strpos($source['portal'], 'hl.converted_by=%d') !== false
    && strpos($source['portal'], "'is_hck' => true") !== false
    && strpos($source['portal'], "hck_admin_url('view/' . \$ticket_id . '/')") !== false
    && strpos($source['portal'], 'data-is-hck=') !== false
    && strpos($source['portal'], "window.location.assign(t.dataset.openUrl)") !== false,
    'Created lists the current agent’s converted HCK follow-ups and sends clicks directly to HCK ticket details'
);

hc_v149_check(
    strpos($source['portal'], "get_option('hc_agent_quick_replies', array())") !== false
    && strpos($source['portal'], 'words.some(word=>word&&haystack.indexOf(word)!==-1)') !== false
    && strpos($source['portal'], 'host.hidden=true;') !== false
    && strpos($source['portal'], "Good Morning, '+quickReplyCustomerName()+'.") !== false
    && strpos($source['portal'], "Good afternoon, '+quickReplyCustomerName()+'.") !== false
    && strpos($source['portal'], "Good evening, '+quickReplyCustomerName()+'.") !== false
    && strpos($source['portal'], 'overflow-y:auto!important') !== false,
    'saved reply suggestions search any typed word or character, show all matches in a small scroll area, and keep greeting cards separate'
);

hc_v149_check(
    strpos($source['operations_ui'], 'data-qr-message') !== false
    && strpos($source['operations_ui'], 'data-qr-label') === false
    && strpos($source['operations_ui'], 'data-qr-trigger') === false
    && strpos($source['operations'], "update_option('hc_agent_quick_replies', \$clean, false)") !== false,
    'Operations stores only the reusable reply text without template names or trigger phrases'
);

hc_v149_check(
    strpos($source['portal'], '<div class="actions hc-send-compat" hidden') !== false
    && strpos($source['portal'], "e.key==='Enter'&&!e.shiftKey&&!e.isComposing") !== false
    && strpos($source['portal'], 'hck-admin-msg-head msg-author') !== false
    && strpos($source['portal'], 'hck-admin-msg-body msg-content') !== false
    && strpos($source['portal'], 'hck-role-customer') !== false
    && strpos($source['portal'], 'hck-admin-msg-files') !== false,
    'Agent Desk removes the visible Send button and uses HCK-native message/attachment markup with Enter and Shift+Enter behavior'
);

hc_v149_check(
    strpos($source['portal'], 'public static function user_has_helpcenter_access(') !== false
    && strpos($source['live_support'], 'HC_Agent_Portal::user_has_helpcenter_access((int)$current_user->ID,false)') !== false
    && strpos($source['bug_reports'], 'HC_Agent_Portal::user_has_helpcenter_access($uid,false)') !== false,
    'Agent Desk image staging and bug reports use the shared allow-list and capability policy'
);

hc_v149_check(
    strpos($source['web_push'], 'print_client_bootstrap($show_agent_prompt = false)') !== false
    && strpos($source['portal'], "wrap.id='hcAgentAlertSettings'") !== false
    && strpos($source['portal'], 'Sound selected by admin') !== false
    && strpos($source['portal'], "window.addEventListener('hc-agent-announcement-received',function(){playAgentAlert(HCAG.alertSound||'urgent');});") !== false
    && strpos($source['portal'], 'hcAgentAnnouncementSound') === false
    && strpos($source['portal'], 'agentAlertEventPrefs') === false
    && strpos($source['portal'], "function notifyAgent(title,detail,id,dedupeKey)") !== false,
    'agent notification preferences use the in-workspace controls and all agent alerts use the administrator-selected sound'
);

hc_v149_check(
    strpos($source['hck_admin_view'], 'echo hck_render_admin_message_markup($msg, $atts)') !== false
    && strpos($source['hck_ajax'], 'data-user-id=') !== false
    && strpos($source['hck_ajax'], 'hck-role-customer') !== false
    && strpos($source['hck_ajax'], 'hck-admin-msg-files') !== false
    && strpos($source['hck_admin_css'], '.hck-admin-body .hck-ticket-detail-hero') !== false
    && strpos($source['hck_admin_css'], 'linear-gradient(118deg,#111827') !== false,
    'HCK agent ticket view keeps the canonical message renderer and its premium ticket hero'
);

hc_v149_check(
    strpos($source['hck_customer_view'], 'data-sender-key=') !== false
    && strpos($source['hck_customer_view'], 'hck-role-customer') !== false
    && strpos($source['hck_customer_css'], 'linear-gradient(118deg,#111827') !== false
    && strpos($source['hck_customer_css'], '.hck-page-view .hck-admin-thread .hck-admin-msg-avatar') !== false
    && strpos($source['hck_customer_css'], 'Inter,ui-sans-serif,system-ui') !== false,
    'HCK customer conversation mirrors the HCK sender/role/bubble structure and uses a premium responsive subject hero'
);

echo "All v0.1.49 Agent Desk and HCK chat regressions passed.\n";
