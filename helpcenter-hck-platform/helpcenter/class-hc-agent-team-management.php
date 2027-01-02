<?php
/**
 * Manager relationships, team controls and product-specific queue participation.
 */
if (!defined('ABSPATH')) exit;

final class HC_Agent_Team_Management {
    const DB_VERSION = '1.2.0';
    private static $managed_role_change = false;
    private static $role_transition_snapshots = array();
    private static $deleted_user_snapshots = array();

    public static function register() {
        add_action('init', array(__CLASS__, 'install'), 34);
        add_action('wp_ajax_hc_agent_team_admin', array(__CLASS__, 'admin_action'));
        // Capture the full user-capability map before WP_User::set_role() clears it.
        add_action('remove_user_role', array(__CLASS__, 'capture_role_transition_access'), 1, 3);
        add_action('set_user_role', array(__CLASS__, 'role_changed'), 100, 3);
        // Snapshot the support identity before WordPress removes wp_users/usermeta.
        add_action('delete_user', array(__CLASS__, 'capture_deleted_user_snapshot'), 1, 3);
        add_action('deleted_user', array(__CLASS__, 'cleanup_deleted_user'), 100, 3);
        add_action('hc_agent_retry_deleted_account_history', array(__CLASS__, 'retry_deleted_account_history'));
        add_filter('map_meta_cap', array(__CLASS__, 'guard_manager_delete_capability'), 10, 4);
        add_action('hc_agent_team_expire_queue_exclusion', array(__CLASS__, 'expire_queue_exclusion'), 10, 2);
    }

