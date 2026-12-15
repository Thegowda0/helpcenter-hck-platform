<?php
/**
 * v0.1.59 regression checks: exact reference dashboard copy and responsive mapping.
 * Run: php tests/test-v0159-reference-dashboard-copy.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$css = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-reference.css');
$main = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0159_check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0159_check(strpos($css, '--bg-app: #eef2f9') !== false, 'reference background tokens are copied');
hc_v0159_check(strpos($css, '--bg-panel: rgba(255, 255, 255, 0.72)') !== false, 'reference glass-panel opacity is copied');
hc_v0159_check(strpos($css, 'radial-gradient(circle at 0% 0%, #e0e8ff') !== false, 'reference multi-colour radial page background is copied');
hc_v0159_check(strpos($css, 'linear-gradient(135deg, rgba(59,130,246,0.92), rgba(99,102,241,0.88))') !== false, 'reference blue-violet agent bubble gradient is preserved');
hc_v0159_check(strpos($css, 'rgba(191,219,254,0.7)') !== false && strpos($css, 'rgba(251,191,36,0.5)') !== false, 'customer and private-note reference treatments are preserved');
hc_v0159_check(strpos($css, 'grid-template-columns: 304px 1fr 348px') !== false, 'reference three-column desktop proportions are preserved');
hc_v0159_check(strpos($css, '.layout.ticket-mode #messages .msg.hck-admin-msg-admin') !== false, 'reference message layout maps to the real Agent Desk renderer');
hc_v0159_check(strpos($css, '.layout.ticket-mode .hc-compose-toolbar-legacy') !== false && strpos($css, '.layout.ticket-mode .compose textarea#replyText') !== false, 'reference composer styling maps to the real reply/private-note composer');
hc_v0159_check(strpos($css, '.layout.ticket-mode .hc-context-icons') !== false && strpos($css, '.layout.ticket-mode .hc-right-section') !== false, 'reference details panel maps to the real customer context');
hc_v0159_check(strpos($css, '@media(max-width:1200px)') !== false, 'reference tablet breakpoint is preserved');
hc_v0159_check(strpos($css, '@media(max-width:760px)') !== false, 'reference mobile inbox/chat breakpoint is preserved');
hc_v0159_check(strpos($css, '@media(max-width:480px)') !== false, 'reference small-mobile breakpoint is preserved');
hc_v0159_check(strpos($css, '.layout.ticket-mode.open .side') !== false && strpos($css, '.layout.ticket-mode.open .main') !== false, 'mobile navigation switches between live inbox and conversation');

$marker = 'id="hc-agent-dashboard-reference-css"';
hc_v0159_check(strpos($portal, $marker) !== false, 'new reference stylesheet is linked by the agent portal');
hc_v0159_check(strpos($portal, 'hc-agent-dashboard-reference-design-v0158') === false, 'older approximate dashboard skin is removed from the final CSS cascade');
$layout = strpos($portal, '<div class="layout home-mode" id="layout">');
$side = strpos($portal, '<aside class="side">', $layout);
$form = strpos($portal, '<form class="hc-global-search" id="hcGlobalSearchForm"', $side);
$list = strpos($portal, '<div class="list" id="tickets">', $form);
$sideEnd = strpos($portal, '</aside>', $side);
hc_v0159_check($layout !== false && $side !== false && $form > $side && $list > $form && $form < $sideEnd, 'existing unified search form is placed inside the live inbox sidebar');
hc_v0159_check(substr_count($portal, 'id="hcGlobalSearchForm"') === 1, 'the original global search form is retained exactly once');
hc_v0159_check(strpos($portal, 'function renderList(rows') !== false, 'live ticket list renderer remains present');
hc_v0159_check(strpos($portal, 'function appendUnique(') !== false, 'message de-duplication remains present');
hc_v0159_check(strpos($portal, 'function submitPrivateNote(text)') !== false, 'private-note persistence remains present');
hc_v0159_check(strpos($portal, 'function sendHckAgentMessage(entry)') !== false, 'HCK reply persistence remains present');
hc_v0159_check(strpos($portal, 'function connectHckAgentRealtime(ticketId)') !== false, 'Ably realtime connection remains present');
hc_v0159_check(strpos($portal, 'var stagedAgentFiles=[]') !== false && strpos($portal, 'agentUploadXhr') !== false, 'attachment staging and upload remain present');
hc_v0159_check(strpos($main, "* Version: 0.1.59") !== false && strpos($main, "'HC_PLATFORM_VERSION', '0.1.59'") !== false, 'plugin header/runtime versions are aligned at 0.1.59');
hc_v0159_check(strpos($portal, 'Alex Johnson') === false && strpos($portal, 'Ticket closed (demo)') === false, 'the demo data and demo-only actions are not imported');

echo "All v0.1.59 reference dashboard and responsive checks passed.\n";
