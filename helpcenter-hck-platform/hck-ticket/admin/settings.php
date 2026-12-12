<?php
if (!defined('ABSPATH')) exit;

$s = hck_get_all_settings();
$hck_settings_section = sanitize_key(get_query_var('hck_settings_section') ?: 'general');
$hck_settings_sections = array('general'=>'General & Branding','categories'=>'Ticket Categories','identity'=>'Ticket Identity','email'=>'Email & Notifications','automation'=>'Automation & Lifecycle','attachments'=>'Attachments','r2-storage'=>'R2 File Storage','cloudflare'=>'Cloudflare Infrastructure');
if (!isset($hck_settings_sections[$hck_settings_section])) $hck_settings_section = 'general';
$categories_value = hck_get_setting('hck_ticket_categories', 'General, Order, Technical, Billing');
if (stripos($categories_value, 'helpcenter') === false) $categories_value = trim($categories_value, ' ,') . ', HelpCenter';
?>

<div class="hck-settings-workspace-nav"><a href="<?php echo esc_url(hck_admin_url('section/settings/')); ?>">All settings</a><?php foreach ($hck_settings_sections as $key=>$label): ?><a class="<?php echo $hck_settings_section === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(hck_admin_url('settings/' . $key . '/')); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></div><div class="hck-settings-workspace-intro"><h2><?php echo esc_html($hck_settings_sections[$hck_settings_section]); ?></h2><p>Changes are saved only for this configuration area. Other ticket settings remain untouched.</p></div>
<?php if (!in_array($hck_settings_section, array('email','r2-storage','cloudflare'), true)): ?>
<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-cog"></i> Settings</h2></div>
    <div class="hck-admin-card-body">
        <form id="hckSettingsForm">
            
<?php if ($hck_settings_section === 'categories'): ?>
	<div class="hck-admin-field-group" id="hck-setting-categories">
    <h3><i class="fas fa-tags"></i> Ticket Categories</h3>
    <p class="hck-muted" style="margin-bottom: 12px;">Enter a comma-separated list of categories customers can choose from.</p>
    
    <div class="hck-admin-field">
        <label>Categories List</label>
        <input type="text" 
               name="hck_ticket_categories" 
               class="hck-admin-input-full" 
               value="<?php echo esc_attr($categories_value); ?>" 
               placeholder="General, Order, Technical, Billing">
    </div>
</div>
<?php endif; ?>
<?php if ($hck_settings_section === 'identity'): ?>
<div class="hck-admin-field-group" id="hck-setting-identity">
    <h3><i class="fas fa-hashtag"></i> Ticket Numbering</h3>
    <p class="hck-muted" style="margin-bottom:12px">Ticket Center and HelpCenter use separate sequences. Changing these values updates the displayed numbers on existing tickets too.</p>
    <div class="hck-admin-field-row">
        <div class="hck-admin-field"><label>Global Prefix</label><input type="text" name="hck_ticket_prefix" maxlength="16" value="<?php echo esc_attr(hck_get_setting('hck_ticket_prefix','HCK')); ?>" class="hck-admin-input-full" placeholder="HCK"></div>
        <div class="hck-admin-field"><label>Ticket Center Suffix</label><input type="text" name="hck_ticket_suffix_tc" maxlength="12" value="<?php echo esc_attr(hck_get_setting('hck_ticket_suffix_tc','TC')); ?>" class="hck-admin-input-full" placeholder="TC"></div>
        <div class="hck-admin-field"><label>HelpCenter Suffix</label><input type="text" name="hck_ticket_suffix_hc" maxlength="12" value="<?php echo esc_attr(hck_get_setting('hck_ticket_suffix_hc','HC')); ?>" class="hck-admin-input-full" placeholder="HC"></div>
    </div>
    <div class="hck-admin-field"><label>HelpCenter Ticket Category</label><select name="hck_helpcenter_category" class="hck-admin-input-full">
        <?php foreach (hck_get_ticket_categories() as $slug=>$label): ?><option value="<?php echo esc_attr($slug); ?>" <?php selected(hck_get_setting('hck_helpcenter_category','helpcenter'),$slug); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
    </select><small class="hck-muted">Add a category named HelpCenter in the category list if it is not already available.</small></div>
    <div style="padding:12px;border-radius:9px;background:#F8FAFC;color:#475569;font-size:12px">Preview: <strong><?php echo esc_html(hck_format_ticket_number((int)wp_date('Y'),123,'tc')); ?></strong> &nbsp; <strong><?php echo esc_html(hck_format_ticket_number((int)wp_date('Y'),45,'hc')); ?></strong></div>
</div>

<?php endif; ?>
<?php if ($hck_settings_section === 'general'): ?>
            <div class="hck-admin-field-group" id="hck-setting-general">
                <h3>General</h3>
                <div class="hck-admin-field">
                    <label>Site Title</label>
                    <input type="text" name="hck_site_title" value="<?php echo esc_attr($s['hck_site_title'] ?? 'Support Center'); ?>" class="hck-admin-input-full">
                </div>
                <div class="hck-admin-field">
                    <label>Primary Color</label>
                    <input type="color" name="hck_primary_color" value="<?php echo esc_attr($s['hck_primary_color'] ?? '#6366F1'); ?>">
                </div>
            </div>
            
<?php endif; ?>
<?php if ($hck_settings_section === 'automation'): ?>
            <div class="hck-admin-field-group" id="hck-setting-automation">
                <h3>Automation</h3>
                <div class="hck-admin-field hck-admin-field-inline">
                    <label class="hck-admin-switch">
                        <input type="checkbox" name="hck_auto_assignment_enabled" value="1" <?php checked(($s['hck_auto_assignment_enabled'] ?? '1'), '1'); ?>>
                        <span></span>
                    </label>
                    <label>Automatically assign new HCK tickets to available agents</label>
                    <small class="hck-muted">When disabled, new HCK tickets stay unassigned until an agent claims them or a supervisor assigns them. This setting does not control HelpCenter human escalations.</small>
                </div>
                <div class="hck-admin-field hck-admin-field-inline">
                    <label class="hck-admin-switch">
                        <input type="checkbox" name="hck_auto_close_enabled" value="1" <?php checked(($s['hck_auto_close_enabled'] ?? '1'), '1'); ?>>
                        <span></span>
                    </label>
                    <label>Auto-close inactive tickets</label>
                </div>
                <div class="hck-admin-field-row">
                    <div class="hck-admin-field">
                        <label>Auto-close after (days)</label>
                        <input type="number" name="hck_auto_close_days" value="<?php echo esc_attr($s['hck_auto_close_days'] ?? '7'); ?>" min="1" max="90" class="hck-admin-input-full">
                    </div>
                    <div class="hck-admin-field">
                        <label>Send reminder after (days)</label>
                        <input type="number" name="hck_reminder_days" value="<?php echo esc_attr($s['hck_reminder_days'] ?? '3'); ?>" min="1" max="30" class="hck-admin-input-full">
                    </div>
                </div>
                <div class="hck-admin-field" style="margin-top:12px;max-width:360px">
                    <label>Customer reopen request window (days)</label>
                    <input type="number" name="hck_reopen_window_days" value="<?php echo esc_attr((string)get_option('hck_reopen_window_days',14)); ?>" min="1" max="90" class="hck-admin-input-full">
                    <small class="hck-muted">Customers can request reopening of resolved or closed tickets within this period. Reopening requires agent or supervisor approval.</small>
                </div>
            </div>
            
