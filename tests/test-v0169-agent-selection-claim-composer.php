<?php
/**
 * v0.1.75 Agent Desk ticket selection, Claim and compact composer regression audit.
 * Run: php tests/test-v0169-agent-selection-claim-composer.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');
$live = (string) file_get_contents($root . 'helpcenter/class-hc-live-support.php');

function hc_v0169_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0169_check(
    strpos($portal, 'function syncSelectedTicketCard(ticketId=active)') !== false
    && strpos($portal, 'active=id;syncSelectedTicketCard(id);') !== false
    && strpos($portal, 'updateRelativeTimes();syncSelectedTicketCard(active);') !== false
    && strpos($portal, 'syncSelectedTicketCard(0)') !== false,
    'left inbox and home cards follow the selected ticket immediately and after refresh'
);

hc_v0169_check(
    strpos($portal, "button[hidden]") !== false
    && strpos($portal, "$('#claim').dataset.canClaim=canReopen?'1':'0';$('#claim').hidden=!canReopen;$('#claim').disabled=!canReopen;") !== false
    && strpos($portal, "claimButton.dataset.canClaim!=='1'||Number(claimButton.dataset.ticketId)!==ticketId") !== false
    && strpos($portal, "$('#claim').dataset.canClaim='0'") !== false,
    'standard Claim stays hidden/disabled unless the server authorizes reopening this exact ticket'
);

hc_v0169_check(
    strpos($portal, 'hcAgentVisibleSend') === false
    && strpos($portal, 'hc-agent-visible-send-row') === false
    && strpos($portal, "if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing)") !== false,
    'redundant visible Send reply footer is removed while Enter-to-send remains'
);

hc_v0169_check(
    strpos($portal, 'max-height:26dvh!important') !== false
    && strpos($portal, 'min-height:24px!important') !== false
    && strpos($portal, 'min-height:44px!important') !== false
    && strpos($portal, 'grid-template-columns:auto auto minmax(0,1fr) auto!important') !== false,
    'composer height and mode buttons are compact and the ticket header is aligned'
);

hc_v0169_check(
    strpos($portal, 'hck-msg-time msg-time') === false
    && strpos($portal, "String(d.getSeconds()).padStart(2,'0')") !== false
    && strpos($portal, 'hc-message-meta-time') !== false,
    'message timestamps appear once under the bubble and include seconds'
);

$note_start = strpos($portal, 'public static function workspace_note()');
$note_end = strpos($portal, 'public static function workspace_note_edit()', $note_start);
$note_method = ($note_start !== false && $note_end !== false) ? substr($portal, $note_start, $note_end - $note_start) : '';
hc_v0169_check(
    $note_method !== ''
    && strpos($note_method, '$wpdb->insert($t[\'notes\']') !== false
    && strpos($note_method, 'HC_Live_Support::insert_message(') !== false
    && strpos($note_method, "'internal_note',") !== false
    && strpos($note_method, "'message_data'=>array(") !== false
    && strpos($note_method, "'message'=>") !== false,
    'private note is committed to the internal-notes panel and HelpCenter chat transcript'
);

hc_v0169_check(
    strpos($note_method, "HC_Realtime::enqueue_ticket_event(\$ticket_id,'ticket.updated',0)") !== false
    && strpos($note_method, "HC_Realtime::enqueue_ticket_event(\$ticket_id,'ticket.updated',0)") < strpos($note_method, "if(\$wpdb->query('COMMIT')===false)")
    && strpos($note_method, 'HC_Realtime::schedule_outbox_flush()') > strpos($note_method, "if(\$wpdb->query('COMMIT')===false)")
    && strpos($note_method, "publish_ticket_event(\$ticket_id,'message.created'") === false
    && strpos($live, "sender_type<>'internal_note'") !== false,
    'private-note realtime uses a content-free transactional invalidation after commit and customer transcript queries filter internal rows'
);
hc_v0169_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and updater version match v0.1.75'
);

echo "All v0.1.75 Agent Desk regression checks passed.\n";
