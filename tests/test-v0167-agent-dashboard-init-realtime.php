<?php
/**
 * current release Agent Desk initialization and least-privilege Ably regression checks.
 * Run: php tests/test-v0167-agent-dashboard-init-realtime.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$realtime = (string) file_get_contents($root . 'helpcenter/class-hc-realtime.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0167_check($ok, $label) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}

$script = '';
if (preg_match_all('/<script\\b[^>]*>([\\s\\S]*?)<\\/script>/i', $portal, $matches)) {
    foreach ($matches[1] as $candidate) {
        if (strpos($candidate, 'function ensureAgentAlertSettings') !== false) {
            $script = $candidate;
            break;
        }
    }
}

hc_v0167_check(
    $script !== ''
    && strpos($script, "while(alertAnchor&&alertAnchor.parentNode!==header)alertAnchor=alertAnchor.parentNode;") !== false
    && strpos($script, "if(alertAnchor)header.insertBefore(host,alertAnchor);else header.appendChild(host);") !== false
    && strpos($script, "let alertTarget=host.parentNode;if(alertTarget&&alertTarget.isConnected&&!el.contains(host)&&!host.contains(el))alertTarget.insertBefore(el,host);") !== false,
    'notification settings only call insertBefore with a reference that belongs to the insertion parent'
);

hc_v0167_check(
    strpos($script, "Notification settings initialization failed; dashboard controls remain available.") !== false
    && strpos($script, 'renderAvailability();ensureAgentAlertSettings();document.addEventListener') !== false,
    'optional notification setup errors are caught before the rest of the dashboard initialization continues'
);

hc_v0167_check(
    strpos($realtime, '$can_publish_agent = ($ticket && !in_array((string)$ticket->status, array(\'closed\',\'archived\',\'converted\'), true) && ($admin_nonce_ok || (int)$ticket->assigned_agent_id === $uid));') !== false
    && strpos($realtime, '$capability[$reply_channel] = !empty($can_publish_agent) ? array(\'publish\', \'subscribe\') : array(\'subscribe\');') !== false,
    'only an administrator or the assigned agent on an active ticket receives reply-channel publish permission'
);

hc_v0167_check(
    substr_count($realtime, '$capability[$reply_channel] = !empty($can_publish_agent) ? array(\'publish\', \'subscribe\') : array(\'subscribe\');') === 1
    && strpos($realtime, '$capability[$reply_channel] = array(\'subscribe\');') !== false,
    'the publish grant is scoped to the authenticated agent-ticket path and customer reply subscriptions remain subscribe-only'
);

hc_v0167_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and runtime updater version match current release'
);

echo "All current release Agent Desk initialization and Ably checks passed.\n";
