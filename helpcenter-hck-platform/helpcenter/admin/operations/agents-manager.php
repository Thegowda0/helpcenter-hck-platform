<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) return;
require_once HC_PATH . 'admin/operations/email-template-data.php';
global $wpdb;
$agent_users = get_users(array('role__in' => array('hc_support_agent','hc_support_manager'), 'orderby' => 'display_name', 'order' => 'ASC', 'number' => 500));
$configured_agent_ids = array_filter(array_map('absint', preg_split('/[,;\s]+/', (string) HC_Core::get_setting('hc_ai_support_agent_ids', ''))));
if ($configured_agent_ids) { $configured_users = get_users(array('include' => $configured_agent_ids, 'number' => 500)); $by_id = array(); foreach (array_merge((array)$agent_users,(array)$configured_users) as $au) { if (in_array('hc_support_agent',(array)$au->roles,true) || in_array('hc_support_manager',(array)$au->roles,true)) $by_id[(int)$au->ID]=$au; } $agent_users = array_values($by_id); usort($agent_users,function($a,$b){return strcasecmp($a->display_name,$b->display_name);}); }
$capacity_map = json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true); if (!is_array($capacity_map)) $capacity_map = array();
$default_live_capacity = max(1, min(500, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity', '1')) ?: 1));
$hc_access_ids = array_values(array_unique(array_filter(array_map('absint', preg_split('/[,;\s]+/', (string) HC_Core::get_setting('hc_ai_support_agent_ids', ''))))));
if (!$hc_access_ids) $hc_access_ids = array_map('absint', (array) get_users(array('role'=>'administrator','fields'=>'ID','number'=>500)));
$hc_access_agent_ids = get_users(array('role__in'=>array('hc_support_agent','hc_support_manager'),'fields'=>'ID','number'=>500));
$hc_access_ids = array_values(array_unique(array_merge($hc_access_ids,array_map('absint',(array)$hc_access_agent_ids))));
$hc_access_users = get_users(array('role__in'=>array('hc_support_agent','hc_support_manager','administrator','editor','author','shop_manager'),'orderby'=>'display_name','order'=>'ASC','number'=>1000));
$hc_manager_options = class_exists('HC_Agent_Team_Management') ? HC_Agent_Team_Management::get_manager_options(0, true) : array();
$hc_manager_replacement_options = $hc_manager_options;
$hc_admin_replacements = get_users(array('role'=>'administrator','orderby'=>'display_name','order'=>'ASC','number'=>500));
foreach ((array)$hc_admin_replacements as $admin_user) {
    $exists = false;
    foreach ($hc_manager_replacement_options as $option) if ((int)$option['id']===(int)$admin_user->ID) $exists=true;
    if (!$exists) $hc_manager_replacement_options[] = array('id'=>(int)$admin_user->ID,'name'=>(string)($admin_user->display_name?:$admin_user->user_login),'email'=>(string)$admin_user->user_email,'role'=>'administrator');
}

$presence_table = $wpdb->prefix . 'hc_ai_support_presence';
$agent_presence = array();
$presence_rows = $wpdb->get_results("SELECT user_id,is_available,last_seen,cooldown_until FROM {$presence_table}", ARRAY_A);
foreach ((array) $presence_rows as $presence_row) $agent_presence[(int)$presence_row['user_id']] = $presence_row;
$ticket_table = $wpdb->prefix . 'hc_ai_escalations';

$agent_views = array(
    'overview' => array('title'=>'Overview','description'=>'Live team health, product workload and issues that need attention.','icon'=>'fa-gauge-high'),
    'create' => array('title'=>'Create Agents & Roles','description'=>'Create support accounts and manage access to the support products.','icon'=>'fa-user-plus'),
    'directory' => array('title'=>'Agent Directory','description'=>'Search staff, review product workload and manage account actions.','icon'=>'fa-users'),
    'teams' => array('title'=>'Teams & Management','description'=>'Manage managers, team membership, queue participation and team activity.','icon'=>'fa-people-group'),
    'announcements' => array('title'=>'Announcements','description'=>'Publish operational updates to the right support staff and teams.','icon'=>'fa-bullhorn'),
    'bug-reports' => array('title'=>'Bug Reports','description'=>'Triage product issues submitted by support staff.','icon'=>'fa-bug'),
);
$agent_view = sanitize_key(wp_unslash($_GET['agent_view'] ?? 'overview'));
if (!isset($agent_views[$agent_view])) $agent_view = 'overview';
$agent_default_type = sanitize_key(wp_unslash($_GET['account_type'] ?? 'agent'));
if (!in_array($agent_default_type,array('agent','manager'),true)) $agent_default_type = 'agent';
$agent_request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : admin_url();
$agent_base_url = remove_query_arg('agent_view', $agent_request_uri);
$agent_view_urls = array();
foreach ($agent_views as $view_key => $view_data) $agent_view_urls[$view_key] = add_query_arg('agent_view', $view_key, $agent_base_url);

$agent_manager_users = array_values(array_filter((array)$agent_users, function($user) {
    return in_array('hc_support_manager', (array)$user->roles, true);
}));
$agent_total_count = count($agent_users);
$agent_manager_count = count($agent_manager_users);
$agent_available_count = 0;
$agent_busy_count = 0;
$agent_offline_count = 0;
$agent_excluded_count = 0;
$agent_directory_user_ids = array_map('absint', wp_list_pluck($agent_users, 'ID'));
$agent_queue_states = class_exists('HC_Agent_Team_Management')
    ? HC_Agent_Team_Management::queue_states_for_users($agent_directory_user_ids)
    : array();
$agent_ids_only = array_map('absint', wp_list_pluck(array_values(array_filter($agent_users,function($user){return in_array('hc_support_agent',(array)$user->roles,true);})), 'ID'));
$agent_manager_assignments = class_exists('HC_Agent_Team_Management') ? HC_Agent_Team_Management::manager_assignments_for_users($agent_ids_only) : array();
$agent_performance = class_exists('HC_Agent_Team_Management') ? HC_Agent_Team_Management::performance_summary($agent_ids_only) : array();
$agent_team_counts = array();
foreach ($agent_manager_assignments as $assigned_agent_id=>$assigned_manager_id) {
    $assigned_manager_id=absint($assigned_manager_id);
    if ($assigned_manager_id) $agent_team_counts[$assigned_manager_id]=($agent_team_counts[$assigned_manager_id]??0)+1;
}
$agent_hc_workload_total = 0;
$agent_hck_workload_total = 0;
$agent_now = (int)current_time('timestamp');
foreach ($agent_users as $agent_user) {
    $agent_user_id = (int)$agent_user->ID;
    $presence = $agent_presence[$agent_user_id] ?? array();
    $last_seen = !empty($presence['last_seen']) ? strtotime((string)$presence['last_seen']) : false;
    $online = !empty($presence['is_available']) && $last_seen !== false && $last_seen >= ($agent_now - 35);
    $hc_count = function_exists('hck_get_agent_helpcenter_workload_count') ? hck_get_agent_helpcenter_workload_count($agent_user_id) : null;
    $hck_count = function_exists('hck_get_agent_ticket_workload_count') ? hck_get_agent_ticket_workload_count($agent_user_id) : null;
    $hc_capacity = function_exists('hck_get_agent_helpcenter_capacity') ? hck_get_agent_helpcenter_capacity($agent_user_id) : max(1,min(500,absint($capacity_map[(string)$agent_user_id]??$default_live_capacity)));
    $hck_capacity = function_exists('hck_get_agent_ticket_capacity') ? hck_get_agent_ticket_capacity($agent_user_id) : max(1,min(500,absint(get_user_meta($agent_user_id,'hck_agent_capacity',true)?:15)));
    if (is_numeric($hc_count) && (int)$hc_count >= 0 && (int)$hc_count < PHP_INT_MAX) $agent_hc_workload_total += (int)$hc_count;
    if (is_numeric($hck_count) && (int)$hck_count >= 0 && (int)$hck_count < PHP_INT_MAX) $agent_hck_workload_total += (int)$hck_count;
    $queues = $agent_queue_states[$agent_user_id] ?? array();
    if (!empty($queues['helpcenter']['excluded']) || !empty($queues['hck']['excluded'])) $agent_excluded_count++;
    $cooldown_until = !empty($presence['cooldown_until']) ? strtotime((string)$presence['cooldown_until']) : false;
    $is_cooling = $cooldown_until !== false && $cooldown_until > $agent_now;
    $at_capacity = (is_numeric($hc_count) && is_numeric($hc_capacity) && (int)$hc_capacity>0 && (int)$hc_count >= (int)$hc_capacity)
        || (is_numeric($hck_count) && is_numeric($hck_capacity) && (int)$hck_capacity>0 && (int)$hck_count >= (int)$hck_capacity);
    if (!$online) $agent_offline_count++;
    elseif ($is_cooling || $at_capacity) $agent_busy_count++;
    else $agent_available_count++;
}
$agent_unassigned_hc = null;
$agent_unassigned_hck = null;
$agent_open_bug_reports = null;
$agent_hc_followups = null;
$agent_hck_followups = null;
$agent_activity = array();
$agent_hc_table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($ticket_table))) === $ticket_table;
if ($agent_hc_table_exists) {
    $agent_unassigned_hc = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$ticket_table} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')");
    $agent_hc_followups = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$ticket_table} WHERE status IN ('waiting_customer','pending_email')");
}
$agent_hck_table = $wpdb->prefix . 'hck_tickets';
$agent_hck_table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($agent_hck_table))) === $agent_hck_table;
if ($agent_hck_table_exists) {
    $agent_unassigned_hck = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$agent_hck_table} WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0) AND (merged_into IS NULL OR merged_into=0) AND status NOT IN ('resolved','closed')");
    $agent_hck_followups = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$agent_hck_table} WHERE (merged_into IS NULL OR merged_into=0) AND status='awaiting_reply'");
}
$agent_bug_table = $wpdb->prefix . 'hc_agent_bug_reports';
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($agent_bug_table))) === $agent_bug_table) {
    $agent_open_bug_reports = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$agent_bug_table} WHERE status IN ('new','reopened','in_review','waiting_agent')");
}
$agent_activity_table=$wpdb->prefix.'hc_agent_team_audit';
if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($agent_activity_table)))===$agent_activity_table){
    $agent_activity=$wpdb->get_results("SELECT ev.*,actor.display_name AS actor_name,subject.display_name AS subject_name FROM {$agent_activity_table} ev LEFT JOIN {$wpdb->users} actor ON actor.ID=ev.actor_id LEFT JOIN {$wpdb->users} subject ON subject.ID=ev.subject_id ORDER BY ev.id DESC LIMIT 8");
}


?>
<div id="hc-agents-admin" class="hc-agents-admin hc-agent-workspace">
    <aside class="hc-agent-sidebar" aria-label="Support Agent navigation">
        <div class="hc-agent-sidebar-brand">
            <span class="hc-agent-sidebar-logo"><i class="fa-solid fa-headset"></i></span>
            <span><strong>Support Agent</strong><small>TEAM WORKSPACE</small></span>
        </div>
        <nav class="hc-agent-sidebar-nav">
            <?php foreach ($agent_views as $view_key => $view_data): ?>
                <a href="<?php echo esc_url($agent_view_urls[$view_key]); ?>" class="<?php echo $agent_view === $view_key ? 'is-active' : ''; ?>" <?php echo $agent_view === $view_key ? 'aria-current="page"' : ''; ?>>
                    <i class="fa-solid <?php echo esc_attr($view_data['icon']); ?>"></i><span><?php echo esc_html($view_data['title']); ?></span>
                    <?php if ($view_key === 'bug-reports' && $agent_open_bug_reports !== null && $agent_open_bug_reports > 0): ?><em><?php echo (int)$agent_open_bug_reports; ?></em><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <button type="button" class="hc-agent-sidebar-close" aria-label="Close Support Agent navigation"><i class="fa-solid fa-xmark"></i></button>
        <div class="hc-agent-sidebar-footer">
            <a href="<?php echo esc_url(home_url('/support-agent/login/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i><span>Open Agent Desk</span></a>
        </div>
    </aside>
    <button type="button" class="hc-agent-sidebar-overlay" aria-label="Close Support Agent navigation" tabindex="-1"></button>

    <main class="hc-agent-workspace-main">
        <header class="hc-agent-workspace-header">
            <div class="hc-agent-workspace-heading">
                <button type="button" class="hc-agent-mobile-nav-toggle" aria-expanded="false" aria-controls="hc-agent-sidebar-nav"><i class="fa-solid fa-bars"></i><span>Sections</span></button>
                <span class="hc-agents-eyebrow">SUPPORT OPERATIONS / STAFF</span>
                <h1><?php echo esc_html($agent_views[$agent_view]['title']); ?></h1>
                <p><?php echo esc_html($agent_views[$agent_view]['description']); ?></p>
            </div>
            <div class="hc-agent-workspace-header-actions">
                <span class="hc-agent-workspace-staff-count"><i class="fa-solid fa-users"></i><?php echo (int)$agent_total_count; ?> staff</span>
                <a class="hc-agent-workspace-open-portal" href="<?php echo esc_url(home_url('/support-agent/login/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Agent Desk</a>
            </div>
        </header>

        <?php if ($agent_view === 'overview'): ?>
            <section class="hc-agent-overview-view">
                <div class="hc-agent-overview-kpis">
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['directory']); ?>"><span>Support staff</span><strong><?php echo (int)$agent_total_count; ?></strong><small><?php echo (int)$agent_manager_count; ?> managers · <?php echo max(0,$agent_total_count-$agent_manager_count); ?> agents</small><i class="fa-solid fa-users"></i></a>
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['directory']); ?>"><span>Available</span><strong><?php echo (int)$agent_available_count; ?></strong><small>Presence is fresh and below product capacity</small><i class="fa-solid fa-signal"></i></a>
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['directory']); ?>"><span>Busy / at capacity</span><strong><?php echo (int)$agent_busy_count; ?></strong><small>Available presence but on cooldown or capacity reached</small><i class="fa-solid fa-gauge-high"></i></a>
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['directory']); ?>"><span>Offline</span><strong><?php echo (int)$agent_offline_count; ?></strong><small>Not available or no recent presence heartbeat</small><i class="fa-solid fa-moon"></i></a>
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['teams']); ?>"><span>Queue-excluded staff</span><strong><?php echo (int)$agent_excluded_count; ?></strong><small>Excluded from one or both product queues</small><i class="fa-solid fa-user-slash"></i></a>
                    <a class="hc-agent-overview-kpi" href="<?php echo esc_url($agent_view_urls['bug-reports']); ?>"><span>Open bug reports</span><strong><?php echo $agent_open_bug_reports === null ? '—' : (int)$agent_open_bug_reports; ?></strong><small>New, in review or awaiting agent response</small><i class="fa-solid fa-bug"></i></a>
                </div>

                <div class="hc-agent-overview-section-head"><div><span class="hc-agents-kicker">PRODUCT WORKLOAD</span><h2>Workload stays separate</h2><p>HelpCenter conversations and HCK tickets use their own capacity and assignment rules.</p></div></div>
                <div class="hc-agent-overview-product-grid">
                    <article class="hc-agent-overview-product-card">
                        <header><span class="hc-agent-product-icon is-helpcenter"><i class="fa-solid fa-comments"></i></span><div><strong>HelpCenter</strong><small>Live human-support conversations</small></div></header>
                        <strong class="hc-agent-product-total"><?php echo (int)$agent_hc_workload_total; ?></strong><span class="hc-agent-product-caption">Active / waiting-agent assignments</span>
                        <div class="hc-agent-product-footer"><span>Unassigned queue</span><strong><?php echo $agent_unassigned_hc === null ? 'Unavailable' : (int)$agent_unassigned_hc; ?></strong></div>
                        <div class="hc-agent-product-footer"><span>Pending customer follow-ups</span><strong><?php echo $agent_hc_followups === null ? 'Unavailable' : (int)$agent_hc_followups; ?></strong></div>
                    </article>
                    <article class="hc-agent-overview-product-card">
                        <header><span class="hc-agent-product-icon is-hck"><i class="fa-solid fa-ticket"></i></span><div><strong>HCK Ticket</strong><small>Ticket assignments</small></div></header>
                        <strong class="hc-agent-product-total"><?php echo (int)$agent_hck_workload_total; ?></strong><span class="hc-agent-product-caption">Active ticket assignments</span>
                        <div class="hc-agent-product-footer"><span>Unassigned queue</span><strong><?php echo $agent_unassigned_hck === null ? 'Unavailable' : (int)$agent_unassigned_hck; ?></strong></div>
                        <div class="hc-agent-product-footer"><span>Awaiting customer response</span><strong><?php echo $agent_hck_followups === null ? 'Unavailable' : (int)$agent_hck_followups; ?></strong></div>
                    </article>
                </div>

                <div class="hc-agent-overview-lower-grid">
                    <section class="hc-agent-overview-panel">
                        <header><div><span class="hc-agents-kicker">TEAM OWNERSHIP</span><h2>Teams at a glance</h2><p>Current manager assignment counts. Workload remains split by product.</p></div><i class="fa-solid fa-people-group"></i></header>
                        <div class="hc-agent-overview-team-list">
                            <?php foreach ($hc_manager_options as $manager_option): $manager_id=(int)$manager_option['id']; ?>
                                <div><span><strong><?php echo esc_html($manager_option['name']); ?></strong><small><?php echo $manager_option['role']==='administrator'?'Administrator fallback':'Support manager'; ?></small></span><b><?php echo (int)($agent_team_counts[$manager_id]??0); ?> agents</b></div>
                            <?php endforeach; ?>
                        </div>
                        <a class="hc-agent-overview-link" href="<?php echo esc_url($agent_view_urls['teams']); ?>">Open Teams &amp; Management <i class="fa-solid fa-arrow-right"></i></a>
                    </section>
                    <section class="hc-agent-overview-panel">
                        <header><div><span class="hc-agents-kicker">RECENT ACTIVITY</span><h2>Team activity</h2><p>Latest manager, role and queue-participation changes.</p></div><i class="fa-solid fa-clock-rotate-left"></i></header>
                        <div class="hc-agent-overview-performance">
                            <?php foreach(array('helpcenter'=>'HelpCenter','hck'=>'HCK Ticket') as $product_key=>$product_label): $metric=$agent_performance[$product_key]??array(); ?>
                                <div>
                                    <strong><?php echo esc_html($product_label); ?></strong>
                                    <span>First response: <?php echo isset($metric['avg_first_response_minutes'])&&$metric['avg_first_response_minutes']!==null?number_format_i18n($metric['avg_first_response_minutes'],1).' min':'Not recorded'; ?></span>
                                    <span>Resolution: <?php echo isset($metric['avg_resolution_minutes'])&&$metric['avg_resolution_minutes']!==null?number_format_i18n($metric['avg_resolution_minutes'],1).' min':'Not recorded'; ?></span>
                                    <span>Reopens: <?php echo isset($metric['reopens'])&&$metric['reopens']!==null?number_format_i18n($metric['reopens']):'Not recorded'; ?></span>
                                    <span>Feedback: <?php echo isset($metric['feedback_average'])&&$metric['feedback_average']!==null?number_format_i18n($metric['feedback_average'],2).' / '.$metric['feedback_count'].' ratings':'Not recorded'; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!$agent_activity): ?><p>No team activity recorded yet.</p><?php else: ?>
                            <div class="hc-agent-overview-activity">
                            <?php foreach ($agent_activity as $event): ?>
                                <div><strong><?php echo esc_html(ucwords(str_replace(array('_','-'),' ',(string)$event->action_key))); ?></strong><small><?php echo esc_html($event->subject_name?:'Account #'.(int)$event->subject_id); ?> · <?php echo esc_html($event->actor_name?:'System'); ?></small><time><?php echo esc_html((string)$event->created_at); ?></time></div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <a class="hc-agent-overview-link" href="<?php echo esc_url($agent_view_urls['announcements']); ?>">Open Announcements <i class="fa-solid fa-arrow-right"></i></a>
                    </section>
                </div>
            </section>
        <?php elseif ($agent_view === 'create'): ?>
            <div class="hc-agent-create-view">
                <div class="hc-agent-create-intro"><span class="hc-agent-create-step"><i class="fa-solid fa-user-plus"></i></span><div><h2>Create a support account</h2><p>Keep account creation simple. For a support agent, choose exactly one manager. Manager accounts are created or promoted separately.</p></div></div>
                <section class="hc-agents-card hc-agent-access-card" id="hc-agent-access">
<p>Choose which eligible team accounts may receive or reply to HelpCenter human-support conversations. HCK ticket permissions and HCK capacity are managed separately.</p>
 <div class="hc-agent-access-toolbar"><label class="hc-agent-access-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="hc-agent-access-search" placeholder="Search by name, email or role…"></label><span><?php echo count($hc_access_users); ?> eligible accounts</span></div>
 <div class="hc-agent-access-grid" id="hc-agent-access-grid">
 <?php foreach ($hc_access_users as $access_user): $access_id=(int)$access_user->ID; $access_roles=(array)$access_user->roles; $auto_access=in_array('hc_support_agent',$access_roles,true)||in_array('hc_support_manager',$access_roles,true); $access_role_label=$auto_access?(in_array('hc_support_manager',$access_roles,true)?'Support manager':'Support agent'):(in_array('administrator',$access_roles,true)?'Administrator':(in_array('editor',$access_roles,true)?'Editor':(in_array('author',$access_roles,true)?'Author':'Shop manager'))); ?>
 <label class="hc-agent-access-user" data-search="<?php echo esc_attr(strtolower(($access_user->display_name?:$access_user->user_login).' '.$access_user->user_email.' '.$access_role_label)); ?>">
  <span class="hc-agent-access-user-main"><input type="checkbox" class="hc-agent-access-choice" value="<?php echo $access_id; ?>" <?php checked(in_array($access_id,$hc_access_ids,true)); ?> <?php disabled($auto_access); ?>><strong><?php echo esc_html($access_user->display_name?:$access_user->user_login); ?></strong></span>
  <span class="hc-agent-access-user-meta"><small><?php echo esc_html($access_user->user_email); ?></small><em><?php echo esc_html($access_role_label); ?><?php echo $auto_access?' · automatic':''; ?></em></span>
 </label>
 <?php endforeach; ?>
 </div>
 <div class="hc-agent-access-footer"><span id="hc-agent-access-status" role="status" aria-live="polite">Support agent and manager roles are automatically eligible. Other selected staff accounts are saved here.</span><button type="button" class="button button-primary" id="hc-agent-access-save"><i class="fa-solid fa-floppy-disk"></i> Save HelpCenter access</button></div>
