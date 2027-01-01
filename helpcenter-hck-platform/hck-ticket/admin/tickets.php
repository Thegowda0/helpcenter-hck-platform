<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$t = $wpdb->prefix . 'hck_tickets';

$status   = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
$priority = isset($_GET['priority']) ? sanitize_text_field($_GET['priority']) : '';
$agent    = isset($_GET['agent']) ? intval($_GET['agent']) : -1;
$search   = isset($_GET['q']) ? sanitize_text_field($_GET['q']) : '';
$sort = sanitize_key(wp_unslash($_GET['sort'] ?? 'updated'));
$sort_dir = strtoupper(sanitize_key(wp_unslash($_GET['dir'] ?? 'desc'))) === 'ASC' ? 'ASC' : 'DESC';
$sort_columns = array(
    'ticket' => 't.ticket_number',
    'subject' => 't.subject',
    'customer' => "COALESCE(NULLIF(t.customer_name,''),NULLIF(t.customer_email,''),'')",
    'category' => 't.category',
    'status' => 't.status',
    'priority' => "CASE t.priority WHEN 'low' THEN 1 WHEN 'normal' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 ELSE 0 END",
    'agent' => "COALESCE(assigned_agent.display_name,'')",
    'updated' => 't.updated_at',
);
if (!isset($sort_columns[$sort])) $sort = 'updated';
$paged    = isset($_GET['pg']) ? max(1, intval($_GET['pg'])) : 1;
$per_page = 25;
$offset   = ($paged - 1) * $per_page;

$where = array('1=1');
if ($status)   $where[] = $wpdb->prepare("status = %s", $status);
if ($priority) $where[] = $wpdb->prepare("priority = %s", $priority);
if ($agent >= 0) {
    if ($agent === 0) $where[] = "COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0)) IS NULL";
    else $where[] = $wpdb->prepare("COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0)) = %d", $agent);
}
if ($search) {
    $like = '%' . $wpdb->esc_like($search) . '%';
    $where[] = $wpdb->prepare("(ticket_number LIKE %s OR subject LIKE %s OR customer_email LIKE %s OR customer_name LIKE %s)", $like, $like, $like, $like);
}
$where_sql = implode(' AND ', $where);

$total   = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $where_sql");
$users_table = $wpdb->users;
$agent_join = " LEFT JOIN {$users_table} AS assigned_agent ON assigned_agent.ID=COALESCE(NULLIF(t.agent_id,0),NULLIF(t.assigned_to,0)) ";
$tickets = $wpdb->get_results("SELECT t.* FROM $t AS t {$agent_join} WHERE $where_sql ORDER BY {$sort_columns[$sort]} {$sort_dir}, t.updated_at DESC, t.id DESC LIMIT $offset, $per_page");
$pages = ceil($total / $per_page);

$admins = get_users(array('role__in' => array('administrator','shop_manager'), 'orderby' => 'display_name', 'number' => 300));
$hc_agents = get_users(array('capability' => 'hc_manage_ai_escalations', 'orderby' => 'display_name', 'number' => 300));
$reply_agents = get_users(array('capability' => 'hck_reply_tickets', 'orderby' => 'display_name', 'number' => 300));
$admin_map = array(); foreach (array_merge((array)$admins,(array)$hc_agents,(array)$reply_agents) as $staff_user) $admin_map[(int)$staff_user->ID] = $staff_user; $admins = array_values($admin_map);
$stats = hck_get_admin_stats();
?>

<?php include HCK_ADMIN . 'create-ticket-form.php'; ?>