<?php endif; ?>
<?php if ($hck_settings_section === 'attachments'): ?>
            <div class="hck-admin-field-group" id="hck-setting-attachments">
                <h3>Attachments</h3>
                <div class="hck-admin-field-row">
                    <div class="hck-admin-field">
                        <label>Max file size (MB)</label>
                        <input type="number" name="hck_max_attachment_size" value="<?php echo esc_attr($s['hck_max_attachment_size'] ?? '10'); ?>" min="1" max="100" class="hck-admin-input-full">
                    </div>
                    <div class="hck-admin-field">
                        <label>Allowed types</label>
                        <input type="text" name="hck_allowed_file_types" value="<?php echo esc_attr($s['hck_allowed_file_types'] ?? 'jpg,jpeg,png,webp,pdf,zip,doc,docx'); ?>" class="hck-admin-input-full">
                    </div>
                </div>
            </div>
            
<?php endif; ?>
            <div class="hck-admin-form-actions">
                <button type="submit" class="hck-admin-btn hck-admin-btn-primary">
                    <i class="fas fa-save"></i> Save Settings
                </button>
            </div>
            
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($hck_settings_section === 'attachments'): ?>
<div class="hck-admin-card" id="hck-setting-cleanup">
    <div class="hck-admin-card-head"><h2><i class="fas fa-broom"></i> Abandoned attachment cleanup</h2></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted">Images and files uploaded before a customer sends a reply remain temporary. This tool removes only files that are still unattached (ticket ID and message ID are both zero) and at least 24 hours old. Files already linked to tickets are never removed.</p>
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <button type="button" class="hck-admin-btn" id="hckScanOrphanUploads"><i class="fas fa-search"></i> Check abandoned uploads</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCleanupOrphanUploads" disabled><i class="fas fa-trash"></i> Clean up abandoned uploads</button>
            <span id="hckOrphanUploadStatus" class="hck-muted" aria-live="polite">No cleanup scan performed yet.</span>
        </div>
    </div>
</div>
<script id="hck-orphan-upload-cleanup">
(function(){var scan=document.getElementById('hckScanOrphanUploads'),clean=document.getElementById('hckCleanupOrphanUploads'),status=document.getElementById('hckOrphanUploadStatus');if(!scan||!clean||!status)return;var count=0,busy=false;function call(mode){if(busy)return;busy=true;scan.disabled=true;clean.disabled=true;status.textContent=mode==='cleanup'?'Cleaning abandoned uploads…':'Checking temporary uploads…';var fd=new FormData();fd.append('action','hck_cleanup_orphan_attachments');fd.append('nonce',window.hckData&&window.hckData.nonce?window.hckData.nonce:'');fd.append('mode',mode);fetch(window.hckData&&window.hckData.ajaxUrl?window.hckData.ajaxUrl:'/wp-admin/admin-ajax.php',{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json()}).then(function(r){if(!r||!r.success)throw new Error(r&&r.data&&r.data.message?r.data.message:'Cleanup request failed.');if(mode==='scan'){count=Number(r.data.count||0);status.textContent=r.data.message;clean.disabled=count===0;}else{count=Number(r.data.remaining||0);status.textContent=r.data.message;clean.disabled=count===0;}}).catch(function(e){status.textContent=e.message||'Cleanup request failed.';}).finally(function(){busy=false;scan.disabled=false;});}scan.addEventListener('click',function(){call('scan')});clean.addEventListener('click',function(){if(!count||!window.confirm('Permanently delete '+count+' abandoned upload record(s) and their unreferenced files?'))return;call('cleanup')});})();
</script>
<?php endif; ?>

<?php if ($hck_settings_section === 'email'): ?>
<!-- =============================================
     EMAIL NOTIFICATIONS
     ============================================= -->
