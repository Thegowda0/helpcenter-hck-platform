<?php
/**
 * current release Agent Desk functional-control regression audit.
 * Run: php tests/test-v0168-agent-controls-restore-and-races.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0168_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0168_check(
    strpos($portal, "document.querySelectorAll('.tabs .tab[data-tab]').forEach(button=>button.addEventListener('click'") !== false
    && strpos($portal, "document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(button=>button.addEventListener('click'") !== false
    && strpos($portal, "document.querySelectorAll('#composer [data-compose-mode]').forEach(button=>button.addEventListener('click'") !== false,
    'queue tabs, customer context tabs and Reply/Private Note buttons have direct listeners'
);

hc_v0168_check(
    strpos($portal, "One capture-phase dispatcher owns workspace switching controls") === false
    && strpos($portal, "target.closest('#composer [data-compose-mode]')") === false,
    'the shared capture-phase dispatcher no longer owns static workspace controls'
);

hc_v0168_check(
    strpos($portal, "if(!incremental)setComposerMode('reply')") !== false,
    'incremental transcript refreshes preserve the selected composer mode'
);

hc_v0168_check(
    strpos($portal, 'function agentCanTakeHckTicket(data)') !== false
    && strpos($portal, 'const canTakeTicket=agentCanTakeHckTicket(d)') !== false
    && strpos($portal, "assigned=['assigned_agent_id','agent_id','assigned_to'].some(field=>Number(ticket[field]||0)>0)") !== false,
    'HCK Claim visibility checks every supported assignment field and the server can_claim decision'
);

hc_v0168_check(
    strpos($portal, 'hckPreviousRequestSeq=0') !== false
    && strpos($portal, 'const requestGeneration=++hckPreviousRequestSeq;') !== false
    && strpos($portal, "post('hc_agent_hck_ticket',{ticket_id:requestedTicketId,current_hc_ticket_id:currentHcId})") !== false
    && strpos($portal, 'if(requestGeneration!==hckPreviousRequestSeq||Number(activeHck)!==requestedTicketId)return false;') !== false,
    'late HCK ticket responses are discarded instead of overwriting another selected ticket'
);

hc_v0168_check(
    strpos($portal, "$('#claim').hidden=true;$('#claim').disabled=true;$('#claim').dataset.canClaim='0';") !== false
    && strpos($portal, "b.dataset.canClaim!=='1'||Number(b.dataset.ticketId)!==ticketId") !== false,
    'Claim stays unavailable during ticket loading and its click handler checks the same selected ticket'
);

hc_v0168_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and updater version match current release'
);

echo "All current release Agent Desk control regression checks passed.\n";
