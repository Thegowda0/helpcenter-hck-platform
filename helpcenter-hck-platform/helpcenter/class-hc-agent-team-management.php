<?php
/**
 * Manager relationships, team controls and product-specific queue participation.
 */
if (!defined('ABSPATH')) exit;

final class HC_Agent_Team_Management {
    const DB_VERSION = '1.2.0';

    public static function register() {
        add_action('init', array(__CLASS__, 'install'), 34);
        add_action('wp_ajax_hc_agent_team_admin', array(__CLASS__, 'admin_action'));
        add_action('set_user_role', array(__CLASS__, 'role_changed'), 100, 3);
        add_action('deleted_user', array(__CLASS__, 'cleanup_deleted_user'), 100, 3);
        add_action('hc_agent_team_expire_queue_exclusion', array(__CLASS__, 'expire_queue_exclusion'), 10, 2);
    }

    private static function tables() {
        global $wpdb;
        return array(
            'teams' => $wpdb->prefix . 'hc_agent_team_members',
            'queues' => $wpdb->prefix . 'hc_agent_queue_controls',
            'audit' => $wpdb->prefix . 'hc_agent_team_audit',
            'notes' => $wpdb->prefix . 'hc_agent_manager_notes',
            'messages' => $wpdb->prefix . 'hc_agent_team_messages',
        );
    }