    private static function tables() {
        global $wpdb;
        return array(
            'teams' => $wpdb->prefix . 'hc_agent_team_members',
            'queues' => $wpdb->prefix . 'hc_agent_queue_controls',
            'audit' => $wpdb->prefix . 'hc_agent_team_audit',
            'accounts' => $wpdb->prefix . 'hc_agent_account_history',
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
            reason varchar(2000) NOT NULL DEFAULT '',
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
            actor_name varchar(191) NOT NULL DEFAULT '',
            actor_email varchar(191) NOT NULL DEFAULT '',
            comment text NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY subject_created (subject_id,created_at),
            KEY actor_created (actor_id,created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['accounts']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            display_name varchar(191) NOT NULL DEFAULT '',
            user_login varchar(191) NOT NULL DEFAULT '',
            user_email varchar(191) NOT NULL DEFAULT '',
            role_snapshot varchar(191) NOT NULL DEFAULT '',
            manager_id bigint(20) unsigned NOT NULL DEFAULT 0,
            manager_name varchar(191) NOT NULL DEFAULT '',
            availability_status varchar(40) NOT NULL DEFAULT 'Unknown',
            heartbeat_status varchar(40) NOT NULL DEFAULT 'unknown',
            last_seen datetime NULL,
            helpcenter_queue_status varchar(40) NOT NULL DEFAULT 'Unknown',
            hck_queue_status varchar(40) NOT NULL DEFAULT 'Unknown',
            status varchar(30) NOT NULL DEFAULT 'deleted',
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            actor_name varchar(191) NOT NULL DEFAULT '',
            actor_email varchar(191) NOT NULL DEFAULT '',
            source varchar(60) NOT NULL DEFAULT 'wordpress_delete',
            deleted_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_deleted_at (user_id,deleted_at),
            KEY manager_deleted (manager_id,deleted_at),
            KEY status_deleted (status,deleted_at)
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



    /** Read the optional per-product defaults owned by one existing manager/team. */
    public static function get_manager_capacity_overrides($manager_id) {
        $manager_id = absint($manager_id);
        if (!$manager_id || !self::is_manager($manager_id)) {
            return array('helpcenter'=>'', 'hck'=>'');
        }
        $helpcenter = get_user_meta($manager_id, 'hc_cp_team_helpcenter_capacity', true);
        $hck = get_user_meta($manager_id, 'hc_cp_team_hck_capacity', true);
        return array(
            'helpcenter' => ($helpcenter !== '' && $helpcenter !== null) ? (string) absint($helpcenter) : '',
            'hck' => ($hck !== '' && $hck !== null) ? (string) absint($hck) : '',
        );
    }

    /**
     * Save both product defaults for one team. Empty values inherit their product's
     * global default; individual agent overrides continue to take precedence.
     */
    public static function save_manager_capacity_overrides($manager_id, $values, $actor_id = 0) {
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        $manager = $manager_id ? get_userdata($manager_id) : false;
        if (!$manager || !self::is_manager($manager_id)) {
            return new WP_Error('invalid_capacity_manager', 'Choose an active Support Manager or administrator fallback.');
        }
        $values = is_array($values) ? $values : array();
        $normal = array();
        foreach (array('helpcenter'=>'hc_cp_team_helpcenter_capacity', 'hck'=>'hc_cp_team_hck_capacity') as $product=>$meta_key) {
            $raw = isset($values[$product]) ? trim((string) $values[$product]) : '';
            if ($raw === '') {
                $normal[$product] = '';
                continue;
            }
            if (!preg_match('/^[0-9]+$/D', $raw)) {
                return new WP_Error('invalid_team_capacity', 'Team capacity values must be whole numbers from 1 to 500, or blank to inherit the global default.');
            }
            $capacity = (int) $raw;
            if ($capacity < 1 || $capacity > 500) {
                return new WP_Error('invalid_team_capacity', 'Team capacity values must be from 1 to 500, or blank to inherit the global default.');
            }
            $normal[$product] = (string) $capacity;
        }

        $meta_keys = array(
            'helpcenter'=>'hc_cp_team_helpcenter_capacity',
            'hck'=>'hc_cp_team_hck_capacity',
        );
        $old = array();
        foreach ($meta_keys as $product=>$meta_key) {
            $old[$product] = get_user_meta($manager_id, $meta_key, true);
        }

        foreach ($meta_keys as $product=>$meta_key) {
            if ($normal[$product] === '') {
                delete_user_meta($manager_id, $meta_key);
                $verified = get_user_meta($manager_id, $meta_key, true);
                $ok = ($verified === '' || $verified === null);
            } else {
                update_user_meta($manager_id, $meta_key, (int) $normal[$product]);
                $verified = get_user_meta($manager_id, $meta_key, true);
                $ok = (int) $verified === (int) $normal[$product];
            }
            if (!$ok) {
                foreach ($meta_keys as $rollback_product=>$rollback_key) {
                    if ($old[$rollback_product] === '' || $old[$rollback_product] === null) {
                        delete_user_meta($manager_id, $rollback_key);
                    } else {
                        update_user_meta($manager_id, $rollback_key, $old[$rollback_product]);
                    }
                }
                return new WP_Error('team_capacity_save_failed', 'The team capacity defaults could not both be verified. Previous values were restored.');
            }
        }

        $before = array(
            'helpcenter' => ($old['helpcenter'] === '' || $old['helpcenter'] === null) ? '' : (string) absint($old['helpcenter']),
            'hck' => ($old['hck'] === '' || $old['hck'] === null) ? '' : (string) absint($old['hck']),
        );
        $capacity_changed = ($before !== $normal);
        if ($capacity_changed) {
            self::audit($actor_id, $manager_id, 'team_capacity_changed', $before, $normal);
        }
        if (class_exists('HC_Live_Support')) {
            HC_Live_Support::dispatch_queue();
        }
        if (function_exists('hck_request_support_assignment_recovery')) {
            hck_request_support_assignment_recovery(2);
        }
        if ($capacity_changed && class_exists('HC_Realtime')) {
            HC_Realtime::publish_staff_event('agent.workload', array('manager_id' => $manager_id));
        }
        return array(
            'helpcenter'=>$normal['helpcenter'],
            'hck'=>$normal['hck'],
            'message'=>'Team defaults saved. Individual agent overrides remain unchanged and take precedence.',
        );
    }

    private static function team_table_is_transactional() {
        global $wpdb;
        $tables = self::tables();
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $tables['teams']), ARRAY_A);
        return is_array($status) && !empty($status['Engine']) && strcasecmp((string) $status['Engine'], 'InnoDB') === 0;
    }

    /**
     * Persist one manager relationship while holding the destination manager row.
     * The row lock serializes this write with guarded manager deletion and bulk team
     * transfers, both of which lock the manager row before inspecting team members.
     */
    private static function write_agent_assignment_in_transaction($agent_id, $manager_id, $actor_id = 0) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        $tables = self::tables();

        $wpdb->last_error = '';
        $locked_manager = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $manager_id
        ));
        if (!$locked_manager || !empty($wpdb->last_error)) {
            return new WP_Error('team_assignment_manager_changed', 'The selected manager no longer exists. Refresh the team directory and try again.');
        }
        if (function_exists('clean_user_cache')) clean_user_cache($manager_id);
        if (!self::valid_manager_id($manager_id, $agent_id)) {
            return new WP_Error('team_assignment_manager_changed', 'The selected manager is no longer eligible. Refresh the team directory and try again.');
        }

        $wpdb->last_error = '';
        $locked_agent = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $agent_id
        ));
        if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
        $agent_user = $locked_agent ? get_userdata($agent_id) : false;
        if (!$locked_agent || !empty($wpdb->last_error) || !$agent_user
            || (!in_array('hc_support_agent', (array)$agent_user->roles, true)
                && !in_array('hc_support_manager', (array)$agent_user->roles, true))) {
            return new WP_Error('invalid_team_agent', 'The selected account is no longer an active Support Agent or Support Manager.');
        }

        $wpdb->last_error = '';
        $old_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d FOR UPDATE",
            $agent_id
        ));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('team_assignment_read_failed', 'The existing manager relationship could not be read safely.');
        }
        $old = absint($old_raw);
        $now = current_time('mysql');
        if ($old) {
            $saved = $wpdb->update(
                $tables['teams'],
                array('manager_id'=>$manager_id,'updated_by'=>$actor_id,'updated_at'=>$now),
                array('agent_id'=>$agent_id),
                array('%d','%d','%s'),
                array('%d')
            );
        } else {
            $saved = $wpdb->insert(
                $tables['teams'],
                array('agent_id'=>$agent_id,'manager_id'=>$manager_id,'updated_by'=>$actor_id,'created_at'=>$now,'updated_at'=>$now),
                array('%d','%d','%d','%s','%s')
            );
        }
        if ($saved === false) {
            return new WP_Error('team_assignment_failed', 'The manager assignment could not be saved. ' . $wpdb->last_error);
        }

        if ($old !== $manager_id) {
            $audit_saved = $wpdb->insert($tables['audit'], array(
                'actor_id'=>$actor_id,
                'subject_id'=>$agent_id,
                'action_key'=>'manager_changed',
                'old_value'=>wp_json_encode(array('manager_id'=>$old)),
                'new_value'=>wp_json_encode(array('manager_id'=>$manager_id)),
                'created_at'=>$now,
            ), array('%d','%d','%s','%s','%s','%s'));
            if ($audit_saved !== 1) {
                return new WP_Error('team_assignment_audit_failed', 'The manager assignment audit could not be saved. The change was not committed.');
            }
        }
        return array('old_manager_id'=>$old);
    }

    public static function assign_agent($agent_id, $manager_id, $actor_id = 0) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        if (!$agent_id || !$manager_id || $agent_id === $manager_id) {
            return new WP_Error('invalid_team_assignment', 'Choose an existing support account and a different active manager.');
        }

        $tables = self::tables();
        foreach (array($wpdb->users, $tables['teams'], $tables['audit']) as $required_table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!is_array($status) || empty($status['Engine']) || strcasecmp((string)$status['Engine'], 'InnoDB') !== 0) {
                return new WP_Error('team_assignment_storage_not_transactional', 'User, team and audit storage must support transactions before an assignment can be changed.');
            }
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('team_assignment_start_failed', 'The manager assignment could not start safely. No changes were made.');
        }

        $saved = self::write_agent_assignment_in_transaction($agent_id, $manager_id, $actor_id);
        if (is_wp_error($saved)) {
            $wpdb->query('ROLLBACK');
            return $saved;
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_assignment_commit_failed', 'The manager assignment could not be committed. Refresh the directory before retrying.');
        }

        update_user_meta($agent_id, 'hc_support_manager_id', $manager_id);
        if (absint(get_user_meta($agent_id, 'hc_support_manager_id', true)) !== $manager_id) {
            error_log('[HelpCenter teams] Manager relationship committed but its profile metadata mirror could not be synchronized for agent ' . $agent_id . '.');
        }
        if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.assignment', array('agent_id' => $agent_id, 'manager_id' => $manager_id));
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
                // Expiry is effective at its timestamp, but only the scheduled
                // expiry transaction may persist restoration and its audit.
                // Never clear the flag from this read helper.
                if (!wp_next_scheduled('hc_agent_team_expire_queue_exclusion', array($user_id, $product))) {
                    wp_schedule_single_event(time() + 5, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
                }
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

    /**
     * Count unresolved assigned work for one product. Query/schema failures
     * are errors, never empty workloads, so exclusion fails closed.
     */
    private static function unresolved_assigned_work_count($user_id, $product) {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        if (!$user_id || !in_array($product, array('helpcenter', 'hck'), true)) {
            return new WP_Error('invalid_queue_workload_scope', 'The agent workload could not be verified.');
        }
        if ($product === 'helpcenter') {
            $table = $wpdb->prefix . 'hc_ai_escalations';
            $sql = $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE assigned_agent_id=%d
                   AND status NOT IN ('closed','resolved','archived','converted')",
                $user_id
            );
        } else {
            $table = $wpdb->prefix . 'hck_tickets';
            $sql = $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE ((agent_id IS NOT NULL AND agent_id<>0 AND agent_id=%d)
                    OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))
                   AND (merged_into IS NULL OR merged_into=0)
                   AND status NOT IN ('closed','resolved')",
                $user_id,
                $user_id
            );
        }
        $wpdb->last_error = '';
        $count = $wpdb->get_var($sql);
        if (!empty($wpdb->last_error) || $count === null || !is_numeric($count)) {
            error_log('[HelpCenter teams] Could not verify unresolved ' . $product . ' work for agent ' . $user_id . ': ' . $wpdb->last_error);
            return new WP_Error('queue_workload_unverified', 'The system could not verify this agent’s unresolved assigned work. No queue change was made.');
        }
        return max(0, (int) $count);
    }

    private static function set_queue_state($user_id, $product, $excluded, $reason, $expires_at, $actor_id, $comment = '') {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        $actor_id = absint($actor_id);
        $reason = trim(sanitize_textarea_field((string) $reason));
        $comment = trim(sanitize_textarea_field((string) $comment));
        if (!self::staff_user($user_id) || !in_array($product, array('helpcenter','hck'), true)) {
            return new WP_Error('invalid_queue_agent', 'Choose a valid support agent and product queue.');
        }
        if (!$actor_id || !self::is_manager($actor_id)) {
            return new WP_Error('queue_manager_required', 'An authorised manager or administrator must make this queue change.');
        }
        if ($comment === '' || strlen($comment) > 2000) {
            return new WP_Error('queue_comment_required', 'Enter a manager comment (up to 2,000 characters) before changing queue participation.');
        }
        if ($excluded && $reason === '') $reason = $comment;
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

        $capacity_lock_acquired = false;
        if ($excluded) {
            if (!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')) {
                return new WP_Error('queue_workload_lock_unavailable', 'The shared agent workload lock is unavailable. No queue change was made.');
            }
            if (!hck_acquire_agent_capacity_lock($user_id, 3)) {
                return new WP_Error('queue_workload_busy', 'This agent workload is being updated. Refresh and retry the queue removal.');
            }
            $capacity_lock_acquired = true;
            $unresolved = self::unresolved_assigned_work_count($user_id, $product);
            if (is_wp_error($unresolved)) {
                hck_release_agent_capacity_lock($user_id);
                return $unresolved;
            }
            if ($unresolved > 0) {
                hck_release_agent_capacity_lock($user_id);
                return new WP_Error(
                    'queue_work_not_complete',
                    sprintf(
                        'This agent still has %d unresolved %s record(s) assigned. Resolve or close every assigned record before removing the agent from this queue.',
                        $unresolved,
                        $product === 'helpcenter' ? 'HelpCenter conversation' : 'HCK ticket'
                    )
                );
            }
        }

        try {
        $tables = self::tables();
        foreach (array($tables['queues'], $tables['audit']) as $required_table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!is_array($status) || empty($status['Engine']) || strcasecmp((string) $status['Engine'], 'InnoDB') !== 0) {
                return new WP_Error('queue_audit_storage_not_transactional', 'Queue and audit storage must support transactions. No queue change was made.');
            }
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('queue_update_start_failed', 'Queue participation could not start safely. No changes were made.');
        }
        $wpdb->last_error = '';
        $wpdb->get_row($wpdb->prepare(
            "SELECT user_id FROM {$tables['queues']} WHERE user_id=%d AND product=%s FOR UPDATE",
            $user_id,
            $product
        ), ARRAY_A);
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('queue_state_lock_failed', 'The existing queue state could not be locked safely. No changes were made.');
        }
        $old = self::queue_state($user_id, $product);
        $data = array(
            'user_id'=>$user_id,
            'product'=>$product,
            'is_excluded'=>$excluded ? 1 : 0,
            'reason'=>$excluded ? $reason : '',
            'expires_at'=>$expires,
            'updated_by'=>$actor_id,
            'updated_at'=>current_time('mysql'),
        );
        $saved = $wpdb->replace($tables['queues'], $data, array('%d','%s','%d','%s','%s','%d','%s'));
        if ($saved === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('queue_update_failed', 'Queue participation could not be saved. ' . $wpdb->last_error);
        }
        $new = array('excluded'=>(bool)$data['is_excluded'],'reason'=>$data['reason'],'expires_at'=>$expires ?: '');
        if (!self::audit($actor_id, $user_id, 'queue_' . $product, $old, $new, $comment)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('queue_audit_failed', 'The queue history could not be recorded. The queue change was rolled back.');
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('queue_update_commit_failed', 'The queue change and its audit record could not be committed. Refresh before retrying.');
        }
        } finally {
            if ($capacity_lock_acquired) {
                hck_release_agent_capacity_lock($user_id);
                $capacity_lock_acquired = false;
            }
        }
        if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.queue', array('agent_id' => $user_id, 'product' => $product, 'excluded' => (bool) $excluded));
        wp_clear_scheduled_hook('hc_agent_team_expire_queue_exclusion', array($user_id, $product));
        if ($excluded && $expiry_timestamp && !wp_schedule_single_event($expiry_timestamp, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product))) {
            error_log('[HelpCenter teams] Could not schedule queue exclusion expiry for agent ' . $user_id . ' (' . $product . '). The expiry remains enforced when the queue is next evaluated.');
        }
        if (!$excluded) {
            if ($product === 'helpcenter' && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
            if ($product === 'hck' && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'queue_participation_restored');
        }
        return true;
    }

    /**
     * Shared queue participation write service for classic admin-post forms
     * and the legacy supervisor endpoint.
     */
    public static function update_queue_participation($user_id, $product, $excluded, $reason = '', $expires_at = '', $actor_id = 0, $comment = '') {
        $reason = trim(sanitize_textarea_field((string) $reason));
        $comment = trim(sanitize_textarea_field((string) $comment));
        // Older internal callers already have a reason field; accept it as the
        // required comment while enforcing a non-empty value in the shared writer.
        if ($comment === '') $comment = $reason;
        return self::set_queue_state(
            absint($user_id),
            sanitize_key($product),
            (bool) $excluded,
            $reason,
            sanitize_text_field($expires_at),
            absint($actor_id),
            $comment
        );
    }

    public static function expire_queue_exclusion($user_id, $product) {
        global $wpdb;
        $user_id = absint($user_id);
        $product = sanitize_key($product);
        if (!$user_id || !in_array($product, array('helpcenter','hck'), true)) return;
        if (!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')) {
            error_log('[HelpCenter teams] Shared workload lock unavailable; expiry will be retried.');
            wp_schedule_single_event(time() + 60, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
            return;
        }
        if (!hck_acquire_agent_capacity_lock($user_id, 3)) {
            wp_schedule_single_event(time() + 30, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
            return;
        }

        $changed = false;
        $retry_delay = 0;
        $tables = self::tables();
        try {
            foreach (array($tables['queues'], $tables['audit']) as $required_table) {
                $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
                if (!is_array($status) || empty($status['Engine']) || strcasecmp((string) $status['Engine'], 'InnoDB') !== 0) {
                    error_log('[HelpCenter teams] Queue expiry requires transactional queue and audit tables.');
                    $retry_delay = 60;
                    break;
                }
            }

            if (!$retry_delay) {
                if ($wpdb->query('START TRANSACTION') === false) {
                    $retry_delay = 60;
                } else {
                    $wpdb->last_error = '';
                    $row = $wpdb->get_row($wpdb->prepare(
                        "SELECT is_excluded,reason,expires_at FROM {$tables['queues']} WHERE user_id=%d AND product=%s FOR UPDATE",
                        $user_id,
                        $product
                    ));
                    if (!empty($wpdb->last_error)) {
                        $wpdb->query('ROLLBACK');
                        $retry_delay = 60;
                    } elseif (!$row || empty($row->is_excluded) || empty($row->expires_at)) {
                        $wpdb->query('ROLLBACK');
                    } else {
                        $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
                        $expiry = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row->expires_at, $zone);
                        if (!$expiry) {
                            $wpdb->query('ROLLBACK');
                            error_log('[HelpCenter teams] Invalid stored queue expiry for agent ' . $user_id . ' (' . $product . ').');
                            $retry_delay = 300;
                        } elseif ($expiry->getTimestamp() > current_datetime()->getTimestamp()) {
                            $wpdb->query('ROLLBACK');
                            wp_schedule_single_event($expiry->getTimestamp(), 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
                        } else {
                            $old = array(
                                'excluded' => true,
                                'reason' => (string) $row->reason,
                                'expires_at' => (string) $row->expires_at,
                            );
                            $updated = $wpdb->update(
                                $tables['queues'],
                                array(
                                    'is_excluded'=>0,
                                    'reason'=>'',
                                    'expires_at'=>null,
                                    'updated_by'=>0,
                                    'updated_at'=>current_time('mysql'),
                                ),
                                array(
                                    'user_id'=>$user_id,
                                    'product'=>$product,
                                    'is_excluded'=>1,
                                    'expires_at'=>$row->expires_at,
                                ),
                                array('%d','%s','%s','%d','%s'),
                                array('%d','%s','%d','%s')
                            );
                            if ($updated !== 1) {
                                $wpdb->query('ROLLBACK');
                                if ($updated === false) {
                                    error_log('[HelpCenter teams] Queue exclusion expiry update failed: ' . $wpdb->last_error);
                                    $retry_delay = 60;
                                }
                            } elseif (!self::audit(
                                0,
                                $user_id,
                                'queue_' . $product,
                                $old,
                                array('excluded'=>false,'reason'=>'','expires_at'=>'','expired'=>true),
                                'Automatic queue exclusion expiry reached.'
                            )) {
                                $wpdb->query('ROLLBACK');
                                $retry_delay = 60;
                            } elseif ($wpdb->query('COMMIT') === false) {
                                $wpdb->query('ROLLBACK');
                                $retry_delay = 60;
                            } else {
                                $changed = true;
                            }
                        }
                    }
                }
            }
        } finally {
            hck_release_agent_capacity_lock($user_id);
        }

        if ($retry_delay > 0) {
            wp_schedule_single_event(time() + $retry_delay, 'hc_agent_team_expire_queue_exclusion', array($user_id, $product));
            return;
        }
        if (!$changed) return;

        if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.queue', array('agent_id'=>$user_id,'product'=>$product,'excluded'=>false));
        if ($product === 'helpcenter' && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        if ($product === 'hck' && function_exists('hck_dispatch_unassigned_tickets')) hck_dispatch_unassigned_tickets(20, 'queue_exclusion_expired');
    }

    private static function audit($actor_id, $subject_id, $action, $old, $new, $comment = '') {
        global $wpdb;
        $tables = self::tables();
        $actor_id = absint($actor_id);
        $actor = $actor_id ? get_userdata($actor_id) : false;
        $actor_name = $actor ? (string) ($actor->display_name ?: $actor->user_login) : ($actor_id ? 'Unknown account' : 'System');
        $actor_email = $actor ? (string) $actor->user_email : '';
        $saved = $wpdb->insert($tables['audit'], array(
            'actor_id'=>$actor_id,
            'subject_id'=>absint($subject_id),
            'action_key'=>sanitize_key($action),
            'old_value'=>wp_json_encode($old),
            'new_value'=>wp_json_encode($new),
            'actor_name'=>sanitize_text_field($actor_name),
            'actor_email'=>sanitize_email($actor_email),
            'comment'=>sanitize_textarea_field((string) $comment),
            'created_at'=>current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s','%s','%s','%s'));
        if ($saved === false) {
            error_log('[HelpCenter teams] Audit insert failed for ' . sanitize_key($action) . ': ' . $wpdb->last_error);
            return false;
        }
        return true;
    }

    private static function admin_guard() {
        if (!is_user_logged_in() || !current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        }
    }

    /**
     * Change a staff account's support role while preserving manager relationships.
     * All role writes and relationship changes share one transaction and row-lock order.
     */
    public static function change_support_role($agent_id, $target_role, $manager_id = 0, $actor_id = 0) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $target_role = sanitize_key($target_role);
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        $tables = self::tables();
        $initial_user = $agent_id ? get_userdata($agent_id) : false;
        if (!$agent_id || !$initial_user || !in_array($target_role, array('agent','manager'), true)) {
            return new WP_Error('invalid_support_role', 'Choose an existing support account and a valid support role.');
        }
        if ($target_role === 'agent'
            && in_array('hc_support_agent', (array)$initial_user->roles, true)
            && !in_array('hc_support_manager', (array)$initial_user->roles, true)) {
            return true;
        }
        foreach (array($wpdb->users, $wpdb->usermeta, $tables['teams'], $tables['audit']) as $required_table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!is_array($status) || empty($status['Engine']) || strcasecmp((string)$status['Engine'], 'InnoDB') !== 0) {
                return new WP_Error('role_storage_not_transactional', 'User, role, team and audit storage must support transactions before changing a support role.');
            }
        }

        $replacement = 0;
        if ($target_role === 'agent') {
            $replacement = $manager_id ?: self::default_manager_id($agent_id);
            if (!self::valid_manager_id($replacement, $agent_id)) {
                return new WP_Error('replacement_manager_required', 'Select another active manager or administrator before changing this manager into an agent.');
            }
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('role_transaction_failed', 'Role change could not start safely. No changes were made.');
        }

        // A destination manager is always locked before the account being moved.
        // This is the same lock order used by assign_agent(), preventing orphan rows
        // when assignment and manager deletion/role changes happen concurrently.
        if ($target_role === 'agent') {
            $wpdb->last_error = '';
            $locked_replacement = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
                $replacement
            ));
            if (!$locked_replacement || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('replacement_manager_changed', 'The selected replacement manager is no longer available. The role was not changed.');
            }
            if (function_exists('clean_user_cache')) clean_user_cache($replacement);
            if (!self::valid_manager_id($replacement, $agent_id)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('replacement_manager_changed', 'The selected replacement manager is no longer eligible. The role was not changed.');
            }
        }

        $wpdb->last_error = '';
        $locked_account = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $agent_id
        ));
        if (!$locked_account || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('support_account_changed', 'The support account could not be locked safely. Refresh and try again.');
        }
        if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
        $user = get_userdata($agent_id);
        $roles = $user ? (array)$user->roles : array();
        $is_agent = in_array('hc_support_agent', $roles, true);
        $is_manager = in_array('hc_support_manager', $roles, true);
        if (!$user || (!$is_agent && !$is_manager)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('support_account_not_found', 'The account is no longer a Support Agent or Support Manager.');
        }

        if ($target_role === 'manager') {
            if ($is_manager) {
                $wpdb->query('ROLLBACK');
                return true;
            }
            if (!$is_agent) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('support_account_not_agent', 'Only an existing Support Agent can be promoted.');
            }

            $wpdb->last_error = '';
            $existing_manager = $wpdb->get_var($wpdb->prepare(
                "SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d FOR UPDATE",
                $agent_id
            ));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('manager_promotion_read_failed', 'The existing manager relationship could not be read safely.');
            }
            $removed = $wpdb->delete($tables['teams'], array('agent_id'=>$agent_id), array('%d'));
            if ($removed === false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('manager_promotion_failed', 'The existing manager relationship could not be cleared. The account role was not changed.');
            }

            self::$managed_role_change = true;
            try {
                // Switch only the HelpCenter role. WP_User::set_role() would also
                // erase unrelated WordPress roles and explicit per-user grants.
                $user->remove_role('hc_support_agent');
                $user->add_role('hc_support_manager');
            } finally { self::$managed_role_change = false; }
            if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
            $updated_user = get_userdata($agent_id);
            if (!$updated_user
                || !in_array('hc_support_manager', (array)$updated_user->roles, true)
                || in_array('hc_support_agent', (array)$updated_user->roles, true)) {
                $wpdb->query('ROLLBACK');
                if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
                return new WP_Error('manager_promotion_failed', 'WordPress could not apply the support-manager role. The old manager relationship was restored.');
            }

            $audit_saved = $wpdb->insert($tables['audit'], array(
                'actor_id'=>$actor_id,
                'subject_id'=>$agent_id,
                'action_key'=>'role_changed',
                'old_value'=>wp_json_encode(array('role'=>'agent','manager_id'=>absint($existing_manager))),
                'new_value'=>wp_json_encode(array('role'=>'manager')),
                'created_at'=>current_time('mysql'),
            ), array('%d','%d','%s','%s','%s','%s'));
            if ($audit_saved !== 1 || $wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
                return new WP_Error('manager_promotion_commit_failed', 'The promotion or its audit could not be committed. Please review the account before retrying.');
            }
            delete_user_meta($agent_id, 'hc_support_manager_id');
            return true;
        }

        if (!$is_manager) {
            $wpdb->query('ROLLBACK');
            return true;
        }

        $wpdb->last_error = '';
        $team_agent_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE",
            $agent_id
        ));
        if (!empty($wpdb->last_error) || !is_array($team_agent_ids)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_read_failed', 'Direct reports could not be read safely. The role was not changed.');
        }
        $team_agent_ids = array_values(array_unique(array_filter(array_map('absint', $team_agent_ids))));
        if ($team_agent_ids) {
            $moved = $wpdb->update(
                $tables['teams'],
                array('manager_id'=>$replacement,'updated_by'=>$actor_id,'updated_at'=>current_time('mysql')),
                array('manager_id'=>$agent_id),
                array('%d','%d','%s'),
                array('%d')
            );
            if ($moved === false || (int)$moved !== count($team_agent_ids)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('team_transfer_failed', 'The manager team could not be transferred. The role was not changed.');
            }
        }

            foreach ($team_agent_ids as $team_agent_id) {
                $report_audit = $wpdb->insert($tables['audit'], array(
                    'actor_id'=>$actor_id,
                    'subject_id'=>$team_agent_id,
                    'action_key'=>'manager_changed',
                    'old_value'=>wp_json_encode(array('manager_id'=>$agent_id)),
                    'new_value'=>wp_json_encode(array('manager_id'=>$replacement)),
                    'created_at'=>current_time('mysql'),
                ), array('%d','%d','%s','%s','%s','%s'));
                if ($report_audit !== 1) {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('team_transfer_audit_failed', 'A direct-report manager-change audit could not be saved. The role change was rolled back.');
                }
            }
        $assigned = self::write_agent_assignment_in_transaction($agent_id, $replacement, $actor_id);
        if (is_wp_error($assigned)) {
            $wpdb->query('ROLLBACK');
            return $assigned;
        }

        self::$managed_role_change = true;
        try {
            // Keep all non-HelpCenter roles and direct capabilities on demotion.
            $user->remove_role('hc_support_manager');
            $user->add_role('hc_support_agent');
        } finally { self::$managed_role_change = false; }
        if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
        $updated_user = get_userdata($agent_id);
        if (!$updated_user
            || !in_array('hc_support_agent', (array)$updated_user->roles, true)
            || in_array('hc_support_manager', (array)$updated_user->roles, true)) {
            $wpdb->query('ROLLBACK');
            if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
            return new WP_Error('agent_demotion_failed', 'WordPress could not apply the support-agent role. The team transfer was rolled back.');
        }

        $role_audit_saved = $wpdb->insert($tables['audit'], array(
            'actor_id'=>$actor_id,
            'subject_id'=>$agent_id,
            'action_key'=>'role_changed',
            'old_value'=>wp_json_encode(array('role'=>'manager')),
            'new_value'=>wp_json_encode(array('role'=>'agent','manager_id'=>$replacement,'transferred_agents'=>count($team_agent_ids))),
            'created_at'=>current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s'));
        if ($role_audit_saved !== 1 || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
            return new WP_Error('role_commit_failed', 'The role change or its audit could not be committed. Please review the account before retrying.');
        }

        foreach ($team_agent_ids as $team_agent_id) {
            update_user_meta($team_agent_id, 'hc_support_manager_id', $replacement);
            if (absint(get_user_meta($team_agent_id, 'hc_support_manager_id', true)) !== $replacement) {
                error_log('[HelpCenter teams] Manager metadata mirror could not be verified for agent ' . $team_agent_id . ' after Control Panel manager demotion.');
            }
        }
        update_user_meta($agent_id, 'hc_support_manager_id', $replacement);
        if (absint(get_user_meta($agent_id, 'hc_support_manager_id', true)) !== $replacement) {
            error_log('[HelpCenter teams] Demoted manager metadata mirror could not be verified for account ' . $agent_id . '.');
        }
        return true;
    }


    /**
     * Move one or more Support Agents to another manager as one database transaction.
     * This changes team membership only; it does not move or reassign customer work.
     */
    public static function transfer_agents_to_manager($agent_ids, $manager_id, $actor_id = 0) {
        global $wpdb;
        $agent_ids = array_values(array_unique(array_filter(array_map('absint', (array) $agent_ids))));
        sort($agent_ids, SORT_NUMERIC);
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        if (!$agent_ids || count($agent_ids) > 500) {
            return new WP_Error('invalid_team_transfer', 'Select between 1 and 500 Support Agents to move.');
        }
        if (!self::valid_manager_id($manager_id)) {
            return new WP_Error('invalid_team_transfer_manager', 'Choose an active Support Manager or administrator fallback.');
        }
        foreach ($agent_ids as $agent_id) {
            $agent = get_userdata($agent_id);
            if (!$agent || !in_array('hc_support_agent', (array) $agent->roles, true)) {
                return new WP_Error('invalid_team_transfer_agent', 'Every selected account must be an existing Support Agent. No agents were moved.');
            }
        }

        $tables = self::tables();
        // The relationship and its audit entry must commit or roll back together.
        foreach (array($wpdb->users, $tables['teams'], $tables['audit']) as $required_table) {
            $wpdb->last_error = '';
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!empty($wpdb->last_error) || !is_array($status) || empty($status['Engine'])
                || strcasecmp((string) $status['Engine'], 'InnoDB') !== 0) {
                return new WP_Error('team_transfer_storage_not_transactional', 'User, team and audit storage must support transactions before a transfer can be changed. No agents were moved.');
            }
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('team_transfer_start_failed', 'The team transfer could not start safely. No agents were moved.');
        }

        // Lock the destination first, then selected agents in ascending ID order.
        // The shared writer reads each current team owner under lock and checks its
        // audit insert before returning, so deletion/demotion cannot orphan a move.
        $wpdb->last_error = '';
        $locked_manager = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $manager_id
        ));
        if (!$locked_manager || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_transfer_manager_changed', 'The destination manager is no longer active. No agents were moved.');
        }
        if (function_exists('clean_user_cache')) clean_user_cache($manager_id);
        if (!self::valid_manager_id($manager_id)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_transfer_manager_changed', 'The destination manager is no longer active. No agents were moved.');
        }

        $marks = implode(',', array_fill(0, count($agent_ids), '%d'));
        $wpdb->last_error = '';
        $locked_agents = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID IN ({$marks}) ORDER BY ID ASC FOR UPDATE",
            $agent_ids
        ));
        $locked_agent_ids = is_array($locked_agents) ? array_values(array_unique(array_map('absint', $locked_agents))) : array();
        sort($locked_agent_ids, SORT_NUMERIC);
        if (!empty($wpdb->last_error) || !is_array($locked_agents) || $locked_agent_ids !== $agent_ids) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_transfer_agent_changed', 'One or more selected accounts no longer exist. No agents were moved.');
        }

        $changes = array();
        foreach ($agent_ids as $agent_id) {
            if (function_exists('clean_user_cache')) clean_user_cache($agent_id);
            $agent = get_userdata($agent_id);
            if (!$agent || !in_array('hc_support_agent', (array) $agent->roles, true)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('team_transfer_agent_role_changed', 'A selected account is no longer a Support Agent. No agents were moved.');
            }

            $saved = self::write_agent_assignment_in_transaction($agent_id, $manager_id, $actor_id);
            if (is_wp_error($saved)) {
                $wpdb->query('ROLLBACK');
                return $saved;
            }
            $changes[] = array('agent_id'=>$agent_id,'old_manager_id'=>(int) $saved['old_manager_id']);
        }

        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('team_transfer_commit_failed', 'The team transfer or its audit records could not be committed. No agents were moved.');
        }

        foreach ($changes as $change) {
            update_user_meta($change['agent_id'], 'hc_support_manager_id', $manager_id);
            if (absint(get_user_meta($change['agent_id'], 'hc_support_manager_id', true)) !== $manager_id) {
                error_log('[HelpCenter teams] Team transfer committed but its profile metadata mirror could not be synchronized for agent ' . absint($change['agent_id']) . '.');
            }
        }
        return array('moved'=>count($changes),'manager_id'=>$manager_id,'agent_ids'=>$agent_ids);
    }


    public static function guard_manager_delete_capability($caps, $cap, $user_id, $args) {
        if ($cap !== 'delete_user') return $caps;
        $manager_id = absint($args[0] ?? 0);
        $manager = $manager_id ? get_userdata($manager_id) : false;
        if (!$manager) return $caps;

        // Administrator fallback accounts can own teams too. The relationship
        // table, not the role name, decides whether this user is a team owner.
        global $wpdb;
        $tables = self::tables();
        $wpdb->last_error = '';
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$tables['teams']} WHERE manager_id=%d",
            $manager_id
        ));
        if (!empty($wpdb->last_error) || $count === null || absint($count) > 0) {
            return array('do_not_allow');
        }
        return $caps;
    }

    public static function delete_manager_account($manager_id, $actor_id = 0) {
        global $wpdb;
        $manager_id = absint($manager_id);
        $actor_id = absint($actor_id);
        $tables = self::tables();
        $manager = $manager_id ? get_userdata($manager_id) : false;
        if (!$manager || !in_array('hc_support_manager', (array) $manager->roles, true)) {
            return new WP_Error('manager_not_found', 'Support Manager account not found.');
        }
        $required_delete_tables = array($wpdb->users, $wpdb->usermeta, $tables['teams'], $tables['queues'], $tables['audit']);
        foreach ($required_delete_tables as $required_table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!is_array($status) || empty($status['Engine']) || strcasecmp((string)$status['Engine'], 'InnoDB') !== 0) {
                return new WP_Error('manager_delete_storage_not_transactional', 'User, team, queue or audit storage is not transaction-ready. The manager was not deleted.');
            }
        }
        if (!class_exists('HC_Agent_Portal')) {
            return new WP_Error('manager_delete_service_unavailable', 'Agent account security services are unavailable. The manager was not deleted.');
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('manager_delete_start_failed', 'Manager deletion could not start safely. The account remains in place.');
        }
        $locked_manager = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $manager_id
        ));
        $manager = $locked_manager ? get_userdata($manager_id) : false;
        if (!$manager || !in_array('hc_support_manager', (array) $manager->roles, true)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_not_found', 'Support Manager account not found. The account was not deleted.');
        }
        $wpdb->last_error = '';
        $direct_reports = $wpdb->get_col($wpdb->prepare(
            "SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE",
            $manager_id
        ));
        if (!empty($wpdb->last_error) || !is_array($direct_reports)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_reports_check_failed', 'Direct reports could not be checked safely. The manager was not deleted.');
        }
        $report_count = count((array) $direct_reports);
        if ($report_count > 0) {
            $wpdb->query('ROLLBACK');
            return new WP_Error(
                'manager_has_direct_reports',
                sprintf('This manager still has %d direct report(s). Transfer every agent before deleting the manager.', $report_count)
            );
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_delete_check_commit_failed', 'The manager team check could not be completed safely. The account was not deleted.');
        }

        // Capture the actual pre-removal availability before secure logout changes
        // presence to Forced logout. Persist this snapshot only after deletion succeeds.
        self::capture_deleted_user_snapshot($manager_id, 0, $manager);

        // Run the existing logout/release workflow outside the database transaction.
        // It has its own persistence and realtime operations and must not be nested.
        $released = HC_Agent_Portal::force_logout_agent_account(
            $manager_id,
            $actor_id,
            'The empty Support Manager account is being removed by an administrator.'
        );
        if (is_wp_error($released)) {
            return new WP_Error('manager_logout_failed', 'The manager was not deleted because secure logout failed: ' . $released->get_error_message());
        }

        // Recheck after logout to close the gap before deletion. Never transfer reports here.
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('manager_delete_finalize_start_failed', 'The manager is signed out, but deletion could not start safely. The account remains in place.');
        }
        $locked_manager = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $manager_id
        ));
        $manager = $locked_manager ? get_userdata($manager_id) : false;
        if (!$manager || !in_array('hc_support_manager', (array) $manager->roles, true)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_not_found', 'The Support Manager account changed during deletion. Refresh the page.');
        }
        $wpdb->last_error = '';
        $direct_reports = $wpdb->get_col($wpdb->prepare(
            "SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE",
            $manager_id
        ));
        if (!empty($wpdb->last_error) || !is_array($direct_reports)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_reports_recheck_failed', 'Direct reports could not be rechecked safely. The manager remains in place.');
        }
        if (!empty($direct_reports)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_has_direct_reports', 'A direct report was assigned during deletion. Transfer every agent before deleting the manager.');
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';

        // The secure logout/release already ran above. Suppress only this plugin's
        // duplicate pre/post hooks while wp_delete_user is inside our transaction;
        // their own writes/transactions run again after the delete commits.
        $portal_pre_callback = array('HC_Agent_Portal', 'handle_pre_delete_user');
        $portal_post_callback = array('HC_Agent_Portal', 'handle_deleted_user');
        $team_post_callback = array(__CLASS__, 'cleanup_deleted_user');
        $portal_pre_priority = has_action('delete_user', $portal_pre_callback);
        $portal_post_priority = has_action('deleted_user', $portal_post_callback);
        $team_post_priority = has_action('deleted_user', $team_post_callback);
        if ($portal_pre_priority !== false) remove_action('delete_user', $portal_pre_callback, $portal_pre_priority);
        if ($portal_post_priority !== false) remove_action('deleted_user', $portal_post_callback, $portal_post_priority);
        if ($team_post_priority !== false) remove_action('deleted_user', $team_post_callback, $team_post_priority);
        try {
            $deleted = wp_delete_user($manager_id);
        } finally {
            if ($portal_pre_priority !== false) add_action('delete_user', $portal_pre_callback, (int)$portal_pre_priority, 3);
            if ($portal_post_priority !== false) add_action('deleted_user', $portal_post_callback, (int)$portal_post_priority, 3);
            if ($team_post_priority !== false) add_action('deleted_user', $team_post_callback, (int)$team_post_priority, 3);
        }
        if (!$deleted) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_delete_failed', 'WordPress could not delete the manager account. The database changes were rolled back.');
        }
        $team_deleted = $wpdb->delete($tables['teams'], array('agent_id'=>$manager_id), array('%d'));
        $queue_deleted = $wpdb->delete($tables['queues'], array('user_id'=>$manager_id), array('%d'));
        if ($team_deleted === false || $queue_deleted === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_delete_relationship_cleanup_failed', 'The manager account was removed from WordPress but its team routing data could not be cleaned transactionally. Refresh and verify before retrying.');
        }
        $audit_saved = $wpdb->insert($tables['audit'], array(
            'actor_id'=>$actor_id,
            'subject_id'=>$manager_id,
            'action_key'=>'manager_deleted',
            'old_value'=>wp_json_encode(array('role'=>'hc_support_manager','direct_reports'=>0)),
            'new_value'=>wp_json_encode(array('deleted'=>true)),
            'created_at'=>current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s'));
        if ($audit_saved === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_delete_audit_failed', 'The manager deletion audit could not be saved. The operation was rolled back.');
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('manager_delete_commit_failed', 'Manager deletion could not be committed. Refresh and verify the account before retrying.');
        }
        // Run the normal operational/announcement/push cleanup only after the
        // manager delete transaction has committed; these handlers may start their
        // own transactions and must never be nested inside this one.
        if (class_exists('HC_Agent_Portal')) {
            HC_Agent_Portal::handle_deleted_user($manager_id, 0, $manager);
        }
        self::cleanup_deleted_user($manager_id, 0, $manager);
        return true;
    }


    public static function admin_action() {
        global $wpdb;
        self::admin_guard();
        $task = sanitize_key(wp_unslash($_POST['task'] ?? ''));
        $actor_id = get_current_user_id();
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
            $comment = trim(sanitize_textarea_field(wp_unslash($_POST['comment'] ?? $_POST['reason'] ?? '')));
            $reason = $excluded ? $comment : '';
            $expires = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
            $saved = self::set_queue_state(absint($_POST['agent_id'] ?? 0), $product, $excluded, $reason, $expires, $actor_id, $comment);
            if (is_wp_error($saved)) wp_send_json_error(array('message'=>$saved->get_error_message()),400);
            wp_send_json_success(array('message'=>$excluded ? 'Agent excluded from the ' . strtoupper($product) . ' assignment queue.' : 'Agent restored to the ' . strtoupper($product) . ' assignment queue.'));
        }
        if ($task === 'role') {
            $agent_id = absint($_POST['agent_id'] ?? 0);
            $target_role = sanitize_key(wp_unslash($_POST['role'] ?? 'agent'));
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $changed = self::change_support_role($agent_id, $target_role, $manager_id, $actor_id);
            if (is_wp_error($changed)) {
                wp_send_json_error(array('message' => $changed->get_error_message()), 400);
            }
            wp_send_json_success(array('message' => $target_role === 'manager'
                ? 'Agent promoted to support manager.'
                : 'Manager converted to agent and their team transferred.'));
        }
        if ($task === 'delete_manager') {
            $manager_id = absint($_POST['manager_id'] ?? 0);
            $deleted = self::delete_manager_account($manager_id, $actor_id);
            if (is_wp_error($deleted)) {
                wp_send_json_error(array('message'=>$deleted->get_error_message()),400);
            }
            wp_send_json_success(array('message'=>'Empty Support Manager account deleted.'));
        }
        wp_send_json_error(array('message'=>'Unknown team-management action.'),400);
    }

    /**
     * Snapshot the user's complete role/capability metadata before WP_User::set_role()
     * removes roles one by one and clears the remaining capability map.
     */
    public static function capture_role_transition_access($user_id, $removed_role, $user = null) {
        $user_id = absint($user_id);
        $removed_role = sanitize_key($removed_role);
        if (!$user_id || self::$managed_role_change || isset(self::$role_transition_snapshots[$user_id])) return;
        if (!is_object($user) || !isset($user->caps) || !isset($user->roles)) {
            $user = get_userdata($user_id);
        }
        if (!$user) return;

        $roles = array_values(array_unique(array_filter(array_map('sanitize_key', (array)$user->roles))));
        if ($removed_role !== '' && !in_array($removed_role, $roles, true)) {
            $roles[] = $removed_role;
        }
        $caps = (array)$user->caps;
        if ($removed_role !== '') $caps[$removed_role] = true;

        self::$role_transition_snapshots[$user_id] = array(
            'roles' => $roles,
            'caps' => $caps,
        );
    }

    /**
     * Restore the previous WordPress roles and per-user capability grants when
     * an external role change cannot preserve the manager/team invariants.
     */
    private static function restore_original_roles($user_id, $old_roles, $reason) {
        $user_id = absint($user_id);
        $roles = array_values(array_unique(array_filter(array_map('sanitize_key', (array) $old_roles))));
        if (!$user_id || !$roles || (!in_array('hc_support_agent', $roles, true) && !in_array('hc_support_manager', $roles, true))) {
            error_log('[HelpCenter teams] Could not restore the previous support role for account ' . $user_id . ': ' . $reason);
            return false;
        }
        $user = get_userdata($user_id);
        if (!$user) {
            unset(self::$role_transition_snapshots[$user_id]);
            return false;
        }

        $snapshot = self::$role_transition_snapshots[$user_id] ?? null;
        $snapshot_roles = is_array($snapshot) ? array_values(array_unique(array_filter(array_map('sanitize_key', (array)($snapshot['roles'] ?? array()))))) : array();
        if ($snapshot_roles) {
            $expected = $roles;
            $captured = $snapshot_roles;
            sort($expected);
            sort($captured);
            if ($expected !== $captured) $snapshot = null;
        }

        $primary = array_shift($roles);
        $restored_direct_caps = array();
        if (is_array($snapshot) && is_array($snapshot['caps'] ?? null)) {
            $role_keys = array_fill_keys($snapshot_roles, true);
            $restored_direct_caps = array_diff_key($snapshot['caps'], $role_keys);
        }

        // The rollback itself must not re-enter the external role-transition
        // handler and repeat team reassignment while restoring the old roles.
        self::$managed_role_change = true;
        try {
            $user->set_role($primary);
            foreach ($roles as $role) $user->add_role($role);
            foreach ($restored_direct_caps as $cap => $grant) {
                $user->add_cap((string)$cap, (bool)$grant);
            }
        } finally {
            self::$managed_role_change = false;
        }

        if (function_exists('clean_user_cache')) clean_user_cache($user_id);
        $verified = get_userdata($user_id);
        $verified_roles = $verified ? (array) $verified->roles : array();
        $verified_caps = $verified ? (array) $verified->caps : array();
        $restore_ok = true;
        foreach (array_merge(array($primary), $roles) as $role) {
            if (!in_array($role, $verified_roles, true)) $restore_ok = false;
        }
        foreach ($restored_direct_caps as $cap => $grant) {
            if (!array_key_exists($cap, $verified_caps) || (bool)$verified_caps[$cap] !== (bool)$grant) {
                $restore_ok = false;
            }
        }
        unset(self::$role_transition_snapshots[$user_id]);
        if (!$restore_ok) {
            error_log('[HelpCenter teams] Previous role/capability restoration was incomplete for account ' . $user_id . ': ' . $reason);
            return false;
        }
        error_log('[HelpCenter teams] Reverted an external role change for account ' . $user_id . ' to preserve support team ownership: ' . $reason);
        return true;
    }

    /**
     * External WordPress role changes are reconciled transactionally. Control
     * Panel role changes use the shared transaction above and bypass this hook.
     */
    public static function role_changed($user_id, $new_role, $old_roles = array()) {
        if (self::$managed_role_change) return;
        global $wpdb;
        $user_id = absint($user_id);
        $new_role = sanitize_key($new_role);
        $old_roles = array_values(array_unique(array_filter(array_map('sanitize_key', (array) $old_roles))));
        $snapshot = self::$role_transition_snapshots[$user_id] ?? null;
        if (is_array($snapshot)) {
            $captured_roles = array_values(array_unique(array_filter(array_map('sanitize_key', (array)($snapshot['roles'] ?? array())))));
            $expected_roles = $old_roles;
            sort($captured_roles);
            sort($expected_roles);
            if ($captured_roles !== $expected_roles) {
                unset(self::$role_transition_snapshots[$user_id]);
                $snapshot = null;
            }
        }
        $was_agent = in_array('hc_support_agent', $old_roles, true);
        $was_manager = in_array('hc_support_manager', $old_roles, true);
        $leaving_manager = $was_manager && $new_role !== 'hc_support_manager';
        $leaving_agent = $was_agent && $new_role !== 'hc_support_agent' && $new_role !== 'hc_support_manager';
        $leaving_support = ($was_agent || $was_manager) && !in_array($new_role, array('hc_support_agent','hc_support_manager'), true);
        $manager_demoted_to_agent = $was_manager && $new_role === 'hc_support_agent';
        $agent_promoted_to_manager = $was_agent && $new_role === 'hc_support_manager';

        if (!$user_id || (!$leaving_manager && !$leaving_agent && !$leaving_support && !$agent_promoted_to_manager)) {
            if ($user_id) unset(self::$role_transition_snapshots[$user_id]);
            return;
        }

        // Resolve the destination before opening the transaction. The replacement
        // manager must be locked before the departing account, matching assignments.
        $replacement_hint = 0;
        $previous_manager_hint = 0;
        if ($manager_demoted_to_agent) {
            $wpdb->last_error = '';
            $previous_manager_hint = absint($wpdb->get_var($wpdb->prepare(
                "SELECT manager_id FROM ".self::tables()['teams']." WHERE agent_id=%d",
                $user_id
            )));
            if (!empty($wpdb->last_error)) {
                self::restore_original_roles($user_id, $old_roles, 'the previous manager relationship could not be inspected before role transition');
                return;
            }
            if (!$previous_manager_hint) {
                $previous_manager_hint = absint(get_user_meta($user_id, 'hc_support_manager_id', true));
            }
            $replacement_hint = self::valid_manager_id($previous_manager_hint, $user_id)
                ? $previous_manager_hint
                : self::default_manager_id($user_id);
        } elseif ($leaving_manager || $leaving_agent) {
            $replacement_hint = self::default_manager_id($user_id);
        }
        if ($manager_demoted_to_agent && !self::valid_manager_id($replacement_hint, $user_id)) {
            self::restore_original_roles($user_id, $old_roles, 'no active replacement manager exists for the demoted agent');
            return;
        }

        $tables = self::tables();
        $required_tables = array($wpdb->users, $tables['teams'], $tables['queues'], $tables['audit']);
        foreach ($required_tables as $required_table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!is_array($status) || empty($status['Engine']) || strcasecmp((string) $status['Engine'], 'InnoDB') !== 0) {
                self::restore_original_roles($user_id, $old_roles, 'required user/team/queue/audit storage is not transactional');
                return;
            }
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            self::restore_original_roles($user_id, $old_roles, 'the role transition transaction could not start');
            return;
        }

        if ($replacement_hint && $replacement_hint !== $user_id) {
            $wpdb->last_error = '';
            $locked_replacement = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
                $replacement_hint
            ));
            if (!$locked_replacement || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the replacement manager row could not be locked');
                return;
            }
            if (function_exists('clean_user_cache')) clean_user_cache($replacement_hint);
            if (!self::valid_manager_id($replacement_hint, $user_id)) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the replacement manager changed or became unavailable');
                return;
            }
        }

        $wpdb->last_error = '';
        $locked_user = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
            $user_id
        ));
        if (!$locked_user || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            self::restore_original_roles($user_id, $old_roles, 'the support user row could not be locked');
            return;
        }

        if (function_exists('clean_user_cache')) clean_user_cache($user_id);

        $wpdb->last_error = '';
        $team_agent_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE",
            $user_id
        ));
        if (!empty($wpdb->last_error) || !is_array($team_agent_ids)) {
            $wpdb->query('ROLLBACK');
            self::restore_original_roles($user_id, $old_roles, 'direct reports could not be read safely');
            return;
        }
        $team_agent_ids = array_values(array_unique(array_filter(array_map('absint', $team_agent_ids))));

        $replacement_id = $replacement_hint;
        if ($team_agent_ids && $agent_promoted_to_manager) {
            // A promoted agent who already owns legacy rows can keep those reports.
            $replacement_id = $user_id;
        }

        if ($manager_demoted_to_agent) {
            $wpdb->last_error = '';
            $previous_manager = $wpdb->get_var($wpdb->prepare(
                "SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d FOR UPDATE",
                $user_id
            ));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the previous manager relationship could not be read');
                return;
            }
            $previous_manager = absint($previous_manager ?: get_user_meta($user_id, 'hc_support_manager_id', true));
            if ($previous_manager && self::valid_manager_id($previous_manager, $user_id)
                && $previous_manager !== $replacement_hint) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the previous manager changed during role transition; retry the role change');
                return;
            }
        }

        if (($team_agent_ids || $manager_demoted_to_agent) && !self::valid_manager_id($replacement_id, $manager_demoted_to_agent ? $user_id : 0)) {
            $wpdb->query('ROLLBACK');
            self::restore_original_roles($user_id, $old_roles, 'no active replacement manager exists for the direct reports or demoted agent');
            return;
        }

        if ($team_agent_ids && !$agent_promoted_to_manager) {
            $wpdb->last_error = '';
            $moved = $wpdb->update(
                $tables['teams'],
                array('manager_id'=>$replacement_id,'updated_by'=>0,'updated_at'=>current_time('mysql')),
                array('manager_id'=>$user_id),
                array('%d','%d','%s'),
                array('%d')
            );
            if ($moved === false || (int) $moved !== count($team_agent_ids) || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'direct reports could not be reassigned safely');
                return;
            }
        }

            if ($team_agent_ids && !$agent_promoted_to_manager) {
                foreach ($team_agent_ids as $team_agent_id) {
                    $report_audit = $wpdb->insert($tables['audit'], array(
                        'actor_id'=>0,
                        'subject_id'=>$team_agent_id,
                        'action_key'=>'manager_changed',
                        'old_value'=>wp_json_encode(array('manager_id'=>$user_id)),
                        'new_value'=>wp_json_encode(array('manager_id'=>$replacement_id)),
                        'created_at'=>current_time('mysql'),
                    ), array('%d','%d','%s','%s','%s','%s'));
                    if ($report_audit !== 1) {
                        $wpdb->query('ROLLBACK');
                        self::restore_original_roles($user_id, $old_roles, 'direct-report manager-change audit could not be saved');
                        return;
                    }
                }
            }
        if ($manager_demoted_to_agent) {
            $wpdb->last_error = '';
            $own_row = $wpdb->get_var($wpdb->prepare(
                "SELECT agent_id FROM {$tables['teams']} WHERE agent_id=%d FOR UPDATE",
                $user_id
            ));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the demoted manager relationship could not be checked');
                return;
            }
            if ($own_row) {
                $own_saved = $wpdb->update(
                    $tables['teams'],
                    array('manager_id'=>$replacement_id,'updated_by'=>0,'updated_at'=>current_time('mysql')),
                    array('agent_id'=>$user_id),
                    array('%d','%d','%s'),
                    array('%d')
                );
            } else {
                $now = current_time('mysql');
                $own_saved = $wpdb->insert(
                    $tables['teams'],
                    array('agent_id'=>$user_id,'manager_id'=>$replacement_id,'updated_by'=>0,'created_at'=>$now,'updated_at'=>$now),
                    array('%d','%d','%d','%s','%s')
                );
            }
            if ($own_saved === false) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the new agent manager assignment could not be saved');
                return;
            }
            if (absint($previous_manager) !== $replacement_id) {
                $own_assignment_audit = $wpdb->insert($tables['audit'], array(
                    'actor_id'=>0,
                    'subject_id'=>$user_id,
                    'action_key'=>'manager_changed',
                    'old_value'=>wp_json_encode(array('manager_id'=>absint($previous_manager))),
                    'new_value'=>wp_json_encode(array('manager_id'=>$replacement_id)),
                    'created_at'=>current_time('mysql'),
                ), array('%d','%d','%s','%s','%s','%s'));
                if ($own_assignment_audit !== 1) {
                    $wpdb->query('ROLLBACK');
                    self::restore_original_roles($user_id, $old_roles, 'the demoted manager assignment audit could not be saved');
                    return;
                }
            }
        } elseif ($leaving_manager || $leaving_agent || $agent_promoted_to_manager) {
            $own_deleted = $wpdb->delete($tables['teams'], array('agent_id'=>$user_id), array('%d'));
            if ($own_deleted === false) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'the previous manager relationship could not be removed');
                return;
            }
        }

        if ($leaving_support) {
            $queues_deleted = $wpdb->delete($tables['queues'], array('user_id'=>$user_id), array('%d'));
            if ($queues_deleted === false) {
                $wpdb->query('ROLLBACK');
                self::restore_original_roles($user_id, $old_roles, 'product queue controls could not be cleaned up');
                return;
            }
        }

        $audit_saved = $wpdb->insert($tables['audit'], array(
            'actor_id'=>0,
            'subject_id'=>$user_id,
            'action_key'=>'external_role_changed',
            'old_value'=>wp_json_encode(array('roles'=>$old_roles,'team_agent_ids'=>$team_agent_ids)),
            'new_value'=>wp_json_encode(array('role'=>$new_role,'replacement_manager_id'=>$replacement_id)),
            'created_at'=>current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s'));
        if ($audit_saved !== 1 || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            self::restore_original_roles($user_id, $old_roles, 'the external role transition audit/commit failed');
            return;
        }

        foreach ($team_agent_ids as $team_agent_id) {
            update_user_meta($team_agent_id, 'hc_support_manager_id', $replacement_id);
            if (absint(get_user_meta($team_agent_id, 'hc_support_manager_id', true)) !== $replacement_id) {
                error_log('[HelpCenter teams] Manager metadata mirror could not be verified for agent ' . $team_agent_id . ' after external role transition.');
            }
        }
        if ($manager_demoted_to_agent) {
            update_user_meta($user_id, 'hc_support_manager_id', $replacement_id);
            if (absint(get_user_meta($user_id, 'hc_support_manager_id', true)) !== $replacement_id) {
                error_log('[HelpCenter teams] Demoted manager metadata mirror could not be verified for account ' . $user_id . '.');
            }
        } else {
            delete_user_meta($user_id, 'hc_support_manager_id');
            if (absint(get_user_meta($user_id, 'hc_support_manager_id', true))) {
                error_log('[HelpCenter teams] Removed support account retains a stale manager metadata mirror for account ' . $user_id . '.');
            }
        }
        unset(self::$role_transition_snapshots[$user_id]);
    }

    /**
     * Capture the staff identity and routing state while the WordPress user still exists.
     * This in-memory snapshot is written to the dedicated history table only after
     * the deleted_user hook confirms the account was removed.
     */
    public static function capture_deleted_user_snapshot($user_id, $reassign = 0, $user = null) {
        global $wpdb;
        $id = absint($user_id);
        if (!$id) return;
        // Preserve the first pre-removal state when plugin flows snapshot before
        // forced logout and WordPress later fires delete_user.
        if (isset(self::$deleted_user_snapshots[$id])) return;
        if (!is_object($user) || empty($user->ID)) $user = get_userdata($id);
        if (!$user || (int) $user->ID !== $id) return;
        $roles = array_values(array_unique(array_map('sanitize_key', (array) ($user->roles ?? array()))));
        $is_agent = in_array('hc_support_agent', $roles, true);
        $is_manager = in_array('hc_support_manager', $roles, true);
        if (!$is_agent && !$is_manager) return;

        $tables = self::tables();
        $wpdb->last_error = '';
        $manager_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT manager_id FROM {$tables['teams']} WHERE agent_id=%d LIMIT 1",
            $id
        ));
        if (!empty($wpdb->last_error) || !$manager_id) {
            $manager_id = absint(get_user_meta($id, 'hc_support_manager_id', true));
        }
        $manager = $manager_id ? get_userdata($manager_id) : false;

        $presence_table = $wpdb->prefix . 'hc_ai_support_presence';
        $wpdb->last_error = '';
        $presence = $wpdb->get_row($wpdb->prepare(
            "SELECT is_available,force_logged_out,last_seen FROM {$presence_table} WHERE user_id=%d LIMIT 1",
            $id
        ), ARRAY_A);
        $presence_verified = empty($wpdb->last_error);
        $last_seen = $presence_verified && is_array($presence) && !empty($presence['last_seen']) ? (string) $presence['last_seen'] : '';
        $heartbeat_cutoff = wp_date('Y-m-d H:i:s', time() - 35);
        $heartbeat = !$presence_verified ? 'unknown' : ($last_seen === '' ? 'missing' : (strcmp($last_seen, $heartbeat_cutoff) >= 0 ? 'fresh' : 'stale'));
        $availability = !$presence_verified
            ? 'Unknown'
            : (!empty($presence['force_logged_out'])
                ? 'Forced logout'
                : (!empty($presence['is_available'])
                    ? ($heartbeat === 'fresh' ? 'Available' : 'Heartbeat ' . $heartbeat)
                    : 'Offline'));

        $queue_status = array('helpcenter'=>'In queue','hck'=>'In queue');
        foreach (array('helpcenter','hck') as $product) {
            $wpdb->last_error = '';
            $queue = $wpdb->get_row($wpdb->prepare(
                "SELECT is_excluded,expires_at FROM {$tables['queues']} WHERE user_id=%d AND product=%s LIMIT 1",
                $id,
                $product
            ), ARRAY_A);
            if (!empty($wpdb->last_error)) {
                $queue_status[$product] = 'Unknown';
            } elseif (is_array($queue) && !empty($queue['is_excluded'])
                && (empty($queue['expires_at']) || strcmp((string) $queue['expires_at'], current_time('mysql')) > 0)) {
                $queue_status[$product] = 'Read-only';
            }
        }

        $actor_id = get_current_user_id();
        $actor = $actor_id ? get_userdata($actor_id) : false;
        self::$deleted_user_snapshots[$id] = array(
            'user_id'=>$id,
            'display_name'=>sanitize_text_field((string) ($user->display_name ?? '')),
            'user_login'=>sanitize_user((string) ($user->user_login ?? ''), true),
            'user_email'=>sanitize_email((string) ($user->user_email ?? '')),
            'role_snapshot'=>$is_manager ? 'Support Manager' : 'Support Agent',
            'manager_id'=>$manager_id,
            'manager_name'=>$manager ? sanitize_text_field((string) ($manager->display_name ?: $manager->user_login)) : '',
            'availability_status'=>$availability,
            'heartbeat_status'=>$heartbeat,
            'last_seen'=>$last_seen !== '' ? $last_seen : null,
            'helpcenter_queue_status'=>$queue_status['helpcenter'],
            'hck_queue_status'=>$queue_status['hck'],
            'status'=>'deleted',
            'actor_id'=>$actor_id,
            'actor_name'=>$actor ? sanitize_text_field((string) ($actor->display_name ?: $actor->user_login)) : ($actor_id ? 'Unknown account' : 'System'),
            'actor_email'=>$actor ? sanitize_email((string) $actor->user_email) : '',
            'source'=>'wordpress_delete',
            'deleted_at'=>current_time('mysql'),
        );
    }

    /**
     * Persist one immutable deleted-account snapshot. The unique user/deleted_at
     * key makes retries idempotent if a prior DB write succeeded but option
     * cleanup did not.
     */
    private static function save_deleted_account_snapshot($snapshot) {
        global $wpdb;
        if (!is_array($snapshot) || empty($snapshot['user_id']) || empty($snapshot['deleted_at'])) return false;
        $tables = self::tables();
        $wpdb->last_error = '';
        $saved = $wpdb->replace($tables['accounts'], $snapshot, array(
            '%d','%s','%s','%s','%s','%d','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s','%s'
        ));
        return $saved !== false && empty($wpdb->last_error);
    }

    private static function queue_deleted_account_snapshot_retry($snapshot) {
        if (!is_array($snapshot) || empty($snapshot['user_id'])) return false;
        $pending = get_option('hc_agent_deleted_account_history_pending', array());
        if (!is_array($pending)) $pending = array();
        $pending[(string) absint($snapshot['user_id'])] = $snapshot;
        if (!update_option('hc_agent_deleted_account_history_pending', $pending, false)
            && get_option('hc_agent_deleted_account_history_pending', array()) !== $pending) {
            error_log('[HelpCenter teams] Could not persist retry data for deleted support account ' . absint($snapshot['user_id']) . '.');
            return false;
        }
        if (!wp_next_scheduled('hc_agent_retry_deleted_account_history')) {
            wp_schedule_single_event(time() + 60, 'hc_agent_retry_deleted_account_history');
        }
        return true;
    }

    public static function retry_deleted_account_history() {
        $pending = get_option('hc_agent_deleted_account_history_pending', array());
        if (!is_array($pending) || !$pending) return;
        foreach ($pending as $user_id => $snapshot) {
            if (self::save_deleted_account_snapshot($snapshot)) {
                unset($pending[$user_id]);
                if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile', array('agent_id' => absint($user_id), 'deleted' => true));
            }
        }
        update_option('hc_agent_deleted_account_history_pending', $pending, false);
        if ($pending && !wp_next_scheduled('hc_agent_retry_deleted_account_history')) {
            wp_schedule_single_event(time() + 300, 'hc_agent_retry_deleted_account_history');
        }
    }

    /**
     * Return deleted support accounts. Managers can see only former agents
     * whose captured manager_id matches their own account; administrators see all.
     */
    public static function get_deleted_account_history($page = 1, $per_page = 25) {
        global $wpdb;
        $manager_id = 0;
        if (!current_user_can('manage_options')) {
            $viewer = wp_get_current_user();
            if (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true)) {
                return new WP_Error('deleted_account_history_forbidden', 'Support Manager or administrator access is required.');
            }
            $manager_id = (int) $viewer->ID;
        }

        $tables = self::tables();
        $page = max(1, absint($page));
        $per_page = max(1, min(50, absint($per_page) ?: 25));
        $where = $manager_id ? ' WHERE manager_id=%d AND status=%s' : ' WHERE status=%s';
        $count_sql = "SELECT COUNT(*) FROM {$tables['accounts']}{$where}";
        $rows_sql = "SELECT * FROM {$tables['accounts']}{$where} ORDER BY deleted_at DESC,id DESC LIMIT %d OFFSET %d";
        $args = $manager_id ? array($manager_id,'deleted') : array('deleted');
        $wpdb->last_error = '';
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $args));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('deleted_account_history_unavailable', 'Previous account history could not be loaded.');
        }
        $pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per_page;
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($rows_sql, array_merge($args,array($per_page,$offset))), ARRAY_A);
        if (!empty($wpdb->last_error) || !is_array($rows)) {
            return new WP_Error('deleted_account_history_unavailable', 'Previous account history could not be loaded.');
        }
        return array(
            'rows'=>$rows,
            'total'=>$total,
            'page'=>$page,
            'per_page'=>$per_page,
            'pages'=>$pages,
        );
    }

    public static function cleanup_deleted_user($user_id, $reassign = 0, $user = null) {
        global $wpdb;
        $tables = self::tables();
        $id = absint($user_id);
        if (!$id) return;
        if (!isset(self::$deleted_user_snapshots[$id]) && is_object($user)) {
            self::capture_deleted_user_snapshot($id, $reassign, $user);
        }
        $snapshot = self::$deleted_user_snapshots[$id] ?? null;
        if (is_array($snapshot)) {
            if (!self::save_deleted_account_snapshot($snapshot)) {
                error_log('[HelpCenter teams] Deleted support account history could not be saved for user ' . $id . ': ' . $wpdb->last_error);
                self::queue_deleted_account_snapshot_retry($snapshot);
            } else {
                if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile', array('agent_id' => $id, 'deleted' => true));
            }
            unset(self::$deleted_user_snapshots[$id]);
        }
        foreach (array($wpdb->users, $tables['teams'], $tables['queues'], $tables['audit'], $tables['accounts']) as $required_table) {
            $wpdb->last_error = '';
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $required_table), ARRAY_A);
            if (!empty($wpdb->last_error) || !is_array($status) || empty($status['Engine']) || strcasecmp((string)$status['Engine'], 'InnoDB') !== 0) {
                error_log('[HelpCenter teams] Deleted-user cleanup for account ' . $id . ' was deferred because a required team table is missing or non-transactional.');
                return;
            }
        }
        $replacement_id = self::default_manager_id($id);
        if ($wpdb->query('START TRANSACTION') === false) {
            error_log('[HelpCenter teams] Deleted-user cleanup could not start for account ' . $id . '. Team records were left unchanged.');
            return;
        }
        $replacement_available = false;
        if ($replacement_id) {
            $wpdb->last_error = '';
            $locked_replacement = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",
                $replacement_id
            ));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                error_log('[HelpCenter teams] Replacement manager could not be locked during deleted-user cleanup for account ' . $id . '. Team records were left unchanged.');
                return;
            }
            if ($locked_replacement) {
                if (function_exists('clean_user_cache')) clean_user_cache($replacement_id);
                $replacement_available = self::valid_manager_id($replacement_id);
            }
        }
        $wpdb->last_error = '';
        $direct_report_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT agent_id FROM {$tables['teams']} WHERE manager_id=%d ORDER BY agent_id ASC FOR UPDATE",
            $id
        ));
        if (!empty($wpdb->last_error) || !is_array($direct_report_ids)) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter teams] Could not verify direct reports during deleted-user cleanup for account ' . $id . '. Team records were left unchanged.');
            return;
        }
        $direct_report_ids = array_values(array_unique(array_filter(array_map('absint', $direct_report_ids))));
        if ($direct_report_ids && !$replacement_available) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter teams] Deleted manager ' . $id . ' still has direct reports but no active replacement manager exists. Team records were preserved for administrator repair.');
            return;
        }
        if ($direct_report_ids) {
            $updated = $wpdb->update(
                $tables['teams'],
                array('manager_id'=>$replacement_id,'updated_by'=>0,'updated_at'=>current_time('mysql')),
                array('manager_id'=>$id),
                array('%d','%d','%s'),
                array('%d')
            );
            if ($updated === false || (int)$updated !== count($direct_report_ids)) {
                $wpdb->query('ROLLBACK');
                error_log('[HelpCenter teams] Deleted-manager reassignment failed for account ' . $id . '. Existing team relationships were preserved.');
                return;
            }
            $audit_saved = $wpdb->insert($tables['audit'], array(
                'actor_id'=>0,
                'subject_id'=>$id,
                'action_key'=>'deleted_manager_team_reassigned',
                'old_value'=>wp_json_encode(array('manager_id'=>$id,'agent_ids'=>$direct_report_ids)),
                'new_value'=>wp_json_encode(array('manager_id'=>$replacement_id,'agent_ids'=>$direct_report_ids)),
                'created_at'=>current_time('mysql'),
            ), array('%d','%d','%s','%s','%s','%s'));
            if ($audit_saved !== 1) {
                $wpdb->query('ROLLBACK');
                error_log('[HelpCenter teams] Deleted-manager reassignment audit failed for account ' . $id . '. Existing team relationships were preserved.');
                return;
            }
        }
        $team_deleted = $wpdb->delete($tables['teams'],array('agent_id'=>$id),array('%d'));
        $queue_deleted = $wpdb->delete($tables['queues'],array('user_id'=>$id),array('%d'));
        if ($team_deleted === false || $queue_deleted === false || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter teams] Deleted-user relationship cleanup did not commit for account ' . $id . '.');
            return;
        }
        foreach ($direct_report_ids as $agent_id) {
            update_user_meta($agent_id, 'hc_support_manager_id', $replacement_id);
            if (absint(get_user_meta($agent_id, 'hc_support_manager_id', true)) !== $replacement_id) {
                error_log('[HelpCenter teams] Deleted-manager metadata mirror could not be verified for agent ' . $agent_id . ' after account ' . $id . ' was removed.');
            }
        }
        delete_user_meta($id, 'hc_support_manager_id');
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
            <div class="hc-agent-team-manager-list">
            <?php foreach ($managers as $manager_option): $mid=(int)$manager_option['id']; $members=self::agents_for_manager($mid); $manager_hc=$manager_option['role']==='manager'?self::queue_state($mid,'helpcenter'):array('excluded'=>false,'reason'=>'','expires_at'=>''); $manager_hck=$manager_option['role']==='manager'?self::queue_state($mid,'hck'):array('excluded'=>false,'reason'=>'','expires_at'=>''); ?>
                <article class="hc-agent-team-manager-card">
                    <header><span class="hc-agent-team-avatar"><i class="fa-solid fa-user-tie"></i></span><span class="hc-agent-team-manager-identity"><strong><?php echo esc_html($manager_option['name']); ?></strong><small><?php echo esc_html($manager_option['email']); ?> · <?php echo $manager_option['role']==='administrator'?'Administrator fallback':'Support manager'; ?></small></span><span class="hc-agent-team-count"><?php echo count($members); ?> agents</span></header>
                    <div class="hc-agent-team-members"><?php if (!$members): ?><span>No agents assigned yet.</span><?php else: foreach ($members as $member): ?><span><?php echo esc_html($member->display_name?:$member->user_login); ?></span><?php endforeach; endif; ?></div>
                    <?php if ($manager_option['role']==='manager'): ?>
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
                        <div class="hc-agent-manager-actions"><button type="button" class="button" data-demote-manager="<?php echo $mid; ?>" <?php disabled(count($replacement_options)<2); ?>>Transfer team &amp; convert to agent</button><button type="button" class="button" data-delete-manager="<?php echo $mid; ?>" <?php disabled(count($members)>0); ?>>Delete empty manager</button></div>
                        <?php if ($members): ?><small>Transfer all direct reports to another manager before deleting this account.</small><?php endif; ?>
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
            <label class="hc-agent-queue-expiry"><span>Manager comment (required for every queue change)</span><textarea id="hc-agent-team-queue-reason" maxlength="2000" rows="3" required placeholder="Explain why this agent is being excluded or restored."></textarea></label>
            <div class="hc-agent-team-audit">
                <div class="hc-agent-team-table-heading"><strong>Recent team activity</strong><small>Manager changes, role changes and queue participation updates</small></div>
                <?php if (!$activity): ?><p class="hc-agent-team-no-activity">No team activity has been recorded yet.</p><?php else: ?>
                <div class="hc-agent-team-audit-wrap"><table class="widefat striped"><thead><tr><th>Action</th><th>Account</th><th>Changed by</th><th>Manager comment</th><th>Date</th></tr></thead><tbody>
                <?php foreach ($activity as $event): $actor=get_userdata((int)$event->actor_id); $subject=get_userdata((int)$event->subject_id); $action_label=ucwords(str_replace(array('_','-'),' ',(string)$event->action_key)); $actor_name=!empty($event->actor_name)?(string)$event->actor_name:($actor?($actor->display_name?:$actor->user_login):'System'); $actor_email=(string)($event->actor_email??''); ?>
                    <tr><td><?php echo esc_html($action_label); ?></td><td><?php echo esc_html($subject?($subject->display_name?:$subject->user_login):'Deleted account #'.(int)$event->subject_id); ?></td><td><?php echo esc_html($actor_name); ?><?php if($actor_email!==''): ?><small class="hc-agent-audit-email"><?php echo esc_html($actor_email); ?></small><?php endif; ?></td><td><?php echo esc_html((string)($event->comment??'')); ?></td><td><?php echo esc_html((string)$event->created_at); ?></td></tr>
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
        #hc-agents-admin .hc-agent-manager-queue-controls{margin:12px 0;padding:10px;border:1px solid #edf0f5;border-radius:9px;background:#fafbfe}
        #hc-agents-admin .hc-agent-manager-queue-controls>strong{display:block;margin-bottom:7px;font-size:10px;color:#43516a}
        #hc-agents-admin .hc-agent-manager-queue-controls button{margin-top:5px;font-size:10px}
        #hc-agents-admin .hc-agent-manager-actions{display:flex;flex-wrap:wrap;gap:6px}
        #hc-agents-admin .hc-agent-manager-actions button{font-size:10px;padding:4px 8px}
        #hc-agents-admin .hc-agent-team-audit{margin-top:20px;padding-top:15px;border-top:1px solid #eceef4}
        #hc-agents-admin .hc-agent-team-audit-wrap{overflow:auto}
        #hc-agents-admin .hc-agent-team-audit table{min-width:820px}
        #hc-agents-admin .hc-agent-team-audit th{font-size:9px;text-transform:uppercase;color:#7d8799}
        #hc-agents-admin .hc-agent-team-audit td{font-size:10px;color:#526078}
        #hc-agents-admin .hc-agent-audit-email{display:block;margin-top:3px;color:#8792a5;font-size:9px}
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
                        var queueWillChange=false;
                        for(var q=0;q<2;q++){var qChoice=row.querySelector('[data-team-queue="'+(q===0?'helpcenter':'hck')+'"]');if(qChoice&&((qChoice.checked?'1':'0')!==qChoice.dataset.currentEnabled))queueWillChange=true;}
                        if(queueWillChange&&(!reason||!reason.value.trim()))throw new Error('Enter a manager comment before changing queue participation.');
                        for(var i=0;i<2;i++){
                            var product=i===0?'helpcenter':'hck',choice=row.querySelector('[data-team-queue="'+product+'"]');
                            if(choice){var enabled=choice.checked?'1':'0',original=choice.dataset.currentEnabled;if(enabled!==original){var saved=await request({task:'queue',agent_id:id,product:product,excluded:choice.checked?'0':'1',reason:reason?reason.value:'',comment:reason?reason.value:'',expires_at:expiry?expiry.value:''});if(!saved.success)throw new Error(saved.data&&saved.data.message||'Queue participation update failed');choice.dataset.currentEnabled=enabled;}}
                        }
                        report('Team settings saved for agent #'+id+'.',false);
                        window.setTimeout(function(){window.location.reload()},650);
                    }catch(error){report(error.message||'Team settings could not be saved.',true)}
                    finally{button.disabled=false}
                });
            });
            root.querySelectorAll('[data-manager-queue-save]').forEach(function(button){
                button.addEventListener('click',async function(){
                    var id=button.dataset.managerQueueSave,card=button.closest('.hc-agent-team-manager-card'),expiry=root.querySelector('#hc-agent-team-queue-expiry'),reason=root.querySelector('#hc-agent-team-queue-reason');
                    button.disabled=true;
                    try{
                        var queueWillChange=false;
                        for(var q=0;q<2;q++){var qChoice=card.querySelector('[data-manager-queue="'+(q===0?'helpcenter':'hck')+'"]');if(qChoice&&((qChoice.checked?'1':'0')!==qChoice.dataset.currentEnabled))queueWillChange=true;}
                        if(queueWillChange&&(!reason||!reason.value.trim()))throw new Error('Enter a manager comment before changing queue participation.');
                        for(var i=0;i<2;i++){
                            var product=i===0?'helpcenter':'hck',choice=card.querySelector('[data-manager-queue="'+product+'"]');
                            if(choice){var enabled=choice.checked?'1':'0',original=choice.dataset.currentEnabled;if(enabled!==original){var saved=await request({task:'queue',agent_id:id,product:product,excluded:choice.checked?'0':'1',reason:reason?reason.value:'',comment:reason?reason.value:'',expires_at:expiry?expiry.value:''});if(!saved.success)throw new Error(saved.data&&saved.data.message||'Manager queue update failed');choice.dataset.currentEnabled=enabled;}}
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

    public static function render_agent_profile_panel($user_id) {
        $user_id = absint($user_id);
        $user = get_userdata($user_id);
        if (!$user) return;
        if (in_array('hc_support_manager',(array)$user->roles,true)) {
            $members = self::agents_for_manager($user_id);
            $member_ids = array_map('absint', wp_list_pluck($members, 'ID'));
            $queue_states = self::queue_states_for_users($member_ids);
            ?>
            <section class="hc-agent-profile-card hc-agent-my-team"><header><div><span class="eyebrow">TEAM MANAGEMENT</span><h4>My team</h4></div><i class="fa-solid fa-people-group"></i></header>
                <p class="hc-agent-team-profile-count"><?php echo count($members); ?> agent(s) assigned to you.</p>
                <?php if (!$members): ?><p>No agents are assigned to your team yet.</p><?php else: ?><ul><?php foreach($members as $member): $member_queue=$queue_states[(int)$member->ID]??array(); $hc_excluded=!empty($member_queue['helpcenter']['excluded']); $hck_excluded=!empty($member_queue['hck']['excluded']); ?><li><span><?php echo esc_html($member->display_name?:$member->user_login); ?><small><?php echo esc_html($member->user_email); ?></small></span><small><?php echo $hc_excluded?'HelpCenter queue excluded':'HelpCenter queue enabled'; ?> · <?php echo $hck_excluded?'HCK queue excluded':'HCK queue enabled'; ?></small></li><?php endforeach; ?></ul><?php endif; ?>
            </section>
            <style>.hc-agent-my-team ul{display:grid;gap:7px;margin:12px 0 0;padding:0;list-style:none}.hc-agent-my-team li{display:flex;justify-content:space-between;gap:10px;padding:8px 10px;border:1px solid #e8edf4;border-radius:8px;font-size:11px}.hc-agent-my-team li small,.hc-agent-team-profile-count{color:#8390a3;font-size:10px}</style>
            <?php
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
        </section>
        <style>.hc-agent-my-manager-identity{display:flex;align-items:center;gap:10px;margin-top:12px}.hc-agent-my-manager-avatar{display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:#efefff;color:#5146bd;font-weight:800}.hc-agent-my-manager-identity div{display:grid;gap:3px}.hc-agent-my-manager-identity strong{font-size:12px}.hc-agent-my-manager-identity small,.hc-agent-my-manager-identity em{font-size:10px;color:#8390a3;font-style:normal}.hc-agent-my-manager-queues{margin:10px 0 0;color:#8390a3;font-size:10px;line-height:1.6}</style>
        <?php
    }
}
