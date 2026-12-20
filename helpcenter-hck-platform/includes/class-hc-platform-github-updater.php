<?php
/**
 * GitHub Releases updater for HelpCenter + HCK Support Platform.
 *
 * The repository is public, so no GitHub token is stored in WordPress.
 * Updates are installed by WordPress' normal plugin upgrader. A SHA-256
 * sidecar asset is required and verified before WordPress unpacks the ZIP.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('HC_Platform_GitHub_Updater', false)) {
    final class HC_Platform_GitHub_Updater
    {
        const OWNER = 'Thegowda0';
        const REPOSITORY = 'helpcenter-hck-platform';
        const SLUG = 'helpcenter-hck-platform';
        const RELEASE_CACHE = 'hc_platform_github_release_v1';
        const CACHE_TTL = 21600; // Six hours.

        private $plugin_file;
        private $plugin_basename;
        private $version;

        public function __construct($plugin_file, $version)
        {
            $this->plugin_file = $plugin_file;
            $this->plugin_basename = plugin_basename($plugin_file);
            $this->version = (string) $version;

            add_filter('pre_set_site_transient_update_plugins', array($this, 'inject_update'));
            add_filter('plugins_api', array($this, 'plugin_information'), 20, 3);
            add_filter('upgrader_pre_download', array($this, 'download_and_verify'), 10, 4);
            add_action('upgrader_process_complete', array($this, 'clear_release_cache'), 10, 2);
            add_filter('auto_update_plugin', array($this, 'allow_auto_update'), 10, 2);
            add_filter('plugin_action_links_' . $this->plugin_basename, array($this, 'add_plugin_links'));
            add_action('admin_menu', array($this, 'register_settings_page'));
            add_action('admin_post_hc_platform_save_update_settings', array($this, 'save_settings'));
            add_action('admin_post_hc_platform_check_updates', array($this, 'force_check'));
        }

        /**
         * Retrieve the newest published GitHub release and its checksum asset.
         * The checksum file is mandatory: without it, the release is not offered.
         *
         * @param bool $force Ignore the cached response.
         * @return array|WP_Error
         */
        private function get_release($force = false)
        {
            if (!$force) {
                $cached = get_site_transient(self::RELEASE_CACHE);
                if (is_array($cached) && !empty($cached['version']) && !empty($cached['package']) && !empty($cached['sha256'])) {
                    return $cached;
                }
            }

            $api_url = 'https://api.github.com/repos/' . self::OWNER . '/' . self::REPOSITORY . '/releases/latest';
            $response = wp_remote_get($api_url, array(
                'timeout'     => 15,
                'redirection' => 3,
                'headers'     => array(
                    'Accept'     => 'application/vnd.github+json',
                    'User-Agent' => 'HelpCenter-HCK-WordPress-Updater',
                    'X-GitHub-Api-Version' => '2022-11-28',
                ),
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $status = (int) wp_remote_retrieve_response_code($response);
            if ($status !== 200) {
                return new WP_Error('hc_platform_github_api', 'GitHub release lookup returned HTTP ' . $status . '.');
            }

            $release = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($release) || empty($release['tag_name']) || empty($release['assets']) || !is_array($release['assets'])) {
                return new WP_Error('hc_platform_github_release_invalid', 'GitHub did not return a valid HelpCenter platform release.');
            }

            $tag = (string) $release['tag_name'];
            $version = ltrim($tag, 'vV');
            if ($version === '' || !preg_match('/^[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version)) {
                return new WP_Error('hc_platform_github_version', 'The GitHub release tag does not contain a valid plugin version.');
            }

            $zip_name = self::SLUG . '-' . $version . '.zip';
            $checksum_name = $zip_name . '.sha256';
            $zip_asset = null;
            $checksum_asset = null;

            foreach ($release['assets'] as $asset) {
                if (!is_array($asset) || empty($asset['name']) || empty($asset['browser_download_url'])) {
                    continue;
                }
                if ($asset['name'] === $zip_name) {
                    $zip_asset = $asset;
                } elseif ($asset['name'] === $checksum_name) {
                    $checksum_asset = $asset;
                }
            }

            if (!$zip_asset || !$checksum_asset) {
                return new WP_Error('hc_platform_release_assets', 'The GitHub release is missing the plugin ZIP or its SHA-256 checksum file.');
            }

            $checksum_response = wp_remote_get(esc_url_raw($checksum_asset['browser_download_url']), array(
                'timeout'     => 15,
                'redirection' => 5,
                'headers'     => array('User-Agent' => 'HelpCenter-HCK-WordPress-Updater'),
            ));
            if (is_wp_error($checksum_response) || (int) wp_remote_retrieve_response_code($checksum_response) !== 200) {
                return new WP_Error('hc_platform_checksum_unavailable', 'The release checksum could not be retrieved. Update has been blocked.');
            }

            $checksum_text = trim((string) wp_remote_retrieve_body($checksum_response));
            if (!preg_match('/\b([a-f0-9]{64})\b/i', $checksum_text, $matches)) {
                return new WP_Error('hc_platform_checksum_invalid', 'The release checksum file is not valid. Update has been blocked.');
            }

            $data = array(
                'tag'          => $tag,
                'version'      => $version,
                'package'      => esc_url_raw($zip_asset['browser_download_url']),
                'sha256'       => strtolower($matches[1]),
                'url'          => !empty($release['html_url']) ? esc_url_raw($release['html_url']) : 'https://github.com/' . self::OWNER . '/' . self::REPOSITORY,
                'name'         => !empty($release['name']) ? sanitize_text_field($release['name']) : 'HelpCenter + HCK Support Platform ' . $version,
                'body'         => isset($release['body']) ? (string) $release['body'] : '',
                'published_at' => isset($release['published_at']) ? sanitize_text_field($release['published_at']) : '',
            );

            set_site_transient(self::RELEASE_CACHE, $data, self::CACHE_TTL);
            return $data;
        }

        /** Add this plugin to WordPress' normal plugin update transient. */
        public function inject_update($transient)
        {
            if (!is_object($transient)) {
                $transient = new stdClass();
            }
            if (empty($transient->response) || !is_array($transient->response)) {
                $transient->response = array();
            }

            $release = $this->get_release();
            if (is_wp_error($release)) {
                return $transient;
            }

            if (version_compare($release['version'], $this->version, '>')) {
                $update = new stdClass();
                $update->id = 'https://github.com/' . self::OWNER . '/' . self::REPOSITORY;
                $update->slug = self::SLUG;
                $update->plugin = $this->plugin_basename;
                $update->new_version = $release['version'];
                $update->url = $release['url'];
                $update->package = $release['package'];
                $update->icons = array();
                $update->banners = array();
                $update->sections = array(
                    'description' => 'HelpCenter knowledge base, human support workspace, and HCK Ticket system.',
                    'changelog'   => nl2br(esc_html($release['body'])),
                );
                $transient->response[$this->plugin_basename] = $update;
            } elseif (isset($transient->response[$this->plugin_basename])) {
                $existing = $transient->response[$this->plugin_basename];
                if (isset($existing->id) && $existing->id === 'https://github.com/' . self::OWNER . '/' . self::REPOSITORY) {
                    unset($transient->response[$this->plugin_basename]);
                }
            }

            return $transient;
        }

        /** Supply the details modal from the matching GitHub release. */
        public function plugin_information($result, $action, $args)
        {
            if ($action !== 'plugin_information' || !is_object($args) || empty($args->slug) || $args->slug !== self::SLUG) {
                return $result;
            }

            $release = $this->get_release();
            if (is_wp_error($release)) {
                return $result;
            }

            $info = new stdClass();
            $info->name = 'HelpCenter + HCK Support Platform';
            $info->slug = self::SLUG;
            $info->version = $release['version'];
            $info->author = 'Thegowda0';
            $info->homepage = $release['url'];
            $info->requires = '6.4';
            $info->requires_php = '8.2';
            $info->download_link = $release['package'];
            $info->sections = array(
                'description' => '<p>Standalone HelpCenter and HCK support platform.</p>',
                'changelog'   => '<pre>' . esc_html($release['body']) . '</pre>',
            );

            return $info;
        }

        /**
         * Download and verify the exact GitHub asset before WordPress unpacks it.
         * A missing/mismatched hash blocks the update (fail closed).
         */
        public function download_and_verify($reply, $package, $upgrader, $hook_extra)
        {
            if (!is_array($hook_extra) || ($hook_extra['type'] ?? '') !== 'plugin' || ($hook_extra['plugin'] ?? '') !== $this->plugin_basename) {
                return $reply;
            }

            $release = $this->get_release();
            if (is_wp_error($release) || !hash_equals($release['package'], (string) $package)) {
                return new WP_Error('hc_platform_release_changed', 'The GitHub release changed during the update check. Refresh the Plugins page and try again.');
            }

            if (!function_exists('download_url')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $download = download_url($package, 300);
            if (is_wp_error($download)) {
                return $download;
            }

            $actual = hash_file('sha256', $download);
            if (!is_string($actual) || !hash_equals($release['sha256'], strtolower($actual))) {
                @unlink($download);
                return new WP_Error('hc_platform_checksum_mismatch', 'The downloaded plugin ZIP failed SHA-256 verification. The existing plugin has not been replaced.');
            }

            return $download;
        }

        /** Allow WordPress automatic updates when the administrator leaves them enabled. */
        public function allow_auto_update($update, $item)
        {
            if (is_object($item) && isset($item->plugin) && $item->plugin === $this->plugin_basename) {
                return (bool) get_option('hc_platform_auto_updates', true);
            }
            return $update;
        }

        public function clear_release_cache($upgrader, $options)
        {
            if (!is_array($options) || ($options['type'] ?? '') !== 'plugin') {
                return;
            }
            $plugins = isset($options['plugins']) && is_array($options['plugins']) ? $options['plugins'] : array();
            if (isset($options['plugin'])) {
                $plugins[] = $options['plugin'];
            }
            if (in_array($this->plugin_basename, $plugins, true)) {
                delete_site_transient(self::RELEASE_CACHE);
            }
        }

        public function add_plugin_links($links)
        {
            if (!is_array($links)) {
                $links = array();
            }
            $links[] = '<a href="' . esc_url(admin_url('tools.php?page=hc-platform-updates')) . '">Update settings</a>';
            return $links;
        }

        public function register_settings_page()
        {
            add_management_page(
                'HelpCenter Platform Updates',
                'HelpCenter Platform Updates',
                'manage_options',
                'hc-platform-updates',
                array($this, 'render_settings_page')
            );
        }

        public function render_settings_page()
        {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to manage plugin updates.', 'helpcenter-hck-platform'));
            }

            $auto_updates = (bool) get_option('hc_platform_auto_updates', true);
            $release = $this->get_release();
            ?>
            <div class="wrap">
                <h1>HelpCenter + HCK Platform Updates</h1>
                <p>Updates are delivered through GitHub Releases and installed by the normal WordPress plugin updater.</p>
                <table class="widefat striped" style="max-width:760px">
                    <tbody>
                        <tr><th scope="row">Installed version</th><td><?php echo esc_html($this->version); ?></td></tr>
                        <tr><th scope="row">Latest published version</th><td><?php echo is_wp_error($release) ? esc_html($release->get_error_message()) : esc_html($release['version']); ?></td></tr>
                        <tr><th scope="row">Update source</th><td><a href="https://github.com/<?php echo esc_attr(self::OWNER . '/' . self::REPOSITORY); ?>/releases" target="_blank" rel="noopener">GitHub Releases</a></td></tr>
                    </tbody>
                </table>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:20px">
                    <?php wp_nonce_field('hc_platform_save_update_settings'); ?>
                    <input type="hidden" name="action" value="hc_platform_save_update_settings">
                    <label>
                        <input type="checkbox" name="auto_updates" value="1" <?php checked($auto_updates); ?>>
                        Automatically install published stable releases when WordPress runs its plugin update check.
                    </label>
                    <p class="description">Turn this off to review and install updates manually from Dashboard → Updates or Plugins.</p>
                    <?php submit_button('Save update preference'); ?>
                </form>

                <p>
                    <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=hc_platform_check_updates'), 'hc_platform_check_updates')); ?>">Check GitHub for updates now</a>
                    <a class="button" href="<?php echo esc_url(admin_url('update-core.php')); ?>">Open WordPress Updates</a>
                </p>
            </div>
            <?php
        }

        public function save_settings()
        {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('Unauthorized.', 'helpcenter-hck-platform'), 403);
            }
            check_admin_referer('hc_platform_save_update_settings');
            update_option('hc_platform_auto_updates', isset($_POST['auto_updates']) && (string) wp_unslash($_POST['auto_updates']) === '1', false);
            wp_safe_redirect(add_query_arg('settings-updated', '1', admin_url('tools.php?page=hc-platform-updates')));
            exit;
        }

        public function force_check()
        {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('Unauthorized.', 'helpcenter-hck-platform'), 403);
            }
            check_admin_referer('hc_platform_check_updates');
            delete_site_transient(self::RELEASE_CACHE);
            delete_site_transient('update_plugins');
            if (function_exists('wp_update_plugins')) {
                wp_update_plugins();
            }
            wp_safe_redirect(admin_url('tools.php?page=hc-platform-updates'));
            exit;
        }
    }
}
