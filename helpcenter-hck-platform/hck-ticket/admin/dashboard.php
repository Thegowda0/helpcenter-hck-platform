<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$t = $wpdb->prefix . 'hck_tickets';
$stats = hck_get_admin_stats();
$now = current_time('mysql');
$today_ts = (int) current_time('timestamp', true);
$range_days = 14;
$start = wp_date('Y-m-d 00:00:00', $today_ts - (($range_days - 1) * DAY_IN_SECONDS));

$recent = $wpdb->get_results("SELECT * FROM {$t} WHERE (merged_into IS NULL OR merged_into=0) ORDER BY updated_at DESC,id DESC LIMIT 8");
$urgent = $wpdb->get_results("SELECT * FROM {$t} WHERE priority='urgent' AND status NOT IN ('closed','resolved') AND (merged_into IS NULL OR merged_into=0) ORDER BY created_at ASC LIMIT 5");

$rating_table = $wpdb->prefix . 'hck_ticket_ratings';
$rating_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($rating_table))) === $rating_table;
$avg_rating = $rating_exists ? $wpdb->get_var("SELECT AVG(rating) FROM {$rating_table}") : null;

$awaiting_reply = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status='awaiting_reply' AND (merged_into IS NULL OR merged_into=0)");
$active_total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status IN ('open','in_progress') AND (merged_into IS NULL OR merged_into=0)");
$sla_breached = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$t}
     WHERE (merged_into IS NULL OR merged_into=0)
       AND status IN ('open','in_progress','awaiting_reply')
       AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s)
         OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))",
    $now, $now
));

$daily_map = array();
for ($i = $range_days - 1; $i >= 0; $i--) {
    $ts = $today_ts - ($i * DAY_IN_SECONDS);
    $day = wp_date('Y-m-d', $ts);
    $daily_map[$day] = array('label' => wp_date('M j', $ts), 'total' => 0);
}
$daily_rows = $wpdb->get_results($wpdb->prepare(
    "SELECT DATE(created_at) AS day,COUNT(*) AS total
     FROM {$t}
     WHERE created_at >= %s AND created_at <= %s
       AND (merged_into IS NULL OR merged_into=0)
     GROUP BY DATE(created_at)",
    $start, $now
), ARRAY_A);
foreach ((array) $daily_rows as $row) {
    $day = (string) ($row['day'] ?? '');
    if (isset($daily_map[$day])) $daily_map[$day]['total'] = max(0, (int) ($row['total'] ?? 0));
}
$daily_max = max(1, max(array_map(function($row){ return (int)$row['total']; }, $daily_map)));

$priority_map = array('urgent'=>0,'high'=>0,'normal'=>0,'low'=>0);
$priority_rows = $wpdb->get_results(
    "SELECT LOWER(priority) AS priority,COUNT(*) AS total
     FROM {$t}
     WHERE status IN ('open','in_progress','awaiting_reply')
       AND (merged_into IS NULL OR merged_into=0)
     GROUP BY LOWER(priority)",
    ARRAY_A
);
foreach ((array) $priority_rows as $row) {
    $key = sanitize_key($row['priority'] ?? '');
    if (isset($priority_map[$key])) $priority_map[$key] = max(0, (int) ($row['total'] ?? 0));
}
$priority_total = array_sum($priority_map);
$priority_max = max(1, max($priority_map));

$completed_total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status IN ('resolved','closed') AND (merged_into IS NULL OR merged_into=0)");
$status_mix = array(
    'actionable' => $active_total,
    'waiting' => $awaiting_reply,
    'completed' => $completed_total,
);
$status_total = array_sum($status_mix);
$status_active_pct = $status_total ? ($status_mix['actionable'] / $status_total) * 100 : 0;
$status_waiting_pct = $status_total ? ($status_mix['waiting'] / $status_total) * 100 : 0;
$status_completed_pct = $status_total ? ($status_mix['completed'] / $status_total) * 100 : 0;
$status_donut = $status_total ? ('conic-gradient(#5d55c7 0% ' . round($status_active_pct,2) . '%, #d69b42 ' . round($status_active_pct,2) . '% ' . round($status_active_pct + $status_waiting_pct,2) . '%, #29956f ' . round($status_active_pct + $status_waiting_pct,2) . '% 100%)') : 'conic-gradient(#e9edf3 0deg 360deg)';