<div class="hck-admin-card" id="hck-setting-email">
    <div class="hck-admin-card-head"><h2><i class="fas fa-envelope"></i> Email Notifications</h2></div>
    <div class="hck-admin-card-body">
        <form id="hckEmailSettingsForm">
            
            <div class="hck-admin-field-group">
                <h3>Delivery</h3>
                <div class="hck-admin-field hck-admin-field-inline">
                    <label class="hck-admin-switch">
                        <input type="checkbox" name="hck_email_notifications" value="1" <?php checked(($s['hck_email_notifications'] ?? '1'), '1'); ?>>
                        <span></span>
                    </label>
                    <label>Enable email notifications</label>
                </div>
                <div class="hck-admin-field">
                    <label>Support Email (From)</label>
                    <input type="email" name="hck_support_email" value="<?php echo esc_attr($s['hck_support_email'] ?? get_option('admin_email')); ?>" class="hck-admin-input-full">
                </div>
            </div>
            
            <div class="hck-admin-field-group">
                <h3>Email Templates</h3>
                <p class="hck-muted" style="margin-bottom:14px;font-size:12px;">
                    Edit each email's subject and HTML body. Available tags:
                    <code>{ticket_number}</code> <code>{ticket_subject}</code> <code>{customer_name}</code>
                    <code>{customer_email}</code> <code>{site_name}</code> <code>{status}</code>
                    <code>{priority}</code> <code>{ticket_url}</code> <code>{admin_url}</code>
                    <code>{verification_code}</code> <code>{reset_url}</code> <code>{reason}</code>
                    <code>{followup_reason}</code> <code>{source_ticket_number}</code>
                    <code>{target_ticket_number}</code> <code>{sla_label}</code>
                </p>
                
                <?php
                $template_defaults = function_exists('hck_get_default_email_templates') ? hck_get_default_email_templates() : array();
                $template_meta = array(
                    'email_new_ticket_customer' => array('New Ticket — Customer', 'fa-ticket-alt', '#6366F1'),
                    'email_new_ticket_admin' => array('New Ticket — Admin', 'fa-bell', '#EF4444'),
                    'email_agent_ticket_assigned' => array('Ticket Assigned — Agent', 'fa-user-check', '#4F46E5'),
                    'email_admin_reply' => array('Agent Reply — Customer', 'fa-reply', '#10B981'),
                    'email_customer_reply' => array('Customer Reply — Assigned Agent', 'fa-user-edit', '#8B5CF6'),
                    'email_ticket_resolved' => array('Ticket Resolved', 'fa-check', '#10B981'),
                    'email_ticket_closed' => array('Ticket Closed', 'fa-lock', '#64748B'),
                    'email_reminder' => array('Inactivity Reminder', 'fa-clock', '#F59E0B'),
                    'email_ticket_merge_customer' => array('Tickets Consolidated — Customer', 'fa-code-branch', '#6366F1'),
                    'email_reopen_request_admin' => array('Reopen Request — Agent', 'fa-undo', '#8B5CF6'),
                    'email_reopen_approved_customer' => array('Reopen Approved — Customer', 'fa-check-circle', '#10B981'),
                    'email_reopen_rejected_customer' => array('Reopen Rejected — Customer', 'fa-times-circle', '#64748B'),
                    'email_guest_otp' => array('Guest Email Verification Code', 'fa-shield-alt', '#4F46E5'),
                    'email_guest_account_password' => array('Guest Account Password Setup', 'fa-key', '#4F46E5'),
                    'email_account_password_reset' => array('Account Password Reset', 'fa-unlock-keyhole', '#4F46E5'),
                    'email_guest_access_link' => array('Guest Secure Ticket Access', 'fa-link', '#4F46E5'),
                    'email_followup_created_customer' => array('HelpCenter Follow-up — Customer', 'fa-ticket-alt', '#4F46E5'),
                    'email_followup_created_internal' => array('Automatic Follow-up — Support Team', 'fa-bell', '#F59E0B'),
                );
                $templates = array();
                foreach ($template_defaults as $template_key => $unused_template) {
                    $templates[$template_key] = isset($template_meta[$template_key]) ? $template_meta[$template_key] : array(ucwords(str_replace(array('email_', '_'), array('', ' '), $template_key)), 'fa-envelope', '#64748B');
                }
                foreach ($templates as $key => $meta):
                    $subject = hck_get_email_subject($key);
                    $body    = hck_get_setting($key, '');
                    if (trim($body) === '' && function_exists('hck_get_default_email_templates')) {
                        $defaults = hck_get_default_email_templates();
                        $body = isset($defaults[$key]) ? $defaults[$key] : '';
                    }
                ?>
                <details class="hck-email-template" style="margin-bottom:10px;border:1px solid #E2E8F0;border-radius:10px;overflow:hidden;background:#FFFFFF;">
                    <summary style="cursor:pointer;padding:14px 18px;background:#F8FAFC;list-style:none;display:flex;align-items:center;gap:10px;font-weight:600;font-size:13px;color:#0F172A;">
                        <span style="width:32px;height:32px;border-radius:8px;background:<?php echo $meta[2]; ?>;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:14px;">
                            <i class="fas <?php echo $meta[1]; ?>"></i>
                        </span>
                        <?php echo esc_html($meta[0]); ?>
                        <i class="fas fa-chevron-down" style="margin-left:auto;color:#94A3B8;font-size:12px;"></i>
                    </summary>
                    <div style="padding:18px;">
                        <div class="hck-admin-field">
                            <label>Subject Line</label>
                            <input type="text" name="<?php echo esc_attr($key); ?>_subject" value="<?php echo esc_attr($subject); ?>" class="hck-admin-input-full">
                        </div>
                        <div class="hck-admin-field">
    <label>Email Body (HTML)</label>
    <textarea name="<?php echo esc_attr($key); ?>" class="hck-admin-input-full hck-email-body" rows="12" style="font-family:'SF Mono',Monaco,monospace;font-size:12px;min-height:220px;"><?php echo esc_textarea($body); ?></textarea>
</div>

<div class="hck-email-actions" style="display:flex;gap:8px;flex-wrap:wrap;">
    <button type="button" class="hck-admin-btn hck-admin-btn-primary hck-admin-btn-sm hck-preview-btn" data-template="<?php echo esc_attr($key); ?>">
        <i class="fas fa-eye"></i> Preview
    </button>
    <button type="button" class="hck-admin-btn hck-admin-btn-outline hck-admin-btn-sm hck-reset-btn" data-template="<?php echo esc_attr($key); ?>">
        <i class="fas fa-undo"></i> Reset to Default
    </button>
</div>
                    </div>
                </details>
                <?php endforeach; ?>
            </div>
            
            <div class="hck-admin-form-actions">
                <button type="submit" class="hck-admin-btn hck-admin-btn-primary">
                    <i class="fas fa-save"></i> Save Email Settings
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function(){
    var form = document.getElementById('hckEmailSettingsForm');
    if (!form) return;
    
    form.addEventListener('submit', function(e){
        e.preventDefault();
        var btn = this.querySelector('button[type="submit"]');
        var orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        btn.disabled = true;
        
        var fd = new FormData(form);
        // Ensure unchecked checkbox is sent as 0
        if (!form.querySelector('input[name="hck_email_notifications"]').checked) {
            fd.set('hck_email_notifications', '0');
        }
        fd.append('action', 'hck_save_settings');
        fd.append('nonce', window.hckData.nonce);
        
        var xhr = new XMLHttpRequest();
        xhr.open('POST', window.hckData.ajaxUrl, true);
        xhr.onload = function(){
            btn.innerHTML = orig;
            btn.disabled = false;
            try {
                var res = JSON.parse(xhr.responseText);
                if (res.success) {
                    showToast('Email settings saved!', 'success');
                } else {
                    showToast((res.data && res.data.message) || 'Error', 'error');
                }
            } catch(err) { showToast('Server error', 'error'); }
        };
        xhr.onerror = function(){ btn.innerHTML = orig; btn.disabled = false; showToast('Network error', 'error'); };
        xhr.send(fd);
    });
    
    function showToast(msg, type) {
        var t = document.createElement('div');
        t.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);padding:12px 24px;border-radius:10px;font-size:14px;font-weight:600;z-index:9999;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,0.2);background:' + (type === 'success' ? '#10B981' : '#EF4444') + ';';
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(function(){ t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(function(){ t.remove(); }, 300); }, 2200);
    }
})();



    // ---------- PREVIEW ----------
    document.querySelectorAll('.hck-preview-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var templateKey = this.getAttribute('data-template');
            var details = this.closest('details');
            if (!details) return;
            var subject = details.querySelector('input[name="' + templateKey + '_subject"]');
            var body    = details.querySelector('textarea[name="' + templateKey + '"]');
            
            var fd = new FormData();
            fd.append('action', 'hck_preview_email');
            fd.append('nonce', window.hckData.nonce);
            fd.append('template', templateKey);
            fd.append('subject', subject ? subject.value : '');
            fd.append('body', body ? body.value : '');
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', window.hckData.ajaxUrl, true);
            xhr.onload = function() {
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (res.success) {
                        openPreviewModal(templateKey, res.data.subject, res.data.body);
                    } else {
                        showToast('Preview failed', 'error');
                    }
                } catch(e) { showToast('Preview error', 'error'); }
            };
            xhr.send(fd);
        });
    });
    
    // ---------- RESET TO DEFAULT ----------
    document.querySelectorAll('.hck-reset-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Clear this template and restore system default?')) return;
            var templateKey = this.getAttribute('data-template');
            var details = this.closest('details');
            if (!details) return;
            var subject = details.querySelector('input[name="' + templateKey + '_subject"]');
            var body    = details.querySelector('textarea[name="' + templateKey + '"]');
            if (subject) subject.value = '';
            if (body) body.value = '';
            showToast('Cleared. Save to apply.', 'success');
        });
    });
    
    // ---------- PREVIEW MODAL ----------
    function openPreviewModal(key, subject, body) {
        var existing = document.getElementById('hckPreviewModal');
        if (existing) existing.remove();
        
        var modal = document.createElement('div');
        modal.id = 'hckPreviewModal';
        modal.innerHTML =
            '<div class="hck-preview-backdrop"></div>' +
            '<div class="hck-preview-container">' +
                '<div class="hck-preview-header">' +
                    '<div>' +
                        '<div class="hck-preview-label">Email Preview</div>' +
                        '<div class="hck-preview-subject">' + escapeHtml(subject) + '</div>' +
                    '</div>' +
                    '<button type="button" class="hck-preview-close" onclick="document.getElementById(\'hckPreviewModal\').remove()">&times;</button>' +
                '</div>' +
                '<div class="hck-preview-body">' +
                    '<iframe id="hckPreviewFrame" style="width:100%;height:100%;border:none;background:#F1F5F9;"></iframe>' +
                '</div>' +
            '</div>';
        document.body.appendChild(modal);
        
        setTimeout(function() {
            var frame = document.getElementById('hckPreviewFrame');
            if (frame) {
                var doc = frame.contentDocument || frame.contentWindow.document;
                doc.open();
                doc.write(body);
                doc.close();
            }
        }, 50);
        
        modal.querySelector('.hck-preview-backdrop').addEventListener('click', function() {
            modal.remove();
        });
        document.addEventListener('keydown', function esc(e) {
            if (e.key === 'Escape') {
                var m = document.getElementById('hckPreviewModal');
                if (m) m.remove();
                document.removeEventListener('keydown', esc);
            }
        });
    }
    
    function escapeHtml(str) {
        var d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }
