<?php
if (!defined('ABSPATH')) exit;

$s = hck_get_all_settings();
$hck_settings_section = isset($hcops_hck_settings_section) ? sanitize_key($hcops_hck_settings_section) : sanitize_key(get_query_var('hck_settings_section') ?: 'general');
$hck_settings_sections = array('all'=>'General Support Configuration','general'=>'General & Branding','categories'=>'Ticket Categories','identity'=>'Ticket Identity','email'=>'Email & Notifications','automation'=>'Automation & Lifecycle','attachments'=>'Attachments');
if (!isset($hck_settings_sections[$hck_settings_section])) $hck_settings_section = 'general';
$categories_value = hck_get_setting('hck_ticket_categories', 'General, Order, Technical, Billing');
if (stripos($categories_value, 'helpcenter') === false) $categories_value = trim($categories_value, ' ,') . ', HelpCenter';
?>

<?php if (empty($hcops_hck_embed)): ?>
<div class="hck-settings-workspace-nav"><a href="<?php echo esc_url(hck_admin_url('section/settings/')); ?>">All settings</a><?php foreach ($hck_settings_sections as $key=>$label): ?><a class="<?php echo $hck_settings_section === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(hck_admin_url('settings/' . $key . '/')); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></div><div class="hck-settings-workspace-intro"><h2><?php echo esc_html($hck_settings_sections[$hck_settings_section]); ?></h2><p>Changes are saved only for this configuration area. Other ticket settings remain untouched.</p></div>
<?php endif; ?>
<?php if (!in_array($hck_settings_section, array('email'), true)): ?>
<div class="hck-admin-card">
    <div class="hck-admin-card-head"><h2><i class="fas fa-cog"></i> Settings</h2></div>
    <div class="hck-admin-card-body">
        <form id="hckSettingsForm">
            
<?php if (in_array($hck_settings_section, array('categories','all'), true)): ?>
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
<?php if (in_array($hck_settings_section, array('identity','all'), true)): ?>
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
<?php if (in_array($hck_settings_section, array('general','all'), true)): ?>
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
<?php if (in_array($hck_settings_section, array('automation','email','all'), true)): ?>
            <div class="hck-admin-field-group" id="hck-setting-automation">
                <h3>Automation</h3>
                <p class="hck-muted">Automatic HCK ticket assignment is controlled independently in <a href="<?php echo esc_url(home_url('/support-operations/workload/')); ?>">Support Operations → Workload & Assignment</a>. Turning it off keeps new actionable tickets unassigned for manual routing and does not change HelpCenter human-escalation routing.</p>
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
<?php if (in_array($hck_settings_section, array('attachments','all'), true)): ?>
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

<?php if (in_array($hck_settings_section, array('attachments','all'), true)): ?>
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

<?php if ($hck_settings_section === 'email' || (!empty($hcops_hck_embed) && $hck_settings_section === 'all')): ?>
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
                    Each template below lists only the placeholders used by that email's default subject and body. The same placeholders remain supported by custom templates.
                </p>
                
                <?php
                $template_defaults = function_exists('hck_get_default_email_templates') ? hck_get_default_email_templates() : array();
                $template_subject_defaults = function_exists('hck_get_default_email_subjects') ? hck_get_default_email_subjects() : array();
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
                    'email_customer_login_otp' => array('Customer Sign-in Code (OTP)', 'fa-envelope-circle-check', '#4F46E5'),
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
                        $body = isset($template_defaults[$key]) ? $template_defaults[$key] : '';
                    }
                    $shortcode_source = (string) ($template_defaults[$key] ?? '') . ' ' . (string) ($template_subject_defaults[$key] ?? '');
                    preg_match_all('/\{([a-z0-9_]+)\}/i', $shortcode_source, $shortcode_matches);
                    $template_shortcodes = array_values(array_unique(array_map('strtolower', (array) ($shortcode_matches[1] ?? array()))));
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
                        <div class="hck-template-shortcode-reference" style="margin:0 0 14px;padding:10px 12px;border:1px solid #E2E8F0;border-radius:9px;background:#F8FAFC">
                            <strong style="display:block;margin-bottom:6px;color:#475467;font-size:11px">Shortcodes for this email</strong>
                            <?php if ($template_shortcodes): foreach ($template_shortcodes as $shortcode): ?><code style="display:inline-block;margin:2px 4px 2px 0;padding:3px 6px;border-radius:5px;background:#EEF2FF;color:#4338A3">{<?php echo esc_html($shortcode); ?>}</code><?php endforeach; else: ?><small class="hck-muted">No template-specific shortcodes are required.</small><?php endif; ?>
                        </div>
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

