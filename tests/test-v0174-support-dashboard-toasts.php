<?php
/**
 * Regression checks for Agent Desk warning/error visibility.
 * Run: php tests/test-v0174-support-dashboard-toasts.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$css = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-polish.css');
function hc_v0174_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}
hc_v0174_check(strpos($portal, 'function showAgentSystemToast(') !== false, 'a single shared system-toast renderer is available to dashboard actions');
hc_v0174_check(
    strpos($portal, "level==='error'?'alert':'status'") !== false
    && strpos($portal, "['success','info','warning','error']") !== false,
    'toasts expose accessible alert/status roles and explicit severity levels'
);
hc_v0174_check(
    strpos($portal, 'console[level]=function()') !== false
    && strpos($portal, "['warn','error'].forEach") !== false
    && strpos($portal, "level==='error'?'error':'warning'") !== false,
    'console warnings and errors become visible warning/error toasts while preserving browser logs'
);
hc_v0174_check(
    strpos($portal, "window.addEventListener('error'") !== false
    && strpos($portal, "window.addEventListener('unhandledrejection'") !== false,
    'uncaught JavaScript errors and unhandled promise rejections are surfaced'
);
hc_v0174_check(
    strpos($portal, "window.addEventListener('offline'") !== false
    && strpos($portal, "window.addEventListener('online'") !== false,
    'connection loss and recovery are visible to the signed-in agent'
);
hc_v0174_check(
    substr_count($portal, 'reportAgentApiFailure(action,json)') >= 3
    && substr_count($portal, 'reportAgentRequestFailure(action,error)') >= 3,
    'HelpCenter, HCK and multipart upload requests show server/network failures'
);
hc_v0174_check(
    strpos($portal, 'hc-agent-system-toast is-') !== false
    && strpos($portal, 'hcAgentToastDedupe') !== false
    && strpos($portal, 'host.children.length>=5') !== false,
    'system toasts are severity-classed, deduplicated and capped to avoid flooding the screen'
);
hc_v0174_check(
    strpos($portal, "heading.textContent=") !== false
    && strpos($portal, "body.textContent=") !== false,
    'diagnostic content is rendered as text rather than injected HTML'
);
hc_v0174_check(
    strpos($css, '.hc-agent-system-toast.is-success') !== false
    && strpos($css, '.hc-agent-system-toast.is-info') !== false
    && strpos($css, '.hc-agent-system-toast.is-warning') !== false
    && strpos($css, '.hc-agent-system-toast.is-error') !== false,
    'success, info, warning and error states each have distinct visual colors'
);
hc_v0174_check(
    strpos($portal, "showAgentSystemToast('warning','Attachment preview failed'") !== false,
    'failed attachment previews display a recoverable warning toast'
);
hc_v0174_check(
    strpos($portal, 'if(document.hidden){if(forceFull||liveConversationForceFullQueued)') !== false
    && strpos($portal, 'if(forceFull){liveConversationForceFullQueued=true;liveConversationRefreshQueued=true;}') !== false
    && strpos($portal, 'refreshLiveConversation(activeLive,true)') !== false,
    'full live-transcript refresh requests survive hidden tabs and failed refresh attempts'
);
echo "All v0.1.74 toast and live-refresh regression checks passed.\n";
