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

// Local HCK attachments need a server-level deny rule on Nginx because
// Nginx does not read the .htaccess file HCK creates in the upload directory.
$hck_server_software = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
$hck_nginx_local_warning = ($r2mode === 'local' && strpos($hck_server_software, 'nginx') !== false);
$hck_upload_location = wp_upload_dir();
$hck_upload_url_path = !empty($hck_upload_location['baseurl'])
    ? wp_parse_url($hck_upload_location['baseurl'], PHP_URL_PATH)
    : '/wp-content/uploads';
if (!is_string($hck_upload_url_path) || $hck_upload_url_path === '') $hck_upload_url_path = '/wp-content/uploads';
$hck_private_upload_url_path = '/' . trim($hck_upload_url_path, '/') . '/hck-tickets/';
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
            <?php if ($hck_nginx_local_warning): ?>
            <div class="hck-r2-warning hck-r2-warning-security" role="alert" aria-live="polite">
                <i class="fas fa-shield-alt"></i>
                <span><strong>Additional Nginx protection required.</strong> This server reports Nginx while HCK local file storage is active. Nginx ignores the .htaccess protection file. Confirm this deny rule exists in the HTTPS server block before accepting private ticket attachments:
                    <pre><code>location ^~ <?php echo esc_html($hck_private_upload_url_path); ?> {
    deny all;
    return 404;
}</code></pre>
                    Without that server-level rule, direct file URLs may bypass HCK's permission-checked download route. The plugin cannot edit or reload the Nginx configuration for you.
                </span>
            </div>
            <script>
            (function() {
                var message = 'Nginx detected with HCK local storage. Confirm the deny rule for <?php echo esc_js($hck_private_upload_url_path); ?> so direct file URLs cannot bypass ticket permissions.';
                function announce() {
                    if (typeof window.hcAdminToast === 'function') window.hcAdminToast(message, 'warning');
                }
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', announce, { once: true });
                else announce();
            })();
            </script>
            <?php endif; ?>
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