<div class="hck-admin-toolbar">
    <form method="get" class="hck-admin-filters">
        <input type="text" name="q" value="<?php echo esc_attr($search); ?>" placeholder="Search tickets..." class="hck-admin-input">
        <select name="status" class="hck-admin-select">
            <option value="">All Status</option>
            <?php foreach (array('open','in_progress','awaiting_reply','resolved','closed') as $s): ?>
            <option value="<?php echo esc_attr($s); ?>" <?php selected($status, $s); ?>><?php echo esc_html(hck_get_status_label($s)); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="priority" class="hck-admin-select">
            <option value="">All Priority</option>
            <?php foreach (array('urgent','high','normal','low') as $p): ?>
            <option value="<?php echo esc_attr($p); ?>" <?php selected($priority, $p); ?>><?php echo esc_html(ucfirst($p)); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="agent" class="hck-admin-select">
            <option value="-1">All Agents</option>
            <option value="0" <?php selected($agent, 0); ?>>Unassigned</option>
            <?php foreach ($admins as $a): ?>
            <option value="<?php echo (int) $a->ID; ?>" <?php selected($agent, $a->ID); ?>><?php echo esc_html($a->display_name); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="sort" class="hck-admin-select" aria-label="Sort tickets by">
            <?php foreach (array('updated'=>'Latest update','ticket'=>'Ticket number','subject'=>'Subject','customer'=>'Customer','category'=>'Category','status'=>'Status','priority'=>'Priority','agent'=>'Agent') as $sort_key=>$sort_label): ?>
            <option value="<?php echo esc_attr($sort_key); ?>" <?php selected($sort,$sort_key); ?>>Sort: <?php echo esc_html($sort_label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="dir" class="hck-admin-select" aria-label="Sort direction"><option value="desc" <?php selected($sort_dir,'DESC'); ?>>Descending</option><option value="asc" <?php selected($sort_dir,'ASC'); ?>>Ascending</option></select>
        <button type="submit" class="hck-admin-btn hck-admin-btn-primary hck-admin-btn-sm"><i class="fas fa-filter"></i> Apply</button>
        <?php if ($search || $status || $priority || $agent >= 0 || $sort !== 'updated' || $sort_dir !== 'DESC'): ?>
        <a href="<?php echo esc_url(hck_admin_url('tickets/')); ?>" class="hck-admin-btn hck-admin-btn-outline hck-admin-btn-sm">Clear</a>
        <?php endif; ?>
    </form>
</div>

<div class="hck-admin-tabs">
    <?php
    $tabs = array(
        ''               => array('All', $stats['total']),
        'open'           => array('Open', $stats['open']),
        'awaiting_reply' => array('Awaiting', 0),
        'resolved'       => array('Resolved', $stats['resolved']),
        'closed'         => array('Closed', $stats['closed']),
    );
    foreach ($tabs as $key => $data):
        $url = hck_admin_url('tickets/');
        $url = add_query_arg(array_filter(array('status'=>$key?:null,'q'=>$search?:null,'priority'=>$priority?:null,'agent'=>$agent>=0?$agent:null,'sort'=>$sort,'dir'=>strtolower($sort_dir)),function($v){return $v!==null && $v!=='';}),$url);
    ?>
    <a href="<?php echo esc_url($url); ?>" class="hck-admin-tab <?php echo $status === $key ? 'active' : ''; ?>">
        <?php echo esc_html($data[0]); ?>
        <?php if ($data[1]): ?><span class="hck-admin-tab-count"><?php echo $data[1]; ?></span><?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="hck-admin-card">
    <div class="hck-admin-card-body hck-admin-card-body-flush">
        <?php if ($tickets): ?>
        <form id="hckBulkTicketForm" class="hck-bulk-ticket-form">
        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('hck_nonce')); ?>">
        <div class="hck-bulk-toolbar"><div><strong>Bulk ticket actions</strong><span id="hckBulkSelectedCount">0 selected</span></div><?php if (current_user_can('manage_options') || (class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::actor_has_permission(get_current_user_id(),'team_queue'))): ?><label class="hck-queue-override"><input type="checkbox" id="hckBulkQueueOverride"> Override HCK queue exclusion</label><?php endif; ?><select id="hckBulkAgentSelect" class="hck-admin-select"><option value="">Choose agent…</option><?php foreach ($admins as $a): ?><option value="<?php echo (int)$a->ID; ?>"><?php echo esc_html($a->display_name); ?></option><?php endforeach; ?></select><button type="button" class="hck-admin-btn hck-admin-btn-primary hck-admin-btn-sm" id="hckBulkAssignBtn"><i class="fas fa-user-check"></i> Assign selected</button><button type="button" class="hck-admin-btn hck-admin-btn-outline hck-admin-btn-sm" id="hckBulkRemoveBtn"><i class="fas fa-user-minus"></i> Remove from agent</button></div>
        <table class="hck-admin-table hck-admin-table-hover">
            <thead>
    <tr>
        <th class="hck-bulk-check-cell"><input type="checkbox" id="hckBulkSelectAll" aria-label="Select all tickets on this page"></th>
        <th>Ticket</th>
        <th>Subject</th>
        <th>Customer</th>
        <th>Category</th>
        <th>Status</th>
        <th>Priority</th>
        <th>Agent</th>
        <th>Updated</th>
        <th></th>
    </tr>
