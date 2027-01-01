<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options') && !(function_exists('hck_is_supervisor_user') && hck_is_supervisor_user())) {
    wp_die('Documentation access requires administrator or supervisor permissions.', 'Access denied', array('response'=>403));
}
$topics = HC_Documentation::topics();
$groups = array();
foreach ($topics as $topic) $groups[$topic['group']][] = $topic;
$selected = HC_Documentation::topic(isset($_GET['topic']) ? sanitize_text_field(wp_unslash($_GET['topic'])) : '');
?>
<style>
.hc-doc-page{color:#25324a}.hc-doc-hero{padding:26px;border:1px solid #e5e9f2;border-radius:18px;background:linear-gradient(120deg,#f5f6ff,#fff 62%);margin-bottom:18px}.hc-doc-hero h2{margin:0 0 8px;font-size:24px}.hc-doc-hero p{max-width:780px;color:#69758a;line-height:1.65;margin:0}.hc-doc-search{display:flex;gap:10px;margin-top:18px;max-width:760px}.hc-doc-search input{flex:1;min-width:0;padding:12px 14px;border:1px solid #dce2ed;border-radius:10px;font:inherit}.hc-doc-layout{display:grid;grid-template-columns:230px minmax(0,1fr);gap:18px}.hc-doc-nav,.hc-doc-article,.hc-doc-card{background:#fff;border:1px solid #e5e9f0;border-radius:13px}.hc-doc-nav{padding:14px;align-self:start;position:sticky;top:16px;max-height:75vh;overflow:auto}.hc-doc-nav strong{display:block;margin:8px 0;color:#7b8799;font-size:10px;letter-spacing:.09em;text-transform:uppercase}.hc-doc-nav a{display:block;padding:7px 8px;border-radius:7px;color:#48566c;text-decoration:none;font-size:12px}.hc-doc-nav a:hover{background:#f2f3ff;color:#5146bd}.hc-doc-content{min-width:0}.hc-doc-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.hc-doc-card{padding:15px;display:block;color:inherit;text-decoration:none;transition:border-color .15s,transform .15s}.hc-doc-card:hover{border-color:#aaa5e5;transform:translateY(-1px)}.hc-doc-card h3{font-size:14px;margin:0 0 6px}.hc-doc-card p{font-size:11px;line-height:1.55;color:#748095;margin:0}.hc-doc-article{padding:22px}.hc-doc-article h2{font-size:21px;margin:0 0 8px}.hc-doc-article h3{font-size:14px;margin:20px 0 8px}.hc-doc-article p,.hc-doc-article li{font-size:13px;line-height:1.7;color:#526076}.hc-doc-article .hc-doc-back{display:inline-block;margin-bottom:15px;color:#5146bd;text-decoration:none;font-size:12px}.hc-doc-help{display:inline-flex;align-items:center;justify-content:center;width:19px;height:19px;margin-left:5px;border-radius:50%;color:#6475b9;text-decoration:none;vertical-align:middle}.hc-doc-help:hover{color:#3e35a3;background:#efefff}.hc-doc-empty{display:none;padding:18px;color:#778397}.hc-doc-api{margin-top:24px}.hc-doc-api-group,.hc-doc-api-class{margin:8px 0;padding:10px 12px;border:1px solid #e7ebf2;border-radius:9px;background:#fff}.hc-doc-api summary{cursor:pointer;color:#33415a;font-size:12px;font-weight:700}.hc-doc-api summary small,.hc-doc-api li span{display:block;color:#8a95a7;font-size:10px;font-weight:400;margin-top:4px}.hc-doc-api ul{padding-left:20px}.hc-doc-api li{margin:9px 0}.hc-doc-api li p{margin:3px 0}.hc-doc-api-intro{font-size:11px;color:#778397;line-height:1.6}.hc-doc-note{margin-top:16px;padding:12px 14px;border-left:3px solid #d4a34c;background:#fffaf0;color:#6b5b3d;font-size:12px;line-height:1.6}
@media(max-width:800px){.hc-doc-layout{grid-template-columns:1fr}.hc-doc-nav{position:static;max-height:none;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px}.hc-doc-nav strong{grid-column:1/-1}.hc-doc-grid{grid-template-columns:1fr}.hc-doc-hero{padding:19px}.hc-doc-hero h2{font-size:20px}}
</style>
<div class="hc-doc-page">
<section class="hc-doc-hero">
<h2>Platform documentation</h2>
<p>A practical guide to what each area does, how to configure it, when to use it and what to check when something goes wrong. Start with the overview if you are new; use search to find a specific feature or setting.</p>
<div class="hc-doc-search"><input id="hcDocSearch" type="search" placeholder="Search settings, features, workflows…" aria-label="Search documentation"></div>
</section>
<div class="hc-doc-layout">
<nav class="hc-doc-nav" aria-label="Documentation topics">
<?php foreach ($groups as $group=>$items): ?><strong><?php echo esc_html($group); ?></strong><?php foreach ($items as $item): ?><a href="#hc-doc-<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['title']); ?></a><?php endforeach; endforeach; ?>
</nav>
<main class="hc-doc-content">
<?php if ($selected): ?>
<article class="hc-doc-article">
<a class="hc-doc-back" href="<?php echo esc_url(HC_Documentation::url()); ?>">← All documentation</a>
<h2><?php echo esc_html($selected['title']); ?></h2><p><?php echo esc_html($selected['summary']); ?></p>
<h3>What this does</h3><p><?php echo esc_html($selected['purpose']); ?></p>
<h3>How to set it up / use it</h3><ol><?php foreach ($selected['setup'] as $step): ?><li><?php echo esc_html($step); ?></li><?php endforeach; ?></ol>
<?php if (!empty($selected['caution'])): ?><div class="hc-doc-note"><strong>Important:</strong> <?php echo esc_html($selected['caution']); ?></div><?php endif; ?>
</article>
<?php else: ?>
<?php foreach ($groups as $group=>$items): ?><section class="hc-doc-section"><h3><?php echo esc_html($group); ?></h3><div class="hc-doc-grid"><?php foreach ($items as $item): ?><a class="hc-doc-card" id="hc-doc-<?php echo esc_attr($item['id']); ?>" href="<?php echo esc_url(add_query_arg('topic',$item['id'],HC_Documentation::url())); ?>" data-search="<?php echo esc_attr(strtolower($item['title'].' '.$item['summary'].' '.$group)); ?>"><h3><?php echo esc_html($item['title']); ?></h3><p><?php echo esc_html($item['summary']); ?></p></a><?php endforeach; ?></div></section><?php endforeach; ?>
<div class="hc-doc-empty" id="hcDocEmpty">No matching documentation topics found.</div>

<section class="hc-doc-section hc-doc-api">
<h3>Live technical reference</h3>
<p class="hc-doc-api-intro">This inventory is generated from the PHP classes and functions loaded by the installed plugin. It includes visibility, source file and line number where available. A name-only entry means the code still needs a fuller behavioural explanation.</p>
<?php $api = HC_Documentation::api_inventory(); ?>
<details class="hc-doc-api-group"><summary>PHP classes and methods (<?php echo (int) count($api['classes']); ?> classes)</summary>
<?php foreach ($api['classes'] as $class): ?><details class="hc-doc-api-class"><summary><code><?php echo esc_html($class['name']); ?></code> <small><?php echo esc_html($class['file']); ?></small></summary>
<?php if (empty($class['methods'])): ?><p>No methods found.</p><?php else: ?><ul><?php foreach ($class['methods'] as $method): ?><li><code><?php echo esc_html($method['name']); ?>()</code> <span><?php echo esc_html($method['visibility']); ?><?php echo $method['static'] ? ', static' : ''; ?> · line <?php echo (int) $method['line']; ?></span><p><?php echo esc_html($method['summary']); ?></p></li><?php endforeach; ?></ul><?php endif; ?>
</details><?php endforeach; ?>
</details>
<details class="hc-doc-api-group"><summary>Global plugin functions (<?php echo (int) count($api['functions']); ?> functions)</summary>
<ul><?php foreach ($api['functions'] as $function): ?><li><code><?php echo esc_html($function['name']); ?>()</code> <span><?php echo esc_html($function['file']); ?> · line <?php echo (int) $function['line']; ?></span><p><?php echo esc_html($function['summary']); ?></p><small>Parameters: <?php echo esc_html(implode(', ', $function['parameters'])); ?></small></li><?php endforeach; ?></ul>
</details>
</section>

<?php endif; ?>
</main>
</div>
</div>
<script>
(function(){var input=document.getElementById('hcDocSearch');if(!input)return;input.addEventListener('input',function(){var q=this.value.toLowerCase().trim(),cards=document.querySelectorAll('.hc-doc-card'),visible=0;cards.forEach(function(card){var show=!q||(card.getAttribute('data-search')||'').indexOf(q)!==-1;card.hidden=!show;if(show)visible++;});var empty=document.getElementById('hcDocEmpty');if(empty)empty.style.display=visible?'none':'block';document.querySelectorAll('.hc-doc-section').forEach(function(section){section.hidden=!section.querySelector('.hc-doc-card:not([hidden])');});});})();
</script>
