<?php
/**
 * Regression checks for the approved Agent Desk chat design.
 * Run: php tests/test-v0157-agent-chat-approved-design.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
function hc_v0157_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}
$start = strpos($portal, '<style id="hc-agent-chat-approved-design-v0157">');
$end = $start !== false ? strpos($portal, '</style>', $start) : false;
$style = ($start !== false && $end !== false) ? substr($portal, $start, $end - $start) : '';
hc_v0157_check($style !== '', 'approved chat design is present in its isolated final style block');
hc_v0157_check(strpos($style, 'grid-template-columns:minmax(270px,300px) minmax(0,1fr) minmax(285px,330px)') !== false, 'desktop chat keeps the inbox, conversation and customer-context panels');
hc_v0157_check(strpos($style, 'background:#fff!important;color:#344054!important') !== false, 'customer messages use the approved white bubble palette');
hc_v0157_check(strpos($style, 'background:#e9f0ff!important;color:#253b6d!important') !== false, 'agent messages use the approved pale-blue bubble palette');
hc_v0157_check(strpos($style, 'background:#fff6df!important;color:#79570c!important') !== false, 'private notes remain visually distinct in warm yellow');
hc_v0157_check(strpos($style, '#composer .hc-compose-toolbar-legacy') !== false && strpos($style, 'textarea#replyText') !== false, 'reply/private-note composer controls receive the approved visual treatment');
hc_v0157_check(strpos($style, '@media(max-width:760px)') !== false, 'mobile chat layout has dedicated responsive overrides');
hc_v0157_check(strpos($portal, 'function connectHckAgentRealtime(ticketId)') !== false, 'HCK Ably realtime connection handler remains present');
hc_v0157_check(strpos($portal, 'function sendHckAgentMessage(entry)') !== false, 'HCK agent reply persistence handler remains present');
hc_v0157_check(strpos($portal, 'function submitPrivateNote(text)') !== false, 'private-note persistence handler remains present');
hc_v0157_check(strpos($portal, 'function appendUnique(') !== false, 'message deduplication path remains present');
hc_v0157_check(strpos($portal, 'var stagedAgentFiles=[]') !== false && strpos($portal, 'agentUploadXhr') !== false, 'existing staged attachment upload path remains present');
echo "All approved Agent Desk chat UI regression checks passed.\n";