    public static function install() {
        global $wpdb;
        if (get_option('hc_agent_team_management_db_version') === self::DB_VERSION) {
            if (get_option('hc_agent_team_management_migration_pending')) self::migrate_existing_agents();
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $tables = self::tables();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$tables['teams']} (
            agent_id bigint(20) unsigned NOT NULL,
            manager_id bigint(20) unsigned NOT NULL,
            updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (agent_id),
            KEY manager_id (manager_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['queues']} (
            user_id bigint(20) unsigned NOT NULL,
            product varchar(20) NOT NULL,
            is_excluded tinyint(1) NOT NULL DEFAULT 0,
            reason varchar(500) NOT NULL DEFAULT '',
            expires_at datetime NULL,
            updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (user_id,product),
            KEY excluded_expiry (is_excluded,expires_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['audit']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
            action_key varchar(60) NOT NULL,
            old_value longtext NULL,
            new_value longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY subject_created (subject_id,created_at),
            KEY actor_created (actor_id,created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['notes']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            manager_id bigint(20) unsigned NOT NULL,
            agent_id bigint(20) unsigned NOT NULL,
            note_text longtext NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY manager_agent_created (manager_id,agent_id,created_at),
            KEY agent_created (agent_id,created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['messages']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            manager_id bigint(20) unsigned NOT NULL,
            agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            message_text longtext NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY manager_created (manager_id,created_at),
            KEY agent_created (agent_id,created_at)
        ) {$charset};");
        foreach ($tables as $table_name) {
            $like = method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($table_name) : addcslashes($table_name, '_%\\\\');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like)) !== $table_name) {
                error_log('[HelpCenter teams] Required team-management table could not be installed: ' . $table_name . '. Migration will retry on the next request.');
                return;
            }
        }
        update_option('hc_agent_team_management_db_version', self::DB_VERSION, false);
        self::migrate_existing_agents();
    }

    private static function staff_user($user_id) {
        $user = get_userdata(absint($user_id));
        if (!$user) return false;
        $roles = (array) $user->roles;
        return in_array('hc_support_agent', $roles, true) || in_array('hc_support_manager', $roles, true);
    }

    private static function is_manager($user_id) {
        $user = get_userdata(absint($user_id));
        return $user && (in_array('hc_support_manager', (array) $user->roles, true) || user_can($user, 'manage_options'));
    }

    private static function manager_ids($exclude_id = 0) {
        $users = get_users(array('role__in' => array('hc_support_manager'), 'orderby' => 'display_name', 'order' => 'ASC', 'number' => 500));
        $ids = array();
        foreach ((array) $users as $user) {
            if ((int) $user->ID !== absint($exclude_id)) $ids[] = (int) $user->ID;
        }
        return $ids;
    }

    public static function get_manager_options($exclude_id = 0, $include_assigned_admins = false) {
        $ids = self::manager_ids($exclude_id);
        if ($include_assigned_admins) {
            // Keep administrators visible as managers only when they already own
            // agents. The replacement selector separately offers admin fallbacks.
            global $wpdb;
            $tables = self::tables();
            $assigned_ids = $wpdb->get_col("SELECT DISTINCT manager_id FROM {$tables['teams']}");
            foreach ((array)$assigned_ids as $assigned_id) {
                $assigned_id = absint($assigned_id);
                if ($assigned_id !== absint($exclude_id) && user_can($assigned_id,'manage_options')) $ids[] = $assigned_id;
            }
            $ids = array_values(array_unique(array_filter($ids)));
        }
        if (!$ids) {
            $admins = get_users(array('role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ID', 'number' => 500));
            foreach ((array) $admins as $admin_id) {
                $admin_id = absint($admin_id);
                if ($admin_id && $admin_id !== absint($exclude_id)) {
                    $ids[] = $admin_id;
                    break;
                }
            }
        }
        $options = array();
        foreach ($ids as $id) {
            $user = get_userdata($id);
            if (!$user) continue;
            $options[] = array(
                'id' => (int) $id,
                'name' => (string) ($user->display_name ?: $user->user_login),
                'email' => (string) $user->user_email,
                'role' => in_array('hc_support_manager', (array) $user->roles, true) ? 'manager' : 'administrator',
            );
        }
        return $options;
    }

    public static function agents_for_manager($manager_id) {
        global $wpdb;
        $tables = self::tables();
        $ids = $wpdb->get_col($wpdb->prepare("SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC", absint($manager_id)));
        $ids = array_values(array_filter(array_map('absint', (array) $ids)));
        return $ids ? get_users(array('include'=>$ids,'orderby'=>'display_name','order'=>'ASC','number'=>500)) : array();
    }

    public static function default_manager_id($exclude_id = 0) {
        $options = self::get_manager_options($exclude_id);
        return !empty($options[0]['id']) ? (int) $options[0]['id'] : 0;
    }

    private static function valid_manager_id($manager_id, $agent_id = 0) {
        $manager_id = absint($manager_id);
        if (!$manager_id || $manager_id === absint($agent_id)) return false;
        return self::is_manager($manager_id);
    }

    public static function get_agent_manager_id($agent_id) {
        global $wpdb;
        $agent_id = absint($agent_id);
        if (!$agent_id) return 0;
        $tables = self::tables();
        $manager_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d",
            $agent_id
        ));
        if (!$manager_id) $manager_id = absint(get_user_meta($agent_id, 'hc_support_manager_id', true));
        if ($manager_id && self::valid_manager_id($manager_id, $agent_id)) return $manager_id;
        return self::default_manager_id($agent_id);
    }

    public static function manager_assignments_for_users($user_ids) {
        global $wpdb;
        $ids = array_values(array_unique(array_filter(array_map('absint', (array)$user_ids))));
        if (!$ids) return array();
        $tables = self::tables();
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT agent_id,manager_id FROM {$tables['teams']} WHERE agent_id IN ({$marks})", $ids), ARRAY_A);
        $map = array();
        foreach ((array)$rows as $row) $map[absint($row['agent_id'])] = absint($row['manager_id']);
        foreach ($ids as $id) {
            if (empty($map[$id]) || !self::valid_manager_id($map[$id], $id)) {
                $stored_meta = absint(get_user_meta($id, 'hc_support_manager_id', true));
                $map[$id] = $stored_meta && self::valid_manager_id($stored_meta, $id) ? $stored_meta : self::default_manager_id($id);
            }
        }
        return $map;
    }

    public static function assign_agent($agent_id, $manager_id, $actor_id = 0) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $manager_id = absint($manager_id);
        $agent_user = $agent_id ? get_userdata($agent_id) : false;
        if (!$agent_id || !$agent_user || (!in_array('hc_support_agent', (array) $agent_user->roles, true) && !in_array('hc_support_manager', (array) $agent_user->roles, true))) {
            return new WP_Error('invalid_team_agent', 'Choose an existing support agent.');
        }
        if (!self::valid_manager_id($manager_id, $agent_id)) {
            return new WP_Error('invalid_team_manager', 'Choose an active manager or the administrator fallback.');
        }
        $tables = self::tables();
        $old = (int) $wpdb->get_var($wpdb->prepare("SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d", $agent_id));
        $now = current_time('mysql');
        if ($old) {
            $saved = $wpdb->update($tables['teams'], array(
                'manager_id' => $manager_id,
                'updated_by' => absint($actor_id),
                'updated_at' => $now,
            ), array('agent_id' => $agent_id), array('%d','%d','%s'), array('%d'));
        } else {
            $saved = $wpdb->insert($tables['teams'], array(
                'agent_id' => $agent_id,
                'manager_id' => $manager_id,
                'updated_by' => absint($actor_id),
                'created_at' => $now,
                'updated_at' => $now,
            ), array('%d','%d','%d','%s','%s'));
        }
        if ($saved === false) return new WP_Error('team_assignment_failed', 'The manager assignment could not be saved. ' . $wpdb->last_error);
        update_user_meta($agent_id, 'hc_support_manager_id', $manager_id);
        if ($old !== $manager_id) self::audit($actor_id, $agent_id, 'manager_changed', array('manager_id' => $old), array('manager_id' => $manager_id));
        return true;
    }

    private static function migrate_existing_agents() {
        global $wpdb;
        $agents = get_users(array('role' => 'hc_support_agent', 'fields' => 'ID', 'number' => 1000));
        if (!$agents) {
            delete_option('hc_agent_team_management_migration_pending');
            return true;
        }
        $manager_id = self::default_manager_id();
        if (!$manager_id) {
            update_option('hc_agent_team_management_migration_pending', 1, false);
            error_log('[HelpCenter teams] No administrator or support manager exists; existing-agent migration will retry.');
            return false;
        }
        $tables = self::tables();
        $all_saved = true;
        foreach ($agents as $agent_id) {
            $agent_id = absint($agent_id);
            $stored = (int) $wpdb->get_var($wpdb->prepare("SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d", $agent_id));
            if ($stored && self::valid_manager_id($stored, $agent_id)) continue;
            $meta_manager = absint(get_user_meta($agent_id, 'hc_support_manager_id', true));
            $target_manager = $meta_manager && self::valid_manager_id($meta_manager, $agent_id) ? $meta_manager : $manager_id;
            $saved = self::assign_agent($agent_id, $target_manager, 0);
            if (is_wp_error($saved)) {
                $all_saved = false;
                error_log('[HelpCenter teams] Could not migrate agent ' . $agent_id . ': ' . $saved->get_error_message());
            }
        }
        if ($all_saved) delete_option('hc_agent_team_management_migration_pending');
        else update_option('hc_agent_team_management_migration_pending', 1, false);
        return $all_saved;
    }

    public static function is_queue_excluded($user_id, $product) {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        if (!$user_id || !in_array($product, array('helpcenter','hck'), true)) return false;
        $tables = self::tables();
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT is_excluded,expires_at FROM {$tables['queues']} WHERE user_id=%d AND product=%s",
            $user_id,
            $product
        ));
        if (!empty($wpdb->last_error)) {
            error_log('[HelpCenter teams] Queue participation could not be verified for agent ' . $user_id . ' (' . $product . '): ' . $wpdb->last_error);
            return true;
        }
        if (!$row || empty($row->is_excluded)) return false;
        if (!empty($row->expires_at)) {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $expiry = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row->expires_at, $zone);
            if ($expiry && $expiry->getTimestamp() <= current_datetime()->getTimestamp()) {
            $wpdb->update($tables['queues'], array('is_excluded'=>0,'reason'=>'','expires_at'=>null,'updated_at'=>current_time('mysql')), array('user_id'=>$user_id,'product'=>$product), array('%d','%s','%s','%s'), array('%d','%s'));
                return false;
            }
        }
        return true;
    }

    public static function queue_state($user_id, $product) {
        global $wpdb;
        $tables = self::tables();
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT is_excluded,reason,expires_at,updated_at,updated_by FROM {$tables['queues']} WHERE user_id=%d AND product=%s",
            $user_id,
            $product
        ), ARRAY_A);
        if (!$row) return array('excluded'=>false,'reason'=>'','expires_at'=>'','updated_at'=>'');
        $expired = false;
        if (!empty($row['expires_at'])) {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $expiry = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row['expires_at'], $zone);
            $expired = $expiry && $expiry->getTimestamp() <= current_datetime()->getTimestamp();
        }
        return array(
            'excluded'=>!empty($row['is_excluded']) && !$expired,
            'reason'=>(string) $row['reason'],
            'expires_at'=>$expired ? '' : (string) $row['expires_at'],
            'updated_at'=>(string) $row['updated_at'],
        );
    }

    public static function queue_states_for_users($user_ids) {
        global $wpdb;
        $ids = array_values(array_unique(array_filter(array_map('absint', (array)$user_ids))));
        $states = array();
        foreach ($ids as $id) $states[$id] = array(
            'helpcenter'=>array('excluded'=>false,'reason'=>'','expires_at'=>'','updated_at'=>''),
            'hck'=>array('excluded'=>false,'reason'=>'','expires_at'=>'','updated_at'=>''),
        );
        if (!$ids) return $states;
        $tables = self::tables();
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id,product,is_excluded,reason,expires_at,updated_at FROM {$tables['queues']} WHERE user_id IN ({$marks})",
            $ids
        ), ARRAY_A);
        $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $now = current_datetime()->getTimestamp();
        foreach ((array)$rows as $row) {
            $id = absint($row['user_id']);
            $product = sanitize_key($row['product']);
            if (!isset($states[$id][$product])) continue;
            $expiry = !empty($row['expires_at']) ? DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row['expires_at'], $zone) : false;
            $expired = $expiry && $expiry->getTimestamp() <= $now;
            $states[$id][$product] = array(
                'excluded'=>!empty($row['is_excluded']) && !$expired,
                'reason'=>(string)$row['reason'],
                'expires_at'=>$expired ? '' : (string)$row['expires_at'],
                'updated_at'=>(string)$row['updated_at'],
            );
        }
        return $states;
    }

    private static function set_queue_state($user_id, $product, $excluded, $reason, $expires_at, $actor_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        if (!self::staff_user($user_id) || !in_array($product, array('helpcenter','hck'), true)) {
            return new WP_Error('invalid_queue_agent', 'Choose a valid support agent and product queue.');
        }
        $expires = null;
        $expiry_timestamp = 0;
        if ($excluded && $expires_at !== '') {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $date = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $expires_at, $zone);
            $timestamp = $date ? $date->getTimestamp() : false;
            if (!$timestamp || $timestamp <= current_datetime()->getTimestamp()) return new WP_Error('invalid_queue_expiry', 'Queue exclusion expiry must be a future date and time.');
            $expiry_timestamp = $timestamp;
            $expires = wp_date('Y-m-d H:i:s', $timestamp, $zone);
        }
        $tables = self::tables();
        $old = self::queue_state($user_id, $product);
        $data = array(
            'user_id'=>$user_id,
            'product'=>$product,
            'is_excluded'=>$excluded ? 1 : 0,
            'reason'=>$excluded ? sanitize_text_field($reason) : '',
            'expires_at'=>$expires,
            'updated_by'=>absint($actor_id),
            'updated_at'=>current_time('mysql'),
        );
        $saved = $wpdb->replace($tables['queues'], $data, array('%d','%s','%d','%s','%s','%d','%s'));
        if (!$saved) return new WP_Error('queue_update_failed', 'Queue participation could not be saved. ' . $wpdb->last_error);
        wp_clear_scheduled_hook('hc_agent_team_expire_queue_exclusion', array($user_id, $product));
        if ($excluded && $expiry_timestamp) {
            if (!wp_schedule_single_event($expiry_timestamp, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product))) {
                error_log('[HelpCenter teams] Could not schedule queue exclusion expiry for agent ' . $user_id . ' (' . $product . '). The expiry remains enforced when the queue is next evaluated.');
            }
        }
        $new = array('excluded'=>(bool)$data['is_excluded'],'reason'=>$data['reason'],'expires_at'=>$expires ?: '');
        self::audit($actor_id, $user_id, 'queue_' . $product, $old, $new);
        if (!$excluded) {
            if ($product === 'helpcenter' && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
            if ($product === 'hck' && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'queue_participation_restored');
        }
        return true;
    }

    public static function expire_queue_exclusion($user_id, $product) {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        if (!$user_id || !in_array($product, array('helpcenter','hck'), true)) return;
        $tables = self::tables();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT is_excluded,reason,expires_at FROM {$tables['queues']} WHERE user_id=%d AND product=%s",
            $user_id,
            $product
        ));
        if (!$row || empty($row->is_excluded) || empty($row->expires_at)) return;
        $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $expiry = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row->expires_at, $zone);
        if (!$expiry) {
            error_log('[HelpCenter teams] Invalid stored queue expiry for agent ' . $user_id . ' (' . $product . ').');
            return;
        }
        if ($expiry->getTimestamp() > current_datetime()->getTimestamp()) {
            wp_schedule_single_event($expiry->getTimestamp(), 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
            return;
        }
        $old = array('excluded'=>true,'reason'=>(string)$row->reason,'expires_at'=>(string)$row->expires_at);
        $updated = $wpdb->update($tables['queues'], array(
            'is_excluded'=>0,
            'reason'=>'',
            'expires_at'=>null,
            'updated_by'=>0,
            'updated_at'=>current_time('mysql'),
        ), array('user_id'=>$user_id,'product'=>$product,'is_excluded'=>1,'expires_at'=>$row->expires_at), array('%d','%s','%s','%d','%s'), array('%d','%s','%d','%s'));
        if ($updated === false) {
            error_log('[HelpCenter teams] Queue exclusion expiry could not be applied for agent ' . $user_id . ' (' . $product . '): ' . $wpdb->last_error);
            return;
        }
        if ($updated === 0) return; // A newer admin change won the expiry race.
        self::audit(0, $user_id, 'queue_' . $product, $old, array('excluded'=>false,'reason'=>'','expires_at'=>'','expired'=>true));
        if ($product === 'helpcenter' && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        if ($product === 'hck' && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'queue_exclusion_expired');
    }

    private static function audit($actor_id, $subject_id, $action, $old, $new) {
        global $wpdb;
        $tables = self::tables();
        $wpdb->insert($tables['audit'], array(
            'actor_id'=>absint($actor_id),
            'subject_id'=>absint($subject_id),
            'action_key'=>sanitize_key($action),
            'old_value'=>wp_json_encode($old),
            'new_value'=>wp_json_encode($new),
            'created_at'=>current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s'));
    }

    private static function request_guard() {
        if (!is_user_logged_in() || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message'=>'Your session expired. Refresh the workspace and try again.'),403);
        }
    }

    private static function admin_guard() {
        self::request_guard();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        }
    }

    public static function default_manager_permissions() {
        return array('team_view','team_queue','team_assign','team_access','team_availability','team_capacity','team_announcements','team_bug_reports','team_notes','team_messages','team_metrics');
    }

    public static function product_access_enabled($user_id, $product) {
        $user_id=absint($user_id);
        $product=sanitize_key($product);
        if (!$user_id || !in_array($product,array('helpcenter','hck'),true)) return false;
        $access=get_user_meta($user_id,'hc_support_product_access',true);
        if (!is_array($access) || !array_key_exists($product,$access)) return true;
        return (bool)$access[$product];
    }

    public static function manager_permissions($manager_id) {
        $stored = get_user_meta(absint($manager_id),'hc_support_manager_permissions',true);
        if (!is_array($stored)) return self::default_manager_permissions();
        $allowed = self::default_manager_permissions();
        return array_values(array_intersect($allowed,array_map('sanitize_key',$stored)));
    }

    public static function actor_has_permission($actor_id, $permission) {
        $actor_id = absint($actor_id);
        $permission = sanitize_key($permission);
        if (!$actor_id || !$permission) return false;
        if (user_can($actor_id,'manage_options')) return true;
        $user = get_userdata($actor_id);
        if (!$user || !in_array('hc_support_manager',(array)$user->roles,true) || !user_can($actor_id,'hc_manage_support_team')) return false;
        return in_array($permission,self::manager_permissions($actor_id),true);
    }

    public static function actor_can_manage_agent($actor_id, $agent_id, $permission = 'team_view') {
        $actor_id = absint($actor_id);
        $agent_id = absint($agent_id);
        if (!$actor_id || !$agent_id || !self::actor_has_permission($actor_id,$permission)) return false;
        if (user_can($actor_id,'manage_options')) return true;
        $agent = get_userdata($agent_id);
        if (!$agent || !in_array('hc_support_agent',(array)$agent->roles,true)) return false;
        return self::get_agent_manager_id($agent_id) === $actor_id;
    }

    public static function admin_action() {
        global $wpdb;
        $task = sanitize_key(wp_unslash($_POST['task'] ?? ''));
        $actor_id = get_current_user_id();
        if (in_array($task,array('queue','assign_manager','team_message','product_access'),true)) {
            self::request_guard();
            $agent_id = absint($_POST['agent_id'] ?? 0);
            if ($task==='team_message') {
                if (!$agent_id) {
                    if (!self::actor_has_permission($actor_id,'team_messages')) wp_send_json_error(array('message'=>'Team message permission required.'),403);
                } elseif (!self::actor_can_manage_agent($actor_id,$agent_id,'team_messages')) {
                    wp_send_json_error(array('message'=>'You can post instructions only to your own team members.'),403);
                }
            } elseif ($task==='product_access') {
                if (!self::actor_can_manage_agent($actor_id,$agent_id,'team_access')) wp_send_json_error(array('message'=>'You do not have permission to change product access for this team member.'),403);
            } else {
                $permission = $task === 'queue' ? 'team_queue' : 'team_assign';
                if (!self::actor_can_manage_agent($actor_id,$agent_id,$permission)) {
                    wp_send_json_error(array('message'=>'You do not have permission to manage this team member.'),403);
                }
            }
        } else {
            self::admin_guard();
        }
        if ($task === 'permissions') {
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $manager = get_userdata($manager_id);
            if (!$manager || !in_array('hc_support_manager',(array)$manager->roles,true)) wp_send_json_error(array('message'=>'Choose an active support manager.'),404);
            $raw = wp_unslash($_POST['permissions'] ?? array());
            $raw = is_array($raw) ? array_map('sanitize_key',$raw) : array();
            $permissions = array_values(array_intersect(self::default_manager_permissions(),array_unique($raw)));
            update_user_meta($manager_id,'hc_support_manager_permissions',$permissions);
            self::audit($actor_id,$manager_id,'manager_permissions_changed',null,array('permissions'=>$permissions));
            wp_send_json_success(array('message'=>'Manager permissions saved.'));
        }
        if ($task === 'note') {
            self::request_guard();
            $agent_id = absint($_POST['agent_id'] ?? 0);
            if (!self::actor_can_manage_agent($actor_id,$agent_id,'team_notes')) {
                wp_send_json_error(array('message'=>'You are not allowed to view or write private notes for this agent.'),403);
            }
            $note = sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));
            $length = function_exists('mb_strlen') ? mb_strlen($note) : strlen($note);
            if ($length < 2 || $length > 5000) wp_send_json_error(array('message'=>'Enter a private note between 2 and 5,000 characters.'),400);
            $manager_id = user_can($actor_id,'manage_options') ? self::get_agent_manager_id($agent_id) : $actor_id;
            if (!$manager_id || !self::valid_manager_id($manager_id,$agent_id)) wp_send_json_error(array('message'=>'A valid manager is required to store this note.'),409);
            $tables = self::tables();
            $saved = $wpdb->insert($tables['notes'],array(
                'manager_id'=>$manager_id,
                'agent_id'=>$agent_id,
                'note_text'=>$note,
                'created_by'=>$actor_id,
                'created_at'=>current_time('mysql'),
            ),array('%d','%d','%s','%d','%s'));
            if (!$saved) wp_send_json_error(array('message'=>'The private coaching note could not be saved.'),500);
            self::audit($actor_id,$agent_id,'manager_private_note_added',null,array('note_id'=>(int)$wpdb->insert_id));
            wp_send_json_success(array('message'=>'Private coaching note saved.','note_id'=>(int)$wpdb->insert_id));
        }
        if ($task === 'product_access') {
            $agent_id=absint($_POST['agent_id']??0);
            $product=sanitize_key(wp_unslash($_POST['product']??''));
            $enabled=!empty($_POST['enabled']);
            if (!in_array($product,array('helpcenter','hck'),true)) wp_send_json_error(array('message'=>'Choose HelpCenter or HCK Ticket.'),400);
            $user=get_userdata($agent_id);
            if (!$user || !array_intersect(array('hc_support_agent','hc_support_manager'),(array)$user->roles)) wp_send_json_error(array('message'=>'Choose an active support account.'),404);
            $current=self::product_access_enabled($agent_id,$product);
            if ($current===$enabled) wp_send_json_success(array('message'=>'Product access is already in that state.'));
            $old_access=get_user_meta($agent_id,'hc_support_product_access',true);
            $access=is_array($old_access)?$old_access:array();
            $had_value=array_key_exists($product,$access);
            $previous_value=$had_value?$access[$product]:null;
            $access[$product]=$enabled?1:0;
            update_user_meta($agent_id,'hc_support_product_access',$access);
            $verify=get_user_meta($agent_id,'hc_support_product_access',true);
            if (!is_array($verify) || !array_key_exists($product,$verify) || (bool)$verify[$product]!==$enabled) {
                wp_send_json_error(array('message'=>'Product access could not be verified after saving.'),500);
            }
            $released=array();
            if (!$enabled) {
                if (!class_exists('HC_Agent_Portal') || !method_exists('HC_Agent_Portal','release_agent_product_access_work')) {
                    if ($had_value) { $access[$product]=$previous_value; update_user_meta($agent_id,'hc_support_product_access',$access); }
                    else { unset($access[$product]); if ($access) update_user_meta($agent_id,'hc_support_product_access',$access); else delete_user_meta($agent_id,'hc_support_product_access'); }
                    wp_send_json_error(array('message'=>'The product-specific assignment release service is unavailable. Access was restored; no access change was made.'),503);
                }
                $released=HC_Agent_Portal::release_agent_product_access_work($agent_id,$actor_id,$product);
                if (is_wp_error($released)) {
                    if ($had_value) { $access[$product]=$previous_value; update_user_meta($agent_id,'hc_support_product_access',$access); }
                    else { unset($access[$product]); if ($access) update_user_meta($agent_id,'hc_support_product_access',$access); else delete_user_meta($agent_id,'hc_support_product_access'); }
                    wp_send_json_error(array('message'=>'Product access was restored because existing assignments could not be safely returned: '.$released->get_error_message()),503);
                }
            }
            self::audit($actor_id,$agent_id,'product_access_'.$product,array('enabled'=>$current),array('enabled'=>$enabled));
            wp_send_json_success(array('message'=>strtoupper($product).' access '.($enabled?'enabled.':'disabled and existing product assignments safely returned to queue.'),'released'=>$released));
        }
        if ($task === 'team_message') {
            $agent_id=absint($_POST['agent_id']??0);
            $message=sanitize_textarea_field(wp_unslash($_POST['message']??''));
            $length=function_exists('mb_strlen')?mb_strlen($message):strlen($message);
            if ($length<2 || $length>3000) wp_send_json_error(array('message'=>'Enter a team instruction between 2 and 3,000 characters.'),400);
            if ($agent_id && !self::actor_can_manage_agent($actor_id,$agent_id,'team_messages')) wp_send_json_error(array('message'=>'This agent is outside your team.'),403);
            if ($agent_id) $manager_id=$actor_id;
            else $manager_id=$actor_id;
            $tables=self::tables();
            $saved=$wpdb->insert($tables['messages'],array(
                'manager_id'=>$manager_id,
                'agent_id'=>$agent_id,
                'message_text'=>$message,
                'created_by'=>$actor_id,
                'created_at'=>current_time('mysql'),
            ),array('%d','%d','%s','%d','%s'));
            if (!$saved) wp_send_json_error(array('message'=>'The team instruction could not be saved.'),500);
            self::audit($actor_id,$agent_id?:$manager_id,'team_message_posted',null,array('message_id'=>(int)$wpdb->insert_id,'agent_id'=>$agent_id));
            wp_send_json_success(array('message'=>'Team instruction posted.','id'=>(int)$wpdb->insert_id));
        }
        if ($task === 'assign_manager') {
            $agent_id = absint($_POST['agent_id'] ?? 0);
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $saved = self::assign_agent($agent_id, $manager_id, $actor_id);
            if (is_wp_error($saved)) wp_send_json_error(array('message'=>$saved->get_error_message()),400);
            wp_send_json_success(array('message'=>'Agent manager assignment updated.'));
        }
        if ($task === 'queue') {
            $product = sanitize_key(wp_unslash($_POST['product'] ?? ''));
            $excluded = !empty($_POST['excluded']);
            $reason = sanitize_text_field(wp_unslash($_POST['reason'] ?? ''));
            $expires = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
            $saved = self::set_queue_state(absint($_POST['agent_id'] ?? 0), $product, $excluded, $reason, $expires, $actor_id);
            if (is_wp_error($saved)) wp_send_json_error(array('message'=>$saved->get_error_message()),400);
            wp_send_json_success(array('message'=>$excluded ? 'Agent excluded from the ' . strtoupper($product) . ' assignment queue.' : 'Agent restored to the ' . strtoupper($product) . ' assignment queue.'));
        }
        if ($task === 'bulk_queue') {
            $raw = wp_unslash($_POST['agent_ids'] ?? array());
            $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('absint',$raw)))) : array();
            if (!$ids || count($ids)>100) wp_send_json_error(array('message'=>'Select between 1 and 100 agents for a bulk queue change.'),400);
            $product = sanitize_key(wp_unslash($_POST['product'] ?? ''));
            $excluded = !empty($_POST['excluded']);
            $reason = sanitize_text_field(wp_unslash($_POST['reason'] ?? ''));
            $expires = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
            $changed = 0; $failed = array();
            foreach ($ids as $id) {
                $saved = self::set_queue_state($id,$product,$excluded,$reason,$expires,$actor_id);
                if (is_wp_error($saved)) $failed[] = '#'.$id.': '.$saved->get_error_message();
                else $changed++;
            }
            if ($failed) wp_send_json_error(array('message'=>$changed.' agent(s) updated; '.count($failed).' failed. '.implode(' | ',array_slice($failed,0,3)),'updated'=>$changed,'failed'=>$failed),207);
            wp_send_json_success(array('message'=>$changed.' agent(s) updated in the '.strtoupper($product).' queue.','updated'=>$changed));
        }
        if ($task === 'bulk_assign_manager') {
            $raw = wp_unslash($_POST['agent_ids'] ?? array());
            $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('absint',$raw)))) : array();
            $manager_id = absint($_POST['manager_id'] ?? 0);
            if (!$ids || count($ids)>100) wp_send_json_error(array('message'=>'Select between 1 and 100 agents for a bulk manager transfer.'),400);
            if (!self::valid_manager_id($manager_id)) wp_send_json_error(array('message'=>'Choose an active replacement manager.'),400);
            if ($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'A safe team transfer could not start.'),503);
            $failed = array();
            foreach ($ids as $id) {
                $saved = self::assign_agent($id,$manager_id,$actor_id);
                if (is_wp_error($saved)) { $failed[]='#'.$id.': '.$saved->get_error_message(); break; }
            }
            if ($failed) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'No manager transfers were committed. '.$failed[0]),400);
            }
            $wpdb->query('COMMIT');
            wp_send_json_success(array('message'=>count($ids).' agent(s) transferred to the selected manager.','updated'=>count($ids)));
        }
        if ($task === 'role') {
            $agent_id = absint($_POST['agent_id'] ?? 0);
            $target_role = sanitize_key(wp_unslash($_POST['role'] ?? 'agent'));
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $user = get_userdata($agent_id);
            if (!$user || !in_array('hc_support_agent',(array)$user->roles,true) && !in_array('hc_support_manager',(array)$user->roles,true)) wp_send_json_error(array('message'=>'Support account not found.'),404);
            if (!in_array($target_role,array('agent','manager'),true)) wp_send_json_error(array('message'=>'Choose a valid support role.'),400);
            $tables = self::tables();
            $is_manager = in_array('hc_support_manager',(array)$user->roles,true);
            if ($target_role === 'manager') {
                if ($is_manager) wp_send_json_success(array('message'=>'This account is already a manager.'));
                $wpdb->delete($tables['teams'],array('agent_id'=>$agent_id),array('%d'));
                $user->set_role('hc_support_manager');
                self::audit($actor_id,$agent_id,'role_changed',array('role'=>'agent'),array('role'=>'manager'));
                wp_send_json_success(array('message'=>'Agent promoted to support manager.'));
            }
            if (!$is_manager) wp_send_json_success(array('message'=>'This account is already an agent.'));
            $replacement = $manager_id ?: self::default_manager_id($agent_id);
            if (!self::valid_manager_id($replacement,$agent_id)) wp_send_json_error(array('message'=>'Select another active manager before changing this manager into an agent.'),400);
            if ($wpdb->query('START TRANSACTION') === false) wp_send_json_error(array('message'=>'Role change could not start safely. No changes were made.'),503);
            $team_agent_ids = $wpdb->get_col($wpdb->prepare("SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d",$agent_id));
            $old_team_count = count((array)$team_agent_ids);
            $moved = true;
            if ($old_team_count) {
                $moved = $wpdb->update($tables['teams'],array('manager_id'=>$replacement,'updated_by'=>$actor_id,'updated_at'=>current_time('mysql')),array('manager_id'=>$agent_id),array('%d','%d','%s'),array('%d'));
            }
            if ($moved === false) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The manager team could not be transferred. The role was not changed.'),500);
            }
            $assigned = self::assign_agent($agent_id,$replacement,$actor_id);
            if (is_wp_error($assigned)) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>$assigned->get_error_message()),500);
            }
            $user->set_role('hc_support_agent');
            $wpdb->query('COMMIT');
            foreach ((array)$team_agent_ids as $team_agent_id) update_user_meta(absint($team_agent_id), 'hc_support_manager_id', $replacement);
            self::audit($actor_id,$agent_id,'role_changed',array('role'=>'manager'),array('role'=>'agent','manager_id'=>$replacement,'transferred_agents'=>$old_team_count));
            wp_send_json_success(array('message'=>'Manager changed to agent and their team was transferred.'));
        }
        if ($task === 'delete_manager') {
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $replacement_id = absint($_POST['replacement_id'] ?? 0);
            $manager = get_userdata($manager_id);
            if (!$manager || !in_array('hc_support_manager',(array)$manager->roles,true)) wp_send_json_error(array('message'=>'Support manager not found.'),404);
            $hc_owned = function_exists('hck_get_agent_helpcenter_workload_count') ? hck_get_agent_helpcenter_workload_count($manager_id) : null;
            $hck_owned = function_exists('hck_get_agent_ticket_workload_count') ? hck_get_agent_ticket_workload_count($manager_id) : null;
            if (!is_numeric($hc_owned) || !is_numeric($hck_owned) || (int)$hc_owned<0 || (int)$hck_owned<0) {
                wp_send_json_error(array('message'=>'The manager’s active HC/HCK workload could not be verified. Reassign or resolve their work and retry; the manager account was not deleted.'),503);
            }
            if ((int)$hc_owned>0 || (int)$hck_owned>0) {
                wp_send_json_error(array('message'=>'This manager still owns '.(int)$hc_owned.' HelpCenter conversation(s) and '.(int)$hck_owned.' HCK ticket(s). Reassign those items before deleting the account. Existing ownership has been preserved.'),409);
            }
            if (!$replacement_id) $replacement_id = self::default_manager_id($manager_id);
            if (!self::valid_manager_id($replacement_id,$manager_id)) wp_send_json_error(array('message'=>'Choose another active manager or administrator before deleting this manager.'),400);
            if (!class_exists('HC_Agent_Portal')) wp_send_json_error(array('message'=>'Agent account services are unavailable.'),503);
            $released = HC_Agent_Portal::force_logout_agent_account($manager_id,$actor_id,'The support manager account is being removed by an administrator.');
            if (is_wp_error($released)) wp_send_json_error(array('message'=>'Manager account was not deleted: '.$released->get_error_message()),500);
            $tables = self::tables();
            if ($wpdb->query('START TRANSACTION') === false) wp_send_json_error(array('message'=>'Team transfer could not start safely. The manager remains in place but is signed out.'),503);
            $team_ids = $wpdb->get_col($wpdb->prepare("SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d", $manager_id));
            $moved = $wpdb->update($tables['teams'],array('manager_id'=>$replacement_id,'updated_by'=>$actor_id,'updated_at'=>current_time('mysql')),array('manager_id'=>$manager_id),array('%d','%d','%s'),array('%d'));
            if ($moved === false) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The team transfer failed. The manager was not deleted.'),500);
            }
            $wpdb->query('COMMIT');
            foreach ((array)$team_ids as $team_agent_id) update_user_meta(absint($team_agent_id), 'hc_support_manager_id', $replacement_id);
            $team_count = max(0,(int)$moved);
            require_once ABSPATH . 'wp-admin/includes/user.php';
            if (!wp_delete_user($manager_id)) wp_send_json_error(array('message'=>'The team was transferred, but WordPress could not delete the manager account. The account remains logged out.'),500);
            self::audit($actor_id,$manager_id,'manager_deleted',array('team_size'=>$team_count),array('replacement_manager_id'=>$replacement_id));
            wp_send_json_success(array('message'=>'Manager deleted and ' . $team_count . ' agent(s) transferred.'));
        }
        wp_send_json_error(array('message'=>'Unknown team-management action.'),400);
    }

    public static function role_changed($user_id, $new_role, $old_roles = array()) {
        $user_id = absint($user_id);
        $old_roles = (array)$old_roles;
        $was_agent = in_array('hc_support_agent',$old_roles,true);
        $was_manager = in_array('hc_support_manager',$old_roles,true);
        if (($was_agent && $new_role !== 'hc_support_agent') || ($was_manager && $new_role !== 'hc_support_manager')) {
            global $wpdb;
            $tables = self::tables();
            $team_ids = $wpdb->get_col($wpdb->prepare("SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d", $user_id));
            $replacement_id = self::default_manager_id($user_id);
            if ($was_manager && $new_role === 'hc_support_agent') {
                $existing_assignment = self::get_agent_manager_id($user_id);
                if ($existing_assignment && self::valid_manager_id($existing_assignment,$user_id)) $replacement_id = $existing_assignment;
            }
            if ($replacement_id) {
                $wpdb->update($tables['teams'],array('manager_id'=>$replacement_id,'updated_by'=>0,'updated_at'=>current_time('mysql')),array('manager_id'=>$user_id),array('%d','%d','%s'),array('%d'));
                foreach ((array)$team_ids as $team_agent_id) update_user_meta(absint($team_agent_id),'hc_support_manager_id',$replacement_id);
            }
            if ($was_manager && $new_role === 'hc_support_agent' && $replacement_id) {
                self::assign_agent($user_id,$replacement_id,0);
            } else {
                $wpdb->delete($tables['teams'],array('agent_id'=>$user_id),array('%d'));
                delete_user_meta($user_id, 'hc_support_manager_id');
            }
        }
        if ($new_role === 'hc_support_agent' && !self::get_agent_manager_id($user_id)) {
            $fallback = self::default_manager_id($user_id);
            if ($fallback) self::assign_agent($user_id,$fallback,0);
        }
    }

    public static function cleanup_deleted_user($user_id, $reassign = 0, $user = null) {
        global $wpdb;
        $tables = self::tables();
        $id = absint($user_id);
        if (!$id) return;
        $fallback = self::default_manager_id($id);
        $direct_report_ids = $wpdb->get_col($wpdb->prepare("SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d", $id));
        if ($fallback) {
            $wpdb->update($tables['teams'],array('manager_id'=>$fallback,'updated_by'=>0,'updated_at'=>current_time('mysql')),array('manager_id'=>$id),array('%d','%d','%s'),array('%d'));
            foreach ((array)$direct_report_ids as $direct_report_id) update_user_meta(absint($direct_report_id),'hc_support_manager_id',$fallback);
        }
        $wpdb->delete($tables['teams'],array('agent_id'=>$id),array('%d'));
        delete_user_meta($id, 'hc_support_manager_id');
        $wpdb->delete($tables['queues'],array('user_id'=>$id),array('%d'));
    }

    public static function render_admin_panel() {
        if (!current_user_can('manage_options')) return;
        global $wpdb;
        $tables = self::tables();
        $activity = $wpdb->get_results("SELECT * FROM {$tables['audit']} ORDER BY id DESC LIMIT 25");
        $agents = get_users(array('role'=>'hc_support_agent','orderby'=>'display_name','order'=>'ASC','number'=>1000));
        $agent_ids = array_map('absint', wp_list_pluck($agents, 'ID'));
        $manager_assignments = self::manager_assignments_for_users($agent_ids);
        $queue_states = self::queue_states_for_users($agent_ids);
        $excluded_agent_ids = array();
        foreach ($agent_ids as $agent_id) if (!empty($queue_states[$agent_id]['helpcenter']['excluded']) || !empty($queue_states[$agent_id]['hck']['excluded'])) $excluded_agent_ids[] = $agent_id;
        $managers = self::get_manager_options(0, true);
        $replacement_options = $managers;
        $admin_replacements = get_users(array('role'=>'administrator','orderby'=>'display_name','order'=>'ASC','number'=>500));
        foreach ((array)$admin_replacements as $admin_replacement) {
            $admin_id = (int)$admin_replacement->ID;
            $exists = false;
            foreach ($replacement_options as $option) if ((int)$option['id'] === $admin_id) $exists = true;
            if (!$exists) $replacement_options[] = array('id'=>$admin_id,'name'=>(string)($admin_replacement->display_name?:$admin_replacement->user_login),'email'=>(string)$admin_replacement->user_email,'role'=>'administrator');
        }
        ?>
        <section class="hc-agents-card hc-agent-teams" id="hc-agent-teams">
            <div class="hc-agents-card-head"><div><span class="hc-agents-kicker">TEAM OWNERSHIP &amp; ROUTING</span><h2>Teams &amp; management</h2><p>Every support agent belongs to one manager. Queue participation is independent of login and availability.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-people-group"></i></span></div>
            <div class="hc-agent-team-summary">
                <div><strong><?php echo count($managers); ?></strong><span>Managers available for assignment</span></div>
                <div><strong><?php echo count($agents); ?></strong><span>Support agents</span></div>
                <div><strong><?php echo count($excluded_agent_ids); ?></strong><span>Agents excluded from at least one queue</span></div>
            </div>
            <div class="hc-agent-team-manager-toolbar"><div><strong>Manager directory</strong><small>Create a manager account or promote an existing agent without creating a duplicate staff account.</small></div><a class="button button-primary" href="<?php echo esc_url(add_query_arg(array('agent_view'=>'create','account_type'=>'manager'))); ?>"><i class="fa-solid fa-user-tie"></i> Create manager</a></div>
            <div class="hc-agent-team-manager-list">
            <?php foreach ($managers as $manager_option): $mid=(int)$manager_option['id']; $members=self::agents_for_manager($mid); $manager_hc=$manager_option['role']==='manager'?self::queue_state($mid,'helpcenter'):array('excluded'=>false,'reason'=>'','expires_at'=>''); $manager_hck=$manager_option['role']==='manager'?self::queue_state($mid,'hck'):array('excluded'=>false,'reason'=>'','expires_at'=>''); $manager_permissions=$manager_option['role']==='manager'?self::manager_permissions($mid):array(); ?>
                <article class="hc-agent-team-manager-card">
                    <header><span class="hc-agent-team-avatar"><i class="fa-solid fa-user-tie"></i></span><span class="hc-agent-team-manager-identity"><strong><?php echo esc_html($manager_option['name']); ?></strong><small><?php echo esc_html($manager_option['email']); ?> · <?php echo $manager_option['role']==='administrator'?'Administrator fallback':'Support manager'; ?></small></span><span class="hc-agent-team-count"><?php echo count($members); ?> agents</span></header>
                    <div class="hc-agent-team-members"><?php if (!$members): ?><span>No agents assigned yet.</span><?php else: foreach ($members as $member): ?><span><?php echo esc_html($member->display_name?:$member->user_login); ?></span><?php endforeach; endif; ?></div>
                    <?php if ($manager_option['role']==='manager'): ?>
                    <details class="hc-agent-manager-permissions">
                        <summary><i class="fa-solid fa-shield-halved"></i><span>Manager permissions</span><i class="fa-solid fa-chevron-down"></i></summary>
                        <div class="hc-agent-manager-permissions-grid">
                            <?php
                            $permission_labels=array(
                                'team_view'=>'View own team',
                                'team_queue'=>'Control own team queue participation',
                                'team_assign'=>'Manage own team membership',
                                'team_access'=>'Enable or disable own team product access',
                                'team_availability'=>'Change own team availability',
                                'team_capacity'=>'Adjust own team product capacities',
                                'team_announcements'=>'Publish to own team',
                                'team_bug_reports'=>'Triage own team bug reports',
                                'team_notes'=>'Private coaching notes',
                                'team_messages'=>'Post team instructions and messages',
                                'team_metrics'=>'View team workload metrics'
                            );
                            foreach($permission_labels as $permission_key=>$permission_label):
                            ?>
                                <label><input type="checkbox" data-manager-permission="<?php echo esc_attr($permission_key); ?>" <?php checked(in_array($permission_key,$manager_permissions,true)); ?>><?php echo esc_html($permission_label); ?></label>
                            <?php endforeach; ?>
                            <button type="button" class="button button-small" data-save-manager-permissions="<?php echo $mid; ?>">Save permissions</button>
                        </div>
                    </details>
                    <div class="hc-agent-manager-queue-controls">
                        <strong>Manager queue participation</strong>
                        <label class="hc-agent-queue-check"><input type="checkbox" data-manager-queue="helpcenter" data-current-enabled="<?php echo $manager_hc['excluded']?'0':'1'; ?>" <?php checked(!$manager_hc['excluded']); ?>> Receive new HelpCenter chats</label>
                        <?php if ($manager_hc['excluded']): ?><small class="hc-agent-queue-note">Excluded<?php echo $manager_hc['reason']!==''?' · '.esc_html($manager_hc['reason']):''; ?><?php echo $manager_hc['expires_at']!==''?' · until '.esc_html($manager_hc['expires_at']):' · until restored'; ?></small><?php endif; ?>
                        <label class="hc-agent-queue-check"><input type="checkbox" data-manager-queue="hck" data-current-enabled="<?php echo $manager_hck['excluded']?'0':'1'; ?>" <?php checked(!$manager_hck['excluded']); ?>> Receive new HCK tickets</label>
                        <?php if ($manager_hck['excluded']): ?><small class="hc-agent-queue-note">Excluded<?php echo $manager_hck['reason']!==''?' · '.esc_html($manager_hck['reason']):''; ?><?php echo $manager_hck['expires_at']!==''?' · until '.esc_html($manager_hck['expires_at']):' · until restored'; ?></small><?php endif; ?>
                        <button type="button" class="button button-small" data-manager-queue-save="<?php echo $mid; ?>">Save manager queue settings</button>
                    </div>
                    <div class="hc-agent-manager-delete">
                        <label><span>Transfer this team to</span><select data-manager-replacement="<?php echo $mid; ?>"><?php foreach ($replacement_options as $replacement): if ((int)$replacement['id']===$mid) continue; ?><option value="<?php echo (int)$replacement['id']; ?>"><?php echo esc_html($replacement['name']); ?></option><?php endforeach; ?></select></label>
                        <div class="hc-agent-manager-actions"><button type="button" class="button" data-demote-manager="<?php echo $mid; ?>" <?php disabled(count($replacement_options)<2); ?>>Transfer team &amp; convert to agent</button><button type="button" class="button" data-delete-manager="<?php echo $mid; ?>" <?php disabled(count($replacement_options)<2); ?>>Transfer team &amp; delete manager</button></div>
                    </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            </div>
            <div class="hc-agent-team-table-wrap">
                <div class="hc-agent-team-table-heading"><strong>Agent manager assignments &amp; queue participation</strong><small>Existing tickets and conversations are not moved by these controls.</small></div>
                <table class="widefat striped"><thead><tr><th>Agent</th><th>Assigned manager</th><th>Role</th><th>Queue participation</th><th>Actions</th></tr></thead><tbody>
                <?php foreach ($agents as $agent): $manager_id=(int)($manager_assignments[(int)$agent->ID]??0); $hc=$queue_states[(int)$agent->ID]['helpcenter']??array('excluded'=>false,'reason'=>'','expires_at'=>''); $hck=$queue_states[(int)$agent->ID]['hck']??array('excluded'=>false,'reason'=>'','expires_at'=>''); ?>
                    <tr data-team-agent="<?php echo (int)$agent->ID; ?>">
                        <td><strong><?php echo esc_html($agent->display_name?:$agent->user_login); ?></strong><small><?php echo esc_html($agent->user_email); ?></small></td>
                        <td><select data-team-manager="<?php echo (int)$agent->ID; ?>"><?php foreach ($managers as $option): ?><option value="<?php echo (int)$option['id']; ?>" <?php selected($manager_id,(int)$option['id']); ?>><?php echo esc_html($option['name']); ?></option><?php endforeach; ?></select></td>
                        <td><select data-team-role="<?php echo (int)$agent->ID; ?>"><option value="agent" selected>Support agent</option><option value="manager">Promote to manager</option></select></td>
                        <td><label class="hc-agent-queue-check"><input type="checkbox" data-team-queue="helpcenter" data-current-enabled="<?php echo $hc['excluded']?'0':'1'; ?>" <?php checked(!$hc['excluded']); ?>> Receive HelpCenter chats</label><?php if ($hc['excluded']): ?><small class="hc-agent-queue-note">Excluded<?php echo $hc['reason']!==''?' · '.esc_html($hc['reason']):''; ?><?php echo $hc['expires_at']!==''?' · until '.esc_html($hc['expires_at']):' · until restored'; ?></small><?php endif; ?><label class="hc-agent-queue-check"><input type="checkbox" data-team-queue="hck" data-current-enabled="<?php echo $hck['excluded']?'0':'1'; ?>" <?php checked(!$hck['excluded']); ?>> Receive new HCK tickets</label><?php if ($hck['excluded']): ?><small class="hc-agent-queue-note">Excluded<?php echo $hck['reason']!==''?' · '.esc_html($hck['reason']):''; ?><?php echo $hck['expires_at']!==''?' · until '.esc_html($hck['expires_at']):' · until restored'; ?></small><?php endif; ?></td>
                        <td><button type="button" class="button button-small" data-team-save="<?php echo (int)$agent->ID; ?>">Save</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
            </div>
            <label class="hc-agent-queue-expiry"><span>Optional expiry for queue changes</span><input type="datetime-local" id="hc-agent-team-queue-expiry"><small>Applied only to queues changed in this save. Leave empty for permanent exclusion.</small></label>
            <label class="hc-agent-queue-expiry"><span>Optional reason for queue changes</span><input type="text" id="hc-agent-team-queue-reason" maxlength="500" placeholder="e.g. Training, leave or temporarily unavailable"></label>
            <div class="hc-agent-team-audit">
                <div class="hc-agent-team-table-heading"><strong>Recent team activity</strong><small>Manager changes, role changes and queue participation updates</small></div>
                <?php if (!$activity): ?><p class="hc-agent-team-no-activity">No team activity has been recorded yet.</p><?php else: ?>
                <div class="hc-agent-team-audit-wrap"><table class="widefat striped"><thead><tr><th>Action</th><th>Account</th><th>Changed by</th><th>Date</th></tr></thead><tbody>
                <?php foreach ($activity as $event): $actor=get_userdata((int)$event->actor_id); $subject=get_userdata((int)$event->subject_id); $action_label=ucwords(str_replace(array('_','-'),' ',(string)$event->action_key)); ?>
                    <tr><td><?php echo esc_html($action_label); ?></td><td><?php echo esc_html($subject?($subject->display_name?:$subject->user_login):'Deleted account #'.(int)$event->subject_id); ?></td><td><?php echo esc_html($actor?($actor->display_name?:$actor->user_login):'System'); ?></td><td><?php echo esc_html((string)$event->created_at); ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
                <?php endif; ?>
            </div>
            <div id="hc-agent-team-status" role="status" aria-live="polite"></div>
        </section>
        <style id="hc-agent-team-management-style">
        #hc-agents-admin .hc-agent-teams{margin:18px 0}
        #hc-agents-admin .hc-agent-team-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:16px}
        #hc-agents-admin .hc-agent-team-summary>div{display:grid;gap:4px;padding:13px;border:1px solid #e9edf4;border-radius:11px;background:#fafbfe}
        #hc-agents-admin .hc-agent-team-summary strong{font-size:21px;color:#303b54}
        #hc-agents-admin .hc-agent-team-summary span,#hc-agents-admin .hc-agent-team-manager-identity small{font-size:10px;color:#7b8799}
        #hc-agents-admin .hc-agent-team-manager-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:18px}
        #hc-agents-admin .hc-agent-team-manager-card{min-width:0;padding:13px;border:1px solid #e6eaf2;border-radius:12px;background:#fff}
        #hc-agents-admin .hc-agent-team-manager-card header{display:flex;align-items:center;gap:9px}
        #hc-agents-admin .hc-agent-team-avatar{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:#f0efff;color:#5146bd}
        #hc-agents-admin .hc-agent-team-manager-identity{display:grid;gap:3px;min-width:0;flex:1}
        #hc-agents-admin .hc-agent-team-manager-identity strong{font-size:12px;color:#303a51}
        #hc-agents-admin .hc-agent-team-count{padding:5px 8px;border-radius:20px;background:#f1f3f8;color:#59667c;font-size:9px}
        #hc-agents-admin .hc-agent-team-members{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0;color:#778297;font-size:10px}
        #hc-agents-admin .hc-agent-team-members span{padding:5px 7px;border-radius:7px;background:#f5f6fa}
        #hc-agents-admin .hc-agent-manager-delete{display:flex;align-items:flex-end;gap:8px;padding-top:10px;border-top:1px solid #edf0f4}
        #hc-agents-admin .hc-agent-manager-delete label,#hc-agents-admin .hc-agent-queue-expiry{display:grid;gap:5px;flex:1;color:#59667c;font-size:10px;font-weight:700}
        #hc-agents-admin .hc-agent-team-table-wrap{overflow:auto}
        #hc-agents-admin .hc-agent-team-table-heading{display:flex;justify-content:space-between;gap:10px;margin-bottom:9px}
        #hc-agents-admin .hc-agent-team-table-heading strong{font-size:12px;color:#334057}
        #hc-agents-admin .hc-agent-team-table-heading small{font-size:9px;color:#8993a4}
        #hc-agents-admin .hc-agent-team-table-wrap table{min-width:760px}
        #hc-agents-admin .hc-agent-team-table-wrap td small{display:block;margin-top:3px;color:#8b95a5;font-size:9px}
        #hc-agents-admin .hc-agent-team-table-wrap select,#hc-agents-admin .hc-agent-manager-delete select{max-width:190px;min-height:34px;font-size:10px}
        #hc-agents-admin .hc-agent-queue-check{display:block;margin:4px 0;font-size:10px;color:#58667c}
        #hc-agents-admin .hc-agent-queue-check input{width:auto;min-height:0}
        #hc-agents-admin .hc-agent-queue-note{display:block;margin:0 0 5px 18px;color:#ad5a38;font-size:9px;max-width:220px}
        #hc-agents-admin .hc-agent-team-manager-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 12px;padding:12px 14px;border:1px solid #e7ebf2;border-radius:11px;background:#fff}
        #hc-agents-admin .hc-agent-team-manager-toolbar>div{display:grid;gap:4px;min-width:0}
        #hc-agents-admin .hc-agent-team-manager-toolbar strong{color:#33435c;font-size:11px}
        #hc-agents-admin .hc-agent-team-manager-toolbar small{color:#8995a8;font-size:9px;line-height:1.45}
        #hc-agents-admin .hc-agent-team-manager-toolbar a{display:inline-flex;align-items:center;gap:7px;flex:0 0 auto}
        #hc-agents-admin .hc-agent-manager-permissions{margin:10px 0;padding:9px;border:1px solid #e8eaf2;border-radius:9px;background:#fbfcff}
        #hc-agents-admin .hc-agent-manager-permissions summary{display:flex;align-items:center;gap:7px;color:#53627a;font-size:10px;font-weight:800;cursor:pointer;list-style:none}
        #hc-agents-admin .hc-agent-manager-permissions summary::-webkit-details-marker{display:none}
        #hc-agents-admin .hc-agent-manager-permissions summary i:first-child{color:#7168c7}
        #hc-agents-admin .hc-agent-manager-permissions summary i:last-child{margin-left:auto;color:#9aa4b3}
        #hc-agents-admin .hc-agent-manager-permissions-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin-top:11px}
        #hc-agents-admin .hc-agent-manager-permissions-grid label{display:flex;align-items:flex-start;gap:6px;color:#65738a;font-size:9px;font-weight:650;line-height:1.4}
        #hc-agents-admin .hc-agent-manager-permissions-grid input{width:auto;min-height:0;margin:0}
        #hc-agents-admin .hc-agent-manager-permissions-grid button{grid-column:1/-1;justify-self:start}
        @media(max-width:560px){#hc-agents-admin .hc-agent-team-manager-toolbar{align-items:stretch;flex-direction:column}#hc-agents-admin .hc-agent-manager-permissions-grid{grid-template-columns:1fr}}
        #hc-agents-admin .hc-agent-manager-queue-controls{margin:12px 0;padding:10px;border:1px solid #edf0f5;border-radius:9px;background:#fafbfe}
        #hc-agents-admin .hc-agent-manager-queue-controls>strong{display:block;margin-bottom:7px;font-size:10px;color:#43516a}
        #hc-agents-admin .hc-agent-manager-queue-controls button{margin-top:5px;font-size:10px}
        #hc-agents-admin .hc-agent-manager-actions{display:flex;flex-wrap:wrap;gap:6px}
        #hc-agents-admin .hc-agent-manager-actions button{font-size:10px;padding:4px 8px}
        #hc-agents-admin .hc-agent-team-audit{margin-top:20px;padding-top:15px;border-top:1px solid #eceef4}
        #hc-agents-admin .hc-agent-team-audit-wrap{overflow:auto}
        #hc-agents-admin .hc-agent-team-audit table{min-width:560px}
        #hc-agents-admin .hc-agent-team-audit th{font-size:9px;text-transform:uppercase;color:#7d8799}
        #hc-agents-admin .hc-agent-team-audit td{font-size:10px;color:#526078}
        #hc-agents-admin .hc-agent-team-no-activity{font-size:11px;color:#8892a2}
        #hc-agents-admin .hc-agent-queue-expiry{margin-top:12px;max-width:420px}
        #hc-agents-admin .hc-agent-team-status{margin-top:9px}
        @media(max-width:760px){#hc-agents-admin .hc-agent-team-summary{grid-template-columns:1fr 1fr}#hc-agents-admin .hc-agent-team-manager-list{grid-template-columns:1fr}#hc-agents-admin .hc-agent-manager-delete{align-items:stretch;flex-direction:column}}
        </style>
        <script id="hc-agent-team-management-script">
        (function(){
            var root=document.getElementById('hc-agents-admin');if(!root)return;
            var box=root.querySelector('#hc-agent-team-status'),ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
            function request(data){var fd=new FormData();fd.append('action','hc_agent_team_admin');fd.append('nonce',nonce);Object.keys(data).forEach(function(key){fd.append(key,data[key])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function report(message,error){if(box){box.textContent=message;box.style.color=error?'#b42318':'#21845e'}if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,error?'error':'success')}
            root.querySelectorAll('[data-team-save]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.teamSave,row=button.closest('tr'),manager=row.querySelector('[data-team-manager]'),role=row.querySelector('[data-team-role]'),managerChanged=true;
                    button.disabled=true;
                    try{
                        if(manager&&manager.value){var moved=await request({task:'assign_manager',agent_id:id,manager_id:manager.value});if(!moved.success)throw new Error(moved.data&&moved.data.message||'Manager assignment failed')}
                        if(role&&role.value==='manager'){var promoted=await request({task:'role',agent_id:id,role:'manager'});if(!promoted.success)throw new Error(promoted.data&&promoted.data.message||'Role change failed')}
                        var expiry=root.querySelector('#hc-agent-team-queue-expiry'),reason=root.querySelector('#hc-agent-team-queue-reason');
                        for(var i=0;i<2;i++){
                            var product=i===0?'helpcenter':'hck',choice=row.querySelector('[data-team-queue="'+product+'"]');
                            if(choice){var enabled=choice.checked?'1':'0',original=choice.dataset.currentEnabled;if(enabled!==original){var saved=await request({task:'queue',agent_id:id,product:product,excluded:choice.checked?'0':'1',reason:reason?reason.value:'',expires_at:expiry?expiry.value:''});if(!saved.success)throw new Error(saved.data&&saved.data.message||'Queue participation update failed');choice.dataset.currentEnabled=enabled;}}
                        }
                        report('Team settings saved for agent #'+id+'.',false);
                        window.setTimeout(function(){window.location.reload()},650);
                    }catch(error){report(error.message||'Team settings could not be saved.',true)}
                    finally{button.disabled=false}
                });
            });
            root.querySelectorAll('[data-save-manager-permissions]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.saveManagerPermissions,card=button.closest('.hc-agent-team-manager-card'),values=[];
                    card.querySelectorAll('[data-manager-permission]:checked').forEach(function(input){values.push(input.dataset.managerPermission)});
                    button.disabled=true;
                    try{
                        var fd=new FormData();fd.append('action','hc_agent_team_admin');fd.append('nonce',nonce);fd.append('task','permissions');fd.append('manager_id',id);values.forEach(function(value){fd.append('permissions[]',value)});
                        var response=await fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()});
                        if(!response.success)throw new Error(response.data&&response.data.message||'Could not save manager permissions');
                        report(response.data.message,false);
                    }catch(error){report(error.message||'Manager permissions could not be saved.',true)}
                    finally{button.disabled=false}
                });
            });
            root.querySelectorAll('[data-manager-queue-save]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.managerQueueSave,card=button.closest('.hc-agent-team-manager-card'),expiry=root.querySelector('#hc-agent-team-queue-expiry'),reason=root.querySelector('#hc-agent-team-queue-reason');
                    button.disabled=true;
                    try{
                        for(var i=0;i<2;i++){
                            var product=i===0?'helpcenter':'hck',choice=card.querySelector('[data-manager-queue="'+product+'"]');
                            if(choice){var enabled=choice.checked?'1':'0',original=choice.dataset.currentEnabled;if(enabled!==original){var saved=await request({task:'queue',agent_id:id,product:product,excluded:choice.checked?'0':'1',reason:reason?reason.value:'',expires_at:expiry?expiry.value:''});if(!saved.success)throw new Error(saved.data&&saved.data.message||'Manager queue update failed');choice.dataset.currentEnabled=enabled;}}
                        }
                        report('Queue participation saved for manager #'+id+'.',false);
                        window.setTimeout(function(){window.location.reload()},650);
                    }catch(error){report(error.message||'Manager queue settings could not be saved.',true)}
                    finally{button.disabled=false}
                });
            });
            root.querySelectorAll('[data-demote-manager]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.demoteManager,selector=root.querySelector('[data-manager-replacement="'+id+'"]');
                    if(!selector||!selector.value){report('Choose another manager before changing this account to an agent.',true);return}
                    if(!window.confirm('Transfer this manager’s team and change this account to a support agent?'))return;
                    button.disabled=true;
                    try{var result=await request({task:'role',agent_id:id,role:'agent',manager_id:selector.value});if(!result.success)throw new Error(result.data&&result.data.message||'Role change failed');report(result.data.message,false);window.setTimeout(function(){window.location.reload()},650)}
                    catch(error){report(error.message||'Role change failed.',true)}
                    finally{button.disabled=false}
                });
            });
            root.querySelectorAll('[data-delete-manager]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.deleteManager,selector=root.querySelector('[data-manager-replacement="'+id+'"]');
                    if(!selector||!selector.value){report('Choose another manager before deleting this manager.',true);return}
                    if(!window.confirm('Transfer this manager’s team and delete the manager account? Existing assigned work is not transferred.'))return;
                    button.disabled=true;
                    try{var result=await request({task:'delete_manager',manager_id:id,replacement_id:selector.value});if(!result.success)throw new Error(result.data&&result.data.message||'Manager deletion failed');report(result.data.message,false);window.setTimeout(function(){window.location.reload()},650)}
                    catch(error){report(error.message||'Manager deletion failed.',true)}
                    finally{button.disabled=false}
                });
            });
        })();
        </script>
        <?php
    }

    private static function messages_for_agent($agent_id, $limit = 12) {
        global $wpdb;
        $agent_id=absint($agent_id);
        if (!$agent_id) return array();
        $manager_id=self::get_agent_manager_id($agent_id);
        if (!$manager_id) return array();
        $table=self::tables()['messages'];
        $limit=max(1,min(30,absint($limit)?:12));
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT m.id,m.message_text,m.created_at,m.agent_id,u.display_name
             FROM {$table} m
             LEFT JOIN {$wpdb->users} u ON u.ID=m.created_by
             WHERE m.manager_id=%d AND (m.agent_id=0 OR m.agent_id=%d)
             ORDER BY m.id DESC LIMIT %d",
            $manager_id,$agent_id,$limit
        ));
        return is_array($rows)?array_reverse($rows):array();
    }

    private static function render_manager_team_messages($manager_id,$members) {
        if (!self::actor_has_permission($manager_id,'team_messages')) return;
        ?>
        <section class="hc-agent-profile-card hc-agent-team-messages" id="hc-manager-team-messages">
            <header><div><span class="eyebrow">TEAM COMMUNICATION</span><h4>Team instructions &amp; messages</h4><p>Post an instruction to your whole team or one direct report.</p></div><i class="fa-solid fa-message"></i></header>
            <form id="hc-manager-team-message-form" class="hc-manager-team-message-form">
                <label>Audience<select name="agent_id"><option value="0">Entire team</option><?php foreach($members as $member): ?><option value="<?php echo (int)$member->ID; ?>"><?php echo esc_html($member->display_name?:$member->user_login); ?></option><?php endforeach; ?></select></label>
                <label>Message<textarea name="message" rows="3" maxlength="3000" required placeholder="Write a handover note, instruction or team update…"></textarea></label>
                <div><span id="hc-manager-team-message-status" role="status" aria-live="polite"></span><button type="submit" class="button button-primary">Post message</button></div>
            </form>
            <div class="hc-agent-team-message-list">
                <?php $messages=$manager_id?self::messages_for_manager($manager_id,20):array(); ?>
                <?php if(!$messages): ?><p>No team messages have been posted yet.</p><?php else: foreach($messages as $message): ?>
                    <article><p><?php echo nl2br(esc_html((string)$message->message_text)); ?></p><small><?php echo $message->agent_id?'For '.esc_html($message->agent_name?:'one agent'):'Entire team'; ?> · <?php echo esc_html((string)$message->created_at); ?></small></article>
                <?php endforeach; endif; ?>
            </div>
            <script id="hc-manager-team-message-script">
            (function(){
                var root=document.getElementById('hc-manager-team-messages');if(!root||root.dataset.bound==='1')return;root.dataset.bound='1';
                var form=root.querySelector('form'),status=root.querySelector('#hc-manager-team-message-status'),button=form.querySelector('button');
                var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
                form.addEventListener('submit',function(e){e.preventDefault();var data=new FormData(form),fd=new FormData();fd.append('action','hc_agent_team_admin');fd.append('nonce',nonce);fd.append('task','team_message');fd.append('agent_id',data.get('agent_id')||'0');fd.append('message',data.get('message')||'');button.disabled=true;status.textContent='Posting…';
                    fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(result){if(!result.success)throw new Error(result.data&&result.data.message||'Message could not be posted');status.textContent=result.data.message;window.setTimeout(function(){window.location.reload()},500)}).catch(function(error){status.textContent=error.message||'Message could not be posted'}).finally(function(){button.disabled=false});
                });
            })();
            </script>
            <style>
            .hc-agent-team-messages{margin-top:14px}
            .hc-agent-team-message-form{display:grid;gap:9px;margin-top:10px;padding:11px;border:1px solid #e6eaf1;border-radius:10px;background:#fafbfe}
            .hc-agent-team-message-form label{display:grid;gap:5px;color:#68768d;font-size:9px;font-weight:800}
            .hc-agent-team-message-form select,.hc-agent-team-message-form textarea{width:100%;min-height:34px;padding:7px 9px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#42516a;font-size:10px}
            .hc-agent-team-message-form>div{display:flex;align-items:center;justify-content:space-between;gap:9px}
            .hc-agent-team-message-form [role=status]{color:#8290a4;font-size:9px}
            .hc-agent-team-message-list{display:grid;gap:7px;margin-top:10px}
            .hc-agent-team-message-list article{padding:9px 10px;border:1px solid #e9edf3;border-radius:8px;background:#fff}
            .hc-agent-team-message-list p{margin:0;color:#4f5f77;font-size:10px;line-height:1.55}
            .hc-agent-team-message-list small{display:block;margin-top:5px;color:#95a0b0;font-size:8px}
            </style>
        </section>
        <?php
    }

    private static function messages_for_manager($manager_id,$limit=20) {
        global $wpdb;
        $table=self::tables()['messages'];
        $limit=max(1,min(50,absint($limit)?:20));
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT m.id,m.agent_id,m.message_text,m.created_at,u.display_name AS agent_name
             FROM {$table} m
             LEFT JOIN {$wpdb->users} u ON u.ID=m.agent_id
             WHERE m.manager_id=%d ORDER BY m.id DESC LIMIT %d",
            absint($manager_id),$limit
        ));
        return is_array($rows)?$rows:array();
    }

    private static function private_notes_for_manager($manager_id, $agent_id, $limit = 20) {
        global $wpdb;
        $tables = self::tables();
        $limit = max(1,min(50,absint($limit) ?: 20));
        $sql = $wpdb->prepare(
            "SELECT n.id,n.note_text,n.created_at,n.created_by,u.display_name
             FROM {$tables['notes']} n
             LEFT JOIN {$wpdb->users} u ON u.ID=n.created_by
             WHERE n.manager_id=%d AND n.agent_id=%d
             ORDER BY n.id DESC LIMIT %d",
            absint($manager_id),absint($agent_id),$limit
        );
        $rows = $wpdb->get_results($sql);
        return is_array($rows) ? $rows : array();
    }

    private static function render_manager_note_thread($manager_id, $agent_id) {
        if (!self::actor_can_manage_agent(get_current_user_id(),$agent_id,'team_notes')) return;
        $notes = self::private_notes_for_manager($manager_id,$agent_id,12);
        ?>
        <div class="hc-agent-private-notes" data-private-note-agent="<?php echo (int)$agent_id; ?>">
            <div class="hc-agent-private-notes-head"><strong><i class="fa-solid fa-lock"></i> Private coaching notes</strong><small>Only this manager and authorized administrators can view these notes.</small></div>
            <?php if ($notes): ?>
                <div class="hc-agent-private-note-list">
                    <?php foreach (array_reverse($notes) as $note): ?>
                        <article><p><?php echo nl2br(esc_html((string)$note->note_text)); ?></p><small><?php echo esc_html($note->display_name ?: 'Authorized administrator'); ?> · <?php echo esc_html((string)$note->created_at); ?></small></article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="hc-agent-private-note-empty">No private coaching notes yet.</p>
            <?php endif; ?>
            <form class="hc-agent-private-note-form">
                <textarea name="note" rows="2" maxlength="5000" required placeholder="Add a private coaching or training note…"></textarea>
                <button type="submit" class="button button-small"><i class="fa-solid fa-lock"></i> Save private note</button>
                <span role="status" aria-live="polite"></span>
            </form>
        </div>
        <?php
    }

    public static function render_agent_profile_panel($user_id) {
        $user_id = absint($user_id);
        $user = get_userdata($user_id);
        if (!$user) return;
        if (in_array('hc_support_manager',(array)$user->roles,true)) {
            $members = self::agents_for_manager($user_id);
            $member_ids = array_map('absint', wp_list_pluck($members, 'ID'));
            $queue_states = self::queue_states_for_users($member_ids);
            $performance = self::performance_summary($member_ids);
            $manager_can_queue = self::actor_has_permission($user_id,'team_queue');
            $manager_can_access = self::actor_has_permission($user_id,'team_access');
            $manager_can_availability = self::actor_has_permission($user_id,'team_availability');
            $manager_can_capacity = self::actor_has_permission($user_id,'team_capacity');
            $manager_can_notes = self::actor_has_permission($user_id,'team_notes');
            $manager_can_messages = self::actor_has_permission($user_id,'team_messages');
            $manager_can_metrics = self::actor_has_permission($user_id,'team_metrics');
            $presence_table = $GLOBALS['wpdb']->prefix . 'hc_ai_support_presence';
            $presence_rows = $member_ids ? $GLOBALS['wpdb']->get_results($GLOBALS['wpdb']->prepare(
                "SELECT user_id,is_available,last_seen FROM {$presence_table} WHERE user_id IN (" . implode(',',array_fill(0,count($member_ids),'%d')) . ")",
                $member_ids
            ), ARRAY_A) : array();
            $presence_map = array();
            foreach ((array)$presence_rows as $presence_row) $presence_map[(int)$presence_row['user_id']]=$presence_row;
            $manager_hc_total = 0;
            $manager_hck_total = 0;
            ?>
            <section class="hc-agent-profile-card hc-agent-my-team">
                <header><div><span class="eyebrow">TEAM MANAGEMENT</span><h4>My team</h4><p class="hc-agent-team-profile-count"><?php echo count($members); ?> agent(s) assigned to you.</p></div><i class="fa-solid fa-people-group"></i></header>
                <?php if (!$members): ?>
                    <p>No agents are assigned to your team yet. Ask an administrator to assign staff to you.</p>
                <?php else: ?>
                    <div class="hc-agent-my-team-roster">
                    <?php foreach ($members as $member):
                        $mid=(int)$member->ID;
                        $member_queue=$queue_states[$mid]??array();
                        $hc_queue=$member_queue['helpcenter']??array('excluded'=>false);
                        $hck_queue=$member_queue['hck']??array('excluded'=>false);
                        $hc_active=function_exists('hck_get_agent_helpcenter_workload_count')?hck_get_agent_helpcenter_workload_count($mid):null;
                        $hc_capacity=function_exists('hck_get_agent_helpcenter_capacity')?hck_get_agent_helpcenter_capacity($mid):null;
                        $hck_active=function_exists('hck_get_agent_ticket_workload_count')?hck_get_agent_ticket_workload_count($mid):null;
                        $hck_capacity=function_exists('hck_get_agent_ticket_capacity')?hck_get_agent_ticket_capacity($mid):null;
                        $hc_ok=is_numeric($hc_active)&&is_numeric($hc_capacity);
                        $hck_ok=is_numeric($hck_active)&&is_numeric($hck_capacity);
                        if ($hc_ok) $manager_hc_total+=(int)$hc_active;
                        if ($hck_ok) $manager_hck_total+=(int)$hck_active;
                        $member_presence=$presence_map[$mid]??array();
                        $member_last_seen=!empty($member_presence['last_seen'])?strtotime((string)$member_presence['last_seen']):false;
                        $member_online=!empty($member_presence['is_available']) && $member_last_seen!==false && $member_last_seen >= (int)current_time('timestamp')-35;
                        ?>
                        <article class="hc-agent-team-member" data-team-member="<?php echo $mid; ?>">
                            <header>
                                <span class="hc-agent-team-avatar"><?php echo esc_html(mb_strtoupper(mb_substr($member->display_name?:$member->user_login,0,1))); ?></span>
                                <span class="hc-agent-team-member-identity"><strong><?php echo esc_html($member->display_name?:$member->user_login); ?></strong><small><?php echo esc_html($member->user_email); ?></small></span>
                                <span class="hc-agent-team-presence <?php echo $member_online?'is-online':''; ?>"><i></i><?php echo $member_online?'Available':'Offline'; ?></span>
                            </header>
                            <div class="hc-agent-team-member-workloads">
                                <div><span>HelpCenter</span><strong><?php echo $hc_ok?number_format_i18n((int)$hc_active).' / '.number_format_i18n((int)$hc_capacity):'Unavailable'; ?></strong></div>
                                <div><span>HCK Tickets</span><strong><?php echo $hck_ok?number_format_i18n((int)$hck_active).' / '.number_format_i18n((int)$hck_capacity):'Unavailable'; ?></strong></div>
                            </div>
                            <div class="hc-agent-team-member-queues">
                                <span class="<?php echo !empty($hc_queue['excluded'])?'is-excluded':'is-included'; ?>">HelpCenter queue: <?php echo !empty($hc_queue['excluded'])?'Excluded':'Included'; ?></span>
                                <span class="<?php echo !empty($hck_queue['excluded'])?'is-excluded':'is-included'; ?>">HCK queue: <?php echo !empty($hck_queue['excluded'])?'Excluded':'Included'; ?></span>
                            </div>
                            <?php if ($manager_can_access): ?>
                                <div class="hc-agent-team-member-access">
                                    <label>HelpCenter access<select data-team-access="helpcenter" data-current-enabled="<?php echo self::product_access_enabled($mid,'helpcenter')?'1':'0'; ?>"><option value="1" <?php selected(self::product_access_enabled($mid,'helpcenter')); ?>>Enabled</option><option value="0" <?php selected(!self::product_access_enabled($mid,'helpcenter')); ?>>Disabled</option></select></label>
                                    <label>HCK access<select data-team-access="hck" data-current-enabled="<?php echo self::product_access_enabled($mid,'hck')?'1':'0'; ?>"><option value="1" <?php selected(self::product_access_enabled($mid,'hck')); ?>>Enabled</option><option value="0" <?php selected(!self::product_access_enabled($mid,'hck')); ?>>Disabled</option></select></label>
                                </div>
                            <?php endif; ?>
                            <?php if ($manager_can_access || $manager_can_availability || $manager_can_capacity || $manager_can_queue): ?>
                                <div class="hc-agent-team-manager-controls">
                                    <?php if ($manager_can_availability): ?>
                                        <label>Availability
                                            <select data-team-availability="<?php echo $mid; ?>" data-current-available="<?php echo !empty($member_presence['is_available'])?'1':'0'; ?>">
                                                <option value="1" <?php selected(!empty($member_presence['is_available'])); ?>>Available</option>
                                                <option value="0" <?php selected(empty($member_presence['is_available'])); ?>>Offline</option>
                                            </select>
                                        </label>
                                    <?php endif; ?>
                                    <?php if ($manager_can_capacity): ?>
                                        <label>HelpCenter capacity <input type="number" min="1" max="500" value="<?php echo $hc_ok?(int)$hc_capacity:1; ?>" data-team-capacity="helpcenter" data-current-value="<?php echo $hc_ok?(int)$hc_capacity:1; ?>"></label>
                                        <label>HCK capacity <input type="number" min="1" max="500" value="<?php echo $hck_ok?(int)$hck_capacity:15; ?>" data-team-capacity="hck" data-current-value="<?php echo $hck_ok?(int)$hck_capacity:15; ?>"></label>
                                    <?php endif; ?>
                                    <label><input type="checkbox" data-team-manager-queue="helpcenter" data-current-enabled="<?php echo !empty($hc_queue['excluded'])?'0':'1'; ?>" <?php checked(empty($hc_queue['excluded'])); ?>> Receive new HelpCenter chats</label>
                                    <label><input type="checkbox" data-team-manager-queue="hck" data-current-enabled="<?php echo !empty($hck_queue['excluded'])?'0':'1'; ?>" <?php checked(empty($hck_queue['excluded'])); ?>> Receive new HCK tickets</label>
                                    <button type="button" class="button button-small" data-save-team-settings="<?php echo $mid; ?>">Save team settings</button>
                                </div>
                            <?php endif; ?>
                            <?php if ($manager_can_notes) self::render_manager_note_thread($user_id,$mid); ?>
                        </article>
                    <?php endforeach; ?>
                    </div>
                    <?php if ($manager_can_metrics): ?>
                        <div class="hc-agent-team-metrics"><div><small>Team HelpCenter workload</small><strong><?php echo number_format_i18n($manager_hc_total); ?></strong></div><div><small>Team HCK workload</small><strong><?php echo number_format_i18n($manager_hck_total); ?></strong></div></div>
                        <?php foreach(array('helpcenter'=>'HelpCenter','hck'=>'HCK Ticket') as $product_key=>$product_label): $metric=$performance[$product_key]??array(); ?>
                            <div class="hc-agent-team-performance">
                                <strong><?php echo esc_html($product_label); ?> performance</strong>
                                <span>Average first response: <?php echo isset($metric['avg_first_response_minutes'])&&$metric['avg_first_response_minutes']!==null?number_format_i18n($metric['avg_first_response_minutes'],1).' min':'Not recorded in ticket history'; ?></span>
                                <span>Average resolution: <?php echo isset($metric['avg_resolution_minutes'])&&$metric['avg_resolution_minutes']!==null?number_format_i18n($metric['avg_resolution_minutes'],1).' min':'Not recorded in ticket history'; ?></span>
                                <span>Reopens: <?php echo isset($metric['reopens'])&&$metric['reopens']!==null?number_format_i18n($metric['reopens']):'Not recorded'; ?></span>
                                <span>Customer feedback: <?php echo isset($metric['feedback_average'])&&$metric['feedback_average']!==null?number_format_i18n($metric['feedback_average'],2).' / '.$metric['feedback_count'].' ratings':'Not recorded'; ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($manager_can_messages) self::render_manager_team_messages($user_id,$members); ?>
                <?php if ($manager_can_queue || $manager_can_notes || $manager_can_availability || $manager_can_capacity): ?>
                <div id="hc-agent-manager-team-status" role="status" aria-live="polite"></div>
                <script id="hc-agent-manager-team-controls">
                (function(){
                    var root=document.currentScript&&document.currentScript.closest('.hc-agent-my-team');if(!root)root=document.querySelector('.hc-agent-my-team');if(!root||root.dataset.controlsBound==='1')return;root.dataset.controlsBound='1';
                    var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,status=root.querySelector('#hc-agent-manager-team-status');
                    function send(data){var fd=new FormData();fd.append('action','hc_agent_team_admin');fd.append('nonce',nonce);Object.keys(data).forEach(function(k){fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
                    function report(text,error){if(status)status.textContent=text;if(typeof window.hcOpsToast==='function')window.hcOpsToast(text,error?'error':'success')}
                    root.querySelectorAll('[data-save-team-settings]').forEach(function(button){button.addEventListener('click',async function(){
                        var card=button.closest('[data-team-member]'),id=button.dataset.saveTeamSettings;button.disabled=true;
                        try{
                            var availability=card.querySelector('[data-team-availability]');
                            if(availability&&availability.value!==availability.dataset.currentAvailable){
                                var presence=await fetch(ajax,{method:'POST',body:(function(){var fd=new FormData();fd.append('action','hc_agent_manage');fd.append('nonce',nonce);fd.append('task','availability');fd.append('agent_id',id);fd.append('available',availability.value);return fd})(),credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()});
                                if(!presence.success)throw new Error(presence.data&&presence.data.message||'Availability update failed');
                                availability.dataset.currentAvailable=availability.value;
                            }
                            var hcCapacity=card.querySelector('[data-team-capacity="helpcenter"]');
                            if(hcCapacity){var hcValue=parseInt(hcCapacity.value,10);if(!Number.isInteger(hcValue)||hcValue<1||hcValue>500)throw new Error('HelpCenter capacity must be between 1 and 500');if(String(hcValue)!==hcCapacity.dataset.currentValue){var r1=await fetch(ajax,{method:'POST',body:(function(){var fd=new FormData();fd.append('action','hc_agent_manage');fd.append('nonce',nonce);fd.append('task','capacity');fd.append('agent_id',id);fd.append('capacity',hcValue);return fd})(),credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()});if(!r1.success)throw new Error(r1.data&&r1.data.message||'HelpCenter capacity update failed');hcCapacity.dataset.currentValue=String(hcValue);}}
                            var hckCapacity=card.querySelector('[data-team-capacity="hck"]');
                            if(hckCapacity){var hckValue=parseInt(hckCapacity.value,10);if(!Number.isInteger(hckValue)||hckValue<1||hckValue>500)throw new Error('HCK capacity must be between 1 and 500');if(String(hckValue)!==hckCapacity.dataset.currentValue){var r2=await fetch(ajax,{method:'POST',body:(function(){var fd=new FormData();fd.append('action','hc_agent_manage');fd.append('nonce',nonce);fd.append('task','hck_capacity');fd.append('agent_id',id);fd.append('capacity',hckValue);return fd})(),credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()});if(!r2.success)throw new Error(r2.data&&r2.data.message||'HCK capacity update failed');hckCapacity.dataset.currentValue=String(hckValue);}}
                            for(var i=0;i<2;i++){var product=i===0?'helpcenter':'hck',control=card.querySelector('[data-team-manager-queue="'+product+'"]');if(control){var enabled=control.checked?'1':'0';if(enabled!==control.dataset.currentEnabled){var result=await send({task:'queue',agent_id:id,product:product,excluded:control.checked?'0':'1'});if(!result.success)throw new Error(result.data&&result.data.message||'Queue participation update failed');control.dataset.currentEnabled=enabled;}}}
                            for(var j=0;j<2;j++){var accessProduct=j===0?'helpcenter':'hck',accessControl=card.querySelector('[data-team-access="'+accessProduct+'"]');if(accessControl&&accessControl.value!==accessControl.dataset.currentEnabled){var accessResult=await send({task:'product_access',agent_id:id,product:accessProduct,enabled:accessControl.value});if(!accessResult.success)throw new Error(accessResult.data&&accessResult.data.message||'Product access update failed');accessControl.dataset.currentEnabled=accessControl.value;}}
                            report('Team member settings updated.',false);window.setTimeout(function(){window.location.reload()},550);
                        }catch(error){report(error.message||'Team member settings update failed.',true)}
                        finally{button.disabled=false}
                    })});
                    root.querySelectorAll('.hc-agent-private-note-form').forEach(function(form){form.addEventListener('submit',async function(event){
                        event.preventDefault();var card=form.closest('[data-private-note-agent]'),note=form.querySelector('[name=note]'),button=form.querySelector('button'),message=form.querySelector('[role=status]');if(!note||!note.value.trim())return;
                        button.disabled=true;
                        try{var result=await send({task:'note',agent_id:card.dataset.privateNoteAgent,note:note.value});if(!result.success)throw new Error(result.data&&result.data.message||'Private note could not be saved');report(result.data.message,false);window.setTimeout(function(){window.location.reload()},550);}
                        catch(error){if(message)message.textContent=error.message||'Private note could not be saved';report(error.message,true)}
                        finally{button.disabled=false}
                    })});
                })();
                </script>
                <?php endif; ?>
            </section>
            <style>
            .hc-agent-my-team-roster{display:grid;gap:10px;margin-top:13px}
            .hc-agent-team-member{padding:12px;border:1px solid #e6eaf1;border-radius:12px;background:#fff}
            .hc-agent-team-member>header{display:flex;align-items:center;gap:9px}
            .hc-agent-team-member-identity{display:grid;gap:3px;min-width:0;flex:1}
            .hc-agent-team-member-identity strong{font-size:11px;color:#314057}
            .hc-agent-team-member-identity small{font-size:9px;color:#8793a5;overflow-wrap:anywhere}
            .hc-agent-team-presence{display:inline-flex;align-items:center;gap:5px;font-size:9px;color:#8b95a5}
            .hc-agent-team-presence i{width:6px;height:6px;border-radius:50%;background:#a6afbd}
            .hc-agent-team-presence.is-online{color:#25845e}
            .hc-agent-team-presence.is-online i{background:#2aa775}
            .hc-agent-team-member-workloads{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:11px}
            .hc-agent-team-member-workloads>div{display:grid;gap:4px;padding:9px;border-radius:9px;background:#f8f9fc}
            .hc-agent-team-member-workloads span,.hc-agent-team-metrics small{color:#8994a6;font-size:9px}
            .hc-agent-team-member-workloads strong,.hc-agent-team-metrics strong{color:#34435a;font-size:12px}
            .hc-agent-team-member-queues{display:flex;flex-wrap:wrap;gap:6px;margin-top:9px}
            .hc-agent-team-member-queues span{padding:5px 7px;border-radius:20px;font-size:9px;background:#edf8f2;color:#24835d}
            .hc-agent-team-member-queues span.is-excluded{background:#fff2eb;color:#b55a35}
            .hc-agent-team-performance{display:grid;gap:5px;margin:10px 0 0;padding:10px;border:1px solid #e8edf4;border-radius:9px;background:#fafbfe}
            .hc-agent-team-performance strong{color:#4b5870;font-size:9px}
            .hc-agent-team-performance span{color:#8793a5;font-size:8px;line-height:1.4}
            .hc-agent-team-member-access{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:10px;padding:9px;border:1px solid #e8edf4;border-radius:9px;background:#fafbfe}
            .hc-agent-team-member-access label{display:grid;gap:4px;color:#8490a3;font-size:8px;font-weight:800}
            .hc-agent-team-member-access select{width:100%;min-height:32px;border:1px solid #dfe5ef;border-radius:7px;background:#fff;color:#4f5d75;font-size:9px}
            .hc-agent-team-manager-controls{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:11px;padding:10px;border:1px solid #edf0f5;border-radius:9px}
            .hc-agent-team-manager-controls label{display:flex;align-items:center;gap:6px;color:#617087;font-size:9px}
            .hc-agent-team-manager-controls input{width:auto;min-height:0}
            .hc-agent-team-manager-controls button{margin-left:auto}
            .hc-agent-team-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-top:13px}
            .hc-agent-team-metrics>div{display:grid;gap:4px;padding:11px;border:1px solid #e7ebf2;border-radius:10px;background:#fff}
            .hc-agent-private-notes{margin-top:12px;padding:11px;border:1px solid #e6e2f8;border-radius:10px;background:#fbfaff}
            .hc-agent-private-notes-head{display:grid;gap:4px}
            .hc-agent-private-notes-head strong{color:#5146bd;font-size:10px}
            .hc-agent-private-notes-head small,.hc-agent-private-note-empty{color:#8b95a6;font-size:9px}
            .hc-agent-private-note-list{display:grid;gap:7px;margin-top:10px}
            .hc-agent-private-note-list article{padding:8px;border:1px solid #eceaf6;border-radius:8px;background:#fff}
            .hc-agent-private-note-list p{margin:0;color:#53617a;font-size:10px;line-height:1.55;white-space:normal}
            .hc-agent-private-note-list small{display:block;margin-top:5px;color:#98a1b0;font-size:8px}
            .hc-agent-private-note-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:7px;margin-top:9px}
            .hc-agent-private-note-form textarea{min-width:0;width:100%;font-size:10px}
            .hc-agent-private-note-form [role=status]{grid-column:1/-1;color:#8793a5;font-size:9px}
            @media(max-width:560px){.hc-agent-team-member-workloads,.hc-agent-team-metrics{grid-template-columns:1fr}.hc-agent-private-note-form{grid-template-columns:1fr}}
            </style>
            <?php
            if (class_exists('HC_Agent_Announcements')) {
                HC_Agent_Announcements::render_agent_announcement_panel($user_id);
                HC_Agent_Announcements::render_manager_panel($user_id);
            }
            if (class_exists('HC_Agent_Bug_Reports') && self::actor_has_permission($user_id,'team_bug_reports')) HC_Agent_Bug_Reports::render_manager_panel($user_id);
            return;
        }
        $manager_id = self::get_agent_manager_id($user_id);
        $manager = $manager_id ? get_userdata($manager_id) : false;
        if (!$manager) return;
        $queue_state = self::queue_states_for_users(array($user_id));
        $my_queues = $queue_state[$user_id] ?? array();
        ?>
        <section class="hc-agent-profile-card hc-agent-my-manager"><header><div><span class="eyebrow">YOUR TEAM</span><h4>My manager</h4></div><i class="fa-solid fa-user-tie"></i></header>
            <div class="hc-agent-my-manager-identity"><span class="hc-agent-my-manager-avatar"><?php echo esc_html(mb_strtoupper(mb_substr($manager->display_name?:$manager->user_login,0,1))); ?></span><div><strong><?php echo esc_html($manager->display_name?:$manager->user_login); ?></strong><small><?php echo esc_html($manager->user_email); ?></small><em><?php echo in_array('hc_support_manager',(array)$manager->roles,true)?'Support manager':'Administrator · default manager'; ?></em></div></div>
            <p class="hc-agent-my-manager-queues"><?php echo !empty($my_queues['helpcenter']['excluded'])?'HelpCenter: not receiving new chats':'HelpCenter: eligible for new chats'; ?> · <?php echo !empty($my_queues['hck']['excluded'])?'HCK: not receiving new tickets':'HCK: eligible for new tickets'; ?></p>
            <?php $team_messages=self::messages_for_agent($user_id,20); ?>
            <div class="hc-agent-my-manager-messages">
                <strong><i class="fa-solid fa-message"></i> Messages from your manager</strong>
                <?php if(!$team_messages): ?><p>No team instructions or messages yet.</p><?php else: foreach($team_messages as $team_message): ?>
                    <article><p><?php echo nl2br(esc_html((string)$team_message->message_text)); ?></p><small><?php echo esc_html($team_message->display_name?:'Your manager'); ?> · <?php echo esc_html((string)$team_message->created_at); ?></small></article>
                <?php endforeach; endif; ?>
            </div>
        </section>
        <style>.hc-agent-my-manager-identity{display:flex;align-items:center;gap:10px;margin-top:12px}.hc-agent-my-manager-avatar{display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:#efefff;color:#5146bd;font-weight:800}.hc-agent-my-manager-identity div{display:grid;gap:3px}.hc-agent-my-manager-identity strong{font-size:12px}.hc-agent-my-manager-identity small,.hc-agent-my-manager-identity em{font-size:10px;color:#8390a3;font-style:normal}.hc-agent-my-manager-queues{margin:10px 0 0;color:#8390a3;font-size:10px;line-height:1.6}.hc-agent-my-manager-messages{display:grid;gap:7px;margin-top:13px;padding-top:11px;border-top:1px solid #edf0f5}.hc-agent-my-manager-messages>strong{color:#5146bd;font-size:10px}.hc-agent-my-manager-messages>p{margin:0;color:#8793a5;font-size:9px}.hc-agent-my-manager-messages article{padding:8px 9px;border:1px solid #e9edf3;border-radius:8px;background:#fafbfe}.hc-agent-my-manager-messages article p{margin:0;color:#53617a;font-size:10px;line-height:1.5}.hc-agent-my-manager-messages article small{display:block;margin-top:5px;color:#98a2b1;font-size:8px}</style>
        <?php if (class_exists('HC_Agent_Announcements')) HC_Agent_Announcements::render_agent_announcement_panel($user_id); ?>
        <?php
    }
}
