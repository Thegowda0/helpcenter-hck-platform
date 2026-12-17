<?php
/**
 * v0.1.56 regression checks for HelpCenter Agent Desk routes, image previews and chat transcript paths.
 * Run: php tests/test-v0151-message-render-paths.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
function hc_v151_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\\n"); exit(1); }
    echo "PASS: {$message}\\n";
}
$read = static function($path) use ($root) { return (string) file_get_contents($root . $path); };
$ai = $read('helpcenter/class-hc-ai.php');
$portal = $read('helpcenter/class-hc-agent-portal.php');
$ajax = $read('hck-ticket/hck-ajax.php');
$admin_js = $read('hck-ticket/assets/admin/admin.js');
$admin_css = $read('hck-ticket/assets/admin/admin.css');
$customer_php = $read('hck-ticket/customer/ticket-view.php');
$customer_js = $read('hck-ticket/assets/customer/customer.js');
$customer_css = $read('hck-ticket/assets/customer/customer.css');
$live = $read('helpcenter/class-hc-live-support.php');
$main = $read('helpcenter-hck-platform.php');
$agent_chat_style_start = strpos($portal, '<style id="hc-agent-chat-v0151">');
$agent_chat_style_end = $agent_chat_style_start !== false ? strpos($portal, '</style>', $agent_chat_style_start) : false;
$agent_chat_style = ($agent_chat_style_start !== false && $agent_chat_style_end !== false) ? substr($portal, $agent_chat_style_start, $agent_chat_style_end - $agent_chat_style_start) : '';
hc_v151_check(strpos($ai, '#hc-ai-root#hc-ai-root.hc-ai-human-mode #hc-ai-panel #hc-ai-messages .hc-ai-msg.hc-ai-support-message.user:not(.hc-ai-agent-reply){') !== false, 'HelpCenter human customer blue rule overrides old human-mode CSS');
hc_v151_check(strpos($ai, '#hc-ai-root#hc-ai-root.hc-ai-human-mode #hc-ai-panel #hc-ai-messages .hc-ai-msg.hc-ai-agent-reply{') !== false, 'HelpCenter human-agent green rule overrides old human-mode CSS');
hc_v151_check(strpos($ai, "divider.textContent=hcFormatBubbleTime(item.raw)") !== false, 'HelpCenter chat inserts a long-gap divider');
hc_v151_check(strpos($ai, '.msg-meta:after{content:attr(data-time)!important;white-space:nowrap!important}') !== false, 'HelpCenter timestamp is rendered by a CSS pseudo-element');
hc_v151_check(strpos($portal, 'id="hc-agent-chat-v0151"') !== false, 'Agent Desk has final CSS after older styles');
hc_v151_check(strpos($portal, '.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-customer .hck-admin-msg-body') !== false, 'Agent Desk customer bubble is blue');
hc_v151_check(strpos($portal, '.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-body') !== false, 'Agent Desk agent bubble is green');
hc_v151_check(strpos($portal, "esc(compactTimestamp)+'</span>") !== false && strpos($portal, "String(d.getSeconds()).padStart(2,'0')") !== false && strpos($portal, 'hck-msg-time msg-time') === false, 'Agent Desk timestamp is actual visible text inside the message bubble and includes seconds');
hc_v151_check(strpos($portal, '5+ minute gap</div>') === false && strpos($portal, "divider.textContent='5+ minute gap'") === false, 'Agent Desk no longer inserts or displays a long-gap divider');
hc_v151_check(strpos($ajax, '$display_time =') !== false && strpos($ajax, 'esc_html($display_time)') !== false, 'HCK admin history renders timestamp text in the HTML');
hc_v151_check(strpos($admin_js, "delta <= 300000") !== false && strpos($admin_js, "5+ minute gap") === false, 'HCK admin realtime groups same-sender messages within five minutes without a gap divider');
hc_v151_check(strpos($admin_js, "stamp.setAttribute('data-time'") !== false && strpos($admin_js, 'stamp.textContent=hckAdminFormatMessageTime') !== false, 'HCK admin realtime messages render a visible formatted timestamp');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-customer .hck-admin-msg-body{') !== false && strpos($admin_css, 'background:#fff!important;color:#344054!important') !== false, 'HCK admin customer bubbles are white');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-admin .hck-admin-msg-body{') !== false && strpos($admin_css, 'background:#e9f0ff!important;color:#253b6d!important') !== false, 'HCK admin agent bubbles are pale blue');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-avatar{width:32px') !== false, 'HCK admin avatar size is 32px');
hc_v151_check(strpos($customer_php, 'data-time="<?php echo esc_attr($created_at); ?>"') !== false && strpos($customer_php, '<?php echo esc_html($display_time); ?>') !== false && strpos($customer_php, '<div class="hck-admin-msg-body">') < strpos($customer_php, '<span class="hck-msg-time"'), 'HCK customer history renders its timestamp as visible text inside the bubble');
hc_v151_check(strpos($customer_js, "time.setAttribute('data-time'") !== false && strpos($customer_js, 'time.textContent=hckCustomerFormatMessageTime') !== false, 'HCK customer realtime messages render a visible formatted timestamp');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-msg-time:after{content:none!important}') !== false, 'HCK customer CSS no longer relies on a generated timestamp pseudo-element');
hc_v151_check(strpos($customer_js, 'delta <= 300000') !== false && strpos($customer_js, '5+ minute gap') === false, 'HCK customer realtime groups same-sender messages within five minutes without a gap divider');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-customer .hck-admin-msg-body{') !== false && strpos($customer_css, 'background:#2878d0!important;color:#fff!important') !== false, 'HCK customer own messages are blue');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-admin .hck-admin-msg-body{') !== false && strpos($customer_css, 'background:#fff!important') !== false && strpos($customer_css, 'color:#344054!important') !== false, 'HCK customer sees agent bubbles as white');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-avatar{width:32px') !== false, 'HCK customer avatar size is 32px');

hc_v151_check(
    strpos($main, "function hc_platform_v0153_agent_dashboard_routes_migration()") !== false
    && strpos($main, "hc_platform_v0153_agent_dashboard_routes_flushed") !== false
    && strpos($main, "add_action('init', 'hc_platform_v0153_agent_dashboard_routes_migration', 9999)") !== false,
    'HelpCenter Agent Desk deep-link rewrite rules are flushed once after portal routes register'
);
hc_v151_check(
    strpos($portal, 'support-agent/ticket/([0-9]+)') !== false
    && strpos($portal, "get_query_var('hc_agent_ticket')") !== false
    && strpos($portal, "preg_match('#/support-agent/ticket/") !== false,
    'HelpCenter ticket deep links resolve on a fresh server request as well as client-side navigation'
);
hc_v151_check(
    strpos($portal, 'private static function support_agent_request_path') !== false
    && strpos($portal, 'disable_support_agent_canonical_redirect') !== false
    && strpos($portal, 'if (!$page) {') !== false
    && strpos($portal, "set_query_var('hc_page',") !== false,
    'Support Agent route fallback prevents stale rewrite rules and WordPress canonical redirects from sending refreshes to the homepage'
);
hc_v151_check(
    strpos($main, "function hc_platform_v0156_agent_routes_migration()") !== false
    && strpos($main, "hc_platform_v0156_agent_routes_flushed") !== false
    && strpos($main, "add_action('init', 'hc_platform_v0156_agent_routes_migration', 10000)") !== false,
    'v0.1.56 performs a one-time rewrite flush for existing Agent Desk installations'
);
hc_v151_check(
    strpos($portal, 'messageWithinGroup(a,b)') !== false
    && strpos($portal, 'hck-admin-msg.is-grouped .hck-admin-msg-head') !== false
    && strpos($portal, 'hck-admin-msg.is-grouped > .hck-admin-msg-avatar') !== false
    && strpos($portal, "cls==='agent'?") !== false
    && strpos($portal, 'fa-solid fa-headset') !== false,
    'consecutive messages hide repeated sender details and first human-agent messages use the same headset avatar as HCK'
);
hc_v151_check(
    strpos($portal, 'function shortMessageTime(value)') !== false
    && strpos($portal, 'class="hc-message-meta-time" aria-hidden="true"') !== false,
    'every HelpCenter agent message renders its own compact timestamp inside the bubble, including grouped messages'
);
hc_v151_check(
    strpos($portal, "fragment.querySelectorAll?.('.hc-message-meta-time,.hck-msg-time')") !== false
    && strpos($portal, "event.clipboardData.setData('text/plain',plain)") !== false
    && strpos($agent_chat_style, '.hc-message-meta-time{') !== false
    && strpos($agent_chat_style, 'user-select:none!important') !== false,
    'HelpCenter bubble timestamps are excluded from text selection and copied message content'
);
hc_v151_check(
    strpos($agent_chat_style, 'background:#2878d0!important') !== false
    && strpos($agent_chat_style, 'background:#e5f6eb!important') !== false
    && strpos($agent_chat_style, 'color:#174b2d!important') !== false
    && strpos($agent_chat_style, 'border-color:#1f6fc6!important') !== false
    && strpos($agent_chat_style, '.msg.hck-admin-msg.is-grouped .hck-admin-msg-head') !== false,
    'HelpCenter Agent Desk uses the HCK ticket blue/green palette and hides repeated sender headers'
);
hc_v151_check(
    strpos($portal, 'loading="eager" decoding="async" referrerpolicy="same-origin"') !== false
    && strpos($portal, 'data-hc-retry-image') !== false
    && strpos($agent_chat_style, 'mix-blend-mode:normal!important') !== false,
    'HelpCenter image attachments load directly, avoid forced blending, and show a retry state when preview fails'
);
$signed_agent_access_start = strpos($live, 'private static function can_view_signed_agent_attachment(');
$signed_agent_access_end = $signed_agent_access_start === false ? false : strpos($live, 'private static function verify_preview_signature(', $signed_agent_access_start);
$signed_agent_access = ($signed_agent_access_start !== false && $signed_agent_access_end !== false)
    ? substr($live, $signed_agent_access_start, $signed_agent_access_end - $signed_agent_access_start) : '';
hc_v151_check(
    strpos($live, 'm.sender_type,t.status,t.assigned_agent_id,t.closed_by_agent_id') !== false
    && strpos($signed_agent_access, 'assigned_agent_id??0') !== false
    && strpos($signed_agent_access, 'closed_by_agent_id??0') !== false
    && strpos($signed_agent_access, 'hck_is_supervisor_user($viewer_id)') !== false
    && strpos($signed_agent_access, 'user_has_helpcenter_access($viewer_id,false)') !== false,
    'HelpCenter attachment previews recheck assigned, own-closed, supervisor and current staff permissions before serving files'
);
hc_v151_check(
    strpos($live, 'if (strpos($mime, \'image/\') !== 0) header(\'Content-Security-Policy:') !== false
    && strpos($live, 'r2_bytes ===') !== false
    && strpos($live, 'is_numeric($content_length)') !== false
    && strpos($live, 'header(\'Content-Length: \' . (int)$content_length)') !== false
    && strpos($live, '$expected_size > 0') !== false,
    'image preview responses avoid document sandbox CSP and reject empty or size-mismatched local/R2 payloads'
);

hc_v151_check(
    strpos($portal, "let rawMessageContent=String(m.content||m.message||m.body||m.text||'')") !== false
    && strpos($portal, 'class="hck-admin-msg-body hc-agent-bubble"') !== false
    && strpos($portal, 'class="hc-agent-message-text"') !== false
    && strpos($agent_chat_style, '.hc-agent-bubble{') !== false
    && strpos($agent_chat_style, '.hc-agent-message-text{') !== false,
    'HelpCenter Agent Desk bubbles use dedicated non-generic classes and accept content/message/body/text payload variants'
);

hc_v151_check(
    strpos($ajax, 'function hck_resolve_imported_helpcenter_message_content($msg)') !== false
    && strpos($ajax, 'SELECT hc_ticket_id FROM {$links} WHERE hck_ticket_id=%d') !== false
    && strpos($ajax, 'FROM {$ai_table} ai_message') !== false
    && strpos($ajax, 'FROM {$source_table} WHERE ticket_id=%d AND id=%d') !== false
    && strpos($ajax, '$message_body = hck_resolve_imported_helpcenter_message_content($msg);') !== false,
    'HCK Loading message/empty imported bodies resolve only through the linked HelpCenter source-message ID'
);

hc_v151_check(
    strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg .hck-admin-msg-files .hck-file-link *{color:#40536b!important;') !== false
    && strpos($admin_css, '-webkit-text-fill-color:#40536b!important') !== false,
    'HCK attachment chips keep readable dark labels inside white cards even in blue customer bubbles'
);

hc_v151_check(
    strpos($portal, 'Message content was not returned by the server.') !== false
    && strpos($portal, "String(m.content||m.message||m.body||m.text||'')") !== false,
    'Missing Agent Desk message text is explicit rather than silently rendering an empty bubble'
);

echo "All v0.1.56 HelpCenter Agent Desk, HCK timestamp and refresh-route checks passed.\\n";