<?php
$email_outbox = function_exists('hck_email_outbox_diagnostics') ? hck_email_outbox_diagnostics() : array('available'=>false);
?>
<div class="hck-admin-card" id="hck-email-outbox-health">
    <div class="hck-admin-card-head"><h2><i class="fas fa-paper-plane"></i> Lifecycle email delivery</h2></div>
    <div class="hck-admin-card-body">
        <p class="hck-muted" style="margin:0 0 14px">Ticket creation, assignment, resolution, closure, reopen, merge and reminder emails are saved before delivery. Failed sends retry automatically with backoff. A sent state means the configured mail transport accepted the message, not confirmed inbox delivery.</p>
        <?php if (empty($email_outbox['available'])): ?>
            <div class="hck-email-outbox-warning"><strong>Outbox unavailable.</strong> The database table is missing or not ready. Check the PHP/database error log and reload this page after the schema repair.</div>
        <?php else: ?>
            <div class="hck-email-outbox-metrics">
                <?php foreach (array('pending_count'=>'Pending','ready_count'=>'Ready now','leased_count'=>'In progress','failed_count'=>'Failed','sent_last_24h'=>'Transport accepted · 24h') as $metric=>$label): ?>
                    <div><small><?php echo esc_html($label); ?></small><strong><?php echo (int)($email_outbox[$metric] ?? 0); ?></strong></div>
                <?php endforeach; ?>
            </div>
            <p class="hck-muted" style="font-size:12px;margin:10px 0">Next retry: <?php echo !empty($email_outbox['next_retry_at']) ? esc_html($email_outbox['next_retry_at']) : 'No pending retry'; ?>. <?php
                if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) echo 'WordPress Cron is disabled; configure a real system cron to call wp-cron.php.';
                elseif (!empty($email_outbox['cron_scheduled'])) echo 'WordPress Cron recovery is scheduled once per minute.';
                else echo 'The recurring recovery event is not scheduled; inspect the WordPress Cron configuration.';
                if (function_exists('hck_emails_enabled') && !hck_emails_enabled()) echo ' Email notifications are disabled; queued email rows are paused.';
                ?></p>
            <?php if (!empty($email_outbox['failed_items'])): ?>
                <div style="overflow-x:auto">
                    <table class="widefat striped hck-email-outbox-table">
                        <thead><tr><th>Event</th><th>Recipient</th><th>Attempts</th><th>Last error</th><th>Last attempt</th></tr></thead>
                        <tbody><?php foreach ($email_outbox['failed_items'] as $failed): ?>
                            <tr><td><?php echo esc_html($failed['type']); ?> <small>#<?php echo (int)$failed['id']; ?></small></td><td><?php echo esc_html($failed['recipient']); ?></td><td><?php echo (int)$failed['attempts']; ?>/12</td><td><?php echo esc_html($failed['error_code'] ?: 'mail_failed'); ?></td><td><?php echo esc_html($failed['last_attempt_at']); ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php elseif (!empty($email_outbox['failed_count'])): ?>
                <p class="hck-muted">There are failed rows, but their diagnostic summary could not be read.</p>
            <?php else: ?>
                <p class="hck-muted">No terminal lifecycle email failures are recorded.</p>
            <?php endif; ?>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:14px">
                <button type="button" class="hck-admin-btn hck-admin-btn-outline" id="hckRetryFailedEmails" <?php disabled(empty($email_outbox['failed_count'])); ?>><i class="fas fa-rotate"></i> Retry failed emails (up to 50)</button>
                <span id="hckEmailOutboxMessage" role="status" aria-live="polite" class="hck-muted"></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function(){
    var button=document.getElementById('hckRetryFailedEmails');
    var status=document.getElementById('hckEmailOutboxMessage');
    if(!button||!status)return;
    button.addEventListener('click',function(){
        if(button.disabled)return;
        button.disabled=true;
        var original=button.innerHTML;
        button.innerHTML='<i class="fas fa-spinner fa-spin"></i> Requeueing…';
        var fd=new FormData();
        fd.append('action','hck_email_outbox_retry_failed');
        fd.append('nonce',window.hckData&&window.hckData.nonce?window.hckData.nonce:'');
        fetch(window.hckData&&window.hckData.ajaxUrl?window.hckData.ajaxUrl:'/wp-admin/admin-ajax.php',{method:'POST',credentials:'same-origin',body:fd})
            .then(function(response){return response.json();})
            .then(function(result){
                if(!result||!result.success)throw new Error(result&&result.data&&result.data.message?result.data.message:'Retry request failed.');
                status.textContent=result.data.message||'Failed emails queued again.';
                status.style.color='#067647';
                window.setTimeout(function(){window.location.reload();},900);
            })
            .catch(function(error){
                status.textContent=error.message||'Retry request failed.';
                status.style.color='#B42318';
                button.disabled=false;
                button.innerHTML=original;
            });
    });
})();
</script>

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
            '<div class="hck-preview-container" role="dialog" aria-modal="true" aria-label="Email template preview">' +
                '<div class="hck-preview-header">' +
                    '<div>' +
                        '<div class="hck-preview-label">Email Preview</div>' +
                        '<div class="hck-preview-subject">' + escapeHtml(subject) + '</div>' +
                    '</div>' +
                    '<button type="button" class="hck-preview-close" onclick="document.getElementById(\'hckPreviewModal\').remove()">&times;</button>' +
                '</div>' +
                '<div class="hck-preview-body">' +
                    '<iframe id="hckPreviewFrame" title="Rendered email preview" sandbox="" style="width:100%;height:100%;border:none;background:#F1F5F9;"></iframe>' +
                '</div>' +
            '</div>';
        document.body.appendChild(modal);
        
        var frame = document.getElementById('hckPreviewFrame');
        if (frame) {
            // Keep custom template HTML isolated from the WordPress admin page.
            // The preview renders markup but never executes scripts or inherits admin cookies.
            frame.setAttribute('sandbox', '');
            frame.srcdoc = String(body || '');
        }
        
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


<style>.hck-settings-workspace-nav{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}.hck-settings-workspace-nav a{display:inline-flex;padding:9px 13px;border:1px solid #e2e7f0;border-radius:9px;background:#fff;color:#475467;text-decoration:none;font-size:12px;font-weight:650}.hck-settings-workspace-nav a.is-active{background:#29265f;border-color:#29265f;color:#fff}.hck-settings-workspace-intro{margin:0 0 18px}.hck-settings-workspace-intro h2{margin:0 0 5px;font-size:21px}.hck-settings-workspace-intro p{margin:0;color:#778196;font-size:12px}</style>
