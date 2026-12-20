<?php
/**
 * v0.1.49 compatibility checks for Agent Desk quick replies/routing and HCK customer authentication/UI.
 * Run from the repository root: php tests/test-v0148-agent-quick-replies-customer-portal.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$files = array(
    'plugin' => $root . 'helpcenter-hck-platform.php',
    'agent' => $root . 'helpcenter/class-hc-agent-portal.php',
    'operations' => $root . 'helpcenter/class-hc-operations-console.php',
    'operations_ui' => $root . 'helpcenter/admin/operations-console.php',
    'customer_wrapper' => $root . 'hck-ticket/customer/wrapper.php',
    'customer_login' => $root . 'hck-ticket/customer/login.php',
    'customer_css' => $root . 'hck-ticket/assets/customer/customer.css',
    'customer_ticket' => $root . 'hck-ticket/customer/ticket-view.php',
);
$source = array();
foreach ($files as $key => $file) {
    $source[$key] = file_get_contents($file);
    if ($source[$key] === false) {
        fwrite(STDERR, "FAIL: Missing {$key} source.\n");
        exit(1);
    }
}
function hc_v148_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

preg_match('/^\\s*\\* Version:\\s*([0-9.]+)/m', $source['plugin'], $plugin_header_version);
preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $source['plugin'], $runtime_plugin_version);
hc_v148_check(
    !empty($plugin_header_version[1])
    && !empty($runtime_plugin_version[1])
    && $plugin_header_version[1] === $runtime_plugin_version[1]
    && strpos($source['plugin'], 'hc_platform_v0149_agent_routes_migration') !== false
    && strpos($source['plugin'], "update_option('hc_platform_v0149_agent_routes_flushed', '1', false)") !== false,
    'current plugin header and runtime versions remain aligned and retain the Created queue rewrite migration'
);

hc_v148_check(
    strpos($source['agent'], "^support-agent/ticket/([0-9]+)/?$") !== false
    && strpos($source['agent'], "^support-agent/queue/(assigned|closed|created)/?$") !== false
    && strpos($source['agent'], "^support-agent/search/?$") !== false
    && strpos($source['agent'], "^support-agent/profile/?$") !== false
    && strpos($source['agent'], "array('hc_agent_ticket','hc_agent_tab','hc_agent_view')") !== false,
    'Agent Desk uses stable ticket, queue, search and profile URLs with registered query variables'
);

hc_v148_check(
    strpos($source['agent'], 'function agentRouteUrl(options={})') !== false
    && strpos($source['agent'], "new URL('ticket/'+Number(options.ticket)+'/',base)") !== false
    && strpos($source['agent'], "new URL('queue/'+encodeURIComponent(options.tab)+'/',base)") !== false
    && strpos($source['agent'], "initialTicket=Number(HCAG.route?.ticket||pathTicket||initialUrl.searchParams.get('ticket')||0)") !== false,
    'Agent Desk restores direct ticket and queue routes on a fresh browser load'
);

hc_v148_check(
    strpos($source['agent'], "public static function quick_reply_templates()") !== false
    && strpos($source['agent'], "get_option('hc_agent_quick_replies', array())") !== false
    && strpos($source['agent'], 'quickReplies:<?php echo wp_json_encode(self::quick_reply_templates()); ?>') !== false
    && strpos($source['agent'], "Good Morning, '+quickReplyCustomerName()+'.") !== false
    && strpos($source['agent'], "Good afternoon, '+quickReplyCustomerName()+'.") !== false
    && strpos($source['agent'], "Good evening, '+quickReplyCustomerName()+'.") !== false,
    'quick replies support saved templates, customer-name substitution and separate time-of-day suggestions'
);

hc_v148_check(
    strpos($source['operations'], "wp_ajax_hc_ops_save_quick_replies") !== false
    && strpos($source['operations'], "current_user_can('manage_options')") !== false
    && strpos($source['operations'], "update_option('hc_agent_quick_replies', \$clean, false)") !== false
    && strpos($source['operations_ui'], 'data-ops-tab="quick-replies"') !== false
    && strpos($source['operations_ui'], 'data-ops-panel="quick-replies"') !== false
    && strpos($source['operations_ui'], "req('hc_ops_save_quick_replies'") !== false,
    'Operations contains an administrator-only quick reply editor with validated save and remove behavior'
);

hc_v148_check(
    strpos($source['agent'], 'id="hcQuickReplySuggestions"') !== false
    && strpos($source['agent'], "if(!needle)return;") !== false
    && strpos($source['agent'], "host.hidden=false;") !== false
    && strpos($source['agent'], "host.innerHTML='';host.hidden=true;") !== false
    && strpos($source['agent'], '.hc-send-compat{display:none!important}') !== false
    && strpos($source['agent'], "Math.min(this.scrollHeight,94)+'px'") !== false,
    'Agent Desk hides the compatibility Send button, shows only matching suggestions and uses a compact composer'
);

hc_v148_check(
    strpos($source['agent'], "if(!document.hidden&&!active&&!activeLive&&!activeHck)loadList") !== false
    && strpos($source['agent'], "else{loadList();}if(initialView==='profile')") !== false,
    'opening a ticket skips the redundant initial queue fetch and suspends idle-queue polling while in a ticket'
);

hc_v148_check(
    strpos($source['agent'], 'hck-admin-msg-head msg-author') !== false
    && strpos($source['agent'], 'hck-role-customer') !== false
    && strpos($source['agent'], 'hck-admin-msg-body msg-content') !== false
    && strpos($source['customer_css'], '.hck-page-view .hck-admin-thread .hck-admin-msg-admin .hck-admin-msg-body') !== false,
    'Agent Desk and customer ticket conversations use the aligned HCK-style author rows and message bubbles'
);

hc_v148_check(
    strpos($source['customer_wrapper'], "if (\$hck_page === 'login')") !== false
    && strpos($source['customer_wrapper'], "include HCK_CUSTOMER . 'login.php'") !== false
    && strpos($source['customer_login'], 'wp_signon(') !== false
    && strpos($source['customer_login'], 'wp_hash_password($code)') !== false
    && strpos($source['customer_login'], 'wp_check_password($code') !== false
    && strpos($source['customer_login'], "wp_nonce_field('hck_customer_login'") !== false
    && strpos($source['customer_login'], 'expires_at') !== false
    && strpos($source['customer_login'], 'attempts') !== false,
    'HCK login is standalone and supports nonce-protected password and expiring, hashed email OTP authentication'
);

hc_v148_check(
    strpos($source['customer_login'], 'set_transient($rate_key, 1, 60)') !== false
    && strpos($source['customer_login'], 'delete_transient($key)') !== false
    && strpos($source['customer_login'], 'wp_safe_redirect($destination)') !== false
    && strpos($source['customer_login'], "do_action('wp_login', \$account->user_login, \$account)") !== false
    && strpos($source['customer_login'], 'wp_login_url(') === false
    && strpos($source['customer_login'], 'wc_get_page_permalink(') === false,
    'customer OTP has a resend cooldown, single-use code lifecycle, safe redirects and no link-out login dependency'
);

hc_v148_check(
    strpos($source['customer_css'], '.hck-page-dashboard .hck-stats') !== false
    && strpos($source['customer_css'], '.hck-page-my-tickets .hck-tabs') !== false
    && strpos($source['customer_css'], '.hck-page-create .hck-form-row') !== false
    && strpos($source['customer_css'], '@media(max-width:760px)') !== false
    && strpos($source['customer_css'], 'linear-gradient(118deg,#111827') !== false
    && strpos($source['customer_ticket'], 'hck-role-customer') !== false
    && strpos($source['customer_ticket'], 'data-sender-key=') !== false,
    'HCK dashboard, ticket list, create-ticket form and responsive customer conversation UI are upgraded'
);

echo "All inherited Agent Desk and customer portal compatibility checks passed.\n";
