<?php
/** HCK admin workspace directory. Existing ticket, customer, team, SLA and CSAT routes are preserved. */
if (!defined('ABSPATH')) exit;
$hub = sanitize_key(get_query_var('hck_hub'));
$base = home_url('/ticket/admin/');
$u = function($path='') use ($base) { return $base . ltrim($path, '/'); };
if (in_array($hub, array('sla','settings'), true) && !current_user_can('manage_options')) { wp_safe_redirect($base); exit; }
$hubs=array(
 'tickets'=>array('title'=>'Ticket Management','eyebrow'=>'SUPPORT OPERATIONS','description'=>'Work the ticket queue, create requests and manage ticket ownership from one workspace.','cards'=>array(
  array('title'=>'Ticket Queue','desc'=>'Search, filter, review, update and respond to customer tickets.','icon'=>'fa-ticket','meta'=>'ALL TICKETS','url'=>$u('tickets/'),'links'=>array(array('label'=>'Open ticket queue','url'=>$u('tickets/')))),
  array('title'=>'Create Ticket','desc'=>'Create a ticket for a customer request received outside the usual ticket flow.','icon'=>'fa-plus-circle','meta'=>'NEW REQUEST','url'=>home_url('/ticket/create/'),'links'=>array(array('label'=>'Create a ticket','url'=>home_url('/ticket/create/')))),
  array('title'=>'Assignments & Routing','desc'=>'Review ticket ownership and move to the queue to reassign work.','icon'=>'fa-diagram-project','meta'=>'WORK DISTRIBUTION','url'=>$u('tickets/'),'links'=>array(array('label'=>'Manage assignments','url'=>$u('tickets/')))),
 ),'actions'=>array(array('label'=>'Open ticket queue','url'=>$u('tickets/')),array('label'=>'Create ticket','url'=>home_url('/ticket/create/')))),
 'customers'=>array('title'=>'Customers','eyebrow'=>'CUSTOMER RELATIONSHIPS','description'=>'Find customer records and understand their ticket history and support context.','cards'=>array(
  array('title'=>'Customer Directory','desc'=>'Search customers, open customer profiles and review their ticket history.','icon'=>'fa-users','meta'=>'CUSTOMER RECORDS','url'=>$u('customers/'),'links'=>array(array('label'=>'Browse customers','url'=>$u('customers/')))),
 ),'actions'=>array(array('label'=>'Browse customers','url'=>$u('customers/')))),

);
if (!isset($hubs[$hub])) { echo '<div class="hck-saas-empty">Workspace not found. <a href="'.esc_url($base).'">Return to dashboard</a>.</div>'; return; }
$data=$hubs[$hub];
?>
<div class="hck-saas-hub">
 <div class="hck-saas-breadcrumb"><a href="<?php echo esc_url($base); ?>">Dashboard</a><span>/</span><span><?php echo esc_html($data['title']); ?></span></div>
 <header class="hck-saas-hero"><div><div class="hck-saas-eyebrow"><?php echo esc_html($data['eyebrow']); ?></div><h2><?php echo esc_html($data['title']); ?></h2><p><?php echo esc_html($data['description']); ?></p></div><a class="hck-saas-back" href="<?php echo esc_url($base); ?>"><i class="fas fa-arrow-left"></i> Dashboard</a></header>
 <?php if(!empty($data['actions'])): ?><nav class="hck-saas-actions" aria-label="Quick actions"><span>QUICK ACTIONS</span><?php foreach($data['actions'] as $action): ?><a href="<?php echo esc_url($action['url']); ?>"><?php echo esc_html($action['label']); ?><b aria-hidden="true">↗</b></a><?php endforeach; ?></nav><?php endif; ?>
 <div class="hck-saas-grid"><?php foreach($data['cards'] as $card): ?><article class="hck-saas-card"><a class="hck-saas-card-main" href="<?php echo esc_url($card['url']); ?>"><span class="hck-saas-icon"><i class="fas <?php echo esc_attr($card['icon']); ?>" aria-hidden="true"></i></span><span class="hck-saas-card-meta"><?php echo esc_html($card['meta']); ?></span><strong><?php echo esc_html($card['title']); ?></strong><span class="hck-saas-card-desc"><?php echo esc_html($card['desc']); ?></span><span class="hck-saas-card-link">Open workspace <b aria-hidden="true">→</b></span></a><?php if (!empty($card['links'])): ?><nav class="hck-saas-card-links" aria-label="<?php echo esc_attr($card['title']); ?> links"><?php foreach($card['links'] as $link): ?><a href="<?php echo esc_url($link['url']); ?>"><?php echo esc_html($link['label']); ?><span aria-hidden="true">→</span></a><?php endforeach; ?></nav><?php endif; ?></article><?php endforeach; ?></div>
</div>