</script>

<div id="hckAdminToast" class="hck-admin-toast"></div>

<?php endif; ?>

<?php if ($hck_settings_section === 'r2-storage'): ?>
<?php
$r2c = hck_r2_config();
$r2mode = hck_r2_storage_mode();
$r2next = wp_next_scheduled('hck_r2_migrate_event');
$hckdaily_next = wp_next_scheduled('hck_daily_maintenance');
$hcstage_next = wp_next_scheduled('hc_ai_support_stage_cleanup');
$r2last = get_option('hck_r2_migration_last', array());
$r2cronlast = get_option('hck_r2_cron_last_run', '');
$hckdaily_last = get_option('hck_daily_maintenance_last_run', '');
$hcstage_last = get_option('hc_ai_support_stage_cleanup_last_run', '');
$r2cronresult = get_option('hck_r2_cron_last_result', array());
$r2wpcron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
$r2cron_url = site_url('/wp-cron.php?doing_wp_cron=1');
?>
<div class="hck-r2-page">
    <div class="hck-admin-card hck-r2-hero">
        <div class="hck-admin-card-head"><h2><i class="fas fa-cloud"></i> Private file storage</h2><span class="hck-r2-pill <?php echo $r2mode === 'r2' ? 'is-active' : 'is-local'; ?>"><?php echo $r2mode === 'r2' ? 'R2 storage active' : 'Local storage active'; ?></span></div>
        <div class="hck-admin-card-body">
            <p class="hck-muted">Store customer-uploaded files in a private Cloudflare R2 bucket. Ticket records, chat messages, access permissions and metadata remain in WordPress/MySQL. Theme and plugin code stays on your hosting account.</p>
            <div class="hck-r2-facts">
                <div><span class="hck-r2-fact-icon"><i class="fas fa-lock"></i></span><strong>Private objects</strong><small>Downloads remain permission-checked</small></div>
                <div><span class="hck-r2-fact-icon"><i class="fas fa-shield-alt"></i></span><strong>Verified migration</strong><small>SHA-256 read-back before reference updates</small></div>
                <div><span class="hck-r2-fact-icon"><i class="fas fa-database"></i></span><strong>Database unchanged</strong><small>MySQL remains the system of record</small></div>
            </div>
        </div>
    </div>

    <div class="hck-admin-card">
        <div class="hck-admin-card-head"><h2><i class="fas fa-key"></i> R2 connection</h2><span class="hck-r2-subtle">Credentials are encrypted at rest</span></div>
        <div class="hck-admin-card-body">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
                <input type="hidden" name="action" value="hck_r2_save"><?php wp_nonce_field('hck_r2_save'); ?>
                <div class="hck-r2-form-grid">
                    <div class="hck-admin-field"><label for="hck-r2-account">Cloudflare Account ID</label><input id="hck-r2-account" required name="account_id" class="hck-admin-input-full" value="<?php echo esc_attr($r2c['account_id']); ?>" placeholder="Account ID"></div>
                    <div class="hck-admin-field"><label for="hck-r2-bucket">R2 bucket name</label><input id="hck-r2-bucket" required name="bucket" class="hck-admin-input-full" value="<?php echo esc_attr($r2c['bucket']); ?>" placeholder="private-attachments"></div>
                    <div class="hck-admin-field"><label for="hck-r2-access">R2 Access Key ID</label><input id="hck-r2-access" required name="access_key" class="hck-admin-input-full" value="<?php echo esc_attr($r2c['access_key']); ?>" autocomplete="off"></div>
                    <div class="hck-admin-field"><label for="hck-r2-secret">R2 Secret Access Key</label><input id="hck-r2-secret" name="secret_key" type="password" class="hck-admin-input-full" autocomplete="new-password" placeholder="<?php echo $r2c['secret_key'] ? 'Saved securely — enter only to replace' : 'Paste secret access key'; ?>"></div>
                </div>
                <p class="hck-r2-help"><i class="fas fa-info-circle"></i> Create an R2 API token with Object Read & Write access to this bucket. The secret is encrypted before saving and is never displayed again. Leave the secret field empty to keep the existing secret.</p>
                <div class="hck-r2-actions"><button class="hck-admin-btn hck-admin-btn-primary" type="submit"><i class="fas fa-save"></i> Save connection</button><?php if (!empty($_GET['r2_saved'])): ?><span class="hck-r2-inline-note"><i class="fas fa-check-circle"></i> Settings saved. Test the connection again.</span><?php endif; ?></div>
            </form>
            <div class="hck-r2-test-row"><div><strong>Connection verification</strong><small>Temporary upload → read-back → content verification → delete</small></div><button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckR2Test" <?php disabled(!hck_r2_is_configured()); ?>><i class="fas fa-plug"></i> Test connection</button></div>
            <p id="hckR2TestResult" class="hck-r2-live-result" role="status" aria-live="polite"></p>
            <p class="hck-r2-subtle">Last successful test: <strong><?php echo esc_html(get_option('hck_r2_tested_at', 'Not tested')); ?></strong></p>
        </div>
    </div>

    <div class="hck-admin-card">
        <div class="hck-admin-card-head"><h2><i class="fas fa-sliders-h"></i> Storage destination</h2></div>
        <div class="hck-admin-card-body">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hck-r2-mode-form"><input type="hidden" name="action" value="hck_r2_set_mode"><?php wp_nonce_field('hck_r2_set_mode'); ?>
                <div class="hck-r2-mode-choice"><div><strong>Local hosting</strong><small>Save new uploads on this server using the existing private attachment directories.</small></div><label><input type="radio" name="mode" value="local" <?php checked($r2mode, 'local'); ?>> Select local</label></div>
                <div class="hck-r2-mode-choice"><div><strong>Cloudflare R2</strong><small>Send new HelpCenter and HCK attachments to the tested private R2 bucket.</small></div><label><input type="radio" name="mode" value="r2" <?php checked($r2mode, 'r2'); ?> <?php disabled(!get_option('hck_r2_tested_at') || !hck_r2_is_configured()); ?>> Select R2</label></div>
                <div class="hck-r2-actions"><button class="hck-admin-btn hck-admin-btn-primary" type="submit"><i class="fas fa-check"></i> Save storage destination</button><span class="hck-r2-subtle">Current: <strong><?php echo esc_html(strtoupper($r2mode)); ?></strong></span></div>
            </form>
            <div class="hck-r2-warning"><i class="fas fa-exclamation-circle"></i><span>Test the connection before selecting R2. Existing local attachments are not deleted; they remain available until migration is verified and any later cleanup is explicitly performed.</span></div>
        </div>
    </div>

    <div class="hck-admin-card">
        <div class="hck-admin-card-head"><h2><i class="fas fa-sync-alt"></i> Migration & scheduled jobs</h2><span class="hck-r2-pill <?php echo $r2next ? 'is-active' : 'is-idle'; ?>"><?php echo $r2next ? 'Migration scheduled' : ($r2mode === 'r2' ? 'Waiting for work' : 'Paused in local mode'); ?></span></div>
        <div class="hck-admin-card-body">
            <p class="hck-muted">The migration processes up to 25 attachments per batch. Each file is copied to R2, read back and SHA-256 verified before its database reference is changed. Local originals are retained.</p>
            <div class="hck-r2-status-grid">
                <div><small>Next migration run</small><strong><?php echo $r2next ? esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), $r2next)) : 'Not scheduled'; ?></strong></div>
                <div><small>Last cron execution</small><strong><?php echo $r2cronlast ? esc_html($r2cronlast) : 'Not run yet'; ?></strong></div>
                <div><small>Last batch result</small><strong><?php echo isset($r2cronresult['migrated']) ? (int)$r2cronresult['migrated'].' migrated · '.(int)($r2cronresult['remaining'] ?? 0).' remaining' : 'No result recorded'; ?></strong></div>
                <div><small>WP-Cron trigger</small><strong><?php echo $r2wpcron_disabled ? 'Disabled — server cron required' : 'Enabled — traffic triggered'; ?></strong></div>
                <div><small>HCK daily maintenance</small><strong><?php echo $hckdaily_next ? 'Next: '.esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), $hckdaily_next)) : 'Not scheduled'; ?></strong><small>Last run: <?php echo $hckdaily_last ? esc_html($hckdaily_last) : 'Not recorded'; ?></small></div>
                <div><small>HelpCenter staged-file cleanup</small><strong><?php echo $hcstage_next ? 'Next: '.esc_html(wp_date(get_option('date_format').' '.get_option('time_format'), $hcstage_next)) : 'Not scheduled'; ?></strong><small>Last run: <?php echo $hcstage_last ? esc_html($hcstage_last) : 'Not recorded'; ?></small></div>
            </div>
            <div class="hck-r2-actions"><button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckR2Migrate" <?php disabled($r2mode !== 'r2'); ?>><i class="fas fa-play"></i> Run migration batch now</button><span id="hckR2MigrationResult" class="hck-r2-live-result" role="status" aria-live="polite"></span></div>
            <?php if (is_array($r2last) && !empty($r2last['at'])): ?><div class="hck-r2-last-batch"><strong>Last migration batch</strong><span><?php echo esc_html($r2last['at']); ?> · <?php echo (int)($r2last['migrated'] ?? 0); ?> migrated · <?php echo (int)($r2last['remaining'] ?? 0); ?> remaining</span><?php if (!empty($r2last['errors'])): ?><details><summary><?php echo count((array)$r2last['errors']); ?> issue(s) reported</summary><ul><?php foreach ((array)$r2last['errors'] as $err): ?><li><?php echo esc_html($err); ?></li><?php endforeach; ?></ul></details><?php endif; ?></div><?php endif; ?>
            <div class="hck-r2-cron-guide"><div><strong><i class="fas fa-clock"></i> Make scheduled jobs reliable</strong><p>WP-Cron normally runs when someone visits your site. For reliable background migration, add this command to your hosting control panel’s cron jobs and set it to run every 5 minutes.</p></div><code>*/5 * * * * wget -q -O - '<?php echo esc_html($r2cron_url); ?>' &gt;/dev/null 2&gt;&amp;1</code><small>If your host provides a PHP cron option, you can instead run its PHP binary against your WordPress <code>wp-cron.php</code> file. Do not disable WP-Cron unless this server cron is configured and tested.</small></div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if ($hck_settings_section === 'cloudflare'): ?>
