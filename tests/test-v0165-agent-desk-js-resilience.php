<?php
/**
 * current release regression checks for Agent Desk JS event and AJAX resilience.
 * Run: php tests/test-v0165-agent-desk-js-resilience.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0165_check($ok, $label) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    echo "PASS: {$label}\n";
}

hc_v0165_check(
    strpos($portal, "document.querySelectorAll('.tabs .tab[data-tab]').forEach(button=>button.addEventListener('click'") !== false
    && strpos($portal, "One capture-phase dispatcher owns workspace switching controls") === false,
    'queue switching uses a direct listener on each static queue button'
);
hc_v0165_check(
    strpos($portal, "document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(button=>button.addEventListener('click'") !== false
    && strpos($portal, "document.querySelectorAll('#composer [data-compose-mode]').forEach(button=>button.addEventListener('click'") !== false
    && strpos($portal, "target.closest('#hcContextIcons [data-context-view]')") === false
    && strpos($portal, "target.closest('#composer [data-compose-mode]')") === false,
    'context and Reply/Private Note switches are wired directly to their static buttons'
);
hc_v0165_check(
    strpos($portal, "add_action('wp_ajax_hc_agent_refresh_nonce', array(__CLASS__,'refresh_nonce'))") !== false
    && strpos($portal, 'public static function refresh_nonce()') !== false
    && strpos($portal, "wp_create_nonce('hc_agent_portal')") !== false
    && strpos($portal, "wp_create_nonce('hck_nonce')") !== false,
    'authenticated nonce refresh endpoint issues both HelpCenter and HCK tokens'
);
hc_v0165_check(
    strpos($portal, 'const isNonceFailure=(response,raw=') !== false
    && strpos($portal, "String(raw).trim()==='-1'") !== false
    && strpos($portal, 'await refreshPortalNonces();return post(action,data,false);') !== false
    && strpos($portal, 'await refreshPortalNonces();return postHck(action,data,false);') !== false
    && strpos($portal, 'let nonceRefreshPromise=null;') !== false,
    'both AJAX clients refresh expired nonces once and coalesce concurrent refresh attempts'
);
hc_v0165_check(
    strpos($portal, 'function agentCanTakeHckTicket(data)') !== false
    && strpos($portal, 'const canTakeTicket=agentCanTakeHckTicket(d)') !== false
    && strpos($portal, "\$can_claim=(\$agent_id===0 && absint(\$ticket->agent_id??0)===0 && absint(\$ticket->assigned_to??0)===0") !== false,
    'HCK Take ticket requires server-confirmed unassigned state and no current-agent ownership'
);
hc_v0165_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and runtime updater version match current release'
);

echo "All current release Agent Desk JavaScript resilience checks passed.\n";
