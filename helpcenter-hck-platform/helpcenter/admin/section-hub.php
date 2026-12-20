<?php
/** Help Center admin workspace directory. Existing routes and templates remain the source of truth. */
if (!defined('ABSPATH')) exit;
$hub = sanitize_key(get_query_var('hc_hub'));
$base = home_url('/helpcenter/admin/');
$u = function($path='') use ($base) { return $base . ltrim($path, '/'); };
$hubs = array(
 'knowledge-base'=>array('title'=>'Knowledge Base','eyebrow'=>'CONTENT WORKSPACE','description'=>'Create, organise and maintain the content customers use to solve issues. Each tool has a dedicated workspace.','cards'=>array(
  array('title'=>'Articles','desc'=>'Create, edit, publish and manage the complete article library.','icon'=>'fa-file-lines','meta'=>'CONTENT LIBRARY','url'=>$u('articles/'),'links'=>array(array('label'=>'All articles','url'=>$u('articles/')),array('label'=>'New article','url'=>$u('articles/new/')))),
  array('title'=>'Categories','desc'=>'Organise articles into a clear, customer-friendly knowledge structure.','icon'=>'fa-folder-tree','meta'=>'CONTENT STRUCTURE','url'=>$u('categories/'),'links'=>array(array('label'=>'All categories','url'=>$u('categories/')),array('label'=>'New category','url'=>$u('categories/new/')))),
  array('title'=>'FAQs','desc'=>'Maintain short answers to common customer questions.','icon'=>'fa-circle-question','meta'=>'QUICK ANSWERS','url'=>$u('faqs/'),'links'=>array(array('label'=>'All FAQs','url'=>$u('faqs/')),array('label'=>'New FAQ','url'=>$u('faqs/new/')))),
  array('title'=>'Popular Articles','desc'=>'Curate and order the articles highlighted as popular for customers.','icon'=>'fa-ranking-star','meta'=>'DISCOVERY','url'=>$u('popular/'),'links'=>array(array('label'=>'Manage popular articles','url'=>$u('popular/')))),
 ),'actions'=>array(array('label'=>'New article','url'=>$u('articles/new/')),array('label'=>'New category','url'=>$u('categories/new/')),array('label'=>'New FAQ','url'=>$u('faqs/new/')))),
 'analytics-quality'=>array('title'=>'Analytics & Quality','eyebrow'=>'MEASURE AND IMPROVE','description'=>'Understand what customers search for and monitor the quality, discoverability and health of the Help Center.','cards'=>array(
  array('title'=>'Search Insights','desc'=>'Review popular searches, failed searches and content gaps.','icon'=>'fa-magnifying-glass-chart','meta'=>'SEARCH ANALYTICS','url'=>$u('search-log/'),'links'=>array(array('label'=>'Open search log','url'=>$u('search-log/')))),
  array('title'=>'SEO Audit','desc'=>'Review search visibility, metadata and technical SEO checks.','icon'=>'fa-chart-line','meta'=>'DISCOVERABILITY','url'=>$u('seo-audit/'),'links'=>array(array('label'=>'Open SEO audit','url'=>$u('seo-audit/')))),
  array('title'=>'Performance & Security','desc'=>'Review performance and security checks for the Help Center.','icon'=>'fa-shield-halved','meta'=>'SITE HEALTH','url'=>$u('performance-audit/'),'links'=>array(array('label'=>'Open site health','url'=>$u('performance-audit/')))),
 ),'actions'=>array(array('label'=>'Open search insights','url'=>$u('search-log/')))),
 'settings'=>array('title'=>'Settings','eyebrow'=>'CONFIGURATION','description'=>'Choose a focused configuration area. Each configuration area opens its own focused page and saves independently.','cards'=>array(
  array('title'=>'General & Homepage','desc'=>'Site identity, hero search text, homepage limits and content display counts.','icon'=>'fa-house','meta'=>'SITE CONFIGURATION','url'=>$u('settings/general/'),'links'=>array(array('label'=>'Open general settings','url'=>$u('settings/general/')))),
  array('title'=>'Appearance','desc'=>'Manage the Help Center colour palette and visual theme.','icon'=>'fa-palette','meta'=>'BRANDING','url'=>$u('settings/appearance/'),'links'=>array(array('label'=>'Configure appearance','url'=>$u('settings/appearance/')))),
  array('title'=>'Article Experience','desc'=>'Control search, breadcrumbs, article actions, helpful votes and reading features.','icon'=>'fa-book-open','meta'=>'CONTENT EXPERIENCE','url'=>$u('settings/experience/'),'links'=>array(array('label'=>'Configure article experience','url'=>$u('settings/experience/')))),
  array('title'=>'FAQs','desc'=>'Set FAQ placement and the number of answers shown on article pages.','icon'=>'fa-circle-question','meta'=>'QUICK ANSWERS','url'=>$u('settings/faq/'),'links'=>array(array('label'=>'Configure FAQs','url'=>$u('settings/faq/')))),
  array('title'=>'SEO & Discovery','desc'=>'Manage structured data, organization details and search visibility settings.','icon'=>'fa-magnifying-glass-chart','meta'=>'DISCOVERABILITY','url'=>$u('settings/seo/'),'links'=>array(array('label'=>'Configure SEO','url'=>$u('settings/seo/')))),
  array('title'=>'Contact & Support','desc'=>'Manage public contact details and support destination settings.','icon'=>'fa-headset','meta'=>'CUSTOMER SUPPORT','url'=>$u('settings/contact/'),'links'=>array(array('label'=>'Configure contact','url'=>$u('settings/contact/')))),
  array('title'=>'Search Analytics','desc'=>'Review search tracking and retention configuration.','icon'=>'fa-chart-line','meta'=>'INSIGHTS','url'=>$u('settings/search/'),'links'=>array(array('label'=>'Configure analytics','url'=>$u('settings/search/')))),
  array('title'=>'Private Files','desc'=>'Manage private chat attachment retention, scheduled cleanup and manual cleanup.','icon'=>'fa-shield-halved','meta'=>'STORAGE GOVERNANCE','url'=>$u('settings/private-files/'),'links'=>array(array('label'=>'Manage private files','url'=>$u('settings/private-files/')))),
 ),'actions'=>array(array('label'=>'Open general settings','url'=>$u('settings/')))),
);
if (!isset($hubs[$hub])) { echo '<div class="hc-saas-empty">Workspace not found. <a href="'.esc_url($base).'">Return to dashboard</a>.</div>'; return; }
$data=$hubs[$hub];
?>
<div class="hc-saas-hub">
 <div class="hc-saas-breadcrumb"><a href="<?php echo esc_url($base); ?>">Dashboard</a><span>/</span><span><?php echo esc_html($data['title']); ?></span></div>
 <header class="hc-saas-hero"><div><div class="hc-saas-eyebrow"><?php echo esc_html($data['eyebrow']); ?></div><h2><?php echo esc_html($data['title']); ?></h2><p><?php echo esc_html($data['description']); ?></p></div><a class="hc-saas-back" href="<?php echo esc_url($base); ?>"><i class="fas fa-arrow-left"></i> Dashboard</a></header>
 <?php if (!empty($data['actions'])): ?><nav class="hc-saas-actions" aria-label="Quick actions"><span>QUICK ACTIONS</span><?php foreach($data['actions'] as $action): ?><a href="<?php echo esc_url($action['url']); ?>"><?php echo esc_html($action['label']); ?><b aria-hidden="true">↗</b></a><?php endforeach; ?></nav><?php endif; ?>
 <div class="hc-saas-grid"><?php foreach($data['cards'] as $card): ?><article class="hc-saas-card"><a class="hc-saas-card-main" href="<?php echo esc_url($card['url']); ?>"><span class="hc-saas-icon"><i class="fas <?php echo esc_attr($card['icon']); ?>" aria-hidden="true"></i></span><span class="hc-saas-card-meta"><?php echo esc_html($card['meta']); ?></span><strong><?php echo esc_html($card['title']); ?></strong><span class="hc-saas-card-desc"><?php echo esc_html($card['desc']); ?></span><span class="hc-saas-card-link">Open workspace <b aria-hidden="true">→</b></span></a><?php if (!empty($card['links'])): ?><nav class="hc-saas-card-links" aria-label="<?php echo esc_attr($card['title']); ?> links"><?php foreach($card['links'] as $link): ?><a href="<?php echo esc_url($link['url']); ?>"><?php echo esc_html($link['label']); ?><span aria-hidden="true">→</span></a><?php endforeach; ?></nav><?php endif; ?></article><?php endforeach; ?></div>
</div>
