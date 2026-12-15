<?php
/**
 * v0.1.67 regression checks for Agent Desk navigation and assignment-aware actions.
 * Run: php tests/test-v0164-agent-dashboard-controls.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0164_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$tab_binding = strpos($portal, "document.addEventListener('click',function(event){\n   const target=event.target");

hc_v0164_check(
    $tab_binding !== false && strpos($portal, "target.closest('.tabs .tab[data-tab]')") !== false
    && strpos($portal, "['assigned','created','closed'].includes(nextTab)") !== false
    && $tab_binding < strpos($portal, 'async function loadList(q,options={})'),
    'queue tabs use an early delegated click handler for nested labels and icons'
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
    strpos($portal, "const assignedAgentId=Number(t.assigned_agent_id||t.agent_id||t.assigned_to||0);") !== false
    && strpos($portal, "const canTakeTicket=!!d.can_claim&&!d.can_handle&&!assignedAgentId&&!hasNamedAssignee&&['open','in_progress','awaiting_reply'].includes(String(t.status||''));") !== false
    && strpos($portal, "AND (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)") !== false,
    'the HCK Claim control is hidden for assigned tickets and the atomic server claim requires both fields unassigned'
);
hc_v0164_check(
    strpos($plugin, '* Version: 0.1.67') !== false
    && strpos($plugin, "define('HC_PLATFORM_VERSION', '0.1.67')") !== false,
    'plugin header and updater version match v0.1.67'
);

echo "All v0.1.67 Agent Desk navigation and assignment-state checks passed.\n";
