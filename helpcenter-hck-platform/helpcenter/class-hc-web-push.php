<?php
/** HelpCenter Web Push (VAPID + Minishlink WebPush). */
if (!defined('ABSPATH')) exit;

final class HC_Web_Push {
    const OPTION = 'hc_web_push_vapid_keys_v1';
    const TABLE_SUFFIX = 'hc_web_push_subscriptions';
    const VERSION = '1.8.1';
    const OUTBOX_SUFFIX = 'hc_web_push_outbox';
    const TICKET_MAP_SUFFIX = 'hc_web_push_ticket_map';
    const PRESENCE_SUFFIX = 'hc_web_push_presence';
    private static $queued_sends = array();
    private static $send_shutdown_registered = false;
    private static $deferred_shutdown_registered = false;
    private static $last_delivery_data = array();

    public static function register() {
        add_action('init', array(__CLASS__, 'maybe_create_table'), 8);
        self::register_sw_route();
        add_filter('query_vars', array(__CLASS__, 'query_vars'));
        add_action('template_redirect', array(__CLASS__, 'serve_service_worker'), 0);
        add_action('wp_ajax_hc_web_push_subscribe', array(__CLASS__, 'subscribe'));
        add_action('wp_ajax_nopriv_hc_web_push_subscribe', array(__CLASS__, 'subscribe'));
        add_action('wp_ajax_hc_web_push_presence', array(__CLASS__, 'presence'));
        add_action('wp_ajax_nopriv_hc_web_push_presence', array(__CLASS__, 'presence'));
        add_action('wp_ajax_hc_web_push_unsubscribe', array(__CLASS__, 'unsubscribe'));
        add_action('wp_ajax_nopriv_hc_web_push_unsubscribe', array(__CLASS__, 'unsubscribe'));
        add_action('hc_web_push_send_queued', array(__CLASS__, 'run_queued_send'), 10, 1);
        add_action('hc_web_push_flush_outbox', array(__CLASS__, 'flush_outbox'));
        add_action('hc_web_push_cleanup_outbox', array(__CLASS__, 'cleanup_outbox'));
        add_filter('cron_schedules', array(__CLASS__, 'outbox_cron_schedules'));
        add_action('wp_ajax_hc_web_push_generate_keys', array(__CLASS__, 'generate_keys_ajax'));
        add_action('wp_ajax_hc_web_push_install_dependency', array(__CLASS__, 'install_dependency_ajax'));
        add_action('wp_ajax_hc_web_push_test_notification', array(__CLASS__, 'test_notification_ajax'));
        add_action('wp_ajax_hc_web_push_agent_test', array(__CLASS__, 'agent_test_notification_ajax'));
        add_action('wp_ajax_hc_web_push_retry_failed', array(__CLASS__, 'retry_failed_ajax'));
        add_action('wp_footer', array(__CLASS__, 'print_client_bootstrap'), 99);
    }

    public static function table() { global $wpdb; return $wpdb->prefix . self::TABLE_SUFFIX; }
    public static function presence_table() { global $wpdb; return $wpdb->prefix . self::PRESENCE_SUFFIX; }
    public static function ticket_map_table() { global $wpdb; return $wpdb->prefix . self::TICKET_MAP_SUFFIX; }
    public static function outbox_table() { global $wpdb; return $wpdb->prefix . self::OUTBOX_SUFFIX; }
    public static function outbox_cron_schedules($schedules) { $schedules['hc_web_push_minute']=array('interval'=>60,'display'=>'Every minute (HelpCenter push retry)'); return $schedules; }