<?php
$cf_account = (string) get_option('hck_cf_account_id', '');
$cf_names = get_option('hck_cf_resource_config', array());
if (!is_array($cf_names)) $cf_names = array();
$cf_status = get_option('hck_cf_provision_status', array());
if (!is_array($cf_status)) $cf_status = array();
$cf_last_read = get_option('hck_cf_live_last_read_route', array());
if (!is_array($cf_last_read)) $cf_last_read = array();
$cf_live_state = function_exists('hck_cf_live_migration_state') ? hck_cf_live_migration_state() : array();
$cf_worker_url = function_exists('hck_cf_get_worker_url') ? hck_cf_get_worker_url() : '';
$cf_token_saved = function_exists('hck_cf_cf_token') && (bool) hck_cf_cf_token();
$cf_secret_saved = function_exists('hck_cf_get_api_secret') && (bool) hck_cf_get_api_secret();
$cf_sync_enabled = get_option('hck_cf_live_sync_enabled', '0') === '1';
$cf_reads_enabled = get_option('hck_cf_live_reads_enabled', '0') === '1';
$cf_last_error = (string) get_option('hck_cf_live_migration_last_error', '');
$cf_defaults = array(
    'database_name'=>'hck-ticket-db',
    'bucket_name'=>'hck-ticket-archive',
    'queue_name'=>'hck-ticket-archive-queue',
    'dead_letter_queue_name'=>'hck-support-archive-dlq',
    'worker_name'=>'hck-cloudflare-api'
);
$cf_names = array_merge($cf_defaults, $cf_names);
?>
<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-cloud"></i> Connect Cloudflare</h2><span class="hck-r2-pill <?php echo !empty($cf_status['completed_at']) ? 'is-active' : 'is-idle'; ?>"><?php echo !empty($cf_status['completed_at']) ? 'Infrastructure provisioned' : 'Setup required'; ?></span></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted">Connect the existing Cloudflare account and provision the Worker, D1 database, private R2 bucket and Queue consumers. Your Cloudflare token is encrypted in WordPress and never sent to customer or agent browsers.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
            <input type="hidden" name="action" value="hck_cf_save_cloudflare_account"><?php wp_nonce_field('hck_cf_save_cloudflare_account'); ?>
            <div class="hck-admin-field-row">
                <div class="hck-admin-field"><label for="hckCfAccountId">Cloudflare Account ID</label><input id="hckCfAccountId" class="hck-admin-input-full" name="account_id" required value="<?php echo esc_attr($cf_account); ?>" autocomplete="off"></div>
                <div class="hck-admin-field"><label for="hckCfApiToken">Scoped Cloudflare API token</label><input id="hckCfApiToken" class="hck-admin-input-full" name="cloudflare_token" type="password" autocomplete="new-password" placeholder="<?php echo $cf_token_saved ? 'Saved securely — leave blank to keep current token' : 'Paste scoped API token'; ?>"><small><?php echo $cf_token_saved ? 'A token is already saved. Enter a new token only when rotating it.' : 'Create a token scoped to this account with Account Read, D1 Read + D1 Write, R2 Read/Write, Queues Read/Write and Workers Scripts Read/Write.'; ?></small></div>
            </div>
            <h3 style="margin:18px 0 8px">Existing resource names</h3>
            <p class="hck-muted">These defaults match the existing HCK Cloudflare resources. Keep them unchanged to reuse those resources.</p>
            <div class="hck-admin-field-row">
                <div class="hck-admin-field"><label>D1 database</label><input class="hck-admin-input-full" name="database_name" required value="<?php echo esc_attr($cf_names['database_name']); ?>"></div>
                <div class="hck-admin-field"><label>Private R2 bucket</label><input class="hck-admin-input-full" name="bucket_name" required value="<?php echo esc_attr($cf_names['bucket_name']); ?>"></div>
                <div class="hck-admin-field"><label>Primary Queue</label><input class="hck-admin-input-full" name="queue_name" required value="<?php echo esc_attr($cf_names['queue_name']); ?>"></div>
                <div class="hck-admin-field"><label>Dead-letter Queue</label><input class="hck-admin-input-full" name="dead_letter_queue_name" required value="<?php echo esc_attr($cf_names['dead_letter_queue_name']); ?>"></div>
                <div class="hc-admin-field"><label>Worker name</label><input class="hck-admin-input-full" name="worker_name" required value="<?php echo esc_attr($cf_names['worker_name']); ?>"></div>
            </div>
            <div class="hck-admin-form-actions"><button type="submit" class="hck-admin-btn hck-admin-btn-primary"><i class="fas fa-lock"></i> Save Cloudflare connection</button></div>
        </form>
        <div class="hck-r2-status-grid" style="margin-top:16px">
            <div><small>Worker URL</small><strong style="overflow-wrap:anywhere"><?php echo $cf_worker_url ? esc_html($cf_worker_url) : 'Not deployed'; ?></strong></div>
            <div><small>Cloudflare API token</small><strong><?php echo $cf_token_saved ? 'Encrypted and saved' : 'Not saved'; ?></strong></div>
            <div><small>Worker API secret</small><strong><?php echo $cf_secret_saved ? 'Encrypted and saved' : 'Not configured'; ?></strong></div>
            <div><small>Last successful provisioning</small><strong><?php echo !empty($cf_status['completed_at']) ? esc_html($cf_status['completed_at']) : 'Not recorded'; ?></strong></div>
            <div><small>D1 regional read replication</small><strong id="hckCfReplicaMode"><?php echo esc_html((string)($cf_status['read_replication'] ?? 'not verified')); ?></strong></div>
            <div><small>Last D1 transcript read route</small><strong id="hckCfReadRoute"><?php echo !empty($cf_last_read['served_by_primary']) ? 'Primary' : (!empty($cf_last_read['served_by_region']) ? esc_html($cf_last_read['served_by_region']) : 'Not tested'); ?></strong></div>
        </div>
        <div class="hck-r2-actions" style="margin-top:14px">
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfProvision" <?php disabled(!$cf_account || !$cf_token_saved); ?>><i class="fas fa-wand-magic-sparkles"></i> Verify, provision and deploy Worker</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfHealth"><i class="fas fa-heart-pulse"></i> Test Worker / D1 / R2 / Queue</button>
            <span id="hckCfProvisionResult" class="hck-muted" role="status" aria-live="polite"></span>
        </div>
        <p class="hck-r2-help">Provisioning is idempotent: it reuses matching resources and does not delete existing data. It will stop rather than replace a Queue consumer owned by another Worker. D1 regional read replication is requested automatically; the Worker uses D1 Sessions and bookmarks for sequential consistency. The reported read route shows whether Cloudflare actually served the request from a replica or primary.</p>
        <?php if (!empty($cf_status['read_replication_warning'])): ?><p class="hck-r2-warning"><?php echo esc_html($cf_status['read_replication_warning']); ?> The Worker remains safe on the primary; check that your Cloudflare token has D1 Write permission and run provisioning again.</p><?php endif; ?>
    </div>
