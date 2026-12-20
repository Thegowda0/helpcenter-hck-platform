<?php
/**
 * Regression checks for the reference-led Agent Desk dashboard refresh.
 * Run: php tests/test-v0158-agent-dashboard-reference-design.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');

function hc_v0158_check($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$marker = '<style id="hc-agent-dashboard-reference-design-v0158">';
$start = strpos($portal, $marker);
$end = $start !== false ? strpos($portal, '</style>', $start) : false;
$style = ($start !== false && $end !== false) ? substr($portal, $start, $end - $start) : '';

hc_v0158_check($style !== '', 'reference-led dashboard style is present as a final isolated stylesheet');
hc_v0158_check(strpos($style, 'linear-gradient(105deg,#0d172b') !== false, 'dashboard header uses the reference dark navy treatment');
hc_v0158_check(strpos($style, 'grid-template-columns:minmax(282px,304px) minmax(0,1fr) minmax(315px,348px)') !== false, 'ticket workspace keeps inbox, conversation and customer context panels');
hc_v0158_check(strpos($style, 'body .layout.home-mode .side') !== false && strpos($style, 'body .home-metrics article') !== false, 'home dashboard and queue navigation are included in the refresh');
hc_v0158_check(strpos($style, 'background:#fff!important;color:#344054!important') !== false, 'customer messages retain the white bubble style');
hc_v0158_check(strpos($style, 'background:linear-gradient(135deg,#eaf0ff,#e3ecff)!important;color:#253b6d!important') !== false, 'agent messages use the blue-tinted bubble style');
hc_v0158_check(strpos($style, 'background:#fff6df!important;color:#79570c!important') !== false, 'private notes remain visually distinct');
hc_v0158_check(strpos($style, 'textarea#replyText') !== false && strpos($style, '#composer .hc-compose-toolbar-legacy') !== false, 'existing reply and private-note composer receives the new presentation');
hc_v0158_check(strpos($style, '.hc-context-heading') !== false && strpos($style, '.hc-right-section') !== false, 'existing customer context sections receive the new panel treatment');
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
