<?php
/**
 * Regression checks for Agent Desk sender grouping, customer palette and premium actions.
 * Run: php tests/test-v0161-agent-dashboard-polish.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$chatCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-chat-standard.css');
$polishCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-polish.css');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0161_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0161_check(strpos($portal, 'id="hc-agent-dashboard-polish-css"') !== false, 'premium Agent Desk colour stylesheet is loaded');
hc_v0161_check(strpos($portal, 'function refreshAgentTranscriptGrouping()') !== false, 'transcript grouping is recomputed from actual ordered DOM rows');
hc_v0161_check(strpos($portal, '(bt-at)<=300000') !== false, 'same sender grouping includes the inclusive five-minute boundary');
hc_v0161_check(strpos($portal, "node.classList.toggle('is-grouped',grouped)") !== false, 'grouping toggles the production is-grouped row class');
hc_v0161_check(strpos($portal, 'refreshAgentTranscriptGrouping();') !== false, 'history/realtime paths invoke transcript regrouping');
hc_v0161_check(strpos($portal, "box.insertAdjacentHTML('afterbegin',messageHTML(message,null));}refreshAgentTranscriptGrouping();") !== false, 'older-history prepends regroup after the full batch is inserted');
hc_v0161_check(strpos($portal, "refreshAgentTranscriptGrouping();let liveMessages=$('#messages')") !== false, 'live HelpCenter conversation history also regroups');
hc_v0161_check(strpos($chatCss, '.msg.initial-concern .hck-admin-msg-body.hc-agent-bubble{border-left:3px solid rgba(59,130,246,.42)') !== false, 'original customer concern remains on the white customer bubble');
hc_v0161_check(strpos($chatCss, '.msg.hck-admin-msg-customer .hc-agent-message-text *{color:#1e293b!important') !== false, 'customer message text is explicitly dark and readable');
hc_v0161_check(strpos($polishCss, '.inbox-stat:nth-child(1)') !== false && strpos($polishCss, '.inbox-stat:nth-child(2)') !== false && strpos($polishCss, '.inbox-stat:nth-child(3)') !== false, 'inbox metrics have separate accent colours');
hc_v0161_check(strpos($polishCss, '.hc-status-waiting_customer') !== false && strpos($polishCss, '.priority-dot.priority-urgent') !== false, 'ticket status and priority states are colour-coded');
hc_v0161_check(strpos($polishCss, '.chathead #claim') !== false && strpos($polishCss, '.chathead #close') !== false && strpos($polishCss, '.chathead #convertLiveToHck') !== false, 'claim, resolve and follow-up actions each have a distinct colour');
hc_v0161_check(strpos($polishCss, '.hc-context-icon:nth-child(6)') !== false && strpos($polishCss, '.hc-live-support-info-card') !== false, 'customer context navigation and support-state cards are accented');
hc_v0161_check(strpos($portal, "$('#refreshTickets')?.addEventListener('click'") !== false, 'refresh tickets action retains its event handler');
hc_v0161_check(strpos($portal, "$('#toggleInbox')?.addEventListener('click'") !== false, 'inbox drawer toggle retains its event handler');
hc_v0161_check(strpos($portal, "$('#toggleDetails')?.addEventListener('click'") !== false, 'customer details toggle retains its event handler');
hc_v0161_check(strpos($portal, "$('#convertLiveToHck')?.addEventListener('click'") !== false, 'follow-up action retains its confirmation and handler');
hc_v0161_check(strpos($portal, "$('#close').onclick=async()=>") !== false && strpos($portal, "$('#claim').onclick=async()=>") !== false, 'resolve and claim actions retain their handlers');
hc_v0161_check(strpos($portal, "$('#availability').onclick=async()=>") !== false, 'agent availability control retains its save handler');
hc_v0161_check(preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1], 'plugin header and updater constant match current release');

echo "All Agent Desk polish and sender grouping checks passed.\n";
