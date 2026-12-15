<?php
/**
 * v0.1.52 regression checks for actual chat transcript render paths.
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
hc_v151_check(strpos($ai, '#hc-ai-root#hc-ai-root.hc-ai-human-mode #hc-ai-panel #hc-ai-messages .hc-ai-msg.hc-ai-support-message.user:not(.hc-ai-agent-reply){') !== false, 'HelpCenter human customer blue rule overrides old human-mode CSS');
hc_v151_check(strpos($ai, '#hc-ai-root#hc-ai-root.hc-ai-human-mode #hc-ai-panel #hc-ai-messages .hc-ai-msg.hc-ai-agent-reply{') !== false, 'HelpCenter human-agent green rule overrides old human-mode CSS');
hc_v151_check(strpos($ai, "divider.textContent=hcFormatBubbleTime(item.raw)") !== false, 'HelpCenter chat inserts a long-gap divider');
hc_v151_check(strpos($ai, '.msg-meta:after{content:attr(data-time)!important;white-space:nowrap!important}') !== false, 'HelpCenter timestamp is rendered by a CSS pseudo-element');
hc_v151_check(strpos($portal, 'id="hc-agent-chat-v0151"') !== false, 'Agent Desk has final CSS after older styles');
hc_v151_check(strpos($portal, '.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-customer .hck-admin-msg-body') !== false, 'Agent Desk customer bubble is blue');
hc_v151_check(strpos($portal, '.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-body') !== false, 'Agent Desk agent bubble is green');
hc_v151_check(strpos($portal, 'data-time="\'+esc(timestamp)') !== false, 'Agent Desk timestamp has no visible text node');
hc_v151_check(strpos($portal, '5+ minute gap</div>') !== false, 'Agent Desk inserts a long-gap divider');
hc_v151_check(strpos($ajax, '$display_time = $created') !== false && strpos($ajax, 'data-time="\'.esc_attr($display_time)') !== false, 'HCK admin history uses a CSS-only timestamp attribute');
hc_v151_check(strpos($admin_js, "divider.textContent = '5+ minute gap'") !== false, 'HCK admin realtime view inserts long-gap dividers');
hc_v151_check(strpos($admin_js, "stamp.setAttribute('data-time'") !== false, 'HCK admin realtime timestamp has no visible text node');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-customer .hck-admin-msg-body{background:#2878d0') !== false, 'HCK admin customer bubbles are blue');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-admin .hck-admin-msg-body{background:#e5f6eb') !== false, 'HCK admin agent bubbles are green');
hc_v151_check(strpos($admin_css, '.hck-admin-body .hck-admin-thread .hck-admin-msg-avatar{width:32px') !== false, 'HCK admin avatar size is 32px');
hc_v151_check(strpos($customer_php, 'data-time="<?php echo esc_attr(wp_date') !== false, 'HCK customer historical timestamps are CSS-only');
hc_v151_check(strpos($customer_js, "time.setAttribute('data-time'") !== false, 'HCK customer realtime timestamp has no visible text node');
hc_v151_check(strpos($customer_js, "divider.textContent = '5+ minute gap'") !== false, 'HCK customer realtime view inserts long-gap dividers');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-customer .hck-admin-msg-body{background:#2878d0') !== false, 'HCK customer bubbles are blue');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-admin .hck-admin-msg-body{margin-left:auto!important;background:#e5f6eb') !== false, 'HCK customer agent bubbles are green');
hc_v151_check(strpos($customer_css, '.hck-page-view .hck-admin-thread .hck-admin-msg-avatar{width:32px') !== false, 'HCK customer avatar size is 32px');
echo "All v0.1.52 message render-path checks passed.\\n";
