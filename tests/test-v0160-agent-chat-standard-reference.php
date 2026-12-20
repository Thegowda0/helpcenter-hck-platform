<?php
/**
 * Regression coverage for the uploaded chat-standard.html design mapping.
 * Run: php tests/test-v0160-agent-chat-standard-reference.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$chatCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-chat-standard.css');
$typeCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-platform-typography.css');
$bootstrap = (string) file_get_contents($root . 'helpcenter/helpcenter.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0160_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0160_check(strpos($portal, 'id="hc-agent-chat-standard-css"') !== false, 'Agent Desk loads the dedicated chat-standard stylesheet');
hc_v0160_check(strpos($portal, 'id="hc-platform-typography-css"') !== false, 'Agent Desk loads the shared Inter typography stylesheet');
hc_v0160_check(strpos($chatCss, 'rgba(255,255,255,.92)') !== false, 'customer message bubble uses the reference glass-white gradient');
hc_v0160_check(strpos($chatCss, 'rgba(59,130,246,.92)') !== false && strpos($chatCss, '.msg.hck-admin-msg.agent') !== false, 'agent bubbles use the blue-violet reference gradient and actual agent role class');
hc_v0160_check(strpos($chatCss, 'rgba(224,242,254,.95)') !== false && strpos($chatCss, '.msg.ai') !== false, 'AI messages keep the distinct cyan reference treatment');
hc_v0160_check(strpos($chatCss, 'rgba(254,243,199,.95)') !== false && strpos($chatCss, '.hck-admin-msg-internal') !== false, 'private notes keep the amber reference treatment');
hc_v0160_check(strpos($chatCss, 'rgba(15,26,46,.06)') !== false && strpos($chatCss, '.hck-admin-system-msg') !== false, 'system events remain centered compact pills');
hc_v0160_check(strpos($chatCss, '.hc-compose-toolbar-legacy') !== false && strpos($chatCss, 'textarea#replyText') !== false, 'existing reply/private-note composer receives the glass reference styling');
hc_v0160_check(strpos($chatCss, '@media(max-width:760px)') !== false && strpos($chatCss, '@media(max-width:480px)') !== false, 'chat layout includes tablet/mobile and small-phone breakpoints');
$mainHasDisplay = preg_match('/body \.layout\.ticket-mode \.main\s*\{([^}]*)\}/s', $chatCss, $mainMatch) && strpos($mainMatch[1], 'display:') !== false;
hc_v0160_check(!$mainHasDisplay, 'chat styling does not override mobile inbox/chat visibility');
hc_v0160_check(strpos($chatCss, '#workspace.hidden{display:none!important}') !== false, 'hidden workspace state remains respected');
hc_v0160_check(strpos($typeCss, "'Inter'") !== false && strpos($typeCss, '--hc-platform-font-family') !== false, 'shared typography stylesheet defines Inter for site text');
hc_v0160_check(strpos($bootstrap, "add_action('wp_enqueue_scripts', 'hc_platform_enqueue_typography', 1001)") !== false && strpos($bootstrap, "add_action('admin_enqueue_scripts', 'hc_platform_enqueue_typography', 1001)") !== false, 'Inter typography loads site-wide and in WordPress admin');
hc_v0160_check(strpos($portal, 'function messageHTML(m,previous)') !== false, 'real transcript renderer remains in use');
hc_v0160_check(strpos($portal, 'function connectHckAgentRealtime(ticketId)') !== false, 'HCK Ably realtime connection handler remains present');
hc_v0160_check(strpos($portal, 'function sendHckAgentMessage(entry)') !== false, 'HCK agent message persistence handler remains present');
hc_v0160_check(strpos($portal, 'function submitPrivateNote(text)') !== false, 'private-note persistence handler remains present');
hc_v0160_check(strpos($portal, 'function appendUnique(') !== false, 'message deduplication path remains present');
hc_v0160_check(strpos($portal, 'var stagedAgentFiles=[]') !== false && strpos($portal, 'agentUploadXhr') !== false, 'existing attachment upload path remains present');
hc_v0160_check(preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1], 'plugin version header and updater constant match current release 0.1.83');
hc_v0160_check(strpos($portal, 'Alex Johnson') === false && strpos($portal, 'John Doe') === false, 'reference sample names and demo conversation were not copied into production');

echo "All chat-standard Agent Desk regression checks passed.\n";
