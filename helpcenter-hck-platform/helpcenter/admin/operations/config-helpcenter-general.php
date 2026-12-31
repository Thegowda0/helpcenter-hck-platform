<?php
if (!defined('ABSPATH')) exit;
$s = HC_Core::get_all_settings();
$hc_handoff_timeout_minutes = max(1, min(60, absint($s['hc_ai_support_handoff_timeout_minutes'] ?? '5') ?: 5));
$hc_handoff_timeout_label = $hc_handoff_timeout_minutes . ' minute' . ($hc_handoff_timeout_minutes === 1 ? '' : 's');
$can_edit_support_settings = current_user_can('manage_options');
?>
<div class="hcops-native-settings"><div class="hcops-native-settings-head"><span class="hcops-eyebrow">HELP CENTER GENERAL</span><h2>HelpCenter support settings</h2><p>Conversation file sharing, queue routing, follow-up, notifications and HelpCenter attachment limits. Agent eligibility is now managed centrally in Support Agents.</p></div>
<nav class="hc-support-settings-nav" aria-label="HelpCenter support settings"><a href="#support-media"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><span>File sharing</span></a><a href="#support-context"><i class="fa-solid fa-comments" aria-hidden="true"></i><span>Conversation context</span></a><a href="#support-followup"><i class="fa-solid fa-clock" aria-hidden="true"></i><span>Follow-up</span></a><a href="#support-notifications"><i class="fa-solid fa-bell" aria-hidden="true"></i><span>Shared alerts</span></a><a href="#support-attachments"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>File limits</span></a></nav>
<form id="hcSettingsForm" class="hc-admin-settings hc-support-settings-form">
<input type="hidden" name="hc_settings_scope" value="support">
<section class="hc-admin-card hc-support-media-master-card" id="support-media"><div class="hc-admin-card-head"><h3><i class="fas fa-paperclip"></i> Conversation file sharing</h3><span class="hc-support-media-state" id="hcSupportMediaState"><?php echo (($s['hc_ai_support_media_enabled']??'1')==='1')?'Enabled':'Disabled'; ?></span></div><div class="hc-admin-card-body"><label class="hc-admin-switch hc-support-media-master-toggle"><input type="checkbox" name="settings[hc_ai_support_media_enabled]" value="1" <?php checked(($s['hc_ai_support_media_enabled']??'1'),'1'); ?> id="hcSupportMediaToggle"> <span><strong>Allow visitors and agents to exchange attachments</strong><small>When enabled, customers and assigned agents can upload and send images, documents and other permitted files in active conversations.</small></span></label><p class="hc-field-guide">This is the master switch for HelpCenter conversation attachments. Save Support Settings after changing it.</p></div></section>

<section class="hc-admin-card" id="support-context"><div class="hc-admin-card-head"><h3><i class="fas fa-comments"></i> Conversation context</h3><span class="hcops-settings-section-badge">HelpCenter specific</span></div><div class="hc-admin-card-body">
<label class="hc-admin-switch hcops-settings-context-toggle"><input type="checkbox" name="settings[hc_ai_support_show_ai_history]" value="1" <?php checked(($s['hc_ai_support_show_ai_history']??'1'),'1'); ?>> Show the complete AI conversation in the assigned support ticket</label>
<p class="hc-field-guide">When enabled, authorized agents can review the visitor’s earlier AI conversation while handling the human-support request. AI summaries and ticket activity remain available in their relevant ticket views. Queue routing, automatic assignment, handoff timing, cooldown and shared capacity are managed centrally in Support Operations → Workload & Assignment.</p>
</div></section>
<section class="hc-admin-card" id="support-followup"><div class="hc-admin-card-head"><h3><i class="fas fa-clock"></i> Follow-up notification & delivery</h3></div><div class="hc-admin-card-body">
<div class="hc-admin-field-row"><div class="hc-admin-field"><label>Customer chat fallback polling (seconds)</label><input type="number" min="1" max="3" name="settings[hc_ai_support_poll_seconds]" value="<?php echo esc_attr($s['hc_ai_support_poll_seconds']??'2'); ?>"><small>Used only as a fallback while Ably real-time delivery is disconnected.</small></div><div class="hc-admin-field"><label>Follow-up notification recipients</label><input type="text" name="settings[hc_ai_escalation_recipients]" value="<?php echo esc_attr($s['hc_ai_escalation_recipients']??get_option('admin_email')); ?>"><small>Recipients notified when a HelpCenter request is converted into an HCK follow-up ticket.</small></div></div>
<label class="hc-admin-switch"><input type="checkbox" name="settings[hc_ai_escalation_offline_email]" value="1" <?php checked(($s['hc_ai_escalation_offline_email']??'1'),'1'); ?>> Notify the support team when no agent joins within <?php echo esc_html($hc_handoff_timeout_label); ?></label>
</div></section>
<section class="hc-admin-card" id="support-notifications"><div class="hc-admin-card-head"><h3><i class="fas fa-bell"></i> Shared agent notifications & sounds</h3></div><div class="hc-admin-card-body"><p class="hc-muted">This is the single notification policy shared by HelpCenter and HCK agent workspaces. Administrators choose the default sound; each agent can still mute alerts and adjust their own volume. Browser permission remains controlled by each device.</p><div class="hc-admin-field-row hc-support-notification-grid"><div class="hc-admin-field hc-support-notification-toggle"><label><input type="checkbox" name="settings[hc_ai_support_notifications_enabled]" value="1" <?php checked(($s['hc_ai_support_notifications_enabled']??'1'),'1'); ?>> Enable message sound alerts</label><small>Play the administrator-selected sound for new human-support messages.</small></div><div class="hc-admin-field hc-support-notification-toggle"><label><input type="checkbox" name="settings[hc_ai_support_browser_notifications]" value="1" <?php checked(($s['hc_ai_support_browser_notifications']??'1'),'1'); ?>> Enable browser desktop notifications</label><small>Allow the customer and agent interfaces to request browser notification permission and show desktop alerts.</small></div><div class="hc-admin-field"><label>Global notification sound</label><select name="settings[hc_ai_support_alert_sound]"><option value="urgent" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'urgent'); ?>>Urgent · strong multi-tone</option><option value="bell" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'bell'); ?>>Bright bell</option><option value="classic" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'classic'); ?>>Classic ring</option><option value="digital" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'digital'); ?>>Digital ping</option><option value="chime" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'chime'); ?>>Chime</option><option value="soft" <?php selected(($s['hc_ai_support_alert_sound']??'urgent'),'soft'); ?>>Soft tone</option></select><small>One sound is selected for everyone.</small><button type="button" class="hc-admin-btn hc-admin-btn-secondary" id="hcAdminPreviewNotificationSound" style="margin-top:8px"><i class="fas fa-volume-high"></i> Preview selected sound</button></div><div class="hc-admin-field"><label>Global sound volume</label><input type="range" name="settings[hc_ai_support_alert_volume]" min="0.2" max="1" step="0.05" value="<?php echo esc_attr(max(0.2,min(1,(float)($s['hc_ai_support_alert_volume']??'0.9')))); ?>"><small>Controls the sound volume in supported browsers.</small></div></div><p class="hc-support-independent-note"><i class="fas fa-circle-info" aria-hidden="true"></i><span><strong>These controls are independent.</strong> Sound alerts and browser desktop notifications can be enabled or disabled separately. Changing one will not switch the other off.</span></p><p class="hc-field-guide">Browsers require a one-time user click to grant notification permission and unlock audio. A site administrator cannot override a visitor’s browser-level Block setting.</p></div></section>
<section class="hc-admin-card" id="support-attachments"><div class="hc-admin-card-head"><h3><i class="fas fa-paperclip"></i> Attachment limits</h3></div><div class="hc-admin-card-body">