</section>
                 <div class="hc-agents-grid">
  <section class="hc-agents-card hc-agents-create" id="hc-agent-create"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">ACCESS MANAGEMENT</span><h2>Create an agent account</h2><p>Agent accounts are created by administrators and use a separate, restricted portal.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-user-plus"></i></span></div>
   <form id="hc-create-agent" class="hc-agent-form hc-agent-form-clean">
    <div class="hc-agent-primary-grid">
     <label><span>Agent full name</span><input name="name" required maxlength="120" autocomplete="name" placeholder="e.g. Alex Morgan"></label>
     <label><span>Work email address</span><input type="email" name="email" required autocomplete="email" placeholder="agent@example.com"></label>
     <label><span>Support account type</span><select name="account_type" id="hc-agent-account-type"><option value="agent" <?php selected($agent_default_type,'agent'); ?>>Support agent</option><option value="manager" <?php selected($agent_default_type,'manager'); ?>>Support manager · team lead</option></select><small>Managers use the same restricted support portal; this does not grant WordPress administrator access.</small></label>
     <label id="hc-agent-manager-field"><span>Assign manager <strong aria-hidden="true">*</strong></span><select name="manager_id" required><option value="">Select a manager</option><?php foreach ($hc_manager_options as $manager_option): ?><option value="<?php echo (int)$manager_option['id']; ?>"><?php echo esc_html($manager_option['name']); ?><?php echo $manager_option['role']==='administrator'?' · Administrator fallback':''; ?></option><?php endforeach; ?></select><small>Every new support agent must belong to one manager. Manager accounts do not need a manager assignment.</small></label>
    </div>
    <div class="hc-agent-capacity-row">
     <div><strong>Default HelpCenter conversation capacity</strong><small>Maximum active HelpCenter human-support conversations per agent. HCK tickets use their own separate limit in the HCK Team workspace.</small></div>
     <label><span class="screen-reader-text">Default HelpCenter conversation capacity</span><input type="number" name="live_capacity" min="1" max="500" step="1" value="<?php echo esc_attr($default_live_capacity); ?>" required aria-label="Default HelpCenter conversation capacity"></label>
     <small class="hc-agent-capacity-default">Default: <?php echo esc_html($default_live_capacity); ?></small>
    </div>
    <details class="hc-agent-advanced" id="hc-agent-account-options">
     <summary><span><strong>Account options</strong><small>Login ID and password settings · optional</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
     <div class="hc-agent-advanced-grid">
      <label><span>Login ID <small>Generated from the agent name; editable</small></span><input name="login" id="hc-agent-login-id" autocomplete="off" placeholder="Generated from agent name"><input type="hidden" name="login_auto" id="hc-agent-login-auto" value="1"></label>
      <label><span>Password setup</span><select name="password_mode" id="hc-agent-password-mode"><option value="auto">Generate a secure password automatically</option><option value="manual">Set a password manually</option></select></label>
      <div id="hc-agent-auto-password" class="hc-agent-auto-password"><p>A strong password is generated automatically when you create the account. You can generate one here first to review or copy it.</p><button type="button" class="button" id="hc-agent-generate-password"><i class="fa-solid fa-key"></i> Generate password now</button><div id="hc-agent-generated-password" hidden><input type="text" name="password" readonly autocomplete="new-password" placeholder="Generated secure password"><small>Copy the password after account creation. It is generated by WordPress.</small></div></div>
      <label id="hc-agent-manual-password" hidden><span>Manual password <small>Minimum 12 characters</small></span><input type="password" name="manual_password" minlength="12" autocomplete="new-password" placeholder="Enter a strong password" disabled></label>
     </div>
    </details>
    <div class="hc-agent-form-foot">
     <small><i class="fa-solid fa-shield-halved"></i> Restricted support access only. Agents cannot access WordPress administration or other agents’ tickets.</small>
     <button class="button button-primary" type="submit"><i class="fa-solid fa-user-check"></i> Create agent account</button>
    </div>
    <div id="hc-agent-result" class="hc-agent-result" aria-live="polite"></div>
   </form>
  </section>
  
 </div>
            </div>
        <?php elseif ($agent_view === 'directory'): ?>
              <section class="hc-agents-card hc-agent-directory" id="hc-agent-directory"><div class="hc-agents-card-head"><div><span class="hc-agents-kicker">TEAM CONTROL CENTER</span><h2>Agent directory <span class="hc-agent-count"><?php echo count($agent_users); ?></span></h2><p>See who is available, review HelpCenter and HCK workload separately, and adjust the HelpCenter conversation limit. Account actions are grouped in one menu.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-users-gear"></i></span></div>
  <div class="hc-agent-directory-tools"><label class="hc-agent-search-wrap"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="screen-reader-text">Search support agents</span><input type="search" id="hc-agent-directory-search" placeholder="Search name, email, login ID or agent ID…"></label><div class="hc-agent-directory-filters" role="group" aria-label="Quick agent filters"><button type="button" class="is-active" data-agent-filter="all" aria-pressed="true">All staff</button><button type="button" data-agent-filter="available" aria-pressed="false">Available</button><button type="button" data-agent-filter="offline" aria-pressed="false">Offline</button><button type="button" data-agent-filter="managers" aria-pressed="false">Managers</button></div><div class="hc-agent-directory-actions"><button type="button" class="button" id="hc-agent-refresh"><i class="fa-solid fa-rotate"></i> Refresh</button><button type="button" class="button button-link-delete" id="hc-agent-bulk-delete" disabled>Delete selected</button></div>
  <div class="hc-agent-directory-filter-grid" aria-label="Advanced directory filters">
   <label>Role<select id="hc-agent-filter-role"><option value="all">All roles</option><option value="agent">Support agent</option><option value="manager">Support manager</option></select></label>
   <label>Manager<select id="hc-agent-filter-manager"><option value="all">All managers</option><?php foreach ($hc_manager_options as $manager_option): ?><option value="<?php echo (int)$manager_option['id']; ?>"><?php echo esc_html($manager_option['name']); ?></option><?php endforeach; ?></select></label>
   <label>HelpCenter access<select id="hc-agent-filter-hc-access"><option value="all">All</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></label>
   <label>HCK access<select id="hc-agent-filter-hck-access"><option value="all">All</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></label>
   <label>HelpCenter queue<select id="hc-agent-filter-hc-queue"><option value="all">Any state</option><option value="included">Included</option><option value="excluded">Excluded</option></select></label>
   <label>HCK queue<select id="hc-agent-filter-hck-queue"><option value="all">Any state</option><option value="included">Included</option><option value="excluded">Excluded</option></select></label>
   <label>HelpCenter workload<select id="hc-agent-filter-hc-workload"><option value="all">Any state</option><option value="available">Capacity available</option><option value="full">At capacity</option><option value="unavailable">Unavailable</option></select></label>
   <label>HCK workload<select id="hc-agent-filter-hck-workload"><option value="all">Any state</option><option value="available">Capacity available</option><option value="full">At capacity</option><option value="unavailable">Unavailable</option></select></label>
   <label>Sort by<select id="hc-agent-directory-sort"><option value="name">Name</option><option value="availability">Availability</option><option value="helpcenter">HelpCenter workload</option><option value="hck">HCK workload</option></select></label>
  </div>
  <span id="hc-agent-directory-status" aria-live="polite">Loading agent directory…</span></div>
  <div class="hc-agent-directory-bulk-tools">
   <div class="hc-agent-bulk-transfer"><label>Move selected agents to<select id="hc-agent-bulk-manager"><option value="">Select manager</option><?php foreach ($hc_manager_options as $option): ?><option value="<?php echo (int)$option['id']; ?>"><?php echo esc_html($option['name']); ?></option><?php endforeach; ?></select></label><button type="button" class="button" id="hc-agent-bulk-transfer" disabled>Transfer selected</button></div>
   <div class="hc-agent-bulk-queues"><strong>Bulk queue participation</strong><button type="button" class="button" data-bulk-queue="helpcenter" data-excluded="1" disabled>Exclude from HelpCenter</button><button type="button" class="button" data-bulk-queue="helpcenter" data-excluded="0" disabled>Restore HelpCenter</button><button type="button" class="button" data-bulk-queue="hck" data-excluded="1" disabled>Exclude from HCK</button><button type="button" class="button" data-bulk-queue="hck" data-excluded="0" disabled>Restore HCK</button></div>
   <div class="hc-agent-bulk-queue-meta"><label>Optional expiry<input type="datetime-local" id="hc-agent-bulk-queue-expiry"></label><label>Reason<input type="text" id="hc-agent-bulk-queue-reason" maxlength="500" placeholder="e.g. Training or leave"></label></div>
  </div>
  <div class="hc-agent-table-wrap"><table class="widefat striped"><thead><tr><th><input type="checkbox" id="hc-agent-select-all" aria-label="Select all agents"></th><th>Agent</th><th>Availability</th><th>Product workload</th><th>Ticket overview</th><th>Actions</th></tr></thead><tbody id="hc-agent-directory-body"><tr><td colspan="6"><div class="hc-agent-empty">Loading agent directory…</div></td></tr></tbody></table></div><div id="hc-agent-manage-result" class="hc-agent-result" aria-live="polite"></div>
 </section>
        <?php elseif ($agent_view === 'teams'): ?>
            <?php if (class_exists('HC_Agent_Team_Management')) { HC_Agent_Team_Management::render_admin_panel(); } ?>
        <?php elseif ($agent_view === 'announcements'): ?>
            <?php if (class_exists('HC_Agent_Announcements')) { HC_Agent_Announcements::render_admin_panel(); } ?>
        <?php elseif ($agent_view === 'bug-reports'): ?>
            <?php if (class_exists('HC_Agent_Bug_Reports')) { HC_Agent_Bug_Reports::render_admin_panel(); } ?>
        <?php endif; ?>
    </main>
