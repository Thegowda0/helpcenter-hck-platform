<?php
/**
 * Static audit checks for Agent Desk controls and notification preview behaviour.
 * Run: php tests/test-v0162-agent-action-audit.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$push = (string) file_get_contents($root . 'helpcenter/assets/js/hc-web-push.js');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0162_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0162_check(strpos($portal, "testSound.addEventListener('click'") !== false, 'test ticket sound button has a real click handler');
hc_v0162_check(strpos($portal, 'function playAgentAlert(name,preview)') !== false && strpos($portal, '(!preview&&agentAlertMuted)') !== false, 'explicit sound preview can bypass local mute without changing the mute setting');
hc_v0162_check(strpos($portal, 'testSound.disabled=true') !== false && strpos($portal, 'testSound.title=') !== false, 'test preview visibly disables when sound is blocked by administrator policy');
hc_v0162_check(strpos($portal, 'agentAlertPrefs.volume<=0') !== false && strpos($portal, 'Set the volume above 0 to hear the test sound.') !== false, 'zero-volume preview explains why no sound can be heard');
hc_v0162_check(strpos($portal, "status.textContent=agentAlertMuted?'Previewing the administrator-selected sound. Incoming alerts remain muted.':'Playing the administrator-selected sound.'") !== false, 'preview reports that routine alerts stay muted');
hc_v0162_check(strpos($portal, "wrap.querySelector('#hcAgentCloseAlerts').addEventListener('click'") !== false, 'notification panel close button works');
hc_v0162_check(strpos($push, "e.target.closest('[data-hc-enable-push]')") !== false, 'browser notification button is handled by the shared push permission controller');
hc_v0162_check(strpos($portal, "emailSend?.addEventListener('click'") !== false, 'send follow-up email button has a real send handler');
hc_v0162_check(strpos($portal, "const action=$('#handoffContinue');if(action){action.onclick=") !== false, 'follow-up continue button has a real action');
hc_v0162_check(strpos($portal, "$('#saveTicketMeta')?.addEventListener('click'") !== false, 'ticket metadata save action is bound');
hc_v0162_check(strpos($portal, "$('#assignTicket')?.addEventListener('click'") !== false, 'ticket reassignment action is bound');
hc_v0162_check(strpos($portal, "$('#generateSummary')?.addEventListener('click'") !== false, 'AI summary generation action is bound');
hc_v0162_check(strpos($portal, "$('#saveCustomerDetails')?.addEventListener('click'") !== false, 'customer save action is bound');
hc_v0162_check(strpos($portal, "$('#createSideConversation')?.addEventListener('click'") !== false, 'side conversation creation action is bound');
hc_v0162_check(strpos($portal, "document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(button=>button.addEventListener('click'") !== false && strpos($portal, "setContextView(button.dataset.contextView)") !== false, 'customer context navigation buttons use direct per-button listeners');
hc_v0162_check(preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1], 'plugin header and updater constant match current release');

echo "All Agent Desk action-audit checks passed.\n";
