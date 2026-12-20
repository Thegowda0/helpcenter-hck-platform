<?php
/**
 * current release regression checks for responsive chat layout, live ticket controls and transcript roles.
 * Run: php tests/test-v0163-live-agent-workspace.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$chatCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-chat-standard.css');
$polishCss = (string) file_get_contents($root . 'helpcenter/assets/css/hc-agent-dashboard-polish.css');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0163_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

hc_v0163_check(strpos($portal, 'function activeSupportTicketId(){return Number(active||activeLive||0)||0;}') !== false, 'live and normal HelpCenter tickets resolve to one safe ticket id');
hc_v0163_check(strpos($portal, "if(activeLive&&!active){refreshLiveConversation(ticketId,forceFull);return;}") !== false && strpos($portal, 'async function refreshLiveConversation(id,forceFull=false)') !== false, 'realtime refresh routes standalone live conversations to the full/incremental live refresh endpoint and preserves forced reconciliation requests');
hc_v0163_check(strpos($portal, "$('#composer').classList.remove('hidden');$('#composer').removeAttribute('aria-hidden')") !== false, 'standalone live conversation shows the production reply composer');
hc_v0163_check(strpos($portal, "await loadWorkspaceExtras(activeLive,d.messages||[],t)") !== false, 'standalone live conversation loads private notes, side threads and metadata');
hc_v0163_check(strpos($portal, "post('hc_agent_workspace_note',{ticket_id:ticketId,note:text.trim()})") !== false, 'private note save uses the live-aware assigned ticket id');
hc_v0163_check(strpos($portal, "if(crmComposerMode!=='note'||activeHck)return") !== false, 'HelpCenter private-note capture does not steal HCK note/reply clicks');
hc_v0163_check(strpos($portal, "postHck('hck_admin_reply',{ticket_id:activeHck,message:text,internal:1})") !== false, 'private-note modal saves to HCK store when an HCK ticket is open');
hc_v0163_check(strpos($portal, "post('hc_agent_workspace_update',{ticket_id:ticketId,customer_name:name,customer_email:email})") !== false, 'customer edit save uses the assigned ticket id for normal and live mode');
hc_v0163_check(strpos($portal, "post('hc_agent_send_followup_email',{ticket_id:ticketId,subject,message})") !== false, 'follow-up email uses the active assigned conversation id');
hc_v0163_check(strpos($portal, "post('hc_agent_workspace_side_create',{ticket_id:ticketId,recipient_id,subject,message})") !== false, 'side conversation creation uses the active assigned conversation id');
hc_v0163_check(strpos($portal, "post('hc_agent_workspace_update',{ticket_id:ticketId,priority,ticket_status:") !== false, 'ticket metadata saves against the active assigned conversation id');
hc_v0163_check(strpos($portal, "post('hc_agent_summary',{ticket_id:ticketId})") !== false, 'AI summary generation supports standalone live tickets');
hc_v0163_check(strpos($portal, "post('hc_agent_transfer',{ticket_id:ticketId,agent_id:target})") !== false, 'reassignment supports standalone live tickets');
hc_v0163_check(strpos($portal, "fd.append('ticket_id',ticketId);fd.append('client_upload_id',uploadId);fd.append('file',file);") !== false, 'file staging sends the active live-aware ticket id with a stable per-file retry key');
hc_v0163_check(strpos($portal, "supportTicketId=activeSupportTicketId()") !== false && strpos($portal, "let ticketId=Number(supportTicketId)") !== false, 'reply and attachment send path supports activeLive');
hc_v0163_check(strpos($portal, 'hcAgentVisibleSend') === false && strpos($portal, 'hc-agent-visible-send-row') === false && strpos($portal, "$('#send').addEventListener('click'") !== false && strpos($portal, "if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing)") !== false, 'redundant visible Send button is removed while keyboard send keeps the production persistence handler');
hc_v0163_check(strpos($portal, 'hcAgentVisibleSend') === false && strpos($portal, "$('#send').classList.toggle('hc-private-send',crmComposerMode==='note')") !== false, 'Reply and Private Note modes update the canonical send controller without a duplicate footer');
hc_v0163_check(strpos($portal, "['ai','assistant','bot','chatbot','ai_assistant','ai-assistant']") !== false, 'AI assistant and bot sender variants are normalized');
hc_v0163_check(strpos($portal, "let senderKind=messageSenderType(m),cls=") !== false, 'transcript renderer uses normalized sender roles');
hc_v0163_check(strpos($portal, "5+ minute gap") === false, 'five-minute gap notification has been removed');
hc_v0163_check(strpos($polishCss, '#workspace:not(.hidden){') !== false && strpos($polishCss, 'width:100%!important;max-width:none!important;max-height:none!important;') !== false, 'conversation workspace expands to full center-column width');
hc_v0163_check(strpos($polishCss, '.msg.initial-concern .hck-admin-msg-body.hc-agent-bubble{') !== false && strpos($polishCss, 'background:linear-gradient(135deg,#f5f1ff 0%,#eef2ff 58%,#edf6ff 100%)') !== false, 'original customer concern has its own premium colour');
hc_v0163_check(strpos($polishCss, '.msg.ai{') !== false && strpos($polishCss, 'align-self:flex-end!important;flex-direction:row-reverse!important;') !== false, 'AI and bot replies are right-aligned');
hc_v0163_check(strpos($portal, 'max-height:26dvh!important') !== false && strpos($portal, 'min-height:24px!important') !== false && strpos($portal, 'min-height:44px!important') !== false, 'reply and private-note composer stays compact without an oversized send footer');
hc_v0163_check(preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1], 'plugin header and runtime updater constant match current release');

echo "All current release live Agent Desk and responsive transcript checks passed.\n";
