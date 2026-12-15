<?php
/**
 * Regression checks for the approved Agent Desk chat design, now mapped to
 * the exact supplied reference stylesheet.
 * Run: php tests/test-v0157-agent-chat-approved-design.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$style = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-reference.css');

function hc_v0157_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0157_check($style !== '', 'reference dashboard stylesheet is present and loaded as an asset');
hc_v0157_check(strpos($portal, 'id="hc-agent-dashboard-reference-css"') !== false, 'agent portal loads the final reference stylesheet after legacy styles');
hc_v0157_check(strpos($style, 'grid-template-columns: 304px 1fr 348px') !== false || strpos($style, 'grid-template-columns:304px minmax(0,1fr) 348px') !== false, 'desktop chat keeps inbox, conversation and customer-context panels');
hc_v0157_check(strpos($style, 'linear-gradient(135deg,rgba(255,255,255,.92),rgba(248,250,255,.85))') !== false, 'customer messages use the reference white glass bubble');
hc_v0157_check(strpos($style, 'linear-gradient(135deg,rgba(59,130,246,.92),rgba(99,102,241,.88))') !== false, 'agent messages use the reference blue-violet bubble');
hc_v0157_check(strpos($style, 'linear-gradient(135deg,rgba(254,243,199,.95),rgba(253,230,138,.85))') !== false, 'private notes use the reference amber bubble');
hc_v0157_check(strpos($style, '.layout.ticket-mode .hc-compose-toolbar-legacy') !== false && strpos($style, '.compose textarea#replyText') !== false, 'reply/private-note composer receives the reference visual treatment');
hc_v0157_check(strpos($style, '@media(max-width:760px)') !== false, 'mobile chat layout has dedicated responsive overrides');
hc_v0157_check(strpos($portal, 'function connectHckAgentRealtime(ticketId)') !== false, 'HCK Ably realtime connection handler remains present');
hc_v0157_check(strpos($portal, 'function sendHckAgentMessage(entry)') !== false, 'HCK agent reply persistence handler remains present');
hc_v0157_check(strpos($portal, 'function submitPrivateNote(text)') !== false, 'private-note persistence handler remains present');
hc_v0157_check(strpos($portal, 'function appendUnique(') !== false, 'message deduplication path remains present');
hc_v0157_check(strpos($portal, 'var stagedAgentFiles=[]') !== false && strpos($portal, 'agentUploadXhr') !== false, 'existing staged attachment upload path remains present');

echo "All approved Agent Desk chat UI regression checks passed.\n";