$category_rows = $wpdb->get_results(
    "SELECT category,COUNT(*) AS total
     FROM {$t}
     WHERE status IN ('open','in_progress','awaiting_reply')
       AND (merged_into IS NULL OR merged_into=0)
     GROUP BY category
     ORDER BY total DESC
     LIMIT 5",
    ARRAY_A
);
$category_max = 1;
foreach ((array)$category_rows as $row) $category_max = max($category_max, (int)($row['total'] ?? 0));

$oldest_unassigned = $wpdb->get_row(
    "SELECT ticket_number,subject,created_at,priority
     FROM {$t}
     WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0)
       AND status IN ('open','in_progress') AND (merged_into IS NULL OR merged_into=0)
     ORDER BY created_at ASC LIMIT 1"
);
?>
<style id="hck-admin-premium-dashboard">
#hck-admin-dashboard{--hck-dash-ink:#243249;--hck-dash-muted:#7f8ba0;--hck-dash-line:#e6ebf2;--hck-dash-purple:#554bc0;display:grid;gap:16px;min-width:0;color:var(--hck-dash-ink)}
#hck-admin-dashboard *{box-sizing:border-box}
#hck-admin-dashboard .hck-dash-hero{display:flex;align-items:center;justify-content:space-between;gap:18px;min-width:0;padding:22px 24px;border:1px solid #e4e7f6;border-radius:17px;background:linear-gradient(120deg,#fff 0%,#f5f4ff 58%,#f0f7ff 100%);box-shadow:0 7px 22px rgba(26,37,66,.045)}
#hck-admin-dashboard .hck-dash-eyebrow{color:#746cc5;font-size:9px;font-weight:850;letter-spacing:.14em}
#hck-admin-dashboard .hck-dash-hero h1{margin:5px 0;color:#243249;font-size:23px;line-height:1.2;letter-spacing:-.04em}
#hck-admin-dashboard .hck-dash-hero p{max-width:760px;margin:0;color:#78859a;font-size:11px;line-height:1.6}
#hck-admin-dashboard .hck-dash-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}
#hck-admin-dashboard .hck-dash-action{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:38px;padding:9px 13px;border:1px solid #dce2ed;border-radius:9px;background:#fff;color:#4a5870;text-decoration:none;font-size:10px;font-weight:750;white-space:nowrap}
#hck-admin-dashboard .hck-dash-action.is-primary{border-color:#4f46b5;background:linear-gradient(135deg,#5c53c6,#4840a5);color:#fff;box-shadow:0 5px 13px rgba(79,70,181,.18)}
#hck-admin-dashboard .hck-dash-action:hover{border-color:#bcb7e9;background:#faf9ff;color:#443aa8}
#hck-admin-dashboard .hck-dash-action.is-primary:hover{background:#443ba6;color:#fff}
#hck-admin-dashboard .hck-dash-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}
#hck-admin-dashboard .hck-dash-kpi{position:relative;overflow:hidden;min-width:0;padding:14px;border:1px solid var(--hck-dash-line);border-radius:12px;background:#fff;box-shadow:0 3px 12px rgba(26,37,66,.03)}
#hck-admin-dashboard .hck-dash-kpi-top{display:flex;align-items:center;justify-content:space-between;gap:8px;color:#8792a5;font-size:9px;font-weight:750}
#hck-admin-dashboard .hck-dash-kpi-icon{display:grid;place-items:center;width:29px;height:29px;flex:0 0 29px;border-radius:9px;background:#f0efff;color:#5b52bd;font-size:12px}
#hck-admin-dashboard .hck-dash-kpi strong{display:block;margin-top:9px;color:#25334b;font-size:25px;font-weight:850;letter-spacing:-.04em;font-variant-numeric:tabular-nums}
#hck-admin-dashboard .hck-dash-kpi small{display:block;margin-top:3px;color:#9aa4b3;font-size:8px;line-height:1.4}
#hck-admin-dashboard .hck-dash-insights{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(260px,.7fr);gap:13px}
#hck-admin-dashboard .hck-dash-card{min-width:0;border:1px solid var(--hck-dash-line);border-radius:14px;background:#fff;box-shadow:0 3px 14px rgba(26,37,66,.03)}
#hck-admin-dashboard .hck-dash-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:15px 17px;border-bottom:1px solid #edf0f5}
#hck-admin-dashboard .hck-dash-card-head h2{margin:0;color:#2c3a51;font-size:12px;font-weight:850}
#hck-admin-dashboard .hck-dash-card-head p{margin:4px 0 0;color:#8a95a7;font-size:9px;line-height:1.45}
#hck-admin-dashboard .hck-dash-card-body{min-width:0;padding:15px 17px}
#hck-admin-dashboard .hck-dash-volume{display:grid;grid-template-columns:repeat(14,minmax(0,1fr));align-items:end;gap:7px;height:150px;padding-top:10px}
#hck-admin-dashboard .hck-dash-volume-item{display:grid;grid-template-rows:1fr auto;align-items:end;gap:7px;min-width:0;height:100%;text-align:center}
#hck-admin-dashboard .hck-dash-volume-track{display:flex;align-items:flex-end;justify-content:center;gap:2px;height:100%;border-bottom:1px solid #edf0f5}
#hck-admin-dashboard .hck-dash-volume-bar{display:block;width:min(10px,42%);min-height:2px;border-radius:4px 4px 1px 1px;background:#665dc8}
#hck-admin-dashboard .hck-dash-volume-bar.is-zero{opacity:.15}
#hck-admin-dashboard .hck-dash-volume-bar.is-hck{background:#309879}
#hck-admin-dashboard .hck-dash-volume-label{color:#929cad;font-size:7px;white-space:nowrap}
#hck-admin-dashboard .hck-dash-chart-legend{display:flex;gap:12px;flex-wrap:wrap;margin-top:13px;color:#8591a4;font-size:8px}
#hck-admin-dashboard .hck-dash-chart-legend span{display:inline-flex;align-items:center;gap:5px}
#hck-admin-dashboard .hck-dash-chart-legend i{width:7px;height:7px;border-radius:50%;background:#665dc8}
#hck-admin-dashboard .hck-dash-chart-legend i.is-hck{background:#309879}
#hck-admin-dashboard .hck-dash-status-layout{display:flex;align-items:center;gap:15px;min-height:145px}
#hck-admin-dashboard .hck-dash-donut{display:grid;place-items:center;position:relative;width:120px;height:120px;flex:0 0 120px;border-radius:50%}
#hck-admin-dashboard .hck-dash-donut:before{content:"";position:absolute;inset:21px;border-radius:50%;background:#fff}
#hck-admin-dashboard .hck-dash-donut>span{position:relative;display:grid;justify-items:center;gap:2px}
#hck-admin-dashboard .hck-dash-donut strong{color:#2c3a51;font-size:18px;font-weight:850}
#hck-admin-dashboard .hck-dash-donut small{color:#9aa4b4;font-size:8px;text-transform:uppercase;letter-spacing:.08em}
#hck-admin-dashboard .hck-dash-status-legend{display:grid;gap:10px;min-width:0;flex:1}
#hck-admin-dashboard .hck-dash-status-legend>div{display:grid;grid-template-columns:8px minmax(0,1fr) auto;align-items:center;gap:7px;color:#7d899d;font-size:9px}
#hck-admin-dashboard .hck-dash-status-legend i{width:8px;height:8px;border-radius:50%;background:#5d55c7}
#hck-admin-dashboard .hck-dash-status-legend i.is-waiting{background:#d69b42}
#hck-admin-dashboard .hck-dash-status-legend i.is-completed{background:#29956f}
#hck-admin-dashboard .hck-dash-status-legend strong{color:#36445b;font-size:10px}
#hck-admin-dashboard .hck-dash-priority-list,#hck-admin-dashboard .hck-dash-category-list{display:grid;gap:10px}
#hck-admin-dashboard .hck-dash-priority-row,#hck-admin-dashboard .hck-dash-category-row{display:grid;gap:5px}
#hck-admin-dashboard .hck-dash-priority-row>div,#hck-admin-dashboard .hck-dash-category-row>div{display:flex;justify-content:space-between;gap:10px;color:#778398;font-size:9px}
#hck-admin-dashboard .hck-dash-priority-row strong,#hck-admin-dashboard .hck-dash-category-row strong{color:#35445b;font-size:9px}
#hck-admin-dashboard .hck-dash-track{display:block;height:7px;overflow:hidden;border-radius:99px;background:#eff2f6}
#hck-admin-dashboard .hck-dash-track i{display:block;height:100%;border-radius:inherit;background:#665dc8}
#hck-admin-dashboard .hck-dash-priority-row.is-urgent .hck-dash-track i{background:#c94c54}
#hck-admin-dashboard .hck-dash-priority-row.is-high .hck-dash-track i{background:#d58a41}
#hck-admin-dashboard .hck-dash-priority-row.is-low .hck-dash-track i{background:#6e9db7}
#hck-admin-dashboard .hck-dash-health{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
#hck-admin-dashboard .hck-dash-health>div{display:grid;gap:4px;min-width:0;padding:10px;border:1px solid #e9edf3;border-radius:10px;background:#fbfcfe}
#hck-admin-dashboard .hck-dash-health small{color:#8994a6;font-size:8px}
#hck-admin-dashboard .hck-dash-health strong{color:#2b3951;font-size:16px}
#hck-admin-dashboard .hck-dash-alert{display:flex;align-items:flex-start;gap:10px;margin-top:12px;padding:11px 12px;border:1px solid #f1dfc0;border-radius:10px;background:#fffaf1;color:#80612e;font-size:9px;line-height:1.5}
#hck-admin-dashboard .hck-dash-alert.is-clear{border-color:#dcefe5;background:#f4fbf7;color:#43775f}
#hck-admin-dashboard .hck-dash-content-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:13px}
#hck-admin-dashboard .hck-dashboard-workspaces{margin:0;padding:0;border:0;background:transparent;box-shadow:none}
#hck-admin-dashboard .hck-dashboard-workspaces-head{margin:0 0 10px}
#hck-admin-dashboard .hck-dashboard-workspaces-head span{color:#756dc4;font-size:8px;font-weight:850;letter-spacing:.13em}
#hck-admin-dashboard .hck-dashboard-workspaces-head h2{margin:4px 0;color:#29374e;font-size:14px}
#hck-admin-dashboard .hck-dashboard-workspaces-head p{margin:0;color:#8792a4;font-size:9px}
#hck-admin-dashboard .hck-dashboard-workspaces-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a{display:grid;gap:7px;min-width:0;padding:12px;border:1px solid #e5eaf1;border-radius:11px;background:#fff;color:#445269;text-decoration:none;box-shadow:0 3px 10px rgba(26,37,66,.025)}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a>i{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:#f0efff;color:#5b52bd;font-size:12px}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a strong{font-size:9px;line-height:1.35}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a span{color:#8994a6;font-size:8px;line-height:1.4}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a b{align-self:end;color:#5c53ba;font-size:8px}
#hck-admin-dashboard .hck-dashboard-workspaces-grid a:hover{border-color:#c9c4ee;background:#fcfbff;transform:translateY(-1px)}
#hck-admin-dashboard .hck-admin-card{margin:0;border-radius:14px}
#hck-admin-dashboard .hck-admin-card-urgent{border-color:#f2dada}
@media(max-width:1350px){#hck-admin-dashboard .hck-dash-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}#hck-admin-dashboard .hck-dashboard-workspaces-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:950px){#hck-admin-dashboard .hck-dash-insights,#hck-admin-dashboard .hck-dash-content-grid{grid-template-columns:minmax(0,1fr)}#hck-admin-dashboard .hck-dash-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:650px){#hck-admin-dashboard .hck-dash-hero{align-items:flex-start;flex-direction:column;padding:17px}#hck-admin-dashboard .hck-dash-actions{justify-content:flex-start;width:100%}#hck-admin-dashboard .hck-dash-actions>*{flex:1}#hck-admin-dashboard .hck-dash-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}#hck-admin-dashboard .hck-dash-health{grid-template-columns:repeat(2,minmax(0,1fr))}#hck-admin-dashboard .hck-dashboard-workspaces-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#hck-admin-dashboard .hck-dash-volume{gap:3px}#hck-admin-dashboard .hck-dash-volume-label{font-size:6px}}
@media(max-width:390px){#hck-admin-dashboard .hck-dash-status-layout{align-items:flex-start;flex-direction:column}#hck-admin-dashboard .hck-dash-status-legend{width:100%}}
</style>

<div id="hck-admin-dashboard">
 <section class="hck-dash-hero">
  <div><span class="hck-dash-eyebrow">TICKET CENTER · OPERATIONS</span><h1>Ticket operations dashboard</h1><p>Workload, service pressure, customer waiting time and team health for the HCK Ticket Center. HelpCenter conversations remain in their own support workspace.</p></div>
  <div class="hck-dash-actions">
   <a class="hck-dash-action is-primary" href="<?php echo esc_url(hck_admin_url('tickets/')); ?>"><i class="fas fa-ticket-alt"></i> Manage tickets</a>
   <a class="hck-dash-action" href="<?php echo esc_url(home_url('/ticket/admin/customers/')); ?>"><i class="fas fa-users"></i> Customers</a>
  </div>
 </section>

 <section class="hck-dash-kpis" aria-label="HCK ticket KPIs">
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">Total tickets <span class="hck-dash-kpi-icon"><i class="fas fa-ticket-alt"></i></span></div><strong><?php echo number_format_i18n((int)$stats['total']); ?></strong><small>All HCK ticket records</small></article>
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">Open work <span class="hck-dash-kpi-icon"><i class="fas fa-folder-open"></i></span></div><strong><?php echo number_format_i18n($active_total); ?></strong><small>Open and in progress</small></article>
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">Awaiting customer <span class="hck-dash-kpi-icon"><i class="fas fa-hourglass-half"></i></span></div><strong><?php echo number_format_i18n($awaiting_reply); ?></strong><small>Customer response pending</small></article>
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">Unassigned <span class="hck-dash-kpi-icon"><i class="fas fa-user-slash"></i></span></div><strong><?php echo number_format_i18n((int)$stats['unassigned']); ?></strong><small>Actionable work without an owner</small></article>
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">Urgent tickets <span class="hck-dash-kpi-icon"><i class="fas fa-triangle-exclamation"></i></span></div><strong><?php echo number_format_i18n((int)$stats['urgent']); ?></strong><small>Active urgent-priority records</small></article>
  <article class="hck-dash-kpi"><div class="hck-dash-kpi-top">SLA breaches <span class="hck-dash-kpi-icon"><i class="fas fa-stopwatch"></i></span></div><strong><?php echo number_format_i18n($sla_breached); ?></strong><small>First response or resolution due time passed</small></article>
 </section>

 <section class="hck-dash-insights">
  <article class="hck-dash-card">
   <header class="hck-dash-card-head"><div><h2>Ticket intake · last 14 days</h2><p>Daily newly created HCK tickets. Bars use the saved ticket creation timestamps.</p></div><span class="hck-dash-eyebrow">14 DAY TREND</span></header>
   <div class="hck-dash-card-body">
    <div class="hck-dash-volume" role="img" aria-label="Daily HCK ticket creation for the last 14 days">
     <?php foreach($daily_map as $day=>$data): $height=max(2,(int)round(((int)$data['total']/$daily_max)*100)); ?>
      <div class="hck-dash-volume-item" title="<?php echo esc_attr($data['label'].': '.$data['total'].' tickets'); ?>"><div class="hck-dash-volume-track"><i class="hck-dash-volume-bar <?php echo $data['total']?'':'is-zero'; ?>" style="height:<?php echo $height; ?>%"></i></div><small class="hck-dash-volume-label"><?php echo esc_html($data['label']); ?></small></div>
     <?php endforeach; ?>
    </div>
    <div class="hck-dash-chart-legend"><span><i></i>New HCK tickets</span></div>
   </div>
  </article>
  <article class="hck-dash-card">
   <header class="hck-dash-card-head"><div><h2>Current ticket lifecycle</h2><p>Where the open HCK workload is currently sitting.</p></div></header>
   <div class="hck-dash-card-body">
    <div class="hck-dash-status-layout">
     <div class="hck-dash-donut" style="background:<?php echo esc_attr($status_donut); ?>" role="img" aria-label="Current HCK ticket lifecycle distribution"><span><strong><?php echo number_format_i18n($status_total); ?></strong><small>records</small></span></div>
     <div class="hck-dash-status-legend">
      <div><i></i><span>Actionable work</span><strong><?php echo number_format_i18n($status_mix['actionable']); ?></strong></div>
      <div><i class="is-waiting"></i><span>Awaiting customer</span><strong><?php echo number_format_i18n($status_mix['waiting']); ?></strong></div>
      <div><i class="is-completed"></i><span>Resolved / closed</span><strong><?php echo number_format_i18n($status_mix['completed']); ?></strong></div>
     </div>
    </div>
   </div>
  </article>
  <article class="hck-dash-card">
   <header class="hck-dash-card-head"><div><h2>Priority distribution</h2><p>Priority mix across current actionable and awaiting-reply records.</p></div></header>
   <div class="hck-dash-card-body"><div class="hck-dash-priority-list">
    <?php foreach(array('urgent'=>'Urgent','high'=>'High','normal'=>'Normal','low'=>'Low') as $key=>$label): $value=(int)$priority_map[$key]; ?>
     <div class="hck-dash-priority-row is-<?php echo esc_attr($key); ?>"><div><span><?php echo esc_html($label); ?></span><strong><?php echo number_format_i18n($value); ?> · <?php echo $priority_total?round(($value/$priority_total)*100):0; ?>%</strong></div><span class="hck-dash-track"><i style="width:<?php echo (int)round(($value/$priority_max)*100); ?>%"></i></span></div>
    <?php endforeach; ?>
   </div></div>
  </article>
  <article class="hck-dash-card">
   <header class="hck-dash-card-head"><div><h2>Top active categories</h2><p>Current workload grouped by saved ticket category.</p></div></header>
   <div class="hck-dash-card-body"><div class="hck-dash-category-list">
    <?php if($category_rows): foreach($category_rows as $row): $value=max(0,(int)$row['total']); ?>
     <div class="hck-dash-category-row"><div><span><?php echo esc_html(ucwords(str_replace(array('_','-'), ' ', (string)$row['category']))); ?></span><strong><?php echo number_format_i18n($value); ?></strong></div><span class="hck-dash-track"><i style="width:<?php echo (int)round(($value/$category_max)*100); ?>%"></i></span></div>
    <?php endforeach; else: ?><div class="hck-admin-empty">No active categories yet.</div><?php endif; ?>
   </div></div>
  </article>
 </section>

 <section class="hck-dash-card">
  <header class="hck-dash-card-head"><div><h2>Service health & quick signals</h2><p>Operational indicators for the HCK ticket queue.</p></div><span class="hck-dash-eyebrow">LIVE COUNTS</span></header>
  <div class="hck-dash-card-body">
   <div class="hck-dash-health">
    <div><small>Open + in progress</small><strong><?php echo number_format_i18n($active_total); ?></strong></div>
    <div><small>Awaiting customer</small><strong><?php echo number_format_i18n($awaiting_reply); ?></strong></div>
    <div><small>Resolved / closed</small><strong><?php echo number_format_i18n((int)$stats['resolved']+(int)$stats['closed']); ?></strong></div>
    <div><small>Average customer rating</small><strong><?php echo $avg_rating!==null?esc_html(number_format_i18n((float)$avg_rating,1)).' / 5':'—'; ?></strong></div>
   </div>
   <?php if($sla_breached>0): ?>
    <div class="hck-dash-alert"><i class="fas fa-triangle-exclamation"></i><span><strong><?php echo number_format_i18n($sla_breached); ?> SLA record(s) need attention.</strong> Review first-response and resolution deadlines in SLA Management.</span></div>
   <?php elseif($oldest_unassigned): ?>
    <div class="hck-dash-alert"><i class="fas fa-inbox"></i><span><strong>Unassigned work is waiting.</strong> Oldest visible unassigned ticket: <?php echo esc_html($oldest_unassigned->ticket_number ?: 'Ticket'); ?> · <?php echo esc_html(hck_time_ago($oldest_unassigned->created_at)); ?>.</span></div>
   <?php else: ?>
    <div class="hck-dash-alert is-clear"><i class="fas fa-circle-check"></i><span>No overdue SLA record is currently detected in the HCK actionable queue.</span></div>
   <?php endif; ?>
  </div>
 </section>

 <section class="hck-dashboard-workspaces">
  <div class="hck-dashboard-workspaces-head"><span>WORKSPACES</span><h2>HCK ticket administration</h2><p>Open dedicated HCK ticket, customer, team and policy management. These pages remain separate from HelpCenter live conversations.</p></div>
  <div class="hck-dashboard-workspaces-grid">
   <a href="<?php echo esc_url(hck_admin_url('tickets/')); ?>"><i class="fas fa-ticket-alt"></i><strong>Ticket Management</strong><span>Advanced search, filters, routing and bulk actions</span><b>Open workspace →</b></a>
   <a href="<?php echo esc_url(hck_admin_url('section/customers/')); ?>"><i class="fas fa-users"></i><strong>Customers</strong><span>Customer records and ticket history</span><b>Open workspace →</b></a>
   <a href="<?php echo esc_url(hck_admin_url('section/agents-team/')); ?>"><i class="fas fa-users-gear"></i><strong>Agents & Team</strong><span>Team workload and response performance</span><b>Open workspace →</b></a>
   <a href="<?php echo esc_url(hck_admin_url('sla/')); ?>"><i class="fas fa-stopwatch"></i><strong>SLA Management</strong><span>Response and resolution targets</span><b>Open workspace →</b></a>
   <a href="<?php echo esc_url(hck_admin_url('settings/')); ?>"><i class="fas fa-sliders"></i><strong>Settings</strong><span>Ticket identity, categories and automation</span><b>Open workspace →</b></a>
  </div>
 </section>

 <section class="hck-dash-content-grid">
  <?php if($urgent): ?>
  <div class="hck-admin-card hck-admin-card-urgent">
   <div class="hck-admin-card-head"><h2><i class="fas fa-exclamation-triangle"></i> Urgent tickets</h2></div>
   <div class="hck-admin-card-body"><table class="hck-admin-table"><thead><tr><th>Ticket</th><th>Subject</th><th>Customer</th><th></th></tr></thead><tbody>
    <?php foreach($urgent as $ticket): ?>
     <tr><td class="hck-mono"><?php echo esc_html(hck_get_ticket_number($ticket)); ?></td><td title="<?php echo esc_attr($ticket->subject); ?>"><?php echo esc_html(hck_ticket_subject_short($ticket->subject,50)); ?></td><td><?php echo esc_html(!empty($ticket->customer_name)?$ticket->customer_name:hck_get_user_name(hck_get_ticket_user_id($ticket))); ?></td><td><a href="<?php echo esc_url(hck_admin_url('view/'.(int)$ticket->id.'/')); ?>" class="hck-admin-btn hck-admin-btn-primary hck-admin-btn-xs">View</a></td></tr>
    <?php endforeach; ?>
   </tbody></table></div>
  </div>
  <?php endif; ?>

  <?php
  $reopen_table = $wpdb->prefix . 'hck_ticket_reopen_requests';
  $reopen_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($reopen_table))) === $reopen_table;
  $pending_reopens = $reopen_exists ? $wpdb->get_results("SELECT r.id request_id,r.created_at request_created,t.id ticket_id,t.ticket_number,t.subject,t.agent_id FROM {$reopen_table} r INNER JOIN {$t} t ON t.id=r.ticket_id WHERE r.status='pending' AND (t.merged_into IS NULL OR t.merged_into=0) ORDER BY r.created_at ASC LIMIT 8") : array();
  if ($pending_reopens): ?>
  <div class="hck-admin-card"><div class="hck-admin-card-head"><h2><i class="fas fa-rotate-left"></i> Pending reopen requests</h2></div><div class="hck-admin-card-body"><table class="hck-admin-table"><thead><tr><th>Ticket</th><th>Request</th><th>Agent</th><th>Submitted</th><th></th></tr></thead><tbody>
   <?php foreach($pending_reopens as $rr): $rr_agent=$rr->agent_id?get_userdata((int)$rr->agent_id):false; ?>
    <tr><td><?php echo esc_html($rr->ticket_number?:'#'.$rr->ticket_id); ?></td><td><?php echo esc_html(wp_trim_words($rr->subject,9,'…')); ?></td><td><?php echo esc_html($rr_agent?$rr_agent->display_name:'Unassigned'); ?></td><td><?php echo esc_html(hck_time_ago($rr->request_created)); ?></td><td><a class="hck-admin-btn hck-admin-btn-primary hck-admin-btn-xs" href="<?php echo esc_url(hck_admin_url('view/'.(int)$rr->ticket_id.'/')); ?>">Review</a></td></tr>
   <?php endforeach; ?>
  </tbody></table></div></div>
  <?php endif; ?>
 </section>

 <section class="hck-admin-card">
  <div class="hck-admin-card-head"><h2><i class="fas fa-clock"></i> Recent HCK activity</h2><a href="<?php echo esc_url(hck_admin_url('tickets/')); ?>" class="hck-admin-btn hck-admin-btn-outline hck-admin-btn-sm">All tickets <i class="fas fa-arrow-right"></i></a></div>
  <div class="hck-admin-card-body">
   <?php if($recent): ?><div class="hck-admin-table-wrap"><table class="hck-admin-table"><thead><tr><th>Ticket</th><th>Subject</th><th>Customer</th><th>Status</th><th>Priority</th><th>Updated</th><th></th></tr></thead><tbody>
    <?php foreach($recent as $ticket): ?>
     <tr><td class="hck-mono"><?php echo esc_html(hck_get_ticket_number($ticket)); ?></td><td title="<?php echo esc_attr($ticket->subject); ?>"><?php echo esc_html(hck_ticket_subject_short($ticket->subject,50)); ?></td><td><?php echo esc_html(!empty($ticket->customer_name)?$ticket->customer_name:hck_get_user_name(hck_get_ticket_user_id($ticket))); ?></td><td><span class="hck-badge hck-badge-<?php echo esc_attr($ticket->status); ?>"><?php echo esc_html(hck_get_status_label($ticket->status)); ?></span></td><td style="color:<?php echo esc_attr(hck_get_priority_color($ticket->priority)); ?>;font-weight:650"><?php echo esc_html(hck_get_priority_label($ticket->priority)); ?></td><td class="hck-muted"><?php echo esc_html(hck_time_ago($ticket->updated_at)); ?></td><td><a href="<?php echo esc_url(hck_admin_url('view/'.(int)$ticket->id.'/')); ?>" class="hck-admin-btn hck-admin-btn-outline hck-admin-btn-xs">View</a></td></tr>
    <?php endforeach; ?>
   </tbody></table></div><?php else: ?><div class="hck-admin-empty">No HCK tickets yet.</div><?php endif; ?>
  </div>
 </section>
</div>