</div>

<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-database"></i> Live support data · shadow migration</h2><span class="hck-r2-pill <?php echo $cf_sync_enabled ? 'is-active' : 'is-idle'; ?>"><?php echo $cf_sync_enabled ? 'Shadow sync enabled' : 'Not started'; ?></span></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted">This phase copies separate HelpCenter and HCK record types into D1 and mirrors later changes through a durable MySQL outbox. WordPress/MySQL remains the live source of truth while we reconcile counts. Agent accounts, passwords, capabilities and availability remain in WordPress.</p>
        <div class="hck-r2-warning"><i class="fas fa-shield-halved"></i><span><strong>This does not switch customer traffic to Cloudflare yet.</strong> It is a safe mirror/backfill stage. Do not disable MySQL, remove tables or change the existing WordPress database.</span></div>
        <div class="hck-r2-status-grid" style="margin-top:14px">
            <div><small>Migration state</small><strong id="hckCfLiveState"><?php echo esc_html(ucwords(str_replace('_',' ',(string)($cf_live_state['status']??'not started')))); ?></strong></div>
            <div><small>Current record type</small><strong id="hckCfLiveCurrent"><?php echo esc_html((string)($cf_live_state['current']??'—')); ?></strong></div>
            <div><small>Backfilled records</small><strong id="hckCfLiveSent"><?php echo number_format_i18n((int)($cf_live_state['sent']??0)); ?></strong></div>
            <div><small>Pending outbox events</small><strong id="hckCfLivePending">—</strong></div>
            <div><small>Agent transcript read pilot</small><strong id="hckCfLiveReadMode"><?php echo $cf_reads_enabled ? 'Cloudflare D1 pilot active' : 'MySQL'; ?></strong></div>
        </div>
        <?php if ($cf_last_error !== ''): ?><p class="hck-r2-live-result" id="hckCfLiveError"><?php echo esc_html($cf_last_error); ?></p><?php else: ?><p class="hck-r2-live-result" id="hckCfLiveError" role="status" aria-live="polite"></p><?php endif; ?>
        <div class="hck-r2-actions">
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfLiveStart" <?php disabled(!$cf_worker_url || !$cf_secret_saved); ?>><i class="fas fa-play"></i> Start / resume shadow migration</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveBatch"><i class="fas fa-forward"></i> Run next batch</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveFlush"><i class="fas fa-cloud-arrow-up"></i> Flush pending updates</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveVerify"><i class="fas fa-scale-balanced"></i> Verify counts + sample checksums</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-primary" id="hckCfLiveEnableReads" <?php disabled(!$cf_sync_enabled || $cf_reads_enabled); ?>><i class="fas fa-cloud-arrow-down"></i> Enable D1 transcript reads</button>
            <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckCfLiveDisableReads" <?php disabled(!$cf_reads_enabled); ?>><i class="fas fa-database"></i> Revert transcript reads to MySQL</button>
        </div>
        <div id="hckCfLiveRecordCount" class="hck-r2-last-batch" aria-live="polite">Checking Cloudflare mirror count…</div>
        <div id="hckCfLiveParity" class="hck-r2-last-batch" aria-live="polite"></div>
        <p class="hck-r2-help">The migration is resumable and runs in small batches. Keep reliable WP-Cron/server cron enabled so outbox delivery and backfill continue. Parity checks compare per-type row counts and the latest three sampled payload checksums per type. This is a controlled pilot, not a full all-row audit or a migration of customer pages, attachments, AI context or WordPress users.</p>
    </div>