</div>
<style>
#hc-agents-admin{--ha-ink:#20243a;--ha-muted:#737990;--ha-line:#e8eaf1;--ha-primary:#5146bd;max-width:1420px;color:var(--ha-ink);padding:8px 12px 32px 0}#hc-agents-admin *{box-sizing:border-box}#hc-agents-admin .hc-agents-hero{display:flex;align-items:center;gap:17px;padding:24px 26px;margin:12px 0 20px;background:linear-gradient(115deg,#24234d,#5146bd 72%,#7770d6);border-radius:18px;color:#fff;box-shadow:0 12px 28px #29265f20}#hc-agents-admin .hc-agents-hero-icon{width:54px;height:54px;display:grid;place-items:center;border-radius:16px;background:#ffffff20;font-size:23px}#hc-agents-admin .hc-agents-eyebrow,#hc-agents-admin .hc-agents-kicker{font-size:10px;letter-spacing:.12em;font-weight:800;opacity:.78}#hc-agents-admin .hc-agents-hero h1{color:#fff;font-size:25px;margin:4px 0}#hc-agents-admin .hc-agents-hero p{color:#e5e4ff;margin:0;font-size:13px}#hc-agents-admin .hc-agents-portal-link{margin-left:auto;display:inline-flex;gap:8px;align-items:center;padding:10px 14px;border:1px solid #ffffff55;border-radius:10px;color:#fff;text-decoration:none;font-weight:650;font-size:12px}#hc-agents-admin .hc-agents-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:18px;margin-bottom:18px}#hc-agents-admin .hc-agents-card{background:#fff;border:1px solid var(--ha-line);border-radius:16px;padding:23px;box-shadow:0 5px 18px #25264a08}#hc-agents-admin .hc-agents-card-head{display:flex;justify-content:space-between;gap:15px;margin-bottom:19px}#hc-agents-admin h2{font-size:17px;line-height:1.3;margin:5px 0 6px;color:var(--ha-ink)}#hc-agents-admin .hc-agents-card p{color:var(--ha-muted);font-size:12px;margin:0;line-height:1.6}#hc-agents-admin .hc-agents-kicker{color:#7770bf;opacity:1}#hc-agents-admin .hc-agents-head-icon{width:40px;height:40px;flex:0 0 40px;border-radius:12px;display:grid;place-items:center;background:#f0efff;color:#5a50bf;font-size:16px}#hc-agents-admin .hc-agent-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}#hc-agents-admin .hc-agent-form label,#hc-agents-admin .hc-template-field{display:grid;gap:7px;font-size:12px;font-weight:700;color:#41465d}#hc-agents-admin #hc-agent-manager-field[hidden]{display:none!important}#hc-agents-admin input,#hc-agents-admin textarea,#hc-agents-admin select{width:100%;border:1px solid #dfe2ec;border-radius:9px;padding:10px 12px;min-height:40px;color:#252940;background:#fff;box-shadow:none;font-size:13px}#hc-agents-admin textarea{line-height:1.65;resize:vertical}#hc-agents-admin input:focus,#hc-agents-admin textarea:focus{border-color:#8279db;box-shadow:0 0 0 3px #8178d51c;outline:0}#hc-agents-admin .hc-agent-form-foot{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:5px}#hc-agents-admin .hc-agent-form-foot small{color:#7a8094;font-size:11px}#hc-agents-admin .hc-agent-form-foot small i{color:#258765;margin-right:5px}#hc-agents-admin .button-primary{background:var(--ha-primary)!important;border-color:var(--ha-primary)!important;border-radius:9px!important;padding:5px 15px!important;min-height:38px!important;display:inline-flex!important;align-items:center;gap:8px;font-weight:650!important}#hc-agents-admin .hc-agent-result{grid-column:1/-1;font-size:12px;color:#258765}#hc-agents-admin .hc-agent-url{display:flex;align-items:center;gap:8px;margin:17px 0;padding:10px;border:1px solid #e6e5f4;border-radius:10px;background:#f8f8fd}#hc-agents-admin .hc-agent-url code{font-size:11px;overflow-wrap:anywhere;flex:1;color:#5146bd}#hc-agents-admin .hc-copy-agent-url{border:0;background:#ecebfb;color:#5146bd;width:32px;height:32px;border-radius:8px;cursor:pointer}#hc-agents-admin .hc-agent-count{display:inline-grid;place-items:center;min-width:23px;height:23px;padding:0 6px;border-radius:99px;background:#efefff;color:#5146bd;font-size:11px;vertical-align:middle}#hc-agents-admin .hc-agent-table-wrap{overflow:auto}#hc-agents-admin .hc-agent-table-wrap table{border:0;box-shadow:none}#hc-agents-admin .hc-agent-table-wrap th{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#777d91;padding:12px}#hc-agents-admin .hc-agent-table-wrap td{font-size:12px;padding:13px 12px;color:#555b70;vertical-align:middle}#hc-agents-admin .hc-agent-state{display:inline-flex;align-items:center;gap:6px;padding:5px 8px;border-radius:99px;font-size:10px;font-weight:700}#hc-agents-admin .hc-agent-state i{width:6px;height:6px;border-radius:50%;background:currentColor}#hc-agents-admin .hc-agent-state.is-online{background:#eaf8f1;color:#22865e}#hc-agents-admin .hc-agent-state.is-offline{background:#f1f2f6;color:#777d90}#hc-agents-admin .hc-agent-empty{display:grid;justify-items:center;gap:7px;padding:28px;color:#888da0;font-size:12px}#hc-agents-admin .hc-agent-empty i{font-size:24px;color:#7770bf}#hc-agents-admin .hc-agent-empty strong{color:#41465d}#hc-agents-admin .hc-agents-guide ul{list-style:none;padding:0;margin:0;display:grid;gap:11px}#hc-agents-admin .hc-agents-guide li{font-size:12px;color:#555b70}#hc-agents-admin .hc-agents-guide li i{color:#26936d;margin-right:8px}#hc-agents-admin .hc-template-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(300px,.95fr);gap:22px}#hc-agents-admin .hc-template-tabs{display:flex;gap:7px;padding:5px;background:#f4f4fa;border-radius:11px;margin-bottom:18px}#hc-agents-admin .hc-template-tabs button{border:0;background:transparent;color:#70758a;padding:10px 13px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer}#hc-agents-admin .hc-template-tabs button.is-active{background:#fff;color:#5146bd;box-shadow:0 2px 8px #25264a12}#hc-agents-admin .hc-template-panel[hidden]{display:none}#hc-agents-admin .hc-template-panel{display:grid;gap:14px}#hc-agents-admin .hc-template-tokens{margin-top:17px;padding:14px;border:1px solid #e9e9f2;border-radius:11px;background:#fafaff}#hc-agents-admin .hc-template-tokens strong{font-size:12px}#hc-agents-admin .hc-template-tokens p{margin:3px 0 10px;font-size:11px}#hc-agents-admin .hc-template-tokens>div{display:flex;flex-wrap:wrap;gap:7px}#hc-agents-admin .hc-template-tokens button{border:1px solid #dedcf4;background:#fff;color:#5146bd;border-radius:7px;padding:6px 9px;font:600 11px monospace;cursor:pointer}#hc-agents-admin .hc-template-preview{border:1px solid #e7e8f0;border-radius:13px;background:#f7f8fc;padding:15px}#hc-agents-admin .hc-preview-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;color:#6d7288;font-size:10px;font-weight:800;letter-spacing:.09em}#hc-agents-admin .hc-preview-live{color:#258765;letter-spacing:0}#hc-agents-admin .hc-preview-live i{display:inline-block;width:6px;height:6px;border-radius:50%;background:#2cba82;margin-right:5px}#hc-agents-admin .hc-preview-mail{background:#fff;border:1px solid #e9eaf1;border-radius:10px;padding:20px;box-shadow:0 4px 14px #25264a08}#hc-agents-admin .hc-preview-brand{display:flex;align-items:center;gap:10px;margin-bottom:17px}#hc-agents-admin .hc-preview-brand-icon{width:34px;height:34px;border-radius:10px;background:#efefff;color:#5146bd;display:grid;place-items:center}#hc-agents-admin .hc-preview-brand b,#hc-agents-admin .hc-preview-brand small{display:block}#hc-agents-admin .hc-preview-brand b{font-size:12px}#hc-agents-admin .hc-preview-brand small{font-size:10px;color:#8a8fa1;margin-top:2px}#hc-agents-admin .hc-preview-divider{height:1px;background:#eceef3;margin-bottom:17px}#hc-agents-admin .hc-preview-subject-label{font-size:9px;color:#9297a7;font-weight:800;letter-spacing:.1em}#hc-agents-admin .hc-preview-mail h3{font-size:16px;margin:5px 0 15px;color:#252940;overflow-wrap:anywhere}#hc-agents-admin .hc-preview-body{font-size:12px;line-height:1.75;color:#50566b;white-space:pre-wrap;overflow-wrap:anywhere;min-height:130px}#hc-agents-admin .hc-preview-footer{border-top:1px solid #eceef3;margin-top:19px;padding-top:12px;color:#999eac;font-size:10px}#hc-agents-admin .hc-preview-note{font-size:10px!important;margin:10px 2px 0!important}#hc-agents-admin .hc-template-save{display:flex;justify-content:space-between;align-items:center;gap:14px;border-top:1px solid #eceef3;margin-top:22px;padding-top:17px}#hc-agents-admin .hc-template-save>span{font-size:11px;color:#7a8094}#hc-agents-admin .hc-template-save>span i{color:#7770bf;margin-right:5px}
@media(max-width:900px){#hc-agents-admin .hc-template-layout{grid-template-columns:1fr}#hc-agents-admin .hc-template-preview{max-width:none}}@media(max-width:680px){#hc-agents-admin{padding-right:10px}#hc-agents-admin .hc-agents-hero{align-items:flex-start;flex-wrap:wrap;padding:18px}#hc-agents-admin .hc-agents-portal-link{margin:4px 0 0 70px}#hc-agents-admin .hc-agents-grid{grid-template-columns:1fr}#hc-agents-admin .hc-agent-form{grid-template-columns:1fr}#hc-agents-admin .hc-agent-form-foot{align-items:flex-start;flex-direction:column}#hc-agents-admin .hc-template-save{align-items:flex-start;flex-direction:column}#hc-agents-admin .hc-agents-card{padding:17px}}

#hc-agents-admin .hc-agent-directory{margin:18px 0}.hc-agent-directory-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 14px}.hc-agent-directory-tools input{max-width:430px}.hc-agent-directory-tools span,.hc-agent-subline{font-size:11px;color:#858ba0}.hc-agent-subline{display:block;margin-top:4px}.hc-agent-capacity{max-width:72px!important;min-height:34px!important}.hc-agent-actions{display:flex;gap:6px;flex-wrap:wrap}.hc-agent-actions button{border:1px solid #e0e3ed;background:#fff;color:#454b60;border-radius:7px;padding:7px 9px;font-size:10px;font-weight:650;cursor:pointer}.hc-agent-actions button:hover{border-color:#8178d5;color:#5146bd;background:#f8f7ff}.hc-agent-result .hc-generated-credentials{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:10px 12px;margin-top:8px;background:#effaf4;border:1px solid #ccebd9;border-radius:9px;color:#176b47}.hc-generated-credentials code{font-size:13px;font-weight:700}.hc-generated-credentials button{border:0;background:#d9f2e4;color:#176b47;border-radius:6px;padding:6px 9px;cursor:pointer}

/* v87 storage governance layout */
#hc-agents-admin .hc-agent-retention{padding:clamp(17px,2.4vw,27px);background:linear-gradient(150deg,#fff 0%,#fbfbff 100%)}
#hc-agents-admin .hc-agent-retention .hc-agents-card-head{align-items:flex-start;margin-bottom:16px}
#hc-agents-admin .hc-retention-summary{display:flex;align-items:center;gap:12px;padding:13px 15px;margin:0 0 20px;border:1px solid #e2e4f4;border-radius:13px;background:#f7f7ff;min-width:0}
#hc-agents-admin .hc-retention-summary-icon{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;border-radius:11px;background:#e9e7ff;color:#5549b7}
#hc-agents-admin .hc-retention-summary>div{display:grid;gap:3px;min-width:0;flex:1}
#hc-agents-admin .hc-retention-summary strong{font-size:12px;color:#302d5a}
#hc-agents-admin .hc-retention-summary small{font-size:10px;line-height:1.5;color:#737990;overflow-wrap:anywhere}
#hc-agents-admin .hc-retention-summary code{font-size:10px;color:#5146bd;background:#eeedff;padding:2px 4px;border-radius:4px}
#hc-agents-admin .hc-retention-status{display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;padding:6px 9px;border-radius:99px;background:#eaf8f1;color:#21845e;font-size:10px;font-weight:750}
#hc-agents-admin .hc-retention-status i{width:6px;height:6px;border-radius:50%;background:#28a46d}
#hc-agents-admin .hc-retention-section-title{display:flex;align-items:center;gap:10px;margin:18px 0 12px;padding-top:15px;border-top:1px solid #eceef4}
#hc-agents-admin .hc-retention-section-title>span{display:grid;place-items:center;width:27px;height:27px;flex:0 0 27px;border-radius:9px;background:#eeedff;color:#5146bd;font-size:10px;font-weight:800}
#hc-agents-admin .hc-retention-section-title>div{display:grid;gap:2px}
#hc-agents-admin .hc-retention-section-title strong{font-size:12px;color:#30354a}
#hc-agents-admin .hc-retention-section-title small{font-size:10px;color:#81869a;line-height:1.45}
#hc-agents-admin .hc-retention-form{display:grid;grid-template-columns:minmax(0,1fr) minmax(180px,.7fr);gap:10px 15px;align-items:center}
#hc-agents-admin .hc-retention-form>label:not(.hc-retention-toggle){font-size:11px;font-weight:700;color:#555b70}
#hc-agents-admin .hc-retention-form>select{max-width:100%;min-height:42px}
#hc-agents-admin .hc-retention-form .hc-retention-section-title{grid-column:1/-1;margin-bottom:0}
#hc-agents-admin .hc-retention-toggle{grid-column:1/-1;display:flex;align-items:center;gap:11px;padding:13px;border:1px solid #e7e8f1;border-radius:12px;background:#fff;cursor:pointer}
#hc-agents-admin .hc-retention-toggle input{position:absolute;opacity:0;width:1px;height:1px}
#hc-agents-admin .hc-retention-toggle-ui{position:relative;width:36px;height:21px;flex:0 0 36px;border-radius:99px;background:#cbd0dc;transition:background .18s}
#hc-agents-admin .hc-retention-toggle-ui:after{content:'';position:absolute;top:3px;left:3px;width:15px;height:15px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0002;transition:transform .18s}
#hc-agents-admin .hc-retention-toggle input:checked+.hc-retention-toggle-ui{background:#5b50bd}
#hc-agents-admin .hc-retention-toggle input:checked+.hc-retention-toggle-ui:after{transform:translateX(15px)}
#hc-agents-admin .hc-retention-toggle>span:last-child{display:grid;gap:3px}
#hc-agents-admin .hc-retention-toggle strong{font-size:11px;color:#3e4358}
#hc-agents-admin .hc-retention-toggle small{font-size:10px;color:#81869a;line-height:1.45}
#hc-agents-admin .hc-retention-actions{grid-column:1/-1;display:flex;justify-content:flex-start;margin-top:3px}
#hc-agents-admin .hc-retention-actions .button-primary{min-height:40px!important}
#hc-agents-admin .hc-retention-manual{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:13px;border:1px solid #e7e8f1;border-radius:12px;background:#fff}
#hc-agents-admin .hc-retention-manual>div{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-retention-manual strong{font-size:11px;color:#41465d}
#hc-agents-admin .hc-retention-manual small{font-size:10px;line-height:1.5;color:#81869a}
#hc-agents-admin .hc-retention-manual form{flex:0 0 auto}
#hc-agents-admin .hc-retention-manual .button{display:inline-flex;align-items:center;gap:7px;min-height:37px;border-radius:9px;padding:5px 12px}
#hc-agents-admin .hc-retention-last-run{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px;color:#81869a;font-size:10px}
#hc-agents-admin .hc-retention-last-run strong{color:#555b70;font-weight:650}
#hc-agents-admin .hc-retention-count{margin-left:auto;padding:5px 8px;border-radius:7px;background:#f0f1f6;color:#626a7e;font-weight:700}
@media(max-width:782px){#hc-agents-admin .hc-retention-summary{align-items:flex-start;flex-wrap:wrap}#hc-agents-admin .hc-retention-status{margin-left:48px}#hc-agents-admin .hc-retention-form{grid-template-columns:1fr;gap:7px}#hc-agents-admin .hc-retention-form>select{width:100%}#hc-agents-admin .hc-retention-form .hc-retention-section-title{margin-top:14px}#hc-agents-admin .hc-retention-actions{width:100%}#hc-agents-admin .hc-retention-actions .button{width:100%;justify-content:center}#hc-agents-admin .hc-retention-manual{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-retention-manual form,.hc-retention-manual form .button{width:100%}#hc-agents-admin .hc-retention-manual .button{justify-content:center}#hc-agents-admin .hc-retention-count{margin-left:0}}

.hc-support-file-name{display:block;min-width:0;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

#hc-agents-admin .hc-agents-workspace-nav{position:sticky;top:14px;z-index:25;display:flex;flex-wrap:wrap;gap:7px;padding:8px;margin:0 0 18px;border:1px solid #e6e9f1;border-radius:13px;background:rgba(250,251,254,.96);box-shadow:0 4px 14px rgba(25,35,60,.04);backdrop-filter:blur(12px)}
#hc-agents-admin .hc-agents-workspace-nav a{display:inline-flex;align-items:center;gap:8px;padding:10px 13px;border:1px solid transparent;border-radius:9px;background:#fff;color:#515a70;text-decoration:none;font-size:11px;font-weight:750;transition:all .15s}
#hc-agents-admin .hc-agents-workspace-nav a:hover{border-color:#dcd9f5;background:#f8f7ff;color:#5146bd}
#hc-agents-admin .hc-agents-card[id]{scroll-margin-top:86px}
#hc-agents-admin .hc-agents-card{scroll-margin-top:86px}
#hc-agents-admin .hc-agent-directory-tools{flex-wrap:wrap;padding:12px;border:1px solid #edf0f5;border-radius:11px;background:#fafbfe}
#hc-agents-admin .hc-agent-table-wrap{border:1px solid #e9ecf2;border-radius:11px}
#hc-agents-admin .hc-agent-table-wrap table{min-width:760px}
#hc-agents-admin .hc-agent-table-wrap thead th{position:sticky;top:0;background:#f8f9fc;z-index:1}
#hc-agents-admin .hc-agent-actions button:focus-visible,#hc-agents-admin .hc-agents-workspace-nav a:focus-visible{outline:3px solid #aaa4ef;outline-offset:2px}
@media(max-width:850px){#hc-agents-admin .hc-agents-workspace-nav{position:static;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}#hc-agents-admin .hc-agents-workspace-nav a{justify-content:flex-start;min-width:0}}
@media(max-width:520px){#hc-agents-admin .hc-agents-workspace-nav{grid-template-columns:1fr}#hc-agents-admin .hc-agents-workspace-nav a{width:100%}#hc-agents-admin .hc-agent-directory-tools>div{display:flex;width:100%;gap:7px}#hc-agents-admin .hc-agent-directory-tools>div button{flex:1}}

/* v193 Support Agents console: consistent spacing, resilient grids and readable controls */
#hc-agents-admin{max-width:1540px;margin:18px 18px 34px 0;color:#253149}
#hc-agents-admin .hc-agents-hero{position:relative;overflow:hidden;border:1px solid #dfe5f0;border-radius:18px;padding:26px 28px;background:linear-gradient(120deg,#fff 0%,#f4f6ff 60%,#eef8ff 100%);box-shadow:0 10px 28px rgba(31,48,82,.055)}
#hc-agents-admin .hc-agents-hero:after{content:"";position:absolute;right:-70px;top:-120px;width:240px;height:240px;border-radius:50%;background:radial-gradient(circle,rgba(99,102,241,.14),transparent 70%);pointer-events:none}
#hc-agents-admin .hc-agents-hero h1{font-size:clamp(24px,2.5vw,32px);letter-spacing:-.04em;color:#1d2940;margin:5px 0 7px}
#hc-agents-admin .hc-agents-hero p{max-width:700px;color:#718096;font-size:13px;line-height:1.65}
#hc-agents-admin .hc-agents-grid{align-items:start;gap:18px;margin-top:18px}
#hc-agents-admin .hc-agents-card{min-width:0;border:1px solid #e4e9f1;border-radius:16px;background:#fff;box-shadow:0 5px 18px rgba(25,39,66,.035);padding:clamp(16px,2vw,23px)}
#hc-agents-admin .hc-agents-card-head{gap:14px;padding-bottom:15px;border-bottom:1px solid #edf0f5}
#hc-agents-admin .hc-agents-card-head h2{font-size:16px;letter-spacing:-.02em;color:#24334b}
#hc-agents-admin .hc-agents-card-head p{font-size:11px;line-height:1.6;color:#8290a4}
#hc-agents-admin .hc-agents-workspace-nav{top:8px;border:1px solid #e4e9f1;background:rgba(250,251,254,.96);box-shadow:0 5px 16px rgba(25,35,60,.045)}
#hc-agents-admin .hc-agent-form{gap:14px}
#hc-agents-admin .hc-agent-form label{min-width:0}
#hc-agents-admin .hc-agent-form input,#hc-agents-admin .hc-agent-form select,#hc-agents-admin textarea{box-sizing:border-box;max-width:100%;border:1px solid #dfe5ef;border-radius:9px;box-shadow:none;min-height:40px}
#hc-agents-admin .hc-agent-form input:focus,#hc-agents-admin .hc-agent-form select:focus,#hc-agents-admin textarea:focus{border-color:#8d8be0;box-shadow:0 0 0 3px rgba(99,102,241,.12);outline:0}
#hc-agents-admin .hc-agent-table-wrap{max-width:100%;overflow:auto;box-shadow:none}
#hc-agents-admin .hc-agent-table-wrap table{width:100%;border-collapse:separate;border-spacing:0}
#hc-agents-admin .hc-agent-table-wrap th{padding:12px 13px;color:#77849a;font-size:9px;letter-spacing:.07em;text-transform:uppercase}
#hc-agents-admin .hc-agent-table-wrap td{padding:12px 13px;vertical-align:middle}
#hc-agents-admin .hc-agent-actions{gap:6px}
#hc-agents-admin .hc-agent-actions button{min-height:32px;padding:7px 9px;border-radius:8px;font-size:10px}
#hc-agents-admin .hc-agent-result,#hc-agents-admin #hc-agent-manage-result,#hc-agents-admin #hc-agent-directory-status{overflow-wrap:anywhere;line-height:1.55}
#hc-agents-admin button:focus-visible,#hc-agents-admin a:focus-visible{outline:3px solid rgba(99,102,241,.35);outline-offset:2px}
@media(max-width:782px){#hc-agents-admin{margin-right:10px}#hc-agents-admin .hc-agents-grid{grid-template-columns:minmax(0,1fr)}#hc-agents-admin .hc-agent-table-wrap table{min-width:800px}}
@media(max-width:520px){#hc-agents-admin .hc-agents-hero{padding:17px;border-radius:14px}#hc-agents-admin .hc-agents-card{padding:15px}#hc-agents-admin .hc-agent-directory-tools{align-items:stretch}#hc-agents-admin .hc-agent-directory-tools input{width:100%;max-width:none}}


/* v195: restore the purple/blue support hero and its high-contrast action. */
#hc-agents-admin .hc-agents-hero{background:linear-gradient(118deg,#111827 0%,#24234d 38%,#5146bd 72%,#315f9e 100%)!important;border:1px solid #343b70!important;color:#fff!important}
#hc-agents-admin .hc-agents-hero h1{color:#fff!important}
#hc-agents-admin .hc-agents-hero p{color:#e3e7ff!important}
#hc-agents-admin .hc-agents-portal-link{position:relative;z-index:1;flex:0 0 auto;background:linear-gradient(135deg,#5146bd 0%,#6558d8 55%,#3974c9 100%);border:1px solid rgba(255,255,255,.32);color:#fff!important;text-shadow:0 1px 1px rgba(20,24,70,.18);box-shadow:0 7px 18px rgba(75,70,189,.22)}
#hc-agents-admin .hc-agents-portal-link:hover,#hc-agents-admin .hc-agents-portal-link:focus{background:linear-gradient(135deg,#40359f 0%,#5146bd 55%,#285eaa 100%);color:#fff!important;transform:translateY(-1px);outline:2px solid rgba(81,70,189,.18);outline-offset:2px}
#hc-agents-admin .hc-agents-disclosure{margin:0 0 22px;border:1px solid #e4e9f1;border-radius:15px;background:#fff;overflow:hidden;box-shadow:0 4px 14px rgba(25,39,66,.03)}
#hc-agents-admin .hc-agents-disclosure>summary{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 19px;cursor:pointer;list-style:none;color:#253149}
#hc-agents-admin .hc-agents-disclosure>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agents-disclosure>summary span{display:grid;gap:4px}
#hc-agents-admin .hc-agents-disclosure>summary strong{font-size:13px}
#hc-agents-admin .hc-agents-disclosure>summary small{font-size:11px;color:#8290a4}
#hc-agents-admin .hc-agents-disclosure>summary>i{color:#7770bf;transition:transform .18s}
#hc-agents-admin .hc-agents-disclosure[open]>summary{border-bottom:1px solid #edf0f5;background:#fafbff}
#hc-agents-admin .hc-agents-disclosure[open]>summary>i{transform:rotate(180deg)}
#hc-agents-admin .hc-agents-disclosure .hc-agents-card{border:0;border-radius:0;box-shadow:none;margin:0}

/* v0.1.30 — focused agent creation form */
#hc-agents-admin .hc-agent-form-clean{display:grid;grid-template-columns:minmax(0,1fr);gap:16px}
#hc-agents-admin .hc-agent-primary-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px}
#hc-agents-admin .hc-agent-primary-grid>label{display:grid;align-content:start;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-primary-grid>label>span,
#hc-agents-admin .hc-agent-advanced-grid>label>span{color:#41465d;font-size:12px;font-weight:750}
#hc-agents-admin .hc-agent-primary-grid input{min-height:44px}
#hc-agents-admin .hc-agent-capacity-row{display:grid;grid-template-columns:minmax(0,1fr) 112px auto;align-items:center;gap:14px;padding:14px 16px;border:1px solid #e4e7f0;border-radius:12px;background:#f8f9fd}
#hc-agents-admin .hc-agent-capacity-row>div{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-agent-capacity-row>div strong{font-size:12px;color:#343a50}
#hc-agents-admin .hc-agent-capacity-row>div small{font-size:10px;line-height:1.5;color:#7b8295}
#hc-agents-admin .hc-agent-capacity-row>label{display:block;margin:0}
#hc-agents-admin .hc-agent-capacity-row input{min-height:42px;text-align:center;font-size:15px;font-weight:800}
#hc-agents-admin .hc-agent-capacity-default{font-size:10px;color:#717990;white-space:nowrap}
#hc-agents-admin .hc-agent-advanced{border:1px solid #e7e9f0;border-radius:12px;background:#fff;overflow:hidden}
#hc-agents-admin .hc-agent-advanced>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;cursor:pointer;list-style:none}
#hc-agents-admin .hc-agent-advanced>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agent-advanced>summary>span{display:grid;gap:3px}
#hc-agents-admin .hc-agent-advanced>summary strong{font-size:12px;color:#3c4359}
#hc-agents-admin .hc-agent-advanced>summary small{font-size:10px;color:#858ca0;font-weight:500}
#hc-agents-admin .hc-agent-advanced>summary>i{color:#7770bf;transition:transform .18s}
#hc-agents-admin .hc-agent-advanced[open]>summary{border-bottom:1px solid #eceef3;background:#fafbff}
#hc-agents-admin .hc-agent-advanced[open]>summary>i{transform:rotate(180deg)}
#hc-agents-admin .hc-agent-advanced-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px;padding:16px}
#hc-agents-admin .hc-agent-advanced-grid>label{display:grid;align-content:start;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-auto-password{display:grid;align-content:start;gap:8px}
#hc-agents-admin .hc-agent-auto-password p{font-size:10px;margin:0;color:#7b8295}
#hc-agents-admin .hc-agent-auto-password>button{justify-self:start}
#hc-agents-admin #hc-agent-generated-password{display:grid;gap:6px;padding:10px;border:1px solid #dcefe4;border-radius:9px;background:#f4fbf6}
#hc-agents-admin #hc-agent-generated-password small{font-size:10px;color:#63806e}
#hc-agents-admin #hc-agent-manual-password{display:grid;align-content:start;gap:7px}
#hc-agents-admin .hc-agent-form-clean [hidden]{display:none!important}
#hc-agents-admin .hc-agent-form-foot{border-top:1px solid #eceef3;padding-top:15px;align-items:center}
#hc-agents-admin .hc-agent-form-foot>small{max-width:660px;line-height:1.5}
#hc-agents-admin .hc-agent-form-foot .button-primary{min-height:42px!important;padding:6px 18px!important}
#hc-agents-admin .hc-agent-result:empty{display:none}
@media(max-width:680px){
 #hc-agents-admin .hc-agent-primary-grid,#hc-agents-admin .hc-agent-advanced-grid{grid-template-columns:minmax(0,1fr)}
 #hc-agents-admin .hc-agent-capacity-row{grid-template-columns:minmax(0,1fr) 92px;gap:8px 12px}
 #hc-agents-admin .hc-agent-capacity-default{grid-column:1/-1}
 #hc-agents-admin .hc-agent-form-foot{align-items:stretch;flex-direction:column}
 #hc-agents-admin .hc-agent-form-foot .button-primary{justify-content:center;width:100%}
}

/* v0.1.31 — compact agent directory and grouped account actions */
#hc-agents-admin .hc-agent-table-wrap{overflow-x:auto}
#hc-agents-admin .hc-agent-table-wrap table{width:100%;min-width:760px;border-collapse:separate;border-spacing:0}
#hc-agents-admin .hc-agent-table-wrap th:first-child,#hc-agents-admin .hc-agent-table-wrap td:first-child{width:38px;text-align:center}
#hc-agents-admin .hc-agent-identity{display:grid;gap:4px;min-width:0}
#hc-agents-admin .hc-agent-identity>strong{font-size:12px;color:#343a50;overflow-wrap:anywhere}
#hc-agents-admin .hc-agent-login{justify-self:start;padding:2px 5px;border-radius:5px;background:#f4f5fa;color:#788096;font-size:10px}
#hc-agents-admin .hc-agent-workload{display:grid;grid-template-columns:minmax(100px,1fr) 78px;align-items:center;gap:11px;min-width:0}
#hc-agents-admin .hc-agent-workload-main{display:grid;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-workload-summary{display:flex;align-items:baseline;gap:6px}
#hc-agents-admin .hc-agent-workload-summary strong{font-size:12px;color:#343a50;font-variant-numeric:tabular-nums}
#hc-agents-admin .hc-agent-workload-summary small{font-size:9px;color:#8a90a1}
#hc-agents-admin .hc-agent-workload-meter{height:6px;overflow:hidden;border-radius:99px;background:#edf0f5}
#hc-agents-admin .hc-agent-workload-meter span{display:block;height:100%;border-radius:inherit;background:#6c63ca;transition:width .2s ease}
#hc-agents-admin .hc-agent-workload-meter[aria-label^="0 of"] span{background:#aeb5c3}
#hc-agents-admin .hc-agent-capacity-field{display:grid;grid-template-columns:auto 1fr;align-items:center;gap:5px;margin:0;color:#8990a2;font-size:9px;font-weight:650}
#hc-agents-admin .hc-agent-capacity-field input{width:52px;min-height:32px;padding:5px 6px;text-align:center;font-size:11px;font-weight:750}
#hc-agents-admin .hc-agent-row-actions{display:flex;justify-content:flex-end}
#hc-agents-admin .hc-agent-menu{position:relative}
#hc-agents-admin .hc-agent-menu>summary{display:grid;place-items:center;width:34px;height:34px;border:1px solid #e1e5ed;border-radius:9px;background:#fff;color:#596176;cursor:pointer;list-style:none}
#hc-agents-admin .hc-agent-menu>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agent-menu>summary:hover,#hc-agents-admin .hc-agent-menu[open]>summary{border-color:#cecaf1;background:#f6f5ff;color:#5146bd}
#hc-agents-admin .hc-agent-menu-panel{position:static;display:grid;gap:3px;width:190px;max-width:min(190px,100%);margin:7px 0 0 auto;padding:6px;border:1px solid #e2e6ee;border-radius:11px;background:#fff;box-shadow:0 8px 20px rgba(24,34,58,.10)}
#hc-agents-admin .hc-agent-menu-panel button{display:flex;align-items:center;gap:9px;width:100%;min-height:35px;padding:7px 9px;border:0;border-radius:7px;background:transparent;color:#4c5368;text-align:left;font-size:11px;font-weight:650;cursor:pointer}
#hc-agents-admin .hc-agent-menu-panel button:hover{background:#f5f6fa;color:#443aa8}
#hc-agents-admin .hc-agent-menu-panel button i{width:14px;text-align:center;color:#858ca0}
#hc-agents-admin .hc-agent-menu-panel button.is-danger{color:#b33d4b}
#hc-agents-admin .hc-agent-menu-panel button.is-danger i{color:#b33d4b}
#hc-agents-admin .hc-agent-menu-panel button.is-danger:hover{background:#fff2f2}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{flex:1 1 100%;color:#788196}
@media(max-width:600px){
 #hc-admin-body{}
 #hc-agents-admin .hc-agent-table-wrap{overflow:visible!important}
 #hc-agents-admin .hc-agent-table-wrap table{display:block!important;width:100%!important;min-width:0!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap thead{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:9px!important;width:100%!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{position:relative!important;display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:7px 10px!important;width:100%!important;min-width:0!important;padding:12px!important;border:1px solid #e5eaf1!important;border-radius:13px!important;background:#fff!important;box-shadow:0 3px 12px rgba(25,39,66,.035)!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td{display:block!important;min-width:0!important;width:auto!important;padding:5px 2px!important;border:0!important;text-align:left!important;overflow-wrap:anywhere!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td:first-child{position:absolute!important;top:12px!important;right:12px!important;width:auto!important;padding:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Agent"]{grid-column:1/-1!important;padding-right:38px!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Availability"],
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Workload & capacity"]{grid-column:span 1!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Actions"]{grid-column:1/-1!important;padding-top:8px!important;border-top:1px solid #f0f2f6!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label]:before{content:attr(data-label);display:block;margin-bottom:5px;color:#9aa3b2;font-size:8px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
 #hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 78px;gap:8px}
 #hc-agents-admin .hc-agent-row-actions{justify-content:flex-end}
 #hc-agents-admin .hc-agent-menu-panel{margin-right:0}
 #hc-agents-admin .hc-agent-table-wrap tbody tr:not([data-agent-row]){display:block!important;width:100%!important}
}

/* v0.1.38 premium directory controls and responsive action treatment */
#hc-agents-admin .button,
#hc-agents-admin button:not(.hc-agent-menu-panel button):not(.hc-template-tabs button){
 box-sizing:border-box;min-height:38px;padding:9px 13px;border:1px solid #d9dfeb;border-radius:10px;
 background:#fff;color:#46536a;font:700 11px Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
 line-height:1.2;box-shadow:0 1px 2px rgba(20,32,55,.035);cursor:pointer;transition:background .16s,border-color .16s,color .16s,box-shadow .16s,transform .16s
}
#hc-agents-admin .button:hover,
#hc-agents-admin button:not(.hc-agent-menu-panel button):not(.hc-template-tabs button):hover{
 border-color:#aaa5e5;background:#f8f7ff;color:#453cac;box-shadow:0 3px 10px rgba(65,58,155,.08)
}
#hc-agents-admin .button:focus-visible,
#hc-agents-admin button:focus-visible{outline:3px solid rgba(89,79,190,.22);outline-offset:2px}
#hc-agents-admin .button:disabled,
#hc-agents-admin button:disabled{opacity:.48;cursor:not-allowed;box-shadow:none}
#hc-agents-admin .button-primary,
#hc-agents-admin .button.button-primary,
#hc-agents-admin .hc-agent-form-foot .button-primary{
 border-color:#5146bd!important;background:linear-gradient(135deg,#5a50c8,#4940aa)!important;color:#fff!important;
 box-shadow:0 5px 13px rgba(76,66,173,.18)!important
}
#hc-agents-admin .button-primary:hover,
#hc-agents-admin .button.button-primary:hover,
#hc-agents-admin .hc-agent-form-foot .button-primary:hover{
 border-color:#3e3699!important;background:linear-gradient(135deg,#4f46b5,#3e3699)!important;color:#fff!important;transform:translateY(-1px)
}
#hc-agents-admin .button-link-delete,
#hc-agents-admin .hc-agent-menu-panel button.is-danger{color:#a93e4b!important}
#hc-agents-admin .button-link-delete{border-color:#f0dadd!important;background:#fff8f8!important}
#hc-agents-admin .button-link-delete:hover{border-color:#e9bfc5!important;background:#fff0f1!important;color:#9d2638!important}
#hc-agents-admin .hc-agents-hero{min-width:0}
#hc-agents-admin .hc-agents-card{min-width:0}
#hc-agents-admin .hc-agent-directory-tools{display:grid;grid-template-columns:minmax(220px,1fr) auto;align-items:center;gap:10px}
#hc-agents-admin .hc-agent-directory-tools input{width:100%;max-width:none;min-height:41px;border-radius:10px;background:#fbfcfe}
#hc-agents-admin .hc-agent-directory-tools>div{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1;min-height:16px}
#hc-agents-admin .hc-agent-table-wrap{max-width:100%;border:1px solid #edf0f5;border-radius:12px}
#hc-agents-admin .hc-agent-table-wrap table{width:100%;border-collapse:separate;border-spacing:0}
#hc-agents-admin .hc-agent-table-wrap th{background:#f8f9fc;color:#727e92;font-size:9px;letter-spacing:.08em}
#hc-agents-admin .hc-agent-table-wrap td{border-bottom:1px solid #f0f2f6}
#hc-agents-admin .hc-agent-row-actions{align-items:center;justify-content:flex-start;gap:7px;flex-wrap:wrap}
#hc-agents-admin .hc-agent-view-details{display:inline-flex!important;align-items:center;justify-content:center;gap:7px;min-height:34px!important;padding:7px 10px!important;border-color:#dedbf5!important;background:#f7f6ff!important;color:#5146bd!important;font-size:10px!important;white-space:nowrap}
#hc-agents-admin .hc-agent-view-details:hover{border-color:#bcb6ec!important;background:#efedff!important;color:#39318f!important}
#hc-agents-admin .hc-agent-menu>summary{width:34px;height:34px}
#hc-agents-admin .hc-agent-menu-panel{z-index:12}
#hc-agents-admin .hc-agent-capacity-field input{min-height:33px;border-radius:8px}
#hc-agents-admin .hc-agent-form-foot{align-items:center}
#hc-agents-admin .hc-agent-form-foot .button-primary{min-height:42px!important;padding:11px 16px!important}
#hc-agents-admin .hc-template-tabs{flex-wrap:wrap}
#hc-agents-admin .hc-template-tabs button{min-height:37px}
@media(max-width:900px){
 #hc-agents-admin .hc-agents-card{padding:18px}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)}
 #hc-agents-admin .hc-agent-directory-tools>div{justify-content:flex-start}
 #hc-agents-admin .hc-agent-table-wrap{overflow-x:auto}
 #hc-agents-admin .hc-agent-table-wrap table{min-width:760px}
}
@media(max-width:600px){
 #hc-agents-admin{padding:0 0 24px!important}
 #hc-agents-admin .hc-agents-hero{gap:12px;padding:17px;margin:4px 0 14px;border-radius:14px}
 #hc-agents-admin .hc-agents-hero h1{font-size:20px!important}
 #hc-agents-admin .hc-agents-hero p{font-size:11px!important}
 #hc-agents-admin .hc-agents-portal-link{margin:2px 0 0 0!important;min-height:35px;padding:8px 10px;font-size:10px}
 #hc-agents-admin .hc-agents-card{padding:14px!important;border-radius:13px}
 #hc-agents-admin .hc-agents-card-head{align-items:flex-start!important;gap:10px!important}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important}
 #hc-agents-admin .hc-agent-directory-tools>div{display:grid;grid-template-columns:1fr 1fr;width:100%}
 #hc-agents-admin .hc-agent-directory-tools>div button{width:100%;min-width:0}
 #hc-agents-admin .hc-agent-table-wrap{overflow:visible!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap table{display:block!important;width:100%!important;min-width:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{gap:6px 9px!important;padding:12px!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row] td[data-label="Actions"]{display:flex!important;align-items:center;justify-content:flex-start!important;gap:8px;flex-wrap:wrap}
 #hc-agents-admin .hc-agent-row-actions{justify-content:flex-start!important;flex-wrap:wrap!important}
 #hc-agents-admin .hc-agent-view-details{min-height:36px!important}
 #hc-agents-admin .hc-agent-menu-panel{position:relative!important;width:min(100%,260px)!important;max-width:100%!important;margin:7px 0 0!important}
 #hc-agents-admin .hc-agent-capacity-field{grid-template-columns:auto minmax(0,1fr)!important}
 #hc-agents-admin .hc-agent-capacity-field input{width:100%!important;max-width:84px!important}
 #hc-agents-admin .hc-template-layout{grid-template-columns:minmax(0,1fr)!important}
 #hc-agents-admin .hc-template-tabs{overflow-x:auto;flex-wrap:nowrap!important}
 #hc-agents-admin .hc-template-tabs button{flex:0 0 auto}
}

</style>

<style id="hc-agent-access-workspace-styles">
#hc-agents-admin .hc-agent-access-card{margin:0 0 18px}
#hc-agents-admin .hc-agent-access-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 12px;color:#7c879a;font-size:10px}
#hc-agents-admin .hc-agent-access-search{display:flex;align-items:center;gap:8px;min-width:min(100%,380px);padding:0 10px;border:1px solid #dfe5ef;border-radius:9px;background:#fff;color:#8993a5}
#hc-agents-admin .hc-agent-access-search input{min-height:38px;padding:8px 0;border:0;box-shadow:none!important}
#hc-agents-admin .hc-agent-access-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
#hc-agents-admin .hc-agent-access-user{display:grid;gap:5px;min-width:0;padding:10px 11px;border:1px solid #e5e9f1;border-radius:10px;background:#fff}
#hc-agents-admin .hc-agent-access-user:has(.hc-agent-access-choice:checked){border-color:#c9c4ee;background:#fbfaff}
#hc-agents-admin .hc-agent-access-user-main{display:flex;align-items:center;gap:8px;min-width:0}
#hc-agents-admin .hc-agent-access-user-main input{flex:0 0 15px;width:15px;min-height:15px;margin:0}
#hc-agents-admin .hc-agent-access-user-main strong{min-width:0;color:#35435a;font-size:11px;overflow-wrap:anywhere}
#hc-agents-admin .hc-agent-access-user-meta{display:flex;align-items:flex-start;justify-content:space-between;gap:7px;min-width:0}
#hc-agents-admin .hc-agent-access-user-meta small{min-width:0;color:#8a95a7;font-size:9px;overflow-wrap:anywhere}
#hc-agents-admin .hc-agent-access-user-meta em{flex:0 0 auto;color:#6559b9;font-size:8px;font-style:normal;font-weight:750}
#hc-agents-admin .hc-agent-access-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:13px;padding-top:13px;border-top:1px solid #edf0f5}
#hc-agents-admin .hc-agent-access-footer>span{color:#7d899c;font-size:10px;line-height:1.5}
@media(max-width:960px){#hc-agents-admin .hc-agent-access-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:620px){#hc-agents-admin .hc-agent-access-grid{grid-template-columns:1fr}#hc-agents-admin .hc-agent-access-toolbar{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-agent-access-search{min-width:0}#hc-agents-admin .hc-agent-access-footer{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-agent-access-footer .button{width:100%;justify-content:center}}
</style>
<script>
(function(){
 var root=document.getElementById('hc-agents-admin');if(!root||root.dataset.accessBound==='1')return;root.dataset.accessBound='1';
 var grid=root.querySelector('#hc-agent-access-grid'),search=root.querySelector('#hc-agent-access-search'),save=root.querySelector('#hc-agent-access-save'),status=root.querySelector('#hc-agent-access-status');
 var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
 function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}
 if(search&&grid)search.addEventListener('input',function(){var q=search.value.toLowerCase().trim();grid.querySelectorAll('.hc-agent-access-user').forEach(function(card){card.hidden=!!q&&card.getAttribute('data-search').indexOf(q)<0})});
 if(save)save.addEventListener('click',function(){
  if(!grid||!status){notify('Agent access editor is incomplete. Refresh the page and try again.','error');return;}
  var ids=Array.prototype.slice.call(grid.querySelectorAll('.hc-agent-access-choice:checked')).map(function(input){return input.value}),fd=new FormData();
  fd.append('action','hc_agent_access_save');fd.append('nonce',nonce);ids.forEach(function(id){fd.append('agent_ids[]',id)});
  save.disabled=true;save.setAttribute('aria-busy','true');status.textContent='Saving access…';
  fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'})
   .then(function(response){return response.json().then(function(result){if(!response.ok||!result.success)throw new Error(result.data&&result.data.message||'Could not save agent access (HTTP '+response.status+').');return result;});})
   .then(function(result){status.textContent=result.data.message||'Agent access saved.';notify(status.textContent,'success');})
   .catch(function(error){status.textContent=error.message||'Could not save access.';notify(status.textContent,'error');})
   .finally(function(){save.disabled=false;save.removeAttribute('aria-busy');});
 });
})();
</script>

<style id="hc-agent-directory-v0145">
/* v0.1.45: agent directory hierarchy and reliable action-menu sizing */
#hc-agents-admin .hc-agent-directory-tools{display:grid;grid-template-columns:minmax(240px,1fr) auto auto;align-items:center;gap:10px}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap{min-width:0;position:relative}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap input{max-width:none;width:100%;padding-left:34px}
#hc-agents-admin .hc-agent-directory-filters{display:flex;flex-wrap:wrap;gap:4px;padding:4px;border:1px solid #e2e7f0;border-radius:10px;background:#f4f6fa}
#hc-agents-admin .hc-agent-directory-filters button{min-height:34px;padding:7px 11px;border:0;border-radius:7px;background:transparent;color:#627087;font-size:10px;font-weight:750;white-space:nowrap}
#hc-agents-admin .hc-agent-directory-filters button.is-active{background:#fff;color:#5146bd;box-shadow:0 2px 7px rgba(25,38,65,.09)}
#hc-agents-admin .hc-agent-table-wrap table{min-width:1180px;table-layout:fixed}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(1),#hc-agents-admin .hc-agent-table-wrap td:nth-child(1){width:42px}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(2),#hc-agents-admin .hc-agent-table-wrap td:nth-child(2){width:275px}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(3),#hc-agents-admin .hc-agent-table-wrap td:nth-child(3){width:170px}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(4),#hc-agents-admin .hc-agent-table-wrap td:nth-child(4){width:255px}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(5),#hc-agents-admin .hc-agent-table-wrap td:nth-child(5){width:315px}
#hc-agents-admin .hc-agent-table-wrap th:nth-child(6),#hc-agents-admin .hc-agent-table-wrap td:nth-child(6){width:150px}
#hc-agents-admin .hc-agent-identity-card,#hc-agents-admin .hc-agent-workload,#hc-agents-admin .hc-agent-ticket-overview{min-width:0}
#hc-agents-admin .hc-agent-identity{min-width:0;overflow-wrap:anywhere}
#hc-agents-admin .hc-agent-role-badge{display:inline-flex;vertical-align:middle;margin-left:5px;padding:3px 6px;border-radius:6px;background:#f0edff;color:#5748b7;font-size:9px;font-weight:800;letter-spacing:.02em}
#hc-agents-admin .hc-agent-row-actions{display:flex;align-items:center;justify-content:flex-start;gap:8px;min-width:0;white-space:nowrap}
#hc-agents-admin .hc-agent-view-details{display:inline-flex;align-items:center;gap:6px;min-height:34px;padding:7px 10px;white-space:nowrap}
#hc-agents-admin .hc-agent-menu>summary{display:grid;place-items:center;width:36px;height:34px;min-width:36px;list-style:none;border:1px solid #e2e7f0;border-radius:8px;background:#fff;color:#59667c;cursor:pointer}
#hc-agents-admin .hc-agent-menu>summary::-webkit-details-marker{display:none}
#hc-agents-admin .hc-agent-menu-panel{width:230px!important}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1}
@media(max-width:1120px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:1fr auto}#hc-agents-admin .hc-agent-directory-tools .hc-agent-directory-filters{grid-column:1/-1;grid-row:2}#hc-agents-admin .hc-agent-directory-tools .hc-agent-directory-actions{grid-column:2;grid-row:1}}
@media(max-width:720px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:1fr}#hc-agents-admin .hc-agent-directory-tools .hc-agent-directory-actions,#hc-agents-admin .hc-agent-directory-tools .hc-agent-directory-filters{grid-column:1;grid-row:auto}#hc-agents-admin .hc-agent-directory-actions{display:flex;gap:7px}#hc-agents-admin .hc-agent-directory-actions button{flex:1}#hc-agents-admin .hc-agent-directory-filters{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>

<?php if ($agent_view === 'directory'): ?>
<script>
(function(){var root=document.getElementById('hc-agents-admin');if(!root)return;function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}var managerOptions=<?php echo wp_json_encode($hc_manager_options); ?>,managerReplacementOptions=<?php echo wp_json_encode($hc_manager_replacement_options); ?>;var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,body=root.querySelector('#hc-agent-directory-body'),search=root.querySelector('#hc-agent-directory-search'),status=root.querySelector('#hc-agent-directory-status'),bulk=root.querySelector('#hc-agent-bulk-delete'),all=root.querySelector('#hc-agent-select-all'),refresh=root.querySelector('#hc-agent-refresh'),timer=null,rows=[];function request(action,data){var fd=new FormData();fd.append('action',action);fd.append('nonce',nonce);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k][0]!==undefined&&data[k].forEach(function(v){fd.append(k+'[]',v)});else fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}function esc(s){return String(s||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}function selected(){return Array.prototype.slice.call(body.querySelectorAll('[data-agent-select]:checked')).map(function(x){return x.value})}function updateBulk(){
 var n=selected().length;if(bulk)bulk.disabled=!n;
 var transfer=root.querySelector('#hc-agent-bulk-transfer');if(transfer)transfer.disabled=!n||!root.querySelector('#hc-agent-bulk-manager').value;
 root.querySelectorAll('[data-bulk-queue]').forEach(function(button){button.disabled=!n});
 if(all){var checks=body.querySelectorAll('[data-agent-select]');all.checked=checks.length>0&&n===checks.length;all.indeterminate=n>0&&n<checks.length}
}function showAgentOverview(agent){
 if(!agent)return;
 var modal=root.querySelector('#hc-agent-overview-modal');
 if(!modal){
  modal=document.createElement('div');modal.id='hc-agent-overview-modal';modal.className='hc-agent-overview-modal';modal.hidden=true;
  modal.innerHTML='<div class="hc-agent-overview-backdrop" data-agent-overview-close></div><section class="hc-agent-overview-dialog" role="dialog" aria-modal="true" aria-labelledby="hc-agent-overview-title" tabindex="-1"><header class="hc-agent-overview-head"><div><span class="hc-agents-kicker">TEAM MEMBER</span><h3 id="hc-agent-overview-title">Agent overview</h3><p data-overview-subtitle></p></div><button type="button" class="hc-agent-overview-close" data-agent-overview-close aria-label="Close overview"><i class="fa-solid fa-xmark"></i></button></header><div class="hc-agent-overview-content" data-overview-content></div><footer class="hc-agent-overview-foot"><span>Counts only. Individual tickets remain in their respective workspaces.</span><button type="button" class="button" data-agent-overview-close>Close</button></footer></section>';
  root.appendChild(modal);
 }
 function n(v){return Math.max(0,parseInt(v,10)||0)}
 function escValue(v){return esc(v||'—')}
 var tickets=agent.tickets||{},hc=tickets.helpcenter||{},hck=tickets.hck||{};
 var name=agent.name||agent.login||'Support agent',email=agent.email||'No email address',login=agent.login||'—';
 var avatar=name.split(/\s+/).filter(Boolean).slice(0,2).map(function(part){return part.charAt(0).toUpperCase()}).join('')||'A';
  var active=agent.helpcenter_workload_available===false?null:n(agent.helpcenter_active??agent.active),capacity=Math.max(1,n(agent.helpcenter_capacity??agent.capacity)||1),hckActive=agent.hck_workload_available===false?null:n(agent.hck_active),hckCapacity=Math.max(1,n(agent.hck_capacity)||15),online=!!agent.online;
 modal.querySelector('#hc-agent-overview-title').textContent=name;
 modal.querySelector('[data-overview-subtitle]').textContent=(online?'Available now':'Offline')+' · '+(agent.role==='manager'?'Manager':'Support agent')+' · Agent ID '+n(agent.id);
 modal.querySelector('[data-overview-content]').innerHTML=
  '<section class="hc-agent-overview-profile"><span class="hc-agent-overview-avatar">'+esc(avatar)+'</span><div class="hc-agent-overview-identity"><strong>'+esc(name)+'</strong><span>'+esc(email)+'</span><code>'+esc(login)+'</code></div><span class="hc-agent-state '+(online?'is-online':'is-offline')+'"><i></i>'+(online?'Available':'Offline')+'</span></section>'+
   '<div class="hc-agent-overview-facts"><div><small>Agent ID</small><strong>'+n(agent.id)+'</strong></div><div><small>Account created</small><strong>'+escValue(String(agent.registered||'').slice(0,10))+'</strong></div><div><small>Last activity</small><strong>'+escValue(agent.last_seen||'No recent activity')+'</strong></div><div><small>HelpCenter limit</small><strong>'+(active===null?'Unavailable':active+' / '+capacity)+'</strong></div><div><small>HCK ticket limit</small><strong>'+(hckActive===null?'Unavailable':hckActive+' / '+hckCapacity)+'</strong></div></div>'+
  '<div class="hc-agent-overview-section-title"><strong>Ticket overview</strong><small>Assigned counts across both products</small></div>'+
  '<div class="hc-agent-overview-ticket-grid">'+
   '<article class="hc-agent-overview-ticket-card"><header><span class="hc-agent-overview-product-icon"><i class="fa-solid fa-comments"></i></span><span>HelpCenter</span></header><div class="hc-agent-overview-total">'+n(hc.total)+'</div><small>Total assigned</small><div class="hc-agent-overview-stats"><span><strong>'+n(hc.active)+'</strong>Active</span><span><strong>'+n(hc.waiting)+'</strong>Waiting</span><span><strong>'+n(hc.resolved)+'</strong>Resolved</span></div></article>'+
   '<article class="hc-agent-overview-ticket-card is-hck"><header><span class="hc-agent-overview-product-icon"><i class="fa-solid fa-ticket"></i></span><span>HCK Tickets</span></header><div class="hc-agent-overview-total">'+n(hck.total)+'</div><small>Total assigned</small><div class="hc-agent-overview-stats"><span><strong>'+n(hck.active)+'</strong>Active</span><span><strong>'+n(hck.waiting)+'</strong>Awaiting reply</span><span><strong>'+n(hck.resolved)+'</strong>Resolved</span></div></article>'+
   '</div><div class="hc-agent-overview-shared"><span><i class="fa-solid fa-comments"></i> HelpCenter conversations</span><strong>'+(active===null?'Unavailable':active+' / '+capacity)+'</strong></div><div class="hc-agent-overview-shared"><span><i class="fa-solid fa-ticket"></i> HCK tickets</span><strong>'+(hckActive===null?'Unavailable':hckActive+' / '+hckCapacity)+'</strong></div>';
 var queue=agent.queue||{},hcQueue=queue.helpcenter||{},hckQueue=queue.hck||{};
 function managerOptionsHtml(options,selected,exclude){
  return (options||[]).filter(function(o){return Number(o.id)!==Number(exclude||0)}).map(function(o){return '<option value="'+Number(o.id)+'" '+(Number(o.id)===Number(selected)?'selected':'')+'>'+esc(o.name)+(o.role==='administrator'?' · Administrator fallback':'')+'</option>';}).join('');
 }
 var controls=document.createElement('section');controls.className='hc-agent-overview-management';
 var managerField=agent.role==='manager'
  ? '<label>Replacement manager (required before demotion)<select data-overview-replacement-manager><option value="">Choose replacement</option>'+managerOptionsHtml(managerReplacementOptions,0,agent.id)+'</select></label>'
  : '<label>Assigned manager<select data-overview-manager>'+managerOptionsHtml(managerOptions,agent.manager_id||0,agent.id)+'</select></label>';
 controls.innerHTML=
  '<header><div><span class="hc-agents-kicker">ACCOUNT & TEAM CONTROLS</span><strong>Manage this staff account</strong><small>Existing chats and tickets stay with their current owners.</small></div></header>'+
  '<div class="hc-agent-overview-control-grid">'+
   '<label>Role<select data-overview-role><option value="agent" '+(agent.role==='agent'?'selected':'')+'>Support agent</option><option value="manager" '+(agent.role==='manager'?'selected':'')+'>Support manager</option></select></label>'+managerField+
   '<label>Availability<select data-overview-availability><option value="1" '+(online?'selected':'')+'>Available</option><option value="0" '+(!online?'selected':'')+'>Offline</option></select></label>'+
   '<label class="hc-agent-product-access-control"><span>HelpCenter access</span><select data-overview-access="helpcenter"><option value="1" '+(agent.helpcenter_access?'selected':'')+'>Enabled</option><option value="0" '+(!agent.helpcenter_access?'selected':'')+'>Disabled</option></select></label>'+
   '<label class="hc-agent-product-access-control"><span>HCK Ticket access</span><select data-overview-access="hck"><option value="1" '+(agent.hck_access?'selected':'')+'>Enabled</option><option value="0" '+(!agent.hck_access?'selected':'')+'>Disabled</option></select></label>'+
   '<label>HelpCenter capacity<input type="number" min="1" max="500" value="'+capacity+'" data-overview-capacity="helpcenter"></label>'+
   '<label>HCK ticket capacity<input type="number" min="1" max="500" value="'+hckCapacity+'" data-overview-capacity="hck"></label></div>'+
  '<div class="hc-agent-overview-queues">'+
   '<label><input type="checkbox" data-overview-queue="helpcenter" '+(!hcQueue.excluded?'checked':'')+'> Receive new HelpCenter chats</label><span>'+(hcQueue.excluded?'Currently excluded from HelpCenter':'Included in HelpCenter queue')+'</span>'+
   '<label><input type="checkbox" data-overview-queue="hck" '+(!hckQueue.excluded?'checked':'')+'> Receive new HCK tickets</label><span>'+(hckQueue.excluded?'Currently excluded from HCK Ticket':'Included in HCK queue')+'</span></div>'+
  '<div class="hc-agent-overview-queue-meta"><label>Optional exclusion expiry<input type="datetime-local" data-overview-queue-expiry></label><label>Optional exclusion reason<input type="text" maxlength="500" data-overview-queue-reason placeholder="e.g. Training or leave"></label></div>'+
  '<div class="hc-agent-overview-save-row"><span data-overview-save-status role="status" aria-live="polite"></span><button type="button" class="button button-primary" data-overview-save>Save account & team settings</button></div>';
 modal.querySelector('[data-overview-content]').appendChild(controls);
 controls.querySelector('[data-overview-save]').addEventListener('click',async function(){
  var button=this,report=controls.querySelector('[data-overview-save-status]'),targetRole=controls.querySelector('[data-overview-role]').value;
  var managerSelect=controls.querySelector('[data-overview-manager]'),replacementSelect=controls.querySelector('[data-overview-replacement-manager]');
  button.disabled=true;report.textContent='Saving staff settings…';
  async function call(action,data){var result=await request(action,data);if(!result.success)throw new Error(result.data&&result.data.message||'Could not save staff settings.');return result.data||{};}
  async function manage(task,data){return call('hc_agent_manage',Object.assign({task:task,agent_id:agent.id},data||{}));}
  try{
   if(agent.role==='agent'&&managerSelect&&managerSelect.value&&Number(managerSelect.value)!==Number(agent.manager_id||0))await call('hc_agent_team_admin',{task:'assign_manager',agent_id:agent.id,manager_id:managerSelect.value});
   if(targetRole!==agent.role){
    if(targetRole==='agent'&&agent.role==='manager'&&(!replacementSelect||!replacementSelect.value))throw new Error('Choose a replacement manager before demoting this manager.');
    await call('hc_agent_team_admin',{task:'role',agent_id:agent.id,role:targetRole,manager_id:replacementSelect?replacementSelect.value:0});
   }
   var availability=controls.querySelector('[data-overview-availability]');
   if(availability&&((availability.value==='1')!==online))await manage('availability',{available:availability.value});
   for(var accessIndex=0;accessIndex<2;accessIndex++){
    var product=accessIndex===0?'helpcenter':'hck',accessControl=controls.querySelector('[data-overview-access="'+product+'"]'),oldAccess=product==='helpcenter'?!!agent.helpcenter_access:!!agent.hck_access,newAccess=accessControl.value==='1';
    if(oldAccess!==newAccess)await call('hc_agent_team_admin',{task:'product_access',agent_id:agent.id,product:product,enabled:newAccess?'1':'0'});
   }
   var hcCap=controls.querySelector('[data-overview-capacity="helpcenter"]'),hcValue=parseInt(hcCap.value,10);
   if(!Number.isInteger(hcValue)||hcValue<1||hcValue>500)throw new Error('HelpCenter capacity must be between 1 and 500.');
   if(hcValue!==capacity)await manage('capacity',{capacity:hcValue});
   var hckCap=controls.querySelector('[data-overview-capacity="hck"]'),hckValue=parseInt(hckCap.value,10);
   if(!Number.isInteger(hckValue)||hckValue<1||hckValue>500)throw new Error('HCK ticket capacity must be between 1 and 500.');
   if(hckValue!==hckCapacity)await manage('hck_capacity',{capacity:hckValue});
   var expiry=controls.querySelector('[data-overview-queue-expiry]').value,reason=controls.querySelector('[data-overview-queue-reason]').value;
   for(var j=0;j<2;j++){var product=j===0?'helpcenter':'hck',checkbox=controls.querySelector('[data-overview-queue="'+product+'"]'),oldExcluded=product==='helpcenter'?!!hcQueue.excluded:!!hckQueue.excluded,newExcluded=!checkbox.checked;if(oldExcluded!==newExcluded)await call('hc_agent_team_admin',{task:'queue',agent_id:agent.id,product:product,excluded:newExcluded?'1':'0',reason:reason,expires_at:expiry});}
   report('Staff settings saved.');notify('Staff settings saved.','success');closeAgentOverview();await load();
  }catch(error){report(error.message||'Could not save staff settings.');notify(error.message||'Could not save staff settings.','error');}
  finally{button.disabled=false;}
 });
 modal.hidden=false;document.body.classList.add('hc-agent-overview-open');
 var dialog=modal.querySelector('.hc-agent-overview-dialog');if(dialog)dialog.focus();
}
function closeAgentOverview(){
 var modal=root.querySelector('#hc-agent-overview-modal');
 if(modal){modal.hidden=true;document.body.classList.remove('hc-agent-overview-open')}
}
var agentFilter='all';
var filterControls={
 role:root.querySelector('#hc-agent-filter-role'),
 manager:root.querySelector('#hc-agent-filter-manager'),
 hcAccess:root.querySelector('#hc-agent-filter-hc-access'),
 hckAccess:root.querySelector('#hc-agent-filter-hck-access'),
 hcQueue:root.querySelector('#hc-agent-filter-hc-queue'),
 hckQueue:root.querySelector('#hc-agent-filter-hck-queue'),
 hcWorkload:root.querySelector('#hc-agent-filter-hc-workload'),
 hckWorkload:root.querySelector('#hc-agent-filter-hck-workload'),
 sort:root.querySelector('#hc-agent-directory-sort')
};
Object.keys(filterControls).forEach(function(key){if(filterControls[key])filterControls[key].addEventListener('change',render)});
root.querySelectorAll('[data-agent-filter]').forEach(function(button){
 button.addEventListener('click',function(){
  agentFilter=button.dataset.agentFilter||'all';
  root.querySelectorAll('[data-agent-filter]').forEach(function(other){var active=other===button;other.classList.toggle('is-active',active);other.setAttribute('aria-pressed',active?'true':'false')});
  render();
 });
});
document.addEventListener('click',function(event){
 var overviewButton=event.target.closest&&event.target.closest('#hc-agents-admin [data-open-agent-overview]');
 if(overviewButton){var found=rows.find(function(agent){return String(agent.id)===String(overviewButton.dataset.agent)});showAgentOverview(found);return;}
 if(event.target.closest&&event.target.closest('#hc-agent-overview-modal [data-agent-overview-close]')){closeAgentOverview();return;}
 if(event.target.id==='hc-agent-overview-modal'){closeAgentOverview()}
});
document.addEventListener('keydown',function(event){if(event.key==='Escape')closeAgentOverview()});
function render(){
 var q=(search&&search.value||'').toLowerCase().trim();
 var visible=rows.filter(function(a){
  var match=(String(a.name||'')+' '+String(a.email||'')+' '+String(a.login||'')+' '+String(a.id||'')+' '+String(a.manager_name||'')).toLowerCase().indexOf(q)!==-1;
  var availability=agentFilter==='all'||(agentFilter==='available'?!!a.online:agentFilter==='offline'?!a.online:a.role==='manager');
  var role=filterControls.role?filterControls.role.value:'all';
  var manager=filterControls.manager?filterControls.manager.value:'all';
  var hcAccess=filterControls.hcAccess?filterControls.hcAccess.value:'all';
  var hckAccess=filterControls.hckAccess?filterControls.hckAccess.value:'all';
  var hcQueue=filterControls.hcQueue?filterControls.hcQueue.value:'all';
  var hckQueue=filterControls.hckQueue?filterControls.hckQueue.value:'all';
  var hcWorkload=filterControls.hcWorkload?filterControls.hcWorkload.value:'all';
  var hckWorkload=filterControls.hckWorkload?filterControls.hckWorkload.value:'all';
  var queue=a.queue||{},hcExcluded=!!(queue.helpcenter&&queue.helpcenter.excluded),hckExcluded=!!(queue.hck&&queue.hck.excluded);
  var hcActive=a.helpcenter_workload_available===false?null:Number(a.helpcenter_active??a.active),hcCapacity=Number(a.helpcenter_capacity??a.capacity)||1;
  var hckActive=a.hck_workload_available===false?null:Number(a.hck_active),hckCapacity=Number(a.hck_capacity)||15;
  function workloadMatch(state,active,capacity){
   if(state==='all')return true;
   if(state==='unavailable')return active===null||!Number.isFinite(active);
   if(state==='full')return active!==null&&Number.isFinite(active)&&active>=capacity;
   if(state==='available')return active!==null&&Number.isFinite(active)&&active<capacity;
   return true;
  }
  var roleMatch=role==='all'||a.role===role;
  var managerMatch=manager==='all'||String(a.manager_id||'')===manager;
  var hcAccessMatch=hcAccess==='all'||(hcAccess==='enabled'?!!a.helpcenter_access:!a.helpcenter_access);
  var hckAccessMatch=hckAccess==='all'||(hckAccess==='enabled'?!!a.hck_access:!a.hck_access);
  var hcQueueMatch=hcQueue==='all'||(hcQueue==='excluded'?hcExcluded:!hcExcluded);
  var hckQueueMatch=hckQueue==='all'||(hckQueue==='excluded'?hckExcluded:!hckExcluded);
  return match&&availability&&roleMatch&&managerMatch&&hcAccessMatch&&hckAccessMatch&&hcQueueMatch&&hckQueueMatch&&workloadMatch(hcWorkload,hcActive,hcCapacity)&&workloadMatch(hckWorkload,hckActive,hckCapacity);
 });
 var sortKey=filterControls.sort?filterControls.sort.value:'name';
 visible.sort(function(a,b){
  if(sortKey==='availability')return Number(!!b.online)-Number(!!a.online)||(String(a.name||'').localeCompare(String(b.name||'')));
  if(sortKey==='helpcenter')return (Number(b.helpcenter_active??b.active)||0)-(Number(a.helpcenter_active??a.active)||0)||(String(a.name||'').localeCompare(String(b.name||'')));
  if(sortKey==='hck')return (Number(b.hck_active)||0)-(Number(a.hck_active)||0)||(String(a.name||'').localeCompare(String(b.name||'')));
  return String(a.name||'').localeCompare(String(b.name||''));
 });
 body.innerHTML=visible.length?visible.map(function(a){
  var id=Math.max(0,parseInt(a.id,10)||0),name=esc(a.name||a.login||'Support agent'),email=esc(a.email),login=esc(a.login);
   var active=a.helpcenter_workload_available===false||a.workload_available===false?null:Math.max(0,parseInt(a.helpcenter_active??a.active,10)||0),capacity=Math.max(1,Math.min(500,parseInt(a.helpcenter_capacity??a.capacity,10)||1)),hckActive=a.hck_workload_available===false?null:Math.max(0,parseInt(a.hck_active,10)||0),hckCapacity=Math.max(1,Math.min(500,parseInt(a.hck_capacity,10)||15));
   var queue=a.queue||{},hcExcluded=!!(queue.helpcenter&&queue.helpcenter.excluded),hckExcluded=!!(queue.hck&&queue.hck.excluded);
   var percent=active===null?0:Math.max(0,Math.min(100,Math.round(active/capacity*100))),hckPercent=hckActive===null?0:Math.max(0,Math.min(100,Math.round(hckActive/hckCapacity*100))),online=!!a.online;
  var initials=(a.name||a.login||'A').split(/\s+/).filter(Boolean).slice(0,2).map(function(part){return part.charAt(0).toUpperCase()}).join('')||'A';
  var tickets=a.tickets||{},hc=tickets.helpcenter||{},hck=tickets.hck||{};
  function n(v){return Math.max(0,parseInt(v,10)||0)}
  var hcTotal=n(hc.total),hckTotal=n(hck.total),hcActive=n(hc.active),hckActive=n(hck.active),hcWaiting=n(hc.waiting),hckWaiting=n(hck.waiting);
  var registered=esc(String(a.registered||'').slice(0,10)||'—'),lastSeen=esc(a.last_seen||'No recent activity');
  return '<tr data-agent-row>'+
   '<td class="hc-agent-select-cell"><input type="checkbox" data-agent-select value="'+id+'" aria-label="Select '+name+'"></td>'+
   '<td data-label="Agent"><div class="hc-agent-identity-card"><span class="hc-agent-avatar">'+esc(initials)+'</span><div class="hc-agent-identity"><strong>'+name+'</strong><small class="hc-agent-subline">'+email+'</small><code class="hc-agent-login">'+login+'</code><small class="hc-agent-added">Agent ID '+id+' · Added '+registered+'</small><small class="hc-agent-added">Manager: '+(a.role==='manager'?'Management account':esc(a.manager_name||'Not assigned'))+'</small><small class="hc-agent-added">Access: '+(a.helpcenter_access?'HelpCenter':'No HelpCenter')+' · '+(a.hck_access?'HCK':'No HCK')+'</small><small class="hc-agent-added">Queue: '+(hcExcluded?'HC excluded':'HC included')+' · '+(hckExcluded?'HCK excluded':'HCK included')+'</small></div></div></td>'+
   '<td data-label="Availability"><div class="hc-agent-presence-cell"><span class="hc-agent-state '+(online?'is-online':'is-offline')+'"><i></i>'+(online?'Available':'Offline')+'</span><small>Last seen '+lastSeen+'</small></div></td>'+
    '<td data-label="Product workload"><div class="hc-agent-workload"><div class="hc-agent-workload-main"><div class="hc-agent-workload-summary"><strong data-agent-active>'+(active===null?'— / '+capacity:active+' / '+capacity)+'</strong><small>'+(active===null?'HelpCenter workload unavailable':'HelpCenter slots used')+'</small></div><div class="hc-agent-workload-meter" role="img" aria-label="'+(active===null?'HelpCenter workload unavailable; capacity '+capacity:active+' of '+capacity+' HelpCenter slots used')+'"><span style="width:'+percent+'%"></span></div></div><label class="hc-agent-capacity-field"><span>HC limit</span><input class="hc-agent-capacity" type="number" min="1" max="500" step="1" value="'+capacity+'" data-agent-capacity="'+id+'" aria-label="HelpCenter conversation capacity for '+name+'"></label><div class="hc-agent-hck-capacity"><small>HCK tickets</small><strong>'+(hckActive===null?'Unavailable':hckActive+' / '+hckCapacity)+'</strong><div class="hc-agent-workload-meter" role="img" aria-label="'+(hckActive===null?'HCK workload unavailable; capacity '+hckCapacity:hckActive+' of '+hckCapacity+' HCK slots used')+'"><span style="width:'+hckPercent+'%"></span></div></div></div></td>'+
   '<td data-label="Ticket overview"><div class="hc-agent-ticket-overview"><div class="hc-agent-ticket-product"><span>HelpCenter</span><strong>'+hcTotal+'</strong><small>'+hcActive+' active · '+hcWaiting+' waiting</small></div><div class="hc-agent-ticket-product is-hck"><span>HCK Tickets</span><strong>'+hckTotal+'</strong><small>'+hckActive+' active · '+hckWaiting+' awaiting</small></div></div></td>'+
   '<td data-label="Actions"><div class="hc-agent-row-actions"><button type="button" class="hc-agent-view-details" data-open-agent-overview data-agent="'+id+'"><i class="fa-solid fa-chart-simple"></i><span>Overview</span></button><details class="hc-agent-menu"><summary aria-label="Actions for '+name+'"><i class="fa-solid fa-ellipsis"></i><span class="screen-reader-text">Agent actions</span></summary><div class="hc-agent-menu-panel"><button type="button" data-agent-action="edit" data-agent="'+id+'" data-agent-name="'+name+'" data-agent-email="'+email+'"><i class="fa-regular fa-pen-to-square"></i> Edit profile</button><button type="button" data-agent-action="availability" data-available="'+(online?0:1)+'" data-agent="'+id+'"><i class="fa-solid fa-power-off"></i> '+(online?'Set offline':'Set available')+'</button><button type="button" data-agent-action="reset_password" data-agent="'+id+'"><i class="fa-regular fa-envelope"></i> Send reset email</button><button type="button" class="is-danger" data-agent-action="force_logout" data-agent="'+id+'"><i class="fa-solid fa-right-from-bracket"></i> Force logout</button></div></details></div></td>'+
  '</tr>';
 }).join(''):'<tr class="hc-agent-empty-row"><td colspan="6"><div class="hc-agent-empty"><strong>No agents found</strong><span>Try another search or change the availability filter.</span></div></td></tr>';
 updateBulk();
 var countNode=root.querySelector('.hc-agent-count');if(countNode)countNode.textContent=rows.length;
 if(status){var available=visible.filter(function(a){return !!a.online}).length;status.textContent=visible.length+' shown · '+rows.length+' total · '+available+' available · '+(visible.length-available)+' offline'}
}
async function load(){if(status)status.textContent='Loading agent directory…';try{var r=await request('hc_agent_directory',{});if(!r.success)throw new Error(r.data&&r.data.message||'Could not load agents');rows=r.data.agents||[];render()}catch(e){if(status)status.textContent=e.message;notify(e.message||'Agent directory could not be loaded.','error');body.innerHTML='<tr><td colspan="5"><div class="hc-agent-empty">Directory request failed. Use Refresh to retry.</div></td></tr>'}}if(search)search.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(render,180)});if(refresh)refresh.addEventListener('click',load);if(all)all.addEventListener('change',function(){body.querySelectorAll('[data-agent-select]').forEach(function(x){x.checked=all.checked});updateBulk()});function refreshWorkloadCell(input){var cell=input.closest('.hc-agent-workload');if(!cell)return;var activeNode=cell.querySelector('[data-agent-active]'),active=Math.max(0,parseInt(activeNode?activeNode.textContent:'0',10)||0),capacity=Math.max(1,Math.min(500,parseInt(input.value,10)||1)),percent=Math.max(0,Math.min(100,Math.round(active/capacity*100))),label=cell.querySelector('[data-agent-active]'),fill=cell.querySelector('.hc-agent-workload-meter span'),meter=cell.querySelector('.hc-agent-workload-meter');input.value=capacity;if(label)label.textContent=active+' / '+capacity;if(fill)fill.style.width=percent+'%';if(meter)meter.setAttribute('aria-label',active+' of '+capacity+' active-work slots used')}body.addEventListener('change',function(e){if(e.target.matches('[data-agent-select]'))updateBulk();if(e.target.matches('[data-agent-capacity]')){var input=e.target,capacity=Number(input.value);if(!Number.isInteger(capacity)||capacity<1||capacity>500){notify('Enter a whole-number HelpCenter capacity between 1 and 500.','warning');input.value=input.dataset.savedCapacity||input.defaultValue||'1';refreshWorkloadCell(input);return;}refreshWorkloadCell(input);if(status)status.textContent='Saving shared capacity…';input.disabled=true;request('hc_agent_manage',{agent_id:input.dataset.agentCapacity,task:'capacity',capacity:capacity}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Capacity update failed');input.dataset.savedCapacity=String(capacity);input.defaultValue=String(capacity);if(status)status.textContent=r.data.message||'Shared capacity saved.';notify(r.data.message||'Shared capacity saved.','success');}).catch(function(err){if(status)status.textContent=err.message;notify(err.message||'Capacity update failed.','error');load()}).finally(function(){input.disabled=false})}});document.addEventListener('click',async function(e){var b=e.target.closest('[data-agent-action]');if(!b||(!root.contains(b)&&!b.closest('.hc-agent-menu-portal')))return;var id=b.dataset.agent,task=b.dataset.agentAction,extra={agent_id:id,task:task};if(task==='edit'){var nm=prompt('Agent display name:',b.dataset.agentName||'');if(nm===null)return;var em=prompt('Agent email address:',b.dataset.agentEmail||'');if(em===null)return;extra.name=nm;extra.email=em}else if(task==='availability'){extra.available=b.dataset.available}else if(task==='force_logout'&&!confirm('Force logout this agent and return their active tickets to the queue?'))return;else if(task==='reset_password'&&!confirm('Send a secure password-reset email to this agent?'))return;b.disabled=true;try{var r=await request('hc_agent_manage',extra);if(!r.success)throw new Error(r.data&&r.data.message||'Agent action failed');if(status)status.textContent=r.data.message||'Agent updated.';notify(r.data.message||'Agent updated.','success');await load()}catch(err){if(status)status.textContent=err.message;notify(err.message||'Agent action failed.','error');}finally{b.disabled=false}});if(bulk)bulk.addEventListener('click',async function(){var ids=selected();if(!ids.length)return;if(!confirm('Permanently delete '+ids.length+' selected agent accounts? Their active tickets will be returned to the support queue.'))return;bulk.disabled=true;if(status)status.textContent='Deleting selected agent accounts…';try{var r=await request('hc_agent_bulk_delete',{agent_ids:ids});if(!r.success)throw new Error(r.data&&r.data.message||'Bulk deletion failed');if(status)status.textContent=r.data.message;notify(r.data.message||'Selected agents deleted.','success');await load()}catch(e){if(status)status.textContent=e.message;notify(e.message||'Bulk agent deletion failed.','error');}finally{updateBulk()}});
 var transfer=root.querySelector('#hc-agent-bulk-transfer'),managerTarget=root.querySelector('#hc-agent-bulk-manager');
 if(managerTarget)managerTarget.addEventListener('change',updateBulk);
 if(transfer)transfer.addEventListener('click',async function(){
  var ids=selected(),managerId=managerTarget&&managerTarget.value;if(!ids.length||!managerId)return;
  if(!confirm('Move '+ids.length+' selected agent(s) to the selected manager? Existing tickets and conversations will remain assigned to their current owners.'))return;
  transfer.disabled=true;
  try{var r=await request('hc_agent_team_admin',{task:'bulk_assign_manager',agent_ids:ids,manager_id:managerId});if(!r.success)throw new Error(r.data&&r.data.message||'Team transfer failed');notify(r.data.message||'Team transfer saved.','success');await load()}
  catch(e){notify(e.message||'Team transfer failed.','error')}finally{updateBulk()}
 });
 root.querySelectorAll('[data-bulk-queue]').forEach(function(button){button.addEventListener('click',async function(){
  var ids=selected(),product=button.dataset.bulkQueue,excluded=button.dataset.excluded==='1';if(!ids.length)return;
  var label=product==='helpcenter'?'HelpCenter':'HCK Ticket';
  if(!confirm((excluded?'Exclude ':'Restore ')+ids.length+' selected staff '+(excluded?'from ':'to ')+label+' automatic assignment?'))return;
  button.disabled=true;var expiry=root.querySelector('#hc-agent-bulk-queue-expiry'),reason=root.querySelector('#hc-agent-bulk-queue-reason');
  try{var r=await request('hc_agent_team_admin',{task:'bulk_queue',agent_ids:ids,product:product,excluded:excluded?'1':'0',reason:reason?reason.value:'',expires_at:expiry?expiry.value:''});if(!r.success)throw new Error(r.data&&r.data.message||'Bulk queue update failed');notify(r.data.message||'Queue participation updated.','success');await load()}
  catch(e){notify(e.message||'Bulk queue update failed.','error')}finally{updateBulk()}
 })});
 load();})();
</script>
<?php endif; ?>
<script>
(function(){
 var root=document.getElementById('hc-agents-admin');if(!root)return;
 function notify(message,type){if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,type);}
 var ajaxUrl=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
 var nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
 var form=root.querySelector('#hc-create-agent'),login=root.querySelector('#hc-agent-login-id'),nameField=form&&form.querySelector('[name=name]'),emailField=form&&form.querySelector('[name=email]'),manual=root.querySelector('#hc-agent-manual-password'),mode=root.querySelector('#hc-agent-password-mode'),accountType=root.querySelector('#hc-agent-account-type'),managerField=root.querySelector('#hc-agent-manager-field'),managerSelect=managerField&&managerField.querySelector('[name=manager_id]');
 function syncManagerField(){var needsManager=!accountType||accountType.value!=='manager';if(managerField)managerField.hidden=!needsManager;if(managerSelect){managerSelect.disabled=!needsManager;managerSelect.required=needsManager;if(!needsManager)managerSelect.value='';}}
 if(accountType)accountType.addEventListener('change',syncManagerField);syncManagerField();
 function makeLogin(){
  if(!login||login.dataset.touched==='1')return;
  var emailPrefix=emailField&&emailField.value?emailField.value.split('@')[0]:'';
  var source=(nameField&&nameField.value?nameField.value:emailPrefix||'agent').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9._-]+/g,'.').replace(/^[._-]+|[._-]+$/g,'');
  login.value=source||'agent';
  var auto=root.querySelector('#hc-agent-login-auto');if(auto)auto.value='1';
 }
 if(nameField)nameField.addEventListener('input',makeLogin);
 if(emailField)emailField.addEventListener('input',function(){if(!nameField||!nameField.value)makeLogin()});
 if(login)login.addEventListener('input',function(){login.dataset.touched='1';var auto=root.querySelector('#hc-agent-login-auto');if(auto)auto.value='0'});
 function syncPasswordMode(){
  if(!manual||!mode)return;
  var manualMode=mode.value==='manual';manual.hidden=!manualMode;
  var passwordField=manual.querySelector('input');if(passwordField){passwordField.required=manualMode;passwordField.disabled=!manualMode;}
  var generate=root.querySelector('#hc-agent-generate-password'),generated=root.querySelector('#hc-agent-generated-password');
  if(generate)generate.hidden=manualMode;if(generated&&!manualMode)generated.hidden=true;
 }
 if(mode)mode.addEventListener('change',syncPasswordMode);
 if(manual){manual.hidden=true;var passwordInput=manual.querySelector('input');if(passwordInput)passwordInput.disabled=true;}
 syncPasswordMode();
 var generateButton=root.querySelector('#hc-agent-generate-password');
 if(generateButton)generateButton.addEventListener('click',async function(){
  generateButton.disabled=true;
  try{
   var fd=new FormData();fd.append('action','hc_agent_generate_password');fd.append('nonce',nonce);
   var response=await fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()});
   if(!response.success)throw new Error(response.data&&response.data.message||'Could not generate password');
   var generated=root.querySelector('#hc-agent-generated-password'),field=generated&&generated.querySelector('input');
   if(field)field.value=response.data.password;if(generated)generated.hidden=false;notify('Temporary password generated. Copy it securely before leaving this page.','success');
  }catch(error){var out=root.querySelector('#hc-agent-result');if(out)out.textContent=error.message||'Could not generate password';notify(error.message||'Could not generate password.','error');}
  finally{generateButton.disabled=false;}
 });
 if(!form)return;
 form.addEventListener('submit',async function(event){
  event.preventDefault();
  var data=new FormData(form);data.append('action','hc_agent_create');data.append('nonce',nonce);
  var output=root.querySelector('#hc-agent-result'),submit=form.querySelector('button[type=submit]');
  if(output)output.textContent='Creating agent account…';if(submit)submit.disabled=true;
  try{
   var response=await fetch(ajaxUrl,{method:'POST',body:data,credentials:'same-origin'}).then(function(r){return r.json()});
   if(!response.success)throw new Error(response.data&&response.data.message||'Could not create agent');
   var result=response.data||{};if(output)output.textContent=result.message||'Agent account created.';notify(result.message||'Agent account created.','success');
   if(result.temporary_password&&output){
    var wrap=document.createElement('div');wrap.className='hc-generated-credentials';
    var code=document.createElement('code');code.textContent='Login: '+result.login+' · Password: '+result.temporary_password;
    var copy=document.createElement('button');copy.type='button';copy.textContent='Copy credentials';
    copy.addEventListener('click',function(){var credentials='Login: '+result.login+'\nPassword: '+result.temporary_password;if(!navigator.clipboard||!navigator.clipboard.writeText){notify('Clipboard access is unavailable in this browser. Copy the credentials manually.','warning');return;}navigator.clipboard.writeText(credentials).then(function(){notify('Temporary agent credentials copied. Store them securely.','success');}).catch(function(){notify('Browser blocked clipboard access. Copy the credentials manually.','error');});});
    wrap.append(code,copy);output.appendChild(wrap);
   }
   form.reset();if(login)login.dataset.touched='';syncManagerField();
   if(mode)mode.value='auto';syncPasswordMode();
   var options=root.querySelector('#hc-agent-account-options');if(options)options.open=false;
   var generated=root.querySelector('#hc-agent-generated-password');if(generated){generated.hidden=true;var field=generated.querySelector('input');if(field)field.value='';}
   if(result.id){var note=document.createElement('small');note.textContent='Refreshing the agent directory…';if(output)output.appendChild(note);window.setTimeout(function(){window.location.reload()},1800);}
  }catch(error){if(output)output.textContent=error.message||'Agent creation failed.';notify(error.message||'Agent creation failed.','error');}
  finally{if(submit)submit.disabled=false;}
 });
})();
</script>


