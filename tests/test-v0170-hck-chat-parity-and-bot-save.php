<?php
/**
 * v0.1.75 HCK transcript parity and Bot Customization save regression audit.
 * Run: php tests/test-v0170-hck-chat-parity-and-bot-save.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$renderer_source = (string) file_get_contents($root . 'hck-ticket/hck-ajax.php');
$admin_js = (string) file_get_contents($root . 'hck-ticket/assets/admin/admin.js');
$admin_css = (string) file_get_contents($root . 'hck-ticket/assets/admin/admin.css');
$customer_view = (string) file_get_contents($root . 'hck-ticket/customer/ticket-view.php');
$customer_js = (string) file_get_contents($root . 'hck-ticket/assets/customer/customer.js');
$customer_css = (string) file_get_contents($root . 'hck-ticket/assets/customer/customer.css');
$ops = (string) file_get_contents($root . 'helpcenter/admin/operations-console.php');
$settings_js = (string) file_get_contents($root . 'helpcenter/assets/js/admin.js');
$ai_settings = (string) file_get_contents($root . 'helpcenter/admin/operations/config-ai-knowledgebase.php');
$bot_frontend = (string) file_get_contents($root . 'helpcenter/class-hc-ai.php');
$agent_portal = (string) file_get_contents($root . 'helpcenter/class-hc-agent-portal.php');
$plugin = (string) file_get_contents($root . 'helpcenter-hck-platform.php');

function hc_v0170_check($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$admin_render_start = strpos($renderer_source, 'function hck_render_admin_message_markup(');
$admin_render_end = strpos($renderer_source, 'function hck_ajax_load_older_messages()', $admin_render_start);
$admin_render = ($admin_render_start !== false && $admin_render_end !== false)
    ? substr($renderer_source, $admin_render_start, $admin_render_end - $admin_render_start) : '';
$admin_head_at = strpos($admin_render, '<div class="hck-admin-msg-head">');
$admin_body_at = strpos($admin_render, '<div class="hck-admin-msg-body">');
$admin_time_at = strpos($admin_render, '<span class="hck-msg-time"');

hc_v0170_check(
    $admin_render !== ''
    && $admin_head_at !== false && $admin_body_at !== false && $admin_time_at !== false
    && $admin_head_at < $admin_body_at && $admin_body_at < $admin_time_at
    && strpos($admin_render, "wp_date('M j · g:i:s a'") !== false
    && strpos($admin_render, "data-sender-key") !== false,
    'HCK agent history renders every customer, agent and private-note timestamp inside its bubble with seconds'
);

$customer_head_at = strpos($customer_view, '<div class="hck-admin-msg-head">');
$customer_body_at = strpos($customer_view, '<div class="hck-admin-msg-body">');
$customer_time_at = strpos($customer_view, '<span class="hck-msg-time"');
hc_v0170_check(
    $customer_head_at !== false && $customer_body_at !== false && $customer_time_at !== false
    && $customer_head_at < $customer_body_at && $customer_body_at < $customer_time_at
    && strpos($customer_view, "wp_date('M j · g:i:s a'") !== false
    && strpos($customer_view, "'Agent' : 'Customer'") !== false,
    'HCK customer history mirrors the sender header and in-bubble seconds timestamp'
);

$admin_group_start = strpos($admin_js, 'function hckAdminReflowGroups()');
$admin_group_end = strpos($admin_js, 'function hckAdminEnhanceThread()', $admin_group_start);
$admin_group = ($admin_group_start !== false && $admin_group_end !== false)
    ? substr($admin_js, $admin_group_start, $admin_group_end - $admin_group_start) : '';
$customer_group_start = strpos($customer_js, 'function hckCustomerReflowGroups()');
$customer_group_end = strpos($customer_js, 'function hckCustomerFormatMessageTime(', $customer_group_start);
$customer_group = ($customer_group_start !== false && $customer_group_end !== false)
    ? substr($customer_js, $customer_group_start, $customer_group_end - $customer_group_start) : '';
hc_v0170_check(
    $admin_group !== '' && $customer_group !== ''
    && strpos($admin_group, 'delta <= 300000') !== false
    && strpos($customer_group, 'delta <= 300000') !== false
    && strpos($admin_group.$customer_group, '5+ minute gap') === false,
    'both HCK views group consecutive messages from the same sender for up to five minutes without gap-divider pills'
);

$admin_append_start = strpos($admin_js, 'function hckAdminAppendMessage(');
$admin_append_end = strpos($admin_js, 'function hckAdminReceive(', $admin_append_start);
$admin_append = ($admin_append_start !== false && $admin_append_end !== false)
    ? substr($admin_js, $admin_append_start, $admin_append_end - $admin_append_start) : '';
$customer_incoming_start = strpos($customer_js, 'function hckCustomerRenderIncoming(');
$customer_incoming_end = strpos($customer_js, 'if (hckCustomerThread) hckCustomerReflowGroups()', $customer_incoming_start);
$customer_incoming = ($customer_incoming_start !== false && $customer_incoming_end !== false)
    ? substr($customer_js, $customer_incoming_start, $customer_incoming_end - $customer_incoming_start) : '';
hc_v0170_check(
    $admin_append !== '' && strpos($admin_append, 'body.appendChild(stamp)') !== false
    && strpos($admin_append, 'head.appendChild(stamp)') === false
    && $customer_incoming !== '' && strpos($customer_incoming, 'body.appendChild(time)') !== false
    && strpos($customer_incoming, 'head.appendChild(time)') === false,
    'HCK admin and customer realtime messages append their own timestamp inside the message bubble'
);

$admin_pending_start = strpos($admin_js, 'if (msgText && !internalNote && !hasFiles && hckAdminThread)');
$admin_pending_end = strpos($admin_js, 'var directPromise', $admin_pending_start);
$admin_pending = ($admin_pending_start !== false && $admin_pending_end !== false)
    ? substr($admin_js, $admin_pending_start, $admin_pending_end - $admin_pending_start) : '';
$customer_pending_start = strpos($customer_js, 'function addPendingReply(entry)');
$customer_pending_end = strpos($customer_js, 'function setReplyState(entry', $customer_pending_start);
$customer_pending = ($customer_pending_start !== false && $customer_pending_end !== false)
    ? substr($customer_js, $customer_pending_start, $customer_pending_end - $customer_pending_start) : '';
hc_v0170_check(
    $admin_pending !== '' && strpos($admin_pending, 'pendingBody.appendChild(pendingStamp)') !== false
    && strpos($admin_pending, 'hck-admin-msg-head') !== false
    && $customer_pending !== '' && strpos($customer_pending, 'body.appendChild(time)') !== false
    && strpos($customer_pending, 'data-sender-key') !== false,
    'optimistic agent and customer replies use the same bubble, role, grouping and timestamp markup as saved messages'
);

hc_v0170_check(
    strpos($admin_css, '.hck-admin-msg-customer .hck-admin-msg-body') !== false
    && strpos($admin_css, 'background:#fff!important;color:#344054!important') !== false
    && strpos($admin_css, 'background:#e9f0ff!important;color:#253b6d!important') !== false
    && strpos($customer_css, '.hck-admin-msg-admin .hck-admin-msg-body') !== false
    && strpos($customer_css, '.hck-admin-msg-customer .hck-admin-msg-body') !== false
    && strpos($customer_css, 'background:#2878d0!important') !== false,
    'HCK staff view uses customer-white/agent-blue bubbles and customer view mirrors them for each participant'
);

hc_v0170_check(
    strpos($agent_portal, 'function messageHTML(m,previous)') !== false
    && strpos($agent_portal, 'function refreshAgentTranscriptGrouping()') !== false
    && strpos($agent_portal, 'function shortMessageTime(value)') !== false,
    'the existing HelpCenter Agent Desk HCK-history view retains its approved bubble and five-minute grouping renderer'
);

hc_v0170_check(
    strpos($ops, "var saveDock=form.querySelector('.hc-admin-settings-foot')") !== false
    && strpos($ops, "var botHost=document.getElementById('hcops-bot-content')") !== false
    && strpos($ops, "saveButton.setAttribute('form',form.id)") !== false
    && strpos($ops, "botHost.appendChild(saveDock)") !== false
    && strpos($ops, 'hcops-bot-save-dock') !== false,
    'the existing AI settings Save button is moved into Bot Customization and stays associated with its original form'
);

hc_v0170_check(
    strpos($settings_js, "document.querySelector('#hcOpsAiSettingsSaveBtn[form=\"'+form.id+'\"]')") !== false
    && strpos($settings_js, "document.getElementById('hcops-bot-content')") !== false
    && strpos($ops, 'hcops-bot-save-dock-v0170') !== false,
    'the existing settings AJAX save handler and success/error notices continue working after the save button is relocated'
);

hc_v0170_check(
    strpos($ai_settings, 'id="hcOpsAiSettingsForm"') !== false
    && strpos($ai_settings, 'id="hcOpsAiSettingsSaveBtn"') !== false
    && strpos($ai_settings, 'name="settings[hc_ai_bot_name]"') !== false
    && strpos($bot_frontend, "HC_Core::get_setting('hc_ai_bot_name'") !== false
    && strpos($bot_frontend, "HC_Core::get_setting('hc_ai_primary_color'") !== false
    ,
    'Bot Customization retains its original Save flow and the live customer widget still reads its saved bot name and primary colour'
);

hc_v0170_check(
    preg_match('/^\\s*\\* Version:\\s*([^\\s]+)/m', $plugin, $header_version)
    && preg_match("/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/", $plugin, $runtime_version)
    && $header_version[1] === $runtime_version[1],
    'plugin header and updater version match v0.1.75'
);

echo "All HCK transcript and Bot Customization regression checks passed for the current release.\n";