</div>

<script id="hck-cloudflare-infrastructure-ui">
(function(){
    var ajax=(window.hckData&&window.hckData.ajaxUrl)||'<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce=(window.hckData&&window.hckData.nonce)||'';
    var $=function(id){return document.getElementById(id);};
    function request(action,extra,requestNonce){
        var fd=new FormData();fd.append('action',action);
        if(requestNonce!==false)fd.append('nonce',typeof requestNonce==='string'?requestNonce:nonce);
        Object.keys(extra||{}).forEach(function(k){fd.append(k,extra[k]);});
        return fetch(ajax,{method:'POST',credentials:'same-origin',cache:'no-store',body:fd}).then(function(response){
            return response.text().then(function(raw){
                return {
                    ok:!!response.ok,
                    status:Number(response.status||0),
                    contentType:(response.headers.get('content-type')||'unknown response type').split(';')[0].toLowerCase(),
                    body:String(raw||'').trim()
                };
            });
        }).catch(function(){
            throw new Error('The browser could not reach WordPress admin-ajax.php for "'+action+'". Check the site connection and any firewall/CDN rule protecting admin-ajax.php.');
        });
    }
    function decodeResponse(action,result){
        var body=result.body,status=result.status,contentType=result.contentType;
        if(body==='-1')return {nonceRejected:true};
        if(body==='0'){
            throw new Error('WordPress did not find the AJAX handler for "'+action+'" (HTTP '+status+'). The HCK Cloudflare handler may not have loaded. Check for a plugin/PHP loading error.');
        }
        var payload=null;
        try{payload=body?JSON.parse(body):null;}catch(parseError){}
        if(result.ok&&payload&&payload.success===true)return {data:payload.data||{}};
        var data=payload&&payload.data?payload.data:{};
        var message=data&&typeof data.message==='string'?data.message.trim():'';
        var code=data&&typeof data.code==='string'?data.code.trim():'';
        var prefix='WordPress AJAX action "'+action+'" failed';
        if(message){
            throw new Error(prefix+' (HTTP '+status+')'+(code?' ['+code+']':'')+': '+message);
        }
        if(!payload||typeof payload!=='object'){
            if(status===401||status===403){
                throw new Error(prefix+' (HTTP '+status+'). WordPress, the admin session or a security/firewall layer rejected the request. Reload the page; if it repeats, check security and server logs.');
            }
            throw new Error(prefix+' returned a non-JSON response (HTTP '+status+', '+contentType+'). This points to a WordPress/PHP/server response or a rule blocking admin-ajax.php, not a confirmed Cloudflare API error. Check the WordPress/PHP error log.');
        }
        throw new Error(prefix+' (HTTP '+status+')'+(code?' ['+code+']':'')+': WordPress returned an error without a message. The failure is in the AJAX response path; Cloudflare itself has not been identified as the cause.');
    }
    function refreshNonce(){
        return request('hck_cf_refresh_nonce',{},false).then(function(result){
            var payload=null;
            try{payload=result.body?JSON.parse(result.body):null;}catch(parseError){}
            var data=payload&&payload.data?payload.data:{};
            if(!result.ok||!payload||payload.success!==true||typeof data.nonce!=='string'||!data.nonce){
                var message=data&&typeof data.message==='string'?data.message.trim():'';
                throw new Error('WordPress could not issue a fresh security nonce (HTTP '+result.status+'). '+(message?message+' ':'')+'Confirm that you are still logged in as an administrator and that a security plugin or firewall is not blocking admin-ajax.php.');
            }
            nonce=data.nonce;
            if(window.hckData)window.hckData.nonce=nonce;
            return nonce;
        });
    }
    function call(action,extra){
        return request(action,extra,nonce).then(function(result){
            var decoded=decodeResponse(action,result);
            if(!decoded.nonceRejected)return decoded.data;
            return refreshNonce().then(function(){
                return request(action,extra,nonce).then(function(retryResult){
                    var retried=decodeResponse(action,retryResult);
                    if(retried.nonceRejected){
                        throw new Error('WordPress rejected the request nonce again after a fresh nonce was issued. Your administrator session, page cache or a security/firewall rule may be interfering. No Cloudflare change was confirmed.');
                    }
                    return retried.data;
                });
            });
        });
    }
    function setResult(id,message,error){var el=$(id);if(!el)return;el.textContent=message||'';el.style.color=error?'#b42318':'';}
    function busy(button,on){if(button){button.disabled=!!on;button.dataset.busy=on?'1':'0';}}
    function showLive(data){
        var state=data.state||{},worker=data.worker||{};
        if($('hckCfLiveState'))$('hckCfLiveState').textContent=String(state.status||'not started').replace(/_/g,' ');
        if($('hckCfLiveCurrent'))$('hckCfLiveCurrent').textContent=state.current||'—';
        if($('hckCfLiveSent'))$('hckCfLiveSent').textContent=Number(state.sent||0).toLocaleString();
        if($('hckCfLivePending'))$('hckCfLivePending').textContent=Number(data.pending_outbox||0).toLocaleString();
        var reads=!!data.reads_enabled;
        if($('hckCfLiveReadMode'))$('hckCfLiveReadMode').textContent=reads?'Cloudflare D1 pilot active':'MySQL';
        if($('hckCfReplicaMode'))$('hckCfReplicaMode').textContent=String(data.read_replication||'not verified');
        var route=data.last_read_route||{};
        if($('hckCfReadRoute'))$('hckCfReadRoute').textContent=route.served_by_primary?'Primary':(route.served_by_region||'Not tested');
        if($('hckCfLiveEnableReads'))$('hckCfLiveEnableReads').disabled=reads||String(state.status||'')!=='complete';
        if($('hckCfLiveDisableReads'))$('hckCfLiveDisableReads').disabled=!reads;
        if($('hckCfLiveRecordCount')&&worker.total_records!==undefined)$('hckCfLiveRecordCount').textContent='Cloudflare currently holds '+Number(worker.total_records||0).toLocaleString()+' live mirror records.';
    }
    function run(button,action,successText,id){
        if(!button||button.dataset.busy==='1')return;
        busy(button,true);setResult(id,'Working…',false);
        call(action).then(function(data){
            setResult(id,(data.message||successText||'Completed.')+(data.result&&data.result.entity?' · '+data.result.entity:'')+(data.result&&data.result.sent!==undefined?' · '+data.result.sent+' records sent':''),false);
            if(data.state){showLive({state:data.state});}
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult(id,e.message||'Request failed.',true);}).finally(function(){busy(button,false);});
    }
    var provision=$('hckCfProvision'),health=$('hckCfHealth');
    if(provision)provision.addEventListener('click',function(){
        busy(provision,true);setResult('hckCfProvisionResult','Verifying token and provisioning Cloudflare resources…',false);
        call('hck_cf_auto_provision').then(function(data){
            var details=data.details||{};
            var replicaNote=details.read_replication==='auto'
                ? ' D1 regional read replication: auto (verified).'
                : ' D1 replica mode not verified; primary reads remain available. '+(details.read_replication_warning||'Check D1 Write/Edit token permission and run provisioning again.');
            setResult('hckCfProvisionResult',data.message+' Worker: '+(details.worker_url||'deployed')+'.'+replicaNote,details.read_replication!=='auto');
            if($('hckCfLiveStart'))$('hckCfLiveStart').disabled=false;
            if($('hckCfLiveBatch'))$('hckCfLiveBatch').disabled=false;
            if($('hckCfLiveFlush'))$('hckCfLiveFlush').disabled=false;
            if($('hckCfLiveVerify'))$('hckCfLiveVerify').disabled=false;
            return call('hck_cf_live_status').then(showLive).catch(function(e){setResult('hckCfProvisionResult','Worker provisioned, but live D1 status failed: '+e.message,true);});
        }).catch(function(e){setResult('hckCfProvisionResult',e.message||'Provisioning failed.',true);}).finally(function(){busy(provision,false);});
    });
    if(health)health.addEventListener('click',function(){
        busy(health,true);setResult('hckCfProvisionResult','Running health checks…',false);
        call('hck_cf_health_check').then(function(data){setResult('hckCfProvisionResult',data.message||'Worker, D1, R2 and Queue checks passed.',false);}).catch(function(e){setResult('hckCfProvisionResult',e.message||'Health check failed.',true);}).finally(function(){busy(health,false);});
    });
    if($('hckCfLiveStart'))$('hckCfLiveStart').addEventListener('click',function(){run(this,'hck_cf_live_migrate_start','Shadow migration started.','hckCfLiveError');});
    if($('hckCfLiveBatch'))$('hckCfLiveBatch').addEventListener('click',function(){run(this,'hck_cf_live_migrate_batch','Migration batch completed.','hckCfLiveError');});
    if($('hckCfLiveFlush'))$('hckCfLiveFlush').addEventListener('click',function(){run(this,'hck_cf_live_flush','Outbox flushed.','hckCfLiveError');});
    if($('hckCfLiveEnableReads'))$('hckCfLiveEnableReads').addEventListener('click',function(){
        var button=this;
        if(!window.confirm('Enable Cloudflare D1 for agent transcript pages in HelpCenter and HCK? WordPress still checks ticket access first; reads fall back to MySQL when D1 is unavailable or the ticket has pending mirror writes.'))return;
        busy(button,true);setResult('hckCfLiveError','Checking migration parity before enabling D1 reads…',false);
        call('hck_cf_live_enable_reads').then(function(data){
            setResult('hckCfLiveError',data.message||'Cloudflare transcript reads enabled.',false);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Could not enable D1 reads.',true);}).finally(function(){busy(button,false);});
    });
    if($('hckCfLiveDisableReads'))$('hckCfLiveDisableReads').addEventListener('click',function(){
        var button=this;
        if(!window.confirm('Revert HelpCenter and HCK agent transcript reads to WordPress/MySQL?'))return;
        busy(button,true);setResult('hckCfLiveError','Reverting transcript reads to MySQL…',false);
        call('hck_cf_live_disable_reads').then(function(data){
            setResult('hckCfLiveError',data.message||'MySQL reads restored.',false);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Could not revert to MySQL.',true);}).finally(function(){busy(button,false);});
    });
    if($('hckCfLiveVerify'))$('hckCfLiveVerify').addEventListener('click',function(){
        busy(this,true);setResult('hckCfLiveError','Comparing per-type record counts and latest sample checksums…',false);
        call('hck_cf_live_verify').then(function(data){
            var result=data.result||{},rows=result.comparison||{},out=[];
            Object.keys(rows).forEach(function(k){var item=rows[k],countOK=!!item.count_matches,sampleOK=item.sample_matches===null||item.sample_matches===undefined||!!item.sample_matches;out.push(k+': MySQL '+item.mysql+' / D1 '+item.cloudflare+(countOK?' counts ✓':' count mismatch')+(sampleOK?' · sample ✓':' · sample mismatch'));});
            if($('hckCfLiveParity'))$('hckCfLiveParity').textContent=out.join(' · ')+' | Pending outbox: '+Number(result.pending_outbox||0);
            setResult('hckCfLiveError',data.message||'Verification complete.',!result.matches);
            return call('hck_cf_live_status').then(showLive).catch(function(){});
        }).catch(function(e){setResult('hckCfLiveError',e.message||'Parity verification failed.',true);}).finally(function(){busy(this,false);}.bind(this));
    });
    if(window.hckData&&nonce)call('hck_cf_live_status').then(showLive).catch(function(){});
})();
</script>
<?php endif; ?>

<style>.hck-settings-workspace-nav{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}.hck-settings-workspace-nav a{display:inline-flex;padding:9px 13px;border:1px solid #e2e7f0;border-radius:9px;background:#fff;color:#475467;text-decoration:none;font-size:12px;font-weight:650}.hck-settings-workspace-nav a.is-active{background:#29265f;border-color:#29265f;color:#fff}.hck-settings-workspace-intro{margin:0 0 18px}.hck-settings-workspace-intro h2{margin:0 0 5px;font-size:21px}.hck-settings-workspace-intro p{margin:0;color:#778196;font-size:12px}</style>