<style id="hc-agent-actions-floating-menu">
#hc-agents-admin .hc-agent-row-actions{position:relative;overflow:visible!important}
#hc-agents-admin .hc-agent-menu{position:relative!important;display:inline-block!important;z-index:2}
#hc-agents-admin .hc-agent-menu[open]{z-index:100101}
#hc-agents-admin .hc-agent-menu>summary{position:relative;z-index:1}
#hc-agents-admin .hc-agent-menu-panel{position:fixed!important;top:0!important;left:0!important;right:auto!important;bottom:auto!important;display:grid!important;gap:3px!important;width:230px!important;max-width:calc(100vw - 24px)!important;max-height:min(360px,calc(100dvh - 24px))!important;margin:0!important;padding:6px!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain!important;z-index:100102!important;visibility:hidden!important;opacity:0!important;pointer-events:none!important;transform:none!important;border:1px solid #e2e6ee!important;border-radius:11px!important;background:#fff!important;box-shadow:0 14px 36px rgba(18,28,48,.20)!important;transition:opacity .12s ease!important}
#hc-agents-admin .hc-agent-menu-panel.is-positioned{visibility:visible!important;opacity:1!important;pointer-events:auto!important}
#hc-agents-admin .hc-agent-menu-panel button{display:flex!important;align-items:center!important;gap:9px!important;width:100%!important;min-width:0!important;min-height:36px!important;padding:8px 10px!important;border:0!important;border-radius:7px!important;background:transparent!important;color:#465269!important;text-align:left!important;font-size:11px!important;font-weight:650!important;white-space:normal!important;overflow-wrap:anywhere!important;cursor:pointer!important}
#hc-agents-admin .hc-agent-menu-panel button:hover{background:#f4f5fa!important;color:#443aa8!important}
#hc-agents-admin .hc-agent-menu-panel button.is-danger{color:#b33d4b!important}
#hc-agents-admin .hc-agent-menu-panel button.is-danger:hover{background:#fff2f2!important}
#hc-agents-admin .hc-agent-menu-panel button i{flex:0 0 14px;width:14px;text-align:center}
</style>
<script id="hc-agent-actions-floating-menu-js">
(function(){
 var root=document.getElementById('hc-agents-admin');if(!root)return;
 var openOwner=null;
 function restore(){
  if(!openOwner)return;
  var details=openOwner,panel=details.__hcPanel,placeholder=details.__hcPlaceholder;
  if(panel&&placeholder&&placeholder.parentNode)placeholder.parentNode.insertBefore(panel,placeholder);
  if(placeholder&&placeholder.parentNode)placeholder.parentNode.removeChild(placeholder);
  if(panel){panel.classList.remove('hc-agent-menu-portal');panel.style.cssText=''}
  details.__hcPanel=null;details.__hcPlaceholder=null;details.open=false;openOwner=null;
 }
 function show(details){
  restore();
  var trigger=details.querySelector(':scope > summary'),panel=details.querySelector('.hc-agent-menu-panel');
  if(!trigger||!panel)return;
  var placeholder=document.createComment('agent-menu-position');
  panel.parentNode.insertBefore(placeholder,panel);
  details.__hcPanel=panel;details.__hcPlaceholder=placeholder;details.open=true;openOwner=details;
  document.body.appendChild(panel);
  panel.classList.add('hc-agent-menu-portal');
  panel.style.position='fixed';panel.style.zIndex='100220';panel.style.display='grid';panel.style.visibility='visible';panel.style.opacity='1';panel.style.pointerEvents='auto';panel.style.width='230px';panel.style.maxWidth='calc(100vw - 24px)';panel.style.maxHeight='min(360px, calc(100vh - 24px))';panel.style.overflowY='auto';panel.style.margin='0';
  var rect=trigger.getBoundingClientRect(),width=Math.min(230,Math.max(180,window.innerWidth-24));
  panel.style.width=width+'px';
  var panelHeight=Math.min(Math.max(panel.scrollHeight,100),360,window.innerHeight-24);
  var top=(window.innerHeight-rect.bottom)>Math.min(panelHeight,180)?rect.bottom+6:Math.max(12,rect.top-panelHeight-6);
  var left=Math.min(Math.max(12,rect.right-width),window.innerWidth-width-12);
  panel.style.top=Math.round(top)+'px';panel.style.left=Math.round(left)+'px';
 }
 document.addEventListener('click',function(event){
  var trigger=event.target.closest&&event.target.closest('#hc-agents-admin .hc-agent-menu > summary');
  if(trigger){event.preventDefault();event.stopPropagation();var details=trigger.parentElement;if(openOwner===details)restore();else show(details);return;}
  var portal=event.target.closest&&event.target.closest('.hc-agent-menu-portal');if(portal){if(event.target.closest('button[data-agent-action]'))restore();return;}
  if(openOwner&&!event.target.closest('#hc-agents-admin .hc-agent-menu'))restore();
 },true);
 document.addEventListener('keydown',function(event){if(event.key==='Escape')restore()});
 window.addEventListener('resize',restore,{passive:true});
 window.addEventListener('scroll',restore,{passive:true,capture:true});
})();
</script>
<style id="hc-agent-directory-premium-cards">
#hc-agents-admin .hc-agent-directory-tools{display:grid!important;grid-template-columns:minmax(220px,1fr) auto auto!important;align-items:center!important;gap:10px!important;padding:12px!important;border:1px solid #e7ebf3!important;border-radius:13px!important;background:#fbfcff!important}
#hc-agents-admin .hc-agent-search-wrap{position:relative!important;display:flex!important;align-items:center!important;min-width:0!important}
#hc-agents-admin .hc-agent-search-wrap>i{position:absolute!important;left:13px!important;color:#8a95a8!important;pointer-events:none!important}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap input{width:100%!important;max-width:none!important;min-height:42px!important;padding:10px 12px 10px 37px!important;border:1px solid #dce3ee!important;border-radius:10px!important;background:#fff!important;font-size:11px!important}
#hc-agents-admin .hc-agent-directory-filters{display:flex!important;align-items:center!important;gap:4px!important;padding:4px!important;border:1px solid #e2e7f0!important;border-radius:10px!important;background:#f3f5fa!important}
#hc-agents-admin .hc-agent-directory-filters button{min-height:31px!important;padding:6px 9px!important;border:0!important;border-radius:7px!important;background:transparent!important;color:#6a7589!important;font-size:9px!important}
#hc-agents-admin .hc-agent-directory-filters button.is-active{background:#fff!important;color:#4940a8!important;box-shadow:0 2px 6px rgba(26,34,62,.08)!important}
#hc-agents-admin .hc-agent-directory-actions{display:flex!important;align-items:center!important;gap:7px!important}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1!important;margin:0!important;color:#78869b!important;font-size:10px!important}
#hc-agents-admin .hc-agent-table-wrap{max-width:100%!important;overflow:visible!important;border:0!important}
#hc-agents-admin .hc-agent-table-wrap table{display:block!important;width:100%!important;min-width:0!important;border:0!important;border-collapse:separate!important;border-spacing:0 9px!important;background:transparent!important;box-shadow:none!important}
#hc-agents-admin .hc-agent-table-wrap thead{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-table-wrap tbody{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:9px!important;width:100%!important}
#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{display:grid!important;grid-template-columns:34px minmax(190px,1.25fr) minmax(105px,.68fr) minmax(165px,.9fr) minmax(205px,1.15fr) 116px!important;align-items:center!important;gap:10px!important;width:100%!important;min-width:0!important;padding:13px!important;border:1px solid #e4e9f1!important;border-radius:15px!important;background:#fff!important;box-shadow:0 4px 15px rgba(27,39,66,.035)!important;transition:border-color .15s,box-shadow .15s!important}
#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]:hover{border-color:#c9c5ee!important;box-shadow:0 7px 20px rgba(37,42,91,.07)!important}
#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td{display:block!important;min-width:0!important;width:auto!important;padding:0!important;border:0!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-select-cell{text-align:center!important}
#hc-agents-admin .hc-agent-select-cell input{width:16px!important;height:16px!important;margin:0!important}
#hc-agents-admin .hc-agent-identity-card{display:flex!important;align-items:center!important;gap:10px!important;min-width:0!important}
#hc-agents-admin .hc-agent-avatar{display:grid!important;place-items:center!important;flex:0 0 42px!important;width:42px!important;height:42px!important;border-radius:13px!important;background:linear-gradient(135deg,#efefff,#e6edff)!important;color:#5146bd!important;font-size:13px!important;font-weight:850!important}
#hc-agents-admin .hc-agent-identity{display:grid!important;gap:4px!important;min-width:0!important}
#hc-agents-admin .hc-agent-identity>strong{color:#25334b!important;font-size:12px!important;line-height:1.35!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-subline{margin:0!important;color:#748198!important;font-size:10px!important;line-height:1.35!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-login{justify-self:start!important;padding:2px 5px!important;border-radius:5px!important;background:#f3f5fa!important;color:#6c7890!important;font-size:9px!important}
#hc-agents-admin .hc-agent-added{color:#98a2b2!important;font-size:9px!important;line-height:1.35!important}
#hc-agents-admin .hc-agent-presence-cell{display:grid!important;gap:7px!important;justify-items:start!important}
#hc-agents-admin .hc-agent-presence-cell>small{color:#96a0b0!important;font-size:8px!important;line-height:1.4!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-state{width:max-content!important;max-width:100%!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 66px!important;gap:7px!important}
#hc-agents-admin .hc-agent-capacity-field{grid-template-columns:1fr!important;gap:3px!important}
#hc-agents-admin .hc-agent-capacity-field input{width:100%!important;min-height:30px!important}
#hc-agents-admin .hc-agent-ticket-overview{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:6px!important}
#hc-agents-admin .hc-agent-ticket-product{display:grid!important;grid-template-columns:minmax(0,1fr) auto!important;align-items:center!important;gap:3px 5px!important;min-width:0!important;padding:7px!important;border:1px solid #e7e9f5!important;border-radius:9px!important;background:#fafaff!important}
#hc-agents-admin .hc-agent-ticket-product>span{color:#655dc0!important;font-size:8px!important;font-weight:800!important}
#hc-agents-admin .hc-agent-ticket-product>strong{color:#2f3e57!important;font-size:14px!important;font-weight:850!important}
#hc-agents-admin .hc-agent-ticket-product>small{grid-column:1/-1!important;color:#8a95a8!important;font-size:8px!important;line-height:1.35!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-ticket-product.is-hck{border-color:#e0eaf3!important;background:#f7fbff!important}
#hc-agents-admin .hc-agent-ticket-product.is-hck>span{color:#3f709e!important}
#hc-agents-admin .hc-agent-row-actions{display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:6px!important;min-width:0!important}
#hc-agents-admin .hc-agent-view-details{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:5px!important;min-height:33px!important;padding:7px 8px!important;border:1px solid #dedcf3!important;border-radius:8px!important;background:#f8f7ff!important;color:#4d43b1!important;font-size:9px!important;white-space:nowrap!important}
.hc-agent-menu-portal{box-sizing:border-box!important;display:grid!important;gap:3px!important;width:230px!important;max-width:calc(100vw - 24px)!important;padding:7px!important;border:1px solid #e1e6ef!important;border-radius:12px!important;background:#fff!important;box-shadow:0 16px 42px rgba(16,27,48,.22)!important}
.hc-agent-menu-portal button{display:flex!important;align-items:center!important;gap:9px!important;width:100%!important;min-height:38px!important;padding:8px 10px!important;border:0!important;border-radius:8px!important;background:transparent!important;color:#465269!important;text-align:left!important;font:650 11px Inter,sans-serif!important;cursor:pointer!important}
.hc-agent-menu-portal button:hover{background:#f4f5fa!important;color:#443aa8!important}
.hc-agent-menu-portal button.is-danger{color:#b33d4b!important}
#hc-agent-overview-modal[hidden]{display:none!important}
#hc-agent-overview-modal{position:fixed!important;inset:0!important;z-index:100300!important;display:grid!important;place-items:center!important;padding:18px!important}
#hc-agent-overview-modal .hc-agent-overview-backdrop{position:absolute!important;inset:0!important;background:rgba(15,23,42,.58)!important;backdrop-filter:blur(5px)!important}
#hc-agent-overview-modal .hc-agent-overview-dialog{position:relative!important;z-index:1!important;width:min(680px,100%)!important;max-height:min(86vh,820px)!important;overflow:auto!important;padding:0!important;border:1px solid #e2e7f0!important;border-radius:18px!important;background:#fff!important;box-shadow:0 24px 80px rgba(10,20,40,.28)!important;outline:none!important}
#hc-agent-overview-modal .hc-agent-overview-head{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:16px!important;padding:20px 22px!important;border-bottom:1px solid #edf0f5!important;background:linear-gradient(135deg,#fafaff,#f4f7ff)!important}
#hc-agent-overview-modal .hc-agent-overview-head h3{margin:4px 0!important;color:#1f2d45!important;font-size:19px!important}
#hc-agent-overview-modal .hc-agent-overview-head p{margin:0!important;color:#8792a4!important;font-size:10px!important}
#hc-agent-overview-modal .hc-agent-overview-close{display:grid!important;place-items:center!important;width:34px!important;height:34px!important;min-height:34px!important;padding:0!important}
#hc-agent-overview-modal .hc-agent-overview-content{display:grid!important;gap:15px!important;padding:19px 22px!important}
#hc-agent-overview-modal .hc-agent-overview-profile{display:flex!important;align-items:center!important;gap:11px!important;min-width:0!important}
#hc-agent-overview-modal .hc-agent-overview-avatar{display:grid!important;place-items:center!important;width:46px!important;height:46px!important;flex:0 0 46px!important;border-radius:14px!important;background:#efefff!important;color:#5146bd!important;font-weight:850!important}
#hc-agent-overview-modal .hc-agent-overview-identity{display:grid!important;gap:3px!important;min-width:0!important;flex:1!important}
#hc-agent-overview-modal .hc-agent-overview-identity strong{color:#293750!important;font-size:12px!important}
#hc-agent-overview-modal .hc-agent-overview-identity span{color:#768399!important;font-size:10px!important;overflow-wrap:anywhere!important}
#hc-agent-overview-modal .hc-agent-overview-identity code{color:#8994a6!important;font-size:9px!important}
#hc-agent-overview-modal .hc-agent-overview-facts{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:8px!important}
#hc-agent-overview-modal .hc-agent-overview-facts>div{display:grid!important;gap:5px!important;min-width:0!important;padding:10px!important;border:1px solid #e9edf3!important;border-radius:10px!important;background:#fbfcfe!important}
#hc-agent-overview-modal .hc-agent-overview-facts small{color:#8b96a8!important;font-size:8px!important;font-weight:750!important;text-transform:uppercase!important}
#hc-agent-overview-modal .hc-agent-overview-facts strong{color:#34435b!important;font-size:10px!important;line-height:1.35!important;overflow-wrap:anywhere!important}
#hc-agent-overview-modal .hc-agent-overview-section-title{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important}
#hc-agent-overview-modal .hc-agent-overview-section-title strong{color:#293750!important;font-size:12px!important}
#hc-agent-overview-modal .hc-agent-overview-section-title small{color:#8b96a8!important;font-size:9px!important}
#hc-agent-overview-modal .hc-agent-overview-ticket-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:10px!important}
#hc-agent-overview-modal .hc-agent-overview-ticket-card{min-width:0!important;padding:13px!important;border:1px solid #e5e8f4!important;border-radius:13px!important;background:#fbfaff!important}
#hc-agent-overview-modal .hc-agent-overview-ticket-card.is-hck{border-color:#e2ebf4!important;background:#f8fbff!important}
#hc-agent-overview-modal .hc-agent-overview-ticket-card header{display:flex!important;align-items:center!important;gap:8px!important;color:#5350a6!important;font-size:10px!important;font-weight:800!important}
#hc-agent-overview-modal .hc-agent-overview-product-icon{display:grid!important;place-items:center!important;width:29px!important;height:29px!important;border-radius:9px!important;background:#eeedff!important}
#hc-agent-overview-modal .hc-agent-overview-total{margin-top:10px!important;color:#24334b!important;font-size:26px!important;font-weight:850!important}
#hc-agent-overview-modal .hc-agent-overview-ticket-card>small{color:#8792a4!important;font-size:9px!important}
#hc-agent-overview-modal .hc-agent-overview-stats{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px!important;margin-top:12px!important;padding-top:10px!important;border-top:1px solid #e9edf3!important}
#hc-agent-overview-modal .hc-agent-overview-stats span{display:grid!important;gap:3px!important;color:#8a95a7!important;font-size:8px!important}
#hc-agent-overview-modal .hc-agent-overview-stats strong{color:#394961!important;font-size:13px!important}
#hc-agent-overview-modal .hc-agent-overview-shared{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;padding:12px 14px!important;border:1px solid #e1e5f0!important;border-radius:11px!important;background:#f7f8fd!important;color:#647188!important;font-size:10px!important}
#hc-agent-overview-modal .hc-agent-overview-shared strong{color:#3d3799!important;font-size:13px!important}
#hc-agent-overview-modal .hc-agent-overview-foot{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;padding:13px 22px!important;border-top:1px solid #edf0f5!important}
#hc-agent-overview-modal .hc-agent-overview-foot span{color:#8994a6!important;font-size:9px!important;line-height:1.5!important}
body.hc-agent-overview-open{overflow:hidden!important}
@media(max-width:1280px){#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{grid-template-columns:32px minmax(160px,1.15fr) minmax(100px,.65fr) minmax(145px,.85fr) minmax(180px,1fr) 108px!important;gap:8px!important}}
@media(max-width:1000px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr) auto!important}#hc-agents-admin .hc-agent-directory-filters{grid-column:1!important;grid-row:2!important;justify-self:start!important}#hc-agents-admin .hc-agent-directory-actions{grid-column:2!important;grid-row:2!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{grid-template-columns:34px minmax(0,1fr) minmax(120px,.65fr)!important;grid-template-areas:"select agent availability" "select workload workload" "select tickets actions"!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(1){grid-area:select!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(2){grid-area:agent!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(3){grid-area:availability!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(4){grid-area:workload!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(5){grid-area:tickets!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:nth-child(6){grid-area:actions!important}}
@media(max-width:600px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important}#hc-agents-admin .hc-agent-directory-filters,#hc-agents-admin .hc-agent-directory-actions{grid-column:1!important;grid-row:auto!important;width:100%!important}#hc-agents-admin .hc-agent-directory-actions>*{flex:1!important}#hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]{grid-template-columns:minmax(0,1fr) 28px!important;grid-template-areas:"agent select" "availability availability" "workload workload" "tickets tickets" "actions actions"!important;gap:9px!important;padding:13px!important}#hc-agent-overview-modal{padding:9px!important}#hc-agent-overview-modal .hc-agent-overview-head,#hc-agent-overview-modal .hc-agent-overview-content{padding:14px!important}#hc-agent-overview-modal .hc-agent-overview-facts{grid-template-columns:repeat(2,minmax(0,1fr))!important}#hc-agent-overview-modal .hc-agent-overview-ticket-grid{grid-template-columns:1fr!important}#hc-agent-overview-modal .hc-agent-overview-foot{align-items:flex-start!important;flex-direction:column!important;padding:12px 14px!important}#hc-agents-admin .hc-agent-row-actions{justify-content:flex-start!important}}
@media(max-width:390px){#hc-agents-admin .hc-agent-ticket-overview{grid-template-columns:1fr!important}#hc-agents-admin .hc-agent-view-details span{display:none!important}}

@media(max-width:600px){
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td:first-child{position:static!important;top:auto!important;right:auto!important;width:auto!important;padding:0!important;grid-area:select!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label="Agent"]{grid-area:agent!important;padding-right:0!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label="Availability"]{grid-area:availability!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label="Product workload"]{grid-area:workload!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label="Ticket overview"]{grid-area:tickets!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label="Actions"]{grid-area:actions!important}
 #hc-agents-admin .hc-agent-table-wrap tbody tr[data-agent-row]>td[data-label]:before{display:block!important;margin-bottom:5px!important;color:#9aa3b2!important;font-size:8px!important;font-weight:800!important;letter-spacing:.08em!important;text-transform:uppercase!important}
}

/* v0.2.67 agent workspace layout and action-menu corrections */
#hc-agents-admin .hc-agents-workspace-nav{position:relative!important;top:auto!important;z-index:5!important;display:flex!important;flex-wrap:nowrap!important;gap:6px!important;max-width:100%!important;overflow-x:auto!important;overflow-y:hidden!important;padding:7px!important;scrollbar-width:thin!important;overscroll-behavior-x:contain}
#hc-agents-admin .hc-agents-workspace-nav a{flex:0 0 auto!important;white-space:nowrap!important;min-height:36px!important;padding:8px 10px!important}
#hc-agents-admin .hc-agents-workspace-nav a i{width:14px;text-align:center;color:#7169c9}
#hc-agents-admin .hc-agent-directory-tools{display:grid!important;grid-template-columns:minmax(220px,1.1fr) minmax(0,1fr) auto!important;align-items:center!important;gap:10px!important;min-width:0!important}
#hc-agents-admin .hc-agent-search-wrap{display:flex!important;align-items:center!important;gap:9px!important;min-width:0!important;position:relative}
#hc-agents-admin .hc-agent-search-wrap>i{flex:0 0 auto!important;color:#818ba0!important}
#hc-agents-admin .hc-agent-search-wrap input{width:100%!important;max-width:none!important;min-width:0!important;min-height:38px!important}
#hc-agents-admin .hc-agent-directory-filters{display:flex!important;flex-wrap:wrap!important;align-items:center!important;gap:5px!important;min-width:0!important}
#hc-agents-admin .hc-agent-directory-filters button{min-height:32px!important;padding:6px 9px!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-directory-actions{display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:7px!important;flex-wrap:wrap!important;min-width:0!important}
#hc-agents-admin .hc-agent-directory-actions button{min-height:34px!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1!important;min-width:0!important;margin:0!important;padding-top:2px!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-table-wrap{max-width:100%!important;overflow:visible!important}
#hc-agents-admin .hc-agent-table-wrap table{width:100%!important;max-width:100%!important;table-layout:fixed!important}
#hc-agents-admin .hc-agent-table-wrap td{vertical-align:middle!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-identity-card{display:flex!important;align-items:center!important;gap:10px!important;min-width:0!important}
#hc-agents-admin .hc-agent-avatar{display:grid!important;place-items:center!important;flex:0 0 36px!important;width:36px!important;height:36px!important;border-radius:50%!important}
#hc-agents-admin .hc-agent-identity{flex:1 1 auto!important;min-width:0!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 70px!important;gap:8px!important}
#hc-agents-admin .hc-agent-workload-main,#hc-agents-admin .hc-agent-ticket-overview{min-width:0!important}
#hc-agents-admin .hc-agent-ticket-overview{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:7px!important}
#hc-agents-admin .hc-agent-ticket-product{min-width:0!important;padding:7px!important;border-radius:8px!important;background:#fafbfe!important}
#hc-agents-admin .hc-agent-row-actions{position:relative!important;display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:7px!important;white-space:normal!important}
#hc-agents-admin .hc-agent-menu{position:relative!important;z-index:10!important;flex:0 0 auto!important}
#hc-agents-admin .hc-agent-menu-panel{position:absolute!important;top:calc(100% + 6px)!important;right:0!important;left:auto!important;z-index:1000!important;display:none!important;width:min(220px,calc(100vw - 40px))!important;max-width:calc(100vw - 32px)!important;margin:0!important;padding:6px!important}
#hc-agents-admin .hc-agent-menu[open] .hc-agent-menu-panel{display:grid!important}
#hc-agents-admin .hc-agent-menu-panel button{min-width:0!important;white-space:normal!important}
#hc-agents-admin .hc-agent-table-wrap tbody tr:has(.hc-agent-menu[open]){position:relative!important;z-index:30!important}
@media(max-width:980px){
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr) auto!important}
 #hc-agents-admin .hc-agent-directory-filters{grid-column:1/-1!important;grid-row:2!important}
 #hc-agents-admin .hc-agent-directory-actions{grid-column:2!important;grid-row:1!important}
 #hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1!important}
}
@media(max-width:600px){
 #hc-agents-admin .hc-agents-workspace-nav{top:auto!important;margin-bottom:14px!important}
 #hc-agents-admin .hc-agents-workspace-nav a{font-size:10px!important;padding:8px 9px!important}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important;padding:10px!important}
 #hc-agents-admin .hc-agent-directory-filters,#hc-agents-admin .hc-agent-directory-actions,#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1!important;grid-row:auto!important}
 #hc-agents-admin .hc-agent-directory-filters{flex-wrap:nowrap!important;overflow-x:auto!important;padding-bottom:3px!important;scrollbar-width:thin!important}
 #hc-agents-admin .hc-agent-directory-filters button{flex:0 0 auto!important}
 #hc-agents-admin .hc-agent-directory-actions{justify-content:flex-start!important}
 #hc-agents-admin .hc-agent-table-wrap{overflow:visible!important}
 #hc-agents-admin .hc-agent-row-actions{justify-content:flex-start!important}
 #hc-agents-admin .hc-agent-menu-panel{right:auto!important;left:0!important;max-width:min(260px,calc(100vw - 48px))!important}
 #hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 68px!important}
}
@media(hover:none){
 #hc-agents-admin .hc-agent-menu-panel{box-shadow:0 12px 30px rgba(24,34,58,.16)!important}
}

/* v0.2.68: final responsive navigation, directory layout and detached action menu portal */
#hc-agents-admin .hc-agents-workspace-nav{
 position:relative!important;top:auto!important;z-index:2!important;
 display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;
 align-items:stretch!important;gap:7px!important;max-width:100%!important;
 margin:0 0 16px!important;padding:8px!important;overflow:visible!important;
 border:1px solid #e5e9f1!important;border-radius:12px!important;background:#f8f9fc!important;
 box-shadow:none!important;backdrop-filter:none!important
}
#hc-agents-admin .hc-agents-workspace-nav a{
 display:flex!important;align-items:center!important;justify-content:flex-start!important;
 gap:8px!important;min-width:0!important;min-height:39px!important;padding:8px 10px!important;
 border:1px solid #e5e9f1!important;border-radius:9px!important;background:#fff!important;
 color:#58657a!important;font-size:10px!important;font-weight:750!important;
 line-height:1.3!important;white-space:normal!important;overflow-wrap:anywhere!important
}
#hc-agents-admin .hc-agents-workspace-nav a i{display:grid;place-items:center;flex:0 0 18px;width:18px;color:#655cc1;font-size:13px}
#hc-agents-admin .hc-agents-workspace-nav a:hover,#hc-agents-admin .hc-agents-workspace-nav a:focus-visible{
 border-color:#c9c4ed!important;background:#f5f4ff!important;color:#493fae!important
}
#hc-agents-admin .hc-agents-workspace-nav a:focus-visible{outline:3px solid rgba(91,81,188,.18)!important;outline-offset:2px!important}
#hc-agents-admin .hc-agent-directory-tools{
 display:grid!important;grid-template-columns:minmax(180px,1fr) auto auto!important;
 align-items:center!important;gap:9px!important;min-width:0!important;max-width:100%!important
}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap{min-width:0!important;width:100%!important;max-width:none!important}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap input{width:100%!important;min-width:0!important;max-width:none!important;box-sizing:border-box!important}
#hc-agents-admin .hc-agent-directory-filters{display:flex!important;flex-wrap:wrap!important;align-items:center!important;justify-content:flex-start!important;gap:4px!important;min-width:0!important}
#hc-agents-admin .hc-agent-directory-filters button{min-width:0!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-directory-actions{display:flex!important;flex-wrap:wrap!important;align-items:center!important;justify-content:flex-end!important;gap:6px!important;min-width:0!important}
#hc-agents-admin #hc-agent-directory-status{grid-column:1/-1!important;min-width:0!important;overflow-wrap:anywhere!important;margin:0!important}
#hc-agents-admin .hc-agent-table-wrap{width:100%!important;max-width:100%!important;min-width:0!important;overflow-x:auto!important;overflow-y:visible!important;overscroll-behavior-x:contain!important}
#hc-agents-admin .hc-agent-table-wrap table{width:100%!important;min-width:900px!important;table-layout:fixed!important;border-collapse:separate!important}
#hc-agents-admin .hc-agent-table-wrap td{min-width:0!important;overflow-wrap:anywhere!important;vertical-align:middle!important}
#hc-agents-admin .hc-agent-identity-card,#hc-agents-admin .hc-agent-identity{min-width:0!important;max-width:100%!important}
#hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 70px!important;gap:7px!important;min-width:0!important}
#hc-agents-admin .hc-agent-ticket-overview{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:5px!important;min-width:0!important}
#hc-agents-admin .hc-agent-ticket-product{min-width:0!important;padding:7px!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-row-actions{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:6px!important;flex-wrap:nowrap!important;min-width:0!important}
#hc-agents-admin .hc-agent-view-details{min-width:0!important;padding:7px 8px!important;font-size:9px!important}
#hc-agents-admin .hc-agent-menu{position:relative!important;z-index:10!important;flex:0 0 auto!important}
#hc-agents-admin .hc-agent-menu>summary{width:34px!important;height:34px!important;min-width:34px!important;padding:0!important}
#hc-agents-admin .hc-agent-menu-panel{display:none!important;position:absolute!important;top:calc(100% + 5px)!important;right:0!important;left:auto!important;z-index:1000!important;width:215px!important;max-width:calc(100vw - 24px)!important;margin:0!important;padding:6px!important;border:1px solid #e1e6ef!important;border-radius:11px!important;background:#fff!important;box-shadow:0 12px 32px rgba(28,39,67,.16)!important}
#hc-agents-admin .hc-agent-menu[open] .hc-agent-menu-panel{display:grid!important}
#hc-agents-admin .hc-agent-menu-panel button{display:flex!important;align-items:center!important;gap:9px!important;width:100%!important;min-height:36px!important;padding:8px 9px!important;border:0!important;border-radius:7px!important;background:transparent!important;color:#48566d!important;text-align:left!important;font-size:10px!important;font-weight:700!important}
#hc-agents-admin .hc-agent-menu-panel button i{display:inline-grid!important;place-items:center!important;flex:0 0 15px!important;width:15px!important;color:#7b70c9!important}
#hc-agents-admin .hc-agent-menu-panel button:hover{background:#f5f4ff!important;color:#483eae!important}
#hc-agents-admin .hc-agent-menu-panel button.is-danger,#hc-agents-admin .hc-agent-menu-panel button.is-danger i{color:#b34150!important}
.hc-agent-menu-portal{
 display:grid!important;gap:3px!important;box-sizing:border-box!important;
 position:fixed!important;z-index:100220!important;visibility:visible!important;opacity:1!important;
 padding:7px!important;border:1px solid #e1e6ef!important;border-radius:11px!important;
 background:#fff!important;box-shadow:0 14px 34px rgba(28,39,67,.2)!important;
 font-family:Inter,system-ui,sans-serif!important
}
.hc-agent-menu-portal button{
 display:flex!important;align-items:center!important;gap:9px!important;width:100%!important;
 min-height:37px!important;padding:8px 10px!important;border:0!important;border-radius:7px!important;
 background:transparent!important;color:#48566d!important;text-align:left!important;
 font:700 10px/1.35 Inter,system-ui,sans-serif!important;cursor:pointer!important;white-space:normal!important
}
.hc-agent-menu-portal button i{display:inline-grid!important;place-items:center!important;flex:0 0 15px!important;width:15px!important;color:#7b70c9!important}
.hc-agent-menu-portal button:hover{background:#f5f4ff!important;color:#483eae!important}
.hc-agent-menu-portal button.is-danger,.hc-agent-menu-portal button.is-danger i{color:#b34150!important}
@media(max-width:1100px){
 #hc-agents-admin .hc-agents-workspace-nav{grid-template-columns:repeat(3,minmax(0,1fr))!important}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr) auto!important}
 #hc-agents-admin .hc-agent-directory-filters{grid-column:1/-1!important;grid-row:2!important}
 #hc-agents-admin .hc-agent-directory-actions{grid-column:2!important;grid-row:1!important}
 #hc-agents-admin #hc-agent-directory-status{grid-column:1/-1!important}
}
@media(max-width:680px){
 #hc-agents-admin .hc-agents-workspace-nav{grid-template-columns:repeat(2,minmax(0,1fr))!important;position:relative!important}
 #hc-agents-admin .hc-agents-workspace-nav a{min-height:37px!important;padding:8px!important}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important;padding:10px!important}
 #hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap,
 #hc-agents-admin .hc-agent-directory-filters,
 #hc-agents-admin .hc-agent-directory-actions,
 #hc-agents-admin #hc-agent-directory-status{grid-column:1!important;grid-row:auto!important}
 #hc-agents-admin .hc-agent-directory-filters{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important}
 #hc-agents-admin .hc-agent-directory-filters button{width:100%!important;white-space:normal!important}
 #hc-agents-admin .hc-agent-directory-actions{justify-content:flex-start!important}
 #hc-agents-admin .hc-agent-directory-actions button{flex:1 1 auto!important}
 #hc-agents-admin .hc-agent-table-wrap{overflow:visible!important;border:0!important}
 #hc-agents-admin .hc-agent-table-wrap table{min-width:0!important;display:block!important}
 #hc-agents-admin .hc-agent-menu-panel{position:static!important;width:100%!important;max-width:100%!important;margin-top:6px!important}
 #hc-agents-admin .hc-agent-workload{grid-template-columns:minmax(0,1fr) 68px!important}
}
@media(max-width:390px){
 #hc-agents-admin .hc-agents-workspace-nav{grid-template-columns:minmax(0,1fr)!important}
}

</style>

<style id="hc-agent-directory-pdf-polish-v0269">
#hc-agents-admin .hc-agent-directory-tools{display:grid!important;grid-template-columns:minmax(220px,1fr) minmax(0,auto) auto!important;align-items:center!important;gap:9px!important;width:100%!important;min-width:0!important;box-sizing:border-box!important}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap{width:100%!important;min-width:0!important;max-width:100%!important}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap input{width:100%!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important;padding-left:38px!important;font-size:11px!important}
#hc-agents-admin .hc-agent-directory-tools .hc-agent-search-wrap input::placeholder{overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important}
#hc-agents-admin .hc-agent-directory-filters{display:flex!important;align-items:center!important;justify-content:flex-start!important;flex-wrap:wrap!important;gap:4px!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important}
#hc-agents-admin .hc-agent-directory-filters button{min-width:0!important;max-width:100%!important;white-space:normal!important;overflow-wrap:anywhere!important;padding:6px 8px!important}
#hc-agents-admin .hc-agent-directory-actions{display:flex!important;align-items:center!important;justify-content:flex-end!important;flex-wrap:wrap!important;gap:6px!important;min-width:0!important}
#hc-agents-admin #hc-agent-directory-status{grid-column:1/-1!important;min-width:0!important;overflow-wrap:anywhere!important}
#hc-agents-admin .hc-agent-menu-portal{max-width:min(230px,calc(100vw - 24px))!important}
@media(max-width:1050px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important}#hc-agents-admin .hc-agent-directory-filters,#hc-agents-admin .hc-agent-directory-actions,#hc-agents-admin #hc-agent-directory-status{grid-column:1!important}#hc-agents-admin .hc-agent-directory-actions{justify-content:flex-start!important}}
@media(max-width:600px){#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr)!important;padding:10px!important}#hc-agents-admin .hc-agent-directory-filters{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;width:100%!important}#hc-agents-admin .hc-agent-directory-filters button{width:100%!important;min-height:34px!important}#hc-agents-admin .hc-agent-directory-actions{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important}#hc-agents-admin .hc-agent-directory-actions button{min-width:0!important;width:100%!important}}
</style>

<style id="hc-agent-workspace-shell-v275">
#hc-agents-admin.hc-agent-workspace{
    --haw-ink:#243149;--haw-muted:#75839a;--haw-line:#e5eaf2;--haw-purple:#5146bd;
    display:grid!important;grid-template-columns:248px minmax(0,1fr)!important;gap:0!important;
    width:100%!important;max-width:none!important;min-width:0!important;min-height:680px!important;
    margin:10px 0 28px!important;padding:0!important;overflow:clip!important;
    border:1px solid #e3e9f1!important;border-radius:18px!important;background:#f7f9fc!important;
    color:var(--haw-ink)!important;box-shadow:0 9px 34px rgba(31,47,77,.055)!important
}
#hc-agents-admin.hc-agent-workspace *{box-sizing:border-box}
#hc-agents-admin .hc-agent-sidebar{
    position:relative;z-index:2;display:flex;flex-direction:column;min-width:0;
    padding:22px 14px 16px;border-right:1px solid var(--haw-line);background:#fff
}
#hc-agents-admin .hc-agent-sidebar-brand{display:flex;align-items:center;gap:11px;padding:2px 8px 23px;border-bottom:1px solid #edf0f5}
#hc-agents-admin .hc-agent-sidebar-logo{display:grid;place-items:center;flex:0 0 40px;width:40px;height:40px;border-radius:12px;background:linear-gradient(140deg,#5146bd,#7770d6);color:#fff;font-size:17px}
#hc-agents-admin .hc-agent-sidebar-brand>span:last-child{display:grid;gap:3px;min-width:0}
#hc-agents-admin .hc-agent-sidebar-brand strong{color:#27364d;font-size:13px;font-weight:800;letter-spacing:-.02em}
#hc-agents-admin .hc-agent-sidebar-brand small{color:#98a2b2;font-size:8px;font-weight:850;letter-spacing:.15em}
#hc-agents-admin .hc-agent-sidebar-nav{display:grid;gap:5px;padding:19px 0}
#hc-agents-admin .hc-agent-sidebar-nav a{display:flex!important;align-items:center!important;gap:11px!important;min-width:0!important;min-height:43px!important;padding:0 11px!important;border:1px solid transparent!important;border-radius:10px!important;background:transparent!important;color:#68778d!important;text-decoration:none!important;font-size:11px!important;font-weight:700!important;line-height:1.3!important;white-space:normal!important;box-shadow:none!important}
#hc-agents-admin .hc-agent-sidebar-nav a i{display:grid;place-items:center;flex:0 0 18px;width:18px;color:#8894a8;font-size:14px}
#hc-agents-admin .hc-agent-sidebar-nav a span{flex:1;min-width:0}
#hc-agents-admin .hc-agent-sidebar-nav a em{display:grid;place-items:center;min-width:20px;height:20px;padding:0 5px;border-radius:20px;background:#fff0f0;color:#b74755;font-size:9px;font-style:normal;font-weight:800}
#hc-agents-admin .hc-agent-sidebar-nav a:hover{background:#f6f7fb!important;color:#3f4d66!important}
#hc-agents-admin .hc-agent-sidebar-nav a.is-active{border-color:#e5e2fb!important;background:#f2f0ff!important;color:#493fae!important}
#hc-agents-admin .hc-agent-sidebar-nav a.is-active i{color:#5146bd}
#hc-agents-admin .hc-agent-sidebar-footer{margin-top:auto;padding-top:14px;border-top:1px solid #edf0f5}
#hc-agents-admin .hc-agent-sidebar-footer a{display:flex;align-items:center;gap:9px;min-height:38px;padding:0 10px;border-radius:9px;color:#6d7b91;text-decoration:none;font-size:10px;font-weight:750}
#hc-agents-admin .hc-agent-sidebar-footer a:hover{background:#f5f4ff;color:#5146bd}
#hc-agents-admin .hc-agent-workspace-main{min-width:0;max-width:100%;padding:clamp(18px,2.3vw,31px);background:#f7f9fc}
#hc-agents-admin .hc-agent-workspace-header{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin:0 0 23px;padding:2px 1px 17px;border-bottom:1px solid #e7ebf2}
#hc-agents-admin .hc-agent-workspace-heading{min-width:0}
#hc-agents-admin .hc-agent-workspace-heading>.hc-agents-eyebrow{color:#7e78bf;font-size:9px;letter-spacing:.14em;opacity:1}
#hc-agents-admin .hc-agent-workspace-heading h1{margin:6px 0 5px;color:#243149;font-size:24px;font-weight:800;letter-spacing:-.035em;line-height:1.2}
#hc-agents-admin .hc-agent-workspace-heading p{margin:0;color:#7d899c;font-size:11px;line-height:1.55}
#hc-agents-admin .hc-agent-workspace-header-actions{display:flex;align-items:center;gap:8px;flex:0 0 auto}
#hc-agents-admin .hc-agent-workspace-staff-count{display:inline-flex;align-items:center;gap:6px;color:#77859a;font-size:10px;font-weight:750}
#hc-agents-admin .hc-agent-workspace-staff-count i{color:#8a82ce}
#hc-agents-admin .hc-agent-workspace-open-portal{display:inline-flex;align-items:center;gap:7px;min-height:35px;padding:0 11px;border:1px solid #e1e6ef;border-radius:9px;background:#fff;color:#53627a;text-decoration:none;font-size:10px;font-weight:750}
#hc-agents-admin .hc-agent-workspace-open-portal:hover{border-color:#c9c4ed;background:#f7f6ff;color:#5146bd}
#hc-agents-admin .hc-agent-mobile-nav-toggle,#hc-agents-admin .hc-agent-sidebar-close,#hc-agents-admin .hc-agent-sidebar-overlay{display:none}
#hc-agents-admin .hc-agent-overview-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:11px;margin-bottom:22px}
#hc-agents-admin .hc-agent-overview-kpi{position:relative;display:grid;gap:7px;min-width:0;min-height:118px;padding:16px 15px;border:1px solid #e6eaf1;border-radius:13px;background:#fff;color:#27364d;text-decoration:none;box-shadow:0 3px 13px rgba(31,47,77,.025)}
#hc-agents-admin .hc-agent-overview-kpi>span{color:#7b879a;font-size:10px;font-weight:750}
#hc-agents-admin .hc-agent-overview-kpi>strong{color:#27364d;font-size:27px;font-weight:850;letter-spacing:-.04em;line-height:1}
#hc-agents-admin .hc-agent-overview-kpi>small{max-width:calc(100% - 28px);color:#9aa4b3;font-size:9px;line-height:1.45}
#hc-agents-admin .hc-agent-overview-kpi>i{position:absolute;top:14px;right:14px;color:#a19bd9;font-size:15px}
#hc-agents-admin .hc-agent-overview-kpi:hover{border-color:#cbc6ef;box-shadow:0 7px 18px rgba(59,55,130,.07);transform:translateY(-1px)}
#hc-agents-admin .hc-agent-overview-section-head{display:flex;align-items:flex-end;justify-content:space-between;margin:0 0 12px}
#hc-agents-admin .hc-agent-overview-section-head h2{margin:4px 0;color:#2c3950;font-size:15px}
#hc-agents-admin .hc-agent-overview-section-head p{margin:0;color:#8995a7;font-size:10px}
#hc-agents-admin .hc-agent-overview-product-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
#hc-agents-admin .hc-agent-overview-product-card,#hc-agents-admin .hc-agent-overview-panel{min-width:0;padding:17px;border:1px solid #e6eaf1;border-radius:13px;background:#fff;box-shadow:0 3px 13px rgba(31,47,77,.025)}
#hc-agents-admin .hc-agent-overview-product-card>header{display:flex;align-items:center;gap:10px}
#hc-agents-admin .hc-agent-product-icon{display:grid;place-items:center;flex:0 0 35px;width:35px;height:35px;border-radius:10px;background:#efefff;color:#554bc0}
#hc-agents-admin .hc-agent-product-icon.is-hck{background:#e9f4ff;color:#2d78ae}
#hc-agents-admin .hc-agent-overview-product-card header>div{display:grid;gap:3px}
#hc-agents-admin .hc-agent-overview-product-card header strong{font-size:12px;color:#304057}
#hc-agents-admin .hc-agent-overview-product-card header small{font-size:9px;color:#919bad}
#hc-agents-admin .hc-agent-product-total{display:block;margin:17px 0 2px;color:#28374e;font-size:29px;font-weight:850;letter-spacing:-.04em;line-height:1}
#hc-agents-admin .hc-agent-product-caption{color:#929daf;font-size:9px}
#hc-agents-admin .hc-agent-product-footer{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:16px;padding-top:12px;border-top:1px solid #eef1f5;color:#7c899c;font-size:10px}
#hc-agents-admin .hc-agent-product-footer strong{color:#35455e;font-size:12px}
#hc-agents-admin .hc-agent-overview-lower-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:12px}
#hc-agents-admin .hc-agent-overview-panel>header{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
#hc-agents-admin .hc-agent-overview-panel>header>div{min-width:0}
#hc-agents-admin .hc-agent-overview-panel h2{margin:5px 0;color:#304057;font-size:13px}
#hc-agents-admin .hc-agent-overview-panel p{margin:0;color:#8793a6;font-size:10px;line-height:1.55}
#hc-agents-admin .hc-agent-overview-panel>header>i{color:#8b83d0;font-size:15px}
#hc-agents-admin .hc-agent-overview-link{display:inline-flex;align-items:center;gap:8px;margin-top:17px;color:#5146bd;text-decoration:none;font-size:10px;font-weight:800}
#hc-agents-admin .hc-agent-overview-link:hover{color:#342d91}
#hc-agents-admin .hc-agent-overview-team-list{display:grid;gap:7px;margin-top:12px}
#hc-agents-admin .hc-agent-overview-team-list>div{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 9px;border:1px solid #edf0f5;border-radius:8px;background:#fafbfe}
#hc-agents-admin .hc-agent-overview-team-list>div>span{display:grid;gap:3px;min-width:0}
#hc-agents-admin .hc-agent-overview-team-list strong{color:#42516a;font-size:9px}
#hc-agents-admin .hc-agent-overview-team-list small{color:#9aa4b3;font-size:8px}
#hc-agents-admin .hc-agent-overview-team-list b{flex:0 0 auto;color:#5146bd;font-size:9px}
#hc-agents-admin .hc-agent-overview-performance{display:grid;grid-template-columns:1fr 1fr;gap:7px;margin-top:10px}
#hc-agents-admin .hc-agent-overview-performance>div{display:grid;gap:4px;padding:9px;border:1px solid #e8edf3;border-radius:8px;background:#fafbfe}
#hc-agents-admin .hc-agent-overview-performance strong{color:#4b5870;font-size:9px}
#hc-agents-admin .hc-agent-overview-performance span{color:#8793a5;font-size:8px;line-height:1.4}
#hc-agents-admin .hc-agent-overview-activity{display:grid;gap:0;margin-top:8px}
#hc-agents-admin .hc-agent-overview-activity>div{display:grid;grid-template-columns:1fr auto;gap:3px 8px;padding:8px 0;border-bottom:1px solid #eef1f5}
#hc-agents-admin .hc-agent-overview-activity strong{color:#45536a;font-size:9px}
#hc-agents-admin .hc-agent-overview-activity small{grid-column:1;color:#929dae;font-size:8px}
#hc-agents-admin .hc-agent-overview-activity time{grid-column:2;grid-row:1/3;align-self:center;color:#a0a9b6;font-size:8px}
#hc-agents-admin .hc-agent-create-intro{display:flex;align-items:center;gap:12px;margin:0 0 15px;padding:15px 17px;border:1px solid #e5e9f1;border-radius:13px;background:#fff}
#hc-agents-admin .hc-agent-create-step{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:11px;background:#efefff;color:#574cc1;font-size:15px}
#hc-agents-admin .hc-agent-create-intro h2{margin:0 0 4px;color:#304057;font-size:13px}
#hc-agents-admin .hc-agent-create-intro p{margin:0;color:#8793a6;font-size:10px;line-height:1.5}
#hc-agents-admin .hc-agent-create-view .hc-agents-card{margin:0 0 13px}
#hc-agents-admin .hc-agent-create-view .hc-agents-grid{margin:0}
#hc-agents-admin .hc-agent-create-view .hc-agent-access-card{margin-bottom:13px}
#hc-agents-admin .hc-agent-directory{margin:0}
#hc-agents-admin .hc-agent-teams{margin:0}
#hc-agents-admin .hc-announcement-studio,#hc-agents-admin .hc-agent-bug-admin{margin:0}
#hc-agents-admin .hc-agent-team-summary{grid-template-columns:repeat(3,minmax(0,1fr))}
#hc-agents-admin .hc-agent-mobile-nav-toggle{display:none}
@media(max-width:1180px){
 #hc-agents-admin .hc-agent-overview-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}
 #hc-agents-admin .hc-agent-sidebar{padding-right:10px;padding-left:10px}
}
@media(max-width:980px){
 #hc-agents-admin.hc-agent-workspace{grid-template-columns:218px minmax(0,1fr)!important}
 #hc-agents-admin .hc-agent-workspace-main{padding:18px}
 #hc-agents-admin .hc-agent-overview-lower-grid{grid-template-columns:1fr}
 #hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(0,1fr) auto!important}
}
@media(max-width:720px){
 #hc-agents-admin.hc-agent-workspace{display:block!important;min-height:0!important;overflow:visible!important}
 #hc-agents-admin .hc-agent-sidebar{position:fixed;top:32px;bottom:0;left:0;width:min(290px,86vw);max-width:290px;padding:18px 13px 14px;border-right:1px solid #e1e6ef;border-radius:0 15px 15px 0;box-shadow:18px 0 48px rgba(24,35,59,.16);transform:translateX(-110%);transition:transform .2s ease;z-index:100250}
 #hc-agents-admin .hc-agent-sidebar.is-open{transform:translateX(0)}
 #hc-agents-admin .hc-agent-sidebar-close{display:grid;place-items:center;position:absolute;top:16px;right:12px;width:30px;height:30px;border:1px solid #e6eaf1;border-radius:8px;background:#fff;color:#64738a}
 #hc-agents-admin .hc-agent-sidebar-overlay{position:fixed;inset:32px 0 0;border:0;background:rgba(18,28,45,.38);z-index:100240}
 #hc-agents-admin .hc-agent-sidebar-overlay.is-visible{display:block}
 #hc-agents-admin .hc-agent-workspace-main{padding:16px 12px}
 #hc-agents-admin .hc-agent-workspace-header{align-items:flex-start;gap:10px}
 #hc-agents-admin .hc-agent-workspace-heading{display:grid;grid-template-columns:auto 1fr;column-gap:9px}
 #hc-agents-admin .hc-agent-workspace-heading>.hc-agents-eyebrow,#hc-agents-admin .hc-agent-workspace-heading h1,#hc-agents-admin .hc-agent-workspace-heading p{grid-column:1/-1}
 #hc-agents-admin .hc-agent-mobile-nav-toggle{display:inline-flex;align-items:center;gap:7px;width:max-content;min-height:32px;padding:0 9px;margin-bottom:8px;border:1px solid #e4e8f0;border-radius:8px;background:#fff;color:#59677d;font-size:10px;font-weight:750}
 #hc-agents-admin .hc-agent-workspace-header-actions{align-items:flex-end;flex-direction:column;gap:7px}
 #hc-agents-admin .hc-agent-workspace-staff-count{font-size:9px}
 #hc-agents-admin .hc-agent-workspace-open-portal{min-height:31px;padding:0 8px;font-size:9px}
 #hc-agents-admin .hc-agent-overview-product-grid{grid-template-columns:1fr}
 #hc-agents-admin .hc-agent-overview-lower-grid{grid-template-columns:1fr}
 #hc-agents-admin .hc-agent-create-view .hc-agent-primary-grid{grid-template-columns:1fr}
 #hc-agents-admin .hc-agent-team-summary{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:430px){
 #hc-agents-admin .hc-agent-overview-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
 #hc-agents-admin .hc-agent-overview-kpi{min-height:105px;padding:12px 10px}
 #hc-agents-admin .hc-agent-overview-kpi>strong{font-size:23px}
 #hc-agents-admin .hc-agent-workspace-heading h1{font-size:21px}
 #hc-agents-admin .hc-agent-workspace-header-actions .hc-agent-workspace-staff-count{display:none}
}
@media(prefers-reduced-motion:reduce){#hc-agents-admin .hc-agent-sidebar{transition:none}}
</style>

<script id="hc-agent-workspace-navigation-v275">
(function(){
    var root=document.getElementById('hc-agents-admin');if(!root)return;
    var sidebar=root.querySelector('.hc-agent-sidebar');
    var toggle=root.querySelector('.hc-agent-mobile-nav-toggle');
    var overlay=root.querySelector('.hc-agent-sidebar-overlay');
    var close=root.querySelector('.hc-agent-sidebar-close');
    function setOpen(open){
        if(!sidebar||!toggle||!overlay)return;
        sidebar.classList.toggle('is-open',!!open);
        overlay.classList.toggle('is-visible',!!open);
        toggle.setAttribute('aria-expanded',open?'true':'false');
        document.body.classList.toggle('hc-agent-sidebar-open',!!open);
        if(open){var first=sidebar.querySelector('.hc-agent-sidebar-nav a');if(first)first.focus();}
        else toggle.focus();
    }
    if(toggle)toggle.addEventListener('click',function(){setOpen(!sidebar.classList.contains('is-open'));});
    if(close)close.addEventListener('click',function(){setOpen(false);});
    if(overlay)overlay.addEventListener('click',function(){setOpen(false);});
    if(sidebar)sidebar.querySelectorAll('.hc-agent-sidebar-nav a').forEach(function(link){link.addEventListener('click',function(){if(window.matchMedia&&window.matchMedia('(max-width: 720px)').matches)setOpen(false);});});
    document.addEventListener('keydown',function(event){if(event.key==='Escape'&&sidebar&&sidebar.classList.contains('is-open'))setOpen(false);});
})();
</script>
<style id="hc-agent-directory-filter-system-v275">
#hc-agents-admin .hc-agent-directory-tools{grid-template-columns:minmax(210px,1fr) auto auto!important;align-items:center!important}
#hc-agents-admin .hc-agent-directory-filter-grid{grid-column:1/-1;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;padding:12px;border:1px solid #e7ebf2;border-radius:11px;background:#fafbfe}
#hc-agents-admin .hc-agent-directory-filter-grid label{display:grid;gap:5px;min-width:0;color:#7b879a;font-size:9px;font-weight:800}
#hc-agents-admin .hc-agent-directory-filter-grid select{width:100%;min-width:0;min-height:34px;padding:7px 9px;border:1px solid #e0e6ef;border-radius:8px;background:#fff;color:#42516a;font-size:10px;font-weight:650}
#hc-agents-admin .hc-agent-directory-filter-grid select:focus{border-color:#8279db;outline:0;box-shadow:0 0 0 3px #8178d51c}
#hc-agents-admin .hc-agent-directory-tools #hc-agent-directory-status{grid-column:1/-1}
@media(max-width:1100px){#hc-agents-admin .hc-agent-directory-filter-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:760px){#hc-agents-admin .hc-agent-directory-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr));padding:9px}}
@media(max-width:390px){#hc-agents-admin .hc-agent-directory-filter-grid{grid-template-columns:1fr}}
</style>
<style id="hc-agent-directory-bulk-v275">
#hc-agents-admin .hc-agent-directory-bulk-tools{display:grid;gap:10px;margin:10px 0 13px;padding:12px;border:1px solid #e5eaf2;border-radius:11px;background:#fff}
#hc-agents-admin .hc-agent-bulk-transfer{display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap}
#hc-agents-admin .hc-agent-bulk-transfer label,#hc-agents-admin .hc-agent-bulk-queue-meta label{display:grid;gap:5px;min-width:180px;color:#78869b;font-size:9px;font-weight:800}
#hc-agents-admin .hc-agent-bulk-transfer select,#hc-agents-admin .hc-agent-bulk-queue-meta input{min-height:34px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#43516a;font-size:10px;padding:6px 9px}
#hc-agents-admin .hc-agent-bulk-transfer button{min-height:34px}
#hc-agents-admin .hc-agent-bulk-queues{display:flex;align-items:center;gap:7px;flex-wrap:wrap;padding-top:9px;border-top:1px solid #edf0f5}
#hc-agents-admin .hc-agent-bulk-queues strong{margin-right:4px;color:#5c6a81;font-size:9px}
#hc-agents-admin .hc-agent-bulk-queues button{min-height:30px;padding:5px 8px;font-size:9px}
#hc-agents-admin .hc-agent-bulk-queue-meta{display:flex;gap:9px;flex-wrap:wrap}
#hc-agents-admin .hc-agent-bulk-queue-meta label{flex:1}
@media(max-width:600px){#hc-agents-admin .hc-agent-bulk-transfer{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-agent-bulk-transfer label{min-width:0}#hc-agents-admin .hc-agent-bulk-transfer button{width:100%}#hc-agents-admin .hc-agent-bulk-queues{display:grid;grid-template-columns:1fr 1fr}#hc-agents-admin .hc-agent-bulk-queues strong{grid-column:1/-1}}
</style>
<style id="hc-agent-overview-management-v275">
#hc-agents-admin .hc-agent-overview-management{margin-top:16px;padding:14px;border:1px solid #e6eaf1;border-radius:12px;background:#fafbfe}
#hc-agents-admin .hc-agent-overview-management>header{display:flex;justify-content:space-between;gap:10px;margin-bottom:10px}
#hc-agents-admin .hc-agent-overview-management>header>div{display:grid;gap:4px}
#hc-agents-admin .hc-agent-overview-management>header strong{color:#33435b;font-size:12px}
#hc-agents-admin .hc-agent-overview-management>header small{color:#8d99aa;font-size:9px}
#hc-agents-admin .hc-agent-overview-control-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
#hc-agents-admin .hc-agent-overview-control-grid label,#hc-agents-admin .hc-agent-overview-queue-meta label{display:grid;gap:5px;min-width:0;color:#78859a;font-size:9px;font-weight:800}
#hc-agents-admin .hc-agent-overview-control-grid input,#hc-agents-admin .hc-agent-overview-control-grid select,#hc-agents-admin .hc-agent-overview-queue-meta input{width:100%;min-width:0;min-height:34px;padding:6px 8px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#43516a;font-size:10px}
#hc-agents-admin .hc-agent-overview-queues{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:7px 10px;margin-top:12px;padding:10px;border:1px solid #e8edf4;border-radius:9px;background:#fff}
#hc-agents-admin .hc-agent-overview-queues label{display:flex;align-items:center;gap:7px;color:#59677e;font-size:9px;font-weight:750}
#hc-agents-admin .hc-agent-overview-queues input{width:auto;min-height:0;margin:0}
#hc-agents-admin .hc-agent-overview-queues span{color:#99a3b2;font-size:8px;text-align:right}
#hc-agents-admin .hc-agent-overview-queue-meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-top:10px}
#hc-agents-admin .hc-agent-overview-save-row{display:flex;justify-content:space-between;align-items:center;gap:9px;margin-top:12px}
#hc-agents-admin .hc-agent-overview-save-row span{color:#78869a;font-size:9px}
@media(max-width:520px){#hc-agents-admin .hc-agent-overview-control-grid,#hc-agents-admin .hc-agent-overview-queue-meta{grid-template-columns:1fr}#hc-agents-admin .hc-agent-overview-queues{grid-template-columns:1fr}#hc-agents-admin .hc-agent-overview-queues span{text-align:left}#hc-agents-admin .hc-agent-overview-save-row{align-items:stretch;flex-direction:column}}
</style><style id="hc-agent-overview-product-access-v275">#hc-agents-admin .hc-agent-product-access-control{display:grid;gap:5px;color:#78859a;font-size:9px;font-weight:800}#hc-agents-admin .hc-agent-product-access-control select{width:100%;min-height:34px;padding:6px 8px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#43516a;font-size:10px}</style>