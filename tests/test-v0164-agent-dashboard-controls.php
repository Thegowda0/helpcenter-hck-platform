<?php
/**
 * current release regression checks for Agent Desk navigation and assignment-aware actions.
 * Run: php tests/test-v0164-agent-dashboard-controls.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');
$hck_ajax = (string) file_get_contents($root . 'hck-ticket/hck-ajax.php');

function hc_v0164_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$tab_binding = strpos($portal, "document.querySelectorAll('.tabs .tab[data-tab]').forEach(button=>button.addEventListener('click'");
$initial_boot = strpos($portal, 'renderAvailability();ensureAgentAlertSettings();');


hc_v0164_check(
    $tab_binding !== false && $initial_boot !== false
    && strpos($portal, "['assigned','created','closed'].includes(nextTab)") !== false
    && $tab_binding < $initial_boot,
    'queue buttons are wired directly before the dashboard performs its initial load'
);
hc_v0164_check(
    strpos($portal, "document.querySelectorAll('.tab').forEach(b=>{b.disabled=true;b.setAttribute('aria-busy','true')});") === false
    && strpos($portal, "document.querySelectorAll('.tab').forEach(b=>{b.disabled=false;b.removeAttribute('aria-busy')});") === false
    && strpos($portal, "document.querySelectorAll('.tab').forEach(b=>b.setAttribute('aria-busy','true'));") !== false,
    'queue tabs remain clickable while list requests are loading'
);
hc_v0164_check(
    strpos($portal, "const canReopen = d.ticket.status==='closed' && tab==='closed' && Number(d.ticket.closed_by_agent_id||0)===Number(HCAG.currentUserId||0);") !== false
    && strpos($portal, "Reopen ticket") !== false
    && strpos($portal, "'closed_by_agent_id'=>(int)(\$ticket->closed_by_agent_id??0)") !== false
    && strpos($portal, "d.ticket.status==='closed'&&tab==='closed'") === false,
    'closed assigned tickets use an ownership-checked Reopen action instead of a misleading Claim label'
);
hc_v0164_check(
    strpos($portal, "if(!\$agent_id) \$agent_id=absint(\$ticket->assigned_to??0);") !== false
    && strpos($portal, "\$can_claim=(\$agent_id===0 && absint(\$ticket->agent_id??0)===0 && absint(\$ticket->assigned_to??0)===0") !== false
    && strpos($portal, "'assigned_agent_id'=>\$agent_id,'agent_id'=>absint(\$ticket->agent_id??0),'assigned_to'=>absint(\$ticket->assigned_to??0)") !== false,
    'HCK claim eligibility reads and returns both legacy and current assignment columns'
);
hc_v0164_check(
    strpos($portal, "function agentCanTakeHckTicket(data)") !== false
    && strpos($portal, "const canTakeTicket=agentCanTakeHckTicket(d)") !== false
    && strpos($portal, "assigned=['assigned_agent_id','agent_id','assigned_to'].some(field=>Number(ticket[field]||0)>0)") !== false
    && strpos($portal, "hck_commit_agent_assignment(\$hck_id, \$uid, \$uid, false, false, true, false)") !== false
    && strpos($hck_ajax, "if (\$require_unassigned && \$old_agent_id !== 0)") !== false,
    'the HCK Claim control is hidden for assigned tickets and the server rechecks unassigned ownership inside the shared locked writer'
);
hc_v0164_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and updater version match current release'
);

echo "All current release Agent Desk navigation and assignment-state checks passed.\n";
