<?php
/**
 * Regression checks for the reference-led Agent Desk dashboard refresh.
 * Run: php tests/test-v0158-agent-dashboard-reference-design.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$style = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-reference.css');

function hc_v0158_check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

hc_v0158_check($style !== '', 'reference dashboard styling is delivered as a dedicated final stylesheet');
hc_v0158_check(strpos($portal, 'id="hc-agent-dashboard-reference-css"') !== false, 'agent portal links the reference stylesheet');
hc_v0158_check(strpos($style, 'linear-gradient(90deg, #0b1424 0%, #12203a 50%, #0b1424 100%)') !== false, 'dashboard header uses the reference dark navy treatment');
hc_v0158_check(strpos($style, 'grid-template-columns: 304px 1fr 348px') !== false || strpos($style, 'grid-template-columns:304px minmax(0,1fr) 348px') !== false, 'ticket workspace keeps inbox, conversation and customer context panels');
hc_v0158_check(strpos($style, '.layout.home-mode .main') !== false && strpos($style, '.home-metrics article') !== false, 'home dashboard and queue navigation are included in the refresh');
hc_v0158_check(strpos($style, 'rgba(255,255,255,.92)') !== false, 'customer messages retain the reference white glass bubble');
hc_v0158_check(strpos($style, 'rgba(59,130,246,.92)') !== false, 'agent messages use the reference saturated blue-violet treatment');
hc_v0158_check(strpos($style, 'rgba(254,243,199,.95)') !== false, 'private notes remain visually distinct');
hc_v0158_check(strpos($style, 'textarea#replyText') !== false && strpos($style, '.hc-compose-toolbar-legacy') !== false, 'existing reply and private-note composer receives the reference presentation');
hc_v0158_check(strpos($style, '.hc-context-heading') !== false && strpos($style, '.hc-right-section') !== false, 'existing customer context sections receive the reference panel treatment');
hc_v0158_check(strpos($style, '@media(max-width:760px)') !== false, 'mobile workspace retains dedicated responsive overrides');

hc_v0158_check(strpos($portal, 'id="layout"') !== false, 'real Agent Desk layout remains present');
hc_v0158_check(strpos($portal, 'id="tickets"') !== false, 'real ticket list container remains present');
hc_v0158_check(strpos($portal, 'id="messages"') !== false, 'real transcript container remains present');
hc_v0158_check(strpos($portal, 'id="composer"') !== false, 'real message composer remains present');
hc_v0158_check(strpos($portal, 'id="hcContextContent"') !== false, 'real customer context container remains present');
hc_v0158_check(strpos($portal, 'function appendUnique(') !== false, 'message deduplication implementation remains present');
hc_v0158_check(strpos($portal, 'function submitPrivateNote(text)') !== false, 'private-note persistence implementation remains present');
hc_v0158_check(strpos($portal, 'function sendHckAgentMessage(entry)') !== false, 'HCK ticket reply persistence implementation remains present');
hc_v0158_check(strpos($portal, 'var stagedAgentFiles=[]') !== false && strpos($portal, 'agentUploadXhr') !== false, 'existing attachment upload implementation remains present');
hc_v0158_check(strpos($portal, 'function connectHckAgentRealtime(ticketId)') !== false, 'HCK Ably connection implementation remains present');

hc_v0158_check(strpos($portal, 'Alex Johnson') === false, 'no hard-coded sample customer is introduced into the live dashboard');
hc_v0158_check(strpos($portal, 'Ticket closed (demo)') === false, 'no demo-only close action is introduced into the live dashboard');

echo "All reference-led Agent Desk dashboard checks passed.\n";
