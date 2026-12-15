<?php
/**
 * v0.1.65 regression checks for Agent Desk JS event and AJAX resilience.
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
    strpos($portal, "document.addEventListener('click',function(event){") !== false
    && strpos($portal, "target.closest('.tabs .tab[data-tab]')") !== false
    && strpos($portal, "},true);") !== false,
    'queue switching uses capture-phase delegated click handling'
);
hc_v0165_check(
    strpos($portal, "target.closest('#hcContextIcons [data-context-view]')") !== false
    && strpos($portal, "target.closest('#composer [data-compose-mode]')") !== false
    && strpos($portal, "document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(b=>b.addEventListener('click'") === false
    && strpos($portal, "document.querySelectorAll('[data-compose-mode]').forEach(b=>b.addEventListener('click'") === false,
    'context and Reply/Private Note switches share the delegated event path without duplicate listeners'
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
    strpos($portal, "const canTakeTicket=!!d.can_claim&&!d.can_handle&&!assignedAgentId&&!hasNamedAssignee") !== false
    && strpos($portal, "\\$can_claim=(\\$agent_id===0 && absint(\\$ticket->agent_id??0)===0 && absint(\\$ticket->assigned_to??0)===0") !== false,
    'HCK Take ticket requires server-confirmed unassigned state and no current-agent ownership'
);
hc_v0165_check(
    strpos($plugin, '* Version: 0.1.65') !== false
    && strpos($plugin, "define('HC_PLATFORM_VERSION', '0.1.65')") !== false,
    'plugin header and runtime updater version match v0.1.65'
);

echo "All v0.1.65 Agent Desk JavaScript resilience checks passed.\n";