<div class="hc-admin-field-row hcops-settings-single-field"><div class="hc-admin-field"><label>Maximum files per message</label><input type="number" min="1" max="3" name="settings[hc_ai_support_max_files_per_message]" value="<?php echo esc_attr(max(1,min(3,absint($s['hc_ai_support_max_files_per_message']??3)))); ?>"><small>Visitors and agents can attach up to this many files to one HelpCenter message.</small></div></div>
<div class="hc-admin-field-row hc-support-size-fields"><div class="hc-admin-field"><label>Images · MB</label><input type="number" min="1" max="100" name="settings[hc_ai_support_image_max_mb]" value="<?php echo esc_attr($s['hc_ai_support_image_max_mb']??'5'); ?>"></div><div class="hc-admin-field"><label>Videos · MB</label><input type="number" min="1" max="100" name="settings[hc_ai_support_video_max_mb]" value="<?php echo esc_attr($s['hc_ai_support_video_max_mb']??'20'); ?>"></div><div class="hc-admin-field"><label>Text / CSV · MB</label><input type="number" min="1" max="100" name="settings[hc_ai_support_text_max_mb]" value="<?php echo esc_attr($s['hc_ai_support_text_max_mb']??'2'); ?>"></div><div class="hc-admin-field"><label>PDF / documents · MB</label><input type="number" min="1" max="100" name="settings[hc_ai_support_file_max_mb]" value="<?php echo esc_attr($s['hc_ai_support_file_max_mb']??'10'); ?>"></div><div class="hc-admin-field"><label>ZIP files · MB</label><input type="number" min="1" max="100" name="settings[hc_ai_support_zip_max_mb]" value="<?php echo esc_attr($s['hc_ai_support_zip_max_mb']??'20'); ?>"></div></div>
</div></section>
<div class="hc-support-save-dock"><span>Support settings apply to new assignments and future uploads.</span><button type="submit" class="hc-admin-btn hc-admin-btn-primary hc-admin-btn-lg" id="hcSettingsSaveBtn"><i class="fas fa-save"></i> Save Support Settings</button></div>
<script>(function(){var t=document.getElementById('hcSupportMediaToggle'),s=document.getElementById('hcSupportMediaState');if(t&&s)t.addEventListener('change',function(){s.textContent=t.checked?'Enabled · save to apply':'Disabled · save to apply';s.style.background=t.checked?'#e8f8ef':'#fff1ed';s.style.color=t.checked?'#16734d':'#b54735';});})();</script>
</form>
<style>
.hc-support-page-intro{display:flex;align-items:center;justify-content:space-between;gap:18px}.hc-support-page-intro h2{margin:0 0 6px}.hc-support-intro-live{display:inline-flex;align-items:center;gap:8px;padding:9px 12px;border-radius:999px;background:#eaf8f1;color:#167b5a;font-size:12px;font-weight:700;white-space:nowrap}.hc-support-live-dot{width:8px;height:8px;border-radius:50%;background:#20a36f;box-shadow:0 0 0 4px #20a36f22}.hc-support-page-tabs{display:flex;gap:7px;padding:6px;margin-bottom:16px;border:1px solid #e5e8f0;border-radius:13px;background:#f5f6fa}.hc-support-page-tabs button{border:0;border-radius:9px;background:transparent;color:#667085;padding:11px 16px;font-weight:700;cursor:pointer}.hc-support-page-tabs button.is-active{background:#fff;color:#353176;box-shadow:0 3px 10px #20205012}.hc-support-page-panel{display:none}.hc-support-page-panel.is-active{display:block}.hc-support-page-panel #hc-ai-escalations-card{margin:0;max-width:none}.hc-support-page-panel #hc-ai-escalations-card .hc-support-workspace{min-height:calc(100vh - 410px)}.hc-support-settings-form{padding-bottom:95px}.hc-support-agent-settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.hc-support-agent-setting{display:grid;gap:7px;padding:13px;border:1px solid #e6e8f0;border-radius:12px;background:#fff;min-width:0}.hc-support-agent-setting-check{display:flex;align-items:center;gap:9px}.hc-support-agent-setting small{color:#80879a;overflow-wrap:anywhere}.hc-support-agent-capacity-control{display:flex;align-items:center;justify-content:space-between;gap:10px;color:#626a7d;font-size:12px}.hc-support-agent-capacity-control input{width:82px;min-height:34px;border:1px solid #dfe3ec;border-radius:8px;padding:5px 8px}.hc-support-save-dock{position:fixed;right:28px;bottom:22px;z-index:45;display:flex;align-items:center;gap:16px;padding:12px 14px 12px 18px;background:rgba(255,255,255,.97);border:1px solid #e2e6ef;border-radius:14px;box-shadow:0 10px 35px rgba(19,30,60,.14);backdrop-filter:blur(14px)}.hc-support-save-dock span{font-size:11px;color:#737b8e}.hc-support-settings-form .hc-admin-card{margin-bottom:16px}@media(max-width:850px){.hc-support-page-intro{align-items:flex-start;flex-direction:column}.hc-support-agent-settings-grid{grid-template-columns:1fr}.hc-support-save-dock{left:12px;right:12px;bottom:12px;justify-content:space-between}.hc-support-save-dock span{max-width:42%}.hc-support-save-dock button{white-space:nowrap}}@media(max-width:760px){.hc-support-page-panel #hc-ai-escalations-card .hc-support-workspace{min-height:0}}

.hc-support-page-panel #hc-ai-escalations-card .hc-support-stats{grid-template-columns:repeat(7,minmax(0,1fr))}.hc-support-page-panel #hc-ai-escalations-card{min-height:calc(100vh - 215px)}.hc-support-page-panel #hc-ai-escalations-card .hc-support-workspace{min-height:calc(100vh - 425px);grid-template-columns:minmax(245px,285px) minmax(420px,1fr) minmax(240px,280px)}.hc-support-save-dock{left:calc(260px + 28px)}@media(max-width:1250px){.hc-support-page-panel #hc-ai-escalations-card .hc-support-workspace{grid-template-columns:minmax(220px,260px) minmax(0,1fr)}.hc-support-page-panel #hc-ai-escalations-card .hc-support-visitor-pane{grid-column:1/-1;max-height:260px}.hc-support-page-panel #hc-ai-escalations-card .hc-support-stats{grid-template-columns:repeat(4,minmax(0,1fr))}}@media(max-width:850px){.hc-support-save-dock{left:12px}.hc-support-page-panel #hc-ai-escalations-card .hc-support-workspace{grid-template-columns:1fr}.hc-support-page-panel #hc-ai-escalations-card .hc-support-ticket-pane{max-height:260px;border-right:0;border-bottom:1px solid #e8eaf1}.hc-support-page-panel #hc-ai-escalations-card .hc-support-chat-pane{min-height:560px}.hc-support-page-panel #hc-ai-escalations-card .hc-support-visitor-pane{grid-column:auto;max-height:none}.hc-support-page-panel #hc-ai-escalations-card .hc-support-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* Human Support Desk: clear sender identity, private notes, scroll controls and mobile navigation. */
#hc-ai-escalations-card .hc-support-message{position:relative;display:flex;align-items:flex-end;gap:8px;width:fit-content;max-width:88%;background:transparent;border:0;box-shadow:none;padding:0;margin:12px 0}
#hc-ai-escalations-card .hc-support-message.visitor{margin-right:auto;margin-left:0;flex-direction:row}
#hc-ai-escalations-card .hc-support-message.agent{margin-left:auto;margin-right:0;flex-direction:row-reverse}
#hc-ai-escalations-card .hc-support-message .hc-support-message-avatar{display:grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border-radius:50%;overflow:hidden;background:#e8ecf6;color:#38415e;font-size:11px;font-weight:800}
#hc-ai-escalations-card .hc-support-message-avatar img{width:100%;height:100%;object-fit:cover}
#hc-ai-escalations-card .hc-support-message .hc-support-message-content{display:grid;gap:5px;min-width:0;padding:11px 13px;border:1px solid #e7e9f0;border-radius:15px 15px 15px 5px;background:#fff;box-shadow:0 2px 8px #1e244009}
#hc-ai-escalations-card .hc-support-message.visitor .hc-support-message-content{border-color:#d7e8fb;border-radius:15px 15px 5px 15px;background:#eaf5ff}
#hc-ai-escalations-card .hc-support-message.agent .hc-support-message-content{border-color:#d8eee3;border-radius:15px 15px 5px 15px;background:#eaf8f0}
#hc-ai-escalations-card .hc-support-message.internal_note{width:100%;max-width:100%;margin:14px 0;justify-content:center}
#hc-ai-escalations-card .hc-support-message.internal_note .hc-support-message-avatar{display:none}
#hc-ai-escalations-card .hc-support-message.internal_note .hc-support-message-content{width:100%;max-width:100%;border:1px solid #f1d38a;border-radius:12px;background:#fff8e6;box-shadow:none}
#hc-ai-escalations-card .hc-support-message.internal_note .hc-support-message-meta{color:#946200}
#hc-ai-escalations-card .hc-support-message.system{display:block;width:100%;max-width:100%;text-align:center}
#hc-ai-escalations-card .hc-support-message-content .hc-support-message-body{white-space:pre-wrap;overflow-wrap:anywhere;color:#34384a;font-size:12px;line-height:1.65}
#hc-ai-escalations-card .hc-support-message-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:10px;color:#4e5c79}
#hc-ai-escalations-card .hc-support-message-meta time{color:#989eac;font-weight:400;white-space:nowrap}
#hc-ai-escalations-card .hc-support-context{background:#f8faff;border-color:#dce5f3}
#hc-ai-escalations-card .hc-support-context[open] .hc-support-context-body{max-height:none;overflow:visible;padding:8px 12px 12px}
#hc-ai-escalations-card .hc-support-context-message{margin:7px 0;padding:9px 11px;border:1px solid #e3e9f3;border-radius:10px;background:#fff;white-space:pre-wrap;line-height:1.55}
#hc-ai-escalations-card .hc-support-context-message.is-user{margin-right:8%;background:#eaf5ff;border-color:#d7e8fb}
#hc-ai-escalations-card .hc-support-context-message.is-assistant{margin-left:8%;background:#f0edff;border-color:#e0dcff}
#hc-ai-escalations-card .hc-support-ai-overview{margin:12px 0;padding:13px;border:1px solid #dcdaf7;border-radius:13px;background:linear-gradient(145deg,#f8f7ff,#fff)}
#hc-ai-escalations-card .hc-support-ai-overview h4{margin:0 0 8px;color:#403b8b;font-size:12px}
#hc-ai-escalations-card .hc-support-ai-overview p{margin:0;color:#4f5367;font-size:11px;line-height:1.6;white-space:pre-wrap}
#hc-ai-escalations-card .hc-support-ai-overview button{margin-top:9px}
#hc-ai-escalations-card .hc-support-composer-modes{display:flex;gap:6px;grid-column:1/-1}
#hc-ai-escalations-card .hc-support-composer-modes button{min-height:32px;padding:6px 11px;border:1px solid #e2e5ee;border-radius:8px;background:#f7f8fb;color:#60677b;font-size:11px;font-weight:700}
#hc-ai-escalations-card .hc-support-composer-modes button.is-active{border-color:#c9c4f1;background:#efedff;color:#5149a4}
#hc-ai-escalations-card .hc-support-composer-modes button[data-mode="note"].is-active{border-color:#efd28b;background:#fff5dc;color:#916000}
#hc-ai-escalations-card .hc-support-scroll-latest{position:absolute;right:20px;bottom:92px;z-index:4;width:38px;height:38px;border:1px solid #dfe3ed;border-radius:50%;background:#fff;color:#4d4a9d;box-shadow:0 5px 18px #25234a22;cursor:pointer}
#hc-ai-escalations-card .hc-support-scroll-latest[hidden]{display:none}
@media(max-width:760px){#hc-ai-escalations-card .hc-support-message{max-width:96%}#hc-ai-escalations-card .hc-support-message .hc-support-message-avatar{width:27px;height:27px;flex-basis:27px}#hc-ai-escalations-card .hc-support-message .hc-support-message-content{padding:9px 10px}#hc-ai-escalations-card .hc-support-chat-pane{position:relative}#hc-ai-escalations-card .hc-support-transcript{max-height:calc(100vh - 310px);min-height:360px;overscroll-behavior:contain}#hc-ai-escalations-card .hc-support-scroll-latest{position:sticky;float:right;bottom:86px;margin-top:-48px;margin-right:14px}}

#hc-ai-escalations-card .hc-support-agent-avatar img,#hc-ai-escalations-card .hc-support-visitor-avatar img{width:100%;height:100%;object-fit:cover;border-radius:inherit}
#hc-ai-escalations-card .hc-support-agent-avatar{overflow:hidden}
#hc-ai-escalations-card .hc-support-back-inbox{display:none}
@media(max-width:760px){#hc-ai-escalations-card .hc-support-back-inbox{display:inline-flex}#hc-ai-escalations-card .hc-support-chat-header{position:sticky;top:0;z-index:8}#hc-ai-escalations-card .hc-support-transcript{scroll-padding-top:70px}}

#hc-ai-escalations-card .hc-support-priority{display:inline-flex;padding:3px 6px;border-radius:6px;background:#eef0f5;color:#667085;font-size:9px;font-style:normal;font-weight:800}
#hc-ai-escalations-card .hc-support-priority.priority-high{background:#fff0df;color:#a45b12}
#hc-ai-escalations-card .hc-support-priority.priority-urgent{background:#ffe8e8;color:#b42318}
#hc-ai-escalations-card .hc-support-priority.priority-low{background:#edf5ff;color:#31659a}
#hc-ai-escalations-card .hc-support-queue-age{color:#a45b12;font-weight:750}
#hc-ai-escalations-card .hc-support-quick-replies{grid-column:1/-1;width:100%;min-height:34px;padding:6px 9px;border:1px solid #e2e5ee;border-radius:8px;background:#fff;color:#697086;font-size:11px}

#hc-ai-escalations-card .hc-support-agent-avatar img,#hc-ai-escalations-card .hc-support-visitor-avatar img{width:100%;height:100%;object-fit:cover;border-radius:inherit}
#hc-ai-escalations-card .hc-support-agent-avatar{overflow:hidden}
#hc-ai-escalations-card .hc-support-back-inbox{display:none}
@media(max-width:760px){#hc-ai-escalations-card .hc-support-back-inbox{display:inline-flex}#hc-ai-escalations-card .hc-support-chat-header{position:sticky;top:0;z-index:8}#hc-ai-escalations-card .hc-support-transcript{scroll-padding-top:70px}}

#hc-ai-escalations-card .hc-support-context-message{display:flex;align-items:flex-start;gap:9px}
#hc-ai-escalations-card .hc-support-context-avatar{display:grid;place-items:center;flex:0 0 27px;width:27px;height:27px;border-radius:50%;background:#e0edfb;color:#32628e;font-size:10px;font-weight:800}
#hc-ai-escalations-card .hc-support-context-message.is-assistant .hc-support-context-avatar{background:#eceaff;color:#5b53a9}
#hc-ai-escalations-card .hc-support-context-copy{min-width:0;flex:1}
#hc-ai-escalations-card .hc-support-context-copy strong{display:block;margin-bottom:4px;color:#4f5870;font-size:10px}
#hc-ai-escalations-card .hc-support-context-copy p{margin:0;color:#3e4559;font-size:11px;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}

/* v88: make AI-originated replies visually distinct from human agents in the admin ticket transcript */
#hc-ai-escalations-card .hc-support-message.ai .hc-support-message-avatar{background:#eee9ff!important;border:1px solid #ddd3fb!important;color:#6848b4!important}
#hc-ai-escalations-card .hc-support-message.ai .hc-support-message-content{border:1px solid #ded5fb!important;border-left:4px solid #8060c7!important;border-radius:15px 15px 15px 5px!important;background:#f3efff!important;color:#40345e!important}
#hc-ai-escalations-card .hc-support-message.ai .hc-support-message-meta strong{color:#6848b4!important}
#hc-ai-escalations-card .hc-support-message.ai .hc-support-message-avatar i{font-size:13px}
</style>
<script>
(function(){var tabs=document.querySelectorAll('[data-support-page-tab]'),panels=document.querySelectorAll('[data-support-page-panel]');function activate(key,writeHash){var target=document.querySelector('[data-support-page-tab="'+key+'"]');if(!target)return;tabs.forEach(function(t){var on=t===target;t.classList.toggle('is-active',on);t.setAttribute('aria-selected',on?'true':'false');t.setAttribute('tabindex',on?'0':'-1')});panels.forEach(function(p){p.classList.toggle('is-active',p.getAttribute('data-support-page-panel')===key)});try{sessionStorage.setItem('hcSupportAdminTab',key)}catch(e){}if(writeHash&&history.replaceState)history.replaceState(null,'',key==='settings'?'#support-settings':'#support-inbox')}tabs.forEach(function(tab){tab.setAttribute('role','tab');tab.addEventListener('click',function(){activate(tab.getAttribute('data-support-page-tab'),true)})});var initial=location.hash==='#support-settings'?'settings':(location.hash==='#support-inbox'?'inbox':'');if(!initial){try{initial=sessionStorage.getItem('hcSupportAdminTab')||'inbox'}catch(e){initial='inbox'}}activate(initial,false);
var ids=document.getElementById('hcAiSupportAgentIds'),form=document.getElementById('hcSettingsForm');function sync(){if(ids)ids.value=Array.prototype.slice.call(document.querySelectorAll('.hc-support-agent-choice:checked')).map(function(x){return x.value}).join(',')}document.querySelectorAll('.hc-support-agent-choice').forEach(function(el){el.addEventListener('change',sync)});if(form)form.addEventListener('submit',function(event){sync();if(!document.querySelector('.hc-support-agent-choice:checked')){event.preventDefault();var message='Select at least one Human Support agent before saving.';if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,'warning');else if(ids)ids.focus();}});sync();})();
</script>
</div>

<style id="hcops-helpcenter-general-settings-layout">
.hcops-app #hcSettingsForm{width:100%;max-width:100%;min-width:0;padding-bottom:112px}
.hcops-app #hcSettingsForm *{box-sizing:border-box}
.hcops-app #hcSettingsForm .hc-admin-card{width:100%;max-width:100%;min-width:0;margin:0 0 13px;border:1px solid #e5e9f1;border-radius:13px;box-shadow:0 3px 13px rgba(22,34,58,.035)}
.hcops-app #hcSettingsForm .hc-admin-card-head{min-width:0;gap:10px;padding:14px 16px}
.hcops-app #hcSettingsForm .hc-admin-card-body{min-width:0;padding:15px 16px}
.hcops-app #hcSettingsForm .hc-admin-field-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr));gap:12px;min-width:0;margin:0 0 12px}
.hcops-app #hcSettingsForm .hc-admin-field{min-width:0;margin:0}
.hcops-app #hcSettingsForm .hc-admin-field input:not([type=checkbox]):not([type=radio]),.hcops-app #hcSettingsForm .hc-admin-field select,.hcops-app #hcSettingsForm .hc-admin-field textarea{box-sizing:border-box;width:100%;max-width:100%;min-width:0}
.hcops-app #hcSettingsForm .hc-admin-field small,.hcops-app #hcSettingsForm .hc-field-guide,.hcops-app #hcSettingsForm .hc-muted{display:block;max-width:760px;line-height:1.55;overflow-wrap:anywhere}
.hcops-app #hcSettingsForm .hc-support-settings-nav{position:sticky;top:8px;z-index:24;display:flex;flex-wrap:wrap;gap:6px;max-width:100%;margin:0 0 13px;padding:7px;border:1px solid #e4e8f0;border-radius:11px;background:rgba(255,255,255,.96);box-shadow:0 5px 16px rgba(22,34,58,.06);backdrop-filter:blur(12px)}
.hcops-app #hcSettingsForm .hc-support-settings-nav a{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:7px 10px;border:1px solid transparent;border-radius:8px;background:transparent;color:#626f83;font-size:10px;font-weight:700;text-decoration:none;white-space:nowrap}
.hcops-app #hcSettingsForm .hc-support-settings-nav a:hover,.hcops-app #hcSettingsForm .hc-support-settings-nav a:focus-visible{border-color:#d9d6f3;background:#f4f3ff;color:#4e45ae;outline:none}
.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:9px}
.hcops-app #hcSettingsForm .hc-support-agent-setting{min-width:0;padding:11px;border-radius:10px}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check{align-items:flex-start;min-width:0}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check strong,.hcops-app #hcSettingsForm .hc-support-agent-setting small{overflow-wrap:anywhere}
.hcops-app #hcSettingsForm .hc-support-save-dock{left:calc(248px + 24px);right:22px;bottom:14px;max-width:calc(100vw - 294px);padding:10px 12px;border-radius:12px}
.hcops-app #hcSettingsForm .hc-support-save-dock span{min-width:0;line-height:1.45}
.hcops-app #hcSettingsForm .hc-support-save-dock button{min-height:39px;flex:0 0 auto}
@media(max-width:1250px){.hcops-app #hcSettingsForm .hc-support-save-dock{left:calc(220px + 18px);max-width:calc(100vw - 252px)}}
@media(max-width:1050px){.hcops-app #hcSettingsForm .hc-support-save-dock{left:88px;right:16px;max-width:none}}
@media(max-width:850px){.hcops-app #hcSettingsForm{padding-bottom:120px}.hcops-app #hcSettingsForm .hc-support-settings-nav{position:relative;top:auto;overflow-x:auto;flex-wrap:nowrap;justify-content:flex-start}.hcops-app #hcSettingsForm .hc-support-settings-nav a{flex:0 0 auto}.hcops-app #hcSettingsForm .hc-support-save-dock{left:12px;right:12px;bottom:calc(10px + env(safe-area-inset-bottom));max-width:none;display:flex;align-items:center;justify-content:space-between;gap:9px}.hcops-app #hcSettingsForm .hc-support-save-dock span{flex:1 1 auto;font-size:9px}.hcops-app #hcSettingsForm .hc-support-save-dock button{white-space:nowrap;font-size:10px}}
@media(max-width:600px){.hcops-app #hcSettingsForm .hc-admin-card-head{align-items:flex-start;flex-wrap:wrap;padding:12px}.hcops-app #hcSettingsForm .hc-admin-card-body{padding:12px}.hcops-app #hcSettingsForm .hc-support-save-dock{align-items:stretch;flex-direction:column}.hcops-app #hcSettingsForm .hc-support-save-dock span{max-width:none}.hcops-app #hcSettingsForm .hc-support-save-dock button{width:100%;justify-content:center}.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{grid-template-columns:minmax(0,1fr)}}
</style>

<style id="hcops-helpcenter-general-premium">
.hcops-app .hcops-native-settings{display:grid;gap:13px;min-width:0}
.hcops-app .hcops-native-settings-head{padding:18px 20px;border:1px solid #e5e9f1;border-radius:15px;background:linear-gradient(120deg,#fff,#f7f8ff);box-shadow:0 4px 16px rgba(25,39,66,.035)}
.hcops-app .hcops-native-settings-head h2{margin:5px 0;color:#27364c;font-size:19px;letter-spacing:-.03em}
.hcops-app .hcops-native-settings-head p{max-width:840px;margin:0;color:#7e899c;font-size:10px;line-height:1.65}
.hcops-app #hcSettingsForm .hc-admin-card{overflow:hidden;border:1px solid #e3e8f0;border-radius:14px;background:#fff;box-shadow:0 5px 18px rgba(25,39,66,.035)}
.hcops-app #hcSettingsForm .hc-admin-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:53px;padding:13px 17px;border-bottom:1px solid #edf0f5;background:#fcfdff}
.hcops-app #hcSettingsForm .hc-admin-card-head h3{display:flex;align-items:center;gap:9px;margin:0;color:#2d3c53;font-size:12px;font-weight:850}
.hcops-app #hcSettingsForm .hc-admin-card-head h3>i{display:grid;place-items:center;width:29px;height:29px;flex:0 0 29px;border-radius:9px;background:#f0efff;color:#5b51bc;font-size:12px}
.hcops-app #hcSettingsForm .hc-admin-card-body{display:grid;gap:12px;padding:16px 17px}
.hcops-app #hcSettingsForm .hcops-settings-section-badge{padding:5px 8px;border:1px solid #e7e6f5;border-radius:999px;background:#f8f7ff;color:#7770be;font-size:8px;font-weight:800;white-space:nowrap}
.hcops-app #hcSettingsForm .hc-support-settings-nav{display:flex;align-items:center;gap:5px;flex-wrap:wrap;padding:7px;border:1px solid #e3e8f0;border-radius:12px;background:#fff;box-shadow:0 3px 13px rgba(25,39,66,.035)}
.hcops-app #hcSettingsForm .hc-support-settings-nav a{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:7px 10px;border:1px solid transparent;border-radius:8px;color:#66748a;font-size:9px;font-weight:750;text-decoration:none;white-space:nowrap}
.hcops-app #hcSettingsForm .hc-support-settings-nav a:hover,.hcops-app #hcSettingsForm .hc-support-settings-nav a:focus-visible{border-color:#dad6f2;background:#f6f5ff;color:#4b42ac;outline:none}
.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,245px),1fr));gap:8px}
.hcops-app #hcSettingsForm .hc-support-agent-setting{display:grid;gap:6px;min-width:0;padding:11px;border:1px solid #e7ebf2;border-radius:10px;background:#fff;transition:border-color .15s,background .15s}
.hcops-app #hcSettingsForm .hc-support-agent-setting:has(.hc-support-agent-choice:checked){border-color:#c8c3ed;background:#fbfaff}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check{display:flex;align-items:center;gap:8px;min-width:0}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check input{flex:0 0 auto;margin:0}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check strong{min-width:0;color:#35435a;font-size:10px;overflow-wrap:anywhere}
.hcops-app #hcSettingsForm .hc-support-agent-setting>small{padding-left:22px;color:#8a96a8;font-size:9px;overflow-wrap:anywhere}
.hcops-app #hcSettingsForm .hc-admin-field-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:11px;min-width:0;margin:0}
.hcops-app #hcSettingsForm .hc-admin-field{display:grid;align-content:start;gap:6px;min-width:0;margin:0;padding:12px;border:1px solid #edf0f5;border-radius:10px;background:#fcfdff}
.hcops-app #hcSettingsForm .hc-admin-field>label{margin:0;color:#56647a;font-size:9px;font-weight:800}
.hcops-app #hcSettingsForm .hc-admin-field input:not([type=checkbox]):not([type=range]),.hcops-app #hcSettingsForm .hc-admin-field select,.hcops-app #hcSettingsForm .hc-admin-field textarea{box-sizing:border-box;width:100%;max-width:100%;min-width:0;min-height:37px;padding:8px 10px;border:1px solid #dce3ed;border-radius:8px;background:#fff;color:#344158;font:550 10px Inter,sans-serif}
.hcops-app #hcSettingsForm .hc-admin-field input[readonly]{background:#f6f7fa;color:#8a95a7}
.hcops-app #hcSettingsForm .hc-admin-field small{color:#8b96a8;font-size:8px;line-height:1.5}
.hcops-app #hcSettingsForm .hc-admin-switch{display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid #e6eaf2;border-radius:10px;background:#fbfcfe;color:#35435a;font-size:10px;font-weight:750;line-height:1.5}
.hcops-app #hcSettingsForm .hc-admin-switch input{flex:0 0 auto;margin:2px 0 0}
.hcops-app #hcSettingsForm .hc-field-guide{margin:0;padding:10px 12px;border:1px solid #e8edf3;border-radius:9px;background:#f8fafc;color:#748197;font-size:9px;line-height:1.55}
.hcops-app #hcSettingsForm .hc-support-independent-note{margin:0;padding:10px 12px;border:1px solid #e5e9f2;border-radius:9px;background:#f7f8fc;color:#6f7d92;font-size:9px;line-height:1.55}
.hcops-app #hcSettingsForm .hc-support-save-dock{position:sticky;left:auto;right:auto;bottom:12px;z-index:22;justify-content:space-between;gap:12px;margin:0 0 6px;padding:11px 13px;border:1px solid #dfe5ef;border-radius:12px;background:rgba(255,255,255,.97);box-shadow:0 8px 24px rgba(22,34,58,.12);backdrop-filter:blur(12px)}
.hcops-app #hcSettingsForm .hc-support-save-dock span{min-width:0;color:#78859a;font-size:9px;line-height:1.45}
.hcops-app #hcSettingsForm .hc-support-save-dock button{min-height:38px;flex:0 0 auto}
.hcops-app #hcSettingsForm #support-media .hc-admin-card-body{gap:10px}
.hcops-app #hcSettingsForm #hcSupportMediaState{padding:5px 9px;border-radius:999px;background:#e8f8ef;color:#18734f;font-size:8px;font-weight:850}
.hcops-app #hcSettingsForm #support-notifications .hc-support-notification-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
.hcops-app #hcSettingsForm #support-notifications .hc-admin-field input[type=range]{width:100%;accent-color:#5b51bc}
.hcops-app #hcSettingsForm .hcops-settings-context-toggle{align-items:center}
@media(max-width:850px){.hcops-app #hcSettingsForm .hc-support-settings-nav{position:relative;top:auto;flex-wrap:nowrap;overflow-x:auto;scrollbar-width:thin}.hcops-app #hcSettingsForm .hc-support-settings-nav a{flex:0 0 auto}.hcops-app #hcSettingsForm .hc-support-save-dock{left:0;right:0;bottom:calc(8px + env(safe-area-inset-bottom));max-width:none}}
@media(max-width:600px){.hcops-app .hcops-native-settings-head{padding:14px}.hcops-app #hcSettingsForm .hc-admin-card-head{align-items:flex-start;padding:11px 12px}.hcops-app #hcSettingsForm .hc-admin-card-body{padding:12px}.hcops-app #hcSettingsForm .hc-support-notification-grid{grid-template-columns:minmax(0,1fr)}.hcops-app #hcSettingsForm .hc-support-save-dock{align-items:stretch;flex-direction:column}.hcops-app #hcSettingsForm .hc-support-save-dock span{max-width:none}.hcops-app #hcSettingsForm .hc-support-save-dock button{width:100%;justify-content:center}}
</style>

<style id="hcops-helpcenter-general-navigation-and-master-toggle-final">
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav{
 position:relative!important;top:auto!important;z-index:2!important;
 display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;
 flex-wrap:initial!important;gap:6px!important;max-width:100%!important;
 overflow:visible!important;margin:0 0 15px!important;padding:7px!important;
 border:1px solid #e5e9f1!important;border-radius:12px!important;background:#f8f9fc!important;
 box-shadow:none!important;backdrop-filter:none!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav a{
 display:flex!important;align-items:center!important;justify-content:flex-start!important;
 gap:8px!important;min-width:0!important;min-height:39px!important;padding:8px 9px!important;
 border:1px solid #e5e9f1!important;border-radius:9px!important;background:#fff!important;
 color:#58657a!important;font-size:10px!important;line-height:1.3!important;
 font-weight:750!important;text-decoration:none!important;white-space:normal!important;overflow-wrap:anywhere!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav a i{
 display:grid!important;place-items:center!important;flex:0 0 17px!important;width:17px!important;
 color:#655cc1!important;font-size:12px!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav a:hover,
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav a:focus-visible{
 border-color:#c9c4ed!important;background:#f5f4ff!important;color:#493fae!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle{
 display:flex!important;align-items:flex-start!important;gap:11px!important;min-width:0!important;
 margin:0!important;line-height:1.5!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle>input[type="checkbox"]{
 display:block!important;flex:0 0 18px!important;width:18px!important;height:18px!important;
 min-height:18px!important;margin:3px 0 0!important;accent-color:#5d55c8!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle>span{
 display:grid!important;gap:5px!important;min-width:0!important;flex:1 1 auto!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle strong{
 display:block!important;margin:0!important;color:#344158!important;font-size:13px!important;line-height:1.45!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle small{
 display:block!important;max-width:850px!important;color:#7b879b!important;font-size:11px!important;
 line-height:1.55!important;overflow-wrap:anywhere!important
}
body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle + .hc-field-guide{
 display:block!important;margin:10px 0 0 29px!important;font-size:11px!important;line-height:1.5!important
}
@media(max-width:980px){
 body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav{grid-template-columns:repeat(3,minmax(0,1fr))!important}
}
@media(max-width:640px){
 body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav a{min-height:37px!important;padding:8px!important}
 body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-media-master-toggle + .hc-field-guide{margin-left:0!important}
}
@media(max-width:360px){
 body.hc-admin-body .hcops-app #hcSettingsForm .hc-support-settings-nav{grid-template-columns:minmax(0,1fr)!important}
}
</style>

<style id="hcops-pdf-general-settings-polish-v0269">
/* The five-link jump navigator duplicated the main Support Operations navigation. */
.hcops-app #hcSettingsForm .hc-support-settings-nav{display:none!important}
.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important}
.hcops-app #hcSettingsForm .hc-support-agent-setting{min-width:0!important;max-width:100%!important;box-sizing:border-box!important;padding:13px!important}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check{display:flex!important;align-items:flex-start!important;gap:9px!important;min-width:0!important}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check input{flex:0 0 auto!important;margin:2px 0 0!important}
.hcops-app #hcSettingsForm .hc-support-agent-setting-check strong{min-width:0!important;overflow-wrap:anywhere!important}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle{display:flex!important;align-items:flex-start!important;gap:10px!important;max-width:100%!important}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle input{flex:0 0 auto!important;margin:3px 0 0!important}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle span{min-width:0!important;overflow-wrap:anywhere!important}
@media(max-width:760px){.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{grid-template-columns:minmax(0,1fr)!important}.hcops-app #hcSettingsForm .hc-support-settings-nav{display:none!important}}
</style>


<style id="hcops-support-settings-compact-v0270">
/* The section links duplicate the Support Operations navigation and pushed the first card down. */
.hcops-app .hc-support-settings-nav{display:none!important}
.hcops-app .hc-support-page-panel #hcSettingsForm,
.hcops-app #hcSettingsForm.hc-support-settings-form{
 width:100%!important;max-width:1160px!important;min-width:0!important;margin:0 auto!important
}
.hcops-app #hcSettingsForm .hc-admin-card{
 width:100%!important;max-width:100%!important;min-width:0!important;margin:0 0 12px!important;
 border:1px solid #e5e9f1!important;border-radius:12px!important;overflow:hidden!important;
 box-shadow:0 3px 12px rgba(24,39,68,.035)!important
}
.hcops-app #hcSettingsForm .hc-admin-card-head{
 display:flex!important;align-items:center!important;gap:9px!important;min-height:48px!important;
 padding:11px 14px!important;border-bottom:1px solid #edf0f5!important;background:#fbfcfe!important
}
.hcops-app #hcSettingsForm .hc-admin-card-head h3{margin:0!important;font-size:12px!important}
.hcops-app #hcSettingsForm .hc-admin-card-body{padding:13px 14px!important;min-width:0!important}
.hcops-app #hcSettingsForm .hc-admin-field-row{
 display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important;
 align-items:start!important;margin:0 0 10px!important;min-width:0!important
}
.hcops-app #hcSettingsForm .hc-admin-field{
 display:grid!important;align-content:start!important;gap:5px!important;min-width:0!important;
 max-width:100%!important;margin:0 0 10px!important;padding:9px 10px!important;
 border:1px solid #edf0f5!important;border-radius:9px!important;background:#fbfcfe!important
}
.hcops-app #hcSettingsForm .hc-admin-field>label{
 display:block!important;margin:0!important;color:#4a5870!important;font-size:10px!important;
 font-weight:750!important;line-height:1.4!important
}
.hcops-app #hcSettingsForm .hc-admin-field>input:not([type="checkbox"]):not([type="range"]),
.hcops-app #hcSettingsForm .hc-admin-field>select,
.hcops-app #hcSettingsForm .hc-admin-field>textarea{
 width:100%!important;min-width:0!important;max-width:100%!important;min-height:35px!important;
 box-sizing:border-box!important;padding:7px 9px!important;border:1px solid #dfe5ee!important;
 border-radius:7px!important;background:#fff!important;color:#344158!important;font-size:10px!important
}
.hcops-app #hcSettingsForm .hc-admin-field>small,
.hcops-app #hcSettingsForm .hc-field-guide{
 display:block!important;margin:0!important;color:#8490a3!important;font-size:9px!important;
 line-height:1.5!important;overflow-wrap:anywhere!important
}
.hcops-app #hcSettingsForm .hc-support-agent-settings-grid{
 display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important
}
.hcops-app #hcSettingsForm .hc-support-agent-setting{min-width:0!important;padding:10px!important}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle{
 display:flex!important;align-items:flex-start!important;gap:10px!important;min-width:0!important;margin:0!important
}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle>input{
 flex:0 0 18px!important;width:18px!important;height:18px!important;min-height:18px!important;margin:3px 0 0!important
}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle>span{
 display:grid!important;gap:5px!important;flex:1 1 auto!important;min-width:0!important
}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle strong{
 display:block!important;margin:0!important;color:#344158!important;font-size:11px!important;line-height:1.45!important
}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle small{
 display:block!important;max-width:850px!important;color:#78869b!important;font-size:9px!important;line-height:1.5!important;overflow-wrap:anywhere!important
}
.hcops-app #hcSettingsForm .hc-support-media-master-toggle+.hc-field-guide{margin:9px 0 0 28px!important}
.hcops-app #hcSettingsForm .hc-support-size-fields{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:8px!important}
.hcops-app #hcSettingsForm .hc-support-notification-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}
.hcops-app #hcSettingsForm .hc-support-notification-toggle{min-width:0!important;padding:9px!important;border:1px solid #edf0f5!important;border-radius:9px!important;background:#fbfcfe!important}
.hcops-app #hcSettingsForm .hc-support-save-dock{left:270px!important;right:20px!important;max-width:calc(100vw - 300px)!important;padding:9px 12px!important}
@media(max-width:1050px){.hcops-app #hcSettingsForm .hc-support-save-dock{left:14px!important;right:14px!important;max-width:none!important}}
@media(max-width:720px){
 .hcops-app #hcSettingsForm .hc-admin-field-row,
 .hcops-app #hcSettingsForm .hc-support-agent-settings-grid,
 .hcops-app #hcSettingsForm .hc-support-notification-grid{grid-template-columns:minmax(0,1fr)!important}
 .hcops-app #hcSettingsForm .hc-support-size-fields{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .hcops-app #hcSettingsForm .hc-admin-card-body{padding:11px!important}
 .hcops-app #hcSettingsForm .hc-support-save-dock{left:10px!important;right:10px!important;bottom:10px!important;gap:8px!important}
}
@media(max-width:380px){
 .hcops-app #hcSettingsForm .hc-support-size-fields{grid-template-columns:minmax(0,1fr)!important}
 .hcops-app #hcSettingsForm .hc-support-save-dock{align-items:stretch!important;flex-direction:column!important}
 .hcops-app #hcSettingsForm .hc-support-save-dock span{max-width:100%!important}
 .hcops-app #hcSettingsForm .hc-support-save-dock button{width:100%!important}
}
</style>

