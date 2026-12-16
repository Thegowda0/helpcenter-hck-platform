<?php
/**
 * Regression checks for the HelpCenter agent workspace redesign.
 * Run from the repository root with: php tests/test-agent-workspace-redesign.php
 */
$root = __DIR__ . '/../helpcenter-hck-platform/';
$portal_path = $root . 'helpcenter/class-hc-agent-portal.php';
$css_path = $root . 'helpcenter/assets/css/hc-agent-workspace-redesign.css';
$portal = file_get_contents($portal_path);
$css = file_get_contents($css_path);
if ($portal === false || $css === false) {
    fwrite(STDERR, "FAIL: agent workspace source or redesign stylesheet is missing.\n");
    exit(1);
}
function hc_agent_redesign_check($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
hc_agent_redesign_check(
    strpos($portal, 'hc-agent-workspace-redesign.css') !== false
    && strpos($portal, 'filemtime(plugin_dir_path(__FILE__)') !== false,
    'the new agent workspace stylesheet loads with cache-busting'
);
hc_agent_redesign_check(
    strpos($portal, 'Welcome back, <?php echo esc_html($u->display_name?:$u->user_login); ?>') !== false
    && strpos($portal, 'hc-agent-hero-actions') !== false
    && strpos($portal, 'home_url(\'/ticket/agent/\')') !== false,
    'the agent home screen includes personalized welcome actions and a separate HCK workspace link'
);
hc_agent_redesign_check(
    strpos($portal, 'hcAgentSharedCount') !== false
    && strpos($portal, 'hcAgentSharedCapacity') !== false
    && strpos($portal, 'hcAgentHelpcenterWorkload') !== false
    && strpos($portal, 'hcAgentHckWorkload') !== false
    && strpos($portal, 'hcAgentAvailableToday') !== false,
    'the dashboard has dedicated UI slots for the combined workload split and available time'
);
hc_agent_redesign_check(
    strpos($portal, 'hck_get_agent_helpcenter_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_workload_count($uid)') !== false
    && strpos($portal, 'hck_get_agent_helpcenter_capacity($uid)') !== false
    && strpos($portal, 'hck_get_agent_ticket_capacity($uid)') !== false
    && strpos($portal, 'self::availability_totals($uid)') !== false,
    'dashboard metrics use independent product workload and capacity helpers plus recorded availability sessions'
);
hc_agent_redesign_check(
    strpos($portal, "'helpcenter_active'=>\$hc_active") !== false
    && strpos($portal, "'helpcenter_capacity'=>\$hc_capacity") !== false
    && strpos($portal, "'hck_active'=>\$hck_active") !== false
    && strpos($portal, "'hck_capacity'=>\$hck_capacity") !== false
    && strpos($portal, "'available_seconds_today'=>") !== false,
    'the AJAX response returns independent HelpCenter and HCK capacity and availability metrics'
);
hc_agent_redesign_check(
    strpos($portal, 'counts.helpcenter_active==null?NaN:Number(counts.helpcenter_active)') !== false
    && strpos($portal, 'counts.hck_active==null?NaN:Number(counts.hck_active)') !== false,
    'null workload and capacity values remain unavailable instead of being coerced to zero in the agent home'
);
hc_agent_redesign_check(
    strpos($portal, "add_action('wp_ajax_hc_agent_list', array(__CLASS__,'list_tickets'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_live_list', array(__CLASS__,'list_live_conversations'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_reply', array(__CLASS__,'reply'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_presence', array(__CLASS__,'presence'))") !== false,
    'existing inbox, live conversation, reply and availability handlers remain registered'
);
hc_agent_redesign_check(
    strpos($portal, "add_action('wp_ajax_hc_agent_workspace_note', array(__CLASS__,'workspace_note'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_global_search', array(__CLASS__,'global_search'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_transfer', array(__CLASS__,'transfer'))") !== false
    && strpos($portal, "add_action('wp_ajax_hc_agent_summary', array(__CLASS__,'generate_summary'))") !== false,
    'existing notes, global search, transfer and AI summary handlers remain registered'
);
hc_agent_redesign_check(
    strpos($portal, 'function formatAgentAvailability(seconds)') !== false
    && strpos($portal, 'hcAgentCapacityTrack') !== false
    && strpos($portal, 'aria-valuenow') !== false,
    'the dashboard renders availability time and accessible capacity progress from live counts'
);
hc_agent_redesign_check(
    strpos($css, 'body .layout.home-mode') !== false
    && strpos($css, 'body .layout.ticket-mode') !== false
    && strpos($css, '@media(max-width:760px)') !== false
    && strpos($css, '@media(max-width:1250px)') !== false
    && strpos($css, 'prefers-reduced-motion:reduce') !== false
    && strpos($css, 'overflow:hidden') !== false,
    'the redesigned home, inbox, tablet, mobile and reduced-motion layouts are defined'
);
hc_agent_redesign_check(
    strpos($css, '.hc-agent-capacity-breakdown') !== false
    && strpos($css, '.home-ticket-card') !== false
    && strpos($css, '.chathead') !== false
    && strpos($css, '.details') !== false,
    'dashboard, conversation and customer-context surfaces share the new design system'
);
echo "All HelpCenter agent workspace redesign checks passed.\n";