</thead>
            <tbody>
                <?php foreach ($tickets as $ticket):
                    $agent_user = hck_get_ticket_agent_id($ticket) ? get_userdata(hck_get_ticket_agent_id($ticket)) : null;
                ?>
                <tr onclick="if(!event.target.closest('input,button,a,select,label'))window.location='<?php echo esc_url(hck_admin_url('view/' . $ticket->id . '/')); ?>'" style="cursor:pointer">
                    <td class="hck-bulk-check-cell"><input type="checkbox" class="hck-bulk-ticket-check" value="<?php echo (int)$ticket->id; ?>" aria-label="Select <?php echo esc_attr(hck_get_ticket_number($ticket)); ?>"></td>
                    <td class="hck-mono"><?php echo esc_html(hck_get_ticket_number($ticket)); ?><br><small class="hck-muted" style="font-size:10px"><?php echo esc_html(((string)($ticket->source??'')==='agent_created'?'Agent Created':(strpos((string)($ticket->source??''),'helpcenter')===0?'HelpCenter':'Ticket Center'))); ?></small></td> <td title="<?php echo esc_attr($ticket->subject); ?>"><?php echo esc_html(hck_ticket_subject_short($ticket->subject,50)); ?></td> <td>
                        <div class="hck-admin-user">
                            <img src="<?php echo esc_url(hck_get_avatar(hck_get_ticket_user_id($ticket), 28)); ?>" alt="">
                            <span><?php echo esc_html(!empty($ticket->customer_name) ? $ticket->customer_name : hck_get_user_name(hck_get_ticket_user_id($ticket))); ?></span>
                        </div>
                    </td> <td><span class="hck-category-chip"><?php $category_labels=hck_get_ticket_categories(); echo esc_html($category_labels[$ticket->category] ?? ucfirst($ticket->category)); ?></span></td>
<td><span class="hck-badge hck-badge-<?php echo esc_attr($ticket->status); ?>"><?php echo esc_html(hck_get_status_label($ticket->status)); ?></span></td>
                    <td style="color:<?php echo esc_attr(hck_get_priority_color($ticket->priority)); ?>;font-weight:600;"><?php echo esc_html(hck_get_priority_label($ticket->priority)); ?></td>
                    <td>
                        <?php if ($agent_user): ?>
                        <span class="hck-admin-agent"><i class="fas fa-user-tie"></i> <?php echo esc_html($agent_user->display_name); ?></span>
                        <?php else: ?>
                        <span class="hck-muted"><i class="fas fa-user-slash"></i> Unassigned</span>
                        <?php endif; ?>
                    </td>
                    <td class="hck-muted"><?php echo esc_html(hck_time_ago($ticket->updated_at)); ?></td>
                    <td><i class="fas fa-chevron-right hck-muted"></i></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </form>
        <?php else: ?>
        <div class="hck-admin-empty">
            <i class="fas fa-inbox"></i>
            <p>No tickets found</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($pages > 1): ?>
<div class="hck-admin-pagination">
    <?php for ($i = 1; $i <= $pages; $i++):
        $url = add_query_arg(array_filter(array(
            'q' => $search ?: null, 'status' => $status ?: null,
            'priority' => $priority ?: null, 'agent' => $agent >= 0 ? $agent : null, 'sort'=>$sort, 'dir'=>strtolower($sort_dir),
            'pg' => $i > 1 ? $i : null,
        ), function($v){ return $v !== null && $v !== ''; }), hck_admin_url('tickets/'));
    ?>
    <a href="<?php echo esc_url($url); ?>" class="hck-admin-page <?php echo $i === $paged ? 'active' : ''; ?>"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
<style id="hck-bulk-queue-override-style">.hck-queue-override{display:inline-flex;align-items:center;gap:6px;color:#9a563d;font-size:10px;font-weight:700}.hck-queue-override input{width:auto;min-height:0;margin:0}</style>