    public static function maybe_create_table() {
        if (get_option('hc_web_push_db_version') === self::VERSION) {
            // WP-Cron events can be cleared independently of the subscription
            // tables. Repair the delivery and retention schedules on init so
            // a missing minute worker cannot silently strand pending pushes.
            if (!wp_next_scheduled('hc_web_push_flush_outbox')) {
                wp_schedule_event(time()+30, 'hc_web_push_minute', 'hc_web_push_flush_outbox');
            }
            if (!wp_next_scheduled('hc_web_push_cleanup_outbox')) {
                wp_schedule_event(time()+300, 'daily', 'hc_web_push_cleanup_outbox');
            }
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table(); $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            endpoint_hash char(64) NOT NULL,
            endpoint text NOT NULL,
            public_key varchar(255) NOT NULL,
            auth_token varchar(255) NOT NULL,
            content_encoding varchar(32) NOT NULL DEFAULT 'aes128gcm',
            audience_type varchar(20) NOT NULL DEFAULT 'customer',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            visitor_id varchar(96) NOT NULL DEFAULT '',
            ticket_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY endpoint_hash (endpoint_hash),
            KEY audience_user (audience_type,user_id),
            KEY visitor_id (visitor_id),
            KEY ticket_id (ticket_id)
        ) {$charset};";
        dbDelta($sql);
        $presence = self::presence_table();
        $presence_sql = "CREATE TABLE {$presence} (
            endpoint_hash char(64) NOT NULL,
            client_id varchar(64) NOT NULL,
            audience_type varchar(20) NOT NULL DEFAULT 'customer',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            visitor_id varchar(96) NOT NULL DEFAULT '',
            active_ticket_id bigint(20) unsigned NOT NULL DEFAULT 0,
            is_visible tinyint(1) NOT NULL DEFAULT 0,
            last_seen_at datetime NOT NULL,
            PRIMARY KEY  (endpoint_hash,client_id),
            KEY active_ticket (active_ticket_id,is_visible,last_seen_at),
            KEY audience_user (audience_type,user_id)
        ) {$charset};";
        dbDelta($presence_sql);
        // A browser endpoint can follow multiple human-support conversations.
        // Keep its cryptographic subscription separate from ticket associations.
        $ticket_map = self::ticket_map_table();
        $ticket_map_sql = "CREATE TABLE {$ticket_map} (
            endpoint_hash char(64) NOT NULL,
            ticket_id bigint(20) unsigned NOT NULL,
            visitor_id varchar(96) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (endpoint_hash,ticket_id),
            KEY ticket_id (ticket_id),
            KEY visitor_id (visitor_id)
        ) {$charset};";
        dbDelta($ticket_map_sql);
        $outbox = self::outbox_table();
        $outbox_sql = "CREATE TABLE {$outbox} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            notification_key char(64) NOT NULL,
            payload longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            next_attempt_at datetime NOT NULL,
            locked_until datetime NULL,
            claim_token char(36) NULL DEFAULT NULL,
            last_attempt_at datetime NULL,
            last_successful_at datetime NULL,
            last_error_code varchar(80) NOT NULL DEFAULT '',
            last_attempted int(10) unsigned NOT NULL DEFAULT 0,
            last_sent int(10) unsigned NOT NULL DEFAULT 0,
            last_failed int(10) unsigned NOT NULL DEFAULT 0,
            last_expired int(10) unsigned NOT NULL DEFAULT 0,
            last_suppressed int(10) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY notification_key (notification_key),
            KEY due_notifications (status,next_attempt_at,id),
            KEY claim_token (claim_token)
        ) {$charset};";
        dbDelta($outbox_sql);
        // Migrate all legacy single-ticket links without deleting subscriptions.
        $wpdb->query("INSERT IGNORE INTO {$ticket_map} (endpoint_hash,ticket_id,visitor_id,created_at,updated_at) SELECT endpoint_hash,ticket_id,visitor_id,created_at,updated_at FROM {$table} WHERE audience_type='customer' AND ticket_id>0");
        update_option('hc_web_push_db_version', self::VERSION, false);
        if (!wp_next_scheduled('hc_web_push_flush_outbox')) wp_schedule_event(time()+30, 'hc_web_push_minute', 'hc_web_push_flush_outbox');
        if (!wp_next_scheduled('hc_web_push_cleanup_outbox')) wp_schedule_event(time()+300, 'daily', 'hc_web_push_cleanup_outbox');
    }

    public static function query_vars($vars) { $vars[] = 'hc_web_push_sw'; return $vars; }
    public static function register_sw_route() {
        add_rewrite_rule('^hc-web-push-sw\.js$', 'index.php?hc_web_push_sw=1', 'top');
        if (get_option('hc_web_push_rewrite_flushed') !== self::VERSION) { flush_rewrite_rules(false); update_option('hc_web_push_rewrite_flushed', self::VERSION, false); }
    }

    public static function serve_service_worker() {
        if (!get_query_var('hc_web_push_sw')) return;
        $scope = trailingslashit(home_url('/'));
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Service-Worker-Allowed: /');
        echo "'use strict';\n";
        echo "self.addEventListener('push',function(event){var data={};try{data=event.data?event.data.json():{}}catch(e){data={body:event.data?event.data.text():''}};var title=data.title||'HelpCenter support update';var options={body:data.body||'You have a new support message.',icon:data.icon||'',badge:data.badge||'',tag:data.tag||('hc-push-'+Date.now()),renotify:!!data.renotify,timestamp:Number(data.timestamp)||Date.now(),data:{url:data.url||" . wp_json_encode($scope) . ",ticketId:data.ticketId||0},requireInteraction:!!data.requireInteraction};event.waitUntil(self.registration.showNotification(title,options));});\n";
        $keys = self::keys();
        if (!empty($keys['publicKey'])) {
            $renewal_worker = <<<'HC_PUSH_RENEWAL_JS'
self.addEventListener('pushsubscriptionchange',function(event){event.waitUntil(self.registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:__HC_PUSH_PUBLIC_KEY__}).then(function(sub){var payload=sub.toJSON();return new Promise(function(resolve,reject){var request=self.indexedDB.open('hc-web-push-renewals',1);request.onupgradeneeded=function(){var db=request.result;if(!db.objectStoreNames.contains('subscriptions'))db.createObjectStore('subscriptions')};request.onsuccess=function(){var db=request.result,tx=db.transaction('subscriptions','readwrite');tx.objectStore('subscriptions').put({subscription:payload,createdAt:Date.now()},'latest');tx.oncomplete=function(){db.close();resolve()};tx.onerror=function(){db.close();reject(tx.error||new Error('Could not persist renewed push subscription'))}};request.onerror=function(){reject(request.error||new Error('Could not open push renewal store'))}}).then(function(){return clients.matchAll({type:'window',includeUncontrolled:true})}).then(function(list){list.forEach(function(client){client.postMessage({type:'HC_PUSH_SUBSCRIPTION_RENEWED',subscription:payload});});});}));});
HC_PUSH_RENEWAL_JS;
            echo str_replace('__HC_PUSH_PUBLIC_KEY__', wp_json_encode($keys['publicKey']), $renewal_worker) . "\n";
        }
        echo "self.addEventListener('notificationclick',function(event){event.notification.close();var data=event.notification.data||{};var url=data.url||(data.ticketId?" . wp_json_encode($scope) . "+'?hc_support_ticket='+encodeURIComponent(data.ticketId):" . wp_json_encode($scope) . ");event.waitUntil(clients.matchAll({type:'window',includeUncontrolled:true}).then(function(list){for(var i=0;i<list.length;i++){var sameSupportApp=false;try{var clientPath=new URL(list[i].url).pathname;sameSupportApp=clientPath.indexOf('/helpcenter')===0||clientPath.indexOf('/support-agent')===0||clientPath.indexOf('/ticket/')===0}catch(e){}if(sameSupportApp&&'focus'in list[i])return list[i].focus().then(function(c){if(c&&'navigate'in c&&url)c.navigate(url);return c;});}return clients.openWindow?clients.openWindow(url):undefined;}));});\n";

        exit;
    }

    public static function keys() {
        $keys = get_option(self::OPTION, array());
        if (!is_array($keys) || empty($keys['publicKey']) || empty($keys['privateKey'])) return array();
        return $keys;
    }

    public static function generate_keys() {
        if (!class_exists('Minishlink\\WebPush\\VAPID')) return new WP_Error('hc_webpush_dependency', 'Install the bundled Web Push dependency with Composer first.');
        try {
            $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
            if (empty($keys['publicKey']) || empty($keys['privateKey'])) return new WP_Error('hc_webpush_keys', 'VAPID key generation returned incomplete keys.');
            update_option(self::OPTION, array('publicKey'=>$keys['publicKey'],'privateKey'=>$keys['privateKey'],'subject'=>self::subject()), false);
            return $keys;
        } catch (Throwable $e) { return new WP_Error('hc_webpush_keys', $e->getMessage()); }
    }

    /** Return whether a user can legitimately receive support-agent push alerts. */
    private static function is_agent_user($user_id) {
        $user_id = absint($user_id);
        if (!$user_id || !get_userdata($user_id)) return false;
        return user_can($user_id, 'manage_options')
            || user_can($user_id, 'hc_agent_portal_access')
            || user_can($user_id, 'hc_manage_ai_escalations')
            || user_can($user_id, 'hck_reply_tickets')
            || (class_exists('HC_Agent_Portal') && HC_Agent_Portal::user_has_helpcenter_access($user_id,false));
    }

    private static function subject() {
        $admin = get_option('admin_email');
        return 'mailto:' . (is_email($admin) ? $admin : 'admin@example.com');
    }

    /** Fast server-side dependency check; do not probe CLI binaries during page render. */
    public static function dependency_status() {
        $autoload = __DIR__ . '/vendor/autoload.php';
        if (file_exists($autoload)) {
            try { require_once $autoload; } catch (Throwable $e) {
                error_log('[HelpCenter Web Push] Bundled autoloader failed: ' . $e->getMessage());
            }
        }
        return array(
            'installed' => class_exists('Minishlink\\WebPush\\WebPush'),
            'bundle_autoload' => is_file($autoload),
            'writable' => is_writable(__DIR__),
            'php' => PHP_VERSION,
            'openssl' => extension_loaded('openssl'),
            'curl' => extension_loaded('curl'),
            'mbstring' => extension_loaded('mbstring'),
        );
    }

    /** Verify the Web Push library shipped inside the plugin ZIP and create VAPID keys. */
    public static function install_dependency_ajax() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        check_ajax_referer('hc_web_push_admin','nonce');
        $status = self::dependency_status();
        if (version_compare(PHP_VERSION, '8.2.0', '<')) wp_send_json_error(array('message'=>'Web Push requires PHP 8.2 or newer. Your server is running PHP ' . PHP_VERSION . '.'),500);
        if (!$status['openssl'] || !$status['curl'] || !$status['mbstring']) {
            $missing = array();
            foreach (array('openssl','curl','mbstring') as $extension) if (empty($status[$extension])) $missing[] = $extension;
            wp_send_json_error(array('message'=>'Enable the required PHP extension(s) on this website: ' . implode(', ', $missing) . '. The installer will not run background shell commands.'),500);
        }
        if (!$status['installed']) wp_send_json_error(array('message'=>'The bundled Web Push library is missing or could not be loaded from helpcenter/vendor. This release includes that library; upload the complete HelpCenter + HCK plugin ZIP again and ensure the hosting account can extract files. Composer is deliberately not run inside a web request, so this check returns immediately instead of leaving the page stuck.'),500);
        if (!self::keys()) {
            $generated = self::generate_keys();
            if (is_wp_error($generated)) wp_send_json_error(array('message'=>'The push library is ready, but VAPID key generation failed: '.$generated->get_error_message()),500);
        }
        wp_send_json_success(array('message'=>'The bundled Web Push engine is loaded and VAPID keys are ready. Device permission and subscription are checked separately on each browser.'));
    }

    /** Find a working PHP CLI binary; never mistake the FPM daemon for CLI PHP. */
    private static function find_cli_php($runner) {
        $candidates = array();
        if (defined('PHP_BINDIR') && PHP_BINDIR) $candidates[] = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'php';
        if (defined('PHP_BINARY') && PHP_BINARY) {
            $binary_dir = dirname(PHP_BINARY);
            $candidates[] = $binary_dir . DIRECTORY_SEPARATOR . 'php';
            // PHP_BINARY may itself be php-fpm; only test sibling CLI names.
        }
        foreach (array('php', 'php8.4', 'php8.3', 'php8.2', 'php8.1', '/usr/bin/php', '/usr/local/bin/php', '/usr/bin/php8.4', '/usr/bin/php8.3', '/usr/bin/php8.2', '/usr/local/bin/php83', '/opt/cpanel/ea-php84/root/usr/bin/php', '/opt/cpanel/ea-php83/root/usr/bin/php', '/opt/cpanel/ea-php82/root/usr/bin/php') as $candidate) {
            $candidates[] = $candidate;
        }
        $seen = array();
        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate === '' || isset($seen[$candidate])) continue;
            $seen[$candidate] = true;
            // Do not execute obvious FPM/CGI binaries as the Composer interpreter.
            if (preg_match('/php(?:-fpm|fpm|cgi)(?:[0-9.]*)$/i', basename($candidate))) continue;
            $probe = escapeshellarg($candidate) . ' -r ' . escapeshellarg('echo PHP_SAPI . "|" . PHP_VERSION;');
            $output = '';
            $code = 1;
            if ($runner === 'proc_open') {
                $descriptors = array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w'));
                $proc = @proc_open($probe, $descriptors, $pipes, __DIR__);
                if (is_resource($proc)) {
                    fclose($pipes[0]);
                    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
                    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
                    $code = proc_close($proc);
                    $output = trim((string)$stdout);
                }
            } else {
                $lines = array(); @exec($probe . ' 2>/dev/null', $lines, $code); $output = trim(implode("\n", $lines));
            }
            if ($code === 0 && preg_match('/^cli\|([0-9]+(?:\.[0-9]+)*)$/', $output, $m) && version_compare($m[1], '8.2.0', '>=')) return $candidate;
        }
        return false;
    }

    public static function generate_keys_ajax() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        check_ajax_referer('hc_web_push_admin','nonce');
        $keys = self::generate_keys();
        if (is_wp_error($keys)) wp_send_json_error(array('message'=>$keys->get_error_message()),500);
        wp_send_json_success(array('publicKey'=>$keys['publicKey'],'message'=>'VAPID keys generated. The private key is stored server-side.'));
    }

    /** Send a test push to a selected agent's registered devices. */
    public static function test_notification_ajax() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        check_ajax_referer('hc_web_push_admin','nonce');
        if (class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_browser_notifications','1') !== '1') wp_send_json_error(array('message'=>'Browser notifications are switched off in Human Support settings. Enable them before testing.'),409);
        if (!class_exists('Minishlink\\WebPush\\WebPush')) wp_send_json_error(array('message'=>'The bundled Web Push library is not loaded. Complete the server setup check first.'),503);
        $keys = self::keys();
        if (is_wp_error($keys) || empty($keys['publicKey'])) wp_send_json_error(array('message'=>'VAPID keys are not configured yet. Run the quick setup check first.'),409);
        global $wpdb;
        $user_id = absint($_POST['agent_id'] ?? get_current_user_id());
        $user = $user_id ? get_userdata($user_id) : false;
        if (!$user || !self::is_agent_user($user_id)) wp_send_json_error(array('message'=>'Choose a valid support-agent account.'),400);
        $saved = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . self::table() . " WHERE audience_type='agent' AND user_id=%d", $user_id));
        if (!$saved) wp_send_json_error(array('message'=>'No browser subscription is saved for this agent. Ask the agent to sign in to the Support Agent portal on the device, choose Available, enable notifications and allow the browser prompt.'),409);
        $result = self::send_now('agent', $user_id, 'HelpCenter test notification', 'Your browser push subscription received a test request from HelpCenter.', home_url('/support-agent/'), 'hc-webpush-test-' . wp_generate_uuid4(), 0, '');
        if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()),502);
        if ((int)$result < 1) wp_send_json_error(array('message'=>'The push service did not accept a test notification. Check the last delivery result and the selected agent device subscription.'),502);
        $agent_name = $user->display_name ?: $user->user_login;
        wp_send_json_success(array('accepted'=>(int)$result,'target'=>$user_id,'message'=>'The push service accepted the test for ' . $agent_name . ' on ' . (int)$result . ' registered device(s). Check the selected device notification centre; provider acceptance does not guarantee that the operating system displayed it.'));
    }
    /** Send a server-originated push test to this signed-in agent's current browser only. */
    public static function agent_test_notification_ajax() {
        if (!is_user_logged_in() || !self::is_agent_user(get_current_user_id())) {
            wp_send_json_error(array('message'=>'Support-agent login required.'),403);
        }
        if (!self::verify_request()) {
            wp_send_json_error(array('message'=>'Session expired. Refresh the agent workspace and try again.'),403);
        }
        if (class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_browser_notifications','1') !== '1') {
            wp_send_json_error(array('message'=>'Browser notifications are disabled by the site administrator.'),409);
        }
        if (!class_exists('Minishlink\\WebPush\\WebPush')) {
            wp_send_json_error(array('message'=>'The bundled Web Push engine is unavailable. Ask an administrator to check Notifications & Web Push setup.'),503);
        }
        $keys = self::keys();
        if (empty($keys['publicKey']) || empty($keys['privateKey'])) {
            wp_send_json_error(array('message'=>'Web Push security keys are not configured yet.'),409);
        }

        $endpoint = isset($_POST['endpoint']) ? esc_url_raw(wp_unslash($_POST['endpoint'])) : '';
        $parts = $endpoint ? wp_parse_url($endpoint) : false;
        if (!$parts || empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || empty($parts['host'])) {
            wp_send_json_error(array('message'=>'The current browser has no valid HTTPS push subscription. Enable notifications again.'),400);
        }

        global $wpdb;
        $user_id = get_current_user_id();
        $endpoint_hash = hash('sha256', $endpoint);
        $saved = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM " . self::table() . " WHERE endpoint_hash=%s AND audience_type='agent' AND user_id=%d",
            $endpoint_hash,
            $user_id
        ));
        if (!$saved) {
            wp_send_json_error(array('message'=>'This browser subscription is not saved to your agent account. Enable notifications on this device first.'),409);
        }

        $result = self::send_now(
            'agent',
            $user_id,
            'Support push test',
            'This is a server-originated test notification for this browser.',
            home_url('/ticket/agent/'),
            'hc-agent-self-test-' . wp_generate_uuid4(),
            0,
            '',
            array($endpoint_hash)
        );
        if (is_wp_error($result)) {
            wp_send_json_error(array('message'=>$result->get_error_message()),502);
        }
        if ((int)$result < 1) {
            wp_send_json_error(array('message'=>'The push service did not accept the test. Check the Web Push delivery log and this browser subscription.'),502);
        }
        wp_send_json_success(array(
            'accepted'=>(int)$result,
            'message'=>'The push service accepted a test for this browser. Check its notification centre; provider acceptance does not guarantee that the operating system displayed it.'
        ));
    }

    private static function verify_request() {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        return $nonce && wp_verify_nonce($nonce, 'hc_web_push');
    }

    public static function subscribe() {
        if (!self::verify_request()) wp_send_json_error(array('message'=>'Session expired. Refresh the page and try again.'),403);
        $raw = isset($_POST['subscription']) ? wp_unslash($_POST['subscription']) : '';
        $sub = json_decode($raw, true);
        if (!is_array($sub) || empty($sub['endpoint']) || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth'])) wp_send_json_error(array('message'=>'Invalid browser push subscription.'),400);
        $endpoint = esc_url_raw($sub['endpoint']);
        $parts = wp_parse_url($endpoint);
        if (!$parts || empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || empty($parts['host'])) wp_send_json_error(array('message'=>'Push endpoint must use HTTPS.'),400);
        $push_host = strtolower((string)$parts['host']);
        $allowed_hosts = array('fcm.googleapis.com','push.services.mozilla.com','updates.push.services.mozilla.com','web.push.apple.com','notify.windows.com');
        $allowed = false; foreach ($allowed_hosts as $allowed_host) { if ($push_host === $allowed_host || substr($push_host, -strlen('.'.$allowed_host)) === '.'.$allowed_host) { $allowed = true; break; } }
        if (!$allowed) wp_send_json_error(array('message'=>'This browser push service endpoint is not supported.'),400);
        $audience = (isset($_POST['audience']) && $_POST['audience'] === 'agent') ? 'agent' : 'customer';
        $user_id = 0; $visitor_id = '';
        if ($audience === 'agent') {
            if (!is_user_logged_in() || !self::is_agent_user(get_current_user_id())) wp_send_json_error(array('message'=>'Support-agent login required.'),403);
            $user_id = get_current_user_id();
        } else {
            $visitor_id = isset($_POST['visitor_id']) ? sanitize_text_field(wp_unslash($_POST['visitor_id'])) : '';
            if (!$visitor_id || strlen($visitor_id) > 96 || !preg_match('/^[a-zA-Z0-9_-]+$/', $visitor_id)) wp_send_json_error(array('message'=>'Customer browser identity is missing. Reload the chat and try again.'),400);
        }
        global $wpdb; $table=self::table(); $hash=hash('sha256',$endpoint); $now=current_time('mysql');
        $ticket_id = ($audience === 'customer') ? absint($_POST['ticket_id'] ?? 0) : 0;
        if ($audience === 'customer') {
            if (!$ticket_id || !class_exists('HC_AI_Platform')) wp_send_json_error(array('message'=>'Open your active support chat before enabling push notifications.'),400);
            $ticket_table = $wpdb->prefix . 'hc_ai_escalations';
            $visitor_hash = HC_AI_Platform::session_hash($visitor_id);
            $owned = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$ticket_table} WHERE id=%d AND visitor_hash=%s LIMIT 1", $ticket_id, $visitor_hash));
            if (!$owned) wp_send_json_error(array('message'=>'This browser is not authorized for that support conversation.'),403);
        }
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE endpoint_hash=%s LIMIT 1", $hash));
        $row=array('endpoint_hash'=>$hash,'endpoint'=>$endpoint,'public_key'=>sanitize_text_field($sub['keys']['p256dh']),'auth_token'=>sanitize_text_field($sub['keys']['auth']),'content_encoding'=>sanitize_key($sub['contentEncoding']??'aes128gcm'),'audience_type'=>$audience,'user_id'=>$user_id,'visitor_id'=>$visitor_id,'ticket_id'=>$ticket_id,'updated_at'=>$now);
        if ($existing) $wpdb->update($table, $row, array('endpoint_hash'=>$hash));
        else { $row['created_at']=$now; $wpdb->insert($table,$row); }
        if ($wpdb->last_error) wp_send_json_error(array('message'=>'Could not save this browser subscription.'),500);
        if ($audience === 'customer') {
            $map = self::ticket_map_table();
            $wpdb->replace($map, array('endpoint_hash'=>$hash,'ticket_id'=>$ticket_id,'visitor_id'=>$visitor_id,'created_at'=>$now,'updated_at'=>$now), array('%s','%d','%s','%s','%s'));
            if ($wpdb->last_error) wp_send_json_error(array('message'=>'The browser subscription was saved, but its support-conversation link could not be saved.'),500);
        }
        wp_send_json_success(array('saved'=>true,'audience'=>$audience,'ticket_id'=>$ticket_id));
    }

    /** Update per-tab foreground state so push can be suppressed only for the exact open ticket. */
    public static function presence() {
        if (!self::verify_request()) wp_send_json_error(array('message'=>'Session expired. Refresh the page and try again.'),403);
        $endpoint = isset($_POST['endpoint']) ? esc_url_raw(wp_unslash($_POST['endpoint'])) : '';
        $client_id = isset($_POST['client_id']) ? sanitize_key(wp_unslash($_POST['client_id'])) : '';
        $active_ticket = absint($_POST['active_ticket_id'] ?? 0);
        $visible = !empty($_POST['is_visible']) ? 1 : 0;
        if (!$endpoint || !$client_id || strlen($client_id) > 64) wp_send_json_error(array('message'=>'Invalid push presence data.'),400);
        $hash = hash('sha256', $endpoint);
        global $wpdb;
        $subscription = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE endpoint_hash=%s LIMIT 1', $hash));
        if (!$subscription) wp_send_json_error(array('message'=>'This browser has no saved HelpCenter push subscription.'),404);
        if ($subscription->audience_type === 'agent') {
            if (!is_user_logged_in() || get_current_user_id() !== (int)$subscription->user_id || !self::is_agent_user(get_current_user_id())) wp_send_json_error(array('message'=>'Agent session does not match this push subscription.'),403);
        } else {
            $visitor_id = isset($_POST['visitor_id']) ? sanitize_text_field(wp_unslash($_POST['visitor_id'])) : '';
            if (!$visitor_id || !hash_equals((string)$subscription->visitor_id, $visitor_id)) wp_send_json_error(array('message'=>'Customer session does not match this push subscription.'),403);
            if ($active_ticket) {
                $mapped = (int)$wpdb->get_var($wpdb->prepare('SELECT ticket_id FROM '.self::ticket_map_table().' WHERE endpoint_hash=%s AND ticket_id=%d AND visitor_id=%s LIMIT 1', $hash, $active_ticket, $visitor_id));
                if (!$mapped) $active_ticket = 0;
            }
        }
        if (!$visible) $active_ticket = 0;
        if (wp_rand(1,100) === 1) $wpdb->query($wpdb->prepare('DELETE FROM '.self::presence_table().' WHERE last_seen_at < %s', wp_date('Y-m-d H:i:s', time()-3*DAY_IN_SECONDS)));
        $wpdb->replace(self::presence_table(), array(
            'endpoint_hash'=>$hash,
            'client_id'=>$client_id,
            'audience_type'=>$subscription->audience_type,
            'user_id'=>(int)$subscription->user_id,
            'visitor_id'=>(string)$subscription->visitor_id,
            'active_ticket_id'=>$active_ticket,
            'is_visible'=>$visible,
            'last_seen_at'=>current_time('mysql'),
        ), array('%s','%s','%s','%d','%s','%d','%d','%s'));
        wp_send_json_success(array('tracked'=>true,'active_ticket_id'=>$active_ticket,'visible'=>(bool)$visible));
    }

    public static function unsubscribe() {
        if (!self::verify_request()) wp_send_json_error(array('message'=>'Session expired.'),403);
        $endpoint=isset($_POST['endpoint'])?esc_url_raw(wp_unslash($_POST['endpoint'])):'';
        if (!$endpoint) wp_send_json_error(array('message'=>'Missing endpoint.'),400);
        global $wpdb; $hash=hash('sha256',$endpoint);
        $subscription=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE endpoint_hash=%s LIMIT 1',$hash));
        if (!$subscription) wp_send_json_success(array('removed'=>true));
        if ($subscription->audience_type === 'agent') {
            if (!is_user_logged_in() || (int)$subscription->user_id !== get_current_user_id() || !self::is_agent_user(get_current_user_id())) wp_send_json_error(array('message'=>'Agent session does not match this push subscription.'),403);
        } else {
            $visitor_id=isset($_POST['visitor_id'])?sanitize_text_field(wp_unslash($_POST['visitor_id'])):'';
            if (!$visitor_id || !hash_equals((string)$subscription->visitor_id,$visitor_id)) wp_send_json_error(array('message'=>'Customer session does not match this push subscription.'),403);
        }
        $wpdb->delete(self::table(),array('endpoint_hash'=>$hash));
        $wpdb->delete(self::ticket_map_table(),array('endpoint_hash'=>$hash));
        $wpdb->delete(self::presence_table(),array('endpoint_hash'=>$hash));
        wp_send_json_success(array('removed'=>true));
    }

    /**
     * Remove operational push state for an agent whose account has been deleted.
     * Customer subscriptions, ticket maps and delivered outbox history are preserved.
     */
    public static function cleanup_deleted_agent_account($user_id) {
        global $wpdb;
        $user_id=absint($user_id);
        if (!$user_id) return false;
        $subscription=self::table();
        $presence=self::presence_table();
        $outbox=self::outbox_table();

        foreach (array($subscription,$presence) as $table_name) {
            $wpdb->last_error='';
            $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table_name)));
            if (!empty($wpdb->last_error)) {
                error_log('[HelpCenter Web Push] Could not verify storage during deleted-agent cleanup: '.$wpdb->last_error);
                return false;
            }
            if ($found!==$table_name) continue;
            $wpdb->last_error='';
            $deleted=$wpdb->query($wpdb->prepare(
                "DELETE FROM {$table_name} WHERE audience_type='agent' AND user_id=%d",
                $user_id
            ));
            if ($deleted===false) {
                error_log('[HelpCenter Web Push] Could not remove deleted-agent browser state: '.$wpdb->last_error);
                return false;
            }
        }

        // Pending and failed sends must not be retried after the target account is gone.
        // Completed rows remain as delivery history; customer targets are checked separately.
        $wpdb->last_error='';
        $outbox_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($outbox)));
        if (!empty($wpdb->last_error)) return false;
        if ($outbox_exists===$outbox) {
            $cursor=0;
            $like='%"target":'.$user_id.',%';
            do {
                $wpdb->last_error='';
                $rows=$wpdb->get_results($wpdb->prepare(
                    "SELECT id,payload FROM {$outbox}
                     WHERE id>%d AND status IN ('pending','failed') AND payload LIKE %s
                     ORDER BY id ASC LIMIT 250",
                    $cursor,$like
                ));
                if ($rows===null && !empty($wpdb->last_error)) {
                    error_log('[HelpCenter Web Push] Could not read queued sends for deleted agent: '.$wpdb->last_error);
                    return false;
                }
                if (!$rows) break;
                $delete_ids=array();
                foreach ($rows as $row) {
                    $cursor=max($cursor,(int)$row->id);
                    $payload=json_decode((string)$row->payload,true);
                    if (is_array($payload)
                        && sanitize_key($payload['audience']??'')==='agent'
                        && absint($payload['target']??0)===$user_id) $delete_ids[]=(int)$row->id;
                }
                if ($delete_ids) {
                    $marks=implode(',',array_fill(0,count($delete_ids),'%d'));
                    $wpdb->last_error='';
                    if ($wpdb->query($wpdb->prepare(
                        "DELETE FROM {$outbox} WHERE status IN ('pending','failed') AND id IN ({$marks})",
                        $delete_ids
                    ))===false) {
                        error_log('[HelpCenter Web Push] Could not remove queued sends for deleted agent: '.$wpdb->last_error);
                        return false;
                    }
                }
            } while (count($rows)===250);
        }
        return true;
    }

    private static function record_delivery($data) {
        $data['time'] = current_time('mysql');
        self::$last_delivery_data = $data;
        update_option('hc_web_push_last_delivery', $data, false);
        $history = get_option('hc_web_push_delivery_history', array());
        if (!is_array($history)) $history = array();
        array_unshift($history, $data);
        update_option('hc_web_push_delivery_history', array_slice($history, 0, 100), false);
    }

    /** Persist notification intent before attempting network delivery. */
    public static function send($audience, $target, $title, $body, $url='', $tag='', $context_ticket_id=0, $created_at='', $defer_dispatch=false) {
        global $wpdb;
        $item = array(
            'audience'=>sanitize_key($audience), 'target'=>absint($target),
            'title'=>sanitize_text_field($title), 'body'=>wp_strip_all_tags((string)$body),
            'url'=>esc_url_raw($url), 'tag'=>sanitize_text_field($tag),
            'ticket_id'=>absint($context_ticket_id), 'created_at'=>sanitize_text_field($created_at),
        );
        if (!in_array($item['audience'], array('agent','customer'), true) || !$item['target']) return false;
        $key=hash('sha256',$item['audience'].'|'.$item['target'].'|'.$item['ticket_id'].'|'.$item['tag']);
        $now=current_time('mysql',true);
        $table=self::outbox_table();
        $existing=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE notification_key=%s",$key));
        if (!$existing) {
            $inserted=$wpdb->insert($table,array('notification_key'=>$key,'payload'=>wp_json_encode($item),'status'=>'pending','attempts'=>0,'next_attempt_at'=>$now,'locked_until'=>null,'created_at'=>$now,'updated_at'=>$now),array('%s','%s','%s','%d','%s','%s','%s','%s'));
            if (!$inserted) {
                $duplicate = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE notification_key=%s",$key));
                if (!$duplicate) {
                    error_log('[HelpCenter Web Push] Could not persist notification outbox item: '.$wpdb->last_error);
                    return false;
                }
            }
        }
        // In a lifecycle transaction, do not let another request consume an
        // uncommitted notification. The shutdown fallback runs after commit; the
        // recurring worker recovers if the PHP process is terminated abruptly.
        if ($defer_dispatch) {
            if (!self::$deferred_shutdown_registered) {
                self::$deferred_shutdown_registered=true;
                register_shutdown_function(array(__CLASS__,'dispatch_outbox_after_commit'));
            }
        } else {
            wp_schedule_single_event(time(), 'hc_web_push_flush_outbox');
            if (function_exists('spawn_cron')) {
                spawn_cron(time());
            }
            // Keep a shutdown fallback for non-transactional sends on hosts
            // where loopback cron is unavailable.
            if (!self::$send_shutdown_registered) {
                self::$send_shutdown_registered=true;
                register_shutdown_function(array(__CLASS__,'flush_outbox'));
            }
        }
        return true;
    }

    /** Start a non-blocking delivery pass after the caller's transaction committed. */
    public static function dispatch_outbox_after_commit() {
        wp_schedule_single_event(time(), 'hc_web_push_flush_outbox');
        if (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron')) {
            spawn_cron(time());
        } elseif (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            error_log('[HelpCenter Web Push] Deferred lifecycle delivery is waiting for the configured system cron.');
        }
    }

    /** Compatibility hook: process one durable outbox batch. */
    public static function flush_queued_sends() { self::flush_outbox(); }
    public static function run_queued_send($item=null) { self::flush_outbox(); }

    /** Claim rows atomically, deliver, and retry transient failures with backoff.
     * A per-attempt token prevents a worker whose lease expired from overwriting
     * the state written by a newer worker. External delivery already in flight
     * cannot be cancelled, so the transport remains at-least-once on lease expiry.
     */
    public static function flush_outbox() {
        if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
        global $wpdb;
        $table=self::outbox_table();
        $now=current_time('mysql',true);
        // A UUID fence prevents an expired worker from overwriting a newer claim.
        $lock_until=gmdate('Y-m-d H:i:s',time()+300);
        $wpdb->last_error = '';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status='pending' AND next_attempt_at<=%s AND (locked_until IS NULL OR locked_until<%s) ORDER BY id ASC LIMIT 20",$now,$now));
        if ($rows === null && !empty($wpdb->last_error)) {
            error_log('[HelpCenter Web Push] Could not read pending notification outbox rows: ' . $wpdb->last_error);
            return;
        }
        foreach((array)$rows as $row){
            $claim_token=wp_generate_uuid4();
            $claimed=$wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET locked_until=%s,claim_token=%s,last_attempt_at=%s,updated_at=%s WHERE id=%d AND status='pending' AND (locked_until IS NULL OR locked_until<%s)",
                $lock_until,$claim_token,$now,$now,(int)$row->id,$now
            ));
            if($claimed===false){
                error_log('[HelpCenter Web Push] Could not claim notification outbox row '.(int)$row->id.': '.$wpdb->last_error);
                continue;
            }
            if($claimed!==1)continue;
            $item=json_decode((string)$row->payload,true);
            self::$last_delivery_data = array();
            $result=is_array($item)?self::send_now($item['audience']??'',(int)($item['target']??0),$item['title']??'', $item['body']??'', $item['url']??'', $item['tag']??'', (int)($item['ticket_id']??0), $item['created_at']??'',(array)($item['retry_endpoint_hashes']??array())):new WP_Error('hc_webpush_bad_payload','Invalid notification outbox payload.');
            $where=array('id'=>(int)$row->id,'claim_token'=>$claim_token);
            if(is_wp_error($result)){
                $attempts=(int)$row->attempts+1;
                $error_data=$result->get_error_data();
                $delivery_stats = is_array($error_data) ? $error_data : array();
                $failure_update = array(
                    'attempts' => $attempts,
                    'last_attempt_at' => $now,
                    'last_successful_at' => !empty($delivery_stats['sent']) ? $now : ($row->last_successful_at ?? null),
                    'last_error_code' => sanitize_key($result->get_error_code()),
                    'last_attempted' => max(0, (int) ($delivery_stats['attempted'] ?? 0)),
                    'last_sent' => max(0, (int) ($delivery_stats['sent'] ?? 0)),
                    'last_failed' => max(0, (int) ($delivery_stats['failed'] ?? 0)),
                    'last_expired' => max(0, (int) ($delivery_stats['expired'] ?? 0)),
                    'last_suppressed' => max(0, (int) ($delivery_stats['suppressed'] ?? 0)),
                    'locked_until' => null,
                    'claim_token' => null,
                    'updated_at' => $now,
                );
                // A partial push may already have reached some devices. Put the
                // failed-endpoint subset and retry state in one SQL UPDATE: if
                // persistence of the subset fails, do not automatically replay
                // to devices which already accepted the original notification.
                if(is_array($error_data)&&!empty($error_data['failed_endpoint_hashes'])&&is_array($item)){
                    $item['retry_endpoint_hashes']=array_values(array_unique(array_filter(array_map('sanitize_text_field',$error_data['failed_endpoint_hashes']))));
                    if($item['retry_endpoint_hashes']){
                        $retry_payload=wp_json_encode($item);
                        if(is_string($retry_payload)){
                            $failure_update['payload']=$retry_payload;
                        } else {
                            $failure_update['status']='failed';
                            $failure_update['last_error_code']='partial_retry_payload_invalid';
                        }
                    } else {
                        $failure_update['status']='sent';
                        $failure_update['last_error_code']='';
                    }
                }
                if(!isset($failure_update['status'])){
                    if($attempts>=12){
                        $failure_update['status']='failed';
                    } else {
                        $failure_update['status']='pending';
                        $delay=min(3600,15*(2**min(7,$attempts-1)));
                        $failure_update['next_attempt_at']=gmdate('Y-m-d H:i:s',time()+$delay);
                    }
                } elseif($failure_update['status']==='pending'){
                    $delay=min(3600,15*(2**min(7,$attempts-1)));
                    $failure_update['next_attempt_at']=gmdate('Y-m-d H:i:s',time()+$delay);
                }
                $updated=$wpdb->update($table,$failure_update,$where);
                if($updated===false) error_log('[HelpCenter Web Push] Could not persist failed notification retry state for row '.(int)$row->id.': '.$wpdb->last_error);
                elseif($updated===0) error_log('[HelpCenter Web Push] Notification retry state was not updated because row '.(int)$row->id.' is no longer owned by this worker.');
                continue;
            }
            $delivery = self::$last_delivery_data;
            $delivery_matches = is_array($delivery)
                && ($delivery['audience'] ?? '') === ($item['audience'] ?? '')
                && (int) ($delivery['target'] ?? 0) === (int) ($item['target'] ?? 0)
                && (int) ($delivery['ticket_id'] ?? 0) === (int) ($item['ticket_id'] ?? 0);
            $success_update = array(
                'status' => 'sent',
                'attempts' => (int) $row->attempts + 1,
                'last_attempt_at' => $now,
                'last_successful_at' => (($delivery_matches ? (int) ($delivery['sent'] ?? 0) : (int) $result) > 0) ? $now : ($row->last_successful_at ?? null),
                'last_error_code' => '',
                'last_attempted' => $delivery_matches ? max(0, (int) ($delivery['attempted'] ?? 0)) : 0,
                'last_sent' => $delivery_matches ? max(0, (int) ($delivery['sent'] ?? 0)) : max(0, (int) $result),
                'last_failed' => $delivery_matches ? max(0, (int) ($delivery['failed'] ?? 0)) : 0,
                'last_expired' => $delivery_matches ? max(0, (int) ($delivery['expired'] ?? 0)) : 0,
                'last_suppressed' => $delivery_matches ? max(0, (int) ($delivery['suppressed'] ?? 0)) : 0,
                'locked_until' => null,
                'claim_token' => null,
                'updated_at' => $now,
            );
            $updated=$wpdb->update($table,$success_update,$where);
            if($updated===false) error_log('[HelpCenter Web Push] Could not mark delivered notification row '.(int)$row->id.': '.$wpdb->last_error);
            elseif($updated===0) error_log('[HelpCenter Web Push] Delivered notification row '.(int)$row->id.' was no longer owned by this worker when success was persisted.');
        }
    }
    /**
     * Return aggregate outbox health without exposing notification payloads,
     * endpoint URLs, customer data or device credentials to the admin page.
     */
    public static function outbox_diagnostics() {
        global $wpdb;
        $table = self::outbox_table();
        $now = current_time('mysql', true);
        $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END),0) AS pending_count,
                COALESCE(SUM(CASE WHEN status='pending' AND next_attempt_at<=%s AND (locked_until IS NULL OR locked_until<=%s) THEN 1 ELSE 0 END),0) AS ready_count,
                COALESCE(SUM(CASE WHEN status='pending' AND locked_until>%s THEN 1 ELSE 0 END),0) AS leased_count,
                COALESCE(SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END),0) AS failed_count,
                COALESCE(SUM(CASE WHEN status='sent' AND updated_at>=%s THEN last_sent ELSE 0 END),0) AS accepted_endpoints_last_24h,
                MIN(CASE WHEN status='pending' THEN created_at ELSE NULL END) AS oldest_pending_at,
                MIN(CASE WHEN status='pending' THEN next_attempt_at ELSE NULL END) AS next_retry_at
             FROM {$table}",
            $now, $now, $now, $since
        ), ARRAY_A);
        if (!is_array($summary)) {
            return array('available'=>false,'pending_count'=>0,'ready_count'=>0,'leased_count'=>0,'failed_count'=>0,'accepted_endpoints_last_24h'=>0,'oldest_pending_at'=>'','next_retry_at'=>'','failed_items'=>array());
        }
        $summary['available'] = true;
        foreach (array('pending_count','ready_count','leased_count','failed_count','accepted_endpoints_last_24h') as $key) {
            $summary[$key] = max(0, (int) ($summary[$key] ?? 0));
        }
        $failed_rows = $wpdb->get_results(
            "SELECT id,attempts,last_attempt_at,last_error_code,last_attempted,last_sent,last_failed,last_expired,last_suppressed,updated_at
             FROM {$table} WHERE status='failed' ORDER BY updated_at DESC,id DESC LIMIT 8",
            ARRAY_A
        );
        $summary['failed_items_available'] = is_array($failed_rows);
        $items = array();
        foreach ((array) $failed_rows as $row) {
            $items[] = array(
                'id' => (int) ($row['id'] ?? 0),
                'attempts' => (int) ($row['attempts'] ?? 0),
                'last_attempt_at' => sanitize_text_field((string) ($row['last_attempt_at'] ?? '')),
                'last_error_code' => sanitize_key((string) ($row['last_error_code'] ?? '')),
                'attempted' => (int) ($row['last_attempted'] ?? 0),
                'sent' => (int) ($row['last_sent'] ?? 0),
                'failed' => (int) ($row['last_failed'] ?? 0),
                'expired' => (int) ($row['last_expired'] ?? 0),
                'suppressed' => (int) ($row['last_suppressed'] ?? 0),
                'updated_at' => sanitize_text_field((string) ($row['updated_at'] ?? '')),
            );
        }
        $summary['failed_items'] = $items;
        return $summary;
    }

    /** Requeue at most 50 terminal failures; ownership and notification intent stay unchanged. */
    public static function retry_failed_ajax() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        }
        check_ajax_referer('hc_web_push_admin','nonce');
        global $wpdb;
        $table = self::outbox_table();
        $ids = $wpdb->get_col("SELECT id FROM {$table} WHERE status='failed' ORDER BY updated_at ASC,id ASC LIMIT 50");
        if ($ids === null && !empty($wpdb->last_error)) {
            wp_send_json_error(array('message'=>'Failed notification records could not be read. Check the WordPress database log.'),500);
        }
        $now = current_time('mysql', true);
        $requeued = 0;
        foreach ((array) $ids as $id) {
            $updated = $wpdb->update(
                $table,
                array(
                    'status' => 'pending',
                    'attempts' => 0,
                    'next_attempt_at' => $now,
                    'locked_until' => null,
                    'claim_token' => null,
                    'updated_at' => $now,
                ),
                array('id' => absint($id), 'status' => 'failed'),
                array('%s','%d','%s','%s','%s','%s'),
                array('%d','%s')
            );
            if ($updated === false) {
                error_log('[HelpCenter Web Push] Failed to requeue a failed notification row.');
                continue;
            }
            if ($updated > 0) $requeued++;
        }

        if ($requeued > 0) {
            wp_schedule_single_event(time()+1, 'hc_web_push_flush_outbox');
            if (function_exists('spawn_cron')) spawn_cron(time());
            if (!self::$send_shutdown_registered) {
                self::$send_shutdown_registered = true;
                register_shutdown_function(array(__CLASS__,'flush_outbox'));
            }
        }
        wp_send_json_success(array(
            'requeued' => $requeued,
            'message' => $requeued
                ? 'Requeued ' . $requeued . ' failed notification(s). The delivery worker will retry them; provider acceptance still cannot confirm operating-system display.'
                : 'There are no failed notification records to retry.',
        ));
    }

    /** Remove only terminal outbox rows after the retention window. Pending and leased work is never purged. */
    public static function cleanup_outbox() {
        global $wpdb;
        $table = self::outbox_table();
        $cutoff = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
        // Retain terminal records for 30 days for operational diagnosis.
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE status IN ('sent','failed') AND updated_at < %s AND (locked_until IS NULL OR locked_until < %s)",
            $cutoff,
            gmdate('Y-m-d H:i:s')
        ));
        if ($deleted === false) {
            error_log('[HelpCenter Web Push] Outbox retention cleanup failed: ' . $wpdb->last_error);
            return false;
        }
        return (int) $deleted;
    }

    private static function notification_timestamp($created_at='') {
        $created_at = trim((string)$created_at);
        if ($created_at !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $created_at)) {
            $gmt = get_gmt_from_date($created_at);
            $stamp = strtotime($gmt . ' UTC');
            if ($stamp) return (int)$stamp * 1000;
        }
        return (int) round(microtime(true) * 1000);
    }

    private static function send_now($audience, $target, $title, $body, $url='', $tag='', $context_ticket_id=0, $created_at='', $retry_endpoint_hashes=array()) {
        // Web Push is governed only by the browser-notification setting. Sound alerts are a separate channel.
        if (class_exists('HC_Core') && HC_Core::get_setting('hc_ai_support_browser_notifications','1') !== '1') return 0;
        if (!class_exists('Minishlink\\WebPush\\WebPush')) return new WP_Error('hc_webpush_dependency','Web Push dependency is not installed.');
        $keys=self::keys(); if (!$keys) return new WP_Error('hc_webpush_keys','VAPID keys have not been generated.');
        global $wpdb; $table=self::table(); $context_ticket_id=absint($context_ticket_id);
        if ($audience === 'agent') {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE audience_type='agent' AND user_id=%d",absint($target)));
        } else {
            $map = self::ticket_map_table();
            $rows=$wpdb->get_results($wpdb->prepare("SELECT s.* FROM {$table} s INNER JOIN {$map} m ON m.endpoint_hash=s.endpoint_hash WHERE s.audience_type='customer' AND m.ticket_id=%d AND m.visitor_id=s.visitor_id",absint($target)));
            if ($wpdb->last_error) $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE audience_type='customer' AND ticket_id=%d",absint($target)));
        }
        $retry_endpoint_hashes=array_values(array_unique(array_filter(array_map('sanitize_text_field',(array)$retry_endpoint_hashes))));
        // A retry is scoped to previously failed endpoints. If those subscriptions
        // have since been removed, there is nothing left to deliver; do not turn a
        // completed partial delivery into twelve pointless no-subscription retries.
        if($retry_endpoint_hashes){
            if(!$rows)return 0;
            $retry_lookup=array_fill_keys($retry_endpoint_hashes,true);
            $rows=array_values(array_filter((array)$rows,function($row)use($retry_lookup){return isset($retry_lookup[(string)$row->endpoint_hash]);}));
            if(!$rows)return 0;
        } elseif (!$rows) {
            self::record_delivery(array('status'=>'no_subscription','audience'=>$audience,'target'=>absint($target),'ticket_id'=>$context_ticket_id,'attempted'=>0,'sent'=>0,'failed'=>0,'suppressed'=>0));
            return new WP_Error('hc_webpush_no_subscription','No active push subscription is currently registered.');
        }
        $cutoff = wp_date('Y-m-d H:i:s', time()-20);
        $presence_table = self::presence_table();
        $deliver = array(); $suppressed = 0;
        foreach ($rows as $row) {
            if ($context_ticket_id) {
                $active = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$presence_table} WHERE endpoint_hash=%s AND active_ticket_id=%d AND is_visible=1 AND last_seen_at >= %s",
                    hash('sha256',$row->endpoint), $context_ticket_id, $cutoff
                ));
                if ($active) { $suppressed++; continue; }
            }
            $deliver[] = $row;
        }
        if (!$deliver) { self::record_delivery(array('status'=>'suppressed_same_ticket','audience'=>$audience,'target'=>absint($target),'ticket_id'=>$context_ticket_id,'attempted'=>0,'sent'=>0,'failed'=>0,'suppressed'=>$suppressed)); return 0; }
        try {
            $auth=array('VAPID'=>array('subject'=>$keys['subject']??self::subject(),'publicKey'=>$keys['publicKey'],'privateKey'=>$keys['privateKey']));
            $webPush=new \Minishlink\WebPush\WebPush($auth,array('TTL'=>300,'urgency'=>'high'));
            $ticket_id = $context_ticket_id ?: (($audience === 'customer') ? absint($target) : 0);
            $payload=wp_json_encode(array('title'=>wp_strip_all_tags($title),'body'=>wp_strip_all_tags($body),'url'=>$url?:home_url('/helpcenter/'),'tag'=>$tag?:('hc-support-update-'.wp_generate_uuid4()),'renotify'=>true,'ticketId'=>$ticket_id,'timestamp'=>self::notification_timestamp($created_at)));
            foreach($deliver as $row){
                $subscription=\Minishlink\WebPush\Subscription::create(array('endpoint'=>$row->endpoint,'publicKey'=>$row->public_key,'authToken'=>$row->auth_token,'contentEncoding'=>$row->content_encoding?:'aes128gcm'));
                $webPush->queueNotification($subscription,$payload);
            }
            $sent=0; $failed=0; $expired=0; $failed_endpoint_hashes=array();
            foreach($webPush->flush() as $report){
                if($report->isSuccess()){$sent++;continue;}
                if($report->isSubscriptionExpired()){
                    $expired++;
                    $expired_hash=hash('sha256',$report->getEndpoint());
                    $wpdb->delete($table,array('endpoint_hash'=>$expired_hash));
                    $wpdb->delete($presence_table,array('endpoint_hash'=>$expired_hash));
                    $wpdb->delete(self::ticket_map_table(),array('endpoint_hash'=>$expired_hash));
                } else {
                    $failed++;
                    $failed_endpoint_hashes[]=hash('sha256',$report->getEndpoint());
                    error_log('[HelpCenter Web Push] Delivery failed: '.$report->getReason());
                }
            }
            $delivery_status = $failed
                ? ($sent ? 'partial_failure' : 'failed')
                : ($expired ? ($sent ? 'accepted_with_expired_subscriptions' : 'subscriptions_expired') : 'accepted_by_push_service');
            self::record_delivery(array('status'=>$delivery_status,'audience'=>$audience,'target'=>absint($target),'ticket_id'=>$ticket_id,'attempted'=>count($deliver),'sent'=>$sent,'failed'=>$failed,'expired'=>$expired,'suppressed'=>$suppressed));
            if (defined('WP_DEBUG') && WP_DEBUG) error_log('[HelpCenter Web Push] audience='.$audience.' target='.absint($target).' ticket='.$ticket_id.' attempted='.count($deliver).' sent='.$sent.' failed='.$failed.' expired='.$expired.' suppressed_same_ticket='.$suppressed);
            if($failed>0)return new WP_Error('hc_webpush_partial_failure','One or more push endpoints failed; only those endpoints remain queued for retry.',array('failed_endpoint_hashes'=>array_values(array_unique($failed_endpoint_hashes)),'attempted'=>count($deliver),'sent'=>$sent,'failed'=>$failed,'expired'=>$expired,'suppressed'=>$suppressed));
            return $sent;
        } catch(Throwable $e) {
            $error_data=array('attempted'=>count($deliver),'sent'=>0,'failed'=>count($deliver),'expired'=>0,'suppressed'=>$suppressed);
            self::record_delivery(array('status'=>'exception','audience'=>$audience,'target'=>absint($target),'ticket_id'=>$context_ticket_id,'attempted'=>count($deliver),'sent'=>0,'failed'=>count($deliver),'expired'=>0,'suppressed'=>$suppressed,'error'=>substr($e->getMessage(),0,240)));
            error_log('[HelpCenter Web Push] '.$e->getMessage());
            return new WP_Error('hc_webpush_send',$e->getMessage(),$error_data);
        }
    }

    public static function print_client_bootstrap($show_agent_prompt = false) {
        if (is_admin()) return;
        $keys=self::keys(); $public=$keys['publicKey']??'';
        $ajax=admin_url('admin-ajax.php'); $nonce=wp_create_nonce('hc_web_push');
        $agent=is_user_logged_in() && self::is_agent_user(get_current_user_id());
        $config=array('enabled'=>(bool)$public,'browserEnabled'=>(HC_Core::get_setting('hc_ai_support_browser_notifications','1')==='1'),'publicKey'=>$public,'ajax'=>$ajax,'nonce'=>$nonce,'agent'=>$agent,'userId'=>get_current_user_id(),'serviceWorker'=>home_url('/hc-web-push-sw.js'),'visitorKey'=>'hc_ai_visitor_v49','ticketKey'=>'hc_ai_sessions_v49_active_support_ticket');
        echo '<script data-cfasync="false">window.HCWebPushConfig='.wp_json_encode($config).';</script>';
        echo '<script data-cfasync="false" src="'.esc_url(HC_URL.'assets/js/hc-web-push.js?ver='.self::VERSION).'" defer></script>';
        if ($agent && $show_agent_prompt) echo '<div id="hc-agent-push-optin" style="position:fixed;right:18px;bottom:18px;z-index:99999;background:#20243a;color:#fff;padding:10px 12px;border-radius:10px;font:13px system-ui;box-shadow:0 5px 20px #0003"><span>Get ticket alerts when away?</span> <button type="button" data-hc-enable-push style="margin-left:8px">Enable</button> <button type="button" aria-label="Dismiss" onclick="this.parentNode.remove()" style="margin-left:4px">×</button></div>';
    }

}
